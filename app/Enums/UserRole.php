<?php

namespace App\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case SupportAgent = 'support_agent';
    case SupportManager = 'support_manager';
    case CompanyAdmin = 'company_admin';

    /**
     * @return list<self>
     */
    public static function supportStaffRoles(): array
    {
        return [
            self::SupportAgent,
            self::SupportManager,
            self::CompanyAdmin,
        ];
    }

    public function isSupportStaff(): bool
    {
        return in_array($this, self::supportStaffRoles(), true);
    }

    public function canManageCategories(): bool
    {
        return in_array($this, [self::SupportManager, self::CompanyAdmin], true);
    }

    public function canManageUsers(): bool
    {
        return $this === self::CompanyAdmin;
    }
}
