<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Support\SupportReplyRequest;
use App\Http\Requests\Support\UpdateTicketPriorityRequest;
use App\Http\Requests\Support\UpdateTicketStatusRequest;
use App\Http\Resources\TicketMessageResource;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\TenantContext;
use App\Services\TicketMessageService;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SupportTicketController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService,
        private readonly TicketMessageService $messageService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $company = $this->tenantContext->company();

        $tickets = $this->ticketService->listForSupport(
            $company,
            $request->only(['status', 'priority', 'category_id', 'assigned_to', 'search', 'per_page']),
        );

        return TicketResource::collection($tickets)->additional([
            'summary' => $this->ticketService->supportSummaryCounts($company),
        ]);
    }

    public function show(Ticket $ticket): TicketResource
    {
        Gate::authorize('manage', $ticket);

        $ticket = $this->ticketService->loadDetail($ticket, includeInternalMessages: true);

        return new TicketResource($ticket);
    }

    public function updatePriority(UpdateTicketPriorityRequest $request, Ticket $ticket): TicketResource
    {
        Gate::authorize('manage', $ticket);

        $ticket = $this->ticketService->updatePriority(
            $this->tenantContext->company(),
            $ticket,
            $request->user(),
            TicketPriority::from($request->validated('priority')),
        );

        return new TicketResource($ticket);
    }

    public function updateStatus(UpdateTicketStatusRequest $request, Ticket $ticket): TicketResource
    {
        Gate::authorize('manage', $ticket);

        $ticket = $this->ticketService->updateStatus(
            $this->tenantContext->company(),
            $ticket,
            $request->user(),
            TicketStatus::from($request->validated('status')),
        );

        return new TicketResource($ticket);
    }

    public function reply(SupportReplyRequest $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $message = $this->messageService->postSupportReply(
            $this->tenantContext->company(),
            $ticket,
            $request->user(),
            $request->validated('body'),
            (bool) $request->boolean('is_internal'),
            $request->file('attachment'),
        );

        return (new TicketMessageResource($message))
            ->response()
            ->setStatusCode(201);
    }

    public function resolve(Request $request, Ticket $ticket): TicketResource
    {
        Gate::authorize('manage', $ticket);

        $ticket = $this->ticketService->resolve(
            $this->tenantContext->company(),
            $ticket,
            $request->user(),
        );

        return new TicketResource($ticket);
    }
}
