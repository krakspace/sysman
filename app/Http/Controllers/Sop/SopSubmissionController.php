<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Requests\SopSubmission\EstablishSopRequest;
use App\Http\Requests\SopSubmission\ManageSopLifecycleRequest;
use App\Http\Requests\SopSubmission\StoreSopSubmissionRequest;
use App\Http\Requests\SopSubmission\SubmitSopDocumentRequest;
use App\Models\User;
use App\Services\Sop\SimsopDocument;
use App\Services\Sop\SimsopDrafters;
use App\Services\Sop\SimsopSubmission;
use App\Services\Sop\SimsopWorkflow;
use App\Services\Sop\SopActivity;
use App\Services\Sop\SopApprovalPreview;
use App\Services\Sop\SopApprovalWorkflow;
use App\Services\Sop\SopDefaultApprovalResolver;
use App\Services\Sop\SopProcedure;
use App\Services\Sop\SopQueries;
use App\Services\Sop\SopUnitAccess;
use App\Services\Sop\SopVersionWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SopSubmissionController extends Controller
{
    public function __construct(private SopVersionWorkflow $versions, private SopActivity $activity, private SopApprovalPreview $approvalPreview) {}

    public function draft(Request $request, SopApprovalWorkflow $workflow, SopQueries $queries, SopUnitAccess $unitAccess): View
    {
        $usesSimsop = SopQueries::usesSimsop();
        $revisions = $usesSimsop ? $queries->pendingSimsopRevisions($request) : $queries->pendingRevisions($request);
        $people = $this->eligible($request, simsop: $usesSimsop);
        $relatedUnits = $this->versions->organizations();
        $owner = SopVersionWorkflow::organization($request->user('web'));
        $organizations = $this->organizations($request, $usesSimsop);
        $defaultRelatedUnit = $relatedUnits[$owner]
            ?? $organizations[$owner]
            ?? ($owner !== '' ? $owner : '');

        return view('pengelolaan.draf-sop', [
            'usesSimsop' => $usesSimsop,
            'revisions' => $revisions->simplePaginate(25, pageName: 'revisi'),
            'approvalSettings' => $usesSimsop ? null : $workflow->draftSettings($request->user('web')),
            'organizations' => $organizations,
            'relatedUnitOptions' => $relatedUnits,
            'defaultRelatedUnit' => $defaultRelatedUnit,
            'autoApprovalUrl' => $usesSimsop ? route('pengelolaan.draf-sop.auto-approval') : '',
            'unitAccess' => $unitAccess->selections(null, $owner, $relatedUnits, true),
            'reviewers' => ($people[EnsurePageAccess::SOP_REVIEW] ?? collect())->values(),
            'establishers' => ($people[EnsurePageAccess::SOP_ESTABLISH] ?? collect())->values(),
        ]);
    }

    public function autoApprovalRoute(Request $request, SopDefaultApprovalResolver $resolver): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => 'nullable|string|max:120',
        ]);

        $actor = $request->user('web');
        $ownOrg = SopVersionWorkflow::organization($actor);
        $requestedOrg = trim((string) ($validated['organization_id'] ?? ''));

        if (! EnsureSuperAdmin::allows($request) && $ownOrg !== '') {
            $requestedOrg = $ownOrg;
        }

        $people = $this->eligible($request, simsop: SopQueries::usesSimsop());

        return response()->json($resolver->resolve(
            $actor,
            $requestedOrg !== '' ? $requestedOrg : null,
            ($people[EnsurePageAccess::SOP_REVIEW] ?? collect())->values(),
            ($people[EnsurePageAccess::SOP_ESTABLISH] ?? collect())->values(),
        ))->header('Cache-Control', 'private, no-store');
    }

    public function storeLegacy(StoreSopSubmissionRequest $request, string $draft, SopApprovalWorkflow $workflow): JsonResponse
    {
        abort_if(SopQueries::usesSimsop(), 409, 'Pengajuan SOP belum tersedia di SIMSOP.');

        return response()->json($workflow->submit($request->user('web'), $draft, $request->validated()));
    }

    public function store(SubmitSopDocumentRequest $request, SimsopSubmission $simsop): JsonResponse
    {
        $input = $request->validated();
        $actor = $request->user();
        if (SopQueries::usesSimsop()) {
            return response()->json($simsop->submit($actor, $input));
        }

        $number = DB::transaction(function () use ($request, $input, $actor): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('sops')->where('created_by', $actor->id)->where('submission_key', $input['draft_key'])->first(['id', 'number']);
            if ($existing !== null) {
                return ['number' => $existing->number, 'sop_id' => $existing->id, 'version_id' => DB::table('sop_versions')
                    ->where('sop_id', $existing->id)->where('revision', 1)->value('id')];
            }
            $organization = $input['organization_id'] ?? SopVersionWorkflow::organization($actor);
            $units = $this->versions->validateSharedUnits(strtolower($input['visibility']), $input['shared_unit_ids'] ?? [], $organization);

            $reviewerIds = array_map(strtolower(...), $input['reviewers']);
            $establisherIds = array_map(strtolower(...), $input['establishers']);
            $people = $units === [] ? $this->eligible($request, [...$reviewerIds, ...$establisherIds]) : array_combine(
                [EnsurePageAccess::SOP_REVIEW, EnsurePageAccess::SOP_ESTABLISH],
                array_map(collect(...), $this->versions->candidates($actor, (object) ['organization_id' => $organization, 'created_by' => $actor->id], $units)),
            );
            foreach (['reviewers' => [EnsurePageAccess::SOP_REVIEW, $reviewerIds], 'establishers' => [EnsurePageAccess::SOP_ESTABLISH, $establisherIds]] as $field => [$permission, $ids]) {
                if (array_diff($ids, $people[$permission]->pluck('id')->all())) {
                    throw ValidationException::withMessages([$field => 'Pilih akun aktif dengan izin yang sesuai.']);
                }
            }

            $document = $input['document'];
            if (isset($input['organization_id'])) {
                $document['unit'] = SopQueries::organizationNames()[$organization] ?? $document['unit'];
            }
            $document['number'] = $this->versions->nextNumber($organization);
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

            $this->versions->syncSharedUnits($version, $units);
            $this->versions->saveUnitAccess($actor, (object) [
                'id' => $version, 'organization_id' => $organization, 'visibility' => $input['visibility'],
            ], $input);
            if ($units !== []) {
                $this->activity->record($version, $actor, 'shared_units_changed', changes: ['before' => [], 'after' => $units]);
            }
            $this->activity->record($version, $actor, 'submitted', changes: [
                'reviewer_ids' => $reviewerIds, 'establisher_ids' => $establisherIds, 'visibility' => strtolower($input['visibility']),
            ], recipients: [$reviewerIds[0]]);

            return ['number' => $document['number'], 'sop_id' => $sop, 'version_id' => $version];
        }, 3);

        return response()->json($number);
    }

    public function index(Request $request, SopQueries $queries, SimsopWorkflow $simsop): View|Response
    {
        $search = $request->string('q')->trim()->limit(180, '')->toString();
        if (SopQueries::usesSimsop()) {
            $workspaceId = filter_var($request->query('workspace'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
            $canDraft = SimsopDrafters::canDraft($request->user('web'));
            $versions = $queries->searchSimsop($queries->simsopPending($request), $search)
                ->select(SimsopDocument::LIST_COLUMNS)
                ->when($canDraft, fn (Builder $documents) => $documents->addSelect('s.reference_id')
                    ->selectSub(SimsopDrafters::assignedDrafter(), 'assigned_drafter_id'))
                ->selectSub(DB::table('sop_activities')->whereColumn('sop_id', 's.id')->where('action', 'revision_submitted')
                    ->oldest('id')->limit(1)->select('created_at'), 'revision_submitted_at')
                ->when($workspaceId !== null, fn (Builder $documents) => $documents->orderByRaw('case when s.id = ? then 0 else 1 end', [$workspaceId]))
                ->orderByDesc('s.created_at')->orderBy('s.id')->simplePaginate(25)->appends(['q' => $search, 'workspace' => $workspaceId]);
            $simsopReviewers = DB::table('sop_reviewers')->whereNull('deleted_at')->whereIn('sop_id', $versions->pluck('id'))
                ->whereNotNull('employee_name')->orderBy('sort')->orderBy('id')->get(['sop_id', 'employee_name'])->groupBy('sop_id');
            $simsopTurns = $simsop->turns($request, $versions->getCollection());
            $waitingSince = DB::table('sop_activities')->whereIn('sop_id', $versions->pluck('id'))
                ->whereIn('action', ['submitted', 'revision_submitted', 'resubmitted', 'review_approved', 'establishment_approved', 'review_edited', 'approvers_changed'])
                ->selectRaw('sop_id, max(created_at) as waiting_since')->groupBy('sop_id')->pluck('waiting_since', 'sop_id');

            $view = view('pengelolaan.review-db', compact('versions', 'search', 'workspaceId', 'simsopReviewers', 'simsopTurns', 'waitingSince') + [
                'usesPartinjau' => true,
                'fromSubmissions' => true,
                'canManageSimsop' => EnsureSuperAdmin::allows($request),
                'organizationNames' => SopQueries::organizationNames(),
            ]);

            return $request->boolean('cards')
                ? response($view->fragment('partinjau-cards'))->header('Cache-Control', 'private, no-store')
                : $view;
        }

        $query = $this->visible($request);
        $versions = $query->when($search !== '', fn ($query) => $query->where(fn ($fields) => $fields
            ->whereLike('v.title', "%{$search}%")->orWhereLike('s.number', "%{$search}%")->orWhereLike('s.organization_id', "%{$search}%")))
            ->orderByDesc('v.created_at')->orderBy('v.id')->paginate(25, ['v.id', 'v.title', 'v.workflow_status', 'v.document_status', 'v.created_at', 's.number', 's.organization_id', 's.created_by'])->withQueryString();
        $ids = $versions->pluck('id');
        $reviewers = DB::table('sop_review_steps as step')->join('users as u', 'u.id', '=', 'step.reviewer_id')
            ->whereIn('step.version_id', $ids)->orderBy('step.position')->get(['step.*', 'u.name'])->groupBy('version_id');
        $establishers = DB::table('sop_establishment_steps as step')->join('users as u', 'u.id', '=', 'step.establisher_id')
            ->whereIn('step.version_id', $ids)->orderBy('step.position')->get(['step.*', 'u.name'])->groupBy('version_id');

        $edits = DB::table('sop_review_events')->whereIn('version_id', $ids)->where('action', 'edit')
            ->get(['version_id', 'actor_id'])->groupBy('version_id');
        $owned = $versions->getCollection()->filter(fn (object $version): bool => $this->versions->owns($request->user(), $version))
            ->pluck('id')->flip();

        return view('pengelolaan.dalam-pengajuan', compact('versions', 'reviewers', 'establishers', 'search', 'edits', 'owned'));
    }

    public function establish(EstablishSopRequest $request, string $version): RedirectResponse|JsonResponse
    {
        $input = $request->validated();

        $final = DB::transaction(function () use ($request, $version, $input): bool {
            $document = $this->versions->lockVersion($version);
            $actor = $request->user();
            $sop = $document->sop_id;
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
            $latestEvent = (int) (clone $events)->max('id');
            abort_unless(isset($input['event_id'])
                ? (int) $input['event_id'] === $latestEvent
                : ! $events->where('action', 'return_establishment')->exists(), 409, 'SOP telah berubah. Buka kembali pratinjau sebelum menyetujui.');

            $pending = DB::table('sop_establishment_steps')->where('version_id', $version)->whereNull('approved_at');
            abort_unless((clone $pending)->orderBy('position')->value('establisher_id') === $actor->id, 403);
            $this->approvalPreview->requireConfirmation($request, $document, 'establisher', $latestEvent, $input);
            $now = now();
            $signature = $this->versions->approvalSnapshot($actor, 'establisher', $input['approval_method'] ?? 'signature');
            $assignment->update(['approved_at' => $now, ...$signature]);
            $next = $pending->orderBy('position')->value('establisher_id');
            unset($signature['verification_token']);
            $drafters = $this->versions->draftersForVersion($document);
            $this->activity->record($version, $actor, 'establishment_approved', changes: $signature,
                recipients: $next === null ? [] : [$next, ...$drafters]);
            if ($next !== null) {
                return false;
            }

            $active = DB::table('sop_versions')->where('sop_id', $sop)->where('document_status', 'ACTIVE')->first();
            if ($active !== null) {
                abort_if($active->revision > $document->revision, 409);
                $this->versions->archive($active, $actor);
            }
            DB::table('sop_versions')->where('id', $version)->update([
                'workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE',
                'established_at' => $now, 'published_at' => $now, 'effective_date' => $now->toDateString(),
                'updated_at' => $now,
            ]);

            $this->activity->record($version, $actor, 'established', recipients: $drafters);

            return true;
        }, 3);

        $response = redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', $final
            ? 'SOP berhasil ditetapkan dan sudah berlaku di Pustaka SOP.'
            : 'Persetujuan dicatat. Menunggu Establisher lainnya.');

        return $request->expectsJson()
            ? response()->json(['version_id' => $version, 'established' => $final, 'redirect' => $response->getTargetUrl()])
            : $response;
    }

    public function lifecycle(ManageSopLifecycleRequest $request, string $version): RedirectResponse
    {
        $input = $request->validated();
        DB::transaction(function () use ($request, $version, $input): void {
            $query = DB::table('sop_versions')->where('id', $version);
            $document = $this->versions->lockVersion($version);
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
            $actor = $request->user();
            if ($input['action'] === 'deactivate') {
                $query->update(['document_status' => 'REVOKED', 'updated_at' => $now]);
                $this->activity->record($version, $actor, 'deactivated', $input['note']);
            } else {
                $recipients = $this->versions->draftersForVersion($document);
                $this->activity->record($version, $actor, 'revision_requested', $input['note'], recipients: $recipients);
            }
        }, 3);

        return redirect()->route('pustaka.detail', $version)->with('review_status', $input['action'] === 'deactivate' ? 'SOP dinonaktifkan.' : 'Permintaan revisi disimpan.');
    }

    private function organizations(Request $request, bool $usesSimsop = false): array
    {
        $organizations = SopQueries::organizationNames();
        $organization = $request->user()->organization_id;
        if ($usesSimsop) {
            $organization = $request->user()->organization_code ?: $organization;
        }

        return filled($organization) && ! EnsureSuperAdmin::allows($request)
            ? array_intersect_key($organizations, [$organization => true])
            : $organizations;
    }

    public function preview(Request $request, SopQueries $queries, SimsopWorkflow $simsop, string $version): JsonResponse
    {
        if (SopQueries::usesSimsop()) {
            $id = filter_var($version, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($id === false, 404);
            $document = $queries->simsopPending($request)->where('s.id', $id)->first(SimsopDocument::DETAIL_COLUMNS);
            abort_unless($document, 404);

            $content = SimsopDocument::preview($document);
            $content['approval'] = $simsop->offer($request, $document, $content);

            return response()->json($content, headers: ['Cache-Control' => 'private, no-store']);
        }

        abort_unless(Str::isUuid($version), 404);
        $record = $this->visible($request)->where('v.id', $version)
            ->first(['v.*', 's.number', 's.organization_id']);
        abort_unless($record, 404);
        $this->activity->record($version, $request->user(), 'version_previewed');

        $content = json_decode($record->content, true);
        $fields = array_filter(is_array($content) ? $content : [], is_string(...));
        $data = array_intersect_key($fields, array_flip(['unit', 'definition', 'purpose', 'policy', 'related']));

        return response()->json([
            ...$data, 'title' => $record->title, 'number' => $record->number,
            'unit' => $data['unit'] ?? $record->organization_id, 'revision' => $record->revision,
            'procedure' => SopProcedure::clean($content['procedure'] ?? ['ops' => $content['ops'] ?? []]),
            'approval' => $this->approvalPreview->offer($request, $record),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function startSimsopRevision(Request $request, SopQueries $queries, SimsopSubmission $simsop, string $version): RedirectResponse
    {
        $id = filter_var($version, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_unless(SopQueries::usesSimsop() && $id !== false, 404);
        $actor = $request->user('web');
        $requiresNote = $request->boolean('require_note')
            || (! EnsureSuperAdmin::allows($request) && ! SimsopDrafters::canDraft($actor) && EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH));
        $validated = $request->validate(['note' => [$requiresNote ? 'required' : 'nullable', 'string', 'max:4000']]);
        $revision = $simsop->startRevision($request, $queries, $id, $validated['note'] ?? null);
        $canOpenWorkspace = $queries->simsopPending($request)->where('s.id', $revision['id'])->exists();

        if ($canOpenWorkspace) {
            return to_route('pengelolaan.dalam-pengajuan', ['q' => $revision['number'], 'workspace' => $revision['id']])
                ->with('review_status', $revision['created'] ? 'Draf revisi berhasil dibuat.' : 'Revisi SOP sudah tersedia.');
        }

        return to_route(EnsurePageAccess::SOP_LIBRARY, ['status' => 'berlaku'])
            ->with('status', $revision['created'] ? 'Draf revisi berhasil dibuat dan dikirim ke Drafter.' : 'Revisi SOP sudah tersedia dan sedang dikerjakan Drafter.');
    }

    public function decideSimsop(Request $request, SimsopWorkflow $simsop, string $version): RedirectResponse|JsonResponse
    {
        $id = filter_var($version, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_unless(SopQueries::usesSimsop() && $id !== false, 404);

        $rules = [
            'action' => 'sometimes|required|in:edit,initial,return,resubmit,establish,assign_approvers',
            'event_id' => $request->input('action') === 'assign_approvers' ? 'required|integer|min:0' : 'required|integer|min:1',
            'note' => 'required_if:action,return|nullable|string|max:4000',
            'confirmed' => 'sometimes|accepted',
            'preview_token' => 'sometimes|required|string|max:4096',
            'approval_method' => 'sometimes|required|in:signature,qr',
        ];
        if ($request->input('action') === 'assign_approvers') {
            abort_unless(EnsureSuperAdmin::allows($request), 403);
            $rules += ['reviewer_id' => 'sometimes|required|uuid', 'establisher_id' => 'sometimes|required|uuid'];
        }
        if (in_array($request->input('action'), ['edit', 'resubmit'], true)) {
            $rules += [
                'visibility' => 'required|in:Public,Private,Shared',
                'fields' => 'required|array:title,unit,definition,purpose,policy,procedure',
                'fields.title' => 'required|string|max:150',
                'fields.unit' => 'nullable|string|max:110',
                'fields.definition' => 'nullable|string|max:30000',
                'fields.purpose' => 'nullable|string|max:30000',
                'fields.policy' => 'nullable|string|max:30000',
                'fields.procedure' => 'required|string|max:30000',
                'related_units' => 'required|list|max:100',
                'related_units.*' => 'required|string|max:30000|distinct',
            ];
        }

        $input = $request->validate($rules);
        $status = $simsop->decide($request, $id, $input);
        $routeParams = ($input['action'] ?? null) === 'edit' ? ['workspace' => $id] : [];
        $response = to_route('pengelolaan.dalam-pengajuan', $routeParams)->with('review_status', $status);

        return $request->expectsJson() ? response()->json(['redirect' => $response->getTargetUrl(), 'message' => $status]) : $response;
    }

    private function visible(Request $request): Builder
    {
        $query = $this->versions->versions()
            ->whereIn('v.workflow_status', ['DRAFT', 'IN_REVIEW', 'NEEDS_REVISION', 'WAITING_ESTABLISHMENT'])
            ->whereNotExists(fn (Builder $child) => $child->selectRaw('1')->from('sop_versions as child')
                ->whereColumn('child.previous_version_id', 'v.id'));

        return $this->versions->visibleTo($request->user(), $query);
    }

    private function eligible(Request $request, ?array $ids = null, bool $simsop = false): array
    {
        $permissions = [EnsurePageAccess::SOP_REVIEW, EnsurePageAccess::SOP_ESTABLISH];
        $users = User::query()->where('is_active', true)->where('id', '!=', $request->user()->id)
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->with('roles.permissions')->orderBy('name')->orderBy('id')->get();

        return collect($permissions)->mapWithKeys(fn (string $permission) => [
            $permission => $users->filter(fn (User $user) => $simsop
                ? SimsopWorkflow::allowsAssignment($user, $permission)
                : SopVersionWorkflow::hasPage($user, $permission))
                ->map->only(['id', 'name', 'organization_id', 'organization_code', 'employee_code']),
        ])->all();
    }

    private function steps(string $version, string $personColumn, array $ids): array
    {
        return array_map(fn (string $id, int $index) => [
            'version_id' => $version, 'position' => $index + 1, $personColumn => $id,
        ], $ids, array_keys($ids));
    }
}
