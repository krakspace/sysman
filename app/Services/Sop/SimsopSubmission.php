<?php

namespace App\Services\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\User;
use App\Services\AdminActivity;
use App\Services\MasterData\MasterDataUserProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class SimsopSubmission
{
    public function __construct(
        private SopVersionWorkflow $versions,
        private SimsopDrafters $drafters,
        private MasterDataUserProvisioner $provisioner,
    ) {}

    /** @return array{number: ?string, sop_id: int, version_id: int, awaiting_reviewer: bool} */
    public function submit(User $actor, array $input): array
    {
        $externalField = MasterDataUserProvisioner::containsExternalToken($input['reviewers'])
            ? 'reviewers'
            : (MasterDataUserProvisioner::containsExternalToken($input['establishers']) ? 'establishers' : null);
        $hierarchy = $externalField !== null
            ? $this->provisioner->fetchHierarchyForIdentifiers([...$input['reviewers'], ...$input['establishers']], $externalField)
            : null;

        return DB::transaction(function () use ($actor, $input, $hierarchy): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('sop_activities as event')->join('sops as s', 's.id', '=', 'event.sop_id')
                ->where('event.actor_id', $actor->id)->where('event.action', 'submitted')
                ->where('event.changes->draft_key', $input['draft_key'])->first(['s.id', 's.code', 's.deleted_at']);
            if ($existing !== null) {
                abort_if($existing->deleted_at !== null, 409, 'SOP dari draf ini sudah dihapus.');

                return $this->receipt($existing->id, $existing->code);
            }

            $backup = AccountDrafts::query($actor)->where('draft_key', $input['draft_key']);
            $version = $backup->value('version');
            abort_if(isset($input['backup_version']) ? (int) $version !== (int) $input['backup_version'] : $version !== null, 409, __('Versi draf telah berubah.'));

            $document = $input['document'];
            if (strlen(json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 2000000
                || trim(implode('', array_column($document['procedure']['ops'], 'insert'))) === '') {
                throw ValidationException::withMessages(['document.procedure' => 'Isi prosedur wajib diisi dan ukuran dokumen maksimal 2 MB.']);
            }

            $organization = $input['organization_id'] ?? SopVersionWorkflow::organization($actor);
            $visibility = $input['visibility'];
            $units = $this->units($input, $organization);
            $reviewers = $this->provisioner->resolveIds($input['reviewers'], EnsurePageAccess::SOP_REVIEW, 'reviewers', $actor, $hierarchy);
            $establishers = $this->provisioner->resolveIds($input['establishers'], EnsurePageAccess::SOP_ESTABLISH, 'establishers', $actor, $hierarchy);
            $people = User::query()->whereIn('id', [...$reviewers, ...$establishers])->where('id', '!=', $actor->id)
                ->with('roles.permissions')->get()->keyBy('id');
            foreach (['reviewers' => [$reviewers, EnsurePageAccess::SOP_REVIEW], 'establishers' => [$establishers, EnsurePageAccess::SOP_ESTABLISH]] as $field => [$assigned, $permission]) {
                foreach ($assigned as $userId) {
                    $person = $people->get($userId);
                    if ($person === null || ! SimsopWorkflow::allowsAssignment($person, $permission)
                        || ($units['shared'] !== [] && ! in_array(SopVersionWorkflow::organization($person), [$organization, ...$units['shared']], true))) {
                        throw ValidationException::withMessages([$field => 'Pilih akun aktif dengan izin yang sesuai.']);
                    }
                }
            }

            $id = $this->allocateId();
            $now = now();
            $organizationId = self::numericOrganization($organization);
            if ($organizationId === null && $organization === $actor->organization_code) {
                $organizationId = self::numericOrganization($actor->organization_id ?? '');
            }
            $organizationCode = $organization === SopVersionWorkflow::organization($actor)
                ? ($actor->organization_code ?: $organization) : $organization;
            $drafter = $this->drafters->forSubmission($actor, [$organizationId, $organizationCode], [...$reviewers, ...$establishers]);

            DB::table('sops')->insert([
                'id' => $id, 'code' => null, 'title' => $document['title'], 'revision_number' => 1, 'revision_code' => '01',
                'organization_id' => $organizationId, 'organization_code' => mb_substr($organizationCode, 0, 50) ?: null,
                'organization_name' => SopQueries::organizationNames()[$organization] ?? $document['unit'], 'summary' => mb_substr($document['definition'], 0, 255),
                'goal' => mb_substr($document['purpose'], 0, 255), 'policy' => $document['policy'],
                'procedure' => json_encode($document['procedure'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('sop_workflow_states')->insert(['sop_id' => $id, 'workflow_status' => 'IN_REVIEW', 'visibility' => $visibility, 'review_date' => $input['review_date'] ?? null]);
            if ($drafter) {
                DB::table('sop_drafters')->insert($this->assignment($id, (int) DB::table('sop_drafters')->max('id') + 1, $drafter, 1));
            }
            self::addReviewers($id, array_map(fn (string $userId): User => $people->get($userId), $reviewers));

            foreach ($units as $kind => $organizations) {
                foreach ($organizations as $unit) {
                    $unitId = self::numericOrganization($unit);
                    if ($unitId !== null) {
                        DB::table('sop_unit_access')->insertOrIgnore([
                            'sop_id' => $id, 'organization_id' => $unitId, 'kind' => $kind,
                            'approved_at' => $kind === 'private' ? $now : null,
                        ]);
                    }
                }
            }

            $firstReviewer = $reviewers[0];
            $eventId = DB::table('sop_activities')->insertGetId([
                'sop_id' => $id, 'actor_id' => $actor->id, 'actor_name' => $actor->name, 'action' => 'submitted', 'created_at' => $now,
                'changes' => json_encode([
                    'draft_key' => $input['draft_key'], 'drafter_id' => $drafter?->id, 'reviewer_ids' => $reviewers, 'establisher_ids' => $establishers,
                    'private_unit_ids' => $units['private'], 'invited_unit_ids' => $units['invitation'], 'shared_unit_ids' => $units['shared'],
                    'definition' => $document['definition'], 'purpose' => $document['purpose'], 'related' => $document['related'],
                    'title' => $document['title'], 'unit' => $document['unit'], 'policy' => $document['policy'], 'procedure' => $document['procedure'],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'recipient_user_ids' => json_encode([$firstReviewer], JSON_THROW_ON_ERROR),
            ]);
            DB::table('sop_notifications')->insert([
                'event_id' => (string) $eventId, 'recipient_id' => $firstReviewer, 'sop_id' => $id,
                'title' => $document['title'], 'revision_number' => 1, 'action' => 'submitted', 'created_at' => $now,
            ]);

            $backup->delete();
            AdminActivity::record(
                $actor,
                'sop',
                (string) $id,
                $document['title'],
                'submitted',
                after: [
                    'visibility' => $visibility,
                    'organization' => $organizationCode ?: $organization,
                ],
            );

            return $this->receipt($id, null);
        }, 3);
    }

    public function isAssignedEstablisher(User $user, int $sopId): bool
    {
        $assignment = json_decode(DB::table('sop_activities')->where('sop_id', $sopId)
            ->whereIn('action', SimsopDocument::ASSIGNMENT_ACTIONS)->latest('id')->value('changes') ?? '', true);
        if (in_array($user->id, $assignment['establisher_ids'] ?? [], true)) {
            return true;
        }

        return DB::table('sop_activities')->where('sop_id', $sopId)
            ->where('action', 'establishment_approved')->where('actor_id', $user->id)->exists();
    }

    public function revisionDrafter(Request $request, stdClass $document): ?User
    {
        if ($document->document_status !== 'ACTIVE' || blank($document->number) || $document->id > 2147483647) {
            return null;
        }
        $actor = $request->user('web');
        $isAdmin = EnsureSuperAdmin::allows($request);
        $isEstablisher = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH)
            && $this->isAssignedEstablisher($actor, (int) $document->id);
        if (! $isAdmin && ! $isEstablisher && ! SimsopDrafters::canDraft($actor)) {
            return null;
        }

        $drafter = $this->drafters->forReturn($document);

        return ($isAdmin || $isEstablisher || $drafter?->is($actor)) ? $drafter : null;
    }

    /** @return array{id: int, number: string, created: bool} */
    public function startRevision(Request $request, SopQueries $queries, int $sourceId, ?string $note = null): array
    {
        $note = filled($note) ? trim($note) : null;

        return DB::transaction(function () use ($request, $queries, $sourceId, $note): array {
            DB::table('sop_workflow_states')->where('sop_id', $sourceId)->lockForUpdate()->first();
            $source = $queries->simsopLibrary($request, [true])->where('s.id', $sourceId)->first(SimsopDocument::DETAIL_COLUMNS);
            abort_unless($source, 404);
            $drafter = $this->revisionDrafter($request, $source);
            abort_unless($drafter, 403, 'Draf revisi hanya dapat dibuka oleh Establisher yang ditugaskan, Drafter yang ditugaskan, atau Super Admin.');

            $id = $this->allocateId();
            $versions = DB::table('sops')->where('code', $source->number);
            $existing = (clone $versions)->join('sop_workflow_states as state', 'state.sop_id', '=', 'sops.id')
                ->whereNull('sops.deleted_at')->whereNull('state.document_status')->whereIn('state.workflow_status', SopQueries::IN_PROGRESS)
                ->orderByDesc('sops.revision_number')->first(['sops.id', 'sops.reference_id']);
            if ($existing !== null) {
                abort_unless((int) $existing->reference_id === $sourceId, 409, 'Revisi SOP ini sedang diproses.');

                return ['id' => (int) $existing->id, 'number' => $source->number, 'created' => false];
            }

            $revision = max((int) $source->revision, (int) $versions->max('revision_number')) + 1;
            $now = now();
            $record = DB::table('sops')->where('id', $sourceId)->first();
            $content = SimsopDocument::preview($source);
            $assignment = json_decode(DB::table('sop_activities')->where('sop_id', $sourceId)
                ->whereIn('action', SimsopDocument::ASSIGNMENT_ACTIONS)->latest('id')->value('changes') ?? '', true);
            $reviewers = $assignment['reviewer_ids'] ?? [];
            $establishers = $assignment['establisher_ids'] ?? [];
            $people = User::query()->whereIn('id', [...$reviewers, ...$establishers])->whereKeyNot($drafter->id)->with('roles.permissions')->get()->keyBy('id');
            $reviewers = array_values(array_filter($reviewers, fn (string $userId): bool => $people->has($userId)
                && SimsopWorkflow::allowsAssignment($people[$userId], EnsurePageAccess::SOP_REVIEW)));
            $establishers = array_values(array_filter($establishers, fn (string $userId): bool => $people->has($userId)
                && SimsopWorkflow::allowsAssignment($people[$userId], EnsurePageAccess::SOP_ESTABLISH)));

            DB::table('sops')->insert(Arr::only((array) $record, ['code', 'title', 'type', 'organization_id', 'organization_code',
                'organization_name', 'summary', 'goal', 'policy', 'procedure']) + [
                    'id' => $id, 'reference_id' => $sourceId, 'revision_number' => $revision, 'revision_code' => str_pad((string) $revision, 2, '0', STR_PAD_LEFT),
                    'created_by' => $drafter->id, 'created_at' => $now, 'updated_at' => $now,
                ]);
            DB::table('sop_workflow_states')->insert(['sop_id' => $id, 'workflow_status' => 'DRAFT', 'visibility' => $source->visibility]);
            DB::table('sop_drafters')->insert(self::assignment($id, (int) DB::table('sop_drafters')->max('id') + 1, $drafter, 1));
            if ($reviewers !== []) {
                self::addReviewers($id, array_map(fn (string $userId): User => $people[$userId], $reviewers));
            }
            DB::table('sop_unit_access')->insertUsing(['sop_id', 'organization_id', 'kind', 'approved_at'],
                DB::table('sop_unit_access')->where('sop_id', $sourceId)->selectRaw('? as sop_id, organization_id, kind, approved_at', [$id]));

            $snapshot = json_decode(DB::table('sop_activities')->where('sop_id', $sourceId)->whereIn('action', SimsopDocument::CONTENT_ACTIONS)
                ->latest('id')->value('changes') ?? '', true) ?? [];
            $actor = $request->user('web');
            $recipients = $actor->is($drafter) ? [] : [$drafter->id];
            $event = DB::table('sop_activities')->insertGetId(['sop_id' => $id, 'action' => 'revision_started',
                'actor_id' => $actor->id, 'actor_name' => $actor->name, 'note' => $note, 'created_at' => $now, 'recipient_user_ids' => json_encode($recipients, JSON_THROW_ON_ERROR),
                'changes' => json_encode(Arr::only($snapshot, ['private_unit_ids', 'invited_unit_ids', 'shared_unit_ids']) + [
                    'drafter_id' => $drafter->id, 'reviewer_ids' => $reviewers, 'establisher_ids' => $establishers,
                    'source_sop_id' => $sourceId, 'source_revision' => (int) $source->revision,
                ] + Arr::only($content, ['title', 'unit', 'definition', 'purpose', 'policy', 'procedure', 'related']), JSON_THROW_ON_ERROR),
            ]);
            DB::table('sop_activities')->insert([
                'sop_id' => $sourceId,
                'action' => 'revision_requested',
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'note' => $note,
                'created_at' => $now,
                'recipient_user_ids' => json_encode($recipients, JSON_THROW_ON_ERROR),
                'changes' => json_encode(['new_sop_id' => $id, 'new_revision' => $revision], JSON_THROW_ON_ERROR),
            ]);
            if ($recipients !== []) {
                DB::table('sop_notifications')->insert(['event_id' => (string) $event, 'recipient_id' => $drafter->id, 'sop_id' => $id,
                    'title' => $content['title'], 'revision_number' => $revision, 'action' => 'revision_requested', 'created_at' => $now]);
            }
            AdminActivity::record(
                $actor,
                'sop',
                (string) $id,
                $content['title'],
                'revision_started',
                after: [
                    'number' => $source->number,
                    'revision' => $revision,
                ],
            );

            return ['id' => $id, 'number' => $source->number, 'created' => true];
        }, 3);
    }

    private function allocateId(): int
    {
        // SIMSOP uses externally assigned numeric IDs without an auto-increment default.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('lock table sops, sop_drafters in share row exclusive mode');
        }

        $id = (int) DB::table('sops')->max('id') + 1;
        abort_if($id > 2147483647, 409, 'Rentang ID SOP untuk penugasan sudah habis.');

        return $id;
    }

    /** @return array{private: list<string>, invitation: list<string>, shared: list<string>} */
    private function units(array $input, string $organization): array
    {
        $private = $input['private_unit_ids'] ?? [];
        $invited = $input['invited_unit_ids'] ?? [];
        $known = array_map('strval', array_keys($this->versions->organizations()));
        foreach (['private_unit_ids' => $private, 'invited_unit_ids' => $invited] as $field => $units) {
            if (in_array($organization, $units, true) || array_diff($units, $known) !== []) {
                throw ValidationException::withMessages([$field => 'Pilih unit tambahan yang valid dan berbeda dari unit pemilik.']);
            }
        }
        if (($private !== [] && $input['visibility'] !== 'Private') || array_intersect($private, $invited) !== []) {
            throw ValidationException::withMessages(['private_unit_ids' => 'Akses privat berlaku untuk SOP privat dan harus berbeda dari unit undangan.']);
        }

        return ['private' => $private, 'invitation' => $invited,
            'shared' => $this->versions->validateSharedUnits(strtolower($input['visibility']), $input['shared_unit_ids'] ?? [], $organization)];
    }

    /** @param list<User> $reviewers */
    public static function addReviewers(int $sop, array $reviewers): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('lock table sop_reviewers in share row exclusive mode');
        }
        $last = (int) DB::table('sop_reviewers')->max('id');
        DB::table('sop_reviewers')->insert(array_map(
            fn (User $reviewer, int $index): array => self::assignment($sop, $last + $index + 1, $reviewer, $index + 1),
            $reviewers, array_keys($reviewers),
        ));
    }

    private static function assignment(int $sop, int $id, User $person, int $position): array
    {
        return [
            'id' => $id, 'sop_id' => $sop, 'sort' => $position,
            'employee_code' => $person->employee_code === null ? null : mb_substr($person->employee_code, 0, 50),
            'employee_name' => $person->name, 'organization_id' => self::numericOrganization($person->organization_id ?? ''),
            'organization_code' => mb_substr(SopVersionWorkflow::organization($person), 0, 50) ?: null,
            'created_at' => now(), 'updated_at' => now(),
        ];
    }

    /** @return array{number: ?string, sop_id: int, version_id: int, awaiting_reviewer: bool} */
    private function receipt(int $id, ?string $number): array
    {
        return ['number' => $number, 'sop_id' => $id, 'version_id' => $id,
            'awaiting_reviewer' => ! DB::table('sop_reviewers')->where('sop_id', $id)->whereNull('deleted_at')->exists()];
    }

    private static function numericOrganization(string $value): ?int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);

        return $id === false ? null : $id;
    }
}
