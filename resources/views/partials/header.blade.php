@php($account = Auth::guard('web')->user())

<header class="navbar navbar-expand-md sticky-top d-print-none app-navbar">
    <div class="container-fluid gap-2 flex-nowrap">
        <div class="sidebar-heading d-flex align-items-center gap-2">
            <a class="navbar-brand sidebar-brand gap-2 m-0 p-0 fs-4" href="{{ route('dashboard') }}" aria-label="Beranda Sistem Management SOP">
                <span class="sidebar-logo-frame">
                    <img class="sidebar-logo" src="{{ asset('modul-sop-pdf/assets/ihc.png') }}" alt="" width="198" height="83">
                </span>
                <span class="d-none d-sm-inline">Sistem Management SOP</span>
            </a>
            <button class="btn btn-ghost-secondary btn-icon sidebar-toggle flex-shrink-0" id="sidebar-toggle" type="button" aria-controls="app-sidebar" aria-expanded="true" aria-label="Tutup sidebar" title="Tutup sidebar">
                @include('partials.icon', ['path' => 'M4 6h16M4 12h16M4 18h16'])
            </button>
        </div>

        <div class="navbar-nav flex-row align-items-center gap-2 ms-auto app-account">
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
                <x-button variant="primary" :href="route('account.login')" class="flex-shrink-0">Masuk</x-button>
            @endif

            <x-button class="btn-ghost-secondary btn-icon app-theme-toggle flex-shrink-0" id="app-theme-toggle"
                aria-label="Mode gelap" aria-pressed="false" title="Aktifkan mode gelap" hidden>
                {{-- Tabler Icons moon and sun, MIT (see public/tabler/icons/LICENSE). --}}
                @include('partials.icon', ['iconId' => 'theme-moon', 'path' => 'M12 3c.132 0 .263 0 .393 0a7.5 7.5 0 0 0 7.92 12.446a9 9 0 1 1 -8.313 -12.454l0 .008'])
                @include('partials.icon', ['iconId' => 'theme-sun', 'iconHidden' => true, 'path' => 'M8 12a4 4 0 1 0 8 0a4 4 0 1 0 -8 0 M3 12h1m8 -9v1m8 8h1m-9 8v1m-6.4 -15.4l.7 .7m12.1 -.7l-.7 .7m0 11.4l.7 .7m-12.1 -.7l-.7 .7'])
            </x-button>
        </div>
    </div>
</header>
