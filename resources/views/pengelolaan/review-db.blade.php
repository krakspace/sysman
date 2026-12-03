@extends('layouts.app')
@section('title', $document->title ?? 'Review berjenjang')
@include('partials.sop.unit-assets')
@section('content')
    <a class="btn btn-link p-0 mb-3" href="{{ route('pengelolaan.dalam-pengajuan') }}">Kembali ke Dalam Pengajuan</a>
    @include('pengelolaan.sop-errors')
    @if (session('review_status'))
        <div class="alert alert-success" role="status">{{ session('review_status') }}</div>
    @endif
    <div class="card"><div class="card-body">
        @isset($versions)
            <ul>
                @forelse ($versions as $version)
                    <li><a href="{{ route('sop.review.show', $version->id) }}">{{ $version->title }}</a> {{ $version->number }}</li>
                @empty
                    <li>Belum ada pengajuan yang menunggu tindakan Anda.</li>
                @endforelse
            </ul>
            {{ $versions->links() }}
            @if (isset($unassigned) && $unassigned->isNotEmpty())
                @include('partials.sop.confirmation')
                <h2>Pengajuan tanpa Reviewer</h2>
                @foreach ($unassigned as $item)
                    <form method="post" action="{{ route('sop.review.assign', $item->id) }}" class="mb-3">
                        @csrf
                        <label class="form-label">ID Reviewer berurutan untuk {{ $item->title }} {{ $item->number }}
                            <input class="form-control" name="reviewers" required maxlength="1000" aria-describedby="reviewer-format">
                        </label>
                        <x-button variant="primary" type="submit" aria-haspopup="dialog"
                            data-confirm-title="Yakin ingin menetapkan urutan Reviewer?"
                            data-confirm-detail="Reviewer pertama akan mendapat giliran memeriksa SOP."
                            data-confirm-label="Ya, tetapkan urutan">Tetapkan urutan</x-button>
                    </form>
                @endforeach
                <p id="reviewer-format" class="text-secondary">Pisahkan ID akun dengan koma sesuai urutan pemeriksaan.</p>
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
                @include('pengelolaan.review-edit-form', ['inModal' => false])
                <form method="post" action="{{ route('sop.review.update', $document->id) }}" class="my-3">
                    @csrf
                    <input type="hidden" name="event_id" value="{{ $history->first()->id ?? 0 }}">
                    <x-button variant="primary" type="submit" name="action" value="resubmit">Ajukan ulang</x-button>
                </form>
            @endif
            @isset($unitAccess)
                @include('partials.sop.unit-access-status', ['unitAccess' => $unitAccess, 'document' => $document])
            @endisset
            <h2>Riwayat review</h2>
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
                    <li>Belum ada tindakan.</li>
                @endforelse
            </ul>
        @endisset
    </div></div>
@endsection
