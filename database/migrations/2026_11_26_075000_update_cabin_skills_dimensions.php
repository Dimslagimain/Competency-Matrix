<?php

use App\Models\Skill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (Skill::count() === 0) {
            return;
        }

        DB::transaction(function () {
            // 1. Interior Cleaning: Inspection & Perform
            $inteMap = [
                'CP-INTE-01-REP' => ['code' => 'CP-INTE-01-PRF', 'name' => 'Basic Interior Cleaning (Perform)', 'comp' => 'Basic Interior Cleaning'],
                'CP-INTE-02-REP' => ['code' => 'CP-INTE-02-PRF', 'name' => 'Disinfectant (Perform)', 'comp' => 'Disinfectant'],
                'CP-INTE-03-REP' => ['code' => 'CP-INTE-03-PRF', 'name' => 'Disinsection (Perform)', 'comp' => 'Disinsection'],
            ];

            foreach ($inteMap as $oldCode => $info) {
                $skill = Skill::where('code', $oldCode)->first();
                if ($skill) {
                    $skill->update([
                        'code' => $info['code'],
                        'name' => $info['name'],
                        'task_dimension' => 'Perform',
                        'description' => "Pekerjaan Perform pada komponen {$info['comp']} (Section Interior Cleaning)",
                    ]);
                }
            }

            Skill::where('section', 'Interior Cleaning')
                ->whereIn('task_dimension', ['Repair', 'Troubleshooting', 'Replacement'])
                ->delete();

            // 2. Exterior Cleaning: Inspection & Perform
            $exteSkill = Skill::where('code', 'CP-EXTE-01-REP')->first();
            if ($exteSkill) {
                $exteSkill->update([
                    'code' => 'CP-EXTE-01-PRF',
                    'name' => 'Exterior Cleaning (Perform)',
                    'task_dimension' => 'Perform',
                    'description' => 'Pekerjaan Perform pada komponen Exterior Cleaning (Section Exterior Cleaning)',
                ]);
            }

            Skill::where('section', 'Exterior Cleaning')
                ->whereIn('task_dimension', ['Repair', 'Troubleshooting', 'Replacement'])
                ->delete();

            // 3. Emergency Equipment: only Inspection & Replacement
            Skill::where('section', 'Emergency Equipment')
                ->whereIn('task_dimension', ['Repair', 'Troubleshooting'])
                ->delete();

            // 4. Cabin Interior: no Troubleshooting
            Skill::where('section', 'Cabin Interior')
                ->where('task_dimension', 'Troubleshooting')
                ->delete();
        });
    }

    public function down(): void
    {
        // Structural cleanup; rollback not required
    }
};
