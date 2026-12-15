<?php

declare(strict_types=1);

namespace App\Blockers\Data;

use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\MerchantChargeDecision;
use App\Models\Source;
use App\Settings\InvoicingSettings;
use Illuminate\Database\Eloquent\Collection;

/**
 * Everything the rules read, loaded once per batch of items: rules never query. The items
 * themselves come with their client and locations eager-loaded.
 */
final readonly class EvaluationContext
{
    /**
     * @param  array<int, Source>  $sources  by id
     * @param  array<int, CustomerMapping>  $mappings  active mappings on the current agreement, by source client id
     * @param  array<string, MerchantChargeDecision>  $decisions  by "source id:external ref"
     */
    public function __construct(
        public ?EconomicAgreement $agreement,
        public InvoicingSettings $settings,
        public array $sources,
        public array $mappings,
        public array $decisions,
    ) {}

    /**
     * @param  Collection<int, BillableItem>  $items  with sourceClient and locations loaded
     */
    public static function for(Collection $items): self
    {
        $agreement = EconomicAgreement::current();
        $clientIds = $items->pluck('source_client_id')->unique()->values()->all();

        $mappings = ! $agreement instanceof EconomicAgreement || $clientIds === [] ? [] : CustomerMapping::query()
            ->where('economic_agreement_id', $agreement->id)
            ->whereNull('invalidated_at')
            ->whereIn('source_client_id', $clientIds)
            ->get()
            ->keyBy('source_client_id')
            ->all();

        $decisions = [];

        if ($items->isNotEmpty()) {
            $query = MerchantChargeDecision::query();

            foreach ($items->groupBy('source_id') as $sourceId => $sourceItems) {
                $query->orWhere(fn ($where) => $where->where('source_id', $sourceId)->whereIn('external_ref', $sourceItems->pluck('external_ref')->all()));
            }

            foreach ($query->get() as $decision) {
                $decisions[self::decisionKey($decision->source_id, $decision->external_ref)] = $decision;
            }
        }

        return new self(
            agreement: $agreement,
            settings: app(InvoicingSettings::class),
            sources: Source::query()->whereIn('id', $items->pluck('source_id')->unique()->values()->all())->get()->keyBy('id')->all(),
            mappings: $mappings,
            decisions: $decisions,
        );
    }

    public static function decisionKey(int $sourceId, string $externalRef): string
    {
        // Refs compare without case, as RecordMerchantChargeDecision stores them upper-case.
        return $sourceId.':'.mb_strtoupper($externalRef);
    }

    public function source(BillableItem $item): Source
    {
        return $this->sources[$item->source_id] ?? $item->source;
    }

    public function mapping(BillableItem $item): ?CustomerMapping
    {
        return $this->mappings[$item->source_client_id] ?? null;
    }

    public function decision(BillableItem $item): ?MerchantChargeDecision
    {
        return $this->decisions[self::decisionKey($item->source_id, $item->external_ref)] ?? null;
    }
}
