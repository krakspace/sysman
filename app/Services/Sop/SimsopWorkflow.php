<?php

namespace App\Services\Sop;

use App\Http\Controllers\User\UserImpersonationController;
use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\User;
use App\Services\AdminActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

final class SimsopWorkflow
{
    public function __construct(private SopQueries $queries, private SopApprovalPreview $preview, private SopVersionWorkflow $versions, private SimsopDrafters $drafters) {}

    public static function allowsAssignment(User $user, string $permission): bool
    {
        $permissions = $user->getPermissionsViaRoles()->where('guard_name', 'web');

        return $user->is_active && $permissions->contains('name', EnsurePageAccess::permission($permission))
            && ($permission !== EnsurePageAccess::SOP_REVIEW
                || ! $permissions->contains('name', EnsurePageAccess::permission(EnsurePageAccess::SOP_ESTABLISH)));
    }

    /** @return array<int, array{stage: string, actor: string, remaining: list<string>, reviewers: list<string>, establishers: list<string>, event_id: int}> */
    public function turns(Request $request, Collection $documents): array
    {
        $events = $this->events($documents->pluck('id'))->groupBy('sop_id');
        $turns = [];
        foreach ($documents as $document) {
            $turn = $this->turn($document, $events->get($document->id, collect()));
            if ($turn !== null && $this->canAct($request, $turn)) {
                $turns[$document->id] = $turn;
            }
        }

        return $turns;
    }

    public function offer(Request $request, stdClass $document, array $content): ?array
    {
        $turn = $this->turns($request, collect([$document]))[$document->id] ?? null;
        if ($turn === null) {
            return null;
        }

        $document->content = json_encode($content, JSON_THROW_ON_ERROR);

        return $this->preview->payload($request, $document, $turn['stage'], $turn['event_id'], route('simsop.decide', $document->id));
    }

    public function workspace(Request $request, stdClass $document, bool $includeTracking = false): array
    {
        $events = $this->events(collect([$document->id]));
        [$reviewers, $establishers] = $this->assignments($events);
        $approved = $this->currentApprovals($events);
        $names = User::query()->whereIn('id', [...$reviewers, ...$establishers])->pluck('name', 'id');

        $steps = function (array $ids, string $role, string $action, string $approvedAt) use ($document, $approved, $names): Collection {
            $signatures = $approved->where('action', $action)->keyBy('actor_id');

            return collect($ids)->map(function (string $userId, int $position) use ($document, $role, $approvedAt, $signatures, $names): stdClass {
                $signature = $signatures->get($userId);
                $details = json_decode($signature?->changes ?? '', true);

                return (object) [
                    'version_id' => $document->id, $role.'_id' => $userId, 'position' => $position + 1,
                    'name' => $names->get($userId, 'Akun tidak tersedia'), $approvedAt => $signature?->created_at,
                    'signed_name' => $details['signed_name'] ?? null, 'signed_job_title' => $details['signed_job_title'] ?? null,
                ];
            });
        };

        $reviewSteps = $steps($reviewers, 'reviewer', 'review_approved', 'initialed_at');
        $establishmentSteps = $steps($establishers, 'establisher', 'establishment_approved', 'approved_at');
        $turn = $this->turn($document, $events);
        $canAct = $turn !== null && $this->canAct($request, $turn);
        $canResubmit = $this->canEditRevision($document)
            && $this->drafters->isAssigned($request->user('web'), $document->id);
        $returned = $events->where('action', 'returned')->last()
            ?? $events->where('action', 'revision_started')->filter(fn (stdClass $event): bool => filled($event->note))->last();
        $latestResubmitOrEdit = $events->whereIn('action', ['resubmitted', 'review_edited'])->last();
        if ($returned !== null && $document->workflow_status === 'IN_REVIEW' && $latestResubmitOrEdit !== null && $latestResubmitOrEdit->id > $returned->id) {
            $returned = null;
        }
        $revision = $returned === null ? null : (object) [
            'version_id' => $document->id, 'actor_id' => $returned->actor_id, 'actor_name' => $returned->actor_name, 'note' => $returned->note,
            'action' => $returned->action === 'revision_started'
                ? 'revision_started'
                : ((json_decode($returned->changes ?? '', true)['stage'] ?? null) === 'establisher' ? 'return_establishment' : 'return'),
            'position' => null,
        ];
        $currentApprover = $turn === null ? null : [
            'stage' => $turn['stage'],
            'position' => ($turn['stage'] === 'reviewer'
                ? $reviewSteps->firstWhere('reviewer_id', $turn['actor'])
                : $establishmentSteps->firstWhere('establisher_id', $turn['actor']))?->position,
        ];
        $approverOptions = EnsureSuperAdmin::allows($request)
            ? $this->missingApproverOptions($document, $events, $reviewers, $establishers)
            : [];

        $workspace = [
            'reviewSteps' => $reviewSteps, 'establishmentSteps' => $establishmentSteps, 'revision' => $revision,
            'current' => $reviewSteps->firstWhere('initialed_at', null), 'currentApprover' => $currentApprover,
            'canEdit' => $canResubmit || ($canAct && $turn['stage'] === 'reviewer'), 'canResubmit' => $canResubmit,
            'simsopEventId' => (int) ($events->last()?->id ?? 0),
            'simsopApproverOptions' => $approverOptions,
            'detail' => ['can_manage_approvers' => false, 'can_revise' => false, 'can_approve' => $canAct, 'can_return' => $canAct,
                'actions' => ['preview_url' => route('sop.submissions.preview', $document->id)]],
        ];

        if ($includeTracking) {
            $workspace['partinjauTracking'] = $this->partinjauTracking($document, $events, $approved, $names->get($turn['actor'] ?? ''));
        }

        return $workspace;
    }

