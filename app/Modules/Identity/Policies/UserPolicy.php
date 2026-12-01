<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return true;
        }

        if (! $actor->can('users.view')) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        if (! $actor->canAccessCompany($target->company_id)) {
            return false;
        }

        if ($actor->hasCompanyWideScope()) {
            return true;
        }

        return $target->primary_branch_id !== null && $actor->canAccessBranch($target->primary_branch_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('users.create');
    }

    public function update(User $actor, User $target): bool
    {
        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return false;
        }

        return $actor->can('users.edit') && $this->view($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        if ($actor->id === $target->id || $target->isSuperAdmin()) {
            return false;
        }

        return $actor->can('users.delete') && $this->view($actor, $target);
    }
}
