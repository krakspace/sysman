@extends('layouts.app')

@section('title', __('Struktur Organisasi'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Struktur Organisasi'],
    ]])
@endsection

@section('page-actions')
    <div class="org-header-actions d-flex flex-wrap align-items-center justify-content-end gap-2">
        <div class="org-metric-strip" aria-label="{{ __('Ringkasan struktur organisasi') }}" data-org-metrics hidden>
            <span class="org-metric-item"><strong data-org-stat="total_units">—</strong> {{ __('Unit') }}</span>
            <span class="org-metric-sep" aria-hidden="true">·</span>
            <span class="org-metric-item text-success"><strong data-org-stat="active_units">—</strong> {{ __('Aktif') }}</span>
            <span class="org-metric-sep" aria-hidden="true">·</span>
            <span class="org-metric-item"><strong data-org-stat="max_depth">—</strong> {{ __('Level') }}</span>
            <span class="org-metric-sep" aria-hidden="true">·</span>
            <span class="org-metric-item text-primary"><strong data-org-stat="total_active_users">—</strong> {{ __('User Aktif') }}</span>
            <span class="org-metric-sep" aria-hidden="true">·</span>
            <span class="org-metric-item"><strong data-org-stat="asset_control_centers">—</strong> {{ __('Aset') }}</span>
            <span class="org-metric-sep" aria-hidden="true">·</span>
            <span class="org-metric-item"><strong data-org-stat="ticket_control_centers">—</strong> {{ __('Tiket') }}</span>
        </div>
        <x-button type="button" class="btn-sm" data-org-refresh>
            @include('partials.icon', ['path' => 'M20 11a8.1 8.1 0 0 0 -15.5 -2m-.5 -4v4h4M4 13a8.1 8.1 0 0 0 15.5 2m.5 4v-4h-4'])
            {{ __('Muat ulang') }}
        </x-button>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('organization-tree.css') }}?v={{ filemtime(public_path('organization-tree.css')) }}">
@endpush