    /** @return list<array{label: string, state: string, detail: string}> */
    private function partinjauTracking(stdClass $document, Collection $events, Collection $approved, ?string $currentName): array
    {
        $submitted = $events->whereIn('action', ['submitted', 'revision_submitted', 'resubmitted'])->last();
        $reviewed = $approved->where('action', 'review_approved')->last();
        $established = $approved->where('action', 'establishment_approved')->last();
        $returned = $events->where('action', 'returned')->last();
        $draft = $document->workflow_status === 'DRAFT';
        $published = $document->document_status !== null || $document->workflow_status === 'ESTABLISHED';
        $awaitingEstablishment = $document->workflow_status === 'WAITING_ESTABLISHMENT';
        $needsRevision = $document->workflow_status === 'NEEDS_REVISION';
        $returnedByEstablisher = $needsRevision && (json_decode($returned?->changes ?? '', true)['stage'] ?? null) === 'establisher';
        $reviewComplete = $published || $awaitingEstablishment || $returnedByEstablisher;

        $stage = static function (string $label, string $state, ?string $person = null, ?string $date = null, ?string $fallback = null): array {
            $date = $date ? Carbon::parse($date)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : null;
            $detail = implode(' · ', array_filter([$person, $date]));

            return ['label' => $label, 'state' => $state, 'detail' => $detail ?: ($fallback ?? ($state === 'done' ? 'Tercatat' : 'Menunggu'))];
        };

        return [
            $stage('Diajukan', $draft ? 'current' : 'done', $submitted?->actor_name, $submitted?->created_at ?? ($draft ? null : $document->created_at)),
            $needsRevision && ! $returnedByEstablisher
                ? $stage('Perlu revisi', 'needs-revision', $returned?->actor_name, $returned?->created_at, 'Menunggu revisi')
                : $stage('Ditinjau', $reviewComplete ? 'done' : ($draft ? 'pending' : 'current'),
                    $reviewComplete ? $reviewed?->actor_name : $currentName, $reviewComplete ? $reviewed?->created_at : null),
            $returnedByEstablisher
                ? $stage('Perlu revisi', 'needs-revision', $returned?->actor_name, $returned?->created_at, 'Menunggu revisi')
                : $stage('Disetujui', $published ? 'done' : ($awaitingEstablishment ? 'current' : 'pending'),
                    $published ? ($established?->actor_name ?? $document->establish_by) : ($awaitingEstablishment ? $currentName : null),
                    $published ? ($established?->created_at ?? $document->establish_at) : null),
            $stage('Selesai', $published ? 'done' : 'pending', null, $published ? ($document->published_at ?? $document->establish_at) : null),
        ];
    }

