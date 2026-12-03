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
        $canReviseDraft = \App\Http\Middleware\EnsurePageAccess::allows(request(), 'pengelolaan.perlu-revisi');
    @endphp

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
                            $canApproveEstablishment = $canEstablish && $version->workflow_status === 'WAITING_ESTABLISHMENT'
                                && $establishmentSteps->contains(fn ($step) => $step->establisher_id === request()->user()->id && $step->approved_at === null);
                            $current = $reviewSteps->first(fn ($step) => $step->initialed_at === null);
                            $canDecide = $canReview && $version->workflow_status === 'IN_REVIEW'
                                && $current?->reviewer_id === request()->user()->id;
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
                                                <span class="badge bg-secondary-lt">{{ match ($version->workflow_status) {
                                                    'WAITING_ESTABLISHMENT' => 'Menunggu penetapan',
                                                    'NEEDS_REVISION' => 'Menunggu revisi',
                                                    default => 'Menunggu review',
                                                } }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                                @if ($version->workflow_status === 'NEEDS_REVISION')
                                    <span class="badge bg-warning-lt">Perlu revisi oleh Drafter</span>
                                @elseif ($reviewSteps->isEmpty())
                                    <span class="text-secondary">Belum ada Reviewer yang ditetapkan</span>
                                @endif
                            </td>
                            <td>{{ $version->created_at }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    @if ($canDecide)
                                        <form method="post" action="{{ route('sop.review.update', $version->id) }}">
                                            @csrf
                                            <input type="hidden" name="event_id" value="{{ $events->get($version->id, 0) }}">
                                            <x-button variant="primary" type="submit" class="btn-sm" name="action" value="initial">Setujui</x-button>
                                        </form>
                                        <x-button class="btn-sm" aria-haspopup="dialog" data-review-modal="editReviewDialog"
                                            :data-review-form="route('sop.review.show', ['version' => $version->id, 'panel' => 'edit'])">Edit draf</x-button>
                                    @elseif ($canRevise)
                                        <x-button variant="primary" class="btn-sm" :href="route('sop.review.show', $version->id)">Revisi SOP</x-button>
                                    @endif
                                    @if ($canApproveEstablishment)
                                        <form method="post" action="{{ route('sop.submissions.establish', $version->id) }}">
                                            @csrf
                                            <input type="hidden" name="event_id" value="{{ $events->get($version->id, 0) }}">
                                            <x-button variant="primary" type="submit" class="btn-sm">Setujui penetapan</x-button>
                                        </form>
                                    @endif
                                    @if ($canDecide || $canApproveEstablishment)
                                        <x-button variant="danger" class="btn-sm" aria-haspopup="dialog" data-review-modal="rejectReviewDialog"
                                            :data-review-form="route('sop.review.show', ['version' => $version->id, 'panel' => 'return'])">Kembalikan untuk revisi</x-button>
                                    @endif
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
    </div>
    @foreach (['edit' => ['editReviewDialog', 'Edit draf SOP'], 'return' => ['rejectReviewDialog', 'Kembalikan SOP untuk revisi']] as $panel => [$modal, $title])
        <dialog id="{{ $modal }}" class="modal-content sop-dialog sop-dialog-lg" aria-labelledby="{{ $modal }}Title">
            <div class="modal-header justify-content-between">
                <h2 class="modal-title" id="{{ $modal }}Title">{{ $title }}</h2>
                <x-button class="sop-dialog-close">Tutup</x-button>
            </div>
            <div class="modal-body overflow-auto">
                <div class="alert alert-danger" data-review-error role="alert" hidden></div>
                <div data-review-body></div>
                <template>
                    @include('pengelolaan.review-'.$panel.'-form', ['inModal' => true])
                </template>
            </div>
        </dialog>
    @endforeach
    @include('partials.sop.dialogs')
@endsection
