<?php

namespace App\Http\Requests\SopDraft;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSopDraftRequest extends FormRequest
{
    /** @return array<string, string|list<mixed>> */
    public function rules(): array
    {
        return [
            'action' => 'required|in:edit,initial,return,resubmit',
            'target' => 'required_if:action,return|in:drafter,previous',
            'note' => 'required_if:action,return|nullable|string|max:4000',
            'visibility' => 'required_if:action,edit|in:Public,Private',
            'content' => [Rule::requiredIf($this->input('action') === 'edit' && ! $this->has('fields')), 'json', 'max:2000000'],
            'fields' => 'sometimes|array:title,unit,definition,purpose,policy,procedure,related',
            'fields.title' => 'required_with:fields|string|max:180',
            'fields.unit' => 'nullable|string|max:110',
            'fields.definition' => 'nullable|string|max:30000',
            'fields.purpose' => 'nullable|string|max:30000',
            'fields.policy' => 'nullable|string|max:30000',
            'fields.procedure' => 'required_with:fields|string|max:30000',
            'fields.related' => 'nullable|string|max:30000',
            'event_id' => 'required|integer|min:0',
        ];
    }
}
