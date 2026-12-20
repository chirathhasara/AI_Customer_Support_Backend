<?php

namespace App\Models;

use App\Enums\AgentExecutionStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'ticket_id',
    'workflow_run_id',
    'agent_name',
    'provider',
    'model',
    'status',
    'input_tokens',
    'output_tokens',
    'duration_ms',
    'output_summary',
    'error_message',
    'started_at',
    'completed_at',
])]
class AgentExecution extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'status' => AgentExecutionStatus::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function workflowRun(): BelongsTo
    {
        return $this->belongsTo(WorkflowRun::class, 'workflow_run_id');
    }

    public function toolCalls(): HasMany
    {
        return $this->hasMany(AgentToolCall::class, 'execution_id')->orderBy('id');
    }
}
