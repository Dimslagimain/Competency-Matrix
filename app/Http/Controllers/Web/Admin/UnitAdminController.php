<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UnitAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC()) {
            abort(403);
        }

        $units = Unit::with('parent')
            ->withCount(['employees', 'skills'])
            ->orderBy('code')
            ->get();

        return Inertia::render('Admin/Units', [
            'units' => $units,
        ]);
    }
}
