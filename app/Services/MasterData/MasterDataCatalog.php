<?php

namespace App\Services\MasterData;

use Illuminate\Support\Facades\Cache;

final class MasterDataCatalog
{
    public const ORGANIZATIONS_CACHE_KEY = 'master_data.organizations.v1';

    private const CACHE_TTL_HOURS = 24;

    public function __construct(private MasterDataClient $client) {}

    /**
     * @return array<string, string>
     */
    public static function organizationNames(): array
    {
        $cached = Cache::get(self::ORGANIZATIONS_CACHE_KEY);

        return is_array($cached) ? $cached : [];
    }

    /**
     * @return array<string, string>
     */
    public function syncOrganizations(): array
    {
        $records = $this->client->all('organizations', ['active' => 1]);
        $names = [];

        foreach ($records as $record) {
            $code = trim((string) ($record['code'] ?? ''));
            $name = trim((string) ($record['name'] ?? ''));
            if ($code !== '' && $name !== '') {
                $names[$code] = $name;
            }
        }

        ksort($names);
        Cache::put(self::ORGANIZATIONS_CACHE_KEY, $names, now()->addHours(self::CACHE_TTL_HOURS));

        return $names;
    }

    public function clearCache(): void
    {
        Cache::forget(self::ORGANIZATIONS_CACHE_KEY);
    }
}
