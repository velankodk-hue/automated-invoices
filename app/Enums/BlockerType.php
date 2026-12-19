<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;
use App\Support\Concerns\HasValues;
use Illuminate\Support\Facades\Gate;

/**
 * The blocker rules of application-spec §1.5. Each type knows how it is created (kind),
 * where the sheet shows it (group, severity) and who may fix it (permission).
 */
enum BlockerType: string
{
    use HasValues;

    case EconomicConnectionFailed = 'economic_connection_failed';
    case SettingsIncomplete = 'settings_incomplete';
    case BeforeCutOver = 'before_cut_over';
    case StatusNotImportable = 'status_not_importable';
    case AmountInvalid = 'amount_invalid';
    case CurrencyNotEnabled = 'currency_not_enabled';
    case CustomerNotLinked = 'customer_not_linked';
    case AdhocRecipientMissing = 'adhoc_recipient_missing';
    case TripScopeUnresolved = 'trip_scope_unresolved';
    case MerchantChargeUnanswered = 'merchant_charge_unanswered';
    case CustomerInvalidInEconomic = 'customer_invalid_in_economic';
    case PossibleDuplicateInvoice = 'possible_duplicate_invoice';
    case EconomicRejected = 'economic_rejected';

    public function kind(): BlockerKind
    {
        return match ($this) {
            self::CustomerInvalidInEconomic,
            self::PossibleDuplicateInvoice,
            self::EconomicRejected => BlockerKind::Raised,
            default => BlockerKind::Computed,
        };
    }

    /**
     * Cut-over, importable status and duplicates decide whether the hire is invoiced at all,
     * so they sit with the system problems at the top of the sheet.
     */
    public function group(): BlockerGroup
    {
        return match ($this) {
            self::EconomicConnectionFailed,
            self::SettingsIncomplete,
            self::CurrencyNotEnabled,
            self::EconomicRejected,
            self::BeforeCutOver,
            self::StatusNotImportable,
            self::PossibleDuplicateInvoice => BlockerGroup::System,
            self::CustomerNotLinked,
            self::CustomerInvalidInEconomic,
            self::AdhocRecipientMissing => BlockerGroup::Customer,
            self::TripScopeUnresolved => BlockerGroup::Product,
            self::MerchantChargeUnanswered => BlockerGroup::Pricing,
            self::AmountInvalid => BlockerGroup::Amount,
        };
    }

    /**
     * The permission that enables the fix. Where the spec names two, this is the main one:
     * creating a customer and the super-admin duplicate override are checked in their policies.
     */
    public function permission(): Permission
    {
        return match ($this) {
            self::EconomicConnectionFailed,
            self::SettingsIncomplete,
            self::CurrencyNotEnabled => Permission::SettingsManage,
            self::BeforeCutOver,
            self::StatusNotImportable,
            self::AmountInvalid,
            self::PossibleDuplicateInvoice => Permission::ItemsExclude,
            self::CustomerNotLinked,
            self::CustomerInvalidInEconomic => Permission::CustomersLink,
            self::AdhocRecipientMissing => Permission::ItemsEdit,
            self::TripScopeUnresolved => Permission::BlockersResolveProduct,
            self::MerchantChargeUnanswered => Permission::BlockersResolveMerchantCharge,
            self::EconomicRejected => Permission::InvoicesRetry,
        };
    }

    /**
     * Whether the user may use this blocker's fix. Raised blockers need a super admin, except
     * rule 11 (fixed by relinking) and rule 13 (fixed by Retry), which need their own permission.
     */
    public function canBeFixedBy(User $user): bool
    {
        if ($this->kind() === BlockerKind::Raised && ! in_array($this, [self::CustomerInvalidInEconomic, self::EconomicRejected], true)) {
            return $user->isSuperAdmin();
        }

        return Gate::forUser($user)->allows($this->permission()->value);
    }

    /**
     * Sort weight, lower first: the group's position, then the rule's number in §1.5.
     */
    public function severity(): int
    {
        $ruleNumber = array_search($this, self::cases(), true) + 1;

        return $this->group()->order() * 100 + $ruleNumber;
    }

    /** Translation key (an English sentence in lang/*.json). */
    public function labelKey(): string
    {
        return match ($this) {
            self::EconomicConnectionFailed => 'e-conomic connection failed',
            self::SettingsIncomplete => 'Settings incomplete',
            self::BeforeCutOver => 'Before the cut-over date',
            self::StatusNotImportable => 'Status not importable',
            self::AmountInvalid => 'Amount missing or zero',
            self::CurrencyNotEnabled => 'Currency not enabled in e-conomic',
            self::CustomerNotLinked => 'Client not linked',
            self::AdhocRecipientMissing => 'Ad hoc recipient missing',
            self::TripScopeUnresolved => 'Country unresolved',
            self::MerchantChargeUnanswered => 'Payment link unanswered',
            self::CustomerInvalidInEconomic => 'Customer invalid in e-conomic',
            self::PossibleDuplicateInvoice => 'Possible duplicate invoice',
            self::EconomicRejected => 'Rejected by e-conomic',
        };
    }

    public function label(): string
    {
        return __($this->labelKey());
    }
}
