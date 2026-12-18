@extends('pengelolaan.katalog-layout')

@section('description', $checkPdf
    ? __('Bandingkan berkas PDF dengan PDF acuan dari revisi SOP yang dipilih.')
    : __('Cari SOP terbit dan cek status revisinya di pustaka.'))

@section('workspace')
    @php($verificationRoute = request()->route()->getName())
    <section class="card mb-3">
        <form class="card-body" method="get" action="{{ route($verificationRoute) }}">
            <label class="form-label" for="verificationSearch">{{ __('Judul, nomor, atau ID SOP') }}</label>
            <div class="input-group">
                <input class="form-control" type="search" id="verificationSearch" name="q" value="{{ $search }}" maxlength="180">
                <x-button variant="primary" type="submit">{{ __('Cari SOP') }}</x-button>
            </div>
            @include('partials.sop.errors')
            @if ($version !== '' && ! $document)
                <p class="text-danger mt-2 mb-0" role="status">{{ __($uuid !== '' ? 'UUID tidak ditemukan.' : 'Dokumen tidak ditemukan.') }}</p>
            @endif
        </form>
    </section>

    @if ($document)
        <section class="card mb-3" aria-labelledby="verificationDocument">
            <div class="card-header d-flex flex-wrap gap-2 justify-content-between">
                <h2 id="verificationDocument" class="card-title text-break">{{ $document->title ?? __('SOP tanpa judul') }}</h2>
                <x-status-badge :status="$document->document_status" />
            </div>
            <div class="card-body">
                <dl class="row mb-3">
                    <dt class="col-sm-4 col-md-3">{{ __('ID SOP') }}</dt><dd class="col-sm-8 col-md-9">{{ $document->id }}</dd>
                    <dt class="col-sm-4 col-md-3">{{ __('Nomor SOP') }}</dt><dd class="col-sm-8 col-md-9">{{ $document->number ?: '—' }}</dd>
                    <dt class="col-sm-4 col-md-3">{{ __('Revisi') }}</dt><dd class="col-sm-8 col-md-9">{{ $document->revision }}</dd>
                    <dt class="col-sm-4 col-md-3">{{ __('Tanggal efektif') }}</dt><dd class="col-sm-8 col-md-9">{{ $document->effective_date ?? '—' }}</dd>
                </dl>
                <div class="d-flex flex-wrap gap-2">
                    <x-button :href="route('pustaka.detail', $document->id)">{{ __('Lihat dokumen di pustaka') }}</x-button>
                    @if (! $checkPdf && \App\Http\Middleware\EnsurePageAccess::allows(request(), 'verifikasi.periksa-pdf'))
                        <x-button :href="route('verifikasi.periksa-pdf', ['version' => $document->id])">{{ __('Periksa PDF') }}</x-button>
                    @endif
                </div>
            </div>
        </section>

        @if ($checkPdf)
            @include('partials.sop.assets')
            <section id="sop-module-root" class="card" data-page-mode="published-pdf" aria-labelledby="verifyPdfHeading"
                data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
                <div class="card-header"><h2 id="verifyPdfHeading" class="card-title">{{ __('Periksa integritas PDF') }}</h2></div>
                <div class="card-body">
                    <p>{{ __('Untuk hasil yang dapat dibandingkan, gunakan PDF yang diunduh dari pratinjau versi ini.') }}</p>
                    <x-button class="mb-3" aria-haspopup="dialog" :data-published-preview="route('pustaka.detail', $document->id)">{{ __('Pratinjau PDF acuan') }}</x-button>
                    <label for="verifyPdf" class="form-label">{{ __('Pilih salinan PDF (maksimum 20 MB)') }}</label>
                    <input id="verifyPdf" type="file" class="form-control" accept=".pdf,application/pdf" data-reference-url="{{ route('pustaka.detail', $document->id) }}" aria-describedby="hashResult">
                    <p id="hashResult" role="status" class="mt-2 mb-0 small">{{ __('Berkas diperiksa di perangkat ini.') }}</p>
                </div>
            </section>
            @include('partials.sop.dialogs')
            @push('scripts')
                <script defer src="{{ asset('modul-sop-pdf/verify-pdf.js') }}?v={{ filemtime(public_path('modul-sop-pdf/verify-pdf.js')) }}"></script>
            @endpush
        @endif
    @else
        <section class="card" aria-labelledby="verificationResults">
            <div class="card-header"><h2 id="verificationResults" class="card-title">{{ __('SOP terbit di pustaka') }}</h2></div>
            <div class="table-responsive">
                <table class="table card-table" aria-labelledby="verificationResults">
                    <thead><tr><th scope="col">{{ __('Judul') }}</th><th scope="col">{{ __('Nomor') }}</th><th scope="col">{{ __('Revisi') }}</th><th scope="col">{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @forelse ($documents as $versionRow)
                            <tr>
                                <th scope="row">
                                    <a class="app-truncated-text" data-truncated-text href="{{ route($verificationRoute, ['version' => $versionRow->id, 'q' => $search ?: null]) }}">{{ $versionRow->title ?? __('SOP tanpa judul') }}</a>
                                </th>
                                <td>{{ $versionRow->number ?: '—' }}</td>
                                <td>{{ $versionRow->revision }}</td>
                                <td><x-status-badge :status="$versionRow->document_status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="4">{{ __('Dokumen tidak ditemukan.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($documents->hasPages())
                <div class="card-footer">{{ $documents->links() }}</div>
            @endif
        </section>
    @endif
@endsection
