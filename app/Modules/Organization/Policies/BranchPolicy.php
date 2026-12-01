<?php

namespace App\Modules\Organization\Policies;

use App\Models\User;
use App\Modules\Organization\Models\Branch;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('branches.view');
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->can('branches.view') && $user->canAccessBranch($branch->id);
    }

    public function create(User $user): bool
    {
        return $user->can('branches.create') && ($user->isSuperAdmin() || $user->hasCompanyWideScope());
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->can('branches.edit') && $user->canAccessBranch($branch->id);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->can('branches.delete') && $user->canAccessCompany($branch->company_id) && ! $branch->is_head_office;
    }

    public function assignStaff(User $user, Branch $branch): bool
    {
        return $user->can('branches.assign') && $user->canAccessBranch($branch->id);
    }
}
