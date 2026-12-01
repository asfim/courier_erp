<?php

namespace App\Modules\Merchant\Policies;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;

class MerchantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('merchants.view');
    }

    public function view(User $user, Merchant $merchant): bool
    {
        if ($user->hasRole('Merchant')) {
            return (int) $merchant->user_id === (int) $user->id;
        }

        if (! $user->can('merchants.view') || ! $user->canAccessCompany($merchant->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        return $merchant->assigned_branch_id !== null && $user->canAccessBranch($merchant->assigned_branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('merchants.create');
    }

    public function update(User $user, Merchant $merchant): bool
    {
        if ($user->hasRole('Merchant')) {
            return (int) $merchant->user_id === (int) $user->id;
        }

        return $user->can('merchants.edit') && $this->view($user, $merchant);
    }

    public function approve(User $user, Merchant $merchant): bool
    {
        return $user->can('merchants.approve') && $user->canAccessCompany($merchant->company_id);
    }

    public function reject(User $user, Merchant $merchant): bool
    {
        return $user->can('merchants.reject') && $user->canAccessCompany($merchant->company_id);
    }

    public function delete(User $user, Merchant $merchant): bool
    {
        return $user->can('merchants.delete') && $user->canAccessCompany($merchant->company_id);
    }
}
