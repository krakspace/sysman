<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveSopApprovalSettingsRequest;
use App\Models\User;
use App\Services\SopApprovalWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SopApprovalSettingsController extends Controller
{
    public function edit(Request $request, SopApprovalWorkflow $workflow): View
    {
        $users = User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'organization_code']);
        $organizations = User::query()->whereNotNull('organization_code')->distinct()->orderBy('organization_code')->pluck('organization_code');
        $organization = $request->query('organization', '');
        abort_unless(is_string($organization) && ($organization === '' || $organizations->containsStrict($organization)), 404);

        return view('administrasi.rute-persetujuan', [
            'users' => $users,
            'drafters' => $users->filter(fn (User $user): bool => ($user->organization_code ?? '') === $organization),
            'organizations' => $organizations,
            'organization' => $organization,
            'settings' => $workflow->settings($organization),
        ]);
    }

    public function update(SaveSopApprovalSettingsRequest $request, SopApprovalWorkflow $workflow): RedirectResponse
    {
        $workflow->saveSettings($request->validated('organization_code'), $request->safe()->only(['drafter_id', 'reviewer_ids', 'establisher_ids']));

        return to_route('administrasi.rute-persetujuan', ['organization' => $request->validated('organization_code')])
            ->with('status', 'Pengaturan persetujuan berhasil disimpan.');
    }
}
