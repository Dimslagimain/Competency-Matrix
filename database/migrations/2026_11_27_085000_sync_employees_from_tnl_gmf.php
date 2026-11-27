<?php

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Unit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (Employee::count() === 0 || ! Unit::where('code', 'like', 'JKTTNL-%')->exists()) {
            return;
        }

        $jsonPath = database_path('data/crew_jkttnl.json');
        if (! file_exists($jsonPath)) {
            return;
        }

        $records = json_decode(file_get_contents($jsonPath), true);
        if (! is_array($records) || empty($records)) {
            return;
        }

        DB::transaction(function () use ($records) {
            $unitMap = Unit::pluck('id', 'code')->toArray();
            $validNiks = [];

            foreach ($records as $rec) {
                $nik = trim((string) ($rec['nopeg'] ?? ''));
                $unitCode = trim((string) ($rec['unit_code'] ?? ''));
                if ($nik === '' || ! isset($unitMap[$unitCode])) {
                    continue;
                }

                $validNiks[] = $nik;

                Employee::updateOrCreate(
                    ['nik' => $nik],
                    [
                        'name' => trim((string) ($rec['name'] ?? $nik)),
                        'job_role' => trim((string) ($rec['role'] ?? 'AIRCRAFT CABIN ENGINEER')),
                        'unit_id' => $unitMap[$unitCode],
                        'status' => 'active',
                    ]
                );
            }

            // Remove employees that are not in the authoritative TNL - GMF.xlsx list
            if (! empty($validNiks)) {
                $orphaned = Employee::whereNotIn('nik', $validNiks)->get();
                foreach ($orphaned as $emp) {
                    Assessment::where('employee_id', $emp->id)->delete();
                    $emp->delete();
                }
            }
        });
    }

    public function down(): void
    {
        // Data sync migration; rollback intentionally left as no-op
    }
};
