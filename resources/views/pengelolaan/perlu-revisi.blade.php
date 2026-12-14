@extends('layouts.app')

@section('title', 'Perlu Revisi')
@section('description', 'Baca catatan pemeriksa dan perbaiki SOP di sini.')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pengelolaan SOP'],
        ['label' => 'Perlu Revisi'],
    ]])
@endsection

@section('content')
    @if (\App\Http\Middleware\EnsurePageAccess::allows(request(), 'pengelolaan.perlu-revisi'))
        <x-button class="mb-3" :href="route('sop.review.index')">Buka review berjenjang</x-button>
    @endif
    @include('partials.sop.assets')

    <div id="sop-module-root" class="sop-module" data-page-mode="needs_revision"
        data-related-unit-options="{{ json_encode($organizationNames, JSON_THROW_ON_ERROR) }}"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
        <section class="card" aria-labelledby="revisionTableTitle">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                <h2 id="revisionTableTitle" class="card-title">Daftar SOP Perlu Revisi</h2>
                <div class="sop-draft-search">
                    <input id="revisionSearchInput" type="search" class="form-control form-control-sm"
                        placeholder="Cari judul, nomor, atau catatan" aria-label="Cari SOP perlu revisi">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover table-vcenter card-table">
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

        <dialog id="revisionEditor" class="modal-content sop-dialog sop-dialog-editor" aria-labelledby="revisionEditorTitle">
            <div class="modal-header flex-wrap justify-content-between gap-2">
                <h2 id="revisionEditorTitle" class="modal-title" tabindex="-1">Revisi SOP</h2>
                <x-button id="closeRevisionEditor" class="btn-sm" icon="x">{{ __('Tutup') }}</x-button>
            </div>
            <div class="modal-body">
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
