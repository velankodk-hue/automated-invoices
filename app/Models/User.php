<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Locale;
use App\Enums\Role;
use App\Support\SuperAdminGuard;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Locale $locale
 * @property bool $is_active
 * @property int|null $service_source_id set for a source's service user (e.g. cds-scheduler), never for a person
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'locale', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
final class User extends Authenticatable implements HasLocalePreference
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * Mirrors the column defaults, so a new model has these attributes before it is reloaded
     * (strict mode refuses to read attributes that were never set).
     *
     * @var array<string, string|bool|null>
     */
    protected $attributes = [
        'locale' => 'en',
        'is_active' => true,
        'last_login_at' => null,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
        'service_source_id' => null,
    ];

    /**
     * The database notifications, newest first, stored with microseconds (Notification).
     *
     * @return MorphMany<Notification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    public function preferredLocale(): string
    {
        return $this->locale->value;
    }

    /**
     * A source's service user: owns its MCP tokens, can't sign in on the web and is never
     * listed, invited or promoted as a person.
     */
    public function isServiceUser(): bool
    {
        return $this->service_source_id !== null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SuperAdmin->value);
    }

    /**
     * Each user holds exactly one role (kept with syncRoles); null before one is assigned.
     */
    public function roleName(): ?string
    {
        $name = $this->getRoleNames()->first();

        return is_string($name) ? $name : null;
    }

    public function roleLabel(): string
    {
        $name = $this->roleName();

        return $name === null ? __('No role') : Role::labelFor($name);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return (bool) $this->hasEnabledTwoFactorAuthentication();
    }

    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * People only, without the sources' service users.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function humans(Builder $query): void
    {
        $query->whereNull('service_source_id');
    }

    /**
     * booting(), not booted(): HasRoles detaches the roles in its own deleting hook,
     * and this check must see them first.
     */
    protected static function booting(): void
    {
        // Nothing in the UI deletes users, but nothing may delete the last super admin either.
        self::deleting(function (User $user): void {
            SuperAdminGuard::ensureAnotherActiveSuperAdmin($user);
        });
    }

    /**
     * @return array<string, class-string|string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locale' => Locale::class,
            'is_active' => 'boolean',
            'service_source_id' => 'integer',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
