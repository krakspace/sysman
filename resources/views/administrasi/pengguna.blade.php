@extends('layouts.app')

@php($editingUser = $editingUser ?? null)

@section('title', __('Pengguna'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Pengguna'],
    ]])
@endsection

@section('content')
    <div class="d-grid gap-3">
        @if (session('status'))
            <div class="alert alert-success mb-0" role="status">{{ __(session('status')) }}</div>
        @endif

        <x-card :title="__('Daftar pengguna')" heading-id="users-heading">
            <x-slot:actions>
                <x-action-button variant="primary" class="btn-sm" icon="user-plus" label="Tambah Pengguna"
                    :href="route('admin.users.create', $filters)" :data-bs-toggle="$editingUser ? null : 'modal'"
                    :data-bs-target="$editingUser ? null : '#user-create-modal'" :data-app-navigate="$editingUser ? 'true' : null"
                    aria-haspopup="dialog" :aria-controls="$editingUser ? null : 'user-create-modal'" />
            </x-slot:actions>
            <search class="card-body border-bottom" aria-label="{{ __('Cari pengguna') }}">
                <form action="{{ route('admin.users.index') }}" method="get" class="row g-2 align-items-end">
                    <div class="col-12 col-lg">
                        <label class="form-label" for="user-search">{{ __('Cari nama, username, email, atau NIK') }}</label>
                        <input class="form-control" type="search" id="user-search" name="q" maxlength="180" value="{{ $search }}">
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="form-label" for="user-role-filter">{{ __('Peran') }}</label>
                        <select class="form-select" id="user-role-filter" name="role">
                            <option value="">{{ __('Semua peran') }}</option>
                            @foreach ($roles as $role)
                                <option value="{{ $role->uuid }}" @selected($roleFilter === $role->uuid)>{{ $role->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="user-status-filter">{{ __('Status') }}</label>
                        <select class="form-select" id="user-status-filter" name="status">
                            <option value="">{{ __('Semua status') }}</option>
                            <option value="aktif" @selected($statusFilter === 'aktif')>{{ __('Aktif') }}</option>
                            <option value="nonaktif" @selected($statusFilter === 'nonaktif')>{{ __('Nonaktif') }}</option>
                        </select>
                    </div>
                    <div class="col-auto d-flex gap-2">
                        <x-button variant="primary" type="submit">{{ __('Cari') }}</x-button>
                        @if ($filters !== [])
                            <x-button :href="route('admin.users.index')" data-app-navigate>{{ __('Reset') }}</x-button>
                        @endif
                    </div>
                </form>
            </search>
            <x-data-table :label="__('Daftar pengguna')">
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
                            @php($hasEditModal = $editingUser?->is($account))
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center flex-wrap gap-1">
                                        <x-action-button class="btn-sm" icon="pencil" label="Edit" :aria-label="__('Edit pengguna').' '.$account->name"
                                            :href="route('admin.users.edit', ['user' => $account, ...$filters, 'page' => $users->currentPage() > 1 ? $users->currentPage() : null])"
                                            aria-haspopup="dialog" :aria-controls="$hasEditModal ? 'user-edit-modal' : null"
                                            :data-bs-toggle="$hasEditModal ? 'modal' : null" :data-bs-target="$hasEditModal ? '#user-edit-modal' : null" />
                                        @unless ($account->is(Auth::guard('web')->user()))
                                            @if ($account->is_active)
                                                <form method="post" action="{{ route('admin.impersonation.store', $account) }}" data-app-native>
                                                    @csrf
                                                    <x-action-button class="btn-sm" icon="user-share" label="Masuk sebagai"
                                                        :aria-label="__('Masuk sebagai').' '.$account->name" type="submit" />
                                                </form>
                                            @endif
                                            <form method="post" action="{{ route('admin.users.destroy', ['user' => $account, ...$filters]) }}"
                                                data-confirm-title="{{ __('Hapus Akun') }}"
                                                data-confirm-detail="{{ __('Hapus akun pengguna ini secara permanen?') }}"
                                                data-confirm-label="{{ __('Hapus Akun') }}"
                                                data-confirm-variant="danger"
                                                data-confirm-icon="warning">
                                                @csrf
                                                @method('DELETE')
                                                <x-action-button class="btn-sm" variant="outline-danger" icon="trash" label="Hapus"
                                                    :aria-label="__('Hapus pengguna').' '.$account->name" type="submit" />
                                            </form>
                                        @endunless
                                    </div>
                                </td>
                                <th scope="row"><span class="app-truncated-text" data-truncated-text>{{ $account->name }}</span></th>
                                <td><span class="app-truncated-text" data-truncated-text>{{ $account->username }}</span></td>
                                <td><span class="app-truncated-text" data-truncated-text>{{ $account->email }}</span></td>
                                <td><span class="app-truncated-text" data-truncated-text>{{ $account->isAdministrator() ? 'Admin' : ($account->getRoleNames()->implode(', ') ?: 'User') }}</span></td>
                                <td><x-status-badge :tone="$account->is_active ? 'success' : 'neutral'">{{ $account->is_active ? __('Aktif') : __('Nonaktif') }}</x-status-badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-0"><x-empty-state>{{ __($filters === [] ? 'Belum ada pengguna pada halaman ini.' : 'Pengguna tidak ditemukan.') }}</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
            </x-data-table>
            @if ($users->hasPages())
                <div class="card-footer">{{ $users->links() }}</div>
            @endif
        </x-card>

    </div>

    @include('administrasi.form-pengguna', [
        'user' => $editingUser ?? $newUser,
        'open' => $editingUser !== null || ($showCreateUser ?? false) || $errors->getBag('userCreate')->any(),
    ])
@endsection
