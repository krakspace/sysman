@php
    $currentRoute = request()->route()?->getName();
    $isSimulation = request()->routeIs('sim.*');
    $homeRoute = $isSimulation ? 'sim.index' : 'dashboard';
    $sidebarUser = Auth::guard($isSimulation ? 'simulation' : 'web')->user();
    $sectionIcons = [
        'Pengelolaan SOP' => 'M4 7V4h6l2 2h8v14H4V7Zm0 2h16',
        'Pustaka SOP' => 'M4 4h5v16H4zm5 0h5v16H9zm5 2 4.5-1.5L22 19l-4.5 1.5L14 6Z',
        'Verifikasi Dokumen' => 'M12 3 5 6v5c0 5 3 8 7 10 4-2 7-5 7-10V6l-7-3Zm-3 9 2 2 4-4',
        'Administrasi' => 'M4 7h16M4 12h16M4 17h16M8 5v4m8 1v4m-6 1v4',
        'Audit' => 'M6 3h12v18H6zM9 8h6m-6 4h6m-6 4h4',
    ];
@endphp

<aside class="navbar navbar-vertical navbar-expand-lg d-print-none app-sidebar" id="app-sidebar">
    <div class="container-fluid">
        <a class="navbar-brand justify-content-start gap-2" href="{{ route($homeRoute) }}">
            <img class="sidebar-logo" src="{{ asset('modul-sop-pdf/assets/ihc.png') }}" alt="" width="198" height="83">
            <span class="text-start">
                <span class="d-block fs-4">Sistem Management</span>
                <span class="d-block fs-5 fw-normal text-secondary">Krakatau Medika</span>
            </span>
        </a>

        <nav class="navbar-collapse" id="sidebar-nav" aria-label="Menu utama">
            <ul class="navbar-nav">
                <li @class(['nav-item', 'active' => $currentRoute === $homeRoute || request()->routeIs('sim.show')])>
                    <a class="nav-link" href="{{ route($homeRoute) }}" @if ($currentRoute === $homeRoute) aria-current="page" @endif>
                        <span class="nav-link-icon">
                            @include('partials.icon', ['path' => 'M3 10.5 12 3l9 7.5M5 9v12h5v-6h4v6h5V9'])
                        </span>
                        <span class="nav-link-title">{{ $isSimulation ? 'Daftar SOP' : 'Beranda' }}</span>
                    </a>
                </li>

                @if ($isSimulation)
                    @if ($sidebarUser?->can('sop.sign'))
                        <li @class(['nav-item', 'active' => request()->routeIs('sim.signatures')])>
                            <a class="nav-link" href="{{ route('sim.signatures') }}" @if (request()->routeIs('sim.signatures')) aria-current="page" @endif>
                                <span class="nav-link-icon">
                                    @include('partials.icon', ['path' => 'M5 15 16 4l4 4-11 11H5v-4Zm8-8 4 4M4 21h16'])
                                </span>
                                <span class="nav-link-title">Tanda Tangan SOP</span>
                            </a>
                        </li>
                    @endif

                    @if ($sidebarUser?->can('sop.audit'))
                        <li @class(['nav-item', 'active' => request()->routeIs('sim.audit')])>
                            <a class="nav-link" href="{{ route('sim.audit') }}" @if (request()->routeIs('sim.audit')) aria-current="page" @endif>
                                <span class="nav-link-icon">
                                    @include('partials.icon', ['path' => $sectionIcons['Audit']])
                                </span>
                                <span class="nav-link-title">Log Aktivitas</span>
                            </a>
                        </li>
                    @endif
                @else
                    @foreach (config('sidebar') as $sectionLabel => $items)
                        @php
                            if ($sidebarUser) {
                                $items = array_filter($items, fn ($page) => $page === 'admin.users.index'
                                    ? \App\Http\Middleware\EnsureSuperAdmin::allows(request())
                                    : \App\Http\Middleware\EnsurePageAccess::allows(request(), $page));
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
                                <span class="nav-link-title">{{ $sectionLabel }}</span>
                            </button>

                            <ul id="{{ $menuId }}" @class(['collapse', 'list-unstyled', 'sidebar-submenu', 'mb-0', 'show' => $sectionIsActive])>
                                @foreach ($items as $label => $routeName)
                                    <li @class(['nav-item', 'active' => $currentRoute === $routeName])>
                                        <a class="nav-link" href="{{ route($routeName) }}" @if ($currentRoute === $routeName) aria-current="page" @endif>
                                            {{ $label }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                @endif
            </ul>
        </nav>
    </div>
</aside>
