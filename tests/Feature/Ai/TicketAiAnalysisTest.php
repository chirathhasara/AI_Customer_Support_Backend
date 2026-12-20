<?php

namespace Tests\Feature\Ai;

use App\Ai\Agents\DraftReplyAgent;
use App\Ai\Agents\InvestigationAgent;
use App\Ai\Agents\TicketTriageAgent;
use App\Enums\AiDraftStatus;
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

class TicketAiAnalysisTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_agent_can_analyze_ticket_apply_triage_and_approve_edited_draft(): void
    {
        TicketTriageAgent::fake([
            [
                'intent' => 'payment_status_mismatch',
                'suggested_category' => 'Payment & Billing',
                'suggested_priority' => 'high',
                'summary' => 'Customer paid for subscription but invoice INV-1025 still shows unpaid.',
                'extracted_entities' => ['INV-1025', 'monthly subscription'],
                'confidence' => 0.94,
                'needs_human_review' => false,
                'review_reason' => '',
            ],
        ]);

        InvestigationAgent::fake([
            [
                'confirmed_facts' => ['Invoice INV-1025 checked.'],
                'discrepancy_detected' => false,
                'discrepancy_type' => 'none',
                'possible_causes' => [],
                'recommended_action' => 'Follow up with customer.',
                'confidence' => 0.9,
            ],
        ]);

        DraftReplyAgent::fake([
            [
                'draft_body' => 'Hi Alex, thanks for reporting this. We are checking why invoice INV-1025 still shows unpaid and will follow up shortly.',
                'uncertainty_notes' => 'Verify payment gateway settlement for INV-1025 before confirming invoice status.',
            ],
        ]);

        $company = Company::factory()->create(['name' => 'Acme ERP']);
        $billingCategory = TicketCategory::factory()->create([
            'company_id' => $company->id,
            'name' => 'Payment & Billing',
        ]);
        $generalCategory = TicketCategory::factory()->create([
            'company_id' => $company->id,
            'name' => 'General Question',
        ]);

        $agent = User::factory()->create();
        $customer = User::factory()->create(['name' => 'Alex Rivera']);

        $company->users()->attach($agent->id, ['role' => UserRole::SupportAgent->value]);
        $company->users()->attach($customer->id, ['role' => UserRole::Customer->value]);

        $ticket = Ticket::factory()->create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'category_id' => $generalCategory->id,
            'priority' => TicketPriority::Low,
            'status' => TicketStatus::Open,
            'subject' => 'Paid subscription still shows unpaid invoice',
            'description' => 'I paid for my monthly subscription, but INV-1025 is still unpaid.',
        ]);

        Sanctum::actingAs($agent);

        // 1. Trigger AI analysis
        $analyze = $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/analyze");

        $analyze->assertCreated()
            ->assertJsonPath('analysis.intent', 'payment_status_mismatch')
            ->assertJsonPath('analysis.suggested_category_id', $billingCategory->id)
            ->assertJsonPath('analysis.suggested_priority', 'high')
            ->assertJsonPath('analysis.needs_human_review', false)
            ->assertJsonPath('draft.status', AiDraftStatus::Pending->value)
            ->assertJsonCount(3, 'ticket.agent_executions');

        $draftId = $analyze->json('draft.id');

        // 2. Apply suggested category and priority
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/apply-triage", [
                'apply_category' => true,
                'apply_priority' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.category_id', $billingCategory->id)
            ->assertJsonPath('data.priority', 'high');

        // 3. Approve & send edited draft reply
        $editedReply = 'Hi Alex, we confirmed your payment and our billing team is syncing INV-1025 now.';

        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/drafts/{$draftId}/approve", [
                'body' => $editedReply,
            ])
            ->assertOk()
            ->assertJsonPath('draft.status', AiDraftStatus::Approved->value)
            ->assertJsonPath('message.body', $editedReply)
            ->assertJsonPath('message.is_internal', false);

        $this->assertEquals(TicketStatus::WaitingCustomer, $ticket->fresh()->status);

        // 4. Customer cannot see internal AI analysis or trigger AI endpoints
        Sanctum::actingAs($customer);
        $customerView = $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertOk();

        $this->assertArrayNotHasKey('latest_ai_analysis', $customerView->json('data'));
        $this->assertArrayNotHasKey('latest_pending_ai_draft', $customerView->json('data'));

        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/analyze")
            ->assertForbidden();
    }

    public function test_support_agent_can_reject_ai_draft_without_sending_message(): void
    {
        TicketTriageAgent::fake([
            [
                'intent' => 'refund_request',
                'suggested_category' => 'Payment & Billing',
                'suggested_priority' => 'high',
                'summary' => 'Customer requests a refund.',
                'extracted_entities' => ['refund'],
                'confidence' => 0.88,
                'needs_human_review' => true,
                'review_reason' => 'Refunds require manager approval.',
            ],
        ]);

        InvestigationAgent::fake([
            [
                'confirmed_facts' => ['Invoice INV-1025 checked.'],
                'discrepancy_detected' => false,
                'discrepancy_type' => 'none',
                'possible_causes' => [],
                'recommended_action' => 'Follow up with customer.',
                'confidence' => 0.9,
            ],
        ]);

        DraftReplyAgent::fake([
            [
                'draft_body' => 'We have received your refund request and are reviewing it.',
                'uncertainty_notes' => 'Check refund eligibility policy first.',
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
            'category_id' => TicketCategory::factory()->create(['company_id' => $company->id])->id,
        ]);

        Sanctum::actingAs($agent);

        $analyze = $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/analyze")
            ->assertCreated();

        $draftId = $analyze->json('draft.id');

        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/drafts/{$draftId}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', AiDraftStatus::Rejected->value);

        $this->assertDatabaseCount('ticket_messages', 0);
    }
}
