<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Support\AppSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SettingAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (! $user->isAdmin()) {
            abort(403);
        }

        $settings = DB::table('settings')->get()->mapWithKeys(function ($item) {
            return [$item->setting_key => json_decode($item->setting_value, true)];
        });

        $settings['capable_threshold'] = $settings['capable_threshold'] ?? AppSettings::capableThreshold();
        $settings['trainer_threshold'] = $settings['trainer_threshold'] ?? AppSettings::trainerThreshold();
        $settings['default_target_level'] = $settings['default_target_level'] ?? AppSettings::defaultTargetLevel();
        $settings['google_sheet_url'] = $settings['google_sheet_url'] ?? AppSettings::googleSheetUrl();

        return Inertia::render('Admin/Settings', [
            'settings' => $settings,
        ]);
    }
}
