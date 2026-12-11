<?php

declare(strict_types=1);

arch('php preset')->preset()->php();
arch('security preset')->preset()->security();
arch('laravel preset')->preset()->laravel();

arch('strict types everywhere')
    ->expect(['App', 'Database', 'Tests'])
    ->toUseStrictTypes();

arch('no debugging calls')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

// Fortify's actions implement its contracts (reset() and so on), so they cannot
// follow the handle() convention; its password-rules trait cannot be final.
arch('actions are final and expose handle()')
    ->expect('App\Actions')
    ->toBeFinal()
    ->ignoring(App\Actions\Fortify\PasswordValidationRules::class)
    ->toHaveMethod('handle')
    ->ignoring('App\Actions\Fortify');

// Status and type columns are varchar, so every enum is string-backed.
arch('enums are string-backed enums')
    ->expect('App\Enums')
    ->toBeStringBackedEnums();

arch('e-conomic is only called through its service layer')
    ->expect(Illuminate\Support\Facades\Http::class)
    ->toOnlyBeUsedIn(['App\Services']);

arch('no HTTP client is used outside the service layer')
    ->expect(['GuzzleHttp', 'Illuminate\Http\Client'])
    ->toOnlyBeUsedIn(['App\Services']);

arch('policies, listeners and Livewire components are final')
    ->expect(['App\Policies', 'App\Listeners', 'App\Livewire\Pages', 'App\Livewire\Settings', 'App\Livewire\Account'])
    ->toBeFinal();
