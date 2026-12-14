@php($account = Auth::guard('web')->user())

<header class="navbar navbar-expand-md sticky-top d-print-none app-navbar">
    <div class="container-xl gap-2 flex-nowrap">
        <div class="sidebar-heading d-flex align-items-center gap-2">
            <a class="navbar-brand sidebar-brand gap-2 m-0 p-0 fs-4" href="{{ route('dashboard') }}">
                <span class="sidebar-logo-frame">
                    <img class="sidebar-logo" src="{{ asset('modul-sop-pdf/assets/ihc.png') }}" alt="" width="198" height="83">
                </span>
                <span>{{ __('Sistem Management SOP') }}</span>
            </a>
            <button class="btn btn-ghost-secondary btn-icon sidebar-toggle flex-shrink-0" id="sidebar-toggle" type="button" aria-controls="app-sidebar" aria-expanded="true" aria-label="{{ __('Tutup sidebar') }}" title="{{ __('Tutup sidebar') }}">
                @include('partials.icon', ['path' => 'M4 6h16M4 12h16M4 18h16'])
            </button>
        </div>

        @if ($account)
            <div class="navbar-nav flex-row align-items-center gap-2 ms-auto app-account">
                @include('partials.theme-toggle')
                @include('partials.locale-switcher')
                @if ($account->is_active && Route::has(['sop.notifications.index', 'sop.notifications.toasts', 'sop.notifications.read']))
                    @include('partials.sop-notifications')
                @endif
                <div class="nav-item dropdown">
                    <button class="nav-link d-flex align-items-center gap-2 p-0 text-start" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Menu akun :name', ['name' => $account->name]) }}">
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
                                {{ __('Keluar') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @else
            <div class="navbar-nav flex-row align-items-center gap-2 ms-auto flex-shrink-0">
                @include('partials.theme-toggle')
                @include('partials.locale-switcher')
                <x-button variant="primary" :href="route('account.login')">{{ __('Masuk') }}</x-button>
            </div>
        @endif
    </div>
</header>
