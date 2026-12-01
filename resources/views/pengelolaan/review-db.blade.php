@extends('layouts.app')
@section('title', $document->title ?? 'Review berjenjang')
@section('content')
    @include('pengelolaan.sop-errors')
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
                <h2>Pengajuan tanpa Reviewer</h2>
                @foreach ($unassigned as $item)
                    <form method="post" action="{{ route('sop.review.assign', $item->id) }}" class="mb-3">
                        @csrf
                        <label class="form-label">ID Reviewer berurutan untuk {{ $item->title }} {{ $item->number }}
                            <input class="form-control" name="reviewers" required maxlength="1000" aria-describedby="reviewer-format">
                        </label>
                        <button class="btn btn-primary">Tetapkan urutan</button>
                    </form>
                @endforeach
                <p id="reviewer-format" class="text-secondary">Pisahkan ID akun dengan koma sesuai urutan pemeriksaan.</p>
                {{ $unassigned->links() }}
            @endif
        @else
            <p>{{ $document->workflow_status === 'NEEDS_REVISION' ? 'Perlu revisi' : 'Review tahap '.$step->position }}</p>
            <form method="post" action="{{ route('sop.review.update', $document->id) }}" class="mb-4">
                @csrf
                <input type="hidden" name="event_id" value="{{ $history->first()->id ?? 0 }}">
                <label class="form-label" for="visibility">Visibilitas</label>
                <select class="form-select mb-2" id="visibility" name="visibility">
                    @foreach (['Public', 'Private'] as $visibility)
                        <option @selected(strcasecmp($document->visibility, $visibility) === 0)>{{ $visibility }}</option>
                    @endforeach
                </select>
                <label class="form-label" for="content">Isi SOP (JSON)</label>
                <textarea class="form-control mb-2" id="content" name="content" rows="12" required>{{ old('content', json_encode(json_decode($document->content), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>
                <button class="btn" name="action" value="edit">Simpan perubahan</button>
            </form>
            <form method="post" action="{{ route('sop.review.update', $document->id) }}" class="mb-3">
                @csrf
                <input type="hidden" name="event_id" value="{{ $history->first()->id ?? 0 }}">
                @if ($document->workflow_status === 'NEEDS_REVISION')
                    <button class="btn btn-primary" name="action" value="resubmit">Ajukan ulang</button>
                @else
                    <button class="btn btn-primary" name="action" value="initial">Beri paraf</button>
                @endif
            </form>
            @if ($document->workflow_status === 'IN_REVIEW')
                <form method="post" action="{{ route('sop.review.update', $document->id) }}" class="mb-3">
                    @csrf
                    <input type="hidden" name="event_id" value="{{ $history->first()->id ?? 0 }}">
                    <label class="form-label" for="target">Kembalikan kepada</label>
                    <select class="form-select mb-2" id="target" name="target">
                        <option value="drafter">Drafter</option>
                        @if ($previous)<option value="previous">Reviewer sebelumnya</option>@endif
                    </select>
                    <label class="form-label" for="note">Catatan revisi</label>
                    <textarea class="form-control mb-2" id="note" name="note" maxlength="4000" required></textarea>
                    <button class="btn btn-outline-danger" name="action" value="return">Kembalikan</button>
                </form>
            @endif
            <h2>Riwayat review</h2>
            @php($actions = ['edit' => 'Mengedit SOP', 'initial' => 'Memberi paraf', 'return' => 'Mengembalikan SOP', 'resubmit' => 'Mengajukan ulang'])
            <ul>
                @forelse ($history as $event)
                    <li>{{ $event->created_at }} · {{ $event->name }} · {{ $actions[$event->action] }} · Tahap {{ $event->position }} @if ($event->note)<p>{{ $event->note }}</p>@endif</li>
                @empty
                    <li>Belum ada tindakan.</li>
                @endforelse
            </ul>
        @endisset
    </div></div>
@endsection
