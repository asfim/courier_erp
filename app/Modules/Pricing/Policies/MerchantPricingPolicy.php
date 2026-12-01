<?php

namespace App\Modules\Pricing\Policies;

use App\Models\User;
use App\Modules\Pricing\Models\MerchantPricing;

class MerchantPricingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pricing.view');
    }

    public function view(User $user, MerchantPricing $override): bool
    {
        if (! $user->can('pricing.view')) {
            return false;
        }

        return $user->isSuperAdmin() || $user->canAccessCompany($override->company_id);
    }

    public function create(User $user): bool
    {
        return $user->can('pricing.create');
    }

    public function delete(User $user, MerchantPricing $override): bool
    {
        if (! $user->can('pricing.delete')) {
            return false;
        }

        return $user->isSuperAdmin() || $user->canAccessCompany($override->company_id);
    }
}
