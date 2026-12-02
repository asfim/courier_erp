<?php

namespace App\Modules\Fleet\Policies;

use App\Models\User;
use App\Modules\Fleet\Models\Vehicle;

class VehiclePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('fleet.view');
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $user->can('fleet.view')
            && ($user->isSuperAdmin() || $user->canAccessCompany($vehicle->company_id));
    }

    public function create(User $user): bool
    {
        return $user->can('fleet.create');
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $user->can('fleet.edit') && $this->view($user, $vehicle);
    }

    public function delete(User $user, Vehicle $vehicle): bool
    {
        return $user->can('fleet.delete') && $this->view($user, $vehicle);
    }
}
