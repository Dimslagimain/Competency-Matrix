<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\DashboardController as ApiDashboardController;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly ApiDashboardController $apiDashboard) {}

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
        $defaultUnit = $units->first();
        $defaultUnitId = $defaultUnit?->id;

        $initialDashboard = $defaultUnit
            ? $this->apiDashboard->buildDashboardPayload($defaultUnit, 'A320')
            : null;

        return Inertia::render('Dashboard/Index', [
            'units' => $units->map(fn ($u) => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name])->values(),
            'default_unit_id' => $defaultUnitId,
            'initial_dashboard' => $initialDashboard,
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
