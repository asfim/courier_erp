<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Models\Role;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('roles.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->can('roles.view');
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() && $user->can('roles.create');
    }

    public function update(User $user, Role $role): bool
    {
        if ($role->name === 'Super Admin' && ! $user->isSuperAdmin()) {
            return false;
        }

        return $user->can('roles.edit');
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->isSuperAdmin() && $user->can('roles.delete') && ! $role->is_system;
    }
}
