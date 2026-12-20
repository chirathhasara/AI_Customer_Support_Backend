<?php

namespace Tests\Feature\Ai;

use App\Ai\Tools\GetInvoiceStatusTool;
use App\Contracts\CustomerBillingProvider;
use App\Enums\AgentExecutionStatus;
use App\Models\AgentExecution;
use App\Models\Company;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\Request as ToolRequest;
use Tests\TestCase;

class ToolAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_tool_returns_data_only_for_owning_customer_and_company_and_logs_call(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $ownerA = User::factory()->create();
        $otherCustomerA = User::factory()->create();
        $customerB = User::factory()->create();

        $invoice = CustomerInvoice::create([
            'company_id' => $companyA->id,
            'customer_id' => $ownerA->id,
            'invoice_number' => 'INV-1025',
            'status' => 'unpaid',
            'amount_cents' => 9900,
            'currency' => 'USD',
            'issued_at' => now(),
        ]);

        CustomerPayment::create([
            'company_id' => $companyA->id,
            'customer_id' => $ownerA->id,
            'invoice_id' => $invoice->id,
            'transaction_reference' => 'PAY-9001',
            'status' => 'succeeded',
            'amount_cents' => 9900,
            'currency' => 'USD',
            'provider' => 'stripe_sandbox',
            'paid_at' => now(),
        ]);

        $ticket = Ticket::factory()->create([
            'company_id' => $companyA->id,
            'customer_id' => $ownerA->id,
            'category_id' => TicketCategory::factory()->create(['company_id' => $companyA->id])->id,
        ]);

        $execution = AgentExecution::create([
            'company_id' => $companyA->id,
            'ticket_id' => $ticket->id,
            'agent_name' => 'InvestigationAgent',
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
            'status' => AgentExecutionStatus::Running,
        ]);

        $billing = app(CustomerBillingProvider::class);

        // 1. Owning customer in Company A sees INV-1025 and PAY-9001
        $ownerTool = new GetInvoiceStatusTool($companyA, $ownerA, $execution, $billing);
        $ownerResult = json_decode((string) $ownerTool->handle(new ToolRequest(['invoice_number' => 'INV-1025'])), true);

        $this->assertSame('INV-1025', $ownerResult['invoice_number']);
        $this->assertSame('unpaid', $ownerResult['status']);
        $this->assertSame('succeeded', $ownerResult['linked_payments'][0]['status']);

        // 2. Different customer in SAME company cannot access ownerA's INV-1025
        $otherTool = new GetInvoiceStatusTool($companyA, $otherCustomerA, $execution, $billing);
        $otherResult = json_decode((string) $otherTool->handle(new ToolRequest(['invoice_number' => 'INV-1025'])), true);
        $this->assertFalse($otherResult['found']);

        // 3. Customer in DIFFERENT company cannot access ownerA's INV-1025
        $crossTenantTool = new GetInvoiceStatusTool($companyB, $customerB, $execution, $billing);
        $crossTenantResult = json_decode((string) $crossTenantTool->handle(new ToolRequest(['invoice_number' => 'INV-1025'])), true);
        $this->assertFalse($crossTenantResult['found']);

        // Tool calls were audited in agent_tool_calls
        $this->assertDatabaseCount('agent_tool_calls', 3);
    }
}
