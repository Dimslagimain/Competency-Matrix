<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitsQuery = Unit::query();

        if (! $user->canEditAllUnits() && ! $user->isExecutive()) {
            if ($user->isManager()) {
                $unitIds = $user->unitAccess()->pluck('units.id')->toArray();
                $unitsQuery->whereIn('id', $unitIds);
            } elseif ($user->isEmployee() && $user->employee) {
                $unitsQuery->where('id', $user->employee->unit_id);
            }
        }

        $units = $unitsQuery->get(['id', 'code', 'name']);
        $defaultUnitId = $units->first()?->id;

        return Inertia::render('Dashboard/Index', [
            'units' => $units,
            'default_unit_id' => $defaultUnitId,
            'auth_user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'employee_id' => $user->employee_id,
            ],
        ]);
    }
}
