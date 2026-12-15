@extends('layouts.app')

@section('title', __('Dalam Pengajuan'))
@section('description', __('Pantau urutan pemeriksaan dan penetapan SOP.'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pengelolaan SOP'],
        ['label' => 'Dalam Pengajuan'],
    ]])
@endsection

@section('content')
    @include('partials.sop.assets')
    @include('partials.sop.errors')
    <div id="reviewStatus" class="alert alert-success" role="status" @unless (session('review_status')) hidden @endunless>{{ session('review_status') ? __(session('review_status')) : '' }}</div>
    <div id="sop-module-root" class="sop-module" data-page-mode="submissions"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
    @php
        $canReview = \App\Http\Middleware\EnsurePageAccess::allows(request(), \App\Http\Middleware\EnsurePageAccess::SOP_REVIEW);
        $canEstablish = \App\Http\Middleware\EnsurePageAccess::allows(request(), \App\Http\Middleware\EnsurePageAccess::SOP_ESTABLISH);
        $canReviseDraft = \App\Http\Middleware\EnsurePageAccess::allows(request(), 'pengelolaan.perlu-revisi');
    @endphp

    <section class="card" aria-labelledby="reviewTableTitle">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
            <h2 id="reviewTableTitle" class="card-title">{{ __('Daftar SOP Dalam Pengajuan') }}</h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <form method="get" class="d-flex gap-2">
                    <input id="reviewSearchInput" name="q" type="search" class="form-control" maxlength="180"
                        value="{{ $search }}" placeholder="{{ __('Cari judul, nomor, atau organisasi') }}" aria-label="{{ __('Cari SOP dalam pengajuan') }}">
                    <x-button type="submit">{{ __('Cari') }}</x-button>
                </form>
            </div>
        </div>

        <div class="table-responsive sop-submissions-table" tabindex="0" role="region" aria-labelledby="reviewTableTitle">
            <table class="table table-hover table-vcenter card-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Aksi') }}</th>
                        <th scope="col">{{ __('Dokumen SOP') }}</th>
                        <th scope="col">{{ __('Organisasi') }}</th>
                        <th scope="col">{{ __('Tahap Pemeriksaan') }}</th>
                        <th scope="col">{{ __('Waktu Diajukan') }}</th>
                    </tr>
                </thead>
                <tbody id="reviewListBody">
                    @forelse ($versions as $version)
                        @php
                            $reviewSteps = $reviewers->get($version->id, collect());
                            $editors = $edits->get($version->id, collect())->pluck('actor_id');
                            $establishmentSteps = $establishers->get($version->id, collect());
                            $currentEstablisher = $establishmentSteps->first(fn ($step) => $step->approved_at === null);
                            $canReturnEstablishment = $canEstablish && $version->workflow_status === 'WAITING_ESTABLISHMENT'
                                && $currentEstablisher?->establisher_id === request()->user()->id;
                            $current = $reviewSteps->first(fn ($step) => $step->initialed_at === null);
                            $canDecide = $canReview && $version->workflow_status === 'IN_REVIEW'
                                && $current?->reviewer_id === request()->user()->id;
                            $ownsVersion = $owned->has($version->id);
                            $canRevise = $canReviseDraft && $version->workflow_status === 'NEEDS_REVISION' && $ownsVersion;
                        @endphp
                        <tr>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    @if ($canDecide)
                                        <x-action-button class="btn-sm" icon="pencil" label="Edit draf" aria-haspopup="dialog" data-review-modal="editReviewDialog"
                                            :data-review-form="route('sop.review.show', ['version' => $version->id, 'panel' => 'edit'])" />
                                    @elseif ($canRevise)
                                        @include('partials.sop.open-revision', ['versionId' => $version->id, 'iconOnly' => true])
                                    @elseif ($ownsVersion && $version->workflow_status === 'DRAFT')
                                        <x-action-button class="btn-sm" icon="file-pencil" label="Buka draf revisi" :href="route('sop.review.show', $version->id)" />
                                    @endif
                                    @if ($canDecide || $canReturnEstablishment)
                                        <x-action-button class="btn-sm" icon="shield-check" label="Approval" aria-expanded="false" aria-controls="reviewExpansion"
                                            :data-review-workspace="route('sop.submissions.workspace', $version->id)"
                                            :data-review-version="$version->id" />
                                        <x-action-button variant="danger" class="btn-sm" icon="arrow-back-up" label="Kembalikan untuk revisi"
                                            aria-haspopup="dialog" data-review-modal="rejectReviewDialog"
                                            :data-review-form="route('sop.review.show', ['version' => $version->id, 'panel' => 'return'])" />
                                    @endif
                                    <x-action-button class="btn-sm" icon="file-description" label="Detail SOP" aria-expanded="false" aria-controls="reviewExpansion"
                                        :data-review-workspace="route('sop.submissions.workspace', ['version' => $version->id, 'panel' => 'progress'])"
                                        :data-review-version="$version->id" />
                                </div>
                            </td>
                            <td class="text-wrap">
                                <div>{{ $version->title ?? __('SOP tanpa judul') }}</div>
                                <div class="text-secondary">{{ $version->number }}</div>
                            </td>
                            <td>{{ ($version->organization_name ?? null) ?: ($organizationNames[$version->organization_code ?? $version->organization_id] ?? $version->organization_code ?? $version->organization_id) }}</td>
                            <td class="text-wrap">
                                @include('partials.sop.review.steps', ['status' => $version->workflow_status])
                            </td>
                            <td>{{ $version->created_at }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">{{ __('Belum ada pengajuan yang cocok.') }}</td></tr>
                    @endforelse
                    <tr id="reviewExpansion" hidden>
                        <td colspan="5" class="p-0">
                            <section class="sop-submission-expansion p-3" aria-labelledby="reviewExpansionTitle">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                                    <h3 id="reviewExpansionTitle" class="mb-0" tabindex="-1">{{ __('Pratinjau') }}</h3>
                                    <x-button class="btn-sm" icon="x" data-review-expansion-close>{{ __('Tutup') }}</x-button>
                                </div>
                                <div data-review-expansion-body></div>
                            </section>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        @if ($versions->hasPages()) <div class="card-footer">{{ $versions->links() }}</div> @endif
    </section>
    </div>
    @foreach (['edit' => ['editReviewDialog', 'Edit draf SOP'], 'return' => ['rejectReviewDialog', 'Kembalikan SOP untuk revisi']] as $panel => [$modal, $title])
        <dialog id="{{ $modal }}" class="modal-content sop-dialog sop-dialog-lg" aria-labelledby="{{ $modal }}Title">
            <div class="modal-header justify-content-between">
                <h2 class="modal-title" id="{{ $modal }}Title">{{ __($title) }}</h2>
                <x-button class="sop-dialog-close" icon="x">{{ __('Tutup') }}</x-button>
            </div>
            <div class="modal-body overflow-auto">
                <div class="alert alert-danger" data-review-error role="alert" hidden></div>
                <div data-review-body></div>
                <template>
                    @include('partials.sop.review.'.$panel.'-form', ['inModal' => true])
                </template>
            </div>
        </dialog>
    @endforeach
    @include('partials.sop.dialogs', ['includePreviewApproval' => true])
@endsection
