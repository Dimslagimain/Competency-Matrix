<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use App\Services\ScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly ScoringService $scoring) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $unitId = $request->integer('unit_id');
        $unit = Unit::with(['children'])->findOrFail($unitId);

        if (! $user->hasUnitAccess($unit->id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        // Active employees in this unit
        $employees = Employee::with([
            'assessments' => fn ($q) => $q->with('skill')->orderByRaw('CASE WHEN fleet_type IS NULL THEN 0 ELSE 1 END'),
        ])
            ->where('unit_id', $unit->id)
            ->active()
            ->get();

        // Active skills for this unit
        $skills = Skill::where(fn ($q) => $q->where('unit_id', $unit->id)->orWhereNull('unit_id'))
            ->active()
            ->orderBy('sort_order')
            ->get();

        // Build matrix [employee_id][skill_id] = cell
        $matrix = [];
        foreach ($employees as $emp) {
            $matrix[$emp->id] = [];
            foreach ($skills as $skill) {
                $matrix[$emp->id][$skill->id] = [
                    'current_level' => null,
                    'target_level' => null,
                    'is_exempt' => false,
                ];
            }
            foreach ($emp->assessments as $a) {
                if (isset($matrix[$emp->id][$a->skill_id])) {
                    $matrix[$emp->id][$a->skill_id] = [
                        'current_level' => $a->current_level,
                        'target_level' => $a->target_level,
                        'is_exempt' => (bool) $a->is_exempt,
                    ];
                }
            }
        }

        // Flatten matrix for teamScore
        $allCells = [];
        foreach ($matrix as $cells) {
            foreach ($cells as $cell) {
                $allCells[] = $cell;
            }
        }

        $teamScore = $this->scoring->teamScore($allCells);
        $empSummaries = $this->scoring->employeeSummaries($matrix);
        $skillSummaries = $this->scoring->skillSummaries($matrix);

        $skillMeta = $skills->keyBy('id')->map(fn ($s) => ['name' => $s->name, 'code' => $s->code])->toArray();
        $topGaps = $this->scoring->topSkillGaps($skillSummaries, $skillMeta, 10);

        $empMeta = $employees->keyBy('id')->map(fn ($e) => ['name' => $e->name])->toArray();
        $lineChart = $this->scoring->individualCapabilityChart($empSummaries, $empMeta);

        // Settings (upskill_target_date from settings or null)
        $upskillDate = Unit::find($unitId)?->upskill_target_date ?? null;

        return response()->json([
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
                'upskill_target_date' => $upskillDate,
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
        ]);
    }
}
