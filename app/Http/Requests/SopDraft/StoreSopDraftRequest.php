<?php

namespace App\Http\Requests\SopDraft;

use App\Services\Sop\SopQueries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSopDraftRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $payload = $this->validate(['document' => 'required|string|json|max:2000000']);

        $this->merge(['document' => json_decode($payload['document'], true, 64)]);
    }

    /** @return array<string, string|list<mixed>> */
    public function rules(SopQueries $queries): array
    {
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
            'document.procedure.ops' => 'required|array|max:5000',
            'document.procedure.ops.*' => 'required|array:insert,attributes',
            'document.procedure.ops.*.insert' => 'present|string|max:30000',
            'document.procedure.ops.*.attributes' => 'sometimes|array:bold,italic,underline,list',
            'visibility' => 'required|in:Public,Private',
            'organization_id' => ['nullable', 'string', Rule::in(array_keys($queries->submissionOrganizations($this)))],
            'reviewers' => 'required|array|list|max:20',
            'reviewers.*' => 'required|uuid|distinct:ignore_case',
            'establishers' => 'required|array|list|max:2',
            'establishers.*' => 'required|uuid|distinct:ignore_case',
        ];
    }
}
