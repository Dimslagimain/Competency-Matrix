<?php

namespace App\Exports;

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Skill;
use App\Services\ScoringService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class MatrixExport implements FromArray, WithHeadings
{
    public function __construct(
        private readonly int $unitId,
        private readonly ScoringService $scoring = new ScoringService
    ) {}

    public function headings(): array
    {
        $skills = Skill::where(fn ($q) => $q->where('unit_id', $this->unitId)->orWhereNull('unit_id'))->active()->orderBy('sort_order')->get();
        $headers = ['NOPEG', 'Nama Pegawai', 'Role'];
        foreach ($skills as $skill) {
            $headers[] = $skill->name;
        }
        $headers[] = 'Capable Count';
        $headers[] = 'Required Count';
        $headers[] = 'Gap';
        $headers[] = 'Current %';
        $headers[] = 'Target %';

        return $headers;
    }

    public function array(): array
    {
        $employees = Employee::where('unit_id', $this->unitId)->active()->get();
        $skills = Skill::where(fn ($q) => $q->where('unit_id', $this->unitId)->orWhereNull('unit_id'))->active()->orderBy('sort_order')->get();
        $empIds = $employees->pluck('id')->toArray();
        $skillIds = $skills->pluck('id')->toArray();

        $assessments = Assessment::whereIn('employee_id', $empIds)
            ->whereIn('skill_id', $skillIds)
            ->get();

        $map = [];
        foreach ($assessments as $a) {
            $map[$a->employee_id][$a->skill_id] = $a;
        }

        $rows = [];
        foreach ($employees as $emp) {
            $row = [$emp->nik, $emp->name, $emp->job_role];
            $cells = [];

            foreach ($skills as $skill) {
                $a = $map[$emp->id][$skill->id] ?? null;
                $cells[] = [
                    'current_level' => $a?->current_level,
                    'target_level' => $a?->target_level,
                    'is_exempt' => (bool) ($a?->is_exempt ?? false),
                ];

                if ($a?->is_exempt) {
                    $row[] = 'X';
                } elseif ($a && $a->current_level !== null && $a->target_level !== null) {
                    $row[] = "{$a->current_level}>{$a->target_level}";
                } elseif ($a && $a->current_level !== null) {
                    $row[] = "{$a->current_level}>-";
                } else {
                    $row[] = '-';
                }
            }

            $capCount = $this->scoring->countCapable($cells);
            $reqCount = $this->scoring->requiredCapable($cells);
            $gap = $this->scoring->capabilityGap($cells);
            $curPct = round($this->scoring->currentScorePercent($cells) * 100, 2);
            $tarPct = round($this->scoring->targetScorePercent($cells) * 100, 2);

            $row[] = $capCount;
            $row[] = $reqCount;
            $row[] = $gap;
            $row[] = "{$curPct}%";
            $row[] = "{$tarPct}%";

            $rows[] = $row;
        }

        return $rows;
    }
}
