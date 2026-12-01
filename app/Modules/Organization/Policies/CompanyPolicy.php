<?php

namespace App\Modules\Organization\Policies;

use App\Models\User;
use App\Modules\Organization\Models\Company;

class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('companies.view');
    }

    public function view(User $user, Company $company): bool
    {
        return $user->can('companies.view') && $user->canAccessCompany($company->id);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() && $user->can('companies.create');
    }

    public function update(User $user, Company $company): bool
    {
        return $user->can('companies.edit') && $user->canAccessCompany($company->id);
    }

    public function delete(User $user, Company $company): bool
    {
        return $user->isSuperAdmin() && $user->can('companies.delete');
    }
}
