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

class GetCustomerDetailsTool implements Tool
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
        return 'Retrieve verified profile and account summary for the ticket customer.';
    }

    public function handle(Request $request): Stringable|string
    {
        return $this->recordToolCall(
            $this->company,
            $this->execution,
            'getCustomerDetails',
            [],
            fn () => $this->billingProvider->getCustomerSummary($this->company, $this->customer),
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
