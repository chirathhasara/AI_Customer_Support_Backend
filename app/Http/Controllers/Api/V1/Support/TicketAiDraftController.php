<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ApproveAiDraftRequest;
use App\Http\Resources\TicketAiDraftResource;
use App\Http\Resources\TicketMessageResource;
use App\Models\Ticket;
use App\Models\TicketAiDraft;
use App\Services\AiDraftService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TicketAiDraftController extends Controller
{
    public function __construct(
        private readonly AiDraftService $draftService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function approve(ApproveAiDraftRequest $request, Ticket $ticket, TicketAiDraft $draft): JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $message = $this->draftService->approveAndSend(
            $this->tenantContext->company(),
            $ticket,
            $draft,
            $request->user(),
            $request->validated('body'),
        );

        return response()->json([
            'message' => new TicketMessageResource($message),
            'draft' => new TicketAiDraftResource($draft->fresh('reviewer')),
        ]);
    }

    public function reject(Request $request, Ticket $ticket, TicketAiDraft $draft): TicketAiDraftResource
    {
        Gate::authorize('manage', $ticket);

        $updated = $this->draftService->reject(
            $this->tenantContext->company(),
            $ticket,
            $draft,
            $request->user(),
        );

        return new TicketAiDraftResource($updated);
    }
}
