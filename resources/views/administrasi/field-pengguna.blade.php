<div class="row g-3">
    @csrf
    @if ($user->exists)
        @method('PATCH')
    @endif

    @foreach (['name' => 'Nama', 'username' => 'Username', 'email' => 'Email'] as $field => $label)
        @php
            $value = $userErrors->any() ? old($field, $user->{$field}) : $user->{$field};
        @endphp
        <div class="col-md-6">
            <label for="{{ $field }}" class="form-label required">{{ __($label) }}</label>
            <input class="form-control @error($field, $errorBag) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}"
                type="{{ $field === 'email' ? 'email' : 'text' }}" maxlength="255" value="{{ is_string($value) ? $value : $user->{$field} }}" required
                @error($field, $errorBag) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
            @error($field, $errorBag)<div class="invalid-feedback" id="{{ $field }}-error" role="alert">{{ $message }}</div>@enderror
        </div>
    @endforeach

    @if ($user->exists)
        <div class="col-md-6">
            <label for="is_active" class="form-label">{{ __('Status') }}</label>
            @php
                $editingOwnAccount = $user->is(Auth::guard('web')->user());
                $isActive = $editingOwnAccount || ($userErrors->any() ? old('is_active', $user->is_active) : $user->is_active);
            @endphp
            <select class="form-select @error('is_active', $errorBag) is-invalid @enderror" id="is_active" name="is_active" @disabled($editingOwnAccount)
                @error('is_active', $errorBag) aria-invalid="true" aria-describedby="is_active-error" @enderror>
                <option value="1" @selected($isActive)>{{ __('Aktif') }}</option>
                <option value="0" @selected(! $isActive)>{{ __('Nonaktif') }}</option>
            </select>
            @if ($editingOwnAccount)
                <input type="hidden" name="is_active" value="1">
            @endif
            @error('is_active', $errorBag)<div class="invalid-feedback" id="is_active-error">{{ $message }}</div>@enderror
        </div>

        <input type="hidden" name="role_ids[]" value="">
        <fieldset class="col-12">
            <legend class="form-label fs-6">{{ __('Peran') }}</legend>
            @php($selectedRoles = (array) old('role_ids', $user->roles->modelKeys()))
            <div class="row row-cols-1 row-cols-sm-2 g-2">
                @forelse ($roles as $role)
                    @php($keepSuperAdmin = $editingOwnAccount && in_array($role->name, \App\Models\User::ADMIN_ROLES, true) && $user->roles->contains($role))
                    <div class="col">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="role_ids[]" id="role-{{ $role->uuid }}" value="{{ $role->uuid }}"
                                @checked($keepSuperAdmin || in_array($role->uuid, $selectedRoles, true)) @disabled($keepSuperAdmin)>
                            <label class="form-check-label text-break" for="role-{{ $role->uuid }}">{{ $role->name }}</label>
                            @if ($keepSuperAdmin)
                                <input type="hidden" name="role_ids[]" value="{{ $role->uuid }}">
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="form-text">{{ __('Belum ada peran yang tersedia.') }}</p>
                @endforelse
            </div>
            @if ($roleError = $userErrors->first('role_ids') ?: $userErrors->first('role_ids.*'))
                <div class="invalid-feedback d-block" role="alert">{{ $roleError }}</div>
            @endif
        </fieldset>
    @else
        <div class="col-md-6">
            <span class="form-label">{{ __('Status') }}</span>
            <x-status-badge tone="success">{{ __('Aktif') }}</x-status-badge>
        </div>
    @endif

    @if ($user->exists && $user->isAdministrator())
        <div class="col-md-6">
            <label for="password" class="form-label">{{ __('Kata sandi') }}</label>
            <input class="form-control @error('password', $errorBag) is-invalid @enderror" type="password" id="password" name="password"
                autocomplete="new-password" minlength="12" maxlength="72"
                aria-describedby="{{ $userErrors->has('password') ? 'password-error password-help' : 'password-help' }}"
                @error('password', $errorBag) aria-invalid="true" @enderror>
            @error('password', $errorBag)<div class="invalid-feedback" id="password-error">{{ $message }}</div>@enderror
            <div class="form-text" id="password-help">{{ __('Isi minimal 12 karakter untuk mengganti kata sandi.') }}</div>
        </div>
        <div class="col-md-6">
            <label for="password_confirmation" class="form-label">{{ __('Ulangi kata sandi') }}</label>
            <input class="form-control" type="password" id="password_confirmation" name="password_confirmation"
                autocomplete="new-password" minlength="12" maxlength="72">
        </div>
    @endif

</div>
