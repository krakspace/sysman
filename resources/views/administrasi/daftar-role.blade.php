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
    @php($roleContext = $fromMatrix ? ['from' => 'matrix'] : [])

    <div class="d-grid gap-3" data-role-management>
        @if (session('status'))
            <div class="alert alert-success mb-0" role="status">{{ __(session('status')) }}</div>
        @endif

        <div class="card">
            <header class="card-header d-flex justify-content-between gap-2">
                <h2 class="card-title">{{ __('Peran') }}</h2>
                <x-button class="btn-sm btn-icon d-none" data-role-open
                    aria-haspopup="dialog" aria-controls="role-offcanvas" aria-label="{{ __('Tambah peran') }}" title="{{ __('Tambah peran') }}">
                    @include('partials.icon', ['path' => 'M12 5v14M5 12h14'])
                </x-button>
            </header>
            <div class="table-responsive">
                <table class="table table-vcenter card-table" aria-label="{{ __('Peran terdaftar') }}">
                    <thead>
                        <tr>
                            <th scope="col" class="w-1">{{ __('Aksi') }}</th>
                            <th scope="col">{{ __('Peran Terdaftar') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($roles as $role)
                            <tr>
                                <td>
                                    @if (in_array($role->name, \App\Models\User::ADMIN_ROLES, true))
                                        <span class="text-body-secondary">{{ __('Bawaan') }}</span>
                                    @else
                                        @include('administrasi.aksi-peran')
                                    @endif
                                </td>
                                <th scope="row"><span class="app-truncated-text" data-truncated-text>{{ $role->name }}</span></th>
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
            @include('administrasi.editor-peran')
        </div>
    </div>
@endsection
