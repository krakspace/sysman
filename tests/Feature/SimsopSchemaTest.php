<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimsopSchemaTest extends TestCase
{
    public function test_new_schema_stores_revisions_with_the_same_code_and_an_immediate_predecessor(): void
    {
        $this->migrateNewSchema();

        DB::table('sops')->insert([
            ['id' => 101, 'reference_id' => null, 'status' => 100, 'code' => 'SOP-001', 'revision_number' => 1, 'revision_code' => '01'],
            ['id' => 102, 'reference_id' => 101, 'status' => 100, 'code' => 'SOP-001', 'revision_number' => 2, 'revision_code' => '02'],
            ['id' => 103, 'reference_id' => 102, 'status' => 50, 'code' => 'SOP-001', 'revision_number' => 3, 'revision_code' => '03'],
        ]);
        DB::table('sop_drafters')->insert(['id' => 201, 'sop_id' => 103, 'status' => 50]);
        DB::table('sop_reviewers')->insert(['id' => 301, 'sop_id' => 103, 'status' => 50]);
        DB::table('attachments')->insert(['id' => 401, 'module' => 'sop', 'module_id' => 103, 'meta_data' => '{"source":"test"}']);

        $this->assertSame(0, DB::table('sops')->insertOrIgnore(['id' => 104, 'code' => 'SOP-001', 'revision_number' => 3]));
        $this->assertDatabaseHas('sops', ['id' => 103, 'reference_id' => 102, 'code' => 'SOP-001', 'revision_code' => '03']);
        $this->assertDatabaseHas('sop_drafters', ['id' => 201, 'sop_id' => 103]);
        $this->assertDatabaseHas('sop_reviewers', ['id' => 301, 'sop_id' => 103]);
        $this->assertDatabaseHas('attachments', ['id' => 401, 'module_id' => 103, 'disk' => 'rustfs', 'visibility' => 'private']);
        $this->assertFalse(Schema::hasTable('sop_versions'));
    }

    public function test_new_schema_supports_a_local_super_admin_without_connecting_to_sso(): void
    {
        $this->migrateNewSchema();

        $this->artisan('app:create-super-admin')
            ->expectsQuestion('Nama', 'Super Admin Pengujian')
            ->expectsQuestion('Username', 'qa-admin')
            ->expectsQuestion('Email', 'qa-admin@example.test')
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'Test-Password-1234')
            ->expectsQuestion('Ulangi kata sandi', 'Test-Password-1234')
            ->assertSuccessful();

        $this->post(route('account.login.store'), ['email' => 'qa-admin@example.test', 'password' => 'Test-Password-1234'])
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertViewHas('metrics', fn (array $metrics): bool => $metrics['Total SOP'] === 0);
        foreach (array_merge(...array_values(config('sidebar'))) as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get(route('admin.users.index'))->assertOk()->assertSeeText('Super Admin Pengujian');
        $this->assertDatabaseCount('sso_identities', 0);
    }

    public function test_dashboard_counts_visible_sops_without_counting_a_draft_revision_twice(): void
    {
        $this->migrateNewSchema();

        $user = User::factory()->create(['is_active' => true, 'organization_id' => '10', 'organization_code' => 'LAB']);
        $role = Role::findOrCreate('Penyusun', 'web');
        foreach ([EnsurePageAccess::SOP_LIBRARY, 'pengelolaan.draf-sop'] as $page) {
            $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
        }
        $user->assignRole($role);

        $sops = [
            ['id' => 101, 'code' => 'SOP-001', 'revision_number' => 1, 'organization_code' => 'LAB'],
            ['id' => 102, 'code' => 'SOP-001', 'revision_number' => 2, 'reference_id' => 101, 'organization_id' => 10],
            ['id' => 103, 'code' => 'SOP-002', 'revision_number' => 1, 'organization_id' => 20],
            ['id' => 104, 'code' => 'SOP-003', 'revision_number' => 1, 'organization_id' => 20],
            ['id' => 105, 'code' => 'SOP-004', 'revision_number' => 1, 'organization_id' => 10, 'deleted_at' => now()],
        ];
        foreach ($sops as $sop) {
            DB::table('sops')->insert($sop);
        }

        $published = ['workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now()];
        DB::table('sop_workflow_states')->insert(['sop_id' => 101, 'review_date' => today()->addDays(10)] + $published);
        DB::table('sop_workflow_states')->insert(['sop_id' => 102]);
        DB::table('sop_workflow_states')->insert(['sop_id' => 103, 'visibility' => 'Public'] + $published);
        DB::table('sop_workflow_states')->insert(['sop_id' => 104] + $published);
        DB::table('sop_workflow_states')->insert(['sop_id' => 105] + $published);
        DB::table('sop_unit_access')->insert(['sop_id' => 104, 'organization_id' => 10, 'kind' => 'invitation']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertViewHas('metrics', [
                'Aktif' => 2,
                'Perlu ditinjau' => 1,
                'Draf SOP' => 1,
                'Dalam proses' => 1,
                'Total SOP' => 2,
            ]);
    }

    public function test_draft_page_reads_revision_notes_from_simsop_for_the_drafters_unit(): void
    {
        $this->migrateNewSchema();

        $user = User::factory()->create(['is_active' => true, 'organization_id' => 'LAB']);
        $role = Role::findOrCreate('Penyusun', 'web');
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission('pengelolaan.draf-sop'), 'web'));
        $user->assignRole($role);

        DB::table('sops')->insert([
            ['id' => 101, 'code' => 'SOP-LAB', 'revision_number' => 1, 'reference_id' => null, 'organization_code' => 'LAB', 'title' => 'SOP Laboratorium'],
            ['id' => 102, 'code' => 'SOP-LAB', 'revision_number' => 2, 'reference_id' => 101, 'organization_code' => 'LAB', 'title' => 'Draf Revisi Laboratorium'],
            ['id' => 103, 'code' => 'SOP-ICT', 'revision_number' => 1, 'reference_id' => null, 'organization_code' => 'ICT', 'title' => 'SOP Unit Lain'],
        ]);
        DB::table('sop_workflow_states')->insert([
            ['sop_id' => 101, 'workflow_status' => 'NEEDS_REVISION'],
            ['sop_id' => 102, 'workflow_status' => 'DRAFT'],
            ['sop_id' => 103, 'workflow_status' => 'NEEDS_REVISION'],
        ]);
        DB::table('sop_activities')->insert([
            'sop_id' => 101, 'actor_id' => $user->id, 'actor_name' => $user->name,
            'action' => 'returned', 'note' => 'Lengkapi prosedur pengambilan sampel.', 'created_at' => now(),
        ]);

        $this->actingAs($user)->get(route('pengelolaan.draf-sop'))->assertOk()
            ->assertSeeText('Draf Revisi Laboratorium')
            ->assertSeeText('Lengkapi prosedur pengambilan sampel.')
            ->assertDontSeeText('SOP Unit Lain')
            ->assertSee('data-local-draft-save', false)
            ->assertSee('id="newDraftBtn"', false)
            ->assertSee('id="submitSopBtn"', false);
    }

    public function test_simsop_lists_and_previews_show_only_accessible_documents(): void
    {
        $this->migrateNewSchema();

        $user = User::factory()->create(['is_active' => true, 'organization_id' => '10', 'organization_code' => 'LAB']);
        $role = Role::findOrCreate('Penyusun', 'web');
        foreach ([EnsurePageAccess::SOP_LIBRARY, EnsurePageAccess::SOP_LIBRARY_ARCHIVE, 'pustaka.master-list', 'pengelolaan.dalam-pengajuan', 'pengelolaan.draf-sop'] as $page) {
            $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
        }
        $user->assignRole($role);

        $sops = [
            ['id' => 101, 'title' => 'Prosedur Laboratorium', 'code' => 'SOP-LAB', 'revision_number' => 1, 'organization_id' => 10, 'organization_code' => 'LAB', 'procedure' => 'Siapkan sampel.'],
            ['id' => 102, 'title' => 'Revisi Laboratorium', 'code' => 'SOP-LAB', 'revision_number' => 2, 'reference_id' => 101, 'organization_id' => 10],
            ['id' => 103, 'title' => 'SOP Privat Unit Lain', 'code' => 'SOP-PRIVAT', 'organization_id' => 20],
            ['id' => 104, 'title' => 'Arsip Laboratorium', 'code' => 'LAB-ARSIP', 'organization_id' => 10],
        ];
        foreach ($sops as $sop) {
            DB::table('sops')->insert($sop);
        }
        foreach ([
            ['sop_id' => 101, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now()],
            ['sop_id' => 102, 'workflow_status' => 'IN_REVIEW'],
            ['sop_id' => 103, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now()],
            ['sop_id' => 104, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ARCHIVED', 'published_at' => now()],
        ] as $state) {
            DB::table('sop_workflow_states')->insert($state);
        }
        DB::table('sop_reviewers')->insert(['id' => 201, 'sop_id' => 102, 'employee_name' => 'Pemeriksa Laboratorium']);

        $this->actingAs($user)->get(route('pengelolaan.dalam-pengajuan', ['q' => 'LAB']))->assertOk()
            ->assertSeeText('Revisi Laboratorium')->assertSeeText('Pemeriksa Laboratorium');
        $this->getJson(route('sop.submissions.preview', 102))->assertOk()->assertJsonPath('revision', 2);
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'semua', 'organization' => 'LAB']))->assertOk()
            ->assertSeeText('Prosedur Laboratorium')->assertDontSeeText('SOP Privat Unit Lain');
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'tidak-berlaku']))->assertOk()
            ->assertSeeText('Arsip Laboratorium')->assertDontSeeText('Prosedur Laboratorium');
        $this->get(route('pustaka.detail', 101))->assertOk()->assertSeeText('Siapkan sampel.');
        $this->getJson(route('pustaka.detail', 101))->assertOk()->assertJsonPath('procedure.ops.0.insert', 'Siapkan sampel.');
        $this->getJson(route('pustaka.detail', 103))->assertNotFound();
        $this->get(route('pustaka.master-list'))->assertOk()->assertSeeText('Tersedia')
            ->assertSeeText('Prosedur Laboratorium')->assertDontSeeText('Revisi Laboratorium')->assertDontSeeText('SOP Privat Unit Lain');
    }

    public function test_simsop_submits_browser_drafts_once_and_supports_submission_without_a_reviewer(): void
    {
        $this->migrateNewSchema();

        $this->authenticateSuperAdmin();
        $reviewer = User::factory()->create(['is_active' => true, 'organization_id' => 'HC']);
        $reviewRole = Role::findOrCreate('Reviewer', 'web');
        $reviewRole->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_REVIEW), 'web'));
        $reviewer->assignRole($reviewRole);
        $draft = [
            'draft_key' => 'local-draft', 'visibility' => 'Private', 'organization_id' => 'ICT',
            'document' => [
                'title' => 'Serah Terima SOP', 'unit' => 'ICT', 'definition' => trim(str_repeat('Isi pengertian. ', 20)),
                'purpose' => 'Menjaga mutu.', 'policy' => 'Kebijakan.', 'related' => 'Unit Laboratorium',
                'procedure' => ['ops' => [['insert' => "Siapkan dokumen.\n", 'attributes' => ['bold' => true]]]],
            ],
            'reviewers' => [$reviewer->id], 'establishers' => [],
        ];
        $submit = route('sop.submissions.store');
        $this->postJson($submit, [...$draft, 'establishers' => [$reviewer->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('establishers');
        $this->assertDatabaseCount('sops', 0);

        $receipt = $this->postJson($submit, $draft)->assertOk()->assertJsonPath('number', 'KM_ICT_001')
            ->assertJsonPath('awaiting_reviewer', false)->json();
        $this->postJson($submit, $draft)->assertOk()->assertExactJson($receipt);
        $this->assertDatabaseCount('sops', 1);
        $this->assertDatabaseCount('sop_drafters', 0);
        $this->assertDatabaseCount('sop_reviewers', 1);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $receipt['sop_id'], 'workflow_status' => 'IN_REVIEW']);
        $this->assertDatabaseHas('sop_notifications', ['sop_id' => $receipt['sop_id'], 'recipient_id' => $reviewer->id]);

        $this->postJson($submit, [...$draft, 'draft_key' => 'unassigned-draft', 'reviewers' => []])->assertOk()
            ->assertJsonPath('number', 'KM_ICT_002')->assertJsonPath('awaiting_reviewer', true);
        $this->get(route('pengelolaan.dalam-pengajuan'))->assertOk()->assertSeeText('Menunggu penugasan Reviewer');
        $this->actingAs($reviewer)->get(route('pengelolaan.dalam-pengajuan'))->assertOk()->assertSeeText('KM_ICT_001')->assertDontSeeText('KM_ICT_002');
        $this->getJson(route('sop.submissions.preview', $receipt['sop_id']))->assertOk()
            ->assertJsonPath('definition', $draft['document']['definition'])->assertJsonPath('related', 'Unit Laboratorium');
    }

    public function test_simsop_reviews_in_order_and_only_the_establisher_can_publish(): void
    {
        $this->migrateNewSchema();
        $this->authenticateSuperAdmin();
        $first = User::factory()->create(['name' => 'Pemeriksa Pertama', 'is_active' => true]);
        $second = User::factory()->create(['name' => 'Pemeriksa Kedua', 'is_active' => true]);
        $director = User::factory()->create(['name' => 'Direktur Penetap', 'is_active' => true]);
        $reviewPermission = Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_REVIEW), 'web');
        $establishPermission = Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_ESTABLISH), 'web');
        $reviewRole = Role::findOrCreate('Reviewer', 'web');
        $reviewRole->givePermissionTo($reviewPermission);
        $first->assignRole($reviewRole);
        $second->assignRole($reviewRole);
        $directorRole = Role::findOrCreate('Establisher', 'web');
        $directorRole->givePermissionTo([$reviewPermission, $establishPermission]);
        $director->assignRole($directorRole);

        $this->get(route('pengelolaan.draf-sop'))->assertOk()
            ->assertViewHas('reviewers', fn ($people): bool => $people->pluck('id')->all() === [$second->id, $first->id])
            ->assertViewHas('establishers', fn ($people): bool => $people->pluck('id')->all() === [$director->id]);

        $submission = [
            'draft_key' => 'draft-for-review', 'visibility' => 'Private', 'organization_id' => 'ICT',
            'document' => ['title' => 'Alur Review', 'unit' => 'ICT', 'definition' => 'Definisi.', 'purpose' => 'Tujuan.',
                'policy' => 'Kebijakan.', 'related' => 'Unit lain.', 'procedure' => ['ops' => [['insert' => 'Kerjakan langkah ini.']]]],
            'reviewers' => [$first->id, $second->id], 'establishers' => [$director->id],
        ];
        $submit = route('sop.submissions.store');
        $this->postJson($submit, [...$submission, 'reviewers' => [$director->id]])->assertUnprocessable()->assertJsonValidationErrors('reviewers');
        $id = $this->postJson($submit, $submission)->assertOk()->json('sop_id');
        $returnedId = $this->postJson($submit, [...$submission, 'draft_key' => 'draft-returned'])->assertOk()->json('sop_id');
        $decision = route('simsop.decide', $id);
        $workspace = route('sop.submissions.workspace', $id);
        $list = route('pengelolaan.dalam-pengajuan');
        $event = DB::table('sop_activities')->where('sop_id', $id)->max('id');

        $this->actingAs($director)->get($list)->assertOk()->assertDontSeeText('Tetapkan SOP');
        $this->postJson($decision, ['event_id' => $event])->assertForbidden();
        $this->actingAs($second)->get(route('pengelolaan.dalam-pengajuan'))->assertOk()->assertDontSeeText('Review SOP');
        $this->actingAs($first)->get($list)->assertOk()->assertSeeText('Review SOP')->assertSee($workspace);
        $this->get($list)->assertOk()->assertSee('<option value="signature">TTD/paraf</option>', false)
            ->assertSee('<option value="qr">QR</option>', false);
        $this->get($workspace)->assertOk()->assertSee('role="tablist"', false)
            ->assertSeeInOrder(['data-bs-target="#workspace-panel-edit"', 'data-bs-target="#workspace-panel-tracking"', 'data-bs-target="#workspace-panel-approval"'], false)
            ->assertDontSee('data-workspace-select', false)->assertSee('data-related-units', false)
            ->assertSeeText('Pratinjau PDF dan setujui')->assertSeeText('Kembalikan untuk revisi');
        $this->postJson($decision, ['action' => 'initial', 'event_id' => $event])->assertConflict();

        $returnEvent = DB::table('sop_activities')->where('sop_id', $returnedId)->max('id');
        $this->postJson(route('simsop.decide', $returnedId), ['action' => 'return', 'event_id' => $returnEvent])
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson(route('simsop.decide', $returnedId), ['action' => 'return', 'event_id' => $returnEvent, 'note' => 'Lengkapi alurnya.'])
            ->assertOk();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $returnedId, 'workflow_status' => 'NEEDS_REVISION']);
        $this->assertDatabaseHas('sop_activities', ['sop_id' => $returnedId, 'action' => 'returned', 'note' => 'Lengkapi alurnya.']);

        $approval = [...$this->previewApproval((string) $id), 'action' => 'initial'];
        $this->post($decision, $approval + ['approval_method' => 'qr'])->assertRedirect($list);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'IN_REVIEW']);
        $firstApproval = DB::table('sop_activities')->where('sop_id', $id)->where('action', 'review_approved')->first();
        $signature = json_decode($firstApproval->changes, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('qr', $signature['approval_method']);
        $this->assertNull($signature['verification_token']);

        $previousToken = (string) Str::uuid();
        DB::table('sop_activities')->where('id', $firstApproval->id)->update([
            'changes' => json_encode(array_replace($signature, ['approval_method' => 'qr', 'verification_token' => $previousToken]), JSON_THROW_ON_ERROR),
        ]);
        $oldQr = route('sop.versions.verify-approval', $previousToken);
        $this->get($workspace)->assertOk()->assertDontSee('data-approval-qr', false);
        $this->getJson(route('sop.submissions.preview', $id))->assertOk()->assertJsonMissingPath('approvals.0.verification_url');
        $this->getJson($oldQr)->assertOk()->assertJsonPath('stage', 'reviewer')->assertJsonPath('method', 'qr');
        $this->get($oldQr)->assertOk()->assertSeeText('Persetujuan tercatat')->assertSeeText($first->name);
        $unrelated = User::factory()->create(['is_active' => true]);
        $this->actingAs($unrelated)->getJson($oldQr)->assertNotFound();
        $this->actingAs($first);
        $editEvent = DB::table('sop_activities')->where('sop_id', $id)->max('id');
        $edit = ['action' => 'edit', 'event_id' => $editEvent, 'visibility' => 'Private', 'related_units' => ['Laboratorium'],
            'fields' => ['title' => 'Alur Review Diperbarui', 'definition' => 'Definisi baru.', 'procedure' => 'Langkah pemeriksaan baru.']];
        $this->postJson($decision, $edit)->assertForbidden();
        $this->actingAs($second)->postJson($decision, $edit)->assertOk();
        $this->postJson($decision, $edit)->assertForbidden();
        $this->getJson($oldQr)->assertNotFound();
        $this->get($workspace)->assertOk()->assertSeeText('Alur Review Diperbarui')->assertSeeText('Bagian diubah')
            ->assertDontSeeText('Pratinjau PDF dan setujui');
        $this->actingAs($first)->getJson(route('sop.submissions.preview', $id))->assertOk()
            ->assertJsonPath('definition', 'Definisi baru.')->assertJsonPath('related', 'Laboratorium')->assertJsonCount(0, 'approvals');
        $this->post($decision, [...$this->previewApproval((string) $id), 'action' => 'initial'])->assertRedirect($list);
        $this->actingAs($second)->post($decision, [...$this->previewApproval((string) $id), 'action' => 'initial'])->assertRedirect($list);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'WAITING_ESTABLISHMENT']);
        $this->assertDatabaseHas('sop_notifications', ['sop_id' => $id, 'recipient_id' => $director->id, 'action' => 'initial']);
        $this->actingAs($director)->get($list)->assertOk()->assertSeeText('Tetapkan SOP')->assertDontSeeText('Review SOP');
        $this->post($decision, $this->previewApproval((string) $id))->assertRedirect($list);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE']);
        $this->assertDatabaseHas('sops', ['id' => $id, 'establish_by' => $director->name]);
        $this->getJson(route('pustaka.detail', $id))->assertOk()->assertJsonCount(3, 'approvals')
            ->assertJsonPath('approvals.0.name', $first->name)->assertJsonPath('approvals.2.name', $director->name)
            ->assertJsonMissingPath('approvals.2.verification_url');
    }

    public function test_establisher_returns_admin_submission_to_the_assigned_drafter_who_can_resubmit(): void
    {
        $this->migrateNewSchema();
        $this->authenticateSuperAdmin();
        $admin = auth()->user();
        $drafter = User::factory()->create(['is_active' => true]);
        $reviewer = User::factory()->create(['is_active' => true]);
        $establisher = User::factory()->create(['is_active' => true]);
        foreach ([
            [$drafter, 'Drafter', 'pengelolaan.draf-sop'],
            [$reviewer, 'Reviewer', EnsurePageAccess::SOP_REVIEW],
            [$establisher, 'Establisher', EnsurePageAccess::SOP_ESTABLISH],
        ] as [$user, $name, $page]) {
            $role = Role::findOrCreate($name, 'web');
            $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
            $user->assignRole($role);
        }

        $id = $this->postJson(route('sop.submissions.store'), [
            'draft_key' => 'admin-draft', 'visibility' => 'Private', 'organization_id' => 'ICT',
            'document' => ['title' => 'SOP Penugasan', 'unit' => 'ICT', 'definition' => 'Definisi.', 'purpose' => 'Tujuan.',
                'policy' => 'Kebijakan.', 'related' => 'Unit lain.', 'procedure' => ['ops' => [['insert' => 'Langkah awal.']]]],
            'reviewers' => [$reviewer->id], 'establishers' => [$establisher->id],
        ])->assertOk()->json('sop_id');
        $this->assertDatabaseHas('sop_drafters', ['sop_id' => $id, 'employee_name' => $drafter->name]);
        $decision = route('simsop.decide', $id);
        $this->actingAs($reviewer)->post($decision, [...$this->previewApproval((string) $id), 'action' => 'initial'])->assertRedirect();
        $event = DB::table('sop_activities')->where('sop_id', $id)->max('id');
        $this->actingAs($establisher)->postJson($decision, ['action' => 'return', 'event_id' => $event, 'note' => 'Lengkapi prosedurnya.'])->assertOk();
        $returned = DB::table('sop_activities')->where('sop_id', $id)->where('action', 'returned')->first();
        $notification = ['event_id' => (string) $returned->id, 'sop_id' => $id, 'action' => 'return_establishment'];
        $this->assertDatabaseHas('sop_notifications', $notification + ['recipient_id' => $drafter->id]);
        $this->assertDatabaseMissing('sop_notifications', $notification + ['recipient_id' => $admin->id]);

        $this->actingAs($drafter)->get(route('pengelolaan.draf-sop'))->assertOk()
            ->assertSeeText('Lengkapi prosedurnya.')->assertSeeText('Buka revisi');
        $this->get(route('sop.submissions.workspace', $id))->assertOk()->assertSeeText('Ajukan ulang');
        $input = ['action' => 'resubmit', 'event_id' => $returned->id, 'visibility' => 'Private', 'related_units' => ['Laboratorium'],
            'fields' => ['title' => 'SOP Penugasan', 'procedure' => 'Langkah pemeriksaan diperinci.']];
        $this->actingAs($admin)->postJson($decision, $input)->assertForbidden();
        $this->actingAs($drafter)->postJson($decision, $input)->assertOk();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'IN_REVIEW']);
        $this->actingAs($reviewer)->getJson(route('sop.submissions.preview', $id))->assertOk()->assertJsonCount(0, 'approvals')
            ->assertJsonPath('procedure.ops.0.insert', "Langkah pemeriksaan diperinci.\n")->assertJsonPath('approval.stage', 'reviewer');
    }

    private function migrateNewSchema(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        $this->artisan('migrate', [
            '--database' => 'sqlite',
            '--path' => ['database/migrations/archive/shared', 'database/migrations/simsop'],
        ])->assertSuccessful();
    }
}
