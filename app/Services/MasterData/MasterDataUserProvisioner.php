<?php

namespace App\Services\MasterData;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Sop\SopDefaultApprovalResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

final class MasterDataUserProvisioner
{
    public const PREFIX = 'md:';

    public const TOKEN_REGEX = '/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|md:[A-Za-z0-9._-]{1,64})$/i';

    public function __construct(private readonly MasterDataClient $client) {}

    public static function externalKey(?string $employeeCode): ?string
    {
        $code = strtoupper(trim((string) $employeeCode));
        if ($code === '' || ! preg_match('/^[A-Za-z0-9._-]{1,64}$/', $code)) {
            return null;
        }

        return self::PREFIX.$code;
    }

    public static function parseEmployeeCode(string $identifier): ?string
    {
        if (! str_starts_with(strtolower($identifier), self::PREFIX)) {
            return null;
        }

        $code = strtoupper(trim(substr($identifier, strlen(self::PREFIX))));

        return $code !== '' ? $code : null;
    }

    /**
     * @param  list<string>  $identifiers
     */
    public static function containsExternalToken(array $identifiers): bool
    {
        foreach ($identifiers as $id) {
            if (self::parseEmployeeCode($id) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fetch the Master-Data-v2 approval hierarchy once when any identifier uses `md:<employee_code>`.
     * Call this before opening a DB transaction to avoid holding locks across outbound HTTP calls.
     *
     * @param  list<string>  $identifiers
     * @return array<string, mixed>|null
     */
    public function fetchHierarchyForIdentifiers(array $identifiers, string $field = 'reviewers'): ?array
    {
        if (! self::containsExternalToken($identifiers)) {
            return null;
        }

        try {
            return $this->client->getApprovalHierarchy();
        } catch (MasterDataException) {
            throw ValidationException::withMessages([
                $field => __('Data struktur organisasi Master-Data-v2 tidak tersedia untuk memverifikasi akun.'),
            ]);
        }
    }

    /**
     * Resolve a mixed list of local User UUIDs and `md:<employee_code>` tokens
     * into local User UUIDs, auto-provisioning accounts from Master-Data-v2 when needed.
     *
     * @param  list<string>  $identifiers
     * @param  array<string, mixed>|null  $hierarchy
     * @return list<string>
     */
    public function resolveIds(
        array $identifiers,
        string $permission,
        string $field,
        User $actor,
        ?array $hierarchy = null,
    ): array {
        if (! self::containsExternalToken($identifiers)) {
            return array_values(array_map(strtolower(...), $identifiers));
        }

        $hierarchy ??= $this->fetchHierarchyForIdentifiers($identifiers, $field);

        $holdersByCode = $hierarchy['holders_by_employee_code'] ?? [];
        $orgsById = [];
        foreach ($hierarchy['organizations'] ?? [] as $org) {
            $orgsById[(int) $org['id']] = $org;
        }

        [$positionsById, $establisherPositionIds, $reviewerPositionIds] = $this->resolvePositionEligibilitySets(
            $hierarchy['positions'] ?? [],
        );

        $resolved = [];
        foreach ($identifiers as $identifier) {
            $employeeCode = self::parseEmployeeCode($identifier);
            if ($employeeCode === null) {
                $resolved[] = strtolower($identifier);

                continue;
            }

            $assignments = $holdersByCode[$employeeCode] ?? [];
            if (! is_array($assignments) || $assignments === []) {
                throw ValidationException::withMessages([
                    $field => __('Pejabat dengan kode pegawai :code tidak ditemukan di Master-Data-v2.', ['code' => $employeeCode]),
                ]);
            }

            self::sortAssignmentsByRank($assignments, $positionsById);

            [$isEstablisher, $isReviewer] = self::classifyAssignments(
                $assignments,
                $establisherPositionIds,
                $reviewerPositionIds,
            );

            $isEligible = $permission === EnsurePageAccess::SOP_ESTABLISH
                ? $isEstablisher
                : ($isReviewer && ! $isEstablisher);

            if (! $isEligible) {
                throw ValidationException::withMessages([
                    $field => __('Pilih akun aktif dengan izin yang sesuai.'),
                ]);
            }

            $user = $this->findOrProvisionUser($employeeCode, $assignments[0], $orgsById, $positionsById, $permission, $field, $actor);
            $resolved[] = strtolower($user->id);
        }

        return array_values(array_unique($resolved));
    }

    /**
     * Sync all active position holders from the Master-Data-v2 organization structure
     * into the local `users` table, assigning:
     * - `Establisher` to Direktur RS, Direktur PT, and `establisher_settings` positions
     * - `Reviewer` only to structural positions strictly above Staff & Supervisor/SPV (level_sort <= 4)
     * - Revoking stale `Reviewer` / `Establisher` roles when a holder changes level or mutates.
     *
     * @return array{total_holders: int, created: int, updated: int, reviewers: int, establishers: int, regular: int}
     */
    public function syncFromOrganizationStructure(): array
    {
        $hierarchy = $this->client->getApprovalHierarchy();
        $organizations = $hierarchy['organizations'] ?? [];
        $positions = $hierarchy['positions'] ?? [];
        $holdersByCode = $hierarchy['holders_by_employee_code'] ?? [];

        $orgsById = [];
        foreach ($organizations as $org) {
            $orgsById[(int) $org['id']] = $org;
        }

        [$positionsById, $establisherPositionIds, $reviewerPositionIds] = $this->resolvePositionEligibilitySets($positions);

        $reviewerRole = Role::findOrCreate('Reviewer', 'web');
        $reviewPerm = Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_REVIEW), 'web');
        if (! $reviewerRole->hasPermissionTo($reviewPerm)) {
            $reviewerRole->givePermissionTo($reviewPerm);
        }

        $establisherRole = Role::findOrCreate('Establisher', 'web');
        $establishPerm = Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_ESTABLISH), 'web');
        if (! $establisherRole->hasPermissionTo($establishPerm)) {
            $establisherRole->givePermissionTo($establishPerm);
        }

