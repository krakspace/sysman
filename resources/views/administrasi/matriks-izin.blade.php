@extends('layouts.app')

@section('title', 'Matriks Izin')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Matriks Izin'],
    ]])
@endsection

@section('page-actions')
    <a class="btn btn-outline-secondary" href="{{ route('admin.roles.index', ['from' => 'matrix']) }}">Daftar Role</a>
@endsection

@section('content')
    <div class="d-grid gap-3">
        @if (session('status'))
            <div class="alert alert-success mb-0" role="status">{{ session('status') }}</div>
        @endif

        @if ($selectedRole)
            <form class="card" method="get" action="{{ route('admin.users.permissions.index') }}">
                <div class="card-body">
                    <label for="matrix-role" class="form-label">Pilih Peran</label>
                    <div class="d-flex flex-wrap gap-2">
                        <select class="form-select w-auto mw-100" id="matrix-role" name="role">
                            @foreach ($roles as $role)
                                <option value="{{ $role->uuid }}" @selected($role->is($selectedRole))>{{ $role->name }}</option>
                            @endforeach
                        </select>
                        <noscript><button class="btn btn-outline-secondary" type="submit">Tampilkan Izin</button></noscript>
                    </div>
                </div>
            </form>
            @include('administrasi.izin-peran', ['role' => $selectedRole])
        @else
            <div class="card"><p class="card-body mb-0">Belum ada peran yang dapat diatur.</p></div>
        @endif
    </div>
@endsection

@if ($selectedRole)
    @push('scripts')
        <script>
            document.getElementById('matrix-role').addEventListener('change', (event) => {
                event.currentTarget.form.requestSubmit();
            });
        </script>
    @endpush
@endif
