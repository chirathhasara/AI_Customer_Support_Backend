<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Support\AssignTicketRequest;
use App\Http\Resources\TicketResource;
use App\Http\Resources\UserResource;
use App\Models\Ticket;
use App\Services\CompanyUserService;
use App\Services\TenantContext;
use App\Services\TicketService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TicketAssignmentController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService,
        private readonly CompanyUserService $companyUserService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function assign(AssignTicketRequest $request, Ticket $ticket): TicketResource
    {
        Gate::authorize('manage', $ticket);

        $ticket = $this->ticketService->assign(
            $this->tenantContext->company(),
            $ticket,
            $request->user(),
            $request->validated('assigned_to'),
        );

        return new TicketResource($ticket);
    }

    public function agents(): AnonymousResourceCollection
    {
        $agents = $this->companyUserService->listSupportStaff($this->tenantContext->company());

        return UserResource::collection($agents);
    }
}
