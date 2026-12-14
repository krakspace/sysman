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
    @include('partials.sop.assets')
    <div id="sop-module-root" class="card sop-module" data-page-mode="published-pdf"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
        <div class="card-body">
            @if (filled($archiveUrl ?? null) && in_array('tidak-berlaku', $filters, true))
                <x-button :href="$archiveUrl" class="mb-3" data-app-navigate>Arsip SOP per unit</x-button>
            @endif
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
                            <option value="{{ $option }}" @selected($option === $filter)>{{ ['semua' => 'Semua status', 'berlaku' => 'Berlaku', 'tidak-berlaku' => 'Tidak berlaku'][$option] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto align-self-end"><x-button variant="primary" type="submit">Cari</x-button></div>
            </form>
        </div>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Daftar SOP">
            <table class="table card-table">
                <thead><tr><th scope="col">Aksi</th><th scope="col">Judul</th><th scope="col">Nomor</th><th scope="col">Organisasi</th><th scope="col">Revisi</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse ($versions as $version)
                        <tr>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    <x-action-button class="btn-sm" icon="file-type-pdf" label="Pratinjau PDF" aria-haspopup="dialog"
                                        :data-published-preview="route('pustaka.detail', $version->id)" />
                                    @if ($version->workflow_status === 'ESTABLISHED' && $version->document_status === 'ACTIVE' && $manageable->has($version->id))
                                        <x-action-button class="btn-sm" icon="file-pencil" label="Tindak lanjut SOP"
                                            :href="route('pustaka.detail', $version->id).'#tindak-lanjut'" />
                                    @endif
                                </div>
                            </td>
                            <td><a href="{{ route('pustaka.detail', $version->id) }}">{{ $version->title ?? 'SOP tanpa judul' }}</a></td>
                            <td>{{ $version->number }}</td><td>{{ ($version->organization_name ?? null) ?: ($organizationNames[$version->organization_code ?? $version->organization_id] ?? $version->organization_code ?? $version->organization_id) }}</td>
                            <td>{{ $version->revision }}</td>
                            <td><x-status-badge :status="$version->document_status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">Dokumen tidak ditemukan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($versions->hasPages()) <div class="card-footer">{{ $versions->links() }}</div> @endif
    </div>
    @include('partials.sop.dialogs')
@endsection
