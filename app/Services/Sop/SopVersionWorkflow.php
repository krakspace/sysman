<?php

namespace App\Services\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class SopVersionWorkflow
{
    public const DRAFT_PAGE = 'pengelolaan.draf-sop';

    public const REVISION_PAGE = 'pengelolaan.perlu-revisi';

    public function __construct(private SopActivity $activity, private SopUnitAccess $unitAccess) {}

    public static function organization(User $user): string
    {
        return $user->organization_id ?? $user->organization_code ?? '';
    }

    public static function hasPage(User $user, string $page): bool
    {
        return $user->is_active && ($user->isAdministrator() || $user->getPermissionsViaRoles()
            ->where('guard_name', 'web')->contains('name', EnsurePageAccess::permission($page)));
    }

    public static function isDrafter(User $user): bool
    {
        return self::hasPage($user, self::DRAFT_PAGE) || self::hasPage($user, self::REVISION_PAGE);
    }

    public function owns(User $user, object $version): bool
    {
        $organization = self::organization($user);

        return self::isDrafter($user) && ($user->isAdministrator()
            || ($organization !== '' && $organization === $version->organization_id)
            || ($organization === '' && $version->created_by === $user->id));
    }

    public function versions(): Builder
    {
        return DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id');
    }

    public function visibleTo(User $user, Builder $query): Builder
    {
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isAdministrator()) {
            return $query;
        }

        $organization = self::organization($user);
        $drafter = self::isDrafter($user);

