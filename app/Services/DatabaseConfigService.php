<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use App\Models\User;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DatabaseConfigService
{
    public static function encryptSecret(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        return str_starts_with($plain, 'enc:') ? $plain : 'enc:' . Crypt::encryptString($plain);
    }

    public static function decryptSecret(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (str_starts_with($stored, 'enc:')) {
            try {
                return Crypt::decryptString(substr($stored, 4));
            } catch (\Throwable) {
                return '';
            }
        }
        return $stored;
    }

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
                $decrypted = self::decryptSecret((string) $target['password']);
                if ($decrypted !== '') {
                    Config::set("database.connections.{$driver}.password", $decrypted);
                }
            }
            if ($driver === 'pgsql') {
                if (!empty($target['sslmode'])) {
                    Config::set('database.connections.pgsql.sslmode', (string) $target['sslmode']);
                }
                $effectivePort = $target['port'] ?? config('database.connections.pgsql.port');
                $emulate = self::shouldEmulatePgsqlPrepares($host, $effectivePort, $target);
                $options = (array) config('database.connections.pgsql.options', []);
                $options[\PDO::ATTR_EMULATE_PREPARES] = $emulate;
                Config::set('database.connections.pgsql.options', $options);
            }

            if ($purge && app()->bound('db')) {
                DB::purge($driver);
                SchemaCache::flushMemory();
                PengaturanLayanan::flushMemory();
                StorageConfigService::resetRuntimeCache();
                MailConfigService::resetRuntimeCache();
                HakAksesService::flushMemory();
                User::flushUnitContextMemory();
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal memuat konfigurasi database dari Pengaturan Layanan: ' . $e->getMessage());
        }
    }

    /**
     * Tentukan apakah koneksi PostgreSQL harus memakai emulate prepares
     * (wajib aktif untuk Transaction Pooler seperti Supabase Pooler port 6543 / PgBouncer).
     */
    public static function shouldEmulatePgsqlPrepares(string $host, string|int|null $port = null, array $target = []): bool
    {
        if (array_key_exists('emulate_prepares', $target)) {
            return (bool) $target['emulate_prepares'];
        }

        $envOverride = env('DB_PGSQL_EMULATE_PREPARES');
        if ($envOverride !== null && $envOverride !== '') {
            return filter_var($envOverride, FILTER_VALIDATE_BOOLEAN);
        }

        return (int) $port === 6543 || str_contains(strtolower($host), 'pooler');
    }
}
