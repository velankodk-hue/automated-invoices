<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Geo\ResolveItemCountries;
use App\Actions\Ingest\EnsureSourceServiceUser;
use App\Ingestion\Data\BatchSummary;
use App\Ingestion\Data\RunData;
use App\Ingestion\Exceptions\IngestException;
use App\Ingestion\IngestPipeline;
use App\Ingestion\Support\JsonDecimal;
use App\Ingestion\SyncState;
use App\Models\RawRecord;
use App\Models\Source;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use JsonException;

/**
 * Local testing: sends a file of records through exactly the pipeline MCP calls use, both
 * stages synchronously, as the source's service user, then resolves the items' countries. Accepts the fixture shape
 * ({records: [{client, hire, report_row, _case}]}) and the submit_records shape
 * ({records: [{external_ref, raw}]}).
 */
#[Description('Replay a file of source records through the ingest pipeline')]
#[Signature('ingest:replay {file : JSON file shaped like tests/Fixtures/cds/records.json} {--source=cds : The source key} {--run-id= : Reuse a run id (UUID); a new one by default}')]
final class IngestReplayCommand extends Command
{
    public function handle(IngestPipeline $pipeline, EnsureSourceServiceUser $serviceUser, ResolveItemCountries $resolveItemCountries): int
    {
        $source = Source::query()->where('key', (string) $this->option('source'))->first();

        if (! $source instanceof Source) {
            $this->components->error(sprintf('Unknown source "%s".', (string) $this->option('source')));

            return self::FAILURE;
        }

        $runId = strtolower((string) ($this->option('run-id') ?? Str::uuid()));

        if (! Str::isUuid($runId)) {
            $this->components->error('--run-id must be a UUID.');

            return self::FAILURE;
        }

        $records = $this->readRecords((string) $this->argument('file'));

        if ($records === null) {
            return self::FAILURE;
        }

        $parts = array_chunk($records, SyncState::MAX_RECORDS_PER_CALL);
        $actor = $serviceUser->handle($source);

        try {
            foreach ($parts as $index => $part) {
                $result = $pipeline->receive($source, $actor, new RunData(
                    runId: $runId,
                    batchIndex: $index + 1,
                    batchCount: count($parts),
                    declaredRowCount: count($records),
                    declaredTotal: $this->declaredTotal($records),
                ), $part, dispatch: false);

                $pipeline->transformPending($result->batch);
            }

            $summary = $pipeline->finish($source, $runId, 0);
        } catch (IngestException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        // Synchronously, like the transform: the queued jobs the ingest events also started find
        // nothing left to change.
        $resolveItemCountries->handle(
            RawRecord::query()->where('import_batch_id', $summary->batch->id)->whereNotNull('billable_item_id')->pluck('billable_item_id')->map(static fn (mixed $id): int => (int) $id)->all(),
        );

        $this->report($summary);

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function readRecords(string $file): ?array
    {
        if (! is_file($file) || ! is_readable($file)) {
            $this->components->error(sprintf('Cannot read %s.', $file));

            return null;
        }

        try {
            $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->components->error(sprintf('%s is not valid JSON: %s', $file, $exception->getMessage()));

            return null;
        }

        $list = is_array($data) && array_is_list($data) ? $data : (is_array($data) ? ($data['records'] ?? null) : null);

        if (! is_array($list) || $list === [] || ! array_is_list($list)) {
            $this->components->error('The file has no records: expected {"records": [...]} or a list.');

            return null;
        }

        return array_map($this->envelope(...), $list);
    }

    /**
     * A fixture record becomes {external_ref, raw}; notes ("_case") are dropped.
     *
     * @return array<string, mixed>
     */
    private function envelope(mixed $record): array
    {
        if (! is_array($record)) {
            return ['raw' => $record];
        }

        if (array_key_exists('raw', $record)) {
            return $record;
        }

        $raw = array_filter($record, static fn (mixed $key): bool => ! str_starts_with((string) $key, '_'), ARRAY_FILTER_USE_KEY);
        $hire = is_array($raw['hire'] ?? null) ? $raw['hire'] : [];

        return ['external_ref' => $hire['hire_ref'] ?? null, 'raw' => $raw];
    }

    /**
     * What the scheduled task declares: the sum of fullRevenueIncTax, null as 0.
     *
     * @param  list<array<string, mixed>>  $records
     */
    private function declaredTotal(array $records): string
    {
        $total = BigDecimal::zero();

        foreach ($records as $record) {
            $raw = is_array($record['raw'] ?? null) ? $record['raw'] : [];
            $row = is_array($raw['report_row'] ?? null) ? $raw['report_row'] : [];
            $total = $total->plus(JsonDecimal::toString($row['fullRevenueIncTax'] ?? null) ?? '0');
        }

        return (string) $total->toScale(2, RoundingMode::HalfUp);
    }

    private function report(BatchSummary $summary): void
    {
        $rows = RawRecord::query()
            ->with('billableItem:id,trip_scope,trip_scope_resolved_at')
            ->where('import_batch_id', $summary->batch->id)
            ->orderBy('id')
            ->get(['external_ref', 'status', 'reason_code', 'errors', 'billable_item_id'])
            ->map(static fn (RawRecord $record): array => [
                $record->external_ref ?? '–',
                $record->status->value,
                $record->reason_code->value ?? '',
                $record->billableItem?->trip_scope->value ?? '',
                implode('; ', array_map(
                    static fn (mixed $error): string => is_array($error) ? sprintf('%s: %s', $error['field'] ?? '', $error['message'] ?? '') : '',
                    $record->errors ?? [],
                )),
            ])
            ->all();

        $this->table(['Ref', 'Result', 'Reason', 'Scope', 'Errors'], $rows);

        $data = $summary->toArray();
        $this->components->twoColumnDetail('Run', (string) $data['run_id']);
        $this->components->twoColumnDetail('Batch', $summary->batch->ulid);
        $this->components->twoColumnDetail('Status', $summary->status);
        $this->components->twoColumnDetail('Checksum', $summary->checksumMatch ? 'match' : 'MISMATCH');
        $this->components->twoColumnDetail('Totals', collect((array) $data['totals'])->map(static fn (mixed $count, string $key): string => $key.' '.(is_int($count) ? $count : 0))->implode(', '));
    }
}
