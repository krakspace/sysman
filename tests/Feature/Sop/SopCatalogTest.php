<?php

namespace Tests\Feature\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\LegacySopTestCase;

class SopCatalogTest extends LegacySopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->authenticateSuperAdmin();
    }

    public function test_archive_and_current_library_show_the_corresponding_revisions(): void
    {
        $sop = (string) Str::uuid();
        $current = (string) Str::uuid();
        $archived = (string) Str::uuid();
        DB::table('sops')->insert(['id' => $sop, 'number' => 'UNIT-001', 'organization_id' => 'Administrasi', 'created_by' => auth()->id()]);
        $common = [
            'sop_id' => $sop, 'title' => 'Dokumen terdaftar', 'visibility' => 'Public',
            'workflow_status' => 'ESTABLISHED', 'published_at' => now(),
        ];
        DB::table('sop_versions')->insert([
            $common + [
                'id' => $current, 'revision' => 2, 'document_status' => 'ACTIVE',
                'content' => json_encode([
                    'unit' => 'Unit penyusun contoh', 'definition' => 'Pengertian contoh', 'purpose' => 'Tujuan contoh',
                    'policy' => 'Kebijakan contoh', 'related' => 'Unit terkait contoh',
                    'procedure' => ['ops' => [['insert' => "Langkah pertama\n"], ['insert' => 'Langkah <kedua>']]],
                ], JSON_THROW_ON_ERROR),
            ],
            $common + [
                'id' => $archived, 'revision' => 1, 'document_status' => 'ARCHIVED',
                'content' => json_encode(['ops' => [['insert' => 'Prosedur versi lama']]], JSON_THROW_ON_ERROR),
            ],
        ]);

        $currentLink = route('pustaka.detail', $current);
        $archivedLink = route('pustaka.detail', $archived);
        $archiveUrl = route('pustaka.sop-berlaku', ['status' => 'tidak-berlaku']);
        $this->get(route('pustaka.sop-berlaku'))->assertOk()->assertSee($currentLink)->assertDontSee($archivedLink);
        $this->get($archiveUrl)->assertOk()->assertSee($archivedLink)->assertDontSee($currentLink)
            ->assertSee(route('sop.versions.archives'));
        $this->get(route('pustaka.arsip-sop'))->assertRedirect($archiveUrl);
        $folder = route('sop.versions.archives', ['organization' => 'Administrasi', 'folder' => '1']);
        $this->get(route('sop.versions.archives'), ['Accept' => 'text/html'])->assertOk()->assertSee($folder);
        $this->get($folder, ['Accept' => 'text/html'])->assertOk()->assertSeeText('Revisi 1')->assertSee($archivedLink)->assertDontSee($currentLink);
        $this->get($currentLink)->assertOk()->assertSee($archivedLink)
            ->assertSeeTextInOrder([
                'Isi SOP', 'Unit penyusun contoh', 'Pengertian contoh', 'Tujuan contoh', 'Kebijakan contoh',
                'Prosedur', 'Langkah pertama', 'Unit terkait contoh', 'Riwayat versi',
            ])
            ->assertSee("Langkah pertama\nLangkah &lt;kedua&gt;", false)->assertDontSee('<pre>', false);
        $this->get($archivedLink)->assertOk()->assertSeeTextInOrder(['Isi SOP', 'Prosedur', 'Prosedur versi lama']);
        $this->getJson($archivedLink)->assertOk()
            ->assertJsonPath('revision', 1)
            ->assertJsonPath('procedure.ops.0.insert', 'Prosedur versi lama')
            ->assertJsonPath('approvals', []);
        $this->get(route('verifikasi.cek-status-sop', ['q' => 'UNIT-001']))->assertOk()
            ->assertSee(route('verifikasi.cek-status-sop', ['version' => $current, 'q' => 'UNIT-001']))
            ->assertSee(route('verifikasi.cek-status-sop', ['version' => $archived, 'q' => 'UNIT-001']));
        $this->get(route('verifikasi.periksa-pdf', ['version' => $archived]))->assertOk()
            ->assertSee('data-reference-url="'.$archivedLink.'"', false);
        foreach (['UNIT-001', 'administrasi', 'terdaftar', 'ARCHIVED'] as $search) {
            $this->get(route('pustaka.sop-berlaku', ['q' => $search, 'status' => 'tidak-berlaku']))
                ->assertOk()->assertSee($archivedLink);
        }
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
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['tab' => 'master-list']))->assertForbidden();
    }

    public function test_review_queue_button_is_hidden_from_submissions(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::findOrCreate('Supervisor', 'web');
        $user->assignRole($role);
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission('pengelolaan.dalam-pengajuan'), 'web'));
        $page = route('pengelolaan.dalam-pengajuan');

        $this->actingAs($user, 'web')->get($page)->assertOk()->assertDontSeeText('Buka review berjenjang');
        $role->syncPermissions([Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_REVIEW), 'web')]);
        $this->actingAs($user->fresh(), 'web')->get($page)->assertOk()
            ->assertDontSeeText('Buka review berjenjang');
        $this->get('/pemeriksaan/antrean-supervisor')->assertNotFound();
    }
}
