<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketFeedback;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class TicketFeedbackService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function submit(Company $company, Ticket $ticket, User $customer, int $rating, ?string $comment = null): TicketFeedback
    {
        if ($ticket->feedback()->exists()) {
            throw ValidationException::withMessages([
                'ticket' => ['Feedback has already been submitted for this ticket.'],
            ]);
        }

        $feedback = TicketFeedback::create([
            'company_id' => $company->id,
            'ticket_id' => $ticket->id,
            'customer_id' => $customer->id,
            'rating' => $rating,
            'comment' => $comment,
        ]);

        $this->auditLogger->log($company, $customer, 'ticket.feedback_submitted', $ticket, [
            'rating' => $rating,
        ]);

        return $feedback;
    }
}
