<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Support\EscalateTicketRequest;
use App\Http\Resources\EscalationResource;
use App\Models\Escalation;
use App\Models\Ticket;
use App\Models\User;
use App\Services\EscalationService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class EscalationController extends Controller
{
    public function __construct(
        private readonly EscalationService $escalationService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $escalations = $this->escalationService->list(
            $this->tenantContext->company(),
            $request->query('status'),
        );

        return EscalationResource::collection($escalations);
    }

    public function store(EscalateTicketRequest $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $assignedUser = $request->validated('assigned_user_id')
            ? User::find($request->validated('assigned_user_id'))
            : null;

        $escalation = $this->escalationService->escalate(
            company: $this->tenantContext->company(),
            ticket: $ticket,
            reason: $request->validated('reason'),
            details: $request->validated('details'),
            actor: $request->user(),
            assignedUser: $assignedUser,
        );

        return (new EscalationResource($escalation))
            ->response()
            ->setStatusCode(201);
    }

    public function resolve(Request $request, Escalation $escalation): EscalationResource
    {
        $company = $this->tenantContext->company();
        if ($escalation->company_id !== $company->id) {
            abort(404);
        }

        $resolved = $this->escalationService->resolve($company, $escalation, $request->user());

        return new EscalationResource($resolved);
    }
}
