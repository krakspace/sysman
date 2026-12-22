<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\LoginCaptcha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AccountLoginTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = 'H7B3M5';

    public function test_valid_captcha_and_credentials_sign_in_and_rotate_the_session(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $page = $this->loginPage();
        $cookieName = config('session.cookie');
        $previousSession = $page->getCookie($cookieName)->getValue();
        $this->assertStringStartsWith('data:image/png;base64,', $page->viewData('captcha')['image']);
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));

        $response = $this->post(route('account.login.store'), $this->credentials($user) + [
            'captcha_id' => $page->viewData('captcha')['id'], 'captcha' => strtolower(self::CODE),
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotSame($previousSession, $response->getCookie($cookieName)->getValue());
        $this->assertDatabaseCount('admin_activities', 0);
    }

    public function test_admin_sign_in_and_sign_out_are_recorded_in_activity_history(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web'));
        $page = $this->loginPage();
        $this->post(route('account.login.store'), $this->credentials($admin) + [
            'captcha_id' => $page->viewData('captcha')['id'], 'captcha' => self::CODE,
        ])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'target_id' => $admin->id, 'target_type' => 'session', 'action' => 'login']);
        $this->get(route('administrasi.aktivitas-admin', ['type' => 'session']))->assertOk()->assertSeeText($admin->name);

        $this->post(route('account.logout'))->assertRedirect(route('account.login'));
        $this->assertGuest('web');
        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'target_id' => $admin->id, 'target_type' => 'session', 'action' => 'logout']);
        $this->assertDatabaseCount('admin_activities', 2);
    }

    public function test_wrong_password_keeps_the_visitor_signed_out_and_consumes_the_captcha(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $challenge = ['captcha_id' => $this->loginPage()->viewData('captcha')['id'], 'captcha' => self::CODE];

        $this->post(route('account.login.store'), $this->credentials($user, 'kata-sandi-salah') + $challenge)
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak cocok dengan akun aktif.']);
        $this->assertGuest('web');

        $this->post(route('account.login.store'), $this->credentials($user) + $challenge)
            ->assertSessionHasErrors('captcha');
        $this->assertGuest('web');
    }

    #[TestWith(['username'])]
    #[TestWith(['employee_code'])]
    #[TestWith(['email'])]
    public function test_sign_in_accepts_the_username_employee_id_or_email(string $field): void
    {
        $user = User::factory()->create(['is_active' => true, 'username' => 'pengguna-aktif', 'employee_code' => '001234']);
        $page = $this->loginPage()->assertSeeText('NIK, username, atau email');

        $this->post(route('account.login.store'), [
            'identity' => $user->{$field}, 'password' => 'password',
            'captcha_id' => $page->viewData('captcha')['id'], 'captcha' => self::CODE,
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_sign_in_rejects_an_employee_id_that_points_to_multiple_accounts(): void
    {
        User::factory()->count(2)->create(['employee_code' => '001234']);
        $page = $this->loginPage();

        $this->post(route('account.login.store'), [
            'identity' => '001234', 'password' => 'password',
            'captcha_id' => $page->viewData('captcha')['id'], 'captcha' => self::CODE,
        ])->assertSessionHasErrors('identity');

        $this->assertGuest('web');
    }

    public function test_signed_in_users_see_a_notice_on_the_login_page(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $this->loginPage()->assertSeeText('Anda sudah masuk.');
    }

    public function test_invalid_or_missing_captcha_rejects_correct_credentials(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $challengeId = $this->loginPage()->viewData('captcha')['id'];

        $this->post(route('account.login.store'), $this->credentials($user) + ['captcha_id' => $challengeId])
            ->assertSessionHasErrors(['captcha' => 'Masukkan kode CAPTCHA pada gambar.']);
        $this->post(route('account.login.store'), $this->credentials($user) + ['captcha_id' => $challengeId, 'captcha' => '234567'])
            ->assertSessionHasErrors('captcha');
        $this->assertGuest('web');
    }

    public function test_refresh_issues_a_new_challenge_and_rejects_it_after_expiry(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $firstId = $this->loginPage()->viewData('captcha')['id'];
        $response = $this->getJson(route('account.login.captcha'))->assertOk()->assertJsonStructure(['id', 'image']);
        $this->assertNotSame($firstId, $response->json('id'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->travel(6)->minutes();
        $this->post(route('account.login.store'), $this->credentials($user) + [
            'captcha_id' => $response->json('id'), 'captcha' => self::CODE,
        ])->assertSessionHasErrors('captcha');
        $this->assertGuest('web');
    }

    public function test_a_captcha_from_another_browser_session_is_rejected(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $challengeId = $this->loginPage()->viewData('captcha')['id'];
        $this->withUnencryptedCookie(config('session.cookie'), 'invalid-session');

        $this->post(route('account.login.store'), $this->credentials($user) + ['captcha_id' => $challengeId, 'captcha' => self::CODE])
            ->assertSessionHasErrors('captcha');
        $this->assertGuest('web');
    }

    /** @return array{email: string, password: string} */
    private function credentials(User $user, string $password = 'password'): array
    {
        return ['email' => $user->email, 'password' => $password];
    }

    private function loginPage(): TestResponse
    {
        $this->partialMock(LoginCaptcha::class)->shouldAllowMockingProtectedMethods()
            ->shouldReceive('generateCode')->andReturn(self::CODE);

        $page = $this->get(route('account.login'))->assertOk()->assertViewIs('login');
        $cookie = $page->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());

        return $page;
    }
}
