<?php

declare(strict_types=1);

namespace App\Actions\Roles;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

final class CreateRole
{
    /**
     * New roles start with no permissions; tick them in the matrix.
     *
     * @throws ValidationException
     */
    public function handle(User $actor, string $name): RoleModel
    {
        $slug = Str::slug($name);

        Validator::make(['name' => $slug], [
            'name' => ['required', 'string', 'max:64', Rule::unique('roles', 'name')->where('guard_name', 'web')],
        ], attributes: ['name' => __('Role name')])->validate();

        $role = RoleModel::query()->create(['name' => $slug, 'guard_name' => 'web']);

        Audit::record(AuditEvent::RoleCreated, $role, ['name' => $slug], $actor);

        return $role;
    }
}
