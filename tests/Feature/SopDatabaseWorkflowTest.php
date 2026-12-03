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

class SopDatabaseWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_enforces_order_and_resumes_with_the_reviewer_who_returned_it(): void
    {
        $drafter = $this->member('LAB', 'pengelolaan.perlu-revisi');
        $first = $this->member('LAB', EnsurePageAccess::SOP_REVIEW);
        $second = $this->member('LAB', EnsurePageAccess::SOP_REVIEW);
        [, $version] = $this->document($drafter, 'IN_REVIEW');
        $assign = route('sop.review.assign', $version);
        $ordered = $first->id.', '.$second->id;
        $this->actingAs($first)->post($assign, ['reviewers' => $ordered])->assertForbidden();
        $this->authenticateSuperAdmin();
        $this->post($assign, ['reviewers' => $ordered])->assertRedirect(route('sop.review.index'));
        $this->post($assign, ['reviewers' => $ordered])->assertConflict();
        $update = route('sop.review.update', $version);
        $show = route('sop.review.show', $version);
        $event = fn () => DB::table('sop_review_events')->where('version_id', $version)->max('id');

        $this->actingAs($second)->post($update, ['action' => 'initial', 'event_id' => 0])->assertForbidden();
        $this->actingAs($first)->get($show)->assertOk()->assertSeeText('Review tahap 1');
        $this->post($update, ['action' => 'initial', 'event_id' => 0])->assertRedirect();
        $this->actingAs($second)->post($update, ['action' => 'return', 'event_id' => $event()])
            ->assertSessionHasErrors('note');
        $this->post($update, ['action' => 'return', 'target' => 'previous', 'note' => 'Perbaiki prosedur.', 'event_id' => $event()])
            ->assertRedirect();
        $this->assertDatabaseHas('sop_review_events', [
            'version_id' => $version, 'action' => 'return', 'actor_id' => $second->id,
            'recipient_id' => $drafter->id, 'position' => 2, 'note' => 'Perbaiki prosedur.',
        ]);
        $this->actingAs($first)->get($show)->assertForbidden();
        $this->actingAs($drafter)->get($show)->assertOk()->assertSeeText('Perbaiki prosedur.');
        $returnedAt = $event();
        $this->postJson($update, [
            'action' => 'edit', 'visibility' => 'Public', 'event_id' => $returnedAt,
            'content' => json_encode(['ops' => [['insert' => ['image' => 'https://example.test/diagram.png']]]]),
        ])->assertUnprocessable()->assertJsonValidationErrors('content.ops.0.insert');
        $this->post($update, ['action' => 'edit', 'visibility' => 'Public', 'content' => '{"ops":[{"insert":"Revisi"}]}', 'event_id' => $returnedAt])->assertRedirect($show);
        $this->post($update, ['action' => 'resubmit', 'event_id' => $returnedAt])->assertConflict();
        $this->post($update, ['action' => 'resubmit', 'event_id' => $event()])->assertRedirect();

        $this->actingAs($second)->post($update, ['action' => 'return', 'note' => 'Tinjau lagi.', 'event_id' => $event()])
            ->assertRedirect();
        $this->actingAs($drafter)->get($show)->assertOk()->assertSeeText('Tinjau lagi.');
        $this->post($update, ['action' => 'resubmit', 'event_id' => $event()])->assertRedirect();
        $this->actingAs($second)->post($update, ['action' => 'initial', 'event_id' => $event()])->assertRedirect();

        $this->assertDatabaseHas('sop_versions', ['id' => $version, 'workflow_status' => 'WAITING_ESTABLISHMENT', 'visibility' => 'Public']);
        $this->assertDatabaseCount('sop_review_events', 7);
        $this->assertSame(2, DB::table('sop_review_steps')->where('version_id', $version)->whereNotNull('initialed_at')->count());
    }

    public function test_preview_keeps_supported_formatting_and_filters_existing_procedure_operations(): void
    {
        $drafter = $this->member('LAB', 'pengelolaan.draf-sop');
        [, $version] = $this->document($drafter, 'IN_REVIEW');
        $text = '<strong>Prosedur</strong>';
        DB::table('sop_versions')->where('id', $version)->update(['content' => json_encode([
            'ops' => [
                ['insert' => $text, 'attributes' => ['bold' => true, 'link' => 'https://example.test/reference']],
                ['insert' => ['image' => 'https://example.test/diagram.png']],
                ['insert' => "\n", 'attributes' => ['list' => 'bullet']],
            ],
        ])]);

        $this->actingAs($drafter)->getJson(route('sop.submissions.preview', $version))
            ->assertOk()->assertJsonPath('procedure.ops', [
                ['insert' => $text, 'attributes' => ['bold' => true]],
                ['insert' => "\n", 'attributes' => ['list' => 'bullet']],
            ]);
    }

    public function test_drafter_can_resume_a_legacy_return_addressed_to_a_previous_reviewer(): void
    {
        $drafter = $this->member('LAB', 'pengelolaan.draf-sop');
        $previous = $this->member('LAB', EnsurePageAccess::SOP_REVIEW);
        $reviewer = $this->member('LAB', EnsurePageAccess::SOP_REVIEW);
        [, $version] = $this->document($drafter, 'NEEDS_REVISION');
        DB::table('sop_review_steps')->insert([
            ['version_id' => $version, 'position' => 1, 'reviewer_id' => $previous->id, 'initialed_at' => now()],
            ['version_id' => $version, 'position' => 2, 'reviewer_id' => $reviewer->id, 'initialed_at' => null],
        ]);
        $event = DB::table('sop_review_events')->insertGetId([
            'version_id' => $version, 'actor_id' => $reviewer->id, 'recipient_id' => $previous->id,
            'action' => 'return', 'position' => 2, 'note' => 'Lengkapi definisi.', 'created_at' => now(),
        ]);
        $show = route('sop.review.show', $version);

        $this->actingAs($previous)->get($show)->assertForbidden();
        $this->actingAs($drafter)->get(route('sop.review.index'))->assertOk()->assertSee($show);
        $this->get($show)->assertOk()->assertSeeText('Lengkapi definisi.');
        $this->post(route('sop.review.update', $version), ['action' => 'resubmit', 'event_id' => $event])->assertRedirect();

        $this->assertDatabaseHas('sop_versions', ['id' => $version, 'workflow_status' => 'IN_REVIEW']);
        $this->assertDatabaseHas('sop_review_events', ['id' => $event, 'recipient_id' => $previous->id]);
        $this->actingAs($reviewer)->get($show)->assertOk()->assertSeeText('Review tahap 2');
    }

    public function test_establisher_returns_sop_to_drafter_and_both_establishers_approve_the_revision(): void
    {
        $drafter = $this->member('LAB', 'pengelolaan.draf-sop');
        $reviewer = $this->member('LAB', EnsurePageAccess::SOP_REVIEW);
        $first = $this->member('LAB', EnsurePageAccess::SOP_ESTABLISH);
        $second = $this->member('LAB', EnsurePageAccess::SOP_ESTABLISH);
        $unassigned = $this->member('ICU', EnsurePageAccess::SOP_ESTABLISH);
        [, $version] = $this->document($drafter, 'WAITING_ESTABLISHMENT');
        $initialed = now()->subHour()->toDateTimeString();
        DB::table('sop_review_steps')->insert([
            'version_id' => $version, 'position' => 1, 'reviewer_id' => $reviewer->id, 'initialed_at' => $initialed,
        ]);
        DB::table('sop_establishment_steps')->insert([
            ['version_id' => $version, 'position' => 1, 'establisher_id' => $first->id],
            ['version_id' => $version, 'position' => 2, 'establisher_id' => $second->id],
        ]);
        $establish = route('sop.submissions.establish', $version);
        $update = route('sop.review.update', $version);
        $show = route('sop.review.show', $version);
        $returnForm = route('sop.review.show', ['version' => $version, 'panel' => 'return']);
        $list = route('pengelolaan.dalam-pengajuan');
        $latestEvent = fn () => DB::table('sop_review_events')->where('version_id', $version)->max('id');
        $return = ['action' => 'return', 'event_id' => 0, 'note' => 'Lengkapi prosedur dan rujukan.'];

        $this->actingAs($first)->post($establish, ['event_id' => 0])->assertRedirect($list);
        $approvedAt = DB::table('sop_establishment_steps')->where('version_id', $version)->where('position', 1)->value('approved_at');
        $this->assertNotNull($approvedAt);
        $this->get($returnForm)->assertForbidden();
        $this->actingAs($unassigned)->get($returnForm)->assertForbidden();
        $this->post($update, $return)->assertForbidden();

        $this->actingAs($second)->get($list)->assertOk()->assertSeeText('Kembalikan untuk revisi');
        $this->get($returnForm)->assertOk()->assertSeeText('Draf dan catatan revisi akan dikembalikan ke Drafter.');
        $this->postJson($update, array_replace($return, ['note' => '']))->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson($update, $return)->assertOk()->assertJsonPath('redirect', $list);
        $this->assertDatabaseHas('sop_versions', ['id' => $version, 'workflow_status' => 'NEEDS_REVISION', 'published_at' => null]);
        $this->assertDatabaseHas('sop_review_events', [
            'version_id' => $version, 'action' => 'return_establishment', 'actor_id' => $second->id,
            'recipient_id' => $drafter->id, 'position' => 2, 'note' => $return['note'],
        ]);
        $this->assertDatabaseHas('sop_review_events', [
            'version_id' => $version, 'action' => 'establishment_approved', 'actor_id' => $first->id, 'created_at' => $approvedAt,
        ]);
        $this->assertDatabaseHas('sop_establishment_steps', ['version_id' => $version, 'establisher_id' => $first->id, 'approved_at' => null]);
        $this->post($establish, ['event_id' => 0])->assertConflict();
        $this->post($update, ['action' => 'resubmit', 'event_id' => $latestEvent()])->assertForbidden();

        $this->actingAs($drafter)->get($list)->assertOk()->assertSeeText('Revisi SOP');
        $this->get($show)->assertOk()->assertSeeText('Catatan revisi dari Establisher 2')->assertSeeText($return['note']);
        $this->post($update, [
            'action' => 'edit', 'event_id' => $latestEvent(), 'visibility' => 'Private',
            'fields' => ['title' => 'Prosedur diperbaiki', 'procedure' => 'Prosedur dan rujukan lengkap'],
        ])->assertRedirect($show);
        $this->post($update, ['action' => 'resubmit', 'event_id' => $latestEvent()])->assertRedirect($list);

        $this->assertDatabaseHas('sop_versions', [
            'id' => $version, 'workflow_status' => 'WAITING_ESTABLISHMENT', 'title' => 'Prosedur diperbaiki', 'published_at' => null,
        ]);
        $this->assertDatabaseHas('sop_review_steps', ['version_id' => $version, 'reviewer_id' => $reviewer->id, 'initialed_at' => $initialed]);
        $this->actingAs($second)->post($establish, ['event_id' => 0])->assertConflict();
        $this->post($establish)->assertConflict();
        $revisionEvent = $latestEvent();
        $this->post($establish, ['event_id' => $revisionEvent])->assertRedirect($list);
        $this->assertDatabaseHas('sop_versions', ['id' => $version, 'workflow_status' => 'WAITING_ESTABLISHMENT', 'published_at' => null]);
        $this->actingAs($first)->post($establish, ['event_id' => $revisionEvent])->assertRedirect($list);
        $this->assertDatabaseHas('sop_versions', ['id' => $version, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE']);
    }

    public function test_master_list_and_dashboard_use_database_status_and_organization_scope(): void
    {
        $lab = $this->member('LAB', 'pustaka.master-list', EnsurePageAccess::SOP_LIBRARY);
        $other = $this->member('ICU', 'pustaka.master-list', EnsurePageAccess::SOP_LIBRARY);
        [$active, $activeVersion] = $this->document($lab, 'ESTABLISHED', 'ACTIVE');
        DB::table('sop_versions')->where('id', $activeVersion)->update(['review_date' => today()->addDays(21)->toDateString()]);
        [$pending] = $this->document($lab, 'DRAFT');
        [$foreign, $foreignVersion] = $this->document($other, 'ESTABLISHED', 'ACTIVE');
        $entries = route('pustaka.master-list');
        $store = route('sop.master.store');
        $this->authenticateSuperAdmin();

        $this->post($store, ['title' => 'Acuan aktif', 'organization_id' => 'LAB', 'sop_id' => $active])->assertRedirect($entries);
        $this->post($store, ['title' => 'Acuan draf', 'organization_id' => 'LAB', 'sop_id' => $pending])->assertRedirect($entries);
        $this->post($store, ['title' => 'Acuan kosong', 'organization_id' => 'LAB'])->assertRedirect($entries);
        $this->post($store, ['title' => 'Salah organisasi', 'organization_id' => 'LAB', 'sop_id' => $foreign])->assertSessionHasErrors('sop_id');
        $this->post($store, ['title' => 'Acuan ICU', 'organization_id' => 'ICU', 'sop_id' => $foreign])->assertRedirect($entries);

        $this->actingAs($lab)->get($entries)->assertOk()->assertSeeTextInOrder([
            'Acuan aktif', 'LAB · Tersedia', 'Acuan draf', 'LAB · Dalam proses', 'Acuan kosong', 'LAB · Belum tersedia',
        ])->assertDontSeeText('Acuan ICU');
        $this->post($store, ['title' => 'Ditolak', 'organization_id' => 'LAB'])->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertViewHas('metrics', fn ($metrics) => $metrics['Aktif'] === 1
            && $metrics['Perlu ditinjau'] === 1 && $metrics['Total SOP'] === 1)
            ->assertSeeText('33%')->assertDontSeeText('ICU');
        $this->get(route('pustaka.detail', $foreignVersion))->assertNotFound();
        $this->get(route('pustaka.detail', $activeVersion))->assertOk()->assertSeeText('Riwayat versi');
    }

    private function member(string $organization, string ...$pages): User
    {
        $user = User::factory()->create(['is_active' => true, 'organization_id' => $organization]);
        $role = Role::findOrCreate((string) Str::uuid(), 'web');
        foreach ($pages as $page) {
            $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
        }
        $user->assignRole($role);

        return $user;
    }

    private function document(User $owner, string $workflow, ?string $status = null): array
    {
        $sop = (string) Str::uuid();
        $version = (string) Str::uuid();
        DB::table('sops')->insert(['id' => $sop, 'organization_id' => $owner->organization_id, 'created_by' => $owner->id]);
        DB::table('sop_versions')->insert([
            'id' => $version, 'sop_id' => $sop, 'revision' => 1, 'title' => 'Prosedur layanan',
            'content' => '{"ops":[{"insert":"Isi"}]}', 'visibility' => 'Private', 'workflow_status' => $workflow,
            'document_status' => $status, 'published_at' => $status ? now() : null,
        ]);

        return [$sop, $version];
    }
}
