<?php

namespace App\Modules\Organization\Policies;

use App\Models\User;
use App\Modules\Organization\Models\Department;

class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('departments.view');
    }

    public function view(User $user, Department $department): bool
    {
        if (! $user->can('departments.view') || ! $user->canAccessCompany($department->company_id)) {
            return false;
        }

        return $department->branch_id === null || $user->canAccessBranch($department->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('departments.create');
    }

    public function update(User $user, Department $department): bool
    {
        return $user->can('departments.edit') && $user->canAccessCompany($department->company_id);
    }

    public function delete(User $user, Department $department): bool
    {
        return $user->can('departments.delete') && $user->canAccessCompany($department->company_id);
    }
}
