<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssessmentHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC() && ! $user->isManager()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = AssessmentHistory::with([
            'assessment.employee.unit',
            'assessment.skill',
            'changedBy',
        ])->orderByDesc('changed_at');

        if ($user->isManager()) {
            $unitIds = $user->unitAccess()->pluck('units.id')->toArray();
            $query->whereHas('assessment.employee', fn ($q) => $q->whereIn('unit_id', $unitIds));
        }

        if ($request->filled('employee_id')) {
            $empId = $request->integer('employee_id');
            $query->whereHas('assessment', fn ($q) => $q->where('employee_id', $empId));
        }

        if ($request->filled('skill_id')) {
            $skillId = $request->integer('skill_id');
            $query->whereHas('assessment', fn ($q) => $q->where('skill_id', $skillId));
        }

        if ($request->filled('unit_id')) {
            $unitId = $request->integer('unit_id');
            $query->whereHas('assessment.employee', fn ($q) => $q->where('unit_id', $unitId));
        }

        if ($request->filled('from')) {
            $query->where('changed_at', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->where('changed_at', '<=', $request->date('to'));
        }

        return response()->json($query->paginate(25));
    }

    public function clear(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC() && ! $user->isManager()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = AssessmentHistory::query();

        if ($user->isManager()) {
            $unitIds = $user->unitAccess()->pluck('units.id')->toArray();
            $query->whereHas('assessment.employee', fn ($q) => $q->whereIn('unit_id', $unitIds));
        }

        if ($request->filled('employee_id')) {
            $empId = $request->integer('employee_id');
            $query->whereHas('assessment', fn ($q) => $q->where('employee_id', $empId));
        }

        $deleted = $query->delete();

        return response()->json([
            'message' => "Berhasil membersihkan {$deleted} catatan log.",
            'deleted_count' => $deleted,
        ]);
    }
}
