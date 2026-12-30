<?php

namespace App\Console\Commands;

use App\Services\MasterData\MasterDataCatalog;
use App\Services\MasterData\MasterDataClient;
use App\Services\MasterData\MasterDataUserProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('master-data:sync {--check : Uji koneksi ke seluruh resource Master-Data-v2} {--users : Sinkronkan seluruh pejabat struktur organisasi Master-Data-v2 ke tabel users}')]
#[Description('Uji koneksi, ambil data organisasi, atau sinkronkan user pejabat dari Hybrid API Master-Data-v2')]
class SyncMasterData extends Command
{
    public function handle(MasterDataClient $client, MasterDataCatalog $catalog, MasterDataUserProvisioner $provisioner): int
    {
        if (! $client->isConfigured()) {
            $this->error('Konfigurasi MASTER_DATA_BASE_URL, MASTER_DATA_CLIENT_ID, atau MASTER_DATA_CLIENT_SECRET belum lengkap.');

            return self::FAILURE;
        }

        if ($this->option('check')) {
            return $this->checkEndpoints($client);
        }

        if ($this->option('users')) {
            return $this->syncUsers($provisioner);
        }

        try {
            $organizations = $catalog->syncOrganizations();
        } catch (Throwable $exception) {
            $this->error('Gagal menyinkronkan organisasi dari Master-Data-v2: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Pengambilan live berhasil: '.count($organizations).' organisasi aktif diambil langsung dari Master-Data-v2 (tanpa disimpan ke cache/database).');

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

    private function syncUsers(MasterDataUserProvisioner $provisioner): int
    {
        try {
            $stats = $provisioner->syncFromOrganizationStructure();
        } catch (Throwable $exception) {
            $this->error('Gagal menyinkronkan user struktur organisasi dari Master-Data-v2: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Total Pejabat Struktur Organisasi', (string) $stats['total_holders']],
                ['Akun Baru Dibuat', (string) $stats['created']],
                ['Akun Sudah Ada (Diperbarui)', (string) $stats['updated']],
                ['Role Reviewer (di atas Staff & SPV)', (string) $stats['reviewers']],
                ['Role Establisher', (string) $stats['establishers']],
                ['Role Drafter (Staff / SPV)', (string) $stats['regular']],
            ],
        );

        $this->info('Sinkronisasi user dari struktur organisasi Master-Data-v2 selesai.');

        return self::SUCCESS;
    }
}
