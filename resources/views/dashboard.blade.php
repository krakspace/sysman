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
            'Perlu ditinjau' => ['review', route('pustaka.sop-berlaku', ['status' => 'perlu-ditinjau'])],
        ];
        $browserMetrics = $usesLegacySopSummary ? ['Draf SOP' => 'draft', 'Dalam proses' => 'in-progress', 'Total SOP' => 'total'] : [];
        $canOpenSubmissions = EnsurePageAccess::allows(request(), 'pengelolaan.dalam-pengajuan');
        if (! $usesLegacySopSummary) {
            $links['Total SOP'] = ['total', route('dashboard', ['metric' => 'total']).'#dashboard-documents'];
        }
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
                @php
                    $metricTone = match (true) {
                        $label === 'Perlu ditinjau' && (int) $count > 0 => 'warning',
                        $label === 'Dalam proses' && (int) $count > 0 => 'info',
                        $label === 'Aktif' => 'success',
                        default => 'neutral',
                    };
                @endphp
                <li><div class="card h-100 dashboard-metric-card" data-metric-tone="{{ $metricTone }}"><div class="card-body">
                    <h2 class="card-title">
                        @if (isset($links[$label]))
                            <a class="stretched-link" data-app-navigate href="{{ $links[$label][1] }}">{{ __($label) }}</a>
                        @elseif ($label === 'Dalam proses' && $canOpenSubmissions)
                            <a class="stretched-link" data-app-navigate href="{{ route('pengelolaan.dalam-pengajuan') }}">{{ __($label) }}</a>
                        @else
                            {{ __($label) }}
                        @endif
                    </h2>
                    <div class="dashboard-metric-count"
                        @isset($browserMetrics[$label])
                            data-sop-count="{{ $browserMetrics[$label] }}" data-base-count="{{ $count }}"
                        @elseif ($usesLegacySopSummary && in_array($label, ['Aktif', 'Tidak berlaku'], true))
                            data-sop-count="{{ $links[$label][0] }}"
                        @endisset
                    >{{ $count }}</div>
                </div></div></li>
            @endforeach
        </ul>
    @elseif (auth('web')->guest())
        <x-button variant="primary" :href="route('account.login')">{{ __('Masuk untuk melihat ringkasan SOP') }}</x-button>
    @endif

    @isset($dashboardDocuments)
        <div id="dashboard-documents" class="mb-3">
            <x-card :title="__('Total SOP')" heading-id="dashboard-documents-heading">
                <x-slot:actions>
                    <x-button :href="route('dashboard')" data-app-navigate>{{ __('Tutup') }}</x-button>
                </x-slot:actions>
                <x-data-table labelledby="dashboard-documents-heading">
                    <thead><tr><th scope="col">{{ __('Judul') }}</th><th scope="col">{{ __('Nomor') }}</th><th scope="col">{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @forelse ($dashboardDocuments as $document)
                            @php($published = $document->document_status !== null)
                            <tr>
                                <th scope="row">
                                    @if (($published && EnsurePageAccess::allows(request(), EnsurePageAccess::SOP_LIBRARY)) || (! $published && $canOpenSubmissions))
                                        <a class="app-truncated-text" data-truncated-text href="{{ $published ? route('pustaka.detail', $document->id) : route('pengelolaan.dalam-pengajuan', ['workspace' => $document->id]) }}">{{ $document->title ?? __('SOP tanpa judul') }}</a>
                                    @else
                                        <span class="app-truncated-text" data-truncated-text>{{ $document->title ?? __('SOP tanpa judul') }}</span>
                                    @endif
                                </th>
                                <td>{{ $document->number ?: '—' }}</td>
                                <td><x-status-badge :status="$document->document_status ?? $document->workflow_status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><x-empty-state>{{ __('Dokumen tidak ditemukan.') }}</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </x-data-table>
                @if ($dashboardDocuments->hasPages())
                    <div class="card-footer">{{ $dashboardDocuments->links() }}</div>
                @endif
            </x-card>
        </div>
    @endisset
    @if ($completion->isNotEmpty())
        <x-card :title="__('Kelengkapan SOP per organisasi')" heading-id="completion-heading">
            <x-data-table labelledby="completion-heading" :hover="false">
                    <thead><tr><th scope="col">{{ __('Organisasi') }}</th><th scope="col">{{ __('Tersedia') }}</th><th scope="col">{{ __('Target') }}</th><th scope="col">{{ __('Kelengkapan') }}</th></tr></thead>
                    <tbody>
                        @foreach ($completion as $row)
                            <tr><td>{{ $row->organization_id }}</td><td>{{ $row->available }}</td><td>{{ $row->total }}</td><td>{{ round(100 * $row->available / $row->total) }}%</td></tr>
                        @endforeach
                    </tbody>
            </x-data-table>
        </x-card>
    @endif
@endsection
