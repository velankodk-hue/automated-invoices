<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Which moment of an alert a notification reports.
 */
enum AlertKind: string
{
    use HasValues;

    case Opened = 'opened';
    case Reminder = 'reminder';
    case Resolved = 'resolved';
}
