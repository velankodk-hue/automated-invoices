<?php

declare(strict_types=1);

namespace App\Blockers\Data;

/**
 * What one engine run did, for commands and tests.
 */
final readonly class EvaluationSummary
{
    public function __construct(
        public int $checked = 0,
        public int $blocked = 0,
        public int $queued = 0,
        public int $skipped = 0,
    ) {}

    public function merge(self $other): self
    {
        return new self(
            $this->checked + $other->checked,
            $this->blocked + $other->blocked,
            $this->queued + $other->queued,
            $this->skipped + $other->skipped,
        );
    }
}
