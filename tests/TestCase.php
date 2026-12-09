<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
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
