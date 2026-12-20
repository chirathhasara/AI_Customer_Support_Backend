<?php

namespace App\Models;

use App\Enums\EscalationStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'ticket_id',
    'workflow_run_id',
    'assigned_user_id',
    'reason',
    'details',
    'status',
    'resolved_at',
])]
class Escalation extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'status' => EscalationStatus::class,
            'resolved_at' => 'datetime',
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

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
