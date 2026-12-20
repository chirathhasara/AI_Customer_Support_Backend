<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\StoreTicketFeedbackRequest;
use App\Http\Resources\TicketFeedbackResource;
use App\Models\Ticket;
use App\Services\TenantContext;
use App\Services\TicketFeedbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TicketFeedbackController extends Controller
{
    public function __construct(
        private readonly TicketFeedbackService $feedbackService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function store(StoreTicketFeedbackRequest $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('submitFeedback', $ticket);

        $feedback = $this->feedbackService->submit(
            $this->tenantContext->company(),
            $ticket,
            $request->user(),
            (int) $request->validated('rating'),
            $request->validated('comment'),
        );

        return (new TicketFeedbackResource($feedback))
            ->response()
            ->setStatusCode(201);
    }
}
