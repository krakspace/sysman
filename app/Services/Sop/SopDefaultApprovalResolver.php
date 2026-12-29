<?php

namespace App\Services\Sop;

use App\Models\User;
use App\Services\MasterData\MasterDataClient;
use App\Services\MasterData\MasterDataException;
use Illuminate\Support\Collection;

class SopDefaultApprovalResolver
{
    private const MAX_REVIEWERS = 10;

    private const MAX_HOPS = 12;

    public function __construct(private readonly MasterDataClient $client) {}

    /**
     * Resolve default hierarchical Reviewers (up to 10, bottom-up, skipping vacant positions)
     * and Establisher (max 1: Direktur RS for RS-branch positions, Direktur PT otherwise)
     * from Master-Data-v2.
     *
     * @param  Collection<int, array<string, mixed>>  $eligibleReviewers
     * @param  Collection<int, array<string, mixed>>  $eligibleEstablishers
     * @return array<string, mixed>
     */
    public function resolve(
        User $actor,
        ?string $requestedOrg,
        Collection $eligibleReviewers,
        Collection $eligibleEstablishers,
    ): array {
        try {
            $hierarchy = $this->client->getApprovalHierarchy();
        } catch (MasterDataException $exception) {
            return [
                'available' => false,
                'reason' => $exception->getMessage(),
                'branch' => null,
                'branch_label' => null,
                'organization' => null,
                'reviewer_ids' => [],
                'establisher_ids' => [],
                'steps' => [],
                'skipped_vacant' => [],
                'all_units' => [],
            ];
        }

        $organizations = $hierarchy['organizations'] ?? [];
        $positions = $hierarchy['positions'] ?? [];
        $holdersByPosition = $hierarchy['holders_by_position'] ?? [];
        $holdersByEmployeeCode = $hierarchy['holders_by_employee_code'] ?? [];

        $orgsById = [];
        $allUnitNames = [];
        foreach ($organizations as $org) {
            $orgsById[(int) $org['id']] = $org;
            $name = trim((string) ($org['name'] ?? ''));
            if ($name !== '' && ($org['active'] ?? true)) {
                $allUnitNames[$name] = $name;
            }
        }
        natcasesort($allUnitNames);
        $allUnits = array_values($allUnitNames);

        $positionsById = [];
        $positionsByOrg = [];
        $rsDirectorPos = null;
        $ptDirectorPos = null;

        foreach ($positions as $position) {
            $posId = (int) $position['id'];
            $positionsById[$posId] = $position;
            $orgId = (int) ($position['organization_id'] ?? 0);
            if ($orgId > 0) {
                $positionsByOrg[$orgId][] = $position;
            }

            if ($rsDirectorPos === null && $this->isHospitalDirectorPosition($position)) {
                $rsDirectorPos = $position;
            }
            if ($ptDirectorPos === null && $this->isCompanyDirectorPosition($position)) {
                $ptDirectorPos = $position;
            }
        }

        foreach ($positionsByOrg as &$orgPositions) {
            $this->sortPositionsByRank($orgPositions);
        }
        unset($orgPositions);

        $requestedKey = trim((string) $requestedOrg);
        $targetKey = $requestedKey !== ''
            ? $requestedKey
            : trim((string) ($actor->organization_id ?: $actor->organization_code));
        $matchedOrg = $this->findOrganization($organizations, $targetKey);

        $actorEmpCode = strtoupper(trim((string) ($actor->employee_code ?? '')));
        $startPosition = null;
        $startIsOrgHeadFromAncestor = false;

        if ($actorEmpCode !== '' && isset($holdersByEmployeeCode[$actorEmpCode])) {
            $actorPositions = [];
            foreach ($holdersByEmployeeCode[$actorEmpCode] as $assignment) {
                $posId = (int) ($assignment['position_id'] ?? 0);
                if (! isset($positionsById[$posId])) {
                    continue;
                }
                $pos = $positionsById[$posId];
                if ($requestedKey !== '' && $matchedOrg !== null && (int) $pos['organization_id'] !== (int) $matchedOrg['id']) {
                    continue;
                }
                $actorPositions[] = $pos;
            }

            if ($actorPositions !== []) {
                $this->sortPositionsByRank($actorPositions);
                $startPosition = $actorPositions[0];
                if ($matchedOrg === null && isset($orgsById[(int) $startPosition['organization_id']])) {
                    $matchedOrg = $orgsById[(int) $startPosition['organization_id']];
                }
            }
        }

        if ($startPosition === null && $matchedOrg !== null) {
            $orgId = (int) $matchedOrg['id'];
            if (! empty($positionsByOrg[$orgId])) {
                $startPosition = $positionsByOrg[$orgId][0];
            } else {
                // Walk up organization parents until an ancestor has an active head position.
                $visitedOrgs = [$orgId => true];
                $parentOrgId = $matchedOrg['parent_id'] ?? null;
                while ($parentOrgId !== null && isset($orgsById[(int) $parentOrgId]) && ! isset($visitedOrgs[(int) $parentOrgId])) {
                    $visitedOrgs[(int) $parentOrgId] = true;
                    if (! empty($positionsByOrg[(int) $parentOrgId])) {
                        $startPosition = $positionsByOrg[(int) $parentOrgId][0];
                        $startIsOrgHeadFromAncestor = true;
                        break;
                    }
                    $parentOrgId = $orgsById[(int) $parentOrgId]['parent_id'] ?? null;
                }
            }
        }

        $branch = 'pt';
        $establisherPos = $ptDirectorPos;
        $reviewerPositions = [];
        $skippedVacant = [];

        if ($startPosition !== null) {
            $visited = [];
            $seenPosIds = [];
            $hops = 0;

            if ($this->isHospitalDirectorPosition($startPosition)) {
                // Unit Rumah Sakit itself reports upward to SEVP Operational -> Direktur PT.
                $visited[(int) $startPosition['id']] = true;
                $currentId = $this->resolveParentPositionId($startPosition, $positionsById, $orgsById, $positionsByOrg, $visited);
            } elseif ($this->isCompanyDirectorPosition($startPosition)) {
                $currentId = null;
                $branch = 'pt';
                $establisherPos = $startPosition;
            } elseif ($startIsOrgHeadFromAncestor) {
                $currentId = (int) $startPosition['id'];
            } else {
                $visited[(int) $startPosition['id']] = true;
                $currentId = $this->resolveParentPositionId($startPosition, $positionsById, $orgsById, $positionsByOrg, $visited);
            }

            while ($currentId !== null && isset($positionsById[(int) $currentId]) && $hops < self::MAX_HOPS) {
                $curId = (int) $currentId;
                if (isset($visited[$curId])) {
                    break;
                }
                $visited[$curId] = true;
                $hops++;
                $current = $positionsById[$curId];

                if ($this->isHospitalDirectorPosition($current)) {
                    $branch = 'rs';
                    $establisherPos = $current;
                    break;
                }

                if ($this->isCompanyDirectorPosition($current)) {
                    $branch = 'pt';
                    $establisherPos = $current;
                    break;
                }

                if ($this->isPositionVacant($curId, $holdersByPosition)) {
                    $skippedVacant[] = [
                        'position_id' => $curId,
                        'position_name' => (string) ($current['name'] ?? ''),
                        'level_name' => $current['level_name'] ?? null,
                        'organization_id' => (int) ($current['organization_id'] ?? 0),
                        'organization_code' => (string) ($current['organization_code'] ?? ''),
                        'organization_name' => (string) ($current['organization_name'] ?? ''),
                        'reason' => 'vacant',
                    ];
                } elseif (! isset($seenPosIds[$curId])) {
                    $seenPosIds[$curId] = true;
                    $reviewerPositions[] = $current;
                }

                $currentId = $this->resolveParentPositionId($current, $positionsById, $orgsById, $positionsByOrg, $visited);
            }
        }

        if (count($reviewerPositions) > self::MAX_REVIEWERS) {
            $reviewerPositions = array_slice($reviewerPositions, 0, self::MAX_REVIEWERS);
        }

        $usedUserIds = [];
        $steps = [];
        $reviewerIds = [];

        foreach ($reviewerPositions as $pos) {
            $step = $this->buildStep('reviewer', $pos, $holdersByPosition, $eligibleReviewers, $usedUserIds);
            $steps[] = $step;
            if ($step['matched_user_id'] !== null && count($reviewerIds) < self::MAX_REVIEWERS) {
                $reviewerIds[] = $step['matched_user_id'];
                $usedUserIds[$step['matched_user_id']] = true;
            }
        }

        $establisherIds = [];
        if ($establisherPos !== null) {
            $step = $this->buildStep('establisher', $establisherPos, $holdersByPosition, $eligibleEstablishers, $usedUserIds);
            $steps[] = $step;
            if ($step['matched_user_id'] !== null) {
                $establisherIds[] = $step['matched_user_id'];
            }
        }

        $branchLabel = $branch === 'rs'
            ? __('Turunan Direktur RS (Establisher: Direktur Rumah Sakit)')
            : __('Non-Turunan Direktur RS (Establisher: Direktur PT)');

        return [
            'available' => true,
            'branch' => $branch,
            'branch_label' => $branchLabel,
            'organization' => $matchedOrg === null ? null : [
                'id' => (int) $matchedOrg['id'],
                'code' => (string) ($matchedOrg['code'] ?? ''),
                'name' => (string) ($matchedOrg['name'] ?? ''),
            ],
            'reviewer_ids' => $reviewerIds,
            'establisher_ids' => $establisherIds,
            'steps' => $steps,
            'skipped_vacant' => $skippedVacant,
            'all_units' => $allUnits,
        ];
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $holdersByPosition
     */
    private function isPositionVacant(int $positionId, array $holdersByPosition): bool
    {
        return empty($holdersByPosition[$positionId]);
    }

    /**
     * Resolve the next upward position ID, preferring explicit position.parent_id
     * and falling back to the highest-ranked position in ancestor organizations.
     *
     * @param  array<string, mixed>  $position
     * @param  array<int, array<string, mixed>>  $positionsById
     * @param  array<int, array<string, mixed>>  $orgsById
     * @param  array<int, list<array<string, mixed>>>  $positionsByOrg
     * @param  array<int, bool>  $visitedPosIds
     */
    private function resolveParentPositionId(
        array $position,
        array $positionsById,
        array $orgsById,
        array $positionsByOrg,
        array $visitedPosIds,
    ): ?int {
        $parentPosId = $position['parent_id'] ?? null;
        if ($parentPosId !== null && is_numeric($parentPosId)) {
            $candidateId = (int) $parentPosId;
            if (isset($positionsById[$candidateId]) && ! isset($visitedPosIds[$candidateId])) {
                return $candidateId;
            }
        }

        $orgId = (int) ($position['organization_id'] ?? 0);
        if ($orgId <= 0 || ! isset($orgsById[$orgId])) {
            return null;
        }

        $visitedOrgs = [$orgId => true];
        $parentOrgId = $orgsById[$orgId]['parent_id'] ?? null;
        while ($parentOrgId !== null && isset($orgsById[(int) $parentOrgId]) && ! isset($visitedOrgs[(int) $parentOrgId])) {
            $pOrgId = (int) $parentOrgId;
            $visitedOrgs[$pOrgId] = true;
            $head = $positionsByOrg[$pOrgId][0] ?? null;
            if ($head !== null) {
                $headId = (int) $head['id'];
                if (! isset($visitedPosIds[$headId])) {
                    return $headId;
                }
            }
            $parentOrgId = $orgsById[$pOrgId]['parent_id'] ?? null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function isHospitalDirectorPosition(array $position): bool
    {
        $name = trim((string) ($position['name'] ?? ''));
        $orgName = trim((string) ($position['organization_name'] ?? ''));

        if ($name === '' || stripos($name, 'Vice') !== false || stripos($name, 'Wakil') !== false) {
            return false;
        }

        if (strcasecmp($name, 'Direktur Rumah Sakit') === 0) {
            return true;
        }

        return stripos($name, 'Direktur') !== false
            && (stripos($name, 'Rumah Sakit') !== false || strcasecmp($orgName, 'Rumah Sakit') === 0);
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function isCompanyDirectorPosition(array $position): bool
    {
        if ($this->isHospitalDirectorPosition($position) || ($position['parent_id'] ?? null) !== null) {
            return false;
        }

        if ((int) ($position['level_sort'] ?? 0) === 1) {
            return true;
        }

        $name = trim((string) ($position['name'] ?? ''));

        return stripos($name, 'Direktur') !== false
            && stripos($name, 'Vice') === false
            && stripos($name, 'Wakil') === false;
    }

    /**
     * @param  list<array<string, mixed>>  $organizations
     * @return array<string, mixed>|null
     */
    private function findOrganization(array $organizations, string $key): ?array
    {
        $needle = trim($key);
        if ($needle === '') {
            return null;
        }

        $numeric = ctype_digit($needle) ? (int) $needle : null;
        foreach ($organizations as $org) {
            if ($numeric !== null && (int) $org['id'] === $numeric) {
                return $org;
            }
            if (strcasecmp(trim((string) ($org['code'] ?? '')), $needle) === 0) {
                return $org;
            }
        }

        foreach ($organizations as $org) {
            $prefix = trim((string) ($org['prefix_code'] ?? ''));
            if ($prefix !== '' && strcasecmp($prefix, $needle) === 0) {
                return $org;
            }
            if (strcasecmp(trim((string) ($org['name'] ?? '')), $needle) === 0) {
                return $org;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $positions
     */
    private function sortPositionsByRank(array &$positions): void
    {
        usort($positions, static function (array $a, array $b): int {
            $sortA = isset($a['level_sort']) && is_numeric($a['level_sort']) ? (int) $a['level_sort'] : PHP_INT_MAX;
            $sortB = isset($b['level_sort']) && is_numeric($b['level_sort']) ? (int) $b['level_sort'] : PHP_INT_MAX;
            if ($sortA !== $sortB) {
                return $sortA <=> $sortB;
            }

            return strnatcasecmp((string) ($a['code'] ?? ''), (string) ($b['code'] ?? ''));
        });
    }

    /**
     * @param  array<string, mixed>  $position
     * @param  array<int, list<array<string, mixed>>>  $holdersByPosition
     * @param  Collection<int, array<string, mixed>>  $eligibleUsers
     * @param  array<string, bool>  $usedUserIds
     * @return array<string, mixed>
     */
    private function buildStep(
        string $type,
        array $position,
        array $holdersByPosition,
        Collection $eligibleUsers,
        array $usedUserIds,
    ): array {
        $posId = (int) $position['id'];
        $holders = $holdersByPosition[$posId] ?? [];
        $primaryHolder = $holders[0] ?? null;
        $vacant = $holders === [];

        $matchedUser = $vacant ? null : $this->matchEligibleUser($position, $holders, $eligibleUsers, $usedUserIds);

        return [
            'type' => $type,
            'position_id' => $posId,
            'position_name' => (string) ($position['name'] ?? ''),
            'level_name' => $position['level_name'] ?? null,
            'organization_id' => (int) ($position['organization_id'] ?? 0),
            'organization_code' => (string) ($position['organization_code'] ?? ''),
            'organization_name' => (string) ($position['organization_name'] ?? ''),
            'holder_name' => $primaryHolder['employee_name'] ?? null,
            'holder_code' => $primaryHolder['employee_code'] ?? null,
            'matched_user_id' => $matchedUser['id'] ?? null,
            'matched_user_name' => $matchedUser['name'] ?? null,
            'vacant' => $vacant,
        ];
    }

    /**
     * @param  array<string, mixed>  $position
     * @param  list<array<string, mixed>>  $holders
     * @param  Collection<int, array<string, mixed>>  $eligibleUsers
     * @param  array<string, bool>  $usedUserIds
     * @return array<string, mixed>|null
     */
    private function matchEligibleUser(
        array $position,
        array $holders,
        Collection $eligibleUsers,
        array $usedUserIds,
    ): ?array {
        if ($holders === []) {
            return null;
        }

        $candidates = $eligibleUsers
            ->reject(fn (array $user): bool => isset($usedUserIds[$user['id']]))
            ->values();

        if ($candidates->isEmpty()) {
            return null;
        }

        // Priority 1: exact employee_code match against active holder(s).
        $holderCodes = array_filter(array_map(
            static fn (array $h): string => strtoupper(trim((string) ($h['employee_code'] ?? ''))),
            $holders,
        ));
        if ($holderCodes !== []) {
            $match = $candidates->first(fn (array $u): bool => in_array(
                strtoupper(trim((string) ($u['employee_code'] ?? ''))),
                $holderCodes,
                true,
            ));
            if ($match !== null) {
                return $match;
            }
        }

        // Priority 2: exact name match against active holder(s).
        $holderNames = array_filter(array_map(
            static fn (array $h): string => mb_strtolower(trim((string) ($h['employee_name'] ?? ''))),
            $holders,
        ));
        if ($holderNames !== []) {
            $match = $candidates->first(fn (array $u): bool => in_array(
                mb_strtolower(trim((string) ($u['name'] ?? ''))),
                $holderNames,
                true,
            ));
            if ($match !== null) {
                return $match;
            }
        }

        // Priority 3: unique eligible local account in the same organization id/code.
        $orgKeys = array_filter([
            (string) ($position['organization_id'] ?? ''),
            trim((string) ($position['organization_code'] ?? '')),
        ], static fn (string $v): bool => $v !== '' && $v !== '0');

        if ($orgKeys !== []) {
            $orgMatches = $candidates->filter(function (array $u) use ($orgKeys): bool {
                $uOrgId = trim((string) ($u['organization_id'] ?? ''));
                $uOrgCode = trim((string) ($u['organization_code'] ?? ''));

                return in_array($uOrgId, $orgKeys, true) || in_array($uOrgCode, $orgKeys, true);
            })->values();

            if ($orgMatches->count() === 1) {
                return $orgMatches->first();
            }
        }

        return null;
    }
}
