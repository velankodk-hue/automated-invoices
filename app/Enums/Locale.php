<?php

declare(strict_types=1);

namespace App\Enums;

enum Locale: string
{
    case En = 'en';
    case Da = 'da';

    public static function default(): self
    {
        return self::tryFrom((string) config('app.locale')) ?? self::En;
    }

    /**
     * The name of each language in that language, so people can always find their own.
     */
    public function label(): string
    {
        return match ($this) {
            self::En => 'English',
            self::Da => 'Dansk',
        };
    }
}
