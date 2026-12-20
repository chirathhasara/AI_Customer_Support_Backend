<?php

namespace App\Jobs;

use App\Models\CompanyWebhook;
use App\Services\WebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly int $webhookId,
        public readonly string $event,
        public readonly array $payload,
    ) {}

    public function handle(WebhookService $webhookService): void
    {
        $webhook = CompanyWebhook::find($this->webhookId);

        if (! $webhook || ! $webhook->is_active) {
            return;
        }

        $webhookService->deliverNow($webhook, $this->event, $this->payload);
    }
}
