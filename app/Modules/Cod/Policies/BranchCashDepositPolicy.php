<?php

namespace App\Modules\Cod\Policies;

use App\Models\User;
use App\Modules\Cod\Models\BranchCashDeposit;

class BranchCashDepositPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('cod.view');
    }

    public function view(User $user, BranchCashDeposit $deposit): bool
    {
        if (! $user->can('cod.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Delivery Man')) {
            return (int) $deposit->delivery_agent_id === (int) $user->id;
        }

        if (! $user->canAccessCompany($deposit->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        return $user->canAccessBranch($deposit->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('cod.create');
    }

    public function verify(User $user, BranchCashDeposit $deposit): bool
    {
        if (! $this->view($user, $deposit)) {
            return false;
        }

        if (! ($user->can('cod.receive') || $user->can('cod.approve'))) {
            return false;
        }

        return $user->isSuperAdmin() || (int) $deposit->delivery_agent_id !== (int) $user->id;
    }

    public function reject(User $user, BranchCashDeposit $deposit): bool
    {
        if (! $this->view($user, $deposit)) {
            return false;
        }

        if (! ($user->can('cod.receive') || $user->can('cod.reject'))) {
            return false;
        }

        return $user->isSuperAdmin() || (int) $deposit->delivery_agent_id !== (int) $user->id;
    }
}
