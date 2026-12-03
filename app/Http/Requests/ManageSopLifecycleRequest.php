<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ManageSopLifecycleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'action' => 'required|in:deactivate,request_revision',
            'note' => 'required|string|max:4000',
        ];
    }
}
