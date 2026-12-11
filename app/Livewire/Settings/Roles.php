<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Roles\CreateRole;
use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\UpdateRolePermissions;
use App\Enums\PermissionGroup;
use App\Enums\Role;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Settings → Users & roles → Roles: the permission matrix.
 */
final class Roles extends Component
{
    use DispatchesToasts;

    /**
     * Ticked permissions per editable role: role name => permission values.
     *
     * @var array<string, list<string>>
     */
    public array $matrix = [];

    public bool $showCreate = false;

    public string $newRoleName = '';

    public string $roleToDelete = '';

    public bool $showDelete = false;

    public function mount(): void
    {
        $this->authorize('viewAny', RoleModel::class);
        $this->loadMatrix();
    }

    public function save(UpdateRolePermissions $updateRolePermissions): void
    {
        $this->resetErrorBag();
        $actor = $this->actor();

        try {
            DB::transaction(function () use ($actor, $updateRolePermissions): void {
                foreach ($this->editableRoles() as $role) {
                    $this->authorize('update', $role);
                    $updateRolePermissions->handle($actor, $role, $this->matrix[$role->name] ?? []);
                }
            });
        } finally {
            // A later role's checks reload the permission cache mid-transaction; if the
            // transaction then rolls back, that cache would hold permissions that were
            // never committed. Reloading after the outcome keeps it in step with the DB.
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        $this->loadMatrix();
        $this->toast(__('Permissions saved.'));
    }

    public function confirmDelete(string $roleName): void
    {
        $this->roleToDelete = $roleName;
        $this->showDelete = true;
    }

    public function discard(): void
    {
        $this->resetErrorBag();
        $this->loadMatrix();
    }

    public function openCreate(): void
    {
        $this->authorize('create', RoleModel::class);
        $this->newRoleName = '';
        $this->resetErrorBag();
        $this->showCreate = true;
    }

    public function createRole(CreateRole $createRole): void
    {
        $this->resetErrorBag();
        $this->authorize('create', RoleModel::class);

        $role = $createRole->handle($this->actor(), $this->newRoleName);

        $this->showCreate = false;
        $this->loadMatrix();
        $this->toast(__('Role :name created. Tick its permissions and save.', ['name' => $role->name]));
    }

    public function deleteRole(DeleteRole $deleteRole): void
    {
        $this->resetErrorBag();
        $role = RoleModel::query()->where('guard_name', 'web')->where('name', $this->roleToDelete)->firstOrFail();
        $this->authorize('delete', $role);
        $this->showDelete = false;

        $deleteRole->handle($this->actor(), $role);

        $this->loadMatrix();
        $this->toast(__('Role deleted.'));
    }

    /**
     * Built-in roles first, then custom roles by name.
     *
     * @return Collection<int, RoleModel>
     */
    #[Computed]
    public function roles(): Collection
    {
        return RoleModel::query()
            ->where('guard_name', 'web')
            ->with('permissions')
            ->withCount('users')
            ->get()
            ->sortBy(fn (RoleModel $role): string => match (Role::tryFrom($role->name)) {
                Role::SuperAdmin => '0',
                Role::Billing => '1',
                Role::Viewer => '2',
                default => '3'.$role->name,
            })
            ->values();
    }

    public function render(): View
    {
        return view('livewire.settings.roles', [
            'groups' => PermissionGroup::cases(),
            'superAdmin' => Role::SuperAdmin->value,
        ]);
    }

    /**
     * @return Collection<int, RoleModel>
     */
    private function editableRoles(): Collection
    {
        return $this->roles()->reject(fn (RoleModel $role): bool => $role->name === Role::SuperAdmin->value)->values();
    }

    private function loadMatrix(): void
    {
        unset($this->roles);

        $this->matrix = [];
        foreach ($this->editableRoles() as $role) {
            $this->matrix[$role->name] = array_values(array_map(
                fn (\Spatie\Permission\Models\Permission $permission): string => $permission->name,
                $role->permissions->all(),
            ));
        }
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
