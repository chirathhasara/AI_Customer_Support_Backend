<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EscalationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'workflow_run_id' => $this->workflow_run_id,
            'assigned_user_id' => $this->assigned_user_id,
            'reason' => $this->reason,
            'details' => $this->details,
            'status' => $this->status?->value ?? $this->status,
            'assignee' => new UserResource($this->whenLoaded('assignee')),
            'ticket' => new TicketResource($this->whenLoaded('ticket')),
            'resolved_at' => $this->resolved_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
