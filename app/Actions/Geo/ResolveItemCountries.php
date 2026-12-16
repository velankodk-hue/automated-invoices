<?php

declare(strict_types=1);

namespace App\Actions\Geo;

use App\Actions\Duplicates\QueueDuplicateChecks;
use App\Blockers\BlockerEngine;
use App\Enums\ItemStatus;
use App\Events\TripScopeChanged;
use App\Models\BillableItem;
use App\Models\CityCountry;
use App\Models\ItemLocation;
use App\Services\Geo\CountryResolver;
use App\Services\Geo\Data\Resolution;
use App\Services\Geo\Data\ResolvedItem;
use App\Services\Geo\Data\ResolveSummary;
use App\Services\Geo\TripScopeResolver;
use App\Support\TextNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gives every location of the items a country (or leaves it unresolved) and every item a trip
 * scope. Works in chunks: per chunk one transaction with the items locked, one resolver call
 * for all their addresses, and grouped updates, so the number of queries doesn't grow with the
 * number of items. Items with a draft (being) created keep their scope: the draft's product
 * depends on it. Locations pinned for one hire keep their country.
 *
 * After each chunk commits, the blocker engine checks the chunk's items: ingest, a route
 * change and every scope change (TripScopeChanged) all pass through here, so a hire is only
 * ever checked once its countries are known.
 */
final readonly class ResolveItemCountries
{
    public const int CHUNK = 200;

    private const int ATTEMPTS = 3;

    public function __construct(
        private CountryResolver $countryResolver,
        private TripScopeResolver $tripScopeResolver,
        private BlockerEngine $blockerEngine,
        private QueueDuplicateChecks $queueDuplicateChecks,
    ) {}

    /**
     * @param  iterable<int>  $itemIds
     */
    public function handle(iterable $itemIds): ResolveSummary
    {
        $summary = new ResolveSummary([], 0);
        $ids = array_values(array_unique([...$itemIds]));

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            // Retried on a deadlock: parallel jobs may write the same new cache rows.
            $result = DB::transaction(fn (): ResolveSummary => $this->resolveChunk($chunk), self::ATTEMPTS);
            $summary = $summary->merge($result);
            $resolvedIds = array_map(static fn (ResolvedItem $item): int => $item->itemId, $result->items);
            $this->blockerEngine->evaluate($resolvedIds);
            // The engine waits for these inside the source's duplicate-check window.
            $this->queueDuplicateChecks->handle($resolvedIds);
        }

        return $summary;
    }

    /**
     * @param  list<int>  $ids
     */
    private function resolveChunk(array $ids): ResolveSummary
    {
        /** @var Collection<int, BillableItem> $items */
        $items = BillableItem::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->with(['locations' => fn ($query) => $query->orderBy('sequence')])
            ->get();

        $skipped = $items->filter(static fn (BillableItem $item): bool => in_array($item->status, [ItemStatus::CreatingDraft, ItemStatus::DraftCreated], true));
        $items = $items->diffKeys($skipped);

        if ($items->isEmpty()) {
            return new ResolveSummary([], $skipped->count());
        }

        $addresses = $items->flatMap(static fn (BillableItem $item) => $item->locations->reject(static fn (ItemLocation $location): bool => $location->is_placeholder || $location->country_pinned)->pluck('address'))->all();
        $resolutions = $this->countryResolver->resolveMany($addresses);
        $cities = $this->cityCountries($items);

        $now = CarbonImmutable::now();
        $locationUpdates = [];
        $itemUpdates = [];
        $resolved = [];

        foreach ($items as $item) {
            $result = $this->tripScopeResolver->decide(
                $item->locations,
                $resolutions,
                $item->source_city === null ? null : ($cities[$item->source_id][TextNormalizer::normalize($item->source_city)] ?? null),
            );

            foreach ($item->locations as $location) {
                if ($location->country_pinned) {
                    continue;
                }

                $resolution = $result->locations[$location->id] ?? Resolution::unresolved();

                if ($location->country_code !== $resolution->countryCode || $location->country_method !== $resolution->method || $location->country_confidence !== ($resolution->isResolved() ? $resolution->confidence : null)) {
                    $key = implode('|', [$resolution->countryCode, $resolution->method?->value, $resolution->isResolved() ? $resolution->confidence : '']);
                    $locationUpdates[$key]['values'] = [
                        'country_code' => $resolution->countryCode,
                        'country_method' => $resolution->method?->value,
                        'country_confidence' => $resolution->isResolved() ? $resolution->confidence : null,
                    ];
                    $locationUpdates[$key]['ids'][] = $location->id;
                }
            }

            $from = $item->trip_scope;

            if ($from !== $result->scope || $item->trip_scope_method !== $result->method) {
                $key = $result->scope->value.'|'.$result->method?->value;
                $itemUpdates[$key]['values'] = ['trip_scope' => $result->scope->value, 'trip_scope_method' => $result->method?->value];
                $itemUpdates[$key]['ids'][] = $item->id;
            }

            $item->forceFill(['trip_scope' => $result->scope, 'trip_scope_method' => $result->method, 'trip_scope_resolved_at' => $now])->syncOriginal();

            $resolved[] = new ResolvedItem(
                $item->id,
                $item->external_ref,
                $result->scope,
                $result->method,
                array_values($item->locations->map(static fn (ItemLocation $location): string => $location->is_placeholder
                    ? ResolvedItem::PLACEHOLDER
                    : ($result->locations[$location->id]->countryCode ?? ResolvedItem::UNRESOLVED))->all()),
                $from !== $result->scope,
            );

            if ($from !== $result->scope) {
                TripScopeChanged::dispatch($item, $from, $result->scope);
            }
        }

        foreach ($locationUpdates as $update) {
            ItemLocation::query()->whereIn('id', $update['ids'])->update($update['values']);
        }

        $stamp = $now->format('Y-m-d H:i:s.u');

        foreach ($itemUpdates as $update) {
            BillableItem::query()->whereIn('id', $update['ids'])->toBase()->update([...$update['values'], 'updated_at' => $stamp]);
        }

        // Every item was checked, changed or not; only a changed one counts as updated.
        BillableItem::query()->whereIn('id', $items->modelKeys())->toBase()->update(['trip_scope_resolved_at' => $stamp]);

        return new ResolveSummary($resolved, $skipped->count());
    }

    /**
     * @param  Collection<int, BillableItem>  $items
     * @return array<int, array<string, string>> source id => normalised city => country
     */
    private function cityCountries(Collection $items): array
    {
        $map = [];

        CityCountry::query()
            ->whereIn('source_id', $items->pluck('source_id')->unique()->all())
            ->get(['source_id', 'city_normalized', 'country_code'])
            ->each(static function (CityCountry $city) use (&$map): void {
                $map[$city->source_id][$city->city_normalized] = $city->country_code;
            });

        return $map;
    }
}
