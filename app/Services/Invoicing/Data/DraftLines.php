<?php

declare(strict_types=1);

namespace App\Services\Invoicing\Data;

/**
 * The lines a hire's draft invoice will have, and their net total (e-conomic adds VAT by the
 * customer's VAT zone).
 */
final readonly class DraftLines
{
    /**
     * @param  list<DraftLine>  $lines
     */
    public function __construct(
        public array $lines,
        public string $currency,
    ) {}

    public function totalMinor(): int
    {
        return array_sum(array_map(static fn (DraftLine $line): int => $line->totalMinor(), $this->lines));
    }
}
