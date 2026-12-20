<?php

namespace Tests\Feature\Api\V1;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupportDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_agent_can_filter_assign_reply_add_internal_note_and_resolve(): void
    {
        $company = Company::factory()->create();
        $category = TicketCategory::factory()->create(['company_id' => $company->id]);
        $agent = User::factory()->create();
        $customer = User::factory()->create();

        $company->users()->attach($agent->id, ['role' => UserRole::SupportAgent->value]);
        $company->users()->attach($customer->id, ['role' => UserRole::Customer->value]);

        $ticket = Ticket::factory()->create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'category_id' => $category->id,
            'status' => TicketStatus::Open,
            'priority' => TicketPriority::Medium,
        ]);

        Sanctum::actingAs($agent);

        // Queue listing with summary counts
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson('/api/v1/support/tickets?status=open')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.open', 1);

        // Assign to agent
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/assign", [
                'assigned_to' => $agent->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assigned_to', $agent->id)
            ->assertJsonPath('data.status', TicketStatus::InProgress->value);

        // Update priority
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->patchJson("/api/v1/support/tickets/{$ticket->id}/priority", [
                'priority' => 'urgent',
            ])
            ->assertOk()
            ->assertJsonPath('data.priority', 'urgent');

        // Add internal note
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/reply", [
                'body' => 'Internal note: checking Stripe webhook.',
                'is_internal' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', true);

        // Add public reply
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/reply", [
                'body' => 'We synced your invoice status!',
                'is_internal' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', false);

        // Support view sees both internal note and public reply
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson("/api/v1/support/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.messages');

        // Resolve ticket
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/resolve")
            ->assertOk()
            ->assertJsonPath('data.status', TicketStatus::Resolved->value);

        // Customer view must NOT see the internal note
        Sanctum::actingAs($customer);
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonPath('data.messages.0.is_internal', false);
    }
}
