<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function manageCategories(User $user, Company $company): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        return $user->roleInCompany($company)?->canManageCategories() ?? false;
    }

    public function manageUsers(User $user, Company $company): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        return $user->roleInCompany($company)?->canManageUsers() ?? false;
    }

    public function viewAuditLogs(User $user, Company $company): bool
    {
        return $this->manageUsers($user, $company);
    }
}
