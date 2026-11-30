<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SopCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authenticateSuperAdmin();
    }

    public function test_archive_and_current_library_show_the_corresponding_revisions(): void
    {
        $current = $this->get(route('pustaka.sop-berlaku'))->assertOk();
        $archiveUrl = route('pustaka.sop-berlaku', ['status' => 'tidak-berlaku']);
        $archive = $this->get($archiveUrl)->assertOk();
        $this->get(route('pustaka.arsip-sop'))->assertRedirect($archiveUrl);

        foreach (config('sop_demo.documents') as $uuid => $document) {
            $link = 'href="'.route('verifikasi.publik', $uuid).'"';
            if ($document['status'] === 'Berlaku') {
                $current->assertSee($link, false);
                $archive->assertDontSee($link, false);
            } else {
                $archive->assertSee($link, false)->assertSeeText($document['statusNote']);
                $current->assertDontSee($link, false);
            }
        }

        $current->assertSeeText('Versi sebelumnya')->assertSee('id="catalogLineage"', false);
        $this->get(route('pustaka.sop-berlaku', ['q' => 'SOP-ADM-001', 'status' => 'tidak-berlaku']))
            ->assertOk()->assertSeeText('Revisi 1')->assertDontSee('<strong>Peminjaman Ruang Rapat</strong>', false);
        $this->get(route('pustaka.sop-berlaku', ['q' => 'nomor-tidak-ada']))
            ->assertOk()->assertSeeText('Dokumen tidak ditemukan.');
    }

    public function test_verification_identifies_each_pdf_by_its_bytes_and_revision(): void
    {
        foreach (config('sop_demo.documents') as $uuid => $document) {
            $hash = hash_file('sha256', public_path('modul-sop-pdf/contoh/'.$uuid.'.pdf'));
            $this->get(route('verifikasi.publik', $uuid))->assertOk()
                ->assertSeeText($document['title'])->assertSeeText($document['status'])
                ->assertSee('data-hash="'.$hash.'"', false);
        }

        $this->get(route('verifikasi.publik', 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa'))->assertNotFound();
        $this->get(route('verifikasi.periksa-pdf', ['uuid' => 'unknown']))->assertOk()
            ->assertSeeText('UUID tidak ditemukan')->assertDontSee('id="verifyPdf"', false);
    }

    public function test_archive_only_role_opens_the_shared_library_with_the_archive_filter(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::findOrCreate('Pengelola arsip', 'web');
        $user->assignRole($role);
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_LIBRARY_ARCHIVE), 'web'));
        $this->actingAs($user, 'web');

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('class="dashboard-card" href="'.route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'tidak-berlaku']).'"', false)
            ->assertSee('data-sop-count="inactive"', false)
            ->assertDontSee('data-sop-count="active"', false);
        $this->get(route(EnsurePageAccess::SOP_LIBRARY))->assertOk()
            ->assertSee('data-library-filter="tidak-berlaku"', false);
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku']))->assertForbidden();
    }

    public function test_only_authorized_reviewers_can_see_decision_controls_in_dalam_pengajuan(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::findOrCreate('Supervisor', 'web');
        $user->assignRole($role);
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission('pengelolaan.dalam-pengajuan'), 'web'));
        $page = route('pengelolaan.dalam-pengajuan');

        $this->actingAs($user, 'web')->get($page)->assertOk()->assertDontSee('id="decisionDialog"', false);
        $role->syncPermissions([Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_REVIEW), 'web')]);
        $this->actingAs($user->fresh(), 'web')->get($page)->assertOk()
            ->assertSee('id="decisionDialog"', false)->assertSeeText('Tolak');
        $this->get('/pemeriksaan/antrean-supervisor')->assertNotFound();
    }
}
