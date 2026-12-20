<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\LogsToolCalls;
use App\Contracts\CustomerBillingProvider;
use App\Models\AgentExecution;
use App\Models\Company;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetInvoiceStatusTool implements Tool
{
    use LogsToolCalls;

    public function __construct(
        private readonly Company $company,
        private readonly User $customer,
        private readonly AgentExecution $execution,
        private readonly CustomerBillingProvider $billingProvider,
    ) {}

    public function description(): Stringable|string
    {
        return 'Check the status and linked payments of an invoice belonging to the authenticated ticket customer.';
    }

    public function handle(Request $request): Stringable|string
    {
        $invoiceNumber = $request['invoice_number'] ?? null;

        return $this->recordToolCall(
            $this->company,
            $this->execution,
            'getInvoiceStatus',
            ['invoice_number' => $invoiceNumber],
            function () use ($invoiceNumber) {
                $invoice = $this->billingProvider->getInvoiceStatus(
                    $this->company,
                    $this->customer,
                    is_string($invoiceNumber) ? $invoiceNumber : null,
                );

                return $invoice ?? ['found' => false, 'message' => 'No matching invoice found for this customer.'];
            },
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_number' => $schema->string()
                ->description('Optional invoice reference such as INV-1025. Omit to check the latest invoice.'),
        ];
    }
}
