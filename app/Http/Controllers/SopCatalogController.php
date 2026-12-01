<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePageAccess;
use App\Services\SopQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SopCatalogController extends Controller
{
    public function index(Request $request, SopQueries $queries): View
    {
        $filters = array_filter([
            'berlaku' => EnsurePageAccess::allowsLibraryFilter($request, true),
            'tidak-berlaku' => EnsurePageAccess::allowsLibraryFilter($request, false),
        ]);
        $filter = $request->query('status') ?? array_key_first($filters);
        abort_unless(is_string($filter) && isset($filters[$filter]), 403);
        $input = $request->validate(['q' => 'nullable|string|max:180', 'organization' => 'nullable|string|max:255']);
        $search = trim($input['q'] ?? '');

        $versions = $queries->library($request, $filter === 'berlaku')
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
        abort_unless($document, 404);

        $history = $allowed->flatMap(fn (bool $active) => $queries->library($request, $active)
            ->where('s.id', $document->sop_id)->get(['v.id', 'v.title', 'v.revision', 'v.document_status']))
            ->sortByDesc('revision');

        return view('pengelolaan.detail-db', compact('document', 'history'));
    }

    public function dashboard(Request $request, SopQueries $queries): View
    {
        return view('dashboard', $queries->dashboard($request));
    }
}