        $drafterRole = Role::findOrCreate('Drafter', 'web');
        foreach (['pengelolaan.draf-sop', 'pengelolaan.dalam-pengajuan', EnsurePageAccess::SOP_LIBRARY, 'pustaka.master-list'] as $drafterPage) {
            $drafterPerm = Permission::findOrCreate(EnsurePageAccess::permission($drafterPage), 'web');
            if (! $drafterRole->hasPermissionTo($drafterPerm)) {
                $drafterRole->givePermissionTo($drafterPerm);
            }
        }

        $existingByCode = User::query()
            ->whereNotNull('employee_code')
            ->where('employee_code', '!=', '')
            ->with('roles')
            ->get()
            ->keyBy(static fn (User $u): string => strtoupper(trim((string) $u->employee_code)));

        $usedUsernames = array_flip(User::query()->pluck('username')->map(static fn ($u): string => strtolower((string) $u))->all());
        $usedEmails = array_flip(User::query()->pluck('email')->map(static fn ($e): string => strtolower((string) $e))->all());
        $defaultPasswordHash = Hash::make(Str::random(40));

        $stats = [
            'total_holders' => 0,
            'created' => 0,
            'updated' => 0,
            'reviewers' => 0,
            'establishers' => 0,
            'regular' => 0,
        ];

        $roleInserts = [];
        $revokeReviewerUserIds = [];
        $revokeEstablisherUserIds = [];
        $modelType = (new User)->getMorphClass();
        $rolePivotTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $roleKey = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $modelMorphKey = config('permission.column_names.model_morph_key', 'model_id');
        $roleKeyName = $reviewerRole->getKeyName();

