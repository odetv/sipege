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
     * Terapkan konfigurasi koneksi database aktif dari berkas .env dan bersihkan cache bila diperlukan.
     */
    public static function applyConfig(bool $purge = false): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        try {
            $driver = (string) config('database.default', 'pgsql');
            if ($driver === 'pgsql') {
                $host = (string) config('database.connections.pgsql.host', '');
                $port = config('database.connections.pgsql.port');
                $emulate = self::shouldEmulatePgsqlPrepares($host, $port);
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
            Log::warning('Gagal menerapkan konfigurasi database dari .env: ' . $e->getMessage());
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
