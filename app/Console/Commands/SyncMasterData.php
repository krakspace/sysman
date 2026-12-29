<?php

namespace App\Console\Commands;

use App\Services\MasterData\MasterDataCatalog;
use App\Services\MasterData\MasterDataClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('master-data:sync {--check : Uji koneksi ke seluruh resource Master-Data-v2 tanpa mengubah cache}')]
#[Description('Uji koneksi dan sinkronkan data master organisasi dari Hybrid API Master-Data-v2')]
class SyncMasterData extends Command
{
    public function handle(MasterDataClient $client, MasterDataCatalog $catalog): int
    {
        if (! $client->isConfigured()) {
            $this->error('Konfigurasi MASTER_DATA_BASE_URL, MASTER_DATA_CLIENT_ID, atau MASTER_DATA_CLIENT_SECRET belum lengkap.');

            return self::FAILURE;
        }

        if ($this->option('check')) {
            return $this->checkEndpoints($client);
        }

        try {
            $organizations = $catalog->syncOrganizations();
        } catch (Throwable $exception) {
            $this->error('Gagal menyinkronkan organisasi dari Master-Data-v2: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Sinkronisasi selesai: '.count($organizations).' organisasi aktif disimpan ke cache.');

        return self::SUCCESS;
    }

    private function checkEndpoints(MasterDataClient $client): int
    {
        $resources = [
            'organizations',
            'employees',
            'positions',
            'employee-positions',
            'levels',
            'companies',
            'locations',
        ];

        $rows = [];
        $failed = false;

        foreach ($resources as $resource) {
            try {
                $result = $client->paginate($resource, ['active' => 1, 'per_page' => 1]);
                $rows[] = [
                    $resource,
                    'OK',
                    (string) ($result['meta']['total'] ?? count($result['data'])),
                ];
            } catch (Throwable $exception) {
                $failed = true;
                $rows[] = [$resource, 'FAILED', $exception->getMessage()];
            }
        }

        $this->table(['Resource', 'Status', 'Total / Pesan'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
