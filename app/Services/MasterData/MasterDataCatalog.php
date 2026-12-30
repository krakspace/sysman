<?php

namespace App\Services\MasterData;

use Illuminate\Http\Request;
use Throwable;
use WeakMap;

final class MasterDataCatalog
{
    /** @var WeakMap<Request, array<string, string>>|null */
    private static ?WeakMap $requestMemo = null;

    public function __construct(private MasterDataClient $client) {}

    /**
     * Fetch active organization names live from Master-Data-v2.
     * Memoized in memory only for the lifetime of a single routed HTTP request.
     *
     * @return array<string, string>
     */
    public static function organizationNames(): array
    {
        $catalog = app(self::class);
        if (! $catalog->client->isConfigured()) {
            return [];
        }

        $request = app()->bound('request') ? app('request') : null;
        $useRequestMemo = $request instanceof Request && $request->route() !== null;

        if ($useRequestMemo) {
            self::$requestMemo ??= new WeakMap;
            if (isset(self::$requestMemo[$request])) {
                return self::$requestMemo[$request];
            }
        }

        try {
            $names = $catalog->fetchOrganizations();
        } catch (Throwable) {
            $names = [];
        }

        if ($useRequestMemo) {
            self::$requestMemo[$request] = $names;
        }

        return $names;
    }

    /**
     * @return array<string, string>
     */
    public function fetchOrganizations(): array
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

        natcasesort($names);

        return $names;
    }

    /**
     * @return array<string, string>
     */
    public function syncOrganizations(): array
    {
        return $this->fetchOrganizations();
    }
}
