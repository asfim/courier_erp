<?php

namespace App\Modules\Integration\Policies;

use App\Models\User;
use App\Modules\Integration\Models\MerchantApiKey;

class MerchantApiKeyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('api_webhooks.view');
    }

    public function view(User $user, MerchantApiKey $key): bool
    {
        if (! $user->can('api_webhooks.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $key->merchant_id === (int) $user->merchant->id;
        }

        return $user->canAccessCompany($key->company_id);
    }

    public function create(User $user): bool
    {
        return $user->can('api_webhooks.create') || ($user->hasRole('Merchant') && $user->can('api_webhooks.view'));
    }

    public function delete(User $user, MerchantApiKey $key): bool
    {
        if (! $this->view($user, $key)) {
            return false;
        }

        return $user->can('api_webhooks.delete') || $user->hasRole('Merchant');
    }
}
