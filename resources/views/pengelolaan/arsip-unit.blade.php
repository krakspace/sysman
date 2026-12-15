@extends('layouts.app')

@section('title', __('Arsip SOP per unit'))
@section('heading', isset($folder) ? __('Arsip SOP :unit', ['unit' => $folder['name']]) : __('Arsip SOP per unit'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pustaka SOP', 'route' => 'pustaka.sop-berlaku'],
        ['label' => 'Arsip SOP per unit'],
    ]])
@endsection

@section('content')
    @isset($folder)
        <a class="btn btn-link p-0 mb-3" href="{{ route('sop.versions.archives') }}" data-app-navigate>{{ __('Semua folder unit') }}</a>
        <div class="card">
            @if ($versions->isEmpty())
                <p class="card-body text-secondary mb-0">{{ __('Belum ada versi SOP yang diarsipkan di folder ini.') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table card-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Judul SOP') }}</th>
                                <th scope="col">{{ __('Versi') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($versions as $version)
                                <tr>
                                    <td><a href="{{ route('pustaka.detail', $version->version_id) }}">{{ $version->title }} <span class="visually-hidden">{{ __('Versi :version', ['version' => $version->revision]) }}</span></a></td>
                                    <td>{{ __('Revisi :revision', ['revision' => $version->revision]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($versions->hasPages())
                <div class="card-footer">{{ $versions->links() }}</div>
            @endif
        </div>
    @else
        <div class="card">
            <ul class="list-group list-group-flush">
                @forelse ($folders as $unit)
                    <li class="list-group-item">
                        <a class="fw-semibold text-break" href="{{ route('sop.versions.archives', ['organization' => $unit['id'], 'folder' => '1']) }}" data-app-navigate>
                            <svg aria-hidden="true" class="icon me-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>
                            </svg>
                            {{ $unit['name'] }}
                        </a>
                    </li>
                @empty
                    <li class="list-group-item text-secondary">{{ __('Tidak ada folder arsip unit yang dapat Anda akses.') }}</li>
                @endforelse
            </ul>
        </div>
    @endisset
@endsection
