<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Company;
use RuntimeException;

class TenantContext
{
    private ?Company $company = null;

    private ?UserRole $role = null;

    public function set(Company $company, ?UserRole $role): void
    {
        $this->company = $company;
        $this->role = $role;
    }

    public function clear(): void
    {
        $this->company = null;
        $this->role = null;
    }

    public function company(): Company
    {
        if (! $this->company) {
            throw new RuntimeException('Tenant context has not been resolved for this request.');
        }

        return $this->company;
    }

    public function companyOrNull(): ?Company
    {
        return $this->company;
    }

    public function companyId(): int
    {
        return $this->company()->id;
    }

    public function role(): ?UserRole
    {
        return $this->role;
    }
}
