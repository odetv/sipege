<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class StorageConfigService
{
    private static ?array $resolvedMeta = null;
    private static ?string $resolvedSignature = null;

    public static function resetRuntimeCache(): void
    {
        self::$resolvedMeta = null;
        self::$resolvedSignature = null;
    }

    /**
     * Terapkan konfigurasi storage (Lokal atau Cloudflare R2) dari database ke runtime Laravel.
     */
    public static function applyConfig(bool $forceRefresh = false): void
    {
        $sig = SchemaCache::connectionSignature();
        if (!$forceRefresh && self::$resolvedMeta !== null && self::$resolvedSignature === $sig) {
            return;
        }

        // Default lokal
        self::$resolvedMeta = [
            'driver' => 'local',
            'cloud_active' => false,
            'public_domain' => null,
            'bucket' => null,
        ];
        self::$resolvedSignature = $sig;

        try {
            $pengaturan = PengaturanLayanan::getKategori('storage');
            if (!$pengaturan || !$pengaturan->is_active) {
                return;
            }

            $driver = $pengaturan->driver === 'cloud' ? 'cloud' : 'local';
            $config = (array) ($pengaturan->konfigurasi ?? []);

            if ($driver === 'cloud') {
                $accountId = trim((string) ($config['account_id'] ?? ''));
                $accessKeyId = trim((string) ($config['access_key_id'] ?? ''));
                $secretAccessKey = trim((string) ($config['secret_access_key'] ?? ''));
                $bucket = trim((string) ($config['bucket'] ?? ''));
                $region = trim((string) ($config['region'] ?? 'auto')) ?: 'auto';
                $endpoint = trim((string) ($config['endpoint'] ?? ''));
                $publicDomain = trim((string) ($config['public_domain'] ?? ''));

                if (empty($endpoint) && !empty($accountId)) {
                    $endpoint = "https://{$accountId}.r2.cloudflarestorage.com";
                }

                if (!empty($accessKeyId) && !empty($secretAccessKey) && !empty($bucket) && !empty($endpoint)) {
                    $baseR2 = [
                        'driver' => 's3',
                        'key' => $accessKeyId,
                        'secret' => $secretAccessKey,
                        'region' => $region,
                        'bucket' => $bucket,
                        'url' => $publicDomain ? rtrim($publicDomain, '/') : null,
                        'endpoint' => $endpoint,
                        'use_path_style_endpoint' => false,
                        'throw' => false,
                        'report' => false,
                    ];

                    Config::set('filesystems.disks.r2', $baseR2);
                    Config::set('filesystems.disks.tenant_private', array_merge($baseR2, [
                        'root' => 'private',
                        'visibility' => 'private',
                    ]));
                    Config::set('filesystems.disks.tenant_public', array_merge($baseR2, [
                        'root' => 'public',
                        'visibility' => 'public',
                        'url' => $publicDomain ? rtrim($publicDomain, '/') . '/public' : null,
                    ]));
                    Config::set('filesystems.disks.backups', array_merge($baseR2, [
                        'root' => 'backups',
                        'visibility' => 'private',
                    ]));

                    self::$resolvedMeta = [
                        'driver' => 'cloud',
                        'cloud_active' => true,
                        'public_domain' => $publicDomain ? rtrim($publicDomain, '/') : null,
                        'bucket' => $bucket,
                    ];

                    self::purgeManagedDisks();
                    return;
                }
            }

            // Pastikan fallback lokal bersih
            self::resetToLocalDisks();
        } catch (\Throwable $e) {
            self::resetToLocalDisks();
            Log::warning('Gagal memuat konfigurasi storage dinamis: ' . $e->getMessage());
        }
    }

    /**
     * Kembalikan disk terkelola ke driver lokal default.
     */
    public static function resetToLocalDisks(): void
    {
        Config::set('filesystems.disks.tenant_private', [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ]);

        Config::set('filesystems.disks.tenant_public', [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) config('app.url', 'http://localhost'), '/') . '/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ]);

        Config::set('filesystems.disks.backups', [
            'driver' => 'local',
            'root' => storage_path('app/backups'),
            'throw' => false,
            'report' => false,
        ]);

        self::$resolvedMeta = [
            'driver' => 'local',
            'cloud_active' => false,
            'public_domain' => null,
            'bucket' => null,
        ];

        self::purgeManagedDisks();
    }

    private static function purgeManagedDisks(): void
    {
        if (!app()->bound('filesystem')) {
            return;
        }

        foreach (['r2', 'tenant_private', 'tenant_public', 'backups'] as $disk) {
            try {
                Storage::forgetDisk($disk);
            } catch (\Throwable $e) {
                // Abaikan jika disk belum diinstansiasi
            }
        }
    }

    public static function isCloudActive(): bool
    {
        self::applyConfig();
        return (bool) (self::$resolvedMeta['cloud_active'] ?? false);
    }

    public static function getActiveDriver(): string
    {
        self::applyConfig();
        return (string) (self::$resolvedMeta['driver'] ?? 'local');
    }

    public static function getMeta(): array
    {
        self::applyConfig();
        return self::$resolvedMeta ?? ['driver' => 'local', 'cloud_active' => false];
    }

    public static function getTenantPrivateDisk(): string
    {
        self::applyConfig();
        return 'tenant_private';
    }

    public static function getTenantPublicDisk(): string
    {
        self::applyConfig();
        return 'tenant_public';
    }

    public static function getBackupDisk(): string
    {
        self::applyConfig();
        return 'backups';
    }

    /**
     * Pastikan disk lokal dari record TenantFile tetap bisa dibaca jika mode berubah dari local <-> cloud.
     */
    public static function isDiskLocalDriver(string $disk): bool
    {
        $driver = config("filesystems.disks.{$disk}.driver");
        return $driver === 'local';
    }
}
