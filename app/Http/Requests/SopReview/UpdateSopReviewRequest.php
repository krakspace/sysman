<?php

namespace App\Http\Requests\SopReview;

use App\Services\Sop\SopProcedure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSopReviewRequest extends FormRequest
{
    private const DOCUMENT_FIELDS = [
        'title' => 180, 'number' => 55, 'unit' => 110,
        'definition' => 30000, 'purpose' => 30000, 'policy' => 30000, 'related' => 30000,
    ];

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('visibility'))) {
            $this->merge(['visibility' => ucfirst(strtolower($this->input('visibility')))]);
        }

        if ($this->has('content')) {
            $raw = $this->input('content');
            $content = is_string($raw) && strlen($raw) <= 2000000 ? json_decode($raw, true, 64) : null;
            $this->merge(['content' => is_array($content) ? SopProcedure::trimDocument($content) : $content]);
        }

        $fields = $this->input('fields');
        $units = $this->input('related_units');
        if (is_array($fields) && is_array($units) && array_is_list($units) && array_all($units, fn (mixed $unit): bool => is_string($unit))) {
            $default = config('sop.related_units_default');
            $fields['related'] = in_array($default, $units, true) ? $default : implode("\n", $units);
            $this->merge(['fields' => $fields]);
        }
    }

    public function rules(): array
    {
        $content = $this->input('content');
        $legacy = is_array($content) && array_key_exists('ops', $content);
        $documentKeys = implode(',', array_keys(self::DOCUMENT_FIELDS));
        $rules = [
            'action' => 'required|in:edit,initial,return,reject,resubmit,approve_invitation',
            'invited_unit_id' => 'required_if:action,approve_invitation|string|max:255',
            'note' => 'required_if:action,return,reject|nullable|string|max:4000',
            'visibility' => 'required_if:action,edit|in:Public,Private,Shared',
            'content' => [Rule::requiredIf($this->input('action') === 'edit' && ! $this->has('fields')), 'array:'.$documentKeys.','.($legacy ? 'ops' : 'procedure')],
            'fields' => 'sometimes|required|array:title,unit,definition,purpose,policy,procedure,related',
            'fields.title' => 'required_with:fields|string|max:180',
            'fields.unit' => 'nullable|string|max:110',
            'fields.definition' => 'nullable|string|max:30000',
            'fields.purpose' => 'nullable|string|max:30000',
            'fields.policy' => 'nullable|string|max:30000',
            'fields.procedure' => 'required_with:fields|string|max:30000',
            'fields.related' => 'nullable|string|max:30000',
            'related_units' => 'sometimes|required|list|max:100',
            'related_units.*' => 'required|string|max:30000|distinct',
            'event_id' => 'required_unless:action,approve_invitation|integer|min:0',
            'confirmed' => 'sometimes|accepted',
            'preview_token' => 'sometimes|required|string|max:4096',
            'approval_method' => 'sometimes|required|in:signature,qr',
        ];

        if (is_array($content)) {
            if (! $legacy) {
                $rules['content.procedure'] = 'required|array:ops';
            }
            $rules += SopProcedure::operationRules($legacy ? 'content.ops' : 'content.procedure.ops');
            foreach (self::DOCUMENT_FIELDS as $field => $max) {
                $rules["content.$field"] = 'sometimes|nullable|string|max:'.$max;
            }
        }

        return $rules;
    }
}
