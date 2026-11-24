<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GoogleFormSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoogleFormSyncController extends Controller
{
    public function sync(Request $request, GoogleFormSyncService $service): JsonResponse
    {
        $user = $request->user();
        if (! $user->isAdmin()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'url' => 'nullable|string|url',
        ]);

        $url = $validated['url'] ?? null;
        $result = $service->sync($url, $user->id);

        if (! $result['success']) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }
}
