<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BulkAssessmentRequest;
use App\Http\Requests\UpdateAssessmentRequest;
use App\Models\Assessment;
use App\Models\AssessmentHistory;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use App\Services\ScoringService;
use App\Support\AppSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MatrixController extends Controller
{
    public function __construct(private readonly ScoringService $scoring) {}

    /**
     * GET /api/matrix
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $unitId = $request->integer('unit_id');

        if (! $user->hasUnitAccess($unitId)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $empQuery = Employee::where('unit_id', $unitId)->active();

        if ($request->filled('job_role')) {
            $empQuery->where('job_role', $request->string('job_role')->toString());
        }
        if ($request->filled('search')) {
            $term = $request->string('search')->toString();
            $empQuery->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('nik', 'like', "%{$term}%");
            });
        }

        $employees = $empQuery->get();

        $skillQuery = Skill::where(fn ($q) => $q->where('unit_id', $unitId)->orWhereNull('unit_id'))
            ->active()
            ->orderBy('sort_order');

        if ($request->filled('skill_category')) {
            $skillQuery->where('category', $request->string('skill_category')->toString());
        }
        if ($request->filled('section')) {
            $skillQuery->where('section', $request->string('section')->toString());
        }
        if ($request->filled('task_dimension')) {
            $skillQuery->where('task_dimension', $request->string('task_dimension')->toString());
        }

        $skills = $skillQuery->get();

        // Distinct sections and dimensions for filter options
        $availableSections = Skill::where(fn ($q) => $q->where('unit_id', $unitId)->orWhereNull('unit_id'))
            ->active()
            ->whereNotNull('section')
            ->distinct()
            ->pluck('section');
        $availableDimensions = Skill::where(fn ($q) => $q->where('unit_id', $unitId)->orWhereNull('unit_id'))
            ->active()
            ->whereNotNull('task_dimension')
            ->distinct()
            ->pluck('task_dimension');

        $relevantDimQuery = Skill::where(fn ($q) => $q->where('unit_id', $unitId)->orWhereNull('unit_id'))
            ->active()
            ->whereNotNull('task_dimension');
        if ($request->filled('skill_category')) {
            $relevantDimQuery->where('category', $request->string('skill_category')->toString());
        }
        if ($request->filled('section')) {
            $relevantDimQuery->where('section', $request->string('section')->toString());
        }
        $relevantDimensions = $relevantDimQuery->distinct()->pluck('task_dimension');

        // Build matrix
        $matrix = [];
        $assessmentMap = [];

        foreach ($employees as $emp) {
            $matrix[$emp->id] = [];
            foreach ($skills as $skill) {
                $matrix[$emp->id][$skill->id] = ['current_level' => null, 'target_level' => null, 'is_exempt' => false];
            }
        }

        // Load all relevant assessments (filtered by fleet_type when selected)
        $empIds = $employees->pluck('id')->toArray();
        $skillIds = $skills->pluck('id')->toArray();

        $assessmentQuery = Assessment::whereIn('employee_id', $empIds)
            ->whereIn('skill_id', $skillIds);

        if ($request->filled('fleet_type')) {
            $fleetTypeFilter = $request->string('fleet_type')->toString();
            $normalizedFilter = $this->normalizeFleetToken($fleetTypeFilter);
            $assessmentQuery->where(function ($q) use ($normalizedFilter) {
                $q->where('fleet_type', $normalizedFilter)
                    ->orWhereNull('fleet_type');
            });
        }

        $assessments = $assessmentQuery
            ->orderByRaw('CASE WHEN fleet_type IS NULL THEN 0 ELSE 1 END')
            ->get();

        foreach ($assessments as $a) {
            if (isset($matrix[$a->employee_id][$a->skill_id])) {
                $matrix[$a->employee_id][$a->skill_id] = [
                    'current_level' => $a->current_level,
                    'target_level' => $a->target_level,
                    'is_exempt' => (bool) $a->is_exempt,
                ];
            }
            $assessmentMap[$a->employee_id][$a->skill_id] = [
                'id' => $a->id,
                'current_level' => $a->current_level,
                'target_level' => $a->target_level,
                'is_exempt' => (bool) $a->is_exempt,
                'note' => $a->note,
            ];
        }

        $empSummaries = $this->scoring->employeeSummaries($matrix);
        $skillSummaries = $this->scoring->skillSummaries($matrix);

        // Filter has_gap
        if ($request->boolean('has_gap')) {
            $employees = $employees->filter(fn ($e) => ($empSummaries[$e->id]['gap'] ?? 0) > 0)->values();
        }

        $employeeData = $employees->map(fn ($e) => [
            'id' => $e->id,
            'nik' => $e->nik,
            'name' => $e->name,
            'job_role' => $e->job_role,
            'fleet_type' => $e->fleet_type,
            'summary' => $empSummaries[$e->id] ?? ['count_capable' => 0, 'required_capable' => 0, 'gap' => 0, 'current_pct' => 0, 'target_pct' => 0],
        ])->values();

        $skillData = $skills->map(fn ($s) => [
            'id' => $s->id,
            'code' => $s->code,
            'name' => $s->name,
            'category' => $s->category,
            'section' => $s->section,
            'task_dimension' => $s->task_dimension,
            'description' => $s->description,
            'sort_order' => $s->sort_order,
        ])->values();

        return response()->json([
            'employees' => $employeeData,
            'skills' => $skillData,
            'assessments' => $assessmentMap,
            'skill_summaries' => $skillSummaries,
            'available_sections' => $availableSections,
            'available_dimensions' => $availableDimensions,
            'relevant_dimensions' => $relevantDimensions,
        ]);
    }

    /**
     * GET /api/matrix/cabin-sheet?employee_id=X
     * Returns structured sheet data (Sections -> Components -> Dimensions) for Cabin Production
     */
    public function cabinSheet(Request $request): JsonResponse
    {
        $employeeId = $request->integer('employee_id');
        $employee = Employee::with('unit')->findOrFail($employeeId);

        $user = $request->user();
        if (! $user->hasUnitAccess($employee->unit_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        // Get all skills for this employee's unit
        $skills = Skill::where(fn ($q) => $q->where('unit_id', $employee->unit_id)->orWhereNull('unit_id'))
            ->active()
            ->orderBy('sort_order')
            ->get();

        $baseAssessments = Assessment::where('employee_id', $employee->id)
            ->whereNull('fleet_type')
            ->get()
            ->keyBy('skill_id');

        $fleetAssessments = $request->filled('fleet_type')
            ? Assessment::where('employee_id', $employee->id)
                ->where('fleet_type', $this->normalizeFleetToken($request->string('fleet_type')->toString()))
                ->get()
                ->keyBy('skill_id')
            : collect();

        // Group technical skills by section and component
        $sections = [];
        $knowledge = [];
        $presentDimensions = [];

        foreach ($skills as $skill) {
            $baseA = $baseAssessments->get($skill->id);

            if ($request->filled('fleet_type')) {
                $fleetA = $fleetAssessments->get($skill->id);
                $cur = $fleetA?->current_level ?? $baseA?->current_level;
                $tar = $fleetA?->target_level ?? $baseA?->target_level ?? AppSettings::defaultTargetLevel();
                $isExempt = (bool) ($fleetA?->is_exempt ?? $baseA?->is_exempt ?? false);
                $aId = $fleetA?->id ?? $baseA?->id;
                $note = $fleetA?->note ?? $baseA?->note;
            } else {
                $cur = $baseA?->current_level;
                $tar = $baseA?->target_level ?? AppSettings::defaultTargetLevel();
                $isExempt = (bool) ($baseA?->is_exempt ?? false);
                $aId = $baseA?->id;
                $note = $baseA?->note;
            }

            if ($skill->section === 'Knowledge') {
                $knowledge[] = [
                    'skill_id' => $skill->id,
                    'code' => $skill->code,
                    'name' => $skill->name,
                    'assessment_id' => $aId,
                    'current_level' => $cur,
                    'target_level' => $tar,
                    'note' => $note,
                ];

                continue;
            }

            $secName = $skill->section ?: ($skill->category ?: 'General');
            // Extract component name from "Component Name (Dimension)"
            $compName = preg_replace('/\s*\([^)]*\)$/', '', $skill->name);

            if (! isset($sections[$secName])) {
                $sections[$secName] = [];
            }
            if (! isset($sections[$secName][$compName])) {
                $sections[$secName][$compName] = [
                    'component' => $compName,
                    'tasks' => [],
                ];
            }

            $dim = $skill->task_dimension ?: 'General';
            if (! in_array($dim, $presentDimensions, true)) {
                $presentDimensions[] = $dim;
            }

            $sections[$secName][$compName]['tasks'][$dim] = [
                'skill_id' => $skill->id,
                'skill_code' => $skill->code,
                'assessment_id' => $aId,
                'current_level' => $cur,
                'target_level' => $tar,
                'is_exempt' => $isExempt,
                'note' => $note,
            ];
        }

        // Order known dimensions logically based on configured settings, then append any additional dynamic dimensions
        $preferredOrder = AppSettings::taskDimensions();
        $orderedDimensions = array_values(array_intersect($preferredOrder, $presentDimensions));
        $extraDimensions = array_values(array_diff($presentDimensions, $preferredOrder));
        sort($extraDimensions);
        $dimensions = array_merge($orderedDimensions, $extraDimensions);

        // Transform sections into indexed array
        $formattedSections = [];
        foreach ($sections as $secName => $comps) {
            $formattedSections[] = [
                'name' => $secName,
                'components' => array_values($comps),
            ];
        }

        return response()->json([
            'employee' => $employee,
            'sections' => $formattedSections,
            'knowledge' => $knowledge,
            'dimensions' => $dimensions,
        ]);
    }

    /**
     * PATCH /api/assessments/{assessment}
     */
    public function update(UpdateAssessmentRequest $request, Assessment $assessment): JsonResponse
    {
        $this->authorize('update', $assessment);

        $data = $request->validated();
        $data['updated_by'] = $request->user()->id;
        $data['updated_at'] = now();

        $assessment->update($data);
        $assessment->load('employee', 'skill');

        // Recalculate summaries for employee + skill
        $empCells = Assessment::where('employee_id', $assessment->employee_id)
            ->get()
            ->map(fn ($a) => [
                'current_level' => $a->current_level,
                'target_level' => $a->target_level,
                'is_exempt' => (bool) $a->is_exempt,
            ])->toArray();

        $skillCells = Assessment::where('skill_id', $assessment->skill_id)
            ->get()
            ->map(fn ($a) => [
                'current_level' => $a->current_level,
                'target_level' => $a->target_level,
                'is_exempt' => (bool) $a->is_exempt,
            ])->toArray();

        return response()->json([
            'assessment' => $assessment,
            'employee_summary' => [
                'count_capable' => $this->scoring->countCapable($empCells),
                'required_capable' => $this->scoring->requiredCapable($empCells),
                'gap' => $this->scoring->capabilityGap($empCells),
                'current_pct' => round($this->scoring->currentScorePercent($empCells) * 100, 2),
                'target_pct' => round($this->scoring->targetScorePercent($empCells) * 100, 2),
            ],
            'skill_summary' => [
                'count_capable_staff' => $this->scoring->countCapableStaff($skillCells),
                'required_staff' => $this->scoring->requiredStaff($skillCells),
                'gap' => $this->scoring->skillGap($skillCells),
                'current_pct' => round($this->scoring->currentSkillPercent($skillCells) * 100, 2),
                'target_pct' => round($this->scoring->targetSkillPercent($skillCells) * 100, 2),
            ],
        ]);
    }

    /**
     * POST /api/assessments/bulk
     */
    public function bulk(BulkAssessmentRequest $request): JsonResponse
    {
        $user = $request->user();
        $rows = $request->validated()['assessments'];

        DB::transaction(function () use ($rows, $user) {
            foreach ($rows as $row) {
                $existing = Assessment::where('employee_id', $row['employee_id'])
                    ->where('skill_id', $row['skill_id'])
                    ->first();

                if ($existing) {
                    $existing->update([
                        'current_level' => array_key_exists('current_level', $row) ? $row['current_level'] : $existing->current_level,
                        'target_level' => array_key_exists('target_level', $row) ? $row['target_level'] : $existing->target_level,
                        'is_exempt' => array_key_exists('is_exempt', $row) ? $row['is_exempt'] : $existing->is_exempt,
                        'note' => array_key_exists('note', $row) ? $row['note'] : $existing->note,
                        'updated_by' => $user->id,
                        'updated_at' => now(),
                    ]);
                } else {
                    $isExempt = (bool) ($row['is_exempt'] ?? false);
                    $defaultTarget = $isExempt ? null : AppSettings::defaultTargetLevel();
                    $new = Assessment::create([
                        'employee_id' => $row['employee_id'],
                        'skill_id' => $row['skill_id'],
                        'current_level' => $row['current_level'] ?? null,
                        'target_level' => $row['target_level'] ?? $defaultTarget,
                        'is_exempt' => $isExempt,
                        'note' => $row['note'] ?? null,
                        'updated_by' => $user->id,
                        'updated_at' => now(),
                    ]);

                    AssessmentHistory::create([
                        'assessment_id' => $new->id,
                        'old_current' => null,
                        'new_current' => $new->current_level,
                        'old_target' => null,
                        'new_target' => $new->target_level,
                        'changed_by' => $user->id,
                        'changed_at' => now(),
                        'reason' => 'bulk update',
                    ]);
                }
            }
        });

        return response()->json(['message' => 'Bulk update complete.'], 200);
    }

    private function matchesFleetType(?string $employeeFleetType, string $filterFleetType): bool
    {
        if (! $employeeFleetType) {
            return false;
        }

        $normFilter = $this->normalizeFleetToken($filterFleetType);
        $tokens = array_filter(array_map('trim', preg_split('/[,;\/]+/', $employeeFleetType)));

        foreach ($tokens as $token) {
            $normToken = $this->normalizeFleetToken($token);
            if ($normToken === $normFilter) {
                return true;
            }

            if ($normFilter === '737' && str_starts_with($normToken, '737') && ! str_contains($normToken, 'MAX')) {
                return true;
            }
            if ($normFilter === 'A330' && str_starts_with($normToken, 'A330') && ! str_contains($normToken, 'NEO')) {
                return true;
            }
            if ($normFilter === '777' && str_starts_with($normToken, '777')) {
                return true;
            }
        }

        return false;
    }

    private function normalizeFleetToken(string $token): string
    {
        $t = strtoupper(trim($token));

        return (string) preg_replace('/^B(?=\d)/', '', $t);
    }
}
