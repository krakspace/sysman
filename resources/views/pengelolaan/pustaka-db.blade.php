@extends('pengelolaan.daftar-sop-layout')

@section('library-content')
    @include('partials.sop.assets')
    @if (session('status'))
        <div class="alert alert-success mb-3" data-sop-feedback-toast role="status">{{ __(session('status')) }}</div>
    @endif
    <div id="sop-module-root" class="card sop-module" data-page-mode="published-pdf"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}">
        <div class="card-body">
            @if (filled($archiveUrl ?? null) && in_array('tidak-berlaku', $filters, true))
                <x-button :href="$archiveUrl" class="mb-3" data-app-navigate>{{ __('Arsip SOP per unit') }}</x-button>
            @endif
            <form method="get" class="row g-2 align-items-end">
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
                                'perlu-ditinjau' => __('Perlu ditinjau'),
                            ][$option] }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <div class="col-auto"><x-button variant="primary" type="submit">{{ __('Cari') }}</x-button></div>
                <div class="col-auto"><x-button type="submit" name="export" value="xlsx" data-app-native>{{ __('Ekspor Excel') }}</x-button></div>
            </form>
        </div>
        <x-data-table :label="__('Daftar SOP')">
                <thead>
                    <tr>
                        <th scope="col" class="w-1">{{ __('Aksi') }}</th>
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
                                <div class="d-inline-flex flex-nowrap gap-2">
                                    <x-action-button class="btn-sm" icon="file-type-pdf" label="Pratinjau PDF" aria-haspopup="dialog"
                                        :data-published-preview="route('pustaka.detail', $version->id)" />
                                    <x-action-button class="btn-sm" icon="file-description" label="Detail proses SOP" aria-haspopup="dialog"
                                        :data-sop-process-detail="route('pustaka.detail.process', $version->id)" />
                                    @if (($usesSimsop ?? false) && ($revisable ?? collect())->has($version->id))
                                        <x-action-button variant="danger" class="btn-sm" icon="arrow-back-up"
                                            label="Buat revisi versi berikutnya" aria-haspopup="dialog"
                                            data-establisher-revise
                                            :data-revise-action="route('simsop.revisions.start', $version->id)"
                                            :data-revise-title="$version->title ?? __('SOP tanpa judul')"
                                            :data-revise-current="$version->revision"
                                            :data-revise-next="((int) $version->revision) + 1" />
                                    @endif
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
    <dialog id="sopProcessDetailDialog" class="modal-content sop-dialog" aria-labelledby="sopProcessDetailTitle">
        <div class="modal-header justify-content-between">
            <h2 class="modal-title" id="sopProcessDetailTitle">{{ __('Detail Proses SOP') }}</h2>
            <x-button class="btn-sm sop-dialog-close" icon="x" aria-label="{{ __('Tutup') }}">{{ __('Tutup') }}</x-button>
        </div>
        <div class="modal-body overflow-auto">
            <div class="alert alert-danger" data-process-detail-error role="alert" hidden></div>
            <div data-process-detail-body></div>
        </div>
    </dialog>
    @if (($usesSimsop ?? false) && ($revisable ?? collect())->isNotEmpty())
        <dialog id="establisherRevisionDialog" class="modal-content sop-dialog" aria-labelledby="establisherRevisionTitle">
            <div class="modal-header justify-content-between">
                <h2 class="modal-title" id="establisherRevisionTitle">{{ __('Buat Revisi SOP') }}</h2>
                <x-button class="btn-sm sop-dialog-close" icon="x" aria-label="{{ __('Tutup') }}">{{ __('Tutup') }}</x-button>
            </div>
            <div class="modal-body">
                <form id="establisherRevisionForm" method="post">
                    @csrf
                    <input type="hidden" name="require_note" value="1">
                    <p class="mb-2" data-revise-summary></p>
                    <label class="form-label required" for="establisherRevisionNote">{{ __('Catatan revisi (wajib)') }}</label>
                    <textarea class="form-control mb-3" id="establisherRevisionNote" name="note" rows="4" maxlength="4000" required></textarea>
                    <div class="d-flex justify-content-end gap-2">
                        <x-button class="sop-dialog-close">{{ __('Batal') }}</x-button>
                        <x-button variant="danger" type="submit" aria-haspopup="dialog" data-revise-submit
                            data-confirm-title="{{ __('Buat Revisi SOP?') }}"
                            data-confirm-detail="{{ __('Cabang revisi versi berikutnya akan dibuat terhubung ke versi lama dan dikirim ke Drafter beserta catatan revisi.') }}"
                            data-confirm-label="{{ __('Ya, buat revisi') }}"
                            data-confirm-variant="danger"
                            data-confirm-icon="warning">{{ __('Buat Revisi') }}</x-button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif
    @include('partials.sop.dialogs')
@endsection
