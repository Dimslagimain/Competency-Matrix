<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Services\ScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(private readonly ScoringService $scoring) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $unitId = $request->integer('unit_id');
        $unit = Unit::findOrFail($unitId);

        if (! $user->hasUnitAccess($unit->id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $fleetTypeFilter = $request->filled('fleet_type')
            ? $request->string('fleet_type')->toString()
            : null;

        return response()->json($this->buildDashboardPayload($unit, $fleetTypeFilter));
    }

    public function buildDashboardPayload(Unit $unit, ?string $fleetTypeFilter): array
    {
        $normalizedFleet = $fleetTypeFilter ? $this->normalizeFleetToken($fleetTypeFilter) : null;

        // Active employees in this unit (lightweight query without Eloquent hydration)
        $employeesQuery = DB::table('employees')
            ->select(['id', 'name', 'fleet_type'])
            ->where('unit_id', $unit->id)
            ->where('status', 'active')
            ->get();

        $employees = $fleetTypeFilter
            ? $employeesQuery->filter(fn ($e) => $this->matchesFleetType($e->fleet_type, $fleetTypeFilter))->values()
            : $employeesQuery->values();

        // Active skills for this unit
        $skills = DB::table('skills')
            ->select(['id', 'name', 'code'])
            ->where(fn ($q) => $q->where('unit_id', $unit->id)->orWhereNull('unit_id'))
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        $employeeIds = $employees->pluck('id')->all();
        $skillIds = $skills->pluck('id')->all();

        // Fetch assessments only for matched employees and active skills
        $assessmentsByEmp = [];
        if (! empty($employeeIds) && ! empty($skillIds)) {
            $assessmentsQuery = DB::table('assessments')
                ->select(['employee_id', 'skill_id', 'current_level', 'target_level', 'is_exempt'])
                ->whereIn('employee_id', $employeeIds)
                ->whereIn('skill_id', $skillIds);

            if ($normalizedFleet) {
                $assessmentsQuery->where(function ($sub) use ($normalizedFleet) {
                    $sub->where('fleet_type', $normalizedFleet)
                        ->orWhereNull('fleet_type');
                });
            }

            $assessmentsQuery->orderByRaw('CASE WHEN fleet_type IS NULL THEN 0 ELSE 1 END');

            foreach ($assessmentsQuery->get() as $a) {
                $assessmentsByEmp[$a->employee_id][$a->skill_id] = [
                    'current_level' => $a->current_level !== null ? (int) $a->current_level : null,
                    'target_level' => $a->target_level !== null ? (int) $a->target_level : null,
                    'is_exempt' => (bool) $a->is_exempt,
                ];
            }
        }

        $emptyCell = [
            'current_level' => null,
            'target_level' => null,
            'is_exempt' => false,
        ];

        // Build matrix [employee_id][skill_id] = cell and flatten for teamScore
        $matrix = [];
        $allCells = [];
        foreach ($employees as $emp) {
            $empAssessments = $assessmentsByEmp[$emp->id] ?? [];
            $row = [];
            foreach ($skills as $skill) {
                $cell = $empAssessments[$skill->id] ?? $emptyCell;
                $row[$skill->id] = $cell;
                $allCells[] = $cell;
            }
            $matrix[$emp->id] = $row;
        }

        $teamScore = $this->scoring->teamScore($allCells);
        $empSummaries = $this->scoring->employeeSummaries($matrix);
        $skillSummaries = $this->scoring->skillSummaries($matrix);

        $skillMeta = [];
        foreach ($skills as $s) {
            $skillMeta[$s->id] = ['name' => $s->name, 'code' => $s->code];
        }
        $topGaps = $this->scoring->topSkillGaps($skillSummaries, $skillMeta, 10);

        $empMeta = [];
        foreach ($employees as $e) {
            $empMeta[$e->id] = ['name' => $e->name];
        }
        $lineChart = $this->scoring->individualCapabilityChart($empSummaries, $empMeta);

        return [
            'unit' => [
                'id' => $unit->id,
                'name' => $unit->name,
                'code' => $unit->code,
            ],
            'stats' => [
                'employee_count' => $employees->count(),
                'skill_count' => $skills->count(),
                'current_pct' => $teamScore['current'],
                'target_pct' => $teamScore['target'],
                'upskill_target_date' => $unit->upskill_target_date ?? null,
            ],
            'line_chart' => $lineChart,
            'gauge' => [
                'current' => $teamScore['current'],
                'target' => $teamScore['target'],
            ],
            'donut' => [
                'current' => $teamScore['current'],
                'gap1' => $teamScore['donut_gap1'],
                'gap2' => $teamScore['donut_gap2'],
            ],
            'top_gaps' => $topGaps,
            'broad_threshold' => 75,
        ];
    }

    private function matchesFleetType(?string $employeeFleetType, string $filterFleetType): bool
    {
        if (! $employeeFleetType) {
            return false;
        }

        $normFilter = $this->normalizeFleetToken($filterFleetType);
        $tokens = array_filter(array_map('trim', preg_split('/[,;\/]+/', $employeeFleetType)));

        foreach ($tokens as $token) {
            if ($this->normalizeFleetToken($token) === $normFilter) {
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
