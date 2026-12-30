<?php

namespace App\Http\Requests\SopSubmission;

use App\Http\Middleware\EnsureSuperAdmin;
use App\Services\MasterData\MasterDataUserProvisioner;
use App\Services\Sop\SopProcedure;
use App\Services\Sop\SopQueries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitSopDocumentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('document')) {
            $document = $this->input('document');
            if (is_string($document)) {
                $document = strlen($document) <= 2000000 ? json_decode($document, true, 64) : null;
            }
            $this->merge(['document' => is_array($document) ? SopProcedure::trimDocument($document) : $document]);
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
        $organizations = array_keys(SopQueries::organizationNames());
        if (filled($organization) && ! EnsureSuperAdmin::allows($this)) {
            $organizations = array_intersect($organizations, [$organization]);
        }

        return [
            'draft_key' => 'required|string|regex:/^[A-Za-z0-9_-]{1,80}$/',
            'backup_version' => 'sometimes|integer|min:1',
            'review_date' => 'nullable|date_format:Y-m-d',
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
            'reviewers' => $usesSimsop ? 'required|array|list|min:1|max:10' : 'required|array|list|max:20',
            'reviewers.*' => $usesSimsop
                ? ['required', 'string', 'distinct:ignore_case', 'regex:'.MasterDataUserProvisioner::TOKEN_REGEX]
                : 'required|uuid|distinct:ignore_case',
            'establishers' => $usesSimsop ? 'required|array|list|min:1|max:1' : 'required|array|list|max:20',
            'establishers.*' => $usesSimsop
                ? ['required', 'string', 'distinct:ignore_case', 'regex:'.MasterDataUserProvisioner::TOKEN_REGEX]
                : 'required|uuid|distinct:ignore_case',
        ];
    }
}
