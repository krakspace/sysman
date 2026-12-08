<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $pending = DB::table('sop_versions')->where('workflow_status', 'ESTABLISHED')->where('document_status', 'PENDING');
        $now = now();

        foreach ((clone $pending)->select('sop_id')->distinct()->orderBy('sop_id')->cursor() as $record) {
            DB::transaction(function () use ($pending, $record, $now): void {
                DB::table('sops')->where('id', $record->sop_id)->lockForUpdate()->first();
                $versions = (clone $pending)->where('sop_id', $record->sop_id);
                $candidate = (clone $versions)->orderByDesc('revision')->first();
                if ($candidate === null) {
                    return;
                }

                $active = DB::table('sop_versions')->where('sop_id', $record->sop_id)->where('document_status', 'ACTIVE');
                if ((clone $active)->where('revision', '>', $candidate->revision)->exists()) {
                    $versions->update(['document_status' => 'ARCHIVED', 'updated_at' => $now]);

                    return;
                }
                (clone $versions)->where('id', '!=', $candidate->id)
                    ->update(['document_status' => 'ARCHIVED', 'updated_at' => $now]);
                $active->update(['document_status' => 'ARCHIVED', 'updated_at' => $now]);
                DB::table('sop_versions')->where('id', $candidate->id)->update([
                    'document_status' => 'ACTIVE', 'published_at' => $now,
                    'effective_date' => $now->toDateString(), 'updated_at' => $now,
                ]);
            }, 3);
        }
    }

    public function down(): void
    {
        // Preserve publication and version history if the migration is rolled back.
    }
};
