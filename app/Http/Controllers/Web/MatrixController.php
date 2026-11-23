<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MatrixController extends Controller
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
        $categories = Skill::distinct()->whereNotNull('category')->pluck('category');

        return Inertia::render('Matrix/Index', [
            'units' => $units,
            'categories' => $categories,
            'default_unit_id' => $units->first()?->id,
            'auth_user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'employee_id' => $user->employee_id,
                'can_edit' => in_array($user->role, ['admin', 'hc', 'manager']),
            ],
        ]);
    }
}
