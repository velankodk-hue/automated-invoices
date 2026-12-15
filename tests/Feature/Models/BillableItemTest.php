<?php

declare(strict_types=1);

use App\Enums\ItemStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\StaleStatusTransition;
use App\Models\BillableItem;

it('moves an item to an allowed status', function (): void {
    $item = BillableItem::factory()->queued()->create();

    $item->transitionTo(ItemStatus::CreatingDraft);

    expect($item->status)->toBe(ItemStatus::CreatingDraft)
        ->and($item->isDirty())->toBeFalse()
        ->and($item->fresh()?->status)->toBe(ItemStatus::CreatingDraft);
});

it('lets only one of two concurrent workers take a queued item', function (): void {
    $item = BillableItem::factory()->queued()->create();
    $first = BillableItem::query()->findOrFail($item->id);
    $second = BillableItem::query()->findOrFail($item->id);

    $first->transitionTo(ItemStatus::CreatingDraft);

    expect(fn () => $second->transitionTo(ItemStatus::CreatingDraft))->toThrow(StaleStatusTransition::class);
    expect($second->status)->toBe(ItemStatus::Queued)
        ->and($item->fresh()?->status)->toBe(ItemStatus::CreatingDraft);
});

it('refuses a transition the lifecycle forbids', function (): void {
    $item = BillableItem::factory()->draftCreated()->create();

    $item->transitionTo(ItemStatus::Queued);
})->throws(InvalidStatusTransition::class);

it('writes the exclusion details in the same update, and clears them on un-exclude', function (): void {
    $user = App\Models\User::factory()->create();
    $item = BillableItem::factory()->blocked()->create();

    $item->transitionTo(ItemStatus::Excluded, ['excluded_at' => now(), 'excluded_by' => $user->id, 'excluded_reason' => 'Test hire', 'exclusion_kind' => App\Enums\ExclusionKind::Manual]);

    expect($item->fresh())
        ->status->toBe(ItemStatus::Excluded)
        ->excluded_by->toBe($user->id)
        ->excluded_reason->toBe('Test hire');

    $item->transitionTo(ItemStatus::Received, ['excluded_at' => null, 'excluded_by' => null, 'excluded_reason' => null, 'exclusion_kind' => null]);

    expect($item->fresh())
        ->status->toBe(ItemStatus::Received)
        ->excluded_at->toBeNull()
        ->and($item->isDirty())->toBeFalse();
});

it('changes nothing when the update fails', function (): void {
    $item = BillableItem::factory()->blocked()->create();
    BillableItem::query()->whereKey($item->id)->toBase()->update(['status' => ItemStatus::Queued->value]);

    expect(fn () => $item->transitionTo(ItemStatus::Excluded, ['excluded_at' => now(), 'excluded_reason' => 'x']))
        ->toThrow(StaleStatusTransition::class);
    expect($item->excluded_reason)->toBeNull()
        ->and($item->status)->toBe(ItemStatus::Blocked);
});

it('does not let status be mass-assigned', function (): void {
    $item = BillableItem::factory()->queued()->create();

    $item->fill(['status' => ItemStatus::DraftCreated]);

    expect($item->status)->toBe(ItemStatus::Queued);
})->throws(Illuminate\Database\Eloquent\MassAssignmentException::class);

it('exposes the amount as money in the item currency', function (): void {
    $item = BillableItem::factory()->create(['amount_minor' => 8_500, 'currency' => 'EUR']);

    expect((string) $item->amount())->toBe('EUR 85.00')
        ->and(BillableItem::factory()->withoutAmount()->create()->amount())->toBeNull();
});

it('uses the ulid as route key', function (): void {
    $item = BillableItem::factory()->create();

    expect($item->ulid)->toMatch('/^[0-9a-z]{26}$/')
        ->and($item->getRouteKey())->toBe($item->ulid)
        ->and($item->getKey())->toBeInt();
});

it('stores the route in order with its locations', function (): void {
    $item = BillableItem::factory()
        ->withLocations(['Kastrup Airport, Denmark', 'As directed', 'Nyhavn 1, Copenhagen, Denmark'])
        ->create();

    expect($item->locations()->orderBy('sequence')->pluck('role')->map->value->all())
        ->toBe(['pickup', 'stop', 'dropoff']);
});
