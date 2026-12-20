<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketAiAnalysisResource extends JsonResource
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
            'intent' => $this->intent,
            'suggested_category_id' => $this->suggested_category_id,
            'suggested_category_name' => $this->suggested_category_name,
            'suggested_category' => new TicketCategoryResource($this->whenLoaded('suggestedCategory')),
            'suggested_priority' => $this->suggested_priority?->value ?? $this->suggested_priority,
            'summary' => $this->summary,
            'extracted_entities' => $this->extracted_entities ?? [],
            'confidence' => $this->confidence,
            'needs_human_review' => (bool) $this->needs_human_review,
            'review_reason' => $this->review_reason,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
