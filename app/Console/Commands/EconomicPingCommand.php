<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Resources\CurrenciesApi;
use App\Services\Economic\Resources\CustomerGroupsApi;
use App\Services\Economic\Resources\LayoutsApi;
use App\Services\Economic\Resources\PaymentTermsApi;
use App\Services\Economic\Resources\ProductsApi;
use App\Services\Economic\Resources\SelfApi;
use App\Services\Economic\Resources\VatZonesApi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Proves the connection end to end: GET /self plus every reference list, uncached.
 */
#[Description('Check the e-conomic connection and count the reference data')]
#[Signature('economic:ping')]
final class EconomicPingCommand extends Command
{
    public function handle(
        SelfApi $self,
        LayoutsApi $layouts,
        PaymentTermsApi $paymentTerms,
        VatZonesApi $vatZones,
        ProductsApi $products,
        CurrenciesApi $currencies,
        CustomerGroupsApi $customerGroups,
    ): int {
        try {
            $agreement = $self->get();

            $this->components->info(sprintf('Connected to agreement %d: %s', $agreement->agreementNumber, $agreement->companyName));

            $this->table(['Reference data', 'Count'], [
                ['Layouts', count($layouts->all())],
                ['Payment terms', count($paymentTerms->all())],
                ['VAT zones', count($vatZones->all())],
                ['Products', count($products->all())],
                ['Currencies', count($currencies->all())],
                ['Customer groups', count($customerGroups->all())],
            ]);
        } catch (EconomicException $exception) {
            $this->components->error(sprintf('e-conomic call failed (%s): %s', class_basename($exception), $exception->getMessage()));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
