<?php

namespace App\Http\Controllers\Sop;

use App\Http\Controllers\Controller;
use App\Services\Sop\SopNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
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

    private function recipient(Request $request): string
    {
        $user = $request->user('web');
        abort_unless($user?->is_active, 403);

        return $user->id;
    }

    /** @return array{id: string, title: string, revision: int, action: string, read: bool, date: string, read_url: string, document_url: ?string} */
    private function present(stdClass $item): array
    {
        $isSimsopRevision = isset($item->sop_id) && in_array($item->action, ['return', 'return_establishment', 'revision_requested'], true);

        return [
            'id' => (string) $item->id,
            'title' => $item->title,
            'revision' => (int) ($item->revision_number ?? $item->revision),
            'action' => SopNotifications::ACTION_LABELS[$item->action],
            'read' => $item->read_at !== null,
            'date' => Carbon::parse($item->created_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            'read_url' => route('sop.notifications.read', ['notification' => $item->id]),
            'document_url' => $isSimsopRevision ? route('pengelolaan.draf-sop') : (Route::has('sop.notifications.document')
                ? route('sop.notifications.document', ['notification' => $item->id])
                : null),
        ];
    }

    /** @param array<string, mixed> $data */
    private function reply(array $data): JsonResponse
    {
        return response()->json($data, headers: ['Cache-Control' => 'private, no-store']);
    }
}
