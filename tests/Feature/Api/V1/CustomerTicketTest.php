<?php

namespace Tests\Feature\Api\V1;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_create_view_reply_upload_attachment_and_rate_resolved_ticket(): void
    {
        Storage::fake('local');

        $company = Company::factory()->create();
        $category = TicketCategory::factory()->create(['company_id' => $company->id, 'name' => 'Billing']);
        $customer = User::factory()->create();
        $company->users()->attach($customer->id, ['role' => UserRole::Customer->value]);

        Sanctum::actingAs($customer);

        $createResponse = $this->withHeader('X-Company-Id', (string) $company->id)
            ->post('/api/v1/tickets', [
                'subject' => 'Invoice unpaid after payment',
                'description' => 'I paid via card but invoice #1025 is still unpaid.',
                'category_id' => $category->id,
                'priority' => 'high',
                'attachment' => UploadedFile::fake()->create('receipt.pdf', 120, 'application/pdf'),
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.ticket_number', 'TCK-0001')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonCount(1, 'data.messages')
            ->assertJsonCount(1, 'data.attachments');

        $ticketId = $createResponse->json('data.id');
        $attachmentId = $createResponse->json('data.attachments.0.id');

        // List own tickets
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->getJson('/api/v1/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Post follow-up message
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/tickets/{$ticketId}/messages", [
                'body' => 'Here is my transaction ID: TX-9981.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'customer');

        // Download attachment
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->get("/api/v1/tickets/{$ticketId}/attachments/{$attachmentId}")
            ->assertOk();

        // Cannot submit feedback before ticket is resolved
        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/tickets/{$ticketId}/feedback", [
                'rating' => 5,
                'comment' => 'Great!',
            ])->assertForbidden();

        // Mark ticket resolved and submit feedback
        Ticket::whereKey($ticketId)->update(['status' => TicketStatus::Resolved->value, 'resolved_at' => now()]);

        $this->withHeader('X-Company-Id', (string) $company->id)
            ->postJson("/api/v1/tickets/{$ticketId}/feedback", [
                'rating' => 5,
                'comment' => 'Resolved quickly!',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rating', 5);
    }
}
