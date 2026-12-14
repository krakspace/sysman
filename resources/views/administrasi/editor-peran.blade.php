@php
    $draftRoleName = is_string(old('name')) ? old('name') : '';
    $draftRoleId = is_string(old('editor_role')) && \Illuminate\Support\Str::isUuid(old('editor_role')) ? old('editor_role') : null;
    $draftAction = $draftRoleId ? route('admin.roles.update', ['role' => $draftRoleId] + $roleContext) : route('admin.roles.store', $roleContext);
@endphp

<form method="post" action="{{ $draftAction }}" class="card-footer" aria-label="Simpan peran"
    data-role-draft @if ($draftRoleName === '' && ! $errors->has('name')) hidden @endif>
    @csrf
    <input type="hidden" name="_method" value="PATCH" @disabled($draftRoleId === null)>
    <input type="hidden" name="editor_role" value="{{ $draftRoleId }}">
    <input type="hidden" name="name" value="{{ $draftRoleName }}">
    <p class="mb-2 text-break"><strong data-role-draft-name>{{ $draftRoleName }}</strong></p>
    @error('name')<p class="text-danger small mb-2" role="alert" data-role-error>{{ $message }}</p>@enderror
    <div class="d-flex flex-wrap gap-2">
        <x-button variant="primary" type="submit">Simpan Peran</x-button>
        <x-button data-role-clear>Batal</x-button>
    </div>
</form>

<div class="offcanvas offcanvas-end role-editor" id="role-offcanvas" tabindex="-1" aria-labelledby="role-offcanvas-title">
    <header class="offcanvas-header">
        <h2 class="offcanvas-title" id="role-offcanvas-title">Tambah Peran</h2>
        <button class="btn-close" type="button" data-bs-dismiss="offcanvas" aria-label="Tutup form peran"></button>
    </header>
    <div class="offcanvas-body">
        <form data-role-entry>
            <label class="form-label" for="role-name">Nama peran</label>
            <input class="form-control" id="role-name" maxlength="255" required>
            <div class="d-flex justify-content-end mt-3">
                <x-button variant="primary" type="submit">Lanjut</x-button>
            </div>
        </form>
    </div>
</div>

@pushOnce('scripts')
    <script defer src="{{ asset('role-management.js') }}?v={{ filemtime(public_path('role-management.js')) }}"></script>
@endPushOnce
