<?php

namespace App\Services;

use App\Enums\AiDraftStatus;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketAiDraft;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AiDraftService
{
    public function __construct(
        private readonly TicketMessageService $messageService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function approveAndSend(
        Company $company,
        Ticket $ticket,
        TicketAiDraft $draft,
        User $staff,
        ?string $editedBody = null,
    ): TicketMessage {
        $this->ensureValidPendingDraft($company, $ticket, $draft);

        $finalBody = trim($editedBody ?? $draft->draft_body);

        if ($finalBody === '') {
            throw ValidationException::withMessages([
                'body' => ['Reply body cannot be empty.'],
            ]);
        }

        return DB::transaction(function () use ($company, $ticket, $draft, $staff, $finalBody) {
            $message = $this->messageService->postSupportReply(
                $company,
                $ticket,
                $staff,
                $finalBody,
                isInternal: false,
            );

            $draft->update([
                'draft_body' => $finalBody,
                'status' => AiDraftStatus::Approved,
                'reviewed_by' => $staff->id,
                'reviewed_at' => now(),
                'sent_message_id' => $message->id,
            ]);

            $this->auditLogger->log($company, $staff, 'ticket.ai_draft_approved', $ticket, [
                'draft_id' => $draft->id,
                'message_id' => $message->id,
            ]);

            return $message;
        });
    }

    public function reject(
        Company $company,
        Ticket $ticket,
        TicketAiDraft $draft,
        User $staff,
    ): TicketAiDraft {
        $this->ensureValidPendingDraft($company, $ticket, $draft);

        $draft->update([
            'status' => AiDraftStatus::Rejected,
            'reviewed_by' => $staff->id,
            'reviewed_at' => now(),
        ]);

        $this->auditLogger->log($company, $staff, 'ticket.ai_draft_rejected', $ticket, [
            'draft_id' => $draft->id,
        ]);

        return $draft->fresh('reviewer');
    }

    private function ensureValidPendingDraft(Company $company, Ticket $ticket, TicketAiDraft $draft): void
    {
        if ($draft->company_id !== $company->id || $draft->ticket_id !== $ticket->id) {
            abort(404, 'AI draft not found for this ticket.');
        }

        if ($draft->status !== AiDraftStatus::Pending) {
            throw ValidationException::withMessages([
                'draft' => ['This AI draft has already been reviewed.'],
            ]);
        }
    }
}
