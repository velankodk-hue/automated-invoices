<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a colour means in the Fjord design: teal = done, amber = needs a person,
 * red = failed or wrong, blue = queued / in progress, grey = neutral.
 */
enum Tone: string
{
    case Done = 'done';
    case Attention = 'attention';
    case Danger = 'danger';
    case Queued = 'queued';
    case Neutral = 'neutral';

    /**
     * Accepts a Tone or its value, plus the alert/toast aliases success, warning and info.
     * Anything unknown is neutral, so a typo never renders an alarming colour.
     */
    public static function coerce(self|string|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return match ($value) {
            'success' => self::Done,
            'warning' => self::Attention,
            'info' => self::Queued,
            null => self::Neutral,
            default => self::tryFrom($value) ?? self::Neutral,
        };
    }
}
