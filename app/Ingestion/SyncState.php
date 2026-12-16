<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Ingestion\Exceptions\IngestException;
use App\Models\BillableItem;
use App\Models\Source;
use App\Models\SourceClient;
use App\Support\Format;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * What a source's import run should fetch (get_sync_state). Dates are service dates in the
 * display time zone (Europe/Copenhagen), the same day boundary the cut-over check uses.
 */
final class SyncState
{
    public const string SCHEMA_VERSION = '3';

    public const int MAX_RECORDS_PER_CALL = 50;

    /**
     * @return array{schema_version: string, source: string, window_start: string, window_end: string, cut_over_date: string, importable_statuses: list<string>, max_records_per_call: int, known_refs: list<array{external_ref: string, amount: string|null}>, clients_with_email: list<string>}
     *
     * @throws IngestException when the source has no cut-over date yet
     */
    public function for(Source $source): array
    {
        if ($source->cut_over_date === null) {
            throw new IngestException(sprintf(
                'cut-over date not set: an administrator must set the cut-over date for source "%s" in Settings → Sources before anything can be imported.',
                $source->key,
            ));
        }

        $zone = Format::displayTimezone();
        $today = CarbonImmutable::now($zone)->startOfDay();
        $cutOver = CarbonImmutable::parse($source->cut_over_date->toDateString(), $zone);
        $windowStart = $today->subDays($source->import_window_days)->max($cutOver);

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'source' => $source->key,
            'window_start' => $windowStart->toDateString(),
            'window_end' => $today->toDateString(),
            'cut_over_date' => $cutOver->toDateString(),
            'importable_statuses' => $source->importable_statuses,
            'max_records_per_call' => self::MAX_RECORDS_PER_CALL,
            'known_refs' => $this->knownRefs($source, $windowStart, $today),
            'clients_with_email' => $this->clientsWithEmail($source),
        ];
    }

    /**
     * Every item stored with a service date in the window, with its amount, so the caller
     * re-sends a known hire only when its price changed.
     *
     * @return list<array{external_ref: string, amount: string|null}>
     */
    private function knownRefs(Source $source, CarbonImmutable $windowStart, CarbonImmutable $windowEnd): array
    {
        if ($windowStart->gt($windowEnd)) {
            return [];
        }

        return array_values(BillableItem::query()
            ->where('source_id', $source->id)
            ->where('service_started_at', '>=', $windowStart->utc())
            ->where('service_started_at', '<', $windowEnd->addDay()->utc())
            ->orderBy('external_ref')
            ->get(['external_ref', 'amount_minor', 'latest_data_hash', 'latest_amount_minor', 'currency'])
            ->map(static function (BillableItem $item): array {
                // What the source sent last, so a change stored after a draft isn't re-sent every run.
                $amount = $item->latest_data_hash === null ? $item->amount_minor : $item->latest_amount_minor;

                return [
                    'external_ref' => $item->external_ref,
                    'amount' => $amount === null ? null : (string) Money::fromMinor($amount, $item->currency)->getAmount(),
                ];
            })
            ->all());
    }

    /**
     * Client codes we already hold an email for. The caller looks up the contact details of
     * any other client it sends (CDS find_client): the customer lookup needs the email to
     * link a client automatically.
     *
     * @return list<string>
     */
    private function clientsWithEmail(Source $source): array
    {
        return array_values(array_map(strval(...), SourceClient::query()
            ->where('source_id', $source->id)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('external_code')
            ->pluck('external_code')
            ->all()));
    }
}
