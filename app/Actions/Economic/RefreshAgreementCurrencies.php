<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Events\EconomicConnectionChanged;
use App\Models\EconomicAgreement;
use App\Services\Economic\Data\CurrencyData;
use App\Services\Economic\Resources\CurrenciesApi;

/**
 * Stores the agreement's enabled currencies on the agreement row, so the currency rule reads a
 * list that never expires. Runs on connect, on "Refresh from e-conomic" and daily; a changed
 * list re-checks every open hire.
 */
final readonly class RefreshAgreementCurrencies
{
    public function __construct(private CurrenciesApi $currencies) {}

    /**
     * @return list<string> the stored codes
     */
    public function handle(EconomicAgreement $agreement): array
    {
        $codes = array_values(array_unique(array_map(static fn (CurrencyData $currency): string => strtoupper($currency->code), $this->currencies->all())));
        sort($codes);
        $changed = $agreement->currencies !== $codes;

        $agreement->forceFill(['currencies' => $codes, 'currencies_refreshed_at' => now()])->save();

        if ($changed) {
            EconomicConnectionChanged::dispatch('currencies');
        }

        return $codes;
    }
}
