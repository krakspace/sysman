<?php

namespace App\Http\Controllers;

use App\Services\SimulationActivity;
use App\Services\SimulationDatabase;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SopActivityController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $available = app()->environment('local', 'testing') && is_file(database_path('sop-simulation.sqlite'));
        $activities = $available ? SimulationDatabase::run(fn () => $this->activities($filters)) : null;

        return view('pengelolaan.log-aktivitas', compact('filters', 'activities') + ['isSimulation' => false]);
    }

    public function simulation(Request $request): View
    {
        $user = Auth::guard('simulation')->user();
        abort_unless($user?->can('sop.audit') && $user->organization_id, 403);
        $filters = $this->filters($request);
        $activities = $this->activities($filters, $user->organization_id);

        return view('pengelolaan.log-aktivitas', compact('filters', 'activities') + ['isSimulation' => true]);
    }

    /** @return array{q: string, action: string} */
    private function filters(Request $request): array
    {
        $query = $request->query('q');
        $action = $request->query('action');

        return [
            'q' => is_string($query) ? Str::limit(trim($query), 100, '') : '',
            'action' => is_string($action) && isset(SimulationActivity::ACTIONS[$action]) ? $action : '',
        ];
    }

    /** @param array{q: string, action: string} $filters */
    private function activities(array $filters, ?string $organization = null): LengthAwarePaginator
    {
        $records = DB::table('audit_trails as audit')
            ->join('sop_revisions as versions', 'versions.id', '=', 'audit.entity_id')
            ->join('sops as documents', 'documents.id', '=', 'versions.sop_id')
            ->leftJoin('users as actors', 'actors.id', '=', 'audit.actor_id')
            ->leftJoin('approval_steps as approval', 'approval.approval_uuid', '=', DB::raw("json_extract(audit.metadata, '$.approval_uuid')"))
            ->where('audit.entity_type', 'sop_revision')
            ->when($organization !== null, fn (Builder $query) => $query->where('documents.organization_id', $organization))
            ->select('audit.id', 'audit.action', 'audit.created_at', 'versions.revision_number',
                'documents.sop_code as current_code', 'documents.sop_title as current_title')
            ->selectRaw("COALESCE(json_extract(audit.metadata, '$.actor_name'), actors.name) AS actor_name")
            ->selectRaw("COALESCE(json_extract(audit.metadata, '$.sop_code'), documents.sop_code) AS sop_code")
            ->selectRaw("COALESCE(json_extract(audit.metadata, '$.sop_title'), documents.sop_title) AS sop_title")
            ->selectRaw("COALESCE(json_extract(audit.metadata, '$.note'), approval.note) AS note")
            ->selectRaw("COALESCE(json_extract(audit.metadata, '$.reviewer_role'), approval.role) AS reviewer_role")
            ->selectRaw("json_extract(audit.metadata, '$.sign_uuid') AS sign_uuid")
            ->selectRaw("json_extract(audit.metadata, '$.parent_revision') AS parent_revision");

        $query = DB::query()->fromSub($records, 'activities');
        if ($filters['action'] !== '') {
            $query->where('action', $filters['action']);
        }
        if ($filters['q'] !== '') {
            $keyword = '%'.$filters['q'].'%';
            $query->where(fn (Builder $matches) => $matches->whereLike('sop_code', $keyword)
                ->orWhereLike('sop_title', $keyword)->orWhereLike('actor_name', $keyword)
                ->orWhereLike('current_code', $keyword)->orWhereLike('current_title', $keyword));
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20)
            ->appends(array_filter($filters, fn (string $value): bool => $value !== ''))
            ->through(function (object $activity): object {
                $time = Carbon::parse($activity->created_at, 'UTC')->setTimezone('Asia/Jakarta');
                $activity->date_time = $time->toIso8601String();
                $activity->display_time = $time->format('d/m/Y H:i:s').' WIB';

                return $activity;
            });
    }
}
