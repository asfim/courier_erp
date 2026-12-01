<?php

namespace App\Modules\Settlement\Policies;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Settlement\Models\MerchantSettlement;

class MerchantSettlementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('settlements.view');
    }

    public function view(User $user, MerchantSettlement $settlement): bool
    {
        if (! $user->can('settlements.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $settlement->merchant_id === (int) $user->merchant->id;
        }

        if (! $user->canAccessCompany($settlement->company_id)) {
            return false;
        }

        if (! $user->hasCompanyWideScope() && $settlement->branch_id !== null) {
            return $user->canAccessBranch($settlement->branch_id);
        }

        return true;
    }

    public function viewWallet(User $user, Merchant $merchant): bool
    {
        if (! $user->can('settlements.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $merchant->id === (int) $user->merchant->id;
        }

        return $user->canAccessCompany($merchant->company_id);
    }

    public function create(User $user): bool
    {
        return $user->can('settlements.create');
    }

    public function approve(User $user, MerchantSettlement $settlement): bool
    {
        return $user->can('settlements.approve') && $this->view($user, $settlement);
    }

    public function reject(User $user, MerchantSettlement $settlement): bool
    {
        return $user->can('settlements.reject') && $this->view($user, $settlement);
    }

    public function pay(User $user, MerchantSettlement $settlement): bool
    {
        return $user->can('settlements.settle') && $this->view($user, $settlement);
    }

    public function reverse(User $user, MerchantSettlement $settlement): bool
    {
        return ($user->can('settlements.settle') || $user->can('settlements.reject'))
            && $this->view($user, $settlement);
    }

    public function print(User $user, MerchantSettlement $settlement): bool
    {
        return ($user->can('settlements.print') || $user->hasRole('Merchant'))
            && $this->view($user, $settlement);
    }
}
