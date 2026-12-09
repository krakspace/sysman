<?php

namespace App\Services\Sop;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class SimsopDrafters
{
    public static function canDraft(User $user): bool
    {
        return $user->is_active && ! $user->isAdministrator() && $user->getPermissionsViaRoles()->where('guard_name', 'web')
            ->contains('name', EnsurePageAccess::permission(SopVersionWorkflow::DRAFT_PAGE));
    }

    public static function assignedDrafter(): Builder
    {
        return self::assignments()->whereColumn('sop_id', 's.id')->select('changes->drafter_id')->limit(1);
    }

    public function isAssigned(User $user, int $sopId): bool
    {
        return self::canDraft($user) && $this->assignedId($sopId) === $user->id;
    }

    public function forSubmission(User $actor, array $organizations, array $approvers): ?User
    {
        return self::canDraft($actor) ? $actor : $this->unitDrafter($organizations, $approvers);
    }

    public function forReturn(stdClass $document): ?User
    {
        foreach ([$this->assignedId($document->id), $document->created_by] as $userId) {
            $user = Str::isUuid($userId) ? User::query()->with('roles.permissions')->find($userId) : null;
            if ($user && self::canDraft($user)) {
                return $user;
            }
        }

        $employeeCodes = DB::table('sop_drafters')->where('sop_id', $document->id)->whereNull('deleted_at')
            ->whereNotNull('employee_code')->where('employee_code', '<>', '')->pluck('employee_code');
        $drafters = User::query()->whereIn('employee_code', $employeeCodes)->with('roles.permissions')->get()->filter(self::canDraft(...));
        if ($drafters->count() === 1) {
            return $drafters->first();
        }

        $submitted = DB::table('sop_activities')->where('sop_id', $document->id)->where('action', 'submitted')->value('changes');
        $assignment = json_decode($submitted ?? '', true);

        return $this->unitDrafter([$document->organization_id, $document->organization_code],
            [...($assignment['reviewer_ids'] ?? []), ...($assignment['establisher_ids'] ?? [])]);
    }

    private static function assignments(): Builder
    {
        return DB::table('sop_activities')->whereIn('action', ['submitted', 'revision_started', 'returned', 'drafter_assigned'])
            ->whereNotNull('changes->drafter_id')->latest('id');
    }

    private function assignedId(int $sopId): ?string
    {
        return self::assignments()->where('sop_id', $sopId)->value('changes->drafter_id');
    }

    private function unitDrafter(array $organizations, array $approvers): ?User
    {
        $organizations = array_filter(array_map('strval', $organizations));
        $candidates = User::query()->where('is_active', true)->whereNotIn('id', $approvers)
            ->whereHas('roles', fn ($roles) => $roles->where('name', 'Drafter')->where('guard_name', 'web'))
            ->with('roles.permissions')->get()->filter(self::canDraft(...));
        $unit = $candidates->filter(fn (User $user): bool => array_intersect($organizations, [$user->organization_id, $user->organization_code]) !== []);
        if ($unit->isNotEmpty()) {
            return $unit->count() === 1 ? $unit->first() : null;
        }

        $unscoped = $candidates->filter(fn (User $user): bool => blank($user->organization_id) && blank($user->organization_code));

        return $unscoped->count() === 1 ? $unscoped->first() : null;
    }
}
