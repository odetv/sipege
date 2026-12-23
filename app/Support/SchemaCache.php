<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchemaCache
{
    /** @var array<string, bool> */
    private static array $tableMemory = [];

    /** @var array<string, bool> */
    private static array $columnMemory = [];

    public static function connectionSignature(): string
    {
        try {
            $default = (string) config('database.default', 'default');
            $conn = (array) config("database.connections.{$default}", []);
            $host = (string) ($conn['host'] ?? '');
            $port = (string) ($conn['port'] ?? '');
            $db = (string) ($conn['database'] ?? '');
            $driver = (string) ($conn['driver'] ?? $default);

            return sha1("{$driver}|{$host}|{$port}|{$db}");
        } catch (\Throwable) {
            return 'default';
        }
    }

    public static function hasTable(string $table): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($table);
        }

        $sig = self::connectionSignature();
        $memKey = "{$sig}:{$table}";
        if (array_key_exists($memKey, self::$tableMemory)) {
            return self::$tableMemory[$memKey];
        }

        $exists = (bool) Cache::remember("schema_table_v1_{$sig}_{$table}", 3600, function () use ($table) {
            try {
                return Schema::hasTable($table);
            } catch (\Throwable) {
                return false;
            }
        });

        // Hanya cache positif di memori agar jika tabel baru dibuat migrasi bisa terdeteksi setelah flush
        if ($exists) {
            self::$tableMemory[$memKey] = true;
        } else {
            Cache::forget("schema_table_v1_{$sig}_{$table}");
        }

        return $exists;
    }

    public static function hasColumn(string $table, string $column): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasColumn($table, $column);
        }

        $sig = self::connectionSignature();
        $memKey = "{$sig}:{$table}:{$column}";
        if (array_key_exists($memKey, self::$columnMemory)) {
            return self::$columnMemory[$memKey];
        }

        $exists = (bool) Cache::remember("schema_col_v1_{$sig}_{$table}_{$column}", 3600, function () use ($table, $column) {
            try {
                return Schema::hasColumn($table, $column);
            } catch (\Throwable) {
                return false;
            }
        });

        if ($exists) {
            self::$columnMemory[$memKey] = true;
        } else {
            Cache::forget("schema_col_v1_{$sig}_{$table}_{$column}");
        }

        return $exists;
    }

    public static function flushMemory(): void
    {
        self::$tableMemory = [];
        self::$columnMemory = [];
    }

    public static function forgetTable(string $table): void
    {
        $sig = self::connectionSignature();
        unset(self::$tableMemory["{$sig}:{$table}"]);
        Cache::forget("schema_table_v1_{$sig}_{$table}");
    }
}