    public function decide(Request $request, int $id, array $input): string
    {
        return DB::transaction(function () use ($request, $id, $input): string {
            $state = DB::table('sop_workflow_states')->where('sop_id', $id);
            abort_unless((clone $state)->lockForUpdate()->first(), 404);

            $document = $this->queries->simsopPending($request)->where('s.id', $id)
                ->first(SimsopDocument::DETAIL_COLUMNS);
            abort_unless($document, 404);

            $actor = $request->user('web');
            $decision = $input['action'] ?? 'establish';
            $audit = ['impersonating_admin_id' => $request->session()->get(UserImpersonationController::SESSION_KEY)];
            if ($decision === 'assign_approvers') {
                abort_unless(EnsureSuperAdmin::allows($request), 403);

                return $this->assignMissingApprovers($document, $actor, $input);
            }
            if ($this->canEditRevision($document) && in_array($decision, ['edit', 'resubmit'], true)) {
                abort_unless($this->drafters->isAssigned($actor, $id), 403, 'Revisi hanya dapat dikerjakan oleh Drafter yang ditugaskan.');
                $events = $this->events(collect([$id]));
                abort_unless((int) $input['event_id'] === (int) $events->last()?->id, 409, 'Draf sudah berubah. Buka kembali revisi SOP.');
                [$reviewers, $establishers] = $this->assignments($events);
                if ($decision === 'edit') {
                    $result = $this->edit($document, $actor, $reviewers[0] ?? null, $input, $audit + ['stage' => 'drafter']);
                    $this->markActorNotificationsRead($actor, $id);

                    return $result;
                }

                if ($reviewers === [] || $establishers === []) {
                    throw ValidationException::withMessages(['approvers' => 'Minta Super Admin melengkapi penugasan Reviewer dan Establisher sebelum revisi diajukan.']);
                }
                $this->edit($document, $actor, $reviewers[0], $input, $audit + ['stage' => 'drafter']);
                $document->title = $input['fields']['title'];
                $state->update(['workflow_status' => 'IN_REVIEW', 'lock_version' => DB::raw('lock_version + 1')]);
                if ($document->workflow_status === 'DRAFT') {
                    $this->record($document, $actor, 'revision_submitted', 'submitted', [$reviewers[0]], $audit + ['stage' => 'drafter']);
                    $this->markActorNotificationsRead($actor, $id);
                    AdminActivity::record($actor, 'sop', (string) $id, $document->title ?? 'SOP tanpa judul', 'submitted');

                    return 'Revisi diajukan untuk pemeriksaan Reviewer.';
                }
                $this->record($document, $actor, 'resubmitted', 'resubmit', [$reviewers[0]], $audit + ['stage' => 'drafter']);
                $this->markActorNotificationsRead($actor, $id);
                AdminActivity::record($actor, 'sop', (string) $id, $document->title ?? 'SOP tanpa judul', 'resubmitted');

                return 'Revisi diajukan kembali untuk pemeriksaan Reviewer.';
            }

            $turn = $this->turns($request, collect([$document]))[$id] ?? null;
            abort_unless($turn, 403, 'Akun ini belum mendapat giliran.');
            abort_unless((int) $input['event_id'] === $turn['event_id'], 409, 'Giliran SOP sudah berubah. Muat ulang daftar pengajuan.');

            $stage = $turn['stage'];
            $next = $turn['remaining'][1] ?? null;
            $audit['stage'] = $stage;
            $now = now();

            if ($decision === 'edit') {
                abort_unless($stage === 'reviewer', 403);
                $result = $this->edit($document, $actor, $turn['reviewers'][0], $input, $audit);
                $this->markActorNotificationsRead($actor, $id);

                return $result;
            }

            if ($decision === 'return') {
                if ($stage === 'establisher' && $turn['reviewers'] !== []) {
                    $firstReviewer = $turn['reviewers'][0];
                    $state->update(['workflow_status' => 'IN_REVIEW', 'lock_version' => DB::raw('lock_version + 1')]);
                    $this->record(
                        $document,
                        $actor,
                        'returned',
                        'return_establishment',
                        [$firstReviewer],
                        $audit + ['target' => 'reviewer', 'reviewer_id' => $firstReviewer],
                        $input['note'],
                    );
                    $this->markActorNotificationsRead($actor, $id);
                    AdminActivity::record($actor, 'sop', (string) $id, $document->title ?? 'SOP tanpa judul', 'returned', after: [
                        'stage' => $stage,
                        'note' => Str::limit($input['note'], 255, ''),
                    ]);

                    return 'SOP dikembalikan ke Reviewer beserta catatan revisi.';
                }

                $drafter = $this->drafters->forReturn($document);
                $state->update(['workflow_status' => 'NEEDS_REVISION', 'lock_version' => DB::raw('lock_version + 1')]);
                $notice = $stage === 'reviewer' ? 'return' : 'return_establishment';
                $this->record($document, $actor, 'returned', $notice, [$drafter?->id], $audit + ['drafter_id' => $drafter?->id], $input['note']);
                $this->markActorNotificationsRead($actor, $id);
                AdminActivity::record($actor, 'sop', (string) $id, $document->title ?? 'SOP tanpa judul', 'returned', after: [
                    'stage' => $stage,
                    'note' => Str::limit($input['note'], 255, ''),
                ]);

                return $drafter ? 'SOP dikembalikan ke Drafter beserta catatan revisi.' : 'SOP dikembalikan. Penugasan Drafter belum tersedia.';
            }

            abort_unless(($stage === 'reviewer' && $decision === 'initial') || ($stage === 'establisher' && $decision === 'establish'), 403);
            $document->content = json_encode(SimsopDocument::preview($document), JSON_THROW_ON_ERROR);
            $this->preview->requireConfirmation($request, $document, $stage, $turn['event_id'], $input);
            $audit += $this->versions->approvalSnapshot($actor, $stage, $input['approval_method'] ?? 'signature', issueLocalVerificationToken: false);

            if ($stage === 'reviewer') {
                $state->update(['workflow_status' => $next === null ? 'WAITING_ESTABLISHMENT' : 'IN_REVIEW',
                    'lock_version' => DB::raw('lock_version + 1')]);
                $this->record($document, $actor, 'review_approved', 'initial', [$document->created_by, $next ?? ($turn['establishers'][0] ?? null)], $audit);
                $this->markActorNotificationsRead($actor, $id);
                AdminActivity::record($actor, 'sop', (string) $id, $document->title ?? 'SOP tanpa judul', 'review_approved');

                return $next === null ? 'Semua Reviewer telah menyetujui. SOP menunggu penetapan.' : 'Paraf dicatat. SOP diteruskan ke Reviewer berikutnya.';
            }

            if ($next !== null) {
                $state->increment('lock_version');
                $this->record($document, $actor, 'establishment_approved', 'establishment_approved', [$document->created_by, $next], $audit);
                $this->markActorNotificationsRead($actor, $id);
                AdminActivity::record($actor, 'sop', (string) $id, $document->title ?? 'SOP tanpa judul', 'approved');

                return 'Persetujuan dicatat. SOP diteruskan ke Establisher berikutnya.';
            }

            if (filled($document->number)) {
                if (DB::connection()->getDriverName() === 'pgsql') {
                    DB::selectOne('select pg_advisory_xact_lock(hashtext(?))', ['simsop-publication:'.$document->number]);
                }
                $revisions = DB::table('sops')->where('code', $document->number)->whereNull('deleted_at')->where('id', '!=', $id);
                $active = DB::table('sop_workflow_states')->where('document_status', 'ACTIVE');
                abort_if((clone $active)->whereIn('sop_id', (clone $revisions)->where('revision_number', '>', $document->revision)->select('id'))->exists(),
                    409, 'Revisi SOP yang lebih baru sudah berlaku.');
                $archivedSops = (clone $revisions)->join('sop_workflow_states as st', 'st.sop_id', '=', 'sops.id')
                    ->where('st.document_status', 'ACTIVE')
                    ->get(['sops.id', 'sops.title', 'sops.revision_number as revision']);
                $active->whereIn('sop_id', $revisions->select('id'))->update(['document_status' => 'ARCHIVED']);
                foreach ($archivedSops as $old) {
                    DB::table('sop_activities')->insert([
                        'sop_id' => $old->id,
                        'actor_id' => $actor->id,
                        'actor_name' => $actor->name,
                        'action' => 'archived',
                        'note' => null,
                        'changes' => json_encode(['superseded_by_sop_id' => $id, 'superseded_by_revision' => $document->revision], JSON_THROW_ON_ERROR),
                        'recipient_user_ids' => '[]',
                        'created_at' => $now,
                    ]);
                }
            }
            $number = filled($document->number) ? $document->number : $this->nextNumber($document);
            DB::table('sops')->where('id', $id)->update(['code' => $number, 'establish_by' => mb_substr($actor->name, 0, 50),
                'establish_at' => $now, 'updated_at' => $now]);
            $state->update(['workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => $now,
                'effective_date' => $now->copy()->setTimezone('Asia/Jakarta')->toDateString(), 'lock_version' => DB::raw('lock_version + 1')]);
            $this->record($document, $actor, 'establishment_approved', 'established', [$document->created_by], $audit);
            $this->markActorNotificationsRead($actor, $id);
            AdminActivity::record($actor, 'sop', (string) $id, $document->title ?? 'SOP tanpa judul', 'established', after: [
                'number' => $number,
            ]);

            return 'SOP berhasil ditetapkan dan sudah berlaku di Pustaka SOP.';
        }, 3);
    }

