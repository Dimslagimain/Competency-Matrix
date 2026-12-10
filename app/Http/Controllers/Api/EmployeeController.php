<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentHistory;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\User;
use App\Services\ScoringService;
use App\Support\AppSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends Controller
{
    public function __construct(private readonly ScoringService $scoring) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Employee::with('unit');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        } elseif (! $request->boolean('include_inactive')) {
            $query->active();
        }

        if ($request->filled('unit_id')) {
            $unitId = $request->integer('unit_id');
            if (! $user->hasUnitAccess($unitId)) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            $query->where('unit_id', $unitId);
        } elseif (! $user->canEditAllUnits() && ! $user->isExecutive()) {
            if ($user->isManager()) {
                $unitIds = $user->unitAccess()->pluck('units.id')->toArray();
                $query->whereIn('unit_id', $unitIds);
            } elseif ($user->isEmployee() && $user->employee_id) {
                $query->where('id', $user->employee_id);
            }
        }

        if ($request->filled('search')) {
            $term = $request->string('search')->toString();
            $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('nik', 'like', "%{$term}%"));
        }

        return response()->json($query->paginate(20));
    }

    public function show(Request $request, Employee $employee): JsonResponse
    {
        $user = $request->user();
        if ($user->isEmployee() && $user->employee_id !== $employee->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if ($user->isManager() && ! $user->hasUnitAccess($employee->unit_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $employee->load('unit');

        $fleetTypeFilter = $request->filled('fleet_type')
            ? $this->normalizeFleetToken($request->string('fleet_type')->toString())
            : null;

        // Base assessments (fleet_type = null) for target levels and default values
        $baseAssessments = Assessment::where('employee_id', $employee->id)
            ->whereNull('fleet_type')
            ->get()
            ->keyBy('skill_id');

        // Assessments for requested fleet (if filter set)
        $fleetAssessments = $fleetTypeFilter
            ? Assessment::where('employee_id', $employee->id)
                ->where('fleet_type', $fleetTypeFilter)
                ->get()
                ->keyBy('skill_id')
            : collect();

        // Radar chart data: all skills for this employee's unit
        $skills = Skill::where(fn ($q) => $q->where('unit_id', $employee->unit_id)->orWhereNull('unit_id'))
            ->active()
            ->orderBy('sort_order')
            ->get();

        $radarData = [];
        $gaps = [];
        $cells = [];
        $competencies = [];

        foreach ($skills as $skill) {
            $baseA = $baseAssessments->get($skill->id);

            if ($fleetTypeFilter) {
                $fleetA = $fleetAssessments->get($skill->id);
                // When filtered by a specific fleet:
                // current_level comes strictly from that fleet's self-assessment
                $cur = $fleetA?->current_level;
                $tar = $fleetA?->target_level ?? $baseA?->target_level ?? AppSettings::defaultTargetLevel();
                $isExempt = (bool) ($fleetA?->is_exempt ?? false);
                $assessmentObj = $fleetA ?? $baseA;
            } else {
                // When viewing "Semua Fleet":
                // If base has current_level, use it; otherwise fallback to any latest fleet assessment
                if ($baseA && $baseA->current_level !== null) {
                    $cur = $baseA->current_level;
                    $tar = $baseA->target_level ?? AppSettings::defaultTargetLevel();
                    $isExempt = (bool) $baseA->is_exempt;
                    $assessmentObj = $baseA;
                } else {
                    $anyFleetA = Assessment::where('employee_id', $employee->id)
                        ->where('skill_id', $skill->id)
                        ->where(function ($q) {
                            $q->whereNotNull('current_level')
                                ->orWhere('is_exempt', true);
                        })
                        ->latest('id')
                        ->first();
                    $cur = $anyFleetA?->current_level ?? $baseA?->current_level;
                    $tar = $anyFleetA?->target_level ?? $baseA?->target_level ?? AppSettings::defaultTargetLevel();
                    $isExempt = (bool) ($anyFleetA?->is_exempt ?? $baseA?->is_exempt ?? false);
                    $assessmentObj = $anyFleetA ?? $baseA;
                }
            }

            $radarData[] = [
                'skill_id' => $skill->id,
                'skill_name' => $skill->name,
                'current_level' => $isExempt ? 0 : ($cur ?? 0),
                'target_level' => $isExempt ? 0 : ($tar ?? 0),
                'is_exempt' => $isExempt,
            ];

            if (! $isExempt && $tar !== null && ($cur === null || $cur < $tar)) {
                $gaps[] = [
                    'skill_id' => $skill->id,
                    'skill_name' => $skill->name,
                    'skill_code' => $skill->code,
                    'current_level' => $cur,
                    'target_level' => $tar,
                    'gap' => max(0, ($tar ?? 0) - ($cur ?? 0)),
                ];
            }

            $cells[] = [
                'current_level' => $cur,
                'target_level' => $tar,
                'is_exempt' => $isExempt,
            ];

            $competencies[] = [
                'skill_id' => $skill->id,
                'skill_code' => $skill->code,
                'skill_name' => $skill->name,
                'category' => $skill->category,
                'section' => $skill->section,
                'task_dimension' => $skill->task_dimension,
                'current_level' => $cur,
                'target_level' => $tar,
                'is_exempt' => $isExempt,
                'notes' => $assessmentObj?->note,
                'verified_by_manager' => (bool) ($assessmentObj?->verified_by_manager ?? false),
                'assessment_id' => $assessmentObj?->id,
            ];
        }

        // Summary
        $summary = [
            'count_capable' => $this->scoring->countCapable($cells),
            'required_capable' => $this->scoring->requiredCapable($cells),
            'gap' => $this->scoring->capabilityGap($cells),
            'current_pct' => round($this->scoring->currentScorePercent($cells) * 100, 2),
            'target_pct' => round($this->scoring->targetScorePercent($cells) * 100, 2),
        ];

        // Recent history for this employee's assessments
        $assessmentIds = Assessment::where('employee_id', $employee->id)->pluck('id')->toArray();
        $history = AssessmentHistory::with(['assessment.skill', 'changedBy'])
            ->whereIn('assessment_id', $assessmentIds)
            ->orderByDesc('changed_at')
            ->limit(20)
            ->get();

        // Manager of this unit
        $manager = User::where('role', 'manager')
            ->whereHas('unitAccess', fn ($q) => $q->where('units.id', $employee->unit_id))
            ->first();

        // Get distinct fleet types this employee has assessments for
        $employeeFleetTypes = Assessment::where('employee_id', $employee->id)
            ->whereNotNull('fleet_type')
            ->distinct()
            ->pluck('fleet_type')
            ->sort()
            ->values()
            ->toArray();

        $employeeData = $employee->load('verifiedBy')->toArray();
        $effectiveFleet = $fleetTypeFilter ?: ($employeeFleetTypes[0] ?? null);

        // Resolve remarks scoped by fleet_type (with backward compatibility for legacy plain string)
        $rawRemarks = $employee->remarks;
        if (is_string($rawRemarks) && $rawRemarks !== '') {
            $decodedRemarks = json_decode($rawRemarks, true);
            if (is_array($decodedRemarks)) {
                if ($effectiveFleet && array_key_exists($effectiveFleet, $decodedRemarks)) {
                    $employeeData['remarks'] = $decodedRemarks[$effectiveFleet];
                } elseif (! $fleetTypeFilter && isset($decodedRemarks['_default'])) {
                    $employeeData['remarks'] = $decodedRemarks['_default'];
                } else {
                    $employeeData['remarks'] = null;
                }
            }
        }

        // Resolve section_notes scoped by fleet_type (with backward compatibility for legacy flat map)
        $rawNotes = $employee->section_notes;
        if (is_array($rawNotes) && ! empty($rawNotes)) {
            $isPerFleet = false;
            foreach ($rawNotes as $val) {
                if (is_array($val)) {
                    $isPerFleet = true;
                    break;
                }
            }
            if ($isPerFleet) {
                if ($effectiveFleet && isset($rawNotes[$effectiveFleet]) && is_array($rawNotes[$effectiveFleet])) {
                    $employeeData['section_notes'] = $rawNotes[$effectiveFleet];
                } elseif (! $fleetTypeFilter && isset($rawNotes['_default']) && is_array($rawNotes['_default'])) {
                    $employeeData['section_notes'] = $rawNotes['_default'];
                } else {
                    $employeeData['section_notes'] = [];
                }
            }
        }

        return response()->json([
            'employee' => $employeeData,
            'manager_name' => $employee->manager_name ?: ($manager?->name ?? ('Manager '.($employee->unit?->name ?? 'Unit'))),
            'assessment_date' => $employee->assessment_date ?: now()->format('d F Y'),
            'summary' => $summary,
            'radar_data' => $radarData,
            'gaps' => $gaps,
            'competencies' => $competencies,
            'history' => $history,
            'available_fleet_types' => $employeeFleetTypes,
            'task_dimensions' => AppSettings::taskDimensions(),
        ]);
    }

    public function verify(Request $request, Employee $employee): JsonResponse
    {
        $user = $request->user();

        // Only manager (with unit access) or admin can verify
        if (! $user->isAdmin() && ! ($user->isManager() && $user->hasUnitAccess($employee->unit_id))) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'strengths' => 'required|string|max:1000',
            'development_areas' => 'required|string|max:1000',
            'recommended_action' => 'required|string|max:1000',
        ]);

        $employee->update([
            'manager_summary' => $validated,
            'verified_at' => now(),
            'verified_by' => $user->id,
        ]);

        return response()->json([
            'message' => 'Verifikasi berhasil disimpan.',
            'manager_summary' => $employee->manager_summary,
            'verified_at' => $employee->verified_at,
            'verified_by_name' => $user->name,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC() && ! $user->isManager()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'nik' => 'required|string|max:20|unique:employees,nik',
            'name' => 'required|string|max:255',
            'job_role' => 'required|string|max:100',
            'unit_id' => 'required|exists:units,id',
            'status' => 'in:active,inactive',
        ]);

        if ($user->isManager() && ! $user->hasUnitAccess((int) $validated['unit_id'])) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $employee = DB::transaction(function () use ($validated, $user) {
            $employee = Employee::create($validated);

            $defaultTarget = AppSettings::defaultTargetLevel();
            $skillIds = Skill::active()
                ->where(function ($q) use ($employee) {
                    $q->where('unit_id', $employee->unit_id)
                        ->orWhereNull('unit_id');
                })
                ->pluck('id');

            if ($skillIds->isNotEmpty()) {
                $now = now();
                $rows = $skillIds->map(fn ($skillId) => [
                    'employee_id' => $employee->id,
                    'skill_id' => $skillId,
                    'fleet_type' => null,
                    'current_level' => null,
                    'target_level' => $defaultTarget,
                    'is_exempt' => false,
                    'updated_by' => $user->id,
                    'updated_at' => $now,
                ])->all();

                Assessment::insert($rows);
            }

            return $employee;
        });

        return response()->json($employee, 201);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'nik' => 'sometimes|string|max:20|unique:employees,nik,'.$employee->id,
            'name' => 'sometimes|string|max:255',
            'job_role' => 'sometimes|string|max:100',
            'unit_id' => 'sometimes|exists:units,id',
            'status' => 'sometimes|in:active,inactive',
        ]);

        $employee->update($validated);

        return response()->json($employee);
    }

    public function destroy(Request $request, Employee $employee): JsonResponse
    {
        if (! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $employee->delete();

        return response()->json(['message' => 'Employee deleted.']);
    }

    private function normalizeFleetToken(string $token): string
    {
        $t = strtoupper(trim($token));

        return (string) preg_replace('/^B(?=\d)/', '', $t);
    }
}
