<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\LoginCaptcha;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AccountSessionController extends Controller
{
    public function create(Request $request, LoginCaptcha $captcha): Response
    {
        return response()->view('login', ['captcha' => $captcha->issue($request->session())])
            ->header('Cache-Control', 'private, no-store');
    }

    public function refreshCaptcha(Request $request, LoginCaptcha $captcha): JsonResponse
    {
        return response()->json($captcha->issue($request->session()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, LoginCaptcha $captcha): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'captcha_id' => ['required', 'string', 'size:32', 'alpha_num:ascii'],
            'captcha' => ['required', 'string', 'size:6', 'alpha_num:ascii'],
        ], [
            'email.required' => __('Masukkan alamat email.'),
            'email.email' => __('Masukkan alamat email yang valid.'),
            'password.required' => __('Masukkan kata sandi.'),
            'captcha_id.*' => __('Muat kode CAPTCHA baru, lalu coba lagi.'),
            'captcha.required' => __('Masukkan kode CAPTCHA pada gambar.'),
            'captcha.size' => __('Kode CAPTCHA harus berisi 6 karakter.'),
            'captcha.alpha_num' => __('Gunakan huruf dan angka sesuai gambar CAPTCHA.'),
        ]);

        if (! $captcha->verify($request->session(), $validated['captcha_id'], $validated['captcha'])) {
            throw ValidationException::withMessages(['captcha' => __('Kode CAPTCHA salah atau sudah kedaluwarsa. Masukkan kode pada gambar baru.')]);
        }

        $credentials = Arr::only($validated, ['email', 'password']) + ['is_active' => true];

        if (Auth::guard('web')->attempt($credentials)) {
            $request->session()->forget(UserImpersonationController::SESSION_KEY);

            return redirect()->intended(route('dashboard'));
        }

        throw ValidationException::withMessages(['email' => __('Email atau kata sandi tidak cocok dengan akun aktif.')]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', app()->getLocale());

        return redirect()->route('account.login');
    }
}
