<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Economic\CheckInvoicingDefaults;
use App\Actions\Economic\RefreshEconomicReferenceData;
use App\Actions\Economic\UpdateInvoicingSettings;
use App\Enums\Permission;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
use App\Services\Economic\Data\LayoutData;
use App\Services\Economic\Data\PaymentTermsData;
use App\Services\Economic\Data\ProductData;
use App\Services\Economic\Data\VatZoneData;
use App\Services\Economic\EconomicReferenceData;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Support\CredentialsResolver;
use App\Settings\InvoicingSettings;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Settings → Invoicing defaults. Dropdowns come from e-conomic's live reference data, and
 * saved values that no longer exist there are flagged on the field.
 */
final class InvoicingDefaults extends Component
{
    use DispatchesToasts;

    public string $layout = '';

    public string $paymentTerms = '';

    public string $vatZone = '';

    public string $productInternational = '';

    public string $productDomestic = '';

    public string $productMerchantCharge = '';

    public string $adhocCustomerNumber = '';

    public string $merchantChargeRate = '';

    public bool $autoLinkCustomers = true;

    public string $missedRunAlertHours = '';

    public function mount(InvoicingSettings $settings, CredentialsResolver $resolver, CheckInvoicingDefaults $checkInvoicingDefaults): void
    {
        $this->authorize(Permission::SettingsManage->value);

        $this->layout = (string) $settings->default_layout_number;
        $this->paymentTerms = (string) $settings->default_payment_terms_number;
        $this->vatZone = (string) $settings->default_vat_zone_number;
        $this->productInternational = $settings->product_international;
        $this->productDomestic = $settings->product_domestic;
        $this->productMerchantCharge = $settings->product_merchant_charge;
        $this->adhocCustomerNumber = (string) $settings->adhoc_customer_number;
        $this->merchantChargeRate = Money::basisPointsToPercent($settings->merchant_charge_rate_bps);
        $this->autoLinkCustomers = $settings->auto_link_customers;
        $this->missedRunAlertHours = (string) $settings->missed_run_alert_hours;

        if ($resolver->isConfigured()) {
            $this->flagStaleValues($checkInvoicingDefaults, $settings);
        }
    }

    public function save(UpdateInvoicingSettings $updateInvoicingSettings): void
    {
        $this->resetErrorBag();
        $this->authorize(Permission::SettingsManage->value);

        $updateInvoicingSettings->handle($this->actor(), [
            'default_layout_number' => $this->layout,
            'default_payment_terms_number' => $this->paymentTerms,
            'default_vat_zone_number' => $this->vatZone,
            'product_international' => $this->productInternational,
            'product_domestic' => $this->productDomestic,
            'product_merchant_charge' => $this->productMerchantCharge,
            'adhoc_customer_number' => $this->adhocCustomerNumber,
            'merchant_charge_rate' => $this->merchantChargeRate,
            'auto_link_customers' => $this->autoLinkCustomers,
            'missed_run_alert_hours' => $this->missedRunAlertHours,
        ]);

        $this->toast(__('Invoicing defaults saved.'));
    }

    public function refreshReferenceData(RefreshEconomicReferenceData $refreshEconomicReferenceData, InvoicingSettings $settings, CheckInvoicingDefaults $checkInvoicingDefaults): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $this->resetErrorBag();

        $refreshEconomicReferenceData->handle($this->actor());
        unset($this->reference);

        $this->flagStaleValues($checkInvoicingDefaults, $settings);
        $this->toast(__('Reference data refreshed from e-conomic.'));
    }

    /**
     * Dropdown options (value => label) from e-conomic.
     *
     * @return array{layouts: array<int, string>, paymentTerms: array<int, string>, vatZones: array<int, string>, products: array<string, string>}
     *
     * @throws EconomicException
     */
    #[Computed]
    public function reference(): array
    {
        $data = app(EconomicReferenceData::class);

        return [
            'layouts' => collect($data->layouts())->mapWithKeys(fn (LayoutData $item): array => [$item->number => $item->number.' · '.$item->name])->all(),
            'paymentTerms' => collect($data->paymentTerms())->mapWithKeys(fn (PaymentTermsData $item): array => [$item->number => $item->number.' · '.$item->name])->all(),
            'vatZones' => collect($data->vatZones())->mapWithKeys(fn (VatZoneData $item): array => [$item->number => $item->number.' · '.$item->name])->all(),
            'products' => collect($data->products())
                ->reject(fn (ProductData $item): bool => $item->barred)
                ->mapWithKeys(fn (ProductData $item): array => [$item->productNumber => $item->productNumber.' · '.$item->name])
                ->all(),
        ];
    }

    public function render(CredentialsResolver $resolver): View
    {
        $connected = $resolver->isConfigured();
        $reference = null;
        $loadError = null;

        if ($connected) {
            try {
                $reference = $this->withCurrentValues($this->reference());
            } catch (EconomicException $exception) {
                $loadError = $exception->getMessage();
            }
        }

        return view('livewire.settings.invoicing-defaults', [
            'connected' => $connected,
            'reference' => $reference,
            'loadError' => $loadError,
        ]);
    }

    /**
     * A saved value missing from e-conomic stays selectable, marked, so the field shows what
     * is saved instead of silently jumping to another option.
     *
     * @param  array{layouts: array<int, string>, paymentTerms: array<int, string>, vatZones: array<int, string>, products: array<string, string>}  $reference
     * @return array{layouts: array<int|string, string>, paymentTerms: array<int|string, string>, vatZones: array<int|string, string>, products: array<int|string, string>}
     */
    private function withCurrentValues(array $reference): array
    {
        $current = [
            'layouts' => [$this->layout],
            'paymentTerms' => [$this->paymentTerms],
            'vatZones' => [$this->vatZone],
            'products' => [$this->productInternational, $this->productDomestic, $this->productMerchantCharge],
        ];

        foreach ($current as $list => $values) {
            foreach ($values as $value) {
                if ($value !== '' && ! array_key_exists($value, $reference[$list])) {
                    $reference[$list][$value] = __(':value (not in e-conomic)', ['value' => $value]);
                }
            }
        }

        return $reference;
    }

    private function flagStaleValues(CheckInvoicingDefaults $checkInvoicingDefaults, InvoicingSettings $settings): void
    {
        try {
            $problems = $checkInvoicingDefaults->handle($settings->toArray());
        } catch (EconomicException) {
            // render() shows why e-conomic couldn't be read.
            return;
        }

        foreach ($problems as $field => $message) {
            $this->addError($field, $message);
        }
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
