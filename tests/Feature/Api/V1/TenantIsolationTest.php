<?php

namespace Tests\Feature\Api\V1;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_a_staff_cannot_access_company_b_tickets_or_switch_tenant_header(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $adminA = User::factory()->create();
        $customerB = User::factory()->create();

        $companyA->users()->attach($adminA->id, ['role' => UserRole::CompanyAdmin->value]);
        $companyB->users()->attach($customerB->id, ['role' => UserRole::Customer->value]);

        $catB = TicketCategory::factory()->create(['company_id' => $companyB->id]);
        $ticketB = Ticket::factory()->create([
            'company_id' => $companyB->id,
            'customer_id' => $customerB->id,
            'category_id' => $catB->id,
        ]);

        Sanctum::actingAs($adminA);

        // Using Company A header cannot view Company B ticket
        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->getJson("/api/v1/support/tickets/{$ticketB->id}")
            ->assertForbidden();

        // Spoofing Company B header is rejected by ResolveTenantContext middleware
        $this->withHeader('X-Company-Id', (string) $companyB->id)
            ->getJson("/api/v1/support/tickets/{$ticketB->id}")
            ->assertForbidden();

        // Support queue only returns Company A tickets (0)
        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->getJson('/api/v1/support/tickets')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_customer_cannot_access_other_customers_tickets_or_support_routes(): void
    {
        $company = Company::factory()->create();
        $customer1 = User::factory()->create();
        $customer2 = User::factory()->create();

        $company->users()->attach($customer1->id, ['role' => UserRole::Customer->value]);
        $company->users()->attach($customer2->id, ['role' => UserRole::Customer->value]);

        $ticket2 = Ticket::factory()->create([
            'company_id' => $company->id,
            'customer_id' => $customer2->id,
            'category_id' => TicketCategory::factory()->create(['company_id' => $company->id])->id,
        ]);

        Sanctum::actingAs($customer1);

        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson("/api/v1/tickets/{$ticket2->id}")
            ->assertForbidden();

        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson('/api/v1/support/tickets')
            ->assertForbidden();

        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
    }
}
