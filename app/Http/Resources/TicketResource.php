<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $messages = null;
        if ($this->relationLoaded('messages')) {
            $messages = TicketMessageResource::collection($this->messages);
        } elseif ($this->relationLoaded('publicMessages')) {
            $messages = TicketMessageResource::collection($this->publicMessages);
        }

        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'ticket_number' => $this->ticket_number,
            'subject' => $this->subject,
            'description' => $this->description,
            'priority' => $this->priority?->value ?? $this->priority,
            'status' => $this->status?->value ?? $this->status,
            'customer_id' => $this->customer_id,
            'assigned_to' => $this->assigned_to,
            'category_id' => $this->category_id,
            'customer' => new UserResource($this->whenLoaded('customer')),
            'assignee' => new UserResource($this->whenLoaded('assignee')),
            'category' => new TicketCategoryResource($this->whenLoaded('category')),
            'messages' => $this->when($messages !== null, $messages),
            'attachments' => TicketAttachmentResource::collection($this->whenLoaded('attachments')),
            'feedback' => new TicketFeedbackResource($this->whenLoaded('feedback')),
            'latest_ai_analysis' => new TicketAiAnalysisResource($this->whenLoaded('latestAiAnalysis')),
            'latest_pending_ai_draft' => new TicketAiDraftResource($this->whenLoaded('latestPendingAiDraft')),
            'latest_workflow_run' => new WorkflowRunResource($this->whenLoaded('latestWorkflowRun')),
            'active_escalation' => new EscalationResource($this->whenLoaded('activeEscalation')),
            'agent_executions' => AgentExecutionResource::collection($this->whenLoaded('agentExecutions')),
            'messages_count' => $this->whenCounted('messages'),
            'attachments_count' => $this->whenCounted('attachments'),
            'resolved_at' => $this->resolved_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
