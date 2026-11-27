<?php

namespace App\Services;

/**
 * ScoringService — Single source of truth for all competency calculations.
 *
 * Rules (PRD §8):
 *  - Cells with is_exempt=true are excluded from BOTH numerator and denominator.
 *  - Null cells are treated as unassessed and also excluded from percentages.
 *  - Capable threshold = level >= CAPABLE_THRESHOLD (default 3).
 *  - MAX_LEVEL = 4 (configurable).
 *
 * Verification example (PRD §8):
 *  - Employee with 13 skills, sum(cur)=50 → 50/(4×13)=50/52=96.15%
 *  - Employee with sum(tar)=39 → 39/(4×13)=39/52=75.00%
 */
class ScoringService
{
    public function __construct(
        private readonly int $maxLevel = 4,
        private readonly int $capableThreshold = 3,
    ) {}

    public function getCapableThreshold(): int
    {
        return $this->capableThreshold;
    }

    // -------------------------------------------------------------------------
    // Per-Employee calculations (PRD §8 — column summary right)
    // -------------------------------------------------------------------------

    /**
     * Count skills where current_level >= threshold (non-exempt).
     *
     * @param  array<array{current_level: int|null, target_level: int|null, is_exempt: bool}>  $cells
     */
    public function countCapable(array $cells): int
    {
        $count = 0;
        foreach ($cells as $cell) {
            if ($cell['is_exempt']) {
                continue;
            }
            if (isset($cell['current_level']) && $cell['current_level'] >= $this->capableThreshold) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Count skills where target_level >= threshold (non-exempt).
     */
    public function requiredCapable(array $cells): int
    {
        $count = 0;
        foreach ($cells as $cell) {
            if ($cell['is_exempt']) {
                continue;
            }
            if (isset($cell['target_level']) && $cell['target_level'] >= $this->capableThreshold) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * max(0, requiredCapable - countCapable)
     */
    public function capabilityGap(array $cells): int
    {
        return max(0, $this->requiredCapable($cells) - $this->countCapable($cells));
    }

    /**
     * sum(cur) / (MAX_LEVEL × count_non_exempt_non_null) → 0.0–1.0
     */
    public function currentScorePercent(array $cells): float
    {
        $sum = 0;
        $count = 0;
        foreach ($cells as $cell) {
            if ($cell['is_exempt'] || ! isset($cell['current_level'])) {
                continue;
            }
            $sum += $cell['current_level'];
            $count++;
        }
        if ($count === 0) {
            return 0.0;
        }

        return $sum / ($this->maxLevel * $count);
    }

    /**
     * sum(tar) / (MAX_LEVEL × count_non_exempt_non_null_tar)
     */
    public function targetScorePercent(array $cells): float
    {
        $sum = 0;
        $count = 0;
        foreach ($cells as $cell) {
            if ($cell['is_exempt'] || ! isset($cell['target_level'])) {
                continue;
            }
            $sum += $cell['target_level'];
            $count++;
        }
        if ($count === 0) {
            return 0.0;
        }

        return $sum / ($this->maxLevel * $count);
    }

    // -------------------------------------------------------------------------
    // Per-Skill calculations (PRD §8 — row summary bottom)
    // -------------------------------------------------------------------------

    /**
     * Count employees with current_level >= threshold (non-exempt).
     * Parameter: same shape as above but indexed by employee.
     */
    public function countCapableStaff(array $cells): int
    {
        return $this->countCapable($cells);
    }

    /**
     * Count employees where target_level >= threshold (non-exempt).
     */
    public function requiredStaff(array $cells): int
    {
        return $this->requiredCapable($cells);
    }

    /**
     * max(0, requiredStaff - countCapableStaff)
     */
    public function skillGap(array $cells): int
    {
        return $this->capabilityGap($cells);
    }

    /**
     * sum(cur) / (MAX_LEVEL × count_non_exempt) for a skill column.
     */
    public function currentSkillPercent(array $cells): float
    {
        return $this->currentScorePercent($cells);
    }

    /**
     * sum(tar) / (MAX_LEVEL × count_non_exempt) for a skill column.
     */
    public function targetSkillPercent(array $cells): float
    {
        return $this->targetScorePercent($cells);
    }

    // -------------------------------------------------------------------------
    // Per-Team / Unit calculations (PRD §8)
    // -------------------------------------------------------------------------

    /**
     * Calculate team-level scores from a flat list of all assessment cells.
     *
     * @param  array<array{current_level: int|null, target_level: int|null, is_exempt: bool}>  $allCells
     * @return array{current: float, target: float, donut_gap1: float, donut_gap2: float}
     */
    public function teamScore(array $allCells): array
    {
        $curSum = 0;
        $tarSum = 0;
        $curCount = 0;
        $tarCount = 0;

        foreach ($allCells as $cell) {
            if ($cell['is_exempt']) {
                continue;
            }
            if (isset($cell['current_level'])) {
                $curSum += $cell['current_level'];
                $curCount++;
            }
            if (isset($cell['target_level'])) {
                $tarSum += $cell['target_level'];
                $tarCount++;
            }
        }

        $current = $curCount > 0 ? $curSum / ($this->maxLevel * $curCount) : 0.0;
        $target = $tarCount > 0 ? $tarSum / ($this->maxLevel * $tarCount) : 0.0;

        return [
            'current' => round($current * 100, 2),
            'target' => round($target * 100, 2),
            'donut_gap1' => round(max(0, $target - $current) * 100, 2),
            'donut_gap2' => round(max(0, 1.0 - $target) * 100, 2),
        ];
    }

    /**
     * Build per-employee summary rows.
     *
     * @param  array<int, array<int, array{current_level: int|null, target_level: int|null, is_exempt: bool}>>  $matrix
     *                                                                                                                   Keyed: [employee_id][skill_id] = cell
     * @return array<int, array{count_capable: int, required_capable: int, gap: int, current_pct: float, target_pct: float}>
     */
    public function employeeSummaries(array $matrix): array
    {
        $results = [];
        foreach ($matrix as $employeeId => $cells) {
            $flat = array_values($cells);
            $results[$employeeId] = [
                'count_capable' => $this->countCapable($flat),
                'required_capable' => $this->requiredCapable($flat),
                'gap' => $this->capabilityGap($flat),
                'current_pct' => round($this->currentScorePercent($flat) * 100, 2),
                'target_pct' => round($this->targetScorePercent($flat) * 100, 2),
            ];
        }

        return $results;
    }

    /**
     * Build per-skill summary columns.
     *
     * @param  array<int, array<int, array{current_level: int|null, target_level: int|null, is_exempt: bool}>>  $matrix
     *                                                                                                                   Keyed: [employee_id][skill_id] = cell
     * @return array<int, array{count_capable_staff: int, required_staff: int, gap: int, current_pct: float, target_pct: float}>
     */
    public function skillSummaries(array $matrix): array
    {
        // Pivot: [skill_id] → array of cells
        $bySkill = [];
        foreach ($matrix as $cells) {
            foreach ($cells as $skillId => $cell) {
                $bySkill[$skillId][] = $cell;
            }
        }

        $results = [];
        foreach ($bySkill as $skillId => $cells) {
            $results[$skillId] = [
                'count_capable_staff' => $this->countCapableStaff($cells),
                'required_staff' => $this->requiredStaff($cells),
                'gap' => $this->skillGap($cells),
                'current_pct' => round($this->currentSkillPercent($cells) * 100, 2),
                'target_pct' => round($this->targetSkillPercent($cells) * 100, 2),
            ];
        }

        return $results;
    }

    /**
     * Build top-N skills by gap (descending).
     *
     * @param  array<int, array{gap: int, current_pct: float, target_pct: float}>  $skillSummaries
     * @param  array<int, array{name: string, code: string}>  $skillMeta
     */
    public function topSkillGaps(array $skillSummaries, array $skillMeta, int $limit = 10): array
    {
        $gaps = [];
        foreach ($skillSummaries as $skillId => $summary) {
            if ($summary['gap'] <= 0) {
                continue;
            }
            $gaps[] = [
                'skill_id' => $skillId,
                'skill_name' => $skillMeta[$skillId]['name'] ?? "Skill #{$skillId}",
                'skill_code' => $skillMeta[$skillId]['code'] ?? '',
                'gap' => $summary['gap'],
                'current_pct' => $summary['current_pct'],
                'target_pct' => $summary['target_pct'],
            ];
        }

        usort($gaps, fn ($a, $b) => $b['gap'] <=> $a['gap']);

        return array_slice($gaps, 0, $limit);
    }

    /**
     * Build individual capability data for line chart (sorted descending by target%).
     *
     * @param  array<int, array{current_pct: float, target_pct: float}>  $employeeSummaries
     * @param  array<int, array{name: string}>  $employeeMeta
     */
    public function individualCapabilityChart(array $employeeSummaries, array $employeeMeta): array
    {
        $data = [];
        foreach ($employeeSummaries as $employeeId => $summary) {
            $data[] = [
                'employee_id' => $employeeId,
                'name' => $employeeMeta[$employeeId]['name'] ?? "Employee #{$employeeId}",
                'current_pct' => $summary['current_pct'],
                'target_pct' => $summary['target_pct'],
            ];
        }

        // Sort descending by target_pct (PRD §7.1)
        usort($data, fn ($a, $b) => $b['target_pct'] <=> $a['target_pct']);

        return $data;
    }
}
