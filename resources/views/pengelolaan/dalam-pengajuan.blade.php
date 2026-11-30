@extends('layouts.app')

@section('title', 'Dalam Pengajuan')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pengelolaan SOP'],
        ['label' => 'Dalam Pengajuan'],
    ]])
@endsection

@section('content')
    @include('partials.sop.assets')

    <div
        id="sop-module-root"
        class="sop-module"
        data-page-mode="in_review"
        data-review-user="{{ request()->user('web')->getKey() }}"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}"
    >
        <header class="sop-page-header mb-4">
            <h1>Dalam Pengajuan</h1>
            <p class="text-muted mb-0 mt-1">Pantau keputusan setiap pemeriksa dan lihat versi SOP yang diajukan.</p>
        </header>

        <section class="card sop-card shadow-sm" aria-labelledby="reviewTableTitle">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                <h2 id="reviewTableTitle" class="h6 fw-bold mb-0">Daftar SOP Dalam Pengajuan</h2>
                <div class="sop-draft-search">
                    <input id="reviewSearchInput" type="search" class="form-control form-control-sm"
                        placeholder="Cari judul, nomor, atau unit" aria-label="Cari SOP dalam pengajuan">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 sop-table">
                    <thead>
                        <tr>
                            <th scope="col" class="ps-3">Dokumen SOP</th>
                            <th scope="col">Unit Penyusun</th>
                            <th scope="col">Tahap Pemeriksaan</th>
                            <th scope="col">Waktu Diajukan</th>
                            <th scope="col" class="pe-3 text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="reviewListBody"></tbody>
                </table>
            </div>
        </section>
        @include('partials.sop.review-status-icons')
    </div>

    @include('partials.sop.dialogs', [
        'includeReviewModal' => \App\Http\Middleware\EnsurePageAccess::allows(request(), \App\Http\Middleware\EnsurePageAccess::SOP_REVIEW),
    ])
@endsection
