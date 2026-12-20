<?php

namespace App\Http\Requests\Support;

use Illuminate\Foundation\Http\FormRequest;

class ApplyAiTriageRequest extends FormRequest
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
            'analysis_id' => ['nullable', 'integer'],
            'apply_category' => ['sometimes', 'boolean'],
            'apply_priority' => ['sometimes', 'boolean'],
        ];
    }
}
