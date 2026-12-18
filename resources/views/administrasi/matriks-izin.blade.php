@extends('layouts.app')

@section('title', __('Matriks Izin'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Matriks Izin'],
    ]])
@endsection

@section('content')
    @php($roleContext = ['from' => 'matrix-panel'])

    <div class="permission-matrix" data-role-management data-permission-matrix data-matrix-url="{{ route('admin.users.permissions.index') }}">
        <section class="card permission-matrix__panel" aria-labelledby="matrix-roles-heading" data-matrix-filter>
            <header class="card-header d-flex justify-content-between gap-2">
                <h2 class="card-title" id="matrix-roles-heading">{{ __('Peran') }}</h2>
                <x-button class="btn-sm btn-icon d-none" data-role-open aria-haspopup="dialog" aria-controls="role-offcanvas"
                    aria-label="{{ __('Tambah peran') }}" title="{{ __('Tambah peran') }}">
                    @include('partials.icon', ['path' => 'M12 5v14M5 12h14'])
                </x-button>
            </header>

            <search class="card-body pb-2 d-none" aria-label="{{ __('Pencarian peran') }}" data-matrix-search>
                <label class="visually-hidden" for="matrix-role-search">{{ __('Cari peran') }}</label>
                <div class="input-icon">
                    <span class="input-icon-addon">@include('partials.icon', ['path' => 'M21 21l-4.35-4.35M19 11a8 8 0 1 1-16 0a8 8 0 0 1 16 0'])</span>
                    <input class="form-control" type="search" id="matrix-role-search" placeholder="{{ __('Cari peran') }}" aria-controls="matrix-role-list">
                </div>
            </search>

            <ul class="permission-matrix__roles list-unstyled mb-0" id="matrix-role-list">
                @forelse ($roles as $role)
                    <li class="d-flex align-items-center gap-2" data-matrix-item="{{ $role->name }}">
                        @include('administrasi.aksi-peran')
                        <a class="permission-matrix__role d-flex align-items-center gap-2 px-3 py-2 flex-fill"
                            href="{{ route('admin.users.permissions.index', ['role' => $role->uuid]) }}" data-app-navigate
                            data-matrix-role="{{ $role->uuid }}" data-truncated-text
                            @if ($role->is($selectedRole)) aria-current="page" @endif><span class="app-truncated-text">{{ $role->name }}</span></a>
                    </li>
                @empty
                    <li class="text-secondary">{{ __('Belum ada peran yang dapat diatur.') }}</li>
                @endforelse
            </ul>
            <p class="d-none text-secondary px-3 pb-3 mb-0" data-matrix-empty>{{ __('Peran tidak ditemukan.') }}</p>
            <p class="visually-hidden" role="status" data-matrix-results=":count peran ditemukan."></p>

            @include('administrasi.editor-peran')

            @if (session('status') && ! $selectedRole)
                <p class="alert alert-success mx-3 mb-3" role="status">{{ __(session('status')) }}</p>
            @endif
        </section>

        @if ($selectedRole)
            @include('administrasi.izin-peran', ['role' => $selectedRole])

            <div class="permission-matrix__notice alert shadow mb-0" id="matrix-role-notice" popover="manual"
                role="region" aria-label="{{ __('Pemberitahuan pemilihan peran') }}" hidden>
                <div class="d-flex align-items-start gap-3">
                    <p class="mb-0 flex-fill text-break" data-matrix-role-message></p>
                    <button class="btn-close flex-shrink-0" type="button" aria-label="{{ __('Tutup pemberitahuan') }}"
                        popovertarget="matrix-role-notice" popovertargetaction="hide" data-matrix-notice-close></button>
                </div>
            </div>
            <p class="visually-hidden" role="status" data-matrix-role-announcement></p>
        @else
            <section class="card permission-matrix__panel" aria-labelledby="matrix-access-heading">
                <header class="card-header"><h2 class="card-title" id="matrix-access-heading">{{ __('Izin Akses') }}</h2></header>
                <p class="card-body text-secondary mb-0">{{ __('Pilih peran untuk melihat izin akses.') }}</p>
            </section>
        @endif

    </div>
@endsection

@push('scripts')
    <script defer src="{{ asset('permission-matrix.js') }}?v={{ filemtime(public_path('permission-matrix.js')) }}"></script>
@endpush
