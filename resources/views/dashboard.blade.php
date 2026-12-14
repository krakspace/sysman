@extends('layouts.app')

@use('App\Http\Middleware\EnsurePageAccess')
@use('App\Http\Middleware\EnsureSuperAdmin')

@section('title', __('Beranda'))
@section('description', __('Pantau status dan kelengkapan SOP.'))

@section('content')
    @php
        $usesLegacySopSummary ??= true;
        $links = [
            'Aktif' => ['active', route('pustaka.sop-berlaku', ['status' => 'berlaku'])],
            'Tidak berlaku' => ['inactive', route('pustaka.sop-berlaku', ['status' => 'tidak-berlaku'])],
            'Draf SOP' => ['draft', route('pengelolaan.draf-sop')],
        ];
        $browserMetrics = $usesLegacySopSummary ? ['Draf SOP' => 'draft', 'Dalam proses' => 'in-progress', 'Total SOP' => 'total'] : [];
        $canOpenSubmissions = EnsurePageAccess::allows(request(), 'pengelolaan.dalam-pengajuan');
        $organizationScope = array_key_exists(request()->user()?->organization_id ?? '', $organizationNames)
            ? request()->user()->id : '';
        $canViewLocalSubmissions = $organizationScope !== '' || EnsureSuperAdmin::allows(request());
    @endphp
    @if ($metrics !== [])
        @if ($usesLegacySopSummary)
            @include('partials.sop.assets', ['summaryOnly' => true])
        @endif

        <ul
            class="dashboard-metrics list-unstyled mb-3"
            @if ($usesLegacySopSummary)
                id="sop-module-root"
                data-page-mode="dashboard"
                data-organization-scope="{{ $organizationScope }}"
                data-can-view-reviews="{{ (int) ($canViewLocalSubmissions && $canOpenSubmissions) }}"
                data-can-view-revisions="{{ (int) ($canViewLocalSubmissions && EnsurePageAccess::allows(request(), 'pengelolaan.perlu-revisi')) }}"
            @endif
            aria-label="{{ __('Ringkasan SOP') }}"
            role="list"
        >
            @foreach ($metrics as $label => $count)
                <li><div class="card dashboard-metric h-100"><div class="card-body">
                    <h2 class="card-title">
                        @if (isset($links[$label]))
                            <a href="{{ $links[$label][1] }}">{{ __($label) }}</a>
                        @elseif ($label === 'Dalam proses' && $canOpenSubmissions)
                            <a href="{{ route('pengelolaan.dalam-pengajuan') }}">{{ __($label) }}</a>
                        @else
                            {{ __($label) }}
                        @endif
                    </h2>
                    <div class="dashboard-metric-count"
                        @isset($browserMetrics[$label])
                            data-sop-count="{{ $browserMetrics[$label] }}" data-base-count="{{ $count }}"
                        @elseif ($usesLegacySopSummary && isset($links[$label]))
                            data-sop-count="{{ $links[$label][0] }}"
                        @endisset
                    >{{ $count }}</div>
                </div></div></li>
            @endforeach
        </ul>
    @elseif (auth('web')->guest())
        <x-button variant="primary" :href="route('account.login')">{{ __('Masuk untuk melihat ringkasan SOP') }}</x-button>
    @endif
    @if ($completion->isNotEmpty())
        <div class="card"><div class="card-body">
            <h2>{{ __('Kelengkapan SOP per organisasi') }}</h2>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead><tr><th>{{ __('Organisasi') }}</th><th>{{ __('Tersedia') }}</th><th>{{ __('Target') }}</th><th>{{ __('Kelengkapan') }}</th></tr></thead>
                    <tbody>
                        @foreach ($completion as $row)
                            <tr><td>{{ $row->organization_id }}</td><td>{{ $row->available }}</td><td>{{ $row->total }}</td><td>{{ round(100 * $row->available / $row->total) }}%</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div></div>
    @endif
@endsection
