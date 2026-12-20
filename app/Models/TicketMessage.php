<?php

namespace App\Models;

use App\Enums\MessageSenderType;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\TicketMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'ticket_id',
    'sender_id',
    'sender_type',
    'body',
    'is_internal',
])]
class TicketMessage extends Model
{
    /** @use HasFactory<TicketMessageFactory> */
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'sender_type' => MessageSenderType::class,
            'is_internal' => 'boolean',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class, 'ticket_message_id');
    }
}
