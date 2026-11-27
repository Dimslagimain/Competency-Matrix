<?php

namespace Database\Seeders;

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class CrewJkttnlSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('data/crew_jkttnl.json');
        if (! file_exists($jsonPath)) {
            return;
        }

        $records = json_decode(file_get_contents($jsonPath), true);
        if (! is_array($records)) {
            return;
        }

        // 1. Units JKTTNL-1 to JKTTNL-7
        $unitCodes = ['JKTTNL-1', 'JKTTNL-2', 'JKTTNL-3', 'JKTTNL-4', 'JKTTNL-5', 'JKTTNL-6', 'JKTTNL-7'];
        $unitMap = [];

        // Parent Line Maintenance if exists
        $lm = Unit::where('code', 'LM')->first();

        foreach ($unitCodes as $code) {
            $unit = Unit::firstOrCreate(
                ['code' => $code],
                [
                    'name' => "Line Maintenance {$code}",
                    'parent_id' => $lm?->id,
                ]
            );
            $unitMap[$code] = $unit;
        }

        // 2. Standard skills for each JKTTNL unit
        $skillsData = [
            ['code' => 'SK-A01', 'name' => 'Aircraft Pre-flight Inspection', 'category' => 'Airframe', 'sort_order' => 1],
            ['code' => 'SK-A02', 'name' => 'Hydraulic System Overhaul', 'category' => 'Airframe', 'sort_order' => 2],
            ['code' => 'SK-A03', 'name' => 'Landing Gear Rigging & Servicing', 'category' => 'Airframe', 'sort_order' => 3],
            ['code' => 'SK-A04', 'name' => 'Composite Structure Repair', 'category' => 'Airframe', 'sort_order' => 4],
            ['code' => 'SK-P01', 'name' => 'CFM56 Engine Boroscope Inspection', 'category' => 'Powerplant', 'sort_order' => 5],
            ['code' => 'SK-P02', 'name' => 'Engine Fuel Control Troubleshooting', 'category' => 'Powerplant', 'sort_order' => 6],
            ['code' => 'SK-P03', 'name' => 'APU Removal & Installation', 'category' => 'Powerplant', 'sort_order' => 7],
            ['code' => 'SK-E01', 'name' => 'Avionics EFIS & Flight Control Debug', 'category' => 'Avionics', 'sort_order' => 8],
            ['code' => 'SK-E02', 'name' => 'Weather Radar Calibration', 'category' => 'Avionics', 'sort_order' => 9],
            ['code' => 'SK-E03', 'name' => 'Wiring Harness & EWIS Standards', 'category' => 'Avionics', 'sort_order' => 10],
            ['code' => 'SK-N01', 'name' => 'NDT Eddy Current Level 2', 'category' => 'Inspection', 'sort_order' => 11],
            ['code' => 'SK-N02', 'name' => 'NDT Ultrasonic Weld Testing', 'category' => 'Inspection', 'sort_order' => 12],
            ['code' => 'SK-S01', 'name' => 'Human Factors & Safety Management', 'category' => 'Safety & Quality', 'sort_order' => 13],
            ['code' => 'SK-S02', 'name' => 'CASR 145 Regulatory Compliance', 'category' => 'Safety & Quality', 'sort_order' => 14],
            ['code' => 'SK-S03', 'name' => 'Emergency Response Protocol', 'category' => 'Safety & Quality', 'sort_order' => 15],
        ];

        $unitSkills = [];
        foreach ($unitMap as $code => $unit) {
            $unitSkills[$code] = [];
            foreach ($skillsData as $sd) {
                $skill = Skill::firstOrCreate(
                    [
                        'code' => $sd['code'].'-'.$code,
                        'unit_id' => $unit->id,
                    ],
                    [
                        'name' => $sd['name'],
                        'category' => $sd['category'],
                        'sort_order' => $sd['sort_order'],
                        'description' => "Prosedur standar GMF untuk {$sd['name']} pada unit {$unit->name}",
                        'is_active' => 1,
                    ]
                );
                $unitSkills[$code][] = $skill;
            }
        }

        // 3. Create employees and assessments
        foreach ($records as $idx => $rec) {
            $uCode = $rec['unit_code'];
            if (! isset($unitMap[$uCode])) {
                continue;
            }

            $unit = $unitMap[$uCode];
            $employee = Employee::updateOrCreate(
                ['nik' => $rec['nopeg'] ?? $rec['nik']],
                [
                    'name' => $rec['name'],
                    'job_role' => $rec['role'],
                    'unit_id' => $unit->id,
                    'status' => 'active',
                ]
            );

            // Determine proficiency level based on role seniority
            $roleUpper = strtoupper($rec['role']);
            $isSenior = str_contains($roleUpper, 'HEAD') || str_contains($roleUpper, 'SENIOR') || str_contains($roleUpper, 'CONTROLLER');
            $isTrainee = str_contains($roleUpper, 'TRAINEE') || str_contains($roleUpper, 'OJT');

            foreach ($unitSkills[$uCode] as $sIdx => $skill) {
                if ($isSenior) {
                    $cur = ($sIdx % 4 === 0) ? 4 : (($sIdx % 3 === 0) ? 3 : 4);
                    $tar = 4;
                } elseif ($isTrainee) {
                    $cur = ($sIdx % 3 === 0) ? 2 : 1;
                    $tar = 2;
                } else {
                    $cur = ($sIdx % 5 === 0) ? 3 : (($sIdx % 2 === 0) ? 2 : 3);
                    $tar = 3;
                }

                // Deterministic variation using employee index
                $variation = ($idx + $sIdx) % 7;
                if ($variation === 0 && ! $isSenior) {
                    $cur = max(1, $cur - 1);
                } elseif ($variation === 6) {
                    $cur = min(4, $cur + 1);
                }

                Assessment::updateOrCreate(
                    [
                        'employee_id' => $employee->id,
                        'skill_id' => $skill->id,
                    ],
                    [
                        'current_level' => $cur,
                        'target_level' => $tar,
                        'is_exempt' => 0,
                    ]
                );
            }
        }
    }
}
