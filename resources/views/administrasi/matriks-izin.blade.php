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
    <x-button :href="route('admin.roles.index', ['from' => 'matrix'])" data-app-navigate>
        @include('partials.icon', ['path' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01'])
        Daftar Role
    </x-button>
@endsection

@section('content')
    @if (! $selectedRole && session('status'))
        <div class="alert alert-success mb-3" role="status">{{ session('status') }}</div>
    @endif

    @if ($selectedRole)
        <div class="permission-matrix" data-permission-matrix data-matrix-url="{{ route('admin.users.permissions.index') }}">
            <section class="card permission-matrix__panel" aria-labelledby="matrix-roles-heading" data-matrix-filter>
                <header class="card-header d-flex flex-wrap justify-content-between gap-2">
                    <h2 class="card-title" id="matrix-roles-heading">Pilih Peran</h2>
                    <span class="text-secondary small">{{ $roles->count() }} peran</span>
                </header>
                <search class="card-body pb-2 d-none" aria-label="Pencarian peran" data-matrix-search>
                    <label class="visually-hidden" for="matrix-role-search">Cari peran</label>
                    <div class="input-icon">
                        <span class="input-icon-addon">@include('partials.icon', ['path' => 'M21 21l-4.35-4.35M19 11a8 8 0 1 1-16 0a8 8 0 0 1 16 0'])</span>
                        <input class="form-control" type="search" id="matrix-role-search" placeholder="Cari peran" aria-controls="matrix-role-list">
                    </div>
                </search>
                <ul class="permission-matrix__roles list-unstyled mb-0" id="matrix-role-list">
                    @foreach ($roles as $role)
                        <li data-matrix-item="{{ $role->name }}">
                            <a class="permission-matrix__role d-flex align-items-center gap-2 px-3 py-2 text-break"
                                href="{{ route('admin.users.permissions.index', ['role' => $role->uuid]) }}" data-app-navigate
                                data-matrix-role="{{ $role->uuid }}"
                                @if ($role->is($selectedRole)) aria-current="page" @endif>{{ $role->name }}</a>
                        </li>
                    @endforeach
                </ul>
                <p class="d-none text-secondary px-3 pb-3 mb-0" data-matrix-empty>Peran tidak ditemukan.</p>
                <p class="visually-hidden" role="status" data-matrix-results="peran"></p>
            </section>

            @include('administrasi.izin-peran', ['role' => $selectedRole])

            <div class="permission-matrix__notice alert shadow mb-0" id="matrix-role-notice" popover="manual"
                role="region" aria-label="Pemberitahuan pemilihan peran" hidden>
                <div class="d-flex align-items-start gap-3">
                    <p class="mb-0 flex-fill text-break" data-matrix-role-message></p>
                    <button class="btn-close flex-shrink-0" type="button" aria-label="Tutup pemberitahuan"
                        popovertarget="matrix-role-notice" popovertargetaction="hide" data-matrix-notice-close></button>
                </div>
            </div>
            <p class="visually-hidden" role="status" data-matrix-role-announcement></p>
        </div>
    @else
        <div class="card"><p class="card-body mb-0">Belum ada peran yang dapat diatur.</p></div>
    @endif
@endsection

@if ($selectedRole)
    @push('scripts')
        <script defer src="{{ asset('permission-matrix.js') }}?v={{ filemtime(public_path('permission-matrix.js')) }}"></script>
    @endpush
@endif
