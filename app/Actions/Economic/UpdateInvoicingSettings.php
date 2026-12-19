<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Events\InvoicingSettingsUpdated;
use App\Jobs\QueueDraftsJob;
use App\Models\User;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Invoicing\HeadingTemplate;
use App\Settings\InvoicingSettings;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Settings → Invoicing defaults. Every e-conomic number must exist in e-conomic right now.
 */
final readonly class UpdateInvoicingSettings
{
    public function __construct(
        private InvoicingSettings $settings,
        private CheckInvoicingDefaults $checkInvoicingDefaults,
    ) {}

    /**
     * @param  array<string, mixed>  $input  the InvoicingSettings keys, with merchant_charge_rate as a percentage
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, array $input): void
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        /** @var array{default_layout_number: int|string, default_payment_terms_number: int|string, default_vat_zone_number: int|string, customer_group_number: int|string, product_international: string, product_domestic: string, product_merchant_charge: string, adhoc_customer_number: int|string, merchant_charge_rate: string, auto_link_customers: bool, auto_create_drafts?: bool, heading_template?: string|null, missed_run_alert_hours: int|string} $validated */
        $validated = Validator::make($input, [
            'default_layout_number' => ['required', 'integer', 'min:1'],
            'default_payment_terms_number' => ['required', 'integer', 'min:1'],
            'default_vat_zone_number' => ['required', 'integer', 'min:1'],
            'customer_group_number' => ['required', 'integer', 'min:1'],
            'product_international' => ['required', 'string', 'max:25'],
            'product_domestic' => ['required', 'string', 'max:25'],
            'product_merchant_charge' => ['required', 'string', 'max:25'],
            'adhoc_customer_number' => ['required', 'integer', 'min:1', 'max:999999999'],
            // A percentage with at most two decimals, so it converts to whole basis points.
            'merchant_charge_rate' => ['required', 'string', 'regex:/^\d{1,3}([.,]\d{1,2})?$/'],
            'auto_link_customers' => ['required', 'boolean'],
            // Left out: unchanged (callers that only edit the other defaults).
            'auto_create_drafts' => ['sometimes', 'boolean'],
            'heading_template' => ['sometimes', 'nullable', 'string', 'max:'.HeadingTemplate::MAX_LENGTH],
            'missed_run_alert_hours' => ['required', 'integer', 'min:1', 'max:168'],
        ], [
            'merchant_charge_rate.regex' => __('Enter a percentage such as 4 or 2.5.'),
        ])->validate();

        $basisPoints = Money::percentToBasisPoints($validated['merchant_charge_rate']);
        if ($basisPoints > 10_000) {
            throw ValidationException::withMessages(['merchant_charge_rate' => __('The rate can be at most 100%.')]);
        }

        $headingTemplate = array_key_exists('heading_template', $validated)
            ? trim((string) $validated['heading_template'])
            : $this->settings->heading_template;
        $headingProblems = HeadingTemplate::problems($headingTemplate);
        if ($headingProblems !== []) {
            throw ValidationException::withMessages(['heading_template' => $headingProblems]);
        }

        $new = [
            'default_layout_number' => (int) $validated['default_layout_number'],
            'default_payment_terms_number' => (int) $validated['default_payment_terms_number'],
            'default_vat_zone_number' => (int) $validated['default_vat_zone_number'],
            'customer_group_number' => (int) $validated['customer_group_number'],
            'product_international' => trim($validated['product_international']),
            'product_domestic' => trim($validated['product_domestic']),
            'product_merchant_charge' => trim($validated['product_merchant_charge']),
            'adhoc_customer_number' => (int) $validated['adhoc_customer_number'],
            'merchant_charge_rate_bps' => $basisPoints,
            'auto_link_customers' => (bool) $validated['auto_link_customers'],
            'auto_create_drafts' => (bool) ($validated['auto_create_drafts'] ?? $this->settings->auto_create_drafts),
            'heading_template' => $headingTemplate,
            'missed_run_alert_hours' => (int) $validated['missed_run_alert_hours'],
        ];

        try {
            $problems = $this->checkInvoicingDefaults->handle($new, freshCustomer: true);
        } catch (EconomicException $exception) {
            throw ValidationException::withMessages(['economic' => __('e-conomic could not be asked: :reason', ['reason' => $exception->getMessage()])]);
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        $old = $this->settings->toArray();
        $changed = array_keys(array_filter($new, static fn (int|string|bool $value, string $key): bool => ($old[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));

        if ($changed === []) {
            return;
        }

        $draftsTurnedOn = $new['auto_create_drafts'] && ($old['auto_create_drafts'] ?? false) !== true;
        $this->settings->fill($new)->save();

        Audit::record(AuditEvent::InvoicingSettingsChanged, properties: [
            'old' => array_intersect_key($old, array_flip($changed)),
            'new' => array_intersect_key($new, array_flip($changed)),
        ], causer: $actor, withCorrelationId: true);

        InvoicingSettingsUpdated::dispatch();

        if ($draftsTurnedOn) {
            // Hires that waited while the switch was off get their drafts now.
            QueueDraftsJob::dispatch();
        }
    }
}
