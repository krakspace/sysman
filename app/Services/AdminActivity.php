<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AdminActivity
{
    public static function userSnapshot(User $user): array
    {
        return $user->only(['name', 'username', 'email', 'employee_code', 'phone_number', 'organization_id', 'organization_code', 'job_title', 'is_active'])
            + ['roles' => $user->roles()->orderBy('name')->pluck('name')->all()];
    }

    public static function record(User $actor, string $type, string $id, string $name, string $action, array $before = [], array $after = []): void
    {
        $changes = [];
        foreach (array_keys($before + $after) as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changes[$field] = ['before' => $before[$field] ?? null, 'after' => $after[$field] ?? null];
            }
        }
        if ($action === 'updated' && $changes === []) {
            return;
        }

        DB::table('admin_activities')->insert([
            'actor_id' => $actor->id,
            'actor_name' => Str::limit($actor->name, 255, ''),
            'target_type' => $type,
            'target_id' => Str::limit($id, 100, ''),
            'target_name' => Str::limit($name, 255, ''),
            'action' => $action,
            'changes' => json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }
}
