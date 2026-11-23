<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        $settings = DB::table('settings')->get()->mapWithKeys(function ($item) {
            return [$item->setting_key => json_decode($item->setting_value, true)];
        });

        return response()->json($settings);
    }

    public function update(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'settings' => 'required|array',
        ]);

        foreach ($validated['settings'] as $key => $val) {
            DB::table('settings')->updateOrInsert(
                ['setting_key' => $key],
                ['setting_value' => json_encode($val), 'updated_at' => now()]
            );
        }

        return response()->json(['message' => 'Settings updated successfully.']);
    }
}
