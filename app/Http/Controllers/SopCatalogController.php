<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Requests\FilterSopCatalogRequest;
use App\Services\SopActivity;
use App\Services\SopQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SopCatalogController extends Controller
{
    public function index(FilterSopCatalogRequest $request, SopQueries $queries): View
    {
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

        return view('pengelolaan.pustaka-db', ['filters' => array_keys($filters), 'filter' => $filter, 'versions' => $versions, 'search' => $search, 'manageable' => $manageable]);
    }

    public function show(Request $request, SopQueries $queries, SopActivity $activity, string $version): View
    {
        $allowed = collect([true, false])->filter(fn (bool $active) => EnsurePageAccess::allowsLibraryFilter($request, $active));
        $document = $allowed->map(fn (bool $active) => $queries->library($request, $active)
            ->where('v.id', $version)->first(['v.*', 's.number', 's.organization_id', 's.created_by']))->filter()->first();
        abort_unless($document, 404);
        $activity->record($version, $request->user(), 'version_viewed');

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

        return view('pengelolaan.detail-db', compact('document', 'history', 'actions', 'canManage'));
    }

    public function dashboard(Request $request, SopQueries $queries): View
    {
        return view('dashboard', $queries->dashboard($request));
    }
}
