<?php

namespace App\Modules\Customer\Policies;

use App\Models\User;
use App\Modules\Customer\Models\Customer;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('customers.view');
    }

    public function view(User $user, Customer $customer): bool
    {
        if ($user->hasRole('Customer')) {
            return (int) $customer->user_id === (int) $user->id;
        }

        if (! $user->can('customers.view') || ! $user->canAccessCompany($customer->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        return $customer->branch_id === null || $user->canAccessBranch($customer->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('customers.create');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->can('customers.edit') && $this->view($user, $customer);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->can('customers.delete') && $user->canAccessCompany($customer->company_id);
    }
}
