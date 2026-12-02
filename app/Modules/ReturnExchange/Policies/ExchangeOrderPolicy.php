<?php

namespace App\Modules\ReturnExchange\Policies;

use App\Models\User;
use App\Modules\ReturnExchange\Models\ExchangeOrder;

class ExchangeOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('returns.view');
    }

    public function view(User $user, ExchangeOrder $exchange): bool
    {
        if (! $user->can('returns.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $exchange->merchant_id === (int) $user->merchant->id;
        }

        if ($user->hasRole('Customer')) {
            return (int) $exchange->created_by === (int) $user->id
                || ($user->customer && (int) $exchange->customer_id === (int) $user->customer->id);
        }

        if (! $user->canAccessCompany($exchange->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        $orig = $exchange->originalParcel;
        if (! $orig) {
            return false;
        }

        return $user->canAccessBranch($orig->origin_branch_id)
            || ($orig->destination_branch_id !== null && $user->canAccessBranch($orig->destination_branch_id));
    }

    public function create(User $user): bool
    {
        return $user->can('returns.create');
    }

    public function approve(User $user, ExchangeOrder $exchange): bool
    {
        return $user->can('returns.approve') && $this->view($user, $exchange);
    }

    public function reject(User $user, ExchangeOrder $exchange): bool
    {
        return $user->can('returns.reject') && $this->view($user, $exchange);
    }

    public function complete(User $user, ExchangeOrder $exchange): bool
    {
        return ($user->can('returns.edit') || $user->can('returns.approve') || $user->can('returns.receive'))
            && $this->view($user, $exchange);
    }
}
