<?php

namespace App\Http\Requests\User;

use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUserRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        if ($this->routeIs('admin.users.store')) {
            $this->errorBag = 'userCreate';
        }

        parent::failedValidation($validator);
    }

    public function reportDuplicate(UniqueConstraintViolationException $exception): never
    {
        $validator = $this->getValidatorInstance();
        if ($validator->fails()) {
            $this->failedValidation($validator);
        }

        throw $exception;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var User|null $user */
        $user = $this->route('user');
        $email = Rule::unique(User::class, 'email');
        $username = Rule::unique(User::class, 'username');

        if ($user) {
            $email->ignore($user);
            $username->ignore($user);
        }

        return [
            'job_title' => ['sometimes', 'nullable', 'string', 'max:180'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', $username],
            'email' => ['required', 'email', 'max:255', $email],
            'password' => [Rule::excludeIf(! $user?->isAdministrator()), 'nullable', 'string', 'min:12', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'is_active' => [Rule::excludeIf(! $user), 'required', 'boolean'],
            'role_ids' => [Rule::excludeIf(! $user), 'sometimes', 'array', 'list'],
            'role_ids.*' => ['nullable', 'uuid', 'distinct:ignore_case'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.unique' => __('Username ini sudah terdaftar.'),
            'email.unique' => __('Email ini sudah terdaftar.'),
            'password.regex' => __('Kata sandi maksimal 72 byte dan tidak boleh memuat karakter NUL.'),
            'role_ids.*.distinct' => __('Peran yang sama sudah dipilih.'),
            'role_ids.*' => __('Pilihan peran tidak valid.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'role_ids' => 'peran',
        ];
    }
}
