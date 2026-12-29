<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use App\Services\LoginCaptcha;
use App\Services\MasterData\MasterDataCatalog;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::put(MasterDataCatalog::ORGANIZATIONS_CACHE_KEY, [
            'ICT' => 'Information & Communication Technologies',
            'HC' => 'Human Capital',
            'QA' => 'Quality Assurance',
            'PM' => 'Project Management',
            'PMO' => 'Project Management Office',
        ]);
    }

    /** @return array{email: string, password: string, captcha_id: string, captcha: string} */
    protected function loginPayloadWithCaptchaStub(string $email, string $password): array
    {
        $this->partialMock(LoginCaptcha::class)->shouldReceive('verify')->once()->andReturn(true);

        return ['email' => $email, 'password' => $password, 'captcha_id' => str_repeat('A', 32), 'captcha' => 'H7B3M5'];
    }

    protected function previewApproval(string $version): array
    {
        $response = $this->getJson(route('sop.submissions.preview', $version))->assertOk()
            ->assertJsonStructure(['approval' => ['stage', 'url', 'event_id', 'preview_token']]);
        $approval = $response->json('approval');
        $cookie = $response->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->withCredentials();

        return ['confirmed' => true, 'event_id' => $approval['event_id'], 'preview_token' => $approval['preview_token']];
    }

    protected function authenticateSuperAdmin(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web'));
        $this->actingAs($user, 'web');
    }

    protected function seedSuperAdminWithPassword(string $password): User
    {
        config(['auth.seed_admin_password' => $password]);
        $this->seed(UserSeeder::class);

        return User::query()->where('username', 'sismen')->firstOrFail();
    }
}
