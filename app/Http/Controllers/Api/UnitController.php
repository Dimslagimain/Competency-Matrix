<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Unit::withCount(['employees', 'skills']);

        if (! $user->canEditAllUnits() && ! $user->isExecutive()) {
            if ($user->isManager()) {
                $unitIds = $user->unitAccess()->pluck('units.id')->toArray();
                $query->whereIn('id', $unitIds);
            } elseif ($user->isEmployee() && $user->employee) {
                $query->where('id', $user->employee->unit_id);
            }
        }

        return response()->json($query->get());
    }

    public function show(Request $request, Unit $unit): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasUnitAccess($unit->id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $unit->load(['children', 'parent'])->loadCount(['employees', 'skills']);

        return response()->json($unit);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'code' => 'required|string|max:20|unique:units,code',
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:units,id',
        ]);

        $unit = Unit::create($validated);

        return response()->json($unit, 201);
    }

    public function update(Request $request, Unit $unit): JsonResponse
    {
        if (! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'code' => 'sometimes|string|max:20|unique:units,code,'.$unit->id,
            'name' => 'sometimes|string|max:255',
            'parent_id' => 'nullable|exists:units,id',
        ]);

        $unit->update($validated);

        return response()->json($unit);
    }

    public function destroy(Request $request, Unit $unit): JsonResponse
    {
        if (! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $unit->delete();

        return response()->json(['message' => 'Unit deleted.']);
    }
}
