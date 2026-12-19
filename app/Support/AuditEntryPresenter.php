<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Models\AddressCountryCache;
use App\Models\BillableItem;
use App\Models\CityCountry;
use App\Models\EconomicAgreement;
use App\Models\MerchantChargeDecision;
use App\Models\PlaceAlias;
use App\Models\Source;
use App\Models\SourceClient;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * How an audit entry reads in Settings → Logs → Activity. Known property keys get a
 * translated label (unknown ones show as stored); IP addresses only on login entries, and
 * the correlation id is a link, not a row.
 */
final class AuditEntryPresenter
{
    /** Properties that are never listed as details. */
    private const array HIDDEN = ['correlation_id'];

    /** Stored property key => label translation key. */
    private const array LABELS = [
        'action' => 'Change',
        'added' => 'Permissions added',
        'address' => 'Address',
        'adhoc_customer_number' => 'Ad hoc customer number',
        'agreement_number' => 'Agreement number',
        'alias' => 'Alias',
        'auto_create_drafts' => 'Create drafts automatically',
        'auto_link_customers' => 'Link clients automatically',
        'blocker' => 'Blocker',
        'changes' => 'Changes',
        'city' => 'City',
        'count' => 'Count',
        'country' => 'Country',
        'customer_group_number' => 'Customer group',
        'customer_name' => 'Customer name',
        'customer_number' => 'Customer number',
        'cut_over_date' => 'Cut-over date',
        'default_currency' => 'Default currency',
        'default_layout_number' => 'Layout',
        'default_payment_terms_number' => 'Payment terms',
        'default_vat_zone_number' => 'VAT zone',
        'draft_number' => 'Draft no.',
        'duplicate_check_until' => 'Duplicate check until',
        'error' => 'Error',
        'expires_at' => 'Expires',
        'external_ref' => 'Hire ref',
        'from' => 'From',
        'heading_template' => 'Heading',
        'hire' => 'Hire',
        'hires' => 'Hires',
        'import_window_days' => 'Import window (days)',
        'importable_statuses' => 'Importable statuses',
        'invoice' => 'Invoice',
        'ip' => 'IP address',
        'is_active' => 'Active',
        'is_adhoc' => 'Ad hoc client',
        'is_excluded' => 'Client excluded',
        'match_method' => 'Match method',
        'may_pay_by_link' => 'May pay by link',
        'merchant_charge_rate_bps' => 'Merchant charge rate (basis points)',
        'missed_run_alert_hours' => 'Missed-run alert (hours)',
        'name' => 'Name',
        'note' => 'Note',
        'previous_agreement_number' => 'Previous agreement number',
        'previous_customer_number' => 'Previous customer',
        'product_domestic' => 'Product, domestic',
        'product_international' => 'Product, international',
        'product_merchant_charge' => 'Product, merchant charge',
        'promoted' => 'Promoted an existing user',
        'queued' => 'Queued',
        'raw_record_id' => 'Raw record',
        'reason' => 'Reason',
        'recipient_address' => 'Recipient address',
        'recipient_city' => 'Recipient city',
        'recipient_country_code' => 'Recipient country',
        'recipient_name' => 'Recipient name',
        'recipient_street' => 'Recipient street',
        'recipient_zip' => 'Recipient postcode',
        'removed' => 'Permissions removed',
        'require_two_factor_for_admins' => 'Require two-factor for administrators',
        'result' => 'Result',
        'role' => 'Role',
        'scope' => 'Scope',
        'source' => 'Source',
        'status' => 'Status',
        'to' => 'To',
        'token_name' => 'Token name',
        'two_factor_grace_days' => 'Grace period (days)',
        'vat_zone_number' => 'VAT zone',
    ];

    /** Stored result value => label translation key. */
    private const array RESULTS = [
        'ok' => 'Succeeded',
        'failed' => 'Failed',
    ];

    /** Stored action value (place aliases) => label translation key. */
    private const array ACTIONS = [
        'created' => 'Added',
        'updated' => 'Edited',
        'deactivated' => 'Switched off',
        'reactivated' => 'Switched on',
    ];

