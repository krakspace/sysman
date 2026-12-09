<?php

namespace Tests\Feature\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SopApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_configure_approval_and_settings_are_scoped_by_organization(): void
    {
        $drafter = $this->createDrafter('ICT');
        $other = $this->createDrafter('HR');
        $reviewer = User::factory()->create(['name' => 'Manager ICT', 'is_active' => true]);
        $directors = User::factory()->count(2)->create(['is_active' => true])->modelKeys();
        $url = route('administrasi.rute-persetujuan.update');
        $settings = [
            'organization_code' => 'ICT',
            'drafter_id' => $drafter->id,
            'reviewer_ids' => [$reviewer->id, '', ''],
            'establisher_count' => 2,
            'establisher_ids' => $directors,
        ];

        $this->actingAs($drafter)->get(route('administrasi.rute-persetujuan'))->assertForbidden();
        $this->put($url, $settings)->assertForbidden();
        $this->authenticateSuperAdmin();

        $this->putJson($url, [
            ...$settings,
            'drafter_id' => $other->id,
            'reviewer_ids' => [$reviewer->id, $reviewer->id],
            'establisher_ids' => [$directors[0]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['drafter_id', 'reviewer_ids.0', 'establisher_ids']);

        $edit = route('administrasi.rute-persetujuan', ['organization' => 'ICT']);
        $this->put($url, $settings)->assertRedirect($edit);
        $this->get($edit)->assertOk()->assertSeeTextInOrder(['Drafter', 'Reviewer 1', 'Reviewer 2', 'Reviewer 3', 'Jumlah Establisher', 'Establisher 1', 'Establisher 2']);
        $this->assertDatabaseCount('sop_approval_settings', 1);

        $this->actingAs($drafter)->get(route('pengelolaan.draf-sop'))
            ->assertOk()->assertSee('data-can-submit="1"', false)
            ->assertSee('data-default-reviewers="'.e(json_encode([$reviewer->id])).'"', false);
        $this->actingAs($other)->get(route('pengelolaan.draf-sop'))
            ->assertOk()->assertSee('data-default-reviewers="[]"', false);
    }

    public function test_selected_review_order_and_number_survive_retries_and_changes_to_defaults(): void
    {
        $drafter = $this->createDrafter('ICT');
        $colleague = $this->createDrafter('ICT');
        $staff = User::factory()->count(6)->create(['is_active' => true]);
        $settings = [
            'organization_code' => 'ICT',
            'drafter_id' => $drafter->id,
            'reviewer_ids' => [$staff[0]->id, $staff[1]->id, $staff[2]->id],
            'establisher_count' => 2,
            'establisher_ids' => [$staff[3]->id, $staff[4]->id],
        ];
        $this->authenticateSuperAdmin();
        $this->put(route('administrasi.rute-persetujuan.update'), $settings)->assertSessionHasNoErrors();

        $url = route('pengelolaan.draf-sop.submit', 'draft-a');
        $payload = [
            'title' => 'Prosedur permintaan aplikasi',
            'template' => 'standard',
            'visibility' => 'public',
            'effective_date' => '2026-12-10',
            'reviewer_ids' => [$staff[2]->id, $staff[0]->id, $staff[1]->id],
            'establisher_ids' => [$staff[4]->id],
        ];

        $this->actingAs($colleague)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($drafter);
        $this->postJson($url, [...$payload, 'reviewer_ids' => [$staff[5]->id, $staff[0]->id, $staff[1]->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('reviewer_ids');
        $this->postJson($url, [...$payload, 'reviewer_ids' => [$staff[2]->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('reviewer_ids');
        $this->postJson($url, [...$payload, 'establisher_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('establisher_ids');

        $submission = $this->postJson($url, $payload)->assertOk()
            ->assertJsonPath('number', 'SOP-000001')
            ->assertJsonPath('reviewers.0.userId', $staff[2]->id)
            ->assertJsonPath('reviewers.1.userId', $staff[0]->id)
            ->assertJsonPath('reviewers.2.userId', $staff[1]->id)
            ->assertJsonPath('establishers.0.userId', $staff[4]->id)
            ->assertJsonCount(1, 'establishers')
            ->assertJsonPath('metadata.visibility', 'public')
            ->assertJsonPath('metadata.effective_date', '2026-12-10');

        $this->authenticateSuperAdmin();
        $this->put(route('administrasi.rute-persetujuan.update'), [...$settings, 'drafter_id' => $colleague->id])->assertSessionHasNoErrors();
        $this->actingAs($drafter)->postJson($url, [...$payload, 'title' => 'Judul berbeda'])
            ->assertOk()->assertExactJson($submission->json());
        $this->assertDatabaseCount('sop_submissions', 1);
    }

    public function test_an_unconfigured_organization_can_submit_with_the_legacy_workflow(): void
    {
        $this->actingAs($this->createDrafter('ICT'))->postJson(route('pengelolaan.draf-sop.submit', 'legacy-draft'), [
            'title' => 'Draf lama',
            'template' => 'standard',
            'visibility' => 'private',
            'reviewer_ids' => [],
            'establisher_ids' => [],
        ])->assertOk()->assertJsonPath('number', 'SOP-000001')->assertJsonPath('reviewers', []);
    }

    private function createDrafter(string $organization): User
    {
        $user = User::factory()->create(['is_active' => true, 'organization_code' => $organization]);
        $role = Role::findOrCreate('Drafter', 'web');
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission('pengelolaan.draf-sop'), 'web'));
        $user->assignRole($role);

        return $user;
    }
}
