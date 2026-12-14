<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Masuk') }} | {{ __('Sistem Management') }}</title>
    @include('partials.tabler')
    <script src="{{ asset('app-theme.js') }}?v={{ filemtime(public_path('app-theme.js')) }}"></script>
    <script defer src="{{ asset('form-input.js') }}"></script>
</head>
<body>
    <main class="page page-center auth-page">
        <div class="container-tight py-4">
            <div class="d-flex justify-content-end align-items-center gap-2 mb-2">
                @include('partials.theme-toggle')
                @include('partials.locale-switcher')
            </div>
            <header class="text-center mb-4">
                <img src="{{ asset('ihc-login.png') }}" alt="IHC – Indonesia Healthcare Corporation Group" width="144" height="96">
                <p class="fw-semibold mb-0">{{ __('Sistem Management') }}</p>
                <p class="text-secondary mb-0">{{ __('Rumah Sakit Krakatau Medika') }}</p>
            </header>

            <section class="card card-md auth-card" aria-labelledby="login-title">
                <div class="card-body">
                    <h1 id="login-title" class="h2 text-center mb-4">{{ __('Masuk ke akun') }}</h1>

                    <form action="{{ route('account.login.store') }}" method="post">
                        @csrf
                        <div class="mb-3">
                            <label for="email" class="form-label">{{ __('Email') }}</label>
                            <input class="form-control @error('email') is-invalid @enderror" type="email" id="email" name="email"
                                value="{{ old('email') }}" autocomplete="username" placeholder="nama@perusahaan.com" required
                                @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                            @error('email')
                                <div id="email-error" class="invalid-feedback" role="alert">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label for="password" class="form-label">{{ __('Kata sandi') }}</label>
                            <div class="input-group">
                                <input class="form-control @error('password') is-invalid @enderror" type="password" id="password" name="password"
                                    autocomplete="current-password" placeholder="{{ __('Masukkan kata sandi') }}" required
                                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                                <x-button class="btn-icon" id="password-toggle"
                                    aria-controls="password" aria-label="{{ __('Tampilkan kata sandi') }}" title="{{ __('Tampilkan kata sandi') }}" hidden>
                                    @include('partials.icon', [
                                        'iconId' => 'password-show-icon',
                                        'path' => 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7m13 0a3 3 0 1 0-6 0 3 3 0 0 0 6 0',
                                    ])
                                    @include('partials.icon', [
                                        'iconId' => 'password-hide-icon',
                                        'iconHidden' => true,
                                        'path' => 'M3 3l18 18M10.6 10.7a2 2 0 0 0 2.7 2.7M10 5.2a10 10 0 0 1 12 6.8 11 11 0 0 1-2 2.8M6 6a12 12 0 0 0-4 6s3.5 7 10 7c1.5 0 2.8-.3 4-.9',
                                    ])
                                </x-button>
                            </div>
                            @error('password')
                                <div id="password-error" class="invalid-feedback d-block" role="alert">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-footer">
                            <x-button variant="primary" type="submit" class="w-100">{{ __('Masuk') }}</x-button>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </main>

    <script>
        const passwordInput = document.getElementById('password');
        const passwordToggle = document.getElementById('password-toggle');
        const showIcon = document.getElementById('password-show-icon');
        const hideIcon = document.getElementById('password-hide-icon');

        passwordToggle.hidden = false;
        passwordToggle.addEventListener('click', () => {
            const showPassword = passwordInput.type === 'password';
            const label = showPassword ? @json(__('Sembunyikan kata sandi')) : @json(__('Tampilkan kata sandi'));

            passwordInput.type = showPassword ? 'text' : 'password';
            passwordToggle.setAttribute('aria-label', label);
            passwordToggle.title = label;
            showIcon.toggleAttribute('hidden', showPassword);
            hideIcon.toggleAttribute('hidden', !showPassword);
        });
    </script>
</body>
</html>