    /** Details rows the one-line summary shows at most. */
    private const int SUMMARY_ITEMS = 3;

    public static function event(Activity $entry): string
    {
        return AuditEvent::tryFrom((string) $entry->event)?->label() ?? (string) $entry->description;
    }

    public static function causer(Activity $entry): string
    {
        return $entry->causer instanceof User ? $entry->causer->name : __('System');
    }

    public static function subject(Activity $entry): string
    {
        $subject = $entry->subject;

        return match (true) {
            $subject instanceof User => $subject->name,
            $subject instanceof RoleModel => Role::labelFor($subject->name),
            $subject instanceof Source => $subject->name,
            $subject instanceof EconomicAgreement => sprintf('%s (%d)', $subject->name, $subject->agreement_number),
            $subject instanceof PlaceAlias => $subject->alias_normalized,
            $subject instanceof CityCountry => $subject->city_normalized,
            $subject instanceof AddressCountryCache => $subject->normalized_address,
            $subject instanceof BillableItem => $subject->external_ref,
            $subject instanceof MerchantChargeDecision => $subject->external_ref,
            $subject instanceof SourceClient => sprintf('%s (%s)', $subject->name, $subject->external_code),
            $subject instanceof Model => class_basename($subject).' #'.$subject->getKey(),
            default => Format::EMPTY,
        };
    }

    public static function correlationId(Activity $entry): ?string
    {
        $id = $entry->properties?->get('correlation_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * Key => readable value; a setting change {old: {...}, new: {...}} becomes one row per
     * changed key, "old → new".
     *
     * @return array<string, string>
     */
    public static function details(Activity $entry): array
    {
        /** @var array<string, mixed> $properties untyped JSON from the activity log */
        $properties = $entry->properties?->all() ?? [];

        foreach (self::HIDDEN as $key) {
            unset($properties[$key]);
        }

        if ((string) $entry->event !== AuditEvent::LoggedIn->value) {
            unset($properties['ip']);
        }

        $old = $properties['old'] ?? null;
        $new = $properties['new'] ?? null;

        if (is_array($old) && is_array($new)) {
            unset($properties['old'], $properties['new']);
            $rows = [];

            foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
                $rows[self::label((string) $key)] = self::value($old[$key] ?? null).' → '.self::value($new[$key] ?? null);
            }

            return $rows + self::rows($properties);
        }

        return self::rows($properties);
    }

    /**
     * Every label translation key, for the translations test.
     *
     * @return list<string>
     */
    public static function translationKeys(): array
    {
        return [...array_values(self::LABELS), ...array_values(self::RESULTS), ...array_values(self::ACTIONS)];
    }

    /**
     * The first few details on one line, for the list.
     */
    public static function summary(Activity $entry): string
    {
        $details = self::details($entry);
        $parts = [];

        foreach (array_slice($details, 0, self::SUMMARY_ITEMS, true) as $key => $value) {
            $parts[] = $key.': '.$value;
        }

        if (count($details) > self::SUMMARY_ITEMS) {
            $parts[] = '…';
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $properties  untyped JSON from the activity log
     * @return array<string, string>
     */
    private static function rows(array $properties): array
    {
        $rows = [];

        foreach ($properties as $key => $value) {
            $rows[self::label($key)] = match (true) {
                $key === 'result' && is_string($value) && isset(self::RESULTS[$value]) => __(self::RESULTS[$value]),
                $key === 'action' && is_string($value) && isset(self::ACTIONS[$value]) => __(self::ACTIONS[$value]),
                default => self::value($value),
            };
        }

        return $rows;
    }

    private static function label(string $key): string
    {
        return isset(self::LABELS[$key]) ? __(self::LABELS[$key]) : $key;
    }

    private static function value(mixed $value): string
    {
        return match (true) {
            $value === null => Format::EMPTY,
            is_bool($value) => $value ? __('Yes') : __('No'),
            is_scalar($value) => (string) $value,
            is_array($value) && array_is_list($value) && array_filter($value, is_scalar(...)) === $value => implode(', ', array_map(strval(...), $value)),
            default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }
}
