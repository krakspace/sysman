<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePageAccess;
use App\Services\AdminActivity;
use App\Services\Sop\SopQueries;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SopMasterController extends Controller
{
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
            DB::transaction(function () use ($request, $simsop, $table, $entry, $existing, $data): void {
                $actor = $request->user('web');
                if ($existing) {
                    DB::table($table)->where('id', $entry)->update($data);
                    if ($simsop) {
                        AdminActivity::record(
                            $actor,
                            'master_list',
                            (string) $existing->id,
                            $data['title'],
                            'updated',
                            [
                                'title' => $existing->title,
                                'organization_id' => $existing->organization_id,
                                'sop_id' => $existing->sop_id,
                            ],
                            [
                                'title' => $data['title'],
                                'organization_id' => $data['organization_id'],
                                'sop_id' => $data['sop_id'],
                            ],
                        );
                    }
                } else {
                    $entryId = DB::table($table)->insertGetId($data);
                    if ($simsop) {
                        AdminActivity::record(
                            $actor,
                            'master_list',
                            (string) $entryId,
                            $data['title'],
                            'created',
                            after: [
                                'title' => $data['title'],
                                'organization_id' => $data['organization_id'],
                                'sop_id' => $data['sop_id'],
                            ],
                        );
                    }
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['title' => __('Judul acuan atau SOP terkait sudah digunakan.')])
                ->errorBag($errorBag);
        }

        return to_route(EnsurePageAccess::SOP_LIBRARY, ['tab' => 'master-list'])
            ->with('status', $existing ? 'Acuan SOP diperbarui.' : 'Acuan SOP ditambahkan.');
    }

    public function destroy(Request $request, int $entry): RedirectResponse
    {
        $simsop = SopQueries::usesSimsop();
        $table = $simsop ? 'simsop_master_entries' : 'sop_master_entries';
        $existing = DB::table($table)->find($entry);
        abort_unless($existing, 404);

        DB::transaction(function () use ($request, $simsop, $table, $entry, $existing): void {
            abort_unless(DB::table($table)->where('id', $entry)->delete(), 404);
            if ($simsop) {
                AdminActivity::record(
                    $request->user('web'),
                    'master_list',
                    (string) $existing->id,
                    $existing->title,
                    'deleted',
                    [
                        'title' => $existing->title,
                        'organization_id' => $existing->organization_id,
                        'sop_id' => $existing->sop_id,
                    ],
                );
            }
        });

        return to_route(EnsurePageAccess::SOP_LIBRARY, ['tab' => 'master-list'])->with('status', 'Acuan SOP dihapus.');
    }
}
