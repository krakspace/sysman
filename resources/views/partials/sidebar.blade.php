@php
    $currentRoute = request()->route()?->getName();
    $sidebarUser = Auth::guard('web')->user();
    $pageAccess = \App\Http\Middleware\EnsurePageAccess::class;
    $sectionIcons = [
        'Pengelolaan SOP' => 'M4 7V4h6l2 2h8v14H4V7Zm0 2h16',
        'Pustaka SOP' => 'M4 4h5v16H4zm5 0h5v16H9zm5 2 4.5-1.5L22 19l-4.5 1.5L14 6Z',
        'Verifikasi Dokumen' => 'M12 3 5 6v5c0 5 3 8 7 10 4-2 7-5 7-10V6l-7-3Zm-3 9 2 2 4-4',
        'Administrasi' => 'M4 7h16M4 12h16M4 17h16M8 5v4m8 1v4m-6 1v4',
    ];
@endphp

<aside class="navbar navbar-vertical navbar-expand-lg d-print-none app-sidebar" id="app-sidebar">
    <div class="container-fluid">
        <nav class="navbar-collapse" id="sidebar-nav" aria-label="{{ __('Menu utama') }}">
            <ul class="navbar-nav">
                <li @class(['nav-item', 'active' => $currentRoute === 'dashboard'])>
                    <a class="nav-link" href="{{ route('dashboard') }}" @if ($currentRoute === 'dashboard') aria-current="page" @endif>
                        <span class="nav-link-icon">
                            @include('partials.icon', ['path' => 'M3 10.5 12 3l9 7.5M5 9v12h5v-6h4v6h5V9'])
                        </span>
                        <span class="nav-link-title">{{ __('Beranda') }}</span>
                    </a>
                </li>

                @foreach (config('sidebar') as $sectionLabel => $items)
                    @php
                        if ($sidebarUser) {
                            $items = array_filter($items, fn ($page) => match ($page) {
                                'admin.users.index' => \App\Http\Middleware\EnsureSuperAdmin::allows(request()),
                                $pageAccess::SOP_LIBRARY => $pageAccess::allows(request(), $page)
                                    || $pageAccess::allows(request(), $pageAccess::SOP_MASTER_LIST),
                                default => $pageAccess::allows(request(), $page),
                            });
                        }
                        $sectionIsActive = in_array($currentRoute, $items, true)
                            || (in_array('admin.users.index', $items, true) && request()->routeIs('admin.users.*', 'admin.roles.*'));
                        $menuId = 'sidebar-section-'.$loop->iteration;
                    @endphp
                    @continue($items === [])

                    <li @class(['nav-item', 'active' => $sectionIsActive])>
                        <button class="nav-link dropdown-toggle w-100 text-start" type="button" data-bs-toggle="collapse"
                            data-bs-target="#{{ $menuId }}" aria-controls="{{ $menuId }}" aria-expanded="{{ $sectionIsActive ? 'true' : 'false' }}">
                            <span class="nav-link-icon">
                                @include('partials.icon', ['path' => $sectionIcons[$sectionLabel] ?? 'M5 6h14M5 12h14M5 18h14'])
                            </span>
                            <span class="nav-link-title">{{ __($sectionLabel) }}</span>
                        </button>

                        <ul id="{{ $menuId }}" @class(['collapse', 'list-unstyled', 'sidebar-submenu', 'mb-0', 'show' => $sectionIsActive])>
                            @foreach ($items as $label => $routeName)
                                <li @class(['nav-item', 'active' => $currentRoute === $routeName])>
                                    <a class="nav-link" href="{{ route($routeName) }}"
                                        @if ($routeName === 'admin.users.index') data-app-tab-home @endif
                                        @if ($currentRoute === $routeName) aria-current="page" @endif>
                                        {{ __($label) }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        </nav>
        @if ($sidebarUser)
            <form class="app-sidebar-logout" method="post" action="{{ route('account.logout') }}" data-app-native
                data-confirm-title="{{ __('Keluar dari akun?') }}"
                data-confirm-detail="{{ __('Anda perlu masuk kembali untuk melanjutkan.') }}"
                data-confirm-label="{{ __('Keluar') }}" data-confirm-variant="danger" data-confirm-icon="warning"
                data-logout-countdown="3" data-logout-countdown-title="{{ __('Sedang keluar') }}"
                data-logout-countdown-message="{{ __('Anda akan keluar dalam :seconds detik.') }}">
                @csrf
                <x-button type="submit" class="btn-ghost-danger w-100 justify-content-start">
                    @include('partials.icon', ['path' => 'M10 4H5v16h5m4-12 4 4-4 4m4-4H9'])
                    {{ __('Keluar') }}
                </x-button>
            </form>
        @endif
    </div>
</aside>
