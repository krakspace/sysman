@extends('layouts.app')

@section('title', __('Unggah SOP'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pengelolaan SOP'],
        ['label' => 'Unggah SOP'],
    ]])
@endsection

@section('page-actions')
    <x-button variant="primary" icon="plus" data-bs-toggle="modal" data-bs-target="#sop-upload-modal"
        aria-haspopup="dialog" aria-controls="sop-upload-modal">{{ __('Unggah PDF') }}</x-button>
@endsection

@section('content')
    @if (session('status'))
        <p class="alert alert-success" role="status">{{ __(session('status')) }}</p>
    @endif

    <x-card :title="__('Daftar unggahan SOP')" heading-id="sop-uploads-heading">
        <x-data-table labelledby="sop-uploads-heading">
                <thead>
                    <tr>
                        <th scope="col" class="w-1">{{ __('Aksi') }}</th>
                        <th scope="col">{{ __('Judul SOP') }}</th>
                        <th scope="col">{{ __('Nama berkas') }}</th>
                        <th scope="col">{{ __('Ukuran berkas') }}</th>
                        <th scope="col">{{ __('Waktu unggah') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($uploads as $upload)
                        @php($uploadedAt = \Illuminate\Support\Carbon::parse($upload->created_at)->setTimezone('Asia/Jakarta'))
                        <tr>
                            <td>
                                <x-button class="btn-sm btn-icon" :href="route('pengelolaan.unggah-sop.download', $upload->id)"
                                    :title="__('Unduh PDF')" :aria-label="__('Unduh PDF: :title', ['title' => $upload->title])" data-app-native>
                                    @include('partials.icon', ['paths' => ['M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2', 'M7 11l5 5l5 -5', 'M12 4v12']])
                                </x-button>
                            </td>
                            <th scope="row"><span class="app-truncated-text" data-truncated-text>{{ $upload->title }}</span></th>
                            <td><span class="app-truncated-text" data-truncated-text>{{ $upload->original_name }}</span></td>
                            <td class="text-nowrap">{{ \Illuminate\Support\Number::fileSize((int) $upload->size_bytes, maxPrecision: 1) }}</td>
                            <td class="text-nowrap"><time datetime="{{ $uploadedAt->toAtomString() }}">{{ $uploadedAt->format('d/m/Y H:i') }} WIB</time></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-0"><x-empty-state>{{ __('Belum ada berkas SOP yang diunggah.') }}</x-empty-state></td></tr>
                    @endforelse
                </tbody>
        </x-data-table>
        @if ($uploads->hasPages())
            <div class="card-footer">{{ $uploads->links() }}</div>
        @endif
    </x-card>

    <x-modal id="sop-upload-modal" :title="__('Unggah PDF SOP')" :open="$errors->getBag('sopUpload')->any()">
        <form id="sop-upload-form" method="post" action="{{ route('pengelolaan.unggah-sop.store') }}" enctype="multipart/form-data" data-protect-unsaved>
            @csrf
            <x-form-field class="mb-3" field-id="sop-upload-title" :label="__('Judul SOP')" required :error="$errors->getBag('sopUpload')->first('title')">
                <input class="form-control @error('title', 'sopUpload') is-invalid @enderror" id="sop-upload-title"
                    name="title" value="{{ is_string(old('title')) ? old('title') : '' }}" maxlength="150" required
                    @error('title', 'sopUpload') aria-invalid="true" aria-describedby="sop-upload-title-error" @enderror>
            </x-form-field>
            <x-form-field field-id="sop-upload-file" :label="__('Berkas PDF')" required :error="$errors->getBag('sopUpload')->first('file')"
                :hint="__('Gunakan berkas PDF dengan ukuran maksimal 10 MB.')">
                <input class="form-control @error('file', 'sopUpload') is-invalid @enderror" id="sop-upload-file"
                    type="file" name="file" accept=".pdf,application/pdf" required
                    @error('file', 'sopUpload') aria-invalid="true" @enderror
                    aria-describedby="{{ $errors->getBag('sopUpload')->has('file') ? 'sop-upload-file-error sop-upload-file-help' : 'sop-upload-file-help' }}">
            </x-form-field>
        </form>
        <x-slot:footer>
            <x-button data-bs-dismiss="modal">{{ __('Batal') }}</x-button>
            <x-button variant="primary" type="submit" form="sop-upload-form">{{ __('Unggah PDF') }}</x-button>
        </x-slot:footer>
    </x-modal>
@endsection
