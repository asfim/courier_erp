<?php

namespace App\Modules\Pricing\Policies;

use App\Models\User;
use App\Modules\Pricing\Models\PricingRule;

class PricingRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pricing.view');
    }

    public function view(User $user, PricingRule $rule): bool
    {
        if (! $user->can('pricing.view')) {
            return false;
        }

        return $user->isSuperAdmin()
            || $rule->company_id === null
            || $user->canAccessCompany($rule->company_id);
    }

    public function create(User $user): bool
    {
        return $user->can('pricing.create');
    }

    public function update(User $user, PricingRule $rule): bool
    {
        if (! $user->can('pricing.edit')) {
            return false;
        }

        return $user->isSuperAdmin()
            || ($rule->company_id !== null && $user->canAccessCompany($rule->company_id));
    }

    public function delete(User $user, PricingRule $rule): bool
    {
        if (! $user->can('pricing.delete')) {
            return false;
        }

        return $user->isSuperAdmin()
            || ($rule->company_id !== null && $user->canAccessCompany($rule->company_id));
    }
}
