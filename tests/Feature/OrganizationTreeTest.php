<?php

namespace Tests\Feature;

use App\Http\Controllers\User\UserImpersonationController;
use App\Http\Middleware\EnsurePageAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrganizationTreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('services.master_v2', [
            'base_url' => 'https://dev.rskm.id/master_v2/api',
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'timeout' => 10,
            'cache_ttl' => 300,
        ]);
    }

    public function test_guest_is_redirected_to_login_on_all_organization_tree_routes(): void
    {
        $this->get(route('administrasi.struktur-organisasi'))->assertRedirect(route('account.login'));
        $this->getJson(route('administrasi.struktur-organisasi.data'))->assertUnauthorized();
        $this->getJson(route('administrasi.struktur-organisasi.positions', 1))->assertUnauthorized();
    }

    public function test_regular_user_is_forbidden_and_cannot_see_sidebar_item(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user, 'web');

        $this->get(route('administrasi.struktur-organisasi'))->assertForbidden();
        $this->getJson(route('administrasi.struktur-organisasi.data'))->assertForbidden();
        $this->getJson(route('administrasi.struktur-organisasi.positions', 1))->assertForbidden();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeText('Struktur Organisasi');

        $allUserPages = array_merge(...array_values(EnsurePageAccess::userPages()));
        $this->assertNotContains('administrasi.struktur-organisasi', $allUserPages);
    }

    public function test_impersonating_super_admin_is_forbidden_on_all_routes(): void
    {
        $this->authenticateSuperAdmin();

        $this->withSession([UserImpersonationController::SESSION_KEY => 'original-admin-id'])
            ->get(route('administrasi.struktur-organisasi'))
            ->assertForbidden();

        $this->withSession([UserImpersonationController::SESSION_KEY => 'original-admin-id'])
            ->getJson(route('administrasi.struktur-organisasi.data'))
            ->assertForbidden();

        $this->withSession([UserImpersonationController::SESSION_KEY => 'original-admin-id'])
            ->getJson(route('administrasi.struktur-organisasi.positions', 1))
            ->assertForbidden();
    }

    public function test_super_admin_page_renders_without_calling_external_api(): void
    {
        Http::fake();
        $this->authenticateSuperAdmin();

        $response = $this->get(route('administrasi.struktur-organisasi'));

        $response->assertOk()
            ->assertSeeText('Struktur Organisasi')
            ->assertSeeHtml('data-org-tree')
            ->assertSeeHtml('data-data-url="'.route('administrasi.struktur-organisasi.data').'"')
            ->assertSeeHtmlInOrder([
                'aria-label="Breadcrumb"',
                '<span>Administrasi</span>',
                '<span aria-current="page">Struktur Organisasi</span>',
            ]);

        Http::assertNothingSent();
    }

    public function test_super_admin_fetches_paginated_organization_tree_live_on_every_request_without_caching(): void
    {
        $this->authenticateSuperAdmin();

        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => function (Request $request) {
                $page = (int) ($request->data()['page'] ?? 1);

                if ($page === 1) {
                    return Http::response([
                        'success' => true,
                        'data' => [
                            [
                                'id' => 1,
                                'code' => '1000',
                                'prefix_code' => 'DIR',
                                'name' => 'Direktorat Utama',
                                'parent_id' => null,
                                'asset_control_center' => false,
                                'ticket_control_center' => false,
                                'is_finance' => false,
                                'is_procurement' => false,
                                'kpi_perspective' => true,
                                'active' => true,
                            ],
                            [
                                'id' => 2,
                                'code' => '10001',
                                'prefix_code' => 'IT',
                                'name' => 'Teknologi Informasi',
                                'parent_id' => 1,
                                'asset_control_center' => true,
                                'ticket_control_center' => true,
                                'is_finance' => false,
                                'is_procurement' => false,
                                'kpi_perspective' => false,
                                'active' => true,
                            ],
                        ],
                        'meta' => ['current_page' => 1, 'per_page' => 100, 'total' => 4, 'last_page' => 2],
                        'links' => ['next' => 'https://dev.rskm.id/api/v1/master-data/organizations?page=2'],
                    ], 200);
                }

                return Http::response([
                    'success' => true,
                    'data' => [
                        [
                            'id' => 3,
                            'code' => '100011',
                            'prefix_code' => 'DEV',
                            'name' => 'Pengembangan Sistem',
                            'parent_id' => 2,
                            'asset_control_center' => false,
                            'ticket_control_center' => false,
                            'is_finance' => false,
                            'is_procurement' => false,
                            'kpi_perspective' => false,
                            'active' => false,
                        ],
                        [
                            'id' => 99,
                            'code' => '9000',
                            'prefix_code' => 'ORP',
                            'name' => 'Unit Induk Terpisah',
                            'parent_id' => 999,
                            'asset_control_center' => false,
                            'ticket_control_center' => false,
                            'is_finance' => true,
                            'is_procurement' => false,
                            'kpi_perspective' => false,
                            'active' => true,
                        ],
                    ],
                    'meta' => ['current_page' => 2, 'per_page' => 100, 'total' => 4, 'last_page' => 2],
                    'links' => ['next' => null],
                ], 200);
            },
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => function (Request $request) {
                $page = (int) ($request->data()['page'] ?? 1);

                if ($page === 1) {
                    return Http::response([
                        'success' => true,
                        'data' => [
                            [
                                'id' => 101,
                                'employee_id' => 501,
                                'employee_code' => '3000019',
                                'employee_name' => 'HENDRA WIJAYA',
                                'position_id' => 1,
                                'position_name' => 'Direktur',
                                'organization_id' => 1,
                                'position_status' => 'OFFICIAL',
                                'start_date' => '2024-01-01',
                            ],
                            [
                                'id' => 102,
                                'employee_id' => null,
                                'employee_code' => '',
                                'employee_name' => '',
                                'position_id' => 107,
                                'position_name' => 'Corrupted Row',
                                'organization_id' => 2,
                                'position_status' => 'OFFICIAL',
                            ],
                        ],
                        'meta' => ['current_page' => 1, 'per_page' => 100, 'total' => 3, 'last_page' => 2],
                    ], 200);
                }

                return Http::response([
                    'success' => true,
                    'data' => [
                        [
                            'id' => 103,
                            'employee_id' => 502,
                            'employee_code' => '1000200',
                            'employee_name' => 'DEWI SARTIKA',
                            'position_id' => 3,
                            'position_name' => 'Developer',
                            'organization_id' => 3,
                            'position_status' => 'OFFICIAL',
                            'start_date' => '2025-01-01',
                        ],
                    ],
                    'meta' => ['current_page' => 2, 'per_page' => 100, 'total' => 3, 'last_page' => 2],
                ], 200);
            },
        ]);

        $response = $this->getJson(route('administrasi.struktur-organisasi.data'));

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('summary.total_units', 4)
            ->assertJsonPath('summary.active_units', 3)
            ->assertJsonPath('summary.inactive_units', 1)
            ->assertJsonPath('summary.total_active_users', 2)
            ->assertJsonPath('summary.root_count', 2)
            ->assertJsonPath('summary.max_depth', 3)
            ->assertJsonPath('summary.asset_control_centers', 1)
            ->assertJsonPath('summary.ticket_control_centers', 1)
            ->assertJsonPath('summary.finance_units', 1)
            ->assertJsonPath('roots.0.id', 1)
            ->assertJsonPath('roots.0.descendant_count', 2)
            ->assertJsonPath('roots.0.active_user_count', 1)
            ->assertJsonPath('roots.0.descendant_user_count', 1)
            ->assertJsonPath('roots.0.total_user_count', 2)
            ->assertJsonPath('roots.0.active_users.0.employee_name', 'HENDRA WIJAYA')
            ->assertJsonPath('roots.0.children.0.id', 2)
            ->assertJsonPath('roots.0.children.0.depth', 2)
            ->assertJsonPath('roots.0.children.0.active_user_count', 0)
            ->assertJsonPath('roots.0.children.0.descendant_user_count', 1)
            ->assertJsonPath('roots.0.children.0.children.0.id', 3)
            ->assertJsonPath('roots.0.children.0.children.0.depth', 3)
            ->assertJsonPath('roots.0.children.0.children.0.active_users.0.employee_name', 'DEWI SARTIKA')
            ->assertJsonPath('roots.1.id', 99);

        Http::assertSentCount(4);
        Http::assertSent(function (Request $request): bool {
            return $request->hasHeader('X-Client-Id', 'test-client-id')
                && $request->hasHeader('X-Client-Secret', 'test-client-secret')
                && str_starts_with($request->url(), 'https://dev.rskm.id/master_v2/api/v1/master-data/organizations');
        });
        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), 'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions')
                && ($request->data()['status'] ?? null) === 'active';
        });

        // Second request pulls live from the API again (no cache/DB storage).
        $this->getJson(route('administrasi.struktur-organisasi.data'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSentCount(8);

        // Refresh also pulls live from the API again.
        $this->getJson(route('administrasi.struktur-organisasi.data', ['refresh' => 1]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSentCount(12);
    }

    public function test_missing_credentials_and_upstream_errors_return_graceful_json(): void
    {
        $this->authenticateSuperAdmin();

        config()->set('services.master_v2.client_id', '');
        $this->getJson(route('administrasi.struktur-organisasi.data'))
            ->assertStatus(503)
            ->assertJsonStructure(['message']);

        config()->set('services.master_v2.client_id', 'bad-id');
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response(['error' => 'Unauthorized'], 401),
        ]);

        $this->getJson(route('administrasi.struktur-organisasi.data'))
            ->assertStatus(502)
            ->assertJsonStructure(['message']);

        Cache::flush();
        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/organizations*' => Http::response(['error' => 'Server error'], 500),
        ]);

        $this->getJson(route('administrasi.struktur-organisasi.data'))
            ->assertStatus(502)
            ->assertJsonStructure(['message']);
    }

    public function test_super_admin_fetches_positions_merged_with_active_holders(): void
    {
        $this->authenticateSuperAdmin();

        Http::fake([
            'https://dev.rskm.id/master_v2/api/v1/master-data/positions*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'id' => 10,
                        'code' => '1000000000',
                        'name' => 'Direktur',
                        'level' => ['id' => 7, 'name' => 'Direktur', 'sort' => 1],
                        'max_employee' => 1,
                    ],
                    [
                        'id' => 11,
                        'code' => '1000010000',
                        'name' => 'Staff Direktur',
                        'level' => ['id' => 2, 'name' => 'Pelaksana', 'sort' => 6],
                        'max_employee' => 1,
                    ],
                ],
                'meta' => ['current_page' => 1, 'per_page' => 100, 'total' => 2, 'last_page' => 1],
            ], 200),
            'https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'id' => 533,
                        'employee_id' => 533,
                        'employee_code' => '3000019',
                        'employee_name' => 'YAN EKA ASMANDHA',
                        'position_id' => 10,
                        'position_name' => 'Direktur',
                        'position_status' => 'OFFICIAL',
                        'start_date' => '2024-01-01',
                    ],
                ],
                'meta' => ['current_page' => 1, 'per_page' => 100, 'total' => 1, 'last_page' => 1],
            ], 200),
        ]);

        $this->getJson(route('administrasi.struktur-organisasi.positions', 1))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('organization_id', 1)
            ->assertJsonPath('total_positions', 2)
            ->assertJsonPath('total_holders', 1)
            ->assertJsonPath('positions.0.id', 10)
            ->assertJsonPath('positions.0.level_name', 'Direktur')
            ->assertJsonPath('positions.0.holders.0.employee_name', 'YAN EKA ASMANDHA')
            ->assertJsonPath('positions.1.id', 11)
            ->assertJsonPath('positions.1.holders', []);

        Http::assertSentCount(2);

        // Second request pulls live from the API again without caching.
        $this->getJson(route('administrasi.struktur-organisasi.positions', 1))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSentCount(4);

        Http::assertSent(function (Request $request): bool {
            return str_contains($request->url(), '/v1/master-data/positions')
                && ($request->data()['status'] ?? null) === 'active'
                && (int) ($request->data()['organization_id'] ?? 0) === 1
                && $request->hasHeader('X-Client-Id', 'test-client-id')
                && $request->hasHeader('X-Client-Secret', 'test-client-secret');
        });
        Http::assertSent(function (Request $request): bool {
            return str_contains($request->url(), '/v1/master-data/employee-positions')
                && ($request->data()['status'] ?? null) === 'active'
                && (int) ($request->data()['organization_id'] ?? 0) === 1;
        });
    }
}
