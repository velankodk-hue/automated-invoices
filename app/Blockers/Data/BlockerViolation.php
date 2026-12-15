<?php

declare(strict_types=1);

namespace App\Blockers\Data;

use App\Enums\BlockerType;

/**
 * What a rule found. type + field identify the blocker (one open row per pair); the message is
 * a translation key with its parameters, so it shows in the reader's language.
 */
final readonly class BlockerViolation
{
    /**
     * @param  array<string, string|int>  $params
     * @param  array<string, mixed>  $context  extra detail for the fix (JSON; shape per rule)
     */
    public function __construct(
        public BlockerType $type,
        public ?string $field,
        public string $messageKey,
        public array $params = [],
        public array $context = [],
    ) {}

    public function key(): string
    {
        return $this->type->value.':'.($this->field ?? '');
    }
}
