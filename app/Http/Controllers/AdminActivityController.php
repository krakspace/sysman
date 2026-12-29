<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminActivityController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate(['q' => 'nullable|string|max:180', 'type' => 'nullable|in:user,role,permission,session,sop_upload,master_list,sop,draft']);
        $search = $filters['q'] ?? '';
        $type = $filters['type'] ?? '';
        $activities = DB::table('admin_activities')
            ->when($search !== '', fn ($query) => $query->where(fn ($fields) => $fields->whereLike('actor_name', "%{$search}%")->orWhereLike('target_name', "%{$search}%")))
            ->when($type !== '', fn ($query) => $query->where('target_type', $type))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('administrasi.aktivitas-admin', compact('activities', 'search', 'type'));
    }
}
