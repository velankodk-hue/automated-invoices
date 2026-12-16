<?php

declare(strict_types=1);

namespace App\Blockers;

use App\Enums\BlockerKind;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\ItemBlocker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Raised blockers come from an answer outside the data (e-conomic's, the duplicate check), so
 * the engine never clears them: whoever raised one clears it, or a person overrides it. The
 * caller runs the engine afterwards, which counts them.
 */
final readonly class RaisedBlockers
{
    /**
     * Opens the blocker, or refreshes the open one of the same type and field.
     *
     * @param  array<string, string|int>  $params
     * @param  array<string, mixed>  $context  stored JSON
     */
    public function raise(BillableItem $item, BlockerType $type, ?string $field, string $messageKey, array $params = [], array $context = []): ItemBlocker
    {
        return DB::transaction(function () use ($item, $type, $field, $messageKey, $params, $context): ItemBlocker {
            $open = ItemBlocker::query()
                ->where('billable_item_id', $item->id)
                ->where('type', $type)
                ->where('kind', BlockerKind::Raised)
                ->whereNull('resolved_at')
                ->lockForUpdate()
                ->first();

            $values = [
                'message_key' => $messageKey,
                'message_params' => $params === [] ? null : $params,
                'context' => $context === [] ? null : $context,
            ];

            if ($open instanceof ItemBlocker) {
                $open->fill([...$values, 'field' => $field]);

                if ($open->isDirty()) {
                    $open->save();
                }

                return $open;
            }

            return ItemBlocker::query()->create([
                ...$values,
                'billable_item_id' => $item->id,
                'type' => $type,
                'kind' => BlockerKind::Raised,
                'field' => $field,
                'detected_at' => CarbonImmutable::now(),
            ]);
        });
    }

    /**
     * Resolves the open raised blockers of a type on these hires.
     *
     * @param  list<int>  $itemIds
     * @return list<int> the hires that had one
     */
    public function clear(array $itemIds, BlockerType $type, BlockerResolution $resolution, ?int $resolvedBy = null): array
    {
        if ($itemIds === []) {
            return [];
        }

        return DB::transaction(function () use ($itemIds, $type, $resolution, $resolvedBy): array {
            $open = ItemBlocker::query()
                ->whereIn('billable_item_id', $itemIds)
                ->where('type', $type)
                ->where('kind', BlockerKind::Raised)
                ->whereNull('resolved_at')
                ->lockForUpdate()
                ->get();

            foreach ($open as $blocker) {
                $blocker->forceFill([
                    'resolved_at' => CarbonImmutable::now(),
                    'resolved_by' => $resolvedBy,
                    'resolution' => $resolution,
                ])->save();
            }

            return array_values(array_unique($open->map(static fn (ItemBlocker $blocker): int => $blocker->billable_item_id)->all()));
        });
    }
}
