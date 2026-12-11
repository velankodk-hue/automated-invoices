<?php

declare(strict_types=1);

namespace App\Actions\Roles;

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

final class DeleteRole
{
    /**
     * Built-in roles stay; a custom role can go once nobody holds it.
     *
     * @throws ValidationException
     */
    public function handle(User $actor, RoleModel $role): void
    {
        if (Role::tryFrom($role->name) instanceof Role) {
            throw ValidationException::withMessages(['role' => __('Built-in roles cannot be deleted.')]);
        }

        $name = $role->name;

        // The lock keeps an invitation or role change from handing out this role
        // between the "nobody holds it" check and the delete.
        DB::transaction(function () use ($role): void {
            RoleModel::query()->whereKey($role->getKey())->lockForUpdate()->first();

            if (DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $role->getKey())->exists()) {
                throw ValidationException::withMessages(['role' => __('Move its users to another role first.')]);
            }

            $role->delete();
        });

        Audit::record(AuditEvent::RoleDeleted, properties: ['name' => $name], causer: $actor);
    }
}
