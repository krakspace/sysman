<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Http\Requests\SopCatalog\FilterSopCatalogRequest;
use App\Http\Requests\SopVersion\SaveSopVersionRequest;
use App\Services\SopActivity;
use App\Services\SopVersionWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function archives(FilterSopCatalogRequest $request): JsonResponse
    {
        $actor = $request->user();
        $query = $this->workflow->visibleTo($actor, $this->workflow->versions())->where('v.document_status', 'ARCHIVED');
        $folders = (clone $query)->select('s.organization_id')->selectRaw('count(*) as version_count')
            ->groupBy('s.organization_id')->orderBy('s.organization_id')->get();
        $input = $request->validated();
        $search = trim($input['q'] ?? '');
        $versions = $query->when(isset($input['organization']), fn (Builder $query) => $query->where('s.organization_id', $input['organization']))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $fields) => $fields->whereLike('v.title', "%{$search}%")
                ->orWhereLike('s.number', "%{$search}%")))
            ->orderByDesc('v.updated_at')->orderBy('v.id')->simplePaginate(25, $this->listColumns())->through($this->summary(...))->withQueryString();

        return response()->json(['folders' => $folders, 'versions' => $versions]);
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

    public function update(SaveSopVersionRequest $request, string $version): JsonResponse
    {
        $actor = $request->user();
        $document = $this->workflow->save($actor, $version, $request->validated());

        return response()->json($this->workflow->detail($actor, $document));
    }

    public function revise(Request $request, string $version): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        $document = $this->workflow->revise($actor, $version);

        if ($request->boolean('open_editor') && ! $request->expectsJson()) {
            return redirect()->route('sop.revisions.edit', $document->id);
        }

        return response()->json($this->workflow->detail($actor, $document));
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

    public function submit(SaveSopVersionRequest $request, string $version): JsonResponse
    {
        $actor = $request->user();
        $document = $this->workflow->submit($actor, $version, (int) $request->validated('lock_version'));

        return response()->json($this->workflow->detail($actor, $document));
    }

    public function verifyApproval(Request $request, string $token): JsonResponse
    {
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
