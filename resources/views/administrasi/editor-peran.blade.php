@php
    $oldRoleName = is_string(old('name')) ? old('name') : '';
    $editRoleId = $errors->has('name') && is_string(old('editor_role')) && \Illuminate\Support\Str::isUuid(old('editor_role'))
        ? old('editor_role') : null;
    $draftRoleName = $editRoleId ? '' : $oldRoleName;
@endphp

<form method="post" action="{{ route('admin.roles.store', $roleContext) }}" class="card-footer" aria-label="{{ __('Simpan peran') }}"
    data-role-draft data-protect-unsaved data-unsaved-staged @if ($editRoleId || ($draftRoleName === '' && ! $errors->has('name'))) hidden @endif>
    @csrf
    <input type="hidden" name="name" value="{{ $draftRoleName }}">
    <p class="mb-2 text-break"><strong data-role-draft-name>{{ $draftRoleName }}</strong></p>
    @if (! $editRoleId)
        @error('name')<p class="text-danger small mb-2" role="alert" data-role-error>{{ $message }}</p>@enderror
    @endif
    <div class="d-flex flex-wrap gap-2">
        <x-button variant="primary" type="submit">{{ __('Simpan Peran') }}</x-button>
        <x-button data-role-clear>{{ __('Batal') }}</x-button>
    </div>
</form>

<div class="offcanvas offcanvas-end role-editor" id="role-offcanvas" tabindex="-1" aria-labelledby="role-offcanvas-title">
    <header class="offcanvas-header">
        <h2 class="offcanvas-title" id="role-offcanvas-title">{{ __('Tambah Peran') }}</h2>
        <button class="btn-close" type="button" data-bs-dismiss="offcanvas" aria-label="{{ __('Tutup form peran') }}"></button>
    </header>
    <div class="offcanvas-body">
        <form data-role-entry data-protect-unsaved>
            <label class="form-label required" for="role-name">{{ __('Nama peran') }}</label>
            <input class="form-control" id="role-name" name="name" maxlength="255" required>
            <div class="d-flex justify-content-end mt-3">
                <x-button variant="primary" type="submit">{{ __('Lanjut') }}</x-button>
            </div>
        </form>
    </div>
</div>

<x-modal id="role-edit-modal" size="sm" :title="__('Edit Peran')" :open="$editRoleId !== null">
    <form id="role-edit-form" method="post" data-protect-unsaved
        @if ($editRoleId) action="{{ route('admin.roles.update', ['role' => $editRoleId] + $roleContext) }}" @endif>
        @csrf
        @method('PATCH')
        <input type="hidden" name="editor_role" value="{{ $editRoleId }}">
        <label class="form-label required" for="role-edit-name">{{ __('Nama peran') }}</label>
        <input class="form-control @if ($editRoleId) is-invalid @endif" id="role-edit-name" name="name"
            value="{{ $editRoleId ? $oldRoleName : '' }}" maxlength="255" required
            @if ($editRoleId) aria-invalid="true" aria-describedby="role-edit-name-error" @endif>
        @if ($editRoleId)
            @error('name')<div class="invalid-feedback" id="role-edit-name-error">{{ __($message) }}</div>@enderror
        @endif
    </form>
    <x-slot:footer>
        <x-button data-bs-dismiss="modal">{{ __('Batal') }}</x-button>
        <x-button variant="primary" type="submit" form="role-edit-form" :disabled="$editRoleId === null">{{ __('Simpan') }}</x-button>
    </x-slot:footer>
</x-modal>

@pushOnce('scripts')
    <script defer src="{{ asset('role-management.js') }}?v={{ filemtime(public_path('role-management.js')) }}"></script>
@endPushOnce
