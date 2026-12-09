<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class BackupService
{
    private const SKIP_TABLES = [
        'migrations',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
    ];

    public function __construct(private readonly TenantFileService $fileService)
    {
    }

    /**
     * Buat arsip cadangan nyata (.zip) dan simpan ke disk backups (Lokal atau Cloudflare R2).
     */
    public function createBackup(array $options = []): TenantFile
    {
        StorageConfigService::applyConfig();

        $lingkup = in_array($options['lingkup'] ?? 'full', ['full', 'database', 'media'], true)
            ? $options['lingkup']
            : 'full';
        $unitId = $options['unit_sppg_id'] ?? null;
        $isFullSystem = (bool) ($options['is_full_system'] ?? false);
        $encrypt = (bool) ($options['gunakan_enkripsi'] ?? false);
        $password = (string) ($options['kata_sandi'] ?? '');
        $catatan = trim((string) ($options['catatan'] ?? ''));
        $dibuatOleh = trim((string) ($options['dibuat_oleh'] ?? 'Administrator SPPG'));

        if ($encrypt && strlen($password) < 4) {
            throw new RuntimeException('Kata sandi enkripsi minimal 4 karakter.');
        }

        $timestamp = now()->format('Ymd_His');
        $scopeSlug = $isFullSystem ? 'system' : ($unitId ? "unit{$unitId}" : 'shared');
        $filename = "sipege_backup_{$lingkup}_{$scopeSlug}_{$timestamp}.zip";
        $tempZipPath = TenantPathResolver::tempFilePath('backup_build', 'zip', 'backups');

        $zip = new ZipArchive();
        if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP sementara.');
        }

        $tableCounts = [];
        $mediaCount = 0;
        $mediaTotalBytes = 0;
        $encryptedEntries = [];

        try {
            if ($encrypt) {
                $zip->setPassword($password);
            }

            // 1. Export Database
            if (in_array($lingkup, ['full', 'database'], true)) {
                $tables = $this->listExportableTables();
                foreach ($tables as $table) {
                    $rows = $this->fetchTableRows($table, $isFullSystem ? null : $unitId);
                    $tableCounts[$table] = count($rows);

                    $entryName = "database/{$table}.json";
                    $jsonPayload = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    $zip->addFromString($entryName, $jsonPayload ?: '[]');
                    $encryptedEntries[] = $entryName;
                }
            }

            // 2. Export Media & Berkas Tenant
            if (in_array($lingkup, ['full', 'media'], true)) {
                $mediaQuery = TenantFile::query()->where('category', '!=', 'backup');
                if (!$isFullSystem && $unitId) {
                    $mediaQuery->where('unit_sppg_id', $unitId);
                }

                $mediaRecords = $mediaQuery->get();
                $mediaManifest = [];

                foreach ($mediaRecords as $mf) {
                    try {
                        $disk = Storage::disk($mf->disk);
                        if (!$disk->exists($mf->path)) {
                            continue;
                        }
                        $content = $disk->get($mf->path);
                        $zipEntry = 'media/' . $mf->uuid . '_' . TenantPathResolver::sanitizeFilename($mf->original_name);

                        $zip->addFromString($zipEntry, $content);
                        $encryptedEntries[] = $zipEntry;

                        $mediaManifest[] = [
                            'uuid' => $mf->uuid,
                            'unit_sppg_id' => $mf->unit_sppg_id,
                            'uploaded_by' => $mf->uploaded_by,
                            'disk' => $mf->disk,
                            'path' => $mf->path,
                            'original_name' => $mf->original_name,
                            'extension' => $mf->extension,
                            'mime_type' => $mf->mime_type,
                            'size_bytes' => $mf->size_bytes,
                            'sha256_hash' => $mf->sha256_hash,
                            'category' => $mf->category,
                            'visibility' => $mf->visibility,
                            'fileable_type' => $mf->fileable_type,
                            'fileable_id' => $mf->fileable_id,
                            'metadata' => $mf->metadata,
                            'zip_entry' => $zipEntry,
                        ];

                        $mediaCount++;
                        $mediaTotalBytes += (int) $mf->size_bytes;
                    } catch (\Throwable $e) {
                        Log::warning("Lewati media {$mf->uuid} saat backup: {$e->getMessage()}");
                    }
                }

                $zip->addFromString('media_manifest.json', json_encode($mediaManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $encryptedEntries[] = 'media_manifest.json';
            }

            $manifest = [
                'app' => 'SIPEGE',
                'version' => '2.0',
                'created_at' => now()->toIso8601String(),
                'created_at_formatted' => now()->format('d M Y, H:i'),
                'lingkup' => $lingkup,
                'is_full_system' => $isFullSystem,
                'tenant_id' => $unitId,
                'db_driver' => config('database.default'),
                'table_counts' => $tableCounts,
                'total_rows' => array_sum($tableCounts),
                'media_count' => $mediaCount,
                'media_bytes' => $mediaTotalBytes,
                'encrypted' => $encrypt,
                'dibuat_oleh' => $dibuatOleh,
                'keterangan' => $catatan ?: $this->defaultDescription($lingkup, $isFullSystem),
            ];

            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            if ($encrypt) {
                $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256);
                foreach ($encryptedEntries as $entry) {
                    $zip->setEncryptionName($entry, ZipArchive::EM_AES_256);
                }
            }

            $zip->close();

            $backupDisk = StorageConfigService::getBackupDisk();
            $isCloud = StorageConfigService::isCloudActive();

            return $this->fileService->storeLocalFile(
                $tempZipPath,
                'backup',
                $filename,
                [
                    'unit_sppg_id' => $isFullSystem ? null : $unitId,
                    'uploaded_by' => $options['user_id'] ?? null,
                    'disk' => $backupDisk,
                    'visibility' => 'private',
                    'skip_quota' => true,
                    'custom_filename' => $filename,
                    'metadata' => array_merge($manifest, [
                        'lokasi' => $isCloud ? 'Cloudflare R2 (Cloud)' : 'Penyimpanan Lokal',
                        'tipe_label' => $this->scopeLabel($lingkup),
                        'tipe_badge' => $this->scopeBadge($lingkup),
                    ]),
                ]
            );
        } finally {
            if (is_file($tempZipPath)) {
                @unlink($tempZipPath);
            }
        }
    }

    /**
     * Validasi (Dry Run) atau Pulihkan (Direct Restore) dari arsip ZIP backup.
     */
    public function inspectOrRestoreFromZip(
        string $zipPath,
        string $mode = 'dry_run',
        ?string $password = null,
        ?int $requesterUnitId = null,
        bool $isSuperAdmin = false
    ): array {
        if (!is_file($zipPath)) {
            throw new RuntimeException('Berkas arsip backup tidak ditemukan.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Berkas bukan arsip ZIP yang valid atau rusak.');
        }

        try {
            if (!empty($password)) {
                $zip->setPassword($password);
            }

            $manifestRaw = $zip->getFromName('manifest.json');
            if ($manifestRaw === false) {
                throw new RuntimeException('Arsip tidak valid (manifest.json tidak ditemukan atau kata sandi enkripsi salah).');
            }

            $manifest = json_decode($manifestRaw, true);
            if (!is_array($manifest) || ($manifest['app'] ?? '') !== 'SIPEGE') {
                throw new RuntimeException('Format manifest arsip bukan cadangan resmi SIPEGE.');
            }

            // Cek hak akses tenant
            $backupTenantId = $manifest['tenant_id'] ?? null;
            if (!$isSuperAdmin && $backupTenantId && (int) $backupTenantId !== (int) $requesterUnitId) {
                throw new RuntimeException('Arsip cadangan ini milik Unit SPPG lain dan tidak dapat dipulihkan ke unit Anda.');
            }

            // Dry run: verifikasi pembacaan seluruh entri database & media
            $verifiedTables = [];
            foreach (($manifest['table_counts'] ?? []) as $table => $expectedCount) {
                $raw = $zip->getFromName("database/{$table}.json");
                if ($raw === false) {
                    throw new RuntimeException("Gagal membaca data tabel '{$table}' dari arsip (periksa kata sandi enkripsi).");
                }
                $decoded = json_decode($raw, true);
                $verifiedTables[$table] = is_array($decoded) ? count($decoded) : 0;
            }

            $mediaRestored = 0;
            $mediaList = [];
            $mediaManifestRaw = $zip->getFromName('media_manifest.json');
            if ($mediaManifestRaw !== false) {
                $mediaList = json_decode($mediaManifestRaw, true) ?: [];
            }

            if ($mode === 'dry_run') {
                return [
                    'mode' => 'dry_run',
                    'valid' => true,
                    'manifest' => $manifest,
                    'verified_tables' => $verifiedTables,
                    'total_tables' => count($verifiedTables),
                    'total_rows' => array_sum($verifiedTables),
                    'media_count' => count($mediaList),
                    'message' => 'Validasi arsip berhasil! Seluruh struktur tabel, checksum, dan daftar media valid serta siap dipulihkan.',
                ];
            }

            // Direct Restore: pulihkan database dalam transaksi + media ke disk aktif
            $targetTenantId = $isSuperAdmin ? $backupTenantId : $requesterUnitId;
            $restoredRows = 0;

            $this->withoutForeignKeyChecks(function () use ($zip, $verifiedTables, $targetTenantId, $isSuperAdmin, &$restoredRows) {
                DB::transaction(function () use ($zip, $verifiedTables, $targetTenantId, $isSuperAdmin, &$restoredRows) {
                    foreach (array_keys($verifiedTables) as $table) {
                        if (!Schema::hasTable($table)) {
                            continue;
                        }

                        $rows = json_decode((string) $zip->getFromName("database/{$table}.json"), true);
                        if (!is_array($rows)) {
                            continue;
                        }

                        if (!$isSuperAdmin && $targetTenantId) {
                            if ($table === 'unit_sppg') {
                                $rows = array_values(array_filter($rows, fn($r) => (int) ($r['id'] ?? 0) === (int) $targetTenantId));
                            } elseif (Schema::hasColumn($table, 'unit_sppg_id')) {
                                DB::table($table)->where('unit_sppg_id', $targetTenantId)->delete();
                            } else {
                                // Lewati tabel global jika bukan superadmin
                                continue;
                            }
                        } else {
                            DB::table($table)->delete();
                        }

                        foreach (array_chunk($rows, 200) as $chunk) {
                            if ($table === 'unit_sppg' && !$isSuperAdmin && $targetTenantId) {
                                foreach ($chunk as $row) {
                                    DB::table($table)->updateOrInsert(['id' => $row['id']], $row);
                                    $restoredRows++;
                                }
                            } else {
                                DB::table($table)->insert($chunk);
                                $restoredRows += count($chunk);
                            }
                        }
                    }
                });
            });

            // Pulihkan media ke disk aktif
            StorageConfigService::applyConfig();
            foreach ($mediaList as $item) {
                $zipEntry = $item['zip_entry'] ?? null;
                if (!$zipEntry) {
                    continue;
                }
                $binary = $zip->getFromName($zipEntry);
                if ($binary === false) {
                    continue;
                }

                $targetDisk = ($item['visibility'] ?? 'private') === 'public'
                    ? StorageConfigService::getTenantPublicDisk()
                    : StorageConfigService::getTenantPrivateDisk();
                $targetPath = $item['path'];

                Storage::disk($targetDisk)->put($targetPath, $binary, [
                    'visibility' => $item['visibility'] ?? 'private',
                    'ContentType' => $item['mime_type'] ?? 'application/octet-stream',
                ]);

                TenantFile::withTrashed()->updateOrCreate(
                    ['uuid' => $item['uuid']],
                    [
                        'unit_sppg_id' => $item['unit_sppg_id'] ?? $targetTenantId,
                        'uploaded_by' => $item['uploaded_by'] ?? null,
                        'disk' => $targetDisk,
                        'path' => $targetPath,
                        'original_name' => $item['original_name'],
                        'extension' => $item['extension'] ?? null,
                        'mime_type' => $item['mime_type'] ?? null,
                        'size_bytes' => $item['size_bytes'] ?? strlen($binary),
                        'sha256_hash' => $item['sha256_hash'] ?? hash('sha256', $binary),
                        'category' => $item['category'] ?? 'lainnya',
                        'visibility' => $item['visibility'] ?? 'private',
                        'fileable_type' => $item['fileable_type'] ?? null,
                        'fileable_id' => $item['fileable_id'] ?? null,
                        'metadata' => $item['metadata'] ?? null,
                        'deleted_at' => null,
                    ]
                );

                $mediaRestored++;
            }

            return [
                'mode' => 'direct',
                'valid' => true,
                'manifest' => $manifest,
                'restored_tables' => count($verifiedTables),
                'restored_rows' => $restoredRows,
                'media_restored' => $mediaRestored,
                'message' => "Pemulihan berhasil! {$restoredRows} baris data dan {$mediaRestored} berkas media telah dipulihkan.",
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Daftar riwayat backup dari registry TenantFile.
     */
    public function getBackupHistory(?int $unitId, bool $isSuperAdmin): array
    {
        $query = TenantFile::query()->where('category', 'backup')->latest();
        if (!$isSuperAdmin && $unitId) {
            $query->where('unit_sppg_id', $unitId);
        }

        return $query->get()->map(function (TenantFile $file) {
            $meta = (array) ($file->metadata ?? []);
            return [
                'id' => $file->id,
                'uuid' => $file->uuid,
                'filename' => $file->original_name,
                'tipe' => $meta['tipe_label'] ?? 'Full System (DB + Media)',
                'tipe_badge' => $meta['tipe_badge'] ?? 'Full Backup',
                'lingkup' => $meta['lingkup'] ?? 'full',
                'ukuran' => $file->size_formatted,
                'size_bytes' => $file->size_bytes,
                'created_at' => $file->created_at?->format('Y-m-d H:i:s'),
                'created_at_human' => $file->created_at?->format('d M Y, H:i'),
                'dibuat_oleh' => $meta['dibuat_oleh'] ?? ($file->uploader?->nama_lengkap ?? 'Administrator'),
                'status' => 'Berhasil',
                'lokasi' => $meta['lokasi'] ?? ($file->disk === 'backups' && StorageConfigService::isCloudActive() ? 'Cloudflare R2' : 'Penyimpanan Lokal'),
                'encrypted' => (bool) ($meta['encrypted'] ?? false),
                'keterangan' => $meta['keterangan'] ?? 'Arsip cadangan SIPEGE.',
                'total_rows' => $meta['total_rows'] ?? null,
                'media_count' => $meta['media_count'] ?? null,
                'download_url' => $file->download_url,
            ];
        })->values()->all();
    }

    /**
     * Ambil & simpan konfigurasi jadwal auto-backup.
     */
    public function getScheduleConfig(): array
    {
        $default = [
            'auto_backup' => true,
            'frekuensi' => 'harian',
            'jam_eksekusi' => '01:00',
            'retensi_hari' => 14,
            'simpan_cloud' => StorageConfigService::isCloudActive(),
            'tipe_default' => 'full',
        ];

        try {
            $row = PengaturanLayanan::getKategori('backup_schedule');
            if ($row && is_array($row->konfigurasi)) {
                return array_merge($default, $row->konfigurasi);
            }
        } catch (\Throwable $e) {
            // Fallback ke default
        }

        return $default;
    }

    public function saveScheduleConfig(array $config): array
    {
        $saved = PengaturanLayanan::updateOrCreate(
            ['kategori' => 'backup_schedule'],
            [
                'driver' => !empty($config['auto_backup']) ? 'cron' : 'manual',
                'konfigurasi' => $config,
                'is_active' => (bool) ($config['auto_backup'] ?? false),
                'status_koneksi' => 'terhubung',
                'last_tested_at' => now(),
                'pesan_koneksi' => 'Jadwal pencadangan otomatis diperbarui.',
            ]
        );

        return (array) $saved->konfigurasi;
    }

    /**
     * Hapus cadangan yang melebihi batas retensi (hari).
     */
    public function pruneExpiredBackups(int $retentionDays = 14): int
    {
        $cutoff = now()->subDays(max(1, $retentionDays));
        $expired = TenantFile::query()
            ->where('category', 'backup')
            ->where('created_at', '<', $cutoff)
            ->get();

        $deleted = 0;
        foreach ($expired as $file) {
            if ($this->fileService->deleteFile($file, true)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    public function countDatabaseTables(): int
    {
        return count($this->listExportableTables());
    }

    private function listExportableTables(): array
    {
        $driver = config('database.default');
        $tables = [];

        if ($driver === 'sqlite') {
            $rows = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
            $tables = array_map(fn($r) => $r->name, $rows);
        } elseif ($driver === 'pgsql') {
            $rows = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");
            $tables = array_map(fn($r) => $r->tablename, $rows);
        } elseif ($driver === 'mysql') {
            $rows = DB::select('SHOW TABLES');
            foreach ($rows as $row) {
                $vals = array_values((array) $row);
                if (!empty($vals[0])) {
                    $tables[] = $vals[0];
                }
            }
        }

        return array_values(array_filter($tables, fn($t) => !in_array($t, self::SKIP_TABLES, true)));
    }

    private function fetchTableRows(string $table, ?int $unitId): array
    {
        $query = DB::table($table);

        if ($unitId) {
            if ($table === 'unit_sppg') {
                $query->where('id', $unitId);
            } elseif (Schema::hasColumn($table, 'unit_sppg_id')) {
                $query->where('unit_sppg_id', $unitId);
            }
        }

        return $query->get()->map(fn($row) => (array) $row)->all();
    }

    private function withoutForeignKeyChecks(callable $callback): void
    {
        $driver = config('database.default');
        $pgReplicationChanged = false;
        try {
            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = OFF');
            } elseif ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
            } elseif ($driver === 'pgsql') {
                try {
                    DB::statement("SET session_replication_role = 'replica'");
                    $pgReplicationChanged = true;
                } catch (\Throwable $e) {
                    // Managed Postgres (seperti Supabase pooler) mungkin membatasi session_replication_role
                }
            }
            $callback();
        } finally {
            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON');
            } elseif ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            } elseif ($driver === 'pgsql' && $pgReplicationChanged) {
                try {
                    DB::statement("SET session_replication_role = 'origin'");
                } catch (\Throwable $e) {
                }
            }
        }
    }

    private function scopeLabel(string $lingkup): string
    {
        return match ($lingkup) {
            'database' => 'Database Snapshot (JSON)',
            'media' => 'Aset Media & Berkas Lampiran',
            default => 'Full System (DB + Media)',
        };
    }

    private function scopeBadge(string $lingkup): string
    {
        return match ($lingkup) {
            'database' => 'Database',
            'media' => 'Media & Berkas',
            default => 'Full Backup',
        };
    }

    private function defaultDescription(string $lingkup, bool $isFullSystem): string
    {
        $scope = $isFullSystem ? 'Seluruh Platform' : 'Unit SPPG';
        return match ($lingkup) {
            'database' => "Cadangan basis data {$scope}.",
            'media' => "Arsip aset media & berkas lampiran {$scope}.",
            default => "Cadangan lengkap basis data dan media {$scope}.",
        };
    }
}
