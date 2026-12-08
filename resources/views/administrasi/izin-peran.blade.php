<section class="card permission-matrix__panel" aria-labelledby="permissions-heading" data-matrix-filter>
    <header class="card-header">
        <h2 class="card-title text-break" id="permissions-heading">Matriks Izin — {{ $role->name }}</h2>
    </header>

    <search class="card-body pb-3 d-none" aria-label="Pencarian izin" data-matrix-search>
        <label class="form-label mb-1" for="matrix-permission-search">Cari izin</label>
        <input class="form-control" type="search" id="matrix-permission-search" aria-controls="matrix-permissions">
    </search>

    @if ($errors->has('pages') || $errors->has('pages.*'))
        <p class="alert alert-danger mx-3 mt-3" role="alert">Pilihan halaman tidak valid.</p>
    @endif

    <form method="post" action="{{ route('admin.users.permissions.update', $role) }}">
        @csrf
        @method('PUT')
        <div class="table-responsive border rounded-3 mx-3 mb-3">
            <table class="table table-hover table-vcenter mb-0 user-management__matrix" id="matrix-permissions">
                <thead>
                    <tr>
                        <th scope="col">Halaman</th>
                        <th scope="col" class="text-center">Akses</th>
                    </tr>
                </thead>
                @foreach ($groups as $section => $items)
                    <tbody data-matrix-group>
                        <tr class="permission-matrix__group"><th scope="rowgroup" colspan="2">{{ $section }}</th></tr>
                        @foreach ($items as $label => $page)
                            @php
                                $id = 'page-'.$loop->parent->index.'-'.$loop->index;
                                $permission = \App\Http\Middleware\EnsurePageAccess::permission($page);
                            @endphp
                            <tr data-matrix-item="{{ $label }} {{ $page }}">
                                <th scope="row"><label for="{{ $id }}">{{ $label }}</label></th>
                                <td class="text-center">
                                    <input class="form-check-input" type="checkbox" name="pages[]" value="{{ $page }}" id="{{ $id }}"
                                        @checked(in_array($permission, $selectedPermissions, true))>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
        <p class="d-none text-secondary p-3 mb-0" role="status" data-matrix-empty>Izin tidak ditemukan.</p>

        <footer class="card-footer d-flex justify-content-end">
            <x-button variant="primary" type="submit" class="px-4">Simpan Izin</x-button>
        </footer>
    </form>
</section>
