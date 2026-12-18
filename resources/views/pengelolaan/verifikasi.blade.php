@extends('pengelolaan.katalog-layout')

@section('description', __('Verifikasi dokumen SOP berdasarkan identitas revisi dan sidik berkas PDF.'))

@section('workspace')
    @php
        $documents = config('sop.documents');
        $uuid = $uuid ?? trim(request()->string('uuid')->toString());
        $document = $document ?? ($documents[$uuid] ?? null);
    @endphp
    @unless (request()->routeIs('verifikasi.publik'))
        <section class="card mb-4">
            <form class="card-body p-3 p-md-4" method="get">
                <label class="form-label fw-semibold" for="verifyUuid">{{ __('UUID dari QR dokumen') }}</label>
                <div class="input-group">
                    <input class="form-control" name="uuid" id="verifyUuid" value="{{ $uuid }}" required placeholder="{{ __('Masukkan UUID dari dokumen') }}">
                    <x-button variant="primary" type="submit">{{ __('Pilih dokumen') }}</x-button>
                </div>
                @if ($uuid && !$document)
                    <p class="text-danger mt-2 mb-0" role="status">{{ __('UUID tidak ditemukan.') }}</p>
                @endif
            </form>
        </section>
    @endunless
    @if ($document)
        <section class="card mb-4">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <h2 class="card-title">{{ $document['title'] }}</h2>
                <x-status-badge :status="$document['status']" />
            </div>
            <div class="card-body">
                <p>{{ $document['number'] }} · {{ __('Revisi :revision', ['revision' => $document['revision']]) }} · {{ __('Efektif :date', ['date' => $document['effective']]) }}</p>
                <h3 class="h3" id="verification-history-heading">{{ __('Riwayat pengesahan') }}</h3>
                <x-data-table labelledby="verification-history-heading" :card="false" :hover="false" class="mb-3">
                    <thead><tr><th scope="col">{{ __('Tindakan') }}</th><th scope="col">{{ __('Jabatan') }}</th><th scope="col">{{ __('Waktu') }}</th><th scope="col">{{ __('UUID tindakan') }}</th></tr></thead>
                    <tbody>@foreach ($document['decisions'] as $decision)
                        <tr><td>{{ __($decision['action']) }}</td><td>{{ $decision['role'] }}</td><td>{{ $decision['at'] }}</td><td>{{ $decision['uuid'] }}</td></tr>
                    @endforeach</tbody>
                </x-data-table>
                <a href="{{ route('pustaka.sop-berlaku', ['q' => $document['number'], 'status' => $document['status'] === 'Berlaku' ? 'berlaku' : 'tidak-berlaku']) }}">{{ __('Lihat dokumen di pustaka') }}</a>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Periksa integritas PDF') }}</h2></div>
            <div class="card-body">
                <label for="verifyPdf" class="form-label">{{ __('Pilih salinan PDF (maksimum 20 MB)') }}</label>
                <input id="verifyPdf" type="file" class="form-control" accept=".pdf,application/pdf" data-hash="{{ $document['sha256'] }}">
                <p id="hashResult" role="status" class="mt-2 mb-0 small">{{ __('Berkas diperiksa di perangkat ini.') }}</p>
                @if (!empty($document['pdfUrl']))
                    <x-button class="btn-sm mt-3" download="" :href="$document['pdfUrl']">{{ __('Unduh PDF') }}</x-button>
                @endif
            </div>
        </section>
        @push('scripts')
            <script defer src="{{ asset('modul-sop-pdf/verify-pdf.js') }}?v={{ filemtime(public_path('modul-sop-pdf/verify-pdf.js')) }}"></script>
        @endpush
    @endif
@endsection
