<?php

namespace App\Services;

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SopQueries
{
    public const IN_PROGRESS = ['DRAFT', 'IN_REVIEW', 'NEEDS_REVISION', 'WAITING_ESTABLISHMENT'];

    public function __construct(private SopVersionWorkflow $versions) {}

    /** @param Collection<int, string> $versions
     * @return array{Collection<string, Collection>, Collection<string, Collection>}
     */
    public function submissionSteps(Collection $versions): array
    {
        return [
            DB::table('sop_review_steps as step')->join('users as u', 'u.id', '=', 'step.reviewer_id')
                ->whereIn('step.version_id', $versions)->orderBy('step.position')->get(['step.*', 'u.name'])->groupBy('version_id'),
            DB::table('sop_establishment_steps as step')->join('users as u', 'u.id', '=', 'step.establisher_id')
                ->whereIn('step.version_id', $versions)->orderBy('step.position')->get(['step.*', 'u.name'])->groupBy('version_id'),
        ];
    }

    public function library(Request $request, bool $active): Builder
    {
        $query = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->whereNotNull('v.published_at')
            ->whereIn('v.document_status', $active ? ['ACTIVE'] : ['ARCHIVED', 'EXPIRED', 'REVOKED']);

        if (! EnsureSuperAdmin::allows($request)) {
            $query->where(function (Builder $query) use ($request): void {
                $query->whereRaw('upper(v.visibility) = ?', ['PUBLIC']);
                $organization = SopVersionWorkflow::organization($request->user());
                if ($organization !== '') {
                    $query->orWhere('s.organization_id', $organization)
                        ->orWhereExists(SopUnitAccess::grantedQuery($organization))
                        ->orWhere(fn (Builder $shared) => $shared->whereRaw('upper(v.visibility) = ?', ['SHARED'])->whereNotNull('v.shared_access_approved_at')
                            ->whereExists(fn (Builder $units) => $units->selectRaw('1')->from('sop_version_shared_units')
                                ->whereColumn('version_id', 'v.id')->where('organization_id', $organization)));
                }
                if (EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH)) {
                    $query->orWhereExists(fn (Builder $assigned) => $assigned->selectRaw('1')->from('sop_establishment_steps')
                        ->whereColumn('version_id', 'v.id')->where('establisher_id', $request->user()->id)->whereNotNull('approved_at'));
                }
            });
        }

        return $query;
    }

    public function master(Request $request): Builder
    {
        $query = DB::table('sop_master_entries as m')->select('m.*')
            ->selectRaw("case
                when exists (select 1 from sop_versions v where v.sop_id = m.sop_id and v.document_status = 'ACTIVE') then 'Tersedia'
                when exists (select 1 from sop_versions v where v.sop_id = m.sop_id and v.document_status is null and v.workflow_status in (?, ?, ?, ?)) then 'Dalam proses'
                else 'Belum tersedia' end as availability", self::IN_PROGRESS);

        return $this->ownOrganization($request, $query, 'm.organization_id');
    }

    public function pendingRevisions(Request $request): Builder
    {
        $user = $request->user();
        $organization = SopVersionWorkflow::organization($user);
        $query = $this->versions->versions()
            ->leftJoin('sop_versions as draft', 'draft.previous_version_id', '=', 'v.id')
            ->leftJoin('sop_lifecycle_actions as requested', fn ($join) => $join
                ->on('requested.version_id', '=', 'v.id')->where('requested.action', 'request_revision'))
            ->where(fn (Builder $source) => $source->where('v.workflow_status', 'NEEDS_REVISION')
                ->orWhere(fn (Builder $published) => $published->where('v.document_status', 'ACTIVE')->whereNotNull('requested.id')))
            ->where(fn (Builder $open) => $open->whereNull('draft.id')
                ->orWhere(fn (Builder $editable) => $editable->where('draft.workflow_status', 'DRAFT')->whereNull('draft.document_status')))
            ->select(['v.id', 's.number', 'v.revision', 'draft.id as draft_id', 'requested.note as request_note'])
            ->selectRaw('coalesce(draft.title, v.title) as title')
            ->selectSub(DB::table('sop_review_events')->select('note')->whereColumn('version_id', 'v.id')
                ->whereIn('action', ['return', 'return_establishment'])->latest('id')->limit(1), 'return_note');

        if (! $user->isAdministrator()) {
            $organization !== '' ? $query->where('s.organization_id', $organization) : $query->where('s.created_by', $user->id);
        }

        return $query;
    }

    public function ownOrganization(Request $request, Builder $query, string $column): Builder
    {
        if (EnsureSuperAdmin::allows($request)) {
            return $query;
        }

        $organization = $request->user()?->organization_id;

        return filled($organization) ? $query->where($column, $organization) : $query->whereRaw('1 = 0');
    }

    public function dashboard(Request $request): array
    {
        $metrics = [];
        $visible = [];
        foreach ([true, false] as $active) {
            if (EnsurePageAccess::allowsLibraryFilter($request, $active)) {
                $library = $this->library($request, $active);
                $metrics[$active ? 'Aktif' : 'Tidak berlaku'] = (clone $library)->distinct()->count('s.id');
                $visible[] = (clone $library)->select('s.id');
                if ($active) {
                    $metrics['Perlu ditinjau'] = $library->where('v.review_date', '<=', today()->addDays(30)->toDateString())->count();
                }
            }
        }

        $pending = $this->versions->versions()->whereIn('v.workflow_status', self::IN_PROGRESS)
            ->whereNotExists(fn (Builder $child) => $child->selectRaw('1')->from('sop_versions as child')
                ->whereColumn('child.previous_version_id', 'v.id'));
        if ($request->user()?->is_active) {
            $pending = $this->versions->visibleTo($request->user(), $pending);
        }

        if (EnsurePageAccess::allows($request, 'pengelolaan.draf-sop')) {
            $metrics['Draf SOP'] = (clone $pending)->where('v.workflow_status', 'DRAFT')->distinct()->count('s.id');
        }

        if ($request->user()?->is_active) {
            $metrics['Dalam proses'] = (clone $pending)->distinct()->count('s.id');
            foreach ($visible as $library) {
                $pending->union($library);
            }
            $metrics['Total SOP'] = DB::query()->fromSub($pending->select('s.id'), 'visible_sops')->distinct()->count('id');
        }

        $completion = EnsurePageAccess::allows($request, 'pustaka.master-list')
            ? DB::query()->fromSub($this->master($request), 'entries')
                ->select('organization_id')->selectRaw("count(*) as total, sum(case when availability = 'Tersedia' then 1 else 0 end) as available")
                ->groupBy('organization_id')->orderBy('organization_id')->get()
            : collect();

        return compact('metrics', 'completion');
    }
}
