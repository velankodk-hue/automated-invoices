<?php

declare(strict_types=1);

namespace App\Ingestion\Support;

use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Data\LocationData;
use Carbon\CarbonImmutable;

/**
 * The hash that decides whether a record changes an item (duplicate, updated, changed
 * after draft, deferred). It is computed from the transformed data, never from the raw
 * payload: a source that writes 180.0000, 180.0, 180 or "180.00" sends the same hire.
 * The raw payload hash stays on raw_records, for idempotency and inspection only.
 *
 * Only the fields an invoice depends on are included. A change to other fields only
 * (chauffeur, vehicle, cost) stays a duplicate; RecordProcessor still takes those fields
 * over while the item has no draft.
 */
final class CanonicalItemHash
{
    /** Bumped when the hashed fields change; run `php artisan ingest:rehash` after deploying. */
    private const int VERSION = 1;

    public static function of(BillableItemData $data): string
    {
        return hash('sha256', json_encode([
            'v' => self::VERSION,
            'amount_minor' => $data->amountMinor,
            'currency' => $data->currency,
            'service_started_at' => self::time($data->serviceStartedAt),
            'service_ended_at' => self::time($data->serviceEndedAt),
            'completed_at' => self::time($data->completedAt),
            'service_time_tbc' => $data->serviceTimeTbc,
            'status_in_source' => $data->statusInSource,
            'client_code' => $data->client->externalCode,
            'client_reference' => $data->clientReference,
            'locations' => array_map(static fn (LocationData $location): array => [
                $location->role->value,
                $location->address,
                $location->isPlaceholder,
            ], $data->locations),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function time(?CarbonImmutable $time): ?string
    {
        return $time?->utc()->format('Y-m-d\TH:i:s.u\Z');
    }
}
