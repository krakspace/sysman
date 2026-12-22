<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserImpersonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_switch_to_a_user_and_return(): void
    {
        Route::middleware('web')->get('/akses-fitur-uji', function () {
            Gate::authorize('sop.configure');

            return response()->noContent();
        });

        $admin = User::factory()->create();
        $role = Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web');
        $admin->assignRole($role);
        $target = User::factory()->create(['name' => 'Target Account']);
        $target->assignRole($role);

        $this->get(route('admin.users.index'))->assertRedirect(route('account.login'));
        $this->post(route('account.login.store'), $this->loginPayloadWithCaptchaStub($admin->email, 'password'))
            ->assertRedirect(route('admin.users.index'));
        Auth::guard('web')->forgetUser();
        $this->get(route('admin.users.index'))->assertOk()->assertSeeText('Target Account');
        $this->get('/akses-fitur-uji')->assertNoContent();
        $this->post(route('admin.impersonation.store', $target))->assertRedirect(route('dashboard'));
        Auth::guard('web')->forgetUser();
        $this->get(route('dashboard'))->assertSeeText('Target Account')->assertSeeText('Kembali ke Super Admin');
        $this->assertAuthenticatedAs($target, 'web');
        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get('/akses-fitur-uji')->assertForbidden();
        $this->post(route('admin.impersonation.store', $admin))->assertForbidden();
        $this->delete(route('admin.impersonation.destroy'))->assertRedirect(route('admin.users.index'));
        Auth::guard('web')->forgetUser();
        $this->get(route('admin.users.index'))->assertOk()->assertDontSeeText('Kembali ke Super Admin');
        $this->assertAuthenticatedAs($admin, 'web');
        $this->get('/akses-fitur-uji')->assertNoContent();
        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'target_id' => $target->id, 'target_type' => 'session', 'action' => 'impersonation_start']);
        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'target_id' => $target->id, 'target_type' => 'session', 'action' => 'impersonation_end']);
    }

    public function test_logout_while_impersonating_is_attributed_to_the_original_admin(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web'));
        $target = User::factory()->create(['is_active' => true]);
        $this->actingAs($admin, 'web')->post(route('admin.impersonation.store', $target))->assertRedirect(route('dashboard'));
        $this->post(route('account.logout'))->assertRedirect(route('account.login'));
        $this->assertGuest('web');
        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'target_id' => $target->id, 'action' => 'impersonation_end']);
        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'target_id' => $admin->id, 'action' => 'logout']);
        $this->assertDatabaseCount('admin_activities', 3);
    }

    public function test_guest_and_regular_user_cannot_impersonate(): void
    {
        $target = User::factory()->create();
        $this->get(route('admin.users.index'))->assertRedirect(route('account.login'));
        $this->post(route('admin.impersonation.store', $target))->assertRedirect(route('account.login'));
        $this->actingAs(User::factory()->create(), 'web');
        $this->get(route('admin.users.index'))->assertForbidden();
        $this->post(route('admin.impersonation.store', $target))->assertForbidden();
        $this->delete(route('admin.impersonation.destroy'))->assertForbidden();
    }

    public function test_super_admin_cannot_switch_to_an_inactive_account(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web'));
        $target = User::factory()->create(['is_active' => false]);

        $this->actingAs($admin->fresh(), 'web')
            ->post(route('admin.impersonation.store', $target))->assertForbidden();
        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_return_requires_the_original_admin_to_still_have_the_role(): void
    {
        $admin = User::factory()->create();
        $role = Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web');
        $admin->assignRole($role);
        $target = User::factory()->create();

        $this->actingAs($admin->fresh(), 'web')
            ->post(route('admin.impersonation.store', $target))->assertRedirect(route('dashboard'));
        $admin->removeRole($role);

        $this->delete(route('admin.impersonation.destroy'))->assertRedirect(route('account.login'));
        $this->assertGuest('web');
    }

    public function test_seeded_super_admin_can_sign_in_and_manage_users(): void
    {
        $password = 'Test-Password-1234';
        $admin = $this->seedSuperAdminWithPassword($password);

        $this->post(route('account.login.store'), $this->loginPayloadWithCaptchaStub($admin->email, $password))
            ->assertRedirect(route('dashboard'));
        $this->get(route('admin.users.index'))->assertOk();
    }
}
