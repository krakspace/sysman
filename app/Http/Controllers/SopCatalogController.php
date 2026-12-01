<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePageAccess;
use App\Services\SopQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SopCatalogController extends Controller
{
    public function index(Request $request, SopQueries $queries): View
    {
        $filters = array_filter([
            'berlaku' => EnsurePageAccess::allowsLibraryFilter($request, true),
            'tidak-berlaku' => EnsurePageAccess::allowsLibraryFilter($request, false),
        ]);
        $default = array_key_first($filters);
        $pending = $queries->pending($request);
        if ($filters !== []) {
            $filters = ['semua' => true, ...$filters, 'menunggu-publikasi' => true];
            if ($pending->exists()) {
                $default = 'semua';
            }
        }
        $filter = $request->query('status') ?? $default;
        abort_unless(is_string($filter) && isset($filters[$filter]), 403);
        $input = $request->validate(['q' => 'nullable|string|max:180', 'organization' => 'nullable|string|max:255']);
        $search = trim($input['q'] ?? '');

        $catalog = match ($filter) {
            'menunggu-publikasi' => $pending,
            'semua' => DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
                ->where(function ($entries) use ($filters, $pending, $queries, $request): void {
                    $entries->whereIn('v.id', $pending->select('v.id'));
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
            ->paginate(25, ['v.id', 'v.title', 'v.revision', 'v.document_status', 's.number', 's.organization_id'])
            ->withQueryString();

        return view('pengelolaan.pustaka-db', ['filters' => array_keys($filters), 'filter' => $filter, 'versions' => $versions, 'search' => $search]);
    }

    public function show(Request $request, SopQueries $queries, string $version): View
    {
        $allowed = collect([true, false])->filter(fn (bool $active) => EnsurePageAccess::allowsLibraryFilter($request, $active));
        $document = $allowed->map(fn (bool $active) => $queries->library($request, $active)
            ->where('v.id', $version)->first(['v.*', 's.number', 's.organization_id']))->filter()->first();
        if ($document === null && $allowed->isNotEmpty()) {
            $document = $queries->pending($request)->where('v.id', $version)->first(['v.*', 's.number', 's.organization_id']);
        }
        abort_unless($document, 404);

        $history = $allowed->flatMap(fn (bool $active) => $queries->library($request, $active)
            ->where('s.id', $document->sop_id)->get(['v.id', 'v.title', 'v.revision', 'v.document_status']))
            ->concat($queries->pending($request)->where('s.id', $document->sop_id)->get(['v.id', 'v.title', 'v.revision', 'v.document_status']))
            ->sortByDesc('revision');

        return view('pengelolaan.detail-db', compact('document', 'history'));
    }

    public function dashboard(Request $request, SopQueries $queries): View
    {
        return view('dashboard', $queries->dashboard($request));
    }
}
