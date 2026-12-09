<?php

namespace App\Services;

class PanganPathResolver
{
    public static function tkpiCsvPath(): string
    {
        $candidates = [
            database_path('data/database-pangan/tkpi/tkpi2020.csv'),
            database_path('data/tkpi2020.csv'),
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return $candidates[0];
    }

    public static function tkpiXlsxPath(): string
    {
        $candidates = [
            database_path('data/database-pangan/tkpi/tkpi2020.xlsx'),
            database_path('data/database-pangan/tkpi/TKPI2020.xlsx'),
            database_path('data/TKPI2020.xlsx'),
            database_path('data/tkpi2020.xlsx'),
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return $candidates[0];
    }

    public static function nutrisurveyDir(): string
    {
        $preferred = database_path('data/database-pangan/nutrisurvey');
        if (is_dir($preferred)) {
            return $preferred;
        }

        return database_path('data');
    }

    public static function nutrisurveyFilePath(string $filename = 'indo.fta'): string
    {
        $clean = basename($filename);
        $candidates = [
            database_path("data/database-pangan/nutrisurvey/{$clean}"),
            database_path("data/{$clean}"),
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return $candidates[0];
    }

    public static function fatsecretJsonPath(): string
    {
        $preferred = database_path('data/database-pangan/fatsecret/fatsecret.json');
        if (is_file($preferred)) {
            return $preferred;
        }

        $legacy = database_path('data/fatsecret.json');
        if (is_file($legacy)) {
            return $legacy;
        }

        $dir = dirname($preferred);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $preferred;
    }

    /**
     * Buat cache key yang otomatis ikut berubah jika file sumber pangan diperbarui.
     */
    public static function cacheKeyWithMtime(string $baseKey, string $filePath): string
    {
        $mtime = is_file($filePath) ? (int) @filemtime($filePath) : 0;
        return "{$baseKey}_m{$mtime}";
    }
}
