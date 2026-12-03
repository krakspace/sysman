<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SopSubmissionTest extends TestCase
{
    use RefreshDatabase;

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
        $input = [
            'draft_key' => 'sop-local-1',
            'document' => json_encode([
                'title' => 'Prosedur Baru', 'number' => 'nomor-lama-diabaikan', 'unit' => 'LAB',
                'definition' => 'Definisi', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'related' => 'Laboratorium',
                'procedure' => ['ops' => [['insert' => "Tindakan\n"], ['insert' => "\n"]]],
            ]),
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
        $this->assertDatabaseCount('sops', 0);
        $this->postJson($submit, $input)->assertOk()->assertJsonPath('number', 'KM_UMUM_001');
        $this->postJson($submit, $input)->assertOk()->assertJsonPath('number', 'KM_UMUM_001');
        $this->assertDatabaseCount('sops', 1);
        $this->assertDatabaseHas('sops', ['number' => 'KM_UMUM_001', 'organization_id' => '']);
        $this->assertDatabaseCount('sop_versions', 1);
        $version = DB::table('sop_versions')->first();
        $this->assertSame("\n", json_decode($version->content, true)['procedure']['ops'][1]['insert']);

        $list = route('pengelolaan.dalam-pengajuan');
        $preview = route('sop.submissions.preview', $version->id);
        $workspace = route('sop.submissions.workspace', $version->id);
        $this->get($list)->assertOk()->assertSeeTextInOrder([
            'KM_UMUM_001', 'Reviewer 1 · Reviewer Kedua', 'Reviewer 2 · Reviewer Pertama',
            'Establisher 1 · Penetap Satu', 'Establisher 2 · Penetap Dua',
        ]);
        $this->getJson($preview)->assertOk()->assertJsonPath('title', 'Prosedur Baru');
        $this->actingAs($unrelated)->get($list)->assertOk()->assertDontSeeText('Prosedur Baru');
        $this->getJson($preview)->assertNotFound();
        $this->get($workspace)->assertNotFound();
        $establish = route('sop.submissions.establish', $version->id);
        $this->actingAs($establisher)->get($list)->assertOk()->assertSeeText('Prosedur Baru')->assertDontSeeText('Setujui penetapan')
            ->assertSeeText('Daftar SOP');
        $this->get($workspace)->assertOk()->assertSeeText('Tahapan SOP')->assertDontSeeText('Setujui penetapan');
        $this->post($establish)->assertConflict();
        $review = route('sop.review.update', $version->id);
        $editor = route('sop.review.show', $version->id);
        $this->actingAs($first)->get($workspace)->assertOk()->assertSeeText('Tahapan SOP')
            ->assertDontSee('value="initial"', false)->assertDontSee('name="fields[title]"', false);
        $this->post($review, ['action' => 'initial', 'event_id' => 0])->assertForbidden();
        $this->actingAs($second)->get($list)->assertOk()->assertSee('id="reviewWorkspaceDialog"', false)
            ->assertSee('data-review-workspace="'.$workspace.'"', false)->assertSee('id="large"', false)
            ->assertDontSee('value="initial"', false);
        $this->get($workspace)->assertOk()->assertSeeTextInOrder(['Edit draf', 'Tracking', 'Approval'])
            ->assertSee('name="fields[title]"', false)->assertSee('value="initial"', false)
            ->assertSeeText('Kembalikan untuk revisi')->assertSeeText('Draf dan catatan revisi akan dikembalikan ke Drafter.');
        $this->get($editor.'?panel=edit')->assertOk()->assertSee('name="fields[title]"', false)
            ->assertDontSeeText('Catatan revisi (wajib)');
        $this->get($editor.'?panel=return')->assertOk()->assertSeeText('Catatan revisi (wajib)')
            ->assertSeeText('Draf dan catatan revisi akan dikembalikan ke Drafter.')->assertDontSee('name="fields[title]"', false);
        $this->postJson($review, ['action' => 'return', 'event_id' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson($review, [
            'action' => 'edit', 'event_id' => 0, 'visibility' => 'Public', 'from_submission' => 1,
            'fields' => ['title' => 'Prosedur Disunting', 'purpose' => 'Tujuan baru', 'procedure' => 'Langkah baru'],
        ])->assertOk()->assertJsonPath('redirect', $list);
        $this->get($list)->assertOk()->assertSeeText('Diedit')->assertDontSeeText('Diedit dan disetujui');
        $this->assertDatabaseHas('sop_versions', ['id' => $version->id, 'title' => 'Prosedur Disunting', 'visibility' => 'Public']);
        $version = DB::table('sop_versions')->find($version->id);
        $this->assertSame("Langkah baru\n", json_decode($version->content, true)['procedure']['ops'][0]['insert']);
        $event = fn () => DB::table('sop_review_events')->where('version_id', $version->id)->max('id');
        $this->post($review, ['action' => 'initial', 'event_id' => $event()])->assertRedirect($list);
        $this->actingAs($first)->get($list)->assertOk()->assertSeeText('Diedit dan disetujui');
        $this->get($editor.'?panel=return')->assertOk()->assertSeeText('Draf dan catatan revisi akan dikembalikan ke Drafter.');
        $this->post($review, ['action' => 'return', 'note' => 'Mohon perbaiki prosedur.', 'event_id' => $event()])
            ->assertRedirect($list);
        $this->actingAs($second)->get($list)->assertOk()->assertDontSeeText('Revisi SOP');
        $this->get($workspace)->assertOk()->assertDontSee('value="resubmit"', false);
        $this->actingAs($drafter)->get($list)->assertOk()->assertSeeText('Revisi SOP');
        $this->get($workspace)->assertOk()->assertSeeText('Mohon perbaiki prosedur.')
            ->assertSee('name="fields[title]"', false)->assertSee('value="resubmit"', false);
        $this->get($editor)->assertOk()->assertSeeText('Mohon perbaiki prosedur.');
        $this->post($review, ['action' => 'resubmit', 'event_id' => $event()])->assertRedirect();
        $this->actingAs($first)->post($review, ['action' => 'initial', 'event_id' => $event()])->assertRedirect($list);
        $this->post($establish)->assertForbidden();

        $this->actingAs($secondEstablisher)->get($workspace)->assertOk()->assertSeeText('Setujui penetapan')
            ->assertDontSee('name="fields[title]"', false);
        $this->post($establish)->assertRedirect($list);
        $this->get($workspace)->assertOk()->assertSeeText('Sudah menyetujui')->assertDontSeeText('Setujui penetapan');
        $this->assertDatabaseHas('sop_versions', ['id' => $version->id, 'workflow_status' => 'WAITING_ESTABLISHMENT', 'established_at' => null]);

        $this->actingAs($establisher)->post($establish)->assertRedirect($list);
        $record = DB::table('sop_versions')->find($version->id);
        $this->assertSame('ESTABLISHED', $record->workflow_status);
        $this->assertSame('ACTIVE', $record->document_status);
        $this->assertNotNull($record->published_at);
        $this->assertNotNull($record->established_at);
        $this->post($establish)->assertRedirect($list);
        $this->assertSame($record->established_at, DB::table('sop_versions')->find($version->id)->established_at);
        $this->get($list)->assertOk()->assertDontSeeText('Prosedur Disunting')->assertDontSeeText('Tindak lanjut SOP');
        $library = route('pustaka.sop-berlaku');
        $detail = route('pustaka.detail', $version->id);
        $this->get($library)->assertOk()->assertSeeText('Prosedur Disunting')->assertSee('data-published-preview="'.$detail.'"', false);
        $this->get($detail)->assertOk()->assertSeeText('Minta revisi')->assertSeeText('Nonaktifkan')
            ->assertSeeTextInOrder(['Paraf dan penetapan', 'Reviewer Kedua', 'Reviewer Pertama', 'Penetap Satu', 'Penetap Dua']);
        $this->getJson($detail)->assertOk()
            ->assertJsonPath('number', 'KM_UMUM_001')
            ->assertJsonPath('title', 'Prosedur Disunting')
            ->assertJsonPath('procedure.ops.0.insert', "Langkah baru\n")
            ->assertJsonCount(4, 'approvals')
            ->assertJsonPath('approvals.0.action', 'Paraf')
            ->assertJsonPath('approvals.0.role', 'Reviewer 1')
            ->assertJsonPath('approvals.0.name', 'Reviewer Kedua')
            ->assertJsonPath('approvals.2.action', 'Penetapan')
            ->assertJsonPath('approvals.2.name', 'Penetap Satu')
            ->assertJsonPath('approverName', "Penetap Satu\nPenetap Dua");

        $this->authenticateSuperAdmin();
        $this->get(route('pustaka.master-list'))->assertOk()->assertSeeText('SOP ditetapkan yang belum ditautkan ke acuan')
            ->assertSeeText('Prosedur Disunting')->assertDontSeeText('Organisasi belum diisi');
        $this->post(route('sop.master.store'), ['title' => 'Acuan SOP tanpa organisasi', 'sop_id' => $version->sop_id])
            ->assertRedirect(route('pustaka.master-list'));
        $this->assertDatabaseHas('sop_master_entries', ['sop_id' => $version->sop_id, 'organization_id' => '']);
        $this->get(route('pustaka.master-list'))->assertOk()->assertSeeText('Tersedia');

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
        $ict = $this->member('Akun ICT', 'pengelolaan.draf-sop', EnsurePageAccess::SOP_LIBRARY);
        $hc = $this->member('Akun HC', 'pengelolaan.draf-sop', EnsurePageAccess::SOP_LIBRARY);
        $ict->update(['organization_id' => 'ICT']);
        $hc->update(['organization_id' => 'HC']);
        $reviewer = $this->member('Pemeriksa', EnsurePageAccess::SOP_REVIEW);
        $establisher = $this->member('Penetap', EnsurePageAccess::SOP_ESTABLISH);
        $this->actingAs($ict)->get(route('pengelolaan.draf-sop'))->assertOk()
            ->assertSee('Information & Comunication Technologies')->assertDontSee('Human Capital');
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
        $this->getJson(route('pustaka.detail', $ictVersion))->assertNotFound();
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
