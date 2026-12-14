@extends('layouts.app')

@php($title = $user->exists ? 'Edit Pengguna' : 'Tambah Pengguna')

@section('title', $title)

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Pengguna', 'route' => 'admin.users.index'],
        ['label' => $title],
    ]])
@endsection

@section('content')
    <form class="card" method="post" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}">
        <div class="card-body">
            <div class="row g-3">
                @csrf
                @if ($user->exists)
                    @method('PATCH')
                @endif

                @foreach (['name' => 'Nama', 'username' => 'Username', 'email' => 'Email'] as $field => $label)
                    <div class="col-md-6">
                        <label for="{{ $field }}" class="form-label required">{{ $label }}</label>
                        <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}"
                            type="{{ $field === 'email' ? 'email' : 'text' }}" maxlength="255" value="{{ old($field, $user->{$field}) }}" required
                            @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                        @error($field)<div class="invalid-feedback" id="{{ $field }}-error">{{ $message }}</div>@enderror
                    </div>
                @endforeach

                <div class="col-md-6">
                    <label for="is_active" class="form-label">Status</label>
                    @php($editingOwnAccount = $user->is(Auth::guard('web')->user()))
                    <select class="form-select @error('is_active') is-invalid @enderror" id="is_active" name="is_active" @disabled($editingOwnAccount)
                        @error('is_active') aria-invalid="true" aria-describedby="is_active-error" @enderror>
                        <option value="1" @selected($editingOwnAccount || old('is_active', $user->is_active))>Aktif</option>
                        <option value="0" @selected(! $editingOwnAccount && ! old('is_active', $user->is_active))>Nonaktif</option>
                    </select>
                    @if ($editingOwnAccount)
                        <input type="hidden" name="is_active" value="1">
                    @endif
                    @error('is_active')<div class="invalid-feedback" id="is_active-error">{{ $message }}</div>@enderror
                </div>

                @if ($user->exists)
                    <input type="hidden" name="role_ids[]" value="">
                    <fieldset class="col-12">
                        <legend class="form-label fs-6">Peran</legend>
                        @php($selectedRoles = (array) old('role_ids', $user->roles->modelKeys()))
                        @forelse ($roles as $role)
                            @php($keepSuperAdmin = $editingOwnAccount && in_array($role->name, \App\Models\User::ADMIN_ROLES, true) && $user->roles->contains($role))
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="role_ids[]" id="role-{{ $role->uuid }}" value="{{ $role->uuid }}"
                                    @checked($keepSuperAdmin || in_array($role->uuid, $selectedRoles, true)) @disabled($keepSuperAdmin)>
                                <label class="form-check-label" for="role-{{ $role->uuid }}">{{ $role->name }}</label>
                                @if ($keepSuperAdmin)
                                    <input type="hidden" name="role_ids[]" value="{{ $role->uuid }}">
                                @endif
                            </div>
                        @empty
                            <p class="form-text">Belum ada peran yang tersedia.</p>
                        @endforelse
                        @if ($roleError = $errors->first('role_ids') ?: $errors->first('role_ids.*'))
                            <div class="invalid-feedback d-block" role="alert">{{ $roleError }}</div>
                        @endif
                    </fieldset>
                @endif

                <div class="col-md-6">
                    <label for="password" @class(['form-label', 'required' => ! $user->exists])>Kata sandi</label>
                    <input class="form-control @error('password') is-invalid @enderror" type="password" id="password" name="password"
                        autocomplete="new-password" minlength="12" maxlength="72" @required(! $user->exists)
                        aria-describedby="{{ $errors->has('password') ? 'password-error password-help' : 'password-help' }}"
                        @error('password') aria-invalid="true" @enderror>
                    @error('password')<div class="invalid-feedback" id="password-error">{{ $message }}</div>@enderror
                    <div class="form-text" id="password-help">{{ $user->exists ? 'Isi minimal 12 karakter untuk mengganti kata sandi.' : 'Minimal 12 karakter.' }}</div>
                </div>
                <div class="col-md-6">
                    <label for="password_confirmation" @class(['form-label', 'required' => ! $user->exists])>Ulangi kata sandi</label>
                    <input class="form-control" type="password" id="password_confirmation" name="password_confirmation"
                        autocomplete="new-password" minlength="12" maxlength="72" @required(! $user->exists)>
                </div>

            </div>
        </div>
        <div class="card-footer app-form-actions">
            <div class="btn-list justify-content-end">
                <x-button :href="route('admin.users.index')">{{ __('Batal') }}</x-button>
                @if (! $user->exists)
                    <x-button variant="primary" icon="plus" type="submit"
                        data-confirm-title="{{ __('Buat Akun') }}"
                        data-confirm-detail="{{ __('Pastikan data akun dan peran pengguna sudah benar.') }}"
                        data-confirm-label="{{ __('Buat Akun') }}"
                        data-confirm-icon="question">{{ __('Simpan') }}</x-button>
                @else
                    <x-button variant="primary" type="submit">{{ __('Simpan') }}</x-button>
                @endif
            </div>
        </div>
    </form>
@endsection
