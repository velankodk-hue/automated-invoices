<?php

declare(strict_types=1);

use App\Enums\ItemStatus;

/**
 * @return array<string, array{ItemStatus, ItemStatus, bool}>
 */
function itemStatusPairs(): array
{
    $allowed = [
        'received' => ['blocked', 'queued', 'excluded'],
        'blocked' => ['queued', 'excluded'],
        'queued' => ['creating_draft', 'excluded'],
        'creating_draft' => ['draft_created', 'failed', 'blocked'],
        'failed' => ['queued', 'blocked', 'excluded'],
        'excluded' => ['received'],
        'draft_created' => [],
    ];

    $pairs = [];
    foreach (ItemStatus::cases() as $from) {
        foreach (ItemStatus::cases() as $to) {
            $isAllowed = in_array($to->value, $allowed[$from->value], true);
            $pairs[sprintf('%s → %s %s', $from->value, $to->value, $isAllowed ? 'allowed' : 'forbidden')] = [$from, $to, $isAllowed];
        }
    }

    return $pairs;
}

it('follows the item lifecycle', function (ItemStatus $from, ItemStatus $to, bool $allowed): void {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with(itemStatusPairs());

it('never allows staying in the same status as a transition', function (ItemStatus $status): void {
    expect($status->canTransitionTo($status))->toBeFalse();
})->with(ItemStatus::cases());

it('treats a created draft as final', function (): void {
    expect(ItemStatus::DraftCreated->allowedTransitions())->toBe([]);
});
