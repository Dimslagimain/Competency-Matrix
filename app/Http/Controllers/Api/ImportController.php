<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentHistory;
use App\Models\Employee;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ImportController extends Controller
{
    /**
     * POST /api/import/preview
     * Expects JSON { rows: [ { nik, skill_code, current_level, target_level, is_exempt, note } ] }
     */
    public function preview(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC() && ! $user->isManager()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'rows' => 'required|array|min:1',
            'rows.*.nik' => 'required|string',
            'rows.*.skill_code' => 'required|string',
            'rows.*.current_level' => 'nullable',
            'rows.*.target_level' => 'nullable',
            'rows.*.is_exempt' => 'nullable',
            'rows.*.note' => 'nullable|string',
        ]);

        $results = [];
        $validCount = 0;
        $invalidCount = 0;

        foreach ($validated['rows'] as $idx => $row) {
            $errors = [];
            $emp = Employee::where('nik', $row['nik'])->first();
            if (! $emp) {
                $errors[] = "Pegawai dengan NIK {$row['nik']} tidak ditemukan";
            }

            $skill = Skill::where('code', $row['skill_code'])->first();
            if (! $skill) {
                $errors[] = "Skill dengan kode {$row['skill_code']} tidak ditemukan";
            }

            // Validate levels (must be 1-4, 'X', or null)
            $cur = $row['current_level'];
            $tar = $row['target_level'];
            $isExempt = false;

            if (strtoupper((string) $cur) === 'X' || strtoupper((string) $tar) === 'X' || ! empty($row['is_exempt'])) {
                $isExempt = true;
                $cur = null;
                $tar = null;
            } else {
                if ($cur !== null && $cur !== '') {
                    $curInt = filter_var($cur, FILTER_VALIDATE_INT);
                    if ($curInt === false || $curInt < 1 || $curInt > 4) {
                        $errors[] = "Current level '{$cur}' tidak valid (harus 1-4 atau X)";
                    } else {
                        $cur = $curInt;
                    }
                } else {
                    $cur = null;
                }

                if ($tar !== null && $tar !== '') {
                    $tarInt = filter_var($tar, FILTER_VALIDATE_INT);
                    if ($tarInt === false || $tarInt < 1 || $tarInt > 4) {
                        $errors[] = "Target level '{$tar}' tidak valid (harus 1-4 atau X)";
                    } else {
                        $tar = $tarInt;
                    }
                } else {
                    $tar = null;
                }
            }

            $isValid = empty($errors);
            if ($isValid) {
                $validCount++;
            } else {
                $invalidCount++;
            }

            $results[] = [
                'row_index' => $idx + 1,
                'nik' => $row['nik'],
                'employee_name' => $emp?->name,
                'skill_code' => $row['skill_code'],
                'skill_name' => $skill?->name,
                'current_level' => $cur,
                'target_level' => $tar,
                'is_exempt' => $isExempt,
                'note' => $row['note'] ?? null,
                'is_valid' => $isValid,
                'errors' => $errors,
                'employee_id' => $emp?->id,
                'skill_id' => $skill?->id,
            ];
        }

        return response()->json([
            'total_rows' => count($validated['rows']),
            'valid_count' => $validCount,
            'invalid_count' => $invalidCount,
            'rows' => $results,
        ]);
    }

    /**
     * POST /api/import/commit
     * Only commits valid rows
     */
    public function commit(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC() && ! $user->isManager()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'rows' => 'required|array|min:1',
            'rows.*.employee_id' => 'required|exists:employees,id',
            'rows.*.skill_id' => 'required|exists:skills,id',
            'rows.*.current_level' => 'nullable|integer|between:1,4',
            'rows.*.target_level' => 'nullable|integer|between:1,4',
            'rows.*.is_exempt' => 'nullable|boolean',
            'rows.*.note' => 'nullable|string',
        ]);

        $committed = 0;

        DB::transaction(function () use ($validated, $user, &$committed) {
            foreach ($validated['rows'] as $row) {
                $assessment = Assessment::firstOrNew([
                    'employee_id' => $row['employee_id'],
                    'skill_id' => $row['skill_id'],
                ]);

                $oldCurrent = $assessment->current_level;
                $oldTarget = $assessment->target_level;

                $assessment->current_level = $row['current_level'] ?? null;
                $assessment->target_level = $row['target_level'] ?? null;
                $assessment->is_exempt = ! empty($row['is_exempt']);
                $assessment->note = $row['note'] ?? null;
                $assessment->updated_by = $user->id;
                $assessment->updated_at = now();
                $assessment->save();

                AssessmentHistory::create([
                    'assessment_id' => $assessment->id,
                    'old_current' => $oldCurrent,
                    'new_current' => $assessment->current_level,
                    'old_target' => $oldTarget,
                    'new_target' => $assessment->target_level,
                    'changed_by' => $user->id,
                    'changed_at' => now(),
                    'reason' => 'Excel/CSV Import',
                ]);

                $committed++;
            }
        });

        return response()->json([
            'message' => "Berhasil mengimpor {$committed} data asesmen.",
            'committed_count' => $committed,
        ]);
    }
}
