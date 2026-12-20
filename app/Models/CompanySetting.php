<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'company_id',
    'auto_analyze_tickets',
    'auto_send_safe_replies',
    'auto_send_min_confidence',
    'auto_send_require_citation',
    'default_ai_model',
    'escalation_confidence_threshold',
    'email_notifications_enabled',
    'monthly_ai_token_limit',
])]
class CompanySetting extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'auto_analyze_tickets' => 'boolean',
            'auto_send_safe_replies' => 'boolean',
            'auto_send_min_confidence' => 'float',
            'auto_send_require_citation' => 'boolean',
            'escalation_confidence_threshold' => 'float',
            'email_notifications_enabled' => 'boolean',
            'monthly_ai_token_limit' => 'integer',
        ];
    }
}
