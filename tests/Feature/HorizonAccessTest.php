<?php

declare(strict_types=1);

use App\Models\User;

it('denies the Horizon dashboard to signed-in users outside local', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/horizon')
        ->assertForbidden();
});

it('denies the Horizon dashboard to guests outside local', function (): void {
    $this->get('/horizon')->assertForbidden();
});
