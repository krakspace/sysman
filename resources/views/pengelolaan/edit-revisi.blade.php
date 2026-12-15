@extends('layouts.app')
@section('title', __('Edit revisi SOP'))
@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Draf SOP', 'route' => 'pengelolaan.draf-sop'],
        ['label' => 'Edit revisi SOP'],
    ]])
@endsection
@section('content')
    @include('partials.sop.assets')
    <div id="sop-module-root" class="sop-module" data-page-mode="revision-draft"
        data-revision-document="{{ json_encode($revision['document'], JSON_THROW_ON_ERROR) }}"
        data-title="{{ $revision['title'] }}" data-number="{{ $revision['number'] }}" data-revision="{{ $revision['revision'] }}"
        data-related-unit-options="{{ json_encode($revision['organizations'], JSON_THROW_ON_ERROR) }}"
        data-lock-version="{{ $revision['lock_version'] }}" data-csrf="{{ csrf_token() }}"
        data-save-url="{{ $revision['actions']['edit_url'] }}" data-submit-url="{{ $revision['actions']['submit_url'] }}"
        data-submissions-url="{{ route('pengelolaan.dalam-pengajuan') }}">
        <div class="alert alert-warning mb-3">
            <div><strong>{{ __('Catatan revisi') }}</strong><p class="sop-note mb-0">{{ $revision['return_note'] ?? 'Catatan tidak tersedia.' }}</p></div>
        </div>
        <p id="revisionError" class="alert alert-danger" role="alert" hidden></p>
        <x-button :href="route('sop.review.show', $revision['version_id'])" class="mb-3">{{ __('Atur approver dan akses unit') }}</x-button>
        @include('partials.sop.editor-preview-cards', ['editorTitle' => 'Formulir revisi', 'submitLabel' => 'Ajukan ulang', 'saveRevision' => true])
    </div>
    @include('partials.sop.dialogs')
@endsection
