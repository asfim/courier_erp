<?php

namespace App\Modules\ReturnExchange\Policies;

use App\Models\User;
use App\Modules\ReturnExchange\Models\ReturnRequest;

class ReturnRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('returns.view');
    }

    public function view(User $user, ReturnRequest $returnRequest): bool
    {
        if (! $user->can('returns.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $returnRequest->merchant_id === (int) $user->merchant->id;
        }

        if ($user->hasRole('Customer')) {
            return (int) $returnRequest->requested_by === (int) $user->id
                || ($user->customer && (int) $returnRequest->customer_id === (int) $user->customer->id);
        }

        if (! $user->canAccessCompany($returnRequest->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        return $user->canAccessBranch($returnRequest->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('returns.create');
    }

    public function approve(User $user, ReturnRequest $returnRequest): bool
    {
        return $user->can('returns.approve') && $this->view($user, $returnRequest);
    }

    public function reject(User $user, ReturnRequest $returnRequest): bool
    {
        return $user->can('returns.reject') && $this->view($user, $returnRequest);
    }

    public function dispatch(User $user, ReturnRequest $returnRequest): bool
    {
        return $user->can('returns.dispatch') && $this->view($user, $returnRequest);
    }

    public function receive(User $user, ReturnRequest $returnRequest): bool
    {
        if (! $this->view($user, $returnRequest)) {
            return false;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $returnRequest->merchant_id === (int) $user->merchant->id;
        }

        return $user->can('returns.receive');
    }
}
