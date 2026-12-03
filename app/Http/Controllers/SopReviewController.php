<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\User;
use App\Services\SopProcedure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

class SopReviewController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->is_active, 403);
        $actor = $request->user()->id;
        $reviewer = EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW);
        $draft = EnsurePageAccess::allows($request, 'pengelolaan.perlu-revisi');

        $versions = DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
            ->where(function ($query) use ($actor, $reviewer, $draft): void {
                $query->whereRaw('1 = 0');
                if ($reviewer) {
                    $query->orWhere(fn ($review) => $review->where('v.workflow_status', 'IN_REVIEW')
                        ->whereRaw('v.id in (select version_id from sop_review_steps step where step.reviewer_id = ? and step.initialed_at is null and step.position = (select min(position) from sop_review_steps where version_id = step.version_id and initialed_at is null))', [$actor]));
                }
                if ($draft) {
                    $query->orWhere(fn ($revision) => $revision->where('v.workflow_status', 'NEEDS_REVISION')
                        ->where('s.created_by', $actor));
                }
            })->orderBy('v.title')->orderBy('v.id')->paginate(25, ['v.id', 'v.title', 'v.workflow_status', 's.number']);

        $unassigned = EnsureSuperAdmin::allows($request)
            ? DB::table('sop_versions as v')->join('sops as s', 's.id', '=', 'v.sop_id')
                ->where('v.workflow_status', 'IN_REVIEW')->whereNull('v.document_status')
                ->whereNull('v.published_at')->whereNull('v.established_at')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('sop_review_steps')->whereColumn('version_id', 'v.id'))
                ->orderBy('v.title')->orderBy('v.id')->paginate(25, ['v.id', 'v.title', 's.number'], 'unassigned')
            : null;

        return view('pengelolaan.review-db', compact('versions', 'unassigned'));
    }

    public function assign(Request $request, string $version): RedirectResponse
    {
        $input = $request->validate(['reviewers' => 'required|string|max:1000']);
        $ids = preg_split('/[\s,]+/', trim($input['reviewers']), -1, PREG_SPLIT_NO_EMPTY);
        $validated = validator(['reviewers' => $ids], [
            'reviewers' => 'required|array|max:20',
            'reviewers.*' => 'required|uuid|distinct:ignore_case',
        ])->validate();
        $ids = array_map(strtolower(...), $validated['reviewers']);

        DB::transaction(function () use ($version, $ids): void {
            $document = $this->document($version, lock: true);
            abort_unless($document->workflow_status === 'IN_REVIEW' && $document->document_status === null
                && ! $document->published_at && ! $document->established_at
                && ! DB::table('sop_review_steps')->where('version_id', $version)->exists(), 409);

            $users = User::whereIn('id', $ids)->where('is_active', true)->with('roles.permissions')->get()->keyBy('id');
            $steps = [];
            foreach ($ids as $index => $id) {
                $user = $users->get($id);
                if (! $user || $id === $document->created_by || (! $user->isAdministrator() && ! $user->getPermissionsViaRoles()
                    ->contains('name', EnsurePageAccess::permission(EnsurePageAccess::SOP_REVIEW)))) {
                    throw ValidationException::withMessages(['reviewers' => 'Gunakan ID akun aktif yang memiliki izin memberi keputusan pemeriksaan.']);
                }
                $steps[] = ['version_id' => $version, 'position' => $index + 1, 'reviewer_id' => $id];
            }
            DB::table('sop_review_steps')->insert($steps);
        }, 3);

        return redirect()->route('sop.review.index');
    }

    public function show(Request $request, string $version): View|JsonResponse
    {
        [$document, $step] = $this->assignment($request, $version);
        $panel = $request->query('panel');
        abort_if($document->workflow_status === 'WAITING_ESTABLISHMENT' && $panel !== 'return', 409);
        abort_if($document->workflow_status === 'NEEDS_REVISION' && $panel === 'return', 409);

        $history = DB::table('sop_review_events as e')->join('users as u', 'u.id', '=', 'e.actor_id')
            ->where('e.version_id', $version)->orderByDesc('e.id')->get(['e.*', 'u.name']);

        $decoded = json_decode($document->content, true);
        $content = is_array($decoded) ? $decoded : [];
        $fields = Arr::only(array_filter($content, is_string(...)), ['unit', 'definition', 'purpose', 'policy', 'related']);
        $procedure = $this->procedureText($content);

        if (in_array($panel, ['edit', 'return'], true)) {
            if ($request->expectsJson()) {
                $form = ['event_id' => $history->first()->id ?? 0, 'csrf_token' => csrf_token()];
                if ($panel === 'edit') {
                    $form['visibility'] = $document->visibility;
                    $form['fields'] = $fields + ['title' => $document->title, 'procedure' => $procedure];
                }

                return response()->json($form)->header('Cache-Control', 'private, no-store');
            }

            return view('pengelolaan.review-'.$panel.'-form', [
                ...compact('document', 'history', 'fields', 'procedure'),
                'inModal' => true,
            ]);
        }

        return view('pengelolaan.review-db', compact('document', 'step', 'history', 'fields', 'procedure'));
    }

    public function update(Request $request, string $version): RedirectResponse|JsonResponse
    {
        $input = $request->validate([
            'action' => 'required|in:edit,initial,return,resubmit',
            'note' => 'required_if:action,return|nullable|string|max:4000',
            'visibility' => 'required_if:action,edit|in:Public,Private',
            'content' => [Rule::requiredIf($request->input('action') === 'edit' && ! $request->has('fields')), 'json', 'max:2000000'],
            'fields' => 'sometimes|required|array:title,unit,definition,purpose,policy,procedure,related',
            'fields.title' => 'required_with:fields|string|max:180',
            'fields.unit' => 'nullable|string|max:110',
            'fields.definition' => 'nullable|string|max:30000',
            'fields.purpose' => 'nullable|string|max:30000',
            'fields.policy' => 'nullable|string|max:30000',
            'fields.procedure' => 'required_with:fields|string|max:30000',
            'fields.related' => 'nullable|string|max:30000',
            'event_id' => 'required|integer|min:0',
        ]);

        DB::transaction(function () use ($request, $version, $input): void {
            [$document, $step] = $this->assignment($request, $version, lock: true);
            $latestEvent = DB::table('sop_review_events')->where('version_id', $version)->max('id');
            abort_unless((int) $input['event_id'] === (int) $latestEvent, 409);
            $action = $input['action'];
            $allowedActions = match ($document->workflow_status) {
                'NEEDS_REVISION' => ['edit', 'resubmit'],
                'WAITING_ESTABLISHMENT' => ['return'],
                'IN_REVIEW' => ['edit', 'initial', 'return'],
            };
            abort_unless(in_array($action, $allowedActions, true), 409);
            $updates = ['updated_at' => now()];
            $eventAction = $action;
            $recipient = null;
            if ($action === 'edit') {
                $updates['visibility'] = $input['visibility'];
                if (isset($input['fields'])) {
                    $fields = $input['fields'];
                    $decoded = json_decode($document->content, true);
                    $current = is_array($decoded) ? $decoded : [];
                    $text = str_replace(["\r\n", "\r"], "\n", $fields['procedure']);
                    unset($fields['procedure']);
                    $procedure = trim($this->procedureText($current)) === $text
                        ? SopProcedure::clean($current['procedure'] ?? ['ops' => $current['ops'] ?? []])
                        : ['ops' => [['insert' => $text."\n"]]];

                    if (isset($current['ops']) && ! isset($current['procedure'])) {
                        $current['ops'] = $procedure['ops'];
                    } else {
                        unset($current['ops']);
                        $current['procedure'] = $procedure;
                    }
                    $updates['title'] = $fields['title'];
                    $updates['content'] = json_encode(array_replace($current, $fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                } else {
                    $updatedContent = $this->validatedEditedContent($input['content']);
                    $updates['content'] = json_encode($updatedContent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
            }
            if ($action === 'return') {
                $recipient = $document->created_by;
                $updates['workflow_status'] = 'NEEDS_REVISION';

                if ($document->workflow_status === 'WAITING_ESTABLISHMENT') {
                    $this->resetEstablishmentApprovals($version);
                    $eventAction = 'return_establishment';
                }
            }
            if ($action === 'resubmit') {
                $updates['workflow_status'] = $step->action === 'return_establishment' ? 'WAITING_ESTABLISHMENT' : 'IN_REVIEW';
            }
            if ($action === 'initial') {
                DB::table('sop_review_steps')->where('version_id', $version)->where('position', $step->position)
                    ->update(['initialed_at' => now()]);
                if (! DB::table('sop_review_steps')->where('version_id', $version)->whereNull('initialed_at')->exists()) {
                    $updates['workflow_status'] = 'WAITING_ESTABLISHMENT';
                }
            }

            DB::table('sop_versions')->where('id', $version)->update($updates);
            DB::table('sop_review_events')->insert([
                'version_id' => $version, 'actor_id' => $request->user()->id,
                'recipient_id' => $recipient, 'action' => $eventAction, 'position' => $step->position,
                'note' => $input['note'] ?? null, 'created_at' => now(),
            ]);
        }, 3);

        $response = match ($input['action']) {
            'edit' => ($request->boolean('from_submission')
                ? redirect()->route('pengelolaan.dalam-pengajuan')
                : redirect()->route('sop.review.show', $version))->with('review_status', 'Perubahan SOP disimpan.'),
            'initial' => redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'SOP disetujui dan diteruskan ke tahap berikutnya.'),
            'return' => redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'SOP dikembalikan ke Drafter beserta catatan revisi.'),
            'resubmit' => redirect()->route('pengelolaan.dalam-pengajuan')->with('review_status', 'SOP diajukan ulang.'),
        };

        return $request->expectsJson()
            ? response()->json(['redirect' => $response->getTargetUrl()])
            : $response;
    }

    private function procedureText(array $fields): string
    {
        $procedure = SopProcedure::clean($fields['procedure'] ?? ['ops' => $fields['ops'] ?? []]);

        return implode('', array_column($procedure['ops'], 'insert'));
    }

    /** @return array<string, mixed> */
    private function validatedEditedContent(string $input): array
    {
        $content = json_decode($input, true, 64);
        $legacy = is_array($content) && array_key_exists('ops', $content);
        $fields = [
            'title' => 180,
            'number' => 55,
            'unit' => 110,
            'definition' => 30000,
            'purpose' => 30000,
            'policy' => 30000,
            'related' => 30000,
        ];
        $rules = [
            'content' => 'required|array:'.implode(',', array_keys($fields)).','.($legacy ? 'ops' : 'procedure'),
            ...SopProcedure::operationRules($legacy ? 'content.ops' : 'content.procedure.ops'),
        ];
        if (! $legacy) {
            $rules['content.procedure'] = 'required|array:ops';
        }
        foreach ($fields as $field => $length) {
            $rules["content.$field"] = 'sometimes|nullable|string|max:'.$length;
        }

        return validator(['content' => $content], $rules)->validate()['content'];
    }

    private function document(string $version, bool $lock): stdClass
    {
        $document = DB::table('sop_versions as v')->select('v.*')
            ->selectSub(DB::table('sops as s')->select('s.created_by')->whereColumn('s.id', 'v.sop_id'), 'created_by')
            ->where('v.id', $version)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($document, 404);

        return $document;
    }

    /** @return array{stdClass, stdClass} */
    private function assignment(Request $request, string $version, bool $lock = false): array
    {
        abort_unless($request->user()->is_active, 403);
        $document = $this->document($version, $lock);
        abort_unless(in_array($document->workflow_status, ['IN_REVIEW', 'NEEDS_REVISION', 'WAITING_ESTABLISHMENT'], true), 404);
        abort_if($document->published_at || $document->established_at || $document->document_status !== null, 409);

        $actor = $request->user()->id;
        if ($document->workflow_status === 'NEEDS_REVISION') {
            abort_unless($actor === $document->created_by && EnsurePageAccess::allows($request, 'pengelolaan.perlu-revisi'), 403);
            $step = DB::table('sop_review_events')->where('version_id', $version)
                ->whereIn('action', ['return', 'return_establishment'])->latest('id')->first();
            abort_unless($step, 404);
        } elseif ($document->workflow_status === 'WAITING_ESTABLISHMENT') {
            $step = DB::table('sop_establishment_steps')->where('version_id', $version)
                ->where('establisher_id', $actor)->whereNull('approved_at')->first();
            abort_unless($step && EnsurePageAccess::allows($request, EnsurePageAccess::SOP_ESTABLISH), 403);
        } else {
            $step = DB::table('sop_review_steps')->where('version_id', $version)->whereNull('initialed_at')->orderBy('position')->first();
            abort_unless($step, 404);
            abort_unless($step->reviewer_id === $actor && EnsurePageAccess::allows($request, EnsurePageAccess::SOP_REVIEW), 403);
        }

        return [$document, $step];
    }

    private function resetEstablishmentApprovals(string $version): void
    {
        $approvals = DB::table('sop_establishment_steps')->where('version_id', $version)->whereNotNull('approved_at');

        DB::table('sop_review_events')->insertUsing(
            ['version_id', 'actor_id', 'position', 'created_at', 'action'],
            (clone $approvals)->select('version_id', 'establisher_id', 'position', 'approved_at')
                ->selectRaw('? as action', ['establishment_approved']),
        );
        $approvals->update(['approved_at' => null]);
    }
}
