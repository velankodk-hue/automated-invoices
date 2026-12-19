<?php

declare(strict_types=1);

namespace App\Ingestion\Transformers;

use App\Enums\LocationRole;
use App\Ingestion\Contracts\ListsSourceStatuses;
use App\Ingestion\Contracts\RedactsPersonalData;
use App\Ingestion\Contracts\Transformer;
use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Data\ClientData;
use App\Ingestion\Data\FieldError;
use App\Ingestion\Data\LocationData;
use App\Ingestion\Data\TransformResult;
use App\Ingestion\Support\JsonDecimal;
use App\Ingestion\Support\WindowsTimeZoneMap;
use App\Models\RawRecord;
use App\Support\Money;
use App\Support\PlaceholderAddress;
use Brick\Math\Exception\MathException;
use Brick\Money\Exception\MoneyException;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * CDS hire → BillableItemData, following docs/ingestion-architecture.md §5. A record is
 * raw = {client, hire, report_row}: get_hire's output, the Hire report row (prices) and
 * the client, all unchanged. Personal data (passengers, booker, phones) is not copied, except
 * the chauffeur's name: it stays in the raw payload, where retention:redact replaces it after
 * RetentionSettings::$redaction_after_months (personalDataPaths()).
 */
final class CdsTransformer implements ListsSourceStatuses, RedactsPersonalData, Transformer
{
    public const string VERSION = 'cds-1';

    /** CDS's walk-in client, invoiced to the ad hoc customer with a recipient typed in by staff. */
    public const string ADHOC_CLIENT_CODE = 'ADHOC';

    /** Every "complete" status CDS reports (docs/cds-data-findings.md F7). */
    private const array STATUSES = ['Hire Complete', 'Client dropped', 'Cancelled - Chargeable', 'No Show', 'Cancelled'];

    private const array TIME_FORMATS = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s'];

    /** @var list<FieldError> */
    private array $errors = [];

    public function version(): string
    {
        return self::VERSION;
    }

    /**
     * People's names, phones and emails in a CDS record. The partner (a company), the client
     * and the flight details stay.
     */
    public function personalDataPaths(): array
    {
        return [
            'hire.booker.name',
            'hire.booker.email',
            'hire.booker.phone',
            'hire.passengers.*.name',
            'hire.passengers.*.mobile',
            'hire.passengers.*.email',
            'hire.passengers.*.phone',
            'hire.chauffeur.name',
            'hire.chauffeur.phone',
        ];
    }

    public function statuses(): array
    {
        return self::STATUSES;
    }

