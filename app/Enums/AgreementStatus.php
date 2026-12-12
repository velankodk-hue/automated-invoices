<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * State of the e-conomic connection (economic_agreements.status).
 */
enum AgreementStatus: string
{
    use HasValues;

    case Connected = 'connected';
    case Invalid = 'invalid';
    case Revoked = 'revoked';

    public function tone(): Tone
    {
        return match ($this) {
            self::Connected => Tone::Done,
            self::Invalid => Tone::Danger,
            self::Revoked => Tone::Attention,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Connected => __('Connected'),
            self::Invalid => __('Invalid'),
            self::Revoked => __('Revoked'),
        };
    }
}
