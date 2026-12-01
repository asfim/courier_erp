<?php

namespace App\Modules\Hub\Policies;

use App\Models\User;
use App\Modules\Hub\Models\ParcelTransfer;

class ParcelTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hubs.view');
    }

    public function view(User $user, ParcelTransfer $transfer): bool
    {
        if (! $user->can('hubs.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user->canAccessCompany($transfer->company_id)) {
            return false;
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        return ($transfer->from_branch_id && $user->canAccessBranch($transfer->from_branch_id))
            || ($transfer->to_branch_id && $user->canAccessBranch($transfer->to_branch_id))
            || ($transfer->from_hub_id && $user->can('view', $transfer->fromHub))
            || ($transfer->to_hub_id && $user->can('view', $transfer->toHub));
    }

    public function create(User $user): bool
    {
        return $user->can('hubs.create');
    }

    public function approve(User $user, ParcelTransfer $transfer): bool
    {
        return $user->can('hubs.approve') && $this->view($user, $transfer);
    }

    public function dispatch(User $user, ParcelTransfer $transfer): bool
    {
        return $user->can('hubs.dispatch') && $this->view($user, $transfer);
    }

    public function receive(User $user, ParcelTransfer $transfer): bool
    {
        if (! $user->can('hubs.receive') || ! $this->view($user, $transfer)) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->hasCompanyWideScope()) {
            return true;
        }

        return ($transfer->to_branch_id && $user->canAccessBranch($transfer->to_branch_id))
            || ($transfer->to_hub_id && $user->can('view', $transfer->toHub));
    }
}
