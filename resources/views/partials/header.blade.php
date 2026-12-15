@php($account = Auth::guard('web')->user())

<header class="navbar navbar-expand-md sticky-top d-print-none app-navbar">
    <div class="container-fluid gap-2 flex-nowrap">
        <div class="sidebar-heading d-flex align-items-center gap-2">
            <a class="navbar-brand sidebar-brand gap-2 m-0 p-0 fs-4" href="{{ route('dashboard') }}" aria-label="{{ __('Beranda') }} · {{ __('Sistem Management SOP') }}">
                <span class="sidebar-logo-frame">
                    <img class="sidebar-logo" src="{{ asset('modul-sop-pdf/assets/ihc.png') }}" alt="" width="198" height="83">
                </span>
                <span class="d-none d-sm-inline">{{ __('Sistem Management SOP') }}</span>
            </a>
            <button class="btn btn-ghost-secondary btn-icon sidebar-toggle flex-shrink-0" id="sidebar-toggle" type="button" aria-controls="app-sidebar" aria-expanded="true" aria-label="{{ __('Tutup sidebar') }}" title="{{ __('Tutup sidebar') }}">
                @include('partials.icon', ['path' => 'M4 6h16M4 12h16M4 18h16'])
            </button>
        </div>

        @if ($account)
            <nav id="app-page-tabs" class="app-page-tabs" aria-label="{{ __('Tab halaman') }}" hidden>
                <ul class="app-page-tabs__list list-unstyled mb-0"></ul>
                <template data-page-tab-close-icon>
                    @include('partials.icon', ['name' => 'x'])
                </template>
                <button class="app-page-tabs__add" type="button" aria-label="{{ __('Buka halaman dari menu') }}" title="{{ __('Buka halaman dari menu') }}">
                    <span aria-hidden="true">+</span>
                </button>
            </nav>
        @endif

        <div class="navbar-nav flex-row align-items-center gap-1 gap-md-2 ms-auto app-account">
            @if ($account)
                @if ($account->is_active && Route::has(['sop.notifications.index', 'sop.notifications.toasts', 'sop.notifications.read']))
                    @include('partials.sop-notifications')
                @endif
                <div class="app-account-identity d-flex align-items-center gap-2" title="{{ $account->name }}">
                    <span class="avatar avatar-sm bg-primary-lt flex-shrink-0">
                        @include('partials.icon', ['path' => 'M8 7a4 4 0 1 0 8 0 4 4 0 1 0-8 0M6 21v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2'])
                    </span>
                    <span class="d-none d-sm-block text-truncate">{{ $account->name }}</span>
                </div>
            @else
                <x-button variant="primary" :href="route('account.login')" class="flex-shrink-0">{{ __('Masuk') }}</x-button>
            @endif

            @include('partials.locale-switcher')
            @include('partials.theme-toggle')
        </div>
    </div>
</header>
