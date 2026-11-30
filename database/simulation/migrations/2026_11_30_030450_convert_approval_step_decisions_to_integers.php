<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $codes = ['setuju' => 20, 'tolak' => 30, 'ditolak' => 40];
            if (DB::table('approval_steps')->whereNotNull('decision')->whereNotIn('decision', array_keys($codes))->exists()) {
                throw new UnexpectedValueException('Ada nilai keputusan lama yang belum memiliki kode status.');
            }

            DB::table('approval_steps')->whereNull('decision')->update(['decision' => 10]);
            foreach ($codes as $label => $code) {
                DB::table('approval_steps')->where('decision', $label)->update(['decision' => $code]);
            }

            Schema::table('approval_steps', function (Blueprint $table) {
                $table->unsignedSmallInteger('decision')->default(10)->change();
            });
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $labels = [10 => null, 20 => 'setuju', 30 => 'tolak', 40 => 'ditolak'];
            if (DB::table('approval_steps')->whereNotIn('decision', array_keys($labels))->exists()) {
                throw new UnexpectedValueException('Ada kode status tanpa padanan keputusan lama.');
            }

            Schema::table('approval_steps', function (Blueprint $table) {
                $table->string('decision')->nullable()->change();
            });

            foreach ($labels as $code => $label) {
                DB::table('approval_steps')->where('decision', (string) $code)->update(['decision' => $label]);
            }
        });
    }
};
