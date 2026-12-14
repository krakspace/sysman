@extends('layouts.app')

@section('title', __('Draf SOP'))
@section('page-heading', '')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pengelolaan SOP'],
        ['label' => 'Draf SOP'],
    ]])
@endsection

@section('content')
    @include('partials.sop.submission-dialog')
    @include('partials.sop.assets')

    <div
        id="sop-module-root"
        class="sop-module"
        data-page-mode="draft"
        @if ($usesSimsop) data-local-draft-save @endif
        data-related-unit-options="{{ json_encode($relatedUnitOptions, JSON_THROW_ON_ERROR) }}"
        data-organization-options="{{ json_encode($organizations) }}"
        data-organization-scope="{{ array_key_exists(request()->user()->organization_id ?? '', $organizationNames) ? request()->user()->id : '' }}"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}"
        data-can-submit="{{ (int) ($approvalSettings['can_submit'] ?? true) }}"
        data-default-reviewers="{{ json_encode(array_keys($approvalSettings['reviewers'] ?? []), JSON_THROW_ON_ERROR) }}"
        data-default-establishers="{{ json_encode(array_keys($approvalSettings['establishers'] ?? []), JSON_THROW_ON_ERROR) }}"
    >
        @if ($approvalSettings)
            <p class="text-secondary">Drafter organisasi {{ $approvalSettings['drafter'] }}</p>
        @endif
        <div id="draftListView">
            <header class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                <div>
                    <h1 class="page-title" id="draftListHeading" tabindex="-1">{{ __('Draf SOP') }}</h1>
                    <p class="text-secondary mb-0 mt-1">
                        @if ($usesSimsop)
                            {{ __('Buat, lanjutkan, atau ajukan draf SOP untuk diperiksa.') }}
                        @else
                            {{ __('Buat SOP baru, lanjutkan draf, atau perbaiki SOP yang perlu direvisi.') }}
                        @endif
                    </p>
                </div>
                <x-button id="newDraftBtn" variant="primary" icon="plus">
                    {{ __('Buat draf SOP') }}
                </x-button>
            </header>

            <div id="draftSubmitted" class="alert alert-success" role="status" tabindex="-1" hidden>
                <span id="draftSubmittedMessage"></span>
                @if (\App\Http\Middleware\EnsurePageAccess::allows(request(), 'pengelolaan.dalam-pengajuan'))
                    <a class="alert-link ms-1" href="{{ route('pengelolaan.dalam-pengajuan') }}">Lihat pengajuan</a>
                @endif
            </div>

            @if ($revisions->isNotEmpty() || $revisions->hasPages())
                <section class="card mb-3" aria-labelledby="revisionsTitle">
                    <div class="card-header"><h2 class="card-title" id="revisionsTitle">SOP perlu revisi</h2></div>
                    <ul class="list-group list-group-flush">
                        @foreach ($revisions as $revision)
                            @php($isRevisionDraft = $usesSimsop && $revision->workflow_status === 'DRAFT')
                            <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-3">
                                <div class="text-break">
                                    <strong>{{ $revision->title }}</strong>
                                    <span class="badge bg-warning-lt">{{ $isRevisionDraft ? 'Draf revisi' : 'Perlu revisi' }}</span>
                                    <div class="text-secondary">{{ $revision->number }} · Revisi {{ $usesSimsop ? ($revision->revision_number ?? '—') : $revision->revision + 1 }}</div>
                                    @unless ($isRevisionDraft)
                                        <div class="mt-2"><strong>Catatan revisi</strong></div>
                                        <p class="sop-note mb-0">{{ $revision->return_note ?? $revision->request_note ?? 'Catatan tidak tersedia.' }}</p>
                                    @endunless
                                </div>
                                @if ($usesSimsop && $revision->drafter_id === auth()->id())
                                    <x-button :href="route('pengelolaan.dalam-pengajuan', ['q' => $revision->number, 'workspace' => $revision->id])">Buka revisi</x-button>
                                @elseif (! $usesSimsop)
                                    @if ($revision->draft_id)
                                        <x-button :href="route('sop.revisions.edit', $revision->draft_id)">Lanjutkan revisi</x-button>
                                    @else
                                        @include('partials.sop.open-revision', ['versionId' => $revision->id])
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($revisions->hasPages())
                        <div class="card-footer">{{ $revisions->links() }}</div>
                    @endif
                </section>
            @endif

            <section class="card mb-3" aria-labelledby="draftTableTitle">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <h2 id="draftTableTitle" class="card-title">{{ __('Draf tersimpan di browser ini') }}</h2>
                    <div id="draftSearch" class="sop-draft-search" hidden>
                        <label for="draftSearchInput" class="visually-hidden">{{ __('Cari draf SOP') }}</label>
                        <input id="draftSearchInput" type="search" class="form-control form-control-sm" placeholder="{{ __('Cari judul, nomor, atau unit') }}">
                    </div>
                </div>
                <p id="draftEmpty" class="empty text-secondary mb-0" role="status" hidden></p>
                <ul id="draftList" class="list-group list-group-flush mb-0"></ul>
            </section>
        </div>

        <div id="draftEditorView" hidden>
            <button id="backToDrafts" type="button" class="btn btn-link p-0 mb-3 d-inline-flex align-items-center gap-1">
                <i data-icon="left"></i>
                Daftar draf
            </button>

            <header class="mb-3">
                <h1 class="page-title" id="draftEditorHeading" tabindex="-1">Edit draf SOP</h1>
            </header>

            @if (($unitAccess['can_edit_private'] ?? false) === true || ($unitAccess['can_invite'] ?? false) === true)
                <template id="draftUnitSettings">
                    <div class="col-12">
                        @include('partials.sop.visibility', ['visibility' => 'Public'])
                        @include('partials.sop.unit-fields', ['unitAccess' => $unitAccess, 'prefix' => 'draft', 'visibility' => 'Public'])
                    </div>
                </template>
            @endif

            @include('partials.sop.editor-preview-cards', [
                'editorTitle' => 'Formulir SOP',
                'submitLabel' => 'Ajukan SOP',
            ])
        </div>
    </div>

    @include('partials.sop.dialogs')
@endsection
