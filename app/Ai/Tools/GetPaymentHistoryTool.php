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

class GetPaymentHistoryTool implements Tool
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
        return 'Retrieve recent payment transactions and their linked invoice statuses for the ticket customer.';
    }

    public function handle(Request $request): Stringable|string
    {
        $limit = isset($request['limit']) ? (int) $request['limit'] : 5;

        return $this->recordToolCall(
            $this->company,
            $this->execution,
            'getPaymentHistory',
            ['limit' => $limit],
            fn () => ['payments' => $this->billingProvider->getPaymentHistory($this->company, $this->customer, $limit)],
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()->min(1)->max(10)->description('Maximum number of recent payments to retrieve.'),
        ];
    }
}
