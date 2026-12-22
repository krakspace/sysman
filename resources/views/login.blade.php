<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Masuk') }} | {{ __('Sistem Management SOP') }}</title>
    @include('partials.client-translations')
    <script src="{{ asset('app-theme.js') }}?v={{ filemtime(public_path('app-theme.js')) }}"></script>
    @include('partials.tabler', ['versionTheme' => true])
    <script defer src="{{ asset('form-input.js') }}?v={{ filemtime(public_path('form-input.js')) }}"></script>
    <script defer src="{{ asset('login.js') }}?v={{ filemtime(public_path('login.js')) }}"></script>
</head>
<body>
    <main class="page page-center auth-page">
        <div class="container-xl py-4">
            <div class="d-flex justify-content-end align-items-center gap-2 mb-2">
                @include('partials.locale-switcher')
                @include('partials.theme-toggle')
            </div>
            <div class="row align-items-center gy-4">
                <div class="col-lg">
                    <div class="container-tight">
                        <header class="text-center mb-4">
                            <img class="auth-brand-mark d-block mx-auto mb-2" src="{{ asset('modul-sop-pdf/assets/ihc.png') }}" width="158" height="66" alt="">
                            <p class="fw-semibold mb-0">{{ __('Sistem Manajemen SOP') }}</p>
                            <p class="text-secondary mb-0">{{ __('Rumah Sakit Krakatau Medika') }}</p>
                        </header>

                        <section class="card card-md" aria-labelledby="login-title">
                            <div class="card-body">
                                <h1 id="login-title" class="h2 text-center mb-4">{{ __('Masuk ke akun') }}</h1>

                                @auth('web')
                                    <div class="alert alert-info" role="status">
                                        {{ __('Anda sudah masuk.') }} <a href="{{ route('dashboard') }}" class="alert-link">{{ __('Beranda') }}</a>
                                    </div>
                                @endauth

                                <form action="{{ route('account.login.store') }}" method="post">
                                    @csrf
                                    @php($identityError = $errors->first('identity') ?: $errors->first('email'))
                                    <div class="mb-3">
                                        <label for="identity" class="form-label">{{ __('NIK, username, atau email') }}</label>
                                        <input @class(['form-control', 'is-invalid' => $identityError]) type="text" id="identity" name="identity"
                                            value="{{ old('identity', old('email')) }}" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="255" required
                                            @if ($identityError) aria-invalid="true" aria-describedby="identity-error" @endif>
                                        @if ($identityError)
                                            <div id="identity-error" class="invalid-feedback" role="alert">{{ $identityError }}</div>
                                        @endif
                                    </div>

                                    <div class="mb-4">
                                        <label for="password" class="form-label">{{ __('Kata sandi') }}</label>
                                        <div class="input-group">
                                            <input class="form-control @error('password') is-invalid @enderror" type="password" id="password" name="password"
                                                autocomplete="current-password" placeholder="{{ __('Masukkan kata sandi') }}" required
                                                @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                                            <x-button class="btn-icon" id="password-toggle"
                                                aria-controls="password" aria-label="{{ __('Tampilkan kata sandi') }}" title="{{ __('Tampilkan kata sandi') }}"
                                                data-show-label="{{ __('Tampilkan kata sandi') }}" data-hide-label="{{ __('Sembunyikan kata sandi') }}" hidden>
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

                                    @php($captchaError = $errors->first('captcha') ?: $errors->first('captcha_id'))
                                    <div class="mb-3">
                                        <label for="captcha" class="form-label">{{ __('Kode CAPTCHA') }}</label>
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                            <img class="img-fluid rounded" src="{{ $captcha['image'] }}" id="captcha-image" width="240" height="72" alt="{{ __('Gambar kode verifikasi CAPTCHA') }}">
                                            <x-button class="btn-sm" :href="route('account.login')" id="captcha-refresh" :data-captcha-url="route('account.login.captcha')">
                                                @include('partials.icon', ['path' => 'M20 7v5h-5m5 0a8 8 0 1 0-2 5'])
                                                {{ __('Ganti kode') }}
                                            </x-button>
                                        </div>
                                        <input type="hidden" id="captcha-id" name="captcha_id" value="{{ $captcha['id'] }}">
                                        <input @class(['form-control', 'is-invalid' => $captchaError]) type="text" id="captcha" name="captcha"
                                            autocomplete="off" autocapitalize="characters" spellcheck="false" minlength="6" maxlength="6" required
                                            aria-describedby="{{ $captchaError ? 'captcha-hint captcha-error' : 'captcha-hint' }}"
                                            @if ($captchaError) aria-invalid="true" @endif>
                                        <p class="form-hint mt-2 mb-0" id="captcha-hint">{{ __('Ketik 6 karakter yang terlihat pada gambar.') }}</p>
                                        @if ($captchaError)
                                            <p class="invalid-feedback d-block mt-1 mb-0" id="captcha-error" role="alert">{{ $captchaError }}</p>
                                        @endif
                                        <p class="small mt-2 mb-0" id="captcha-status" role="status" hidden></p>
                                    </div>

                                    <div class="form-footer">
                                        <x-button variant="primary" type="submit" class="w-100" id="login-submit">{{ __('Masuk') }}</x-button>
                                    </div>
                                </form>
                            </div>
                        </section>
                    </div>
                </div>
                <div class="col-lg d-none d-lg-block">
                    <img class="img-fluid d-block mx-auto" src="{{ asset('ihc-login.png') }}" width="540" height="360" alt="IHC – Indonesia Healthcare Corporation Group">
                </div>
            </div>
        </div>
    </main>
</body>
</html>
