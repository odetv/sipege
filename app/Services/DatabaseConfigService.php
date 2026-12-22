<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DatabaseConfigService
{
    /**
     * Terapkan konfigurasi koneksi database aktif dari Pengaturan Layanan (database_config.json)
     * agar tidak bergantung pada penulisan ulang ke .env.
     */
    public static function applyConfig(bool $purge = false): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        try {
            $dbConfigFile = storage_path('app/database_config.json');
            if (!file_exists($dbConfigFile)) {
                return;
            }

            $saved = json_decode((string) file_get_contents($dbConfigFile), true);
            if (!is_array($saved)) {
                return;
            }

            $targetKey = ($saved['active_target'] ?? '') === 'local' ? 'local' : 'cloud';
            $target = (array) ($saved[$targetKey] ?? []);

            $driver = trim((string) ($target['driver'] ?? ''));
            $host = trim((string) ($target['host'] ?? ''));
            $database = trim((string) ($target['database'] ?? ''));

            if ($driver === '' || $host === '' || $database === '') {
                return;
            }

            Config::set('database.default', $driver);
            Config::set("database.connections.{$driver}.host", $host);
            if (!empty($target['port'])) {
                Config::set("database.connections.{$driver}.port", (string) $target['port']);
            }
            Config::set("database.connections.{$driver}.database", $database);
            if (array_key_exists('username', $target)) {
                Config::set("database.connections.{$driver}.username", (string) ($target['username'] ?? ''));
            }
            if (!empty($target['password'])) {
                Config::set("database.connections.{$driver}.password", (string) $target['password']);
            }
            if ($driver === 'pgsql' && !empty($target['sslmode'])) {
                Config::set('database.connections.pgsql.sslmode', (string) $target['sslmode']);
            }

            if ($purge && app()->bound('db')) {
                DB::purge($driver);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal memuat konfigurasi database dari Pengaturan Layanan: ' . $e->getMessage());
        }
    }
}
