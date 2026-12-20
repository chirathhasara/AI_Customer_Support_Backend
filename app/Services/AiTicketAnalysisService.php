<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketAiAnalysis;
use App\Models\TicketAiDraft;
use App\Models\User;
use App\Models\WorkflowRun;

class AiTicketAnalysisService
{
    public function __construct(
        private readonly SupportWorkflowOrchestrator $orchestrator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{workflow_run: WorkflowRun, analysis: TicketAiAnalysis, draft: TicketAiDraft}
     */
    public function analyze(Ticket $ticket, ?User $actor = null): array
    {
        return $this->orchestrator->run($ticket, $actor);
    }

    public function applyTriageSuggestions(
        Company $company,
        Ticket $ticket,
        TicketAiAnalysis $analysis,
        User $actor,
        bool $applyCategory = true,
        bool $applyPriority = true,
    ): Ticket {
        if ($analysis->ticket_id !== $ticket->id || $analysis->company_id !== $company->id) {
            abort(404, 'AI analysis does not belong to this ticket.');
        }

        $changes = [];

        if ($applyCategory && $analysis->suggested_category_id) {
            $ticket->category_id = $analysis->suggested_category_id;
            $changes['category_id'] = $analysis->suggested_category_id;
        }

        if ($applyPriority && $analysis->suggested_priority) {
            $ticket->priority = $analysis->suggested_priority;
            $changes['priority'] = $analysis->suggested_priority->value;
        }

        if ($changes !== []) {
            $ticket->save();

            $this->auditLogger->log($company, $actor, 'ticket.ai_triage_applied', $ticket, [
                'analysis_id' => $analysis->id,
                'changes' => $changes,
            ]);
        }

        return $ticket->load(['customer', 'assignee', 'category']);
    }
}
