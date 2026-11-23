<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Snapshot;
use App\Services\ScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SnapshotController extends Controller
{
    public function __construct(private readonly ScoringService $scoring) {}

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'unit_id' => 'required|exists:units,id',
            'snapshot_date' => 'required|date',
        ]);

        $unitId = $validated['unit_id'];
        $date = $validated['snapshot_date'];

        $employees = Employee::where('unit_id', $unitId)->active()->get();
        $skills = Skill::where(fn ($q) => $q->where('unit_id', $unitId)->orWhereNull('unit_id'))->active()->get();

        $assessments = Assessment::whereIn('employee_id', $employees->pluck('id'))
            ->whereIn('skill_id', $skills->pluck('id'))
            ->get();

        $cells = $assessments->map(fn ($a) => [
            'current_level' => $a->current_level,
            'target_level' => $a->target_level,
            'is_exempt' => (bool) $a->is_exempt,
        ])->toArray();

        $teamScore = $this->scoring->teamScore($cells);

        $snapshot = Snapshot::updateOrCreate(
            ['unit_id' => $unitId, 'snapshot_date' => $date],
            [
                'current_score' => $teamScore['current'],
                'target_score' => $teamScore['target'],
                'employee_count' => $employees->count(),
                'skill_count' => $skills->count(),
                'payload' => [
                    'team_score' => $teamScore,
                    'created_by' => $user->id,
                ],
            ]
        );

        return response()->json($snapshot, 201);
    }
}
