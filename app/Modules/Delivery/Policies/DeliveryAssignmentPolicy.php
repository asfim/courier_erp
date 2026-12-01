<?php

namespace App\Modules\Delivery\Policies;

use App\Models\User;
use App\Modules\Delivery\Models\DeliveryAssignment;

class DeliveryAssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('deliveries.view');
    }

    public function view(User $user, DeliveryAssignment $assignment): bool
    {
        if (! $user->can('deliveries.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Delivery Man')) {
            return (int) $assignment->delivery_agent_id === (int) $user->id;
        }

        if (! $user->canAccessCompany($assignment->company_id)) {
            return false;
        }

        return $user->hasCompanyWideScope() || $user->canAccessBranch($assignment->branch_id);
    }

    public function assign(User $user): bool
    {
        return $user->can('deliveries.assign') || $user->can('parcels.assign');
    }

    public function execute(User $user, DeliveryAssignment $assignment): bool
    {
        if ($user->hasRole('Delivery Man')) {
            return $user->can('deliveries.edit') && (int) $assignment->delivery_agent_id === (int) $user->id;
        }

        return $user->can('deliveries.edit') && $this->view($user, $assignment);
    }
}
