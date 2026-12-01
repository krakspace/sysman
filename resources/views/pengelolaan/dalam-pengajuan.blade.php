@extends('layouts.app')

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
    <div id="sop-module-root" class="sop-module" data-page-mode="submissions"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
    @php
        $canReview = \App\Http\Middleware\EnsurePageAccess::allows(request(), \App\Http\Middleware\EnsurePageAccess::SOP_REVIEW);
        $canEstablish = \App\Http\Middleware\EnsurePageAccess::allows(request(), \App\Http\Middleware\EnsurePageAccess::SOP_ESTABLISH);
    @endphp

    <section class="card" aria-labelledby="reviewTableTitle">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
            <h2 id="reviewTableTitle" class="card-title">Daftar SOP Dalam Pengajuan</h2>
            <form method="get" class="d-flex gap-2">
                <input id="reviewSearchInput" name="q" type="search" class="form-control" maxlength="180"
                    value="{{ $search }}" placeholder="Cari judul, nomor, atau organisasi" aria-label="Cari SOP dalam pengajuan">
                <button class="btn">Cari</button>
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
                            $canApproveEstablishment = $canEstablish && $version->workflow_status === 'WAITING_ESTABLISHMENT'
                                && $establishmentSteps->contains(fn ($step) => $step->establisher_id === request()->user()->id && $step->approved_at === null);
                            $actions = $lifecycle->get($version->id, collect());
                            $canManage = $canEstablish && $version->workflow_status === 'ESTABLISHED'
                                && in_array($version->document_status, ['PENDING', 'ACTIVE'], true)
                                && $establishmentSteps->contains(fn ($step) => $step->establisher_id === request()->user()->id && $step->approved_at !== null);
                            $current = $reviewSteps->first(fn ($step) => $step->initialed_at === null);
                            $canDecide = $canReview && $version->workflow_status === 'IN_REVIEW'
                                && $current?->reviewer_id === request()->user()->id;
                            $canRevise = $version->workflow_status === 'NEEDS_REVISION'
                                && $returns->get($version->id) === request()->user()->id
                                && ($version->created_by === request()->user()->id
                                    ? \App\Http\Middleware\EnsurePageAccess::allows(request(), 'pengelolaan.perlu-revisi')
                                    : $canReview);
                        @endphp
                        <tr>
                            <td class="text-wrap">
                                <div>{{ $version->title }}</div>
                                <div class="text-secondary">{{ $version->number }}</div>
                            </td>
                            <td>{{ config('organizations')[$version->organization_id] ?? $version->organization_id }}</td>
                            <td class="text-wrap">
                                <ol class="list-unstyled mb-0">
                                    @foreach ($reviewSteps as $step)
                                        <li>
                                            Reviewer {{ $step->position }} · {{ $step->name }}
                                            @if ($step->initialed_at)
                                                <span class="badge bg-success-lt">{{ $editors->containsStrict($step->reviewer_id) ? 'Diedit dan disetujui' : 'Disetujui' }}</span>
                                            @elseif ($version->workflow_status === 'IN_REVIEW' && $current?->position === $step->position)
                                                <span class="badge bg-blue-lt">Sedang memeriksa</span>
                                            @else
                                                <span class="badge bg-secondary-lt">Menunggu</span>
                                            @endif
                                            @if (! $step->initialed_at && $editors->containsStrict($step->reviewer_id))
                                                <span class="badge bg-yellow-lt">Diedit</span>
                                            @endif
                                        </li>
                                    @endforeach
                                    @foreach ($establishmentSteps as $step)
                                        <li>
                                            Establisher {{ $step->position }} · {{ $step->name }}
                                            @if ($step->approved_at !== null)
                                                <span class="badge bg-success-lt">Sudah menyetujui</span>
                                            @else
                                                <span class="badge bg-secondary-lt">{{ $version->workflow_status === 'WAITING_ESTABLISHMENT' ? 'Menunggu penetapan' : 'Menunggu review' }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                                @if ($version->workflow_status === 'NEEDS_REVISION')
                                    <span class="badge bg-warning-lt">Perlu revisi</span>
                                @elseif ($version->workflow_status === 'ESTABLISHED')
                                    <span class="badge bg-blue-lt">{{ ['PENDING' => 'Menunggu publikasi', 'ACTIVE' => 'Berlaku', 'REVOKED' => 'Dinonaktifkan'][$version->document_status] ?? $version->document_status }}</span>
                                @elseif ($reviewSteps->isEmpty())
                                    <span class="text-secondary">Belum ada Reviewer yang ditetapkan</span>
                                @endif
                                @foreach ($actions as $action)
                                    <p class="small mb-0 mt-1"><strong>{{ $action->action === 'request_revision' ? 'Revisi diminta' : 'Dinonaktifkan' }}</strong> {{ $action->note }}</p>
                                @endforeach
                            </td>
                            <td>{{ $version->created_at }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    @if ($canDecide)
                                        <form method="post" action="{{ route('sop.review.update', $version->id) }}">
                                            @csrf
                                            <input type="hidden" name="event_id" value="{{ $events->get($version->id, 0) }}">
                                            <button class="btn btn-sm btn-primary" name="action" value="initial">Setujui</button>
                                        </form>
                                        <button type="button" class="btn btn-sm" aria-haspopup="dialog" data-review-modal="editReviewDialog"
                                            data-review-form="{{ route('sop.review.show', ['version' => $version->id, 'panel' => 'edit']) }}">Edit draf</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger" aria-haspopup="dialog" data-review-modal="rejectReviewDialog"
                                            data-review-form="{{ route('sop.review.show', ['version' => $version->id, 'panel' => 'return']) }}">Tolak</button>
                                    @elseif ($canRevise)
                                        <a class="btn btn-sm btn-primary" href="{{ route('sop.review.show', $version->id) }}">Revisi SOP</a>
                                    @endif
                                    @if ($canManage)
                                        <details>
                                            <summary class="btn btn-sm">Tindak lanjut SOP</summary>
                                            <form method="post" class="mt-2" action="{{ route('sop.submissions.lifecycle', $version->id) }}">
                                                @csrf
                                                <label class="form-label">Alasan
                                                    <textarea class="form-control" name="note" required maxlength="4000" rows="3"></textarea>
                                                </label>
                                                <div class="d-flex gap-2">
                                                    @unless ($actions->contains('action', 'request_revision'))
                                                        <button class="btn btn-sm" name="action" value="request_revision">Minta revisi</button>
                                                    @endunless
                                                    <button class="btn btn-sm btn-outline-danger" name="action" value="deactivate">Nonaktifkan</button>
                                                </div>
                                            </form>
                                        </details>
                                    @endif
                                    @if ($canApproveEstablishment)
                                        <form method="post" action="{{ route('sop.submissions.establish', $version->id) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-primary">Setujui penetapan</button>
                                        </form>
                                    @endif
                                    <button type="button" class="btn btn-sm" aria-haspopup="dialog" data-submission-preview="{{ route('sop.submissions.preview', $version->id) }}">Pratinjau PDF</button>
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
    </div>
    @foreach (['editReviewDialog' => 'Edit draf SOP', 'rejectReviewDialog' => 'Tolak SOP'] as $modal => $title)
        <dialog id="{{ $modal }}" class="modal-content sop-dialog sop-dialog-lg" aria-labelledby="{{ $modal }}Title">
            <div class="modal-header justify-content-between">
                <h2 class="modal-title" id="{{ $modal }}Title">{{ $title }}</h2>
                <button type="button" class="btn sop-dialog-close">Tutup</button>
            </div>
            <div class="modal-body overflow-auto">
                <div class="alert alert-danger" data-review-error role="alert" hidden></div>
                <div data-review-body></div>
            </div>
        </dialog>
    @endforeach
    @include('partials.sop.dialogs')
@endsection
