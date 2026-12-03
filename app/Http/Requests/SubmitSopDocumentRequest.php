<?php

namespace App\Http\Requests;

use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitSopDocumentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $document = $this->input('document');
        if (is_string($document)) {
            $this->merge(['document' => strlen($document) <= 2000000 ? json_decode($document, true, 64) : null]);
        }
        if (is_string($this->input('visibility'))) {
            $this->merge(['visibility' => ucfirst(strtolower($this->input('visibility')))]);
        }
    }

    public function rules(): array
    {
        $organization = $this->user()?->organization_id;
        $organizations = filled($organization) && ! EnsureSuperAdmin::allows($this)
            ? array_intersect(array_keys(config('organizations')), [$organization])
            : array_keys(config('organizations'));

        return [
            'draft_key' => 'required|string|regex:/^[A-Za-z0-9_-]{1,80}$/',
            'document' => 'required|array:title,number,unit,definition,purpose,policy,procedure,related',
            'document.title' => 'required|string|max:180',
            'document.unit' => 'required|string|max:110',
            'document.definition' => 'required|string|max:30000',
            'document.purpose' => 'required|string|max:30000',
            'document.policy' => 'required|string|max:30000',
            'document.related' => 'required|string|max:30000',
            'document.procedure' => 'required|array:ops',
            'document.procedure.ops' => 'required|list|max:5000',
            'document.procedure.ops.*' => 'required|array:insert,attributes',
            'document.procedure.ops.*.insert' => 'present|string|max:30000',
            'document.procedure.ops.*.attributes' => 'sometimes|array:bold,italic,underline,list',
            'visibility' => 'required|in:Public,Private,Shared',
            'shared_unit_ids' => 'required_if:visibility,Shared|list|max:100',
            'shared_unit_ids.*' => 'required|string|max:255|distinct',
            'organization_id' => ['nullable', 'string', Rule::in($organizations)],
            'reviewers' => 'required|array|list|max:20',
            'reviewers.*' => 'required|uuid|distinct:ignore_case',
            'establishers' => 'required|array|list|max:20',
            'establishers.*' => 'required|uuid|distinct:ignore_case',
        ];
    }
}
