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

    <section class="card" aria-labelledby="sop-uploads-heading">
        <header class="card-header">
            <h2 class="card-title" id="sop-uploads-heading">{{ __('Daftar unggahan SOP') }}</h2>
        </header>
        <div class="table-responsive">
            <table class="table table-vcenter card-table" aria-labelledby="sop-uploads-heading">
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
                            <th scope="row" class="text-break">{{ $upload->title }}</th>
                            <td class="text-break">{{ $upload->original_name }}</td>
                            <td class="text-nowrap">{{ \Illuminate\Support\Number::fileSize((int) $upload->size_bytes, maxPrecision: 1) }}</td>
                            <td class="text-nowrap"><time datetime="{{ $uploadedAt->toAtomString() }}">{{ $uploadedAt->format('d/m/Y H:i') }} WIB</time></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-secondary py-4">{{ __('Belum ada berkas SOP yang diunggah.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($uploads->hasPages())
            <div class="card-footer">{{ $uploads->links('pagination::bootstrap-5') }}</div>
        @endif
    </section>

    <x-modal id="sop-upload-modal" :title="__('Unggah PDF SOP')" :open="$errors->getBag('sopUpload')->any()">
        <form id="sop-upload-form" method="post" action="{{ route('pengelolaan.unggah-sop.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="mb-3">
                <label class="form-label required" for="sop-upload-title">{{ __('Judul SOP') }}</label>
                <input class="form-control @error('title', 'sopUpload') is-invalid @enderror" id="sop-upload-title"
                    name="title" value="{{ is_string(old('title')) ? old('title') : '' }}" maxlength="150" required
                    @error('title', 'sopUpload') aria-invalid="true" aria-describedby="sop-upload-title-error" @enderror>
                @error('title', 'sopUpload')<div class="invalid-feedback" id="sop-upload-title-error">{{ $message }}</div>@enderror
            </div>
            <div>
                <label class="form-label required" for="sop-upload-file">{{ __('Berkas PDF') }}</label>
                <input class="form-control @error('file', 'sopUpload') is-invalid @enderror" id="sop-upload-file"
                    type="file" name="file" accept=".pdf,application/pdf" required
                    @error('file', 'sopUpload') aria-invalid="true" @enderror
                    aria-describedby="{{ $errors->getBag('sopUpload')->has('file') ? 'sop-upload-file-error sop-upload-file-help' : 'sop-upload-file-help' }}">
                @error('file', 'sopUpload')<div class="invalid-feedback" id="sop-upload-file-error">{{ $message }}</div>@enderror
                <div class="form-hint" id="sop-upload-file-help">{{ __('Gunakan berkas PDF dengan ukuran maksimal 10 MB.') }}</div>
            </div>
        </form>
        <x-slot:footer>
            <x-button data-bs-dismiss="modal">{{ __('Batal') }}</x-button>
            <x-button variant="primary" type="submit" form="sop-upload-form">{{ __('Unggah PDF') }}</x-button>
        </x-slot:footer>
    </x-modal>
@endsection
