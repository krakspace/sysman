<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Sistem Management</title>
    @include('partials.tabler')
    <link rel="stylesheet" href="{{ asset('app-shell.css') }}" data-app-shell-style>
    @stack('styles')
    <script src="{{ asset('app-shell.js') }}"></script>
    <script defer src="{{ asset('form-input.js') }}"></script>
    <script defer src="{{ asset('tabler/tabler.min.js') }}"></script>
    <script defer src="{{ asset('app-navigation.js') }}?v={{ filemtime(public_path('app-navigation.js')) }}"></script>
</head>
<body>
    <a class="app-skip-link visually-hidden-focusable" href="#app-main">Lewati ke konten utama</a>
    <div class="page">
        @include('partials.sidebar')

        <div class="page-wrapper">
            @include('partials.header')

            <button class="sidebar-backdrop" type="button" aria-label="Tutup sidebar" tabindex="-1"></button>

            <main class="flex-fill" id="app-main" tabindex="-1"
                data-app-session="{{ csrf_token() }}" data-app-user="{{ Auth::guard('web')->id() }}">
                @auth('web')
                    @if (session()->has(\App\Http\Controllers\User\UserImpersonationController::SESSION_KEY))
                        <div class="container-xl mt-3">
                            <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-0">
                                <span>Anda sedang masuk sebagai <strong>{{ Auth::guard('web')->user()->name }}</strong>.</span>
                                <form method="post" action="{{ route('admin.impersonation.destroy') }}" data-app-native>
                                    @csrf
                                    @method('DELETE')
                                    <x-button type="submit" class="btn-sm">Kembali ke Super Admin</x-button>
                                </form>
                            </div>
                        </div>
                    @endif
                @endauth

                <header class="page-header app-page-header">
                    <div class="container-xl">
                        @yield('breadcrumbs')
                        @section('page-heading')
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <div class="text-break">
                                    @hasSection('heading')
                                        <h1 class="page-title">@yield('heading')</h1>
                                    @else
                                        <h1 class="page-title">@yield('title')</h1>
                                    @endif
                                    @hasSection('description')
                                        <p class="text-secondary mb-0 mt-1">@yield('description')</p>
                                    @endif
                                </div>
                                @hasSection('page-actions')
                                    <div class="btn-list">@yield('page-actions')</div>
                                @endif
                            </div>
                        @show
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
