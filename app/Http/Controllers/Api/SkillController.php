<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Skill;
use App\Support\AppSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SkillController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Skill::with('unit')->active()->orderBy('sort_order');

        if ($request->filled('unit_id')) {
            $query->where('unit_id', $request->integer('unit_id'));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        return response()->json($query->get());
    }

    public function show(Request $request, Skill $skill): JsonResponse
    {
        $skill->load('unit');

        // All assessments for this skill with employee
        $assessments = Assessment::with('employee')
            ->where('skill_id', $skill->id)
            ->whereHas('employee', fn ($q) => $q->active())
            ->get();

        $capableThreshold = AppSettings::capableThreshold();
        $trainerThreshold = AppSettings::trainerThreshold();

        // Level distribution (1-4)
        $distribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
        $capableStaff = [];
        $gapStaff = [];
        $trainers = [];

        foreach ($assessments as $a) {
            if ($a->is_exempt) {
                continue;
            }

            if ($a->current_level && isset($distribution[$a->current_level])) {
                $distribution[$a->current_level]++;
            }

            // Capable: level >= capable_threshold
            if ($a->current_level !== null && $a->current_level >= $capableThreshold) {
                $capableStaff[] = [
                    'id' => $a->employee->id,
                    'name' => $a->employee->name,
                    'nik' => $a->employee->nik,
                    'job_role' => $a->employee->job_role,
                    'current_level' => $a->current_level,
                    'target_level' => $a->target_level,
                ];
            }

            // Trainer: level >= trainer_threshold
            if ($a->current_level !== null && $a->current_level >= $trainerThreshold) {
                $trainers[] = [
                    'id' => $a->employee->id,
                    'name' => $a->employee->name,
                    'nik' => $a->employee->nik,
                    'job_role' => $a->employee->job_role,
                ];
            }

            // Gap: required (target >= capable_threshold) but current < target
            if ($a->target_level >= $capableThreshold && ($a->current_level === null || $a->current_level < $a->target_level)) {
                $gapStaff[] = [
                    'id' => $a->employee->id,
                    'name' => $a->employee->name,
                    'nik' => $a->employee->nik,
                    'job_role' => $a->employee->job_role,
                    'current_level' => $a->current_level,
                    'target_level' => $a->target_level,
                    'gap' => max(0, $a->target_level - ($a->current_level ?? 0)),
                ];
            }
        }

        return response()->json([
            'skill' => $skill,
            'distribution' => $distribution,
            'capable_staff' => $capableStaff,
            'gap_staff' => $gapStaff,
            'trainers' => $trainers,
            'thresholds' => [
                'capable' => $capableThreshold,
                'trainer' => $trainerThreshold,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC() && ! $request->user()->isManager()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'code' => 'required|string|max:50|unique:skills,code',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'section' => 'nullable|string|max:100',
            'task_dimension' => 'nullable|string|max:50',
            'unit_id' => 'nullable|exists:units,id',
            'sort_order' => 'integer|min:0',
            'is_active' => 'boolean',
        ], [
            'code.unique' => 'Kode Skill ":input" sudah digunakan oleh kompetensi lain. Silakan gunakan kode yang berbeda.',
        ]);

        $skill = Skill::create($validated);

        return response()->json($skill, 201);
    }

    public function update(Request $request, Skill $skill): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC() && ! $request->user()->isManager()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'code' => 'sometimes|string|max:50|unique:skills,code,'.$skill->id,
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'section' => 'nullable|string|max:100',
            'task_dimension' => 'nullable|string|max:50',
            'unit_id' => 'nullable|exists:units,id',
            'sort_order' => 'sometimes|integer|min:0',
            'is_active' => 'sometimes|boolean',
        ], [
            'code.unique' => 'Kode Skill ":input" sudah digunakan oleh kompetensi lain. Silakan gunakan kode yang berbeda.',
        ]);

        $skill->update($validated);

        return response()->json($skill);
    }

    public function destroy(Request $request, Skill $skill): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isManager()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $skill->delete();

        return response()->json(['message' => 'Skill deleted.']);
    }
}
