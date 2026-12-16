<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Services\Sop\SopQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

class SopVerificationController extends Controller
{
    public function __invoke(Request $request, SopQueries $queries): View
    {
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:180'],
            'version' => ['nullable', 'string', 'max:36'],
            'uuid' => ['nullable', 'string', 'max:36'],
        ]);
        $checkPdf = $request->routeIs('verifikasi.periksa-pdf');
        $label = $checkPdf ? 'Periksa PDF' : 'Cek Status SOP';
        $section = 'Verifikasi Dokumen';
        $search = trim($input['q'] ?? '');
        $uuid = trim($input['uuid'] ?? '');
        $version = trim($input['version'] ?? $uuid);

        $legacyDocument = $uuid !== '' && $version === $uuid ? config()->array('sop.documents')[$uuid] ?? null : null;
        if ($legacyDocument !== null) {
            return view('pengelolaan.verifikasi', ['document' => $legacyDocument] + compact('uuid', 'label', 'section'));
        }

        $library = $queries->verificationLibrary($request);
        $document = $version === '' ? null : (clone $library)->whereRaw('cast(id as varchar) = ?', [$version])->first();
        $documents = $document === null ? $library
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $fields) => $fields
                ->whereLike('title', "%{$search}%")->orWhereLike('number', "%{$search}%")
                ->orWhereRaw('cast(id as varchar) = ?', [$search])))
            ->orderBy('title')->orderByDesc('revision')->orderByDesc('id')->paginate(12)->appends(['q' => $search]) : null;

        return view('pengelolaan.verifikasi-pustaka', compact('label', 'section', 'checkPdf', 'search', 'version', 'uuid', 'document', 'documents'));
    }
}
