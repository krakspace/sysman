<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Sop\SimsopDrafters;
use App\Services\Sop\SopQueries;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Signature('sop:review-reminders')]
#[Description('Send in-app reminders for active SOPs due for review')]
class SendSopReviewReminders extends Command
{
    public function handle(SopQueries $queries, SimsopDrafters $drafters): int
    {
        if (! SopQueries::usesSimsop()) {
            return self::SUCCESS;
        }

        $today = today('Asia/Jakarta');
        $sent = 0;
        $documents = DB::table('sops as s')->join('sop_workflow_states as state', 'state.sop_id', '=', 's.id')
            ->whereNull('s.deleted_at')->where('state.document_status', 'ACTIVE')->whereNotNull('state.published_at')
            ->where('state.review_date', '<=', $today->addDays(30)->toDateString())
            ->select(['s.id', 's.title', 's.created_by', 's.organization_id', 's.organization_code', 's.revision_number', 'state.review_date']);

        foreach ($documents->lazyById(100, 's.id', 'id') as $document) {
            $owner = Str::isUuid($document->created_by) ? User::query()->find($document->created_by) : null;
            $drafter = $drafters->forReturn($document);
            $recipients = collect([$owner, $drafter])->filter(fn (?User $user): bool => (bool) $user?->is_active)->unique('id');
            foreach ($recipients as $recipient) {
                $request = Request::create('/');
                $request->setUserResolver(fn (): User => $recipient);
                $request->setLaravelSession(app('session')->driver());
                if (! $queries->simsopLibrary($request, [true])->where('s.id', $document->id)->exists()) {
                    continue;
                }

                $sent += DB::table('sop_notifications')->insertOrIgnore([
                    'event_id' => 'review-due:'.$document->id.':'.$document->review_date,
                    'recipient_id' => $recipient->id, 'sop_id' => $document->id,
                    'title' => $document->title ?? 'SOP tanpa judul', 'revision_number' => $document->revision_number ?? 1,
                    'action' => 'review_due', 'created_at' => now(),
                ]);
            }
        }

        $this->info("Review reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
