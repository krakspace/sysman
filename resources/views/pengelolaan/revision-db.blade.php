@extends('layouts.app')

@section('title', 'Revisi '.$document->revision.' — '.$document->title)
@include('partials.sop.unit-assets')

@section('content')
    <a class="btn btn-link p-0 mb-3" href="{{ route('pengelolaan.dalam-pengajuan') }}">{{ __('Kembali ke Dalam Pengajuan') }}</a>
    @if ($document->previous_version_id)
        <x-button :href="route('sop.revisions.edit', $document->id)" class="ms-2 mb-3">{{ __('Buka editor dengan pratinjau PDF') }}</x-button>
    @endif
    @include('partials.sop.errors')
    @if (session('review_status'))
        <div class="alert alert-success" role="status">{{ session('review_status') }}</div>
    @endif
    @if (filled($detail['return_note']))
        <div class="alert alert-warning">
            <strong>{{ __('Catatan revisi') }}</strong>
            <p class="mb-0 text-break">{{ $detail['return_note'] }}</p>
        </div>
    @endif
    <div class="card mb-3">
        <div class="card-body">
            <form method="post" action="{{ $detail['actions']['edit_url'] }}" data-approval-editor>
                @csrf
                @method('PATCH')
                <input type="hidden" name="lock_version" value="{{ $detail['lock_version'] }}">
                <label for="revision-title" class="form-label">{{ __('Judul SOP') }}</label>
                <input class="form-control mb-3" id="revision-title" name="title" value="{{ old('title', $document->title) }}" maxlength="180" required>
                @foreach (['unit' => 'Unit penyusun', 'definition' => 'Pengertian', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'related' => 'Unit terkait'] as $field => $label)
                    <label for="revision-{{ $field }}" class="form-label">{{ $label }}</label>
                    <textarea class="form-control mb-3" id="revision-{{ $field }}" name="document[{{ $field }}]" rows="{{ $field === 'unit' ? 1 : 3 }}" maxlength="{{ $field === 'unit' ? 110 : 30000 }}">{{ old('document.'.$field, $fields[$field] ?? '') }}</textarea>
                @endforeach
                <label for="revision-procedure" class="form-label">{{ __('Prosedur') }}</label>
                <textarea class="form-control mb-3" id="revision-procedure" name="procedure_text" rows="8" maxlength="30000" required>{{ old('procedure_text', $procedure) }}</textarea>
                @php($visibility = old('visibility', $detail['visibility']))
                <label for="revision-visibility" class="form-label">Visibilitas</label>
                <select class="form-select mb-3" id="revision-visibility" name="visibility" data-unit-visibility>
                    <option value="private" @selected($visibility === 'private')>{{ __('Privat') }}</option>
                    <option value="public" @selected($visibility === 'public')>{{ __('Publik') }}</option>
                    @if ($detail['visibility'] === 'shared')
                        <option value="shared" @selected($visibility === 'shared')>{{ __('Dibagikan') }}</option>
                    @endif
                </select>
                @include('partials.sop.unit-fields', ['unitAccess' => $detail['unit_access'], 'prefix' => 'revision'])
                @include('partials.sop.review.approval-editor')
                <x-button variant="primary" type="submit">{{ __('Simpan perubahan') }}</x-button>
                <x-button type="submit" name="submit_after_save" value="1"
                    data-confirm-title="{{ __('Ajukan Draft') }}"
                    data-confirm-detail="{{ __('Yakin ingin mengajukan SOP ini?') }}"
                    data-confirm-label="{{ __('Ajukan Draft') }}"
                    data-confirm-icon="question">{{ $document->previous_version_id ? __('Ajukan ulang') : __('Ajukan SOP') }}</x-button>
            </form>
        </div>
    </div>
    @include('partials.sop.unit-access-status', ['unitAccess' => $detail['unit_access']])
@endsection
