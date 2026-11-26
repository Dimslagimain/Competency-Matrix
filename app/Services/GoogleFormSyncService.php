<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentHistory;
use App\Models\Employee;
use App\Models\Skill;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleFormSyncService
{
    public const DEFAULT_SHEET_URL = 'https://docs.google.com/spreadsheets/d/e/2PACX-1vQeN6MRwZCJOOZJcmXRrI09FNCZ1f4e9_nRjA2dgfw5f3ohOFNJTFsEZxF0xQcBReVVlZO3ABdNCTuK/pub?output=csv';

    /**
     * Normalize Google Sheet URL to direct CSV export format.
     */
    public function normalizeToCsvUrl(string $url): string
    {
        $url = trim($url);

        // Handle "Publish to the web" URLs: .../spreadsheets/d/e/2PACX-.../pub?output=csv or /pubhtml
        if (str_contains($url, '/spreadsheets/d/e/')) {
            $url = str_replace('/pubhtml', '/pub', $url);
            if (! str_contains($url, 'output=csv')) {
                $separator = str_contains($url, '?') ? '&' : '?';

                return $url.$separator.'output=csv';
            }

            return $url;
        }

        // Handle standard Google Sheet share URLs: .../spreadsheets/d/{id}/edit
        if (preg_match('/\/spreadsheets\/d\/([a-zA-Z0-9-_]+)/', $url, $matches)) {
            $spreadsheetId = $matches[1];
            // Extract gid only if explicitly present
            if (preg_match('/[#&?]gid=([0-9]+)/', $url, $gidMatches)) {
                $gid = $gidMatches[1];

                return "https://docs.google.com/spreadsheets/d/{$spreadsheetId}/export?format=csv&gid={$gid}";
            }

            return "https://docs.google.com/spreadsheets/d/{$spreadsheetId}/export?format=csv";
        }

        return $url;
    }

    /**
     * Synchronize competencies from Google Sheet.
     *
     * @param  int|string|null  $changedBy
     */
    public function sync(?string $sheetUrl = null, $changedBy = null): array
    {
        $sheetUrl = $sheetUrl ?: self::DEFAULT_SHEET_URL;
        $csvUrl = $this->normalizeToCsvUrl($sheetUrl);

        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                ])
                ->get($csvUrl);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'message' => "Gagal mengunduh Google Sheet (HTTP Status: {$response->status()}). Pastikan link dapat diakses publik (Anyone with the link).",
                ];
            }

            $csvContent = $response->body();
        } catch (\Throwable $e) {
            Log::error('GoogleFormSyncService download error: '.$e->getMessage());

            return [
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghubungi Google Sheet: '.$e->getMessage(),
            ];
        }

        $lines = preg_split("/\r\n|\n|\r/", trim($csvContent));
        if (empty($lines)) {
            return [
                'success' => false,
                'message' => 'File CSV Google Sheet kosong.',
            ];
        }

        $headerRow = str_getcsv(array_shift($lines));
        if (empty($headerRow)) {
            return [
                'success' => false,
                'message' => 'Header baris pertama tidak valid.',
            ];
        }

        // 1. Identify columns
        $empIdCol = null;
        $empNameCol = null;
        $timestampCol = null;
        $fleetTypeCol = null;

        foreach ($headerRow as $idx => $colName) {
            $c = strtolower(trim($colName));
            if ($empIdCol === null && (str_contains($c, 'employee id') || str_contains($c, 'nopeg') || str_contains($c, 'nik'))) {
                $empIdCol = $idx;
            } elseif ($empNameCol === null && (str_contains($c, 'employee name') || str_contains($c, 'nama pegawai') || $c === 'nama')) {
                $empNameCol = $idx;
            } elseif ($timestampCol === null && str_contains($c, 'timestamp')) {
                $timestampCol = $idx;
            } elseif ($fleetTypeCol === null && (str_contains($c, 'fleet type') || $c === 'fleet_type' || $c === 'fleet')) {
                $fleetTypeCol = $idx;
            }
        }

        if ($empIdCol === null) {
            return [
                'success' => false,
                'message' => 'Kolom "Employee ID" / "Nopeg" tidak ditemukan pada header Google Sheet.',
            ];
        }

        // 2. Build skill mapping dictionary
        $allSkills = Skill::all();
        $skillsByName = [];
        $skillsBySecDimComp = [];

        foreach ($allSkills as $skill) {
            $nameKey = strtolower(trim($skill->name));
            $skillsByName[$nameKey] = $skill;

            $secKey = strtolower(trim($skill->section ?? ''));
            $dimKey = strtolower(trim($skill->task_dimension ?? ''));
            $compKey = strtolower(trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $skill->name)));
            $skillsBySecDimComp["{$secKey}|||{$dimKey}|||{$compKey}"] = $skill;
        }

        $colToSkillMap = [];
        $unmappedHeaders = [];

        // Special aliases for knowledge area
        $knowledgeMap = [
            'amm' => 'amm manual & procedure',
            'cmm' => 'cmm manual & procedure',
            'ipc' => 'ipc manual & procedure',
            'tool control' => 'tool control manual & procedure',
            'ad / sb' => 'ad / sb manual & procedure',
            'ad/sb' => 'ad / sb manual & procedure',
            'eo / ei' => 'eo / ei manual & procedure',
            'eo/ei' => 'eo / ei manual & procedure',
        ];

        foreach ($headerRow as $idx => $header) {
            $header = trim($header);
            if ($idx === $empIdCol || $idx === $empNameCol || $idx === $timestampCol) {
                continue;
            }

            // Skip known metadata columns
            $lowerH = strtolower($header);
            if (in_array($lowerH, ['position', 'unit', 'manager', 'date', 'fleet type', 'email address'], true)) {
                continue;
            }

            if (preg_match('/^(.*?)\s*-\s*(.*?)\s*\[(.*?)\]$/', $header, $matches)) {
                $sec = strtolower(trim($matches[1]));
                $dim = strtolower(trim($matches[2]));
                $comp = strtolower(trim($matches[3]));

                $skill = null;

                // Check knowledge area first
                if (str_contains($sec, 'knowledge') && isset($knowledgeMap[$comp])) {
                    $targetName = $knowledgeMap[$comp];
                    $skill = $skillsByName[$targetName] ?? null;
                }

                if (! $skill) {
                    $normDim = $dim === 'perform' ? 'inspection' : $dim;
                    $compositeKey = "{$sec}|||{$normDim}|||{$comp}";
                    $candName = strtolower("{$comp} ({$normDim})");

                    // Priority 1: Exact match by Section + Dimension + Component
                    // Prevents cross-section collisions (e.g. Lighting vs Lavatory sharing Ceiling Light)
                    if (isset($skillsBySecDimComp[$compositeKey])) {
                        $skill = $skillsBySecDimComp[$compositeKey];
                    } elseif (isset($skillsByName[$candName])) {
                        $skill = $skillsByName[$candName];
                    }
                }

                if ($skill) {
                    $colToSkillMap[$idx] = $skill->id;
                } else {
                    $unmappedHeaders[] = $header;
                }
            }
        }

        // 3. Process data rows
        $totalRows = 0;
        $matchedCount = 0;
        $skippedCount = 0;
        $updatedAssessmentsCount = 0;
        $matchedEmployees = [];
        $skippedEmployees = [];

        $now = now();
        $userId = is_numeric($changedBy) ? (int) $changedBy : null;

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $row = str_getcsv($line);
            if (empty($row) || ! isset($row[$empIdCol])) {
                continue;
            }

            $rawNopeg = trim($row[$empIdCol]);
            if ($rawNopeg === '') {
                continue;
            }

            $totalRows++;
            $rowName = isset($empNameCol) && isset($row[$empNameCol]) ? trim($row[$empNameCol]) : '-';

            // CRITICAL RULE: Check if employee exists in database by NIK / Nopeg
            $employee = Employee::where('nik', $rawNopeg)->first();

            if (! $employee) {
                // RULE: If Nopeg NOT in database -> SKIP COMPLETELY!
                $skippedCount++;
                $skippedEmployees[] = [
                    'nik' => $rawNopeg,
                    'name' => $rowName,
                    'reason' => 'Nopeg tidak terdaftar di database',
                ];

                continue;
            }

            // Employee found!
            $matchedCount++;
            $empUpdatedSkills = 0;

            // Update fleet_type if provided in Google Sheet
            if ($fleetTypeCol !== null && isset($row[$fleetTypeCol])) {
                $rawFleetType = trim($row[$fleetTypeCol]);
                if ($rawFleetType !== '' && $rawFleetType !== '-') {
                    $incomingFleets = array_values(array_filter(array_map('trim', preg_split('/[,;\/]+/', $rawFleetType))));
                    $existingFleets = array_values(array_filter(array_map('trim', preg_split('/[,;\/]+/', (string) ($employee->fleet_type ?? '')))));
                    $existingLower = array_map('strtolower', $existingFleets);

                    $changedFleet = false;
                    foreach ($incomingFleets as $ft) {
                        if (! in_array(strtolower($ft), $existingLower, true)) {
                            $existingFleets[] = $ft;
                            $existingLower[] = strtolower($ft);
                            $changedFleet = true;
                        }
                    }

                    if ($changedFleet) {
                        $employee->fleet_type = implode(', ', $existingFleets);
                        $employee->save();
                    }
                }
            }

            // Determine the fleet type for this row's assessments
            $rowFleetType = null;
            if ($fleetTypeCol !== null && isset($row[$fleetTypeCol])) {
                $rawFt = trim($row[$fleetTypeCol]);
                if ($rawFt !== '' && $rawFt !== '-') {
                    // If the row has a single fleet type, use it directly.
                    // If comma-separated (e.g. "B737, A330"), use the first one
                    // as the assessment context for this form submission.
                    $ftParts = array_values(array_filter(array_map('trim', preg_split('/[,;\/]+/', $rawFt))));
                    $rowFleetType = ! empty($ftParts) ? $this->normalizeFleetToken($ftParts[0]) : null;
                }
            }

            foreach ($colToSkillMap as $colIdx => $skillId) {
                if (! isset($row[$colIdx])) {
                    continue;
                }

                $cellVal = trim($row[$colIdx]);
                if ($cellVal === '' || $cellVal === '-') {
                    continue;
                }

                // Parse 0..4 level from string (e.g. "3 - Advanced" -> 3, "0 - None" -> 0)
                if (preg_match('/^([0-4])/', $cellVal, $valMatches)) {
                    $newLevel = (int) $valMatches[1];

                    $assessment = Assessment::firstOrNew([
                        'employee_id' => $employee->id,
                        'skill_id' => $skillId,
                        'fleet_type' => $rowFleetType,
                    ]);

                    $oldLevel = $assessment->exists ? $assessment->current_level : null;

                    if ($oldLevel !== $newLevel) {
                        $assessment->current_level = $newLevel;
                        $assessment->updated_by = $userId;
                        $assessment->save();

                        // Log history if level changed
                        AssessmentHistory::create([
                            'assessment_id' => $assessment->id,
                            'old_current' => $oldLevel,
                            'new_current' => $newLevel,
                            'old_target' => $assessment->target_level,
                            'new_target' => $assessment->target_level,
                            'changed_by' => $userId,
                            'changed_at' => $now,
                            'reason' => 'Sinkronisasi Google Form',
                        ]);

                        $updatedAssessmentsCount++;
                        $empUpdatedSkills++;
                    }
                }
            }

            $matchedEmployees[] = [
                'nik' => $employee->nik,
                'name' => $employee->name,
                'updated_skills' => $empUpdatedSkills,
            ];
        }

        return [
            'success' => true,
            'message' => "Sinkronisasi selesai. {$matchedCount} pegawai diperbarui ({$updatedAssessmentsCount} nilai), {$skippedCount} pegawai dilewati karena tidak terdaftar.",
            'total_rows' => $totalRows,
            'matched_count' => $matchedCount,
            'skipped_count' => $skippedCount,
            'updated_assessments_count' => $updatedAssessmentsCount,
            'mapped_skills_count' => count($colToSkillMap),
            'unmapped_skills_count' => count($unmappedHeaders),
            'matched_employees' => $matchedEmployees,
            'skipped_employees' => $skippedEmployees,
        ];
    }

    /**
     * Normalize a fleet type token: strip leading 'B' from Boeing codes, uppercase.
     */
    private function normalizeFleetToken(string $token): string
    {
        $t = strtoupper(trim($token));

        return (string) preg_replace('/^B(?=\d)/', '', $t);
    }
}
