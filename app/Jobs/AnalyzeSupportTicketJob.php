<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Services\AiTicketAnalysisService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class AnalyzeSupportTicketJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30];

    public function __construct(
        public readonly int $ticketId,
    ) {}

    public function handle(AiTicketAnalysisService $analysisService): void
    {
        $provider = (string) config('ai.default', 'gemini');
        $apiKey = config("ai.providers.{$provider}.key");

        if (empty($apiKey)) {
            Log::warning('Skipping AnalyzeSupportTicketJob because AI provider API key is not configured.', [
                'ticket_id' => $this->ticketId,
                'provider' => $provider,
            ]);

            return;
        }

        $ticket = Ticket::find($this->ticketId);

        if (! $ticket) {
            return;
        }

        $analysisService->analyze($ticket);
    }
}
