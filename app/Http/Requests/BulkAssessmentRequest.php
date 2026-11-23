<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()->role, ['admin', 'hc', 'manager']);
    }

    public function rules(): array
    {
        return [
            'assessments' => 'required|array|min:1',
            'assessments.*.employee_id' => 'required|exists:employees,id',
            'assessments.*.skill_id' => 'required|exists:skills,id',
            'assessments.*.current_level' => 'nullable|integer|between:0,4',
            'assessments.*.target_level' => 'nullable|integer|between:0,4',
            'assessments.*.is_exempt' => 'nullable|boolean',
            'assessments.*.note' => 'nullable|string|max:1000',
        ];
    }
}
