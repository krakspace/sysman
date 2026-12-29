<?php

namespace App\Services\MasterData;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class MasterDataClient
{
    private const MAX_PAGES = 50;

    private const PER_PAGE = 100;

    private const TREE_CACHE_KEY = 'master_v2.organizations.tree.v2';

    private const APPROVAL_HIERARCHY_CACHE_KEY = 'master_v2.approval_hierarchy.v1';

    private string $baseUrl;

    private string $clientId;

    private string $clientSecret;

    private int $timeout;

    private int $cacheTtl;

    private bool $sslVerify;

    public function __construct()
    {
        $config = config('services.master_v2', []);
        $this->baseUrl = rtrim((string) ($config['base_url'] ?? 'https://dev.rskm.id/master_v2/api'), '/');
        $this->clientId = trim((string) ($config['client_id'] ?? ''));
        $this->clientSecret = trim((string) ($config['client_secret'] ?? ''));
        $this->timeout = max(1, (int) ($config['timeout'] ?? 15));
        $this->cacheTtl = max(1, (int) ($config['cache_ttl'] ?? 300));
        $this->sslVerify = (bool) ($config['ssl_verify'] ?? true);
    }

    public function isConfigured(): bool
    {
        $settings = $this->restSettings();

        return filled($settings['base_url'] ?? null)
            && filled($settings['client_id'] ?? null)
            && filled($settings['client_secret'] ?? null);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function paginate(string $resource, array $query = []): array
    {
        $payload = $this->restRequest()
            ->get($this->path($resource), array_filter($query, fn (mixed $value): bool => $value !== null))
            ->throw()
            ->json();

        return [
            'data' => is_array($payload['data'] ?? null) ? array_values($payload['data']) : [],
            'meta' => is_array($payload['meta'] ?? null) ? $payload['meta'] : [],
            'links' => is_array($payload['links'] ?? null) ? $payload['links'] : [],
        ];
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return list<array<string, mixed>>
     */
    public function all(string $resource, array $query = [], int $perPage = self::PER_PAGE): array
    {
        $items = [];
        $page = 1;

        while ($page <= self::MAX_PAGES) {
            $result = $this->paginate($resource, [...$query, 'per_page' => $perPage, 'page' => $page]);
            $items = [...$items, ...$result['data']];

            $lastPage = (int) ($result['meta']['last_page'] ?? $page);
            if ($page >= $lastPage || $result['data'] === []) {
                break;
            }

            $page++;
        }

        return $items;
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>|null
     */
    public function find(string $resource, int $id, array $query = []): ?array
    {
        $response = $this->restRequest()
            ->get($this->path($resource).'/'.$id, array_filter($query, fn (mixed $value): bool => $value !== null));

        if ($response->notFound()) {
            return null;
        }

        $data = $response->throw()->json('data');

        return is_array($data) ? $data : null;
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function organizations(array $query = []): array
    {
        return $this->paginate('organizations', $query);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function organization(int $id): ?array
    {
        return $this->find('organizations', $id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function organizationDescendants(int $id): array
    {
        return $this->listEndpoint('organizations/'.$id.'/descendants');
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function employees(array $query = []): array
    {
        return $this->paginate('employees', $query);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function employee(int $id): ?array
    {
        return $this->find('employees', $id);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function positions(array $query = []): array
    {
        return $this->paginate('positions', $query);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function position(int $id): ?array
    {
        return $this->find('positions', $id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function positionDescendants(int $id): array
    {
        return $this->listEndpoint('positions/'.$id.'/descendants');
    }

    /**
     * @return array{active: list<array<string, mixed>>, history: list<array<string, mixed>>}
     */
    public function positionHolders(int $id): array
    {
        $data = $this->restRequest()
            ->get($this->path('positions/'.$id.'/holders'))
            ->throw()
            ->json('data');

        return [
            'active' => is_array($data['active'] ?? null) ? array_values($data['active']) : [],
            'history' => is_array($data['history'] ?? null) ? array_values($data['history']) : [],
        ];
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function employeePositions(array $query = []): array
    {
        return $this->paginate('employee-positions', $query);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function employeePosition(int $id): ?array
    {
        return $this->find('employee-positions', $id);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function levels(array $query = []): array
    {
        return $this->paginate('levels', $query);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function level(int $id): ?array
    {
        return $this->find('levels', $id);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function companies(array $query = []): array
    {
        return $this->paginate('companies', $query);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function company(int $id): ?array
    {
        return $this->find('companies', $id);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>, links: array<string, mixed>}
     */
    public function locations(array $query = []): array
    {
        return $this->paginate('locations', $query);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function location(int $id): ?array
    {
        return $this->find('locations', $id);
    }

    /**
     * Fetch and cache the complete hierarchical organization tree from Master-Data-v2.
     *
     * @return array{roots: list<array<string, mixed>>, summary: array<string, int>, fetched_at: string}
     */
    public function getOrganizationTree(bool $forceRefresh = false): array
    {
        $this->ensureConfigured();

        if ($forceRefresh) {
            Cache::forget(self::TREE_CACHE_KEY);
        }

        return Cache::remember(self::TREE_CACHE_KEY, $this->cacheTtl, function (): array {
            $items = $this->fetchAllOrganizations();
            $usersByOrg = $this->fetchAllActiveEmployeePositions();

            return $this->buildTree($items, $usersByOrg);
        });
    }

    /**
     * Fetch and cache organizations, active positions, and active holders
     * for automatic hierarchical approval route resolution.
     *
     * @return array{
     *     organizations: list<array<string, mixed>>,
     *     positions: list<array<string, mixed>>,
     *     holders_by_position: array<int, list<array<string, mixed>>>,
     *     holders_by_employee_code: array<string, list<array<string, mixed>>>
     * }
     */
    public function getApprovalHierarchy(bool $forceRefresh = false): array
    {
        $this->ensureConfigured();

        if ($forceRefresh) {
            Cache::forget(self::APPROVAL_HIERARCHY_CACHE_KEY);
        }

        return Cache::remember(self::APPROVAL_HIERARCHY_CACHE_KEY, $this->cacheTtl, function (): array {
            $rawOrgs = $this->fetchAllOrganizations();
            $positions = $this->fetchAllActivePositions();
            $usersByOrg = $this->fetchAllActiveEmployeePositions();

            $organizations = [];
            foreach ($rawOrgs as $raw) {
                if (! isset($raw['id'])) {
                    continue;
                }
                $id = (int) $raw['id'];
                $parentId = isset($raw['parent_id']) && $raw['parent_id'] !== '' ? (int) $raw['parent_id'] : null;
                $organizations[] = [
                    'id' => $id,
                    'code' => trim((string) ($raw['code'] ?? '')),
                    'prefix_code' => isset($raw['prefix_code']) && trim((string) $raw['prefix_code']) !== ''
                        ? trim((string) $raw['prefix_code'])
                        : null,
                    'name' => trim((string) ($raw['name'] ?? '')),
                    'parent_id' => $parentId === $id ? null : $parentId,
                    'active' => (bool) ($raw['active'] ?? true),
                ];
            }

            $holdersByPosition = [];
            $holdersByEmployeeCode = [];
            foreach ($usersByOrg as $orgId => $users) {
                foreach ($users as $user) {
                    $holder = $user + ['organization_id' => (int) $orgId];
                    $positionId = (int) ($user['position_id'] ?? 0);
                    if ($positionId > 0) {
                        $holdersByPosition[$positionId][] = $holder;
                    }
                    $empCode = strtoupper(trim((string) ($user['employee_code'] ?? '')));
                    if ($empCode !== '') {
                        $holdersByEmployeeCode[$empCode][] = $holder;
                    }
                }
            }

            return [
                'organizations' => $organizations,
                'positions' => $positions,
                'holders_by_position' => $holdersByPosition,
                'holders_by_employee_code' => $holdersByEmployeeCode,
            ];
        });
    }

    /**
     * Fetch active positions and active employee holders for a specific organization.
     *
     * @return array{
     *     organization_id: int,
     *     positions: list<array<string, mixed>>,
     *     unmatched_holders: list<array<string, mixed>>,
     *     total_positions: int,
     *     total_holders: int
     * }
     */
    public function getOrganizationPositions(int $organizationId, bool $forceRefresh = false): array
    {
        $this->ensureConfigured();

        $cacheKey = "master_v2.org.{$organizationId}.positions";
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, $this->cacheTtl, function () use ($organizationId): array {
            $headers = $this->headers();
            $positionsUrl = $this->baseUrl.'/v1/master-data/positions';
            $holdersUrl = $this->baseUrl.'/v1/master-data/employee-positions';
            $query = [
                'organization_id' => $organizationId,
                'status' => 'active',
                'per_page' => self::PER_PAGE,
            ];

            try {
                $responses = Http::pool(fn (Pool $pool): array => [
                    $pool->as('positions')
                        ->acceptJson()
                        ->timeout($this->timeout)
                        ->withOptions(['verify' => $this->sslVerify])
                        ->withHeaders($headers)
                        ->get($positionsUrl, $query),
                    $pool->as('holders')
                        ->acceptJson()
                        ->timeout($this->timeout)
                        ->withOptions(['verify' => $this->sslVerify])
                        ->withHeaders($headers)
                        ->get($holdersUrl, $query),
                ]);
            } catch (ConnectionException $exception) {
                throw new MasterDataException(
                    __('Tidak dapat terhubung ke server Master Data v2.'),
                    502,
                    $exception,
                );
            }

            $positionsData = $this->extractPoolData($responses['positions'] ?? null, __('data jabatan'));
            $holdersData = $this->extractPoolData($responses['holders'] ?? null, __('data pemegang jabatan'));

            return $this->mergePositionsAndHolders($organizationId, $positionsData, $holdersData);
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listEndpoint(string $path): array
    {
        $data = $this->restRequest()
            ->get($this->path($path))
            ->throw()
            ->json('data');

        return is_array($data) ? array_values($data) : [];
    }

    private function restRequest(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Master-Data-v2 API is not configured.');
        }

        $settings = $this->restSettings();
        $timeout = max(1, (int) ($settings['timeout'] ?? 15));

        return Http::baseUrl(rtrim((string) $settings['base_url'], '/'))
            ->acceptJson()
            ->withHeaders([
                'X-Client-Id' => trim((string) $settings['client_id']),
                'X-Client-Secret' => trim((string) $settings['client_secret']),
            ])
            ->connectTimeout(min(5, $timeout))
            ->timeout($timeout)
            ->withOptions([
                'verify' => (bool) ($settings['ssl_verify'] ?? true),
            ])
            ->retry([200, 500], 0, function (Throwable $exception): bool {
                return $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response->serverError() || $exception->response->status() === 429));
            }, throw: false);
    }

    private function path(string $resource): string
    {
        return '/'.ltrim($resource, '/');
    }

    /**
     * @return array<string, mixed>
     */
    private function restSettings(): array
    {
        return config()->array('services.master_data', []);
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->timeout($this->timeout)
            ->withOptions(['verify' => $this->sslVerify])
            ->withHeaders($this->headers());
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'X-Client-Id' => $this->clientId,
            'X-Client-Secret' => $this->clientSecret,
        ];
    }

    private function ensureConfigured(): void
    {
        if ($this->clientId === '' || $this->clientSecret === '') {
            throw new MasterDataException(
                __('Kredensial Master Data v2 belum dikonfigurasi.'),
                503,
            );
        }
    }

    /**
     * Fetch all active positions across all pages using pooled requests after page 1.
     *
     * @return list<array<string, mixed>>
     */
    private function fetchAllActivePositions(): array
    {
        try {
            $firstResponse = $this->request()->get('/v1/master-data/positions', [
                'status' => 'active',
                'per_page' => self::PER_PAGE,
                'page' => 1,
            ]);
        } catch (ConnectionException $exception) {
            throw new MasterDataException(
                __('Tidak dapat terhubung ke server Master Data v2.'),
                502,
                $exception,
            );
        }

        if (! $firstResponse->successful()) {
            throw $this->responseException($firstResponse, __('data jabatan'));
        }

        $firstPayload = $firstResponse->json();
        $firstData = $firstPayload['data'] ?? null;
        if (! is_array($firstData)) {
            throw new MasterDataException(
                __('Format respons :context dari Master Data v2 tidak valid.', ['context' => __('data jabatan')]),
                502,
            );
        }

        $allRows = array_values(array_filter($firstData, 'is_array'));
        $lastPage = min(self::MAX_PAGES, max(1, (int) ($firstPayload['meta']['last_page'] ?? 1)));

        if ($lastPage > 1) {
            $headers = $this->headers();
            $url = $this->baseUrl.'/v1/master-data/positions';

            try {
                $responses = Http::pool(function (Pool $pool) use ($lastPage, $headers, $url): array {
                    $requests = [];
                    for ($page = 2; $page <= $lastPage; $page++) {
                        $requests["page_{$page}"] = $pool->as("page_{$page}")
                            ->acceptJson()
                            ->timeout($this->timeout)
                            ->withOptions(['verify' => $this->sslVerify])
                            ->withHeaders($headers)
                            ->get($url, [
                                'status' => 'active',
                                'per_page' => self::PER_PAGE,
                                'page' => $page,
                            ]);
                    }

                    return $requests;
                });
            } catch (ConnectionException $exception) {
                throw new MasterDataException(
                    __('Tidak dapat terhubung ke server Master Data v2.'),
                    502,
                    $exception,
                );
            }

            for ($page = 2; $page <= $lastPage; $page++) {
                $pageRows = $this->extractPoolData($responses["page_{$page}"] ?? null, __('data jabatan'));
                foreach ($pageRows as $row) {
                    $allRows[] = $row;
                }
            }
        }

        $positions = [];
        foreach ($allRows as $row) {
            if (! isset($row['id'])) {
                continue;
            }
            $id = (int) $row['id'];
            $parentId = isset($row['parent_id']) && $row['parent_id'] !== '' ? (int) $row['parent_id'] : null;
            $level = is_array($row['level'] ?? null) ? $row['level'] : [];

            $positions[] = [
                'id' => $id,
                'code' => trim((string) ($row['code'] ?? '')),
                'name' => trim((string) ($row['name'] ?? '')),
                'parent_id' => $parentId === $id ? null : $parentId,
                'organization_id' => isset($row['organization_id']) && $row['organization_id'] !== '' ? (int) $row['organization_id'] : 0,
                'organization_code' => trim((string) ($row['organization_code'] ?? '')),
                'organization_name' => trim((string) ($row['organization_name'] ?? '')),
                'level_id' => isset($row['level_id']) && $row['level_id'] !== '' ? (int) $row['level_id'] : null,
                'level_name' => isset($level['name']) && trim((string) $level['name']) !== '' ? trim((string) $level['name']) : null,
                'level_sort' => isset($level['sort']) && is_numeric($level['sort']) ? (int) $level['sort'] : null,
                'active' => (bool) ($row['active'] ?? true),
            ];
        }

        return $positions;
    }

    /**
     * Paginate through all organizations without following response links.next
     * (which omits the /master_v2 prefix on dev.rskm.id).
     *
     * @return list<array<string, mixed>>
     */
    private function fetchAllOrganizations(): array
    {
        $items = [];
        $page = 1;

        do {
            try {
                $response = $this->request()->get('/v1/master-data/organizations', [
                    'per_page' => self::PER_PAGE,
                    'page' => $page,
                ]);
            } catch (ConnectionException $exception) {
                throw new MasterDataException(
                    __('Tidak dapat terhubung ke server Master Data v2.'),
                    502,
                    $exception,
                );
            }

            if (! $response->successful()) {
                throw $this->responseException($response, __('data organisasi'));
            }

            $payload = $response->json();
            $pageData = $payload['data'] ?? null;
            if (! is_array($pageData)) {
                throw new MasterDataException(
                    __('Format respons Master Data v2 tidak valid.'),
                    502,
                );
            }

            foreach ($pageData as $row) {
                if (is_array($row) && isset($row['id'])) {
                    $items[] = $row;
                }
            }

            $lastPage = max(1, (int) ($payload['meta']['last_page'] ?? 1));
            $page++;
        } while ($page <= $lastPage && $page <= self::MAX_PAGES);

        return $items;
    }

    /**
     * Fetch all active employee-position assignments across all pages and group by organization_id.
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function fetchAllActiveEmployeePositions(): array
    {
        try {
            $firstResponse = $this->request()->get('/v1/master-data/employee-positions', [
                'status' => 'active',
                'per_page' => self::PER_PAGE,
                'page' => 1,
            ]);
        } catch (ConnectionException $exception) {
            throw new MasterDataException(
                __('Tidak dapat terhubung ke server Master Data v2.'),
                502,
                $exception,
            );
        }

        if (! $firstResponse->successful()) {
            throw $this->responseException($firstResponse, __('data pemegang jabatan'));
        }

        $firstPayload = $firstResponse->json();
        $firstData = $firstPayload['data'] ?? null;
        if (! is_array($firstData)) {
            throw new MasterDataException(
                __('Format respons :context dari Master Data v2 tidak valid.', ['context' => __('data pemegang jabatan')]),
                502,
            );
        }

        $allRows = array_values(array_filter($firstData, 'is_array'));
        $lastPage = min(self::MAX_PAGES, max(1, (int) ($firstPayload['meta']['last_page'] ?? 1)));

        if ($lastPage > 1) {
            $headers = $this->headers();
            $url = $this->baseUrl.'/v1/master-data/employee-positions';

            try {
                $responses = Http::pool(function (Pool $pool) use ($lastPage, $headers, $url): array {
                    $requests = [];
                    for ($page = 2; $page <= $lastPage; $page++) {
                        $requests["page_{$page}"] = $pool->as("page_{$page}")
                            ->acceptJson()
                            ->timeout($this->timeout)
                            ->withOptions(['verify' => $this->sslVerify])
                            ->withHeaders($headers)
                            ->get($url, [
                                'status' => 'active',
                                'per_page' => self::PER_PAGE,
                                'page' => $page,
                            ]);
                    }

                    return $requests;
                });
            } catch (ConnectionException $exception) {
                throw new MasterDataException(
                    __('Tidak dapat terhubung ke server Master Data v2.'),
                    502,
                    $exception,
                );
            }

            for ($page = 2; $page <= $lastPage; $page++) {
                $pageRows = $this->extractPoolData($responses["page_{$page}"] ?? null, __('data pemegang jabatan'));
                foreach ($pageRows as $row) {
                    $allRows[] = $row;
                }
            }
        }

        $usersByOrg = [];
        $seenByOrg = [];

        foreach ($allRows as $row) {
            if (! isset($row['organization_id'])) {
                continue;
            }

            $employeeName = trim((string) ($row['employee_name'] ?? ''));
            $employeeCode = trim((string) ($row['employee_code'] ?? ''));
            if ($employeeName === '' && $employeeCode === '') {
                continue;
            }

            $orgId = (int) $row['organization_id'];
            $employeeId = isset($row['employee_id']) && $row['employee_id'] !== '' ? (int) $row['employee_id'] : null;
            $positionId = isset($row['position_id']) && $row['position_id'] !== '' ? (int) $row['position_id'] : null;
            $dedupeKey = ($employeeId !== null ? (string) $employeeId : $employeeCode).':'.($positionId !== null ? (string) $positionId : '');

            if (isset($seenByOrg[$orgId][$dedupeKey])) {
                continue;
            }
            $seenByOrg[$orgId][$dedupeKey] = true;

            $positionStatus = isset($row['position_status']) && trim((string) $row['position_status']) !== ''
                ? trim((string) $row['position_status'])
                : null;
            $startDate = isset($row['start_date']) && trim((string) $row['start_date']) !== ''
                ? trim((string) $row['start_date'])
                : null;

            $usersByOrg[$orgId][] = [
                'employee_id' => $employeeId,
                'employee_code' => $employeeCode,
                'employee_name' => $employeeName,
                'position_id' => $positionId,
                'position_name' => trim((string) ($row['position_name'] ?? '')),
                'position_status' => $positionStatus,
                'start_date' => $startDate,
            ];
        }

        foreach ($usersByOrg as $orgId => &$users) {
            usort($users, static function (array $a, array $b): int {
                $aOfficial = strcasecmp((string) $a['position_status'], 'OFFICIAL') === 0 ? 0 : 1;
                $bOfficial = strcasecmp((string) $b['position_status'], 'OFFICIAL') === 0 ? 0 : 1;
                if ($aOfficial !== $bOfficial) {
                    return $aOfficial <=> $bOfficial;
                }

                $posCompare = strnatcasecmp($a['position_name'], $b['position_name']);
                if ($posCompare !== 0) {
                    return $posCompare;
                }

                return strnatcasecmp($a['employee_name'], $b['employee_name']);
            });
        }
        unset($users);

        return $usersByOrg;
    }

    /**
     * @param  list<array<string, mixed>>  $rawItems
     * @param  array<int, list<array<string, mixed>>>  $usersByOrg
     * @return array{roots: list<array<string, mixed>>, summary: array<string, int>, fetched_at: string}
     */
    private function buildTree(array $rawItems, array $usersByOrg = []): array
    {
        $nodes = [];
        $activeUnits = 0;
        $inactiveUnits = 0;
        $assetControlCenters = 0;
        $ticketControlCenters = 0;
        $financeUnits = 0;
        $procurementUnits = 0;
        $totalActiveUsers = 0;

        foreach ($rawItems as $raw) {
            $id = (int) $raw['id'];
            $parentId = isset($raw['parent_id']) && $raw['parent_id'] !== '' ? (int) $raw['parent_id'] : null;
            if ($parentId === $id) {
                $parentId = null;
            }

            $active = (bool) ($raw['active'] ?? true);
            $assetControl = (bool) ($raw['asset_control_center'] ?? false);
            $ticketControl = (bool) ($raw['ticket_control_center'] ?? false);
            $isFinance = (bool) ($raw['is_finance'] ?? false);
            $isProcurement = (bool) ($raw['is_procurement'] ?? false);
            $activeUsers = $usersByOrg[$id] ?? [];
            $activeUserCount = count($activeUsers);
            $totalActiveUsers += $activeUserCount;

            if ($active) {
                $activeUnits++;
            } else {
                $inactiveUnits++;
            }
            if ($assetControl) {
                $assetControlCenters++;
            }
            if ($ticketControl) {
                $ticketControlCenters++;
            }
            if ($isFinance) {
                $financeUnits++;
            }
            if ($isProcurement) {
                $procurementUnits++;
            }

            $nodes[$id] = [
                'id' => $id,
                'code' => isset($raw['code']) ? (string) $raw['code'] : '',
                'prefix_code' => isset($raw['prefix_code']) && $raw['prefix_code'] !== '' ? (string) $raw['prefix_code'] : null,
                'name' => isset($raw['name']) ? (string) $raw['name'] : '',
                'parent_id' => $parentId,
                'parent_code' => isset($raw['parent_code']) && $raw['parent_code'] !== '' ? (string) $raw['parent_code'] : null,
                'parent_name' => isset($raw['parent_name']) && $raw['parent_name'] !== '' ? (string) $raw['parent_name'] : null,
                'top_level_id' => isset($raw['top_level_id']) && $raw['top_level_id'] !== '' ? (int) $raw['top_level_id'] : null,
                'cost_center' => isset($raw['cost_center']) && $raw['cost_center'] !== '' ? (string) $raw['cost_center'] : null,
                'profit_center' => isset($raw['profit_center']) && $raw['profit_center'] !== '' ? (string) $raw['profit_center'] : null,
                'max_employee' => isset($raw['max_employee']) && $raw['max_employee'] !== '' ? (int) $raw['max_employee'] : null,
                'asset_control_center' => $assetControl,
                'ticket_control_center' => $ticketControl,
                'is_finance' => $isFinance,
                'is_procurement' => $isProcurement,
                'kpi_perspective' => (bool) ($raw['kpi_perspective'] ?? false),
                'active' => $active,
                'active_users' => $activeUsers,
                'active_user_count' => $activeUserCount,
                'descendant_user_count' => 0,
                'total_user_count' => $activeUserCount,
                'depth' => 1,
                'descendant_count' => 0,
                'children' => [],
            ];
        }

        // Break any cycles by promoting the node that would close a loop to a root.
        foreach (array_keys($nodes) as $id) {
            $visited = [$id => true];
            $parentId = $nodes[$id]['parent_id'];
            while ($parentId !== null && isset($nodes[$parentId])) {
                if (isset($visited[$parentId])) {
                    $nodes[$id]['parent_id'] = null;
                    break;
                }
                $visited[$parentId] = true;
                $parentId = $nodes[$parentId]['parent_id'];
            }
        }

        $childrenByParent = [];
        $rootIds = [];

        foreach ($nodes as $id => $node) {
            $parentId = $node['parent_id'];
            if ($parentId !== null && isset($nodes[$parentId])) {
                $childrenByParent[$parentId][] = $id;
            } else {
                $rootIds[] = $id;
            }
        }

        $sortIds = function (array &$ids) use (&$nodes): void {
            usort($ids, function (int $a, int $b) use (&$nodes): int {
                $codeCompare = strnatcasecmp($nodes[$a]['code'], $nodes[$b]['code']);
                if ($codeCompare !== 0) {
                    return $codeCompare;
                }

                return strnatcasecmp($nodes[$a]['name'], $nodes[$b]['name']);
            });
        };

        $maxDepth = 0;

        $buildBranch = function (int $id, int $depth) use (&$buildBranch, &$nodes, &$childrenByParent, $sortIds, &$maxDepth): array {
            $maxDepth = max($maxDepth, $depth);
            $node = $nodes[$id];
            $node['depth'] = $depth;

            $childIds = $childrenByParent[$id] ?? [];
            $sortIds($childIds);

            $children = [];
            $descendantCount = 0;
            $descendantUserCount = 0;
            foreach ($childIds as $childId) {
                $childNode = $buildBranch($childId, $depth + 1);
                $children[] = $childNode;
                $descendantCount += 1 + $childNode['descendant_count'];
                $descendantUserCount += $childNode['total_user_count'];
            }

            $node['children'] = $children;
            $node['descendant_count'] = $descendantCount;
            $node['descendant_user_count'] = $descendantUserCount;
            $node['total_user_count'] = $node['active_user_count'] + $descendantUserCount;

            return $node;
        };

        $sortIds($rootIds);
        $roots = [];
        foreach ($rootIds as $rootId) {
            $roots[] = $buildBranch($rootId, 1);
        }

        return [
            'roots' => $roots,
            'summary' => [
                'total_units' => count($nodes),
                'active_units' => $activeUnits,
                'inactive_units' => $inactiveUnits,
                'total_active_users' => $totalActiveUsers,
                'root_count' => count($roots),
                'max_depth' => $maxDepth,
                'asset_control_centers' => $assetControlCenters,
                'ticket_control_centers' => $ticketControlCenters,
                'finance_units' => $financeUnits,
                'procurement_units' => $procurementUnits,
            ],
            'fetched_at' => Carbon::now('Asia/Jakarta')->toIso8601String(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractPoolData(mixed $response, string $context): array
    {
        if ($response instanceof Throwable) {
            throw new MasterDataException(
                __('Gagal memuat :context dari Master Data v2.', ['context' => $context]),
                502,
                $response,
            );
        }

        if (! $response instanceof Response) {
            throw new MasterDataException(
                __('Respons :context dari Master Data v2 tidak valid.', ['context' => $context]),
                502,
            );
        }

        if (! $response->successful()) {
            throw $this->responseException($response, $context);
        }

        $data = $response->json('data');
        if (! is_array($data)) {
            throw new MasterDataException(
                __('Format respons :context dari Master Data v2 tidak valid.', ['context' => $context]),
                502,
            );
        }

        return array_values(array_filter($data, 'is_array'));
    }

    /**
     * @param  list<array<string, mixed>>  $rawPositions
     * @param  list<array<string, mixed>>  $rawHolders
     * @return array{
     *     organization_id: int,
     *     positions: list<array<string, mixed>>,
     *     unmatched_holders: list<array<string, mixed>>,
     *     total_positions: int,
     *     total_holders: int
     * }
     */
    private function mergePositionsAndHolders(int $organizationId, array $rawPositions, array $rawHolders): array
    {
        $holdersByPosition = [];
        $totalHolders = 0;

        foreach ($rawHolders as $raw) {
            $positionId = isset($raw['position_id']) ? (int) $raw['position_id'] : 0;
            $holdersByPosition[$positionId][] = [
                'employee_id' => isset($raw['employee_id']) ? (int) $raw['employee_id'] : null,
                'employee_code' => isset($raw['employee_code']) ? (string) $raw['employee_code'] : '',
                'employee_name' => isset($raw['employee_name']) ? (string) $raw['employee_name'] : '',
                'position_name' => isset($raw['position_name']) ? (string) $raw['position_name'] : '',
                'position_status' => isset($raw['position_status']) && $raw['position_status'] !== '' ? (string) $raw['position_status'] : null,
                'start_date' => isset($raw['start_date']) && $raw['start_date'] !== '' ? (string) $raw['start_date'] : null,
            ];
            $totalHolders++;
        }

        $positions = [];
        $matchedPositionIds = [];

        foreach ($rawPositions as $raw) {
            if (! isset($raw['id'])) {
                continue;
            }
            $positionId = (int) $raw['id'];
            $matchedPositionIds[$positionId] = true;
            $level = is_array($raw['level'] ?? null) ? $raw['level'] : [];

            $positions[] = [
                'id' => $positionId,
                'code' => isset($raw['code']) ? (string) $raw['code'] : '',
                'name' => isset($raw['name']) ? (string) $raw['name'] : '',
                'level_name' => isset($level['name']) && $level['name'] !== '' ? (string) $level['name'] : null,
                'level_sort' => isset($level['sort']) && is_numeric($level['sort']) ? (int) $level['sort'] : null,
                'max_employee' => isset($raw['max_employee']) && is_numeric($raw['max_employee']) ? (int) $raw['max_employee'] : null,
                'holders' => array_map(
                    static fn (array $holder): array => [
                        'employee_id' => $holder['employee_id'],
                        'employee_code' => $holder['employee_code'],
                        'employee_name' => $holder['employee_name'],
                        'position_status' => $holder['position_status'],
                        'start_date' => $holder['start_date'],
                    ],
                    $holdersByPosition[$positionId] ?? [],
                ),
            ];
        }

        usort($positions, static function (array $a, array $b): int {
            $sortA = $a['level_sort'] ?? PHP_INT_MAX;
            $sortB = $b['level_sort'] ?? PHP_INT_MAX;
            if ($sortA !== $sortB) {
                return $sortA <=> $sortB;
            }

            return strnatcasecmp($a['code'], $b['code']);
        });

        $unmatchedHolders = [];
        foreach ($holdersByPosition as $positionId => $holders) {
            if (! isset($matchedPositionIds[$positionId])) {
                foreach ($holders as $holder) {
                    $unmatchedHolders[] = $holder;
                }
            }
        }

        return [
            'organization_id' => $organizationId,
            'positions' => $positions,
            'unmatched_holders' => $unmatchedHolders,
            'total_positions' => count($positions),
            'total_holders' => $totalHolders,
        ];
    }

    private function responseException(Response $response, string $context): MasterDataException
    {
        $status = $response->status();
        $message = match ($status) {
            401, 403 => __('Akses ke Master Data v2 ditolak. Periksa kredensial API.'),
            429 => __('Batas permintaan Master Data v2 tercapai. Coba beberapa saat lagi.'),
            default => __('Gagal memuat :context dari Master Data v2 (HTTP :status).', [
                'context' => $context,
                'status' => $status,
            ]),
        };

        return new MasterDataException($message, 502);
    }
}
