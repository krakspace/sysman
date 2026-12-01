@extends('layouts.app')

@use('App\Http\Middleware\EnsurePageAccess')

@section('title', 'Beranda')
@section('description', 'Ringkasan SOP di browser ini.')

@section('page-actions')
    @if (EnsurePageAccess::allows(request(), 'verifikasi.cek-status-sop'))
        <a class="btn" href="{{ route('verifikasi.cek-status-sop') }}">
            <img src="{{ asset('tabler/icons/shield-check.svg') }}" width="20" height="20" alt="">
            Cek Status SOP
        </a>
    @endif
@endsection

@section('content')
    @php
        $libraryTotals = collect(config('sop.documents'))->countBy(fn ($document) => $document['status'] === 'Berlaku' ? 'active' : 'inactive');
        $cards = [
            'draft' => [
                'Draf SOP', 'Siap dilanjutkan', 'file-description',
                route('pengelolaan.draf-sop'), EnsurePageAccess::allows(request(), 'pengelolaan.draf-sop'),
            ],
            'review' => [
                'Pengajuan SOP', 'Semua pengajuan dan hasil pemeriksaan', 'send',
                route('pengelolaan.dalam-pengajuan'), EnsurePageAccess::allows(request(), 'pengelolaan.dalam-pengajuan'),
            ],
            'revision' => [
                'Perlu Revisi', 'Dikembalikan oleh pemeriksa', 'history',
                route('pengelolaan.perlu-revisi'), EnsurePageAccess::allows(request(), 'pengelolaan.perlu-revisi'),
            ],
            'active' => [
                'SOP Berlaku', 'Tersedia untuk digunakan', 'books',
                route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku']), EnsurePageAccess::allowsLibraryFilter(request(), true),
            ],
            'inactive' => [
                'SOP Tidak Berlaku', 'Kedaluwarsa, dicabut, atau tergantikan', 'books',
                route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'tidak-berlaku']), EnsurePageAccess::allowsLibraryFilter(request(), false),
            ],
        ];
        $cards = array_filter($cards, fn ($card) => $card[4]);
    @endphp

    @if ($cards !== [])
        @include('partials.sop.assets', ['summaryOnly' => true])

        <ul id="sop-module-root" class="row row-cards list-unstyled mb-0" data-page-mode="dashboard" aria-label="Ringkasan SOP" role="list">
            @foreach ($cards as $metric => [$label, $description, $icon, $url])
                <li class="col-sm-6 col-xl-4">
                    <a class="card card-link h-100" href="{{ $url }}">
                        <div class="card-body">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <img class="flex-shrink-0" src="{{ asset('tabler/icons/'.$icon.'.svg') }}" width="24" height="24" alt="">
                                <h2 class="card-title mb-0">{{ $label }}</h2>
                                <span class="ms-auto text-secondary">
                                    @include('partials.icon', ['path' => 'M5 12h14m-6-6 6 6-6 6'])
                                </span>
                            </div>
                            <div class="h1 mb-1" data-sop-count="{{ $metric }}" data-base-count="{{ $libraryTotals->get($metric, 0) }}">{{ $libraryTotals->get($metric, '—') }}</div>
                            <p class="text-secondary mb-0">{{ $description }}</p>
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @else
        <div class="card">
            <div class="empty">
                @auth('web')
                    <p class="empty-subtitle text-secondary mb-0">Hubungi administrator untuk mendapatkan akses ke daftar SOP.</p>
                @else
                    <a class="btn btn-primary" href="{{ route('account.login') }}">Masuk untuk melihat ringkasan SOP</a>
                @endauth
            </div>
        </div>
    @endif
@endsection
