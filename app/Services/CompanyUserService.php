<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompanyUserService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, User>
     */
    public function listMembers(Company $company): Collection
    {
        return $company->users()
            ->orderBy('users.name')
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    public function listSupportStaff(Company $company): Collection
    {
        $roles = array_map(fn (UserRole $r) => $r->value, UserRole::supportStaffRoles());

        return $company->users()
            ->wherePivotIn('role', $roles)
            ->orderBy('users.name')
            ->get();
    }

    /**
     * @param  array{name: string, email: string, password: string, role: string}  $data
     */
    public function addMember(Company $company, User $actor, array $data): User
    {
        return DB::transaction(function () use ($company, $actor, $data) {
            $user = User::where('email', $data['email'])->first();

            if ($user) {
                if ($company->users()->where('users.id', $user->id)->exists()) {
                    throw ValidationException::withMessages([
                        'email' => ['This user is already a member of the company.'],
                    ]);
                }
            } else {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                ]);
            }

            $company->users()->attach($user->id, ['role' => $data['role']]);

            $this->auditLogger->log($company, $actor, 'company_user.added', $user, [
                'email' => $user->email,
                'role' => $data['role'],
            ]);

            return $company->users()->where('users.id', $user->id)->firstOrFail();
        });
    }

    public function updateRole(Company $company, User $member, User $actor, UserRole $newRole): User
    {
        if (! $company->users()->where('users.id', $member->id)->exists()) {
            abort(404, 'User is not a member of this company.');
        }

        $previousRole = $member->roleInCompany($company)?->value;

        if ($member->id === $actor->id && $previousRole === UserRole::CompanyAdmin->value && $newRole !== UserRole::CompanyAdmin) {
            $adminCount = $company->users()
                ->wherePivot('role', UserRole::CompanyAdmin->value)
                ->count();

            if ($adminCount <= 1) {
                throw ValidationException::withMessages([
                    'role' => ['Cannot demote the last company administrator.'],
                ]);
            }
        }

        $company->users()->updateExistingPivot($member->id, ['role' => $newRole->value]);

        $this->auditLogger->log($company, $actor, 'company_user.role_updated', $member, [
            'from' => $previousRole,
            'to' => $newRole->value,
        ]);

        return $company->users()->where('users.id', $member->id)->firstOrFail();
    }
}
