<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminActivity;
use App\Services\LoginCaptcha;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        $identityField = $request->missing('identity') && $request->has('email') ? 'email' : 'identity';
        $validated = $request->validate([
            $identityField => ['required', 'string', 'max:255', ...($identityField === 'email' ? ['email'] : [])],
            'password' => ['required', 'string'],
            'captcha_id' => ['required', 'string', 'size:32', 'alpha_num:ascii'],
            'captcha' => ['required', 'string', 'size:6', 'alpha_num:ascii'],
        ], [
            'identity.required' => __('Masukkan NIK, username, atau email.'),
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

        $identity = $validated[$identityField];
        $credentials = $identityField === 'email'
            ? ['email' => $identity]
            : ['id' => $this->findAccountId($identity)];

        if (Auth::guard('web')->attempt($credentials + ['password' => $validated['password'], 'is_active' => true])) {
            $request->session()->forget(UserImpersonationController::SESSION_KEY);
            $user = $request->user('web');
            if ($user->isAdministrator()) {
                AdminActivity::record($user, 'session', $user->id, $user->name, 'login');
            }

            return redirect()->intended(route('dashboard'));
        }

        throw ValidationException::withMessages([$identityField => $identityField === 'email'
            ? __('Email atau kata sandi tidak cocok dengan akun aktif.')
            : __('Identitas atau kata sandi tidak cocok dengan akun aktif.')]);
    }

    private function findAccountId(string $identity): ?string
    {
        $matches = User::query()->where('username', $identity)->orWhere('employee_code', $identity)
            ->orWhere('email', $identity)->limit(2)->pluck('id');

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user('web');
        $impersonatingAdminId = $request->session()->get(UserImpersonationController::SESSION_KEY);
        $admin = is_string($impersonatingAdminId) ? User::find($impersonatingAdminId) : ($user->isAdministrator() ? $user : null);

        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', app()->getLocale());

        if ($admin) {
            if (is_string($impersonatingAdminId)) {
                AdminActivity::record($admin, 'session', $user->id, $user->name, 'impersonation_end');
            }
            AdminActivity::record($admin, 'session', $admin->id, $admin->name, 'logout');
        }

        return redirect()->route('account.login');
    }
}