@section('content')
    <div class="org-hybrid-app" data-org-tree
        data-data-url="{{ route('administrasi.struktur-organisasi.data') }}"
        data-positions-url-template="{{ route('administrasi.struktur-organisasi.positions', ['organizationId' => '__ID__']) }}">

        <section class="card org-toolbar mb-2" aria-label="{{ __('Pencarian dan filter unit organisasi') }}">
            <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="org-toolbar-search">
                    <label class="visually-hidden" for="org-tree-search">{{ __('Cari unit atau user') }}</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-surface">
                            @include('partials.icon', ['path' => 'M10 10m-7 0a7 7 0 1 0 14 0a7 7 0 1 0 -14 0M21 21l-6 -6'])
                        </span>
                        <input id="org-tree-search" type="search" class="form-control"
                            placeholder="{{ __('Cari unit, kode, prefix, atau nama user…') }}"
                            autocomplete="off" data-org-search>
                        <button type="button" class="btn" data-org-search-clear hidden
                            aria-label="{{ __('Hapus pencarian') }}" title="{{ __('Hapus pencarian') }}">
                            @include('partials.icon', ['name' => 'x'])
                        </button>
                    </div>
                </div>

                <div class="org-filter-chips" role="group" aria-label="{{ __('Filter atribut') }}">
                    <button type="button" class="org-chip is-active" data-org-filter-chip="" aria-pressed="true">{{ __('Semua') }}</button>
                    <button type="button" class="org-chip" data-org-filter-chip="asset_control_center" aria-pressed="false">{{ __('Pengendali Aset') }}</button>
                    <button type="button" class="org-chip" data-org-filter-chip="ticket_control_center" aria-pressed="false">{{ __('Pengendali Tiket') }}</button>
                    <button type="button" class="org-chip" data-org-filter-chip="is_finance" aria-pressed="false">{{ __('Keuangan') }}</button>
                    <button type="button" class="org-chip" data-org-filter-chip="is_procurement" aria-pressed="false">{{ __('Pengadaan') }}</button>
                    <button type="button" class="org-chip" data-org-filter-chip="kpi_perspective" aria-pressed="false">{{ __('Perspektif KPI') }}</button>
                </div>

                <div class="org-toolbar-controls d-flex align-items-center gap-1 ms-auto">
                    <button type="button" class="btn btn-sm py-1 px-2" data-org-expand-all>{{ __('Buka semua') }}</button>
                    <button type="button" class="btn btn-sm py-1 px-2" data-org-collapse-level>{{ __('Ringkas') }}</button>
                    <span class="org-updated-label text-secondary d-none d-xxl-inline ms-2" data-org-updated></span>
                </div>
            </div>
        </section>

        <div class="card" data-org-loading>
            <div class="card-body py-5 text-center" role="status">
                <div class="spinner-border text-primary mb-2" aria-hidden="true"></div>
                <p class="text-secondary mb-0">{{ __('Memuat struktur organisasi dan user aktif dari Master Data v2…') }}</p>
            </div>
        </div>

        <div class="card" data-org-error hidden>
            <div class="card-body">
                <div class="alert alert-danger mb-0 d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
                    <span data-org-error-message>{{ __('Gagal memuat struktur organisasi.') }}</span>
                    <x-button type="button" class="btn-sm" data-org-retry>{{ __('Coba lagi') }}</x-button>
                </div>
            </div>
        </div>

        <div class="org-hybrid-grid" data-org-workspace hidden>
            {{-- Left Pane: Compact Searchable Collapsible Outline --}}
            <section class="card org-pane org-pane-outline" aria-labelledby="org-outline-heading">
                <header class="org-pane-header">
                    <h2 class="org-pane-title" id="org-outline-heading">{{ __('Outline Hierarki') }}</h2>
                    <span class="org-pane-meta" data-org-outline-count role="status">—</span>
                </header>
                <div class="org-pane-body org-outline-scroll" data-org-outline-scroll>
                    <ul class="org-outline-tree" role="tree" aria-label="{{ __('Outline hierarki organisasi') }}" data-org-outline-root></ul>
                    <div class="p-3 text-center text-secondary small" data-org-outline-empty hidden>
                        {{ __('Tidak ada unit atau user yang cocok.') }}
                    </div>
                </div>
            </section>

            {{-- Center Pane: Local Focus Sub-Tree + Active Unit Users & Descendant Users --}}
            <section class="card org-pane org-pane-focus" aria-labelledby="org-focus-heading">
                <header class="org-pane-header flex-wrap gap-2">
                    <h2 class="visually-hidden" id="org-focus-heading">{{ __('Fokus Sub-Pohon & User Aktif') }}</h2>
                    <nav class="org-focus-breadcrumb" aria-label="{{ __('Jalur hierarki unit') }}" data-org-focus-breadcrumb></nav>
                    <span class="org-pane-meta ms-auto" data-org-focus-summary></span>
                </header>
                <div class="org-pane-body org-focus-scroll" data-org-focus-stage>
                    <p class="text-secondary small text-center py-5 mb-0">{{ __('Pilih unit pada outline kiri untuk melihat user aktif dan turunannya.') }}</p>
                </div>
            </section>

            {{-- Right Pane: Compact Metadata & Position Slots --}}
            <aside class="card org-pane org-pane-detail" aria-labelledby="org-detail-heading">
                <header class="org-pane-header">
                    <h2 class="org-pane-title" id="org-detail-heading">{{ __('Detail Unit & Pejabat') }}</h2>
                    <span class="badge" data-org-detail-status hidden></span>
                </header>

                <div class="org-pane-body" data-org-detail-empty>
                    <p class="text-secondary small p-3 mb-0">{{ __('Pilih salah satu unit untuk melihat metadata lengkap dan daftar jabatan aktif.') }}</p>
                </div>

                <div class="org-pane-body org-detail-scroll p-3" data-org-detail-content hidden>
                    <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                        <span class="badge bg-primary-lt text-primary org-mono" data-org-detail-code></span>
                        <span class="badge bg-secondary-lt text-secondary org-mono" data-org-detail-prefix hidden></span>
                    </div>
                    <h3 class="org-detail-name text-break mb-1" data-org-detail-name></h3>
                    <div class="org-detail-parent-line mb-3">
                        <span class="text-secondary">{{ __('Induk') }}:</span>
                        <span data-org-detail-parent></span>
                    </div>

                    <div class="org-meta-grid mb-3">
                        <div class="org-meta-tile">
                            <span class="org-meta-label">{{ __('Cost Center') }}</span>
                            <span class="org-meta-value org-mono" data-org-detail-cost-center>—</span>
                        </div>
                        <div class="org-meta-tile">
                            <span class="org-meta-label">{{ __('Profit Center') }}</span>
                            <span class="org-meta-value org-mono" data-org-detail-profit-center>—</span>
                        </div>
                        <div class="org-meta-tile">
                            <span class="org-meta-label">{{ __('Batas Pegawai') }}</span>
                            <span class="org-meta-value" data-org-detail-max-employee>—</span>
                        </div>
                        <div class="org-meta-tile">
                            <span class="org-meta-label">{{ __('Kedalaman') }}</span>
                            <span class="org-meta-value" data-org-detail-depth>—</span>
                        </div>
                        <div class="org-meta-tile org-meta-tile-wide">
                            <span class="org-meta-label">{{ __('Sub-unit') }}</span>
                            <span class="org-meta-value" data-org-detail-counts>—</span>
                        </div>
                        <div class="org-meta-tile org-meta-tile-wide">
                            <span class="org-meta-label">{{ __('User Aktif') }}</span>
                            <span class="org-meta-value" data-org-detail-user-counts>—</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="org-section-label mb-1">{{ __('Atribut Unit') }}</div>
                        <div class="d-flex flex-wrap gap-1" data-org-detail-flags></div>
                    </div>

                    <div class="pt-3 border-top">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <div class="org-section-label mb-0">{{ __('Jabatan & Pejabat Aktif') }}</div>
                            <span class="badge bg-secondary-lt text-secondary" data-org-positions-count hidden></span>
                        </div>

                        <div class="py-3 text-center text-secondary small" role="status" data-org-positions-loading hidden>
                            <span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                            {{ __('Memuat jabatan & pejabat aktif…') }}
                        </div>

                        <div class="alert alert-danger py-2 px-3 small mb-0" role="alert" data-org-positions-error hidden>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span data-org-positions-error-message></span>
                                <button type="button" class="btn btn-sm py-0 px-2" data-org-positions-retry>{{ __('Coba lagi') }}</button>
                            </div>
                        </div>

                        <p class="text-secondary small mb-0" data-org-positions-empty hidden>
                            {{ __('Belum ada jabatan aktif yang terdaftar pada unit ini.') }}
                        </p>

                        <div class="org-positions-list" data-org-positions-list hidden></div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
    <script defer src="{{ asset('organization-tree.js') }}?v={{ filemtime(public_path('organization-tree.js')) }}"></script>
@endpush
