<?php

namespace App\Services\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\User;
use App\Services\MasterData\MasterDataCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SopQueries
{
    public const IN_PROGRESS = ['DRAFT', 'IN_REVIEW', 'NEEDS_REVISION', 'WAITING_ESTABLISHMENT'];

    private const SIMSOP_DOCUMENT_KEY = "case when nullif(s.code, '') is null then 'id:' || cast(s.id as varchar) else 'code:' || s.code end";

    public function __construct(private SopVersionWorkflow $versions) {}

    public static function usesSimsop(): bool
    {
        return Schema::hasTable('sop_workflow_states');
    }

    /** @return array<string, string> */
    public static function organizationNames(): array
    {
        return MasterDataCatalog::organizationNames();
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
        return $this->legacyLibrary($request, $active ? ['ACTIVE'] : ['ARCHIVED', 'EXPIRED', 'REVOKED']);
    }

    /** @param list<string> $statuses */
    private function legacyLibrary(Request $request, array $statuses): Builder
    {
        $query = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->whereNotNull('v.published_at')->whereIn('v.document_status', $statuses);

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

    public function verificationLibrary(Request $request): Builder
    {
        $documents = self::usesSimsop()
            ? $this->simsopLibrary($request, [true, false])->select([
                's.id', 's.title', 's.code as number', 's.revision_number as revision', 'state.document_status', 'state.effective_date',
            ])
            : $this->legacyLibrary($request, $this->allowedLibraryStatuses($request, [true, false]))->select([
                'v.id', 'v.title', 's.number', 'v.revision', 'v.document_status', 'v.effective_date',
            ]);

        return DB::query()->fromSub($documents, 'published_sops');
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

        return $query->orderByDesc('v.updated_at')->orderBy('v.id');
    }

    public function pendingSimsopRevisions(Request $request): Builder
    {
        $activities = DB::table('sop_activities')->whereColumn('sop_id', 's.id');
        $query = $this->simsopRows()
            ->leftJoin('sops as draft', fn (JoinClause $join) => $join->on('draft.reference_id', '=', 's.id')->whereNull('draft.deleted_at'))
            ->leftJoin('sop_workflow_states as draft_state', 'draft_state.sop_id', '=', 'draft.id')
            ->where(fn (Builder $source) => $source->where('state.workflow_status', 'NEEDS_REVISION')
                ->orWhere(fn (Builder $draft) => $draft->where('state.workflow_status', 'DRAFT')
                    ->whereExists((clone $activities)->where('action', 'revision_started')))
                ->orWhere(fn (Builder $published) => $published->where('state.document_status', 'ACTIVE')
                    ->whereNull('draft.id')
                    ->whereExists((clone $activities)->where('action', 'revision_requested'))))
            ->where(fn (Builder $unfinished) => $unfinished->whereNull('draft.id')
                ->orWhere(fn (Builder $open) => $open->where('draft_state.workflow_status', 'DRAFT')->whereNull('draft_state.document_status')))
            ->select(['s.id', 's.code as number', 'state.workflow_status'])
            ->selectRaw("coalesce(draft.title, s.title) as title, coalesce(draft.revision_number, case when state.workflow_status in ('DRAFT', 'NEEDS_REVISION') then s.revision_number else s.revision_number + 1 end) as revision_number")
            ->selectSub(SimsopDrafters::assignedDrafter(), 'drafter_id')
            ->selectSub((clone $activities)->select('note')->whereIn('action', ['returned', 'rejected', 'revision_requested', 'revision_started'])
                ->whereNotNull('note')->where('note', '<>', '')
                ->orderByDesc('created_at')->orderByDesc('id')->limit(1), 'return_note');

        if (! EnsureSuperAdmin::allows($request)) {
            $user = $request->user('web');
            $query->where(function (Builder $revisions) use ($request, $user): void {
                if (SimsopDrafters::canDraft($user)) {
                    $revisions->where(SimsopDrafters::assignedDrafter(), '=', $user->id);
                }
                $revisions->orWhere(fn (Builder $unassigned) => $this->scopeSimsopOwner($request,
                    $unassigned->whereNotExists(SimsopDrafters::assignedDrafter())));
            });
        }

        return $query->orderByDesc('s.updated_at')->orderBy('s.id')->orderBy('draft.id');
    }

    /** @param list<bool> $filters */
    public function simsopLibrary(Request $request, array $filters): Builder
    {
        $query = $this->simsopRows()->whereNotNull('state.published_at')
            ->whereIn('state.document_status', $this->allowedLibraryStatuses($request, $filters));
        if (! EnsureSuperAdmin::allows($request)) {
            $this->scopeSimsopSummary($query, $request->user('web'), published: true);
        }

        return $query;
    }

    /**
     * @param  list<bool>  $filters
     * @return list<string>
     */
    private function allowedLibraryStatuses(Request $request, array $filters): array
    {
        $statuses = [];
        foreach ($filters as $active) {
            if (EnsurePageAccess::allowsLibraryFilter($request, $active)) {
                array_push($statuses, ...($active ? ['ACTIVE'] : ['ARCHIVED', 'EXPIRED', 'REVOKED']));
            }
        }

        return $statuses;
    }

    public function simsopPending(Request $request): Builder
    {
        $query = $this->simsopRows()->whereNull('state.document_status')->whereIn('state.workflow_status', self::IN_PROGRESS)
            ->whereNotExists(DB::table('sops as successor')->whereColumn('successor.reference_id', 's.id')->whereNull('successor.deleted_at'));
        if (! EnsureSuperAdmin::allows($request)) {
            $user = $request->user('web');
            $this->scopeSimsopSummary($query, $user, published: false);
            $query->where(fn (Builder $pending) => $pending->where('state.workflow_status', '<>', 'DRAFT')
                ->orWhereNotExists(DB::table('sop_activities')->whereColumn('sop_id', 's.id')->where('action', 'revision_started'))
                ->orWhere('s.created_by', $user->id)->orWhere(SimsopDrafters::assignedDrafter(), '=', $user->id));
        }

        return $query;
    }

    public function searchSimsop(Builder $query, string $search): Builder
    {
        return $query->when($search !== '', fn (Builder $sops) => $sops->where(fn (Builder $fields) => $fields
            ->whereLike('s.title', "%{$search}%")->orWhereLike('s.code', "%{$search}%")
            ->orWhereLike('s.organization_code', "%{$search}%")->orWhereLike('s.organization_name', "%{$search}%")
            ->orWhereLike(DB::raw('cast(s.organization_id as varchar)'), "%{$search}%")
            ->orWhereLike('state.document_status', "%{$search}%")->orWhereLike('state.workflow_status', "%{$search}%")));
    }

    public function simsopMaster(Request $request): Builder
    {
        $placeholders = implode(', ', array_fill(0, count(self::IN_PROGRESS), '?'));
        $priority = "case when state.document_status = 'ACTIVE' and state.published_at is not null then 1
            when state.document_status is null and state.workflow_status in ({$placeholders}) then 2 else 3 end";
        $documents = $this->scopeSimsopOwner($request, $this->simsopRows(), includeCreator: false)
            ->select(['s.id', 's.title', 's.code as number'])
            ->selectRaw(self::SIMSOP_DOCUMENT_KEY.' as sop_key')
            ->selectRaw("coalesce(nullif(s.organization_code, ''), cast(s.organization_id as varchar)) as organization_key")
            ->selectRaw("coalesce(nullif(s.organization_name, ''), nullif(s.organization_code, ''), cast(s.organization_id as varchar)) as organization_id")
            ->selectRaw("{$priority} as availability_rank", self::IN_PROGRESS)
            ->selectRaw('row_number() over (partition by '.self::SIMSOP_DOCUMENT_KEY." order by {$priority}, coalesce(s.revision_number, 0) desc, s.id desc) as revision_rank", self::IN_PROGRESS);

        return DB::query()->fromSub($documents, 'documents')->where('revision_rank', 1)
            ->selectRaw("documents.*, case availability_rank when 1 then 'Tersedia' when 2 then 'Dalam proses' else 'Belum tersedia' end as availability");
    }

    public function simsopMasterReferences(Request $request): Builder
    {
        $entries = DB::table('simsop_master_entries as m')
            ->leftJoin('sops as s', 's.id', '=', 'm.sop_id')
            ->leftJoinSub($this->simsopMaster($request), 'document',
                fn (JoinClause $join) => $join->on('document.sop_key', '=', DB::raw(self::SIMSOP_DOCUMENT_KEY)))
            ->select('m.*', 'document.number')
            ->selectRaw("coalesce(document.availability, 'Belum tersedia') as availability");

        if (! EnsureSuperAdmin::allows($request)) {
            [$organizationId, $organizationCode] = $this->simsopOrganization($request->user('web'));
            $entries->whereIn('m.organization_id', array_filter([(string) $organizationId, $organizationCode]));
        }

        return $entries;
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
        $user = $request->user('web');
        if ($user?->is_active && self::usesSimsop()) {
            return $this->simsopDashboard($request);
        }

        $metrics = [];
        $visible = [];
        foreach ([true, false] as $active) {
            if (EnsurePageAccess::allowsLibraryFilter($request, $active)) {
                $library = $this->library($request, $active);
                $metrics[$active ? 'Aktif' : 'Tidak berlaku'] = (clone $library)->distinct()->count('s.id');
                $visible[] = (clone $library)->select('s.id');
                if ($active) {
                    $metrics['Perlu ditinjau'] = $library->where('v.review_date', '<=', today('Asia/Jakarta')->addDays(30)->toDateString())->count();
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

    private function simsopDashboard(Request $request): array
    {
        $pending = $this->simsopPending($request);
        $sopKey = self::SIMSOP_DOCUMENT_KEY;
        $visible = (clone $pending)->selectRaw($sopKey.' as sop_key');
        $metrics = [];

        foreach ([true, false] as $active) {
            if (EnsurePageAccess::allowsLibraryFilter($request, $active)) {
                $library = $this->simsopLibrary($request, [$active]);
                $metrics[$active ? 'Aktif' : 'Tidak berlaku'] = (clone $library)->distinct()->count(DB::raw($sopKey));
                $visible->union($library->selectRaw($sopKey.' as sop_key'));

                if ($active) {
                    $metrics['Perlu ditinjau'] = (clone $library)->where('state.review_date', '<=', today('Asia/Jakarta')->addDays(30)->toDateString())
                        ->distinct()->count(DB::raw($sopKey));
                }
            }
        }

        if (EnsurePageAccess::allows($request, SopVersionWorkflow::DRAFT_PAGE)) {
            $metrics['Draf SOP'] = (clone $pending)->where('state.workflow_status', 'DRAFT')->distinct()->count(DB::raw($sopKey))
                + AccountDrafts::query($request->user('web'))->count();
        }

        $metrics['Dalam proses'] = $pending->distinct()->count(DB::raw($sopKey));
        $metrics['Total SOP'] = DB::query()->fromSub($visible, 'visible_sops')->distinct()->count('sop_key');

        return ['metrics' => $metrics, 'completion' => collect(), 'usesLegacySopSummary' => false];
    }

    public function dashboardDocuments(Request $request): Builder
    {
        $documents = $this->simsopPending($request)->select(SimsopDocument::LIST_COLUMNS)
            ->selectRaw(self::SIMSOP_DOCUMENT_KEY.' as sop_key, 2 as priority');

        foreach ([true, false] as $active) {
            if (EnsurePageAccess::allowsLibraryFilter($request, $active)) {
                $documents->unionAll($this->simsopLibrary($request, [$active])->select(SimsopDocument::LIST_COLUMNS)
                    ->selectRaw(self::SIMSOP_DOCUMENT_KEY.' as sop_key, ? as priority', [$active ? 1 : 3]));
            }
        }

        $ranked = DB::query()->fromSub($documents, 'visible_documents')->select('*')
            ->selectRaw('row_number() over (partition by sop_key order by priority, coalesce(revision, 0) desc, id desc) as document_rank');

        return DB::query()->fromSub($ranked, 'summary')->where('document_rank', 1);
    }

    private function simsopRows(): Builder
    {
        return DB::table('sops as s')->leftJoin('sop_workflow_states as state', 'state.sop_id', '=', 's.id')->whereNull('s.deleted_at');
    }

    private function scopeSimsopOwner(Request $request, Builder $query, bool $includeCreator = true): Builder
    {
        if (EnsureSuperAdmin::allows($request)) {
            return $query;
        }

        $user = $request->user('web');
        [$organizationId, $organizationCode] = $this->simsopOrganization($user);
        if ($organizationId === null && $organizationCode === '') {
            return $includeCreator ? $query->where('s.created_by', $user->id) : $query->whereRaw('1 = 0');
        }

        return $query->where(fn (Builder $owner) => $owner
            ->when($organizationId !== null, fn (Builder $scope) => $scope->where('s.organization_id', $organizationId))
            ->when($organizationCode !== '', fn (Builder $scope) => $scope->orWhere('s.organization_code', $organizationCode)));
    }

    private function scopeSimsopSummary(Builder $query, User $user, bool $published): void
    {
        $includeOrganization = $published || SopVersionWorkflow::isDrafter($user);
        $includeCreator = ! $published && $includeOrganization;
        [$organizationId, $organizationCode] = $this->simsopOrganization($user);
        $organizationKeys = array_filter([(string) $organizationId, $organizationCode], fn (string $organization): bool => $organization !== '');

        $query->where(function (Builder $visible) use ($user, $published, $includeOrganization, $includeCreator, $organizationId, $organizationCode, $organizationKeys): void {
            $visible->whereRaw('upper(state.visibility) = ?', ['PUBLIC']);

            if ($includeOrganization && $organizationId !== null) {
                $visible->orWhere('s.organization_id', $organizationId);
            }
            if ($includeOrganization && $organizationCode !== '') {
                $visible->orWhere('s.organization_code', $organizationCode);
            }
            if ($includeCreator && $organizationId === null && $organizationCode === '') {
                $visible->orWhere('s.created_by', $user->id);
            }

            $submission = DB::table('sop_activities')->whereColumn('sop_id', 's.id')->whereIn('action', SimsopDocument::CONTENT_ACTIONS);
            foreach ($organizationKeys as $organization) {
                $visible->orWhere(fn (Builder $private) => $private->whereRaw('upper(state.visibility) = ?', ['PRIVATE'])
                    ->whereExists((clone $submission)->whereJsonContains('changes->private_unit_ids', $organization)));
            }
            if (! $published) {
                if (SimsopDrafters::canDraft($user)) {
                    $visible->orWhere(SimsopDrafters::assignedDrafter(), '=', $user->id);
                }
                foreach ([EnsurePageAccess::SOP_REVIEW => 'reviewer_ids', EnsurePageAccess::SOP_ESTABLISH => 'establisher_ids'] as $permission => $field) {
                    if (SopVersionWorkflow::hasPage($user, $permission)) {
                        $visible->orWhereExists(DB::table('sop_activities')->whereColumn('sop_id', 's.id')
                            ->whereIn('action', SimsopDocument::ASSIGNMENT_ACTIONS)->whereJsonContains('changes->'.$field, $user->id));
                    }
                }
            } elseif (SopVersionWorkflow::hasPage($user, EnsurePageAccess::SOP_ESTABLISH)) {
                $visible->orWhereExists(DB::table('sop_activities')->whereColumn('sop_id', 's.id')
                    ->where('action', 'establishment_approved')->where('actor_id', $user->id));
            }
            if ($organizationId !== null) {
                $unitAccess = DB::table('sop_unit_access as access')->whereColumn('access.sop_id', 's.id')
                    ->where('access.organization_id', $organizationId)->whereNotNull('access.approved_at')
                    ->where(fn (Builder $grant) => $grant->where('access.kind', 'invitation')
                        ->orWhere(fn (Builder $private) => $private->where('access.kind', 'private')->whereRaw('upper(state.visibility) = ?', ['PRIVATE'])));
                $visible->orWhereExists($unitAccess);
            }
        });
    }

    /** @return array{?int, string} */
    private function simsopOrganization(User $user): array
    {
        $organization = SopVersionWorkflow::organization($user);
        $organizationId = filter_var($organization, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);

        return [$organizationId === false ? null : $organizationId, $user->organization_code ?: ($organizationId === false ? $organization : '')];
    }
}
