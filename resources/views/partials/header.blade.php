@php($account = Auth::guard('web')->user())

<header class="navbar navbar-expand-md sticky-top d-print-none app-navbar">
    <div class="container-xl gap-2 flex-nowrap">
        <div class="d-flex align-items-center gap-2 overflow-hidden">
            <button class="btn btn-ghost-secondary btn-icon sidebar-toggle" id="sidebar-toggle" type="button" aria-controls="app-sidebar" aria-expanded="true" aria-label="Tutup sidebar" title="Tutup sidebar">
                @include('partials.icon', ['path' => 'M4 6h16M4 12h16M4 18h16'])
            </button>
            <a class="navbar-brand m-0 d-lg-none fs-3 text-truncate" href="{{ route('dashboard') }}">Sistem Management</a>
            <span class="d-none d-lg-inline text-secondary fw-medium">Rumah Sakit Krakatau Medika</span>
        </div>

        @if ($account)
            <div class="navbar-nav flex-row ms-auto app-account">
                @if ($account->is_active && Route::has(['sop.notifications.index', 'sop.notifications.toasts', 'sop.notifications.read']))
                    @include('partials.sop-notifications')
                @endif
                <div class="nav-item dropdown">
                    <button class="nav-link d-flex align-items-center gap-2 p-0 text-start" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu akun {{ $account->name }}">
                        <span class="avatar avatar-sm bg-primary-lt text-primary">
                            @include('partials.icon', ['path' => 'M8 7a4 4 0 1 0 8 0 4 4 0 1 0-8 0M6 21v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2'])
                        </span>
                        <span class="d-none d-sm-block text-truncate">{{ $account->name }}</span>
                        @include('partials.icon', ['path' => 'm6 9 6 6 6-6'])
                    </button>
                    <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
                        <p class="dropdown-header text-wrap mb-0">{{ $account->name }}</p>
                        <form method="post" action="{{ route('account.logout') }}">
                            @csrf
                            <button class="dropdown-item" type="submit">
                                @include('partials.icon', ['path' => 'M10 4H5v16h5m4-12 4 4-4 4m4-4H9'])
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @else
            <x-button variant="primary" :href="route('account.login')" class="ms-auto flex-shrink-0">Masuk</x-button>
        @endif
    </div>
</header>
