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
use Illuminate\Database\Eloquent\Builder;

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

    private const int SCAN_CHUNK = 1000;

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
     * Items with a real location whose result an alias can change: unresolved, found by an
     * alias, or found by a weak country name (an alias wins over one), and containing the
     * alias's words.
     *
     * The match runs in PHP over that already narrow set: an SQL LIKE can't fold "æ" to "ae"
     * or "ß" to "ss" the way MatchText does, so "Næstved" would never match "naestved".
     *
     * @return list<int>
     */
    public static function forAlias(string $alias): array
    {
        $alias = MatchText::of($alias);

        if ($alias === '') {
            return [];
        }

        $itemIds = [];

        ItemLocation::query()
            ->where('is_placeholder', false)
            ->where(fn (Builder $query) => $query
                ->whereNull('country_code')
                ->orWhere('country_method', ResolutionMethod::Alias)
                ->orWhere(fn (Builder $weak) => $weak
                    ->where('country_method', ResolutionMethod::CountryName)
                    ->where('country_confidence', '<=', CountryResolver::CONFIDENCE_COUNTRY_NAME_WEAK)))
            ->select(['id', 'billable_item_id', 'address'])
            ->lazyById(self::SCAN_CHUNK)
            ->each(static function (ItemLocation $location) use ($alias, &$itemIds): void {
                if (MatchText::containsWords(MatchText::of($location->address), $alias)) {
                    $itemIds[] = $location->billable_item_id;
                }
            });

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
            ->where(fn (Builder $query) => $query->where('trip_scope_method', TripScopeMethod::CityFallback)->orWhere('trip_scope', TripScope::Unresolved))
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
