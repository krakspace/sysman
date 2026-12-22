@extends('layouts.app')
@php
    $fromSubmissions = $fromSubmissions ?? false;
@endphp
@section('title', $fromSubmissions ? __('Dalam Pengajuan') : (($usesPartinjau ?? false) ? __('Pratinjau') : ($document->title ?? __('Review berjenjang'))))
@if ($usesPartinjau ?? false)
    @if ($fromSubmissions)
        @section('breadcrumbs')
            @include('partials.breadcrumbs', ['breadcrumbs' => [
                ['label' => 'Beranda', 'route' => 'dashboard'],
                ['label' => 'Pengelolaan SOP'],
                ['label' => 'Dalam Pengajuan'],
            ]])
        @endsection
    @else
        @section('page-heading', '')
    @endif
    @include('partials.sop.assets')
@else
    @include('partials.sop.unit-assets')
@endif
@section('content')
@if ($usesPartinjau ?? false)
    <div id="sop-module-root" class="partinjau-container" data-page-mode="partinjau"
        @if ($fromSubmissions) data-partinjau-submissions @endif
        @if ($workspaceId !== null)
            data-partinjau-initial-id="{{ $workspaceId }}"
            data-partinjau-initial-url="{{ route('sop.submissions.workspace', ['version' => $workspaceId, 'partinjau' => 1]) }}"
        @endif
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
        @if ($fromSubmissions)
            @include('partials.sop.errors')
            <div class="alert alert-success" data-partinjau-status role="status" @unless (session('review_status')) hidden @endunless>{{ session('review_status') ? __(session('review_status')) : '' }}</div>
        @endif
        <div class="partinjau">
            <section class="partinjau-panel" aria-labelledby="partinjau-title">
                <header class="partinjau-header">
                    @if ($fromSubmissions)
                        <h2 class="card-title" id="partinjau-title">{{ __('Pratinjau') }}</h2>
                    @else
                        <h1 class="page-title" id="partinjau-title">{{ __('Pratinjau') }}</h1>
                        <x-button class="btn-sm partinjau-back" :href="route('pengelolaan.dalam-pengajuan', $search === '' ? [] : ['q' => $search])" data-app-navigate>{{ __('Kembali') }}</x-button>
                    @endif
                </header>
                <form action="{{ route($fromSubmissions ? 'pengelolaan.dalam-pengajuan' : 'sop.review.index') }}" method="get" data-partinjau-search>
                    @if ($workspaceId !== null)
                        <input type="hidden" name="workspace" value="{{ $workspaceId }}">
                    @endif
                    <label for="partinjau-search" class="form-label">{{ __('Cari') }}</label>
                    <input id="partinjau-search" class="form-control" type="search" name="q" value="{{ $search }}"
                        placeholder="{{ __('Cari dokumen…') }}" maxlength="180" aria-controls="partinjau-list">
                </form>
                <div id="partinjau-list" class="partinjau-list" data-partinjau-list>
                    @fragment('partinjau-cards')
                        <div class="partinjau-results" data-partinjau-results>
                            @forelse ($versions as $version)
                                @php
                                    $reviewerNames = $fromSubmissions ? ($simsopReviewers->get($version->id)?->pluck('employee_name')->implode(', ')) : null;
                                    $turn = $simsopTurns[$version->id] ?? null;
                                    $canOpenRevision = isset($version->assigned_drafter_id) && $version->assigned_drafter_id === auth()->id()
                                        && ($version->workflow_status === 'NEEDS_REVISION'
                                            || ($version->workflow_status === 'DRAFT' && $version->reference_id !== null));
                                    [$status, $statusTone] = $fromSubmissions ? match ($version->workflow_status) {
                                        'DRAFT' => ['Draf revisi', 'warning'],
                                        'IN_REVIEW' => $reviewerNames ? ['Dalam pemeriksaan', 'info'] : ['Menunggu penugasan Reviewer', 'neutral'],
                                        'NEEDS_REVISION' => ['Perlu revisi oleh Drafter', 'warning'],
                                        'WAITING_ESTABLISHMENT' => ['Menunggu penetapan', 'neutral'],
                                        'REJECTED' => [$version->workflow_status, 'danger'],
                                        default => [$version->workflow_status, 'neutral'],
                                    } : match (true) {
                                        $version->document_status !== null, $version->workflow_status === 'ESTABLISHED' => ['Disetujui', 'success'],
                                        in_array($version->workflow_status, ['DRAFT', 'NEEDS_REVISION'], true) => ['Revisi', 'warning'],
                                        $version->workflow_status === 'IN_REVIEW' => ['Sedang ditinjau', 'info'],
                                        default => ['Menunggu', 'neutral'],
                                    };
                                    $submittedAt = $version->revision_submitted_at ?? $version->created_at;
                                    $date = $submittedAt && (! $fromSubmissions || $version->workflow_status !== 'DRAFT')
                                        ? \Illuminate\Support\Carbon::parse($submittedAt)->setTimezone('Asia/Jakarta') : null;
                                    $waitingAt = $waitingSince[$version->id] ?? $submittedAt;
                                    $waitingMinutes = $fromSubmissions && in_array($version->workflow_status, ['IN_REVIEW', 'WAITING_ESTABLISHMENT'], true) && $waitingAt
                                        ? max(0, (int) \Illuminate\Support\Carbon::parse($waitingAt)->diffInMinutes(now())) : null;
                                @endphp
                                <article class="partinjau-document">
                                    <button class="partinjau-select" type="button" aria-pressed="{{ (int) $version->id === $workspaceId ? 'true' : 'false' }}"
                                        data-partinjau-document="{{ $version->id }}" data-truncated-text
                                        data-workspace-url="{{ route('sop.submissions.workspace', ['version' => $version->id, 'partinjau' => 1]) }}">
                                        <strong class="app-truncated-text">{{ $version->title ?? __('SOP tanpa judul') }}</strong>
                                        @if ($version->number || ! $fromSubmissions)
                                            <span class="partinjau-document-info">{{ $version->number ?: '' }}</span>
                                        @endif
                                        @if ($fromSubmissions)
                                            <span class="partinjau-document-info text-break">{{ $version->organization_name ?: ($organizationNames[$version->organization_code ?? $version->organization_id] ?? $version->organization_code ?? $version->organization_id) }}</span>
                                        @endif
                                        @if ($date)
                                            <span class="partinjau-document-info">
                                                @if ($fromSubmissions) {{ __('Diajukan') }} @endif
                                                <time datetime="{{ $date->toIso8601String() }}">{{ $date->format($fromSubmissions ? 'd/m/Y H:i' : 'd/m/Y') }}{{ $fromSubmissions ? ' WIB' : '' }}</time>
                                            </span>
                                        @elseif ($fromSubmissions)
                                            <span class="partinjau-document-info">{{ __('Belum diajukan') }}</span>
                                        @endif
                                        <x-status-badge class="partinjau-badge" :tone="$statusTone">{{ __($status) }}</x-status-badge>
                                        @if ($waitingMinutes !== null)
                                            <span class="partinjau-document-info" title="{{ \Illuminate\Support\Carbon::parse($waitingAt)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB">
                                                {{ __('Menunggu :duration', ['duration' => match (true) {
                                                    $waitingMinutes >= 1440 => __(':count hari', ['count' => intdiv($waitingMinutes, 1440)]),
                                                    $waitingMinutes >= 60 => __(':count jam', ['count' => intdiv($waitingMinutes, 60)]),
                                                    default => __(':count menit', ['count' => $waitingMinutes]),
                                                }]) }}
                                            </span>
                                        @endif
                                        @if ($reviewerNames)
                                            <span class="partinjau-document-info">Reviewer {{ $reviewerNames }}</span>
                                        @endif
                                    </button>
                                    @if ($fromSubmissions)
                                        <div class="partinjau-card-actions d-flex flex-wrap gap-2">
                                            @if ($turn)
                                                <x-action-button class="btn-sm" variant="primary" icon="shield-check" :icon-only="false"
                                                    :label="$turn['stage'] === 'reviewer' ? 'Review SOP' : 'Tetapkan SOP'" data-partinjau-review />
                                                <x-action-button class="btn-sm text-danger" icon="arrow-back-up" label="Revisi" :icon-only="false"
                                                    aria-label="{{ __('Kembalikan SOP untuk revisi') }}"
                                                    :data-partinjau-details="route('sop.submissions.workspace', ['version' => $version->id, 'panel' => 'return'])" />
                                            @elseif ($canOpenRevision)
                                                <x-action-button class="btn-sm" icon="file-pencil" label="Buka revisi" :icon-only="false" data-partinjau-revision
                                                    :data-partinjau-details="route('sop.submissions.workspace', $version->id)" />
                                            @elseif ($canManageSimsop)
                                                <x-action-button class="btn-sm" icon="users-group" label="Kelola penugasan" :icon-only="false"
                                                    :data-partinjau-details="route('sop.submissions.workspace', ['version' => $version->id, 'panel' => 'approval'])" />
                                            @endif
                                            <x-action-button class="btn-sm" icon="file-description" label="Detail SOP" :icon-only="false"
                                                :data-partinjau-details="route('sop.submissions.workspace', ['version' => $version->id, 'panel' => 'progress'])" />
                                        </div>
                                    @endif
                                </article>
                            @empty
                                <p class="partinjau-muted mb-0">{{ $search === '' ? __('Belum ada dokumen SOP.') : __('Dokumen tidak ditemukan.') }}</p>
                            @endforelse
                            {{ $versions->links('pagination::simple-bootstrap-5') }}
                        </div>
                    @endfragment
                </div>
                <p class="partinjau-feedback mb-0" data-partinjau-list-feedback role="status" hidden></p>
            </section>

            <section class="partinjau-panel partinjau-document-panel" aria-label="{{ __('Dokumen SOP') }}">
                <div class="partinjau-workspace" data-partinjau-preview-pane>
                    <header class="partinjau-header flex-wrap">
                        <h2 id="partinjau-preview-title" class="card-title" tabindex="-1">{{ __('Preview PDF') }}</h2>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn" data-partinjau-pdf-link target="_blank" rel="noopener" hidden>
                                <x-action-icon name="external-link" />
                                {{ __('Buka PDF') }}
                            </a>
                            <x-action-button class="partinjau-edit" icon="pencil" label="Edit" :icon-only="false" data-partinjau-edit disabled />
                            <x-action-button variant="primary" icon="shield-check" label="Approval" :icon-only="false"
                                data-partinjau-approval aria-expanded="false" aria-controls="partinjauApproval" hidden />
                        </div>
                    </header>
                    @include('partials.sop.dialogs', ['includePreviewApproval' => true, 'inlineConfirmation' => true, 'barcodeFromSso' => true])
                    <div class="partinjau-preview" data-partinjau-preview>
                        <p class="partinjau-preview-message" data-partinjau-preview-message role="status">{{ __('Pilih dokumen dari daftar') }}</p>
                    </div>
                    <div class="partinjau-editor" data-partinjau-editor hidden></div>
                    <footer class="partinjau-footer">
                        <p class="partinjau-feedback mb-0" data-partinjau-save-feedback role="status" hidden></p>
                        <x-action-button class="partinjau-save" variant="primary" icon="device-floppy" label="Simpan" :icon-only="false" data-partinjau-save disabled />
                    </footer>
                </div>
                @if ($fromSubmissions)
                    <div class="partinjau-workspace" data-partinjau-details-pane hidden>
                        <header class="partinjau-header">
                            <h2 class="card-title" tabindex="-1" data-partinjau-details-title>{{ __('Detail SOP') }}</h2>
                            <x-button class="btn-sm" icon="x" data-partinjau-details-close>{{ __('Tutup') }}</x-button>
                        </header>
                        <div class="partinjau-details-body" data-partinjau-details-body></div>
                    </div>
                @endif
            </section>

            <section class="partinjau-panel partinjau-tracking" aria-labelledby="partinjau-tracking-title">
                <header class="partinjau-header"><h2 id="partinjau-tracking-title" class="card-title">{{ __('Tracking') }}</h2></header>
                <ol class="partinjau-timeline" data-partinjau-timeline>
                    @foreach (['Diajukan', 'Ditinjau', 'Disetujui', 'Selesai'] as $stage)
                        <li data-stage="pending" data-stage-name="{{ $stage }}">
                            <strong data-stage-label>{{ __($stage) }}</strong>
                            <small data-stage-detail>{{ __('Menunggu') }}</small>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>
    @include('partials.sop.dialogs', ['includePreviewApproval' => true, 'approvalScriptOnly' => true])
