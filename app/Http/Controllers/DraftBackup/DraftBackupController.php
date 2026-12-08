<?php

namespace App\Http\Controllers\DraftBackup;

use App\Http\Controllers\Controller;
use App\Http\Requests\DraftBackup\SaveDraftBackupRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DraftBackupController extends Controller
{
    private function drafts(Request $request): Builder
    {
        return DB::table('draft_backups')->where('session_key', hash('sha256', $request->session()->getId()));
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->drafts($request)->orderByDesc('updated_at')->get(['draft_key', 'title']));
    }

    public function show(Request $request, string $key): JsonResponse
    {
        $draft = $this->drafts($request)->where('draft_key', $key)->firstOrFail();

        return response()->json(['data' => json_decode($draft->content), 'version' => $draft->version]);
    }

    public function save(SaveDraftBackupRequest $request, string $key): JsonResponse
    {
        $validated = $request->validated();

        $version = (int) $validated['version'];
        $values = [
            'version' => $version + 1,
            'title' => $validated['data']['title'],
            'content' => json_encode($validated['data'], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];
        if ($version === 0) {
            $saved = DB::table('draft_backups')->insertOrIgnore($values + [
                'session_key' => hash('sha256', $request->session()->getId()),
                'draft_key' => $key,
            ]);
        } else {
            $saved = $this->drafts($request)->where('draft_key', $key)->where('version', $version)->update($values);
        }

        abort_unless($saved, 409, 'Versi draf telah berubah atau sesi penyimpanan telah berakhir.');

        return response()->json(['version' => $values['version']]);
    }
}
