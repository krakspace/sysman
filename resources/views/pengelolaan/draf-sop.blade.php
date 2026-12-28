@extends('layouts.app')

@section('title', __('Draf SOP'))
@section('page-heading')
    <div id="draftListTitle">
        <h1 class="page-title" id="draftListHeading" tabindex="-1">{{ __('Draf SOP') }}</h1>
        <p class="text-secondary mb-0 mt-1">
            @if ($usesSimsop)
                {{ __('Buat, lanjutkan, atau ajukan draf SOP untuk diperiksa.') }}
            @else
                {{ __('Buat SOP baru, lanjutkan draf, atau perbaiki SOP yang perlu direvisi.') }}
            @endif
        </p>
    </div>
    <h1 class="page-title" id="draftEditorHeading" tabindex="-1" hidden>{{ __('Edit draf SOP') }}</h1>
@endsection

@section('page-actions')
    <x-button id="newDraftBtn" variant="primary" icon="plus">
        {{ __('Buat draf SOP') }}
    </x-button>
@endsection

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
        @if ($usesSimsop) data-local-draft-save data-account-drafts-url="{{ route('account-drafts.index') }}" data-csrf="{{ csrf_token() }}" @endif
        data-related-unit-options="{{ json_encode($relatedUnitOptions, JSON_THROW_ON_ERROR) }}"
        data-default-related-unit="{{ $defaultRelatedUnit ?? '' }}"
        data-auto-approval-url="{{ $autoApprovalUrl ?? '' }}"
        data-organization-options="{{ json_encode($organizations) }}"
        data-organization-scope="{{ array_key_exists(request()->user()->organization_id ?? '', $organizationNames) ? request()->user()->id : '' }}"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}"
        data-can-submit="{{ (int) ($approvalSettings['can_submit'] ?? true) }}"
        data-default-reviewers="{{ json_encode(array_keys($approvalSettings['reviewers'] ?? []), JSON_THROW_ON_ERROR) }}"
        data-default-establishers="{{ json_encode(array_keys($approvalSettings['establishers'] ?? []), JSON_THROW_ON_ERROR) }}"
    >
        @if ($approvalSettings)
            <p class="text-secondary">{{ __('Drafter organisasi :name', ['name' => $approvalSettings['drafter']]) }}</p>
        @endif
        <div id="draftListView">
            <div id="draftSubmitted" class="alert alert-success" role="status" tabindex="-1" hidden>
                <span id="draftSubmittedMessage"></span>
                @if (\App\Http\Middleware\EnsurePageAccess::allows(request(), 'pengelolaan.dalam-pengajuan'))
                    <a class="alert-link ms-1" href="{{ route('pengelolaan.dalam-pengajuan') }}">{{ __('Lihat pengajuan') }}</a>
                @endif
            </div>

            @if ($revisions->isNotEmpty() || $revisions->hasPages())
                <section class="card mb-3" aria-labelledby="revisionsTitle">
                    <div class="card-header"><h2 class="card-title" id="revisionsTitle">{{ __('SOP perlu revisi') }}</h2></div>
                    <ul class="list-group list-group-flush">
                        @foreach ($revisions as $revision)
                            @php($isRevisionDraft = $usesSimsop && $revision->workflow_status === 'DRAFT')
                            <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-3">
                                <div class="text-break">
                                    <strong>{{ $revision->title }}</strong>
                                    <x-status-badge tone="warning">{{ $isRevisionDraft ? __('Draf revisi') : __('Perlu revisi') }}</x-status-badge>
                                    <div class="text-secondary">@if (filled($revision->number)){{ $revision->number }} · @endif{{ __('Revisi :revision', ['revision' => $usesSimsop ? ($revision->revision_number ?? '—') : $revision->revision + 1]) }}</div>
                                    @if (! $isRevisionDraft || filled($revision->return_note ?? $revision->request_note ?? null))
                                        <div class="mt-2"><strong>{{ __('Catatan revisi') }}</strong></div>
                                        <p class="sop-note mb-0">{{ $revision->return_note ?? $revision->request_note ?? 'Catatan tidak tersedia.' }}</p>
                                    @endif
                                </div>
                                @if ($usesSimsop && $revision->drafter_id === auth()->id())
                                    <x-button :href="route('pengelolaan.dalam-pengajuan', ['q' => $revision->number, 'workspace' => $revision->id])">{{ __('Buka revisi') }}</x-button>
                                @elseif (! $usesSimsop)
                                    @if ($revision->draft_id)
                                        <x-button :href="route('sop.revisions.edit', $revision->draft_id)">{{ __('Lanjutkan revisi') }}</x-button>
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

            <x-card class="mb-3" :title="$usesSimsop ? __('Draf tersimpan') : __('Draf tersimpan di browser ini')" heading-id="draftTableTitle">
                <x-slot:actions>
                    <div id="draftSearch" class="sop-draft-search" hidden>
                        <label for="draftSearchInput" class="visually-hidden">{{ __('Cari draf SOP') }}</label>
                        <input id="draftSearchInput" type="search" class="form-control form-control-sm" placeholder="{{ __('Cari judul, nomor, atau unit') }}">
                    </div>
                </x-slot:actions>
                <p id="draftEmpty" class="empty text-secondary py-4 mb-0" role="status" hidden></p>
                @if ($usesSimsop)
                    <div id="accountDraftStatus" class="text-secondary p-3" role="status" hidden></div>
                    <button id="retryAccountDrafts" type="button" class="btn btn-outline-secondary m-3" hidden>{{ __('Coba lagi') }}</button>
                @endif
                <ul id="draftList" class="list-group list-group-flush mb-0"></ul>
            </x-card>
        </div>

        <div id="draftEditorView" hidden>
            <button id="backToDrafts" type="button" class="btn btn-link p-0 mb-3 d-inline-flex align-items-center gap-1">
                <i data-icon="left"></i>
                {{ __('Daftar draf') }}
            </button>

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
