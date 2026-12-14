<?php

declare(strict_types=1);

namespace App\Services\Geo;

use App\Enums\ItemStatus;
use App\Enums\ResolutionMethod;
use App\Enums\TripScope;
use App\Enums\TripScopeMethod;
use App\Models\BillableItem;
use App\Models\ItemLocation;
use App\Support\MatchText;
use App\Support\TextNormalizer;

/**
 * Which items an Addresses edit can change, so only those are resolved again. Items with a
 * draft (being) created are left out: their scope is fixed.
 */
final class AffectedItems
{
    /** Hires still on their way to a draft: the ones "in open hires" in Settings → Addresses. */
    public const array OPEN_STATUSES = [ItemStatus::Received, ItemStatus::Blocked, ItemStatus::Queued, ItemStatus::Failed];

    /** Whose scope can still change: open, or excluded (an exclusion can be undone). */
    public const array RESOLVABLE_STATUSES = [...self::OPEN_STATUSES, ItemStatus::Excluded];

    /**
     * Items with a location at this address.
     *
     * @return list<int>
     */
    public static function forAddressHash(string $hash): array
    {
        return self::ids(ItemLocation::query()->where('address_hash', $hash)->pluck('billable_item_id')->all());
    }

    /**
     * Items with a real location whose result an alias can change: unresolved, or found by an
     * alias, and containing the alias's words.
     *
     * @return list<int>
     */
    public static function forAlias(string $alias): array
    {
        $alias = MatchText::of($alias);

        if ($alias === '') {
            return [];
        }

        // The longest word narrows the scan in SQL (the column's collation ignores case and
        // accents); the whole-word check is done here.
        $words = explode(' ', $alias);
        usort($words, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $words[0]).'%';

        $itemIds = ItemLocation::query()
            ->where('is_placeholder', false)
            ->where(fn ($query) => $query->whereNull('country_code')->orWhere('country_method', ResolutionMethod::Alias))
            ->whereLike('address', $like)
            ->get(['billable_item_id', 'address'])
            ->filter(static fn (ItemLocation $location): bool => MatchText::containsWords(MatchText::of($location->address), $alias))
            ->pluck('billable_item_id')
            ->all();

        return self::ids($itemIds);
    }

    /**
     * Items of the source in that city whose scope came, or could come, from the city fallback.
     *
     * @return list<int>
     */
    public static function forCity(int $sourceId, string $city): array
    {
        $city = TextNormalizer::normalize($city);

        $itemIds = BillableItem::query()
            ->where('source_id', $sourceId)
            ->whereNotNull('source_city')
            ->where(fn ($query) => $query->where('trip_scope_method', TripScopeMethod::CityFallback)->orWhere('trip_scope', TripScope::Unresolved))
            ->get(['id', 'source_city'])
            ->filter(static fn (BillableItem $item): bool => TextNormalizer::normalize((string) $item->source_city) === $city)
            ->pluck('id')
            ->all();

        return self::ids($itemIds);
    }

    /**
     * @param  array<array-key, mixed>  $itemIds
     * @return list<int>
     */
    private static function ids(array $itemIds): array
    {
        $ids = array_values(array_unique(array_map(static fn (mixed $id): int => (int) $id, $itemIds)));

        if ($ids === []) {
            return [];
        }

        return array_values(BillableItem::query()
            ->whereIn('id', $ids)
            ->whereIn('status', self::RESOLVABLE_STATUSES)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }
}
