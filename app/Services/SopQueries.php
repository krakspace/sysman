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

    /** @return array<string, string> */
    public function submissionOrganizations(Request $request): array
    {
        $organizations = config('organizations');
        $organization = $request->user()->organization_id;

        return filled($organization) && ! EnsureSuperAdmin::allows($request)
            ? array_intersect_key($organizations, [$organization => true])
            : $organizations;
    }

    public function submissions(Request $request): Builder
    {
        $actor = $request->user()->id;
        $review = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW);
        $establish = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH);
        $query = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->whereIn('v.workflow_status', ['IN_REVIEW', 'NEEDS_REVISION', 'WAITING_ESTABLISHMENT']);

        if (! EnsureSuperAdmin::allows($request)) {
            $query->where(function (Builder $visible) use ($actor, $review, $establish): void {
                $visible->where('s.created_by', $actor);
                if ($review) {
                    $visible->orWhereExists(fn ($steps) => $steps->selectRaw('1')->from('sop_review_steps')->whereColumn('version_id', 'v.id')->where('reviewer_id', $actor));
                }
                if ($establish) {
                    $visible->orWhereExists(fn ($steps) => $steps->selectRaw('1')->from('sop_establishment_steps')->whereColumn('version_id', 'v.id')->where('establisher_id', $actor));
                }
            });
        }

        return $query;
    }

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
                if (filled($request->user()->organization_id)) {
                    $query->orWhere('s.organization_id', $request->user()->organization_id);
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
                when exists (select 1 from sop_versions v where v.sop_id = m.sop_id and v.workflow_status in (?, ?, ?, ?)) then 'Dalam proses'
                else 'Belum tersedia' end as availability", self::IN_PROGRESS);

        return $this->ownOrganization($request, $query, 'm.organization_id');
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

        $pending = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->whereIn('v.workflow_status', self::IN_PROGRESS);
        if (! EnsureSuperAdmin::allows($request)) {
            $pending->where(function (Builder $query) use ($request): void {
                $query->whereRaw('1 = 0');
                foreach (['DRAFT' => 'pengelolaan.draf-sop', 'NEEDS_REVISION' => 'pengelolaan.perlu-revisi', 'IN_REVIEW' => 'pengelolaan.dalam-pengajuan', 'WAITING_ESTABLISHMENT' => 'pengelolaan.dalam-pengajuan'] as $status => $page) {
                    if (EnsurePageAccess::allows($request, $page)) {
                        $query->orWhere(fn (Builder $owned) => $owned->where('v.workflow_status', $status)->where('s.created_by', $request->user()->id));
                    }
                }
                if (EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW)) {
                    $query->orWhereExists(fn (Builder $steps) => $steps->selectRaw('1')->from('sop_review_steps')
                        ->whereColumn('version_id', 'v.id')->where('reviewer_id', $request->user()->id));
                }
                if (EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH)) {
                    $query->orWhereExists(fn (Builder $steps) => $steps->selectRaw('1')->from('sop_establishment_steps')
                        ->whereColumn('version_id', 'v.id')->where('establisher_id', $request->user()->id));
                }
            });
        }

        if (EnsurePageAccess::allows($request, 'pengelolaan.draf-sop')) {
            $drafts = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
                ->where('v.workflow_status', 'DRAFT');
            if (! EnsureSuperAdmin::allows($request)) {
                $drafts->where('s.created_by', $request->user()->id);
            }
            $metrics['Draf SOP'] = $drafts->distinct()->count('s.id');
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
