<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class SimulationActivity
{
    public const ACTIONS = [
        'created' => 'Draf dibuat',
        'saved' => 'Draf disimpan',
        'submitted' => 'SOP diajukan',
        'tolak' => 'Dikembalikan untuk revisi',
        'revised' => 'Revisi dibuat',
        'setuju' => 'Disetujui',
        'signed' => 'Tanda tangan simulasi',
        'published' => 'SOP diterbitkan',
    ];

    /** @param array<string, string|int|null> $details */
    public static function record(string $revision, User $actor, string $action, array $details = []): void
    {
        $document = DB::table('sop_revisions as versions')
            ->join('sops', 'sops.id', '=', 'versions.sop_id')
            ->where('versions.id', $revision)
            ->firstOrFail(['sops.sop_title', 'sops.sop_code']);

        DB::table('audit_trails')->insert([
            'entity_type' => 'sop_revision',
            'entity_id' => $revision,
            'actor_id' => $actor->id,
            'action' => $action,
            'metadata' => json_encode([
                'actor_name' => $actor->name,
                'sop_title' => $document->sop_title,
                'sop_code' => $document->sop_code,
            ] + $details, JSON_THROW_ON_ERROR),
            'created_at' => now('UTC'),
        ]);
    }
}
