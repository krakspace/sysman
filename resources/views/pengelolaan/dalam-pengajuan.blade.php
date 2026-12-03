@extends('layouts.app')

@use('App\Http\Middleware\EnsurePageAccess')
@use('App\Http\Middleware\EnsureSuperAdmin')

@section('title', 'Dalam Pengajuan')
@section('description', 'Pantau urutan pemeriksaan dan penetapan SOP.')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pengelolaan SOP'],
        ['label' => 'Dalam Pengajuan'],
    ]])
@endsection

@section('content')
    @include('partials.sop.assets')
    @include('pengelolaan.sop-errors')
    @if (session('review_status'))
        <div class="alert alert-success" role="status">{{ session('review_status') }}</div>
    @endif
    @php
        $organizationScope = array_key_exists(request()->user()->organization_id ?? '', config('organizations'))
            ? request()->user()->id : '';
        $canViewLocalSubmissions = $organizationScope !== '' || EnsureSuperAdmin::allows(request());
        $canReviseDraft = EnsurePageAccess::allows(request(), 'pengelolaan.perlu-revisi');
    @endphp
    <div id="sop-module-root" class="sop-module" data-page-mode="submissions"
        data-organization-scope="{{ $organizationScope }}"
        data-can-view-reviews="1"
        data-can-view-revisions="{{ (int) $canReviseDraft }}"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
    <section class="card" aria-labelledby="reviewTableTitle">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
            <h2 id="reviewTableTitle" class="card-title">Daftar SOP Dalam Pengajuan</h2>
            <form method="get" class="d-flex gap-2">
                <input id="reviewSearchInput" name="q" type="search" class="form-control" maxlength="180"
                    value="{{ $search }}" placeholder="Cari judul, nomor, atau organisasi" aria-label="Cari SOP dalam pengajuan">
                <x-button type="submit">Cari</x-button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover table-vcenter card-table">
                <thead>
                    <tr>
                        <th scope="col">Dokumen SOP</th>
                        <th scope="col">Organisasi</th>
                        <th scope="col">Tahap Pemeriksaan</th>
                        <th scope="col">Waktu Diajukan</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody id="reviewListBody">
                    @forelse ($versions as $version)
                        @php
                            $reviewSteps = $reviewers->get($version->id, collect());
                            $editors = $edits->get($version->id, collect())->pluck('actor_id');
                            $establishmentSteps = $establishers->get($version->id, collect());
                            $current = $reviewSteps->firstWhere('initialed_at', null);
                            $canRevise = $canReviseDraft && $version->workflow_status === 'NEEDS_REVISION'
                                && $version->created_by === request()->user()->id;
                        @endphp
                        <tr>
                            <td class="text-wrap">
                                <div>{{ $version->title }}</div>
                                <div class="text-secondary">{{ $version->number }}</div>
                            </td>
                            <td>{{ config('organizations')[$version->organization_id] ?? $version->organization_id }}</td>
                            <td class="text-wrap">
                                @include('pengelolaan.review-steps', ['status' => $version->workflow_status])
                            </td>
                            <td>{{ $version->created_at }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    <x-button variant="primary" class="btn-sm" aria-haspopup="dialog"
                                        :data-review-workspace="route('sop.submissions.workspace', $version->id)"
                                        :data-review-version="$version->id">{{ $canRevise ? 'Revisi SOP' : 'Buka SOP' }}</x-button>
                                    <x-button class="btn-sm" aria-haspopup="dialog" :data-submission-preview="route('sop.submissions.preview', $version->id)">Pratinjau PDF</x-button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Belum ada pengajuan yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($versions->hasPages()) <div class="card-footer">{{ $versions->links() }}</div> @endif
    </section>
    @if ($canViewLocalSubmissions)
        <section id="localSubmissions" class="card mt-3" aria-labelledby="localSubmissionsTitle" hidden>
            <div class="card-header">
                <h2 id="localSubmissionsTitle" class="card-title">Salinan SOP di browser ini</h2>
            </div>
            <ul id="localSubmissionList" class="list-group list-group-flush"></ul>
        </section>
    @endif
    </div>
    <dialog id="reviewWorkspaceDialog" class="modal-content sop-dialog sop-dialog-lg sop-review-workspace" aria-labelledby="reviewWorkspaceTitle">
        <div class="modal-header justify-content-between gap-3 flex-shrink-0">
            <h2 class="modal-title text-break" id="reviewWorkspaceTitle">Detail SOP</h2>
            <x-button class="sop-dialog-close flex-shrink-0" autofocus>Tutup</x-button>
        </div>
        <div class="alert alert-danger m-3" data-review-error role="alert" hidden></div>
        <div class="alert alert-success m-3" data-review-status role="status" hidden></div>
        <div class="d-flex flex-column overflow-hidden" data-review-body></div>
        <div class="toast-container sop-tracking-toast p-3" data-tracking-toast popover="manual" role="region" aria-label="Notifikasi SOP" hidden>
            <div class="toast show">
                <div class="d-flex align-items-center">
                    <div class="toast-body" data-tracking-toast-message role="alert" aria-atomic="true"></div>
                    <button type="button" class="btn-close me-3 flex-shrink-0" data-dismiss-tracking-toast aria-label="Tutup notifikasi"></button>
                </div>
            </div>
        </div>
    </dialog>
    @include('partials.sop.dialogs')
@endsection
