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
        $this->actingAs($second)->post($update, ['action' => 'return', 'target' => 'previous', 'event_id' => $event()])
            ->assertSessionHasErrors('note');
        $this->post($update, ['action' => 'return', 'target' => 'previous', 'note' => 'Perbaiki prosedur.', 'event_id' => $event()])
            ->assertRedirect();
        $this->actingAs($drafter)->get($show)->assertForbidden();
        $this->actingAs($first)->get($show)->assertOk()->assertSeeText('Perbaiki prosedur.');
        $returnedAt = $event();
        $this->post($update, ['action' => 'edit', 'visibility' => 'Public', 'content' => '{"ops":[{"insert":"Revisi"}]}', 'event_id' => $returnedAt])->assertRedirect($show);
        $this->post($update, ['action' => 'resubmit', 'event_id' => $returnedAt])->assertConflict();
        $this->post($update, ['action' => 'resubmit', 'event_id' => $event()])->assertRedirect();

        $this->actingAs($second)->post($update, ['action' => 'return', 'target' => 'drafter', 'note' => 'Tinjau lagi.', 'event_id' => $event()])
            ->assertRedirect();
        $this->actingAs($drafter)->get($show)->assertOk()->assertSeeText('Tinjau lagi.');
        $this->post($update, ['action' => 'resubmit', 'event_id' => $event()])->assertRedirect();
        $this->actingAs($second)->post($update, ['action' => 'initial', 'event_id' => $event()])->assertRedirect();

        $this->assertDatabaseHas('sop_versions', ['id' => $version, 'workflow_status' => 'WAITING_ESTABLISHMENT', 'visibility' => 'Public']);
        $this->assertDatabaseCount('sop_review_events', 7);
        $this->assertSame(2, DB::table('sop_review_steps')->where('version_id', $version)->whereNotNull('initialed_at')->count());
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
