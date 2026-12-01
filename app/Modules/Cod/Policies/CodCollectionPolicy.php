<?php

namespace App\Modules\Cod\Policies;

use App\Models\User;
use App\Modules\Cod\Models\CodCollection;

class CodCollectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('cod.view');
    }

    public function view(User $user, CodCollection $cod): bool
    {
        if (! $user->can('cod.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Delivery Man')) {
            return (int) $cod->delivery_agent_id === (int) $user->id;
        }

        if (! $user->canAccessCompany($cod->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        return $user->canAccessBranch($cod->branch_id);
    }

    public function adjust(User $user, CodCollection $cod): bool
    {
        return $this->view($user, $cod)
            && ($user->can('cod.approve') || $user->can('cod.settle'));
    }

    public function export(User $user): bool
    {
        return $user->can('cod.export');
    }
}
