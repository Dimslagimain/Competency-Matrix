<?php

namespace Database\Seeders;

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;

class CabinProductionSeeder extends Seeder
{
    public function run(): void
    {
        $excelFile = 'c:/Users/dimas/Competency Matrix/Draft_Cabin_Production_Competency_Matrix.xlsx';

        // 1. Create or retrieve Cabin Production Unit
        $unit = Unit::firstOrCreate(
            ['code' => 'CP'],
            ['name' => 'Cabin Production']
        );

        // 2. Parse Excel components
        $sections = [];
        $knowledgeAreas = [];

        if (file_exists($excelFile)) {
            $spreadsheet = IOFactory::load($excelFile);
            $sheet = $spreadsheet->getSheet(0);

            // Technical sections (rows 31 to 130)
            for ($r = 31; $r <= 130; $r++) {
                $sec = trim((string) $sheet->getCell("A$r")->getValue());
                $comp = trim((string) $sheet->getCell("B$r")->getValue());
                if ($sec && $comp) {
                    $sections[$sec][] = $comp;
                }
            }

            // Knowledge areas (rows 134 to 139)
            for ($r = 134; $r <= 139; $r++) {
                $k = trim((string) $sheet->getCell("A$r")->getValue());
                if ($k) {
                    $knowledgeAreas[] = $k;
                }
            }
        }

        // Fallback if empty
        if (empty($sections)) {
            $sections = [
                'Seat' => ['Seat Cover', 'Backrest Cover', 'Bottom Cover', 'Headrest Cover', 'Seat Cushion', 'Armrest', 'Tray Table', 'Seat Belt', 'Headrest', 'Recline Mechanism'],
                'PSU' => ['Reading Light', 'Passenger Call', 'Gasper', 'Seat Belt Sign'],
                'Galley' => ['Coffee Maker', 'Oven', 'Water Spigot', 'Wine Chiller', 'Air Chiller', 'Beverage Maker'],
            ];
        }

        if (empty($knowledgeAreas)) {
            $knowledgeAreas = ['AMM', 'CMM', 'IPC', 'Tool Control', 'AD / SB', 'EO / EI'];
        }

        $defaultDimensions = [
            'INS' => 'Inspection',
            'REP' => 'Replacement',
            'RPR' => 'Repair',
            'TSH' => 'Troubleshooting',
        ];

        // Custom task dimensions per section according to business specifications:
        // - Interior Cleaning: Inspection, Perform
        // - Exterior Cleaning: Inspection, Perform
        // - Emergency Equipment: Inspection, Replacement
        // - Cabin Interior: Inspection, Replacement, Repair (no Troubleshooting)
        $sectionDimensions = [
            'Interior Cleaning' => [
                'INS' => 'Inspection',
                'PRF' => 'Perform',
            ],
            'Exterior Cleaning' => [
                'INS' => 'Inspection',
                'PRF' => 'Perform',
            ],
            'Emergency Equipment' => [
                'INS' => 'Inspection',
                'REP' => 'Replacement',
            ],
            'Cabin Interior' => [
                'INS' => 'Inspection',
                'REP' => 'Replacement',
                'RPR' => 'Repair',
            ],
        ];

        // 3. Insert Skills
        $createdSkills = [];
        $sortOrder = 1;

        foreach ($sections as $sectionName => $components) {
            $secPrefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $sectionName), 0, 4));
            $dimensions = $sectionDimensions[$sectionName] ?? $defaultDimensions;

            foreach ($components as $idx => $compName) {
                $compNum = str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT);

                foreach ($dimensions as $dimCode => $dimName) {
                    $skillCode = "CP-{$secPrefix}-{$compNum}-{$dimCode}";

                    $createdSkills[] = Skill::updateOrCreate(
                        ['code' => $skillCode],
                        [
                            'name' => "{$compName} ({$dimName})",
                            'category' => $sectionName,
                            'section' => $sectionName,
                            'task_dimension' => $dimName,
                            'description' => "Pekerjaan {$dimName} pada komponen {$compName} (Section {$sectionName})",
                            'unit_id' => $unit->id,
                            'sort_order' => $sortOrder++,
                            'is_active' => 1,
                        ]
                    );
                }
            }
        }

        // Knowledge skills
        foreach ($knowledgeAreas as $kIdx => $kName) {
            $kCode = 'CP-KNOW-'.str_pad((string) ($kIdx + 1), 2, '0', STR_PAD_LEFT);

            $createdSkills[] = Skill::updateOrCreate(
                ['code' => $kCode],
                [
                    'name' => "{$kName} Manual & Procedure",
                    'category' => 'Knowledge',
                    'section' => 'Knowledge',
                    'task_dimension' => 'Knowledge',
                    'description' => "Pemahaman dokumentasi teknis {$kName}",
                    'unit_id' => $unit->id,
                    'sort_order' => $sortOrder++,
                    'is_active' => 1,
                ]
            );
        }

        // 4. Create Cabin Production Employees
        $employeeNames = [
            'Rian Pratama' => 'Cabin Technician',
            'Dwi Cahyono' => 'Lead Cabin Technician',
            'Ilham Ramadhan' => 'Senior Cabin Technician',
            'Bagus Wicaksono' => 'Cabin Technician',
            'Fajar Setiawan' => 'Cabin Technician',
            'Teguh Santoso' => 'Junior Cabin Technician',
            'Bayu Nugraha' => 'Cabin Technician',
            'Doni Hermawan' => 'Senior Cabin Technician',
            'Arif Budiman' => 'Cabin Technician',
            'Wahyu Hidayat' => 'Cabin Technician',
        ];

        $targetByRole = [
            'Lead Cabin Technician' => 4,
            'Senior Cabin Technician' => 3,
            'Cabin Technician' => 3,
            'Junior Cabin Technician' => 2,
        ];

        $employees = [];
        $eIdx = 1;
        foreach ($employeeNames as $name => $role) {
            $nik = 'GMF-CP-'.str_pad((string) (2000 + $eIdx), 5, '0', STR_PAD_LEFT);
            $employees[] = Employee::updateOrCreate(
                ['nik' => $nik],
                [
                    'name' => $name,
                    'job_role' => $role,
                    'unit_id' => $unit->id,
                    'status' => 'active',
                ]
            );
            $eIdx++;
        }

        // 5. Seed Assessments
        // For first employee (Rian Pratama), match Excel row 31 exact values
        $firstEmp = $employees[0];
        $sampleSeatSkills = [
            'Inspection' => 2,
            'Replacement' => 4,
            'Repair' => 3,
            'Troubleshooting' => 2,
        ];

        foreach ($createdSkills as $skill) {
            foreach ($employees as $idx => $emp) {
                $target = $targetByRole[$emp->job_role] ?? 3;

                // Specific match for Rian Pratama on Seat Cover
                if ($emp->id === $firstEmp->id && str_contains($skill->name, 'Seat Cover')) {
                    $dim = $skill->task_dimension;
                    $cur = $sampleSeatSkills[$dim] ?? 3;
                    Assessment::updateOrCreate(
                        ['employee_id' => $emp->id, 'skill_id' => $skill->id],
                        [
                            'current_level' => $cur,
                            'target_level' => $target,
                            'is_exempt' => 0,
                            'note' => 'Verified by Manager (V)',
                            'updated_at' => now(),
                        ]
                    );

                    continue;
                }

                // AMM Knowledge for Rian Pratama
                if ($emp->id === $firstEmp->id && str_contains($skill->name, 'AMM')) {
                    Assessment::updateOrCreate(
                        ['employee_id' => $emp->id, 'skill_id' => $skill->id],
                        [
                            'current_level' => 3,
                            'target_level' => 4,
                            'is_exempt' => 0,
                            'note' => 'Verified by Manager',
                            'updated_at' => now(),
                        ]
                    );

                    continue;
                }

                // Realistic distribution for others
                $pseudoRand = ($emp->id * 17 + $skill->id * 23) % 100;
                $isExempt = ($pseudoRand % 20 === 19);

                if ($isExempt) {
                    Assessment::updateOrCreate(
                        ['employee_id' => $emp->id, 'skill_id' => $skill->id],
                        [
                            'current_level' => null,
                            'target_level' => null,
                            'is_exempt' => 1,
                            'note' => 'Exempted per Fleet Assignment',
                            'updated_at' => now(),
                        ]
                    );
                } else {
                    if ($pseudoRand < 15) {
                        $cur = 0; // 0 None
                    } elseif ($pseudoRand < 35) {
                        $cur = 1; // 1 Basic
                    } elseif ($pseudoRand < 65) {
                        $cur = 2; // 2 Independent
                    } elseif ($pseudoRand < 88) {
                        $cur = 3; // 3 Advanced / Capable
                    } else {
                        $cur = 4; // 4 Expert
                    }

                    Assessment::updateOrCreate(
                        ['employee_id' => $emp->id, 'skill_id' => $skill->id],
                        [
                            'current_level' => $cur,
                            'target_level' => $target,
                            'is_exempt' => 0,
                            'note' => $cur >= 3 ? 'Verified by Manager (V)' : null,
                            'updated_at' => now(),
                        ]
                    );
                }
            }
        }

        // 6. User Manager for Cabin Production
        $mgrCp = User::updateOrCreate(
            ['email' => 'manager.cp@gmf-aeroasia.co.id'],
            [
                'name' => 'Manager Cabin Production',
                'password' => Hash::make('password123'),
                'role' => 'manager',
            ]
        );
        $mgrCp->unitAccess()->syncWithoutDetaching([$unit->id]);

        // Also give Admin & HC access to CP
        $admin = User::where('role', 'admin')->first();
        if ($admin) {
            $admin->unitAccess()->syncWithoutDetaching([$unit->id]);
        }
    }
}
