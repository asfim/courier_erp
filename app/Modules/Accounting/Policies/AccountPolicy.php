<?php

namespace App\Modules\Accounting\Policies;

use App\Models\User;
use App\Modules\Accounting\Models\Account;

class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('accounting.view');
    }

    public function view(User $user, Account $account): bool
    {
        return $user->can('accounting.view')
            && ($user->isSuperAdmin() || $user->canAccessCompany($account->company_id));
    }

    public function create(User $user): bool
    {
        return $user->can('accounting.create');
    }

    public function update(User $user, Account $account): bool
    {
        return $user->can('accounting.edit') && $this->view($user, $account);
    }
}
