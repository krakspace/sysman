<?php

namespace Tests\Feature\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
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

    public function test_legacy_list_urls_open_the_current_simsop_pages(): void
    {
        $this->migrateNewSchema();
        $this->authenticateSuperAdmin();

        $this->followingRedirects()->get(route('sop.versions.drafts'))
            ->assertOk()->assertViewIs('pengelolaan.draf-sop');
        $this->get(route('sop.review.index', ['q' => 'Kalibrasi']))
            ->assertOk()->assertViewIs('pengelolaan.review-db')->assertViewHas('search', 'Kalibrasi')
            ->assertSeeText('Pilih dokumen dari daftar');

        $filters = ['q' => 'Kalibrasi', 'organization' => 'ICT'];
        $this->get(route('sop.versions.archives', $filters))->assertRedirect(route(EnsurePageAccess::SOP_LIBRARY_ARCHIVE, $filters));
        $this->get(route(EnsurePageAccess::SOP_LIBRARY_ARCHIVE, $filters))
            ->assertRedirect(route(EnsurePageAccess::SOP_LIBRARY, [...$filters, 'status' => 'tidak-berlaku']));
        $this->followingRedirects()->get(route('sop.versions.archives', $filters))
            ->assertOk()->assertViewIs('pengelolaan.pustaka-db')->assertViewHas('filter', 'tidak-berlaku');
    }

    public function test_retired_sop_endpoints_return_gone_on_the_current_schema(): void
    {
        $this->migrateNewSchema();
        $this->getJson(route('sop.versions.drafts'))->assertUnauthorized();
        $this->authenticateSuperAdmin();

        foreach (['sop.versions.drafts', 'sop.versions.archives', 'sop.review.index'] as $name) {
            $this->getJson(route($name))->assertGone();
        }

        $version = (string) Str::uuid();
        foreach ([
            ['GET', 'sop.versions.show'],
            ['GET', 'sop.versions.tracking'],
            ['GET', 'sop.revisions.edit'],
            ['GET', 'sop.review.show'],
            ['PATCH', 'sop.versions.update'],
            ['POST', 'sop.versions.revise'],
            ['POST', 'sop.versions.submit'],
            ['POST', 'sop.review.assign'],
            ['POST', 'sop.review.update'],
            ['POST', 'sop.submissions.establish'],
            ['POST', 'pustaka.lifecycle'],
        ] as [$method, $name]) {
            $this->json($method, route($name, $version))->assertGone();
        }

        $this->postJson(route('sop.versions.store'))->assertGone();
        $this->get(route('sop.review.show', $version))->assertGone();
        $this->get(route('administrasi.rute-persetujuan'))->assertGone();
        $this->putJson(route('administrasi.rute-persetujuan.update'))->assertGone();
        $this->assertDatabaseCount('sops', 0);
    }

    public function test_draft_form_reads_the_organization_catalog_live_from_master_data_api(): void
    {
        $this->migrateNewSchema();
        $this->authenticateSuperAdmin();
        config()->set('services.master_data', [
            'base_url' => 'https://master.example.test/api/v1/master-data',
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'timeout' => 10,
            'ssl_verify' => true,
        ]);
        Http::fake([
            'master.example.test/api/v1/master-data/organizations*' => Http::response([
                'success' => true,
                'data' => [
                    ['id' => 1, 'code' => '1000', 'name' => 'Direktorat Utama'],
                    ['id' => 2, 'code' => 'ICT', 'name' => 'Teknologi Informasi'],
                ],
                'meta' => ['current_page' => 1, 'per_page' => 100, 'total' => 2, 'last_page' => 1],
            ]),
        ]);

        $this->get(route('pengelolaan.draf-sop'))->assertOk()->assertViewHas('organizations', [
            '1000' => 'Direktorat Utama',
            'ICT' => 'Teknologi Informasi',
        ]);
    }

    public function test_new_schema_supports_a_local_super_admin_without_connecting_to_sso(): void
    {
        $this->migrateNewSchema();
        $password = 'Test-Password-1234';
        $admin = $this->seedSuperAdminWithPassword($password);

        $this->post(route('account.login.store'), $this->loginPayloadWithCaptchaStub($admin->email, $password))
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertViewHas('metrics', fn (array $metrics): bool => $metrics['Total SOP'] === 0);
        foreach (array_merge(...array_values(config('sidebar'))) as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get(route('admin.users.index'))->assertOk()->assertSeeText($admin->name);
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
        $details = $this->get(route('dashboard', ['metric' => 'total']))->assertOk();
        $this->assertSame([101, 103], $details->viewData('dashboardDocuments')->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $due = $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'perlu-ditinjau']))->assertOk();
        $this->assertSame([101], $due->viewData('versions')->pluck('id')->map(fn ($id): int => (int) $id)->all());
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
        foreach ([EnsurePageAccess::SOP_LIBRARY, EnsurePageAccess::SOP_LIBRARY_ARCHIVE, 'pustaka.master-list', 'pengelolaan.dalam-pengajuan', 'pengelolaan.draf-sop', 'verifikasi.cek-status-sop', 'verifikasi.periksa-pdf'] as $page) {
            $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
        }
        $user->assignRole($role);

        $longTitle = 'Prosedur Laboratorium '.str_repeat('W', 100);
        $sops = [
            ['id' => 101, 'title' => $longTitle, 'code' => 'SOP-LAB', 'revision_number' => 1, 'organization_id' => 10, 'organization_code' => 'LAB', 'procedure' => 'Siapkan sampel.'],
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
        $this->freezeTime();
        DB::table('sop_activities')->insert(['sop_id' => 102, 'actor_id' => $user->id, 'actor_name' => $user->name, 'action' => 'submitted', 'created_at' => now()->subHours(3)]);

        $this->actingAs($user)->get(route('pengelolaan.dalam-pengajuan', ['q' => 'LAB']))->assertOk()
            ->assertSeeText('Revisi Laboratorium')->assertSeeText('Pemeriksa Laboratorium')->assertSeeText('Menunggu 3 jam');
        $this->getJson(route('sop.submissions.preview', 102))->assertOk()->assertJsonPath('revision', 2);
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'semua', 'organization' => 'LAB']))->assertOk()
            ->assertSeeText('Prosedur Laboratorium')->assertDontSeeText('SOP Privat Unit Lain');
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'tidak-berlaku']))->assertOk()
            ->assertSeeText('Arsip Laboratorium')->assertDontSeeText('Prosedur Laboratorium');
        $this->get(route('pustaka.detail', 101))->assertOk()->assertSeeText('Siapkan sampel.');
        $this->getJson(route('pustaka.detail', 101))->assertOk()->assertJsonPath('procedure.ops.0.insert', 'Siapkan sampel.');
        $this->getJson(route('pustaka.detail', 103))->assertNotFound();
        $download = $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku', 'organization' => '10', 'export' => 'xlsx']))
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = $download->baseResponse->getFile()->getPathname();
        try {
            $zip = file_get_contents($path);
            $footer = strrpos($zip, "PK\x05\x06");
            $directory = unpack('ventries/Vsize/Voffset', substr($zip, $footer + 10, 10));
            $offset = $directory['offset'];
            for ($entry = 0; $entry < $directory['entries']; $entry++) {
                $this->assertSame("PK\x01\x02", substr($zip, $offset, 4));
                $versions = unpack('vmadeBy/vrequired', substr($zip, $offset + 4, 4));
                $this->assertGreaterThanOrEqual(20, $versions['madeBy'] & 0xFF);
                $this->assertGreaterThanOrEqual(20, $versions['required']);
                $localOffset = unpack('Voffset', substr($zip, $offset + 42, 4))['offset'];
                $this->assertSame("PK\x03\x04", substr($zip, $localOffset, 4));
                $this->assertSame($versions['required'], unpack('vversion', substr($zip, $localOffset + 4, 2))['version']);
                $lengths = unpack('vname/vextra/vcomment', substr($zip, $offset + 28, 6));
                $offset += 46 + $lengths['name'] + $lengths['extra'] + $lengths['comment'];
            }
            $archive = new \PharData($path);
            $sheet = $archive['xl/worksheets/sheet1.xml']->getContent();
            $this->assertStringContainsString($longTitle, $sheet);
            $this->assertStringNotContainsString('SOP Privat Unit Lain', $sheet);
            $this->assertStringNotContainsString('Arsip Laboratorium', $sheet);
            $this->assertStringContainsString('inlineStr', $sheet);
        } finally {
            unset($archive);
            unlink($path);
        }
        $status = 'verifikasi.cek-status-sop';
        $verifyPdf = 'verifikasi.periksa-pdf';
        $reference = route('pustaka.detail', 101);
        foreach ([$status, $verifyPdf] as $verificationPage) {
            $results = $this->get(route($verificationPage, ['q' => 'SOP-LAB']))->assertOk()
                ->assertSeeText($longTitle)->assertDontSeeText('Revisi Laboratorium');
            $html = HTMLDocument::createFromString($results->getContent(), LIBXML_NOERROR);
            $link = $html->querySelector('table[aria-labelledby="verificationResults"] a.app-truncated-text[data-truncated-text]');
            $this->assertSame($longTitle, $link?->textContent);
            $this->assertSame(route($verificationPage, ['version' => 101, 'q' => 'SOP-LAB']), $link?->getAttribute('href'));
        }
        $this->get(route($status, ['version' => 104]))->assertOk()->assertSeeText('Arsip Laboratorium')
            ->assertSeeText('Diarsipkan')->assertSee(route($verifyPdf, ['version' => 104]));
        $this->get(route($verifyPdf, ['version' => 101]))->assertOk()->assertSeeText('Prosedur Laboratorium')
            ->assertSee('data-reference-url="'.$reference.'"', false);
        foreach ([102, 103] as $unavailable) {
            $this->get(route($verifyPdf, ['version' => $unavailable]))->assertOk()->assertSeeText('Dokumen tidak ditemukan.')
                ->assertDontSee('id="verifyPdf"', false);
        }
        $this->get(route($status, ['q' => 'SOP-PRIVAT']))->assertOk()->assertDontSeeText('SOP Privat Unit Lain');
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['tab' => 'master-list']))->assertOk()->assertSeeText('Tersedia')
            ->assertSeeText('Prosedur Laboratorium')->assertDontSeeText('Revisi Laboratorium')->assertDontSeeText('SOP Privat Unit Lain');

        foreach ([101 => 'established', 102 => 'initial', 103 => 'established'] as $sopId => $action) {
            $notifications[$sopId] = DB::table('sop_notifications')->insertGetId([
                'event_id' => 'notice:'.$sopId, 'recipient_id' => $user->id, 'sop_id' => $sopId,
                'title' => 'Pemberitahuan SOP', 'revision_number' => 1, 'action' => $action, 'created_at' => now(),
            ]);
        }

        $this->get(route('sop.notifications.document', $notifications[101]))->assertRedirect(route('pustaka.detail', 101));
        $this->get(route('sop.notifications.document', $notifications[102]))
            ->assertRedirect(route('pengelolaan.dalam-pengajuan', ['workspace' => 102]));
        $this->get(route('sop.notifications.document', $notifications[103]))->assertNotFound();
    }

    public function test_revision_comparison_only_includes_visible_previous_versions(): void
    {
        $this->migrateNewSchema();
        $user = User::factory()->create(['is_active' => true, 'organization_id' => '10']);
        $role = Role::findOrCreate('Penyusun', 'web');
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_LIBRARY), 'web'));
        $user->assignRole($role);
        DB::table('sops')->insert([
            ['id' => 101, 'code' => 'SOP-001', 'title' => 'SOP Lama', 'revision_number' => 1, 'organization_id' => 10, 'procedure' => 'Prosedur lama', 'reference_id' => null],
            ['id' => 102, 'code' => 'SOP-001', 'title' => 'SOP Baru', 'revision_number' => 2, 'organization_id' => 10, 'procedure' => 'Prosedur baru', 'reference_id' => 101],
        ]);
        DB::table('sop_workflow_states')->insert([
            ['sop_id' => 101, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ARCHIVED', 'published_at' => now()],
            ['sop_id' => 102, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now()],
        ]);
        $this->actingAs($user)->get(route('pustaka.detail', 102))->assertOk()->assertViewHas('comparison', null)->assertDontSeeText('Prosedur lama');
        $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_LIBRARY_ARCHIVE), 'web'));
        $user->unsetRelation('roles');
        $result = $this->get(route('pustaka.detail', 102))->assertOk()->assertSeeText('Prosedur lama')->assertSeeText('Perbandingan dengan revisi 1');
        $this->assertSame(['before' => 'Prosedur lama', 'after' => 'Prosedur baru'], $result->viewData('comparison')['changes']['Prosedur']);
    }

    public function test_super_admin_can_manage_master_list_references_without_changing_sop_versions(): void
    {
        $this->migrateNewSchema();
        $this->authenticateSuperAdmin();
        $admin = auth()->user();
        DB::table('sops')->insert([
            ['id' => 101, 'code' => 'SOP-QA-001', 'title' => 'Dokumen asli', 'organization_code' => 'QA', 'revision_number' => 1],
            ['id' => 102, 'code' => 'SOP-QA-001', 'title' => 'Dokumen revisi', 'organization_code' => 'QA', 'revision_number' => 2],
        ]);
        DB::table('sop_workflow_states')->insert([
            ['sop_id' => 101, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now()],
            ['sop_id' => 102, 'workflow_status' => 'IN_REVIEW', 'document_status' => null, 'published_at' => null],
        ]);
        $library = route(EnsurePageAccess::SOP_LIBRARY);
        $index = route(EnsurePageAccess::SOP_LIBRARY, ['tab' => 'master-list']);
        $legacy = route(EnsurePageAccess::SOP_MASTER_LIST);
        $store = route('sop.master.store');
        $data = ['title' => 'Acuan audit', 'organization_id' => 'QA', 'sop_id' => 102];

        $catalog = $this->get($library)->assertOk()->assertSee($index);
        $catalogPage = HTMLDocument::createFromString($catalog->getContent(), LIBXML_NOERROR);
        $this->assertSame($library, $catalogPage->querySelector('nav[aria-label="Pustaka SOP"] a[aria-current="page"]')?->getAttribute('href'));
        $this->assertNull($catalogPage->querySelector('#sidebar-nav a[href="'.$legacy.'"]'));
        $this->get(route(EnsurePageAccess::SOP_MASTER_LIST, ['acuan' => 2]))
            ->assertRedirect(route(EnsurePageAccess::SOP_LIBRARY, ['acuan' => 2, 'tab' => 'master-list']));

        $master = $this->get($index)->assertOk();
        $masterPage = HTMLDocument::createFromString($master->getContent(), LIBXML_NOERROR);
        $this->assertSame($library, $masterPage->querySelector('nav[aria-label="Pustaka SOP"] a')?->getAttribute('href'));
        $this->assertSame($index, $masterPage->querySelector('nav[aria-label="Pustaka SOP"] a[aria-current="page"]')?->getAttribute('href'));
        $this->assertNotNull($masterPage->querySelector('section[aria-labelledby="master-references-heading"] > header button[data-bs-target="#master-create-modal"]'));
        $this->from($index)->post($store, [...$data, 'organization_id' => 'ICT'])
            ->assertRedirect($index)->assertSessionHasErrors('sop_id', errorBag: 'master-create');
        $this->post($store, $data)->assertRedirect($index);
        $reference = DB::table('simsop_master_entries')->sole();
        $this->get($index)->assertOk()
            ->assertViewHas('entries', fn ($entries): bool => $entries->first()?->availability === 'Tersedia')
            ->assertSeeHtml('data-bs-target="#master-edit-'.$reference->id.'-modal"')
            ->assertSeeText('Acuan audit');

        $this->patch(route('sop.master.update', $reference->id), [...$data, 'title' => 'Acuan audit diperbarui'])
            ->assertRedirect($index);
        $this->assertDatabaseHas('simsop_master_entries', ['id' => $reference->id, 'title' => 'Acuan audit diperbarui']);

        $role = Role::findOrCreate('Pembaca Master List', 'web');
        $role->givePermissionTo(Permission::findOrCreate('akses.pustaka.master-list', 'web'));
        $viewer = User::factory()->create(['is_active' => true, 'organization_code' => 'QA']);
        $viewer->assignRole($role);
        $foreign = User::factory()->create(['is_active' => true, 'organization_code' => 'ICT']);
        $foreign->assignRole($role);
        $delete = route('sop.master.destroy', $reference->id);

        $this->actingAs($viewer)->get($index)->assertOk()->assertSeeText('Acuan audit diperbarui')
            ->assertDontSeeHtml('data-bs-target="#master-create-modal"');
        $this->get($library)->assertOk()->assertSeeText('Acuan audit diperbarui')
            ->assertDontSee('data-library-filter=', false);
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['tab' => 'dokumen']))->assertForbidden();
        $this->delete($delete)->assertForbidden();
        $this->actingAs($foreign)->get($index)->assertOk()->assertDontSeeText('Acuan audit diperbarui');

        $this->actingAs($admin)->delete($delete)->assertRedirect($index);
        $this->assertDatabaseCount('simsop_master_entries', 0);
        $this->assertDatabaseHas('sops', ['id' => 101, 'title' => 'Dokumen asli']);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => 101, 'document_status' => 'ACTIVE']);
        $this->assertSame(
            ['created', 'updated', 'deleted'],
            DB::table('admin_activities')->where('target_type', 'master_list')->where('target_id', (string) $reference->id)->orderBy('id')->pluck('action')->all()
        );
        $this->get(route('administrasi.aktivitas-admin', ['type' => 'master_list']))->assertOk()
            ->assertSeeText('Master List')
            ->assertSeeText('Acuan audit diperbarui');
    }

    public function test_simsop_requires_both_approver_roles_and_submits_browser_drafts_once(): void
    {
        $this->migrateNewSchema();
        $this->fakeMasterDataOrganizations();

        $this->authenticateSuperAdmin();
        $reviewer = User::factory()->create(['is_active' => true, 'organization_id' => 'HC']);
        $reviewRole = Role::findOrCreate('Reviewer', 'web');
        $reviewRole->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_REVIEW), 'web'));
        $reviewer->assignRole($reviewRole);
        $establisher = User::factory()->create(['is_active' => true]);
        $establishRole = Role::findOrCreate('Establisher', 'web');
        $establishRole->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_ESTABLISH), 'web'));
        $establisher->assignRole($establishRole);
        $draft = [
            'draft_key' => 'local-draft', 'visibility' => 'Private', 'organization_id' => 'ICT',
            'document' => [
                'title' => 'Serah Terima SOP', 'unit' => 'ICT', 'definition' => trim(str_repeat('Isi pengertian. ', 20)),
                'purpose' => 'Menjaga mutu.', 'policy' => 'Kebijakan.', 'related' => 'Unit Laboratorium',
                'procedure' => ['ops' => [['insert' => "Siapkan dokumen.\n", 'attributes' => ['bold' => true]]]],
            ],
            'reviewers' => [$reviewer->id], 'establishers' => [$establisher->id],
        ];
        $submit = route('sop.submissions.store');
        $this->postJson($submit, [...$draft, 'establishers' => [$reviewer->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('establishers');
        $this->postJson($submit, [...$draft, 'reviewers' => [], 'establishers' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['reviewers', 'establishers']);
        $this->assertDatabaseCount('sops', 0);

        $backup = ['version' => 0, 'data' => $draft['document'] + ['number' => '', 'revision' => '1', 'organization' => 'PT Krakatau Medika']];
        $url = route('account-drafts.save', $draft['draft_key']);
        $this->putJson($url, $backup)->assertOk()->assertJsonPath('version', 1);
        $this->postJson($submit, $draft)->assertConflict();
        $receipt = $this->postJson($submit, [...$draft, 'backup_version' => 1])->assertOk()->assertJsonPath('number', null)
            ->assertJsonPath('awaiting_reviewer', false)->json();
        $this->postJson($submit, $draft)->assertOk()->assertExactJson($receipt);
        $this->getJson(route('account-drafts.index'))->assertExactJson([]);
        $this->putJson($url, $backup)->assertConflict();
        $this->assertDatabaseCount('sops', 1);
        $this->assertDatabaseCount('sop_drafters', 0);
        $this->assertDatabaseCount('sop_reviewers', 1);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $receipt['sop_id'], 'workflow_status' => 'IN_REVIEW']);
        $this->assertDatabaseHas('sops', ['id' => $receipt['sop_id'], 'code' => null]);
        $this->assertDatabaseHas('sop_notifications', ['sop_id' => $receipt['sop_id'], 'recipient_id' => $reviewer->id]);

        $this->actingAs($reviewer)->get(route('pengelolaan.dalam-pengajuan'))->assertOk()->assertSeeText('Serah Terima SOP');
        $this->getJson(route('sop.submissions.preview', $receipt['sop_id']))->assertOk()
            ->assertJsonPath('definition', $draft['document']['definition'])->assertJsonPath('related', 'Unit Laboratorium');
    }

    public function test_account_draft_is_available_across_sessions_and_scoped_to_its_owner(): void
    {
        $this->migrateNewSchema();
        $this->authenticateSuperAdmin();
        $owner = auth()->user();
        $url = route('account-drafts.save', 'account-draft');
        $payload = ['version' => 0, 'data' => [
            'title' => '', 'number' => '', 'revision' => '1', 'unit' => '', 'organization' => 'RS',
            'definition' => '', 'purpose' => '', 'policy' => '', 'related' => '',
            'procedure' => ['ops' => [['insert' => "\n"]]], 'organizationId' => 'ICT',
            'unitSettings' => ['visibility' => 'Private', 'private_unit_ids' => ['ICT']],
        ]];
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $this->putJson($url, $payload)->assertOk()->assertJsonPath('version', 1);
        $this->get(route('dashboard'))->assertViewHas('metrics', fn (array $metrics): bool => $metrics['Draf SOP'] === 1);
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $this->getJson(route('account-drafts.index'))->assertJsonPath('0.data.unitSettings.private_unit_ids.0', 'ICT');
        $this->putJson($url, $payload)->assertOk()->assertJsonPath('version', 1);
        $payload['data']['title'] = 'Draf diperbarui';
        $this->putJson($url, $payload)->assertConflict();
        $payload['version'] = 1;
        $this->putJson($url, $payload)->assertOk()->assertJsonPath('version', 2);
        $this->authenticateSuperAdmin();
        $this->getJson(route('account-drafts.index'))->assertExactJson([]);
        $this->get(route('dashboard'))->assertViewHas('metrics', fn (array $metrics): bool => $metrics['Draf SOP'] === 0);
        $this->deleteJson($url, ['version' => 2])->assertConflict();
        $this->actingAs($owner)->deleteJson($url, ['version' => 1])->assertConflict();
        $this->deleteJson($url, ['version' => 2])->assertOk();
        $this->getJson(route('account-drafts.index'))->assertExactJson([]);
        $this->assertSame(
            ['created', 'deleted'],
            DB::table('admin_activities')->where('target_type', 'draft')->where('target_id', 'account-draft')->orderBy('id')->pluck('action')->all()
        );
        $this->authenticateSuperAdmin();
        $this->get(route('administrasi.aktivitas-admin', ['type' => 'draft']))->assertOk()
            ->assertSeeText('Draf SOP')
            ->assertSeeText('Draf diperbarui');
    }

    public function test_review_reminders_are_sent_once_to_active_document_owners_with_access(): void
    {
        $this->migrateNewSchema();
        $this->authenticateSuperAdmin();
        $owner = auth()->user();
        $this->travelTo(Carbon::parse('2026-12-21 17:30:00', 'UTC'));
        $today = today('Asia/Jakarta');
        DB::table('sops')->insert([
            ['id' => 101, 'title' => 'Perlu ditinjau', 'revision_number' => 1, 'created_by' => $owner->id],
            ['id' => 102, 'title' => 'Belum jatuh tempo', 'revision_number' => 1, 'created_by' => $owner->id],
            ['id' => 103, 'title' => 'Arsip', 'revision_number' => 1, 'created_by' => $owner->id],
        ]);
        DB::table('sop_workflow_states')->insert([
            ['sop_id' => 101, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now(), 'review_date' => $today->copy()->addDays(30)->toDateString()],
            ['sop_id' => 102, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => now(), 'review_date' => $today->copy()->addDays(31)->toDateString()],
            ['sop_id' => 103, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ARCHIVED', 'published_at' => now(), 'review_date' => $today->copy()->subDay()->toDateString()],
        ]);
        $this->artisan('sop:review-reminders')->assertSuccessful();
        $this->artisan('sop:review-reminders')->assertSuccessful();
        $this->assertDatabaseCount('sop_notifications', 1);
        $this->assertDatabaseHas('sop_notifications', ['recipient_id' => $owner->id, 'sop_id' => 101, 'action' => 'review_due']);
        $this->get(route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'perlu-ditinjau']))->assertOk()
            ->assertSeeText('Perlu ditinjau')->assertSee(route('pustaka.detail', 101))->assertDontSee(route('pustaka.detail', 102));
        $notification = DB::table('sop_notifications')->sole();
        $this->getJson(route('sop.notifications.index'))->assertOk()->assertJsonPath('items.0.action', 'SOP perlu ditinjau');
        $this->get(route('sop.notifications.document', $notification->id))->assertRedirect(route('pustaka.detail', 101));
        $this->travelBack();
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_submission_trims_document_edges_and_preserves_procedure_formatting(bool $encoded): void
    {
        $this->migrateNewSchema();
        $this->fakeMasterDataOrganizations();
        $this->authenticateSuperAdmin();
        [$reviewer, $establisher] = User::factory()->count(2)->create(['is_active' => true])->all();
        foreach (['Reviewer' => [$reviewer, EnsurePageAccess::SOP_REVIEW], 'Establisher' => [$establisher, EnsurePageAccess::SOP_ESTABLISH]] as $name => [$user, $page]) {
            $role = Role::findOrCreate($name, 'web');
            $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
            $user->assignRole($role);
        }

        $document = [
            'title' => " \u{00A0}Serah  Terima SOP \t",
            'unit' => ' ICT ',
            'definition' => "  Pengertian pertama.\n  Pengertian kedua.  ",
            'purpose' => ' Menjaga mutu. ',
            'policy' => ' Kebijakan. ',
            'related' => ' Unit Laboratorium ',
            'procedure' => ['ops' => [
                ['insert' => '  Periksa'],
                ['insert' => '  formulir', 'attributes' => ['bold' => true]],
                ['insert' => " \t\n", 'attributes' => ['list' => 'ordered']],
            ]],
        ];

        $sop = $this->postJson(route('sop.submissions.store'), [
            'draft_key' => 'whitespace-draft', 'organization_id' => 'ICT', 'visibility' => 'Private',
            'document' => $encoded ? json_encode($document, JSON_THROW_ON_ERROR) : $document,
            'reviewers' => [$reviewer->id], 'establishers' => [$establisher->id],
        ])->assertOk()->json('sop_id');

        $this->assertDatabaseHas('sops', [
            'id' => $sop, 'title' => 'Serah  Terima SOP', 'goal' => 'Menjaga mutu.', 'policy' => 'Kebijakan.',
        ]);
        $this->getJson(route('sop.submissions.preview', $sop))->assertOk()
            ->assertJsonPath('definition', "Pengertian pertama.\n  Pengertian kedua.")
            ->assertJsonPath('related', 'Unit Laboratorium')
            ->assertJsonPath('procedure.ops.0.insert', 'Periksa')
            ->assertJsonPath('procedure.ops.1.insert', '  formulir')
            ->assertJsonPath('procedure.ops.1.attributes.bold', true)
            ->assertJsonPath('procedure.ops.2.insert', "\n")
            ->assertJsonPath('procedure.ops.2.attributes.list', 'ordered');
    }

    public function test_admin_can_complete_missing_approvers_without_discarding_an_existing_review(): void
    {
        $this->migrateNewSchema();
        $this->authenticateSuperAdmin();
        $admin = auth()->user();
        $reviewer = User::factory()->create(['is_active' => true]);
        $establisher = User::factory()->create(['is_active' => true]);
        foreach (['Reviewer' => [$reviewer, EnsurePageAccess::SOP_REVIEW], 'Establisher' => [$establisher, EnsurePageAccess::SOP_ESTABLISH]] as $name => [$user, $page]) {
            $role = Role::findOrCreate($name, 'web');
            $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
            $user->assignRole($role);
        }

        foreach ([101 => 'IN_REVIEW', 102 => 'WAITING_ESTABLISHMENT'] as $id => $status) {
            DB::table('sops')->insert(['id' => $id, 'title' => 'SOP Tertunda', 'revision_number' => 1, 'created_by' => $admin->id]);
            DB::table('sop_workflow_states')->insert(['sop_id' => $id, 'workflow_status' => $status]);
            $event = DB::table('sop_activities')->insertGetId(['sop_id' => $id, 'action' => 'submitted',
                'actor_id' => $admin->id, 'actor_name' => $admin->name, 'created_at' => now(), 'changes' => json_encode([
                    'reviewer_ids' => $id === 101 ? [] : [$reviewer->id], 'establisher_ids' => $id === 101 ? [$establisher->id] : [],
                ])]);
            if ($id === 102) {
                $event = DB::table('sop_activities')->insertGetId(['sop_id' => $id, 'action' => 'review_approved',
                    'actor_id' => $reviewer->id, 'actor_name' => $reviewer->name, 'created_at' => now()]);
            }

            $field = $id === 101 ? 'reviewer_id' : 'establisher_id';
            $next = $id === 101 ? $reviewer : $establisher;
            $decision = route('simsop.decide', $id);
            $data = ['action' => 'assign_approvers', 'event_id' => $event, $field => $next->id];
            $this->actingAs($reviewer)->postJson($decision, $data)->assertForbidden();
            $this->actingAs($admin)->get(route('sop.submissions.workspace', $id))->assertOk()
                ->assertSeeInOrder(['id="workspace-panel-approval"', 'Simpan penugasan'], false);
            $this->postJson($decision, [...$data, $field => $admin->id])->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->postJson($decision, $data)->assertOk();
            $this->postJson($decision, $data)->assertConflict();
            $this->assertDatabaseHas('sop_notifications', ['sop_id' => $id, 'recipient_id' => $next->id, 'action' => 'approvers_changed']);
            $this->actingAs($next)->getJson(route('sop.submissions.preview', $id))->assertOk()
                ->assertJsonPath('approval.stage', $id === 101 ? 'reviewer' : 'establisher')->assertJsonCount($id === 101 ? 0 : 1, 'approvals');
        }
    }

    public function test_simsop_reviews_in_order_and_only_the_establisher_can_publish(): void
    {
        $this->migrateNewSchema();
        $this->fakeMasterDataOrganizations();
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
        $partinjau = route('sop.submissions.workspace', ['version' => $id, 'partinjau' => 1]);
        $partinjauEntry = route('sop.review.index', ['workspace' => $id]);
        $approvalPanel = route('sop.submissions.workspace', ['version' => $id, 'panel' => 'approval']);
        $progress = route('sop.submissions.workspace', ['version' => $id, 'panel' => 'progress']);
        $returnPanel = route('sop.submissions.workspace', ['version' => $returnedId, 'panel' => 'return']);
        $list = route('pengelolaan.dalam-pengajuan');
        $event = DB::table('sop_activities')->where('sop_id', $id)->max('id');

        $this->actingAs($director)->get($list)->assertOk()->assertDontSeeText('Tetapkan SOP');
        $this->postJson($decision, ['event_id' => $event])->assertForbidden();
        $this->actingAs($second)->get($list)->assertOk()->assertDontSeeText('Review SOP')->assertDontSee($returnPanel);
        $this->get($returnPanel)->assertForbidden();
        $this->getJson($partinjau)->assertOk()->assertJsonPath('edit_form', null)->assertJsonPath('approval', null);
        $this->actingAs($first)->get($list)->assertOk()->assertSeeText('Review SOP')
            ->assertDontSee('data-partinjau-details="'.$progress.'"', false)->assertSeeText('Dalam pemeriksaan')
            ->assertSee('data-partinjau-details="'.$returnPanel.'"', false)
            ->assertDontSee('id="reviewListBody"', false)->assertDontSee('data-submission-preview', false);
        $this->get($returnPanel)->assertOk()->assertSeeText('Catatan revisi (wajib)')
            ->assertSee('action="'.route('simsop.decide', $returnedId).'"', false)
            ->assertDontSeeText('Pratinjau PDF dan setujui');
        $this->withSession(['locale' => 'en'])->get($returnPanel)->assertOk()
            ->assertSeeText('Revision notes (required)')->assertSee('data-confirm-label="Yes, return SOP"', false)
            ->assertSee('data-confirm-detail="The revision notes will be sent to the Drafter."', false);
        $this->withSession(['locale' => 'id']);
        $this->get(route('pengelolaan.dalam-pengajuan', ['q' => 'ICT', 'cards' => 1]))->assertOk()
            ->assertSeeTextInOrder(['Alur Review', 'Diajukan', 'Dalam pemeriksaan', 'Reviewer '.$first->name])
            ->assertDontSeeText('Detail SOP')
            ->assertDontSeeText('Nomor dibuat saat penetapan')
            ->assertSee('data-partinjau-results', false)->assertDontSeeText('Preview PDF');
        $this->get($partinjauEntry)->assertOk()->assertSee('data-partinjau-initial-id="'.$id.'"', false)
            ->assertSeeInOrder(['data-partinjau-document="'.$id.'"', 'data-partinjau-document="'.$returnedId.'"'], false)
            ->assertSee('data-approval-inline', false)->assertSeeText('Kembali');
        $this->get(route('pengelolaan.dalam-pengajuan', ['workspace' => $id]))->assertOk()
            ->assertSee('data-partinjau-submissions', false)->assertSee('data-partinjau-initial-id="'.$id.'"', false)
            ->assertSee('data-approval-inline', false)->assertSee('<option value="signature">TTD/paraf</option>', false)
            ->assertSee('<option value="qr">QR</option>', false)->assertDontSee('id="approvalConfirmDialog"', false);
        $this->get($progress)->assertOk()->assertSeeTextInOrder(['Tracking', 'Progres Approval'])
            ->assertSeeText('Belum disetujui')->assertDontSeeText('Edit draf')
            ->assertDontSee('data-submission-preview', false)->assertDontSeeText('Kembalikan untuk revisi');
        $this->get($approvalPanel)->assertOk()->assertSee('id="workspace-panel-approval" class="tab-pane active"', false)
            ->assertSeeText('Pratinjau PDF dan setujui');
        $this->get(route('sop.review.index', ['q' => 'alur review', 'cards' => 1]))
            ->assertOk()->assertSeeText('Alur Review')->assertSeeText('Sedang ditinjau')->assertDontSeeText('Preview PDF');
        $this->get(route('sop.review.index', ['q' => 'Tidak ada judul ini', 'cards' => 1]))
            ->assertOk()->assertSeeText('Dokumen tidak ditemukan.')->assertDontSeeText('Alur Review');
        $partinjauDocument = $this->getJson($partinjau)->assertOk()
            ->assertJsonPath('pdf.title', 'Alur Review')->assertJsonPath('tracking.0.state', 'done')
            ->assertJsonPath('tracking.1.state', 'current')->assertJsonPath('tracking.1.detail', $first->name)
            ->assertJsonPath('tracking.2.state', 'pending')->assertJsonPath('approval.stage', 'reviewer')
            ->assertJsonPath('approval.url', $decision)->assertJsonStructure(['approval' => ['event_id', 'preview_token']])
            ->assertJsonMissingPath('return_form');
        $this->assertStringContainsString('name="action" value="edit"', $partinjauDocument->json('edit_form'));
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
        $this->getJson(route('sop.submissions.workspace', ['version' => $returnedId, 'partinjau' => 1]))->assertOk()
            ->assertJsonPath('tracking.1.label', 'Perlu revisi')->assertJsonPath('tracking.1.state', 'needs-revision')
            ->assertJsonPath('tracking.2.state', 'pending');

        $approval = [...$this->previewApproval((string) $id), 'action' => 'initial'];
        $this->post($decision, $approval + ['approval_method' => 'qr'])->assertRedirect($list);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'IN_REVIEW']);
        $this->get($progress)->assertOk()->assertSeeText('Sudah disetujui')->assertSeeText('Belum disetujui');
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
        $this->get(route('sop.review.index'))->assertForbidden();
        $this->getJson($partinjau)->assertForbidden();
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
        $this->getJson($partinjau)->assertOk()->assertJsonPath('pdf.title', 'Alur Review Diperbarui');
        $this->post($decision, [...$this->previewApproval((string) $id), 'action' => 'initial'])->assertRedirect($list);
        $this->actingAs($second)->post($decision, [...$this->previewApproval((string) $id), 'action' => 'initial'])->assertRedirect($list);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'WAITING_ESTABLISHMENT']);
        $this->assertDatabaseHas('sops', ['id' => $id, 'code' => null]);
        $this->assertDatabaseHas('sop_notifications', ['sop_id' => $id, 'recipient_id' => $director->id, 'action' => 'initial']);
        $this->actingAs($director)->get($list)->assertOk()->assertSeeText('Tetapkan SOP')->assertDontSeeText('Review SOP')
            ->assertSeeText('Menunggu penetapan');
        $this->getJson($partinjau)->assertOk()->assertJsonPath('tracking.1.state', 'done')
            ->assertJsonPath('tracking.2.state', 'current')->assertJsonPath('tracking.2.detail', $director->name)
            ->assertJsonPath('approval.stage', 'establisher')->assertJsonPath('approval.url', $decision)
            ->assertJsonPath('edit_form', null);
        $this->post($decision, $this->previewApproval((string) $id))->assertRedirect($list);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE']);
        $this->assertDatabaseHas('sops', ['id' => $id, 'code' => 'KM_ICT_001', 'establish_by' => $director->name]);
        $this->get(route('pengelolaan.dalam-pengajuan', ['q' => 'KM_ICT_001', 'cards' => 1]))->assertOk()
            ->assertSeeText('Dokumen tidak ditemukan.')->assertDontSeeText('Alur Review Diperbarui');
        $this->assertSame(
            ['submitted', 'review_approved', 'review_edited', 'review_approved', 'review_approved', 'established'],
            DB::table('admin_activities')->where('target_type', 'sop')->where('target_id', (string) $id)->orderBy('id')->pluck('action')->all()
        );
        $this->authenticateSuperAdmin();
        $this->get(route('administrasi.aktivitas-admin', ['type' => 'sop']))->assertOk()
            ->assertSeeText('Dokumen SOP')
            ->assertSeeText('Alur Review Diperbarui')
            ->assertSeeText('Ditetapkan');
        $this->get(route('sop.review.index', ['q' => 'KM_ICT_001', 'cards' => 1]))
            ->assertOk()->assertSeeText('Alur Review Diperbarui')->assertSeeText('Disetujui');
        $this->getJson($partinjau)->assertOk()->assertJsonPath('tracking.2.state', 'done')
            ->assertJsonPath('tracking.3.state', 'done')->assertJsonPath('edit_form', null)->assertJsonPath('approval', null);
        $this->getJson(route('pustaka.detail', $id))->assertOk()->assertJsonCount(3, 'approvals')
            ->assertJsonPath('approvals.0.name', $first->name)->assertJsonPath('approvals.2.name', $director->name)
            ->assertJsonMissingPath('approvals.2.verification_url');
    }

    public function test_establisher_returns_admin_submission_to_the_assigned_drafter_who_can_resubmit(): void
    {
        $this->migrateNewSchema();
        $this->fakeMasterDataOrganizations();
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
        $this->actingAs($establisher)->get(route('pengelolaan.dalam-pengajuan'))->assertOk()
            ->assertSee('data-partinjau-details="'.route('sop.submissions.workspace', ['version' => $id, 'panel' => 'return']).'"', false);
        $this->get(route('sop.submissions.workspace', ['version' => $id, 'panel' => 'return']))->assertOk()
            ->assertSeeText('Kembalikan ke Reviewer');
        $this->postJson($decision, ['action' => 'return', 'event_id' => $event, 'note' => 'Lengkapi prosedurnya.'])->assertOk();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'IN_REVIEW']);
        $returnedByEstablisher = DB::table('sop_activities')->where('sop_id', $id)->where('action', 'returned')->latest('id')->first();
        $notification = ['event_id' => (string) $returnedByEstablisher->id, 'sop_id' => $id, 'action' => 'return_establishment'];
        $this->assertDatabaseHas('sop_notifications', $notification + ['recipient_id' => $reviewer->id]);
        $this->assertDatabaseMissing('sop_notifications', $notification + ['recipient_id' => $drafter->id]);
        $this->assertDatabaseMissing('sop_notifications', $notification + ['recipient_id' => $admin->id]);

        $tracking = route('sop.submissions.workspace', ['version' => $id, 'partinjau' => 1]);
        $this->actingAs($reviewer)->getJson($tracking)->assertOk()->assertJsonPath('tracking.1.label', 'Ditinjau')
            ->assertJsonPath('tracking.1.state', 'current')->assertJsonPath('tracking.2.state', 'pending');
        $this->get(route('sop.submissions.workspace', $id))->assertOk()
            ->assertSeeText('Catatan revisi dari Establisher')
            ->assertSeeText('Lengkapi prosedurnya.');

        // Reviewer chooses not to edit themselves and returns with notes to the Drafter.
        $this->postJson($decision, ['action' => 'return', 'event_id' => $returnedByEstablisher->id, 'note' => 'Perinci langkah prosedur sesuai catatan Establisher.'])->assertOk();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'NEEDS_REVISION']);
        $returnedByReviewer = DB::table('sop_activities')->where('sop_id', $id)->where('action', 'returned')->latest('id')->first();
        $this->assertDatabaseHas('sop_notifications', ['event_id' => (string) $returnedByReviewer->id, 'sop_id' => $id, 'action' => 'return', 'recipient_id' => $drafter->id]);

        $this->actingAs($drafter)->get(route('pengelolaan.draf-sop'))->assertOk()
            ->assertSeeText('Perinci langkah prosedur sesuai catatan Establisher.')->assertSeeText('Buka revisi');
        $this->get(route('sop.submissions.workspace', $id))->assertOk()->assertSeeText('Ajukan ulang');
        $input = ['action' => 'resubmit', 'event_id' => $returnedByReviewer->id, 'visibility' => 'Private', 'related_units' => ['Laboratorium'],
            'fields' => ['title' => 'SOP Penugasan', 'procedure' => 'Langkah pemeriksaan diperinci.']];
        $this->actingAs($admin)->postJson($decision, $input)->assertForbidden();
        $this->actingAs($drafter)->postJson($decision, $input)->assertOk();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'IN_REVIEW']);
        $this->actingAs($reviewer)->getJson($tracking)->assertOk()->assertJsonPath('tracking.1.label', 'Ditinjau')
            ->assertJsonPath('tracking.1.state', 'current')->assertJsonPath('tracking.2.state', 'pending');
        $this->actingAs($reviewer)->getJson(route('sop.submissions.preview', $id))->assertOk()->assertJsonCount(0, 'approvals')
            ->assertJsonPath('procedure.ops.0.insert', "Langkah pemeriksaan diperinci.\n")->assertJsonPath('approval.stage', 'reviewer');

        // Reviewer approves, Establisher returns again, and this time Reviewer edits directly ("Ubah Sendiri? = Ya").
        $this->actingAs($reviewer)->post($decision, [...$this->previewApproval((string) $id), 'action' => 'initial'])->assertRedirect();
        $eventBeforeSecondReturn = DB::table('sop_activities')->where('sop_id', $id)->max('id');
        $this->actingAs($establisher)->postJson($decision, ['action' => 'return', 'event_id' => $eventBeforeSecondReturn, 'note' => 'Rapikan judul SOP.'])->assertOk();
        $secondReturn = DB::table('sop_activities')->where('sop_id', $id)->where('action', 'returned')->latest('id')->first();
        $this->actingAs($reviewer)->postJson($decision, [
            'action' => 'edit', 'event_id' => $secondReturn->id, 'visibility' => 'Private', 'related_units' => ['Laboratorium'],
            'fields' => ['title' => 'SOP Penugasan Final', 'procedure' => 'Langkah pemeriksaan diperinci.'],
        ])->assertOk();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'IN_REVIEW']);
        $this->actingAs($reviewer)->post($decision, [...$this->previewApproval((string) $id), 'action' => 'initial'])->assertRedirect();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'WAITING_ESTABLISHMENT']);
        $this->actingAs($establisher)->post($decision, $this->previewApproval((string) $id))->assertRedirect();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE']);
    }

    public function test_drafter_can_revise_a_published_sop_and_the_old_version_is_archived_only_at_publication(): void
    {
        $this->migrateNewSchema();
        $this->fakeMasterDataOrganizations();
        $this->travelTo(Carbon::parse('2026-12-08 19:10:00 UTC'));
        $drafter = User::factory()->create(['is_active' => true, 'organization_id' => 'ICT']);
        $otherDrafter = User::factory()->create(['is_active' => true, 'organization_id' => 'ICT']);
        $reviewer = User::factory()->create(['is_active' => true]);
        $establisher = User::factory()->create(['is_active' => true]);
        foreach ([
            'Drafter' => [[$drafter, $otherDrafter], ['pengelolaan.draf-sop', EnsurePageAccess::SOP_LIBRARY, EnsurePageAccess::SOP_LIBRARY_ARCHIVE]],
            'Reviewer' => [[$reviewer], [EnsurePageAccess::SOP_REVIEW]],
            'Establisher' => [[$establisher], [EnsurePageAccess::SOP_ESTABLISH]],
        ] as $name => [$people, $pages]) {
            $role = Role::findOrCreate($name, 'web');
            foreach ($pages as $page) {
                $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
            }
            foreach ($people as $person) {
                $person->assignRole($role);
            }
        }

        DB::table('sops')->insert(['id' => 10, 'code' => 'KM_ICT_004', 'revision_number' => 1]);
        $document = ['title' => 'Prosedur Kalibrasi', 'unit' => 'ICT', 'definition' => 'Definisi.', 'purpose' => 'Tujuan.',
            'policy' => 'Kebijakan.', 'related' => 'Laboratorium', 'procedure' => ['ops' => [['insert' => "Periksa alat.\n"]]]];
        $id = $this->actingAs($drafter)->postJson(route('sop.submissions.store'), [
            'draft_key' => 'qa-publication', 'organization_id' => 'ICT', 'visibility' => 'Private', 'document' => $document,
            'reviewers' => [$reviewer->id], 'establishers' => [$establisher->id],
        ])->assertOk()->assertJsonPath('number', null)->json('sop_id');
        $this->get(route('pengelolaan.dalam-pengajuan'))->assertOk()->assertSeeText('09/12/2026 02:10 WIB');
        $this->actingAs($reviewer)->post(route('simsop.decide', $id), [...$this->previewApproval((string) $id), 'action' => 'initial'])->assertRedirect();
        $this->actingAs($establisher)->post(route('simsop.decide', $id), $this->previewApproval((string) $id))->assertRedirect();
        $number = 'KM_ICT_005';
        $this->assertDatabaseHas('sops', ['id' => $id, 'code' => $number]);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'document_status' => 'ACTIVE', 'effective_date' => '2026-12-09']);

        $detail = route('pustaka.detail', $id);
        $start = route('simsop.revisions.start', $id);
        $this->actingAs($otherDrafter)->get($detail)->assertOk()->assertDontSeeText('Buka draf revisi');
        $this->post($start)->assertForbidden();
        $this->actingAs($drafter)->get($detail)->assertOk()->assertSeeText('Buka draf revisi');
        $this->post($start)->assertRedirect();
        $revision = DB::table('sops')->where('reference_id', $id)->sole();
        $this->assertEquals(2, $revision->revision_number);
        $this->assertSame($number, $revision->code);
        $this->post($start)->assertRedirect(route('pengelolaan.dalam-pengajuan', ['q' => $number, 'workspace' => $revision->id]));
        $this->assertDatabaseCount('sops', 3);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'document_status' => 'ACTIVE']);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $revision->id, 'workflow_status' => 'DRAFT', 'visibility' => 'Private']);
        $this->get(route('pengelolaan.draf-sop'))->assertOk()->assertSeeText('Draf revisi');
        $this->get(route('sop.submissions.workspace', $revision->id))->assertOk()->assertSeeText('Ajukan revisi');
        $preview = route('sop.submissions.preview', $revision->id);
        $this->actingAs($reviewer)->getJson($preview)->assertNotFound();

        $event = DB::table('sop_activities')->where('sop_id', $revision->id)->value('id');
        $decision = route('simsop.decide', $revision->id);
        $this->travel(5)->minutes();
        $this->actingAs($drafter)->postJson($decision, [
            'action' => 'resubmit', 'event_id' => $event, 'visibility' => 'Private', 'related_units' => ['Laboratorium'],
            'fields' => ['title' => 'Kalibrasi Revisi Dua', 'procedure' => 'Periksa dan catat kondisi alat.'],
        ])->assertOk();
        $this->get(route('pengelolaan.dalam-pengajuan'))->assertOk()->assertSeeText('09/12/2026 02:15 WIB');
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'document_status' => 'ACTIVE']);
        $this->assertDatabaseHas('sop_notifications', ['sop_id' => $revision->id, 'recipient_id' => $reviewer->id, 'title' => 'Kalibrasi Revisi Dua']);
        $this->actingAs($reviewer)->getJson($preview)->assertOk()->assertJsonCount(0, 'approvals')->assertJsonPath('number', $number);
        $this->post($decision, [...$this->previewApproval((string) $revision->id), 'action' => 'initial'])->assertRedirect();
        $this->actingAs($establisher)->post($decision, $this->previewApproval((string) $revision->id))->assertRedirect();
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $revision->id, 'document_status' => 'ACTIVE']);
        $this->assertDatabaseHas('sop_workflow_states', ['sop_id' => $id, 'document_status' => 'ARCHIVED']);
        $response = $this->actingAs($drafter)->get(route('pustaka.detail', $revision->id))->assertOk()
            ->assertSeeText('Kalibrasi Revisi Dua');
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $oldVersion = $page->querySelector('a[href="'.route('pustaka.detail', $id).'"]');
        $badge = $oldVersion?->parentElement?->querySelector('.badge[data-status-tone="neutral"]');
        $this->assertSame('Diarsipkan', trim($badge?->textContent ?? ''));
        $this->travelBack();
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
        ])->assertSuccessful();
    }
}
