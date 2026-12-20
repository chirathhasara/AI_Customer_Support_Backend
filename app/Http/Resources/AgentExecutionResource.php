<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgentExecutionResource extends JsonResource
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
            'agent_name' => $this->agent_name,
            'provider' => $this->provider,
            'model' => $this->model,
            'status' => $this->status?->value ?? $this->status,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'duration_ms' => $this->duration_ms,
            'output_summary' => $this->output_summary,
            'error_message' => $this->error_message,
            'tool_calls' => AgentToolCallResource::collection($this->whenLoaded('toolCalls')),
            'started_at' => $this->started_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
        ];
    }
}
