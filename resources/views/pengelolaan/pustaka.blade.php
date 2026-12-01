@extends('pengelolaan.katalog-layout')

@section('description', 'Temukan SOP yang berlaku dan telusuri versi yang sudah tidak berlaku.')

@section('workspace')
    @include('partials.sop.assets')
    @php
        $query = trim(request()->string('q')->toString());
        $catalog = collect(config('sop_demo.documents'))->map(fn ($document, $id) => [
            ...\Illuminate\Support\Arr::only($document, ['number', 'title', 'revision', 'unit', 'status', 'effective', 'statusNote', 'parentId']),
            'id' => $id,
            'detailUrl' => route('verifikasi.publik', $id),
        ]);
        $documents = $catalog->filter(fn ($document) =>
            ($document['status'] === 'Berlaku') === ($filter === 'berlaku')
            && str_contains(strtolower(implode(' ', [$document['number'], $document['title'], $document['unit']])), strtolower($query))
        );
    @endphp

    <section id="sop-module-root" class="card" aria-label="Daftar SOP"
        data-page-mode="library" data-library-filter="{{ $filter }}" data-library-query="{{ $query }}"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
        <script>window.sopCatalog = {{ Js::from($catalog->values()) }};</script>

        <div class="card-header d-flex flex-wrap gap-3 align-items-center justify-content-between">
            <nav class="btn-group" aria-label="Status SOP">
                @foreach (['berlaku' => 'Berlaku', 'tidak-berlaku' => 'Tidak berlaku'] as $value => $text)
                    @continue(!in_array($value, $filters, true))
                    <a href="{{ route('pustaka.sop-berlaku', ['status' => $value, 'q' => $query ?: null]) }}"
                        class="btn btn-sm {{ $filter === $value ? 'btn-primary' : 'btn-outline-primary' }}"
                        @if ($filter === $value) aria-current="page" @endif>{{ $text }}</a>
                @endforeach
            </nav>
            <form class="d-flex gap-2" method="get" action="{{ route('pustaka.sop-berlaku') }}">
                <input type="hidden" name="status" value="{{ $filter }}">
                <input class="form-control form-control-sm" type="search" name="q" value="{{ $query }}"
                    placeholder="Judul, nomor, atau unit" aria-label="Cari dokumen">
                <button class="btn btn-sm btn-outline-secondary">Cari</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover table-vcenter card-table">
                <thead>
                    <tr>
                        <th scope="col" class="ps-3">Dokumen</th>
                        <th scope="col">Unit</th>
                        <th scope="col">Tanggal efektif</th>
                        <th scope="col">Status</th>
                        @if ($filter === 'tidak-berlaku')
                            <th scope="col">Catatan</th>
                        @endif
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody id="catalogRows">
                    @foreach ($documents as $id => $document)
                        <tr>
                            <td class="ps-3 py-3"><strong>{{ $document['title'] }}</strong>
                                <div class="small text-muted">{{ $document['number'] }} · Revisi {{ $document['revision'] }}</div>
                            </td>
                            <td>{{ $document['unit'] }}</td>
                            <td>{{ $document['effective'] }}</td>
                            <td><span class="badge {{ $filter === 'berlaku' ? 'bg-success-lt' : 'bg-secondary-lt' }}">{{ $document['status'] }}</span></td>
                            @if ($filter === 'tidak-berlaku')
                                <td class="sop-note">{{ $document['statusNote'] ?? '—' }}</td>
                            @endif
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ $document['detailUrl'] }}">Detail versi</a>
                                    @if (isset($document['parentId']))
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-catalog-parent="{{ $id }}">Versi sebelumnya</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    <tr id="catalogEmpty" @if ($documents->isNotEmpty()) hidden @endif>
                        <td colspan="{{ $filter === 'berlaku' ? 5 : 6 }}" class="text-center text-muted py-4">Dokumen tidak ditemukan.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <dialog id="catalogLineage" class="modal-content sop-dialog sop-dialog-lg" aria-labelledby="catalogLineageTitle">
            <div class="modal-header flex-wrap justify-content-between gap-2">
                <h2 id="catalogLineageTitle" class="modal-title">Versi sebelumnya</h2>
                <button type="button" class="btn btn-sm btn-outline-secondary sop-dialog-close">Tutup</button>
            </div>
            <div class="modal-body">
                <div id="catalogLineageDocument" class="mb-3"></div>
                <ol id="catalogAncestors" class="mb-0 ps-3"></ol>
            </div>
        </dialog>
    </section>

    @include('partials.sop.dialogs')
@endsection
