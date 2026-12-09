<?php

namespace App\Services\Sop;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use stdClass;

class SopApprovalPreview
{
    public function __construct(private SopVersionWorkflow $workflow) {}

    public function offer(Request $request, stdClass $document): ?array
    {
        $stage = match ($document->workflow_status) {
            'IN_REVIEW' => 'reviewer',
            'WAITING_ESTABLISHMENT' => 'establisher',
            default => null,
        };
        if ($stage === null || $document->document_status !== null) {
            return null;
        }

        [$table, $column, $timestamp, $permission] = $this->workflow->approverStages()[$stage];
        $current = DB::table($table)->where('version_id', $document->id)->whereNull($timestamp)
            ->orderBy('position')->value($column);
        if ($current !== $request->user()->id || ! SopVersionWorkflow::hasPage($request->user(), $permission)) {
            return null;
        }

        $eventId = (int) DB::table('sop_review_events')->where('version_id', $document->id)->max('id');

        return $this->payload($request, $document, $stage, $eventId,
            route($stage === 'reviewer' ? 'sop.review.update' : 'sop.submissions.establish', $document->id));
    }

    public function payload(Request $request, stdClass $document, string $stage, int $eventId, string $url): array
    {
        return [
            'stage' => $stage,
            'url' => $url,
            'event_id' => $eventId,
            'preview_token' => Crypt::encryptString($this->fingerprint($request, $document, $stage, $eventId)),
        ];
    }

    public function requireConfirmation(Request $request, stdClass $document, string $stage, int $eventId, array $input): void
    {
        abort_unless($request->boolean('confirmed') && isset($input['preview_token']), 409,
            'Buka pratinjau SOP dan konfirmasi bahwa Anda sudah membacanya.');

        try {
            $preview = Crypt::decryptString($input['preview_token']);
        } catch (DecryptException) {
            abort(409, 'Pratinjau tidak valid. Buka kembali pratinjau SOP.');
        }

        abort_unless(hash_equals($this->fingerprint($request, $document, $stage, $eventId), $preview), 409,
            'SOP atau giliran persetujuan telah berubah. Buka kembali pratinjau SOP untuk membacanya.');
    }

    private function fingerprint(Request $request, stdClass $document, string $stage, int $eventId): string
    {
        return hash('sha256', json_encode([
            $request->session()->getId(), $request->user()->id, $stage, $eventId,
            $document->id, $document->revision, $document->title, $document->number,
            $document->organization_id, $document->visibility, $document->content,
        ], JSON_THROW_ON_ERROR));
    }
}
