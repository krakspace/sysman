<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSopSubmissionRequest;
use App\Services\SopApprovalWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SopSubmissionController extends Controller
{
    public function draft(Request $request, SopApprovalWorkflow $workflow): View
    {
        return view('pengelolaan.draf-sop', [
            'approvalSettings' => $workflow->draftSettings($request->user('web')),
        ]);
    }

    public function store(StoreSopSubmissionRequest $request, string $draft, SopApprovalWorkflow $workflow): JsonResponse
    {
        return response()->json($workflow->submit($request->user('web'), $draft, $request->validated()));
    }
}
