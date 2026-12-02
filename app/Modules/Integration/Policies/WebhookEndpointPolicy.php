<?php

namespace App\Modules\Integration\Policies;

use App\Models\User;
use App\Modules\Integration\Models\WebhookEndpoint;

class WebhookEndpointPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('api_webhooks.view');
    }

    public function view(User $user, WebhookEndpoint $endpoint): bool
    {
        if (! $user->can('api_webhooks.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return $user->merchant && (int) $endpoint->merchant_id === (int) $user->merchant->id;
        }

        return $user->canAccessCompany($endpoint->company_id);
    }

    public function create(User $user): bool
    {
        return $user->can('api_webhooks.create') || ($user->hasRole('Merchant') && $user->can('api_webhooks.view'));
    }

    public function update(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->view($user, $endpoint)
            && ($user->can('api_webhooks.edit') || $user->hasRole('Merchant'));
    }

    public function delete(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->view($user, $endpoint)
            && ($user->can('api_webhooks.delete') || $user->hasRole('Merchant'));
    }
}
