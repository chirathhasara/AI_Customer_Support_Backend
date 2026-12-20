<?php

namespace Tests\Feature\Api\V1;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\CompanyWebhook;
use App\Models\TicketCategory;
use App\Models\User;
use App\Notifications\TicketCreatedNotification;
use App\Notifications\TicketRepliedNotification;
use App\Notifications\TicketResolvedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WebhookAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_lifecycle_sends_notifications_and_signed_webhooks_for_subscribed_tenant(): void
    {
        Notification::fake();
        Http::fake([
            'https://crm.acme.test/*' => Http::response(['ok' => true], 200),
            'https://crm.beta.test/*' => Http::response(['ok' => true], 200),
        ]);

        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $adminA = User::factory()->create();
        $customerA = User::factory()->create();

        $companyA->users()->attach($adminA->id, ['role' => UserRole::CompanyAdmin->value]);
        $companyA->users()->attach($customerA->id, ['role' => UserRole::Customer->value]);

        $catA = TicketCategory::factory()->create(['company_id' => $companyA->id]);

        // Create webhook for Company A via API
        Sanctum::actingAs($adminA);
        $webhookRes = $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->postJson('/api/v1/admin/webhooks', [
                'name' => 'Acme CRM Sync',
                'url' => 'https://crm.acme.test/webhook',
                'secret' => 'super-secret-signing-key',
                'events' => ['ticket.created', 'ticket.replied', 'ticket.resolved'],
            ])
            ->assertCreated();

        $webhookAId = $webhookRes->json('data.id');

        // Create webhook for Company B (must never fire for Company A events)
        CompanyWebhook::create([
            'company_id' => $companyB->id,
            'name' => 'Beta ERP',
            'url' => 'https://crm.beta.test/webhook',
            'secret' => 'beta-secret-key',
            'events' => ['ticket.created', 'ticket.replied', 'ticket.resolved'],
            'is_active' => true,
        ]);

        // 1. Customer creates ticket -> TicketCreatedNotification + ticket.created webhook
        Sanctum::actingAs($customerA);
        $ticketRes = $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->postJson('/api/v1/tickets', [
                'subject' => 'Webhook test ticket',
                'description' => 'Testing outbound webhook and notification.',
                'category_id' => $catA->id,
            ])
            ->assertCreated();

        $ticketId = $ticketRes->json('data.id');
        Notification::assertSentTo($customerA, TicketCreatedNotification::class);

        // 2. Support agent replies & resolves -> TicketRepliedNotification + TicketResolvedNotification
        Sanctum::actingAs($adminA);
        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->postJson("/api/v1/support/tickets/{$ticketId}/reply", [
                'body' => 'We fixed your issue.',
                'is_internal' => false,
            ])
            ->assertCreated();

        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->postJson("/api/v1/support/tickets/{$ticketId}/resolve")
            ->assertOk();

        Notification::assertSentTo($customerA, TicketRepliedNotification::class);
        Notification::assertSentTo($customerA, TicketResolvedNotification::class);

        // 3. Test webhook ping & verify HMAC signature header
        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->postJson("/api/v1/admin/webhooks/{$webhookAId}/test")
            ->assertOk()
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.response_status', 200);

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://crm.acme.test/webhook') {
                return false;
            }
            $expected = 'sha256='.hash_hmac('sha256', $request->body(), 'super-secret-signing-key');

            return $request->header('X-ClearTicket-Signature')[0] === $expected;
        });

        Http::assertNotSent(fn ($request) => $request->url() === 'https://crm.beta.test/webhook');

        // 4. Deliveries endpoint lists recorded deliveries
        $this->withHeader('X-Company-Id', (string) $companyA->id)
            ->getJson("/api/v1/admin/webhooks/{$webhookAId}/deliveries")
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }
}
