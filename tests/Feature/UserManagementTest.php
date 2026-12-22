<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_filters_combine_search_role_and_status_and_preserve_the_list_context(): void
    {
        $this->signInAsSuperAdmin();
        $role = Role::findOrCreate('Pemeriksa', 'web');
        $matching = User::factory()->create(['name' => 'Pemeriksa cocok', 'employee_code' => 'NIK-765', 'is_active' => false]);
        $matching->assignRole($role);
        $active = User::factory()->create(['name' => 'Pemeriksa masih aktif', 'employee_code' => 'NIK-765A', 'is_active' => true]);
        $active->assignRole($role);
        $unassigned = User::factory()->create(['name' => 'Tanpa peran', 'employee_code' => 'NIK-765B', 'is_active' => false]);
        $filters = ['q' => 'nik-765', 'role' => $role->uuid, 'status' => 'nonaktif'];

        $response = $this->get(route('admin.users.index', $filters))->assertOk()
            ->assertSeeText($matching->name)->assertDontSeeText($active->name)->assertDontSeeText($unassigned->name);
        $this->assertSame([$matching->id], $response->viewData('users')->getCollection()->modelKeys());
        $this->get(route('admin.users.edit', ['user' => $matching, ...$filters]))->assertOk()
            ->assertSee('data-modal-open', false)->assertSeeText($matching->name);
        $this->patch(route('admin.users.update', ['user' => $matching, ...$filters]), $matching->only(['name', 'username', 'email', 'is_active']))
            ->assertRedirect(route('admin.users.index', $filters));
    }

    public function test_sismen_seed_grants_super_admin_and_can_be_run_again(): void
    {
        config(['auth.seed_admin_password' => 'Test-Admin-Password-456']);
        $this->seed(UserSeeder::class);
        $user = User::query()->where('username', 'sismen')->firstOrFail();
        $this->assertTrue($user->hasRole(User::SUPER_ADMIN_ROLE, 'web'));

        config(['auth.seed_admin_password' => null]);
        $this->seed(UserSeeder::class);

        $reseeded = $user->fresh();
        $this->assertDatabaseCount('users', 1);
        $this->assertSame($user->getAuthPassword(), $reseeded->getAuthPassword());
        $this->assertSame([User::SUPER_ADMIN_ROLE], $reseeded->getRoleNames()->all());
    }

    public function test_sismen_seed_requires_a_password_for_a_new_account(): void
    {
        config(['auth.seed_admin_password' => null]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Setel SYSMAN_ADMIN_SEED_PASSWORD untuk membuat akun sismen.');

        $this->seed(UserSeeder::class);
    }

    public function test_super_admin_can_create_edit_and_delete_a_user(): void
    {
        $this->signInAsSuperAdmin();
        $users = $this->get(route('admin.users.index'))->assertOk()->assertSeeText('Tambah Pengguna')
            ->assertDontSee('data-modal-open', false);
        $page = HTMLDocument::createFromString($users->getContent(), LIBXML_NOERROR);
        $this->assertSame('Aksi', $page->querySelector('table[aria-label="Daftar pengguna"] thead th:first-child')->textContent);
        $this->assertSame(route('admin.users.index'), $page->querySelector('#sidebar-nav a[data-app-tab-home]')->getAttribute('href'));
        $this->assertNotNull($page->querySelector('[data-bs-toggle="modal"][data-bs-target="#user-create-modal"]'));
        $this->assertNotNull($page->querySelector('#user-create-modal form[action="'.route('admin.users.store').'"]'));
        $this->assertNull($page->querySelector('#user-create-modal [name="password"], #user-create-modal [name="is_active"]'));
        $this->get(route('admin.users.create'))->assertOk()->assertSee('data-modal-open', false);

        $details = ['name' => 'Pengguna Baru', 'username' => 'pengguna-baru', 'email' => 'baru@example.com', 'is_active' => '0'];
        $this->post(route('admin.users.store'), $details + [
            'password' => 'KataSandi-123',
            'password_confirmation' => 'KataSandi-123',
        ])->assertRedirect(route('admin.users.index'))->assertSessionHas('status', 'Pengguna berhasil ditambahkan.');

        $user = User::where('email', $details['email'])->firstOrFail();
        $this->assertTrue($user->is_active);
        $this->assertNotSame('unknown', Hash::info($user->password)['algoName']);
        $this->assertFalse(Hash::check('KataSandi-123', $user->password));
        $this->get(route('admin.users.index', ['user' => $user->id]))->assertSeeText($details['name'])->assertSeeText('Masuk sebagai');
        $response = $this->get(route('admin.users.edit', $user))->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $form = $document->querySelector('#user-edit-modal[data-modal-open] form');
        $this->assertNotNull($form);
        $this->assertSame(route('admin.users.update', $user), $form->getAttribute('action'));
        $this->assertSame('PATCH', $form->querySelector('[name="_method"]')->getAttribute('value'));
        $this->assertSame('baru@example.com', $form->querySelector('[name="email"]')->getAttribute('value'));
        $this->assertNotNull($form->querySelector('fieldset .row-cols-sm-2 [name="role_ids[]"]'));
        $this->assertNull($form->querySelector('[name="password"], [name="password_confirmation"]'));
        $this->assertNotNull($document->querySelector('table[aria-label="Daftar pengguna"]'));

        $this->patch(route('admin.users.update', $user), array_replace($details, [
            'name' => 'Pengguna Diperbarui', 'password' => 'Password-Buatan-456', 'password_confirmation' => 'Password-Buatan-456',
        ]))->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Pengguna Diperbarui', 'is_active' => false]);
        $this->assertSame($user->password, $user->fresh()->password);

        $role = Role::findOrCreate('viewer', 'web');
        $user->assignRole($role);
        $this->delete(route('admin.users.destroy', $user))->assertRedirect(route('admin.users.index'));
        $this->assertModelMissing($user);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $user->id]);
        $this->assertModelExists($role);
        $this->assertSame(['created', 'updated', 'deleted'], DB::table('admin_activities')->where('target_id', $user->id)->orderBy('id')->pluck('action')->all());
        $changes = DB::table('admin_activities')->where('target_id', $user->id)->pluck('changes')->implode(' ');
        $this->assertStringNotContainsString($user->password, $changes);
        $this->assertStringNotContainsString('Password-Buatan-456', $changes);
        $this->get(route('administrasi.aktivitas-admin', ['type' => 'user', 'q' => 'Pengguna Diperbarui']))->assertOk()->assertSeeText('Pengguna Diperbarui');
    }

    public function test_admin_activity_records_role_and_permission_changes_and_requires_admin_access(): void
    {
        $admin = $this->signInAsSuperAdmin();
        $this->post(route('admin.roles.store'), ['name' => 'Audit role'])->assertRedirect();
        $role = Role::where('name', 'Audit role')->firstOrFail();
        $this->patch(route('admin.roles.update', $role), ['name' => 'Updated role'])->assertRedirect();
        $update = route('admin.users.permissions.update', $role);
        $this->putJson($update, ['pages' => ['pengelolaan.draf-sop']])->assertOk();
        $this->putJson($update, ['pages' => ['pengelolaan.draf-sop']])->assertOk();
        $this->delete(route('admin.roles.destroy', $role))->assertRedirect();
        $this->assertSame(['role', 'role', 'permission', 'role'], DB::table('admin_activities')->where('target_id', $role->uuid)->orderBy('id')->pluck('target_type')->all());
        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'target_type' => 'permission', 'action' => 'updated']);
        $this->get(route('administrasi.aktivitas-admin', ['type' => 'permission']))->assertOk()->assertSeeText('Updated role')->assertDontSeeText('Audit role');
        $this->actingAs(User::factory()->create(['is_active' => true]))->get(route('administrasi.aktivitas-admin'))->assertForbidden();
    }

    public function test_user_form_notifies_that_username_and_email_already_exist(): void
    {
        $admin = $this->signInAsSuperAdmin();
        $index = route('admin.users.index');
        $response = $this->from($index)->post(route('admin.users.store'), [
            'name' => 'Duplikat', 'username' => $admin->username, 'email' => $admin->email,
        ])->assertRedirect($index)->assertSessionHasErrors([
            'username' => 'Username ini sudah terdaftar.',
            'email' => 'Email ini sudah terdaftar.',
        ], errorBag: 'userCreate');
        $sessionCookie = $response->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue());
        $page = HTMLDocument::createFromString($this->get($index)->assertOk()->getContent(), LIBXML_NOERROR);
        $modal = $page->querySelector('#user-create-modal[data-modal-open]');
        $this->assertNotNull($modal);
        $this->assertSame('Duplikat', $modal->querySelector('input[name="name"]')->getAttribute('value'));
        $this->assertSame('email-error', $modal->querySelector('input[name="email"]')->getAttribute('aria-describedby'));
        $this->assertNotNull($modal->querySelector('#email-error.invalid-feedback'));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_existing_super_admin_can_set_a_password_through_the_edit_form(): void
    {
        $admin = $this->signInAsSuperAdmin();
        $editUrl = route('admin.users.edit', $admin);
        $updateUrl = route('admin.users.update', $admin);
        $details = ['name' => $admin->name, 'username' => $admin->username, 'email' => $admin->email, 'is_active' => '1'];

        $invalid = $this->from($editUrl)->patch($updateUrl, $details + [
            'password' => 'Password-Admin-456', 'password_confirmation' => 'Password-Admin-654',
        ])->assertRedirect($editUrl)->assertSessionHasErrors('password');
        $sessionCookie = $invalid->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue());
        $document = HTMLDocument::createFromString($this->get($editUrl)->assertOk()->getContent(), LIBXML_NOERROR);
        $this->assertNotNull($document->querySelector('#user-edit-modal[data-modal-open] #password-error.invalid-feedback'));

        $this->patch($updateUrl, $details + [
            'password' => 'Password-Admin-456', 'password_confirmation' => 'Password-Admin-456',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue(Hash::check('Password-Admin-456', $admin->fresh()->password));
    }

    public function test_user_list_stays_open_after_an_unrelated_role_validation_error(): void
    {
        $admin = $this->signInAsSuperAdmin();
        $role = Role::findOrCreate('Koordinator', 'web');
        $roles = route('admin.roles.index');
        $invalid = $this->from($roles)->post(route('admin.roles.store'), ['name' => $role->name])
            ->assertRedirect($roles)->assertSessionHasErrors('name');
        $sessionCookie = $invalid->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue());

        $response = $this->get(route('admin.users.index'))->assertOk()->assertDontSee('data-modal-open', false);
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertSame($admin->name, $page->querySelector('table tbody th')->textContent);
        $this->assertSame('', $page->querySelector('#user-create-modal [name="name"]')->getAttribute('value'));
    }

    public function test_super_admin_cannot_disable_or_delete_their_own_account(): void
    {
        $admin = $this->signInAsSuperAdmin();
        $this->patch(route('admin.users.update', $admin), [
            'name' => $admin->name, 'username' => $admin->username, 'email' => $admin->email, 'is_active' => '0',
        ])->assertSessionHasErrors('is_active');
        $this->delete(route('admin.users.destroy', $admin))->assertForbidden();
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_regular_users_and_impersonated_super_admins_cannot_manage_users(): void
    {
        $admin = $this->signInAsSuperAdmin();
        $regularUser = User::factory()->create();
        $regularUser->givePermissionTo(Permission::findOrCreate('manage-users', 'web'));
        $this->actingAs($regularUser, 'web');
        $this->post(route('admin.users.store'))->assertForbidden();
        $this->patch(route('admin.users.update', $admin))->assertForbidden();
        $this->delete(route('admin.users.destroy', $admin))->assertForbidden();

        $targetAdmin = User::factory()->create();
        $targetAdmin->assignRole(Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web'));
        $this->actingAs($admin, 'web')->post(route('admin.impersonation.store', $targetAdmin))->assertRedirect();
        $this->get(route('admin.users.create'))->assertForbidden();
        $this->delete(route('admin.users.destroy', $regularUser))->assertForbidden();
        $this->assertModelExists($regularUser);
    }

    public function test_super_admin_can_replace_and_clear_a_users_web_roles(): void
    {
        $this->signInAsSuperAdmin();
        $user = User::factory()->create();
        $viewer = Role::findOrCreate('viewer', 'web');
        $administrator = Role::findOrCreate('Administrator', 'web');
        $otherGuardRole = Role::findOrCreate('secondary-viewer', 'secondary');
        config(['auth.guards.secondary' => ['driver' => 'session', 'provider' => 'users']]);
        $user->assignRole($viewer, $otherGuardRole);

        $response = $this->get(route('admin.users.edit', $user))->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $roles = $document->querySelector('#user-edit-modal fieldset');
        $this->assertNotNull($roles);
        $this->assertStringContainsString('Administrator', $roles->textContent);
        $this->assertStringContainsString('viewer', $roles->textContent);
        $this->assertStringNotContainsString('secondary-viewer', $roles->textContent);
        $this->assertNotNull($roles->querySelector('legend + .row-cols-sm-2 .form-check'));

        $details = $user->only(['name', 'username', 'email', 'is_active']);
        $details['is_active'] = true;
        $this->patch(route('admin.users.update', $user), $details + ['role_ids' => ['', $administrator->uuid]])
            ->assertRedirect(route('admin.users.index'));
        $this->assertEqualsCanonicalizing(['Administrator', 'secondary-viewer'], $user->fresh()->getRoleNames()->all());

        $this->patch(route('admin.users.update', $user), $details + ['role_ids' => ['']])
            ->assertRedirect(route('admin.users.index'));
        $this->assertSame(['secondary-viewer'], $user->fresh()->getRoleNames()->all());
    }

    public function test_role_update_rejects_wrong_guard_and_removing_own_super_admin_role(): void
    {
        $admin = $this->signInAsSuperAdmin();
        $details = $admin->only(['username', 'email', 'is_active']) + ['name' => 'Nama yang tidak tersimpan'];
        $otherGuardRole = Role::findOrCreate('secondary-viewer', 'secondary');

        $this->patch(route('admin.users.update', $admin), $details + ['role_ids' => [$otherGuardRole->uuid]])
            ->assertSessionHasErrors('role_ids');
        $this->patch(route('admin.users.update', $admin), $details + ['role_ids' => ['']])
            ->assertSessionHasErrors('role_ids');
        $this->assertSame($admin->name, $admin->fresh()->name);
        $this->assertTrue($admin->fresh()->hasRole(User::SUPER_ADMIN_ROLE, 'web'));
    }

    private function signInAsSuperAdmin(): User
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web'));
        $this->actingAs($admin, 'web');

        return $admin;
    }

    public function test_page_matrix_grants_and_revokes_access_to_the_menu_and_endpoint(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::findOrCreate('Manager', 'web');
        $user->assignRole($role);
        $colleague = User::factory()->create(['is_active' => true]);
        $colleague->assignRole($role);
        $draftPage = route('pengelolaan.draf-sop');
        $backupPage = route('draft-backups.index');
        $update = route('admin.users.permissions.update', $role);
        $matrix = route('admin.users.permissions.index', ['role' => $role->uuid]);

        $this->get($draftPage)->assertRedirect(route('account.login'));
        $this->actingAs($user, 'web')->get($draftPage)->assertForbidden();
        $this->getJson($backupPage)->assertForbidden();
        $this->get($matrix)->assertForbidden();
        $this->put($update, ['pages' => ['pengelolaan.draf-sop']])->assertForbidden();

        $admin = $this->signInAsSuperAdmin();
        $this->get(route('admin.users.index'))->assertOk()
            ->assertDontSeeText('Izin Akses')
            ->assertDontSee('name="pages[]"', false);
        $this->get($matrix)->assertOk()->assertSeeHtml('id="matrix-roles-heading">Peran</h2>')
            ->assertSeeText('Izin Akses')->assertSeeText($role->name)
            ->assertDontSeeText($user->email)->assertDontSeeText($colleague->email);
        $this->put($update, ['pages' => ['admin.users.index']])->assertSessionHasErrors('pages.0');
        $this->put($update, ['pages' => ['audit.log-aktivitas']])->assertSessionHasErrors('pages.0');
        $this->put($update, ['pages' => ['pengelolaan.draf-sop']])->assertRedirect($matrix);

        $this->actingAs($user->fresh(), 'web')->get($draftPage)->assertOk();
        $this->getJson($backupPage)->assertOk();
        $this->get(route('dashboard'))
            ->assertSeeHtmlInOrder(['aria-label="Menu utama"', 'href="'.$draftPage.'"', 'aria-label="Ringkasan SOP"', 'href="'.$draftPage.'"'])
            ->assertDontSee(route('pustaka.sop-berlaku'))
            ->assertDontSee(route('pustaka.arsip-sop'));
        $this->get(route('pustaka.arsip-sop'))->assertForbidden();
        $this->actingAs($colleague->fresh(), 'web')->get($draftPage)->assertOk();

        $this->actingAs($admin, 'web')->put($update)->assertRedirect($matrix);
        $this->actingAs($user->fresh(), 'web')->get($draftPage)->assertForbidden();
        $this->getJson($backupPage)->assertForbidden();
    }

    public function test_page_matrix_returns_only_the_selected_roles_editable_pages_as_json(): void
    {
        $this->signInAsSuperAdmin();
        Role::findOrCreate('Drafter', 'web')->givePermissionTo(Permission::findOrCreate('akses.pengelolaan.draf-sop', 'web'));
        $reviewer = Role::findOrCreate('Reviewer', 'web');
        $reviewer->givePermissionTo(Permission::findOrCreate('akses.pustaka.seluruh-sop-terbit', 'web'));
        $reviewer->givePermissionTo(Permission::findOrCreate('akses.admin.users.index', 'web'));

        $this->getJson(route('admin.users.permissions.index', ['role' => $reviewer->uuid]))
            ->assertOk()
            ->assertExactJson([
                'uuid' => $reviewer->uuid,
                'name' => 'Reviewer',
                'update_url' => route('admin.users.permissions.update', $reviewer),
                'pages' => ['pustaka.sop-berlaku', 'pustaka.arsip-sop'],
            ]);
    }

    public function test_page_matrix_returns_not_found_when_the_requested_role_is_excluded(): void
    {
        $admin = $this->signInAsSuperAdmin();
        $adminRole = $admin->roles->sole();

        $this->getJson(route('admin.users.permissions.index', ['role' => $adminRole->uuid]))->assertNotFound();
    }

    public function test_page_matrix_returns_a_json_confirmation_after_saving_permissions(): void
    {
        $this->signInAsSuperAdmin();
        $role = Role::findOrCreate('Manager', 'web');
        $page = 'pengelolaan.draf-sop';

        $this->post(route('admin.users.permissions.update', $role), [
            '_method' => 'PUT',
            'pages' => [$page],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'Izin akses peran berhasil diperbarui.');

        $this->assertTrue($role->fresh()->hasPermissionTo('akses.pengelolaan.draf-sop'));
    }

    public function test_permission_matrix_reuses_existing_permissions_and_reports_duplicate_selections(): void
    {
        $this->signInAsSuperAdmin();
        $role = Role::findOrCreate('Pemeriksa', 'web');
        $page = 'pengelolaan.draf-sop';
        $permission = Permission::findOrCreate('akses.'.$page, 'web');
        $url = route('admin.users.permissions.update', $role);

        $this->putJson($url, ['pages' => [$page]])->assertOk();
        $this->putJson($url, ['pages' => [$page]])->assertOk()->assertJsonPath('message', 'Pilihan izin ini sudah tersimpan.');
        $this->putJson($url, ['pages' => [$page, $page]])->assertUnprocessable()
            ->assertJsonValidationErrors(['pages.0' => 'Izin yang sama sudah dipilih.']);

        $this->assertDatabaseCount('permissions', 1);
        $this->assertSame([$permission->uuid], $role->fresh()->permissions->modelKeys());
    }

    public function test_admin_can_add_a_web_role_and_assign_it_from_the_user_form(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $index = route('admin.roles.index');
        $store = route('admin.roles.store');
        $this->actingAs($user, 'web')->get($index)->assertForbidden();
        $this->post($store, ['name' => 'Koordinator'])->assertForbidden();

        $this->signInAsSuperAdmin();
        $this->get(route('admin.users.index'))->assertDontSeeText('Tambah Role')->assertDontSeeText('Daftar Role');
        $this->post($store, ['name' => 'Koordinator'])->assertRedirect($index);
        $this->assertDatabaseHas('roles', ['name' => 'Koordinator', 'guard_name' => 'web']);
        $this->get($index)->assertOk()->assertSeeText('Koordinator');
        $this->post($store, ['name' => 'Koordinator'])->assertSessionHasErrors(['name' => 'Peran dengan nama ini sudah ada.']);
        $this->assertSame(1, Role::where('name', 'Koordinator')->where('guard_name', 'web')->count());
        $this->post($store, ['name' => 'Administrator'])->assertSessionHasErrors('name');
        $this->get(route('admin.users.edit', $user))->assertOk()->assertSeeText('Koordinator')
            ->assertDontSeeText('Tambah Role')->assertDontSeeText('Daftar Role');
    }

    public function test_matrix_opens_a_role_name_form_and_saves_the_role_from_the_panel(): void
    {
        $this->signInAsSuperAdmin();
        $matrix = route('admin.users.permissions.index');
        $this->get($matrix)->assertOk()->assertSeeHtmlInOrder([
            'aria-label="Tambah peran"', 'data-role-draft', 'Simpan Peran',
            'offcanvas offcanvas-end', 'id="role-offcanvas"', 'id="role-name"',
        ])->assertDontSeeHtml('id="matrix-users-heading"');

        $store = route('admin.roles.store', ['from' => 'matrix-panel']);
        $response = $this->post($store, ['name' => 'Koordinator Matriks']);
        $role = Role::where('name', 'Koordinator Matriks')->where('guard_name', 'web')->sole();
        $response->assertRedirect(route('admin.users.permissions.index', ['role' => $role->uuid]));
        $this->from($matrix)->post($store, ['name' => $role->name])->assertSessionHasErrors('name');
        $this->get($matrix)->assertSeeHtmlInOrder(['>Akses</th>', '>Halaman</th>']);
        $this->get(route('admin.roles.index'))->assertSeeHtmlInOrder(['>Aksi</th>', '>Peran Terdaftar</th>', 'aria-label="Edit peran Koordinator Matriks"']);

        $this->delete(route('admin.roles.destroy', ['role' => $role, 'from' => 'matrix-panel']))->assertRedirect($matrix);
        $this->assertModelMissing($role);
    }

    public function test_matrix_can_rename_custom_roles_without_changing_assignments_or_permissions(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::findOrCreate('Pemeriksa Internal', 'web');
        $role->givePermissionTo(Permission::findOrCreate('akses.pengelolaan.draf-sop', 'web'));
        $user->assignRole($role);
        $update = route('admin.roles.update', ['role' => $role, 'from' => 'matrix-panel']);

        $this->actingAs($user, 'web')->patch($update, ['name' => 'Pemeriksa Unit'])->assertForbidden();
        $admin = $this->signInAsSuperAdmin();
        $drafter = Role::findOrCreate('Drafter', 'web');
        $secondary = Role::findOrCreate('Pemeriksa Sekunder', 'secondary');
        foreach ([$admin->roles->sole(), $drafter, $secondary] as $protectedRole) {
            $this->patch(route('admin.roles.update', $protectedRole), ['name' => 'Peran Baru'])->assertForbidden();
        }
        $this->patch($update, ['name' => $drafter->name])->assertSessionHasErrors('name');
        $other = Role::findOrCreate('Pemeriksa Lain', 'web');
        $matrix = route('admin.users.permissions.index', ['role' => $role->uuid]);
        $invalid = $this->from($matrix)->patch($update, ['name' => $other->name, 'editor_role' => $role->uuid])
            ->assertRedirect($matrix)->assertSessionHasErrors('name');
        $sessionCookie = $invalid->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue());

        $page = HTMLDocument::createFromString($this->get($matrix)->assertOk()->getContent(), LIBXML_NOERROR);
        $modal = $page->querySelector('#role-edit-modal[data-modal-open]');
        $this->assertNotNull($modal);
        $form = $modal->querySelector('form');
        $this->assertSame($update, $form->getAttribute('action'));
        $this->assertSame('PATCH', $form->querySelector('[name="_method"]')->getAttribute('value'));
        $this->assertSame($other->name, $form->querySelector('[name="name"]')->getAttribute('value'));
        $this->assertSame('Peran dengan nama ini sudah ada.', $form->querySelector('.invalid-feedback')->textContent);
        $this->assertNotNull($page->querySelector('[data-role-draft][hidden]'));
        $this->get(route('admin.roles.index'))->assertSeeHtml('data-bs-target="#role-edit-modal"');

        $this->patch($update, ['name' => 'Pemeriksa Unit'])->assertRedirect($matrix);

        $this->assertDatabaseHas('roles', ['uuid' => $role->uuid, 'name' => 'Pemeriksa Unit']);
        $this->assertTrue($user->fresh()->hasRole('Pemeriksa Unit', 'web'));
        $this->actingAs($user->fresh(), 'web')->get(route('pengelolaan.draf-sop'))->assertOk();
    }

    public function test_only_admin_can_delete_a_regular_role_and_its_assignments(): void
    {
        $role = Role::findOrCreate('Koordinator', 'web');
        $permission = Permission::findOrCreate('akses.pengelolaan.draf-sop', 'web');
        $role->givePermissionTo($permission);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $delete = route('admin.roles.destroy', ['role' => $role, 'from' => 'matrix']);

        $this->actingAs($user, 'web')->delete($delete)->assertForbidden();
        $this->get(route('pengelolaan.draf-sop'))->assertOk();

        $this->signInAsSuperAdmin();
        $adminRole = Role::findOrCreate('Administrator', 'web');
        $secondaryRole = Role::findOrCreate('Koordinator', 'secondary');
        $this->get(route('admin.roles.index'))->assertSee('aria-label="Hapus peran Koordinator"', false)
            ->assertDontSee('aria-label="Hapus peran Administrator"', false);
        $this->delete(route('admin.roles.destroy', $adminRole))->assertForbidden();
        $this->delete(route('admin.roles.destroy', $secondaryRole))->assertForbidden();
        $this->delete($delete)->assertRedirect(route('admin.roles.index', ['from' => 'matrix']));

        $this->assertModelMissing($role);
        $this->assertModelExists($user);
        $this->assertModelExists($permission);
        $this->assertFalse($user->fresh()->hasRole('Koordinator', 'web'));
        $this->actingAs($user->fresh(), 'web')->get(route('pengelolaan.draf-sop'))->assertForbidden();
    }

    public function test_only_admin_can_access_administration_and_legacy_direct_grants_do_not_apply(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $adminRole = Role::findOrCreate('Administrator', 'web');
        $admin->assignRole($adminRole);
        $user = User::factory()->create(['is_active' => true]);
        $manager = Role::findOrCreate('Manager', 'web');
        $user->assignRole($manager);
        $user->givePermissionTo(Permission::findOrCreate('akses.pengelolaan.draf-sop', 'web'));

        $this->actingAs($admin, 'web')->get(route('admin.users.index'))->assertOk();
        $this->put(route('admin.users.permissions.update', $adminRole))->assertForbidden();

        $this->actingAs($user, 'web')->get(route('pengelolaan.draf-sop'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();
    }
}
