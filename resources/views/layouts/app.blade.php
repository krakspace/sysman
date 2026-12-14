<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | {{ __('Sistem Management') }}</title>
    @php
        $i18nStrings = [
            'confirmTitle' => __('Apakah Anda yakin?'),
            'confirmButton' => __('Konfirmasi'),
            'cancelButton' => __('Batal'),
            'close' => __('Tutup'),
            'lightMode' => __('Mode terang'),
            'darkMode' => __('Mode gelap'),
            'openSidebar' => __('Buka sidebar'),
            'closeSidebar' => __('Tutup sidebar'),
        ];
    @endphp
    <script>
        window.__locale = @json(app()->getLocale());
        window.__i18n = @json($i18nStrings);
    </script>
    <script src="{{ asset('app-theme.js') }}?v={{ filemtime(public_path('app-theme.js')) }}"></script>
    <script src="{{ asset('app-shell.js') }}?v={{ filemtime(public_path('app-shell.js')) }}"></script>
    @include('partials.tabler', ['versionTheme' => true])
    <link rel="stylesheet" href="{{ asset('app-shell.css') }}?v={{ filemtime(public_path('app-shell.css')) }}" data-app-shell-style>
    @stack('styles')
    <script defer src="{{ asset('vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
    <script defer src="{{ asset('app-confirm.js') }}?v={{ filemtime(public_path('app-confirm.js')) }}"></script>
    <script defer src="{{ asset('form-input.js') }}"></script>
    <script defer src="{{ asset('tabler/tabler.min.js') }}"></script>
    <script defer src="{{ asset('app-navigation.js') }}?v={{ filemtime(public_path('app-navigation.js')) }}"></script>
</head>
<body>
    <a class="app-skip-link visually-hidden-focusable" href="#app-main">{{ __('Lewati ke konten utama') }}</a>
    <div class="page">
        @include('partials.sidebar')

        <div class="page-wrapper">
            @include('partials.header')

            @auth('web')
                <nav id="app-page-tabs" class="app-page-tabs d-print-none" aria-label="Tab halaman" hidden>
                    <ul class="app-page-tabs__list list-unstyled mb-0"></ul>
                    <button class="app-page-tabs__add" type="button" aria-label="Buka halaman dari menu" title="Buka halaman dari menu">
                        <span aria-hidden="true">+</span>
                    </button>
                </nav>
            @endauth

            <main class="flex-fill" id="app-main" tabindex="-1"
                data-app-session="{{ csrf_token() }}" data-app-user="{{ Auth::guard('web')->id() }}">
                @auth('web')
                    @if (session()->has(\App\Http\Controllers\User\UserImpersonationController::SESSION_KEY))
                        <div class="container-xl mt-3">
                            <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-0">
                                <span>{{ __('Anda sedang masuk sebagai') }} <strong>{{ Auth::guard('web')->user()->name }}</strong>.</span>
                                <form method="post" action="{{ route('admin.impersonation.destroy') }}" data-app-native>
                                    @csrf
                                    @method('DELETE')
                                    <x-button type="submit" class="btn-sm">{{ __('Kembali ke Super Admin') }}</x-button>
                                </form>
                            </div>
                        </div>
                    @endif
                @endauth

                <header class="page-header app-page-header">
                    <div class="container-xl">
                        <div class="app-page-heading">
                            <div class="app-page-heading__title text-break">
                                @section('page-heading')
                                    @hasSection('heading')
                                        <h1 class="page-title">@yield('heading')</h1>
                                    @else
                                        <h1 class="page-title">@yield('title')</h1>
                                    @endif
                                    @hasSection('description')
                                        <p class="text-secondary mb-0 mt-1">@yield('description')</p>
                                    @endif
                                @show
                            </div>
                            @if (View::hasSection('breadcrumbs') || View::hasSection('page-actions'))
                                <div class="app-page-heading__tools">
                                    @yield('breadcrumbs')
                                    @hasSection('page-actions')
                                        <div class="btn-list justify-content-end">@yield('page-actions')</div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </header>

                <div class="page-body">
                    <div class="container-xl">
                        @yield('content')
                    </div>
                </div>
            </main>
        </div>
    </div>

    @stack('shell-scripts')
    <div id="app-page-scripts">
        @stack('scripts')
    </div>
</body>
</html>
