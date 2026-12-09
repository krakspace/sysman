<?php

namespace App\Http\Requests\SopApprovalSettings;

use App\Services\Sop\SopQueries;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SaveSopApprovalSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['reviewer_ids', 'establisher_ids'] as $field) {
            $ids = $this->input($field);
            if (is_array($ids)) {
                $this->merge([$field => array_values(array_filter($ids, fn ($id): bool => $id !== null && $id !== ''))]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = $this->input('organization_code');
        $establisherCount = $this->integer('establisher_count') === 2 ? 2 : 1;
        $activeUser = fn () => Rule::exists('users', 'id')->where('is_active', true);

        return [
            'organization_code' => ['bail', 'nullable', 'string', 'max:255', function (string $attribute, string $value, \Closure $fail): void {
                if (! array_key_exists($value, SopQueries::organizationNames()) && ! DB::table('users')
                    ->whereRaw('coalesce(organization_id, organization_code) = ?', [$value])->exists()) {
                    $fail('Organisasi tidak ditemukan.');
                }
            }],
            'drafter_id' => ['bail', 'required', 'uuid', $activeUser()->where(function (Builder $query) use ($organization): void {
                $query->whereRaw("coalesce(organization_id, organization_code, '') = ?", [is_string($organization) ? $organization : '']);
            })],
            'reviewer_ids' => ['required', 'array', 'min:1', 'max:3'],
            'reviewer_ids.*' => ['bail', 'required', 'uuid', 'distinct', $activeUser()],
            'establisher_count' => ['required', 'integer', 'in:1,2'],
            'establisher_ids' => ['required', 'array', 'size:'.$establisherCount],
            'establisher_ids.*' => ['bail', 'required', 'uuid', 'distinct', $activeUser()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'organization_code' => 'organisasi',
            'drafter_id' => 'Drafter',
            'reviewer_ids' => 'urutan Reviewer',
            'reviewer_ids.*' => 'Reviewer',
            'establisher_count' => 'jumlah Establisher',
            'establisher_ids' => 'daftar Establisher',
            'establisher_ids.*' => 'Establisher',
        ];
    }
}
