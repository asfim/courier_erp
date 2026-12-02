<?php

namespace App\Modules\Accounting\Policies;

use App\Models\User;
use App\Modules\Accounting\Models\JournalEntry;

class JournalEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('accounting.view');
    }

    public function view(User $user, JournalEntry $entry): bool
    {
        return $user->can('accounting.view')
            && ($user->isSuperAdmin() || $user->canAccessCompany($entry->company_id));
    }

    public function create(User $user): bool
    {
        return $user->can('accounting.create');
    }

    public function reverse(User $user, JournalEntry $entry): bool
    {
        return ($user->can('accounting.approve') || $user->can('accounting.reject') || $user->can('accounting.edit'))
            && $this->view($user, $entry);
    }

    public function manageSettings(User $user): bool
    {
        return $user->can('accounting.manage_settings');
    }
}
