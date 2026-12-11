<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

final class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function update(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function delete(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }
}
