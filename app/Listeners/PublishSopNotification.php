<?php

namespace App\Listeners;

use App\Events\SopActivityRecorded;
use App\Services\Sop\SopNotifications;
use Illuminate\Support\Facades\DB;

class PublishSopNotification
{
    public function __construct(private SopNotifications $notifications) {}

    public function handle(SopActivityRecorded $event): void
    {
        if (! in_array($event->action, ['submitted', 'review_approved', 'establishment_approved', 'established',
            'returned', 'rejected', 'resubmitted', 'revision_requested'], true)) {
            return;
        }

        $activity = DB::table('sop_activities as activity')
            ->join('sop_versions as version', 'version.id', '=', 'activity.version_id')
            ->where('activity.id', $event->eventId)
            ->where('activity.version_id', $event->versionId)
            ->where('activity.action', $event->action)
            ->first(['activity.changes', 'version.title', 'version.revision']);
        if ($activity === null) {
            return;
        }

        $changes = json_decode($activity->changes ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $action = match ($event->action) {
            'review_approved' => 'initial',
            'resubmitted' => 'resubmit',
            'returned', 'rejected' => match ($changes['stage'] ?? null) {
                'reviewer' => 'return',
                'establisher' => 'return_establishment',
                default => null,
            },
            default => $event->action,
        };
        if ($action !== null) {
            $this->notifications->publish(
                'activity:'.$event->eventId,
                $action,
                $event->versionId,
                $activity->title,
                (int) $activity->revision,
                $event->recipientUserIds,
            );
        }
    }
}
