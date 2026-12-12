<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Economic\Data\LayoutData;
use App\Services\Economic\Data\PaymentTermsData;
use App\Services\Economic\Data\ProductData;
use App\Services\Economic\Data\VatZoneData;
use App\Services\Economic\EconomicReferenceData;
use App\Services\Economic\Exceptions\EconomicException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Prints the numbers needed for Settings → Invoicing defaults.
 */
#[Description('List e-conomic layouts, payment terms, VAT zones and products')]
#[Signature('economic:reference {--refresh : Forget the cached lists first}')]
final class EconomicReferenceCommand extends Command
{
    public function handle(EconomicReferenceData $reference): int
    {
        try {
            if ((bool) $this->option('refresh')) {
                $reference->refresh();
            }

            $this->components->twoColumnDetail('<fg=gray>Layouts</>');
            $this->table(['Number', 'Name'], array_map(fn (LayoutData $layout): array => [$layout->number, $layout->name], $reference->layouts()));

            $this->components->twoColumnDetail('<fg=gray>Payment terms</>');
            $this->table(['Number', 'Name', 'Type', 'Days'], array_map(
                fn (PaymentTermsData $terms): array => [$terms->number, $terms->name, $terms->type, $terms->daysOfCredit ?? ''],
                $reference->paymentTerms(),
            ));

            $this->components->twoColumnDetail('<fg=gray>VAT zones</>');
            $this->table(['Number', 'Name'], array_map(fn (VatZoneData $zone): array => [$zone->number, $zone->name], $reference->vatZones()));

            $this->components->twoColumnDetail('<fg=gray>Products</>');
            $this->table(['Number', 'Name', 'Barred'], array_map(
                fn (ProductData $product): array => [$product->productNumber, $product->name, $product->barred ? 'yes' : ''],
                $reference->products(),
            ));
        } catch (EconomicException $exception) {
            $this->components->error(sprintf('e-conomic call failed (%s): %s', class_basename($exception), $exception->getMessage()));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
