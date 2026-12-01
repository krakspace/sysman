<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $history = DB::table('sop_review_events as e')->join('users as u', 'u.id', '=', 'e.actor_id')
            ->where('e.version_id', $version)->orderByDesc('e.id')->get(['e.*', 'u.name']);

        return view('pengelolaan.review-db', compact('document', 'step', 'previous', 'history'));
    }

    public function update(Request $request, string $version): RedirectResponse
    {
        $input = $request->validate([
            'action' => 'required|in:edit,initial,return,resubmit',
            'target' => 'required_if:action,return|in:drafter,previous',
            'note' => 'required_if:action,return|nullable|string|max:4000',
            'visibility' => 'required_if:action,edit|in:Public,Private',
            'content' => 'required_if:action,edit|json|max:2000000',
            'event_id' => 'required|integer|min:0',
        ]);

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
                $content = json_decode($input['content']);
                abort_unless(is_object($content) || is_array($content), 422);
                $updates += ['content' => $input['content'], 'visibility' => $input['visibility']];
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

        return redirect()->route($input['action'] === 'edit' ? 'sop.review.show' : 'sop.review.index', $input['action'] === 'edit' ? ['version' => $version] : []);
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
