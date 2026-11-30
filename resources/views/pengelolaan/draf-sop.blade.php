@extends('layouts.app')

@section('title', 'Draf SOP')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pengelolaan SOP'],
        ['label' => 'Draf SOP'],
    ]])
@endsection

@section('content')
    @include('partials.sop.assets')

    <div
        id="sop-module-root"
        class="sop-module"
        data-page-mode="draft"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}"
    >
        <div id="draftListView">
            <header class="sop-page-header d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <h1 id="draftListHeading" tabindex="-1">Draf SOP</h1>
                    <p class="text-muted mb-0 mt-1">Buat SOP baru atau lanjutkan draf yang tersimpan di browser ini.</p>
                </div>
                <button id="newDraftBtn" type="button" class="btn btn-primary d-inline-flex align-items-center gap-2">
                    <i data-icon="plus"></i>
                    Buat draf SOP
                </button>
            </header>

            <div id="draftSubmitted" class="alert alert-success" role="status" tabindex="-1" hidden>
                <span id="draftSubmittedMessage"></span>
                @if (\App\Http\Middleware\EnsurePageAccess::allows(request(), 'pengelolaan.dalam-pengajuan'))
                    <a class="alert-link ms-1" href="{{ route('pengelolaan.dalam-pengajuan') }}">Lihat pengajuan</a>
                @endif
            </div>

            <section class="card sop-card shadow-sm mb-3" aria-labelledby="draftTableTitle">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <h2 id="draftTableTitle" class="h6 fw-bold mb-0">Draf tersimpan</h2>
                    <div id="draftSearch" class="sop-draft-search" hidden>
                        <label for="draftSearchInput" class="visually-hidden">Cari draf SOP</label>
                        <input id="draftSearchInput" type="search" class="form-control form-control-sm" placeholder="Cari judul, nomor, atau unit">
                    </div>
                </div>
                <p id="draftEmpty" class="p-4 mb-0 text-muted" role="status" hidden></p>
                <ul id="draftList" class="sop-document-list list-unstyled mb-0"></ul>
            </section>
        </div>

        <div id="draftEditorView" hidden>
            <button id="backToDrafts" type="button" class="btn btn-link p-0 mb-3 d-inline-flex align-items-center gap-1">
                <i data-icon="left"></i>
                Daftar draf
            </button>

            <header class="sop-page-header mb-3">
                <h1 id="draftEditorHeading" tabindex="-1">Edit draf SOP</h1>
            </header>

            @include('partials.sop.editor-preview-cards', [
                'editorTitle' => 'Formulir SOP',
                'submitLabel' => 'Ajukan SOP',
            ])
        </div>
    </div>

    @include('partials.sop.dialogs')
@endsection
