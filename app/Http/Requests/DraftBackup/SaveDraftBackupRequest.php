<?php

namespace App\Http\Requests\DraftBackup;

use App\Services\Sop\SopProcedure;
use Illuminate\Foundation\Http\FormRequest;

class SaveDraftBackupRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:0'],
            'data' => ['required', 'array:title,number,revision,unit,organization,approvalDate,approverName,approverTitle,definition,purpose,policy,procedure,related,organizationId,unitSettings,reviewDate'],
            'data.title' => ['present', 'string', 'max:180'],
            'data.number' => ['present', 'string', 'max:55'],
            'data.unit' => ['present', 'string', 'max:110'],
            'data.organization' => ['required', 'string', 'max:180'],
            'data.revision' => ['required', 'integer', 'min:1'],
            'data.approvalDate' => ['nullable', 'string', 'max:55'],
            'data.approverName' => ['nullable', 'string', 'max:110'],
            'data.approverTitle' => ['nullable', 'string', 'max:110'],
            'data.definition' => ['present', 'string', 'max:30000'],
            'data.purpose' => ['present', 'string', 'max:30000'],
            'data.policy' => ['present', 'string', 'max:30000'],
            'data.related' => ['present', 'string', 'max:30000'],
            'data.organizationId' => ['sometimes', 'nullable', 'string', 'max:255'],
            'data.reviewDate' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'data.unitSettings' => ['sometimes', 'array:visibility,private_unit_ids,invited_unit_ids'],
            'data.unitSettings.visibility' => ['required_with:data.unitSettings', 'in:Public,Private'],
            'data.unitSettings.private_unit_ids' => ['sometimes', 'list', 'max:100'],
            'data.unitSettings.private_unit_ids.*' => ['string', 'max:255'],
            'data.unitSettings.invited_unit_ids' => ['sometimes', 'list', 'max:100'],
            'data.unitSettings.invited_unit_ids.*' => ['string', 'max:255'],
            'data.procedure' => ['required', 'array:ops'],
            ...SopProcedure::operationRules('data.procedure.ops'),
        ];
    }
}