        return $query->where(function (Builder $visible) use ($user, $organization, $drafter): void {
            $visible->whereRaw('upper(v.visibility) = ?', ['PUBLIC']);
            if ($drafter) {
                $visible->orWhere(fn (Builder $owner) => $organization !== ''
                    ? $owner->where('s.organization_id', $organization)
                    : $owner->where('s.created_by', $user->id));
            }
            if ($organization !== '') {
                $visible->orWhereExists(SopUnitAccess::grantedQuery($organization));
                $visible->orWhere(fn (Builder $shared) => $shared->whereRaw('upper(v.visibility) = ?', ['SHARED'])->whereNotNull('v.shared_access_approved_at')
                    ->whereExists(fn (Builder $units) => $units->selectRaw('1')->from('sop_version_shared_units')
                        ->whereColumn('version_id', 'v.id')->where('organization_id', $organization)));
            }
            foreach ($this->approverStages() as [$table, $column, $time, $permission]) {
                if (self::hasPage($user, $permission)) {
                    $visible->orWhereExists(fn (Builder $steps) => $steps->selectRaw('1')->from($table)
                        ->whereColumn('version_id', 'v.id')->where($column, $user->id));
                }
            }
        });
    }

    public function allowedVersion(User $user, string $version): stdClass
    {
        $document = $this->visibleTo($user, $this->versions())->where('v.id', $version)
            ->first(['v.*', 's.number', 's.organization_id', 's.created_by']);
        abort_unless($document, 404);

        return $document;
    }

    public function lockVersion(string $version): stdClass
    {
        $sopId = DB::table('sop_versions')->where('id', $version)->value('sop_id');
        abort_unless($sopId, 404);
        $sop = DB::table('sops')->where('id', $sopId)->lockForUpdate()->first();
        $document = DB::table('sop_versions')->where('id', $version)->lockForUpdate()->first();
        abort_unless($sop && $document, 404);

        return (object) [...(array) $document, 'organization_id' => $sop->organization_id, 'created_by' => $sop->created_by, 'number' => $sop->number];
    }

    public function create(User $actor, array $input): stdClass
    {
        abort_unless(self::hasPage($actor, self::DRAFT_PAGE), 403);

        return DB::transaction(function () use ($actor, $input): stdClass {
            $sop = (string) Str::uuid();
            $version = (string) Str::uuid();
            $now = now();
            DB::table('sops')->insert([
                'id' => $sop, 'organization_id' => self::organization($actor), 'created_by' => $actor->id,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('sop_versions')->insert([
                'id' => $version, 'sop_id' => $sop, 'revision' => 1, 'title' => 'Draf SOP',
                'content' => json_encode(['related' => config('sop.related_units_default')], JSON_THROW_ON_ERROR), 'visibility' => 'Private', 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->activity->record($version, $actor, 'draft_created');

            return $this->updateDraft($actor, $this->lockVersion($version), $input);
        }, 3);
    }

    public function revise(User $actor, string $version): stdClass
    {
        return DB::transaction(function () use ($actor, $version): stdClass {
            $old = $this->lockVersion($version);
            abort_unless($this->owns($actor, $old), 403);
            $returns = $old->workflow_status === 'NEEDS_REVISION';
            $requested = $old->document_status === 'ACTIVE' && DB::table('sop_lifecycle_actions')
                ->where('version_id', $version)->where('action', 'request_revision')->exists();
            $child = DB::table('sop_versions')->where('previous_version_id', $version)->value('id');
            if ($child !== null) {
                return $this->allowedVersion($actor, $child);
            }
            abort_unless($returns || $requested, 409);
            abort_if(DB::table('sop_versions')->where('sop_id', $old->sop_id)->where('revision', '>', $old->revision)->exists(), 409);

            if ($returns && $old->document_status !== 'ARCHIVED') {
                $this->archive($old, $actor);
            }

            $newVersion = (string) Str::uuid();
            $revision = $old->revision + 1;
            $content = json_decode($old->content, true, flags: JSON_THROW_ON_ERROR);
            if (is_array($content) && array_key_exists('revision', $content)) {
                $content['revision'] = $revision;
            }
            DB::table('sop_versions')->insert([
                'id' => $newVersion, 'sop_id' => $old->sop_id, 'previous_version_id' => $version, 'revision' => $revision,
                'title' => $old->title, 'content' => json_encode($content, JSON_THROW_ON_ERROR), 'visibility' => $old->visibility,
                'review_date' => $old->review_date, 'expired_date' => $old->expired_date,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->syncSharedUnits($newVersion, $this->sharedUnits($version));
            $this->unitAccess->copy($version, $newVersion);
            foreach ($this->approverStages() as [$table, $column]) {
                $ids = DB::table($table)->where('version_id', $version)->orderBy('position')->pluck($column)->all();
                $this->syncSteps($newVersion, $table, $column, $ids);
            }

            $this->activity->record($newVersion, $actor, 'revision_created', changes: ['previous_version_id' => $version]);
            $this->activity->record($version, $actor, 'revision_started', changes: ['new_version_id' => $newVersion]);

            $draft = $this->allowedVersion($actor, $newVersion);
            if ($returns && $this->reviewerReturnedPredecessor($draft)) {
                $this->approveSharedAccess($draft, $actor);
            }

            return $this->allowedVersion($actor, $newVersion);
        }, 3);
    }

    public function save(User $actor, string $version, array $input): stdClass
    {
        return DB::transaction(function () use ($actor, $version, $input): stdClass {
            $document = $this->lockVersion($version);
            abort_unless($this->owns($actor, $document), 403);
            abort_unless($document->workflow_status === 'DRAFT' && $document->document_status === null, 409);
            abort_unless($document->lock_version === (int) $input['lock_version'], 409, 'Draf telah berubah. Muat ulang sebelum menyimpan.');

            return $this->updateDraft($actor, $document, $input);
        }, 3);
    }

    private function updateDraft(User $actor, stdClass $document, array $input): stdClass
    {
        $version = $document->id;
        $before = json_decode($document->content, true, flags: JSON_THROW_ON_ERROR) ?? [];
        $content = array_replace($before, $input['document'] ?? []);
        if (isset($input['procedure_text'])) {
            $procedure = str_replace(["\r\n", "\r"], "\n", $input['procedure_text']);
            $previous = implode('', array_column($before['procedure']['ops'] ?? $before['ops'] ?? [], 'insert'));
            if (trim($previous) !== $procedure) {
                unset($content['ops']);
                $content['procedure'] = ['ops' => [['insert' => $procedure."\n"]]];
            }
        }
        $content = SopProcedure::trimDocument($content);
        $title = Str::trim($input['title'] ?? $input['document']['title'] ?? $document->title);
        $content['title'] = $title;
        $encoded = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($encoded) > 2000000) {
            throw ValidationException::withMessages(['document' => 'Ukuran dokumen maksimal 2 MB.']);
        }

        $previousVisibility = strtolower($document->visibility);
        $visibility = $input['visibility'] ?? $previousVisibility;
        $oldUnits = $this->sharedUnits($version);
        $units = $this->validateSharedUnits($visibility, $input['shared_unit_ids'] ?? ($visibility === 'shared' ? $oldUnits : []), $document->organization_id);
        $sharedApprovedAt = $visibility === 'shared' ? $document->shared_access_approved_at : null;
        $addedUnits = array_values(array_diff($units, $oldUnits));
        $approvedByReturn = $visibility === 'shared' && $this->reviewerReturnedPredecessor($document);
        if ($addedUnits !== [] && ! $approvedByReturn) {
            $sharedApprovedAt = null;
        }
        if ($oldUnits !== $units) {
            $this->syncSharedUnits($version, $units);
            $this->activity->record($version, $actor, 'shared_units_changed', changes: ['before' => $oldUnits, 'after' => $units]);
        }
        if ($sharedApprovedAt === null && $approvedByReturn) {
            $sharedApprovedAt = now();
            $this->activity->record($version, $actor, 'shared_access_approved', changes: ['return_version_id' => $document->previous_version_id],
                recipients: $this->drafters($units));
        } elseif ($sharedApprovedAt !== null && $addedUnits !== []) {
            $this->activity->record($version, $actor, 'shared_access_approved', changes: ['return_version_id' => $document->previous_version_id],
                recipients: $this->drafters($addedUnits));
        }
        if ($previousVisibility !== $visibility) {
            $this->activity->record($version, $actor, 'visibility_changed', changes: ['before' => $previousVisibility, 'after' => $visibility]);
        }

        $this->saveUnitAccess($actor, $document, $input);
        $eligible = null;
        foreach ($this->approverStages() as $stage => [$table, $column]) {
            $field = $stage.'_ids';
            if (! array_key_exists($field, $input)) {
                continue;
            }
            $old = DB::table($table)->where('version_id', $version)->orderBy('position')->pluck($column)->all();
            $ids = array_map(strtolower(...), $input[$field]);
            $eligible ??= $this->candidates($actor, $document, $units);
            $this->validateApprovers($ids, $eligible[$stage], $field);
            if ($ids !== $old) {
                $this->syncSteps($version, $table, $column, $ids);
                $this->activity->record($version, $actor, 'approvers_changed', changes: ['stage' => $stage, 'before' => $old, 'after' => $ids]);
            }
        }

        $updates = ['title' => $title, 'content' => $encoded, 'visibility' => ucfirst($visibility), 'shared_access_approved_at' => $sharedApprovedAt, 'lock_version' => $document->lock_version + 1, 'updated_at' => now()];
        DB::table('sop_versions')->where('id', $version)->update($updates);
        $this->recordEdit($document, $actor, $updates, logVisibility: false, action: 'draft_saved');

        return (object) [...(array) $document, ...$updates];
    }

    public function submit(User $actor, string $version, int $lockVersion): stdClass
    {
        return DB::transaction(function () use ($actor, $version, $lockVersion): stdClass {
            $document = $this->lockVersion($version);
            abort_unless($this->owns($actor, $document), 403);
            if ($document->workflow_status === 'IN_REVIEW' && $document->lock_version === $lockVersion + 1) {
                return $document;
            }
            abort_unless($document->workflow_status === 'DRAFT' && $document->document_status === null && $document->lock_version === $lockVersion, 409);

            $content = json_decode($document->content, true, flags: JSON_THROW_ON_ERROR);
            $ops = $content['procedure']['ops'] ?? $content['ops'] ?? [];
            if (! is_array($ops) || trim(implode('', array_column($ops, 'insert'))) === '') {
                throw ValidationException::withMessages(['document.procedure' => 'Isi prosedur wajib diisi.']);
            }
            $candidates = $this->candidates($actor, $document, $this->sharedUnits($version));
            $assigned = [];
            foreach ($this->approverStages() as $stage => [$table, $column]) {
                $ids = DB::table($table)->where('version_id', $version)->orderBy('position')->pluck($column)->all();
                if ($ids === []) {
                    throw ValidationException::withMessages([$stage.'_ids' => 'Pilih minimal satu approver.']);
                }
                $this->validateApprovers($ids, $candidates[$stage], $stage.'_ids');
                $assigned[$stage] = $ids;
            }

            $number = $document->number ?? $this->nextNumber($document->organization_id);
            $content = SopProcedure::trimDocument($content);
            $content['number'] = $number;
            $updates = [
                'content' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'title' => Str::trim($document->title),
                'workflow_status' => 'IN_REVIEW', 'lock_version' => $document->lock_version + 1, 'updated_at' => now(),
            ];
            DB::table('sops')->where('id', $document->sop_id)->update(['number' => $number, 'updated_at' => now()]);
            DB::table('sop_versions')->where('id', $version)->update($updates);
            $this->activity->record($version, $actor, $document->previous_version_id ? 'resubmitted' : 'submitted',
                recipients: $document->previous_version_id ? [...$assigned['reviewer'], ...$assigned['establisher']] : [$assigned['reviewer'][0]]);

            return (object) [...(array) $document, ...$updates, 'number' => $number];
        }, 3);
    }

    public function archive(stdClass $document, User $actor): void
    {
        DB::table('sop_versions')->where('id', $document->id)->update(['document_status' => 'ARCHIVED', 'updated_at' => now()]);
        $this->activity->record($document->id, $actor, 'archived', changes: ['before' => $document->document_status, 'after' => 'ARCHIVED']);
    }

    public function saveUnitAccess(User $actor, stdClass $document, array $input): void
    {
        if (! isset($input['private_unit_ids']) && ! isset($input['invited_unit_ids'])
            && strcasecmp($input['visibility'] ?? $document->visibility, $document->visibility) === 0) {
            return;
        }
        $changes = $this->unitAccess->sync($document, $input, $this->organizations());
        if ($changes !== []) {
            $this->activity->record($document->id, $actor, 'unit_access_changed', changes: $changes);
        }
    }

    public function canApproveInvitation(User $actor, stdClass $document): bool
    {
        return $document->document_status === null
            && in_array($document->workflow_status, ['DRAFT', 'IN_REVIEW'], true)
            && self::hasPage($actor, EnsurePageAccess::SOP_REVIEW)
            && DB::table('sop_review_steps')->where('version_id', $document->id)
                ->whereNull('initialed_at')->orderBy('position')->value('reviewer_id') === $actor->id;
    }

    public function approveInvitation(User $actor, string $version, string $organization): stdClass
    {
        return DB::transaction(function () use ($actor, $version, $organization): stdClass {
            $this->allowedVersion($actor, $version);
            $document = $this->lockVersion($version);
            abort_unless($this->canApproveInvitation($actor, $document), 403);
            if ($this->unitAccess->approve($version, $organization)) {
                $this->activity->record($version, $actor, 'unit_invitation_approved', changes: ['organization_id' => $organization]);
            }

            return $document;
        }, 3);
    }

    public function returnForRevision(stdClass $document, User $actor, string $action, string $note): void
    {
        DB::table('sop_versions')->where('id', $document->id)->update(['workflow_status' => 'NEEDS_REVISION']);
        $recipients = $this->draftersForVersion($document);
        foreach ($this->approverStages() as [$table, $column]) {
            $assigned = DB::table($table.' as assignment')->join('users as person', 'person.id', '=', 'assignment.'.$column)
                ->where('assignment.version_id', $document->id)->where('person.is_active', true)
                ->orderBy('assignment.position')->pluck('person.id')->all();
            $recipients = [...$recipients, ...$assigned];
        }
        $this->activity->record($document->id, $actor, $action === 'reject' ? 'rejected' : 'returned', $note, [
            'stage' => $document->workflow_status === 'IN_REVIEW' ? 'reviewer' : 'establisher',
        ], $recipients);
        $this->archive($document, $actor);
    }

    public function recordEdit(stdClass $document, User $actor, array $updates, bool $logVisibility = true, string $action = 'draft_edited'): void
    {
        $changes = [];
        $previous = json_decode($document->content, true);
        $content = json_decode($updates['content'] ?? $document->content, true);
        if ($previous !== $content) {
            $keys = collect(array_unique([...array_keys($previous ?? []), ...array_keys($content ?? [])]));
            $changes['document_fields'] = $keys->filter(fn ($field) => ($previous[$field] ?? null) !== ($content[$field] ?? null))->values()->all();
        }
        if (isset($updates['title']) && $updates['title'] !== $document->title) {
            $changes['title'] = ['before' => $document->title, 'after' => $updates['title']];
        }
        $this->activity->record($document->id, $actor, $action, changes: $changes);
        if ($logVisibility && isset($updates['visibility']) && strcasecmp($document->visibility, $updates['visibility']) !== 0) {
            $this->activity->record($document->id, $actor, 'visibility_changed', changes: [
                'before' => strtolower($document->visibility), 'after' => strtolower($updates['visibility']),
            ]);
        }
    }

    public function approvalSnapshot(User $user, string $stage, string $method, bool $issueLocalVerificationToken = true): array
    {
        return [
            'approval_method' => $method,
            'signed_name' => $user->name,
            'signed_job_title' => filled($user->job_title) ? $user->job_title : ucfirst($stage),
            'verification_token' => $method === 'qr' && $issueLocalVerificationToken ? (string) Str::uuid() : null,
        ];
    }

    public function invalidateReviews(string $version, User $actor): void
    {
        $approved = DB::table('sop_review_steps')->where('version_id', $version)->whereNotNull('initialed_at');
        $ids = (clone $approved)->pluck('reviewer_id')->all();
        if ($ids !== []) {
            $approved->update(['initialed_at' => null, 'approval_method' => null, 'signed_name' => null, 'signed_job_title' => null, 'verification_token' => null]);
            $this->activity->record($version, $actor, 'approvals_invalidated', changes: ['reviewer_ids' => $ids], recipients: [$ids[0]]);
        }
    }

    public function detail(User $actor, stdClass $document): array
    {
        $version = $document->id;
        $units = $this->sharedUnits($version);
        $approval = [];
        foreach ($this->approverStages() as $stage => [$table, $column, $time]) {
            $approval[$stage] = DB::table($table.' as step')->join('users as person', 'person.id', '=', 'step.'.$column)
                ->where('step.version_id', $version)->orderBy('step.position')->get(['step.*', 'person.name', 'person.organization_id'])
                ->map(fn (object $step) => [
                    'user_id' => $step->{$column}, 'name' => $step->name, 'organization_id' => $step->organization_id,
                    'position' => $step->position, 'status' => $step->{$time} === null ? 'pending' : 'approved',
                    'approval' => $step->{$time} === null ? null : [
                        'version_id' => $version, 'method' => $step->approval_method, 'name' => $step->signed_name,
                        'job_title' => $step->signed_job_title, 'approved_at' => $step->{$time},
                        'verification_url' => $step->verification_token ? route('sop.versions.verify-approval', $step->verification_token) : null,
                    ],
                ])->all();
        }
        $stage = match ($document->workflow_status) {
            'IN_REVIEW' => 'reviewer',
            'WAITING_ESTABLISHMENT' => 'establisher',
            default => null,
        };
        $turn = $stage === null || $document->document_status !== null ? null : collect($approval[$stage])->firstWhere('status', 'pending');
        $assigned = $turn !== null && $turn['user_id'] === $actor->id && self::hasPage($actor, $this->approverStages()[$stage][3]);
        $owner = $this->owns($actor, $document);
        $draft = $owner && $document->workflow_status === 'DRAFT' && $document->document_status === null;
        $previous = $document->previous_version_id ?? ($document->workflow_status === 'NEEDS_REVISION' ? $version : null);
        $currentNote = $this->revisionNote($version);
        $note = $currentNote ?? ($previous === null ? null : $this->revisionNote($previous));
        $canRevise = $owner && ($document->workflow_status === 'NEEDS_REVISION'
            || ($document->document_status === 'ACTIVE' && $document->workflow_status === 'ESTABLISHED' && $currentNote !== null));
        $organizations = $this->organizations();

        return [
            'sop_id' => $document->sop_id, 'version_id' => $version, 'revision' => $document->revision,
            'previous_version_id' => $document->previous_version_id, 'organization_id' => $document->organization_id,
            'number' => $document->number, 'title' => $document->title,
            'workflow_status' => $document->workflow_status, 'document_status' => $document->document_status,
            'visibility' => strtolower($document->visibility), 'shared_unit_ids' => $units, 'lock_version' => $document->lock_version,
            'shared_access_approved_at' => $document->shared_access_approved_at,
            'document' => json_decode($document->content, true), 'return_note' => $note,
            'event_id' => (int) DB::table('sop_review_events')->where('version_id', $version)->max('id'),
            'reviewers' => $approval['reviewer'], 'establishers' => $approval['establisher'],
            'current_approver' => $turn === null ? null : ['stage' => $stage, 'position' => $turn['position'], 'user_id' => $turn['user_id']],
            'candidates' => $draft ? $this->candidates($actor, $document, $units) : null,
            'organizations' => $draft ? $organizations : null,
            'unit_access' => $this->unitAccess->selections($document, $document->organization_id, $organizations, $draft,
                $this->canApproveInvitation($actor, $document)),
            'can_edit' => $draft || ($assigned && $stage === 'reviewer'), 'can_manage_approvers' => $draft,
            'can_approve' => $assigned, 'can_return' => $assigned, 'can_submit' => $draft, 'can_revise' => $canRevise,
            'actions' => [
                'edit_url' => $draft ? route('sop.versions.update', $version)
                    : ($assigned && $stage === 'reviewer' ? route('sop.review.update', $version) : null),
                'preview_url' => $assigned ? route('sop.submissions.preview', $version) : null,
                'approve_url' => $assigned ? route($stage === 'reviewer' ? 'sop.review.update' : 'sop.submissions.establish', $version) : null,
                'return_url' => $assigned ? route('sop.review.update', $version) : null,
                'submit_url' => $draft ? route('sop.versions.submit', $version) : null,
                'revise_url' => $canRevise ? route('sop.versions.revise', $version) : null,
                'tracking_url' => route('sop.versions.tracking', $version),
            ],
        ];
    }

    private function revisionNote(string $version): ?string
    {
        return DB::table('sop_review_events')->where('version_id', $version)
            ->whereIn('action', ['return', 'return_establishment'])->latest('id')->value('note')
            ?? DB::table('sop_lifecycle_actions')->where('version_id', $version)->where('action', 'request_revision')->value('note');
    }

    public function candidates(User $actor, stdClass $document, array $units): array
    {
        $activeUnits = isset($document->id) ? $this->unitAccess->activeUnits($document->id) : [];
        $permitted = array_values(array_unique([$document->organization_id, ...$units, ...$activeUnits]));
        $previousAssignments = [];
        foreach ($this->approverStages() as $stage => [$table, $column]) {
            $previousAssignments[$stage] = isset($document->previous_version_id)
                ? DB::table($table)->where('version_id', $document->previous_version_id)->pluck($column)->all()
                : [];
        }
        $retained = array_unique(array_merge(...array_values($previousAssignments)));
        $users = User::query()->where('is_active', true)->where('id', '!=', $document->created_by)
            ->where(fn ($query) => $query->whereIn('organization_id', $permitted)
                ->orWhere(fn ($fallback) => $fallback->whereNull('organization_id')->whereIn('organization_code', $permitted))
                ->when(in_array('', $permitted, true), fn ($fallback) => $fallback->orWhere(fn ($unassigned) => $unassigned->whereNull('organization_id')->whereNull('organization_code')))
                ->orWhereIn('id', $retained))
            ->with('roles.permissions')->orderBy('name')->orderBy('id')->get();

        return collect($this->approverStages())->map(fn (array $definition, string $stage) => $users
            ->filter(fn (User $user) => self::hasPage($user, $definition[3])
                && (in_array($user->id, $previousAssignments[$stage], true)
                    || ($user->id !== $actor->id && in_array(self::organization($user), $permitted, true))))
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'organization_id' => self::organization($user)])
            ->values()->all())->all();
    }

    private function validateApprovers(array $ids, array $candidates, string $field): void
    {
        if (array_diff($ids, array_column($candidates, 'id')) !== []) {
            throw ValidationException::withMessages([$field => 'Pilih akun aktif dari unit pemilik atau unit yang dibagikan, dengan izin yang sesuai.']);
        }
    }

    public function organizations(): array
    {
        $known = collect(SopQueries::organizationNames());
        foreach (['organization_id', 'organization_code'] as $column) {
            $codes = DB::table('users')->where('is_active', true)->whereNotNull($column)->where($column, '!=', '')
                ->distinct()->pluck($column);
            $known = $known->union($codes->mapWithKeys(fn (string $id) => [$id => $id]));
        }

        return $known->sortKeys()->all();
    }

    private function reviewerReturnedPredecessor(stdClass $document): bool
    {
        return $document->previous_version_id !== null && DB::table('sop_review_events')
            ->where('version_id', $document->previous_version_id)->where('action', 'return')->exists();
    }

    public function approveSharedAccess(stdClass $document, User $actor): void
    {
        if (strtolower($document->visibility) !== 'shared' || $document->shared_access_approved_at !== null) {
            return;
        }

        $units = $this->sharedUnits($document->id);
        if ($units !== []) {
            DB::table('sop_versions')->where('id', $document->id)->update(['shared_access_approved_at' => now()]);
            $this->activity->record($document->id, $actor, 'shared_access_approved', changes: ['unit_ids' => $units],
                recipients: $this->drafters($units));
        }
    }

    public function validateSharedUnits(string $visibility, array $units, string $owner): array
    {
        if (($visibility === 'shared' && ($units === [] || in_array($owner, $units, true) || array_diff($units, array_keys($this->organizations())) !== []))
            || ($visibility !== 'shared' && $units !== [])) {
            throw ValidationException::withMessages(['shared_unit_ids' => 'Pilih unit tambahan yang valid untuk visibilitas Shared.']);
        }
        sort($units, SORT_STRING);

        return $units;
    }

    public function sharedUnits(string $version): array
    {
        return DB::table('sop_version_shared_units')->where('version_id', $version)->orderBy('organization_id')->pluck('organization_id')->all();
    }

    public function syncSharedUnits(string $version, array $units): void
    {
        $query = DB::table('sop_version_shared_units')->where('version_id', $version);
        $query->delete();
        DB::table('sop_version_shared_units')->insert(array_map(fn (string $unit) => ['version_id' => $version, 'organization_id' => $unit], $units));
    }

    private function syncSteps(string $version, string $table, string $column, array $users): void
    {
        DB::table($table)->where('version_id', $version)->delete();
        DB::table($table)->insert(array_map(fn (string $user, int $index) => [
            'version_id' => $version, 'position' => $index + 1, $column => $user,
        ], $users, array_keys($users)));
    }

    public function approverStages(): array
    {
        return [
            'reviewer' => ['sop_review_steps', 'reviewer_id', 'initialed_at', EnsurePageAccess::SOP_REVIEW],
            'establisher' => ['sop_establishment_steps', 'establisher_id', 'approved_at', EnsurePageAccess::SOP_ESTABLISH],
        ];
    }

    public function draftersForVersion(stdClass $document): array
    {
        $ids = $this->drafters([$document->organization_id]);
        if (! in_array($document->created_by, $ids, true)) {
            $creator = User::query()->with('roles.permissions')->find($document->created_by);
            if ($creator !== null && $this->owns($creator, $document)) {
                $ids[] = $creator->id;
            }
        }

        return $ids;
    }

    public function drafters(array $units): array
    {
        if ($units === [] || $units === ['']) {
            return [];
        }

        return User::query()->where('is_active', true)->where(fn ($query) => $query->whereIn('organization_id', $units)
            ->orWhere(fn ($fallback) => $fallback->whereNull('organization_id')->whereIn('organization_code', $units)))
            ->with('roles.permissions')->get()->filter(self::isDrafter(...))->pluck('id')->all();
    }

    public static function numberPrefix(string $organization): string
    {
        $code = strtoupper(Str::slug($organization));

        return 'KM_'.(substr($code, 0, 32) ?: 'UMUM').'_';
    }

    public function nextNumber(string $organization): string
    {
        $prefix = self::numberPrefix($organization);
        DB::table('sop_number_sequences')->insertOrIgnore(['prefix' => $prefix, 'last_number' => 0]);
        $sequence = DB::table('sop_number_sequences')->where('prefix', $prefix);
        $last = (int) $sequence->lockForUpdate()->value('last_number');

        if ($last === 0) {
            foreach (DB::table('sops')->whereRaw('substr(number, 1, ?) = ?', [strlen($prefix), $prefix])->select('number')->cursor() as $existing) {
                $suffix = substr($existing->number, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $last = max($last, (int) $suffix);
                }
            }
        }

        do {
            $number = $prefix.str_pad((string) ++$last, 3, '0', STR_PAD_LEFT);
        } while (DB::table('sops')->where('number', $number)->exists());

        $sequence->update(['last_number' => $last]);

        return $number;
    }
}
