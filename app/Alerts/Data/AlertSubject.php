<?php

declare(strict_types=1);

namespace App\Alerts\Data;

/**
 * One thing a condition holds for: its stable key ("source:1", "item:42") and what the
 * notification names (a source, a hire ref, minutes waited). Context holds no personal data.
 */
final readonly class AlertSubject
{
    /**
     * @param  array<string, int|string|null>  $context
     */
    public function __construct(
        public string $key,
        public array $context = [],
    ) {}
}
