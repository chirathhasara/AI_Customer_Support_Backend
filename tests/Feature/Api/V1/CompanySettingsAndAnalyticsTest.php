<?php

namespace Tests\Feature\Api\V1;

use App\Ai\Agents\DraftReplyAgent;
use App\Ai\Agents\TicketTriageAgent;
use App\Enums\AgentExecutionStatus;
use App\Enums\AiDraftStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Enums\WorkflowStatus;
use App\Models\AgentExecution;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketAiDraft;
use App\Models\TicketCategory;
use App\Models\TicketFeedback;
use App\Models\User;
use App\Models\WorkflowRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanySettingsAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_update_settings_and_enforce_monthly_token_limit(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create();
        $customer = User::factory()->create();
        $company->users()->attach($admin->id, ['role' => UserRole::CompanyAdmin->value]);
        $company->users()->attach($customer->id, ['role' => UserRole::Customer->value]);

        Sanctum::actingAs($admin);

        // Fetch default settings
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.default_ai_model', 'gemini-2.5-flash')
            ->assertJsonPath('data.escalation_confidence_threshold', 0.7);

        // Update settings including monthly token limit
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->patchJson('/api/v1/admin/settings', [
                'default_ai_model' => 'gemini-2.5-pro',
                'escalation_confidence_threshold' => 0.85,
                'monthly_ai_token_limit' => 1000,
            ])
            ->assertOk()
            ->assertJsonPath('data.default_ai_model', 'gemini-2.5-pro')
            ->assertJsonPath('data.monthly_ai_token_limit', 1000);

        $ticket = Ticket::factory()->create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'category_id' => TicketCategory::factory()->create(['company_id' => $company->id])->id,
        ]);

        // Simulate existing token usage exceeding monthly limit
        AgentExecution::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket->id,
            'agent_name' => 'TicketTriageAgent',
            'provider' => 'gemini',
            'model' => 'gemini-2.5-pro',
            'status' => AgentExecutionStatus::Completed,
            'input_tokens' => 700,
            'output_tokens' => 400,
        ]);

        TicketTriageAgent::fake([]);
        DraftReplyAgent::fake([]);

        // New AI run must be blocked with 429
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/analyze")
            ->assertTooManyRequests();
    }

    public function test_analytics_returns_tenant_scoped_support_and_ai_kpis(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $managerA = User::factory()->create();
        $customerA = User::factory()->create();
        $customerB = User::factory()->create();

        $companyA->users()->attach($managerA->id, ['role' => UserRole::SupportManager->value]);
        $companyA->users()->attach($customerA->id, ['role' => UserRole::Customer->value]);
        $companyB->users()->attach($customerB->id, ['role' => UserRole::Customer->value]);

        $catA = TicketCategory::factory()->create(['company_id' => $companyA->id, 'name' => 'Billing']);

        $resolvedTicket = Ticket::factory()->create([
            'company_id' => $companyA->id,
            'customer_id' => $customerA->id,
            'category_id' => $catA->id,
            'status' => TicketStatus::Resolved,
            'created_at' => now()->subHours(4),
            'resolved_at' => now(),
        ]);

        Ticket::factory()->create([
            'company_id' => $companyA->id,
            'customer_id' => $customerA->id,
            'category_id' => $catA->id,
            'status' => TicketStatus::Open,
        ]);

        // Company B ticket must not leak into Company A analytics
        Ticket::factory()->create([
            'company_id' => $companyB->id,
            'customer_id' => $customerB->id,
            'category_id' => TicketCategory::factory()->create(['company_id' => $companyB->id])->id,
        ]);

        TicketFeedback::create([
            'company_id' => $companyA->id,
            'ticket_id' => $resolvedTicket->id,
            'customer_id' => $customerA->id,
            'rating' => 5,
            'comment' => 'Great support!',
        ]);

        WorkflowRun::create([
            'company_id' => $companyA->id,
            'ticket_id' => $resolvedTicket->id,
            'status' => WorkflowStatus::Escalated,
        ]);

        TicketAiDraft::create([
            'company_id' => $companyA->id,
            'ticket_id' => $resolvedTicket->id,
            'draft_body' => 'Draft 1',
            'status' => AiDraftStatus::Approved,
        ]);

        TicketAiDraft::create([
            'company_id' => $companyA->id,
            'ticket_id' => $resolvedTicket->id,
            'draft_body' => 'Draft 2',
            'status' => AiDraftStatus::Rejected,
        ]);

        Sanctum::actingAs($managerA);

        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->getJson('/api/v1/admin/analytics?range=30d')
            ->assertOk()
            ->assertJsonPath('data.support.total_tickets', 2)
            ->assertJsonPath('data.support.resolved_tickets', 1)
            ->assertJsonPath('data.support.avg_csat_rating', 5)
            ->assertJsonPath('data.ai.total_workflow_runs', 1)
            ->assertJsonPath('data.ai.escalation_rate_pct', 100)
            ->assertJsonPath('data.ai.draft_acceptance_rate_pct', 50);
    }
}
