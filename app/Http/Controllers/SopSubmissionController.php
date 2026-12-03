<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Requests\StoreSopSubmissionRequest;
use App\Models\User;
use App\Services\SopApprovalWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SopSubmissionController extends Controller
{
    public function draft(Request $request, SopApprovalWorkflow $workflow): View
    {
        $people = $this->eligible($request);

        return view('pengelolaan.draf-sop', [
            'approvalSettings' => $workflow->draftSettings($request->user('web')),
            'organizations' => $this->organizations($request),
            'reviewers' => $people[EnsurePageAccess::SOP_REVIEW]->values(),
            'establishers' => $people[EnsurePageAccess::SOP_ESTABLISH]->values(),
        ]);
    }

    public function storeLegacy(StoreSopSubmissionRequest $request, string $draft, SopApprovalWorkflow $workflow): JsonResponse
    {
        return response()->json($workflow->submit($request->user('web'), $draft, $request->validated()));
    }

    public function store(Request $request, SopApprovalWorkflow $workflow): JsonResponse
    {
        $payload = $request->validate(['document' => 'required|string|json|max:2000000']);
        $request->merge(['document' => json_decode($payload['document'], true, 64)]);
        $input = $request->validate([
            'draft_key' => 'required|string|regex:/^[A-Za-z0-9_-]{1,80}$/',
            'document' => 'required|array:title,number,unit,definition,purpose,policy,procedure,related',
            'document.title' => 'required|string|max:180',
            'document.unit' => 'required|string|max:110',
            'document.definition' => 'required|string|max:30000',
            'document.purpose' => 'required|string|max:30000',
            'document.policy' => 'required|string|max:30000',
            'document.related' => 'required|string|max:30000',
            'document.procedure' => 'required|array:ops',
            'document.procedure.ops' => 'required|array|max:5000',
            'document.procedure.ops.*' => 'required|array:insert,attributes',
            'document.procedure.ops.*.insert' => 'present|string|max:30000',
            'document.procedure.ops.*.attributes' => 'sometimes|array:bold,italic,underline,list',
            'visibility' => 'required|in:Public,Private',
            'organization_id' => ['nullable', 'string', Rule::in(array_keys($this->organizations($request)))],
            'reviewers' => 'required|array|list|max:20',
            'reviewers.*' => 'required|uuid|distinct:ignore_case',
            'establishers' => 'required|array|list|max:2',
            'establishers.*' => 'required|uuid|distinct:ignore_case',
        ]);
        $actor = $request->user();

        $number = DB::transaction(function () use ($request, $input, $actor, $workflow): string {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('sops')->where('created_by', $actor->id)->where('submission_key', $input['draft_key'])->value('number');
            if ($existing !== null) {
                return $existing;
            }
            $organization = $input['organization_id'] ?? $actor->organization_id ?? $actor->organization_code ?? '';
            $settings = $workflow->settings($organization);
            abort_unless($settings === null || $settings['drafter_id'] === $actor->id, 403, 'Akun ini belum ditetapkan sebagai Drafter organisasi.');

            $reviewerIds = array_map(strtolower(...), $input['reviewers']);
            $establisherIds = array_map(strtolower(...), $input['establishers']);
            $people = $this->eligible($request, [...$reviewerIds, ...$establisherIds]);
            foreach (['reviewers' => [EnsurePageAccess::SOP_REVIEW, $reviewerIds], 'establishers' => [EnsurePageAccess::SOP_ESTABLISH, $establisherIds]] as $field => [$permission, $ids]) {
                if (array_diff($ids, $people[$permission]->pluck('id')->all())) {
                    throw ValidationException::withMessages([$field => 'Pilih akun aktif dengan izin yang sesuai.']);
                }
            }

            $document = $input['document'];
            if (isset($input['organization_id'])) {
                $document['unit'] = config('organizations')[$organization];
            }
            $document['number'] = $this->nextNumber($organization);
            $content = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if (strlen($content) > 2000000 || trim(implode('', array_column($document['procedure']['ops'], 'insert'))) === '') {
                throw ValidationException::withMessages(['document.procedure' => 'Isi prosedur wajib diisi dan ukuran dokumen maksimal 2 MB.']);
            }
            $sop = (string) Str::uuid();
            $version = (string) Str::uuid();
            $now = now();
            DB::table('sops')->insert([
                'id' => $sop, 'number' => $document['number'], 'organization_id' => $organization,
                'created_by' => $actor->id, 'submission_key' => $input['draft_key'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('sop_versions')->insert([
                'id' => $version, 'sop_id' => $sop, 'revision' => 1, 'title' => $document['title'],
                'content' => $content, 'visibility' => $input['visibility'],
                'workflow_status' => 'IN_REVIEW', 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('sop_review_steps')->insert($this->steps($version, 'reviewer_id', $reviewerIds));
            DB::table('sop_establishment_steps')->insert($this->steps($version, 'establisher_id', $establisherIds));

            return $document['number'];
        }, 3);

        return response()->json(['number' => $number]);
    }

    private function nextNumber(string $organization): string
    {
        $code = strtoupper(Str::slug($organization));
        $prefix = 'KM_'.(substr($code, 0, 32) ?: 'UMUM').'_';
        DB::table('sop_number_sequences')->insertOrIgnore(['prefix' => $prefix, 'last_number' => 0]);
        $sequence = DB::table('sop_number_sequences')->where('prefix', $prefix);
        $last = (int) $sequence->lockForUpdate()->value('last_number');

        if ($last === 0) {
            foreach (DB::table('sops')->whereRaw('substr(number, 1, ?) = ?', [strlen($prefix), $prefix])->select('number')->cursor() as $existing) {
                $suffix = substr($existing->number, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $last = max($last, (int) $suffix);
                }
            }
        }

        do {
            $number = $prefix.str_pad((string) ++$last, 3, '0', STR_PAD_LEFT);
        } while (DB::table('sops')->where('number', $number)->exists());

        $sequence->update(['last_number' => $last]);

        return $number;
    }

    public function index(Request $request): View
    {
        $query = $this->visible($request);
        $search = $request->string('q')->trim()->limit(180, '')->toString();
        $versions = $query->when($search !== '', fn ($query) => $query->where(fn ($fields) => $fields
            ->whereLike('v.title', "%{$search}%")->orWhereLike('s.number', "%{$search}%")->orWhereLike('s.organization_id', "%{$search}%")))
            ->orderByDesc('v.created_at')->orderBy('v.id')->paginate(25, ['v.id', 'v.title', 'v.workflow_status', 'v.document_status', 'v.created_at', 's.number', 's.organization_id', 's.created_by'])->withQueryString();
        $ids = $versions->pluck('id');
        $reviewers = DB::table('sop_review_steps as step')->join('users as u', 'u.id', '=', 'step.reviewer_id')
            ->whereIn('step.version_id', $ids)->orderBy('step.position')->get(['step.*', 'u.name'])->groupBy('version_id');
        $establishers = DB::table('sop_establishment_steps as step')->join('users as u', 'u.id', '=', 'step.establisher_id')
            ->whereIn('step.version_id', $ids)->orderBy('step.position')->get(['step.*', 'u.name'])->groupBy('version_id');

        $events = DB::table('sop_review_events')->whereIn('version_id', $ids)
            ->select('version_id')->selectRaw('max(id) as id')->groupBy('version_id')->pluck('id', 'version_id');

        $edits = DB::table('sop_review_events')->whereIn('version_id', $ids)->where('action', 'edit')
            ->get(['version_id', 'actor_id'])->groupBy('version_id');

        return view('pengelolaan.dalam-pengajuan', compact('versions', 'reviewers', 'establishers', 'search', 'events', 'edits'));
    }

    public function establish(Request $request, string $version): RedirectResponse
    {
        $input = $request->validate(['event_id' => 'sometimes|required|integer|min:0']);

        $final = DB::transaction(function () use ($request, $version, $input): bool {
            $sop = DB::table('sop_versions')->where('id', $version)->value('sop_id');
            abort_unless($sop, 404);
            DB::table('sops')->where('id', $sop)->lockForUpdate()->first();
            $document = DB::table('sop_versions')->where('id', $version)->lockForUpdate()->first();
            abort_unless($document, 404);
            $assignment = DB::table('sop_establishment_steps')->where('version_id', $version)
                ->where('establisher_id', $request->user()->id);
            $step = $assignment->first();
            abort_unless($step, 403);
            if ($step->approved_at !== null) {
                return $document->workflow_status === 'ESTABLISHED';
            }

            abort_unless($document->workflow_status === 'WAITING_ESTABLISHMENT' && $document->document_status === null
                && $document->established_at === null && $document->published_at === null, 409);
            abort_if(DB::table('sop_review_steps')->where('version_id', $version)->whereNull('initialed_at')->exists(), 409);
            $events = DB::table('sop_review_events')->where('version_id', $version);
            abort_unless(isset($input['event_id'])
                ? (int) $input['event_id'] === (int) $events->max('id')
                : ! $events->where('action', 'return_establishment')->exists(), 409, 'SOP telah direvisi. Muat ulang halaman sebelum menyetujui.');

            $now = now();
            $assignment->update(['approved_at' => $now]);

            if (DB::table('sop_establishment_steps')->where('version_id', $version)->whereNull('approved_at')->exists()) {
                return false;
            }

            $active = DB::table('sop_versions')->where('sop_id', $sop)->where('document_status', 'ACTIVE');
            abort_if((clone $active)->where('revision', '>', $document->revision)->exists(), 409);
            $active->update(['document_status' => 'ARCHIVED', 'updated_at' => $now]);
            DB::table('sop_versions')->where('id', $version)->update([
                'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE',
                'established_at' => $now, 'published_at' => $now, 'effective_date' => $now->toDateString(),
                'updated_at' => $now,
            ]);

            return true;
        }, 3);

        return redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', $final
            ? 'SOP berhasil ditetapkan dan sudah berlaku di Pustaka SOP.'
            : 'Persetujuan dicatat. Menunggu Establisher lainnya.');
    }

    public function lifecycle(Request $request, string $version): RedirectResponse
    {
        $input = $request->validate(['action' => 'required|in:deactivate,request_revision', 'note' => 'required|string|max:4000']);
        DB::transaction(function () use ($request, $version, $input): void {
            $query = DB::table('sop_versions')->where('id', $version);
            $document = $query->lockForUpdate()->first();
            abort_unless($document, 404);
            abort_unless(DB::table('sop_establishment_steps')->where('version_id', $version)
                ->where('establisher_id', $request->user()->id)->whereNotNull('approved_at')->exists(), 403);
            abort_unless($document->workflow_status === 'ESTABLISHED', 409);
            $actions = DB::table('sop_lifecycle_actions')->where('version_id', $version)->where('action', $input['action']);
            if ($actions->exists()) {
                return;
            }
            abort_unless($document->document_status === 'ACTIVE' && $document->published_at !== null, 409);

            $now = now();
            DB::table('sop_lifecycle_actions')->insert([
                'version_id' => $version, 'actor_id' => $request->user()->id,
                'action' => $input['action'], 'note' => $input['note'], 'created_at' => $now,
            ]);
            if ($input['action'] === 'deactivate') {
                $query->update(['document_status' => 'REVOKED', 'updated_at' => $now]);
            }
        }, 3);

        return redirect()->route('pustaka.detail', $version)->with('review_status', $input['action'] === 'deactivate' ? 'SOP dinonaktifkan.' : 'Permintaan revisi disimpan.');
    }

    private function organizations(Request $request): array
    {
        $organizations = config('organizations');
        $organization = $request->user()->organization_id;

        return filled($organization) && ! EnsureSuperAdmin::allows($request)
            ? array_intersect_key($organizations, [$organization => true])
            : $organizations;
    }

    public function preview(Request $request, string $version): JsonResponse
    {
        $record = $this->visible($request)->where('v.id', $version)
            ->first(['v.title', 'v.revision', 'v.content', 's.number', 's.organization_id']);
        abort_unless($record, 404);

        $content = json_decode($record->content, true);
        $data = array_intersect_key(is_array($content) ? $content : [], array_flip(['unit', 'definition', 'purpose', 'policy', 'procedure', 'related']));

        return response()->json([
            ...$data, 'title' => $record->title, 'number' => $record->number,
            'unit' => $data['unit'] ?? $record->organization_id, 'revision' => $record->revision,
        ]);
    }

    private function visible(Request $request): Builder
    {
        $actor = $request->user()->id;
        $review = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW);
        $establish = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH);
        $query = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->whereIn('v.workflow_status', ['IN_REVIEW', 'NEEDS_REVISION', 'WAITING_ESTABLISHMENT']);

        if (! EnsureSuperAdmin::allows($request)) {
            $query->where(function (Builder $visible) use ($actor, $review, $establish): void {
                $visible->where('s.created_by', $actor);
                if ($review) {
                    $visible->orWhereExists(fn ($steps) => $steps->selectRaw('1')->from('sop_review_steps')->whereColumn('version_id', 'v.id')->where('reviewer_id', $actor));
                }
                if ($establish) {
                    $visible->orWhereExists(fn ($steps) => $steps->selectRaw('1')->from('sop_establishment_steps')->whereColumn('version_id', 'v.id')->where('establisher_id', $actor));
                }
            });
        }

        return $query;
    }

    private function eligible(Request $request, ?array $ids = null): array
    {
        $permissions = [EnsurePageAccess::SOP_REVIEW, EnsurePageAccess::SOP_ESTABLISH];
        $users = User::query()->where('is_active', true)->where('id', '!=', $request->user()->id)
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->with('roles.permissions')->orderBy('name')->orderBy('id')->get();

        return collect($permissions)->mapWithKeys(fn (string $permission) => [
            $permission => $users->filter(fn (User $user) => $user->isAdministrator() || $user->getPermissionsViaRoles()
                ->where('guard_name', 'web')->contains('name', EnsurePageAccess::permission($permission)))
                ->map->only(['id', 'name', 'organization_id']),
        ])->all();
    }

    private function steps(string $version, string $personColumn, array $ids): array
    {
        return array_map(fn (string $id, int $index) => [
            'version_id' => $version, 'position' => $index + 1, $personColumn => $id,
        ], $ids, array_keys($ids));
    }
}