        DB::transaction(function () use (
            $holdersByCode,
            $orgsById,
            $positionsById,
            $establisherPositionIds,
            $reviewerPositionIds,
            $reviewerRole,
            $establisherRole,
            $drafterRole,
            $existingByCode,
            &$usedUsernames,
            &$usedEmails,
            $defaultPasswordHash,
            &$roleInserts,
            &$revokeReviewerUserIds,
            &$revokeEstablisherUserIds,
            $modelType,
            $rolePivotTable,
            $roleKey,
            $modelMorphKey,
            $roleKeyName,
            &$stats,
        ): void {
            foreach ($holdersByCode as $rawCode => $assignments) {
                $employeeCode = strtoupper(trim((string) $rawCode));
                if ($employeeCode === '' || ! is_array($assignments) || $assignments === []) {
                    continue;
                }

                $stats['total_holders']++;

                self::sortAssignmentsByRank($assignments, $positionsById);

                [$isEstablisher, $isReviewer] = self::classifyAssignments(
                    $assignments,
                    $establisherPositionIds,
                    $reviewerPositionIds,
                );

                $primary = $assignments[0];
                $orgId = (int) ($primary['organization_id'] ?? 0);
                $org = $orgsById[$orgId] ?? null;
                $pos = $positionsById[(int) ($primary['position_id'] ?? 0)] ?? null;
                $orgCode = trim((string) ($org['code'] ?? $pos['organization_code'] ?? ($orgId > 0 ? (string) $orgId : '')));
                $name = trim((string) ($primary['employee_name'] ?? '')) ?: $employeeCode;

                /** @var User|null $user */
                $user = $existingByCode->get($employeeCode);
                if ($user === null) {
                    $username = $this->nextUniqueUsername($employeeCode, $usedUsernames);
                    $email = $this->nextUniqueEmail($employeeCode, $primary['email'] ?? null, $usedEmails);
                    $user = User::query()->create([
                        'username' => $username,
                        'name' => mb_substr($name, 0, 255),
                        'email' => $email,
                        'employee_code' => mb_substr($employeeCode, 0, 64),
                        'organization_id' => $orgCode !== '' ? mb_substr($orgCode, 0, 100) : null,
                        'organization_code' => $orgCode !== '' ? mb_substr($orgCode, 0, 50) : null,
                        'password' => $defaultPasswordHash,
                        'is_active' => true,
                    ]);
                    $existingByCode->put($employeeCode, $user);
                    $stats['created']++;
                } else {
                    $updates = [];
                    if ($user->name !== mb_substr($name, 0, 255)) {
                        $updates['name'] = mb_substr($name, 0, 255);
                    }
                    if ($orgCode !== '' && $user->organization_id !== mb_substr($orgCode, 0, 100)) {
                        $updates['organization_id'] = mb_substr($orgCode, 0, 100);
                    }
                    if ($orgCode !== '' && $user->organization_code !== mb_substr($orgCode, 0, 50)) {
                        $updates['organization_code'] = mb_substr($orgCode, 0, 50);
                    }
                    if ($updates !== []) {
                        $user->forceFill($updates)->save();
                    }
                    $stats['updated']++;
                }

                $hasReviewerRole = $user->relationLoaded('roles') && $user->roles->contains($roleKeyName, $reviewerRole->getKey());
                $hasEstablisherRole = $user->relationLoaded('roles') && $user->roles->contains($roleKeyName, $establisherRole->getKey());
                $hasDrafterRole = $user->relationLoaded('roles') && $user->roles->contains($roleKeyName, $drafterRole->getKey());

                if ($isEstablisher) {
                    if (! $hasEstablisherRole) {
                        $roleInserts[] = [
                            $roleKey => $establisherRole->getKey(),
                            'model_type' => $modelType,
                            $modelMorphKey => $user->getKey(),
                        ];
                    }
                    if ($hasReviewerRole) {
                        $revokeReviewerUserIds[] = $user->getKey();
                    }
                    $stats['establishers']++;
                } elseif ($isReviewer) {
                    if (! $hasReviewerRole) {
                        $roleInserts[] = [
                            $roleKey => $reviewerRole->getKey(),
                            'model_type' => $modelType,
                            $modelMorphKey => $user->getKey(),
                        ];
                    }
                    if ($hasEstablisherRole) {
                        $revokeEstablisherUserIds[] = $user->getKey();
                    }
                    $stats['reviewers']++;
                } else {
                    if (! $hasDrafterRole) {
                        $roleInserts[] = [
                            $roleKey => $drafterRole->getKey(),
                            'model_type' => $modelType,
                            $modelMorphKey => $user->getKey(),
                        ];
                    }
                    if ($hasReviewerRole) {
                        $revokeReviewerUserIds[] = $user->getKey();
                    }
                    if ($hasEstablisherRole) {
                        $revokeEstablisherUserIds[] = $user->getKey();
                    }
                    $stats['regular']++;
                }
            }

            foreach (array_chunk($revokeReviewerUserIds, 200) as $chunk) {
                DB::table($rolePivotTable)
                    ->where($roleKey, $reviewerRole->getKey())
                    ->where('model_type', $modelType)
                    ->whereIn($modelMorphKey, $chunk)
                    ->delete();
            }

            foreach (array_chunk($revokeEstablisherUserIds, 200) as $chunk) {
                DB::table($rolePivotTable)
                    ->where($roleKey, $establisherRole->getKey())
                    ->where('model_type', $modelType)
                    ->whereIn($modelMorphKey, $chunk)
                    ->delete();
            }

            foreach (array_chunk($roleInserts, 200) as $chunk) {
                DB::table($rolePivotTable)->insertOrIgnore($chunk);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $stats;
    }

    /**
     * Determine whether a position is strictly above Staff and Supervisor/SPV
     * (e.g. Manager / Chief, VD / VP, SEVP) and therefore eligible for the Reviewer role.
     *
     * @param  array<string, mixed>  $position
     */
    public static function isReviewerEligiblePosition(array $position): bool
    {
        $levelName = trim((string) ($position['level_name'] ?? ''));
        $posName = trim((string) ($position['name'] ?? ''));

        // Exclude Staff / Pelaksana and Supervisor / SPV / Assistant Manager levels.
        $excludedPattern = '/\b(?:staff|staf|pelaksana|supervisor|spv|ast\.?\s*manager|assistant\s+manager|asisten\s+manajer)\b/i';
        if ($levelName !== '' && preg_match($excludedPattern, $levelName) === 1) {
            return false;
        }

        if (isset($position['level_sort']) && is_numeric($position['level_sort'])) {
            $sort = (int) $position['level_sort'];

            return $sort >= 1 && $sort <= 4;
        }

        if ($posName !== '' && preg_match($excludedPattern, $posName) === 1) {
            return false;
        }

        return $levelName !== ''
            && preg_match('/\b(?:manager|manajer|chief|kepala\s+instalasi|vp|vd|vice|sevp|direktur|director)\b/i', $levelName) === 1;
    }

    /** @param array<string, int> $usedUsernames */
    private function nextUniqueUsername(string $employeeCode, array &$usedUsernames): string
    {
        $base = strtolower((string) preg_replace('/[^a-z0-9._-]+/i', '', $employeeCode));
        if ($base === '') {
            $base = 'md-user';
        }

        $candidate = mb_substr($base, 0, 60);
        $suffix = 1;
        while (isset($usedUsernames[$candidate])) {
            $candidate = mb_substr($base, 0, 52).'-'.$suffix++;
        }
        $usedUsernames[$candidate] = 1;

        return $candidate;
    }

    /** @param array<string, int> $usedEmails */
    private function nextUniqueEmail(string $employeeCode, mixed $rawEmail, array &$usedEmails): string
    {
        $preferred = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';
        if ($preferred !== '' && filter_var($preferred, FILTER_VALIDATE_EMAIL) !== false && ! isset($usedEmails[$preferred])) {
            $usedEmails[$preferred] = 1;

            return $preferred;
        }

        $local = strtolower((string) preg_replace('/[^a-z0-9._-]+/i', '', $employeeCode));
        if ($local === '') {
            $local = 'user';
        }

        $candidate = $local.'@masterdata.rskm.local';
        $suffix = 1;
        while (isset($usedEmails[$candidate])) {
            $candidate = $local.'.'.$suffix++.'@masterdata.rskm.local';
        }
        $usedEmails[$candidate] = 1;

        return $candidate;
    }

    /**
     * Build lookup maps for positions and their Establisher / Reviewer eligibility sets.
     *
     * @param  list<array<string, mixed>>  $positions
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, bool>, 2: array<int, bool>}
     */
    private function resolvePositionEligibilitySets(array $positions): array
    {
        $positionsById = [];
        $establisherPositionIds = [];
        $reviewerPositionIds = [];

        foreach ($positions as $pos) {
            $posId = (int) $pos['id'];
            $positionsById[$posId] = $pos;
            if (SopDefaultApprovalResolver::isHospitalDirectorPosition($pos)
                || SopDefaultApprovalResolver::isCompanyDirectorPosition($pos)) {
                $establisherPositionIds[$posId] = true;
            } elseif (self::isReviewerEligiblePosition($pos)) {
                $reviewerPositionIds[$posId] = true;
            }
        }

        if (Schema::hasTable('establisher_settings')) {
            $configuredIds = DB::table('establisher_settings')
                ->whereNull('deleted_at')
                ->pluck('position_id');
            foreach ($configuredIds as $posId) {
                $id = (int) $posId;
                if ($id > 0) {
                    $establisherPositionIds[$id] = true;
                    unset($reviewerPositionIds[$id]);
                }
            }
        }

        return [$positionsById, $establisherPositionIds, $reviewerPositionIds];
    }

    /**
     * Sort an employee's assignments so the highest-ranked position (lowest level_sort) comes first.
     *
     * @param  list<array<string, mixed>>  $assignments
     * @param  array<int, array<string, mixed>>  $positionsById
     */
    private static function sortAssignmentsByRank(array &$assignments, array $positionsById): void
    {
        usort($assignments, static function (array $a, array $b) use ($positionsById): int {
            $posA = $positionsById[(int) ($a['position_id'] ?? 0)] ?? null;
            $posB = $positionsById[(int) ($b['position_id'] ?? 0)] ?? null;
            $sortA = isset($posA['level_sort']) && is_numeric($posA['level_sort']) ? (int) $posA['level_sort'] : PHP_INT_MAX;
            $sortB = isset($posB['level_sort']) && is_numeric($posB['level_sort']) ? (int) $posB['level_sort'] : PHP_INT_MAX;

            return $sortA <=> $sortB;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $assignments
     * @param  array<int, bool>  $establisherPositionIds
     * @param  array<int, bool>  $reviewerPositionIds
     * @return array{0: bool, 1: bool}
     */
    private static function classifyAssignments(
        array $assignments,
        array $establisherPositionIds,
        array $reviewerPositionIds,
    ): array {
        $isEstablisher = false;
        $isReviewer = false;

        foreach ($assignments as $assignment) {
            $posId = (int) ($assignment['position_id'] ?? 0);
            if (isset($establisherPositionIds[$posId])) {
                $isEstablisher = true;
                break;
            }
            if (isset($reviewerPositionIds[$posId])) {
                $isReviewer = true;
            }
        }

        return [$isEstablisher, $isReviewer];
    }

    /**
     * @param  array<string, mixed>  $holder
     * @param  array<int, array<string, mixed>>  $orgsById
     * @param  array<int, array<string, mixed>>  $positionsById
     */
    private function findOrProvisionUser(
        string $employeeCode,
        array $holder,
        array $orgsById,
        array $positionsById,
        string $permission,
        string $field,
        User $actor,
    ): User {
        $orgId = (int) ($holder['organization_id'] ?? 0);
        $org = $orgsById[$orgId] ?? null;
        $pos = $positionsById[(int) ($holder['position_id'] ?? 0)] ?? null;

        $orgCode = trim((string) ($org['code'] ?? $pos['organization_code'] ?? ($orgId > 0 ? (string) $orgId : '')));
        $name = trim((string) ($holder['employee_name'] ?? '')) ?: $employeeCode;

        $user = User::query()
            ->whereRaw('upper(employee_code) = ?', [$employeeCode])
            ->with('roles.permissions')
            ->first();

        if ($user === null) {
            $user = User::query()->create([
                'username' => $this->uniqueUsername($employeeCode),
                'name' => mb_substr($name, 0, 255),
                'email' => $this->uniqueEmail($employeeCode, $holder['email'] ?? null),
                'employee_code' => mb_substr($employeeCode, 0, 64),
                'organization_id' => $orgCode !== '' ? mb_substr($orgCode, 0, 100) : null,
                'organization_code' => $orgCode !== '' ? mb_substr($orgCode, 0, 50) : null,
                'password' => Str::random(32),
                'is_active' => true,
            ]);
        } else {
            if ($user->id === $actor->id || ! $user->is_active) {
                throw ValidationException::withMessages([
                    $field => __('Pilih akun aktif dengan izin yang sesuai.'),
                ]);
            }

            if ($permission === EnsurePageAccess::SOP_REVIEW
                && $user->getPermissionsViaRoles()->where('guard_name', 'web')->contains('name', EnsurePageAccess::permission(EnsurePageAccess::SOP_ESTABLISH))) {
                throw ValidationException::withMessages([
                    $field => __('Pilih akun aktif dengan izin yang sesuai.'),
                ]);
            }

            $updates = [];
            if (! filled($user->organization_id) && $orgCode !== '') {
                $updates['organization_id'] = mb_substr($orgCode, 0, 100);
            }
            if (! filled($user->organization_code) && $orgCode !== '') {
                $updates['organization_code'] = mb_substr($orgCode, 0, 50);
            }
            if ($updates !== []) {
                $user->forceFill($updates)->save();
            }
        }

        $this->ensureRolePermission($user, $permission);

        return $user->fresh('roles.permissions');
    }

    private function ensureRolePermission(User $user, string $permission): void
    {
        $roleName = $permission === EnsurePageAccess::SOP_ESTABLISH ? 'Establisher' : 'Reviewer';
        $role = Role::findOrCreate($roleName, 'web');
        $perm = Permission::findOrCreate(EnsurePageAccess::permission($permission), 'web');

        if (! $role->hasPermissionTo($perm)) {
            $role->givePermissionTo($perm);
        }

        if ($permission === EnsurePageAccess::SOP_ESTABLISH && $user->hasRole('Reviewer', 'web')) {
            $user->removeRole('Reviewer');
        }

        if (! $user->hasRole($role)) {
            $user->assignRole($role);
        }
    }

    private function uniqueUsername(string $employeeCode): string
    {
        $base = strtolower((string) preg_replace('/[^a-z0-9._-]+/i', '', $employeeCode));
        if ($base === '') {
            $base = 'md-user';
        }

        $candidate = mb_substr($base, 0, 60);
        $suffix = 1;
        while (User::query()->where('username', $candidate)->exists()) {
            $candidate = mb_substr($base, 0, 52).'-'.$suffix++;
        }

        return $candidate;
    }

    private function uniqueEmail(string $employeeCode, mixed $rawEmail): string
    {
        $preferred = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';
        if ($preferred !== '' && filter_var($preferred, FILTER_VALIDATE_EMAIL) !== false
            && ! User::query()->where('email', $preferred)->exists()) {
            return $preferred;
        }

        $local = strtolower((string) preg_replace('/[^a-z0-9._-]+/i', '', $employeeCode));
        if ($local === '') {
            $local = 'user';
        }

        $candidate = $local.'@masterdata.rskm.local';
        $suffix = 1;
        while (User::query()->where('email', $candidate)->exists()) {
            $candidate = $local.'.'.$suffix++.'@masterdata.rskm.local';
        }

        return $candidate;
    }
}
