<?php

namespace Tests\Feature\Api\V1;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_manage_categories_users_and_view_audit_logs(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create();
        $company->users()->attach($admin->id, ['role' => UserRole::CompanyAdmin->value]);

        Sanctum::actingAs($admin);

        // Create category
        $cat = $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson('/api/v1/admin/categories', [
                'name' => 'API & Webhooks',
                'description' => 'Developer integration issues',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'API & Webhooks');

        $categoryId = $cat->json('data.id');

        // Update category
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->patchJson("/api/v1/admin/categories/{$categoryId}", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Add support agent user
        $member = $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson('/api/v1/admin/users', [
                'name' => 'Liam Support',
                'email' => 'liam@acme.test',
                'password' => 'password123',
                'role' => UserRole::SupportAgent->value,
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', UserRole::SupportAgent->value);

        $memberId = $member->json('data.id');

        // Promote to manager
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->patchJson("/api/v1/admin/users/{$memberId}/role", [
                'role' => UserRole::SupportManager->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.role', UserRole::SupportManager->value);

        // Audit logs recorded
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }
}
