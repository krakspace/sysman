@extends('pengelolaan.daftar-sop-layout')

@section('library-content')
    @include('partials.sop.assets')
    <div id="sop-module-root" class="card sop-module" data-page-mode="published-pdf"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
        <div class="card-body">
            @if (filled($archiveUrl ?? null) && in_array('tidak-berlaku', $filters, true))
                <x-button :href="$archiveUrl" class="mb-3" data-app-navigate>{{ __('Arsip SOP per unit') }}</x-button>
            @endif
            <form method="get" class="row g-2">
                <x-form-field class="col-md" field-id="q" :label="__('Cari judul, nomor, organisasi, atau status')">
                    <input class="form-control" id="q" name="q" value="{{ $search }}" maxlength="180">
                </x-form-field>
                <x-form-field class="col-md" field-id="organization" :label="__('ID organisasi')">
                    <input class="form-control" id="organization" name="organization" value="{{ request()->query('organization') }}">
                </x-form-field>
                <x-form-field class="col-md" field-id="status" :label="__('Keberlakuan')">
                    <select class="form-select" id="status" name="status" data-library-filter="{{ $filter }}">
                        @foreach ($filters as $option)
                            <option value="{{ $option }}" @selected($option === $filter)>{{ [
                                'semua' => __('Semua status'),
                                'berlaku' => __('Berlaku'),
                                'tidak-berlaku' => __('Tidak berlaku'),
                            ][$option] }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <div class="col-auto align-self-end"><x-button variant="primary" type="submit">{{ __('Cari') }}</x-button></div>
            </form>
        </div>
        <x-data-table :label="__('Daftar SOP')">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Aksi') }}</th>
                        <th scope="col">{{ __('Judul') }}</th>
                        <th scope="col">{{ __('Nomor') }}</th>
                        <th scope="col">{{ __('Organisasi') }}</th>
                        <th scope="col">{{ __('Revisi') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($versions as $version)
                        <tr>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    <x-action-button class="btn-sm" icon="file-type-pdf" label="Pratinjau PDF" aria-haspopup="dialog"
                                        :data-published-preview="route('pustaka.detail', $version->id)" />
                                    <x-action-button class="btn-sm" icon="file-description" label="Detail proses SOP" aria-haspopup="dialog"
                                        :data-sop-process-detail="route('pustaka.detail.process', $version->id)" />
                                    @if ($version->workflow_status === 'ESTABLISHED' && $version->document_status === 'ACTIVE' && $manageable->has($version->id))
                                        <x-action-button class="btn-sm" icon="file-pencil" label="Tindak lanjut SOP"
                                            :href="route('pustaka.detail', $version->id).'#tindak-lanjut'" />
                                    @endif
                                </div>
                            </td>
                            <td><a class="app-truncated-text" data-truncated-text href="{{ route('pustaka.detail', $version->id) }}">{{ $version->title ?? __('SOP tanpa judul') }}</a></td>
                            <td>{{ $version->number }}</td>
                            <td><span class="app-truncated-text" data-truncated-text>{{ ($version->organization_name ?? null) ?: ($organizationNames[$version->organization_code ?? $version->organization_id] ?? $version->organization_code ?? $version->organization_id) }}</span></td>
                            <td>{{ $version->revision }}</td>
                            <td><x-status-badge :status="$version->document_status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-0"><x-empty-state>{{ __('Dokumen tidak ditemukan.') }}</x-empty-state></td></tr>
                    @endforelse
                </tbody>
        </x-data-table>
        @if ($versions->hasPages()) <div class="card-footer">{{ $versions->links() }}</div> @endif
    </div>
    <dialog id="sopProcessDetailDialog" class="modal-content sop-dialog sop-dialog-lg" aria-labelledby="sopProcessDetailTitle">
        <div class="modal-header justify-content-between">
            <h2 class="modal-title" id="sopProcessDetailTitle">{{ __('Detail Proses SOP') }}</h2>
            <x-button class="btn-sm sop-dialog-close" icon="x" aria-label="{{ __('Tutup') }}">{{ __('Tutup') }}</x-button>
        </div>
        <div class="modal-body overflow-auto">
            <div class="alert alert-danger" data-process-detail-error role="alert" hidden></div>
            <div data-process-detail-body></div>
        </div>
    </dialog>
    @include('partials.sop.dialogs')
@endsection
