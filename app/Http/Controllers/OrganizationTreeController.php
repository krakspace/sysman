<?php

namespace App\Http\Controllers;

use App\Services\MasterData\MasterDataClient;
use App\Services\MasterData\MasterDataException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrganizationTreeController extends Controller
{
    public function index(): View
    {
        return view('administrasi.struktur-organisasi');
    }

    public function data(Request $request, MasterDataClient $client): JsonResponse
    {
        try {
            $tree = $client->getOrganizationTree($request->boolean('refresh'));

            return response()->json($tree)->header('Cache-Control', 'private, no-store');
        } catch (MasterDataException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->getHttpStatus());
        }
    }

    public function positions(Request $request, int $organizationId, MasterDataClient $client): JsonResponse
    {
        try {
            $payload = $client->getOrganizationPositions($organizationId, $request->boolean('refresh'));

            return response()->json($payload)->header('Cache-Control', 'private, no-store');
        } catch (MasterDataException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->getHttpStatus());
        }
    }
}
