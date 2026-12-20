<?php

namespace App\Models;

use App\Enums\AiDraftStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'ticket_id',
    'execution_id',
    'draft_body',
    'uncertainty_notes',
    'citations',
    'status',
    'reviewed_by',
    'reviewed_at',
    'sent_message_id',
])]
class TicketAiDraft extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'status' => AiDraftStatus::class,
            'citations' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(AgentExecution::class, 'execution_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function sentMessage(): BelongsTo
    {
        return $this->belongsTo(TicketMessage::class, 'sent_message_id');
    }
}
