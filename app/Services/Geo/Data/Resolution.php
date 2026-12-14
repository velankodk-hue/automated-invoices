<?php

declare(strict_types=1);

namespace App\Services\Geo\Data;

use App\Enums\ResolutionMethod;

/**
 * The country found for one address, how, how sure (0–100) and the text that decided it.
 * Unresolved is an answer too: it never means "foreign".
 */
final readonly class Resolution
{
    public function __construct(
        public ?string $countryCode,
        public ?ResolutionMethod $method,
        public int $confidence,
        public ?string $evidence,
    ) {}

    public static function unresolved(): self
    {
        return new self(null, null, 0, null);
    }

    public static function found(string $countryCode, ResolutionMethod $method, int $confidence, ?string $evidence): self
    {
        return new self($countryCode, $method, $confidence, $evidence);
    }

    public function isResolved(): bool
    {
        return $this->countryCode !== null;
    }
}
