<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AppSettings
{
    public static function getInt(string $key, int $default, int $min = 1, int $max = 4): int
    {
        try {
            if (! Schema::hasTable('settings')) {
                return $default;
            }

            $row = DB::table('settings')->where('setting_key', $key)->first();
            if (! $row) {
                return $default;
            }

            $val = json_decode($row->setting_value, true);
            if (is_numeric($val)) {
                $intVal = (int) $val;
                if ($intVal >= $min && $intVal <= $max) {
                    return $intVal;
                }
            }
        } catch (\Throwable) {
            // Fallback to default if DB is unavailable (e.g. during bootstrap)
        }

        return $default;
    }

    public static function capableThreshold(): int
    {
        return self::getInt('capable_threshold', 3, 1, 4);
    }

    public static function trainerThreshold(): int
    {
        return self::getInt('trainer_threshold', 4, 1, 4);
    }

    public static function defaultTargetLevel(): int
    {
        return self::getInt('default_target_level', 2, 1, 4);
    }

    public static function getString(string $key, string $default = ''): string
    {
        try {
            if (! Schema::hasTable('settings')) {
                return $default;
            }

            $row = DB::table('settings')->where('setting_key', $key)->first();
            if (! $row) {
                return $default;
            }

            $val = json_decode($row->setting_value, true);
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        } catch (\Throwable) {
            // Fallback to default if DB is unavailable
        }

        return $default;
    }

    public static function googleSheetUrl(): string
    {
        return self::getString('google_sheet_url', '');
    }

    public const DEFAULT_TASK_DIMENSIONS = [
        'Inspection',
        'Perform',
        'Adjustment',
        'Replacement',
        'Removal & Installation',
        'Repair',
        'Functional Test',
        'Troubleshooting',
        'Inventory / Record Check',
        'Quality / Operational Check',
        'Software Reload',
        'Knowledge',
    ];

    /**
     * Return ordered list of task dimensions, synced with any dimensions present in skills table.
     *
     * @return string[]
     */
    public static function taskDimensions(): array
    {
        $configured = null;

        try {
            if (Schema::hasTable('settings')) {
                $row = DB::table('settings')->where('setting_key', 'task_dimensions')->first();
                if ($row) {
                    $decoded = json_decode($row->setting_value, true);
                    if (is_array($decoded)) {
                        $configured = self::normalizeDimensionList($decoded);
                    }
                }
            }
        } catch (\Throwable) {
            // Fallback below
        }

        $base = $configured ?? self::DEFAULT_TASK_DIMENSIONS;

        try {
            if (Schema::hasTable('skills')) {
                $dbDimensions = DB::table('skills')
                    ->whereNotNull('task_dimension')
                    ->where('task_dimension', '!=', '')
                    ->distinct()
                    ->pluck('task_dimension')
                    ->all();

                $extra = [];
                foreach ($dbDimensions as $dim) {
                    $trimmed = trim((string) $dim);
                    if ($trimmed !== '' && ! in_array($trimmed, $base, true)) {
                        $extra[] = $trimmed;
                    }
                }
                sort($extra);
                $base = array_merge($base, $extra);
            }
        } catch (\Throwable) {
            // Fallback to base list
        }

        return array_values($base);
    }

    /**
     * Persist ordered task dimensions list into settings table.
     *
     * @param  string[]  $dimensions
     * @return string[]
     */
    public static function saveTaskDimensions(array $dimensions): array
    {
        $clean = self::normalizeDimensionList($dimensions);

        DB::table('settings')->updateOrInsert(
            ['setting_key' => 'task_dimensions'],
            [
                'setting_value' => json_encode($clean),
                'updated_at' => now(),
            ]
        );

        return $clean;
    }

    /**
     * @param  array<int, mixed>  $dimensions
     * @return string[]
     */
    private static function normalizeDimensionList(array $dimensions): array
    {
        $seen = [];
        $result = [];
        foreach ($dimensions as $dim) {
            if (! is_string($dim)) {
                continue;
            }
            $trimmed = trim($dim);
            if ($trimmed === '') {
                continue;
            }
            $lower = strtolower($trimmed);
            if (isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;
            $result[] = $trimmed;
        }

        return $result;
    }
}
