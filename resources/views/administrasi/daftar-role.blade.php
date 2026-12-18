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

        <x-card :title="__('Peran')" heading-id="roles-heading">
            <x-slot:actions>
                <x-button class="btn-sm btn-icon d-none" data-role-open
                    aria-haspopup="dialog" aria-controls="role-offcanvas" aria-label="{{ __('Tambah peran') }}" title="{{ __('Tambah peran') }}">
                    @include('partials.icon', ['path' => 'M12 5v14M5 12h14'])
                </x-button>
            </x-slot:actions>
            <x-data-table :label="__('Peran terdaftar')">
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
                            <tr><td colspan="2" class="p-0"><x-empty-state>{{ __('Belum ada peran terdaftar.') }}</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
            </x-data-table>
            @if ($roles->hasPages())
                <div class="card-footer">{{ $roles->links() }}</div>
            @endif
            @include('administrasi.editor-peran')
        </x-card>
    </div>
@endsection
