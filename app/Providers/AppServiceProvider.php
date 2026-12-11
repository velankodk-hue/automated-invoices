<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Permission;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\User;
use App\Policies\RolePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $isProduction = $this->app->isProduction();

        Date::use(CarbonImmutable::class);

        $this->configureAuthorization();

        // Livewire re-applies these on its update requests, so a blocked admin can't
        // keep using an already-open page.
        Livewire::addPersistentMiddleware([RequireTwoFactor::class, EnsureUserIsActive::class]);

        // Lazy loading, silently discarded attributes and missing attributes throw
        // everywhere except production, where they would only break a page.
        Model::shouldBeStrict(! $isProduction);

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
            || $user->can(Permission::UsersManage->value));
    }
}
