<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Services\Sop\SopQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SopMasterController extends Controller
{
    public function index(Request $request, SopQueries $queries): View
    {
        if (SopQueries::usesSimsop()) {
            $entries = $queries->simsopMaster($request)->orderBy('organization_id')->orderBy('title')->orderBy('id')->paginate(25);

            return view('pengelolaan.master-list', ['entries' => $entries, 'usesSimsop' => true]);
        }

        return view('pengelolaan.master-list', [
            'unlinked' => $queries->ownOrganization($request, $queries->library($request, true), 's.organization_id')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('sop_master_entries')->whereColumn('sop_id', 's.id'))
                ->orderBy('v.title')->orderBy('v.id')->paginate(25, ['v.title', 's.id as sop_id', 's.number', 's.organization_id'], 'unlinked')
                ->withQueryString(),
            'entries' => $queries->master($request)->orderBy('m.organization_id')->orderBy('m.title')->paginate(25),
        ]);
    }

    public function save(Request $request, ?int $entry = null): RedirectResponse
    {
        abort_if(SopQueries::usesSimsop(), 409, 'Master List SIMSOP mengikuti dokumen yang tersimpan.');

        $existing = $entry === null ? null : DB::table('sop_master_entries')->find($entry);
        abort_if($entry !== null && ! $existing, 404);
        $organization = $request->input('organization_id');
        $organization = is_string($organization) ? $organization : '';
        $title = Rule::unique('sop_master_entries')->where('organization_id', $organization);
        $sop = Rule::unique('sop_master_entries', 'sop_id');
        if ($existing) {
            $title->ignore($existing->id);
            $sop->ignore($existing->id);
        }

        $data = $request->validate([
            'organization_id' => 'nullable|string|max:255',
            'title' => ['required', 'string', 'max:180', $title],
            'sop_id' => ['nullable', 'uuid', $sop, Rule::exists('sops', 'id')->where('organization_id', $organization)],
        ]);
        $data['organization_id'] = $organization;
        $data['sop_id'] ??= null;

        if ($existing) {
            DB::table('sop_master_entries')->where('id', $entry)->update($data);
        } else {
            DB::table('sop_master_entries')->insert($data);
        }

        return redirect()->route('pustaka.master-list');
    }

    public function destroy(int $entry): RedirectResponse
    {
        abort_if(SopQueries::usesSimsop(), 409, 'Master List SIMSOP mengikuti dokumen yang tersimpan.');

        abort_unless(DB::table('sop_master_entries')->where('id', $entry)->delete(), 404);

        return redirect()->route('pustaka.master-list');
    }
}
