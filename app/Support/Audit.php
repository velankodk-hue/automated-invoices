<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditEvent;
use Illuminate\Database\Eloquent\Model;

/**
 * One way to write security events to the activity log, so every entry has the
 * same shape: event enum value, subject, causer (the signed-in user) and properties.
 */
final class Audit
{
    /**
     * @param  array<string, scalar|array<array-key, scalar|null>|null>  $properties
     */
    public static function record(AuditEvent $event, ?Model $subject = null, array $properties = [], ?Model $causer = null): void
    {
        $logger = activity('security')->event($event->value)->withProperties($properties);

        if ($subject instanceof Model) {
            $logger->performedOn($subject);
        }

        if ($causer instanceof Model) {
            $logger->causedBy($causer);
        }

        $logger->log($event->value);
    }
}
