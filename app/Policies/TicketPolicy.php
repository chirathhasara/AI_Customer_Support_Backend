<?php

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TenantContext;

class TicketPolicy
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function view(User $user, Ticket $ticket): bool
    {
        if (! $this->belongsToActiveCompany($ticket)) {
            return false;
        }

        if ($user->isSupportStaffIn($this->tenantContext->company())) {
            return true;
        }

        return $ticket->customer_id === $user->id;
    }

    public function reply(User $user, Ticket $ticket): bool
    {
        if (! $this->view($user, $ticket)) {
            return false;
        }

        return ! $ticket->status->isTerminal();
    }

    public function manage(User $user, Ticket $ticket): bool
    {
        if (! $this->belongsToActiveCompany($ticket)) {
            return false;
        }

        return $user->isSupportStaffIn($this->tenantContext->company());
    }

    public function submitFeedback(User $user, Ticket $ticket): bool
    {
        if (! $this->belongsToActiveCompany($ticket)) {
            return false;
        }

        return $ticket->customer_id === $user->id
            && in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true);
    }

    private function belongsToActiveCompany(Ticket $ticket): bool
    {
        $company = $this->tenantContext->companyOrNull();

        return $company !== null && $ticket->company_id === $company->id;
    }
}
