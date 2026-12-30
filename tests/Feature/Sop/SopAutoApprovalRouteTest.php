<?php

namespace Tests\Feature\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SopAutoApprovalRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureMinimalSimsopSchema();
        config()->set('services.master_v2', [
            'base_url' => 'https://dev.rskm.id/master_v2/api',
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'timeout' => 10,
            'ssl_verify' => true,
        ]);
    }

    private function fakeOrganizationsOnly(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 75, 'code' => '1021163', 'name' => 'Medical Record', 'parent_id' => null, 'active' => true],
                    ['id' => 16, 'code' => '1010111', 'name' => 'Cash & Bank Management Supervision', 'parent_id' => null, 'active' => true],
                    ['id' => 51, 'code' => '1021', 'name' => 'Rumah Sakit', 'parent_id' => null, 'active' => true],
                    ['id' => 99, 'code' => 'ICT', 'name' => 'Information & Communication Technologies', 'parent_id' => null, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);
    }

    private function ensureMinimalSimsopSchema(): void
    {
        if (Schema::hasTable('sop_workflow_states')) {
            return;
        }

        Schema::create('sops', function ($table): void {
            $table->integer('id')->primary();
            $table->string('code', 100)->nullable();
            $table->string('title', 255);
            $table->integer('reference_id')->nullable();
            $table->integer('revision_number')->default(1);
            $table->string('revision_code', 10)->nullable();
            $table->integer('organization_id')->nullable();
            $table->string('organization_code', 50)->nullable();
            $table->string('organization_name', 255)->nullable();
            $table->string('summary', 255)->nullable();
            $table->string('goal', 255)->nullable();
            $table->text('policy')->nullable();
            $table->text('procedure')->nullable();
            $table->string('type', 50)->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('sop_workflow_states', function ($table): void {
            $table->integer('sop_id')->primary();
            $table->string('workflow_status', 50);
            $table->string('document_status', 50)->nullable();
            $table->string('visibility', 20)->default('Public');
            $table->date('review_date')->nullable();
            $table->date('effective_date')->nullable();
            $table->timestamp('published_at')->nullable();
        });
        Schema::create('sop_drafters', function ($table): void {
            $table->integer('id')->primary();
            $table->integer('sop_id');
            $table->integer('sort')->default(1);
            $table->string('employee_code', 50)->nullable();
            $table->string('employee_name', 255)->nullable();
            $table->integer('organization_id')->nullable();
            $table->string('organization_code', 50)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('sop_reviewers', function ($table): void {
            $table->integer('id')->primary();
            $table->integer('sop_id');
            $table->integer('sort')->default(1);
            $table->string('employee_code', 50)->nullable();
            $table->string('employee_name', 255)->nullable();
            $table->integer('organization_id')->nullable();
            $table->string('organization_code', 50)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('sop_unit_access', function ($table): void {
            $table->integer('sop_id');
            $table->integer('organization_id');
            $table->string('kind', 20);
            $table->timestamp('approved_at')->nullable();
        });
        Schema::create('sop_activities', function ($table): void {
            $table->id();
            $table->integer('sop_id');
            $table->string('actor_id', 64)->nullable();
            $table->string('actor_name', 255)->nullable();
            $table->string('action', 60);
            $table->text('note')->nullable();
            $table->json('changes')->nullable();
            $table->json('recipient_user_ids')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('sop_notifications', function ($table): void {
            $table->id();
            $table->string('event_id', 64);
            $table->string('recipient_id', 64);
            $table->integer('sop_id');
            $table->string('title', 255);
            $table->integer('revision_number')->default(1);
            $table->string('action', 60);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('account_drafts', function ($table): void {
            $table->id();
            $table->string('user_id', 64);
            $table->string('draft_key', 80);
            $table->integer('version')->default(1);
            $table->longText('payload');
            $table->timestamps();
        });
    }

    private function makeMember(string $name, array $attributes, string ...$pages): User
    {
        $user = User::factory()->create(array_merge([
            'name' => $name,
            'is_active' => true,
        ], $attributes));

        if ($pages !== []) {
            $role = Role::findOrCreate("Role {$name}", 'web');
            foreach ($pages as $page) {
                $role->givePermissionTo(Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));
            }
            $user->assignRole($role);
        }

        return $user;
    }

    private function fakeHospitalHierarchy(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000', 'prefix_code' => 'DIR', 'name' => 'Direktorat Utama', 'parent_id' => null, 'active' => true],
                    ['id' => 12, 'code' => '1010', 'prefix_code' => 'BS', 'name' => 'Business Support', 'parent_id' => 1, 'active' => true],
                    ['id' => 14, 'code' => '10101', 'prefix_code' => 'FIN', 'name' => 'Finance', 'parent_id' => 12, 'active' => true],
                    ['id' => 15, 'code' => '101011', 'prefix_code' => 'FA', 'name' => 'Financial Accounting', 'parent_id' => 14, 'active' => true],
                    ['id' => 16, 'code' => '1010111', 'prefix_code' => 'CB', 'name' => 'Cash & Bank Management Supervision', 'parent_id' => 15, 'active' => true],
                    ['id' => 37, 'code' => '1020', 'prefix_code' => 'OPS', 'name' => 'Operational', 'parent_id' => 1, 'active' => true],
                    ['id' => 51, 'code' => '1021', 'prefix_code' => 'RS', 'name' => 'Rumah Sakit', 'parent_id' => 37, 'active' => true],
                    ['id' => 58, 'code' => '10211', 'prefix_code' => 'MED', 'name' => 'Medical', 'parent_id' => 37, 'active' => true],
                    ['id' => 72, 'code' => '102116', 'prefix_code' => 'MRI', 'name' => 'Medical Record Installation', 'parent_id' => 58, 'active' => true],
                    ['id' => 75, 'code' => '1021163', 'prefix_code' => 'MR', 'name' => 'Medical Record', 'parent_id' => 72, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000000000', 'name' => 'Direktur', 'parent_id' => null, 'organization_id' => 1, 'organization_code' => '1000', 'organization_name' => 'Direktorat Utama', 'level' => ['id' => 7, 'name' => 'Direktur', 'sort' => 1], 'active' => true],
                    ['id' => 16, 'code' => '1010000000', 'name' => 'SEVP Business Support', 'parent_id' => 1, 'organization_id' => 12, 'organization_code' => '1010', 'organization_name' => 'Business Support', 'level' => ['id' => 6, 'name' => 'SEVP', 'sort' => 2], 'active' => true],
                    ['id' => 20, 'code' => '1010100000', 'name' => 'VP Finance', 'parent_id' => 16, 'organization_id' => 14, 'organization_code' => '10101', 'organization_name' => 'Finance', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 21, 'code' => '1010110000', 'name' => 'Manager Financial Accounting', 'parent_id' => 20, 'organization_id' => 15, 'organization_code' => '101011', 'organization_name' => 'Financial Accounting', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                    ['id' => 22, 'code' => '1010111000', 'name' => 'Assistant Manager Payment Verification', 'parent_id' => 21, 'organization_id' => 16, 'organization_code' => '1010111', 'organization_name' => 'Cash & Bank Management Supervision', 'level' => ['id' => 3, 'name' => 'Supervisor / Ast. Manager', 'sort' => 5], 'active' => true],
                    ['id' => 67, 'code' => '1020000000', 'name' => 'SEVP Operational', 'parent_id' => 1, 'organization_id' => 37, 'organization_code' => '1020', 'organization_name' => 'Operational', 'level' => ['id' => 6, 'name' => 'SEVP', 'sort' => 2], 'active' => true],
                    ['id' => 103, 'code' => '1021000000', 'name' => 'Direktur Rumah Sakit', 'parent_id' => 67, 'organization_id' => 51, 'organization_code' => '1021', 'organization_name' => 'Rumah Sakit', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 114, 'code' => '1021100000', 'name' => 'Vice Director Medical', 'parent_id' => 103, 'organization_id' => 58, 'organization_code' => '10211', 'organization_name' => 'Medical', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 151, 'code' => '1021160000', 'name' => 'Chief Medical Record Installation', 'parent_id' => 114, 'organization_id' => 72, 'organization_code' => '102116', 'organization_name' => 'Medical Record Installation', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                    ['id' => 154, 'code' => '1021163000', 'name' => 'Supervisor JKN Claim', 'parent_id' => 151, 'organization_id' => 75, 'organization_code' => '1021163', 'organization_name' => 'Medical Record', 'level' => ['id' => 3, 'name' => 'Supervisor / Ast. Manager', 'sort' => 5], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response([
                'data' => [
                    ['employee_id' => 1, 'employee_code' => 'PT-DIR', 'employee_name' => 'Direktur PT', 'position_id' => 1, 'position_name' => 'Direktur', 'organization_id' => 1, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 16, 'employee_code' => 'SEVP-BS', 'employee_name' => 'SEVP BS', 'position_id' => 16, 'position_name' => 'SEVP Business Support', 'organization_id' => 12, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 20, 'employee_code' => 'VP-FIN', 'employee_name' => 'VP Finance', 'position_id' => 20, 'position_name' => 'VP Finance', 'organization_id' => 14, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 21, 'employee_code' => 'MGR-FA', 'employee_name' => 'Manager FA', 'position_id' => 21, 'position_name' => 'Manager Financial Accounting', 'organization_id' => 15, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 67, 'employee_code' => 'SEVP-OP', 'employee_name' => 'SEVP Operational', 'position_id' => 67, 'position_name' => 'SEVP Operational', 'organization_id' => 37, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 103, 'employee_code' => 'RS-DIR', 'employee_name' => 'Direktur RS', 'position_id' => 103, 'position_name' => 'Direktur Rumah Sakit', 'organization_id' => 51, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 114, 'employee_code' => 'VD-MED', 'employee_name' => 'VD Medical', 'position_id' => 114, 'position_name' => 'Vice Director Medical', 'organization_id' => 58, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 151, 'employee_code' => 'CH-MR', 'employee_name' => 'Chief MR', 'position_id' => 151, 'position_name' => 'Chief Medical Record Installation', 'organization_id' => 72, 'position_status' => 'OFFICIAL'],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);
    }

    public function test_rs_branch_unit_resolves_reviewers_up_to_direktur_rs_as_single_establisher(): void
    {
        $this->fakeHospitalHierarchy();

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');
        $chief = $this->makeMember('Chief MR Account', ['employee_code' => 'CH-MR'], EnsurePageAccess::SOP_REVIEW);
        $vdMed = $this->makeMember('VD Medical', ['organization_id' => '58'], EnsurePageAccess::SOP_REVIEW); // matched by name
        $dirRs = $this->makeMember('RS Director Account', ['employee_code' => 'RS-DIR'], EnsurePageAccess::SOP_ESTABLISH);
        $this->makeMember('PT Director Account', ['employee_code' => 'PT-DIR'], EnsurePageAccess::SOP_ESTABLISH);

        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('organization.code', '1021163')
            ->assertJsonPath('reviewer_ids', [$chief->id, $vdMed->id])
            ->assertJsonPath('establisher_ids', [$dirRs->id])
            ->assertJsonCount(3, 'steps')
            ->assertJsonPath('steps.0.position_name', 'Chief Medical Record Installation')
            ->assertJsonPath('steps.1.position_name', 'Vice Director Medical')
            ->assertJsonPath('steps.2.type', 'establisher')
            ->assertJsonPath('steps.2.position_name', 'Direktur Rumah Sakit');
    }

    public function test_non_rs_unit_and_rumah_sakit_root_resolve_to_direktur_pt(): void
    {
        $this->fakeHospitalHierarchy();

        $drafterCb = $this->makeMember('Drafter CB', ['organization_id' => '1010111', 'organization_code' => '1010111'], 'pengelolaan.draf-sop');
        $mgrFa = $this->makeMember('MGR FA Account', ['employee_code' => 'MGR-FA'], EnsurePageAccess::SOP_REVIEW);
        $vpFin = $this->makeMember('VP FIN Account', ['employee_code' => 'VP-FIN'], EnsurePageAccess::SOP_REVIEW);
        $sevpBs = $this->makeMember('SEVP BS Account', ['employee_code' => 'SEVP-BS'], EnsurePageAccess::SOP_REVIEW);
        $sevpOp = $this->makeMember('SEVP OP Account', ['employee_code' => 'SEVP-OP'], EnsurePageAccess::SOP_REVIEW);
        $dirPt = $this->makeMember('PT Dir Account', ['employee_code' => 'PT-DIR'], EnsurePageAccess::SOP_ESTABLISH);

        $this->actingAs($drafterCb)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('branch', 'pt')
            ->assertJsonPath('reviewer_ids', [$mgrFa->id, $vpFin->id, $sevpBs->id])
            ->assertJsonPath('establisher_ids', [$dirPt->id]);

        // Rumah Sakit unit itself reports to SEVP Operational -> Direktur PT.
        $drafterRs = $this->makeMember('Drafter RS', ['organization_id' => '1021', 'organization_code' => '1021'], 'pengelolaan.draf-sop');
        $this->actingAs($drafterRs)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('branch', 'pt')
            ->assertJsonPath('reviewer_ids', [$sevpOp->id])
            ->assertJsonPath('establisher_ids', [$dirPt->id]);
    }

    public function test_unmatched_holders_are_reported_without_failing(): void
    {
        $this->fakeHospitalHierarchy();

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');
        $chief = $this->makeMember('Chief MR Account', ['employee_code' => 'CH-MR'], EnsurePageAccess::SOP_REVIEW);

        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('reviewer_ids', [$chief->id])
            ->assertJsonPath('establisher_ids', [])
            ->assertJsonPath('steps.1.matched_user_id', null)
            ->assertJsonPath('steps.2.matched_user_id', null);
    }

    public function test_simsop_submission_enforces_max_one_establisher_and_allows_manual_edit(): void
    {
        $this->fakeOrganizationsOnly();

        $drafter = $this->makeMember('Drafter', ['organization_id' => 'ICT', 'organization_code' => 'ICT'], 'pengelolaan.draf-sop');
        $reviewer = $this->makeMember('Reviewer One', ['organization_id' => 'ICT'], EnsurePageAccess::SOP_REVIEW);
        $est1 = $this->makeMember('Establisher One', ['organization_id' => 'ICT'], EnsurePageAccess::SOP_ESTABLISH);
        $est2 = $this->makeMember('Establisher Two', ['organization_id' => 'ICT'], EnsurePageAccess::SOP_ESTABLISH);

        $payload = [
            'draft_key' => 'draft-single-est',
            'visibility' => 'Public',
            'organization_id' => 'ICT',
            'document' => [
                'title' => 'SOP Satu Establisher',
                'unit' => 'Information & Communication Technologies',
                'definition' => 'Definisi.',
                'purpose' => 'Tujuan.',
                'policy' => 'Kebijakan.',
                'related' => 'Information & Communication Technologies',
                'procedure' => ['ops' => [['insert' => "Langkah satu.\n"]]],
            ],
            'reviewers' => [$reviewer->id],
            'establishers' => [$est1->id, $est2->id],
        ];

        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('establishers');

        $payload['establishers'] = [$est2->id];
        $this->postJson(route('sop.submissions.store'), $payload)
            ->assertOk()
            ->assertJsonStructure(['sop_id', 'version_id']);

        $this->assertDatabaseHas('sops', ['title' => 'SOP Satu Establisher']);
        $saved = json_decode((string) DB::table('sop_activities')->where('action', 'submitted')->value('changes'), true);
        $this->assertSame([$est2->id], $saved['establisher_ids']);
    }

    public function test_draft_page_sets_default_related_unit_to_drafters_own_unit(): void
    {
        $this->fakeOrganizationsOnly();

        $drafter = $this->makeMember('Drafter ICT', ['organization_id' => 'ICT', 'organization_code' => 'ICT'], 'pengelolaan.draf-sop');

        $this->actingAs($drafter)
            ->get(route('pengelolaan.draf-sop'))
            ->assertOk()
            ->assertSeeHtml('data-default-related-unit="Information &amp; Communication Technologies"')
            ->assertSeeHtml('data-auto-approval-url="'.route('pengelolaan.draf-sop.auto-approval').'"');
    }

    public function test_auto_approval_endpoint_enforces_access_control_and_org_scope(): void
    {
        $url = route('pengelolaan.draf-sop.auto-approval');
        $this->getJson($url)->assertUnauthorized();

        $noPerm = $this->makeMember('Viewer', [], EnsurePageAccess::SOP_LIBRARY);
        $this->actingAs($noPerm)->getJson($url)->assertForbidden();

        $this->fakeHospitalHierarchy();
        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');

        // Non-superadmin passing foreign org stays scoped to own unit (1021163 => rs).
        $this->actingAs($drafter)
            ->getJson($url.'?organization_id=1010111')
            ->assertOk()
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('organization.code', '1021163');
    }

    public function test_auto_approval_endpoint_degrades_gracefully_when_upstream_fails(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/*' => Http::response(['error' => 'Down'], 500),
        ]);

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');

        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('reviewer_ids', [])
            ->assertJsonPath('establisher_ids', [])
            ->assertJsonPath('skipped_vacant', []);
    }

    public function test_vacant_intermediate_manager_is_skipped_by_default_in_rs_and_pt_branches(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000', 'prefix_code' => 'DIR', 'name' => 'Direktorat Utama', 'parent_id' => null, 'active' => true],
                    ['id' => 12, 'code' => '1010', 'prefix_code' => 'BS', 'name' => 'Business Support', 'parent_id' => 1, 'active' => true],
                    ['id' => 14, 'code' => '10101', 'prefix_code' => 'FIN', 'name' => 'Finance', 'parent_id' => 12, 'active' => true],
                    ['id' => 15, 'code' => '101011', 'prefix_code' => 'FA', 'name' => 'Financial Accounting', 'parent_id' => 14, 'active' => true],
                    ['id' => 16, 'code' => '1010111', 'prefix_code' => 'CB', 'name' => 'Cash & Bank Management Supervision', 'parent_id' => 15, 'active' => true],
                    ['id' => 37, 'code' => '1020', 'prefix_code' => 'OPS', 'name' => 'Operational', 'parent_id' => 1, 'active' => true],
                    ['id' => 51, 'code' => '1021', 'prefix_code' => 'RS', 'name' => 'Rumah Sakit', 'parent_id' => 37, 'active' => true],
                    ['id' => 58, 'code' => '10211', 'prefix_code' => 'MED', 'name' => 'Medical', 'parent_id' => 37, 'active' => true],
                    ['id' => 72, 'code' => '102116', 'prefix_code' => 'MRI', 'name' => 'Medical Record Installation', 'parent_id' => 58, 'active' => true],
                    ['id' => 75, 'code' => '1021163', 'prefix_code' => 'MR', 'name' => 'Medical Record', 'parent_id' => 72, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000000000', 'name' => 'Direktur', 'parent_id' => null, 'organization_id' => 1, 'organization_code' => '1000', 'organization_name' => 'Direktorat Utama', 'level' => ['id' => 7, 'name' => 'Direktur', 'sort' => 1], 'active' => true],
                    ['id' => 16, 'code' => '1010000000', 'name' => 'SEVP Business Support', 'parent_id' => 1, 'organization_id' => 12, 'organization_code' => '1010', 'organization_name' => 'Business Support', 'level' => ['id' => 6, 'name' => 'SEVP', 'sort' => 2], 'active' => true],
                    ['id' => 20, 'code' => '1010100000', 'name' => 'VP Finance', 'parent_id' => 16, 'organization_id' => 14, 'organization_code' => '10101', 'organization_name' => 'Finance', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 21, 'code' => '1010110000', 'name' => 'Manager Financial Accounting', 'parent_id' => 20, 'organization_id' => 15, 'organization_code' => '101011', 'organization_name' => 'Financial Accounting', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                    ['id' => 22, 'code' => '1010111000', 'name' => 'Assistant Manager Payment Verification', 'parent_id' => 21, 'organization_id' => 16, 'organization_code' => '1010111', 'organization_name' => 'Cash & Bank Management Supervision', 'level' => ['id' => 3, 'name' => 'Supervisor / Ast. Manager', 'sort' => 5], 'active' => true],
                    ['id' => 67, 'code' => '1020000000', 'name' => 'SEVP Operational', 'parent_id' => 1, 'organization_id' => 37, 'organization_code' => '1020', 'organization_name' => 'Operational', 'level' => ['id' => 6, 'name' => 'SEVP', 'sort' => 2], 'active' => true],
                    ['id' => 103, 'code' => '1021000000', 'name' => 'Direktur Rumah Sakit', 'parent_id' => 67, 'organization_id' => 51, 'organization_code' => '1021', 'organization_name' => 'Rumah Sakit', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 114, 'code' => '1021100000', 'name' => 'Vice Director Medical', 'parent_id' => 103, 'organization_id' => 58, 'organization_code' => '10211', 'organization_name' => 'Medical', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 151, 'code' => '1021160000', 'name' => 'Chief Medical Record Installation', 'parent_id' => 114, 'organization_id' => 72, 'organization_code' => '102116', 'organization_name' => 'Medical Record Installation', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                    ['id' => 154, 'code' => '1021163000', 'name' => 'Supervisor JKN Claim', 'parent_id' => 151, 'organization_id' => 75, 'organization_code' => '1021163', 'organization_name' => 'Medical Record', 'level' => ['id' => 3, 'name' => 'Supervisor / Ast. Manager', 'sort' => 5], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response([
                'data' => [
                    // PT branch: Manager FA (21) is vacant, VP Finance (20) and SEVP BS (16) are filled.
                    ['employee_id' => 1, 'employee_code' => 'PT-DIR', 'employee_name' => 'Direktur PT', 'position_id' => 1, 'position_name' => 'Direktur', 'organization_id' => 1, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 16, 'employee_code' => 'SEVP-BS', 'employee_name' => 'SEVP BS', 'position_id' => 16, 'position_name' => 'SEVP Business Support', 'organization_id' => 12, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 20, 'employee_code' => 'VP-FIN', 'employee_name' => 'VP Finance', 'position_id' => 20, 'position_name' => 'VP Finance', 'organization_id' => 14, 'position_status' => 'OFFICIAL'],
                    // RS branch: Chief MRI (151) is vacant, VD Medical (114) and Direktur RS (103) are filled.
                    ['employee_id' => 103, 'employee_code' => 'RS-DIR', 'employee_name' => 'Direktur RS', 'position_id' => 103, 'position_name' => 'Direktur Rumah Sakit', 'organization_id' => 51, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 114, 'employee_code' => 'VD-MED', 'employee_name' => 'VD Medical', 'position_id' => 114, 'position_name' => 'Vice Director Medical', 'organization_id' => 58, 'position_status' => 'OFFICIAL'],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        $drafterMr = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');
        // Local eligible reviewer sitting in org 72 must NOT be falsely matched when pos 151 is vacant.
        $this->makeMember('Unrelated Org 72 Reviewer', ['organization_id' => '72', 'organization_code' => '102116'], EnsurePageAccess::SOP_REVIEW);
        $vdMed = $this->makeMember('VD Med Account', ['employee_code' => 'VD-MED'], EnsurePageAccess::SOP_REVIEW);
        $dirRs = $this->makeMember('RS Dir Account', ['employee_code' => 'RS-DIR'], EnsurePageAccess::SOP_ESTABLISH);

        $this->actingAs($drafterMr)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('reviewer_ids', [$vdMed->id])
            ->assertJsonPath('establisher_ids', [$dirRs->id])
            ->assertJsonCount(2, 'steps')
            ->assertJsonPath('steps.0.position_name', 'Vice Director Medical')
            ->assertJsonPath('steps.0.vacant', false)
            ->assertJsonPath('steps.1.position_name', 'Direktur Rumah Sakit')
            ->assertJsonPath('steps.1.vacant', false)
            ->assertJsonCount(1, 'skipped_vacant')
            ->assertJsonPath('skipped_vacant.0.position_name', 'Chief Medical Record Installation')
            ->assertJsonPath('skipped_vacant.0.organization_code', '102116')
            ->assertJsonPath('skipped_vacant.0.reason', 'vacant');

        $drafterCb = $this->makeMember('Drafter CB', ['organization_id' => '1010111', 'organization_code' => '1010111'], 'pengelolaan.draf-sop');
        $vpFin = $this->makeMember('VP Fin Account', ['employee_code' => 'VP-FIN'], EnsurePageAccess::SOP_REVIEW);
        $sevpBs = $this->makeMember('SEVP BS Account', ['employee_code' => 'SEVP-BS'], EnsurePageAccess::SOP_REVIEW);
        $dirPt = $this->makeMember('PT Dir Account', ['employee_code' => 'PT-DIR'], EnsurePageAccess::SOP_ESTABLISH);

        $this->actingAs($drafterCb)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('branch', 'pt')
            ->assertJsonPath('reviewer_ids', [$vpFin->id, $sevpBs->id])
            ->assertJsonPath('establisher_ids', [$dirPt->id])
            ->assertJsonCount(3, 'steps')
            ->assertJsonCount(1, 'skipped_vacant')
            ->assertJsonPath('skipped_vacant.0.position_name', 'Manager Financial Accounting')
            ->assertJsonPath('skipped_vacant.0.organization_code', '101011')
            ->assertJsonPath('skipped_vacant.0.reason', 'vacant');
    }

    public function test_all_intermediate_managers_vacant_resolves_directly_to_establisher(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000', 'name' => 'Direktorat Utama', 'parent_id' => null, 'active' => true],
                    ['id' => 37, 'code' => '1020', 'name' => 'Operational', 'parent_id' => 1, 'active' => true],
                    ['id' => 51, 'code' => '1021', 'name' => 'Rumah Sakit', 'parent_id' => 37, 'active' => true],
                    ['id' => 58, 'code' => '10211', 'name' => 'Medical', 'parent_id' => 37, 'active' => true],
                    ['id' => 72, 'code' => '102116', 'name' => 'Medical Record Installation', 'parent_id' => 58, 'active' => true],
                    ['id' => 75, 'code' => '1021163', 'name' => 'Medical Record', 'parent_id' => 72, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000000000', 'name' => 'Direktur', 'parent_id' => null, 'organization_id' => 1, 'organization_code' => '1000', 'organization_name' => 'Direktorat Utama', 'level' => ['id' => 7, 'name' => 'Direktur', 'sort' => 1], 'active' => true],
                    ['id' => 103, 'code' => '1021000000', 'name' => 'Direktur Rumah Sakit', 'parent_id' => 1, 'organization_id' => 51, 'organization_code' => '1021', 'organization_name' => 'Rumah Sakit', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 114, 'code' => '1021100000', 'name' => 'Vice Director Medical', 'parent_id' => 103, 'organization_id' => 58, 'organization_code' => '10211', 'organization_name' => 'Medical', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 151, 'code' => '1021160000', 'name' => 'Chief Medical Record Installation', 'parent_id' => 114, 'organization_id' => 72, 'organization_code' => '102116', 'organization_name' => 'Medical Record Installation', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                    ['id' => 154, 'code' => '1021163000', 'name' => 'Supervisor JKN Claim', 'parent_id' => 151, 'organization_id' => 75, 'organization_code' => '1021163', 'organization_name' => 'Medical Record', 'level' => ['id' => 3, 'name' => 'Supervisor / Ast. Manager', 'sort' => 5], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response([
                'data' => [
                    ['employee_id' => 103, 'employee_code' => 'RS-DIR', 'employee_name' => 'Direktur RS', 'position_id' => 103, 'position_name' => 'Direktur Rumah Sakit', 'organization_id' => 51, 'position_status' => 'OFFICIAL'],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');
        $dirRs = $this->makeMember('RS Dir Account', ['employee_code' => 'RS-DIR'], EnsurePageAccess::SOP_ESTABLISH);

        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('reviewer_ids', [])
            ->assertJsonPath('establisher_ids', [$dirRs->id])
            ->assertJsonCount(1, 'steps')
            ->assertJsonPath('steps.0.type', 'establisher')
            ->assertJsonPath('steps.0.vacant', false)
            ->assertJsonCount(2, 'skipped_vacant')
            ->assertJsonPath('skipped_vacant.0.position_name', 'Chief Medical Record Installation')
            ->assertJsonPath('skipped_vacant.1.position_name', 'Vice Director Medical');
    }

    public function test_vacant_establisher_does_not_falsely_match_local_org_account(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000', 'name' => 'Direktorat Utama', 'parent_id' => null, 'active' => true],
                    ['id' => 51, 'code' => '1021', 'name' => 'Rumah Sakit', 'parent_id' => 1, 'active' => true],
                    ['id' => 72, 'code' => '102116', 'name' => 'Medical Record Installation', 'parent_id' => 51, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000000000', 'name' => 'Direktur', 'parent_id' => null, 'organization_id' => 1, 'organization_code' => '1000', 'organization_name' => 'Direktorat Utama', 'level' => ['id' => 7, 'name' => 'Direktur', 'sort' => 1], 'active' => true],
                    ['id' => 103, 'code' => '1021000000', 'name' => 'Direktur Rumah Sakit', 'parent_id' => 1, 'organization_id' => 51, 'organization_code' => '1021', 'organization_name' => 'Rumah Sakit', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 151, 'code' => '1021160000', 'name' => 'Chief Medical Record Installation', 'parent_id' => 103, 'organization_id' => 72, 'organization_code' => '102116', 'organization_name' => 'Medical Record Installation', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response([
                'data' => [
                    // No holder for Direktur Rumah Sakit (pos 103).
                    ['employee_id' => 151, 'employee_code' => 'CH-MR', 'employee_name' => 'Chief MR', 'position_id' => 151, 'position_name' => 'Chief Medical Record Installation', 'organization_id' => 72, 'position_status' => 'OFFICIAL'],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '102116', 'organization_code' => '102116'], 'pengelolaan.draf-sop');
        // Local establisher account in org 51 must NOT match vacant Direktur RS.
        $this->makeMember('Unrelated Org 51 Establisher', ['organization_id' => '51', 'organization_code' => '1021'], EnsurePageAccess::SOP_ESTABLISH);

        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('establisher_ids', [])
            ->assertJsonPath('steps.0.type', 'establisher')
            ->assertJsonPath('steps.0.position_name', 'Direktur Rumah Sakit')
            ->assertJsonPath('steps.0.vacant', true)
            ->assertJsonPath('steps.0.matched_user_id', null);
    }

    public function test_organization_tree_parent_fallback_when_position_parent_id_is_null(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000', 'name' => 'Direktorat Utama', 'parent_id' => null, 'active' => true],
                    ['id' => 10, 'code' => '1010', 'name' => 'Divisi Induk', 'parent_id' => 1, 'active' => true],
                    ['id' => 20, 'code' => '10101', 'name' => 'Unit Antara Kosong', 'parent_id' => 10, 'active' => true],
                    ['id' => 30, 'code' => '101011', 'name' => 'Unit Pembuat', 'parent_id' => 20, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000000000', 'name' => 'Direktur', 'parent_id' => null, 'organization_id' => 1, 'organization_code' => '1000', 'organization_name' => 'Direktorat Utama', 'level' => ['id' => 7, 'name' => 'Direktur', 'sort' => 1], 'active' => true],
                    ['id' => 10, 'code' => '1010000000', 'name' => 'VP Divisi Induk', 'parent_id' => null, 'organization_id' => 10, 'organization_code' => '1010', 'organization_name' => 'Divisi Induk', 'level' => ['id' => 5, 'name' => 'VP', 'sort' => 3], 'active' => true],
                    ['id' => 20, 'code' => '1010100000', 'name' => 'Manager Unit Antara', 'parent_id' => null, 'organization_id' => 20, 'organization_code' => '10101', 'organization_name' => 'Unit Antara Kosong', 'level' => ['id' => 4, 'name' => 'Manager', 'sort' => 4], 'active' => true],
                    ['id' => 30, 'code' => '1010110000', 'name' => 'Supervisor Unit Pembuat', 'parent_id' => null, 'organization_id' => 30, 'organization_code' => '101011', 'organization_name' => 'Unit Pembuat', 'level' => ['id' => 3, 'name' => 'Supervisor', 'sort' => 5], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response([
                'data' => [
                    ['employee_id' => 1, 'employee_code' => 'PT-DIR', 'employee_name' => 'Direktur PT', 'position_id' => 1, 'position_name' => 'Direktur', 'organization_id' => 1, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 10, 'employee_code' => 'VP-INDUK', 'employee_name' => 'VP Induk', 'position_id' => 10, 'position_name' => 'VP Divisi Induk', 'organization_id' => 10, 'position_status' => 'OFFICIAL'],
                    // Manager Unit Antara (pos 20) is vacant.
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        $drafter = $this->makeMember('Drafter Unit', ['organization_id' => '101011', 'organization_code' => '101011'], 'pengelolaan.draf-sop');
        $vp = $this->makeMember('VP Account', ['employee_code' => 'VP-INDUK'], EnsurePageAccess::SOP_REVIEW);
        $dirPt = $this->makeMember('PT Dir Account', ['employee_code' => 'PT-DIR'], EnsurePageAccess::SOP_ESTABLISH);

        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('branch', 'pt')
            ->assertJsonPath('reviewer_ids', [$vp->id])
            ->assertJsonPath('establisher_ids', [$dirPt->id])
            ->assertJsonCount(1, 'skipped_vacant')
            ->assertJsonPath('skipped_vacant.0.position_name', 'Manager Unit Antara')
            ->assertJsonPath('skipped_vacant.0.reason', 'vacant');
    }

    public function test_drafter_can_manually_add_extra_reviewers_up_to_ten(): void
    {
        $this->fakeOrganizationsOnly();

        $drafter = $this->makeMember('Drafter', ['organization_id' => 'ICT', 'organization_code' => 'ICT'], 'pengelolaan.draf-sop');
        $reviewers = [];
        for ($i = 1; $i <= 11; $i++) {
            $reviewers[] = $this->makeMember("Reviewer {$i}", ['organization_id' => 'ICT'], EnsurePageAccess::SOP_REVIEW);
        }
        $est1 = $this->makeMember('Establisher One', ['organization_id' => 'ICT'], EnsurePageAccess::SOP_ESTABLISH);
        $est2 = $this->makeMember('Establisher Two', ['organization_id' => 'ICT'], EnsurePageAccess::SOP_ESTABLISH);

        $basePayload = [
            'draft_key' => 'draft-extra-reviewers',
            'visibility' => 'Public',
            'organization_id' => 'ICT',
            'document' => [
                'title' => 'SOP Tambah Reviewer Manual',
                'unit' => 'Information & Communication Technologies',
                'definition' => 'Definisi.',
                'purpose' => 'Tujuan.',
                'policy' => 'Kebijakan.',
                'related' => 'Information & Communication Technologies',
                'procedure' => ['ops' => [['insert' => "Langkah satu.\n"]]],
            ],
            'establishers' => [$est1->id],
        ];

        // 11 reviewers rejected.
        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), [
                ...$basePayload,
                'reviewers' => array_map(fn (User $u): string => $u->id, $reviewers),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reviewers');

        // >1 establisher still rejected.
        $this->postJson(route('sop.submissions.store'), [
            ...$basePayload,
            'reviewers' => [$reviewers[0]->id],
            'establishers' => [$est1->id, $est2->id],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('establishers');

        // 4 reviewers (e.g., auto + manual additions) accepted.
        $chosen = array_map(fn (User $u): string => $u->id, array_slice($reviewers, 0, 4));
        $this->postJson(route('sop.submissions.store'), [
            ...$basePayload,
            'reviewers' => $chosen,
        ])
            ->assertOk()
            ->assertJsonStructure(['sop_id', 'version_id']);

        $saved = json_decode((string) DB::table('sop_activities')->where('action', 'submitted')->value('changes'), true);
        $this->assertSame($chosen, $saved['reviewer_ids']);
        $this->assertSame([$est1->id], $saved['establisher_ids']);
    }

    public function test_auto_approval_route_pulls_live_without_cache_or_hardcoded_position_ids(): void
    {
        $call = 0;
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 888, 'code' => 'PT-ORG', 'name' => 'Direktorat PT', 'parent_id' => null, 'active' => true],
                    ['id' => 999, 'code' => 'RS-ORG', 'name' => 'Rumah Sakit', 'parent_id' => 888, 'active' => true],
                    ['id' => 777, 'code' => 'UNIT-A', 'name' => 'Unit Layanan A', 'parent_id' => 999, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 888, 'code' => 'PT-888', 'name' => 'Direktur Utama', 'parent_id' => null, 'organization_id' => 888, 'organization_code' => 'PT-ORG', 'organization_name' => 'Direktorat PT', 'level' => ['id' => 1, 'name' => 'Direktur', 'sort' => 1], 'active' => true],
                    ['id' => 999, 'code' => 'RS-999', 'name' => 'Direktur Rumah Sakit', 'parent_id' => 888, 'organization_id' => 999, 'organization_code' => 'RS-ORG', 'organization_name' => 'Rumah Sakit', 'level' => ['id' => 2, 'name' => 'Direktur RS', 'sort' => 2], 'active' => true],
                    ['id' => 777, 'code' => 'UA-777', 'name' => 'Kepala Unit A', 'parent_id' => 999, 'organization_id' => 777, 'organization_code' => 'UNIT-A', 'organization_name' => 'Unit Layanan A', 'level' => ['id' => 3, 'name' => 'Manager', 'sort' => 3], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => function () use (&$call) {
                $call++;
                if ($call === 1) {
                    return Http::response([
                        'data' => [
                            ['employee_id' => 1, 'employee_code' => 'DIR-RS-1', 'employee_name' => 'Direktur RS Pertama', 'position_id' => 999, 'position_name' => 'Direktur Rumah Sakit', 'organization_id' => 999, 'position_status' => 'OFFICIAL'],
                        ],
                        'meta' => ['last_page' => 1],
                    ], 200);
                }

                return Http::response([
                    'data' => [
                        ['employee_id' => 2, 'employee_code' => 'DIR-RS-2', 'employee_name' => 'Direktur RS Kedua', 'position_id' => 999, 'position_name' => 'Direktur Rumah Sakit', 'organization_id' => 999, 'position_status' => 'OFFICIAL'],
                    ],
                    'meta' => ['last_page' => 1],
                ], 200);
            },
        ]);

        $drafter = $this->makeMember('Drafter Unit A', ['organization_id' => 'UNIT-A', 'organization_code' => 'UNIT-A'], 'pengelolaan.draf-sop');
        $dirRs1 = $this->makeMember('Dir RS 1 Account', ['employee_code' => 'DIR-RS-1'], EnsurePageAccess::SOP_ESTABLISH);
        $dirRs2 = $this->makeMember('Dir RS 2 Account', ['employee_code' => 'DIR-RS-2'], EnsurePageAccess::SOP_ESTABLISH);

        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('establisher_ids', [$dirRs1->id]);

        // Second call immediately reflects live API change without caching.
        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('establisher_ids', [$dirRs2->id]);

        $this->assertSame(2, $call);
    }

    public function test_unmatched_master_data_approvers_return_auto_options_and_auto_provision_on_submit(): void
    {
        $this->fakeHospitalHierarchy();

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');

        // No local Reviewer or Establisher accounts exist yet — auto_reviewers / auto_establishers still populate with md:<code>.
        $route = $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('establisher_source', 'hierarchy')
            ->assertJsonPath('reviewer_ids', [])
            ->assertJsonPath('establisher_ids', [])
            ->assertJsonPath('auto_reviewers.0.value', 'md:CH-MR')
            ->assertJsonPath('auto_reviewers.1.value', 'md:VD-MED')
            ->assertJsonPath('auto_establishers.0.value', 'md:RS-DIR')
            ->json();

        $payload = [
            'draft_key' => 'draft-auto-provision',
            'visibility' => 'Public',
            'organization_id' => '1021163',
            'document' => [
                'title' => 'SOP Auto Provision Pejabat',
                'unit' => 'Medical Record',
                'definition' => 'Definisi.',
                'purpose' => 'Tujuan.',
                'policy' => 'Kebijakan.',
                'related' => 'Medical Record',
                'procedure' => ['ops' => [['insert' => "Langkah satu.\n"]]],
            ],
            'reviewers' => array_column($route['auto_reviewers'], 'value'),
            'establishers' => array_column($route['auto_establishers'], 'value'),
        ];

        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), $payload)
            ->assertOk()
            ->assertJsonStructure(['sop_id', 'version_id']);

        $chief = User::query()->where('employee_code', 'CH-MR')->first();
        $vdMed = User::query()->where('employee_code', 'VD-MED')->first();
        $dirRs = User::query()->where('employee_code', 'RS-DIR')->first();

        $this->assertNotNull($chief);
        $this->assertNotNull($vdMed);
        $this->assertNotNull($dirRs);
        $this->assertSame('Chief MR', $chief->name);
        $this->assertSame('Direktur RS', $dirRs->name);
        $this->assertTrue($chief->hasRole('Reviewer'));
        $this->assertTrue($vdMed->hasRole('Reviewer'));
        $this->assertTrue($dirRs->hasRole('Establisher'));

        $saved = json_decode((string) DB::table('sop_activities')->where('action', 'submitted')->value('changes'), true);
        $this->assertSame([$chief->id, $vdMed->id], $saved['reviewer_ids']);
        $this->assertSame([$dirRs->id], $saved['establisher_ids']);

        // Subsequent auto-approval lookup now matches the newly provisioned local accounts directly.
        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('reviewer_ids', [$chief->id, $vdMed->id])
            ->assertJsonPath('establisher_ids', [$dirRs->id]);
    }

    public function test_establisher_settings_table_overrides_default_hierarchy_establisher(): void
    {
        $this->fakeHospitalHierarchy();

        if (! Schema::hasTable('establisher_settings')) {
            Schema::create('establisher_settings', function ($table): void {
                $table->id();
                $table->integer('position_id');
                $table->string('position_code', 50);
                $table->string('position_name', 255);
                $table->integer('organization_id');
                $table->string('organization_code', 50);
                $table->string('organization_name', 255);
                $table->string('created_by', 100);
                $table->string('updated_by', 100)->nullable();
                $table->string('deleted_by', 100)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // Override establisher for ancestor org 58 (Medical) to Vice Director Medical (pos 114).
        DB::table('establisher_settings')->insert([
            'position_id' => 114,
            'position_code' => '1021100000',
            'position_name' => 'Vice Director Medical',
            'organization_id' => 58,
            'organization_code' => '10211',
            'organization_name' => 'Medical',
            'created_by' => 'sismen',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');

        $this->actingAs($drafter)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('establisher_source', 'settings')
            ->assertJsonCount(1, 'auto_reviewers')
            ->assertJsonPath('auto_reviewers.0.value', 'md:CH-MR')
            ->assertJsonCount(1, 'auto_establishers')
            ->assertJsonPath('auto_establishers.0.value', 'md:VD-MED')
            ->assertJsonPath('steps.1.type', 'establisher')
            ->assertJsonPath('steps.1.position_name', 'Vice Director Medical');
    }

    public function test_master_data_sync_users_command_imports_all_structure_holders_as_reviewers_and_establishers(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000', 'prefix_code' => 'DIR', 'name' => 'Direktorat Utama', 'parent_id' => null, 'active' => true],
                    ['id' => 37, 'code' => '1020', 'prefix_code' => 'OPS', 'name' => 'Operational', 'parent_id' => 1, 'active' => true],
                    ['id' => 51, 'code' => '1021', 'prefix_code' => 'RS', 'name' => 'Rumah Sakit', 'parent_id' => 37, 'active' => true],
                    ['id' => 58, 'code' => '10211', 'prefix_code' => 'MED', 'name' => 'Medical', 'parent_id' => 37, 'active' => true],
                    ['id' => 72, 'code' => '102116', 'prefix_code' => 'MRI', 'name' => 'Medical Record Installation', 'parent_id' => 58, 'active' => true],
                    ['id' => 75, 'code' => '1021163', 'prefix_code' => 'MR', 'name' => 'Medical Record', 'parent_id' => 72, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 1, 'code' => '1000000000', 'name' => 'Direktur', 'parent_id' => null, 'organization_id' => 1, 'organization_code' => '1000', 'organization_name' => 'Direktorat Utama', 'level' => ['id' => 7, 'name' => 'Direktur', 'sort' => 1], 'active' => true],
                    ['id' => 103, 'code' => '1021000000', 'name' => 'Direktur Rumah Sakit', 'parent_id' => 1, 'organization_id' => 51, 'organization_code' => '1021', 'organization_name' => 'Rumah Sakit', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 114, 'code' => '1021100000', 'name' => 'Vice Director Medical', 'parent_id' => 103, 'organization_id' => 58, 'organization_code' => '10211', 'organization_name' => 'Medical', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 151, 'code' => '1021160000', 'name' => 'Chief Medical Record Installation', 'parent_id' => 114, 'organization_id' => 72, 'organization_code' => '102116', 'organization_name' => 'Medical Record Installation', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                    ['id' => 154, 'code' => '1021163000', 'name' => 'Supervisor JKN Claim', 'parent_id' => 151, 'organization_id' => 75, 'organization_code' => '1021163', 'organization_name' => 'Medical Record', 'level' => ['id' => 3, 'name' => 'Supervisor / Ast. Manager', 'sort' => 5], 'active' => true],
                    ['id' => 155, 'code' => '1021163001', 'name' => 'Staff Rekam Medis', 'parent_id' => 154, 'organization_id' => 75, 'organization_code' => '1021163', 'organization_name' => 'Medical Record', 'level' => ['id' => 2, 'name' => 'Staff / Pelaksana', 'sort' => 6], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response([
                'data' => [
                    ['employee_id' => 1, 'employee_code' => 'PT-DIR', 'employee_name' => 'Direktur PT', 'position_id' => 1, 'position_name' => 'Direktur', 'organization_id' => 1, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 103, 'employee_code' => 'RS-DIR', 'employee_name' => 'Direktur RS', 'position_id' => 103, 'position_name' => 'Direktur Rumah Sakit', 'organization_id' => 51, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 114, 'employee_code' => 'VD-MED', 'employee_name' => 'VD Medical', 'position_id' => 114, 'position_name' => 'Vice Director Medical', 'organization_id' => 58, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 151, 'employee_code' => 'CH-MR', 'employee_name' => 'Chief MR', 'position_id' => 151, 'position_name' => 'Chief Medical Record Installation', 'organization_id' => 72, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 154, 'employee_code' => 'SPV-JKN', 'employee_name' => 'Supervisor JKN', 'position_id' => 154, 'position_name' => 'Supervisor JKN Claim', 'organization_id' => 75, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 155, 'employee_code' => 'STF-MR', 'employee_name' => 'Staff MR', 'position_id' => 155, 'position_name' => 'Staff Rekam Medis', 'organization_id' => 75, 'position_status' => 'OFFICIAL'],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        // Pre-seed RS-DIR with stale Reviewer role and SPV-JKN with stale Reviewer role to verify role cleanup.
        $reviewerRole = Role::findOrCreate('Reviewer', 'web');
        $staleDir = User::factory()->create(['employee_code' => 'RS-DIR', 'name' => 'Old Dir Name', 'is_active' => true]);
        $staleDir->assignRole($reviewerRole);
        $staleSpv = User::factory()->create(['employee_code' => 'SPV-JKN', 'name' => 'Supervisor JKN', 'is_active' => true]);
        $staleSpv->assignRole($reviewerRole);

        $this->artisan('master-data:sync', ['--users' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['employee_code' => 'CH-MR', 'name' => 'Chief MR', 'organization_code' => '102116']);
        $this->assertDatabaseHas('users', ['employee_code' => 'VD-MED', 'name' => 'VD Medical', 'organization_code' => '10211']);
        $this->assertDatabaseHas('users', ['employee_code' => 'RS-DIR', 'name' => 'Direktur RS', 'organization_code' => '1021']);
        $this->assertDatabaseHas('users', ['employee_code' => 'PT-DIR', 'name' => 'Direktur PT', 'organization_code' => '1000']);
        $this->assertDatabaseHas('users', ['employee_code' => 'SPV-JKN', 'name' => 'Supervisor JKN', 'organization_code' => '1021163']);
        $this->assertDatabaseHas('users', ['employee_code' => 'STF-MR', 'name' => 'Staff MR', 'organization_code' => '1021163']);

        $chief = User::query()->where('employee_code', 'CH-MR')->firstOrFail();
        $vdMed = User::query()->where('employee_code', 'VD-MED')->firstOrFail();
        $dirRs = User::query()->where('employee_code', 'RS-DIR')->firstOrFail();
        $dirPt = User::query()->where('employee_code', 'PT-DIR')->firstOrFail();
        $spv = User::query()->where('employee_code', 'SPV-JKN')->firstOrFail();
        $staff = User::query()->where('employee_code', 'STF-MR')->firstOrFail();

        $this->assertTrue($chief->hasRole('Reviewer'));
        $this->assertFalse($chief->hasRole('Establisher'));
        $this->assertTrue($vdMed->hasRole('Reviewer'));
        $this->assertTrue($dirRs->hasRole('Establisher'));
        $this->assertFalse($dirRs->hasRole('Reviewer'));
        $this->assertTrue($dirPt->hasRole('Establisher'));
        $this->assertFalse($spv->hasRole('Reviewer'));
        $this->assertFalse($spv->hasRole('Establisher'));
        $this->assertTrue($spv->hasRole('Drafter'));
        $this->assertFalse($staff->hasRole('Reviewer'));
        $this->assertFalse($staff->hasRole('Establisher'));
        $this->assertTrue($staff->hasRole('Drafter'));

        // Re-running sync is idempotent (no duplicate users).
        $countBefore = User::query()->count();
        $this->artisan('master-data:sync', ['--users' => true])
            ->assertSuccessful();
        $this->assertSame($countBefore, User::query()->count());

        // Logging in directly as Staff MR: skips Supervisor (level 5), auto-fills Manager/Chief -> VD as Reviewers and Direktur RS as Establisher!
        $this->actingAs($staff)
            ->getJson(route('pengelolaan.draf-sop.auto-approval'))
            ->assertOk()
            ->assertJsonPath('branch', 'rs')
            ->assertJsonPath('reviewer_ids', [$chief->id, $vdMed->id])
            ->assertJsonPath('establisher_ids', [$dirRs->id]);
    }

    public function test_external_master_data_tokens_reject_ineligible_roles_and_prevent_privilege_escalation(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 51, 'code' => '1021', 'prefix_code' => 'RS', 'name' => 'Rumah Sakit', 'parent_id' => null, 'active' => true],
                    ['id' => 72, 'code' => '102116', 'prefix_code' => 'MRI', 'name' => 'Medical Record Installation', 'parent_id' => 51, 'active' => true],
                    ['id' => 75, 'code' => '1021163', 'prefix_code' => 'MR', 'name' => 'Medical Record', 'parent_id' => 72, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 103, 'code' => '1021000000', 'name' => 'Direktur Rumah Sakit', 'parent_id' => null, 'organization_id' => 51, 'organization_code' => '1021', 'organization_name' => 'Rumah Sakit', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 151, 'code' => '1021160000', 'name' => 'Chief Medical Record Installation', 'parent_id' => 103, 'organization_id' => 72, 'organization_code' => '102116', 'organization_name' => 'Medical Record Installation', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                    ['id' => 154, 'code' => '1021163000', 'name' => 'Supervisor JKN Claim', 'parent_id' => 151, 'organization_id' => 75, 'organization_code' => '1021163', 'organization_name' => 'Medical Record', 'level' => ['id' => 3, 'name' => 'Supervisor / Ast. Manager', 'sort' => 5], 'active' => true],
                    ['id' => 155, 'code' => '1021163001', 'name' => 'Staff Rekam Medis', 'parent_id' => 154, 'organization_id' => 75, 'organization_code' => '1021163', 'organization_name' => 'Medical Record', 'level' => ['id' => 2, 'name' => 'Staff / Pelaksana', 'sort' => 6], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response([
                'data' => [
                    ['employee_id' => 103, 'employee_code' => 'RS-DIR', 'employee_name' => 'Direktur RS', 'position_id' => 103, 'position_name' => 'Direktur Rumah Sakit', 'organization_id' => 51, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 151, 'employee_code' => 'CH-MR', 'employee_name' => 'Chief MR', 'position_id' => 151, 'position_name' => 'Chief Medical Record Installation', 'organization_id' => 72, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 154, 'employee_code' => 'SPV-JKN', 'employee_name' => 'Supervisor JKN', 'position_id' => 154, 'position_name' => 'Supervisor JKN Claim', 'organization_id' => 75, 'position_status' => 'OFFICIAL'],
                    ['employee_id' => 155, 'employee_code' => 'STF-MR', 'employee_name' => 'Staff MR', 'position_id' => 155, 'position_name' => 'Staff Rekam Medis', 'organization_id' => 75, 'position_status' => 'OFFICIAL'],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
        ]);

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');
        $existingStaff = $this->makeMember('Staff MR', ['employee_code' => 'STF-MR', 'organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');
        $existingChief = $this->makeMember('Chief MR', ['employee_code' => 'CH-MR', 'organization_id' => '102116', 'organization_code' => '102116'], EnsurePageAccess::SOP_REVIEW, 'pengelolaan.draf-sop');

        $basePayload = static fn (string $key, array $reviewers, array $establishers): array => [
            'draft_key' => $key,
            'visibility' => 'Public',
            'organization_id' => '1021163',
            'document' => [
                'title' => 'SOP Uji Keamanan',
                'unit' => 'Medical Record',
                'definition' => 'Definisi.',
                'purpose' => 'Tujuan.',
                'policy' => 'Kebijakan.',
                'related' => 'Medical Record',
                'procedure' => ['ops' => [['insert' => "Langkah satu.\n"]]],
            ],
            'reviewers' => $reviewers,
            'establishers' => $establishers,
        ];

        // Staff cannot be escalated to Establisher via md: token.
        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), $basePayload('sec-1', ['md:CH-MR'], ['md:STF-MR']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['establishers']);
        $this->assertFalse($existingStaff->fresh()->hasRole('Establisher'));

        // Reviewer (Chief) cannot be escalated to Establisher via md: token.
        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), $basePayload('sec-2', [$existingChief->id], ['md:CH-MR']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['establishers']);
        $this->assertFalse($existingChief->fresh()->hasRole('Establisher'));

        // Supervisor (level 5) cannot be auto-provisioned as Reviewer.
        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), $basePayload('sec-3', ['md:SPV-JKN'], ['md:RS-DIR']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reviewers']);
        $this->assertDatabaseMissing('users', ['employee_code' => 'SPV-JKN']);

        // Establisher position (Direktur RS) cannot be assigned as Reviewer.
        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), $basePayload('sec-4', ['md:RS-DIR'], ['md:RS-DIR']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reviewers']);
        $this->assertDatabaseMissing('users', ['employee_code' => 'RS-DIR']);

        // Non-existent employee code is rejected with clear validation error.
        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), $basePayload('sec-5', ['md:UNKNOWN-999'], ['md:RS-DIR']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reviewers']);

        // Self-assignment via md: token matching actor's own employee_code is rejected.
        $this->actingAs($existingChief)
            ->postJson(route('sop.submissions.store'), [
                ...$basePayload('sec-6', ['md:CH-MR'], ['md:RS-DIR']),
                'organization_id' => '102116',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reviewers']);
    }

    public function test_external_master_data_submission_fetches_hierarchy_once(): void
    {
        $employeePositionFetches = 0;
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 51, 'code' => '1021', 'prefix_code' => 'RS', 'name' => 'Rumah Sakit', 'parent_id' => null, 'active' => true],
                    ['id' => 72, 'code' => '102116', 'prefix_code' => 'MRI', 'name' => 'Medical Record Installation', 'parent_id' => 51, 'active' => true],
                    ['id' => 75, 'code' => '1021163', 'prefix_code' => 'MR', 'name' => 'Medical Record', 'parent_id' => 72, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'data' => [
                    ['id' => 103, 'code' => '1021000000', 'name' => 'Direktur Rumah Sakit', 'parent_id' => null, 'organization_id' => 51, 'organization_code' => '1021', 'organization_name' => 'Rumah Sakit', 'level' => ['id' => 5, 'name' => 'VD / VP / Direktur RS', 'sort' => 3], 'active' => true],
                    ['id' => 151, 'code' => '1021160000', 'name' => 'Chief Medical Record Installation', 'parent_id' => 103, 'organization_id' => 72, 'organization_code' => '102116', 'organization_name' => 'Medical Record Installation', 'level' => ['id' => 4, 'name' => 'Manager / Chief', 'sort' => 4], 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => function () use (&$employeePositionFetches) {
                $employeePositionFetches++;

                return Http::response([
                    'data' => [
                        ['employee_id' => 103, 'employee_code' => 'RS-DIR', 'employee_name' => 'Direktur RS', 'position_id' => 103, 'position_name' => 'Direktur Rumah Sakit', 'organization_id' => 51, 'position_status' => 'OFFICIAL'],
                        ['employee_id' => 151, 'employee_code' => 'CH-MR', 'employee_name' => 'Chief MR', 'position_id' => 151, 'position_name' => 'Chief Medical Record Installation', 'organization_id' => 72, 'position_status' => 'OFFICIAL'],
                    ],
                    'meta' => ['last_page' => 1],
                ], 200);
            },
        ]);

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');

        $payload = [
            'draft_key' => 'draft-single-fetch',
            'visibility' => 'Public',
            'organization_id' => '1021163',
            'document' => [
                'title' => 'SOP Single Fetch',
                'unit' => 'Medical Record',
                'definition' => 'Definisi.',
                'purpose' => 'Tujuan.',
                'policy' => 'Kebijakan.',
                'related' => 'Medical Record',
                'procedure' => ['ops' => [['insert' => "Langkah satu.\n"]]],
            ],
            'reviewers' => ['md:CH-MR'],
            'establishers' => ['md:RS-DIR'],
        ];

        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), $payload)
            ->assertOk();

        // Both reviewers and establishers used md: tokens, yet the hierarchy was fetched only once.
        $this->assertSame(1, $employeePositionFetches);
    }

    public function test_external_master_data_submission_returns_422_when_api_is_unavailable(): void
    {
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response([
                'data' => [
                    ['id' => 75, 'code' => '1021163', 'prefix_code' => 'MR', 'name' => 'Medical Record', 'parent_id' => null, 'active' => true],
                ],
                'meta' => ['last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response(['message' => 'Service unavailable'], 503),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response(['message' => 'Service unavailable'], 503),
        ]);

        $drafter = $this->makeMember('Drafter MR', ['organization_id' => '1021163', 'organization_code' => '1021163'], 'pengelolaan.draf-sop');

        $this->actingAs($drafter)
            ->postJson(route('sop.submissions.store'), [
                'draft_key' => 'draft-outage-check',
                'visibility' => 'Public',
                'organization_id' => '1021163',
                'document' => [
                    'title' => 'SOP Outage Check',
                    'unit' => 'Medical Record',
                    'definition' => 'Definisi.',
                    'purpose' => 'Tujuan.',
                    'policy' => 'Kebijakan.',
                    'related' => 'Medical Record',
                    'procedure' => ['ops' => [['insert' => "Langkah satu.\n"]]],
                ],
                'reviewers' => ['md:CH-MR'],
                'establishers' => ['md:RS-DIR'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reviewers']);
    }

    public function test_master_data_sync_users_applies_establisher_settings_override(): void
    {
        $this->fakeHospitalHierarchy();

        if (! Schema::hasTable('establisher_settings')) {
            Schema::create('establisher_settings', function ($table): void {
                $table->id();
                $table->integer('position_id');
                $table->string('position_code', 50);
                $table->string('position_name', 255);
                $table->integer('organization_id');
                $table->string('organization_code', 50);
                $table->string('organization_name', 255);
                $table->string('created_by', 100);
                $table->string('updated_by', 100)->nullable();
                $table->string('deleted_by', 100)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        DB::table('establisher_settings')->insert([
            'position_id' => 114,
            'position_code' => '1021100000',
            'position_name' => 'Vice Director Medical',
            'organization_id' => 58,
            'organization_code' => '10211',
            'organization_name' => 'Medical',
            'created_by' => 'sismen',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $reviewerRole = Role::findOrCreate('Reviewer', 'web');
        $staleVd = User::factory()->create([
            'username' => 'VD-MED',
            'employee_code' => 'VD-MED',
            'name' => 'VD Medical',
            'is_active' => true,
        ]);
        $staleVd->assignRole($reviewerRole);

        $this->artisan('master-data:sync', ['--users' => true])
            ->assertSuccessful();

        $vd = User::query()->where('employee_code', 'VD-MED')->firstOrFail();
        $this->assertTrue($vd->hasRole('Establisher'));
        $this->assertFalse($vd->hasRole('Reviewer'));
    }
}
