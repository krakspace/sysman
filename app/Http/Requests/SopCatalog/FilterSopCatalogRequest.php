<?php

namespace App\Http\Requests\SopCatalog;

use Illuminate\Foundation\Http\FormRequest;

class FilterSopCatalogRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:180',
            'organization' => 'nullable|string|max:255',
        ];
    }
}
