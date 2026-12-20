<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    private const DEFAULT_CATEGORIES = [
        'Payment & Billing' => 'Payment processing, charges, and reconciliation issues',
        'Invoice Issue' => 'Unpaid invoices, PDF receipts, and tax details',
        'Authentication' => 'Login, SSO, MFA, and password reset issues',
        'Subscription' => 'Plan upgrades, renewals, and seat changes',
        'Technical Issue' => 'Application errors, integrations, and API issues',
        'General Question' => 'Product usage and feature guidance',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{company_name: string, company_slug?: string|null, name: string, email: string, password: string}  $data
     * @return array{user: User, company: Company, role: string, token: string}
     */
    public function registerCompany(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $slug = ! empty($data['company_slug'])
                ? Str::slug($data['company_slug'])
                : $this->generateUniqueSlug($data['company_name']);

            $company = Company::create([
                'name' => $data['company_name'],
                'slug' => $slug,
                'status' => 'active',
            ]);

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $company->users()->attach($user->id, [
                'role' => UserRole::CompanyAdmin->value,
            ]);

            foreach (self::DEFAULT_CATEGORIES as $name => $description) {
                TicketCategory::create([
                    'company_id' => $company->id,
                    'name' => $name,
                    'description' => $description,
                    'is_active' => true,
                ]);
            }

            $this->auditLogger->log($company, $user, 'company.registered', $company, [
                'company_name' => $company->name,
                'slug' => $company->slug,
            ]);

            $token = $user->createToken('web-app')->plainTextToken;

            return [
                'user' => $user->load('companies'),
                'company' => $company,
                'role' => UserRole::CompanyAdmin->value,
                'token' => $token,
            ];
        });
    }

    /**
     * @param  array{company_slug: string, name: string, email: string, password: string}  $data
     * @return array{user: User, company: Company, role: string, token: string}
     */
    public function registerCustomer(array $data): array
    {
        $company = Company::where('slug', $data['company_slug'])
            ->where('status', 'active')
            ->first();

        if (! $company) {
            throw ValidationException::withMessages([
                'company_slug' => ['The specified company was not found or is inactive.'],
            ]);
        }

        return DB::transaction(function () use ($company, $data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $company->users()->attach($user->id, [
                'role' => UserRole::Customer->value,
            ]);

            $this->auditLogger->log($company, $user, 'customer.registered', $user);

            $token = $user->createToken('web-app')->plainTextToken;

            return [
                'user' => $user->load('companies'),
                'company' => $company,
                'role' => UserRole::Customer->value,
                'token' => $token,
            ];
        });
    }

    /**
     * @param  array{email: string, password: string}  $credentials
     * @return array{user: User, company: ?Company, role: ?string, token: string}
     */
    public function login(array $credentials): array
    {
        $user = User::with('companies')->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $company = $user->companies->first();
        $role = $company ? $user->roleInCompany($company)?->value : null;
        $token = $user->createToken('web-app')->plainTextToken;

        return [
            'user' => $user,
            'company' => $company,
            'role' => $role,
            'token' => $token,
        ];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    private function generateUniqueSlug(string $companyName): string
    {
        $base = Str::slug($companyName) ?: 'company';
        $slug = $base;
        $counter = 1;

        while (Company::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
