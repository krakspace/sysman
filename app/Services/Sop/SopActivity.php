<?php

namespace App\Services\Sop;

use App\Events\SopActivityRecorded;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

class SopActivity
{
    /** @param list<string> $recipients */
    public function record(string $version, User $actor, string $action, ?string $note = null, array $changes = [], array $recipients = []): void
    {
        $recipients = array_values(array_diff(array_unique($recipients), [$actor->id]));
        $eventId = DB::table('sop_activities')->insertGetId([
            'version_id' => $version,
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'action' => $action,
            'note' => $note,
            'changes' => $changes === [] ? null : json_encode($changes, JSON_THROW_ON_ERROR),
            'recipient_user_ids' => json_encode($recipients, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        if ($recipients !== []) {
            event(new SopActivityRecorded($eventId, $action, $version, $recipients));
        }
    }

    public function history(string $version, int $pageSize = 25, bool $includeViews = true, string $pageName = 'page'): Paginator
    {
        return DB::table('sop_activities')->where('version_id', $version)
            ->when(! $includeViews, fn ($query) => $query->whereNotIn('action', ['version_viewed', 'version_previewed', 'tracking_viewed']))
            ->orderByDesc('created_at')->orderByDesc('id')->simplePaginate($pageSize, ['*'], $pageName)
            ->through(fn (object $event): array => [
                'event_id' => $event->id,
                'version_id' => $event->version_id,
                'actor_id' => $event->actor_id,
                'actor_name' => $event->actor_name,
                'action' => $event->action,
                'note' => $event->note,
                'changes' => json_decode($event->changes ?? 'null', true, flags: JSON_THROW_ON_ERROR),
                'created_at' => $event->created_at,
            ]);
    }
}
