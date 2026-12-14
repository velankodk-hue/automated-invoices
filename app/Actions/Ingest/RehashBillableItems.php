<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Enums\RawRecordStatus;
use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Exceptions\SourceConfigurationException;
use App\Ingestion\SourceRegistry;
use App\Ingestion\Support\CanonicalItemHash;
use App\Models\BillableItem;
use App\Models\RawRecord;
use App\Models\Source;
use App\Support\PayloadHash;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes every item's data hashes (CanonicalItemHash) with the current transformer, so
 * a change to the hash, a transformer or a source's currency doesn't make the next run mark
 * every item updated (run `php artisan ingest:rehash` after such a change):
 * - data_hash from the payload the item holds;
 * - latest_data_hash from the newest record that reached the item (what the source sent
 *   last), or data_hash when there is none. A null latest hash stays null.
 * An item whose payload no longer transforms keeps a hash no transformed data can match,
 * so the next record for it is treated as a change, never silently as a duplicate.
 */
final readonly class RehashBillableItems
{
    /** Results that mean the record's data reached the item. */
    private const array REACHED_ITEM = [
        RawRecordStatus::Transformed,
        RawRecordStatus::Updated,
        RawRecordStatus::Duplicate,
        RawRecordStatus::ChangedAfterDraft,
        RawRecordStatus::Deferred,
    ];

    public function __construct(private SourceRegistry $registry) {}

    /**
     * @return array{rehashed: int, untransformable: int}
     */
    public function handle(): array
    {
        $counts = ['rehashed' => 0, 'untransformable' => 0];

        BillableItem::query()->select(['id'])->chunkById(200, function ($items) use (&$counts): void {
            foreach ($items as $item) {
                $transformed = DB::transaction(fn (): ?bool => $this->rehash($item->id));

                if ($transformed === true) {
                    $counts['rehashed']++;
                } elseif ($transformed === false) {
                    $counts['untransformable']++;
                }
            }
        });

        return $counts;
    }

    /**
     * @return bool|null whether the item's own payload transformed; null when the item is gone
     */
    private function rehash(int $itemId): ?bool
    {
        $item = BillableItem::query()->with('source')->lockForUpdate()->find($itemId);

        if (! $item instanceof BillableItem) {
            return null;
        }

        $data = $this->transform($item->source, $item->external_ref, $item->payload);
        $dataHash = $data instanceof BillableItemData ? CanonicalItemHash::of($data) : PayloadHash::of($item->payload);
        $latestHash = match (true) {
            $item->latest_data_hash === null => null,
            $data instanceof BillableItemData => $this->latestHash($item, $dataHash),
            default => $dataHash,
        };

        // Not an edit of the hire: updated_at stays as it was.
        $item->timestamps = false;
        $item->forceFill(['data_hash' => $dataHash, 'latest_data_hash' => $latestHash])->saveQuietly();

        return $data instanceof BillableItemData;
    }

    private function latestHash(BillableItem $item, string $dataHash): string
    {
        $latest = RawRecord::query()
            ->where('billable_item_id', $item->id)
            ->whereIn('status', self::REACHED_ITEM)
            ->latest('id')
            ->first(['id', 'source_id', 'external_ref', 'payload']);

        if (! $latest instanceof RawRecord) {
            return $dataHash;
        }

        $data = $this->transform($item->source, $item->external_ref, $latest->payload);

        return $data instanceof BillableItemData ? CanonicalItemHash::of($data) : $dataHash;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function transform(Source $source, string $externalRef, array $payload): ?BillableItemData
    {
        try {
            $transformer = $this->registry->transformerFor($source);
        } catch (SourceConfigurationException) {
            return null;
        }

        $record = new RawRecord(['source_id' => $source->id, 'external_ref' => $externalRef, 'payload' => $payload]);
        $record->setRelation('source', $source);

        return $transformer->transform($record)->item;
    }
}
