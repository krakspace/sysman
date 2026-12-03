<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSopVersionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('visibility'))) {
            $this->merge(['visibility' => strtolower($this->input('visibility'))]);
        }
    }

    public function rules(): array
    {
        return [
            'lock_version' => [($this->isMethod('PATCH') || $this->routeIs('sop.versions.submit')) ? 'required' : 'sometimes', 'integer', 'min:0'],
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'document' => ['sometimes', 'required', 'array:title,unit,definition,purpose,policy,procedure,related'],
            'document.title' => ['sometimes', 'required', 'string', 'max:180'],
            'document.unit' => ['nullable', 'string', 'max:110'],
            'document.definition' => ['nullable', 'string', 'max:30000'],
            'document.purpose' => ['nullable', 'string', 'max:30000'],
            'document.policy' => ['nullable', 'string', 'max:30000'],
            'document.related' => ['nullable', 'string', 'max:30000'],
            'document.procedure' => ['sometimes', 'required', 'array:ops', 'required_array_keys:ops'],
            'document.procedure.ops' => ['list', 'max:5000'],
            'document.procedure.ops.*' => ['required', 'array:insert,attributes'],
            'document.procedure.ops.*.insert' => ['present', 'string', 'max:30000'],
            'document.procedure.ops.*.attributes' => ['sometimes', 'array:bold,italic,underline,list'],
            'document.procedure.ops.*.attributes.bold' => ['sometimes', 'boolean'],
            'document.procedure.ops.*.attributes.italic' => ['sometimes', 'boolean'],
            'document.procedure.ops.*.attributes.underline' => ['sometimes', 'boolean'],
            'document.procedure.ops.*.attributes.list' => ['sometimes', 'in:ordered,bullet'],
            'visibility' => ['sometimes', Rule::in(['private', 'shared', 'public'])],
            'shared_unit_ids' => ['sometimes', 'list', 'max:100'],
            'shared_unit_ids.*' => ['required', 'string', 'max:255', 'distinct'],
            'reviewer_ids' => ['sometimes', 'list', 'max:20'],
            'reviewer_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'establisher_ids' => ['sometimes', 'list', 'max:20'],
            'establisher_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
        ];
    }
}
