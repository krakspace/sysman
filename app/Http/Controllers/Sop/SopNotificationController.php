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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class SopNotificationController extends Controller
{
    public function index(Request $request, SopNotifications $notifications): JsonResponse
    {
        $recipient = $this->recipient($request);
        $items = $notifications->forRecipient($recipient)->orderByDesc('id')->simplePaginate(10);
        $actors = $this->actorNames($items->getCollection());

        return $this->reply([
            'items' => $items->getCollection()->map(fn (stdClass $item): array => $this->present($item, $actors)),
            'page' => $items->currentPage(),
            'has_more' => $items->hasMorePages(),
            'unread_count' => $notifications->unreadCount($recipient),
            'has_new' => $notifications->unclaimed($recipient)->exists(),
        ]);
    }

    public function claim(Request $request, SopNotifications $notifications): JsonResponse
    {
        $items = $notifications->claimToasts($this->recipient($request));
        $actors = $this->actorNames($items);

        return $this->reply([
            'items' => $items->map(fn (stdClass $item): array => $this->present($item, $actors)),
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

    /**
     * @param  Collection<int, stdClass>  $items
     * @return Collection<int, string>
     */
    private function actorNames(Collection $items): Collection
    {
        $eventIds = $items->pluck('event_id')
            ->map(fn (mixed $id): int|false => filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))
            ->filter(fn (int|false $id): bool => $id !== false)
            ->unique()
            ->values();

        if ($eventIds->isEmpty()) {
            return collect();
        }

        return DB::table('sop_activities')
            ->whereIn('id', $eventIds)
            ->pluck('actor_name', 'id');
    }

    /**
     * @param  Collection<int, string>  $actors
     * @return array{id: string, title: string, revision: int, action: string, actor_name: ?string, read: bool, date: string, read_url: string, document_url: string}
     */
    private function present(stdClass $item, Collection $actors): array
    {
        $eventId = filter_var($item->event_id ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actorName = $eventId !== false ? $actors->get($eventId) : null;

        return [
            'id' => (string) $item->id,
            'title' => $item->title,
            'revision' => (int) ($item->revision_number ?? $item->revision),
            'action' => SopNotifications::ACTION_LABELS[$item->action],
            'actor_name' => filled($actorName) ? $actorName : null,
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
