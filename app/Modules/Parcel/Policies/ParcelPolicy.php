<?php

namespace App\Modules\Parcel\Policies;

use App\Models\User;
use App\Modules\Parcel\Models\Parcel;

class ParcelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('parcels.view');
    }

    public function view(User $user, Parcel $parcel): bool
    {
        if (! $user->can('parcels.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $parcel->merchant_id === (int) $user->merchant->id;
        }

        if ($user->hasRole('Customer')) {
            return $user->customer && (int) $parcel->customer_id === (int) $user->customer->id;
        }

        if ($user->hasRole('Delivery Man')) {
            return $parcel->deliveryAssignments()->where('delivery_agent_id', $user->id)->exists();
        }

        if (! $user->canAccessCompany($parcel->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        return $user->canAccessBranch($parcel->origin_branch_id)
            || ($parcel->destination_branch_id !== null && $user->canAccessBranch($parcel->destination_branch_id))
            || ($parcel->current_branch_id !== null && $user->canAccessBranch($parcel->current_branch_id));
    }

    public function create(User $user): bool
    {
        return $user->can('parcels.create');
    }

    public function update(User $user, Parcel $parcel): bool
    {
        return $user->can('parcels.edit') && $this->view($user, $parcel) && $parcel->isEditable();
    }

    public function cancel(User $user, Parcel $parcel): bool
    {
        if ($user->hasRole('Merchant')) {
            return $user->merchant
                && (int) $parcel->merchant_id === (int) $user->merchant->id
                && $parcel->isEditable();
        }

        return ($user->can('parcels.delete') || $user->can('parcels.edit'))
            && $this->view($user, $parcel)
            && $parcel->isCancellable();
    }

    public function approve(User $user, Parcel $parcel): bool
    {
        return $user->can('parcels.approve') && $this->view($user, $parcel);
    }

    public function transitionStatus(User $user, Parcel $parcel): bool
    {
        if ($user->hasAnyRole(['Merchant', 'Customer'])) {
            return false;
        }

        return ($user->can('parcels.edit') || $user->can('parcels.receive') || $user->can('parcels.dispatch'))
            && $this->view($user, $parcel);
    }

    public function print(User $user, Parcel $parcel): bool
    {
        return $user->can('parcels.print') && $this->view($user, $parcel);
    }
}
