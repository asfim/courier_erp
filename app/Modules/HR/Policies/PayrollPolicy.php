<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Models\Payroll;

class PayrollPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hr.view');
    }

    public function view(User $user, Payroll $payroll): bool
    {
        if ($user->employee_id ?? false) {
            // Handled cleanly via user_id check below
        }

        if ($payroll->employee && (int) $payroll->employee->user_id === (int) $user->id) {
            return true;
        }

        return $user->can('hr.view')
            && ($user->isSuperAdmin() || $user->canAccessCompany($payroll->company_id));
    }

    public function create(User $user): bool
    {
        return $user->can('hr.create');
    }

    public function approve(User $user, Payroll $payroll): bool
    {
        return $user->can('hr.approve')
            && ($user->isSuperAdmin() || $user->canAccessCompany($payroll->company_id));
    }

    public function pay(User $user, Payroll $payroll): bool
    {
        return $user->can('hr.settle')
            && ($user->isSuperAdmin() || $user->canAccessCompany($payroll->company_id));
    }

    public function print(User $user, Payroll $payroll): bool
    {
        if ($payroll->employee && (int) $payroll->employee->user_id === (int) $user->id) {
            return true;
        }

        return ($user->can('hr.print') || $user->can('hr.view'))
            && ($user->isSuperAdmin() || $user->canAccessCompany($payroll->company_id));
    }
}
