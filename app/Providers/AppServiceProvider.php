<?php

declare(strict_types=1);

namespace App\Providers;

use App\Blockers\BlockerRegistry;
use App\Blockers\Rules;
use App\Enums\Permission;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Services\Geo\CountryResolver;
use App\Services\Geo\Postcodes\DanishPostcodeSource;
use App\Services\Geo\Postcodes\GeoNamesPostcodeSource;
use App\Support\CorrelationId;
use App\Support\Navigation\NavigateRequest;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Postcodes come from GeoNames; a Dataforsyningen source can be bound here instead.
        $this->app->bind(DanishPostcodeSource::class, GeoNamesPostcodeSource::class);

        // Loads its reference data once per request or job, never across them.
        $this->app->scoped(CountryResolver::class);

        // The computed blocker rules, in rule order (spec §1.5). A singleton, so a rule's
        // once-per-process warning stays once.
        $this->app->tag([
            Rules\EconomicConnectionFailed::class,
            Rules\SettingsIncomplete::class,
            Rules\BeforeCutOver::class,
            Rules\StatusNotImportable::class,
            Rules\AmountInvalid::class,
            Rules\CurrencyNotEnabled::class,
            Rules\CustomerNotLinked::class,
            Rules\AdhocRecipientMissing::class,
            Rules\TripScopeUnresolved::class,
            Rules\MerchantChargeUnanswered::class,
        ], BlockerRegistry::TAG);
        $this->app->singleton(BlockerRegistry::class, fn (Application $app): BlockerRegistry => new BlockerRegistry($app->tagged(BlockerRegistry::TAG)));
    }

    public function boot(): void
    {
        $isProduction = $this->app->isProduction();

        Date::use(CarbonImmutable::class);

        $this->configureAuthorization();

        // Per MCP token: a scheduled run sends at most a few dozen calls.
        RateLimiter::for('mcp-ingest-ip', static fn (Request $request): Limit => Limit::perMinute(300)
            ->by('mcp-ingest-ip:'.$request->ip()));
        RateLimiter::for('mcp-ingest', static fn (Request $request): Limit => Limit::perMinute(120)
            ->by('mcp-ingest:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // A job inherits the dispatching request's Context; each job gets its own id instead.
        Queue::before(static fn () => CorrelationId::startJob());
        Queue::after(static fn () => CorrelationId::endJob());
        Queue::exceptionOccurred(static fn () => CorrelationId::endJob());

        // Livewire re-applies these on its update requests, so a blocked admin can't
        // keep using an already-open page.
        Livewire::addPersistentMiddleware([RequireTwoFactor::class, EnsureUserIsActive::class]);

        // Marks the Vite assets as tracked for wire:navigate. Their file names carry a content hash,
        // which Livewire's query-string check can't see, so the build-id meta (partials/head) and
        // resources/js/app.js do the actual reload after a deploy.
        Vite::useScriptTagAttributes(['data-navigate-track' => true]);
        Vite::useStyleTagAttributes(['data-navigate-track' => true]);

        // Preloads only help the first full load. wire:navigate re-inserts every non-asset <head>
        // tag on each swap, so a preload in a navigate response re-fetches something already in
        // use and Chrome warns "preloaded but not used". Navigate responses get none.
        Vite::usePreloadTagAttributes(
            static fn (): array|false => NavigateRequest::is(request()) ? false : [],
        );

        // Lazy loading, silently discarded attributes and missing attributes throw
        // everywhere except production, where they would only break a page.
        Model::shouldBeStrict(! $isProduction);

        $this->keepLogsConnectionOnTheTestDatabase();

        DB::prohibitDestructiveCommands($isProduction);

        Password::defaults(fn (): ?Password => $isProduction
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Parallel tests give the default connection a per-process database; the logs
     * connection (same database, own connection) must follow it. Laravel's own callback
     * is registered first, so this runs after the switch.
     */
    private function keepLogsConnectionOnTheTestDatabase(): void
    {
        if (! $this->app->runningUnitTests()) {
            return;
        }

        ParallelTesting::setUpTestCase(static function (): void {
            $default = (string) config('database.default');
            config(['database.connections.logs.database' => config("database.connections.{$default}.database")]);
            DB::purge('logs');
        });
    }

    private function configureAuthorization(): void
    {
        // Super admins pass every check without holding permission rows.
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        Gate::policy(RoleModel::class, RolePolicy::class);

        // The Settings page opens for either permission; its tabs are filtered per permission.
        // Only super admins pass (via Gate::before): the requirement also protects super
        // admins, so a lesser admin must not be able to switch it off.
        Gate::define('manageSecuritySettings', fn (User $user): bool => false);
        Gate::define('viewSettings', fn (User $user): bool => $user->can(Permission::SettingsManage->value)
            || $user->can(Permission::UsersManage->value)
            || $user->can(Permission::SourcesManage->value)
            || $user->can(Permission::BlockersResolveProduct->value));

        // Choosing an address's country resolves trip-scope blockers, so whoever may resolve
        // product blockers may do it in Settings → Addresses too.
        Gate::define('manageAddressCountries', fn (User $user): bool => $user->can(Permission::SettingsManage->value)
            || $user->can(Permission::BlockersResolveProduct->value));
    }
}
