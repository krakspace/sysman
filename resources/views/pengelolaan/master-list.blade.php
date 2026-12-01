@extends('layouts.app')
@section('title', 'Master List SOP')
@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pustaka SOP'],
        ['label' => 'Master List SOP'],
    ]])
@endsection
@section('content')
    @include('pengelolaan.sop-errors')
    @if (\App\Http\Middleware\EnsureSuperAdmin::allows(request()))
        <div class="card mb-3"><div class="card-body">
            <h2>Tambah acuan SOP</h2>
            <form method="post" action="{{ route('sop.master.store') }}" class="row g-2">
                @csrf
                <label class="col-md form-label">Organisasi <input class="form-control" name="organization_id" required maxlength="255"></label>
                <label class="col-md form-label">Judul acuan <input class="form-control" name="title" required maxlength="180"></label>
                <label class="col-md form-label">ID SOP (opsional) <input class="form-control" name="sop_id" maxlength="36"></label>
                <div class="col-auto align-self-center"><button class="btn btn-primary">Tambah</button></div>
            </form>
        </div></div>
    @endif
    <div class="card"><div class="card-body">
        @forelse ($entries as $entry)
            <section class="border-bottom pb-3 mb-3">
                <h2 class="h3">{{ $entry->title }}</h2>
                <p>{{ $entry->organization_id }} · {{ $entry->availability }}</p>
                @if (\App\Http\Middleware\EnsureSuperAdmin::allows(request()))
                    <details>
                        <summary>Edit acuan</summary>
                        <form method="post" action="{{ route('sop.master.update', $entry->id) }}" class="row g-2 my-2">
                            @csrf
                            @method('PATCH')
                            <label class="col-md form-label">Organisasi <input class="form-control" name="organization_id" value="{{ $entry->organization_id }}" required maxlength="255"></label>
                            <label class="col-md form-label">Judul acuan <input class="form-control" name="title" value="{{ $entry->title }}" required maxlength="180"></label>
                            <label class="col-md form-label">ID SOP (opsional) <input class="form-control" name="sop_id" value="{{ $entry->sop_id }}" maxlength="36"></label>
                            <div class="col-auto align-self-center"><button class="btn btn-primary">Simpan</button></div>
                        </form>
                        <form method="post" action="{{ route('sop.master.destroy', $entry->id) }}">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-outline-danger">Hapus acuan</button>
                        </form>
                    </details>
                @endif
            </section>
        @empty
            <p class="mb-0">Daftar acuan masih kosong.</p>
        @endforelse
        {{ $entries->links() }}
    </div></div>
@endsection
