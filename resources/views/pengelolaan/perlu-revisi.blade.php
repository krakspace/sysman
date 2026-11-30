@extends('layouts.app')

@section('title', 'Perlu Revisi')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pengelolaan SOP'],
        ['label' => 'Perlu Revisi'],
    ]])
@endsection

@section('content')
    @include('partials.sop.assets')

    <div id="sop-module-root" class="sop-module" data-page-mode="needs_revision"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
        <header class="sop-page-header mb-4">
            <h1>Perlu Revisi</h1>
            <p class="text-muted mb-0 mt-1">Baca catatan pemeriksa dan perbaiki SOP di sini.</p>
        </header>

        <section class="card sop-card shadow-sm" aria-labelledby="revisionTableTitle">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                <h2 id="revisionTableTitle" class="h6 fw-bold mb-0">Daftar SOP Perlu Revisi</h2>
                <div class="sop-draft-search">
                    <input id="revisionSearchInput" type="search" class="form-control form-control-sm"
                        placeholder="Cari judul, nomor, atau catatan" aria-label="Cari SOP perlu revisi">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 sop-table">
                    <thead>
                        <tr>
                            <th scope="col" class="ps-3">Dokumen SOP</th>
                            <th scope="col">Unit Penyusun</th>
                            <th scope="col">Catatan Pemeriksa</th>
                            <th scope="col">Waktu Dikembalikan</th>
                            <th scope="col" class="pe-3 text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="revisionListBody"></tbody>
                </table>
            </div>
        </section>

        <dialog id="revisionEditor" class="sop-dialog sop-dialog-editor" aria-labelledby="revisionEditorTitle">
            <div class="sop-dialog-head">
                <h2 id="revisionEditorTitle" class="h5 mb-0" tabindex="-1">Revisi SOP</h2>
                <button id="closeRevisionEditor" type="button" class="btn btn-sm btn-outline-secondary">Tutup</button>
            </div>
            <div class="p-3">
                <div class="alert alert-warning">
                    <h3 class="h6">Catatan pemeriksa</h3>
                    <p id="revisionEditorNote" class="mb-1 sop-note"></p>
                    <p id="revisionEditorReviewer" class="small mb-0"></p>
                </div>
                @include('partials.sop.editor-preview-cards', [
                    'editorTitle' => 'Formulir revisi SOP',
                    'submitLabel' => 'Ajukan revisi',
                ])
            </div>
        </dialog>
    </div>

    @include('partials.sop.dialogs')
@endsection
