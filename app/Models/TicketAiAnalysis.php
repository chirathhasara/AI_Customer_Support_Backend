<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'ticket_id',
    'execution_id',
    'intent',
    'suggested_category_id',
    'suggested_category_name',
    'suggested_priority',
    'summary',
    'extracted_entities',
    'confidence',
    'needs_human_review',
    'review_reason',
])]
class TicketAiAnalysis extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'suggested_priority' => TicketPriority::class,
            'extracted_entities' => 'array',
            'confidence' => 'float',
            'needs_human_review' => 'boolean',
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

    public function suggestedCategory(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'suggested_category_id');
    }
}
