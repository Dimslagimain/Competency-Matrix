<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_level' => 'nullable|integer|between:0,4',
            'target_level' => 'nullable|integer|between:0,4',
            'is_exempt' => 'nullable|boolean',
            'note' => 'nullable|string|max:1000',
            'reason' => 'nullable|string|max:500',
        ];
    }
}
