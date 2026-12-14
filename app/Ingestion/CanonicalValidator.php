<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\RawRecordReason;
use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Data\FieldError;
use App\Ingestion\Data\Rejection;
use App\Models\Source;
use App\Support\Format;
use Carbon\CarbonImmutable;

/**
 * The rules every source's items must meet, whatever the transformer
 * (docs/ingestion-architecture.md §2.3). Data problems are checked first: a record that is
 * both malformed and filtered out is reported as malformed.
 */
final class CanonicalValidator
{
    /** Column limits of billable_items / source_clients; longer values are refused, never cut. */
    private const array MAX_LENGTHS = [
        'external_ref' => 64,
        'booking_ref' => 64,
        'status_in_source' => 64,
        'service_type' => 64,
        'source_time_zone' => 64,
        'source_city' => 128,
        'vehicle_type' => 64,
        'chauffeur_name' => 255,
        'partner_name' => 255,
        'client_reference' => 255,
        'client.external_code' => 64,
        'client.name' => 255,
        'client.email' => 255,
        'client.phone' => 64,
        'client.registration_no' => 64,
    ];

    /** Refs and codes are stored as ascii and compared byte for byte. */
    private const array ASCII_FIELDS = ['external_ref', 'booking_ref', 'client.external_code'];

    public function validate(BillableItemData $item, Source $source, ?string $declaredRef): ?Rejection
    {
        $errors = $this->dataErrors($item, $declaredRef);

        if ($errors !== []) {
            return new Rejection(RawRecordReason::InvalidData, $errors);
        }

        if ($source->cut_over_date === null) {
            return Rejection::single(RawRecordReason::ConfigurationError, 'source.cut_over_date', 'The cut-over date is not set for this source.');
        }

        if (! in_array($item->statusInSource, $source->importable_statuses, true)) {
            return Rejection::single(RawRecordReason::StatusNotImportable, 'status_in_source', sprintf(
                'Status "%s" is not importable (importable: %s).',
                $item->statusInSource,
                implode(', ', $source->importable_statuses),
            ));
        }

        if (self::serviceDate($item->serviceStartedAt) < $source->cut_over_date->toDateString()) {
            return Rejection::single(RawRecordReason::BeforeCutOver, 'service_started_at', sprintf(
                'The service date %s is before the cut-over date %s.',
                self::serviceDate($item->serviceStartedAt),
                $source->cut_over_date->toDateString(),
            ));
        }

        return null;
    }

    /**
     * The day a service counts for (window, known refs, cut-over): its date in the display
     * time zone, Y-m-d.
     */
    public static function serviceDate(CarbonImmutable $utc): string
    {
        return $utc->setTimezone(Format::displayTimezone())->toDateString();
    }

    /**
     * @return list<FieldError>
     */
    private function dataErrors(BillableItemData $item, ?string $declaredRef): array
    {
        $errors = [];

        if ($declaredRef !== null && $declaredRef !== $item->externalRef) {
            $errors[] = new FieldError('external_ref', sprintf('The record was sent as %s but contains %s.', $declaredRef, $item->externalRef));
        }

        if (preg_match('/^[A-Z]{3}$/', $item->currency) !== 1) {
            $errors[] = new FieldError('currency', sprintf('"%s" is not a currency code.', $item->currency));
        }

        if ($item->amountMinor !== null && $item->amountMinor < 0) {
            $errors[] = new FieldError('amount', 'The amount is negative.');
        }

        if ($item->serviceEndedAt instanceof CarbonImmutable && $item->serviceEndedAt->lt($item->serviceStartedAt)) {
            $errors[] = new FieldError('service_ended_at', 'The service ends before it starts.');
        }

        if ($item->serviceStartedAt->year < 2000 || $item->serviceStartedAt->year > 2100) {
            $errors[] = new FieldError('service_started_at', 'The service date is out of range.');
        }

        foreach ($this->strings($item) as $field => $value) {
            if ($value === null) {
                continue;
            }

            if (mb_strlen($value) > self::MAX_LENGTHS[$field]) {
                $errors[] = new FieldError($field, sprintf('Longer than %d characters.', self::MAX_LENGTHS[$field]));
            }

            if (in_array($field, self::ASCII_FIELDS, true) && preg_match('/^[\x20-\x7E]+$/', $value) !== 1) {
                $errors[] = new FieldError($field, 'Only plain ASCII letters, digits and punctuation are allowed.');
            }
        }

        return $errors;
    }

    /**
     * @return array<string, string|null>
     */
    private function strings(BillableItemData $item): array
    {
        return [
            'external_ref' => $item->externalRef,
            'booking_ref' => $item->bookingRef,
            'status_in_source' => $item->statusInSource,
            'service_type' => $item->serviceType,
            'source_time_zone' => $item->sourceTimeZone,
            'source_city' => $item->sourceCity,
            'vehicle_type' => $item->vehicleType,
            'chauffeur_name' => $item->chauffeurName,
            'partner_name' => $item->partnerName,
            'client_reference' => $item->clientReference,
            'client.external_code' => $item->client->externalCode,
            'client.name' => $item->client->name,
            'client.email' => $item->client->email,
            'client.phone' => $item->client->phone,
            'client.registration_no' => $item->client->registrationNo,
        ];
    }
}
