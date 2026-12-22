@extends('layouts.app')

@section('title', __('Aktivitas Admin'))
@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Aktivitas Admin'],
    ]])
@endsection

@section('content')
    @php
        $types = ['user' => __('Pengguna'), 'role' => __('Peran'), 'permission' => __('Izin'), 'session' => __('Sesi')];
        $actions = ['created' => __('Ditambahkan'), 'updated' => __('Diperbarui'), 'deleted' => __('Dihapus'), 'login' => __('Masuk'), 'logout' => __('Keluar'), 'impersonation_start' => __('Masuk sebagai'), 'impersonation_end' => __('Selesai masuk sebagai')];
        $labels = ['name' => __('Nama'), 'username' => __('Username'), 'email' => __('Email'), 'employee_code' => __('NIK'), 'phone_number' => __('Nomor telepon'), 'organization_id' => __('ID organisasi'), 'organization_code' => __('Kode organisasi'), 'job_title' => __('Jabatan'), 'is_active' => __('Status'), 'roles' => __('Peran'), 'permissions' => __('Izin'), 'password_changed' => __('Password diperbarui')];
        $display = fn ($value) => match (true) {
            is_bool($value) => $value ? __('Ya') : __('Tidak'),
            is_array($value) => implode(', ', $value) ?: '—',
            default => filled($value) ? $value : '—',
        };
    @endphp
    <x-card :title="__('Riwayat perubahan')" heading-id="admin-activity-heading">
        <div class="card-body">
            <form method="get" action="{{ route('administrasi.aktivitas-admin') }}" class="row g-2 align-items-end">
                <x-form-field class="col-md" field-id="activity-search" :label="__('Cari pelaku atau data')">
                    <input class="form-control" id="activity-search" name="q" value="{{ $search }}" maxlength="180">
                </x-form-field>
                <x-form-field class="col-md" field-id="activity-type" :label="__('Jenis data')">
                    <select class="form-select" name="type" id="activity-type">
                        <option value="">{{ __('Semua') }}</option>
                        @foreach ($types as $value => $label)
                            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-form-field>
                <div class="col-auto"><x-button variant="primary" type="submit">{{ __('Cari') }}</x-button></div>
            </form>
        </div>
        <x-data-table :label="__('Aktivitas Admin')">
            <thead><tr>
                <th scope="col">{{ __('Waktu') }}</th>
                <th scope="col">{{ __('Pelaku') }}</th>
                <th scope="col">{{ __('Jenis data') }}</th>
                <th scope="col">{{ __('Nama') }}</th>
                <th scope="col">{{ __('Aksi') }}</th>
                <th scope="col">{{ __('Perubahan') }}</th>
            </tr></thead>
            <tbody>
                @forelse ($activities as $activity)
                    @php($changes = json_decode($activity->changes, true))
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($activity->created_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
                        <td><span class="app-truncated-text" data-truncated-text>{{ $activity->actor_name }}</span></td>
                        <td>{{ $types[$activity->target_type] }}</td>
                        <td><span class="app-truncated-text" data-truncated-text>{{ $activity->target_name }}</span></td>
                        <td><x-status-badge :tone="$activity->action === 'deleted' ? 'danger' : 'neutral'">{{ $actions[$activity->action] }}</x-status-badge></td>
                        <td>
                            @if (empty($changes))
                                <span class="text-secondary">—</span>
                            @else
                                <details>
                                    <summary class="text-primary">{{ __('Lihat perubahan') }}</summary>
                                    <dl class="mb-0 mt-2 text-break">
                                        @foreach ($changes as $field => $change)
                                            <dt>{{ $labels[$field] ?? $field }}</dt>
                                            <dd>{{ $display($change['before']) }} → {{ $display($change['after']) }}</dd>
                                        @endforeach
                                    </dl>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state>{{ $search !== '' || $type !== '' ? __('Tidak ada aktivitas yang sesuai pencarian.') : __('Aktivitas admin akan muncul setelah login, logout, atau perubahan data pengguna, peran, dan izin.') }}</x-empty-state></td></tr>
                @endforelse
            </tbody>
        </x-data-table>
        @if ($activities->hasPages()) <div class="card-footer">{{ $activities->links() }}</div> @endif
    </x-card>
@endsection
