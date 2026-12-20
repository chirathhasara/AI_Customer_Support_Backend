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
            'default_ai_model' => ['sometimes', 'string', Rule::in(['gemini-2.5-flash', 'gemini-2.5-pro'])],
            'escalation_confidence_threshold' => ['sometimes', 'numeric', 'min:0.1', 'max:0.99'],
            'email_notifications_enabled' => ['sometimes', 'boolean'],
            'monthly_ai_token_limit' => ['nullable', 'integer', 'min:1000'],
        ];
    }
}
