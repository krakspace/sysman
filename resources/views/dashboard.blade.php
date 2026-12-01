@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Beranda')
@section('description', 'Kelola, tinjau, dan temukan prosedur operasional standar rumah sakit.')

@section('content')
    @php
        $quickLinks = [
            'pengelolaan.draf-sop' => ['Draf SOP', 'Susun SOP baru atau lanjutkan draf yang tersimpan.', 'file-description'],
            'pengelolaan.dalam-pengajuan' => ['Dalam Pengajuan', 'Pantau SOP yang sedang diajukan untuk persetujuan.', 'send'],
            'pengelolaan.perlu-revisi' => ['Perlu Revisi', 'Perbaiki SOP yang dikembalikan untuk revisi.', 'history'],
            'pustaka.sop-berlaku' => ['Pustaka SOP', 'Cari SOP yang berlaku dan lihat versi sebelumnya.', 'books'],
            'verifikasi.cek-status-sop' => ['Cek Status SOP', 'Lihat status dan riwayat versi dokumen.', 'shield-check'],
        ];

        if (Auth::guard('web')->check()) {
            $quickLinks = array_filter($quickLinks, fn ($page) => \App\Http\Middleware\EnsurePageAccess::allows(request(), $page), ARRAY_FILTER_USE_KEY);
        }

        $workflowLinks = array_filter($quickLinks, fn ($page) => str_starts_with($page, 'pengelolaan.'), ARRAY_FILTER_USE_KEY);
        $documentLinks = array_diff_key($quickLinks, $workflowLinks);
    @endphp

    @if ($quickLinks !== [])
        <section aria-labelledby="dashboard-shortcuts-heading">
            <h2 id="dashboard-shortcuts-heading" class="visually-hidden">Akses cepat</h2>
            <div class="row row-cards">
                @foreach ($workflowLinks as $page => [$label, $description, $icon])
                    <div class="col-sm-6 col-xl-4">
                        <a class="card card-link h-100" href="{{ route($page) }}">
                            <div class="card-body">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <img class="flex-shrink-0" src="{{ asset('tabler/icons/'.$icon.'.svg') }}" width="24" height="24" alt="">
                                    <h3 class="card-title mb-0">{{ $label }}</h3>
                                    <span class="ms-auto text-secondary">
                                        @include('partials.icon', ['path' => 'M5 12h14m-6-6 6 6-6 6'])
                                    </span>
                                </div>
                                <p class="text-secondary mb-0">{{ $description }}</p>
                            </div>
                        </a>
                    </div>
                @endforeach

                @if ($documentLinks !== [])
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">Dokumen SOP</h3>
                            </div>
                            <div class="list-group list-group-flush">
                                @foreach ($documentLinks as $page => [$label, $description, $icon])
                                    <a class="list-group-item list-group-item-action" href="{{ route($page) }}">
                                        <div class="d-flex align-items-center gap-3">
                                            <img class="flex-shrink-0" src="{{ asset('tabler/icons/'.$icon.'.svg') }}" width="24" height="24" alt="">
                                            <div>
                                                <div class="fw-semibold">{{ $label }}</div>
                                                <div class="text-secondary">{{ $description }}</div>
                                            </div>
                                            <span class="ms-auto text-secondary">
                                                @include('partials.icon', ['path' => 'm9 18 6-6-6-6'])
                                            </span>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </section>
    @else
        <div class="card">
            <div class="empty">
                <p class="empty-subtitle text-secondary mb-0">Hubungi administrator jika menu SOP yang Anda perlukan belum tersedia.</p>
            </div>
        </div>
    @endif
@endsection
