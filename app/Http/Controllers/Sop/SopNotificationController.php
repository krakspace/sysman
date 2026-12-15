<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePageAccess;
use App\Services\Sop\SopNotifications;
use App\Services\Sop\SopQueries;
use App\Services\Sop\SopVersionWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use stdClass;

class SopNotificationController extends Controller
{
    public function index(Request $request, SopNotifications $notifications): JsonResponse
    {
        $recipient = $this->recipient($request);
        $items = $notifications->forRecipient($recipient)->orderByDesc('id')->simplePaginate(10);

        return $this->reply([
            'items' => $items->getCollection()->map($this->present(...)),
            'page' => $items->currentPage(),
            'has_more' => $items->hasMorePages(),
            'unread_count' => $notifications->unreadCount($recipient),
            'has_new' => $notifications->unclaimed($recipient)->exists(),
        ]);
    }

    public function claim(Request $request, SopNotifications $notifications): JsonResponse
    {
        return $this->reply([
            'items' => $notifications->claimToasts($this->recipient($request))->map($this->present(...)),
        ]);
    }

    public function markRead(Request $request, SopNotifications $notifications, string $notification): JsonResponse
    {
        $recipient = $this->recipient($request);
        $id = filter_var($notification, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false || ! $notifications->markRead($recipient, $id), 404);

        return $this->reply(['unread_count' => $notifications->unreadCount($recipient)]);
    }

    public function openDocument(Request $request, SopNotifications $notifications, SopQueries $queries, SopVersionWorkflow $versions, string $notification): RedirectResponse
    {
        $recipient = $this->recipient($request);
        $id = filter_var($notification, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $item = $notifications->forRecipient($recipient)->find($id);
        abort_unless($item, 404);

        $canOpenLibrary = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_LIBRARY);
        $canOpenSubmissions = EnsurePageAccess::allows($request, 'pengelolaan.dalam-pengajuan');

        if (SopQueries::usesSimsop()) {
            $sopId = $item->sop_id;
            if ($canOpenLibrary && $queries->simsopLibrary($request, [true, false])->where('s.id', $sopId)->exists()) {
                return to_route('pustaka.detail', $sopId);
            }

            abort_unless($canOpenSubmissions && $queries->simsopPending($request)->where('s.id', $sopId)->exists(), 404);

            return to_route('pengelolaan.dalam-pengajuan', ['workspace' => $sopId]);
        }

        $versionId = $item->version_id;
        if ($canOpenLibrary) {
            foreach ([true, false] as $active) {
                if (EnsurePageAccess::allowsLibraryFilter($request, $active)
                    && $queries->library($request, $active)->where('v.id', $versionId)->exists()) {
                    return to_route('pustaka.detail', $versionId);
                }
            }
        }

        abort_unless($canOpenSubmissions, 404);
        $version = $versions->allowedVersion($request->user('web'), $versionId);
        abort_unless(in_array($version->workflow_status, SopQueries::IN_PROGRESS, true), 404);

        return to_route('pengelolaan.dalam-pengajuan', ['q' => Str::limit($version->number ?: $version->title, 180, '')]);
    }

    private function recipient(Request $request): string
    {
        $user = $request->user('web');
        abort_unless($user?->is_active, 403);

        return $user->id;
    }

    /** @return array{id: string, title: string, revision: int, action: string, read: bool, date: string, read_url: string, document_url: string} */
    private function present(stdClass $item): array
    {
        return [
            'id' => (string) $item->id,
            'title' => $item->title,
            'revision' => (int) ($item->revision_number ?? $item->revision),
            'action' => SopNotifications::ACTION_LABELS[$item->action],
            'read' => $item->read_at !== null,
            'date' => Carbon::parse($item->created_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            'read_url' => route('sop.notifications.read', ['notification' => $item->id]),
            'document_url' => route('sop.notifications.document', ['notification' => $item->id]),
        ];
    }

    /** @param array<string, mixed> $data */
    private function reply(array $data): JsonResponse
    {
        return response()->json($data, headers: ['Cache-Control' => 'private, no-store']);
    }
}
