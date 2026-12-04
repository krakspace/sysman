<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AccountSessionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]) + ['is_active' => true];

        if (Auth::guard('web')->attempt($credentials)) {
            $request->session()->forget(UserImpersonationController::SESSION_KEY);

            return redirect()->intended(route('dashboard'));
        }

        throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak cocok dengan akun aktif.']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('account.login');
    }
}
