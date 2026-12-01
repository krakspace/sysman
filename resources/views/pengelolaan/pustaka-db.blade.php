@extends('layouts.app')
@section('title', 'Daftar SOP')
@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pustaka SOP'],
        ['label' => 'Daftar SOP'],
    ]])
@endsection
@section('content')
    <div class="card">
        <div class="card-body">
            <form method="get" class="row g-2">
                <div class="col-md">
                    <label class="form-label" for="q">Cari judul, nomor, organisasi, atau status</label>
                    <input class="form-control" id="q" name="q" value="{{ $search }}" maxlength="180">
                </div>
                <div class="col-md">
                    <label class="form-label" for="organization">ID organisasi</label>
                    <input class="form-control" id="organization" name="organization" value="{{ request()->query('organization') }}">
                </div>
                <div class="col-md">
                    <label class="form-label" for="status">Keberlakuan</label>
                    <select class="form-select" id="status" name="status" data-library-filter="{{ $filter }}">
                        @foreach ($filters as $option)
                            <option value="{{ $option }}" @selected($option === $filter)>{{ ['semua' => 'Semua status', 'berlaku' => 'Berlaku', 'tidak-berlaku' => 'Tidak berlaku', 'menunggu-publikasi' => 'Menunggu publikasi'][$option] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto align-self-end"><button class="btn btn-primary">Cari</button></div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table card-table">
                <thead><tr><th>Judul</th><th>Nomor</th><th>Organisasi</th><th>Revisi</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($versions as $version)
                        <tr>
                            <td><a href="{{ route('pustaka.detail', $version->id) }}">{{ $version->title }}</a></td>
                            <td>{{ $version->number }}</td><td>{{ config('organizations')[$version->organization_id] ?? $version->organization_id }}</td>
                            <td>{{ $version->revision }}</td><td>{{ $version->document_status === 'PENDING' ? 'Menunggu publikasi' : $version->document_status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Dokumen tidak ditemukan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($versions->hasPages()) <div class="card-footer">{{ $versions->links() }}</div> @endif
    </div>
@endsection
