@extends('pengelolaan.katalog-layout')

@section('description', __('Temukan SOP yang berlaku dan telusuri versi yang sudah tidak berlaku.'))

@section('workspace')
    @include('partials.sop.assets')
    @php
        $query = trim(request()->string('q')->toString());
        $catalog = collect(config('sop.documents'))->map(fn ($document, $id) => [
            ...\Illuminate\Support\Arr::only($document, ['number', 'title', 'revision', 'unit', 'status', 'effective', 'statusNote', 'parentId']),
            'id' => $id,
            'detailUrl' => route('verifikasi.publik', $id),
        ]);
        $documents = $catalog->filter(fn ($document) =>
            ($document['status'] === 'Berlaku') === ($filter === 'berlaku')
            && str_contains(strtolower(implode(' ', [$document['number'], $document['title'], $document['unit']])), strtolower($query))
        );
    @endphp

    <section id="sop-module-root" class="card" aria-label="{{ __('Daftar SOP') }}"
        data-page-mode="library" data-library-filter="{{ $filter }}" data-library-query="{{ $query }}"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
        <script>window.sopCatalog = {{ Js::from($catalog->values()) }};</script>

        <div class="card-header d-flex flex-wrap gap-3 align-items-center justify-content-between">
            <nav class="btn-group" aria-label="{{ __('Status SOP') }}">
                @foreach (['berlaku' => 'Berlaku', 'tidak-berlaku' => 'Tidak berlaku'] as $value => $text)
                    @continue(!in_array($value, $filters, true))
                    <x-button :variant="$filter === $value ? 'primary' : 'default'" class="btn-sm"
                        :href="route('pustaka.sop-berlaku', ['status' => $value, 'q' => $query ?: null])"
                        :aria-current="$filter === $value ? 'page' : null">{{ __($text) }}</x-button>
                @endforeach
            </nav>
            <form class="d-flex gap-2" method="get" action="{{ route('pustaka.sop-berlaku') }}">
                <input type="hidden" name="status" value="{{ $filter }}">
                <input class="form-control form-control-sm" type="search" name="q" value="{{ $query }}"
                    placeholder="{{ __('Judul, nomor, atau unit') }}" aria-label="{{ __('Cari dokumen') }}">
                <x-button type="submit" class="btn-sm">{{ __('Cari') }}</x-button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover table-vcenter card-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Aksi') }}</th>
                        <th scope="col" class="ps-3">{{ __('Dokumen') }}</th>
                        <th scope="col">{{ __('Unit') }}</th>
                        <th scope="col">{{ __('Tanggal efektif') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                        @if ($filter === 'tidak-berlaku')
                            <th scope="col">{{ __('Catatan') }}</th>
                        @endif
                    </tr>
                </thead>
                <tbody id="catalogRows">
                    @foreach ($documents as $id => $document)
                        <tr>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    <x-action-button class="btn-sm" icon="file-description" label="Detail versi" :href="$document['detailUrl']" />
                                    @if (isset($document['parentId']))
                                        <x-action-button class="btn-sm" icon="history" label="Versi sebelumnya" :data-catalog-parent="$id" />
                                    @endif
                                </div>
                            </td>
                            <td class="ps-3 py-3"><strong>{{ $document['title'] }}</strong>
                                <div class="small text-muted">{{ $document['number'] }} · {{ __('Revisi :revision', ['revision' => $document['revision']]) }}</div>
                            </td>
                            <td>{{ $document['unit'] }}</td>
                            <td>{{ $document['effective'] }}</td>
                            <td><x-status-badge :status="$document['status']" /></td>
                            @if ($filter === 'tidak-berlaku')
                                <td class="sop-note">{{ $document['statusNote'] ?? '—' }}</td>
                            @endif
                        </tr>
                    @endforeach
                    <tr id="catalogEmpty" @if ($documents->isNotEmpty()) hidden @endif>
                        <td colspan="{{ $filter === 'berlaku' ? 5 : 6 }}" class="text-center text-muted py-4">{{ __('Dokumen tidak ditemukan.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <dialog id="catalogLineage" class="modal-content sop-dialog sop-dialog-lg" aria-labelledby="catalogLineageTitle">
            <div class="modal-header flex-wrap justify-content-between gap-2">
                <h2 id="catalogLineageTitle" class="modal-title">{{ __('Versi sebelumnya') }}</h2>
                <x-button class="btn-sm sop-dialog-close" icon="x">{{ __('Tutup') }}</x-button>
            </div>
            <div class="modal-body">
                <div id="catalogLineageDocument" class="mb-3"></div>
                <ol id="catalogAncestors" class="mb-0 ps-3"></ol>
            </div>
        </dialog>
    </section>

    @include('partials.sop.dialogs')
@endsection
