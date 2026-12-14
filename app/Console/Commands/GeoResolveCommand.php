<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Geo\ResolveItemCountries;
use App\Enums\TripScope;
use App\Models\BillableItem;
use App\Models\ItemLocation;
use App\Models\Source;
use App\Services\Geo\Data\ResolvedItem;
use App\Services\Geo\Data\ResolveSummary;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolves countries and trip scopes again and reports per hire. Without options it takes the
 * stale items: never resolved, or still unresolved. Run with --all after a resolver or
 * reference data change (CountryResolver::VERSION, CountryNames, postcodes).
 */
#[Description('Resolve the countries and trip scope of billable items and report them')]
#[Signature('geo:resolve {--item= : One item by external ref, e.g. H1699} {--source= : Only this source (key)} {--stale : Items never resolved or still unresolved (the default)} {--all : Every item}')]
final class GeoResolveCommand extends Command
{
    public function handle(ResolveItemCountries $resolveItemCountries): int
    {
        $query = BillableItem::query()->orderBy('id');
        $sourceKey = $this->option('source');

        if (is_string($sourceKey) && $sourceKey !== '') {
            $source = Source::query()->where('key', $sourceKey)->first();

            if (! $source instanceof Source) {
                $this->components->error(sprintf('Unknown source "%s".', $sourceKey));

                return self::FAILURE;
            }

            $query->where('source_id', $source->id);
        }

        $ref = $this->option('item');

        if (is_string($ref) && $ref !== '') {
            $query->where('external_ref', $ref);
        } elseif (! (bool) $this->option('all')) {
            $query->where(fn (Builder $query) => $query->whereNull('trip_scope_resolved_at')->orWhere('trip_scope', TripScope::Unresolved));
        }

        $ids = $query->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        if ($ids === []) {
            $this->components->info('No items to resolve.');

            return self::SUCCESS;
        }

        $summary = $resolveItemCountries->handle($ids);
        $this->report($summary);

        return self::SUCCESS;
    }

    private function report(ResolveSummary $summary): void
    {
        $this->table(['Ref', 'Route', 'Scope', 'Method', 'Changed'], array_map(static fn (ResolvedItem $item): array => [
            $item->externalRef,
            implode(' → ', $item->route),
            $item->scope->value,
            $item->method->value ?? '',
            $item->changed ? 'yes' : '',
        ], $summary->items));

        $this->components->twoColumnDetail('Domestic', (string) $summary->count(TripScope::Domestic));
        $this->components->twoColumnDetail('International', (string) $summary->count(TripScope::International));
        $this->components->twoColumnDetail('Unresolved', (string) $summary->count(TripScope::Unresolved));
        $this->components->twoColumnDetail('Changed', (string) $summary->changed());
        $this->components->twoColumnDetail('Skipped (draft created or in progress)', (string) $summary->skipped);

        $unresolved = ItemLocation::query()
            ->whereIn('billable_item_id', array_map(static fn (ResolvedItem $item): int => $item->itemId, $summary->items))
            ->where('is_placeholder', false)
            ->whereNull('country_code')
            ->selectRaw('address, count(distinct billable_item_id) as items')
            ->groupBy('address')
            ->orderBy('address')
            ->get();

        if ($unresolved->isEmpty()) {
            $this->components->info('No unresolved addresses.');

            return;
        }

        $this->components->warn('Unresolved addresses:');
        $this->table(['Address', 'Hires'], $unresolved->map(static fn (ItemLocation $row): array => [$row->address, (string) $row->getAttribute('items')])->all());
    }
}
