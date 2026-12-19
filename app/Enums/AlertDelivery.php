<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * How one person wants to hear about one alert condition (user_alert_preferences.delivery).
 */
enum AlertDelivery: string
{
    use HasValues;

    case Off = 'off';
    case InApp = 'in_app';
    case InAppAndMail = 'in_app_and_mail';

    public function label(): string
    {
        return match ($this) {
            self::Off => __('Off'),
            self::InApp => __('In app'),
            self::InAppAndMail => __('In app and by email'),
        };
    }

    public function sendsMail(): bool
    {
        return $this === self::InAppAndMail;
    }
}
