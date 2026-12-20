<?php

namespace App\Http\Requests\Admin;

use App\Services\WebhookService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWebhookRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'url' => ['sometimes', 'required', 'url', 'max:500'],
            'secret' => ['nullable', 'string', 'min:8', 'max:200'],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(WebhookService::SUPPORTED_EVENTS)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
