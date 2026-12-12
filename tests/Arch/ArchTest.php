<?php

declare(strict_types=1);

arch('php preset')->preset()->php();
arch('security preset')->preset()->security();
// The e-conomic client's typed exceptions live next to it (App\Services\Economic\Exceptions),
// as the phase 4 spec asks, instead of in App\Exceptions.
arch('laravel preset')->preset()->laravel()->ignoring('App\Services\Economic\Exceptions');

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

arch('e-conomic DTOs are final and readonly')
    ->expect('App\Services\Economic\Data')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly();

arch('e-conomic exceptions extend EconomicException')
    ->expect('App\Services\Economic\Exceptions')
    ->classes()
    ->toExtend(App\Services\Economic\Exceptions\EconomicException::class)
    ->ignoring(App\Services\Economic\Exceptions\EconomicException::class);

arch('models are final')
    ->expect('App\Models')
    ->classes()
    ->toBeFinal();

// #[Fillable] on every model; an empty $guarded (or #[Unguarded]) would open mass assignment.
it('never unguards a model', function (string $model): void {
    $class = new ReflectionClass($model);

    expect($class->getDefaultProperties()['guarded'])->not->toBe([])
        ->and($class->getAttributes(Illuminate\Database\Eloquent\Attributes\Unguarded::class))->toBe([])
        ->and($class->getAttributes(Illuminate\Database\Eloquent\Attributes\Fillable::class))->not->toBe([]);
})->with(fn (): array => array_map(
    fn (string $file): string => 'App\\Models\\'.basename($file, '.php'),
    glob(__DIR__.'/../../app/Models/*.php') ?: [],
));
