<?php

namespace Tests\Feature\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\LegacySopTestCase;

class SopSubmissionTest extends LegacySopTestCase
{
    public function test_submission_preserves_the_chosen_order_and_is_safe_to_retry(): void
    {
        $drafter = $this->member('Drafter', 'pengelolaan.draf-sop', 'pengelolaan.dalam-pengajuan', EnsurePageAccess::SOP_LIBRARY);
        $drafter->update(['organization_id' => null]);
        $first = $this->member('Reviewer Pertama', EnsurePageAccess::SOP_REVIEW);
        $second = $this->member('Reviewer Kedua', EnsurePageAccess::SOP_REVIEW);
        $establisher = $this->member('Penetap Satu', EnsurePageAccess::SOP_ESTABLISH);
        $secondEstablisher = $this->member('Penetap Dua', EnsurePageAccess::SOP_ESTABLISH);
        $unrelated = $this->member('Tidak Ditugaskan', EnsurePageAccess::SOP_REVIEW);
        $submit = route('sop.submissions.store');
        $definition = '<strong>Definisi</strong> {{ SOP }}';
        $document = [
            'title' => 'Prosedur Baru', 'number' => 'nomor-lama-diabaikan', 'unit' => 'LAB',
            'definition' => $definition, 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'related' => 'Laboratorium',
            'procedure' => ['ops' => [['insert' => "Tindakan\n", 'attributes' => ['bold' => true]], ['insert' => "\n"]]],
        ];
        $input = [
            'draft_key' => 'sop-local-1',
            'document' => json_encode($document),
            'visibility' => 'Private',
            'reviewers' => [$second->id, $first->id],
            'establishers' => [$establisher->id, $secondEstablisher->id],
        ];

        $this->actingAs($drafter)->get(route('pengelolaan.draf-sop'))->assertOk()
            ->assertSeeText('Pilih Reviewer dan Establisher')->assertSeeText('Penetap Satu')
            ->assertDontSee('name="effective_date"', false);
        $this->postJson($submit, array_replace($input, ['establishers' => [$unrelated->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('establishers');
        $this->postJson($submit, array_replace($input, ['reviewers' => [$first->id, $first->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('reviewers.1');
        $invalidProcedure = ['ops' => [[
            'insert' => 'Tindakan',
            'attributes' => ['bold' => ['value' => true], 'list' => 'checked'],
        ]]];
        $this->postJson($submit, array_replace($input, [
            'document' => json_encode(array_replace($document, ['procedure' => $invalidProcedure])),
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'document.procedure.ops.0.attributes.bold', 'document.procedure.ops.0.attributes.list',
        ]);
        $this->assertDatabaseCount('sops', 0);
        $this->postJson($submit, $input)->assertOk()->assertJsonPath('number', 'KM_UMUM_001');
        $this->postJson($submit, $input)->assertOk()->assertJsonPath('number', 'KM_UMUM_001');
        $this->assertDatabaseCount('sops', 1);
        $this->assertDatabaseHas('sops', ['number' => 'KM_UMUM_001', 'organization_id' => '']);
        $this->assertDatabaseCount('sop_versions', 1);
        $version = DB::table('sop_versions')->first();
        $this->assertSame("\n", json_decode($version->content, true)['procedure']['ops'][1]['insert']);
        $this->assertDatabaseHas('sop_notifications', ['version_id' => $version->id, 'recipient_id' => $second->id, 'action' => 'submitted']);

        $list = route('pengelolaan.dalam-pengajuan');
        $preview = route('sop.submissions.preview', $version->id);
        $workspace = route('sop.submissions.workspace', $version->id);
        $this->get($list)->assertOk()->assertSeeTextInOrder([
            'KM_UMUM_001', 'Reviewer 1 · Reviewer Kedua', 'Reviewer 2 · Reviewer Pertama',
            'Establisher 1 · Penetap Satu', 'Establisher 2 · Penetap Dua',
        ]);
        $this->getJson($preview)->assertOk()->assertJsonPath('title', 'Prosedur Baru')
            ->assertJsonPath('definition', $definition)->assertJsonPath('procedure.ops.0.attributes.bold', true);
        $this->actingAs($unrelated)->get($list)->assertOk()->assertDontSeeText('Prosedur Baru');
        $this->getJson($preview)->assertNotFound();
        $this->get($workspace)->assertNotFound();
        $establish = route('sop.submissions.establish', $version->id);
        $this->actingAs($establisher)->get($list)->assertOk()->assertSeeText('Prosedur Baru')->assertDontSeeText('Setujui penetapan')
            ->assertSeeText('Daftar SOP');
        $this->post($establish)->assertConflict();
        $review = route('sop.review.update', $version->id);
        $editor = route('sop.review.show', $version->id);
        $this->actingAs($first)->get($list)->assertOk()->assertDontSee('value="initial"', false);
        $this->post($review, ['action' => 'initial', 'event_id' => 0])->assertForbidden();
        $this->actingAs($second)->get($list)->assertOk()->assertDontSee('value="initial"', false)->assertSee('id="previewApproveBtn"', false)
            ->assertSee('id="editReviewDialog"', false)->assertSee('id="rejectReviewDialog"', false)->assertSee('id="large"', false)
            ->assertSeeText('Kembalikan untuk revisi')->assertDontSeeText('Setujui dan beri paraf');
        $this->get($editor.'?panel=edit')->assertOk()->assertSee('name="fields[title]"', false)
            ->assertSee('name="related_units[]"', false)->assertSee('multiple', false)
            ->assertSeeText(config('sop.related_units_default'))->assertSeeText('Laboratorium')
            ->assertSee($definition)->assertDontSee($definition, false)->assertDontSeeText('Catatan revisi (wajib)');
        $this->get($workspace)->assertOk()->assertSeeTextInOrder(['Edit draf', 'Tracking', 'Approval'])
            ->assertSee('name="related_units[]"', false)->assertSee('data-submission-preview="'.$preview.'"', false)
            ->assertDontSee('value="initial"', false);
        $this->getJson($editor.'?panel=edit')->assertOk()->assertJsonPath('event_id', 0)
            ->assertJsonPath('fields.definition', $definition)->assertJsonStructure(['csrf_token', 'related_unit_options']);
        $this->get($editor.'?panel=return')->assertOk()->assertSeeText('Catatan revisi (wajib)')
            ->assertSeeText('Draf dan catatan revisi akan dikembalikan ke Drafter.')->assertDontSee('name="fields[title]"', false);
        $this->getJson($editor.'?panel=return')->assertOk()->assertJsonMissingPath('fields');
        $this->postJson($review, ['action' => 'return', 'event_id' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson($review, [
            'action' => 'edit', 'event_id' => 0, 'visibility' => 'Public', 'from_submission' => 1,
            'fields' => ['title' => 'Prosedur Disunting', 'purpose' => 'Tujuan baru', 'procedure' => 'Langkah baru'],
            'related_units' => ['Human Capital', 'Laboratorium'],
        ])->assertOk()->assertJsonPath('redirect', $list);
        $this->get($list)->assertOk()->assertSeeText('Diedit')->assertDontSeeText('Diedit dan disetujui');
        $this->assertDatabaseHas('sop_versions', ['id' => $version->id, 'title' => 'Prosedur Disunting', 'visibility' => 'Public']);
        $version = DB::table('sop_versions')->find($version->id);
        $this->assertSame("Langkah baru\n", json_decode($version->content, true)['procedure']['ops'][0]['insert']);
        $this->assertSame("Human Capital\nLaboratorium", json_decode($version->content, true)['related']);
        $event = fn () => DB::table('sop_review_events')->where('version_id', $version->id)->max('id');
        $this->post($review, [...$this->previewApproval($version->id), 'action' => 'initial'])->assertRedirect($list);
        $this->assertDatabaseHas('sop_notifications', ['version_id' => $version->id, 'recipient_id' => $drafter->id, 'action' => 'initial']);
        $this->assertDatabaseHas('sop_notifications', ['version_id' => $version->id, 'recipient_id' => $first->id, 'action' => 'initial']);
        $this->actingAs($first)->get($list)->assertOk()->assertSeeText('Diedit dan disetujui');
        $this->get($editor.'?panel=return')->assertOk()->assertSeeText('Draf dan catatan revisi akan dikembalikan ke Drafter.');
        $this->post($review, ['action' => 'return', 'note' => 'Mohon perbaiki prosedur.', 'event_id' => $event()])
            ->assertRedirect($list);
        $this->assertDatabaseHas('sop_notifications', ['version_id' => $version->id, 'recipient_id' => $drafter->id, 'action' => 'return']);
        $this->actingAs($second)->get($list)->assertOk()->assertDontSeeText('Revisi SOP');
        $this->actingAs($drafter)->get($list)->assertOk()->assertSeeText('Revisi SOP');
        $this->get($editor)->assertOk()->assertSeeText('Mohon perbaiki prosedur.');
        $original = $version;
        $draft = $this->postJson(route('sop.versions.revise', $original->id))->assertOk()->assertJsonPath('previous_version_id', $original->id)->json();
        $version = DB::table('sop_versions')->find($draft['version_id']);
        $this->postJson(route('sop.versions.submit', $version->id), ['lock_version' => $draft['lock_version']])->assertOk();
        $this->assertDatabaseHas('sop_versions', ['id' => $original->id, 'document_status' => 'ARCHIVED']);
        $establish = route('sop.submissions.establish', $version->id);
        $review = route('sop.review.update', $version->id);
        $event = fn () => DB::table('sop_review_events')->where('version_id', $version->id)->max('id');

        $this->actingAs($second)->post($review, [...$this->previewApproval($version->id), 'action' => 'initial'])->assertRedirect($list);
        $this->actingAs($first)->post($review, [...$this->previewApproval($version->id), 'action' => 'initial'])->assertRedirect($list);
        $this->post($establish)->assertForbidden();
        $this->actingAs($secondEstablisher)->post($establish)->assertForbidden();

        $this->actingAs($establisher)->get($list)->assertOk()->assertDontSeeText('Setujui penetapan')->assertSee('id="approvalConfirmDialog"', false);
        $this->post($establish, $this->previewApproval($version->id))->assertRedirect($list);
        $this->assertDatabaseHas('sop_notifications', ['version_id' => $version->id, 'recipient_id' => $drafter->id, 'action' => 'establishment_approved']);
        $this->get($list)->assertOk()->assertSeeText('Sudah menyetujui')->assertDontSeeText('Setujui penetapan');
        $this->assertDatabaseHas('sop_versions', ['id' => $version->id, 'workflow_status' => 'WAITING_ESTABLISHMENT', 'established_at' => null]);

        $this->actingAs($secondEstablisher)->post($establish, $this->previewApproval($version->id))->assertRedirect($list);
        $record = DB::table('sop_versions')->find($version->id);
        $this->assertSame('ESTABLISHED', $record->workflow_status);
        $this->assertSame('ACTIVE', $record->document_status);
        $this->assertNotNull($record->published_at);
        $this->assertNotNull($record->established_at);
        $this->post($establish)->assertRedirect($list);
        $this->assertSame($record->established_at, DB::table('sop_versions')->find($version->id)->established_at);
        $this->assertSame(['establishment_approved', 'established'], DB::table('sop_notifications')
            ->where('version_id', $version->id)->where('recipient_id', $drafter->id)
            ->whereIn('action', ['establishment_approved', 'established'])->orderBy('id')->pluck('action')->all());
        $this->get($list)->assertOk()->assertDontSeeText('Prosedur Disunting')->assertDontSeeText('Tindak lanjut SOP');
        $library = route('pustaka.sop-berlaku');
        $detail = route('pustaka.detail', $version->id);
        $this->get($library)->assertOk()->assertSeeText('Prosedur Disunting')->assertSee($detail);
        $this->get($detail)->assertOk()->assertSeeText('Minta revisi')->assertSeeText('Nonaktifkan')
            ->assertSee('data-confirm-title="Yakin ingin meminta revisi SOP ini?"', false)
            ->assertSee('data-confirm-title="Yakin ingin menonaktifkan SOP ini?"', false)
            ->assertSee('id="sopActionConfirmation"', false);

        $this->authenticateSuperAdmin();
        $masterList = route(EnsurePageAccess::SOP_LIBRARY, ['tab' => 'master-list']);
        $this->get($masterList)->assertOk()->assertSeeText('SOP ditetapkan yang belum ditautkan ke acuan')
            ->assertSeeText('Prosedur Disunting')->assertDontSeeText('Organisasi belum diisi');
        $this->post(route('sop.master.store'), ['title' => 'Acuan SOP tanpa organisasi', 'sop_id' => $version->sop_id])
            ->assertRedirect($masterList);
        $this->assertDatabaseHas('sop_master_entries', ['sop_id' => $version->sop_id, 'organization_id' => '']);
        $this->get($masterList)->assertOk()->assertSeeText('Tersedia');

        $libraryViewer = $this->member('Pembaca Pustaka', EnsurePageAccess::SOP_LIBRARY);
        $this->actingAs($libraryViewer)->get($library)->assertOk()->assertSeeText('Prosedur Disunting');
        $this->get($detail)->assertOk()->assertDontSeeText('Minta revisi');

        $action = route('pustaka.lifecycle', $version->id);
        $this->post($action, ['action' => 'deactivate', 'note' => 'Percobaan tanpa izin'])->assertForbidden();
        $outsider = $this->member('Penetap tidak ditugaskan', EnsurePageAccess::SOP_ESTABLISH);
        $this->actingAs($outsider)->post($action, ['action' => 'deactivate', 'note' => 'Percobaan tanpa tugas'])->assertForbidden();
        $this->actingAs($secondEstablisher)->post($action, ['action' => 'request_revision', 'note' => 'Perbarui instruksi.'])->assertRedirect($detail);
        $this->actingAs($drafter)->get($detail)->assertOk()->assertSeeText('Perbarui instruksi.');
        $this->actingAs($secondEstablisher)->post($action, ['action' => 'deactivate', 'note' => 'Prosedur sudah diganti.'])->assertRedirect($detail);
        $this->assertDatabaseHas('sop_versions', ['id' => $version->id, 'document_status' => 'REVOKED']);
        $this->assertDatabaseCount('sop_lifecycle_actions', 2);
        $this->get($list)->assertOk()->assertDontSeeText('Prosedur Disunting');
        $this->get($library)->assertOk()->assertDontSeeText('Prosedur Disunting');
        $this->get(route('pustaka.sop-berlaku', ['status' => 'tidak-berlaku']))->assertOk()->assertSeeText('Prosedur Disunting');
    }

    public function test_organizations_see_their_own_private_and_all_published_public_sops(): void
    {
        $this->fakeMasterDataOrganizations();
        $ict = $this->member('Akun ICT', 'pengelolaan.draf-sop', EnsurePageAccess::SOP_LIBRARY);
        $hc = $this->member('Akun HC', 'pengelolaan.draf-sop', EnsurePageAccess::SOP_LIBRARY);
        $ict->update(['organization_id' => 'ICT']);
        $hc->update(['organization_id' => 'HC']);
        $reviewer = $this->member('Pemeriksa', EnsurePageAccess::SOP_REVIEW);
        $establisher = $this->member('Penetap', EnsurePageAccess::SOP_ESTABLISH);
        $this->actingAs($ict)->get(route('pengelolaan.draf-sop'))->assertOk()
            ->assertViewHas('organizations', fn (array $units) => array_keys($units) === ['ICT'])
            ->assertViewHas('relatedUnitOptions', fn (array $units) => isset($units['ICT'], $units['HC']));
        $payload = [
            'draft_key' => 'ict-private',
            'document' => json_encode([
                'title' => 'Panduan privat ICT', 'unit' => 'ICT',
                'definition' => 'Definisi', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'related' => 'Teknologi',
                'procedure' => ['ops' => [['insert' => 'Langkah']]],
            ]),
            'visibility' => 'Private',
            'organization_id' => 'HC',
            'reviewers' => [$reviewer->id],
            'establishers' => [$establisher->id],
        ];
        $this->postJson(route('sop.submissions.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('organization_id');
        $payload['organization_id'] = 'ICT';
        $this->postJson(route('sop.submissions.store'), $payload)->assertOk();
        $this->assertDatabaseHas('sops', ['number' => 'KM_ICT_001', 'organization_id' => 'ICT']);

        $ictVersion = DB::table('sop_versions')->value('id');
        DB::table('sop_versions')->where('id', $ictVersion)->update([
            'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now(),
        ]);
        foreach (['Private' => 'Panduan privat HC', 'Public' => 'Panduan publik'] as $visibility => $title) {
            $id = (string) Str::uuid();
            DB::table('sops')->insert(['id' => $id, 'organization_id' => 'HC', 'created_by' => $hc->id]);
            DB::table('sop_versions')->insert([
                'id' => (string) Str::uuid(), 'sop_id' => $id, 'revision' => 1, 'title' => $title, 'content' => '{}',
                'visibility' => $visibility, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now(),
            ]);
        }

        $library = route('pustaka.sop-berlaku');
        $this->get($library)->assertOk()->assertSeeText('Panduan privat ICT')->assertSeeText('Panduan publik')->assertDontSeeText('Panduan privat HC');
        $this->get(route('dashboard'))->assertViewHas('metrics', fn ($metrics) => $metrics['Aktif'] === 2 && $metrics['Total SOP'] === 2);
        $this->actingAs($hc)->get($library)->assertOk()->assertSeeText('Panduan privat HC')->assertSeeText('Panduan publik')->assertDontSeeText('Panduan privat ICT');
        $this->get(route('pustaka.detail', $ictVersion))->assertNotFound();
        $this->get(route('dashboard'))->assertViewHas('metrics', fn ($metrics) => $metrics['Aktif'] === 2 && $metrics['Total SOP'] === 2);
        $this->actingAs($reviewer)->get($library)->assertOk()->assertSeeText('Panduan publik')->assertDontSeeText('Panduan privat ICT');
    }

    public function test_document_numbers_continue_existing_sequences_and_restart_for_each_organization(): void
    {
        $ict = $this->member('ICT Drafter', 'pengelolaan.draf-sop');
        $hc = $this->member('HC Drafter', 'pengelolaan.draf-sop');
        $ict->update(['organization_id' => 'ICT']);
        $hc->update(['organization_id' => 'HC']);
        $reviewer = $this->member('Reviewer', EnsurePageAccess::SOP_REVIEW);
        $establisher = $this->member('Establisher', EnsurePageAccess::SOP_ESTABLISH);
        DB::table('sops')->insert([
            'id' => (string) Str::uuid(), 'number' => 'KM_ICT_008',
            'organization_id' => 'ICT', 'created_by' => $ict->id,
        ]);

        $input = [
            'draft_key' => 'draft-one',
            'document' => json_encode([
                'title' => 'Panduan uji', 'unit' => 'Unit uji',
                'definition' => 'Definisi', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'related' => 'Unit terkait',
                'procedure' => ['ops' => [['insert' => 'Ikuti prosedur.']]],
            ]),
            'visibility' => 'Private',
            'reviewers' => [$reviewer->id],
            'establishers' => [$establisher->id],
        ];
        $submit = route('sop.submissions.store');

        $this->actingAs($ict)->postJson($submit, $input)->assertOk()->assertJsonPath('number', 'KM_ICT_009');
        $second = array_replace($input, ['draft_key' => 'draft-two']);
        $this->postJson($submit, $second)->assertOk()->assertJsonPath('number', 'KM_ICT_010');
        $this->postJson($submit, $input)->assertOk()->assertJsonPath('number', 'KM_ICT_009');
        $this->actingAs($hc)->postJson($submit, $input)->assertOk()->assertJsonPath('number', 'KM_HC_001');
        $this->assertDatabaseCount('sops', 4);
        $this->assertDatabaseHas('sop_number_sequences', ['prefix' => 'KM_ICT_', 'last_number' => 10]);
    }

    private function member(string $name, string ...$pages): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'organization_id' => 'LAB']);
        $role = Role::findOrCreate((string) Str::uuid(), 'web');
        foreach ($pages as $page) {
            $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
        }

        return $user->assignRole($role);
    }
}
