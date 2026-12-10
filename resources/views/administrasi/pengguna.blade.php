@extends('layouts.app')

@section('title', 'Pengguna')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Pengguna'],
    ]])
@endsection

@section('page-actions')
    <x-button variant="primary" :href="route('admin.users.create')" data-app-navigate>
        @include('partials.icon', ['path' => 'M12 5v14M5 12h14'])
        Tambah Pengguna
    </x-button>
@endsection

@section('content')
    <div class="d-grid gap-3">
        @if (session('status'))
            <div class="alert alert-success mb-0" role="status">{{ session('status') }}</div>
        @endif

        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover table-vcenter card-table" aria-label="Daftar pengguna">
                    <thead>
                        <tr>
                            <th scope="col">Nama</th>
                            <th scope="col">Username</th>
                            <th scope="col">Email</th>
                            <th scope="col">Peran</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $account)
                            <tr>
                                <th scope="row">{{ $account->name }}</th>
                                <td>{{ $account->username }}</td>
                                <td>{{ $account->email }}</td>
                                <td>{{ $account->isAdministrator() ? 'Admin' : ($account->getRoleNames()->implode(', ') ?: 'User') }}</td>
                                <td><span @class(['badge', 'bg-success-lt' => $account->is_active, 'bg-secondary-lt' => ! $account->is_active])>{{ $account->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td>
                                    <div class="d-flex flex-wrap gap-2">
                                        <x-button :href="route('admin.users.edit', $account)">Edit</x-button>
                                        @unless ($account->is(Auth::guard('web')->user()))
                                            @if ($account->is_active)
                                            <form method="post" action="{{ route('admin.impersonation.store', $account) }}" data-app-native>
                                                    @csrf
                                                    <x-button type="submit">Masuk sebagai</x-button>
                                                </form>
                                            @endif
                                            <form method="post" action="{{ route('admin.users.destroy', $account) }}" onsubmit="return confirm('Hapus akun pengguna ini secara permanen?')">
                                                @csrf
                                                @method('DELETE')
                                                <x-button variant="danger" type="submit">Hapus</x-button>
                                            </form>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6">Belum ada pengguna pada halaman ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($users->hasPages())
                <div class="card-footer">{{ $users->links('pagination::bootstrap-5') }}</div>
            @endif
        </div>

    </div>
@endsection
