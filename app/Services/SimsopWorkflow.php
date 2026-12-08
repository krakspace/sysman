<?php

namespace App\Services;

use App\Http\Controllers\User\UserImpersonationController;
use App\Http\Middleware\EnsurePageAccess;
use App\Models\User;
use Illuminate\Http\Request;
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

    public function workspace(Request $request, stdClass $document): array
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
        $canResubmit = $document->workflow_status === 'NEEDS_REVISION' && $document->document_status === null
            && $this->drafters->isAssigned($request->user('web'), $document->id);
        $returned = $events->where('action', 'returned')->last();
        $revision = $returned === null ? null : (object) [
            'version_id' => $document->id, 'actor_id' => $returned->actor_id, 'note' => $returned->note,
            'action' => (json_decode($returned->changes ?? '', true)['stage'] ?? null) === 'establisher' ? 'return_establishment' : 'return',
            'position' => null,
        ];
        $currentApprover = $turn === null ? null : [
            'stage' => $turn['stage'],
            'position' => ($turn['stage'] === 'reviewer'
                ? $reviewSteps->firstWhere('reviewer_id', $turn['actor'])
                : $establishmentSteps->firstWhere('establisher_id', $turn['actor']))?->position,
        ];

        return [
            'reviewSteps' => $reviewSteps, 'establishmentSteps' => $establishmentSteps, 'revision' => $revision,
            'current' => $reviewSteps->firstWhere('initialed_at', null), 'currentApprover' => $currentApprover,
            'canEdit' => $canResubmit || ($canAct && $turn['stage'] === 'reviewer'), 'canResubmit' => $canResubmit,
            'simsopEventId' => (int) ($events->last()?->id ?? 0),
            'detail' => ['can_manage_approvers' => false, 'can_revise' => false, 'can_approve' => $canAct, 'can_return' => $canAct,
                'actions' => ['preview_url' => route('sop.submissions.preview', $document->id)]],
        ];
    }

    public function decide(Request $request, int $id, array $input): string
    {
        return DB::transaction(function () use ($request, $id, $input): string {
            $state = DB::table('sop_workflow_states')->where('sop_id', $id);
            abort_unless((clone $state)->lockForUpdate()->first(), 404);

            $document = $this->queries->simsopPending($request)->where('s.id', $id)
                ->first([...SimsopDocument::DETAIL_COLUMNS, 's.created_by']);
            abort_unless($document, 404);

            $actor = $request->user('web');
            $decision = $input['action'] ?? 'establish';
            $audit = ['impersonating_admin_id' => $request->session()->get(UserImpersonationController::SESSION_KEY)];
            if ($document->workflow_status === 'NEEDS_REVISION' && in_array($decision, ['edit', 'resubmit'], true)) {
                abort_unless($this->drafters->isAssigned($actor, $id), 403, 'Revisi hanya dapat dikerjakan oleh Drafter yang ditugaskan.');
                $events = $this->events(collect([$id]));
                abort_unless((int) $input['event_id'] === (int) $events->last()?->id, 409, 'Draf sudah berubah. Buka kembali revisi SOP.');
                [$reviewers] = $this->assignments($events);
                if ($decision === 'edit') {
                    return $this->edit($document, $actor, $reviewers[0] ?? null, $input, $audit + ['stage' => 'drafter']);
                }

                $this->edit($document, $actor, $reviewers[0] ?? null, $input, $audit + ['stage' => 'drafter']);
                $state->update(['workflow_status' => 'IN_REVIEW', 'lock_version' => DB::raw('lock_version + 1')]);
                $this->record($document, $actor, 'resubmitted', 'resubmit', [$reviewers[0] ?? null], $audit + ['stage' => 'drafter']);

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

                return $this->edit($document, $actor, $turn['reviewers'][0], $input, $audit);
            }

            if ($decision === 'return') {
                $drafter = $this->drafters->forReturn($document);
                $state->update(['workflow_status' => 'NEEDS_REVISION', 'lock_version' => DB::raw('lock_version + 1')]);
                $notice = $stage === 'reviewer' ? 'return' : 'return_establishment';
                $this->record($document, $actor, 'returned', $notice, [$drafter?->id], $audit + ['drafter_id' => $drafter?->id], $input['note']);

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

                return $next === null ? 'Semua Reviewer telah menyetujui. SOP menunggu penetapan.' : 'Paraf dicatat. SOP diteruskan ke Reviewer berikutnya.';
            }

            if ($next !== null) {
                $state->increment('lock_version');
                $this->record($document, $actor, 'establishment_approved', 'establishment_approved', [$document->created_by, $next], $audit);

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
                $active->whereIn('sop_id', $revisions->select('id'))->update(['document_status' => 'ARCHIVED']);
            }
            DB::table('sops')->where('id', $id)->update(['establish_by' => mb_substr($actor->name, 0, 50), 'establish_at' => $now, 'updated_at' => $now]);
            $state->update(['workflow_status' => 'ESTABLISHED', 'document_status' => 'ACTIVE', 'published_at' => $now,
                'effective_date' => $now->toDateString(), 'lock_version' => DB::raw('lock_version + 1')]);
            $this->record($document, $actor, 'establishment_approved', 'established', [$document->created_by], $audit);

            return 'SOP berhasil ditetapkan dan sudah berlaku di Pustaka SOP.';
        }, 3);
    }

    private function events(Collection $ids): Collection
    {
        return DB::table('sop_activities')->whereIn('sop_id', $ids)->orderBy('id')
            ->get(['id', 'sop_id', 'actor_id', 'action', 'changes', 'note', 'created_at']);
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
        $assignment = json_decode($events->firstWhere('action', 'submitted')?->changes ?? '', true);
        $establishers = array_values(array_unique($assignment['establisher_ids'] ?? []));
        $reviewers = array_values(array_diff(array_unique($assignment['reviewer_ids'] ?? []), $establishers));

        return [$reviewers, $establishers];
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
        $procedure = $currentText === $newText ? $current['procedure'] : SopProcedure::clean($newText."\n");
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
        $audit['content'] = array_intersect_key($updated, array_flip(['definition', 'purpose', 'related']));
        if ($document->workflow_status === 'NEEDS_REVISION') {
            $this->record($document, $actor, 'review_edited', 'review_edited', [], $audit);

            return 'Perubahan revisi disimpan. Buka revisi kembali untuk mengajukannya.';
        }
        $this->record($document, $actor, 'review_edited', 'review_edited', [$document->created_by, $firstReviewer], $audit);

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
}
