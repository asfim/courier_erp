<?php

namespace App\Modules\Pricing\Policies;

use App\Models\User;
use App\Modules\Pricing\Models\PromoCode;

class PromoCodePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pricing.view');
    }

    public function view(User $user, PromoCode $promo): bool
    {
        if (! $user->can('pricing.view')) {
            return false;
        }

        return $user->isSuperAdmin() || $user->canAccessCompany($promo->company_id);
    }

    public function create(User $user): bool
    {
        return $user->can('pricing.create');
    }

    public function update(User $user, PromoCode $promo): bool
    {
        if (! $user->can('pricing.edit')) {
            return false;
        }

        return $user->isSuperAdmin() || $user->canAccessCompany($promo->company_id);
    }

    public function delete(User $user, PromoCode $promo): bool
    {
        if (! $user->can('pricing.delete')) {
            return false;
        }

        return $user->isSuperAdmin() || $user->canAccessCompany($promo->company_id);
    }
}
