@extends('layouts.app')

@section('title', __('Pengguna'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Pengguna'],
    ]])
@endsection

@section('page-actions')
    <x-button variant="primary" :href="route('admin.users.create')" data-bs-toggle="modal" data-bs-target="#user-create-modal"
        aria-haspopup="dialog" aria-controls="user-create-modal">
        <x-action-icon name="user-plus" />
        {{ __('Tambah Pengguna') }}
    </x-button>
@endsection

@section('content')
    <div class="d-grid gap-3">
        @if (session('status'))
            <div class="alert alert-success mb-0" role="status">{{ session('status') }}</div>
        @endif

        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover table-vcenter card-table" aria-label="{{ __('Daftar pengguna') }}">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Aksi') }}</th>
                            <th scope="col">{{ __('Nama') }}</th>
                            <th scope="col">{{ __('Username') }}</th>
                            <th scope="col">{{ __('Email') }}</th>
                            <th scope="col">{{ __('Peran') }}</th>
                            <th scope="col">{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $account)
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center flex-wrap gap-1">
                                        <x-action-button class="btn-sm" icon="pencil" label="Edit" :aria-label="__('Edit pengguna').' '.$account->name"
                                            :href="route('admin.users.edit', $account)" />
                                        @unless ($account->is(Auth::guard('web')->user()))
                                            @if ($account->is_active)
                                                <form method="post" action="{{ route('admin.impersonation.store', $account) }}" data-app-native>
                                                    @csrf
                                                    <x-action-button class="btn-sm" icon="user-share" label="Masuk sebagai"
                                                        :aria-label="__('Masuk sebagai').' '.$account->name" type="submit" />
                                                </form>
                                            @endif
                                            <form method="post" action="{{ route('admin.users.destroy', $account) }}"
                                                data-confirm-title="{{ __('Hapus Akun') }}"
                                                data-confirm-detail="{{ __('Hapus akun pengguna ini secara permanen?') }}"
                                                data-confirm-label="{{ __('Hapus Akun') }}"
                                                data-confirm-variant="danger"
                                                data-confirm-icon="warning">
                                                @csrf
                                                @method('DELETE')
                                                <x-action-button class="btn-sm text-danger" icon="trash" label="Hapus"
                                                    :aria-label="__('Hapus pengguna').' '.$account->name" type="submit" />
                                            </form>
                                        @endunless
                                    </div>
                                </td>
                                <th scope="row">{{ $account->name }}</th>
                                <td>{{ $account->username }}</td>
                                <td>{{ $account->email }}</td>
                                <td>{{ $account->isAdministrator() ? 'Admin' : ($account->getRoleNames()->implode(', ') ?: 'User') }}</td>
                                <td><x-status-badge :tone="$account->is_active ? 'success' : 'neutral'">{{ $account->is_active ? __('Aktif') : __('Nonaktif') }}</x-status-badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="6">{{ __('Belum ada pengguna pada halaman ini.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($users->hasPages())
                <div class="card-footer">{{ $users->links('pagination::bootstrap-5') }}</div>
            @endif
        </div>

    </div>

    <x-modal id="user-create-modal" :title="__('Tambah Pengguna')"
        :open="($showCreateUser ?? false) || $errors->hasAny(['name', 'username', 'email', 'is_active', 'password'])">
        <form id="user-create-form" method="post" action="{{ route('admin.users.store') }}">
            @include('administrasi.field-pengguna', ['user' => $newUser])
        </form>
        <x-slot:footer>
            <x-button data-bs-dismiss="modal">{{ __('Batal') }}</x-button>
            <x-button variant="primary" type="submit" form="user-create-form"
                data-confirm-title="{{ __('Buat Akun') }}"
                data-confirm-detail="{{ __('Pastikan data akun dan peran pengguna sudah benar.') }}"
                data-confirm-label="{{ __('Buat Akun') }}" data-confirm-icon="question">{{ __('Simpan') }}</x-button>
        </x-slot:footer>
    </x-modal>
@endsection
