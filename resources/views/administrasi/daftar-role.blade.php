@extends('layouts.app')

@section('title', __('Daftar Role'))

@php($fromMatrix = request()->query('from') === 'matrix')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        $fromMatrix
            ? ['label' => 'Matriks Izin', 'route' => 'admin.users.permissions.index']
            : ['label' => 'Pengguna', 'route' => 'admin.users.index'],
        ['label' => 'Daftar Role'],
    ]])
@endsection

@section('page-actions')
    <x-button :href="route($fromMatrix ? 'admin.users.permissions.index' : 'admin.users.index')" data-app-navigate>{{ __('Kembali') }}</x-button>
@endsection

@section('content')
    <div class="d-grid gap-3">
        @if (session('status'))
            <div class="alert alert-success mb-0" role="status">{{ session('status') }}</div>
        @endif

        <form class="card" method="post" action="{{ route('admin.roles.store', $fromMatrix ? ['from' => 'matrix'] : []) }}">
            <div class="card-body">
                @csrf
                <label for="name" class="form-label">{{ __('Nama peran baru') }}</label>
                <input class="form-control @error('name') is-invalid @enderror" id="name" name="name"
                    maxlength="255" value="{{ old('name') }}" required>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <x-button variant="primary" icon="plus" type="submit" class="mt-3">{{ __('Daftarkan Role') }}</x-button>
            </div>
        </form>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-vcenter card-table" aria-label="Peran terdaftar">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Peran Terdaftar') }}</th>
                            <th scope="col" class="text-end">{{ __('Aksi') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($roles as $role)
                            <tr>
                                <th scope="row">{{ $role->name }}</th>
                                <td class="text-end">
                                    @if (in_array($role->name, \App\Models\User::ADMIN_ROLES, true))
                                        <span class="text-body-secondary">{{ __('Bawaan') }}</span>
                                    @else
                                        <form method="post" action="{{ route('admin.roles.destroy', ['role' => $role] + ($fromMatrix ? ['from' => 'matrix'] : [])) }}"
                                            data-confirm-title="{{ __('Hapus') }}"
                                            data-confirm-detail="{{ __('Hapus peran ini? Pengguna dengan peran ini akan kehilangan izin yang berasal dari peran tersebut.') }}"
                                            data-confirm-label="{{ __('Hapus') }}"
                                            data-confirm-variant="danger"
                                            data-confirm-icon="warning">
                                            @csrf
                                            @method('DELETE')
                                            <x-button variant="danger" icon="trash" type="submit" :aria-label="'Hapus peran '.$role->name">{{ __('Hapus') }}</x-button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="2">{{ __('Belum ada peran terdaftar.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($roles->hasPages())
                <div class="card-footer">{{ $roles->links('pagination::bootstrap-5') }}</div>
            @endif
        </div>
    </div>
@endsection
