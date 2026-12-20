<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanySettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'company_id' => $this->company_id,
            'auto_analyze_tickets' => (bool) $this->auto_analyze_tickets,
            'default_ai_model' => $this->default_ai_model,
            'escalation_confidence_threshold' => (float) $this->escalation_confidence_threshold,
            'email_notifications_enabled' => (bool) $this->email_notifications_enabled,
            'monthly_ai_token_limit' => $this->monthly_ai_token_limit,
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
