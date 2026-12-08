<?php

namespace App\Http\Requests\SopSubmission;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreSopSubmissionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'template' => ['required', 'in:standard'],
            'visibility' => ['required', 'in:private,public'],
            'effective_date' => ['nullable', 'date_format:Y-m-d'],
            'review_date' => ['nullable', 'date_format:Y-m-d'],
            'expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'reviewer_ids' => ['present', 'array', 'list', 'max:3'],
            'reviewer_ids.*' => ['required', 'uuid', 'distinct'],
            'establisher_ids' => ['present', 'array', 'list', 'max:2'],
            'establisher_ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}
