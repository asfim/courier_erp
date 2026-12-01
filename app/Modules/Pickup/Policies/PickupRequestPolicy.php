<?php

namespace App\Modules\Pickup\Policies;

use App\Models\User;
use App\Modules\Pickup\Models\PickupRequest;

class PickupRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pickups.view');
    }

    public function view(User $user, PickupRequest $pickup): bool
    {
        if (! $user->can('pickups.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $pickup->merchant_id === (int) $user->merchant->id;
        }

        if ($user->hasRole('Pickup Agent')) {
            return $pickup->assignments()->where('pickup_agent_id', $user->id)->exists();
        }

        if (! $user->canAccessCompany($pickup->company_id)) {
            return false;
        }

        return $user->hasCompanyWideScope() || $user->canAccessBranch($pickup->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('pickups.create');
    }

    public function approve(User $user, PickupRequest $pickup): bool
    {
        return $user->can('pickups.approve') && $this->view($user, $pickup);
    }

    public function reject(User $user, PickupRequest $pickup): bool
    {
        return $user->can('pickups.reject') && $this->view($user, $pickup);
    }

    public function assign(User $user, PickupRequest $pickup): bool
    {
        return $user->can('pickups.assign') && $this->view($user, $pickup);
    }

    public function collect(User $user, PickupRequest $pickup): bool
    {
        if ($user->hasRole('Pickup Agent')) {
            return $user->can('pickups.receive')
                && $pickup->assignments()->where('pickup_agent_id', $user->id)->whereIn('status', ['assigned', 'accepted'])->exists();
        }

        return $user->can('pickups.receive') && $this->view($user, $pickup);
    }
}
