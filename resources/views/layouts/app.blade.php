<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Sistem Management</title>
    @include('partials.tabler')
    <link rel="stylesheet" href="{{ asset('app-shell.css') }}">
    @stack('styles')
    <script src="{{ asset('app-shell.js') }}"></script>
    <script defer src="{{ asset('tabler/tabler.min.js') }}"></script>
</head>
<body>
    <div class="page">
        @include('partials.sidebar')

        <div class="page-wrapper">
            @include('partials.header')

            <button class="sidebar-backdrop" type="button" aria-label="Tutup sidebar" tabindex="-1"></button>

            <main class="flex-fill" id="app-main">
                @unless (request()->routeIs('sim.*'))
                    @auth('web')
                        @if (session()->has(\App\Http\Controllers\UserImpersonationController::SESSION_KEY))
                            <div class="container-xl mt-3">
                                <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-0">
                                    <span>Anda sedang masuk sebagai <strong>{{ Auth::guard('web')->user()->name }}</strong>.</span>
                                    <form method="post" action="{{ route('admin.impersonation.destroy') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-dark" type="submit">Kembali ke Super Admin</button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    @endauth
                @endunless

                <header class="page-header mt-4">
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

    @stack('scripts')
</body>
</html>
