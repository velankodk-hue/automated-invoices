<?php

declare(strict_types=1);

use App\Enums\Role;

it('shows a Fjord 403 page', function (): void {
    $this->actingAs(userWithRole(Role::Viewer))
        ->get(route('settings'))
        ->assertForbidden()
        ->assertSee(__('Error :code', ['code' => 403]))
        ->assertSee(__("You don't have access to this page"))
        ->assertSee('bg-ground', escape: false)
        ->assertSee(route('dashboard'), escape: false);
});

it('shows a Fjord 404 page', function (): void {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertSee(__('Page not found'))
        ->assertSee('bg-ground', escape: false);
});

it('renders the 419, 500 and 503 pages', function (int $code, string $title): void {
    expect(view("errors.{$code}")->render())->toContain(e($title));
})->with([
    [419, 'Your session expired'],
    [500, 'Something went wrong'],
    [503, 'Down for maintenance'],
]);
