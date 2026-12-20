<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'company_id',
    'ticket_number',
    'customer_id',
    'assigned_to',
    'category_id',
    'subject',
    'description',
    'priority',
    'status',
    'resolved_at',
    'closed_at',
])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'category_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('created_at');
    }

    public function publicMessages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)
            ->where('is_internal', false)
            ->orderBy('created_at');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class)->orderBy('created_at');
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(TicketFeedback::class);
    }

    public function agentExecutions(): HasMany
    {
        return $this->hasMany(AgentExecution::class)->latest('id');
    }

    public function aiAnalyses(): HasMany
    {
        return $this->hasMany(TicketAiAnalysis::class)->latest('id');
    }

    public function latestAiAnalysis(): HasOne
    {
        return $this->hasOne(TicketAiAnalysis::class)->latestOfMany();
    }

    public function aiDrafts(): HasMany
    {
        return $this->hasMany(TicketAiDraft::class)->latest('id');
    }

    public function latestPendingAiDraft(): HasOne
    {
        return $this->hasOne(TicketAiDraft::class)
            ->where('status', 'pending')
            ->latestOfMany();
    }

    public function workflowRuns(): HasMany
    {
        return $this->hasMany(WorkflowRun::class)->latest('id');
    }

    public function latestWorkflowRun(): HasOne
    {
        return $this->hasOne(WorkflowRun::class)->latestOfMany();
    }

    public function escalations(): HasMany
    {
        return $this->hasMany(Escalation::class)->latest('id');
    }

    public function activeEscalation(): HasOne
    {
        return $this->hasOne(Escalation::class)
            ->whereIn('status', ['open', 'in_progress'])
            ->latestOfMany();
    }
}
