<?php

namespace App\Http\Requests\DraftBackup;

use Illuminate\Foundation\Http\FormRequest;

class StoreDraftBackupRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:0'],
            'data' => ['required', 'array:title,number,revision,unit,organization,approvalDate,approverName,approverTitle,definition,purpose,policy,procedure,related'],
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
            'data.procedure' => ['required', 'array:ops'],
            'data.procedure.ops' => ['required', 'list', 'max:5000'],
            'data.procedure.ops.*' => ['required', 'array:insert,attributes'],
            'data.procedure.ops.*.insert' => ['present', 'string', 'max:30000'],
            'data.procedure.ops.*.attributes' => ['sometimes', 'array:bold,italic,underline,list'],
            'data.procedure.ops.*.attributes.bold' => ['sometimes', 'boolean'],
            'data.procedure.ops.*.attributes.italic' => ['sometimes', 'boolean'],
            'data.procedure.ops.*.attributes.underline' => ['sometimes', 'boolean'],
            'data.procedure.ops.*.attributes.list' => ['sometimes', 'in:ordered,bullet'],
        ];
    }
}
