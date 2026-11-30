@extends('layouts.app')

@section('title', 'Beranda')

@section('content')
    @php
        $access = \App\Http\Middleware\EnsurePageAccess::class;
        $libraryTotals = collect(config('sop_demo.documents'))->countBy(fn ($document) => $document['status'] === 'Berlaku' ? 'active' : 'inactive');
        $cards = [
            'active' => [
                'SOP Berlaku', 'Tersedia untuk digunakan', 'check', 'green',
                route($access::SOP_LIBRARY, ['status' => 'berlaku']), $access::allowsLibraryFilter(request(), true),
            ],
            'draft' => [
                'Draf SOP', 'Siap dilanjutkan', 'edit', 'blue',
                route('pengelolaan.draf-sop'), $access::allows(request(), 'pengelolaan.draf-sop'),
            ],
            'review' => [
                'Pengajuan SOP', 'Semua pengajuan dan hasil pemeriksaan', 'clock', 'blue',
                route('pengelolaan.dalam-pengajuan'), $access::allows(request(), 'pengelolaan.dalam-pengajuan'),
            ],
            'revision' => [
                'Perlu Revisi', 'Dikembalikan oleh pemeriksa', 'history', 'amber',
                route('pengelolaan.perlu-revisi'), $access::allows(request(), 'pengelolaan.perlu-revisi'),
            ],
            'inactive' => [
                'SOP Tidak Berlaku', 'Kedaluwarsa, dicabut, atau tergantikan', 'folder', 'slate',
                route($access::SOP_LIBRARY, ['status' => 'tidak-berlaku']), $access::allowsLibraryFilter(request(), false),
            ],
        ];
        $cards = array_filter($cards, fn ($card) => $card[5]);
    @endphp

    <div class="dashboard">
        <header class="dashboard-intro">
            <h1>Beranda</h1>
            <p>Ringkasan SOP di browser ini.</p>
        </header>

        @if ($cards !== [])
            @include('partials.sop.assets', ['summaryOnly' => true])
            <ul id="sop-module-root" class="dashboard-cards" data-page-mode="dashboard" aria-label="Ringkasan SOP">
                @foreach ($cards as $metric => [$label, $description, $icon, $tone, $url])
                    <li>
                        <a class="dashboard-card" href="{{ $url }}" data-tone="{{ $tone }}">
                            <span class="dashboard-card-icon" aria-hidden="true"><i data-icon="{{ $icon }}"></i></span>
                            <span class="dashboard-card-label">{{ $label }}</span>
                            <strong class="dashboard-card-value">
                                <span data-sop-count="{{ $metric }}" data-base-count="{{ $libraryTotals->get($metric, 0) }}">{{ $libraryTotals->get($metric, '—') }}</span>
                            </strong>
                            <span class="dashboard-card-description">{{ $description }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            @auth('web')
                <p class="dashboard-empty">Hubungi administrator untuk mendapatkan akses ke daftar SOP.</p>
            @else
                <a class="btn btn-primary" href="{{ route('account.login') }}">Masuk untuk melihat ringkasan SOP</a>
            @endauth
        @endif
    </div>
@endsection
