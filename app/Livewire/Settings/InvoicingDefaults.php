<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Economic\CheckInvoicingDefaults;
use App\Actions\Economic\LoadInvoicingReferenceOptions;
use App\Actions\Economic\RefreshEconomicReferenceData;
use App\Actions\Economic\UpdateInvoicingSettings;
use App\Enums\Permission;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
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

    /** The lists the form's dropdowns need; when all are cached the tab renders without waiting. */
    public const array REFERENCE_LISTS = ['layouts', 'payment-terms', 'vat-zones', 'customer-groups', 'products'];

    public string $layout = '';

    public string $paymentTerms = '';

    public string $vatZone = '';

    public string $customerGroup = '';

    public string $productInternational = '';

    public string $productDomestic = '';

    public string $productMerchantCharge = '';

    public string $adhocCustomerNumber = '';

    public string $merchantChargeRate = '';

    public bool $autoLinkCustomers = true;

    public string $missedRunAlertHours = '';

    public bool $autoCreateDrafts = false;

    public string $headingTemplate = '';

    /** Whether the saved values were checked against e-conomic (wire:init, after the first render). */
    public bool $checked = false;

    /**
     * Reads only the saved settings: nothing here may wait for e-conomic (checkDefaults() does that).
     */
    public function mount(InvoicingSettings $settings): void
    {
        $this->authorize(Permission::SettingsManage->value);

        $this->layout = (string) $settings->default_layout_number;
        $this->paymentTerms = (string) $settings->default_payment_terms_number;
        $this->vatZone = (string) $settings->default_vat_zone_number;
        $this->customerGroup = (string) $settings->customer_group_number;
        $this->productInternational = $settings->product_international;
        $this->productDomestic = $settings->product_domestic;
        $this->productMerchantCharge = $settings->product_merchant_charge;
        $this->adhocCustomerNumber = (string) $settings->adhoc_customer_number;
        $this->merchantChargeRate = Money::basisPointsToPercent($settings->merchant_charge_rate_bps);
        $this->autoLinkCustomers = $settings->auto_link_customers;
        $this->missedRunAlertHours = (string) $settings->missed_run_alert_hours;
        $this->autoCreateDrafts = $settings->auto_create_drafts;
        $this->headingTemplate = $settings->heading_template;
    }

    /**
     * Flags saved values that no longer exist in e-conomic. Runs right after the first render
     * (wire:init), so the tab never waits for it; everything it reads is cached per agreement.
     */
    public function checkDefaults(InvoicingSettings $settings, CredentialsResolver $resolver, CheckInvoicingDefaults $checkInvoicingDefaults): void
    {
        $this->authorize(Permission::SettingsManage->value);

        if ($resolver->isConfigured()) {
            $this->flagStaleValues($checkInvoicingDefaults, $settings);
        }

        $this->checked = true;
    }

    public function placeholder(): View
    {
        return view('livewire.settings.invoicing-defaults-placeholder');
    }

    public function save(UpdateInvoicingSettings $updateInvoicingSettings): void
    {
        $this->resetErrorBag();
        $this->authorize(Permission::SettingsManage->value);

        $updateInvoicingSettings->handle($this->actor(), [
            'default_layout_number' => $this->layout,
            'default_payment_terms_number' => $this->paymentTerms,
            'default_vat_zone_number' => $this->vatZone,
            'customer_group_number' => $this->customerGroup,
            'product_international' => $this->productInternational,
            'product_domestic' => $this->productDomestic,
            'product_merchant_charge' => $this->productMerchantCharge,
            'adhoc_customer_number' => $this->adhocCustomerNumber,
            'merchant_charge_rate' => $this->merchantChargeRate,
            'auto_link_customers' => $this->autoLinkCustomers,
            'missed_run_alert_hours' => $this->missedRunAlertHours,
            'auto_create_drafts' => $this->autoCreateDrafts,
            'heading_template' => $this->headingTemplate,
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
        $this->checked = true;
        $this->toast(__('Reference data refreshed from e-conomic.'));
    }

    /**
     * @return array{layouts: array<int, string>, paymentTerms: array<int, string>, vatZones: array<int, string>, customerGroups: array<int, string>, products: array<string, string>}
     *
     * @throws EconomicException
     */
    #[Computed]
    public function reference(): array
    {
        return app(LoadInvoicingReferenceOptions::class)->handle();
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
     * @param  array{layouts: array<int, string>, paymentTerms: array<int, string>, vatZones: array<int, string>, customerGroups: array<int, string>, products: array<string, string>}  $reference
     * @return array{layouts: array<int|string, string>, paymentTerms: array<int|string, string>, vatZones: array<int|string, string>, customerGroups: array<int|string, string>, products: array<int|string, string>}
     */
    private function withCurrentValues(array $reference): array
    {
        $current = [
            'layouts' => [$this->layout],
            'paymentTerms' => [$this->paymentTerms],
            'vatZones' => [$this->vatZone],
            'customerGroups' => [$this->customerGroup],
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

        $properties = [
            'default_layout_number' => 'layout',
            'default_payment_terms_number' => 'paymentTerms',
            'default_vat_zone_number' => 'vatZone',
            'customer_group_number' => 'customerGroup',
            'product_international' => 'productInternational',
            'product_domestic' => 'productDomestic',
            'product_merchant_charge' => 'productMerchantCharge',
            'adhoc_customer_number' => 'adhocCustomerNumber',
        ];
        $saved = $settings->toArray();

        foreach ($problems as $field => $message) {
            // The check reads the saved values; a field the user already changed isn't about them any more.
            $property = $properties[$field] ?? null;
            if ($property !== null && $this->{$property} !== (string) ($saved[$field] ?? '')) {
                continue;
            }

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
