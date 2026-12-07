<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveLearningActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'phase' => ['prohibited'],
            'completed_indicators' => ['required', 'integer', 'min:0', 'lte:total_indicators'],
            'total_indicators' => ['required', 'integer', 'min:1', 'max:100'],
            'reflection' => ['nullable', 'string', 'max:5000'],
            'payload' => ['nullable', 'array'],
        ];
    }
}
