<?php

namespace App\Http\Requests\SopReview;

use Illuminate\Foundation\Http\FormRequest;

class AssignSopReviewersRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $reviewers = $this->input('reviewers');
        if (is_string($reviewers) && strlen($reviewers) <= 1000) {
            $this->merge(['reviewers' => preg_split('/[\s,]+/', trim($reviewers), -1, PREG_SPLIT_NO_EMPTY)]);
        }
    }

    public function rules(): array
    {
        return [
            'reviewers' => 'required|array|list|max:20',
            'reviewers.*' => 'required|uuid|distinct:ignore_case',
        ];
    }
}