@else
    <a class="btn btn-link p-0 mb-3" href="{{ route('pengelolaan.dalam-pengajuan') }}">{{ __('Kembali ke Dalam Pengajuan') }}</a>
    @include('partials.sop.errors')
    @if (session('review_status'))
        <div class="alert alert-success" role="status">{{ __(session('review_status')) }}</div>
    @endif
    <div class="card"><div class="card-body">
        @isset($versions)
            <ul>
                @forelse ($versions as $version)
                    <li><a href="{{ route('sop.review.show', $version->id) }}">{{ $version->title }}</a> {{ $version->number }}</li>
                @empty
                    <li>{{ __('Belum ada pengajuan yang menunggu tindakan Anda.') }}</li>
                @endforelse
            </ul>
            {{ $versions->links() }}
            @if (isset($unassigned) && $unassigned->isNotEmpty())
                @include('partials.sop.confirmation')
                <h2>{{ __('Pengajuan tanpa Reviewer') }}</h2>
                @foreach ($unassigned as $item)
                    <form method="post" action="{{ route('sop.review.assign', $item->id) }}" class="mb-3">
                        @csrf
                        <label class="form-label">ID Reviewer berurutan untuk {{ $item->title }} {{ $item->number }}
                            <input class="form-control" name="reviewers" required maxlength="1000" aria-describedby="reviewer-format">
                        </label>
                        <x-button variant="primary" type="submit" aria-haspopup="dialog"
                            data-confirm-title="{{ __('Yakin ingin menetapkan urutan Reviewer?') }}"
                            data-confirm-detail="{{ __('Reviewer pertama akan mendapat giliran memeriksa SOP.') }}"
                            data-confirm-label="{{ __('Ya, tetapkan urutan') }}">{{ __('Tetapkan urutan') }}</x-button>
                    </form>
                @endforeach
                <p id="reviewer-format" class="text-secondary">{{ __('Pisahkan ID akun dengan koma sesuai urutan pemeriksaan.') }}</p>
                {{ $unassigned->links() }}
            @endif
        @else
            @php
                $revising = $document->workflow_status === 'NEEDS_REVISION';
                $actions = [
                    'edit' => 'Mengedit SOP',
                    'initial' => 'Memberi paraf',
                    'return' => 'Mengembalikan SOP dari review',
                    'return_establishment' => 'Mengembalikan SOP dari penetapan',
                    'establishment_approved' => 'Menyetujui penetapan',
                    'resubmit' => 'Mengajukan ulang',
                ];
            @endphp
            <p>{{ $revising ? 'Perlu revisi' : 'Review tahap '.$step->position }}</p>
            @if ($revising)
                @include('partials.sop.related-units-assets')
                <div class="alert alert-warning">
                    <strong>Catatan revisi dari {{ $step->action === 'return_establishment' ? 'Establisher' : 'Reviewer' }} {{ $step->position }}</strong>
                    <p class="mb-0 text-break">{{ $step->note }}</p>
                </div>
                @if ($detail['can_revise'])
                    @include('partials.sop.open-revision', ['versionId' => $document->id, 'label' => 'Buka draf revisi'])
                @endif
            @endif
            @isset($unitAccess)
                @include('partials.sop.unit-access-status', ['unitAccess' => $unitAccess, 'document' => $document])
            @endisset
            <h2>{{ __('Riwayat review') }}</h2>
            <ul>
                @forelse ($history as $event)
                    <li>
                        {{ $event->created_at }} · {{ $event->name }} · {{ $actions[$event->action] }}
                        @if (! in_array($event->action, ['edit', 'resubmit'], true))
                            · Tahap {{ $event->position }}
                        @endif
                        @if ($event->note && (! $revising || $event->id !== $step->id))
                            <p>{{ $event->note }}</p>
                        @endif
                    </li>
                @empty
                    <li>{{ __('Belum ada tindakan.') }}</li>
                @endforelse
            </ul>
        @endisset
    </div></div>
@endif
@endsection
