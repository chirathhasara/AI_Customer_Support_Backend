<?php

namespace Tests\Feature\Api\V1;

use App\Ai\Agents\DraftReplyAgent;
use App\Ai\Agents\InvestigationAgent;
use App\Ai\Agents\TicketTriageAgent;
use App\Enums\DocumentStatus;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Embeddings;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_reindex_toggle_and_search_knowledge_with_tenant_isolation(): void
    {
        Storage::fake('local');

        $fixedVector = array_fill(0, 16, 0.25);
        config()->set('ai.embedding_dimensions', 16);
        config()->set('ai.ingest_sync', true);

        Embeddings::fake([
            [$fixedVector], // Company A upload
            [$fixedVector], // Company B upload
            [$fixedVector], // Company A search
            [$fixedVector], // Company A reindex
            [$fixedVector], // Company A search after disable
        ]);

        $companyA = Company::factory()->create(['name' => 'Acme ERP']);
        $companyB = Company::factory()->create(['name' => 'Beta SaaS']);

        $adminA = User::factory()->create();
        $adminB = User::factory()->create();

        $companyA->users()->attach($adminA->id, ['role' => UserRole::CompanyAdmin->value]);
        $companyB->users()->attach($adminB->id, ['role' => UserRole::CompanyAdmin->value]);

        // Upload doc for Company A
        Sanctum::actingAs($adminA);
        $uploadA = $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->post('/api/v1/knowledge/documents', [
                'title' => 'Payment Reconciliation Guide',
                'file' => UploadedFile::fake()->createWithContent(
                    'payment-guide.txt',
                    'If a subscription payment succeeded but the invoice still shows unpaid, check webhook retry queue and trigger manual invoice reconciliation.',
                ),
            ]);

        $uploadA->assertCreated()
            ->assertJsonPath('data.status', DocumentStatus::Indexed->value)
            ->assertJsonPath('data.chunk_count', 1)
            ->assertJsonPath('data.version', 1);

        $docAId = $uploadA->json('data.id');

        // Upload doc for Company B
        Sanctum::actingAs($adminB);
        $this->withHeader('X-Company-Id', (string) $companyB->id)
            ->post('/api/v1/knowledge/documents', [
                'title' => 'Beta Confidential Policy',
                'file' => UploadedFile::fake()->createWithContent(
                    'beta-secret.txt',
                    'Beta internal refund policy secret text.',
                ),
            ])->assertCreated();

        // Company A search only returns Company A's document (never Company B's)
        Sanctum::actingAs($adminA);
        $searchA = $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->postJson('/api/v1/knowledge/search', [
                'query' => 'unpaid invoice after payment',
            ]);

        $searchA->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.document_title', 'Payment Reconciliation Guide');

        // Re-index increments version
        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->postJson("/api/v1/knowledge/documents/{$docAId}/reindex")
            ->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.status', DocumentStatus::Indexed->value);

        // Disabling document excludes it from RAG search
        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->patchJson("/api/v1/knowledge/documents/{$docAId}", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->postJson('/api/v1/knowledge/search', [
                'query' => 'unpaid invoice after payment',
            ])
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_ai_ticket_analysis_attaches_rag_citations_to_draft_reply(): void
    {
        Storage::fake('local');

        $fixedVector = array_fill(0, 16, 0.25);
        config()->set('ai.embedding_dimensions', 16);
        config()->set('ai.ingest_sync', true);

        Embeddings::fake([
            [$fixedVector], // upload embedding
            [$fixedVector], // ticket RAG query embedding
        ]);

        TicketTriageAgent::fake([
            [
                'intent' => 'payment_status_mismatch',
                'suggested_category' => 'Payment & Billing',
                'suggested_priority' => 'high',
                'summary' => 'Invoice unpaid after successful payment.',
                'extracted_entities' => ['INV-1025'],
                'confidence' => 0.92,
                'needs_human_review' => true,
                'review_reason' => 'Verify webhook sync.',
            ],
        ]);

        InvestigationAgent::fake([
            [
                'confirmed_facts' => ['Invoice INV-1025 checked.'],
                'discrepancy_detected' => false,
                'discrepancy_type' => 'none',
                'possible_causes' => [],
                'recommended_action' => 'Reply to customer.',
                'confidence' => 0.9,
            ],
        ]);

        DraftReplyAgent::fake([
            [
                'draft_body' => 'Per our Payment Reconciliation Guide, webhook syncs can take up to 15 minutes; we are checking INV-1025 now.',
                'uncertainty_notes' => 'Confirm settlement timestamp before closing.',
            ],
        ]);

        $company = Company::factory()->create();
        $admin = User::factory()->create();
        $customer = User::factory()->create();
        $company->users()->attach($admin->id, ['role' => UserRole::CompanyAdmin->value]);
        $company->users()->attach($customer->id, ['role' => UserRole::Customer->value]);

        Sanctum::actingAs($admin);

        // Upload knowledge document
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->post('/api/v1/knowledge/documents', [
                'title' => 'Payment Reconciliation Guide',
                'file' => UploadedFile::fake()->createWithContent(
                    'reconciliation.txt',
                    'Webhook payment syncs can take up to 15 minutes to update invoice status.',
                ),
            ])->assertCreated();

        $ticket = Ticket::factory()->create([
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'category_id' => TicketCategory::factory()->create(['company_id' => $company->id])->id,
            'priority' => TicketPriority::Medium,
            'status' => TicketStatus::Open,
            'subject' => 'Invoice unpaid after payment',
            'description' => 'I paid 20 minutes ago and INV-1025 still shows unpaid.',
        ]);

        $response = $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/support/tickets/{$ticket->id}/ai/analyze");

        $response->assertCreated()
            ->assertJsonCount(1, 'draft.citations')
            ->assertJsonPath('draft.citations.0.document_title', 'Payment Reconciliation Guide');
    }
}
