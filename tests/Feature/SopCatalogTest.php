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
        $documents = $this->registerDocuments();
        $current = $this->get(route('pustaka.sop-berlaku'))->assertOk();
        $archiveUrl = route('pustaka.sop-berlaku', ['status' => 'tidak-berlaku']);
        $archive = $this->get($archiveUrl)->assertOk();
        $this->get(route('pustaka.arsip-sop'))->assertRedirect($archiveUrl);

        foreach ($documents as $uuid => $document) {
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
        $this->get(route('pustaka.sop-berlaku', ['q' => 'UNIT-001', 'status' => 'tidak-berlaku']))
            ->assertOk()->assertSeeText('Revisi 1');
        $this->get(route('pustaka.sop-berlaku', ['q' => 'nomor-tidak-ada']))
            ->assertOk()->assertSeeText('Dokumen tidak ditemukan.');
    }

    public function test_verification_displays_the_registered_revision_and_pdf_hash(): void
    {
        foreach ($this->registerDocuments() as $uuid => $document) {
            $this->get(route('verifikasi.publik', $uuid))->assertOk()
                ->assertSeeText($document['title'])->assertSeeText($document['status'])
                ->assertSee('data-hash="'.$document['sha256'].'"', false);
        }

        $this->get(route('verifikasi.publik', 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa'))->assertNotFound();
        $this->get(route('verifikasi.periksa-pdf', ['uuid' => 'unknown']))->assertOk()
            ->assertSeeText('UUID tidak ditemukan')->assertDontSee('id="verifyPdf"', false);
    }

    private function registerDocuments(): array
    {
        $parent = '893ef4c1-363d-46ce-b7b0-4b1845c1131d';
        $common = [
            'title' => 'Dokumen terdaftar',
            'number' => 'UNIT-001',
            'unit' => 'Administrasi',
            'effective' => '2026-01-01',
            'decisions' => [],
        ];
        $documents = [
            $parent => $common + [
                'revision' => '1',
                'status' => 'Tergantikan',
                'statusNote' => 'Digantikan oleh Revisi 2.',
                'sha256' => hash('sha256', 'revisi-1'),
            ],
            '31560a8d-2ea5-40ca-8e13-d57b4ce7aa31' => $common + [
                'revision' => '2',
                'status' => 'Berlaku',
                'parentId' => $parent,
                'sha256' => hash('sha256', 'revisi-2'),
            ],
        ];
        config(['sop.documents' => $documents]);

        return $documents;
    }

    public function test_archive_only_role_opens_the_shared_library_with_the_archive_filter(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::findOrCreate('Pengelola arsip', 'web');
        $user->assignRole($role);
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_LIBRARY_ARCHIVE), 'web'));
        $this->actingAs($user, 'web');

        $this->get(route('dashboard'))->assertOk()
            ->assertSeeHtmlInOrder([
                'id="sop-module-root"',
                'href="'.route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'tidak-berlaku']).'"',
                'data-sop-count="inactive"',
            ])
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
