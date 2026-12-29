<?php

namespace Tests\Feature\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SimsopProcessDetailAndRevisionTest extends TestCase
{
    public function test_only_assigned_establisher_can_start_revision_with_required_note_and_button_hides_when_in_progress(): void
    {
        [$drafter, $reviewer, $establisher, $otherEstablisher, $viewer, $sopId] = $this->seedPublishedSop('Public');

        // Assigned Establisher sees red revision button on Daftar SOP.
        $this->actingAs($establisher)
            ->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku']))
            ->assertOk()
            ->assertSee('data-establisher-revise', false)
            ->assertSee('name="require_note" value="1"', false);

        // Unassigned Establisher does NOT see the button and gets 403 on POST.
        $this->actingAs($otherEstablisher)
            ->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku']))
            ->assertOk()
            ->assertDontSee('data-establisher-revise', false);
        $this->actingAs($otherEstablisher)
            ->post(route('simsop.revisions.start', $sopId), ['note' => 'Mencoba revisi unit lain'])
            ->assertForbidden();

        // Assigned Establisher sees revision form WITH required note textarea on detail page.
        $this->actingAs($establisher)
            ->get(route('pustaka.detail', $sopId))
            ->assertOk()
            ->assertSee('id="detailRevisionNote"', false)
            ->assertSee('name="require_note" value="1"', false);

        // Assigned Establisher CANNOT start revision without a note (Indonesian validation message, not raw key).
        $this->actingAs($establisher)
            ->post(route('simsop.revisions.start', $sopId), ['note' => '   '])
            ->assertSessionHasErrors('note');
        $this->assertStringNotContainsString('validation.required', session('errors')->first('note'));
        $this->actingAs($establisher)
            ->post(route('simsop.revisions.start', $sopId))
            ->assertSessionHasErrors('note');

        // Assigned Establisher CAN start v2 with a note; redirects to Daftar SOP with flash (not empty Dalam Pengajuan / 404).
        $this->actingAs($establisher)
            ->post(route('simsop.revisions.start', $sopId), ['note' => 'Perbarui langkah verifikasi.'])
            ->assertRedirect(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku']))
            ->assertSessionHas('status', 'Draf revisi berhasil dibuat dan dikirim ke Drafter.');

        $v2 = DB::table('sops')->where('reference_id', $sopId)->sole();
        $this->assertEquals(2, $v2->revision_number);
        $this->assertDatabaseHas('sop_activities', [
            'sop_id' => $v2->id,
            'action' => 'revision_started',
            'note' => 'Perbarui langkah verifikasi.',
        ]);
        $this->assertDatabaseHas('sop_activities', [
            'sop_id' => $sopId,
            'action' => 'revision_requested',
            'note' => 'Perbarui langkah verifikasi.',
        ]);

        // Once v2 is in progress, the red button is hidden on BOTH Daftar SOP and detail page.
        $this->actingAs($establisher)
            ->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku']))
            ->assertOk()
            ->assertDontSee('data-establisher-revise', false);
        $this->actingAs($establisher)
            ->get(route('pustaka.detail', $sopId))
            ->assertOk()
            ->assertDontSee('id="detailRevisionNote"', false);

        // Establisher can also access /pustaka/seluruh-sop-terbit.
        $this->actingAs($establisher)
            ->get(route(EnsurePageAccess::SOP_LIBRARY_ALL))
            ->assertRedirect(route(EnsurePageAccess::SOP_LIBRARY, []));
    }

    public function test_general_library_viewer_cannot_see_unpublished_drafts_or_internal_notes_in_process_detail(): void
    {
        [$drafter, $reviewer, $establisher, $otherEstablisher, $viewer, $sopId] = $this->seedPublishedSop('Public');

        // Start v2 with an internal revision note so there is an in-progress draft and internal note.
        $this->actingAs($establisher)
            ->post(route('simsop.revisions.start', $sopId), ['note' => 'Catatan rahasia internal'])
            ->assertRedirect();

        // General viewer can open process detail (200), sees Final published version AND establishment milestone in branch graph,
        // but does NOT see unpublished Draft 1, internal notes, v2 in-progress draft, or embedded JSON snapshots.
        $processUrl = route('pustaka.detail.process', $sopId);
        $this->actingAs($viewer)
            ->get($processUrl)
            ->assertOk()
            ->assertSeeText('Final · Sesudah Approval')
            ->assertSeeText('Menyetujui penetapan')
            ->assertDontSeeText('Belum ada riwayat proses untuk SOP ini.')
            ->assertDontSeeText('Draft 1 ·')
            ->assertDontSeeText('Catatan rahasia internal')
            ->assertDontSeeText('Revisi diminta')
            ->assertDontSeeText('cabang dari v1')
            ->assertDontSee('data-draft-snapshots', false);

        // Snapshot index 0 for general viewer is ONLY the Final published snapshot (not Draft 1).
        $this->actingAs($viewer)
            ->getJson(route('pustaka.detail.process', ['version' => $sopId, 'snapshot' => 0]))
            ->assertOk()
            ->assertJsonPath('title', 'SOP Proses Detail')
            ->assertJsonCount(2, 'approvals');

        // Probing snapshot index 1 returns 404.
        $this->actingAs($viewer)
            ->getJson(route('pustaka.detail.process', ['version' => $sopId, 'snapshot' => 1]))
            ->assertNotFound();
    }

    public function test_authorized_users_see_drafts_branch_graph_and_incomplete_snapshot_handling(): void
    {
        [$drafter, $reviewer, $establisher, $otherEstablisher, $viewer, $sopId] = $this->seedPublishedSop('Public');

        $this->actingAs($establisher)
            ->post(route('simsop.revisions.start', $sopId), ['note' => 'Sesuaikan kebijakan unit.'])
            ->assertRedirect();

        // Drafter (and Super Admin) can inspect full draft list, fetch Draft 1 snapshot, and see v2 branch in graph.
        $processUrl = route('pustaka.detail.process', $sopId);
        $this->actingAs($drafter)
            ->get($processUrl)
            ->assertOk()
            ->assertSeeText('Draft 1 · '.$drafter->name)
            ->assertSeeText('Final · Sesudah Approval')
            ->assertSeeText('v2')
            ->assertSeeText('cabang dari v1')
            ->assertSeeText('Sesuaikan kebijakan unit.')
            ->assertDontSee('data-draft-snapshots', false);

        $this->actingAs($drafter)
            ->getJson(route('pustaka.detail.process', ['version' => $sopId, 'snapshot' => 0]))
            ->assertOk()
            ->assertJsonPath('title', 'SOP Proses Detail')
            ->assertJsonCount(0, 'approvals');

        // Simulate an older SOP whose initial submitted activity lacks title/policy/procedure.
        $submittedId = DB::table('sop_activities')->where('sop_id', $sopId)->where('action', 'submitted')->value('id');
        DB::table('sop_activities')->where('id', $submittedId)->update([
            'changes' => json_encode([
                'drafter_id' => $drafter->id,
                'reviewer_ids' => [$reviewer->id],
                'establisher_ids' => [$establisher->id],
                'definition' => 'Definisi lama.',
                'purpose' => 'Tujuan lama.',
                'related' => 'Laboratorium',
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->actingAs($drafter)
            ->get($processUrl)
            ->assertOk()
            ->assertSeeText('Isi draf tidak tercatat');

        $this->actingAs($drafter)
            ->getJson(route('pustaka.detail.process', ['version' => $sopId, 'snapshot' => 0]))
            ->assertNotFound();
    }

    public function test_explicit_establish_action_records_archived_activity_and_auto_reads_notifications_and_keeps_workspace_on_edit(): void
    {
        [$drafter, $reviewer, $establisher, $otherEstablisher, $viewer, $sopId] = $this->seedPublishedSop('Public');

        // Start v2 as assigned Establisher.
        $this->actingAs($establisher)
            ->post(route('simsop.revisions.start', $sopId), ['note' => 'Perbarui SLA ke 15 menit.'])
            ->assertRedirect(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku']));

        $v2Id = (int) DB::table('sops')->where('reference_id', $sopId)->value('id');
        $event = (int) DB::table('sop_activities')->where('sop_id', $v2Id)->max('id');

        // Drafter saves edit -> redirect preserves workspace={v2Id} and auto-marks unread notifications read.
        $this->actingAs($drafter)
            ->postJson(route('simsop.decide', $v2Id), [
                'action' => 'edit',
                'event_id' => $event,
                'visibility' => 'Public',
                'related_units' => ['Laboratorium'],
                'fields' => ['title' => 'SOP Proses Detail', 'procedure' => 'Langkah 15 menit.'],
            ])
            ->assertOk()
            ->assertJsonPath('redirect', route('pengelolaan.dalam-pengajuan', ['workspace' => $v2Id]));

        $this->assertSame(0, DB::table('sop_notifications')->where('recipient_id', $drafter->id)->where('sop_id', $v2Id)->whereNull('read_at')->count());

        // Resubmit v2.
        $event = (int) DB::table('sop_activities')->where('sop_id', $v2Id)->max('id');
        $this->actingAs($drafter)
            ->postJson(route('simsop.decide', $v2Id), [
                'action' => 'resubmit',
                'event_id' => $event,
                'visibility' => 'Public',
                'related_units' => ['Laboratorium'],
                'fields' => ['title' => 'SOP Proses Detail', 'procedure' => 'Langkah 15 menit.'],
            ])
            ->assertOk();

        // Reviewer approves v2 -> unread notification for v2 is auto-marked read.
        $this->actingAs($reviewer)->post(route('simsop.decide', $v2Id), [...$this->previewApproval((string) $v2Id), 'action' => 'initial'])->assertRedirect();
        $this->assertSame(0, DB::table('sop_notifications')->where('recipient_id', $reviewer->id)->where('sop_id', $v2Id)->whereNull('read_at')->count());

        // Establisher approves v2 with EXPLICIT action='establish' -> v1 archived AND 'archived' activity recorded.
        $this->actingAs($establisher)
            ->postJson(route('simsop.decide', $v2Id), [...$this->previewApproval((string) $v2Id), 'action' => 'establish'])
            ->assertOk();

        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $sopId, 'document_status' => 'ARCHIVED']);
        $this->assertDatabaseHas('sop_activities', ['sop_id' => $sopId, 'action' => 'archived']);
        $this->assertSame(0, DB::table('sop_notifications')->where('recipient_id', $establisher->id)->where('sop_id', $v2Id)->whereNull('read_at')->count());
    }

    /** @return array{User, User, User, User, User, int} */
    private function seedPublishedSop(string $visibility): array
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--database' => 'sqlite'])->assertSuccessful();
        $this->fakeMasterDataOrganizations();

        $this->travelTo(Carbon::parse('2026-12-10 02:00:00 UTC'));

        $drafter = User::factory()->create(['is_active' => true, 'organization_id' => 'ICT', 'name' => 'Demo Drafter']);
        $reviewer = User::factory()->create(['is_active' => true, 'organization_id' => 'ICT', 'name' => 'Demo Reviewer']);
        $establisher = User::factory()->create(['is_active' => true, 'organization_id' => 'ICT', 'name' => 'Demo Establisher']);
        $otherEstablisher = User::factory()->create(['is_active' => true, 'organization_id' => 'HRD', 'name' => 'Establisher Lain']);
        $viewer = User::factory()->create(['is_active' => true, 'organization_id' => 'HRD', 'name' => 'Pembaca Umum']);

        foreach ([
            'Drafter' => [[$drafter], ['pengelolaan.draf-sop', EnsurePageAccess::SOP_LIBRARY, EnsurePageAccess::SOP_LIBRARY_ARCHIVE]],
            'Reviewer' => [[$reviewer], [EnsurePageAccess::SOP_REVIEW, EnsurePageAccess::SOP_LIBRARY]],
            'Establisher' => [[$establisher, $otherEstablisher], [EnsurePageAccess::SOP_ESTABLISH, EnsurePageAccess::SOP_LIBRARY]],
            'Viewer' => [[$viewer], [EnsurePageAccess::SOP_LIBRARY]],
        ] as $name => [$people, $pages]) {
            $role = Role::findOrCreate($name, 'web');
            foreach ($pages as $page) {
                $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
            }
            foreach ($people as $person) {
                $person->assignRole($role);
            }
        }

        $document = [
            'title' => 'SOP Proses Detail',
            'unit' => 'ICT',
            'definition' => 'Definisi awal.',
            'purpose' => 'Tujuan awal.',
            'policy' => 'Kebijakan awal.',
            'related' => 'Laboratorium',
            'procedure' => ['ops' => [['insert' => "Langkah awal.\n"]]],
        ];

        $sopId = $this->actingAs($drafter)->postJson(route('sop.submissions.store'), [
            'draft_key' => 'process-detail-test',
            'organization_id' => 'ICT',
            'visibility' => $visibility,
            'document' => $document,
            'reviewers' => [$reviewer->id],
            'establishers' => [$establisher->id],
        ])->assertOk()->json('sop_id');

        $this->actingAs($reviewer)->post(route('simsop.decide', $sopId), [...$this->previewApproval((string) $sopId), 'action' => 'initial'])->assertRedirect();
        $this->actingAs($establisher)->post(route('simsop.decide', $sopId), $this->previewApproval((string) $sopId))->assertRedirect();

        $this->travelBack();

        return [$drafter, $reviewer, $establisher, $otherEstablisher, $viewer, (int) $sopId];
    }
}
