@extends('layouts.app')
@section('title', __('Master List SOP'))
@php($canManageEntries = \App\Http\Middleware\EnsureSuperAdmin::allows(request()))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pustaka SOP'],
        ['label' => 'Master List SOP'],
    ]])
@endsection
@if (($usesSimsop ?? false) && $canManageEntries)
    @section('page-actions')
        <x-action-button variant="primary" icon="plus" label="Tambah acuan SOP" :icon-only="false"
            data-bs-toggle="modal" data-bs-target="#master-create-modal" aria-haspopup="dialog" aria-controls="master-create-modal" />
    @endsection
@endif

@section('content')
    @if ($usesSimsop ?? false)
        @include('partials.sop.master-list')
    @else
    @include('partials.sop.errors')
    @if ($canManageEntries)
        @include('partials.sop.confirmation')
        <div class="card mb-3"><div class="card-body">
            <h2>{{ __('Tambah acuan SOP') }}</h2>
            <form method="post" action="{{ route('sop.master.store') }}" class="row g-2">
                @csrf
                <label class="col-md form-label">{{ __('Organisasi (opsional)') }} <input class="form-control" name="organization_id" maxlength="255"></label>
                <label class="col-md form-label">{{ __('Judul acuan') }} <input class="form-control" name="title" required maxlength="180"></label>
                <label class="col-md form-label">{{ __('ID SOP (opsional)') }} <input class="form-control" name="sop_id" maxlength="36"></label>
                <div class="col-auto align-self-center"><x-action-button variant="primary" type="submit" icon="plus" label="Tambah" :icon-only="false" /></div>
            </form>
        </div></div>
    @endif
    <div class="card"><div class="card-body">
        @forelse ($entries as $entry)
            <section class="border-bottom pb-3 mb-3">
                <h2 class="h3">{{ $entry->title ?? __('SOP tanpa judul') }}</h2>
                @if (filled($entry->number ?? null))<div class="text-secondary">{{ $entry->number }}</div>@endif
                <p>
                    @if (filled($entry->organization_id)){{ $entry->organization_id }} &middot; @endif
                    <x-status-badge :status="$entry->availability" />
                </p>
                @if ($canManageEntries)
                    <details>
                        <summary><x-action-icon name="pencil" /> {{ __('Edit acuan') }}</summary>
                        <form method="post" action="{{ route('sop.master.update', $entry->id) }}" class="row g-2 my-2">
                            @csrf
                            @method('PATCH')
                            <label class="col-md form-label">{{ __('Organisasi (opsional)') }} <input class="form-control" name="organization_id" value="{{ $entry->organization_id }}" maxlength="255"></label>
                            <label class="col-md form-label">{{ __('Judul acuan') }} <input class="form-control" name="title" value="{{ $entry->title }}" required maxlength="180"></label>
                            <label class="col-md form-label">{{ __('ID SOP (opsional)') }} <input class="form-control" name="sop_id" value="{{ $entry->sop_id }}" maxlength="36"></label>
                            <div class="col-auto align-self-center"><x-action-button variant="primary" type="submit" icon="device-floppy" label="Simpan" :icon-only="false" /></div>
                        </form>
                        <form method="post" action="{{ route('sop.master.destroy', $entry->id) }}">
                            @csrf
                            @method('DELETE')
                            <x-action-button variant="danger" type="submit" icon="trash" label="Hapus acuan" :icon-only="false" aria-haspopup="dialog"
                                data-confirm-title="{{ __('Yakin ingin menghapus acuan ini?') }}"
                                data-confirm-detail="{{ __('Acuan akan dihapus dari Master List SOP.') }}"
                                data-confirm-label="{{ __('Ya, hapus acuan') }}" data-confirm-variant="danger" />
                        </form>
                    </details>
                @endif
            </section>
        @empty
            <p class="mb-0">{{ __('Daftar acuan masih kosong.') }}</p>
        @endforelse
        {{ $entries->links() }}
    </div></div>
    @if (isset($unlinked) && ($unlinked->isNotEmpty() || $unlinked->hasPages()))
        <section class="card mt-3">
            <div class="card-body">
                <h2>{{ __('SOP ditetapkan yang belum ditautkan ke acuan') }}</h2>
                <ul class="list-group list-group-flush">
                    @foreach ($unlinked as $document)
                        <li class="list-group-item">
                            <strong>{{ $document->number }} &middot; {{ $document->title }}</strong>
                            <div><x-status-badge tone="success">{{ __('Berlaku') }}</x-status-badge></div>
                            @if (\App\Http\Middleware\EnsureSuperAdmin::allows(request()))
                                <small>{{ __('ID SOP') }} <code>{{ $document->sop_id }}</code></small>
                            @endif
                        </li>
                    @endforeach
                </ul>
                {{ $unlinked->links() }}
            </div>
        </section>
    @endif
    @endif
@endsection
