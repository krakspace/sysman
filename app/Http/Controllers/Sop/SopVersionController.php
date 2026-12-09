<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePageAccess;
use App\Http\Requests\SopCatalog\FilterSopCatalogRequest;
use App\Http\Requests\SopVersion\SaveSopVersionRequest;
use App\Services\Sop\SimsopDocument;
use App\Services\Sop\SopActivity;
use App\Services\Sop\SopQueries;
use App\Services\Sop\SopVersionWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SopVersionController extends Controller
{
    public function __construct(private SopVersionWorkflow $workflow, private SopActivity $activity) {}

    public function drafts(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless(SopVersionWorkflow::isDrafter($actor), 403);

        $versions = $this->workflow->visibleTo($actor, $this->workflow->versions())
            ->where(fn (Builder $draft) => $draft->where('v.workflow_status', 'DRAFT')->whereNull('v.document_status')
                ->orWhere(fn (Builder $returned) => $returned->where('v.workflow_status', 'NEEDS_REVISION')
                    ->whereNotExists(fn (Builder $child) => $child->selectRaw('1')->from('sop_versions as child')
                        ->whereColumn('child.previous_version_id', 'v.id'))))
            ->orderByDesc('v.updated_at')->orderBy('v.id')->simplePaginate(25, $this->listColumns())->through($this->summary(...));

        return response()->json($versions);
    }

    public function archives(FilterSopCatalogRequest $request): JsonResponse|View
    {
        $actor = $request->user();
        $query = $this->workflow->visibleTo($actor, $this->workflow->versions())->where('v.document_status', 'ARCHIVED');
        $folders = (clone $query)->select('s.organization_id')->selectRaw('count(*) as version_count')
            ->groupBy('s.organization_id')->orderBy('s.organization_id')->get();
        $input = $request->validated();
        $selectedFolder = $input['organization'] ?? ($request->boolean('folder') ? '' : null);
        $search = trim($input['q'] ?? '');
        $versions = $query->when($selectedFolder !== null, fn (Builder $query) => $query->where('s.organization_id', $selectedFolder))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $fields) => $fields->whereLike('v.title', "%{$search}%")
                ->orWhereLike('s.number', "%{$search}%")))
            ->orderByDesc('v.updated_at')->orderBy('v.id')->simplePaginate(25, $this->listColumns())->through($this->summary(...))->withQueryString();

        if (! $this->wantsHtml($request)) {
            return response()->json(['folders' => $folders, 'versions' => $versions]);
        }

        abort_unless(EnsurePageAccess::allowsLibraryFilter($request, false), 403);
        $organizations = $this->workflow->organizations();
        $folders = $folders->map(fn (object $unit): array => [
            'id' => $unit->organization_id, 'name' => $organizations[$unit->organization_id] ?? ($unit->organization_id ?: 'Tanpa unit'),
        ]);
        $folder = $selectedFolder === null ? null : $folders->firstWhere('id', $selectedFolder);
        abort_if($selectedFolder !== null && $folder === null, 404);

        return view('pengelolaan.arsip-unit', compact('folders', 'folder', 'versions'));
    }

    public function store(SaveSopVersionRequest $request): JsonResponse
    {
        $actor = $request->user();
        $document = $this->workflow->create($actor, $request->validated());

        return response()->json($this->workflow->detail($actor, $document), 201);
    }

    public function show(Request $request, string $version): JsonResponse
    {
        $actor = $request->user();
        $document = $this->workflow->allowedVersion($actor, $version);
        $this->activity->record($version, $actor, 'version_viewed');

        return response()->json($this->workflow->detail($actor, $document));
    }

    public function tracking(Request $request, string $version): JsonResponse
    {
        $actor = $request->user();
        $this->workflow->allowedVersion($actor, $version);
        $history = $this->activity->history($version);
        $this->activity->record($version, $actor, 'tracking_viewed');

        return response()->json($history);
    }

    public function update(SaveSopVersionRequest $request, string $version): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        $input = $request->validated();
        $html = $this->wantsHtml($request);
        $submit = $html && $request->boolean('submit_after_save');
        try {
            $document = $submit
                ? DB::transaction(function () use ($actor, $version, $input): \stdClass {
                    $saved = $this->workflow->save($actor, $version, $input);

                    return $this->workflow->submit($actor, $version, $saved->lock_version);
                }, 3)
                : $this->workflow->save($actor, $version, $input);
        } catch (ValidationException $exception) {
            if ($html) {
                $exception->redirectTo(route('sop.review.show', $version));
            }
            throw $exception;
        } catch (HttpExceptionInterface $exception) {
            if (! $html || $exception->getStatusCode() !== 409) {
                throw $exception;
            }
            throw ValidationException::withMessages(['lock_version' => $exception->getMessage() ?: 'Draf telah berubah. Periksa isian dan simpan kembali.'])
                ->redirectTo(route('sop.review.show', $version));
        }
        if (! $html) {
            return response()->json($this->workflow->detail($actor, $document));
        }

        return $submit
            ? redirect()->route('pengelolaan.dalam-pengajuan')
            : redirect()->route('sop.review.show', $version)->with('review_status', 'Perubahan draf disimpan.');
    }

    public function revise(Request $request, string $version): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        $document = $this->workflow->revise($actor, $version);

        if ($request->boolean('open_editor') && ! $request->expectsJson()) {
            return redirect()->route('sop.revisions.edit', $document->id);
        }

        if (! $this->wantsHtml($request)) {
            return response()->json($this->workflow->detail($actor, $document));
        }

        return $document->workflow_status === 'DRAFT'
            ? redirect()->route('sop.review.show', $document->id)
            : redirect()->route('pengelolaan.dalam-pengajuan');
    }

    public function editRevision(Request $request, string $version): View|RedirectResponse
    {
        $actor = $request->user();
        $document = $this->workflow->allowedVersion($actor, $version);
        abort_unless($this->workflow->owns($actor, $document), 403);
        abort_unless($document->previous_version_id !== null, 404);
        if ($document->workflow_status !== 'DRAFT' || $document->document_status !== null) {
            return redirect()->route('pengelolaan.dalam-pengajuan');
        }

        return view('pengelolaan.edit-revisi', ['revision' => $this->workflow->detail($actor, $document)]);
    }

    public function submit(SaveSopVersionRequest $request, string $version): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        $document = $this->workflow->submit($actor, $version, (int) $request->validated('lock_version'));

        return $this->wantsHtml($request)
            ? redirect()->route('pengelolaan.dalam-pengajuan')
            : response()->json($this->workflow->detail($actor, $document));
    }

    public function verifyApproval(Request $request, SopQueries $queries, string $token): JsonResponse|Response
    {
        if (SopQueries::usesSimsop()) {
            return $this->verifySimsopApproval($request, $queries, $token);
        }

        foreach ($this->workflow->approverStages() as $stage => [$table, $column, $time]) {
            $approval = DB::table($table)->where('verification_token', $token)->whereNotNull($time)->first();
            if ($approval !== null) {
                $this->workflow->allowedVersion($request->user(), $approval->version_id);
                $this->activity->record($approval->version_id, $request->user(), 'approval_verified');

                return response()->json([
                    'version_id' => $approval->version_id, 'stage' => $stage, 'name' => $approval->signed_name,
                    'job_title' => $approval->signed_job_title, 'approved_at' => $approval->{$time}, 'method' => $approval->approval_method,
                ]);
            }
        }

        abort(404);
    }

    private function verifySimsopApproval(Request $request, SopQueries $queries, string $token): JsonResponse|Response
    {
        $user = $request->user('web');
        abort_unless($user?->is_active, 403);
        $approval = DB::table('sop_activities')->whereIn('action', SimsopDocument::APPROVAL_ACTIONS)
            ->where('changes->approval_method', 'qr')->where('changes->verification_token', $token)->first();
        abort_unless($approval, 404);
        abort_if(DB::table('sop_activities')->where('sop_id', $approval->sop_id)->where('id', '>', $approval->id)
            ->whereIn('action', SimsopDocument::APPROVAL_RESET_ACTIONS)->exists(), 404);

        $document = DB::table('sops as s')->join('sop_workflow_states as state', 'state.sop_id', '=', 's.id')
            ->where('s.id', $approval->sop_id)->whereNull('s.deleted_at')->first(SimsopDocument::LIST_COLUMNS);
        abort_unless($document, 404);
        abort_unless($approval->actor_id === $user->id
            || $queries->simsopPending($request)->where('s.id', $document->id)->exists()
            || $queries->simsopLibrary($request, [true, false])->where('s.id', $document->id)->exists(), 404);

        $record = json_decode($approval->changes, true);
        $verification = [
            'version_id' => $document->id, 'title' => $document->title, 'number' => $document->number, 'revision' => $document->revision,
            'stage' => $approval->action === 'review_approved' ? 'reviewer' : 'establisher',
            'name' => $record['signed_name'] ?? $approval->actor_name, 'job_title' => $record['signed_job_title'] ?? null,
            'approved_at' => $approval->created_at, 'method' => 'qr',
        ];
        $headers = ['Cache-Control' => 'private, no-store', 'Vary' => 'Accept'];

        return $request->expectsJson() ? response()->json($verification, headers: $headers)
            : response()->view('pengelolaan.verifikasi-paraf', ['verification' => $verification], 200, $headers);
    }

    private function wantsHtml(Request $request): bool
    {
        return $request->prefers(['application/json', 'text/html']) === 'text/html';
    }

    private function summary(object $version): object
    {
        $version->visibility = strtolower($version->visibility);

        return $version;
    }

    private function listColumns(): array
    {
        return ['v.id as version_id', 'v.sop_id', 'v.revision', 'v.previous_version_id', 'v.title', 'v.workflow_status',
            'v.document_status', 'v.visibility', 'v.shared_access_approved_at', 'v.updated_at', 's.number', 's.organization_id'];
    }
}
