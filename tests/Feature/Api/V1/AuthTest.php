<?php

namespace Tests\Feature\Api\V1;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_registration_creates_company_admin_and_default_categories(): void
    {
        $response = $this->postJson('/api/v1/auth/register-company', [
            'company_name' => 'Nova ERP',
            'company_slug' => 'nova-erp',
            'name' => 'Jane Doe',
            'email' => 'jane@nova.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user', 'active_company', 'active_role'])
            ->assertJsonPath('active_company.slug', 'nova-erp')
            ->assertJsonPath('active_role', UserRole::CompanyAdmin->value);

        $this->assertDatabaseHas('companies', ['slug' => 'nova-erp']);
        $this->assertDatabaseHas('ticket_categories', ['name' => 'Payment & Billing']);
    }

    public function test_customer_can_register_under_existing_company_and_login(): void
    {
        $company = Company::factory()->create(['slug' => 'acme-erp']);

        $register = $this->postJson('/api/v1/auth/register-customer', [
            'company_slug' => 'acme-erp',
            'name' => 'Sam Customer',
            'email' => 'sam@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $register->assertCreated()
            ->assertJsonPath('active_company.id', $company->id)
            ->assertJsonPath('active_role', UserRole::Customer->value);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'sam@example.com',
            'password' => 'password123',
        ]);

        $login->assertOk()
            ->assertJsonStructure(['token', 'user', 'active_company', 'active_role']);

        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'sam@example.com');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        User::factory()->create(['email' => 'real@example.com', 'password' => 'secret123']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'real@example.com',
            'password' => 'wrongpass',
        ])->assertUnprocessable();
    }
}
