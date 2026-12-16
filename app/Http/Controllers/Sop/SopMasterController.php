<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Services\Sop\SopQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SopMasterController extends Controller
{
    public function index(Request $request, SopQueries $queries): View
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
            'entries' => $queries->master($request)->orderBy('m.organization_id')->orderBy('m.title')->paginate(25),
        ]);
    }

    public function save(Request $request, ?int $entry = null): RedirectResponse
    {
        $simsop = SopQueries::usesSimsop();
        $table = $simsop ? 'simsop_master_entries' : 'sop_master_entries';
        $errorBag = $simsop ? 'master-'.($entry ?? 'create') : 'default';
        $existing = $entry === null ? null : DB::table($table)->find($entry);
        abort_if($entry !== null && ! $existing, 404);
        $organization = $request->input('organization_id');
        $organization = is_string($organization) ? $organization : '';
        $title = Rule::unique($table)->where('organization_id', $organization);
        $sop = Rule::unique($table, 'sop_id');
        if ($existing) {
            $title->ignore($existing->id);
            $sop->ignore($existing->id);
        }

        $linkedSop = Rule::exists('sops', 'id')->where(function (Builder $query) use ($simsop, $organization): void {
            if (! $simsop) {
                $query->where('organization_id', $organization);

                return;
            }

            $query->whereNull('deleted_at');
            if ($organization === '') {
                $query->whereNull('organization_id')->where(fn (Builder $documents) => $documents
                    ->whereNull('organization_code')->orWhere('organization_code', ''));
            } else {
                $query->where(fn (Builder $documents) => $documents->where('organization_code', $organization)
                    ->orWhereRaw('cast(organization_id as varchar) = ?', [$organization]));
            }
        });
        $data = $request->validateWithBag($errorBag, [
            'organization_id' => 'nullable|string|max:255',
            'title' => ['required', 'string', 'max:180', $title],
            'sop_id' => $simsop ? ['nullable', 'bail', 'integer', 'min:1', $sop, $linkedSop] : ['nullable', 'uuid', $sop, $linkedSop],
        ], [
            'title.required' => __('Isi judul acuan SOP.'),
            'title.unique' => __('Judul acuan ini sudah digunakan oleh organisasi tersebut.'),
            'sop_id.exists' => __('SOP terkait harus tersedia pada organisasi yang dipilih.'),
            'sop_id.unique' => __('SOP terkait sudah ditautkan ke acuan lain.'),
        ]);
        $data['organization_id'] = $organization;
        $data['sop_id'] ??= null;

        try {
            if ($existing) {
                DB::table($table)->where('id', $entry)->update($data);
            } else {
                DB::table($table)->insert($data);
            }
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['title' => __('Judul acuan atau SOP terkait sudah digunakan.')])
                ->errorBag($errorBag);
        }

        return to_route('pustaka.master-list')->with('status', $existing ? 'Acuan SOP diperbarui.' : 'Acuan SOP ditambahkan.');
    }

    public function destroy(int $entry): RedirectResponse
    {
        $table = SopQueries::usesSimsop() ? 'simsop_master_entries' : 'sop_master_entries';
        abort_unless(DB::table($table)->where('id', $entry)->delete(), 404);

        return to_route('pustaka.master-list')->with('status', 'Acuan SOP dihapus.');
    }
}
