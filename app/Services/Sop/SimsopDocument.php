<?php

namespace App\Services\Sop;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

final class SimsopDocument
{
    public const LIST_COLUMNS = [
        's.id', 's.title', 's.code as number', 's.revision_number as revision', 's.organization_id',
        's.organization_code', 's.organization_name', 's.created_at', 'state.workflow_status', 'state.document_status',
    ];

    public const DETAIL_COLUMNS = [
        ...self::LIST_COLUMNS, 's.id as sop_id', 's.reference_id', 's.summary', 's.goal', 's.policy', 's.procedure',
        's.establish_at', 's.establish_by', 's.created_by', 'state.effective_date', 'state.visibility', 'state.review_date',
    ];

    public const APPROVAL_ACTIONS = ['review_approved', 'establishment_approved'];

    public const APPROVAL_RESET_ACTIONS = ['review_edited', 'returned', 'resubmitted'];

    public const CONTENT_ACTIONS = ['submitted', 'revision_started'];

    public const ASSIGNMENT_ACTIONS = [...self::CONTENT_ACTIONS, 'approvers_changed'];

    /** @return array{title: string, number: string, revision: int, unit: string, definition: string, purpose: string, policy: string, related: string, procedure: array, approvalDate: string, approverName: string, approverTitle: string, approvals: list<array>} */
    public static function preview(stdClass $document): array
    {
        $snapshot = DB::table('sop_activities')->where('sop_id', $document->id)->whereIn('action', self::CONTENT_ACTIONS)
            ->latest('id')->value('changes');
        $edited = DB::table('sop_activities')->where('sop_id', $document->id)->where('action', 'review_edited')
            ->latest('id')->first(['id', 'changes']);
        $updated = json_decode($edited?->changes ?? '', true);
        $content = array_replace(json_decode($snapshot ?? '', true) ?? [], $updated['content'] ?? []);
        $procedure = json_decode($document->procedure ?? '', true);
        $approvalDate = $document->establish_at ? Carbon::parse($document->establish_at)->setTimezone('Asia/Jakarta') : null;
        $approvalReset = (int) DB::table('sop_activities')->where('sop_id', $document->id)->whereIn('action', self::APPROVAL_RESET_ACTIONS)->max('id');
        $approvals = DB::table('sop_activities')->where('sop_id', $document->id)
            ->where('id', '>', $approvalReset)
            ->whereIn('action', self::APPROVAL_ACTIONS)->orderBy('id')
            ->get(['action', 'actor_name', 'changes', 'created_at'])->map(function (stdClass $event): array {
                $record = json_decode($event->changes ?? '', true);
                $isReviewer = $event->action === 'review_approved';

                return [
                    'action' => $isReviewer ? 'Paraf' : 'Penetapan', 'role' => $isReviewer ? 'Reviewer' : 'Establisher',
                    'name' => $record['signed_name'] ?? $event->actor_name, 'job_title' => $record['signed_job_title'] ?? null,
                    'date' => Carbon::parse($event->created_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                ];
            })->all();
        if ($approvalDate && filled($document->establish_by)) {
            $establishers = array_values(array_filter($approvals, fn (array $approval): bool => $approval['role'] === 'Establisher'));
            if ($establishers === []) {
                $establishers[] = ['action' => 'Penetapan', 'role' => 'Establisher', 'name' => $document->establish_by,
                    'job_title' => null, 'date' => $approvalDate->format('d/m/Y H:i').' WIB'];
                $approvals[] = $establishers[0];
            }
        }

        return [
            'title' => $document->title ?? 'SOP tanpa judul',
            'number' => $document->number ?? '',
            'revision' => (int) ($document->revision ?? 1),
            'unit' => $document->organization_name ?: ($document->organization_code ?: (string) $document->organization_id),
            'definition' => $content['definition'] ?? $document->summary ?? '',
            'purpose' => $content['purpose'] ?? $document->goal ?? '',
            'policy' => $document->policy ?? '',
            'related' => $content['related'] ?? '',
            'procedure' => SopProcedure::clean(is_array($procedure) && isset($procedure['ops']) ? $procedure : $document->procedure),
            'approvalDate' => $approvalDate?->format('d/m/Y') ?? '',
            'approverName' => isset($establishers) ? implode("\n", array_column($establishers, 'name')) : '',
            'approverTitle' => isset($establishers) ? 'Establisher' : '',
            'approvals' => $approvals,
        ];
    }
}
