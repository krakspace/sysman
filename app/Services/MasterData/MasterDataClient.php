<?php

namespace App\Services\MasterData;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class MasterDataClient
{
    private const MAX_PAGES = 100;

    public function isConfigured(): bool
    {
        $settings = $this->settings();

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
        $payload = $this->request()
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
    public function all(string $resource, array $query = [], int $perPage = 100): array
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
        $response = $this->request()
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
        $data = $this->request()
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
     * @return list<array<string, mixed>>
     */
    private function listEndpoint(string $path): array
    {
        $data = $this->request()
            ->get($this->path($path))
            ->throw()
            ->json('data');

        return is_array($data) ? array_values($data) : [];
    }

    private function request(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Master-Data-v2 API is not configured.');
        }

        $settings = $this->settings();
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
    private function settings(): array
    {
        return config()->array('services.master_data', []);
    }
}
