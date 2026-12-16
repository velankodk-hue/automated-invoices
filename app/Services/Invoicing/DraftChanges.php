<?php

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\RawRecordStatus;
use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Data\LocationData;
use App\Ingestion\RecordPreview;
use App\Models\BillableItem;
use App\Models\Invoice;
use App\Models\ItemLocation;
use App\Models\RawRecord;
use App\Support\Format;
use App\Support\RouteSummary;
use Carbon\CarbonImmutable;

/**
 * What the source changed after the draft: the latest changed-after-draft record, transformed in
 * memory, against the invoice snapshot and the hire's data (frozen under the draft).
 */
final readonly class DraftChanges
{
    public function __construct(private RecordPreview $preview) {}

    public function latestRecord(BillableItem $item): ?RawRecord
    {
        return RawRecord::query()
            ->with('source')
            ->where('billable_item_id', $item->id)
            ->where('status', RawRecordStatus::ChangedAfterDraft)
            ->orderByDesc('id')
            ->first();
    }

    public function latestData(BillableItem $item): ?BillableItemData
    {
        $record = $this->latestRecord($item);

        return $record instanceof RawRecord ? $this->preview->data($record) : null;
    }

    /**
     * Only the fields that differ, as display strings.
     *
     * @return list<array{field: string, label: string, old: string, new: string}>
     */
    public function diff(Invoice $invoice, ?BillableItemData $data = null): array
    {
        $item = $invoice->billableItem;
        $item->loadMissing(['sourceClient', 'locations']);
        $data ??= $this->latestData($item);

        if (! $data instanceof BillableItemData) {
            return [];
        }

        $timeZone = $item->source_time_zone ?? (string) config('app.display_timezone');
        $date = static fn (CarbonImmutable $at): string => $at->setTimezone($timeZone)->format('d.m.Y H:i');
        $amount = static fn (?int $minor, string $currency): string => $minor === null ? Format::EMPTY : Format::money($minor, $currency);

        $rows = [
            ['amount', __('Amount'), $amount($item->amount_minor, $item->currency), $amount($data->amountMinor, $data->currency)],
            ['route', __('Route'), RouteSummary::short($item->locations->sortBy('sequence')), RouteSummary::short($data->locations)],
            ['service_date', __('Pickup'), $date(CarbonImmutable::instance($item->service_started_at)), $date($data->serviceStartedAt)],
            ['client', __('Client'), $item->sourceClient->external_code.' · '.$item->sourceClient->name, $data->client->externalCode.' · '.$data->client->name],
        ];

        $changes = [];

        foreach ($rows as [$field, $label, $old, $new]) {
            if ($old !== $new) {
                $changes[] = ['field' => $field, 'label' => $label, 'old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    /**
     * The changes as one line each ("Amount: 100,00 EUR → 120,00 EUR"), for the audit log.
     *
     * @param  list<array{field: string, label: string, old: string, new: string}>  $diff
     * @return list<string>
     */
    public static function summary(array $diff): array
    {
        return array_map(static fn (array $change): string => $change['label'].': '.$change['old'].' → '.$change['new'], $diff);
    }

    /**
     * Whether the change can go into the existing draft: the same route (so the same trip scope
     * and product), client (customer) and currency. Otherwise a person fixes the draft by hand.
     */
    public function canUpdateDraft(BillableItem $item, BillableItemData $data): bool
    {
        $item->loadMissing(['sourceClient', 'locations']);
        $route = static fn (iterable $locations): array => array_map(static fn (ItemLocation|LocationData $location): string => $location->address, array_values([...$locations]));

        return $route($item->locations->sortBy('sequence')) === $route($data->locations)
            && $item->sourceClient->external_code === $data->client->externalCode
            && $item->currency === $data->currency;
    }
}
