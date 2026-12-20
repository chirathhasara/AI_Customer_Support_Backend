<?php

namespace App\Models;

use App\Enums\WorkflowStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'company_id',
    'ticket_id',
    'triggered_by',
    'status',
    'current_step',
    'investigation_findings',
    'discrepancy_detected',
    'recommended_action',
    'error_message',
    'started_at',
    'completed_at',
])]
class WorkflowRun extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'status' => WorkflowStatus::class,
            'investigation_findings' => 'array',
            'discrepancy_detected' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function executions(): HasMany
    {
        return $this->hasMany(AgentExecution::class, 'workflow_run_id')->orderBy('id');
    }

    public function escalation(): HasOne
    {
        return $this->hasOne(Escalation::class, 'workflow_run_id');
    }
}
