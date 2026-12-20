<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkflowRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'status' => $this->status?->value ?? $this->status,
            'current_step' => $this->current_step,
            'investigation_findings' => $this->investigation_findings,
            'discrepancy_detected' => (bool) $this->discrepancy_detected,
            'recommended_action' => $this->recommended_action,
            'error_message' => $this->error_message,
            'ticket' => new TicketResource($this->whenLoaded('ticket')),
            'triggered_by' => new UserResource($this->whenLoaded('triggeredBy')),
            'executions' => AgentExecutionResource::collection($this->whenLoaded('executions')),
            'escalation' => new EscalationResource($this->whenLoaded('escalation')),
            'started_at' => $this->started_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
