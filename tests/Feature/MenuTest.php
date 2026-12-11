<?php

declare(strict_types=1);

use App\Support\Navigation\MenuItem;

it('counts a badge from its closure and defaults to zero', function (): void {
    expect(new MenuItem('hires', 'Hires', 'truck', fn (): int => 3)->badgeCount())->toBe(3)
        ->and(new MenuItem('hires', 'Hires', 'truck')->badgeCount())->toBe(0);
});

it('falls back to "Needs attention" for an unknown hire status', function (): void {
    $this->actingAs(superAdmin())
        ->get(route('hires', ['status' => 'bogus']))
        ->assertOk()
        ->assertSeeInOrder(['aria-selected="true"', 'Needs attention'], escape: false);
});
