<?php

namespace Tests\Feature\Sop;

use App\Events\SopActivityRecorded;
use App\Mail\SopRevisionMail;
use App\Models\User;
use App\Services\Sop\SopActivity;
use App\Services\Sop\SopNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SopNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_retry_of_the_same_event_keeps_one_notification_and_retains_read_and_toast_state(): void
    {
        $recipient = User::factory()->create(['is_active' => true]);
        $version = $this->version($recipient);
        $notifications = app(SopNotifications::class);
        $notifications->publish('review:101', 'return', $version, 'Prosedur layanan', 2, [$recipient->id]);
        $notification = $notifications->claimToasts($recipient->id)->sole();
        $notifications->markRead($recipient->id, $notification->id);
        $beforeRetry = $notifications->forRecipient($recipient->id)->sole();

        $notifications->publish('review:101', 'return', $version, 'Judul yang berubah', 2, [$recipient->id]);

        $this->assertDatabaseCount('sop_notifications', 1);
        $this->assertSame((array) $beforeRetry, (array) $notifications->forRecipient($recipient->id)->sole());
    }

    public function test_one_workflow_event_notifies_each_distinct_recipient(): void
    {
        [$drafter, $reviewer] = User::factory()->count(2)->create(['is_active' => true])->all();
        $version = $this->version($drafter);

        app(SopNotifications::class)->publish('review:102', 'return_establishment', $version, 'Prosedur layanan', 2, [$drafter->id, $reviewer->id, $reviewer->id]);

        $this->assertDatabaseCount('sop_notifications', 2);
        $this->assertDatabaseHas('sop_notifications', ['event_id' => 'review:102', 'recipient_id' => $drafter->id, 'version_id' => $version]);
        $this->assertDatabaseHas('sop_notifications', ['event_id' => 'review:102', 'recipient_id' => $reviewer->id, 'version_id' => $version]);
    }

    public function test_distinct_revision_events_for_the_same_version_and_recipient_create_new_notifications(): void
    {
        $recipient = User::factory()->create(['is_active' => true]);
        $version = $this->version($recipient);
        $notifications = app(SopNotifications::class);

        $notifications->publish('review:103', 'return', $version, 'Prosedur layanan', 2, [$recipient->id]);
        $notifications->publish('review:105', 'return', $version, 'Prosedur layanan', 2, [$recipient->id]);

        $this->assertSame(['review:103', 'review:105'], $notifications->forRecipient($recipient->id)->orderBy('id')->pluck('event_id')->all());
        $this->assertSame(2, $notifications->unreadCount($recipient->id));
    }

    public function test_a_user_only_sees_and_marks_their_own_notifications_and_read_state_survives_refresh(): void
    {
        [$drafter, $reviewer] = User::factory()->count(2)->create(['is_active' => true])->all();
        $version = $this->version($drafter);
        $notifications = app(SopNotifications::class);
        $notifications->publish('review:106', 'return', $version, 'Prosedur layanan', 2, [$drafter->id]);
        $notifications->publish('review:107', 'resubmit', $version, 'Prosedur lain', 2, [$reviewer->id]);
        $own = $notifications->forRecipient($drafter->id)->sole();
        $foreign = $notifications->forRecipient($reviewer->id)->sole();
        $index = route('sop.notifications.index');

        $this->getJson($index)->assertUnauthorized();
        $this->actingAs($drafter, 'web')->getJson($index)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'Prosedur layanan')
            ->assertJsonPath('items.0.read', false);
        $this->patchJson(route('sop.notifications.read', $foreign->id))->assertNotFound();
        $this->patchJson(route('sop.notifications.read', '999999999999999999999'))->assertNotFound();
        $this->patchJson(route('sop.notifications.read', $own->id))->assertOk()->assertJsonPath('unread_count', 0);
        $this->getJson($index)->assertOk()->assertJsonPath('items.0.read', true)->assertJsonPath('unread_count', 0);
        $this->assertDatabaseHas('sop_notifications', ['id' => $foreign->id, 'read_at' => null]);
    }

    public function test_toasts_are_claimed_once_per_recipient_without_marking_notifications_as_read(): void
    {
        [$drafter, $reviewer] = User::factory()->count(2)->create(['is_active' => true])->all();
        $version = $this->version($drafter);
        $notifications = app(SopNotifications::class);
        $notifications->publish('review:108', 'resubmit', $version, 'Prosedur layanan', 2, [$drafter->id, $reviewer->id]);
        $notifications->publish('review:109', 'initial', $version, 'Prosedur layanan', 2, [$drafter->id]);
        $alreadyRead = $notifications->forRecipient($drafter->id)->where('event_id', 'review:109')->sole();
        $notifications->markRead($drafter->id, $alreadyRead->id);
        $toasts = route('sop.notifications.toasts');

        $this->actingAs($drafter, 'web')->postJson($toasts)->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'Prosedur layanan')
            ->assertJsonPath('items.0.revision', 2)
            ->assertJsonPath('items.0.action', 'Revisi diajukan ulang oleh Drafter')
            ->assertJsonPath('items.0.read', false);
        $this->postJson($toasts)->assertOk()->assertJsonPath('items', []);
        $this->getJson(route('sop.notifications.index'))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('has_new', false);
        $this->actingAs($reviewer, 'web')->postJson($toasts)->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_recorded_workflow_events_publish_only_to_their_recipients_after_commit(): void
    {
        [$actor, $drafter, $reviewer] = User::factory()->count(3)->create(['is_active' => true])->all();
        $version = $this->version($drafter);
        $activity = app(SopActivity::class);
        $recipients = [$actor->id, $drafter->id, $reviewer->id];

        DB::transaction(function () use ($activity, $version, $actor, $recipients): void {
            $activity->record($version, $actor, 'returned', changes: ['stage' => 'reviewer'], recipients: $recipients);
            $activity->record($version, $actor, 'rejected', changes: ['stage' => 'establisher'], recipients: $recipients);
            $activity->record($version, $actor, 'resubmitted', recipients: $recipients);
            $activity->record($version, $actor, 'review_approved', recipients: $recipients);
            $activity->record($version, $actor, 'establishment_approved', recipients: $recipients);
            $activity->record($version, $actor, 'revision_requested', recipients: $recipients);
            $this->assertDatabaseCount('sop_notifications', 0);
        });

        $returnedEvent = DB::table('sop_activities')->where('action', 'returned')->sole();
        event(new SopActivityRecorded($returnedEvent->id, $returnedEvent->action, $version, [$drafter->id, $reviewer->id]));

        $this->assertDatabaseCount('sop_notifications', 12);
        $this->assertDatabaseMissing('sop_notifications', ['recipient_id' => $actor->id]);
        $expected = ['return', 'return_establishment', 'resubmit', 'initial', 'establishment_approved', 'revision_requested'];
        foreach ([$drafter, $reviewer] as $recipient) {
            $this->assertSame($expected, DB::table('sop_notifications')->where('recipient_id', $recipient->id)->orderBy('id')->pluck('action')->all());
        }
        $this->assertDatabaseHas('sop_notifications', [
            'event_id' => 'activity:'.$returnedEvent->id,
            'version_id' => $version,
            'title' => 'Prosedur layanan',
            'revision' => 2,
        ]);
    }

    public function test_revision_email_is_queued_once_for_each_event_and_recipient(): void
    {
        config(['sop.revision_mail_enabled' => true]);
        Mail::fake();
        $recipient = User::factory()->create(['is_active' => true]);
        $version = $this->version($recipient);
        $notifications = app(SopNotifications::class);

        $notifications->publish('revision:10', 'return', $version, 'Prosedur layanan', 2, [$recipient->id]);
        $notifications->publish('revision:10', 'return', $version, 'Prosedur layanan', 2, [$recipient->id]);
        $notifications->publish('revision:11', 'resubmit', $version, 'Prosedur layanan', 2, [$recipient->id]);
        $notifications->publish('revision:12', 'initial', $version, 'Prosedur layanan', 2, [$recipient->id]);

        Mail::assertQueuedCount(2);
        Mail::assertQueued(SopRevisionMail::class, fn (SopRevisionMail $mail): bool => $mail->hasTo($recipient->email)
            && $mail->title === 'Prosedur layanan' && $mail->revision === 2
            && $mail->actionLabel === 'Dikembalikan untuk revisi oleh Reviewer');
        (new SopRevisionMail('Prosedur layanan', 2, 'Revisi diajukan ulang oleh Drafter'))
            ->assertSeeInText('Prosedur layanan')
            ->assertSeeInText('Revisi 2')
            ->assertSeeInText('Revisi diajukan ulang oleh Drafter');
        $this->assertDatabaseCount('sop_notifications', 3);
    }

    private function version(User $owner): string
    {
        $sop = (string) Str::uuid();
        $version = (string) Str::uuid();
        DB::table('sops')->insert(['id' => $sop, 'organization_id' => 'ICT', 'created_by' => $owner->id]);
        DB::table('sop_versions')->insert([
            'id' => $version, 'sop_id' => $sop, 'revision' => 2, 'title' => 'Prosedur layanan',
            'content' => '{}', 'visibility' => 'Private', 'workflow_status' => 'NEEDS_REVISION',
        ]);

        return $version;
    }
}
