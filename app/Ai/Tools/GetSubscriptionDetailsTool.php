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

class GetSubscriptionDetailsTool implements Tool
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
        return 'Retrieve active and historical subscription plans for the ticket customer.';
    }

    public function handle(Request $request): Stringable|string
    {
        return $this->recordToolCall(
            $this->company,
            $this->execution,
            'getSubscriptionDetails',
            [],
            fn () => ['subscriptions' => $this->billingProvider->getSubscriptionDetails($this->company, $this->customer)],
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
