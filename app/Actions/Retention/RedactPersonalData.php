<?php

declare(strict_types=1);

namespace App\Actions\Retention;

use App\Enums\AuditEvent;
use App\Enums\TaskKey;
use App\Enums\TaskRunStatus;
use App\Ingestion\SourceRegistry;
use App\Ingestion\Support\PayloadRedactor;
use App\Models\BillableItem;
use App\Models\RawRecord;
use App\Models\Source;
use App\Settings\RetentionSettings;
use App\Support\Audit;
use App\Support\Operations\TaskRuns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * Replaces people's names, phones and emails in old source payloads with "[redacted]"
 * (RetentionSettings, client-questions A4). Irreversible, so it runs only while switched on,
 * and a dry run counts first. Raw records count from when they were received, hires from
 * their service date. Only the paths the source's transformer lists change, plus a hire's
 * chauffeur_name; amounts, refs, routes, client data and payload_hash (the hash of what the
 * source sent, for idempotency) stay. Invoices are never touched.
 *
 * @phpstan-type Result array{enabled: bool, cutoff: string, raw_records: int, billable_items: int}
 */
final readonly class RedactPersonalData
{
    public const int CHUNK = 500;

    public function __construct(
        private RetentionSettings $settings,
        private SourceRegistry $sources,
    ) {}

    /**
     * @param  int|null  $previewMonths  a dry run's own cutoff, to preview another setting
     * @return Result rows redacted, or eligible on a dry run
     */
    public function handle(bool $dryRun = false, ?int $previewMonths = null): array
    {
        $startedAt = CarbonImmutable::now();
        $cutoff = $startedAt->subMonths($dryRun && $previewMonths !== null ? $previewMonths : $this->settings->redaction_after_months);
        $result = [
            'enabled' => $this->settings->redaction_enabled,
            'cutoff' => $cutoff->toIso8601String(),
            'raw_records' => 0,
            'billable_items' => 0,
        ];

        $rawRecords = RawRecord::query()->whereNull('redacted_at')->where('received_at', '<', $cutoff);
        $items = BillableItem::query()->whereNull('redacted_at')->where('service_started_at', '<', $cutoff);

        if ($dryRun) {
            return [...$result, 'raw_records' => $rawRecords->count(), 'billable_items' => $items->count()];
        }

        if (! $this->settings->redaction_enabled) {
            TaskRuns::record(TaskKey::Redaction, TaskRunStatus::Skipped, ['enabled' => false], $startedAt);

            return $result;
        }

        $paths = $this->pathsBySource();

        $rawRecords->select(['id', 'source_id', 'payload'])->chunkById(self::CHUNK, function ($records) use ($paths, &$result): void {
            foreach ($records as $record) {
                $this->redactRow('raw_records', $record->id, $record->getRawOriginal('payload'), $paths[$record->source_id] ?? []);
                $result['raw_records']++;
            }
        });

        $items->select(['id', 'source_id', 'payload', 'chauffeur_name'])->chunkById(self::CHUNK, function ($records) use ($paths, &$result): void {
            foreach ($records as $item) {
                $extra = $item->chauffeur_name === null ? [] : ['chauffeur_name' => PayloadRedactor::MARK];
                $this->redactRow('billable_items', $item->id, $item->getRawOriginal('payload'), $paths[$item->source_id] ?? [], $extra);
                $result['billable_items']++;
            }
        });

        Log::info('Personal data redacted.', $result);
        // Audited only when something changed: the daily run would otherwise fill the log.
        if ($result['raw_records'] + $result['billable_items'] > 0) {
            Audit::record(AuditEvent::PersonalDataRedacted, properties: $result);
        }
        TaskRuns::record(TaskKey::Redaction, result: $result, startedAt: $startedAt);

        return $result;
    }

    /**
     * @param  list<string>  $paths
     * @param  array<string, string>  $extra  other columns to set
     */
    private function redactRow(string $table, int $id, mixed $json, array $paths, array $extra = []): void
    {
        $values = ['redacted_at' => CarbonImmutable::now()->format('Y-m-d H:i:s.u'), ...$extra];

        try {
            $payload = is_string($json) ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $payload = null;
        }

        if (is_array($payload)) {
            [$redacted, $changed] = PayloadRedactor::redact($payload, $paths);

            if ($changed) {
                $values['payload'] = json_encode($redacted, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        // The query builder, not the model: no timestamps, events or hashes change with it.
        DB::table($table)->where('id', $id)->update($values);
    }

    /**
     * @return array<int, list<string>>
     */
    private function pathsBySource(): array
    {
        return Source::query()->get()
            ->mapWithKeys(fn (Source $source): array => [$source->id => $this->sources->personalDataPathsFor($source)])
            ->all();
    }
}
