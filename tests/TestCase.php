<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use App\Services\LoginCaptcha;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /** @param array<string, string>|null $organizations */
    protected function fakeMasterDataOrganizations(?array $organizations = null): void
    {
        $catalog = $organizations ?? [
            'ICT' => 'Information & Communication Technologies',
            'HC' => 'Human Capital',
            'HRD' => 'Human Resources Development',
            'QA' => 'Quality Assurance',
            'PM' => 'Project Management',
            'PMO' => 'Project Management Office',
        ];

        $records = [];
        $id = 1;
        foreach ($catalog as $code => $name) {
            $records[] = ['id' => $id++, 'code' => $code, 'name' => $name, 'active' => true];
        }

        config()->set('services.master_data', [
            'base_url' => 'https://master.example.test/api/v1/master-data',
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'timeout' => 10,
            'ssl_verify' => true,
        ]);

        Http::fake([
            'master.example.test/api/v1/master-data/organizations*' => Http::response([
                'success' => true,
                'data' => $records,
                'meta' => ['current_page' => 1, 'per_page' => 100, 'total' => count($records), 'last_page' => 1],
            ]),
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
