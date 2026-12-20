<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\StoreTicketAttachmentRequest;
use App\Http\Resources\TicketAttachmentResource;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Services\TenantContext;
use App\Services\TicketAttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketAttachmentController extends Controller
{
    public function __construct(
        private readonly TicketAttachmentService $attachmentService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function store(StoreTicketAttachmentRequest $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('reply', $ticket);

        $attachment = $this->attachmentService->store(
            $this->tenantContext->company(),
            $ticket,
            $request->user(),
            $request->file('file'),
        );

        return (new TicketAttachmentResource($attachment))
            ->response()
            ->setStatusCode(201);
    }

    public function download(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $ticket);

        if ($attachment->ticket_id !== $ticket->id || $attachment->company_id !== $this->tenantContext->companyId()) {
            abort(404);
        }

        return $this->attachmentService->download($attachment);
    }
}
