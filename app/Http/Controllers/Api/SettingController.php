<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Support\AppSettings;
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

        $settings['capable_threshold'] = $settings['capable_threshold'] ?? AppSettings::capableThreshold();
        $settings['trainer_threshold'] = $settings['trainer_threshold'] ?? AppSettings::trainerThreshold();
        $settings['default_target_level'] = $settings['default_target_level'] ?? AppSettings::defaultTargetLevel();

        return response()->json($settings);
    }

    public function update(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'settings' => 'required|array',
            'settings.capable_threshold' => 'nullable|integer|min:1|max:4',
            'settings.trainer_threshold' => 'nullable|integer|min:1|max:4',
            'settings.default_target_level' => 'nullable|integer|min:1|max:4',
        ]);

        $rawSettings = $validated['settings'];
        if (isset($rawSettings['capable_threshold'])) {
            $rawSettings['capable_threshold'] = (int) $rawSettings['capable_threshold'];
        }
        if (isset($rawSettings['trainer_threshold'])) {
            $rawSettings['trainer_threshold'] = (int) $rawSettings['trainer_threshold'];
        }
        if (isset($rawSettings['default_target_level'])) {
            $rawSettings['default_target_level'] = (int) $rawSettings['default_target_level'];
        }

        if (
            isset($rawSettings['capable_threshold'], $rawSettings['trainer_threshold']) &&
            $rawSettings['trainer_threshold'] < $rawSettings['capable_threshold']
        ) {
            return response()->json([
                'message' => 'Standar Trainer / Expert tidak boleh lebih rendah dari Standar Kompeten (Capable).',
            ], 422);
        }

        $oldDefaultTarget = AppSettings::defaultTargetLevel();

        foreach ($rawSettings as $key => $val) {
            DB::table('settings')->updateOrInsert(
                ['setting_key' => $key],
                ['setting_value' => json_encode($val), 'updated_at' => now()]
            );
        }

        if (isset($rawSettings['default_target_level']) && $rawSettings['default_target_level'] !== $oldDefaultTarget) {
            Assessment::where('is_exempt', false)
                ->update(['target_level' => $rawSettings['default_target_level']]);
        }

        return response()->json([
            'message' => 'Pengaturan sistem berhasil disimpan.',
            'capable_threshold' => AppSettings::capableThreshold(),
            'trainer_threshold' => AppSettings::trainerThreshold(),
            'default_target_level' => AppSettings::defaultTargetLevel(),
        ]);
    }
}
