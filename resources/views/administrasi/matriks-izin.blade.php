@extends('layouts.app')

@section('title', 'Matriks Izin')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Matriks Izin'],
    ]])
@endsection

@section('page-actions')
    <x-button :href="route('admin.roles.index', ['from' => 'matrix'])">Daftar Role</x-button>
@endsection

@section('content')
    @if (session('status'))
        <div class="alert alert-success mb-3" role="status">{{ session('status') }}</div>
    @endif

    @if ($selectedRole)
        <div class="row g-3 g-lg-4 align-items-start">
            <div class="col-12 col-lg-6">
                <section class="card permission-matrix__panel" aria-labelledby="matrix-roles-heading" data-matrix-filter>
                    <header class="card-header">
                        <h2 class="card-title" id="matrix-roles-heading">Pilih Peran</h2>
                    </header>
                    <search class="card-body pb-3 d-none" aria-label="Pencarian role" data-matrix-search>
                        <label class="form-label mb-1" for="matrix-role-search">Cari role</label>
                        <input class="form-control" type="search" id="matrix-role-search" aria-controls="matrix-role-list">
                    </search>
                    <ul class="permission-matrix__roles list-unstyled mb-0" id="matrix-role-list">
                        @foreach ($roles as $role)
                            <li data-matrix-item="{{ $role->name }}">
                                <a class="permission-matrix__role d-flex align-items-center gap-2 px-3 py-2 text-break"
                                    href="{{ route('admin.users.permissions.index', ['role' => $role->uuid]) }}"
                                    @if ($role->is($selectedRole)) aria-current="page" @endif>{{ $role->name }}</a>
                            </li>
                        @endforeach
                    </ul>
                    <p class="d-none text-secondary px-3 pb-3 mb-0" role="status" data-matrix-empty>Role tidak ditemukan.</p>
                </section>
            </div>
            <div class="col-12 col-lg-6">
                @include('administrasi.izin-peran', ['role' => $selectedRole])
            </div>
        </div>
    @else
        <div class="card"><p class="card-body mb-0">Belum ada peran yang dapat diatur.</p></div>
    @endif
@endsection

@if ($selectedRole)
    @push('scripts')
        <script>
            document.querySelectorAll('[data-matrix-filter]').forEach((panel) => {
                const search = panel.querySelector('[data-matrix-search]');
                const input = search.querySelector('input');
                const items = panel.querySelectorAll('[data-matrix-item]');
                const groups = panel.querySelectorAll('[data-matrix-group]');
                const empty = panel.querySelector('[data-matrix-empty]');

                function filter() {
                    const query = input.value.trim().toLowerCase();
                    let visible = 0;
                    items.forEach((item) => {
                        const matches = item.dataset.matrixItem.toLowerCase().includes(query);
                        item.classList.toggle('d-none', !matches);
                        if (matches) visible++;
                    });
                    groups.forEach((group) => {
                        group.classList.toggle('d-none', !group.querySelector('[data-matrix-item]:not(.d-none)'));
                    });
                    empty.classList.toggle('d-none', visible > 0);
                }

                search.classList.remove('d-none');
                input.addEventListener('input', filter);
                filter();
            });
        </script>
    @endpush
@endif
