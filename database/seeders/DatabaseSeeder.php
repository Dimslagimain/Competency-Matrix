<?php

namespace Database\Seeders;

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\RoleTemplate;
use App\Models\Skill;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Units (3 units per PRD §13)
        $lm = Unit::create(['code' => 'LM', 'name' => 'Line Maintenance']);
        $bm = Unit::create(['code' => 'BM', 'name' => 'Base Maintenance']);
        $cs = Unit::create(['code' => 'CS', 'name' => 'Component Services']);
        $units = [$lm, $bm, $cs];

        // 2. Skills (15 skills across 3 categories per PRD §13)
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

        $skills = [];
        foreach ($skillsData as $sd) {
            // Associated with Line Maintenance (unit_id) or all units
            $skills[] = Skill::create([
                ...$sd,
                'description' => "Prosedur standar GMF untuk {$sd['name']}",
                'unit_id' => $lm->id,
                'is_active' => 1,
            ]);
        }

        // Also duplicate skills for BM and CS so each unit has rich data
        foreach ([$bm, $cs] as $otherUnit) {
            foreach ($skillsData as $sd) {
                Skill::create([
                    ...$sd,
                    'code' => $sd['code'].'-'.$otherUnit->code,
                    'description' => "Prosedur standar GMF untuk {$sd['name']} pada unit {$otherUnit->name}",
                    'unit_id' => $otherUnit->id,
                    'is_active' => 1,
                ]);
            }
        }

        // 3. Employees (40 employees total per PRD §13, realistic Indonesian names)
        $names = [
            'Budi Santoso', 'Agus Setiawan', 'Eko Prasetyo', 'Bambang Hidayat', 'Dedi Kurniawan',
            'Fajar Nugroho', 'Hendra Gunawan', 'Indra Pratama', 'Joko Susilo', 'Rizky Ramadhan',
            'Ahmad Fauzi', 'Aris Munandar', 'Wahyu Wibowo', 'Tri Wahyudi', 'Rudi Hermawan',
            'Surya Saputra', 'Bayu Anggoro', 'Gilang Perkasa', 'Danang Wijaya', 'Dimas Arya',
            'Aditya Pratama', 'Hadi Sucipto', 'Yudi Purnomo', 'Taufik Rahman', 'Siti Rahmawati',
            'Nurul Hidayati', 'Rina Agustina', 'Dewi Lestari', 'Sri Wahyuni', 'Fitri Handayani',
            'Anwar Ibrahim', 'Farhan Maulana', 'Reza Pahlevi', 'Galih Pangestu', 'Ilham Syahputra',
            'Lukman Hakim', 'Mulyadi Siregar', 'Nanang Kosim', 'Panji Gumilang', 'Zaenal Arifin',
        ];

        $roles = [
            'Lead Technician' => 4,
            'Senior Technician' => 3,
            'Aircraft Technician' => 3,
            'Junior Technician' => 2,
        ];

        $employees = [];
        foreach ($names as $idx => $name) {
            $unit = $units[$idx % 3];
            $roleKey = array_keys($roles)[$idx % count($roles)];
            $nik = 'GMF-'.str_pad((string) (1000 + $idx + 1), 5, '0', STR_PAD_LEFT);

            $employees[] = Employee::create([
                'nik' => $nik,
                'name' => $name,
                'job_role' => $roleKey,
                'unit_id' => $unit->id,
                'status' => 'active',
            ]);
        }

        // 4. Role Templates (default target per role)
        foreach ($skills as $skill) {
            foreach ($roles as $roleName => $defaultTarget) {
                RoleTemplate::create([
                    'job_role' => $roleName,
                    'skill_id' => $skill->id,
                    'default_target' => $defaultTarget,
                ]);
            }
        }

        // 5. Assessments (realistic distribution: 1-4, some exempt 10-15%)
        foreach ($employees as $emp) {
            $unitSkills = Skill::where('unit_id', $emp->unit_id)->get();

            foreach ($unitSkills as $sIdx => $skill) {
                // 10% chance of exempt (X)
                $isExempt = ($sIdx % 10 === 7);

                if ($isExempt) {
                    Assessment::create([
                        'employee_id' => $emp->id,
                        'skill_id' => $skill->id,
                        'current_level' => null,
                        'target_level' => null,
                        'is_exempt' => 1,
                        'note' => 'Exempted per job specification',
                        'updated_at' => now(),
                    ]);
                } else {
                    $target = $roles[$emp->job_role] ?? 3;
                    // Realistic current level: 1 to target+1, capped at 4
                    $rand = ($emp->id * 7 + $skill->id * 13) % 100;
                    if ($rand < 20) {
                        $current = 1; // 20% gap
                    } elseif ($rand < 45) {
                        $current = 2; // 25% developing
                    } elseif ($rand < 85) {
                        $current = 3; // 40% capable
                    } else {
                        $current = 4; // 15% expert
                    }

                    Assessment::create([
                        'employee_id' => $emp->id,
                        'skill_id' => $skill->id,
                        'current_level' => $current,
                        'target_level' => $target,
                        'is_exempt' => 0,
                        'note' => null,
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        // 6. Users (Admin, HC, Managers, Employees, Executive per PRD §5)
        $password = Hash::make('password123');

        $admin = User::create([
            'name' => 'Administrator GMF',
            'email' => 'admin@gmf-aeroasia.co.id',
            'password' => $password,
            'role' => 'admin',
        ]);

        $hc = User::create([
            'name' => 'HC Training Officer',
            'email' => 'hc@gmf-aeroasia.co.id',
            'password' => $password,
            'role' => 'hc',
        ]);

        $mgrLm = User::create([
            'name' => 'Manager Line Maintenance',
            'email' => 'manager.lm@gmf-aeroasia.co.id',
            'password' => $password,
            'role' => 'manager',
        ]);
        $mgrLm->unitAccess()->attach($lm->id);

        $mgrBm = User::create([
            'name' => 'Manager Base Maintenance',
            'email' => 'manager.bm@gmf-aeroasia.co.id',
            'password' => $password,
            'role' => 'manager',
        ]);
        $mgrBm->unitAccess()->attach($bm->id);

        $executive = User::create([
            'name' => 'VP Operations (Executive)',
            'email' => 'executive@gmf-aeroasia.co.id',
            'password' => $password,
            'role' => 'executive',
        ]);

        // Link first employee to a viewer user
        User::create([
            'name' => $employees[0]->name,
            'email' => 'budi.santoso@gmf-aeroasia.co.id',
            'password' => $password,
            'role' => 'employee',
            'employee_id' => $employees[0]->id,
        ]);

        $this->call(CabinProductionSeeder::class);
        $this->call(CrewJkttnlSeeder::class);
    }
}
