<?php

namespace App\Http\Requests\SopVersion;

use App\Services\Sop\SopProcedure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSopVersionRequest extends FormRequest
{
    protected function getRedirectUrl(): string
    {
        return $this->isMethod('PATCH') && $this->prefers(['application/json', 'text/html']) === 'text/html'
            ? route('sop.review.show', $this->route('version'))
            : parent::getRedirectUrl();
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('document')) {
            $document = $this->input('document');
            if (is_string($document)) {
                $document = strlen($document) <= 2000000 ? json_decode($document, true, 64) : null;
            }
            $this->merge(['document' => is_array($document) ? SopProcedure::trimDocument($document) : $document]);
        }

        foreach (['private_unit_ids', 'invited_unit_ids', 'shared_unit_ids', 'reviewer_ids', 'establisher_ids'] as $field) {
            if ($this->boolean($field.'_present') && ! $this->has($field)) {
                $this->merge([$field => []]);
            }
        }
        foreach (['reviewer_ids', 'establisher_ids'] as $field) {
            if ($this->boolean($field.'_present') && is_array($this->input($field))) {
                $this->merge([$field => array_values(array_filter($this->input($field), fn (mixed $value): bool => $value !== null && $value !== ''))]);
            }
        }
        if (is_string($this->input('visibility'))) {
            $this->merge(['visibility' => strtolower($this->input('visibility'))]);
        }
    }

    public function rules(): array
    {
        return [
            'lock_version' => [($this->isMethod('PATCH') || $this->routeIs('sop.versions.submit')) ? 'required' : 'sometimes', 'integer', 'min:0'],
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'procedure_text' => ['sometimes', 'required', 'string', 'max:30000'],
            'document' => ['sometimes', 'required', 'array:title,unit,definition,purpose,policy,procedure,related'],
            'document.title' => ['sometimes', 'required', 'string', 'max:180'],
            'document.unit' => ['nullable', 'string', 'max:110'],
            'document.definition' => ['nullable', 'string', 'max:30000'],
            'document.purpose' => ['nullable', 'string', 'max:30000'],
            'document.policy' => ['nullable', 'string', 'max:30000'],
            'document.related' => ['nullable', 'string', 'max:30000'],
            'document.procedure' => ['sometimes', 'required', 'array:ops', 'required_array_keys:ops'],
            ...SopProcedure::operationRules('document.procedure.ops', required: false),
            'visibility' => ['sometimes', Rule::in(['private', 'shared', 'public'])],
            'shared_unit_ids' => ['sometimes', 'list', 'max:100'],
            'shared_unit_ids.*' => ['required', 'string', 'max:255', 'distinct'],
            'private_unit_ids' => ['sometimes', 'list', 'max:100'],
            'private_unit_ids.*' => ['required', 'string', 'max:255', 'distinct'],
            'invited_unit_ids' => ['sometimes', 'list', 'max:100'],
            'invited_unit_ids.*' => ['required', 'string', 'max:255', 'distinct'],
            'reviewer_ids' => ['sometimes', 'list', 'max:20'],
            'reviewer_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'establisher_ids' => ['sometimes', 'list', 'max:20'],
            'establisher_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
        ];
    }
}
