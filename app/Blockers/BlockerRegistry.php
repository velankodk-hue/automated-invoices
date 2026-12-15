<?php

declare(strict_types=1);

namespace App\Blockers;

use App\Blockers\Contracts\BlockerRule;

/**
 * The computed rules, in rule order, as tagged 'blocker.rules' in AppServiceProvider.
 */
final readonly class BlockerRegistry
{
    public const string TAG = 'blocker.rules';

    /** @var list<BlockerRule> */
    private array $rules;

    /**
     * @param  iterable<BlockerRule>  $rules
     */
    public function __construct(iterable $rules)
    {
        $this->rules = array_values([...$rules]);
    }

    /**
     * @return list<BlockerRule>
     */
    public function rules(): array
    {
        return $this->rules;
    }
}
