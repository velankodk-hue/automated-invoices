<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Models\EconomicAgreement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * How an audit entry reads in Settings → Logs → Activity. Properties are shown under their
 * stored keys; IP addresses only on login entries, and the correlation id is a link, not a row.
 */
final class AuditEntryPresenter
{
    /** Properties that are never listed as details. */
    private const array HIDDEN = ['correlation_id'];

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
            $subject instanceof EconomicAgreement => sprintf('%s (%d)', $subject->name, $subject->agreement_number),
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
                $rows[(string) $key] = self::value($old[$key] ?? null).' → '.self::value($new[$key] ?? null);
            }

            return $rows + array_map(self::value(...), $properties);
        }

        return array_map(self::value(...), $properties);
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

    private static function value(mixed $value): string
    {
        return match (true) {
            $value === null => Format::EMPTY,
            is_bool($value) => $value ? __('Yes') : __('No'),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }
}
