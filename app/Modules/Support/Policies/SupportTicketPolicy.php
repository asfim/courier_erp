<?php

namespace App\Modules\Support\Policies;

use App\Models\User;
use App\Modules\Support\Models\SupportTicket;

class SupportTicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('support.view');
    }

    public function view(User $user, SupportTicket $ticket): bool
    {
        if (! $user->can('support.view')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasRole('Merchant')) {
            return (int) $ticket->created_by === (int) $user->id
                || ($user->merchant && (int) $ticket->merchant_id === (int) $user->merchant->id);
        }

        if ($user->hasRole('Customer')) {
            return (int) $ticket->created_by === (int) $user->id
                || ($user->customer && (int) $ticket->customer_id === (int) $user->customer->id);
        }

        return $user->canAccessCompany($ticket->company_id);
    }

    public function create(User $user): bool
    {
        return $user->can('support.create');
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket);
    }

    public function manage(User $user, SupportTicket $ticket): bool
    {
        return ($user->can('support.edit') || $user->can('support.assign'))
            && $this->view($user, $ticket);
    }
}
