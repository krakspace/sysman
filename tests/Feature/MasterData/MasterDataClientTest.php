<?php

namespace Tests\Feature\MasterData;

use App\Services\MasterData\MasterDataCatalog;
use App\Services\MasterData\MasterDataClient;
use App\Services\Sop\SopQueries;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class MasterDataClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(MasterDataCatalog::ORGANIZATIONS_CACHE_KEY);
        Http::preventStrayRequests();
        config([
            'services.master_data.base_url' => 'https://master.example.test/api/v1/master-data',
            'services.master_data.client_id' => 'test-client-id',
            'services.master_data.client_secret' => 'test-client-secret',
            'services.master_data.timeout' => 10,
            'services.master_data.ssl_verify' => true,
        ]);
    }

    public function test_client_sends_auth_headers_and_paginates_all_organizations(): void
    {
        Http::fake(function (Request $request) {
            if ((int) ($request['page'] ?? 1) === 2) {
                return Http::response([
                    'success' => true,
                    'message' => 'Daftar data berhasil diambil.',
                    'data' => [
                        ['id' => 2, 'code' => '1010', 'name' => 'Divisi Teknologi Informasi'],
                    ],
                    'meta' => ['current_page' => 2, 'per_page' => 1, 'total' => 2, 'last_page' => 2],
                    'links' => [],
                ]);
            }

            return Http::response([
                'success' => true,
                'message' => 'Daftar data berhasil diambil.',
                'data' => [
                    ['id' => 1, 'code' => '1000', 'name' => 'Direktorat Utama'],
                ],
                'meta' => ['current_page' => 1, 'per_page' => 1, 'total' => 2, 'last_page' => 2],
                'links' => [],
            ]);
        });

        $items = app(MasterDataClient::class)->all('organizations', ['active' => 1], perPage: 1);

        $this->assertCount(2, $items);
        $this->assertSame(['1000', '1010'], array_column($items, 'code'));
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Client-Id', 'test-client-id')
            && $request->hasHeader('X-Client-Secret', 'test-client-secret')
            && $request->hasHeader('Accept', 'application/json'));
    }

    public function test_find_returns_null_on_not_found_and_position_holders_returns_active_and_history(): void
    {
        Http::fake([
            'master.example.test/api/v1/master-data/employees/999' => Http::response(['message' => 'Not found'], 404),
            'master.example.test/api/v1/master-data/positions/10/holders' => Http::response([
                'success' => true,
                'message' => 'OK',
                'data' => [
                    'active' => [['employee_id' => 9, 'employee_name' => 'Nita']],
                    'history' => [['employee_id' => 4, 'employee_name' => 'Budi']],
                ],
            ]),
        ]);

        $client = app(MasterDataClient::class);

        $this->assertNull($client->employee(999));
        $holders = $client->positionHolders(10);
        $this->assertSame('Nita', $holders['active'][0]['employee_name']);
        $this->assertSame('Budi', $holders['history'][0]['employee_name']);
    }

    public function test_sync_command_caches_organizations_without_hardcoded_config(): void
    {
        $this->assertSame([], SopQueries::organizationNames());

        Http::fake([
            'master.example.test/api/v1/master-data/organizations*' => Http::response([
                'success' => true,
                'message' => 'Daftar data berhasil diambil.',
                'data' => [
                    ['id' => 1, 'code' => '1000', 'name' => 'Direktorat Utama'],
                    ['id' => 2, 'code' => '1020', 'name' => 'Quality Assurance'],
                ],
                'meta' => ['current_page' => 1, 'per_page' => 100, 'total' => 2, 'last_page' => 1],
                'links' => [],
            ]),
        ]);

        $this->artisan('master-data:sync')
            ->expectsOutputToContain('2 organisasi aktif')
            ->assertExitCode(0);

        $this->assertSame([
            '1000' => 'Direktorat Utama',
            '1020' => 'Quality Assurance',
        ], SopQueries::organizationNames());
    }

    public function test_check_command_reports_all_resources_and_fails_gracefully_when_unconfigured(): void
    {
        Http::fake([
            'master.example.test/api/v1/master-data/*' => Http::response([
                'success' => true,
                'message' => 'Daftar data berhasil diambil.',
                'data' => [['id' => 1]],
                'meta' => ['current_page' => 1, 'per_page' => 1, 'total' => 5, 'last_page' => 5],
                'links' => [],
            ]),
        ]);

        $this->artisan('master-data:sync', ['--check' => true])->assertExitCode(0);
        Http::assertSentCount(7);

        config(['services.master_data.client_secret' => '']);
        $this->artisan('master-data:sync', ['--check' => true])->assertExitCode(1);
        $this->expectException(RuntimeException::class);
        app(MasterDataClient::class)->organizations();
    }
}
