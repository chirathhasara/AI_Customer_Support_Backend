<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\StoreTicketMessageRequest;
use App\Http\Resources\TicketMessageResource;
use App\Models\Ticket;
use App\Services\TenantContext;
use App\Services\TicketMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TicketMessageController extends Controller
{
    public function __construct(
        private readonly TicketMessageService $messageService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function store(StoreTicketMessageRequest $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('reply', $ticket);

        $message = $this->messageService->postCustomerMessage(
            $this->tenantContext->company(),
            $ticket,
            $request->user(),
            $request->validated('body'),
            $request->file('attachment'),
        );

        return (new TicketMessageResource($message))
            ->response()
            ->setStatusCode(201);
    }
}
