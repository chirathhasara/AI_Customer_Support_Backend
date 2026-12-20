<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'is_platform_admin'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
        ];
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function submittedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'customer_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to');
    }

    public function roleInCompany(int|Company $company): ?UserRole
    {
        $companyId = $company instanceof Company ? $company->id : $company;

        $membership = $this->relationLoaded('companies')
            ? $this->companies->firstWhere('id', $companyId)
            : $this->companies()->where('companies.id', $companyId)->first();

        if (! $membership || ! $membership->pivot?->role) {
            return null;
        }

        return UserRole::tryFrom($membership->pivot->role);
    }

    public function isSupportStaffIn(int|Company $company): bool
    {
        if ($this->is_platform_admin) {
            return true;
        }

        return $this->roleInCompany($company)?->isSupportStaff() ?? false;
    }
}
