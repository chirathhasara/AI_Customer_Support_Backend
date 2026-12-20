<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ApplyAiTriageRequest;
use App\Http\Resources\TicketAiAnalysisResource;
use App\Http\Resources\TicketAiDraftResource;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\TicketAiAnalysis;
use App\Services\AiTicketAnalysisService;
use App\Services\TenantContext;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TicketAiAnalysisController extends Controller
{
    public function __construct(
        private readonly AiTicketAnalysisService $analysisService,
        private readonly TicketService $ticketService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function analyze(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $result = $this->analysisService->analyze($ticket, $request->user());
        $refreshedTicket = $this->ticketService->loadDetail($ticket, includeInternalMessages: true);

        return response()->json([
            'analysis' => new TicketAiAnalysisResource($result['analysis']),
            'draft' => new TicketAiDraftResource($result['draft']),
            'ticket' => new TicketResource($refreshedTicket),
        ], 201);
    }

    public function applyTriage(ApplyAiTriageRequest $request, Ticket $ticket): TicketResource
    {
        Gate::authorize('manage', $ticket);

        $company = $this->tenantContext->company();
        $analysisId = $request->validated('analysis_id');

        $analysis = $analysisId
            ? TicketAiAnalysis::forCompany($company)->where('ticket_id', $ticket->id)->findOrFail($analysisId)
            : $ticket->latestAiAnalysis()->firstOrFail();

        $updated = $this->analysisService->applyTriageSuggestions(
            $company,
            $ticket,
            $analysis,
            $request->user(),
            applyCategory: $request->boolean('apply_category', true),
            applyPriority: $request->boolean('apply_priority', true),
        );

        return new TicketResource($updated);
    }
}
