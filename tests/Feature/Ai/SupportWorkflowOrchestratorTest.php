<?php

namespace Tests\Feature\Ai;

use App\Ai\Agents\DraftReplyAgent;
use App\Ai\Agents\InvestigationAgent;
use App\Ai\Agents\TicketTriageAgent;
use App\Enums\EscalationStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Enums\WorkflowStatus;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupportWorkflowOrchestratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_orchestrator_runs_multi_agent_workflow_auto_escalates_and_exposes_monitoring_and_retry(): void
    {
        TicketTriageAgent::fake([
            [
                'intent' => 'payment_status_mismatch',
                'suggested_category' => 'Payment & Billing',
                'suggested_priority' => 'high',
                'summary' => 'Customer paid subscription but invoice INV-1025 shows unpaid.',
                'extracted_entities' => ['INV-1025'],
                'confidence' => 0.95,
                'needs_human_review' => true,
                'review_reason' => 'Billing mismatch.',
            ],
            [
                'intent' => 'general_product_question',
                'suggested_category' => 'General Question',
                'suggested_priority' => 'low',
                'summary' => 'Follow-up general question.',
                'extracted_entities' => [],
                'confidence' => 0.95,
                'needs_human_review' => false,
                'review_reason' => '',
            ],
        ]);

        InvestigationAgent::fake([
            [
                'confirmed_facts' => [
                    'Invoice INV-1025 status is unpaid ($99.00).',
                    'Payment PAY-9001 status is succeeded ($99.00).',
                ],
                'discrepancy_detected' => true,
                'discrepancy_type' => 'payment_invoice_sync_mismatch',
                'possible_causes' => ['Delayed payment webhook reconciliation.'],
                'recommended_action' => 'Escalate to finance/billing team to sync invoice INV-1025.',
                'confidence' => 0.96,
            ],
            [
                'confirmed_facts' => ['Invoice INV-1025 is now synced and paid.'],
                'discrepancy_detected' => false,
                'discrepancy_type' => 'none',
                'possible_causes' => [],
                'recommended_action' => 'No further escalation needed.',
                'confidence' => 0.98,
            ],
        ]);

        DraftReplyAgent::fake([
            [
                'draft_body' => 'We confirmed payment PAY-9001 succeeded and have escalated INV-1025 to our billing team to sync your invoice.',
                'uncertainty_notes' => 'Confirm manual invoice sync before closing.',
            ],
            [
                'draft_body' => 'Here is the answer to your product question.',
                'uncertainty_notes' => '',
            ],
        ]);

        $company = Company::factory()->create();
        $agent = User::factory()->create();
        $customer = User::factory()->create();
        $company->users()->attach($agent->id, ['role' => UserRole::SupportAgent->value]);
        $company->users()->attach($customer->id, ['role' => UserRole::Customer->value]);

        $ticket = Ticket::factory()->create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'category_id' => TicketCategory::factory()->create(['company_id' => $company->id, 'name' => 'Payment & Billing'])->id,
            'status' => TicketStatus::Open,
            'subject' => 'Paid subscription still shows unpaid invoice',
            'description' => 'Payment succeeded but INV-1025 is unpaid.',
        ]);

        Sanctum::actingAs($agent);

        // 1. Trigger workflow via analyze endpoint
        $res = $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/analyze")
            ->assertCreated();

        $res->assertJsonPath('ticket.latest_workflow_run.status', WorkflowStatus::Escalated->value)
            ->assertJsonPath('ticket.latest_workflow_run.discrepancy_detected', true)
            ->assertJsonPath('ticket.active_escalation.status', EscalationStatus::Open->value)
            ->assertJsonCount(3, 'ticket.latest_workflow_run.executions');

        $this->assertEquals(TicketStatus::Escalated, $ticket->fresh()->status);

        $runId = $res->json('ticket.latest_workflow_run.id');
        $escalationId = $res->json('ticket.active_escalation.id');

        // 2. Monitoring list endpoint
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson('/api/v1/agent-executions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.escalated', 1);

        // 3. Ticket agent activity endpoint
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson("/api/v1/tickets/{$ticket->id}/agent-activity")
            ->assertOk()
            ->assertJsonCount(1, 'workflow_runs')
            ->assertJsonCount(1, 'escalations');

        // 4. Resolve escalation
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->patchJson("/api/v1/support/escalations/{$escalationId}/resolve")
            ->assertOk()
            ->assertJsonPath('data.status', EscalationStatus::Resolved->value);

        // 5. Retry workflow run
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/workflow-runs/{$runId}/retry")
            ->assertCreated()
            ->assertJsonPath('workflow_run.status', WorkflowStatus::Completed->value);
    }
}
