<?php

namespace App\Http\Requests\SopSubmission;

use Illuminate\Foundation\Http\FormRequest;

class EstablishSopRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'event_id' => 'sometimes|required|integer|min:0',
            'confirmed' => 'sometimes|accepted',
            'preview_token' => 'sometimes|required|string|max:4096',
            'approval_method' => 'sometimes|required|in:signature,qr',
        ];
    }
}
