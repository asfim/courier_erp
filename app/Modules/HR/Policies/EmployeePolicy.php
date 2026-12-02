<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Models\Employee;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hr.view');
    }

    public function view(User $user, Employee $employee): bool
    {
        if (! $user->can('hr.view')) {
            return false;
        }

        return $user->isSuperAdmin() || $user->canAccessCompany($employee->company_id);
    }

    public function create(User $user): bool
    {
        return $user->can('hr.create');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->can('hr.edit') && $this->view($user, $employee);
    }

    public function approveLeave(User $user, Employee $employee): bool
    {
        return $user->can('hr.approve') && $this->view($user, $employee);
    }
}
