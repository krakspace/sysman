<?php

namespace Tests\Feature\Sop;

use App\Events\SopActivityRecorded;
use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class SopVersionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_sop_is_revised_and_shared_with_new_units_before_fresh_approvals(): void
    {
        Event::fake([SopActivityRecorded::class]);
        $author = $this->member('ICT', 'pengelolaan.draf-sop');
        $drafter = $this->member('ICT', 'pengelolaan.draf-sop');
        $finance = $this->member('FIN', 'pengelolaan.draf-sop');
        $logistics = $this->member('LOG', 'pengelolaan.draf-sop');
        $outsider = $this->member('HC', 'pengelolaan.draf-sop');
        $reviewer = $this->member('ICT', EnsurePageAccess::SOP_REVIEW);
        $financeReviewer = $this->member('FIN', EnsurePageAccess::SOP_REVIEW);
        $oldEstablisher = $this->member('ICT', EnsurePageAccess::SOP_ESTABLISH);
        $newEstablisher = $this->member('LOG', EnsurePageAccess::SOP_ESTABLISH);
        $reviewer->update(['name' => 'Pemeriksa Awal', 'job_title' => 'Kepala Pemeriksaan']);

        $original = $this->actingAs($author)->postJson(route('sop.versions.store'), [
            'document' => ['title' => 'SOP Persediaan', 'procedure' => ['ops' => [['insert' => 'Catat persediaan.']]]],
            'reviewer_ids' => [$reviewer->id], 'establisher_ids' => [$oldEstablisher->id],
        ])->assertCreated()->assertJsonPath('document.related', config('sop.related_units_default'))->json();
        $oldId = $original['version_id'];
        $this->actingAs($finance)->getJson(route('sop.versions.show', $oldId))->assertNotFound();

        $this->actingAs($drafter)->getJson(route('sop.versions.drafts'))->assertOk()->assertJsonPath('data.0.version_id', $oldId);
        $saved = $this->patchJson(route('sop.versions.update', $oldId), [
            'title' => 'SOP Persediaan Unit', 'lock_version' => $original['lock_version'],
        ])->assertOk()->assertJsonPath('title', 'SOP Persediaan Unit')->json();
        $this->patchJson(route('sop.versions.update', $oldId), ['title' => 'Draf basi', 'lock_version' => $original['lock_version']])->assertConflict();
        $this->postJson(route('sop.versions.submit', $oldId), ['lock_version' => $saved['lock_version']])->assertOk();
        $note = 'Libatkan unit Keuangan dan Logistik.';
        $this->actingAs($reviewer)->postJson(route('sop.review.update', $oldId), [
            'action' => 'reject', 'note' => $note, 'event_id' => 0,
        ])->assertOk();
        Event::assertDispatched(SopActivityRecorded::class, fn (SopActivityRecorded $event) => $event->action === 'rejected'
            && $event->versionId === $oldId && in_array($drafter->id, $event->recipientUserIds, true)
            && in_array($oldEstablisher->id, $event->recipientUserIds, true) && ! in_array($reviewer->id, $event->recipientUserIds, true));
        $this->assertDatabaseHas('sop_versions', ['id' => $oldId, 'document_status' => 'ARCHIVED']);

        $this->actingAs($drafter)->getJson(route('sop.versions.archives', ['organization' => 'ICT']))->assertOk()
            ->assertJsonPath('folders.0.organization_id', 'ICT')->assertJsonPath('versions.data.0.version_id', $oldId);
        $revision = $this->postJson(route('sop.versions.revise', $oldId))->assertOk()
            ->assertJsonPath('sop_id', $original['sop_id'])->assertJsonPath('revision', 2)
            ->assertJsonPath('previous_version_id', $oldId)->assertJsonPath('return_note', $note)
            ->assertJsonPath('reviewers.0.user_id', $reviewer->id)->assertJsonPath('establishers.0.user_id', $oldEstablisher->id)->json();
        $id = $revision['version_id'];
        $this->postJson(route('sop.versions.revise', $oldId))->assertOk()->assertJsonPath('version_id', $id);
        $this->patchJson(route('sop.versions.update', $id), ['lock_version' => $revision['lock_version'], 'visibility' => 'shared'])
            ->assertUnprocessable()->assertJsonValidationErrors('shared_unit_ids');
        $this->patchJson(route('sop.versions.update', $id), ['lock_version' => $revision['lock_version'], 'reviewer_ids' => [$financeReviewer->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('reviewer_ids');
        $this->getJson(route('sop.versions.show', $id))->assertOk()->assertJsonPath('lock_version', $revision['lock_version']);

        $shared = $this->patchJson(route('sop.versions.update', $id), [
            'lock_version' => $revision['lock_version'], 'visibility' => 'shared', 'shared_unit_ids' => ['LOG', 'FIN'],
            'reviewer_ids' => [$reviewer->id, $financeReviewer->id], 'establisher_ids' => [$newEstablisher->id],
        ])->assertOk()->assertJsonPath('shared_unit_ids', ['FIN', 'LOG'])->assertJsonPath('reviewers.1.user_id', $financeReviewer->id)->json();
        $this->actingAs($finance)->getJson(route('sop.versions.show', $id))->assertOk()->assertJsonPath('can_edit', false);
        $this->patchJson(route('sop.versions.update', $id), ['lock_version' => $shared['lock_version'], 'title' => 'Perubahan asing'])->assertForbidden();
        $this->actingAs($logistics)->getJson(route('sop.versions.show', $id))->assertOk();
        $this->actingAs($outsider)->getJson(route('sop.versions.show', $id))->assertNotFound();
        $this->actingAs($drafter)->postJson(route('sop.versions.submit', $id), ['lock_version' => $shared['lock_version']])
            ->assertOk()->assertJsonPath('current_approver.user_id', $reviewer->id);
        Event::assertDispatched(SopActivityRecorded::class, fn (SopActivityRecorded $event) => $event->action === 'resubmitted'
            && $event->versionId === $id && $event->recipientUserIds === [$reviewer->id, $financeReviewer->id, $newEstablisher->id]);

        $review = route('sop.review.update', $id);
        $latest = fn () => (int) DB::table('sop_review_events')->where('version_id', $id)->max('id');
        $this->actingAs($financeReviewer)->postJson($review, ['action' => 'initial', 'event_id' => 0])->assertForbidden();
        $this->actingAs($reviewer)->postJson($review, [...$this->previewApproval($id), 'action' => 'initial', 'approval_method' => 'qr'])->assertOk();
        $qr = $this->getJson(route('sop.versions.show', $id))->assertOk()->json('reviewers.0.approval.verification_url');
        $this->actingAs($outsider)->getJson($qr)->assertNotFound();
        $this->actingAs($finance)->getJson($qr)->assertOk()->assertJsonPath('job_title', 'Kepala Pemeriksaan');
        $this->actingAs($financeReviewer)->postJson($review, [
            'action' => 'edit', 'event_id' => $latest(), 'visibility' => 'shared',
            'fields' => ['title' => 'SOP Persediaan Bersama', 'procedure' => 'Catat persediaan dan lokasi.'],
        ])->assertOk();
        $this->getJson($qr)->assertNotFound();
        $this->getJson(route('sop.versions.show', $id))->assertJsonPath('current_approver.user_id', $reviewer->id);
        $this->actingAs($reviewer)->postJson($review, [...$this->previewApproval($id), 'action' => 'initial', 'approval_method' => 'qr'])->assertOk();
        $reviewer->update(['name' => 'Nama Baru', 'job_title' => 'Jabatan Baru']);
        $this->actingAs($financeReviewer)->postJson($review, [...$this->previewApproval($id), 'action' => 'initial', 'approval_method' => 'signature'])->assertOk();
        $establish = route('sop.submissions.establish', $id);
        $this->actingAs($oldEstablisher)->postJson($establish, ['event_id' => $latest()])->assertForbidden();
        $this->actingAs($newEstablisher)->postJson($establish, [...$this->previewApproval($id), 'approval_method' => 'signature'])
            ->assertOk()->assertJsonPath('established', true);
        $this->actingAs($drafter)->getJson(route('sop.versions.show', $id))->assertOk()
            ->assertJsonPath('document_status', 'ACTIVE')->assertJsonPath('reviewers.0.approval.name', 'Pemeriksa Awal')
            ->assertJsonPath('reviewers.0.approval.job_title', 'Kepala Pemeriksaan')->assertJsonPath('establishers.0.approval.version_id', $id);
        $this->getJson(route('sop.versions.tracking', $id))->assertOk()->assertJsonFragment(['action' => 'draft_edited', 'actor_id' => $financeReviewer->id])
            ->assertJsonFragment(['action' => 'approvers_changed'])->assertJsonFragment(['action' => 'established']);
        $this->assertDatabaseHas('sop_versions', ['id' => $oldId, 'document_status' => 'ARCHIVED']);
        $this->assertDatabaseCount('sop_versions', 2);
    }

    public function test_drafter_public_visibility_change_is_logged_and_private_content_stays_scoped(): void
    {
        $drafter = $this->member('ICT', 'pengelolaan.draf-sop');
        $outsider = $this->member('HC', 'pengelolaan.draf-sop');

        $draft = $this->actingAs($drafter)->postJson(route('sop.versions.store'), ['title' => 'Draf kolaborasi'])->assertCreated()->json();
        $version = $draft['version_id'];

        $this->actingAs($outsider)->getJson(route('sop.versions.tracking', $version))->assertNotFound();
        $this->actingAs($drafter)->patchJson(route('sop.versions.update', $version), [
            'lock_version' => $draft['lock_version'], 'visibility' => 'public',
        ])->assertOk()->assertJsonPath('visibility', 'public');
        $this->actingAs($outsider)->getJson(route('sop.versions.show', $version))->assertOk()->assertJsonPath('can_edit', false);
        $tracking = $this->actingAs($drafter)->getJson(route('sop.versions.tracking', $version))->assertOk();
        $this->assertContains([
            'before' => 'private', 'after' => 'public',
        ], collect($tracking->json('data'))->where('action', 'visibility_changed')->pluck('changes')->all());
    }

    public function test_shared_access_on_a_first_draft_waits_for_reviewer_approval(): void
    {
        $drafter = $this->member('ICT', 'pengelolaan.draf-sop');
        $reviewer = $this->member('ICT', EnsurePageAccess::SOP_REVIEW);
        $establisher = $this->member('ICT', EnsurePageAccess::SOP_ESTABLISH);
        $invited = $this->member('HC', 'pengelolaan.draf-sop');

        $draft = $this->actingAs($drafter)->postJson(route('sop.versions.store'), [
            'document' => ['title' => 'Draf lintas unit', 'procedure' => ['ops' => [['insert' => 'Periksa pengajuan.']]]],
            'visibility' => 'shared', 'shared_unit_ids' => ['HC'], 'reviewer_ids' => [$reviewer->id], 'establisher_ids' => [$establisher->id],
        ])->assertCreated()->assertJsonPath('shared_access_approved_at', null)->json();
        $version = $draft['version_id'];

        $this->actingAs($invited)->getJson(route('sop.versions.show', $version))->assertNotFound();
        $this->actingAs($drafter)->postJson(route('sop.versions.submit', $version), ['lock_version' => $draft['lock_version']])->assertOk();
        $this->actingAs($invited)->getJson(route('sop.versions.show', $version))->assertNotFound();
        $this->actingAs($reviewer)->postJson(route('sop.review.update', $version), [...$this->previewApproval($version), 'action' => 'initial'])->assertOk();
        $this->actingAs($invited)->getJson(route('sop.versions.show', $version))->assertOk()->assertJsonPath('can_edit', false);
        $this->assertDatabaseHas('sop_activities', [
            'version_id' => $version, 'action' => 'shared_access_approved', 'actor_id' => $reviewer->id,
        ]);
    }

    public function test_approval_requires_confirmation_from_a_current_preview_for_both_stages(): void
    {
        $drafter = $this->member('ICT', 'pengelolaan.draf-sop');
        $reviewer = $this->member('ICT', EnsurePageAccess::SOP_REVIEW);
        $establisher = $this->member('ICT', EnsurePageAccess::SOP_ESTABLISH);
        $draft = $this->actingAs($drafter)->postJson(route('sop.versions.store'), [
            'document' => ['title' => 'Persetujuan dengan pratinjau', 'procedure' => ['ops' => [['insert' => 'Periksa SOP.']]]],
            'reviewer_ids' => [$reviewer->id], 'establisher_ids' => [$establisher->id],
        ])->assertCreated()->json();
        $version = $draft['version_id'];
        $this->postJson(route('sop.versions.submit', $version), ['lock_version' => $draft['lock_version']])->assertOk();
        $preview = route('sop.submissions.preview', $version);
        $this->actingAs($establisher)->getJson($preview)->assertOk()->assertJsonPath('approval', null);

        $review = route('sop.review.update', $version);
        $this->actingAs($reviewer)->postJson($review, ['action' => 'initial', 'event_id' => 0, 'confirmed' => true])->assertConflict();
        $beforeEdit = $this->previewApproval($version);
        $this->postJson($review, [
            'action' => 'initial', 'event_id' => 0, 'preview_token' => $beforeEdit['preview_token'],
        ])->assertConflict();
        $this->postJson($review, ['action' => 'edit', 'event_id' => 0, 'visibility' => 'Private',
            'fields' => ['title' => 'Isi SOP terbaru', 'procedure' => 'Periksa versi terbaru.'],
        ])->assertOk();
        $current = $this->previewApproval($version);
        $this->postJson($review, [
            ...$beforeEdit, 'action' => 'initial', 'event_id' => $current['event_id'],
        ])->assertConflict();
        $this->assertDatabaseHas('sop_review_steps', ['version_id' => $version, 'initialed_at' => null]);
        $this->postJson($review, [...$current, 'action' => 'initial'])->assertOk();

        $establish = route('sop.submissions.establish', $version);
        $this->actingAs($establisher)->postJson($establish, ['confirmed' => true])->assertConflict();
        $establishmentPreview = $this->previewApproval($version);
        $this->postJson($establish, [...$establishmentPreview, 'preview_token' => $current['preview_token']])->assertConflict();
        $this->postJson($establish, [
            'event_id' => $establishmentPreview['event_id'], 'preview_token' => $establishmentPreview['preview_token'],
        ])->assertConflict();
        $this->assertDatabaseHas('sop_establishment_steps', ['version_id' => $version, 'approved_at' => null]);
        $this->postJson($establish, $establishmentPreview)->assertOk()->assertJsonPath('established', true);
    }

    public function test_returned_sop_is_available_to_its_drafter_when_their_profile_has_no_unit(): void
    {
        Event::fake([SopActivityRecorded::class]);
        $drafter = $this->member(null, 'pengelolaan.draf-sop');
        $unrelated = $this->member(null, 'pengelolaan.draf-sop');
        $reviewer = $this->member('ICT', EnsurePageAccess::SOP_REVIEW);
        $establisher = $this->member('ICT', EnsurePageAccess::SOP_ESTABLISH);
        $version = $this->actingAs($drafter)->postJson(route('sop.submissions.store'), [
            'draft_key' => 'draft-with-selected-unit',
            'organization_id' => 'ICT',
            'document' => [
                'title' => 'SOP unit terpilih', 'unit' => 'ICT', 'definition' => 'Definisi', 'purpose' => 'Tujuan',
                'policy' => 'Kebijakan', 'related' => 'Unit terkait', 'procedure' => ['ops' => [['insert' => 'Periksa isi SOP.']]],
            ],
            'visibility' => 'Private', 'reviewers' => [$reviewer->id], 'establishers' => [$establisher->id],
        ])->assertOk()->json('version_id');
        $this->actingAs($reviewer)->get(route('sop.review.show', ['version' => $version, 'panel' => 'return']))
            ->assertOk()->assertSee('data-confirm-title="Yakin ingin mengembalikan SOP ke Drafter?"', false);
        $this->postJson(route('sop.review.update', $version), [
            'action' => 'return', 'event_id' => 0, 'note' => 'Lengkapi prosedur.',
        ])->assertOk();
        Event::assertDispatched(SopActivityRecorded::class, fn (SopActivityRecorded $event) => $event->action === 'returned'
            && $event->versionId === $version && in_array($drafter->id, $event->recipientUserIds, true));
        $this->actingAs($unrelated)->getJson(route('sop.versions.show', $version))->assertNotFound();
        $this->actingAs($drafter)->postJson(route('sop.versions.revise', $version))->assertOk()->assertJsonPath('previous_version_id', $version);
    }

    public function test_revision_form_saves_private_access_and_resubmits_after_reviewer_approves_the_invitation(): void
    {
        $drafter = $this->member('ICT', 'pengelolaan.draf-sop');
        $reviewer = $this->member('ICT', EnsurePageAccess::SOP_REVIEW);
        $invitedReviewer = $this->member('FIN', EnsurePageAccess::SOP_REVIEW);
        $establisher = $this->member('ICT', EnsurePageAccess::SOP_ESTABLISH);
        $logistics = $this->member('LOG', 'pengelolaan.dalam-pengajuan');
        $draft = $this->actingAs($drafter)->postJson(route('sop.versions.store'), [
            'document' => ['title' => 'SOP kolaborasi', 'procedure' => ['ops' => [['insert' => 'Tinjau prosedur.']]]],
            'reviewer_ids' => [$reviewer->id], 'establisher_ids' => [$establisher->id],
        ])->assertCreated()->json();
        $original = $draft['version_id'];
        $this->postJson(route('sop.versions.submit', $original), ['lock_version' => $draft['lock_version']])->assertOk();
        $this->actingAs($reviewer)->postJson(route('sop.review.update', $original), [
            'action' => 'reject', 'note' => 'Libatkan Keuangan.', 'event_id' => 0,
        ])->assertOk();

        $this->actingAs($drafter)->get(route('sop.review.show', $original))->assertOk()->assertSeeText('Buka draf revisi');
        $this->get(route('pengelolaan.draf-sop'))->assertOk()->assertSeeText('Libatkan Keuangan.')
            ->assertSee(route('sop.versions.revise', $original));
        $versionUrl = $this->post(route('sop.versions.revise', $original), [], ['Accept' => 'text/html'])->assertRedirect()->headers->get('Location');
        $version = DB::table('sop_versions')->where('previous_version_id', $original)->value('id');
        $this->assertSame(route('sop.review.show', $version), $versionUrl);
        $this->get($versionUrl)->assertOk()->assertSeeText('Libatkan Keuangan.')->assertSeeText('Ajukan ulang');
        $editorUrl = route('sop.revisions.edit', $version);
        $this->post(route('sop.versions.revise', $original), ['open_editor' => '1'])->assertRedirect($editorUrl);
        $this->get(route('pengelolaan.draf-sop'))->assertOk()->assertSee($editorUrl);
        $this->get($editorUrl)->assertOk()->assertSeeText('Atur approver dan akses unit')->assertSee($versionUrl);
        $draft = $this->getJson(route('sop.versions.show', $version))->assertOk()->json();
        $saveUrl = route('sop.versions.update', $version);
        $html = ['Accept' => 'text/html'];
        $this->patch($saveUrl, [
            'lock_version' => $draft['lock_version'], 'private_unit_ids' => ['LOG'], 'invited_unit_ids' => ['FIN'],
        ], $html)->assertRedirect($versionUrl);
        $this->get($versionUrl)->assertOk()->assertSeeText('Menunggu persetujuan');
        $this->actingAs($logistics)->getJson(route('sop.versions.show', $version))->assertOk()->assertJsonPath('can_edit', false);
        $this->actingAs($invitedReviewer)->getJson(route('sop.versions.show', $version))->assertNotFound();
        $approvalUrl = route('sop.review.update', $version);
        $invitation = ['action' => 'approve_invitation', 'invited_unit_id' => 'FIN'];
        $this->actingAs($drafter)->postJson($approvalUrl, $invitation)->assertForbidden();
        $this->get(route('sop.submissions.workspace', $version))->assertOk()->assertDontSeeText('Setujui undangan');
        $this->actingAs($reviewer)->get(route('sop.submissions.workspace', $version))->assertOk()->assertSeeText('Setujui undangan');
        $this->post($approvalUrl, $invitation)->assertRedirect(route('pengelolaan.dalam-pengajuan'));
        $this->postJson($approvalUrl, $invitation)->assertOk()->assertJsonPath('unit_access.invitations.0.status', 'APPROVED');
        $this->assertSame(1, DB::table('sop_activities')->where('version_id', $version)->where('action', 'unit_invitation_approved')->count());
        $this->actingAs($invitedReviewer)->getJson(route('sop.versions.show', $version))->assertOk()->assertJsonPath('can_edit', false);

        $draft = $this->actingAs($drafter)->getJson(route('sop.versions.show', $version))->assertOk()->json();
        $this->from($versionUrl)->patch($saveUrl, [
            'title' => 'Judul tetap tersimpan di form', 'lock_version' => $draft['lock_version'],
            'reviewer_ids' => [$reviewer->id, $reviewer->id],
        ], $html)->assertRedirect($versionUrl)->assertSessionHasErrors('reviewer_ids.0');
        $this->get($versionUrl)->assertOk()->assertSee('value="Judul tetap tersimpan di form"', false);
        $this->patch($saveUrl, [
            'title' => 'SOP kolaborasi revisi', 'lock_version' => $draft['lock_version'],
            'reviewer_ids' => [$reviewer->id, $invitedReviewer->id], 'establisher_ids' => [$establisher->id], 'submit_after_save' => '1',
        ], $html)->assertRedirect(route('pengelolaan.dalam-pengajuan'));
        $this->getJson(route('sop.versions.show', $version))->assertOk()->assertJsonPath('workflow_status', 'IN_REVIEW')
            ->assertJsonPath('reviewers.0.approval', null)->assertJsonPath('reviewers.1.user_id', $invitedReviewer->id);
        $this->assertDatabaseHas('sop_versions', ['id' => $original, 'document_status' => 'ARCHIVED']);
    }

    private function member(?string $organization, string $page): User
    {
        $user = User::factory()->create(['is_active' => true, 'organization_id' => $organization]);
        $role = Role::findOrCreate((string) Str::uuid(), 'web');
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
        $user->assignRole($role);

        return $user;
    }
}
