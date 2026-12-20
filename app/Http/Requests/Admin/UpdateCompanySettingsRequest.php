<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'auto_analyze_tickets' => ['sometimes', 'boolean'],
            'auto_send_safe_replies' => ['sometimes', 'boolean'],
            'auto_send_min_confidence' => ['sometimes', 'numeric', 'min:0.5', 'max:0.99'],
            'auto_send_require_citation' => ['sometimes', 'boolean'],
            'default_ai_model' => ['sometimes', 'string', Rule::in(['gemini-3.5-flash', 'gemini-3.1-flash-lite', 'gemini-3.1-pro-preview'])],
            'escalation_confidence_threshold' => ['sometimes', 'numeric', 'min:0.1', 'max:0.99'],
            'email_notifications_enabled' => ['sometimes', 'boolean'],
            'monthly_ai_token_limit' => ['nullable', 'integer', 'min:1000'],
        ];
    }
}
