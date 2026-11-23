<?php

namespace Tests\Unit;

use App\Services\ScoringService;
use PHPUnit\Framework\TestCase;

class ScoringServiceTest extends TestCase
{
    private ScoringService $scoring;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scoring = new ScoringService(maxLevel: 4, capableThreshold: 3);
    }

    /**
     * PRD §8 Verification Example — MUST PASS
     * Employee with 13 skills, sum(cur)=50 → 50/(4×13) = 50/52 = 96.15%
     */
    public function test_prd_verification_employee_with_13_skills_sum_cur_50(): void
    {
        $cells = [];
        $levels = [4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 2]; // sum = 50, count = 13
        foreach ($levels as $level) {
            $cells[] = ['current_level' => $level, 'target_level' => 3, 'is_exempt' => false];
        }

        $pct = $this->scoring->currentScorePercent($cells);
        $this->assertEquals(96.15, round($pct * 100, 2));
    }

    /**
     * PRD §8 Verification Example — MUST PASS
     * Employee with target sum = 39 → 39/(4×13) = 39/52 = 75.00%
     */
    public function test_prd_verification_employee_with_target_sum_39(): void
    {
        $cells = [];
        $targets = array_fill(0, 13, 3); // 13 * 3 = 39, 39 / 52 = 0.75
        foreach ($targets as $target) {
            $cells[] = ['current_level' => 2, 'target_level' => $target, 'is_exempt' => false];
        }

        $pct = $this->scoring->targetScorePercent($cells);
        $this->assertEquals(75.0, round($pct * 100, 2));
    }

    public function test_exempt_cells_do_not_affect_current_score_numerator(): void
    {
        $cells = [
            ['current_level' => 4, 'target_level' => 4, 'is_exempt' => false],
            ['current_level' => 4, 'target_level' => 4, 'is_exempt' => true], // exempt
        ];
        $this->assertEquals(1.0, $this->scoring->currentScorePercent($cells));
    }

    public function test_exempt_cells_do_not_affect_target_score_denominator(): void
    {
        $cells = [
            ['current_level' => 2, 'target_level' => 3, 'is_exempt' => false],
            ['current_level' => 1, 'target_level' => 4, 'is_exempt' => true], // exempt
        ];
        $this->assertEquals(0.75, $this->scoring->targetScorePercent($cells));
    }

    public function test_all_exempt_cells_return_zero_score(): void
    {
        $cells = [
            ['current_level' => 4, 'target_level' => 4, 'is_exempt' => true],
            ['current_level' => 3, 'target_level' => 4, 'is_exempt' => true],
        ];
        $this->assertEquals(0.0, $this->scoring->currentScorePercent($cells));
        $this->assertEquals(0.0, $this->scoring->targetScorePercent($cells));
    }

    public function test_exempt_cells_not_counted_in_count_capable(): void
    {
        $cells = [
            ['current_level' => 4, 'target_level' => 4, 'is_exempt' => true],  // exempt, level 4
            ['current_level' => 2, 'target_level' => 3, 'is_exempt' => false], // not capable
        ];
        $this->assertEquals(0, $this->scoring->countCapable($cells));
    }

    public function test_capability_gap_is_max_zero_required_minus_capable(): void
    {
        $cells = [
            ['current_level' => 2, 'target_level' => 3, 'is_exempt' => false], // gap
            ['current_level' => 3, 'target_level' => 3, 'is_exempt' => false], // capable
            ['current_level' => 1, 'target_level' => 4, 'is_exempt' => false], // gap
            ['current_level' => 4, 'target_level' => 3, 'is_exempt' => false], // capable
        ];
        // capable = 2, required = 4 → gap = 2
        $this->assertEquals(2, $this->scoring->capabilityGap($cells));
    }

    public function test_donut_segments_sum_to_100_percent(): void
    {
        $cells = [
            ['current_level' => 2, 'target_level' => 3, 'is_exempt' => false],
            ['current_level' => 3, 'target_level' => 4, 'is_exempt' => false],
            ['current_level' => 4, 'target_level' => 4, 'is_exempt' => false],
        ];
        $result = $this->scoring->teamScore($cells);
        $total = $result['current'] + $result['donut_gap1'] + $result['donut_gap2'];
        $this->assertEquals(100.0, round($total, 1));
    }

    public function test_top_skill_gaps_ordered_descending(): void
    {
        $skillSummaries = [
            1 => ['gap' => 3, 'current_pct' => 50.0, 'target_pct' => 75.0],
            2 => ['gap' => 7, 'current_pct' => 30.0, 'target_pct' => 80.0],
            3 => ['gap' => 0, 'current_pct' => 90.0, 'target_pct' => 90.0],
            4 => ['gap' => 5, 'current_pct' => 40.0, 'target_pct' => 70.0],
        ];
        $skillMeta = [
            1 => ['name' => 'Skill A', 'code' => 'SKA'],
            2 => ['name' => 'Skill B', 'code' => 'SKB'],
            3 => ['name' => 'Skill C', 'code' => 'SKC'],
            4 => ['name' => 'Skill D', 'code' => 'SKD'],
        ];
        $top = $this->scoring->topSkillGaps($skillSummaries, $skillMeta, 2);

        $this->assertCount(2, $top);
        $this->assertEquals(2, $top[0]['skill_id']); // gap=7
        $this->assertEquals(4, $top[1]['skill_id']); // gap=5
    }

    public function test_top_skill_gaps_excludes_zero_gap(): void
    {
        $skillSummaries = [
            1 => ['gap' => 0, 'current_pct' => 90.0, 'target_pct' => 90.0],
        ];
        $top = $this->scoring->topSkillGaps($skillSummaries, [], 10);
        $this->assertCount(0, $top);
    }
}
