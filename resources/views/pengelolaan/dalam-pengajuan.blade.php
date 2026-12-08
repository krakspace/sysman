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

        <div class="table-responsive" tabindex="0" role="region" aria-labelledby="reviewTableTitle">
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
                            $simsopTurn = $simsopTurns[$version->id] ?? null;
                        @endphp
                        @unless (isset($simsopReviewers))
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
                        @endunless
                        <tr>
                            <td class="text-wrap">
                                <div>{{ $version->title ?? 'SOP tanpa judul' }}</div>
                                <div class="text-secondary">{{ $version->number ?: (isset($simsopReviewers) ? 'Nomor dibuat saat penetapan' : '') }}</div>
                            </td>
                            <td>{{ ($version->organization_name ?? null) ?: (config('organizations')[$version->organization_code ?? $version->organization_id] ?? $version->organization_code ?? $version->organization_id) }}</td>
                            <td class="text-wrap">
                                @isset($simsopReviewers)
                                    <div>{{ match ($version->workflow_status) {
                                        'DRAFT' => 'Draf revisi',
                                        'IN_REVIEW' => $simsopReviewers->has($version->id) ? 'Dalam pemeriksaan' : 'Menunggu penugasan Reviewer',
                                        'NEEDS_REVISION' => 'Perlu revisi oleh Drafter',
                                        'WAITING_ESTABLISHMENT' => 'Menunggu penetapan',
                                        default => $version->workflow_status,
                                    } }}</div>
                                    @if ($simsopReviewers->has($version->id))
                                        <small class="text-secondary">Reviewer {{ $simsopReviewers->get($version->id)->pluck('employee_name')->implode(', ') }}</small>
                                    @endif
                                @else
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
                                @endisset
                            </td>
                            @php($submittedAt = $version->revision_submitted_at ?? $version->created_at)
                            <td>{{ isset($simsopReviewers)
                                ? ($version->workflow_status !== 'DRAFT' && $submittedAt ? \Illuminate\Support\Carbon::parse($submittedAt)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : '—')
                                : $submittedAt }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    @unless (isset($simsopReviewers))
                                    <x-button class="btn-sm" aria-haspopup="dialog" :data-review-workspace="route('sop.submissions.workspace', $version->id)"
                                        :data-review-version="$version->id">Detail SOP</x-button>
                                    @if ($canDecide)
                                        <x-button class="btn-sm" aria-haspopup="dialog" data-review-modal="editReviewDialog"
                                            :data-review-form="route('sop.review.show', ['version' => $version->id, 'panel' => 'edit'])">Edit draf</x-button>
                                    @elseif ($canRevise)
                                        @include('partials.sop.open-revision', ['versionId' => $version->id])
                                    @elseif ($ownsVersion && $version->workflow_status === 'DRAFT')
                                        <x-button class="btn-sm" :href="route('sop.review.show', $version->id)">Buka draf revisi</x-button>
                                    @endif
                                    @if ($canDecide || $canReturnEstablishment)
                                        <x-button variant="danger" class="btn-sm" aria-haspopup="dialog" data-review-modal="rejectReviewDialog"
                                            :data-review-form="route('sop.review.show', ['version' => $version->id, 'panel' => 'return'])">Kembalikan untuk revisi</x-button>
                                    @endif
                                    @else
                                        <x-button class="btn-sm" :variant="$simsopTurn ? 'primary' : 'default'" aria-haspopup="dialog"
                                            :data-review-workspace="route('sop.submissions.workspace', $version->id)"
                                            :data-review-version="$version->id">{{ match ($simsopTurn['stage'] ?? null) {
                                                'reviewer' => 'Review SOP',
                                                'establisher' => 'Tetapkan SOP',
                                                default => 'Detail SOP',
                                            } }}</x-button>
                                    @endunless
                                    <x-button class="btn-sm" aria-haspopup="dialog"
                                        :data-submission-preview="route('sop.submissions.preview', $version->id)">Pratinjau PDF</x-button>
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
    @unless (isset($simsopReviewers))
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
    @endunless
    <dialog id="reviewWorkspaceDialog" class="modal-content sop-dialog sop-dialog-lg" aria-labelledby="reviewWorkspaceTitle">
        <div class="modal-header justify-content-between">
            <h2 id="reviewWorkspaceTitle" class="modal-title">Detail SOP</h2>
            <x-button class="sop-dialog-close" autofocus>Tutup</x-button>
        </div>
        <div class="d-flex flex-column overflow-auto" data-review-workspace-body></div>
    </dialog>
    @include('partials.sop.dialogs', ['includePreviewApproval' => true, 'barcodeFromSso' => isset($simsopTurns)])
@endsection
