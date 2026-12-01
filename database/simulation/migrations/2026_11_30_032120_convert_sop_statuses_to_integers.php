<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    private const STATUS_CODES = [
        'DRAFT' => 1,
        'IN_REVIEW' => 2,
        'REVISION_REQUIRED' => 3,
        'REJECTED' => 4,
        'APPROVED' => 5,
        'PUBLISHED' => 6,
        'SUPERSEDED' => 7,
        'EXPIRED' => 8,
        'REVOKED' => 9,
        'ARCHIVED' => 10,
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->convertStatuses(toInteger: true);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->convertStatuses(toInteger: false);
    }

    private function convertStatuses(bool $toInteger): void
    {
        $mapping = $toInteger ? self::STATUS_CODES : array_flip(self::STATUS_CODES);

        // SQLite must suspend foreign key enforcement outside the transaction while it rebuilds the linked tables.
        Schema::withoutForeignKeyConstraints(function () use ($mapping, $toInteger): void {
            DB::transaction(function () use ($mapping, $toInteger): void {
                foreach (['sops' => 'status', 'sop_revisions' => 'revision_status'] as $table => $column) {
                    if (DB::table($table)->whereNotIn($column, array_keys($mapping))->exists()) {
                        throw new RuntimeException('Status SOP tidak dikenal pada '.$table.'.'.$column);
                    }

                    if (! $toInteger) {
                        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string($column)->change());
                    }

                    foreach ($mapping as $from => $to) {
                        DB::table($table)->where($column, $from)->update([$column => $to]);
                    }

                    if ($toInteger) {
                        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->integer($column)->change());
                    }
                }

                if (DB::select('pragma foreign_key_check') !== []) {
                    throw new RuntimeException('Relasi data SOP tidak valid setelah konversi status.');
                }
            });
        });
    }
};
