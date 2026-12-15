<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Requests\SopReview\AssignSopReviewersRequest;
use App\Http\Requests\SopReview\UpdateSopReviewRequest;
use App\Models\User;
use App\Services\Sop\SimsopDocument;
use App\Services\Sop\SimsopWorkflow;
use App\Services\Sop\SopActivity;
use App\Services\Sop\SopApprovalPreview;
use App\Services\Sop\SopProcedure;
use App\Services\Sop\SopQueries;
use App\Services\Sop\SopVersionWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class SopReviewController extends Controller
{
    public function __construct(private SopVersionWorkflow $workflow, private SopActivity $activity, private SopApprovalPreview $approvalPreview) {}

    public function index(Request $request, SopQueries $queries): View|Response
    {
        abort_unless($request->user()->is_active, 403);

        if (SopQueries::usesSimsop()) {
            abort_if($request->expectsJson(), 410, __('Gunakan Pratinjau untuk membuka daftar dokumen SOP.'));
            abort_unless(EnsurePageAccess::allows($request, 'pengelolaan.dalam-pengajuan'), 403);

            $search = trim($request->validate(['q' => ['nullable', 'string', 'max:180']])['q'] ?? '');
            $workspaceId = filter_var($request->query('workspace'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
            $pending = $queries->simsopPending($request)->select(SimsopDocument::LIST_COLUMNS);
            $published = $queries->simsopLibrary($request, [true, false])->select(SimsopDocument::LIST_COLUMNS);
            $versions = DB::query()->fromSub($pending->unionAll($published), 'documents')
                ->when($search !== '', fn ($documents) => $documents->where(fn ($fields) => $fields
                    ->whereLike('title', "%{$search}%")->orWhereLike('number', "%{$search}%")))
                ->when($workspaceId !== null, fn ($documents) => $documents->orderByRaw('case when id = ? then 0 else 1 end', [$workspaceId]))
                ->orderByRaw("case when document_status is null and workflow_status <> 'ESTABLISHED' then 0 else 1 end")
                ->orderByDesc('created_at')->orderByDesc('id')->simplePaginate(25)->appends(['q' => $search, 'workspace' => $workspaceId]);

            $view = view('pengelolaan.review-db', compact('versions', 'search', 'workspaceId') + ['usesPartinjau' => true]);

            return $request->boolean('cards')
                ? response($view->fragment('partinjau-cards'))->header('Cache-Control', 'private, no-store')
                : $view;
        }

        $actor = $request->user()->id;
        $reviewer = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW);
        $draft = SopVersionWorkflow::isDrafter($request->user());
        $organization = SopVersionWorkflow::organization($request->user());

        $versions = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->where(function ($query) use ($actor, $reviewer, $draft, $organization): void {
                $query->whereRaw('1 = 0');
                if ($reviewer) {
                    $query->orWhere(fn ($review) => $review->where('v.workflow_status', 'IN_REVIEW')
                        ->whereRaw('v.id in (select version_id from sop_review_steps step where step.reviewer_id = ? and step.initialed_at is null and step.position = (select min(position) from sop_review_steps where version_id = step.version_id and initialed_at is null))', [$actor]));
                }
                if ($draft) {
                    $query->orWhere(fn ($revision) => $revision->where('v.workflow_status', 'NEEDS_REVISION')
                        ->where(fn ($owner) => $organization === '' ? $owner->where('s.created_by', $actor) : $owner->where('s.organization_id', $organization))
                        ->whereNotExists(fn ($child) => $child->selectRaw('1')->from('sop_versions as child')->whereColumn('child.previous_version_id', 'v.id')));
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

    public function assign(AssignSopReviewersRequest $request, string $version): RedirectResponse
    {
        $ids = array_map(strtolower(...), $request->validated('reviewers'));

        DB::transaction(function () use ($request, $version, $ids): void {
            $document = $this->document($version, lock: true);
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
            $this->activity->record($version, $request->user(), 'approvers_changed', changes: [
                'stage' => 'reviewer', 'before' => [], 'after' => $ids,
            ], recipients: [$ids[0]]);
        }, 3);

        return redirect()->route('sop.review.index');
    }

    public function show(Request $request, string $version): View|JsonResponse
    {
        $actor = $request->user();
        $draft = $this->workflow->versions()->where('v.id', $version)->where('v.workflow_status', 'DRAFT')
            ->first(['v.*', 's.organization_id', 's.created_by', 's.number']);
        if ($draft !== null && $this->workflow->owns($actor, $draft)) {
            $detail = $this->workflow->detail($actor, $draft);
            $fields = is_array($detail['document']) ? $detail['document'] : [];
            $procedure = $this->procedureText($fields);

            return view('pengelolaan.revision-db', ['document' => $draft, ...compact('detail', 'fields', 'procedure')]);
        }

        [$document, $step] = $this->assignment($request, $version);
        $panel = $request->query('panel');
        abort_if($document->workflow_status === 'WAITING_ESTABLISHMENT' && $panel !== 'return', 409);
        abort_if($document->workflow_status === 'NEEDS_REVISION' && $panel === 'return', 409);

        $history = DB::table('sop_review_events as e')->join('users as u', 'u.id', '=', 'e.actor_id')
            ->where('e.version_id', $version)->orderByDesc('e.id')->get(['e.*', 'u.name']);

        $this->activity->record($version, $request->user(), 'version_viewed');
        $decoded = json_decode($document->content, true);
        $content = is_array($decoded) ? $decoded : [];
        $fields = Arr::only(array_filter($content, is_string(...)), ['unit', 'definition', 'purpose', 'policy', 'related']);
        $procedure = $this->procedureText($content);
        $relatedUnitOptions = $panel === 'edit' || $document->workflow_status === 'NEEDS_REVISION'
            ? $this->workflow->organizations()
            : [];

        if (in_array($panel, ['edit', 'return'], true)) {
            if ($request->expectsJson()) {
                $form = ['event_id' => $history->first()->id ?? 0, 'csrf_token' => csrf_token()];
                if ($panel === 'edit') {
                    $form['visibility'] = $document->visibility;
                    $form['fields'] = $fields + ['title' => $document->title, 'procedure' => $procedure];
                    $form['related_unit_options'] = array_values($relatedUnitOptions);
                }

                return response()->json($form)->header('Cache-Control', 'private, no-store');
            }

            return view('partials.sop.review.'.$panel.'-form', [
                ...compact('document', 'history', 'fields', 'procedure', 'relatedUnitOptions'),
                'inModal' => true,
            ]);
        }

        $detail = $this->workflow->detail($actor, $document);
        $unitAccess = $detail['unit_access'];

        return view('pengelolaan.review-db', compact('document', 'step', 'history', 'fields', 'procedure', 'relatedUnitOptions', 'detail', 'unitAccess'));
    }

    public function workspace(Request $request, SopQueries $queries, SimsopWorkflow $simsop, string $version): View|JsonResponse
    {
        if (SopQueries::usesSimsop()) {
            $id = filter_var($version, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($id === false, 404);
            $columns = [...SimsopDocument::DETAIL_COLUMNS, 'state.published_at'];
            $document = $queries->simsopPending($request)->where('s.id', $id)->first($columns)
                ?? $queries->simsopLibrary($request, [true, false])->where('s.id', $id)->first($columns);
            abort_unless($document, 404);

            $partinjau = $request->boolean('partinjau') && $request->expectsJson();
            $workspace = $simsop->workspace($request, $document, includeTracking: $partinjau);
            $simsopAction = route('simsop.decide', $id);

            if (! $partinjau && $request->query('panel') === 'return') {
                abort_unless($workspace['detail']['can_return'], 403);

                return view('pengelolaan.review-workspace', $workspace + compact('document', 'simsopAction')
                    + ['usesSimsop' => true, 'returnOnly' => true]);
            }

            $fields = SimsopDocument::preview($document);
            $procedure = implode('', array_column($fields['procedure']['ops'], 'insert'));
            $relatedUnitOptions = $workspace['canEdit'] ? $this->workflow->organizations() : [];

            if ($partinjau) {
                return response()->json([
                    'pdf' => $fields,
                    'tracking' => $workspace['partinjauTracking'],
                    'approval' => $workspace['detail']['can_approve'] ? $simsop->offer($request, $document, $fields) : null,
                    'edit_form' => $workspace['canEdit'] ? view('partials.sop.review.edit-form', $workspace + compact(
                        'document', 'fields', 'procedure', 'relatedUnitOptions', 'simsopAction',
                    ) + ['inModal' => false, 'partinjau' => true])->render() : null,
                ], headers: ['Cache-Control' => 'private, no-store']);
            }

            $tracking = DB::table('sop_activities')->where('sop_id', $id)->orderByDesc('created_at')->orderByDesc('id')
                ->simplePaginate(25, ['action', 'actor_name', 'note', 'created_at', 'changes'], 'tracking_page')
                ->appends($request->only('panel'));
            $history = $tracking->getCollection()->map(fn (stdClass $event) => [
                'action' => $event->action, 'actor_name' => $event->actor_name, 'note' => $event->note,
                'created_at' => $event->created_at, 'changes' => json_decode($event->changes ?? '', true),
            ]);
            $timeline = $this->workspaceTimeline($history, collect(), $tracking->onFirstPage());

            return view('pengelolaan.review-workspace', $workspace + compact('document', 'fields', 'procedure', 'relatedUnitOptions', 'timeline', 'tracking')
                + ['usesSimsop' => true, 'simsopAction' => $simsopAction]);
        }

        abort_unless(Str::isUuid($version), 404);
        $document = $this->workflow->allowedVersion($request->user(), $version);
        $detail = $this->workflow->detail($request->user(), $document);
        [$reviewers, $establishers] = $queries->submissionSteps(collect([$version]));
        $reviewSteps = $reviewers->get($version, collect());
        $establishmentSteps = $establishers->get($version, collect());
        $history = DB::table('sop_review_events as event')->join('users as actor', 'actor.id', '=', 'event.actor_id')
            ->where('event.version_id', $version)->orderByDesc('event.id')->get(['event.*', 'actor.name']);
        $revision = $document->workflow_status === 'NEEDS_REVISION'
            ? $history->first(fn ($entry): bool => in_array($entry->action, ['return', 'return_establishment'], true))
            : null;
        $current = $reviewSteps->firstWhere('initialed_at', null);
        $currentApprover = $detail['current_approver'];
        $canEdit = $detail['can_edit'];
        $fields = array_filter(is_array($detail['document']) ? $detail['document'] : [], is_string(...));
        $procedure = $this->procedureText(is_array($detail['document']) ? $detail['document'] : []);
        $relatedUnitOptions = $canEdit ? $this->workflow->organizations() : [];
        $tracking = $this->activity->history($version, includeViews: false, pageName: 'tracking_page')
            ->appends($request->only('panel'));
        $timeline = $this->workspaceTimeline(collect($tracking->items()), $history, $tracking->onFirstPage());

        return view('pengelolaan.review-workspace', compact(
            'document', 'detail', 'reviewSteps', 'establishmentSteps', 'history', 'revision',
            'current', 'currentApprover', 'canEdit', 'fields', 'procedure', 'relatedUnitOptions', 'timeline', 'tracking',
        ));
    }

    /** @param Collection<int, stdClass> $history */
    private function workspaceTimeline(Collection $activities, Collection $history, bool $firstPage): Collection
    {
        $activities = $activities->isNotEmpty() || ! $firstPage ? $activities : $history->map(fn (stdClass $event): array => [
            'action' => $event->action, 'actor_name' => $event->name, 'note' => $event->note,
            'created_at' => $event->created_at, 'changes' => null,
        ]);
        $changedApprovers = $activities->where('action', 'approvers_changed')->flatMap(fn (array $event): array => [
            ...($event['changes']['before'] ?? []), ...($event['changes']['after'] ?? []),
        ])->unique();
        $names = $changedApprovers->isEmpty() ? collect() : DB::table('users')->whereIn('id', $changedApprovers)->pluck('name', 'id');

        return $activities->map(function (array $event) use ($names): array {
            $changes = $event['changes'] ?? [];
            $before = $changes['before'] ?? [];
            $after = $changes['after'] ?? [];
            $approvers = fn (array $ids): array => array_map(fn (string $id): array => [
                'name' => $names->get($id) ?? $id, 'role' => ucfirst($changes['stage'] ?? ''),
            ], $ids);

            return [
                'action' => $event['action'], 'name' => $event['actor_name'], 'note' => $event['note'],
                'time' => Carbon::parse($event['created_at'])->setTimezone('Asia/Jakarta'),
                'changes' => $changes,
                'visibility_change' => $event['action'] === 'visibility_changed' ? $changes : ($changes['visibility'] ?? []),
                'approver_changes' => $event['action'] === 'approvers_changed' ? [
                    'added' => $approvers(array_diff($after, $before)),
                    'removed' => $approvers(array_diff($before, $after)),
                    'order' => $before !== $after ? array_column($approvers($after), 'name') : [],
                ] : [],
            ];
        })->groupBy(fn (array $event): string => $event['time']->toDateString());
    }

    public function update(UpdateSopReviewRequest $request, string $version): RedirectResponse|JsonResponse
    {
        $input = $request->validated();
        if ($input['action'] === 'approve_invitation') {
            $actor = $request->user();
            $document = $this->workflow->approveInvitation($actor, $version, $input['invited_unit_id']);

            return $request->expectsJson()
                ? response()->json($this->workflow->detail($actor, $document))
                : redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'Undangan unit disetujui.');
        }

        DB::transaction(function () use ($request, $version, $input): void {
            [$document, $step] = $this->assignment($request, $version, lock: true);
            $latestEvent = DB::table('sop_review_events')->where('version_id', $version)->max('id');
            $action = $input['action'];
            abort_unless((int) $input['event_id'] === (int) $latestEvent, 409, $action === 'initial'
                ? 'SOP telah berubah. Buka kembali pratinjau sebelum menyetujui.'
                : 'SOP telah berubah. Buka kembali formulir sebelum menyimpan.');
            $allowedActions = match ($document->workflow_status) {
                'NEEDS_REVISION' => [],
                'WAITING_ESTABLISHMENT' => ['return', 'reject'],
                'IN_REVIEW' => ['edit', 'initial', 'return', 'reject'],
            };
            abort_unless($document->document_status === null && in_array($action, $allowedActions, true), 409);
            $updates = ['updated_at' => now()];
            $eventAction = $action;
            $recipient = null;
            if ($action === 'edit') {
                $updates['visibility'] = $input['visibility'];
                if ($input['visibility'] === 'Shared' && strtolower($document->visibility) !== 'shared') {
                    throw ValidationException::withMessages(['visibility' => 'Pilih unit tambahan ketika mengatur akses draf.']);
                }
                if (isset($input['fields'])) {
                    $fields = $input['fields'];
                    $decoded = json_decode($document->content, true);
                    $current = is_array($decoded) ? $decoded : [];
                    $text = str_replace(["\r\n", "\r"], "\n", $fields['procedure']);
                    unset($fields['procedure']);
                    $procedure = trim($this->procedureText($current)) === $text
                        ? SopProcedure::trimEdges(SopProcedure::clean($current['procedure'] ?? ['ops' => $current['ops'] ?? []]))
                        : ['ops' => [['insert' => $text."\n"]]];

                    if (isset($current['ops']) && ! isset($current['procedure'])) {
                        $current['ops'] = $procedure['ops'];
                    } else {
                        unset($current['ops']);
                        $current['procedure'] = $procedure;
                    }
                    $updates['title'] = $fields['title'];
                    $updates['content'] = json_encode(array_replace($current, $fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                } else {
                    $updates['content'] = json_encode($input['content'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
            }
            $actor = $request->user();
            if ($action === 'edit') {
                if (strtolower($document->visibility) === 'shared' && $updates['visibility'] !== 'Shared') {
                    $units = $this->workflow->sharedUnits($version);
                    $this->workflow->syncSharedUnits($version, []);
                    $updates['shared_access_approved_at'] = null;
                    $this->activity->record($version, $actor, 'shared_units_changed', changes: ['before' => $units, 'after' => []]);
                }
                if (json_decode($updates['content'], true) !== json_decode($document->content, true)
                    || strcasecmp($updates['visibility'], $document->visibility) !== 0
                    || ($updates['title'] ?? $document->title) !== $document->title) {
                    $this->workflow->invalidateReviews($version, $actor);
                }
                $this->workflow->recordEdit($document, $actor, $updates);
            }
            if (in_array($action, ['return', 'reject'], true)) {
                $recipient = $document->created_by;
                $eventAction = $document->workflow_status === 'WAITING_ESTABLISHMENT' ? 'return_establishment' : 'return';
                $this->workflow->returnForRevision($document, $actor, $action, $input['note']);
            }
            if ($action === 'initial') {
                $this->approvalPreview->requireConfirmation($request, $document, 'reviewer', (int) $latestEvent, $input);
                $signature = $this->workflow->approvalSnapshot($actor, 'reviewer', $input['approval_method'] ?? 'signature');
                $this->workflow->approveSharedAccess($document, $actor);
                $steps = DB::table('sop_review_steps')->where('version_id', $version);
                (clone $steps)->where('position', $step->position)->update(['initialed_at' => now(), ...$signature]);
                $next = $steps->whereNull('initialed_at')->orderBy('position')->value('reviewer_id');
                if ($next === null) {
                    $updates['workflow_status'] = 'WAITING_ESTABLISHMENT';
                    $next = DB::table('sop_establishment_steps')->where('version_id', $version)
                        ->whereNull('approved_at')->orderBy('position')->value('establisher_id');
                }
                unset($signature['verification_token']);
                $drafters = $this->workflow->draftersForVersion($document);
                $this->activity->record($version, $actor, 'review_approved', changes: $signature,
                    recipients: $next === null ? $drafters : [$next, ...$drafters]);
            }

            DB::table('sop_versions')->where('id', $version)->update($updates);
            DB::table('sop_review_events')->insert([
                'version_id' => $version, 'actor_id' => $request->user()->id,
                'recipient_id' => $recipient, 'action' => $eventAction, 'position' => $step->position,
                'note' => $input['note'] ?? null, 'created_at' => now(),
            ]);
        }, 3);

        $response = match ($input['action']) {
            'edit' => ($request->boolean('from_submission')
                ? redirect()->route('pengelolaan.dalam-pengajuan')
                : redirect()->route('sop.review.show', $version))->with('review_status', 'Perubahan SOP disimpan.'),
            'initial' => redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'SOP disetujui dan diteruskan ke tahap berikutnya.'),
            'return', 'reject' => redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'SOP dikembalikan ke Drafter beserta catatan revisi.'),
            'resubmit' => abort(409, 'Buat versi revisi dari draf yang dikembalikan.'),
        };

        return $request->expectsJson()
            ? response()->json(['redirect' => $response->getTargetUrl()])
            : $response;
    }

    private function procedureText(array $fields): string
    {
        $procedure = SopProcedure::clean($fields['procedure'] ?? ['ops' => $fields['ops'] ?? []]);

        return implode('', array_column($procedure['ops'], 'insert'));
    }

    private function document(string $version, bool $lock): stdClass
    {
        $document = DB::table('sop_versions as v')->select('v.*')
            ->selectSub(DB::table('sops as s')->select('s.created_by')->whereColumn('s.id', 'v.sop_id'), 'created_by')
            ->selectSub(DB::table('sops as s')->select('s.organization_id')->whereColumn('s.id', 'v.sop_id'), 'organization_id')
            ->selectSub(DB::table('sops as s')->select('s.number')->whereColumn('s.id', 'v.sop_id'), 'number')
            ->where('v.id', $version)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($document, 404);

        return $document;
    }

    /** @return array{stdClass, stdClass} */
    private function assignment(Request $request, string $version, bool $lock = false): array
    {
        abort_unless($request->user()->is_active, 403);
        $document = $lock ? $this->workflow->lockVersion($version) : $this->document($version, false);
        abort_unless(in_array($document->workflow_status, ['IN_REVIEW', 'NEEDS_REVISION', 'WAITING_ESTABLISHMENT'], true), 404);
        abort_if($document->published_at || $document->established_at
            || ($document->document_status !== null && $document->workflow_status !== 'NEEDS_REVISION'), 409);

        $actor = $request->user()->id;
        if ($document->workflow_status === 'NEEDS_REVISION') {
            abort_unless($this->workflow->owns($request->user(), $document), 403);
            $step = DB::table('sop_review_events')->where('version_id', $version)
                ->whereIn('action', ['return', 'return_establishment'])->latest('id')->first();
            abort_unless($step, 404);
        } elseif ($document->workflow_status === 'WAITING_ESTABLISHMENT') {
            $step = DB::table('sop_establishment_steps')->where('version_id', $version)
                ->whereNull('approved_at')->orderBy('position')->first();
            abort_unless($step && $step->establisher_id === $actor && EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH), 403);
        } else {
            $step = DB::table('sop_review_steps')->where('version_id', $version)->whereNull('initialed_at')->orderBy('position')->first();
            abort_unless($step, 404);
            abort_unless($step->reviewer_id === $actor && EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW), 403);
        }

        return [$document, $step];
    }
}
