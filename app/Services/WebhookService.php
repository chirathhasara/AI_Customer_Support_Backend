<?php

namespace App\Services;

use App\Jobs\DeliverWebhookJob;
use App\Models\Company;
use App\Models\CompanyWebhook;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class WebhookService
{
    public const SUPPORTED_EVENTS = [
        'ticket.created',
        'ticket.replied',
        'ticket.escalated',
        'ticket.resolved',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, CompanyWebhook>
     */
    public function list(Company $company): Collection
    {
        return CompanyWebhook::forCompany($company)
            ->withCount('deliveries')
            ->latest()
            ->get();
    }

    /**
     * @param  array{name: string, url: string, secret?: string|null, events: list<string>, is_active?: bool}  $data
     */
    public function create(Company $company, User $actor, array $data): CompanyWebhook
    {
        $webhook = CompanyWebhook::create([
            'company_id' => $company->id,
            'name' => $data['name'],
            'url' => $data['url'],
            'secret' => ! empty($data['secret']) ? $data['secret'] : 'whsec_'.Str::random(32),
            'events' => array_values(array_unique($data['events'])),
            'is_active' => $data['is_active'] ?? true,
        ]);

        $this->auditLogger->log($company, $actor, 'webhook.created', $webhook, [
            'name' => $webhook->name,
            'url' => $webhook->url,
            'events' => $webhook->events,
        ]);

        return $webhook;
    }

    /**
     * @param  array{name?: string, url?: string, secret?: string|null, events?: list<string>, is_active?: bool}  $data
     */
    public function update(Company $company, CompanyWebhook $webhook, User $actor, array $data): CompanyWebhook
    {
        if ($webhook->company_id !== $company->id) {
            abort(404);
        }

        if (array_key_exists('secret', $data) && empty($data['secret'])) {
            unset($data['secret']);
        }

        if (isset($data['events'])) {
            $data['events'] = array_values(array_unique($data['events']));
        }

        $webhook->update($data);

        $this->auditLogger->log($company, $actor, 'webhook.updated', $webhook, [
            'name' => $webhook->name,
            'is_active' => $webhook->is_active,
        ]);

        return $webhook->fresh();
    }

    public function delete(Company $company, CompanyWebhook $webhook, User $actor): void
    {
        if ($webhook->company_id !== $company->id) {
            abort(404);
        }

        $name = $webhook->name;
        $webhook->delete();

        $this->auditLogger->log($company, $actor, 'webhook.deleted', null, [
            'webhook_id' => $webhook->id,
            'name' => $name,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatchEvent(Company $company, string $event, array $payload): void
    {
        $webhooks = CompanyWebhook::forCompany($company)
            ->where('is_active', true)
            ->get();

        foreach ($webhooks as $webhook) {
            if (! in_array($event, $webhook->events ?? [], true)) {
                continue;
            }

            DeliverWebhookJob::dispatch($webhook->id, $event, [
                'event' => $event,
                'company_id' => $company->id,
                'timestamp' => now()->toISOString(),
                'data' => $payload,
            ]);
        }
    }

    public function sendTest(Company $company, CompanyWebhook $webhook, User $actor): WebhookDelivery
    {
        if ($webhook->company_id !== $company->id) {
            abort(404);
        }

        $delivery = $this->deliverNow($webhook, 'webhook.test', [
            'event' => 'webhook.test',
            'company_id' => $company->id,
            'timestamp' => now()->toISOString(),
            'data' => [
                'message' => 'Test webhook delivery from ClearTicket.',
                'triggered_by' => $actor->email,
            ],
        ]);

        $this->auditLogger->log($company, $actor, 'webhook.tested', $webhook, [
            'delivery_id' => $delivery->id,
            'status' => $delivery->status,
        ]);

        return $delivery;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function deliverNow(CompanyWebhook $webhook, string $event, array $payload): WebhookDelivery
    {
        $body = (string) json_encode($payload);
        $signature = hash_hmac('sha256', $body, (string) $webhook->secret);
        $deliveryId = (string) Str::uuid();
        $start = hrtime(true);

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-ClearTicket-Event' => $event,
                    'X-ClearTicket-Delivery-Id' => $deliveryId,
                    'X-ClearTicket-Signature' => 'sha256='.$signature,
                ])
                ->withBody($body, 'application/json')
                ->post($webhook->url);

            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);
            $successful = $response->successful();

            $webhook->update(['last_triggered_at' => now()]);

            return WebhookDelivery::create([
                'company_id' => $webhook->company_id,
                'webhook_id' => $webhook->id,
                'event' => $event,
                'payload' => $payload,
                'response_status' => $response->status(),
                'response_body' => mb_substr($response->body(), 0, 1000),
                'duration_ms' => $durationMs,
                'status' => $successful ? 'success' : 'failed',
                'error_message' => $successful ? null : "HTTP {$response->status()}",
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);
            $webhook->update(['last_triggered_at' => now()]);

            return WebhookDelivery::create([
                'company_id' => $webhook->company_id,
                'webhook_id' => $webhook->id,
                'event' => $event,
                'payload' => $payload,
                'response_status' => null,
                'response_body' => null,
                'duration_ms' => $durationMs,
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'created_at' => now(),
            ]);
        }
    }
}
