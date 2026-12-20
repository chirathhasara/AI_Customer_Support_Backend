<?php

namespace App\Services;

use App\Enums\MessageSenderType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Jobs\AnalyzeSupportTicketJob;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\TicketCreatedNotification;
use App\Notifications\TicketResolvedNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketService
{
    public function __construct(
        private readonly TicketAttachmentService $attachmentService,
        private readonly CompanySettingsService $settingsService,
        private readonly WebhookService $webhookService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForCustomer(Company $company, User $customer, array $filters = []): LengthAwarePaginator
    {
        $query = Ticket::query()
            ->forCompany($company)
            ->where('customer_id', $customer->id)
            ->with(['category', 'assignee', 'feedback'])
            ->withCount(['publicMessages as messages_count', 'attachments']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($search) {
                $q->where('subject', 'like', $search)
                    ->orWhere('ticket_number', 'like', $search);
            });
        }

        return $query->latest()->paginate((int) ($filters['per_page'] ?? 15));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForSupport(Company $company, array $filters = []): LengthAwarePaginator
    {
        $query = Ticket::query()
            ->forCompany($company)
            ->with(['customer', 'assignee', 'category', 'feedback'])
            ->withCount(['messages', 'attachments']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (isset($filters['assigned_to']) && $filters['assigned_to'] !== '') {
            if ($filters['assigned_to'] === 'unassigned') {
                $query->whereNull('assigned_to');
            } else {
                $query->where('assigned_to', (int) $filters['assigned_to']);
            }
        }

        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($search) {
                $q->where('subject', 'like', $search)
                    ->orWhere('ticket_number', 'like', $search)
                    ->orWhere('description', 'like', $search);
            });
        }

        return $query->latest()->paginate((int) ($filters['per_page'] ?? 15));
    }

    /**
     * @return array<string, int>
     */
    public function supportSummaryCounts(Company $company): array
    {
        $counts = Ticket::query()
            ->forCompany($company)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        return [
            'open' => (int) ($counts[TicketStatus::Open->value] ?? 0),
            'in_progress' => (int) ($counts[TicketStatus::InProgress->value] ?? 0),
            'waiting_customer' => (int) ($counts[TicketStatus::WaitingCustomer->value] ?? 0),
            'escalated' => (int) ($counts[TicketStatus::Escalated->value] ?? 0),
            'resolved' => (int) ($counts[TicketStatus::Resolved->value] ?? 0),
            'closed' => (int) ($counts[TicketStatus::Closed->value] ?? 0),
        ];
    }

    public function loadDetail(Ticket $ticket, bool $includeInternalMessages): Ticket
    {
        $relations = ['customer', 'assignee', 'category', 'attachments.uploader', 'feedback'];

        if ($includeInternalMessages) {
            $relations[] = 'messages.sender';
            $relations[] = 'messages.attachments';
            $relations[] = 'latestAiAnalysis.suggestedCategory';
            $relations[] = 'latestPendingAiDraft';
            $relations[] = 'latestWorkflowRun.executions.toolCalls';
            $relations[] = 'activeEscalation.assignee';
            $relations['agentExecutions'] = fn ($q) => $q->with('toolCalls')->limit(10);
        } else {
            $relations['publicMessages'] = fn ($q) => $q->with(['sender', 'attachments']);
        }

        return $ticket->load($relations);
    }

    /**
     * @param  array{subject: string, description: string, category_id?: int|null, priority?: string|null}  $data
     */
    public function create(Company $company, User $customer, array $data, ?UploadedFile $attachment = null): Ticket
    {
        if (! empty($data['category_id'])) {
            $exists = TicketCategory::forCompany($company)
                ->where('id', $data['category_id'])
                ->where('is_active', true)
                ->exists();

            if (! $exists) {
                throw ValidationException::withMessages([
                    'category_id' => ['Selected category does not belong to this company.'],
                ]);
            }
        }

        return DB::transaction(function () use ($company, $customer, $data, $attachment) {
            $ticketNumber = $this->nextTicketNumber($company);

            $ticket = Ticket::create([
                'company_id' => $company->id,
                'ticket_number' => $ticketNumber,
                'customer_id' => $customer->id,
                'category_id' => $data['category_id'] ?? null,
                'subject' => $data['subject'],
                'description' => $data['description'],
                'priority' => $data['priority'] ?? TicketPriority::Medium->value,
                'status' => TicketStatus::Open->value,
            ]);

            $initialMessage = TicketMessage::create([
                'company_id' => $company->id,
                'ticket_id' => $ticket->id,
                'sender_id' => $customer->id,
                'sender_type' => MessageSenderType::Customer,
                'body' => $data['description'],
                'is_internal' => false,
            ]);

            if ($attachment) {
                $this->attachmentService->store($company, $ticket, $customer, $attachment, $initialMessage);
            }

            $this->auditLogger->log($company, $customer, 'ticket.created', $ticket, [
                'ticket_number' => $ticket->ticket_number,
                'priority' => $ticket->priority->value,
            ]);

            $settings = $this->settingsService->forCompany($company);
            $provider = (string) config('ai.default', 'gemini');
            if ($settings->auto_analyze_tickets && ! empty(config("ai.providers.{$provider}.key"))) {
                AnalyzeSupportTicketJob::dispatch($ticket->id)->afterCommit();
            }

            if ($settings->email_notifications_enabled) {
                $customer->notify(new TicketCreatedNotification($ticket));
            }

            $this->webhookService->dispatchEvent($company, 'ticket.created', [
                'ticket_id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                'priority' => $ticket->priority->value,
                'status' => $ticket->status->value,
                'customer_email' => $customer->email,
            ]);

            return $this->loadDetail($ticket, false);
        });
    }

    public function assign(Company $company, Ticket $ticket, User $actor, ?int $assigneeId): Ticket
    {
        if ($assigneeId !== null) {
            $assignee = User::find($assigneeId);
            if (! $assignee || ! $assignee->isSupportStaffIn($company)) {
                throw ValidationException::withMessages([
                    'assigned_to' => ['Assignee must be a support staff member of this company.'],
                ]);
            }
        }

        $previousAssigneeId = $ticket->assigned_to;
        $ticket->assigned_to = $assigneeId;

        if ($assigneeId !== null && $ticket->status === TicketStatus::Open) {
            $ticket->status = TicketStatus::InProgress;
        }

        $ticket->save();

        $this->auditLogger->log($company, $actor, 'ticket.assigned', $ticket, [
            'from_user_id' => $previousAssigneeId,
            'to_user_id' => $assigneeId,
        ]);

        return $ticket->load(['customer', 'assignee', 'category']);
    }

    public function updatePriority(Company $company, Ticket $ticket, User $actor, TicketPriority $priority): Ticket
    {
        $previous = $ticket->priority->value;
        $ticket->update(['priority' => $priority]);

        $this->auditLogger->log($company, $actor, 'ticket.priority_changed', $ticket, [
            'from' => $previous,
            'to' => $priority->value,
        ]);

        return $ticket->load(['customer', 'assignee', 'category']);
    }

    public function updateStatus(Company $company, Ticket $ticket, User $actor, TicketStatus $status): Ticket
    {
        $previous = $ticket->status->value;
        $attributes = ['status' => $status];

        if ($status === TicketStatus::Resolved) {
            $attributes['resolved_at'] = now();
        } elseif ($status === TicketStatus::Closed) {
            $attributes['closed_at'] = now();
            $attributes['resolved_at'] = $ticket->resolved_at ?? now();
        } else {
            $attributes['resolved_at'] = null;
            $attributes['closed_at'] = null;
        }

        $ticket->update($attributes);

        $this->auditLogger->log($company, $actor, 'ticket.status_changed', $ticket, [
            'from' => $previous,
            'to' => $status->value,
        ]);

        return $ticket->load(['customer', 'assignee', 'category']);
    }

    public function resolve(Company $company, Ticket $ticket, User $actor): Ticket
    {
        $resolved = $this->updateStatus($company, $ticket, $actor, TicketStatus::Resolved);

        $settings = $this->settingsService->forCompany($company);
        if ($settings->email_notifications_enabled && $resolved->customer) {
            $resolved->customer->notify(new TicketResolvedNotification($resolved));
        }

        $this->webhookService->dispatchEvent($company, 'ticket.resolved', [
            'ticket_id' => $resolved->id,
            'ticket_number' => $resolved->ticket_number,
            'subject' => $resolved->subject,
            'resolved_at' => $resolved->resolved_at?->toISOString(),
        ]);

        return $resolved;
    }

    private function nextTicketNumber(Company $company): string
    {
        Company::whereKey($company->id)->lockForUpdate()->first();
        $count = Ticket::forCompany($company)->count();

        return 'TCK-'.str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
    }
}
