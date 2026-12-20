<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketAiDraftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'execution_id' => $this->execution_id,
            'draft_body' => $this->draft_body,
            'uncertainty_notes' => $this->uncertainty_notes,
            'citations' => $this->citations ?? [],
            'status' => $this->status?->value ?? $this->status,
            'reviewed_by' => $this->reviewed_by,
            'reviewer' => new UserResource($this->whenLoaded('reviewer')),
            'reviewed_at' => $this->reviewed_at?->toISOString(),
            'sent_message_id' => $this->sent_message_id,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
