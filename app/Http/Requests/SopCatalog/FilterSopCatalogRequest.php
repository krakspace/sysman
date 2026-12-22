<?php

namespace App\Http\Requests\SopCatalog;

use App\Http\Middleware\EnsurePageAccess;
use Illuminate\Foundation\Http\FormRequest;

class FilterSopCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! $this->routeIs(EnsurePageAccess::SOP_LIBRARY)) {
            return true;
        }

        return EnsurePageAccess::allows($this, $this->showsMasterList()
            ? EnsurePageAccess::SOP_MASTER_LIST
            : EnsurePageAccess::SOP_LIBRARY);
    }

    public function showsMasterList(): bool
    {
        $tab = $this->query('tab');

        return $tab === 'master-list'
            || ($tab === null && ! EnsurePageAccess::allows($this, EnsurePageAccess::SOP_LIBRARY));
    }

    public function rules(): array
    {
        $rules = [
            'q' => 'nullable|string|max:180',
            'organization' => 'nullable|string|max:255',
            'export' => 'nullable|in:xlsx',
        ];

        if ($this->routeIs(EnsurePageAccess::SOP_LIBRARY)) {
            $rules['tab'] = 'nullable|in:master-list,dokumen';
        }

        return $rules;
    }
}
