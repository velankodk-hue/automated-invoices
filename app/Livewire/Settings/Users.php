<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\DeactivateUser;
use App\Actions\Users\InviteUser;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\ResendInvitation;
use App\Actions\Users\ResetTwoFactor;
use App\Enums\Locale;
use App\Enums\Role;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
use App\Support\RoleAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Settings → Users & roles → Users. Thin: every change goes through an Action.
 */
final class Users extends Component
{
    use ConfirmsPassword;
    use DispatchesToasts;

    /** Status filter key => label translation key. */
    public const array STATUSES = [
        'all' => 'All',
        'active' => 'Active',
        'deactivated' => 'Deactivated',
    ];

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'role', except: '')]
    public string $roleFilter = '';

    #[Url(as: 'status', except: 'all')]
    public string $statusFilter = 'all';

    /** The user shown in the bottom sheet; in the URL so a reload keeps it open. */
    #[Url(as: 'user')]
    public ?int $selectedUserId = null;

    public bool $showSheet = false;

    public bool $showInvite = false;

    public bool $confirmDeactivate = false;

    public bool $confirmResetTwoFactor = false;

    public string $inviteName = '';

    public string $inviteEmail = '';

    public string $inviteRole = '';

    public string $inviteLocale = '';

    public string $sheetRole = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);

        $this->statusFilter = array_key_exists($this->statusFilter, self::STATUSES) ? $this->statusFilter : 'all';
        $this->resetInvite();

        if ($this->selectedUserId !== null) {
            $this->openUser($this->selectedUserId);
        }
    }

    public function openInvite(): void
    {
        $this->authorize('create', User::class);
        $this->resetInvite();
        $this->resetErrorBag();
        $this->showInvite = true;
    }

    public function invite(InviteUser $inviteUser): void
    {
        $this->resetErrorBag();
        $this->authorize('create', User::class);

        $user = $inviteUser->handle($this->actor(), [
            'name' => $this->inviteName,
            'email' => $this->inviteEmail,
            'role' => $this->inviteRole,
            'locale' => $this->inviteLocale,
        ]);

        $this->showInvite = false;
        $this->resetInvite();
        $this->toast(__('Invitation sent to :email.', ['email' => $user->email]));
    }

    public function openUser(int $userId): void
    {
        $user = User::query()->humans()->find($userId);

        if (! $user instanceof User) {
            $this->closeSheet();

            return;
        }

        $this->authorize('view', $user);
        $this->resetErrorBag();
        $this->selectedUserId = $user->id;
        $this->sheetRole = $user->roleName() ?? '';
        $this->showSheet = true;
        unset($this->selectedUser, $this->activity);
    }

    public function updatedShowSheet(bool $open): void
    {
        if (! $open) {
            $this->closeSheet();
        }
    }

    public function changeRole(ChangeUserRole $changeUserRole): void
    {
        $this->resetErrorBag();
        $user = $this->authorizedSelectedUser();

        try {
            $changeUserRole->handle($this->actor(), $user, $this->sheetRole);
        } finally {
            $this->sheetRole = $user->refresh()->roleName() ?? '';
            $this->refreshSheet();
        }

        $this->toast(__('Role changed to :role.', ['role' => $user->roleLabel()]));
    }

    public function deactivate(DeactivateUser $deactivateUser): void
    {
        $this->resetErrorBag();
        $user = $this->authorizedSelectedUser();
        $this->confirmDeactivate = false;

        $deactivateUser->handle($this->actor(), $user);

        $this->refreshSheet();
        $this->toast(__(':name has been deactivated.', ['name' => $user->name]));
    }

    public function reactivate(ReactivateUser $reactivateUser): void
    {
        $this->resetErrorBag();
        $user = $this->authorizedSelectedUser();

        $reactivateUser->handle($this->actor(), $user);

        $this->refreshSheet();
        $this->toast(__(':name has been reactivated.', ['name' => $user->name]));
    }

    public function resendInvitation(ResendInvitation $resendInvitation): void
    {
        $this->resetErrorBag();
        $user = $this->authorizedSelectedUser();

        $resendInvitation->handle($this->actor(), $user);

        $this->refreshSheet();
        $this->toast(__('Invitation sent to :email.', ['email' => $user->email]));
    }

    public function askResetTwoFactor(): void
    {
        $this->authorizedSelectedUser();

        if (! $this->confirmPasswordThen(__FUNCTION__)) {
            return;
        }

        $this->confirmResetTwoFactor = true;
    }

    public function resetTwoFactor(ResetTwoFactor $resetTwoFactor): void
    {
        $this->resetErrorBag();
        $user = $this->authorizedSelectedUser();
        $this->ensurePasswordConfirmed();
        $this->confirmResetTwoFactor = false;

        $resetTwoFactor->handle($this->actor(), $user);

        $this->refreshSheet();
        $this->toast(__('Two-factor has been reset for :name.', ['name' => $user->name]));
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        $search = trim($this->search);

        return User::query()
            ->humans()
            ->with('roles')
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%"),
            ))
            // whereHas, not spatie's role() scope: the filter comes from the URL, and role()
            // throws on an unknown role name.
            ->when($this->roleFilter !== '', fn (Builder $query) => $query->whereHas(
                'roles',
                fn (Builder $roles) => $roles->where('name', $this->roleFilter),
            ))
            ->when($this->statusFilter === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($this->statusFilter === 'deactivated', fn (Builder $query) => $query->where('is_active', false))
            ->orderBy('name')
            ->get();
    }

    /**
     * Role name => label, built-in roles first.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function roles(): array
    {
        return RoleModel::query()
            ->where('guard_name', 'web')
            ->pluck('name')
            ->sortBy(fn (string $name): string => (Role::tryFrom($name) instanceof Role ? '0' : '1').$name)
            ->mapWithKeys(fn (string $name): array => [$name => Role::labelFor($name)])
            ->all();
    }

    /**
     * The roles this admin may hand out: super admin only by a super admin.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function assignableRoles(): array
    {
        $roles = $this->roles();
        if (! $this->actor()->isSuperAdmin()) {
            unset($roles[Role::SuperAdmin->value]);
        }

        return $roles;
    }

    #[Computed]
    public function selectedUser(): ?User
    {
        return $this->selectedUserId === null ? null : User::query()->humans()->with('roles')->find($this->selectedUserId);
    }

    /**
     * The last 20 entries about this user or made by them.
     *
     * @return Collection<int, Activity>
     */
    #[Computed]
    public function activity(): Collection
    {
        $user = $this->selectedUser();

        if (! $user instanceof User) {
            return new Collection;
        }

        return Activity::query()
            ->with('causer')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('subject_type', $user->getMorphClass())->where('subject_id', $user->getKey()))
                ->orWhere(fn (Builder $query) => $query->where('causer_type', $user->getMorphClass())->where('causer_id', $user->getKey())))
            ->latest('id')
            ->limit(20)
            ->get();
    }

    public function render(): View
    {
        return view('livewire.settings.users', [
            'locales' => collect(Locale::cases())->mapWithKeys(fn (Locale $locale): array => [$locale->value => $locale->label()])->all(),
            'statuses' => self::STATUSES,
            'actor' => $this->actor(),
            'canManageSelected' => $this->selectedUser() instanceof User && RoleAssignment::canManage($this->actor(), $this->selectedUser()),
        ]);
    }

    /**
     * Resetting someone's two-factor lets whoever holds their password in: step-up first.
     *
     * @return list<string>
     */
    protected function passwordProtectedMethods(): array
    {
        return ['askResetTwoFactor'];
    }

    private function authorizedSelectedUser(): User
    {
        $user = $this->selectedUser();
        abort_unless($user instanceof User, 404);
        $this->authorize('update', $user);

        return $user;
    }

    private function refreshSheet(): void
    {
        unset($this->selectedUser, $this->activity, $this->users);
    }

    private function closeSheet(): void
    {
        $this->showSheet = false;
        $this->selectedUserId = null;
        $this->confirmDeactivate = false;
        $this->confirmResetTwoFactor = false;
        $this->refreshSheet();
    }

    private function resetInvite(): void
    {
        $this->inviteName = '';
        $this->inviteEmail = '';
        $this->inviteRole = Role::Billing->value;
        $this->inviteLocale = Locale::default()->value;
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