    private function canEditRevision(stdClass $document): bool
    {
        return $document->document_status === null && ($document->workflow_status === 'NEEDS_REVISION'
            || ($document->workflow_status === 'DRAFT' && $document->reference_id !== null));
    }

    private function nextNumber(stdClass $document): string
    {
        $prefix = SopNumbering::prefix($document->organization_code ?: (string) $document->organization_id);
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::selectOne('select pg_advisory_xact_lock(hashtext(?))', ['simsop-number:'.$prefix]);
        }

        $last = 0;
        foreach (DB::table('sops')->whereRaw('substr(code, 1, ?) = ?', [strlen($prefix), $prefix])->select('code')->cursor() as $existing) {
            $last = max($last, SopNumbering::sequence($existing->code, $prefix) ?? 0);
        }
        abort_if($last === PHP_INT_MAX, 409, 'Rentang nomor SOP sudah habis.');

        return SopNumbering::format($prefix, $last + 1);
    }

    private function events(Collection $ids): Collection
    {
        return DB::table('sop_activities')->whereIn('sop_id', $ids)->orderBy('id')
            ->get(['id', 'sop_id', 'actor_id', 'actor_name', 'action', 'changes', 'note', 'created_at']);
    }

    /** @return array{stage: string, actor: string, remaining: list<string>, reviewers: list<string>, establishers: list<string>, event_id: int}|null */
    private function turn(stdClass $document, Collection $events): ?array
    {
        $stage = match ($document->workflow_status) {
            'IN_REVIEW' => 'reviewer',
            'WAITING_ESTABLISHMENT' => 'establisher',
            default => null,
        };
        if ($stage === null || $document->document_status !== null) {
            return null;
        }

        [$reviewers, $establishers] = $this->assignments($events);
        $approved = $this->currentApprovals($events)
            ->where('action', $stage === 'reviewer' ? 'review_approved' : 'establishment_approved')->pluck('actor_id')->all();
        $remaining = array_values(array_diff($stage === 'reviewer' ? $reviewers : $establishers, $approved));

        return $remaining === [] ? null : [
            'stage' => $stage, 'actor' => $remaining[0], 'remaining' => $remaining,
            'reviewers' => $reviewers, 'establishers' => $establishers, 'event_id' => (int) $events->last()->id,
        ];
    }

    /** @return array{list<string>, list<string>} */
    private function assignments(Collection $events): array
    {
        $assignment = json_decode($events->last(fn (stdClass $event): bool => in_array($event->action, SimsopDocument::ASSIGNMENT_ACTIONS, true))?->changes ?? '', true);
        $establishers = array_values(array_unique($assignment['establisher_ids'] ?? []));
        $reviewers = array_values(array_diff(array_unique($assignment['reviewer_ids'] ?? []), $establishers));

        return [$reviewers, $establishers];
    }

    private function missingApproverOptions(stdClass $document, Collection $events, array $reviewers, array $establishers): array
    {
        if ($document->document_status !== null || ! in_array($document->workflow_status, SopQueries::IN_PROGRESS, true)) {
            return [];
        }

        $missing = [];
        if ($reviewers === [] && $document->workflow_status !== 'WAITING_ESTABLISHMENT') {
            $missing['reviewer_id'] = EnsurePageAccess::SOP_REVIEW;
        }
        if ($establishers === []) {
            $missing['establisher_id'] = EnsurePageAccess::SOP_ESTABLISH;
        }
        if ($missing === []) {
            return [];
        }

        $submission = json_decode($events->first(fn (stdClass $event): bool => in_array($event->action, SimsopDocument::CONTENT_ACTIONS, true))?->changes ?? '', true);
        $excluded = array_filter([$submission['drafter_id'] ?? null, $document->created_by, ...$reviewers, ...$establishers],
            fn (?string $id): bool => Str::isUuid($id));
        $shared = $submission['shared_unit_ids'] ?? [];
        $organizations = [(string) $document->organization_id, $document->organization_code, ...$shared];
        $accounts = User::query()->where('is_active', true)->whereNotIn('id', $excluded)->with('roles.permissions')->orderBy('name')->get();

        return array_map(fn (string $permission): Collection => $accounts->filter(fn (User $user): bool => self::allowsAssignment($user, $permission)
            && ($shared === [] || in_array(SopVersionWorkflow::organization($user), $organizations, true)))->keyBy('id'), $missing);
    }

    private function assignMissingApprovers(stdClass $document, User $actor, array $input): string
    {
        $events = $this->events(collect([$document->id]));
        abort_unless((int) $input['event_id'] === (int) $events->last()?->id, 409, 'Penugasan sudah berubah. Buka kembali detail SOP.');
        [$reviewers, $establishers] = $this->assignments($events);
        $options = $this->missingApproverOptions($document, $events, $reviewers, $establishers);
        abort_if($options === [], 409, 'SOP ini tidak memerlukan penugasan tambahan.');

        $selected = [];
        foreach ($options as $field => $candidates) {
            $selected[$field] = $candidates->get(strtolower($input[$field] ?? ''));
            if ($selected[$field] === null) {
                throw ValidationException::withMessages([$field => 'Pilih akun aktif dengan izin yang sesuai.']);
            }
        }

        if (isset($selected['reviewer_id'])) {
            $reviewer = $selected['reviewer_id'];
            $reviewers = [$reviewer->id];
            SimsopSubmission::addReviewers($document->id, [$reviewer]);
        }
        if (isset($selected['establisher_id'])) {
            $establishers = [$selected['establisher_id']->id];
        }

        $recipient = match ($document->workflow_status) {
            'IN_REVIEW' => $selected['reviewer_id']->id ?? null,
            'WAITING_ESTABLISHMENT' => $selected['establisher_id']->id ?? null,
            default => null,
        };
        DB::table('sop_workflow_states')->where('sop_id', $document->id)->increment('lock_version');
        $this->record($document, $actor, 'approvers_changed', 'approvers_changed', [$recipient], [
            'reviewer_ids' => $reviewers, 'establisher_ids' => $establishers,
        ]);
        $approverNames = User::query()->whereIn('id', [...$reviewers, ...$establishers])->pluck('name', 'id');
        AdminActivity::record($actor, 'sop', (string) $document->id, $document->title ?? 'SOP tanpa judul', 'approvers_changed', after: [
            'reviewers' => array_values(array_map(fn (string $id): string => $approverNames->get($id, $id), $reviewers)),
            'establishers' => array_values(array_map(fn (string $id): string => $approverNames->get($id, $id), $establishers)),
        ]);

        return 'Penugasan SOP berhasil dilengkapi.';
    }

    private function currentApprovals(Collection $events): Collection
    {
        $edited = $events->whereIn('action', SimsopDocument::APPROVAL_RESET_ACTIONS)->last();

        return $events->where('id', '>', $edited?->id ?? 0)->whereIn('action', SimsopDocument::APPROVAL_ACTIONS);
    }

    private function edit(stdClass $document, User $actor, ?string $firstReviewer, array $input, array $audit): string
    {
        if ($input['visibility'] === 'Shared' && strcasecmp($document->visibility, 'Shared') !== 0) {
            throw ValidationException::withMessages(['visibility' => 'Pilih unit tambahan saat mengatur akses draf sebelum pengajuan.']);
        }

        $current = SimsopDocument::preview($document);
        $fields = array_map(fn (?string $field): string => $field ?? '', $input['fields']);
        $related = $input['related_units'];
        $defaultRelated = config('sop.related_units_default');
        $fields['related'] = in_array($defaultRelated, $related, true) ? $defaultRelated : implode("\n", $related);
        $currentText = trim(implode('', array_column($current['procedure']['ops'], 'insert')));
        $newText = str_replace(["\r\n", "\r"], "\n", $fields['procedure']);
        $procedure = $currentText === $newText ? SopProcedure::trimEdges($current['procedure']) : SopProcedure::clean($newText."\n");
        $fields['procedure'] = $procedure;
        $updated = array_replace($current, $fields);
        if (strlen(json_encode($updated, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 2000000) {
            throw ValidationException::withMessages(['fields' => 'Ukuran dokumen maksimal 2 MB.']);
        }
        $changed = array_keys(array_filter($fields, fn (mixed $value, string $name): bool => $value !== $current[$name], ARRAY_FILTER_USE_BOTH));
        if ($document->visibility !== $input['visibility']) {
            $audit['visibility'] = ['before' => $document->visibility, 'after' => $input['visibility']];
        }
        if ($changed === [] && ! isset($audit['visibility'])) {
            return 'Isi SOP sudah sesuai dengan versi yang tersimpan.';
        }

        DB::table('sops')->where('id', $document->id)->update([
            'title' => $updated['title'], 'organization_name' => $updated['unit'],
            'summary' => mb_substr($updated['definition'] ?? '', 0, 255), 'goal' => mb_substr($updated['purpose'] ?? '', 0, 255),
            'policy' => $updated['policy'], 'procedure' => json_encode($procedure, JSON_THROW_ON_ERROR),
            'updated_at' => now(), 'updated_by' => $actor->id,
        ]);
        DB::table('sop_workflow_states')->where('sop_id', $document->id)->increment('lock_version', 1, ['visibility' => $input['visibility']]);
        $audit['document_fields'] = $changed;
        $contentFields = array_unique(['definition', 'purpose', 'related', ...array_intersect($changed, ['title', 'unit', 'policy', 'procedure'])]);
        $audit['content'] = array_intersect_key($updated, array_flip($contentFields));
        if ($this->canEditRevision($document)) {
            $this->record($document, $actor, 'review_edited', 'review_edited', [], $audit);
            AdminActivity::record($actor, 'sop', (string) $document->id, $updated['title'] ?: ($document->title ?? 'SOP tanpa judul'), 'review_edited', after: [
                'fields' => $changed,
            ]);

            return 'Perubahan revisi disimpan. Buka revisi kembali untuk mengajukannya.';
        }
        $this->record($document, $actor, 'review_edited', 'review_edited', [$document->created_by, $firstReviewer], $audit);
        AdminActivity::record($actor, 'sop', (string) $document->id, $updated['title'] ?: ($document->title ?? 'SOP tanpa judul'), 'review_edited', after: [
            'fields' => $changed,
        ]);

        return 'Perubahan disimpan. Pemeriksaan dilanjutkan dari Reviewer pertama.';
    }

    private function canAct(Request $request, array $turn): bool
    {
        $actor = $request->user('web');

        return $turn['actor'] === $actor->id && SopVersionWorkflow::hasPage($actor,
            $turn['stage'] === 'reviewer' ? EnsurePageAccess::SOP_REVIEW : EnsurePageAccess::SOP_ESTABLISH);
    }

    private function record(stdClass $document, User $actor, string $action, string $notice, array $recipients, array $changes, ?string $note = null): void
    {
        $recipients = User::query()->whereIn('id', array_filter($recipients, fn (?string $id): bool => Str::isUuid($id)))
            ->where('is_active', true)->where('id', '!=', $actor->id)->pluck('id')->all();
        $now = now();
        $event = DB::table('sop_activities')->insertGetId([
            'sop_id' => $document->id, 'actor_id' => $actor->id, 'actor_name' => $actor->name, 'action' => $action,
            'note' => $note, 'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
            'recipient_user_ids' => json_encode($recipients, JSON_THROW_ON_ERROR), 'created_at' => $now,
        ]);
        DB::table('sop_notifications')->insert(array_map(fn (string $recipient): array => [
            'event_id' => (string) $event, 'recipient_id' => $recipient, 'sop_id' => $document->id,
            'title' => $document->title ?? 'SOP tanpa judul', 'revision_number' => $document->revision ?? 1,
            'action' => $notice, 'created_at' => $now,
        ], $recipients));
    }

    private function markActorNotificationsRead(User $actor, int $sopId): void
    {
        DB::table('sop_notifications')
            ->where('recipient_id', $actor->id)
            ->where('sop_id', $sopId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
