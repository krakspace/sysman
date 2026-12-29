<?php

namespace App\Http\Controllers\DraftBackup;

use App\Http\Controllers\Controller;
use App\Http\Requests\DraftBackup\SaveDraftBackupRequest;
use App\Models\User;
use App\Services\AdminActivity;
use App\Services\Sop\AccountDrafts;
use App\Services\Sop\SopQueries;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
        return $this->saveDraft($request, $key, $this->drafts($request), hash('sha256', $request->session()->getId()));
    }

    public function accountIndex(Request $request): JsonResponse
    {
        abort_unless(SopQueries::usesSimsop(), 404);

        return response()->json(AccountDrafts::query($request->user())->orderByDesc('updated_at')->get()
            ->map(fn ($draft): array => ['id' => $draft->draft_key, 'data' => json_decode($draft->content), 'version' => $draft->version, 'updatedAt' => Carbon::parse($draft->updated_at)->toIso8601String()]));
    }

    public function accountSave(SaveDraftBackupRequest $request, string $key): JsonResponse
    {
        abort_unless(SopQueries::usesSimsop(), 404);
        $user = $request->user();

        return DB::transaction(function () use ($request, $key, $user): JsonResponse {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if(AccountDrafts::submitted($user, $key), 409, __('Draf sudah diajukan.'));

            return $this->saveDraft($request, $key, AccountDrafts::query($user), AccountDrafts::scope($user));
        });
    }

    public function accountDelete(Request $request, string $key): JsonResponse
    {
        abort_unless(SopQueries::usesSimsop(), 404);
        $validated = $request->validate(['version' => 'required|integer|min:1']);
        $user = $request->user();
        DB::transaction(function () use ($user, $key, $validated): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $draft = AccountDrafts::query($user)->where('draft_key', $key)->where('version', $validated['version'])->first(['title']);
            $deleted = AccountDrafts::query($user)->where('draft_key', $key)->where('version', $validated['version'])->delete();
            abort_unless($deleted, 409, __('Versi draf telah berubah.'));

            AdminActivity::record($user, 'draft', $key, $draft?->title ?: $key, 'deleted');
        });

        return response()->json(['deleted' => true]);
    }

    private function saveDraft(SaveDraftBackupRequest $request, string $key, Builder $drafts, string $scope): JsonResponse
    {
        $validated = $request->validated();

        $version = (int) $validated['version'];
        $content = json_encode($validated['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        abort_if(strlen($content) > 2000000, 422, __('Ukuran dokumen maksimal 2 MB.'));
        $values = [
            'version' => $version + 1,
            'title' => $validated['data']['title'],
            'content' => $content,
            'updated_at' => now(),
        ];
        if ($version === 0) {
            $inserted = DB::table('draft_backups')->insertOrIgnore($values + [
                'session_key' => $scope,
                'draft_key' => $key,
            ]);
            $saved = $inserted;
            if ($inserted && $request->routeIs('account-drafts.save')) {
                AdminActivity::record($request->user(), 'draft', $key, $validated['data']['title'] ?: $key, 'created');
            }
        } else {
            $saved = (clone $drafts)->where('draft_key', $key)->where('version', $version)->update($values);
        }

        if (! $saved && $request->routeIs('account-drafts.save')) {
            $current = $drafts->where('draft_key', $key)->where('version', $version + 1)->value('content');
            $saved = $current !== null && json_decode($current, true) == $validated['data'];
        }

        abort_unless($saved, 409, 'Versi draf telah berubah atau sesi penyimpanan telah berakhir.');

        return response()->json(['version' => $values['version']]);
    }
}
