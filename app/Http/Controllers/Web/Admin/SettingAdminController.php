<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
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

        return Inertia::render('Admin/Settings', [
            'settings' => $settings,
        ]);
    }
}
