<?php

namespace App\Modules\Hub\Policies;

use App\Models\User;
use App\Modules\Hub\Models\Hub;

class HubPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hubs.view');
    }

    public function view(User $user, Hub $hub): bool
    {
        if (! $user->can('hubs.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user->canAccessCompany($hub->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        return (int) $hub->manager_id === (int) $user->id
            || $hub->staff()->where('users.id', $user->id)->exists()
            || ($hub->branch_id !== null && $user->canAccessBranch($hub->branch_id));
    }

    public function create(User $user): bool
    {
        return $user->can('hubs.create');
    }

    public function update(User $user, Hub $hub): bool
    {
        return $user->can('hubs.edit') && $this->view($user, $hub);
    }
}
