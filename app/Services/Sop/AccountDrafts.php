<?php

namespace App\Services\Sop;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AccountDrafts
{
    public static function scope(User $user): string
    {
        return hash('sha256', 'account:'.$user->getKey());
    }

    public static function query(User $user): Builder
    {
        return DB::table('draft_backups')->where('session_key', self::scope($user));
    }

    public static function submitted(User $user, string $key): bool
    {
        return DB::table('sop_activities')->where('actor_id', $user->id)->where('action', 'submitted')
            ->where('changes->draft_key', $key)->exists();
    }
}
