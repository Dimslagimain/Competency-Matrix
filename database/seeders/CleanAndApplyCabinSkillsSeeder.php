<?php

namespace Database\Seeders;

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CleanAndApplyCabinSkillsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Ensure the 7 JKTTNL units exist
        $jkttnlCodes = ['JKTTNL-1', 'JKTTNL-2', 'JKTTNL-3', 'JKTTNL-4', 'JKTTNL-5', 'JKTTNL-6', 'JKTTNL-7'];
        $jkttnlUnitMap = [];

        foreach ($jkttnlCodes as $code) {
            $unit = Unit::firstOrCreate(
                ['code' => $code],
                [
                    'name' => "Line Maintenance {$code}",
                    'parent_id' => null,
                ]
            );
            $jkttnlUnitMap[$code] = $unit;
        }

        $jkttnlUnitIds = array_map(fn ($u) => $u->id, $jkttnlUnitMap);

        // 2. Delete non-JKTTNL units and their non-JKTTNL employees
        $otherUnits = Unit::whereNotIn('code', $jkttnlCodes)->get();
        foreach ($otherUnits as $ou) {
            // Delete employees belonging to other units
            $otherEmps = Employee::where('unit_id', $ou->id)->get();
            foreach ($otherEmps as $oe) {
                Assessment::where('employee_id', $oe->id)->delete();
                $oe->delete();
            }
            DB::table('user_unit_access')->where('unit_id', $ou->id)->delete();
            $ou->delete();
        }

        // 3. Make all Cabin Production skills global (unit_id = null) and delete non-Cabin skills
        Skill::where('code', 'like', 'CP-%')->update(['unit_id' => null]);
        $deletedNonCabinSkills = Skill::where('code', 'not like', 'CP-%')->get();
        foreach ($deletedNonCabinSkills as $ds) {
            Assessment::where('skill_id', $ds->id)->delete();
            $ds->delete();
        }

        $cabinSkills = Skill::where('code', 'like', 'CP-%')->orderBy('sort_order')->get();

        // 4. Load crew data from JSON (from Crew_JKTTNL_1-7.xlsx)
        $jsonPath = database_path('data/crew_jkttnl.json');
        if (! file_exists($jsonPath)) {
            return;
        }

        $crewRecords = json_decode(file_get_contents($jsonPath), true);
        if (! is_array($crewRecords)) {
            return;
        }

        // 5. Ensure all 169 employees exist in their respective JKTTNL units
        $seededEmployees = [];
        foreach ($crewRecords as $rec) {
            $uCode = $rec['unit_code'];
            if (! isset($jkttnlUnitMap[$uCode])) {
                continue;
            }
            $unit = $jkttnlUnitMap[$uCode];

            $emp = Employee::updateOrCreate(
                ['nik' => $rec['nopeg']],
                [
                    'name' => $rec['name'],
                    'job_role' => $rec['role'],
                    'unit_id' => $unit->id,
                    'status' => 'active',
                ]
            );
            $seededEmployees[] = $emp;
        }

        // Delete any employee not in the 169 crew records
        $validNiks = array_column($crewRecords, 'nopeg');
        $orphanedEmps = Employee::whereNotIn('nik', $validNiks)->get();
        foreach ($orphanedEmps as $oe) {
            Assessment::where('employee_id', $oe->id)->delete();
            $oe->delete();
        }

        // 6. Seed assessments for all 169 employees x 406 Cabin Production skills
        // Using chunked inserts for high performance
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        DB::table('assessment_history')->truncate();
        Assessment::truncate();

        $assessmentRows = [];
        $now = now();

        foreach ($seededEmployees as $empIdx => $employee) {
            $roleUpper = strtoupper($employee->job_role);
            $isSenior = str_contains($roleUpper, 'HEAD') || str_contains($roleUpper, 'SENIOR') || str_contains($roleUpper, 'CONTROLLER');
            $isTrainee = str_contains($roleUpper, 'TRAINEE') || str_contains($roleUpper, 'OJT');

            foreach ($cabinSkills as $sIdx => $skill) {
                // Determine target level
                $reqLevel = 3;
                if ($skill->section === 'Knowledge') {
                    $reqLevel = 3;
                } elseif ($skill->task_dimension === 'Inspection') {
                    $reqLevel = 3;
                } elseif ($skill->task_dimension === 'Replacement') {
                    $reqLevel = 3;
                } elseif ($skill->task_dimension === 'Repair') {
                    $reqLevel = 3;
                } elseif ($skill->task_dimension === 'Troubleshooting') {
                    $reqLevel = $isSenior ? 4 : 3;
                }

                // Deterministic variation pattern based on employee index and skill index
                $pattern = ($empIdx * 7 + $sIdx * 3) % 19;
                $isExempt = ($pattern === 0);

                if ($isExempt) {
                    $cur = null;
                    $tar = null;
                } else {
                    if ($isSenior) {
                        $cur = ($pattern % 4 === 0) ? 4 : (($pattern % 3 === 0) ? 3 : 4);
                        $tar = max(3, $reqLevel);
                    } elseif ($isTrainee) {
                        $cur = ($pattern % 3 === 0) ? 2 : 1;
                        $tar = $reqLevel;
                    } else {
                        // Engineer / Technician
                        $cur = ($pattern % 5 === 0) ? 3 : (($pattern % 2 === 0) ? 2 : 3);
                        $tar = $reqLevel;
                    }
                }

                $assessmentRows[] = [
                    'employee_id' => $employee->id,
                    'skill_id' => $skill->id,
                    'current_level' => $cur,
                    'target_level' => $tar,
                    'is_exempt' => $isExempt ? 1 : 0,
                    'updated_at' => $now,
                ];

                if (count($assessmentRows) >= 1000) {
                    Assessment::insert($assessmentRows);
                    $assessmentRows = [];
                }
            }
        }

        if (! empty($assessmentRows)) {
            Assessment::insert($assessmentRows);
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        // 7. Update manager unit access
        $managers = User::where('role', 'manager')->get();
        foreach ($managers as $mgr) {
            $mgr->unitAccess()->sync($jkttnlUnitIds);
        }
    }
}
