<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentHistory;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use App\Support\AppSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class GoogleFormSyncService
{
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
        $explicitUrl = trim((string) $sheetUrl);
        $resolvedUrl = $explicitUrl !== ''
            ? $explicitUrl
            : AppSettings::googleSheetUrl();

        if ($resolvedUrl === '') {
            return [
                'success' => false,
                'message' => 'Link CSV Google Spreadsheet belum diatur. Silakan atur link CSV di halaman Pengaturan terlebih dahulu.',
            ];
        }

        if ($explicitUrl !== '') {
            $this->saveSheetUrl($explicitUrl);
        }

        $csvUrl = $this->normalizeToCsvUrl($resolvedUrl);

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

        Cache::put('google_sheet_last_checked_at', now()->timestamp, 3600);
        Cache::put('google_sheet_last_hash', hash('sha256', $csvContent), 86400);

        return $this->syncCsvContent($csvContent, $changedBy);
    }

    /**
     * Automatically check and sync spreadsheet only when its content/headers changed.
     *
     * @param  int|string|null  $changedBy
     */
    public function syncIfChanged(?string $sheetUrl = null, $changedBy = null, int $cooldownSeconds = 60): array
    {
        $lastChecked = (int) Cache::get('google_sheet_last_checked_at', 0);
        if ($cooldownSeconds > 0 && (now()->timestamp - $lastChecked) < $cooldownSeconds) {
            return [
                'success' => true,
                'changed' => false,
                'skipped_check' => true,
            ];
        }

        $resolvedUrl = trim((string) $sheetUrl) ?: AppSettings::googleSheetUrl();
        if ($resolvedUrl === '') {
            return [
                'success' => false,
                'changed' => false,
                'skipped_check' => true,
                'message' => 'Link CSV Google Spreadsheet belum diatur.',
            ];
        }

        $csvUrl = $this->normalizeToCsvUrl($resolvedUrl);

        try {
            $response = Http::timeout(12)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                ])
                ->get($csvUrl);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'changed' => false,
                    'message' => "HTTP {$response->status()}",
                ];
            }

            $csvContent = $response->body();
        } catch (\Throwable $e) {
            Log::warning('GoogleFormSyncService auto-check error: '.$e->getMessage());

            return [
                'success' => false,
                'changed' => false,
                'message' => $e->getMessage(),
            ];
        }

        Cache::put('google_sheet_last_checked_at', now()->timestamp, 3600);

        $newHash = hash('sha256', $csvContent);
        $oldHash = (string) Cache::get('google_sheet_last_hash', '');
        if ($oldHash !== '' && hash_equals($oldHash, $newHash)) {
            return [
                'success' => true,
                'changed' => false,
                'skipped_check' => false,
            ];
        }

        $result = $this->syncCsvContent($csvContent, $changedBy);
        if (! empty($result['success'])) {
            Cache::put('google_sheet_last_hash', $newHash, 86400);
        }

        return array_merge($result, [
            'changed' => true,
            'skipped_check' => false,
        ]);
    }

    private function saveSheetUrl(string $url): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }

            DB::table('settings')->updateOrInsert(
                ['setting_key' => 'google_sheet_url'],
                ['setting_value' => json_encode($url), 'updated_at' => now()]
            );
        } catch (\Throwable) {
            // Ignore settings persistence errors
        }
    }

    /**
     * Parse and synchronize raw CSV content dynamically from its headers and rows.
     *
     * @param  int|string|null  $changedBy
     */
    public function syncCsvContent(string $csvContent, $changedBy = null): array
    {

        $rows = $this->parseCsvRows($csvContent);
        if (empty($rows)) {
            return [
                'success' => false,
                'message' => 'File CSV Google Sheet kosong.',
            ];
        }

        $headerRow = array_shift($rows);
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
        $positionCol = null;
        $unitCol = null;
        $managerCol = null;
        $assessmentDateCol = null;
        $currentLicenseCol = null;
        $targetLicenseCol = null;
        $careerInterestCol = null;
        $remarksCols = [];
        $whatsappCol = null;
        $sectionNoteCols = [];

        foreach ($headerRow as $idx => $colName) {
            $cleanName = trim((string) $colName);
            $c = strtolower($cleanName);
            if ($empIdCol === null && (str_contains($c, 'employee id') || str_contains($c, 'nopeg') || str_contains($c, 'nik') || str_contains($c, 'no. pegawai') || str_contains($c, 'id pegawai'))) {
                $empIdCol = $idx;
            } elseif ($empNameCol === null && (str_contains($c, 'employee name') || str_contains($c, 'nama pegawai') || $c === 'nama')) {
                $empNameCol = $idx;
            } elseif ($timestampCol === null && str_contains($c, 'timestamp')) {
                $timestampCol = $idx;
            } elseif ($fleetTypeCol === null && (str_contains($c, 'fleet type') || str_contains($c, 'aircraft type') || str_contains($c, 'primary fleet') || str_contains($c, 'type pesawat') || $c === 'fleet_type' || $c === 'fleet')) {
                $fleetTypeCol = $idx;
            } elseif ($positionCol === null && (str_contains($c, 'position') || str_contains($c, 'job title') || str_contains($c, 'jabatan') || $c === 'role')) {
                $positionCol = $idx;
            } elseif ($unitCol === null && (str_contains($c, 'unit') || str_contains($c, 'workgroup') || str_contains($c, 'departemen') || str_contains($c, 'department'))) {
                $unitCol = $idx;
            } elseif ($managerCol === null && (str_contains($c, 'manager') || str_contains($c, 'assessor') || str_contains($c, 'atasan'))) {
                $managerCol = $idx;
            } elseif ($assessmentDateCol === null && (str_contains($c, 'assessment date') || str_contains($c, 'tanggal assessment') || str_contains($c, 'tgl assessment'))) {
                $assessmentDateCol = $idx;
            } elseif ($currentLicenseCol === null && (str_contains($c, 'current authorization') || str_contains($c, 'current license') || str_contains($c, 'lisensi saat ini'))) {
                $currentLicenseCol = $idx;
            } elseif ($targetLicenseCol === null && (str_contains($c, 'target development') || str_contains($c, 'target license') || str_contains($c, 'target lisensi'))) {
                $targetLicenseCol = $idx;
            } elseif ($careerInterestCol === null && str_contains($c, 'career interest')) {
                $careerInterestCol = $idx;
            } elseif (preg_match('/^(?:remarks|catatan(?:\s*\/\s*bukti)?|notes?|keterangan)\s*[–—:-]\s*(.+)$/iu', $cleanName, $noteMatch)) {
                $sectionNoteCols[$idx] = trim($noteMatch[1]);
            } elseif (preg_match('/^(?:remarks|catatan|notes?|keterangan)\b/iu', $cleanName)) {
                $remarksCols[] = $idx;
            } elseif ($whatsappCol === null && (str_contains($c, 'whatsapp') || str_contains($c, 'telepon') || str_contains($c, 'phone'))) {
                $whatsappCol = $idx;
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
        $nextSortOrder = (int) (Skill::max('sort_order') ?? 0) + 1;
        $nextCodeNum = (int) Skill::count() + 1;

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

        $metadataCols = array_merge(
            array_filter([
                $empIdCol, $empNameCol, $timestampCol, $fleetTypeCol, $positionCol,
                $unitCol, $managerCol, $assessmentDateCol, $currentLicenseCol,
                $targetLicenseCol, $careerInterestCol, $whatsappCol,
            ], fn ($v) => $v !== null),
            $remarksCols
        );

        foreach ($headerRow as $idx => $header) {
            $header = trim($header);
            if (in_array($idx, $metadataCols, true) || isset($sectionNoteCols[$idx])) {
                continue;
            }

            // Skip known metadata columns
            $lowerH = strtolower($header);
            if (in_array($lowerH, ['position', 'unit', 'manager', 'date', 'fleet type', 'email address'], true)) {
                continue;
            }

            $rawSec = null;
            $rawDim = null;
            $rawComp = null;

            if (preg_match('/^(.*?)\s*[–—-]\s*(.*?)\s*\[(.*?)\]$/u', $header, $matches)) {
                $rawSec = trim($matches[1]);
                $rawDim = trim($matches[2]);
                $rawComp = trim($matches[3]);
            } elseif (preg_match('/^(.*?)\s*\[(.*?)\]$/u', $header, $matches)) {
                $rawSec = trim($matches[1]);
                $rawDim = 'Perform';
                $rawComp = trim($matches[2]);
            } elseif (preg_match('/^([^–—-]+?)\s*[–—-]\s*([^–—-]+?)\s*[–—-]\s*(.+)$/u', $header, $matches)) {
                $rawSec = trim($matches[1]);
                $rawDim = trim($matches[2]);
                $rawComp = trim($matches[3]);
            }

            if ($rawSec !== null && $rawComp !== null && $rawComp !== '') {

                $normSec = $this->normalizeSectionName($rawSec);
                $normDim = $this->normalizeDimensionName($rawDim, $normSec);

                $sec = strtolower($normSec);
                $dim = strtolower($normDim);
                $comp = strtolower($rawComp);

                $skill = null;

                // Check knowledge area first
                if ($sec === 'knowledge' && isset($knowledgeMap[$comp])) {
                    $targetName = $knowledgeMap[$comp];
                    $skill = $skillsByName[$targetName] ?? null;
                }

                if (! $skill) {
                    $compositeKey = "{$sec}|||{$dim}|||{$comp}";
                    $candName = strtolower("{$comp} ({$dim})");

                    // Priority 1: Exact match by Section + Dimension + Component
                    if (isset($skillsBySecDimComp[$compositeKey])) {
                        $skill = $skillsBySecDimComp[$compositeKey];
                    } elseif (isset($skillsByName[$candName])) {
                        $candSkill = $skillsByName[$candName];
                        $candSec = strtolower(trim($candSkill->section ?? ''));
                        if ($candSec === '' || $candSec === $sec) {
                            $skill = $candSkill;
                        }
                    } elseif (isset($skillsByName[$comp])) {
                        $candSkill = $skillsByName[$comp];
                        $candSec = strtolower(trim($candSkill->section ?? ''));
                        if ($candSec === '' || $candSec === $sec) {
                            $skill = $candSkill;
                        }
                    }
                }

                // Auto-create skill if it doesn't exist yet so new sheet structures work out-of-the-box
                if (! $skill) {
                    $skillName = $normSec === 'Knowledge' ? $rawComp : "{$rawComp} ({$normDim})";
                    $code = 'CM-'.str_pad((string) $nextCodeNum++, 3, '0', STR_PAD_LEFT);
                    while (Skill::where('code', $code)->exists()) {
                        $code = 'CM-'.str_pad((string) $nextCodeNum++, 3, '0', STR_PAD_LEFT);
                    }

                    $skill = Skill::create([
                        'code' => $code,
                        'name' => $skillName,
                        'description' => $header,
                        'category' => $normSec,
                        'section' => $normSec,
                        'task_dimension' => $normDim,
                        'unit_id' => null,
                        'sort_order' => $nextSortOrder++,
                        'is_active' => true,
                    ]);

                    $skillsByName[strtolower(trim($skill->name))] = $skill;
                    $skillsBySecDimComp["{$sec}|||{$dim}|||{$comp}"] = $skill;
                }

                $colToSkillMap[$idx] = $skill->id;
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

        foreach ($rows as $row) {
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
                // RULE: If Nopeg NOT in database -> Add to skipped list with metadata for approval workflow
                $skippedCount++;
                $rowPosition = ($positionCol !== null && isset($row[$positionCol])) ? trim($row[$positionCol]) : '';
                $rowUnit = ($unitCol !== null && isset($row[$unitCol])) ? trim($row[$unitCol]) : '';
                $rowFleet = ($fleetTypeCol !== null && isset($row[$fleetTypeCol])) ? trim($row[$fleetTypeCol]) : '';

                // Deduplicate by NIK if employee submitted multiple rows
                $existingSkipIdx = null;
                foreach ($skippedEmployees as $sIdx => $se) {
                    if ($se['nik'] === $rawNopeg) {
                        $existingSkipIdx = $sIdx;
                        break;
                    }
                }

                if ($existingSkipIdx !== null) {
                    if ($rowFleet && ! str_contains($skippedEmployees[$existingSkipIdx]['fleet_type'], $rowFleet)) {
                        $skippedEmployees[$existingSkipIdx]['fleet_type'] .= ', '.$rowFleet;
                    }
                } else {
                    $skippedEmployees[] = [
                        'nik' => $rawNopeg,
                        'name' => $rowName !== '-' ? $rowName : $rawNopeg,
                        'position' => $rowPosition ?: 'AIRCRAFT CABIN ENGINEER',
                        'unit_name' => $rowUnit ?: '-',
                        'suggested_unit_id' => $this->suggestUnitId($rowUnit),
                        'fleet_type' => $rowFleet ?: '-',
                        'reason' => 'Nopeg belum terdaftar di database',
                        'can_approve' => true,
                    ];
                }

                continue;
            }

            // Employee found!
            $matchedCount++;
            $empUpdatedSkills = 0;

            // Update employee metadata (position, unit, manager, fleet type, license, whatsapp, notes)
            $empDirty = false;

            if ($positionCol !== null && isset($row[$positionCol])) {
                $rawPos = trim($row[$positionCol]);
                if ($rawPos !== '' && $rawPos !== '-' && $employee->job_role !== $rawPos) {
                    $employee->job_role = $rawPos;
                    $empDirty = true;
                }
            }

            if ($unitCol !== null && isset($row[$unitCol])) {
                $rawUnit = trim($row[$unitCol]);
                $matchedUnitId = $this->suggestUnitId($rawUnit, false);
                if ($matchedUnitId !== null && $employee->unit_id !== $matchedUnitId) {
                    $employee->unit_id = $matchedUnitId;
                    $empDirty = true;
                }
            }

            if ($managerCol !== null && isset($row[$managerCol])) {
                $rawManager = trim($row[$managerCol]);
                if ($rawManager !== '' && $rawManager !== '-' && $employee->manager_name !== $rawManager) {
                    $employee->manager_name = $rawManager;
                    $empDirty = true;
                }
            }

            if ($whatsappCol !== null && isset($row[$whatsappCol])) {
                $rawWa = trim($row[$whatsappCol]);
                if ($rawWa !== '' && $employee->whatsapp !== $rawWa) {
                    $employee->whatsapp = $rawWa;
                    $empDirty = true;
                }
            }

            if ($currentLicenseCol !== null && isset($row[$currentLicenseCol])) {
                $rawCurrLic = trim($row[$currentLicenseCol]);
                if ($rawCurrLic !== '' && $employee->current_license !== $rawCurrLic) {
                    $employee->current_license = $rawCurrLic;
                    $empDirty = true;
                }
            }

            if ($targetLicenseCol !== null && isset($row[$targetLicenseCol])) {
                $rawTargLic = trim($row[$targetLicenseCol]);
                if ($rawTargLic !== '' && $employee->target_license !== $rawTargLic) {
                    $employee->target_license = $rawTargLic;
                    $empDirty = true;
                }
            }

            if ($assessmentDateCol !== null && isset($row[$assessmentDateCol])) {
                $rawDate = trim($row[$assessmentDateCol]);
                if ($rawDate !== '' && $employee->assessment_date !== $rawDate) {
                    $employee->assessment_date = $rawDate;
                    $empDirty = true;
                }
            }

            if ($careerInterestCol !== null && isset($row[$careerInterestCol])) {
                $rawCareer = trim($row[$careerInterestCol]);
                if ($rawCareer !== '' && $employee->career_interest !== $rawCareer) {
                    $employee->career_interest = $rawCareer;
                    $empDirty = true;
                }
            }

            // Determine the fleet type for this row early so remarks & assessments are scoped per fleet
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
            $fleetRemarksKey = $rowFleetType ?: '_default';

            if (! empty($remarksCols)) {
                $remarkParts = [];
                foreach ($remarksCols as $rIdx) {
                    $val = isset($row[$rIdx]) ? trim($row[$rIdx]) : '';
                    if ($val !== '' && $val !== '-') {
                        $remarkParts[] = $val;
                    }
                }
                $rawRemarks = implode("\n\n", $remarkParts);
                if ($rawRemarks !== '') {
                    $existingRemarksRaw = $employee->remarks;
                    $remarksMap = [];
                    if (is_string($existingRemarksRaw) && $existingRemarksRaw !== '') {
                        $decodedRemarks = json_decode($existingRemarksRaw, true);
                        if (is_array($decodedRemarks)) {
                            $remarksMap = $decodedRemarks;
                        } else {
                            $existingFleetsNorm = array_values(array_unique(array_map(
                                fn ($ft) => $this->normalizeFleetToken($ft),
                                array_filter(array_map('trim', preg_split('/[,;\/]+/', (string) ($employee->fleet_type ?? ''))))
                            )));
                            $legacyKey = count($existingFleetsNorm) === 1 ? $existingFleetsNorm[0] : '_default';
                            $remarksMap[$legacyKey] = $existingRemarksRaw;
                        }
                    }

                    if (($remarksMap[$fleetRemarksKey] ?? null) !== $rawRemarks) {
                        $remarksMap[$fleetRemarksKey] = $rawRemarks;
                        if ($fleetRemarksKey !== '_default') {
                            unset($remarksMap['_default']);
                        }
                        $employee->remarks = json_encode($remarksMap, JSON_UNESCAPED_UNICODE);
                        $empDirty = true;
                    }
                }
            }

            if (! empty($sectionNoteCols)) {
                $rawNotes = is_array($employee->section_notes) ? $employee->section_notes : [];
                $isPerFleet = false;
                foreach ($rawNotes as $v) {
                    if (is_array($v)) {
                        $isPerFleet = true;
                        break;
                    }
                }

                $notes = [];
                $notesChanged = false;
                if (! empty($rawNotes) && ! $isPerFleet) {
                    $existingFleetsNorm = array_values(array_unique(array_map(
                        fn ($ft) => $this->normalizeFleetToken($ft),
                        array_filter(array_map('trim', preg_split('/[,;\/]+/', (string) ($employee->fleet_type ?? ''))))
                    )));
                    $legacyKey = count($existingFleetsNorm) === 1 ? $existingFleetsNorm[0] : '_default';
                    $notes[$legacyKey] = $rawNotes;
                    $notesChanged = true;
                } else {
                    $notes = $rawNotes;
                }

                foreach ($sectionNoteCols as $nColIdx => $secLabel) {
                    $val = isset($row[$nColIdx]) ? trim($row[$nColIdx]) : '';
                    if ($val !== '' && $val !== '-') {
                        if (($notes[$fleetRemarksKey][$secLabel] ?? null) !== $val) {
                            $notes[$fleetRemarksKey][$secLabel] = $val;
                            $notesChanged = true;
                        }
                    }
                }
                if ($notesChanged) {
                    if ($fleetRemarksKey !== '_default') {
                        unset($notes['_default']);
                    }
                    $employee->section_notes = $notes;
                    $empDirty = true;
                }
            }

            // Update fleet_type if provided in Google Sheet
            if ($fleetTypeCol !== null && isset($row[$fleetTypeCol])) {
                $rawFleetType = trim($row[$fleetTypeCol]);
                if ($rawFleetType !== '' && $rawFleetType !== '-') {
                    $incomingFleets = array_values(array_filter(array_map('trim', preg_split('/[,;\/]+/', $rawFleetType))));
                    $existingFleets = array_values(array_filter(array_map('trim', preg_split('/[,;\/]+/', (string) ($employee->fleet_type ?? '')))));
                    $existingLower = array_map('strtolower', $existingFleets);

                    foreach ($incomingFleets as $ft) {
                        if (! in_array(strtolower($ft), $existingLower, true)) {
                            $existingFleets[] = $ft;
                            $existingLower[] = strtolower($ft);
                            $empDirty = true;
                        }
                    }

                    if ($empDirty) {
                        $employee->fleet_type = implode(', ', $existingFleets);
                    }
                }
            }

            if ($empDirty) {
                $employee->save();
            }

            foreach ($colToSkillMap as $colIdx => $skillId) {
                $cellVal = isset($row[$colIdx]) ? trim($row[$colIdx]) : '';

                // Empty/unfilled cell or explicit X/Exempt -> mark as Exempt (X)
                if ($cellVal === '' || $cellVal === '-' || strtoupper($cellVal) === 'X' || stripos($cellVal, 'exempt') !== false) {
                    $assessment = Assessment::firstOrNew([
                        'employee_id' => $employee->id,
                        'skill_id' => $skillId,
                        'fleet_type' => $rowFleetType,
                    ]);

                    $oldLevel = $assessment->exists ? $assessment->current_level : null;
                    $oldExempt = $assessment->exists ? (bool) $assessment->is_exempt : false;

                    if (! $assessment->exists || $oldLevel !== null || ! $oldExempt) {
                        $assessment->current_level = null;
                        $assessment->is_exempt = true;
                        $assessment->updated_by = $userId;
                        $assessment->save();

                        AssessmentHistory::create([
                            'assessment_id' => $assessment->id,
                            'old_current' => $oldLevel,
                            'new_current' => null,
                            'old_target' => $assessment->target_level,
                            'new_target' => $assessment->target_level,
                            'changed_by' => $userId,
                            'changed_at' => $now,
                            'reason' => 'Sinkronisasi Google Form (Exempt / Tidak Diisi)',
                        ]);

                        $updatedAssessmentsCount++;
                        $empUpdatedSkills++;
                    }

                    continue;
                }

                // Parse 0..4 level from string (e.g. "3 - Advanced" -> 3, "0 - None" -> 0)
                if (preg_match('/^([0-4])/', $cellVal, $valMatches)) {
                    $newLevel = (int) $valMatches[1];
                    $defaultTarget = AppSettings::defaultTargetLevel();

                    $assessment = Assessment::firstOrNew([
                        'employee_id' => $employee->id,
                        'skill_id' => $skillId,
                        'fleet_type' => $rowFleetType,
                    ]);

                    $oldLevel = $assessment->exists ? $assessment->current_level : null;
                    $oldTarget = $assessment->exists ? $assessment->target_level : null;
                    $oldExempt = $assessment->exists ? (bool) $assessment->is_exempt : false;
                    $newTarget = $oldTarget ?? $defaultTarget;

                    if ($oldLevel !== $newLevel || $oldExempt || $oldTarget !== $newTarget) {
                        $assessment->current_level = $newLevel;
                        $assessment->target_level = $newTarget;
                        $assessment->is_exempt = false;
                        $assessment->updated_by = $userId;
                        $assessment->save();

                        // Log history if level or target changed
                        AssessmentHistory::create([
                            'assessment_id' => $assessment->id,
                            'old_current' => $oldLevel,
                            'new_current' => $newLevel,
                            'old_target' => $oldTarget,
                            'new_target' => $newTarget,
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
     * Suggest an existing Unit ID based on raw string from Google Sheet.
     */
    public function suggestUnitId(?string $unitStr, bool $fallbackToFirst = true): ?int
    {
        if (! $unitStr) {
            return $fallbackToFirst ? Unit::first()?->id : null;
        }

        $clean = strtoupper(trim($unitStr));

        // Exact code match or name match
        $matched = Unit::where('code', $clean)->orWhere('name', 'like', "%{$clean}%")->first();
        if ($matched) {
            return $matched->id;
        }

        // Match by unit number (e.g., "TNL - 3" or "JKTTNL-3" => number 3)
        if (preg_match('/(\d+)/', $clean, $m)) {
            $num = $m[1];
            $byNum = Unit::where('code', 'like', "%{$num}%")->first();
            if ($byNum) {
                return $byNum->id;
            }
        }

        return $fallbackToFirst ? Unit::first()?->id : null;
    }

    /**
     * Approve and register new employees detected in Google Sheet, then import their competencies.
     *
     * @param  array<int, array{nik: string, name?: string, job_role?: string, unit_id?: int, fleet_type?: string}>  $employeesToApprove
     * @param  int|string|null  $changedBy
     */
    public function approveAndSync(array $employeesToApprove, ?string $sheetUrl = null, $changedBy = null): array
    {
        $approvedCount = 0;
        $defaultUnitId = Unit::first()?->id;

        foreach ($employeesToApprove as $empData) {
            $nik = trim($empData['nik'] ?? '');
            if (! $nik) {
                continue;
            }

            $name = trim($empData['name'] ?? $nik);
            $jobRole = trim($empData['job_role'] ?? 'AIRCRAFT CABIN ENGINEER');
            $unitId = isset($empData['unit_id']) && is_numeric($empData['unit_id']) ? (int) $empData['unit_id'] : $defaultUnitId;
            $fleetType = trim($empData['fleet_type'] ?? '');

            $employee = Employee::firstOrNew(['nik' => $nik]);
            $isNew = ! $employee->exists;

            $employee->name = $name ?: ($employee->name ?: $nik);
            $employee->job_role = $jobRole ?: ($employee->job_role ?: 'AIRCRAFT CABIN ENGINEER');
            $employee->unit_id = $unitId ?: ($employee->unit_id ?: $defaultUnitId);
            $employee->status = 'active';

            if ($fleetType && $fleetType !== '-') {
                $employee->fleet_type = $fleetType;
            }

            $employee->save();

            if ($isNew) {
                $approvedCount++;
            }
        }

        // Re-run sync so that now-registered employees have all their scores imported
        $syncResult = $this->sync($sheetUrl, $changedBy);
        $syncResult['approved_new_employees_count'] = $approvedCount;
        $syncResult['message'] = "Berhasil menyetujui & mendaftarkan {$approvedCount} pegawai baru ke database. Nilai kompetensi berhasil disinkronkan!";

        return $syncResult;
    }

    /**
     * Normalize a fleet type token: strip leading 'B' from Boeing codes, uppercase.
     */
    private function normalizeFleetToken(string $token): string
    {
        $t = strtoupper(trim($token));

        return (string) preg_replace('/^B(?=\d)/', '', $t);
    }

    private function normalizeSectionName(string $rawSection): string
    {
        $clean = trim($rawSection);
        if (strtolower($clean) === 'knowledge area' || strtolower($clean) === 'knowledge') {
            return 'Knowledge';
        }

        return $clean;
    }

    private function normalizeDimensionName(string $rawDim, string $normSection): string
    {
        $clean = trim($rawDim);
        if ($normSection === 'Knowledge') {
            return 'Knowledge';
        }

        if (str_contains(strtolower($clean), 'tingkat kompetensi')) {
            return 'Perform';
        }

        $stripped = trim((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $clean));

        return $stripped !== '' ? $stripped : $clean;
    }

    /**
     * Parse RFC-4180 CSV content using fgetcsv so multiline quoted cells stay intact.
     *
     * @return array<int, array<int, string>>
     */
    private function parseCsvRows(string $csvContent): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', trim($csvContent));
        if ($clean === null || $clean === '') {
            return [];
        }

        $fp = fopen('php://temp', 'r+');
        if ($fp === false) {
            return [];
        }

        fwrite($fp, $clean);
        rewind($fp);

        $rows = [];
        while (($row = fgetcsv($fp, 0, ',', '"', '')) !== false) {
            if ($row === [null] || $row === []) {
                continue;
            }
            $rows[] = array_map(fn ($v) => (string) $v, $row);
        }

        fclose($fp);

        return $rows;
    }
}
