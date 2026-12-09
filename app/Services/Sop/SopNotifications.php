<?php

namespace App\Services\Sop;

use App\Mail\SopRevisionMail;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use stdClass;

class SopNotifications
{
    public const ACTION_LABELS = [
        'submitted' => 'SOP diajukan untuk diperiksa',
        'approvers_changed' => 'Anda ditugaskan untuk memproses SOP',
        'initial' => 'Disetujui Reviewer',
        'review_edited' => 'SOP diperbarui saat pemeriksaan',
        'return' => 'Dikembalikan untuk revisi oleh Reviewer',
        'return_establishment' => 'Dikembalikan untuk revisi oleh Establisher',
        'resubmit' => 'Revisi diajukan ulang oleh Drafter',
        'revision_requested' => 'Revisi SOP diminta',
        'establishment_approved' => 'Disetujui Establisher',
        'established' => 'SOP ditetapkan',
    ];

    /** @param list<string> $recipientIds */
    public function publish(string $eventId, string $action, string $versionId, string $title, int $revision, array $recipientIds): void
    {
        if (trim($eventId) === '' || strlen($eventId) > 160 || ! isset(self::ACTION_LABELS[$action])) {
            throw new InvalidArgumentException('ID atau aksi kejadian notifikasi SOP tidak valid.');
        }

        $recipients = array_unique(array_map(strtolower(...), $recipientIds));
        sort($recipients);
        $createdAt = now();
        $rows = array_map(fn (string $recipient): array => [
            'event_id' => $eventId,
            'recipient_id' => $recipient,
            'version_id' => $versionId,
            'title' => $title,
            'revision' => $revision,
            'action' => $action,
            'created_at' => $createdAt,
        ], $recipients);

        if (! config('sop.revision_mail_enabled') || ! in_array($action, ['return', 'return_establishment', 'resubmit', 'revision_requested'], true)) {
            DB::table('sop_notifications')->insertOrIgnore($rows);

            return;
        }

        $emails = DB::table('users')->whereIn('id', $recipients)->where('is_active', true)->pluck('email', 'id');
        DB::transaction(function () use ($rows, $emails, $title, $revision, $action): void {
            foreach ($rows as $row) {
                $inserted = DB::table('sop_notifications')->insertOrIgnore($row);
                $email = $emails->get($row['recipient_id']);
                if ($inserted === 1 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                    Mail::to($email)->queue(new SopRevisionMail($title, $revision, self::ACTION_LABELS[$action]));
                }
            }
        }, 3);
    }

    public function forRecipient(string $recipient): Builder
    {
        return DB::table('sop_notifications')->where('recipient_id', $recipient);
    }

    public function unreadCount(string $recipient): int
    {
        return $this->forRecipient($recipient)->whereNull('read_at')->count();
    }

    public function unclaimed(string $recipient): Builder
    {
        return $this->forRecipient($recipient)->whereNull('read_at')->whereNull('toast_claimed_at');
    }

    /** @return Collection<int, stdClass> */
    public function claimToasts(string $recipient): Collection
    {
        $unclaimed = $this->unclaimed($recipient);
        $candidates = (clone $unclaimed)->orderBy('id')->limit(3)->get();
        $claimedAt = now();

        return $candidates->filter(fn (stdClass $notification): bool => (clone $unclaimed)
            ->where('id', $notification->id)->update(['toast_claimed_at' => $claimedAt]) === 1)->values();
    }

    public function markRead(string $recipient, int $notification): bool
    {
        $owned = $this->forRecipient($recipient)->where('id', $notification);

        return (clone $owned)->whereNull('read_at')->update(['read_at' => now()]) === 1 || $owned->exists();
    }
}
