<?php

namespace App\Services;

use App\Enums\EscalationStatus;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Escalation;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkflowRun;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EscalationService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function list(Company $company, ?string $status = null, int $perPage = 20): LengthAwarePaginator
    {
        return Escalation::forCompany($company)
            ->with(['ticket.customer', 'assignee'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate($perPage);
    }

    public function escalate(
        Company $company,
        Ticket $ticket,
        string $reason,
        ?string $details = null,
        ?User $actor = null,
        ?User $assignedUser = null,
        ?WorkflowRun $workflowRun = null,
    ): Escalation {
        return DB::transaction(function () use ($company, $ticket, $reason, $details, $actor, $assignedUser, $workflowRun) {
            $existing = Escalation::forCompany($company)
                ->where('ticket_id', $ticket->id)
                ->whereIn('status', [EscalationStatus::Open->value, EscalationStatus::InProgress->value])
                ->first();

            if ($existing) {
                $existing->update([
                    'workflow_run_id' => $workflowRun?->id ?? $existing->workflow_run_id,
                    'reason' => $reason,
                    'details' => $details ?? $existing->details,
                    'assigned_user_id' => $assignedUser?->id ?? $existing->assigned_user_id,
                ]);
                $escalation = $existing->fresh(['ticket', 'assignee']);
            } else {
                $escalation = Escalation::create([
                    'company_id' => $company->id,
                    'ticket_id' => $ticket->id,
                    'workflow_run_id' => $workflowRun?->id,
                    'assigned_user_id' => $assignedUser?->id ?? $ticket->assigned_to,
                    'reason' => $reason,
                    'details' => $details,
                    'status' => EscalationStatus::Open,
                ]);
            }

            if (! in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true)) {
                $ticket->update(['status' => TicketStatus::Escalated]);
            }

            $this->auditLogger->log($company, $actor, 'ticket.escalated', $ticket, [
                'escalation_id' => $escalation->id,
                'reason' => $reason,
                'workflow_run_id' => $workflowRun?->id,
            ]);

            return $escalation->load(['ticket', 'assignee']);
        });
    }

    public function resolve(Company $company, Escalation $escalation, User $actor): Escalation
    {
        if ($escalation->company_id !== $company->id) {
            abort(404);
        }

        $escalation->update([
            'status' => EscalationStatus::Resolved,
            'resolved_at' => now(),
        ]);

        $this->auditLogger->log($company, $actor, 'escalation.resolved', $escalation->ticket, [
            'escalation_id' => $escalation->id,
        ]);

        return $escalation->fresh(['ticket', 'assignee']);
    }
}
