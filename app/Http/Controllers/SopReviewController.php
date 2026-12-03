<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Requests\SopDraft\UpdateSopDraftRequest;
use App\Models\User;
use App\Services\SopQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class SopReviewController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->is_active, 403);
        $actor = $request->user()->id;
        $reviewer = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW);
        $draft = EnsurePageAccess::allows($request, 'pengelolaan.perlu-revisi');

        $versions = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->where(function ($query) use ($actor, $reviewer, $draft): void {
                $query->whereRaw('1 = 0');
                if ($reviewer) {
                    $query->orWhere(fn ($review) => $review->where('v.workflow_status', 'IN_REVIEW')
                        ->whereRaw('v.id in (select version_id from sop_review_steps step where step.reviewer_id = ? and step.initialed_at is null and step.position = (select min(position) from sop_review_steps where version_id = step.version_id and initialed_at is null))', [$actor]));
                }
                if ($reviewer || $draft) {
                    $query->orWhere(fn ($revision) => $revision->where('v.workflow_status', 'NEEDS_REVISION')
                        ->whereRaw("(select recipient_id from sop_review_events where version_id = v.id and action = 'return' order by id desc limit 1) = ?", [$actor])
                        ->when(! $reviewer, fn ($owned) => $owned->where('s.created_by', $actor))
                        ->when(! $draft, fn ($assigned) => $assigned->where('s.created_by', '!=', $actor)));
                }
            })->orderBy('v.title')->orderBy('v.id')->paginate(25, ['v.id', 'v.title', 'v.workflow_status', 's.number']);

        $unassigned = EnsureSuperAdmin::allows($request)
            ? DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
                ->where('v.workflow_status', 'IN_REVIEW')->whereNull('v.document_status')
                ->whereNull('v.published_at')->whereNull('v.established_at')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('sop_review_steps')->whereColumn('version_id', 'v.id'))
                ->orderBy('v.title')->orderBy('v.id')->paginate(25, ['v.id', 'v.title', 's.number'], 'unassigned')
            : null;

        return view('pengelolaan.review-db', compact('versions', 'unassigned'));
    }

    public function assign(Request $request, string $version): RedirectResponse
    {
        $input = $request->validate(['reviewers' => 'required|string|max:1000']);
        $ids = preg_split('/[\s,]+/', trim($input['reviewers']), -1, PREG_SPLIT_NO_EMPTY);
        $validated = validator(['reviewers' => $ids], [
            'reviewers' => 'required|array|max:20',
            'reviewers.*' => 'required|uuid|distinct:ignore_case',
        ])->validate();
        $ids = array_map(strtolower(...), $validated['reviewers']);

        DB::transaction(function () use ($version, $ids): void {
            $document = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
                ->where('v.id', $version)->lockForUpdate()->first(['v.*', 's.created_by']);
            abort_unless($document, 404);
            abort_unless($document->workflow_status === 'IN_REVIEW' && $document->document_status === null
                && ! $document->published_at && ! $document->established_at
                && ! DB::table('sop_review_steps')->where('version_id', $version)->exists(), 409);

            $users = User::whereIn('id', $ids)->where('is_active', true)->with('roles.permissions')->get()->keyBy('id');
            $steps = [];
            foreach ($ids as $index => $id) {
                $user = $users->get($id);
                if (! $user || $id === $document->created_by || (! $user->isAdministrator() && ! $user->getPermissionsViaRoles()
                    ->contains('name', EnsurePageAccess::permission(EnsurePageAccess::SOP_REVIEW)))) {
                    throw ValidationException::withMessages(['reviewers' => 'Gunakan ID akun aktif yang memiliki izin memberi keputusan pemeriksaan.']);
                }
                $steps[] = ['version_id' => $version, 'position' => $index + 1, 'reviewer_id' => $id];
            }
            DB::table('sop_review_steps')->insert($steps);
        }, 3);

        return redirect()->route('sop.review.index');
    }

    public function show(Request $request, string $version): View
    {
        [$document, $step, $previous] = $this->assignment($request, $version);
        $history = $this->history($version);

        $content = json_decode($document->content, true) ?? [];
        $fields = array_filter($content, is_string(...));
        $procedure = $this->procedureText($content);

        $panel = $request->query('panel');
        if (in_array($panel, ['edit', 'return'], true)) {
            abort_if($panel === 'return' && $document->workflow_status !== 'IN_REVIEW', 409);

            return view('pengelolaan.review-'.$panel.'-form', [
                ...compact('document', 'previous', 'history', 'fields', 'procedure'),
                'inModal' => true,
            ]);
        }

        return view('pengelolaan.review-db', compact('document', 'step', 'previous', 'history', 'fields', 'procedure'));
    }

    public function workspace(Request $request, SopQueries $queries, string $version): View
    {
        $document = $queries->submissions($request)->where('v.id', $version)->first(['v.*', 's.created_by', 's.number']);
        abort_unless($document, 404);

        [$reviewers, $establishers] = $queries->submissionSteps(collect([$version]));
        $reviewSteps = $reviewers->get($version, collect());
        $establishmentSteps = $establishers->get($version, collect());
        $current = $reviewSteps->firstWhere('initialed_at', null);
        $actor = $request->user()->id;
        $canReview = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW);
        $pending = $document->published_at === null && $document->established_at === null && $document->document_status === null;
        $canDecide = $pending && $document->workflow_status === 'IN_REVIEW' && $canReview && $current?->reviewer_id === $actor;
        $canRevise = $pending && $current !== null && $document->workflow_status === 'NEEDS_REVISION'
            && EnsurePageAccess::allows($request, $document->created_by === $actor ? 'pengelolaan.perlu-revisi' : EnsurePageAccess::SOP_REVIEW)
            && DB::table('sop_review_events')->where('version_id', $version)->where('action', 'return')->latest('id')->value('recipient_id') === $actor;
        $canApproveEstablishment = $pending && $document->workflow_status === 'WAITING_ESTABLISHMENT' && $current === null
            && EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH)
            && $establishmentSteps->contains(fn ($step): bool => $step->establisher_id === $actor && $step->approved_at === null);

        $canEdit = $canDecide || $canRevise;
        $history = $canEdit ? $this->history($version) : collect();
        $editors = $canEdit
            ? $history->where('action', 'edit')->pluck('actor_id')
            : DB::table('sop_review_events')->where('version_id', $version)->where('action', 'edit')->pluck('actor_id');
        $previous = $canDecide ? $reviewSteps->where('position', '<', $current->position)->whereNotNull('initialed_at')->last() : null;
        $content = $canEdit ? json_decode($document->content, true) : null;
        $content = is_array($content) ? $content : [];
        $fields = array_filter($content, is_string(...));
        $procedure = $this->procedureText($content);

        return view('pengelolaan.review-workspace', compact(
            'document', 'reviewSteps', 'establishmentSteps', 'current', 'editors', 'history',
            'canEdit', 'canDecide', 'canRevise', 'canApproveEstablishment', 'previous', 'fields', 'procedure',
        ));
    }

    public function update(UpdateSopDraftRequest $request, string $version): RedirectResponse|JsonResponse
    {
        $input = $request->validated();

        DB::transaction(function () use ($request, $version, $input): void {
            [$document, $step, $previous] = $this->assignment($request, $version, true);
            $latestEvent = DB::table('sop_review_events')->where('version_id', $version)->max('id');
            abort_unless((int) $input['event_id'] === (int) $latestEvent, 409);
            $action = $input['action'];
            $revising = $document->workflow_status === 'NEEDS_REVISION';
            abort_if(($revising && ! in_array($action, ['edit', 'resubmit'], true)) || (! $revising && $action === 'resubmit'), 409);
            $updates = ['updated_at' => now()];
            $recipient = null;
            if ($action === 'edit') {
                $updates['visibility'] = $input['visibility'];
                if (isset($input['fields'])) {
                    $fields = $input['fields'];
                    $current = json_decode($document->content, true) ?? [];
                    $text = str_replace(["\r\n", "\r"], "\n", $fields['procedure']);
                    unset($fields['procedure']);
                    if (trim($this->procedureText($current)) !== $text) {
                        $procedure = ['ops' => [['insert' => $text."\n"]]];
                        if (isset($current['ops'])) {
                            $current['ops'] = $procedure['ops'];
                        } else {
                            $current['procedure'] = $procedure;
                        }
                    }
                    $updates['title'] = $fields['title'];
                    $updates['content'] = json_encode(array_replace($current, $fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                } else {
                    $content = json_decode($input['content']);
                    abort_unless(is_object($content) || is_array($content), 422);
                    $updates['content'] = $input['content'];
                }
            }
            if ($action === 'return') {
                abort_if($input['target'] === 'previous' && ! $previous, 422);
                $recipient = $input['target'] === 'previous' ? $previous->reviewer_id : $document->created_by;
                $updates['workflow_status'] = 'NEEDS_REVISION';
            }
            if ($action === 'resubmit') {
                $updates['workflow_status'] = 'IN_REVIEW';
            }
            if ($action === 'initial') {
                DB::table('sop_review_steps')->where('version_id', $version)->where('position', $step->position)
                    ->update(['initialed_at' => now()]);
                if (! DB::table('sop_review_steps')->where('version_id', $version)->whereNull('initialed_at')->exists()) {
                    $updates['workflow_status'] = 'WAITING_ESTABLISHMENT';
                }
            }

            DB::table('sop_versions')->where('id', $version)->update($updates);
            DB::table('sop_review_events')->insert([
                'version_id' => $version, 'actor_id' => $request->user()->id,
                'recipient_id' => $recipient, 'action' => $action, 'position' => $step->position,
                'note' => $input['note'] ?? null, 'created_at' => now(),
            ]);
        }, 3);

        $response = match ($input['action']) {
            'edit' => ($request->boolean('from_submission')
                ? redirect()->route('pengelolaan.dalam-pengajuan')
                : redirect()->route('sop.review.show', $version))->with('review_status', 'Perubahan SOP disimpan.'),
            'initial' => redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'SOP disetujui dan diteruskan ke tahap berikutnya.'),
            'return' => redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'SOP dikembalikan beserta alasannya.'),
            'resubmit' => redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'SOP diajukan ulang.'),
        };

        return $request->expectsJson()
            ? response()->json(['redirect' => $response->getTargetUrl()])
            : $response;
    }

    private function history(string $version): Collection
    {
        return DB::table('sop_review_events as e')->join('users as u', 'u.id', '=', 'e.actor_id')
            ->where('e.version_id', $version)->orderByDesc('e.id')->get(['e.*', 'u.name']);
    }

    private function procedureText(array $fields): string
    {
        return collect($fields['procedure']['ops'] ?? $fields['ops'] ?? [])
            ->pluck('insert')->filter(fn ($insert) => is_string($insert))->implode('');
    }

    /** @return array{stdClass, stdClass, ?stdClass} */
    private function assignment(Request $request, string $version, bool $lock = false): array
    {
        abort_unless($request->user()->is_active, 403);
        $document = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->where('v.id', $version)->when($lock, fn ($query) => $query->lockForUpdate())
            ->first(['v.*', 's.created_by']);
        abort_unless($document && in_array($document->workflow_status, ['IN_REVIEW', 'NEEDS_REVISION'], true), 404);
        abort_if($document->published_at || $document->established_at || $document->document_status !== null, 409);
        $step = DB::table('sop_review_steps')->where('version_id', $version)->whereNull('initialed_at')->orderBy('position')->first();
        abort_unless($step, 404);

        $recipient = $step->reviewer_id;
        $permission = EnsurePageAccess::SOP_REVIEW;
        if ($document->workflow_status === 'NEEDS_REVISION') {
            $recipient = DB::table('sop_review_events')->where('version_id', $version)->where('action', 'return')
                ->latest('id')->value('recipient_id');
            if ($recipient === $document->created_by) {
                $permission = 'pengelolaan.perlu-revisi';
            }
        }
        abort_unless($request->user()->id === $recipient && EnsurePageAccess::allows($request, $permission), 403);

        $previous = DB::table('sop_review_steps')->where('version_id', $version)->where('position', '<', $step->position)
            ->whereNotNull('initialed_at')->orderByDesc('position')->first();

        return [$document, $step, $previous];
    }
}
