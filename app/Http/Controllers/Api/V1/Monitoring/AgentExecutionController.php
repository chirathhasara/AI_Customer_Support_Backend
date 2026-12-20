<?php

namespace App\Http\Controllers\Api\V1\Monitoring;

use App\Enums\WorkflowStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AgentExecutionResource;
use App\Http\Resources\EscalationResource;
use App\Http\Resources\WorkflowRunResource;
use App\Models\AgentExecution;
use App\Models\Ticket;
use App\Models\WorkflowRun;
use App\Services\SupportWorkflowOrchestrator;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AgentExecutionController extends Controller
{
    public function __construct(
        private readonly SupportWorkflowOrchestrator $orchestrator,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $company = $this->tenantContext->company();

        $runs = WorkflowRun::forCompany($company)
            ->with(['ticket', 'triggeredBy', 'executions.toolCalls', 'escalation'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate((int) $request->integer('per_page', 15));

        $counts = WorkflowRun::forCompany($company)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        return WorkflowRunResource::collection($runs)->additional([
            'summary' => [
                'total' => array_sum($counts),
                'completed' => (int) ($counts[WorkflowStatus::Completed->value] ?? 0),
                'escalated' => (int) ($counts[WorkflowStatus::Escalated->value] ?? 0),
                'failed' => (int) ($counts[WorkflowStatus::Failed->value] ?? 0),
            ],
        ]);
    }

    public function show(AgentExecution $execution): AgentExecutionResource
    {
        if ($execution->company_id !== $this->tenantContext->companyId()) {
            abort(404);
        }

        return new AgentExecutionResource($execution->load('toolCalls'));
    }

    public function ticketActivity(Ticket $ticket): JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $runs = WorkflowRun::forCompany($this->tenantContext->company())
            ->where('ticket_id', $ticket->id)
            ->with(['executions.toolCalls', 'escalation'])
            ->latest('id')
            ->get();

        $escalations = $ticket->escalations()->with('assignee')->get();

        return response()->json([
            'workflow_runs' => WorkflowRunResource::collection($runs),
            'escalations' => EscalationResource::collection($escalations),
        ]);
    }

    public function retry(Request $request, WorkflowRun $workflowRun): JsonResponse
    {
        if ($workflowRun->company_id !== $this->tenantContext->companyId()) {
            abort(404);
        }

        $result = $this->orchestrator->retry($workflowRun, $request->user());

        return response()->json([
            'workflow_run' => new WorkflowRunResource($result['workflow_run']),
        ], 201);
    }
}
