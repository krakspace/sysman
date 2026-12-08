<?php

namespace App\Http\Requests\SopSubmission;

use App\Http\Middleware\EnsureSuperAdmin;
use App\Services\SopProcedure;
use App\Services\SopQueries;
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
        $usesSimsop = SopQueries::usesSimsop();
        $organization = $this->user()?->organization_id;
        if ($usesSimsop) {
            $organization = $this->user()?->organization_code ?: $organization;
        }
        $organizations = filled($organization) && ! EnsureSuperAdmin::allows($this)
            ? array_intersect(array_keys(config('organizations')), [$organization])
            : array_keys(config('organizations'));

        return [
            'draft_key' => 'required|string|regex:/^[A-Za-z0-9_-]{1,80}$/',
            'document' => 'required|array:title,number,unit,definition,purpose,policy,procedure,related',
            'document.title' => ['required', 'string', 'max:'.($usesSimsop ? 150 : 180)],
            'document.unit' => 'required|string|max:110',
            'document.definition' => 'required|string|max:30000',
            'document.purpose' => 'required|string|max:30000',
            'document.policy' => 'required|string|max:30000',
            'document.related' => 'required|string|max:30000',
            'document.procedure' => 'required|array:ops',
            ...SopProcedure::operationRules('document.procedure.ops'),
            'visibility' => 'required|in:Public,Private,Shared',
            'shared_unit_ids' => 'required_if:visibility,Shared|list|max:100',
            'shared_unit_ids.*' => 'required|string|max:255|distinct',
            'private_unit_ids' => 'sometimes|list|max:100',
            'private_unit_ids.*' => 'required|string|max:255|distinct',
            'invited_unit_ids' => 'sometimes|list|max:100',
            'invited_unit_ids.*' => 'required|string|max:255|distinct',
            'organization_id' => ['nullable', 'string', Rule::in($organizations)],
            'reviewers' => $usesSimsop ? 'required|array|list|min:1|max:3' : 'required|array|list|max:20',
            'reviewers.*' => 'required|uuid|distinct:ignore_case',
            'establishers' => $usesSimsop ? 'required|array|list|min:1|max:2' : 'required|array|list|max:20',
            'establishers.*' => 'required|uuid|distinct:ignore_case',
        ];
    }
}
