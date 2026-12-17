<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Requests\SopCatalog\FilterSopCatalogRequest;
use App\Services\Sop\SimsopDocument;
use App\Services\Sop\SimsopSubmission;
use App\Services\Sop\SopActivity;
use App\Services\Sop\SopProcedure;
use App\Services\Sop\SopQueries;
use App\Services\Sop\SopVersionWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SopCatalogController extends Controller
{
    public function index(FilterSopCatalogRequest $request, SopQueries $queries): View
    {
        if ($request->showsMasterList()) {
            return $this->masterList($request, $queries);
        }

        $filters = array_filter([
            'berlaku' => EnsurePageAccess::allowsLibraryFilter($request, true),
            'tidak-berlaku' => EnsurePageAccess::allowsLibraryFilter($request, false),
        ]);
        $default = array_key_first($filters);
        if ($filters !== []) {
            $filters = ['semua' => true, ...$filters];
        }
        $filter = $request->query('status') ?? $default;
        abort_unless(is_string($filter) && isset($filters[$filter]), 403);
        $input = $request->validated();
        $search = trim($input['q'] ?? '');

        if (SopQueries::usesSimsop()) {
            $catalog = $queries->simsopLibrary($request, $filter === 'semua' ? [true, false] : [$filter === 'berlaku']);
            $organization = trim($input['organization'] ?? '');
            $versions = $queries->searchSimsop($catalog, $search)
                ->when($organization !== '', fn ($query) => $query->where(fn ($fields) => $fields->where('s.organization_code', $organization)
                    ->orWhereRaw('cast(s.organization_id as varchar) = ?', [$organization])))
                ->orderBy('s.title')->orderBy('s.id')->paginate(25, SimsopDocument::LIST_COLUMNS)->withQueryString();

            return view('pengelolaan.pustaka-db', [
                'filters' => array_keys($filters), 'filter' => $filter, 'versions' => $versions, 'search' => $search,
                'manageable' => collect(), 'archiveUrl' => null,
            ]);
        }

        $catalog = match ($filter) {
            'semua' => DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
                ->where(function ($entries) use ($filters, $queries, $request): void {
                    foreach (['berlaku' => true, 'tidak-berlaku' => false] as $status => $active) {
                        if (isset($filters[$status])) {
                            $entries->orWhereIn('v.id', $queries->library($request, $active)->select('v.id'));
                        }
                    }
                }),
            default => $queries->library($request, $filter === 'berlaku'),
        };

        $versions = $catalog
            ->when($search !== '', fn ($query) => $query->where(fn ($fields) => $fields
                ->whereLike('v.title', "%{$search}%")->orWhereLike('s.number', "%{$search}%")
                ->orWhereLike('s.organization_id', "%{$search}%")->orWhereLike('v.document_status', "%{$search}%")))
            ->when(filled($input['organization'] ?? null), fn ($query) => $query->where('s.organization_id', $input['organization']))
            ->orderBy('v.title')->orderBy('v.id')
            ->paginate(25, ['v.id', 'v.title', 'v.revision', 'v.workflow_status', 'v.document_status', 's.number', 's.organization_id'])
            ->withQueryString();

        $manageable = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH)
            ? DB::table('sop_establishment_steps')->whereIn('version_id', $versions->pluck('id'))
                ->where('establisher_id', $request->user()->id)->whereNotNull('approved_at')->pluck('version_id')->flip()
            : collect();

        $archiveUrl = isset($filters['tidak-berlaku']) ? route('sop.versions.archives') : null;

        return view('pengelolaan.pustaka-db', ['filters' => array_keys($filters), 'filter' => $filter, 'versions' => $versions, 'search' => $search, 'manageable' => $manageable, 'archiveUrl' => $archiveUrl]);
    }

    private function masterList(Request $request, SopQueries $queries): View
    {
        if (SopQueries::usesSimsop()) {
            return view('pengelolaan.master-list', [
                'entries' => $queries->simsopMasterReferences($request)->orderBy('m.organization_id')->orderBy('m.title')
                    ->orderBy('m.id')->paginate(25, pageName: 'acuan')->withQueryString(),
                'documents' => $queries->simsopMaster($request)->orderBy('organization_id')->orderBy('title')
                    ->orderBy('id')->paginate(25)->withQueryString(),
                'usesSimsop' => true,
            ]);
        }

        return view('pengelolaan.master-list', [
            'unlinked' => $queries->ownOrganization($request, $queries->library($request, true), 's.organization_id')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('sop_master_entries')->whereColumn('sop_id', 's.id'))
                ->orderBy('v.title')->orderBy('v.id')->paginate(25, ['v.title', 's.id as sop_id', 's.number', 's.organization_id'], 'unlinked')
                ->withQueryString(),
            'entries' => $queries->master($request)->orderBy('m.organization_id')->orderBy('m.title')->paginate(25)
                ->withQueryString(),
        ]);
    }

    public function show(Request $request, SopQueries $queries, SopActivity $activity, SopVersionWorkflow $workflow, SimsopSubmission $simsop, string $version): View|JsonResponse
    {
        if (SopQueries::usesSimsop()) {
            return $this->showSimsop($request, $queries, $simsop, $version);
        }

        abort_unless(Str::isUuid($version), 404);
        $allowed = collect([true, false])->filter(fn (bool $active) => EnsurePageAccess::allowsLibraryFilter($request, $active));
        $document = $allowed->map(fn (bool $active) => $queries->library($request, $active)
            ->where('v.id', $version)->first(['v.*', 's.number', 's.organization_id', 's.created_by']))->filter()->first();
        if ($document === null && $allowed->containsStrict(false)) {
            $document = $workflow->visibleTo($request->user(), $workflow->versions())
                ->where('v.document_status', 'ARCHIVED')->where('v.id', $version)
                ->first(['v.*', 's.number', 's.organization_id', 's.created_by']);
        }
        abort_unless($document, 404);
        $activity->record($version, $request->user(), 'version_viewed');

        $content = json_decode($document->content, true);
        $content = is_array($content) ? $content : [];
        $procedure = $this->procedure($content);
        $approvals = $this->approvals($queries, $version);
        if ($request->expectsJson()) {
            $establishers = $approvals->where('action', 'Penetapan');

            return response()->json([
                ...array_intersect_key($content, array_flip(['definition', 'purpose', 'policy', 'related'])),
                'title' => $document->title,
                'number' => $document->number,
                'unit' => $content['unit'] ?? SopQueries::organizationNames()[$document->organization_id] ?? $document->organization_id,
                'revision' => $document->revision,
                'procedure' => $procedure,
                'approvalDate' => $document->established_at
                    ? Carbon::parse($document->established_at)->setTimezone('Asia/Jakarta')->format('d/m/Y') : '',
                'approverName' => $establishers->pluck('name')->implode("\n"),
                'approverTitle' => $establishers->isNotEmpty() ? 'Establisher' : '',
                'approvals' => $approvals,
            ], headers: ['Cache-Control' => 'private, no-store', 'Vary' => 'Accept']);
        }

        $history = $allowed->flatMap(fn (bool $active) => $queries->library($request, $active)
            ->where('s.id', $document->sop_id)->get(['v.id', 'v.title', 'v.revision', 'v.document_status']))
            ->sortByDesc('revision');

        $isEstablisher = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH)
            && DB::table('sop_establishment_steps')->where('version_id', $document->id)
                ->where('establisher_id', $request->user()->id)->whereNotNull('approved_at')->exists();
        $canManage = $isEstablisher && $document->workflow_status === 'ESTABLISHED'
            && $document->document_status === 'ACTIVE' && $document->published_at !== null;
        $actions = $isEstablisher || $document->created_by === $request->user()->id || EnsureSuperAdmin::allows($request)
            ? DB::table('sop_lifecycle_actions')->where('version_id', $document->id)->orderBy('id')->get()
            : collect();

        $sections = $this->contentSections($content, $procedure);
        $canRevise = $document->document_status === 'ACTIVE'
            && $document->workflow_status === 'ESTABLISHED'
            && $workflow->owns($request->user(), $document)
            && DB::table('sop_lifecycle_actions')->where('version_id', $version)->where('action', 'request_revision')->exists();

        return view('pengelolaan.detail-db', compact('document', 'history', 'actions', 'canManage', 'canRevise', 'sections', 'approvals'));
    }

    private function showSimsop(Request $request, SopQueries $queries, SimsopSubmission $simsop, string $version): View|JsonResponse
    {
        $id = filter_var($version, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        $library = $queries->simsopLibrary($request, [true, false]);
        $document = (clone $library)->where('s.id', $id)->first(SimsopDocument::DETAIL_COLUMNS);
        abort_unless($document, 404);

        $preview = SimsopDocument::preview($document);
        if ($request->expectsJson()) {
            return response()->json($preview, headers: ['Cache-Control' => 'private, no-store', 'Vary' => 'Accept']);
        }

        $history = filled($document->number)
            ? $library->where('s.code', $document->number)->orderByDesc('s.revision_number')->orderByDesc('s.id')->get(SimsopDocument::LIST_COLUMNS)
            : collect([$document]);
        $document->title = $preview['title'];

        return view('pengelolaan.detail-db', [
            'document' => $document, 'history' => $history, 'actions' => collect(), 'canManage' => false,
            'canRevise' => $simsop->revisionDrafter($request, $document) !== null, 'usesSimsop' => true,
            'sections' => $this->contentSections($preview, $preview['procedure']), 'approvals' => collect($preview['approvals']),
        ]);
    }

    /** @return Collection<int, array{action: string, role: string, name: string, job_title: ?string, date: string}> */
    private function approvals(SopQueries $queries, string $version): Collection
    {
        [$reviewers, $establishers] = $queries->submissionSteps(collect([$version]));

        return $reviewers->get($version, collect())->whereNotNull('initialed_at')->map(fn ($step): array => [
            'action' => 'Paraf',
            'role' => 'Reviewer '.$step->position,
            'name' => $step->signed_name ?? $step->name,
            'job_title' => $step->signed_job_title ?? null,
            'date' => Carbon::parse($step->initialed_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
        ])->concat($establishers->get($version, collect())->whereNotNull('approved_at')->map(fn ($step): array => [
            'action' => 'Penetapan',
            'role' => 'Establisher '.$step->position,
            'name' => $step->signed_name ?? $step->name,
            'job_title' => $step->signed_job_title ?? null,
            'date' => Carbon::parse($step->approved_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
        ]))->values();
    }

    /**
     * @param  array<string, mixed>  $content
     * @return string|array{ops: list<array{insert: string, attributes: array<string, mixed>}>}
     */
    private function procedure(array $content): string|array
    {
        $procedure = $content['procedure'] ?? null;
        if (is_string($procedure)) {
            return $procedure;
        }

        return SopProcedure::clean($procedure ?? ['ops' => $content['ops'] ?? []]);
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  string|array{ops: list<array{insert: string}>}  $procedure
     * @return array<string, string>
     */
    private function contentSections(array $content, string|array $procedure): array
    {
        return array_filter([
            'Unit penyusun' => $content['unit'] ?? null,
            'Pengertian' => $content['definition'] ?? null,
            'Tujuan' => $content['purpose'] ?? null,
            'Kebijakan' => $content['policy'] ?? null,
            'Prosedur' => is_string($procedure) ? $procedure : implode('', array_column($procedure['ops'], 'insert')),
            'Unit terkait' => $content['related'] ?? null,
        ], fn (mixed $value): bool => is_string($value) && filled($value));
    }

    public function dashboard(Request $request, SopQueries $queries): View
    {
        return view('dashboard', $queries->dashboard($request));
    }
}
