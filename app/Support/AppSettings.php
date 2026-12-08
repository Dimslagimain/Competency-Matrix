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
}