    public function transform(RawRecord $record): TransformResult
    {
        $this->errors = [];
        $record->loadMissing('source');
        $currency = $record->source->default_currency;

        $client = $this->section($record->payload, 'client');
        $hire = $this->section($record->payload, 'hire');
        $row = $this->section($record->payload, 'report_row');

        if ($client === null || $hire === null || $row === null) {
            return TransformResult::failed($this->errors);
        }

        $ref = $this->requiredString($hire, 'hire_ref', 'hire.hire_ref');
        $hireNo = $this->requiredString($row, 'hireNo', 'report_row.hireNo');

        if ($ref !== null && $hireNo !== null && $ref !== $hireNo) {
            $this->fail('report_row.hireNo', sprintf('The report row is for %s, not %s.', $hireNo, $ref));
        }

        $status = $this->requiredString($hire, 'hire_status', 'hire.hire_status');
        $zone = $this->timeZone($hire, $row);
        $startedAt = $zone === null ? null : $this->localTime($hire, 'pickup_at', $zone);
        $clientData = $this->client($client, $hire);

        $item = new BillableItemData(
            externalRef: (string) $ref,
            statusInSource: (string) $status,
            serviceStartedAt: $startedAt ?? CarbonImmutable::now('UTC'),
            client: $clientData ?? new ClientData('', ''),
            currency: $currency,
            amountMinor: $this->minor($row, 'fullRevenueIncTax', $currency),
            locations: $this->locations($hire),
            serviceTimeTbc: ($hire['pickup_time_tbc'] ?? false) === true,
            bookingRef: $this->optionalString($hire, 'booking_ref'),
            serviceType: $this->optionalString($hire, 'booking_type'),
            sourceTimeZone: $zone,
            sourceCity: $this->optionalString($hire, 'city'),
            vehicleType: $this->optionalString($this->subsection($hire, 'vehicle_booked'), 'type'),
            chauffeurName: $this->optionalString($this->subsection($hire, 'chauffeur'), 'name'),
            partnerName: $this->optionalString($this->subsection($hire, 'partner'), 'name'),
            clientReference: $this->clientReference($hire),
            revenueExTaxMinor: $this->minor($row, 'fullRevenue', $currency),
            costMinor: $this->minor($row, 'fullCost', $currency),
        );

        return $this->errors === [] ? TransformResult::ok($item) : TransformResult::failed($this->errors);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>|null
     */
    private function section(array $payload, string $key): ?array
    {
        $section = $payload[$key] ?? null;

        if (! is_array($section) || $section === []) {
            $this->fail($key, sprintf('The record has no "%s" object.', $key));

            return null;
        }

        return $section;
    }

    /**
     * @param  array<array-key, mixed>  $parent
     * @return array<array-key, mixed>
     */
    private function subsection(array $parent, string $key): array
    {
        $value = $parent[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<array-key, mixed>  $hire
     * @param  array<array-key, mixed>  $row
     */
    private function timeZone(array $hire, array $row): ?string
    {
        $windowsId = $this->optionalString($hire, 'pickup_time_zone') ?? $this->optionalString($row, 'timeZoneCode');

        if ($windowsId === null) {
            $this->fail('hire.pickup_time_zone', 'The pickup time zone is missing.');

            return null;
        }

        $iana = WindowsTimeZoneMap::toIana($windowsId);

        if ($iana === null) {
            $this->fail('hire.pickup_time_zone', sprintf('Unknown time zone "%s".', $windowsId));
        }

        return $iana;
    }

    /**
     * A local time without offset, in $zone, as UTC. In the spring gap PHP moves the time
     * forward by the gap (02:30 → 03:30); in the repeated autumn hour it takes the second,
     * standard-time one. Either way the result is one fixed, tested moment.
     *
     * @param  array<array-key, mixed>  $hire
     */
    private function localTime(array $hire, string $key, string $zone): ?CarbonImmutable
    {
        $value = $this->requiredString($hire, $key, 'hire.'.$key);

        if ($value === null) {
            return null;
        }

        foreach (self::TIME_FORMATS as $format) {
            // Checked in UTC first: createFromFormat rolls impossible values over
            // (31 November → 1 December) and must not be confused with a DST shift.
            if (! $this->readsBackAs($format, $value)) {
                continue;
            }

            $local = CarbonImmutable::createFromFormat('!'.$format, $value, $zone);

            if ($local instanceof CarbonImmutable) {
                return $local->utc();
            }
        }

        $this->fail('hire.'.$key, sprintf('"%s" is not a valid local date and time.', $value));

        return null;
    }

    private function readsBackAs(string $format, string $value): bool
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!'.$format, $value, 'UTC');
        } catch (Throwable) {
            return false;
        }

        return $parsed instanceof CarbonImmutable && $parsed->format($format) === $value;
    }

    /**
     * @param  array<array-key, mixed>  $client
     * @param  array<array-key, mixed>  $hire
     */
    private function client(array $client, array $hire): ?ClientData
    {
        $code = $this->requiredString($client, 'client_code', 'client.client_code');
        $name = $this->requiredString($client, 'client_name', 'client.client_name');
        $hireCode = $this->optionalString($hire, 'client_code');

        if ($code !== null && $hireCode !== null && $hireCode !== $code) {
            $this->fail('hire.client_code', sprintf('The hire belongs to client %s, not %s.', $hireCode, $code));
        }

        if ($code === null || $name === null) {
            return null;
        }

        return new ClientData(
            externalCode: $code,
            name: $name,
            email: $this->optionalString($client, 'email'),
            phone: $this->optionalString($client, 'phone'),
            rawPayload: $client,
            isAdhoc: $code === self::ADHOC_CLIENT_CODE,
        );
    }

    /**
     * Pickup, every stop in stop_no order, then drop-off.
     *
     * @param  array<array-key, mixed>  $hire
     * @return list<LocationData>
     */
    private function locations(array $hire): array
    {
        $locations = [$this->location(LocationRole::Pickup, $hire['pickup_address'] ?? null)];

        $stops = array_values(array_filter($this->subsection($hire, 'stops'), is_array(...)));
        usort($stops, static fn (array $a, array $b): int => (is_numeric($a['stop_no'] ?? null) ? (int) $a['stop_no'] : PHP_INT_MAX)
            <=> (is_numeric($b['stop_no'] ?? null) ? (int) $b['stop_no'] : PHP_INT_MAX));

        foreach ($stops as $stop) {
            $locations[] = $this->location(LocationRole::Stop, $stop['address'] ?? null);
        }

        $locations[] = $this->location(LocationRole::Dropoff, $hire['dropoff_address'] ?? null);

        return $locations;
    }

    private function location(LocationRole $role, mixed $address): LocationData
    {
        $text = is_string($address) ? $address : '';

        return new LocationData($role, $text, PlaceholderAddress::is($text));
    }

    /**
     * @param  array<array-key, mixed>  $hire
     */
    private function clientReference(array $hire): ?string
    {
        $values = array_filter(
            array_map(
                static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '',
                $this->subsection($hire, 'client_refs'),
            ),
            static fn (string $value): bool => $value !== '',
        );

        return $values === [] ? null : implode(' / ', $values);
    }

    /**
     * A JSON number as minor units, without float arithmetic: the number is written out
     * as its shortest exact decimal and converted with brick/money (half-up).
     *
     * @param  array<array-key, mixed>  $row
     */
    private function minor(array $row, string $key, string $currency): ?int
    {
        $value = $row[$key] ?? null;

        if ($value === null) {
            return null;
        }

        $decimal = JsonDecimal::toString($value);

        if ($decimal === null) {
            $this->fail('report_row.'.$key, sprintf('"%s" is not a number.', is_scalar($value) ? (string) $value : gettype($value)));

            return null;
        }

        try {
            return Money::toMinor($decimal, $currency);
        } catch (MathException|MoneyException $exception) {
            $this->fail('report_row.'.$key, $exception->getMessage());

            return null;
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function requiredString(array $data, string $key, string $field): ?string
    {
        $value = $this->optionalString($data, $key);

        if ($value === null) {
            $this->fail($field, sprintf('"%s" is missing or empty.', $field));
        }

        return $value;
    }

    /**
     * A trimmed non-empty string; numbers are accepted as text.
     *
     * @param  array<array-key, mixed>  $data
     */
    private function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if (is_int($value)) {
            return (string) $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    private function fail(string $field, string $message): void
    {
        $this->errors[] = new FieldError($field, $message);
    }
}
