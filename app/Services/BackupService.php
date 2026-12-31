<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use App\Models\TenantFile;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Phar;
use PharData;
use RuntimeException;
use ZipArchive;

class BackupService
{
    /**
     * Tabel runtime/internal Laravel yang tidak ikut diekspor ke data operasional.
     * (Daftar migrasi tetap dicatat di manifest.json untuk pemeriksaan kompatibilitas skema.)
     */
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

    /**
     * Relasi tabel anak yang tidak memiliki kolom unit_sppg_id langsung,
     * dipetakan ke tabel induknya agar backup & restore per unit mencakup 100% baris anak.
     */
    private const TENANT_CHILD_SCOPES = [
        'rincian_penerima_manfaat' => [
            'fk' => 'kelompok_penerima_manfaat_id',
            'parent' => 'kelompok_penerima_manfaat',
            'parent_pk' => 'id',
        ],
        'kpm_bnba_share_access_logs' => [
            'fk' => 'share_link_id',
            'parent' => 'kpm_bnba_share_links',
            'parent_pk' => 'id',
        ],
        'work_order_kelompoks' => [
            'fk' => 'work_order_id',
            'parent' => 'work_orders',
            'parent_pk' => 'id',
        ],
        'work_order_items' => [
            'fk' => 'work_order_id',
            'parent' => 'work_orders',
            'parent_pk' => 'id',
        ],
        'purchase_order_items' => [
            'fk' => 'purchase_order_id',
            'parent' => 'purchase_orders',
            'parent_pk' => 'id',
        ],
        'mutasi_keamanan_detail' => [
            'fk' => 'mutasi_keamanan_id',
            'parent' => 'mutasi_keamanan',
            'parent_pk' => 'id',
        ],
        'mutasi_keamanan_izin' => [
            'fk' => 'mutasi_keamanan_id',
            'parent' => 'mutasi_keamanan',
            'parent_pk' => 'id',
        ],
        'mutasi_keamanan_serah_terima' => [
            'fk' => 'mutasi_keamanan_id',
            'parent' => 'mutasi_keamanan',
            'parent_pk' => 'id',
        ],
    ];

    public function __construct(private readonly TenantFileService $fileService)
    {
    }

    private const WITA_TIMEZONE = 'Asia/Makassar';

    /**
     * Format tanggal/waktu secara eksplisit ke zona waktu WITA (Asia/Makassar).
     */
    private static function formatWita(mixed $value, string $format = 'Y-m-d H:i:s'): ?string
    {
        if (empty($value)) {
            return null;
        }
        try {
            $carbon = $value instanceof Carbon ? $value->copy() : Carbon::parse($value);
            return $carbon->timezone(self::WITA_TIMEZONE)->format($format) . ' WITA';
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    /**
     * Buat arsip cadangan nyata (.zip atau .tar.gz) tanpa mengurangi detail tabel maupun media.
     */
    public function createBackup(array $options = [], ?callable $onProgress = null): TenantFile
    {
        @set_time_limit(300);
        StorageConfigService::applyConfig();

        $report = static function (int $pct, string $phase, string $msg, ?array $detail = null) use ($onProgress): void {
            if ($onProgress !== null) {
                $onProgress($pct, $phase, $msg, $detail);
            }
        };

        $lingkup = in_array($options['lingkup'] ?? 'full', ['full', 'database', 'media'], true)
            ? $options['lingkup']
            : 'full';
        $unitId = !empty($options['unit_sppg_id']) ? (int) $options['unit_sppg_id'] : null;
        $rawUnitIds = is_array($options['unit_sppg_ids'] ?? null) ? $options['unit_sppg_ids'] : [];
        $unitIds = array_values(array_unique(array_filter(array_map('intval', $rawUnitIds), fn ($id) => $id > 0)));
        if (empty($unitIds) && $unitId) {
            $unitIds = [$unitId];
        }
        $isFullSystem = (bool) ($options['is_full_system'] ?? empty($unitIds));
        if ($isFullSystem) {
            $unitIds = [];
        } elseif (count($unitIds) === 1 && !$unitId) {
            $unitId = $unitIds[0];
        } elseif (count($unitIds) > 1) {
            $unitId = null;
        }
        $targetScopeIds = $isFullSystem ? null : $unitIds;
        $encrypt = (bool) ($options['gunakan_enkripsi'] ?? false);
        $password = (string) ($options['kata_sandi'] ?? '');
        $catatan = trim((string) ($options['catatan'] ?? ''));
        $dibuatOleh = trim((string) ($options['dibuat_oleh'] ?? 'Administrator SPPG'));
        $dibuatOlehJabatan = trim((string) ($options['dibuat_oleh_jabatan'] ?? ''));
        if ($dibuatOlehJabatan === '' && !empty($options['user_id'])) {
            $uObj = \App\Models\User::find($options['user_id']);
            $dibuatOlehJabatan = self::resolveUserJabatan($uObj, $unitId);
        }
        if ($dibuatOlehJabatan === '') {
            $dibuatOlehJabatan = 'Administrator';
        }

        // Bila enkripsi aktif, gunakan ZIP AES-256 agar proteksi password bekerja nyata
        $rawFormat = (string) ($options['format_kompresi'] ?? 'zip');
        $format = in_array($rawFormat, ['zip', 'tar_gz'], true)
            ? $rawFormat
            : 'zip';
        if ($encrypt) {
            if (strlen($password) < 8) {
                throw new RuntimeException('Kata sandi enkripsi minimal 8 karakter.');
            }
            $format = 'zip';
        }

        $nowWita = now(self::WITA_TIMEZONE);
        $timestamp = $nowWita->format('Ymd_His');
        $scopeSlug = $isFullSystem
            ? 'semua_sppg'
            : (count($unitIds) === 1
                ? (TenantPathResolver::resolveIdSppg($unitIds[0]) ?: "unit{$unitIds[0]}")
                : (!empty($unitIds) ? 'pilihan_' . count($unitIds) . 'sppg' : 'shared'));
        $ext = $format === 'tar_gz' ? 'tar.gz' : 'zip';
        $filename = "sipege_cadangan_{$lingkup}_{$scopeSlug}_{$timestamp}.{$ext}";

        $includedUnits = $this->listAllSppgUnits($targetScopeIds);

        $stageEntries = [];
        $tableCounts = [];
        $schemaMeta = [];
        $mediaCount = 0;
        $mediaTotalBytes = 0;
        $mediaSkipped = 0;
        $mediaSummaryByCategory = [];
        $mediaPreviewItems = [];
        $appliedMigrations = [];

        $tempArchivePath = null;

        try {
            // 1. Export Seluruh Tabel Database + Metadata Skema
            if (in_array($lingkup, ['full', 'database'], true)) {
                $report(8, 'database', 'Memetakan struktur tabel & relasi database...');
                $tables = $this->orderTablesTopologically($this->listExportableTables());
                $fkGraph = $this->getForeignKeyEdges();
                $totalTablesCount = max(1, count($tables));

                foreach ($tables as $idx => $table) {
                    $pct = 10 + (int) round((($idx + 1) / $totalTablesCount) * 35); // 10% -> 45%
                    $report($pct, 'database', "Mengekspor tabel {$table} (" . ($idx + 1) . "/{$totalTablesCount})...", [
                        'current' => $table,
                        'done' => $idx + 1,
                        'total' => $totalTablesCount,
                    ]);

                    $rows = $this->fetchTableRows($table, $targetScopeIds, $encrypt);
                    $tableCounts[$table] = count($rows);

                    $colsMeta = $this->getLiveColumnDefinitions($table);
                    $schemaMeta[$table] = [
                        'columns' => $colsMeta,
                        'foreign_keys' => array_values(array_filter($fkGraph, fn ($e) => $e['table'] === $table)),
                    ];

                    $jsonPayload = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    $stageEntries["database/{$table}.json"] = $jsonPayload !== false ? $jsonPayload : '[]';
                }

                if (Schema::hasTable('migrations')) {
                    $appliedMigrations = DB::table('migrations')->orderBy('id')->pluck('migration')->all();
                }

                $stageEntries['schema_meta.json'] = json_encode([
                    'driver' => config('database.default'),
                    'table_order' => $tables,
                    'tables' => $schemaMeta,
                ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            }

            // 2. Export Seluruh Aset Media & Berkas aktif (dari R2 maupun fallback penyimpanan lokal)
            if (in_array($lingkup, ['full', 'media'], true)) {
                $report(46, 'media', 'Mengumpulkan daftar berkas media...');
                $mediaQuery = TenantFile::withTrashed()->whereNotIn('category', ['backup', 'restore_log']);
                if (!$isFullSystem && !empty($unitIds)) {
                    // Arsip cakupan unit/selektif hanya membawa media milik Unit SPPG terkait dan mengecualikan bukti pembayaran global agar pemulihan mandiri unit berjalan utuh tanpa bentrok kategori terproteksi.
                    $mediaQuery->whereIn('unit_sppg_id', $unitIds)
                        ->whereNotIn('category', ['backup', 'restore_log', 'bukti_pembayaran_langganan']);
                }

                $mediaRecords = $mediaQuery->orderBy('id')->get();
                $mediaManifest = [];
                $usedEntries = [];
                $totalMediaRecs = max(1, $mediaRecords->count());

                foreach ($mediaRecords as $mIdx => $mf) {
                    $pct = 47 + (int) round((($mIdx + 1) / $totalMediaRecs) * 33); // 47% -> 80%
                    if ($mIdx === 0 || ($mIdx + 1) % 3 === 0 || ($mIdx + 1) === $mediaRecords->count()) {
                        $report($pct, 'media', "Mengambil media {$mf->original_name} (" . ($mIdx + 1) . "/{$totalMediaRecs})...", [
                            'current' => $mf->original_name,
                            'done' => $mIdx + 1,
                            'total' => $totalMediaRecs,
                        ]);
                    }

                    $binary = $this->readTenantFileBinaryWithFallback($mf);
                    if ($binary === null) {
                        if ($mf->deleted_at === null) {
                            $mediaSkipped++;
                            Log::warning("Berkas media aktif {$mf->uuid} ({$mf->path}) tidak ditemukan saat pencadangan.");
                        }
                        continue;
                    }

                    $safeName = TenantPathResolver::sanitizeFilename($mf->original_name ?: ('file_' . $mf->id));
                    $zipEntry = 'media/' . $mf->uuid . '_' . $safeName;
                    while (isset($usedEntries[$zipEntry])) {
                        $zipEntry = 'media/' . $mf->uuid . '_' . substr(md5((string) count($usedEntries)), 0, 4) . '_' . $safeName;
                    }
                    $usedEntries[$zipEntry] = true;

                    $stageEntries[$zipEntry] = $binary;
                    $byteLen = strlen($binary);
                    $cat = $mf->category ?: 'lainnya';

                    $mediaManifest[] = [
                        'id' => $mf->id,
                        'uuid' => $mf->uuid,
                        'unit_sppg_id' => $mf->unit_sppg_id,
                        'uploaded_by' => $mf->uploaded_by,
                        'disk' => $mf->disk,
                        'path' => $mf->path,
                        'original_name' => $mf->original_name,
                        'extension' => $mf->extension,
                        'mime_type' => $mf->mime_type,
                        'size_bytes' => $byteLen,
                        'sha256_hash' => $mf->sha256_hash ?: hash('sha256', $binary),
                        'category' => $cat,
                        'visibility' => $mf->visibility,
                        'fileable_type' => $mf->fileable_type,
                        'fileable_id' => $mf->fileable_id,
                        'metadata' => $mf->metadata,
                        'deleted_at' => $mf->deleted_at?->format('Y-m-d H:i:s'),
                        'zip_entry' => $zipEntry,
                    ];

                    if (!isset($mediaSummaryByCategory[$cat])) {
                        $mediaSummaryByCategory[$cat] = [
                            'category' => $cat,
                            'count' => 0,
                            'bytes' => 0,
                        ];
                    }
                    $mediaSummaryByCategory[$cat]['count']++;
                    $mediaSummaryByCategory[$cat]['bytes'] += $byteLen;

                    if (count($mediaPreviewItems) < 300) {
                        $mediaPreviewItems[] = [
                            'original_name' => $mf->original_name,
                            'category' => $cat,
                            'mime_type' => $mf->mime_type,
                            'size_bytes' => $byteLen,
                            'path' => $mf->path,
                        ];
                    }

                    $mediaCount++;
                    $mediaTotalBytes += $byteLen;
                }

                // Sertakan aset lokal tambahan di storage/app/public bila ada referensi DB non-TenantFile
                foreach ($this->collectReferencedPublicStorageAssets($targetScopeIds) as $relPath => $absPath) {
                    $assetEntry = 'storage_assets/' . ltrim($relPath, '/');
                    $raw = @file_get_contents($absPath);
                    if ($raw !== false) {
                        $stageEntries[$assetEntry] = $raw;
                        $byteLen = strlen($raw);
                        $mediaCount++;
                        $mediaTotalBytes += $byteLen;
                        if (!isset($mediaSummaryByCategory['storage_assets'])) {
                            $mediaSummaryByCategory['storage_assets'] = ['category' => 'storage_assets', 'count' => 0, 'bytes' => 0];
                        }
                        $mediaSummaryByCategory['storage_assets']['count']++;
                        $mediaSummaryByCategory['storage_assets']['bytes'] += $byteLen;
                    }
                }

                $stageEntries['media_manifest.json'] = json_encode($mediaManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            }

            $manifest = [
                'app' => 'SIPEGE',
                'version' => '3.0',
                'created_at' => $nowWita->toIso8601String(),
                'created_at_formatted' => $nowWita->format('d M Y, H:i') . ' WITA',
                'lingkup' => $lingkup,
                'format_kompresi' => $format,
                'is_full_system' => $isFullSystem,
                'tenant_id' => $isFullSystem ? null : (count($unitIds) === 1 ? $unitIds[0] : null),
                'unit_sppg_ids' => $isFullSystem ? [] : $unitIds,
                'included_units' => $includedUnits,
                'db_driver' => config('database.default'),
                'applied_migrations_count' => count($appliedMigrations),
                'applied_migrations' => $appliedMigrations,
                'table_counts' => $tableCounts,
                'total_tables' => count($tableCounts),
                'total_rows' => array_sum($tableCounts),
                'media_count' => $mediaCount,
                'media_skipped' => $mediaSkipped,
                'media_bytes' => $mediaTotalBytes,
                'media_summary' => array_values($mediaSummaryByCategory),
                'encrypted' => $encrypt,
                'dibuat_oleh' => $dibuatOleh,
                'dibuat_oleh_jabatan' => $dibuatOlehJabatan,
                'keterangan' => $catatan ?: $this->defaultDescription($lingkup, $isFullSystem, count($includedUnits)),
            ];

            $stageEntries['manifest.json'] = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

            $report(82, 'archive', 'Memadatkan seluruh data & media ke arsip ' . ($format === 'tar_gz' ? '.tar.gz' : '.zip') . '...');
            if ($format === 'tar_gz') {
                $tempArchivePath = $this->buildTarGzArchive($stageEntries);
            } else {
                $tempArchivePath = $this->buildZipArchive($stageEntries, $encrypt, $password);
            }

            $backupDisk = StorageConfigService::getBackupDisk();
            $isCloud = StorageConfigService::isCloudActive();
            $report(92, 'upload', 'Mengunggah arsip ke penyimpanan ' . ($isCloud ? 'Cloudflare R2' : 'Lokal') . '...');

            return $this->fileService->storeLocalFile(
                $tempArchivePath,
                'backup',
                $filename,
                [
                    'unit_sppg_id' => ($isFullSystem || count($unitIds) !== 1) ? null : $unitIds[0],
                    'uploaded_by' => $options['user_id'] ?? null,
                    'disk' => $backupDisk,
                    'visibility' => 'private',
                    'skip_quota' => true,
                    'custom_filename' => $filename,
                    'mime_type' => $format === 'tar_gz' ? 'application/gzip' : 'application/zip',
                    'metadata' => array_merge($manifest, [
                        'aktivitas' => 'cadangan',
                        'lokasi' => $isCloud ? 'Cloudflare R2 (Cloud)' : 'Penyimpanan Lokal',
                        'tipe_label' => $this->scopeLabel($lingkup),
                        'tipe_badge' => $this->scopeBadge($lingkup),
                        'media_preview_items' => $mediaPreviewItems,
                    ]),
                ]
            );
        } finally {
            if ($tempArchivePath && is_file($tempArchivePath)) {
                @unlink($tempArchivePath);
            }
        }
    }

    /**
     * Alias kompatibilitas untuk memanggil inspectOrRestoreFromArchive.
     */
    public function inspectOrRestoreFromZip(
        string $archivePath,
        string $mode = 'dry_run',
        ?string $password = null,
        ?int $requesterUnitId = null,
        bool $isSuperAdmin = false,
        ?string $originalFilename = null,
        ?callable $onProgress = null
    ): array {
        return $this->inspectOrRestoreFromArchive($archivePath, $mode, $password, $requesterUnitId, $isSuperAdmin, $originalFilename, $onProgress);
    }

    /**
     * Validasi (Dry Run) atau Pulihkan (Direct Restore) dari arsip .zip atau .tar.gz
     * dengan penyesuaian skema kolom, tipe data, relasi FK, disk media, dan sequence secara otomatis.
     */
    public function inspectOrRestoreFromArchive(
        string $archivePath,
        string $mode = 'dry_run',
        ?string $password = null,
        ?int $requesterUnitId = null,
        bool $isSuperAdmin = false,
        ?string $originalFilename = null,
        ?callable $onProgress = null,
        ?array $targetRestoreUnitIds = null
    ): array {
        @set_time_limit(300);

        $report = static function (int $pct, string $phase, string $msg, ?array $detail = null) use ($onProgress): void {
            if ($onProgress !== null) {
                $onProgress($pct, $phase, $msg, $detail);
            }
        };

        $executorUserId = auth()->id();
        $report(12, 'validate', 'Membuka dan memverifikasi manifest arsip...');

        if (!is_file($archivePath)) {
            throw new RuntimeException('Berkas arsip cadangan tidak ditemukan.');
        }

        $format = $this->detectArchiveFormat($archivePath, $originalFilename);
        $archiveSha256 = hash_file('sha256', $archivePath) ?: '';
        $reader = $this->openArchiveReader($archivePath, $format, $password);

        try {
            $manifestRaw = $reader['get']('manifest.json');
            if ($manifestRaw === false || $manifestRaw === null) {
                throw new RuntimeException('Arsip tidak valid (manifest.json tidak ditemukan atau kata sandi enkripsi salah).');
            }

            $manifest = json_decode((string) $manifestRaw, true);
            if (!is_array($manifest) || ($manifest['app'] ?? '') !== 'SIPEGE') {
                throw new RuntimeException('Format manifest arsip bukan cadangan resmi SIPEGE.');
            }

            $lingkup = (string) ($manifest['lingkup'] ?? 'full');
            if (!in_array($lingkup, ['full', 'database', 'media'], true)) {
                throw new RuntimeException("Lingkup cadangan '{$lingkup}' tidak dikenali pada manifest arsip.");
            }

            $backupIsFullPlatform = (bool) ($manifest['is_full_system'] ?? false);
            $backupTenantId = isset($manifest['tenant_id']) && $manifest['tenant_id'] !== null ? (int) $manifest['tenant_id'] : null;
            $backupUnitIds = array_values(array_unique(array_filter(array_map('intval', (array) ($manifest['unit_sppg_ids'] ?? [])), fn ($id) => $id > 0)));
            if (empty($backupUnitIds) && $backupTenantId) {
                $backupUnitIds = [$backupTenantId];
            }

            if (!$isSuperAdmin) {
                if (!$requesterUnitId) {
                    throw new RuntimeException('Akun Anda belum terhubung ke Unit SPPG.');
                }
                if ($backupIsFullPlatform || count($backupUnitIds) !== 1) {
                    throw new RuntimeException('Arsip cadangan multi-SPPG atau Semua SPPG hanya dapat dipulihkan oleh Superadmin.');
                }
                if ($backupUnitIds[0] !== (int) $requesterUnitId) {
                    throw new RuntimeException('Arsip cadangan ini bukan milik Unit SPPG Anda dan tidak dapat dipulihkan.');
                }
            }

            if (in_array($lingkup, ['full', 'database'], true)) {
                if (!isset($manifest['table_counts']) || !is_array($manifest['table_counts'])) {
                    throw new RuntimeException('Manifest tidak memuat daftar tabel (table_counts) meskipun lingkup mencakup basis data.');
                }
                $schemaMetaRaw = $reader['get']('schema_meta.json');
                if ($schemaMetaRaw !== false && $schemaMetaRaw !== null) {
                    $schemaMetaDecoded = json_decode((string) $schemaMetaRaw, true);
                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($schemaMetaDecoded)) {
                        throw new RuntimeException('Berkas schema_meta.json di dalam arsip rusak atau tidak valid JSON.');
                    }
                }
            }

            // Cek hak baca, kecocokan jumlah baris, PK unik, serta simulasi adaptasi skema tiap tabel
            $tableCounts = (array) ($manifest['table_counts'] ?? []);
            $verifiedTables = [];
            $tablePayloads = [];
            $schemaAdaptations = [];
            $dryRunAdaptationErrors = [];
            $duplicatePkErrors = [];

            foreach ($tableCounts as $table => $expectedCount) {
                $raw = $reader['get']("database/{$table}.json");
                if ($raw === false || $raw === null) {
                    throw new RuntimeException("Gagal membaca data tabel '{$table}' dari arsip (periksa kata sandi enkripsi atau keutuhan berkas).");
                }

                $decoded = json_decode((string) $raw, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                    throw new RuntimeException("Format JSON pada tabel '{$table}' di dalam arsip rusak.");
                }

                $actualCount = count($decoded);
                if ((int) $expectedCount !== $actualCount) {
                    throw new RuntimeException(
                        "Jumlah baris tabel '{$table}' tidak cocok dengan manifest (tercatat {$expectedCount}, terbaca {$actualCount}). Berkas arsip kemungkinan terpotong atau korup."
                    );
                }

                $seenIds = [];
                foreach ($decoded as $rowIdx => $rowItem) {
                    if (!is_array($rowItem)) {
                        throw new RuntimeException("Struktur baris #{$rowIdx} pada tabel '{$table}' bukan objek JSON yang valid.");
                    }
                    if (array_key_exists('id', $rowItem) && $rowItem['id'] !== null && is_scalar($rowItem['id'])) {
                        $idKey = (string) $rowItem['id'];
                        if (isset($seenIds[$idKey])) {
                            $duplicatePkErrors[] = "{$table}#id={$idKey}";
                            if (count($duplicatePkErrors) >= 5) {
                                break;
                            }
                        }
                        $seenIds[$idKey] = true;
                    }
                }

                $verifiedTables[$table] = $actualCount;
                $tablePayloads[$table] = $decoded;

                if (!Schema::hasTable($table)) {
                    $schemaAdaptations[$table] = ['status' => 'tabel_tidak_ada_dilewati'];
                } else {
                    $inspect = $this->analyzeTableSchemaAdaptation($table, $decoded);
                    if (!empty($inspect['dropped_columns']) || !empty($inspect['new_columns'])) {
                        $schemaAdaptations[$table] = $inspect;
                    }

                    // Simulasi ketat konversi nilai & kolom wajib untuk seluruh baris (tanpa menulis DB)
                    if (!empty($decoded)) {
                        try {
                            $sim = $this->adaptRowsForTargetTable($table, $decoded);
                            if (!empty($sim['adaptations'])) {
                                $schemaAdaptations[$table] = array_merge($schemaAdaptations[$table] ?? [], $sim['adaptations']);
                            }
                        } catch (\Throwable $e) {
                            $dryRunAdaptationErrors[] = "{$table}: " . $e->getMessage();
                        }
                    }
                }
            }

            if (!empty($duplicatePkErrors)) {
                throw new RuntimeException('Terdeteksi duplikasi Primary Key di dalam arsip: ' . implode(', ', $duplicatePkErrors));
            }
            if (!empty($dryRunAdaptationErrors)) {
                throw new RuntimeException('Gagal simulasi adaptasi skema data: ' . implode(' | ', array_slice($dryRunAdaptationErrors, 0, 5)));
            }

            // Cek integritas relasi Foreign Key antar tabel di dalam arsip
            $fkViolations = [];
            if (!empty($tablePayloads)) {
                $fkViolations = $this->validateArchiveForeignKeyIntegrity($tablePayloads);
                if (!empty($fkViolations)) {
                    throw new RuntimeException(
                        'Integritas relasi Foreign Key tidak valid pada arsip: ' . implode(' | ', array_slice($fkViolations, 0, 5))
                    );
                }
            }

            $mediaList = [];
            $mediaManifestRaw = $reader['get']('media_manifest.json');
            if ($mediaManifestRaw !== false && $mediaManifestRaw !== null) {
                $decodedMedia = json_decode((string) $mediaManifestRaw, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedMedia)) {
                    throw new RuntimeException('Berkas media_manifest.json di dalam arsip rusak atau tidak valid JSON.');
                }
                $mediaList = $decodedMedia;
            } elseif (in_array($lingkup, ['full', 'media'], true) && (int) ($manifest['media_count'] ?? 0) > 0) {
                throw new RuntimeException('Berkas media_manifest.json hilang padahal manifest mencatat adanya berkas media.');
            }

            // Verifikasi ketat isi biner, dekripsi, ukuran byte, dan SHA-256 setiap berkas media di dalam arsip
            $verifiedMediaItems = 0;
            $verifiedMediaBytes = 0;
            $mediaIntegrityErrors = [];

            foreach ($mediaList as $item) {
                $entry = $item['zip_entry'] ?? null;
                $label = $item['original_name'] ?? $entry ?? 'media_tanpa_nama';
                if (!is_string($entry) || $entry === '' || str_contains($entry, '..') || str_contains($entry, '\\') || str_starts_with($entry, '/')) {
                    $mediaIntegrityErrors[] = "{$label} (path entri arsip tidak aman)";
                    continue;
                }
                if (!$reader['exists']($entry)) {
                    $mediaIntegrityErrors[] = "{$label} (entri arsip hilang)";
                    continue;
                }

                $targetPath = (string) ($item['path'] ?? '');
                if ($targetPath === '' || str_contains($targetPath, '..') || str_contains($targetPath, '\\') || str_starts_with($targetPath, '/')) {
                    $mediaIntegrityErrors[] = "{$label} (path tujuan penyimpanan tidak valid)";
                    continue;
                }

                if (!$isSuperAdmin) {
                    $itemCategory = strtolower((string) ($item['category'] ?? 'lainnya'));
                    if (in_array($itemCategory, ['backup', 'restore_log', 'bukti_pembayaran_langganan'], true)) {
                        $mediaIntegrityErrors[] = "{$label} (kategori berkas terproteksi tidak boleh dipulihkan oleh tenant)";
                        continue;
                    }
                    if ($backupTenantId && ($item['unit_sppg_id'] ?? null) !== null && (int) $item['unit_sppg_id'] !== (int) $requesterUnitId) {
                        $mediaIntegrityErrors[] = "{$label} (media bukan milik Unit SPPG Anda)";
                        continue;
                    }
                    if (!empty($item['uuid'])) {
                        $existingFile = TenantFile::withTrashed()->where('uuid', $item['uuid'])->first(['unit_sppg_id']);
                        if ($existingFile && (int) ($existingFile->unit_sppg_id ?? -1) !== (int) $requesterUnitId) {
                            $mediaIntegrityErrors[] = "{$label} (UUID bertabrakan dengan berkas Unit SPPG lain atau berkas platform)";
                            continue;
                        }
                    }
                    $pathCollision = TenantFile::withTrashed()
                        ->where('path', $targetPath)
                        ->where(function ($q) use ($requesterUnitId) {
                            $q->whereNull('unit_sppg_id')
                              ->orWhere('unit_sppg_id', '!=', (int) $requesterUnitId);
                        })
                        ->exists();
                    if ($pathCollision) {
                        $mediaIntegrityErrors[] = "{$label} (path penyimpanan bertabrakan dengan berkas milik lain)";
                        continue;
                    }
                }

                $binary = $reader['get']($entry);
                if ($binary === false || $binary === null) {
                    $mediaIntegrityErrors[] = "{$label} (gagal dibaca/didekripsi)";
                    continue;
                }

                $actualLen = strlen($binary);
                if (isset($item['size_bytes']) && (int) $item['size_bytes'] !== $actualLen) {
                    $mediaIntegrityErrors[] = "{$label} (ukuran tidak cocok: arsip {$actualLen}B, manifest {$item['size_bytes']}B)";
                    continue;
                }

                if (!empty($item['sha256_hash'])) {
                    $actualHash = hash('sha256', $binary);
                    if (!hash_equals(strtolower((string) $item['sha256_hash']), strtolower($actualHash))) {
                        $mediaIntegrityErrors[] = "{$label} (checksum SHA-256 korup/tidak cocok)";
                        continue;
                    }
                }

                $verifiedMediaItems++;
                $verifiedMediaBytes += $actualLen;
            }

            $storageAssets = $reader['listPrefix']('storage_assets/');
            $verifiedStorageAssets = 0;
            foreach ($storageAssets as $assetEntry) {
                $assetBin = $reader['get']($assetEntry);
                if ($assetBin === false || $assetBin === null) {
                    $mediaIntegrityErrors[] = "{$assetEntry} (aset lokal gagal dibaca)";
                    continue;
                }
                $verifiedStorageAssets++;
                $verifiedMediaBytes += strlen($assetBin);
            }

            if (!empty($mediaIntegrityErrors)) {
                $sampleErrors = implode('; ', array_slice($mediaIntegrityErrors, 0, 5));
                $extraCount = count($mediaIntegrityErrors) > 5 ? ' (+' . (count($mediaIntegrityErrors) - 5) . ' lainnya)' : '';
                throw new RuntimeException("Validasi integritas berkas media gagal: {$sampleErrors}{$extraCount}");
            }

            $totalVerifiedMedia = $verifiedMediaItems + $verifiedStorageAssets;
            if (in_array($lingkup, ['full', 'media'], true) && isset($manifest['media_count']) && (int) $manifest['media_count'] !== $totalVerifiedMedia) {
                throw new RuntimeException(
                    "Jumlah berkas media tidak sesuai manifest (tercatat {$manifest['media_count']}, terverifikasi {$totalVerifiedMedia})."
                );
            }

            $includedUnits = $this->resolveIncludedUnitsFromArchive($manifest, $tablePayloads, $mediaList);

            if ($mode === 'dry_run') {
                $adaptCount = count($schemaAdaptations);
                $adaptNote = $adaptCount > 0
                    ? " Terdeteksi {$adaptCount} tabel dengan penyesuaian skema otomatis."
                    : ' Seluruh skema tabel cocok 100% tanpa perlu penyesuaian kolom.';

                $unitNamesList = array_map(
                    fn ($u) => trim(($u['nama'] ?? 'SPPG') . (!empty($u['id_sppg']) ? " ({$u['id_sppg']})" : '')),
                    $includedUnits
                );
                $manifestScopeDetail = $backupIsFullPlatform
                    ? 'Semua SPPG (' . count($includedUnits) . ' unit terjaring' . (!empty($unitNamesList) ? ': ' . implode(', ', array_slice($unitNamesList, 0, 5)) . (count($unitNamesList) > 5 ? ', +' . (count($unitNamesList) - 5) . ' lainnya' : '') : '') . ')'
                    : ('Unit SPPG ' . ($unitNamesList[0] ?? '#' . ($backupTenantId ?? '-')));

                $checks = [
                    [
                        'key' => 'manifest',
                        'label' => 'Keaslian Manifest & Cakupan SPPG',
                        'passed' => true,
                        'detail' => $manifestScopeDetail . ' • Format SIPEGE v' . ($manifest['version'] ?? '3.0'),
                    ],
                    [
                        'key' => 'database_json',
                        'label' => 'Integritas JSON, Primary Key & Kecocokan Jumlah Baris',
                        'passed' => true,
                        'detail' => count($verifiedTables) . ' tabel • ' . number_format(array_sum($verifiedTables), 0, ',', '.') . ' baris cocok 100% dengan manifest',
                    ],
                    [
                        'key' => 'fk_integrity',
                        'label' => 'Integritas Relasi Foreign Key & Simulasi Tipe Kolom',
                        'passed' => true,
                        'detail' => 'Seluruh relasi induk-anak valid & konversi skema siap dieksekusi' . ($adaptCount > 0 ? " ({$adaptCount} tabel diadaptasi)" : ''),
                    ],
                    [
                        'key' => 'media_sha256',
                        'label' => 'Keutuhan Fisik Biner & Checksum SHA-256 Media',
                        'passed' => true,
                        'detail' => $totalVerifiedMedia . ' berkas media (' . number_format($verifiedMediaBytes / 1048576, 2, ',', '.') . ' MB) terverifikasi SHA-256 utuh',
                    ],
                ];

                return [
                    'mode' => 'dry_run',
                    'valid' => true,
                    'archive_sha256' => $archiveSha256,
                    'manifest' => $manifest,
                    'included_units' => $includedUnits,
                    'verified_tables' => $verifiedTables,
                    'total_tables' => count($verifiedTables),
                    'total_rows' => array_sum($verifiedTables),
                    'media_count' => $totalVerifiedMedia,
                    'media_bytes' => $verifiedMediaBytes,
                    'schema_adaptations' => $schemaAdaptations,
                    'checks' => $checks,
                    'message' => 'Validasi ketat berhasil! Seluruh ' . count($verifiedTables) . ' tabel, relasi FK, struktur JSON, dan ' . $totalVerifiedMedia . ' berkas media (SHA-256) terverifikasi utuh.' . $adaptNote,
                ];
            }

            // Mode DIRECT RESTORE:
            self::acquireRestoreLock([
                'started_at' => now()->toIso8601String(),
                'user_id' => $executorUserId,
                'message' => 'Sistem sedang dalam pemeliharaan dan pemulihan data oleh Administrator.',
            ]);
            $archiveUnitIds = array_values(array_unique(array_filter(
                array_map(fn ($u) => (int) ($u['id'] ?? 0), $includedUnits),
                fn ($id) => $id > 0
            )));

            if ($isSuperAdmin && $targetRestoreUnitIds !== null) {
                $selectedIds = array_values(array_unique(array_filter(array_map('intval', $targetRestoreUnitIds), fn ($id) => $id > 0)));
                if (!empty($archiveUnitIds)) {
                    $selectedIds = array_values(array_intersect($selectedIds, $archiveUnitIds));
                    if (empty($selectedIds)) {
                        throw new RuntimeException('Pilih minimal 1 Unit SPPG valid dari arsip untuk dipulihkan.');
                    }
                    $allArchiveUnitsChosen = empty(array_diff($archiveUnitIds, $selectedIds));
                } else {
                    $allArchiveUnitsChosen = true;
                }
                $restoreAsFullPlatform = $backupIsFullPlatform && $allArchiveUnitsChosen;
                $targetTenantIds = $restoreAsFullPlatform ? [] : $selectedIds;
                $effectiveIncludedUnits = $restoreAsFullPlatform
                    ? $includedUnits
                    : array_values(array_filter($includedUnits, fn ($u) => in_array((int) ($u['id'] ?? 0), $targetTenantIds, true)));
            } else {
                $restoreAsFullPlatform = $backupIsFullPlatform && $isSuperAdmin;
                if (!$restoreAsFullPlatform) {
                    $targetTenantIds = $isSuperAdmin
                        ? (!empty($backupUnitIds) ? $backupUnitIds : ($requesterUnitId ? [$requesterUnitId] : []))
                        : ($requesterUnitId ? [$requesterUnitId] : []);
                } else {
                    $targetTenantIds = [];
                }
                $effectiveIncludedUnits = $includedUnits;
            }

            if (!$restoreAsFullPlatform && empty($targetTenantIds)) {
                throw new RuntimeException('Tenant tujuan pemulihan tidak valid.');
            }
            $primarySingleTenantId = count($targetTenantIds) === 1 ? $targetTenantIds[0] : null;

            $restoredRows = 0;
            $restoredTablesCount = 0;
            $sequencesReset = 0;
            $appliedAdaptations = $schemaAdaptations;

            // Urutkan tabel berdasarkan ketergantungan FK (parent -> child untuk insert, balik untuk delete)
            $orderedTables = $this->orderTablesTopologically(array_keys($tablePayloads));
            $deleteOrder = array_reverse($orderedTables);
            $totalOrdered = max(1, count($orderedTables));

            $report(25, 'restore_db', 'Memulai transaksi pemulihan database...');

            $userIdRemap = [];
            if (!empty($orderedTables)) {
                $driver = config('database.default');
                // SQLite mengabaikan PRAGMA foreign_keys bila dijalankan di dalam transaksi aktif
                if ($driver === 'sqlite') {
                    DB::statement('PRAGMA foreign_keys = OFF');
                }

                try {
                    DB::transaction(function () use (
                        $orderedTables,
                        $deleteOrder,
                        $totalOrdered,
                        $tablePayloads,
                        $targetTenantIds,
                        $restoreAsFullPlatform,
                        $isSuperAdmin,
                        $executorUserId,
                        &$userIdRemap,
                        $driver,
                        $report,
                        &$restoredRows,
                        &$restoredTablesCount,
                        &$sequencesReset,
                        &$appliedAdaptations
                    ) {
                        $this->applyTransactionFkBypass($driver);
                        $deferredUserUnits = [];

                        // Tahap 1: Hapus data lama sesuai cakupan (urutan anak -> induk)
                    foreach ($deleteOrder as $dIdx => $table) {
                        if (!Schema::hasTable($table)) {
                            continue;
                        }
                        if ($dIdx === 0 || ($dIdx + 1) % 5 === 0) {
                            $pct = 26 + (int) round((($dIdx + 1) / $totalOrdered) * 14); // 26% -> 40%
                            $report($pct, 'restore_db', "Menyiapkan tabel {$table}...");
                        }
                        $hasArchiveRows = !empty($tablePayloads[$table]);
                        $this->deleteExistingRowsForRestore($table, $targetTenantIds, $restoreAsFullPlatform, $hasArchiveRows);
                    }

                    // Tahap 2: Sisipkan ulang seluruh data + penyesuaian skema & tipe otomatis (urutan induk -> anak)
                    foreach ($orderedTables as $tIdx => $table) {
                        if (!Schema::hasTable($table)) {
                            continue;
                        }

                        $pct = 41 + (int) round((($tIdx + 1) / $totalOrdered) * 29); // 41% -> 70%
                        $report($pct, 'restore_db', "Memulihkan tabel {$table} (" . ($tIdx + 1) . "/{$totalOrdered})...", [
                            'current' => $table,
                            'done' => $tIdx + 1,
                            'total' => $totalOrdered,
                        ]);

                        $rows = $tablePayloads[$table] ?? [];
                        if (!$restoreAsFullPlatform && !empty($targetTenantIds)) {
                            $rows = $this->filterRowsForTenantRestore($table, $rows, $targetTenantIds, $tablePayloads, $isSuperAdmin);
                        }

                        if ($table === 'tenant_files') {
                            // Jangan pernah sisipkan record backup / restore_log dari arsip agar histori tetap utuh
                            $rows = array_values(array_filter($rows, fn ($r) => !in_array($r['category'] ?? '', ['backup', 'restore_log'], true)));
                        }

                        if (empty($rows)) {
                            $restoredTablesCount++;
                            continue;
                        }

                        $prepared = $this->adaptRowsForTargetTable($table, $rows);
                        $adaptedRows = $prepared['rows'];
                        if (!empty($prepared['adaptations'])) {
                            $appliedAdaptations[$table] = $prepared['adaptations'];
                        }

                        if ($table !== 'users' && !empty($adaptedRows)) {
                            $adaptedRows = $this->remapOrphanUserForeignKeys($adaptedRows, $executorUserId, $userIdRemap);
                        }

                        if (empty($adaptedRows)) {
                            $restoredTablesCount++;
                            continue;
                        }

                        $colCount = count($adaptedRows[0]);
                        $chunkSize = max(20, min(200, intdiv(5000, max(1, $colCount))));

                        if (!$restoreAsFullPlatform && !$isSuperAdmin && in_array($table, ['users', 'unit_sppg', 'pengaturan_layanans'], true)) {
                            // Jangan izinkan pemulihan non-platform oleh tenant admin menimpa akun user, status langganan unit, atau pengaturan layanan global.
                            continue;
                        }

                        if (!$restoreAsFullPlatform && $isSuperAdmin && $table === 'pengaturan_layanans') {
                            continue;
                        }

                        if (!$restoreAsFullPlatform && $isSuperAdmin && $table === 'unit_sppg') {
                            foreach ($adaptedRows as $row) {
                                if (isset($row['id']) && in_array((int) $row['id'], $targetTenantIds, true)) {
                                    DB::table('unit_sppg')->updateOrInsert(['id' => $row['id']], $row);
                                    $restoredRows++;
                                }
                            }
                        } elseif (!$restoreAsFullPlatform && $isSuperAdmin && $table === 'users') {
                            foreach ($adaptedRows as $row) {
                                if (($row['role'] ?? '') === \App\Models\User::ROLE_SUPERADMIN) {
                                    continue;
                                }
                                $email = trim((string) ($row['email'] ?? ''));
                                if ($email !== '' && isset($row['id'])) {
                                    $existingByEmail = DB::table('users')->where('email', $email)->first();
                                    if ($existingByEmail && (int) $existingByEmail->id !== (int) $row['id']) {
                                        $userIdRemap[(int) $row['id']] = (int) $existingByEmail->id;
                                        if (($existingByEmail->role ?? '') !== \App\Models\User::ROLE_SUPERADMIN && in_array((int) ($row['unit_sppg_id'] ?? 0), $targetTenantIds, true)) {
                                            $updateRow = $row;
                                            unset($updateRow['id']);
                                            DB::table('users')->where('id', $existingByEmail->id)->update($updateRow);
                                            $restoredRows++;
                                        }
                                        continue;
                                    }
                                }
                                if (isset($row['id']) && in_array((int) ($row['unit_sppg_id'] ?? 0), $targetTenantIds, true)) {
                                    DB::table('users')->updateOrInsert(['id' => $row['id']], $row);
                                    $restoredRows++;
                                } elseif (isset($row['id'])) {
                                    DB::table('users')->insertOrIgnore([$row]);
                                }
                            }
                        } elseif ($table === 'pengaturan_layanans') {
                            foreach ($adaptedRows as $row) {
                                DB::table('pengaturan_layanans')->updateOrInsert(['id' => $row['id']], $row);
                                $restoredRows++;
                            }
                        } elseif ($table === 'kategori_kpm' && !$restoreAsFullPlatform) {
                            foreach ($adaptedRows as $row) {
                                if (($row['unit_sppg_id'] ?? null) === null) {
                                    DB::table('kategori_kpm')->insertOrIgnore([$row]);
                                } elseif (in_array((int) $row['unit_sppg_id'], $targetTenantIds, true)) {
                                    $rowUnitId = (int) $row['unit_sppg_id'];
                                    $existingOwner = DB::table('kategori_kpm')->where('id', $row['id'])->value('unit_sppg_id');
                                    if ($existingOwner !== null && (int) $existingOwner !== $rowUnitId) {
                                        continue;
                                    }
                                    DB::table('kategori_kpm')->updateOrInsert(
                                        ['id' => $row['id'], 'unit_sppg_id' => $rowUnitId],
                                        $row
                                    );
                                    $restoredRows++;
                                }
                            }
                        } else {
                            if ($restoreAsFullPlatform && $table === 'users') {
                                foreach ($adaptedRows as &$uRow) {
                                    if (!empty($uRow['id']) && array_key_exists('unit_sppg_id', $uRow) && $uRow['unit_sppg_id'] !== null) {
                                        $deferredUserUnits[(int) $uRow['id']] = (int) $uRow['unit_sppg_id'];
                                        $uRow['unit_sppg_id'] = null;
                                    }
                                }
                                unset($uRow);
                            }

                            foreach (array_chunk($adaptedRows, $chunkSize) as $chunk) {
                                DB::table($table)->insert($chunk);
                                $restoredRows += count($chunk);
                            }
                        }

                        $restoredTablesCount++;
                    }

                    // Pulihkan relasi siklis users.unit_sppg_id setelah tabel unit_sppg tersedia
                    if ($restoreAsFullPlatform && !empty($deferredUserUnits) && Schema::hasTable('unit_sppg')) {
                        $validUnitIds = array_flip(DB::table('unit_sppg')->pluck('id')->map(fn ($id) => (int) $id)->all());
                        foreach ($deferredUserUnits as $uid => $unitFkId) {
                            if (isset($validUnitIds[$unitFkId])) {
                                DB::table('users')->where('id', $uid)->update(['unit_sppg_id' => $unitFkId]);
                            }
                        }
                    }

                    // Tahap 3: Sinkronkan ulang sequence PostgreSQL / SQLite agar insert baru setelah restore tidak bentrok PK
                    $report(74, 'sequences', 'Menyinkronkan ulang sequence ID database...');
                    $sequencesReset = $this->resetDatabaseSequences($orderedTables);

                    $this->restoreTransactionFkChecks($driver);
                    });
                } finally {
                    if ($driver === 'sqlite') {
                        DB::statement('PRAGMA foreign_keys = ON');
                    }
                }
            }

            // Refresh ulang seluruh konfigurasi layanan & cache paket/hak akses/unit setelah database dipulihkan
            // (database_config.json lokal tetap dipertahankan agar koneksi ke DB target aktif tidak terputus)
            StorageConfigService::applyConfig(true);
            MailConfigService::applyConfig();
            Cache::forget(PaketLanggananService::CACHE_KEY);
            Cache::forget('fatsecret_access_token');
            HakAksesService::clearCache();

            $cacheUnitIds = $restoreAsFullPlatform && Schema::hasTable('unit_sppg')
                ? DB::table('unit_sppg')->pluck('id')->map(fn ($id) => (int) $id)->all()
                : $targetTenantIds;
            foreach ($cacheUnitIds as $cid) {
                \App\Http\Middleware\HandleInertiaRequests::forgetUnitCache((int) $cid);
            }
            if (Schema::hasTable('users')) {
                $affectedUserQuery = DB::table('users');
                if (!$restoreAsFullPlatform && !empty($cacheUnitIds)) {
                    $affectedUserQuery->whereIn('unit_sppg_id', $cacheUnitIds);
                }
                foreach ($affectedUserQuery->pluck('id') as $uid) {
                    \App\Http\Middleware\HandleInertiaRequests::forgetUserJabatanCache((int) $uid);
                }
            }

            // Tahap 4: Pulihkan berkas media & sesuaikan kolom disk di tenant_files dengan penyimpanan aktif sekarang
            $mediaToRestore = $mediaList;
            if (!$restoreAsFullPlatform && !empty($targetTenantIds)) {
                $mediaToRestore = array_values(array_filter($mediaList, function ($item) use ($targetTenantIds, $primarySingleTenantId, $isSuperAdmin) {
                    $itemCategory = strtolower((string) ($item['category'] ?? 'lainnya'));
                    if (!$isSuperAdmin && in_array($itemCategory, ['backup', 'restore_log', 'bukti_pembayaran_langganan'], true)) {
                        return false;
                    }
                    $itemUnitId = isset($item['unit_sppg_id']) && $item['unit_sppg_id'] !== null ? (int) $item['unit_sppg_id'] : null;
                    if ($itemUnitId !== null) {
                        return in_array($itemUnitId, $targetTenantIds, true);
                    }
                    return $primarySingleTenantId !== null;
                }));
            }

            $validMediaUserIds = Schema::hasTable('users')
                ? array_flip(DB::table('users')->pluck('id')->map(fn ($id) => (int) $id)->all())
                : [];
            $mediaRestored = 0;
            $totalMediaRestore = max(1, count($mediaToRestore));
            foreach ($mediaToRestore as $mIdx => $item) {
                $pct = 78 + (int) round((($mIdx + 1) / $totalMediaRestore) * 18); // 78% -> 96%
                if ($mIdx === 0 || ($mIdx + 1) % 3 === 0 || ($mIdx + 1) === count($mediaToRestore)) {
                    $report($pct, 'restore_media', 'Memulihkan media ' . ($item['original_name'] ?? 'berkas') . ' (' . ($mIdx + 1) . "/{$totalMediaRestore})...", [
                        'current' => $item['original_name'] ?? '',
                        'done' => $mIdx + 1,
                        'total' => $totalMediaRestore,
                    ]);
                }

                $zipEntry = $item['zip_entry'] ?? null;
                if (!$zipEntry) {
                    continue;
                }

                $binary = $reader['get']($zipEntry);
                if ($binary === false || $binary === null) {
                    continue;
                }

                $visibility = ($item['visibility'] ?? 'private') === 'public' ? 'public' : 'private';
                $targetDisk = $visibility === 'public'
                    ? StorageConfigService::getTenantPublicDisk()
                    : StorageConfigService::getTenantPrivateDisk();
                $targetPath = ltrim(str_replace(['..', '\\'], ['', '/'], (string) ($item['path'] ?? '')), '/');
                if ($targetPath === '') {
                    continue;
                }

                $itemUnitId = isset($item['unit_sppg_id']) && $item['unit_sppg_id'] !== null ? (int) $item['unit_sppg_id'] : null;
                $restoredUnitId = $restoreAsFullPlatform
                    ? ($itemUnitId ?? $primarySingleTenantId)
                    : ($itemUnitId && in_array($itemUnitId, $targetTenantIds, true) ? $itemUnitId : $primarySingleTenantId);

                if (!$isSuperAdmin && $primarySingleTenantId) {
                    if (!empty($item['uuid'])) {
                        $existingFile = TenantFile::withTrashed()->where('uuid', $item['uuid'])->first(['unit_sppg_id']);
                        if ($existingFile && (int) ($existingFile->unit_sppg_id ?? -1) !== (int) $primarySingleTenantId) {
                            continue;
                        }
                    }
                    $pathCollision = TenantFile::withTrashed()
                        ->where('path', $targetPath)
                        ->where(function ($q) use ($primarySingleTenantId) {
                            $q->whereNull('unit_sppg_id')
                              ->orWhere('unit_sppg_id', '!=', (int) $primarySingleTenantId);
                        })
                        ->exists();
                    if ($pathCollision) {
                        continue;
                    }
                }

                Storage::disk($targetDisk)->put($targetPath, $binary, [
                    'visibility' => $visibility,
                    'ContentType' => $item['mime_type'] ?? 'application/octet-stream',
                ]);

                $restoredMeta = $item['metadata'] ?? null;
                if (is_string($restoredMeta)) {
                    $restoredMeta = json_decode($restoredMeta, true);
                }

                $rawUploadedBy = isset($item['uploaded_by']) && $item['uploaded_by'] !== null && $item['uploaded_by'] !== ''
                    ? (int) $item['uploaded_by']
                    : null;
                $resolvedUploadedBy = null;
                if ($rawUploadedBy !== null) {
                    if (isset($userIdRemap[$rawUploadedBy]) && isset($validMediaUserIds[$userIdRemap[$rawUploadedBy]])) {
                        $resolvedUploadedBy = $userIdRemap[$rawUploadedBy];
                    } elseif (isset($validMediaUserIds[$rawUploadedBy])) {
                        $resolvedUploadedBy = $rawUploadedBy;
                    } elseif ($executorUserId && isset($validMediaUserIds[(int) $executorUserId])) {
                        $resolvedUploadedBy = (int) $executorUserId;
                    }
                }

                TenantFile::withTrashed()->updateOrCreate(
                    ['uuid' => $item['uuid']],
                    [
                        'unit_sppg_id' => $restoredUnitId,
                        'uploaded_by' => $resolvedUploadedBy,
                        'disk' => $targetDisk,
                        'path' => $targetPath,
                        'original_name' => $item['original_name'],
                        'extension' => $item['extension'] ?? null,
                        'mime_type' => $item['mime_type'] ?? null,
                        'size_bytes' => $item['size_bytes'] ?? strlen($binary),
                        'sha256_hash' => $item['sha256_hash'] ?? hash('sha256', $binary),
                        'category' => $item['category'] ?? 'lainnya',
                        'visibility' => $visibility,
                        'fileable_type' => $item['fileable_type'] ?? null,
                        'fileable_id' => $item['fileable_id'] ?? null,
                        'metadata' => is_array($restoredMeta) ? $restoredMeta : null,
                        'deleted_at' => !empty($item['deleted_at']) ? $item['deleted_at'] : null,
                    ]
                );

                $mediaRestored++;
            }

            // Pulihkan storage_assets/ hanya untuk Superadmin full platform, dengan allowlist ekstensi aman
            if ($restoreAsFullPlatform) {
                $allowedAssetExts = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'pdf', 'xlsx', 'xls', 'csv', 'docx', 'doc'];
                foreach ($storageAssets as $assetEntry) {
                    $binary = $reader['get']($assetEntry);
                    if ($binary === false || $binary === null) {
                        continue;
                    }
                    $relPath = substr($assetEntry, strlen('storage_assets/'));
                    $relPath = ltrim(str_replace(['..', '\\'], ['', '/'], $relPath), '/');
                    if ($relPath === '') {
                        continue;
                    }
                    $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedAssetExts, true)) {
                        continue;
                    }
                    $dest = storage_path('app/public/' . $relPath);
                    $destDir = dirname($dest);
                    if (!is_dir($destDir)) {
                        @mkdir($destDir, 0755, true);
                    }
                    if (@file_put_contents($dest, $binary) !== false) {
                        $mediaRestored++;
                    }
                }
            }

            $activeDriverLabel = StorageConfigService::isCloudActive() ? 'Cloudflare R2' : 'Lokal';

            return [
                'mode' => 'direct',
                'valid' => true,
                'manifest' => $manifest,
                'is_full_restore' => $restoreAsFullPlatform,
                'restored_unit_ids' => $targetTenantIds,
                'included_units' => $effectiveIncludedUnits,
                'restored_tables' => $restoredTablesCount,
                'restored_rows' => $restoredRows,
                'media_restored' => $mediaRestored,
                'sequences_reset' => $sequencesReset,
                'schema_adaptations' => $appliedAdaptations,
                'message' => "Pemulihan selesai sempurna! {$restoredRows} baris pada {$restoredTablesCount} tabel dan {$mediaRestored} berkas media berhasil dipulihkan (storage aktif: {$activeDriverLabel}).",
            ];
        } finally {
            self::releaseRestoreLock();
            $reader['close']();
        }
    }

    public static function restoreLockFilePath(): string
    {
        return storage_path('app/temp/restore_in_progress.json');
    }

    public static function acquireRestoreLock(array $meta = []): void
    {
        $path = self::restoreLockFilePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = array_merge([
            'started_at' => now()->toIso8601String(),
            'pid' => function_exists('getmypid') ? getmypid() : null,
            'message' => 'Sistem sedang dalam pemeliharaan dan pemulihan data.',
        ], $meta);
        @file_put_contents($path, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public static function releaseRestoreLock(): void
    {
        $path = self::restoreLockFilePath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function getActiveRestoreLock(): ?array
    {
        $path = self::restoreLockFilePath();
        if (!is_file($path)) {
            return null;
        }
        $mtime = @filemtime($path);
        // Pengaman: bersihkan lock basi (> 2 jam) agar sistem tidak terkunci permanen bila proses terhenti mendadak
        if ($mtime && (time() - $mtime) > 7200) {
            @unlink($path);
            return null;
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : ['started_at' => $mtime ? date('c', $mtime) : now()->toIso8601String()];
    }

    /**
     * Pratinjau rincian isi arsip cadangan (tabel, jumlah baris, kategori & daftar berkas media).
     */
    public function previewBackupArchive(
        TenantFile $file,
        ?string $password = null,
        ?int $requesterUnitId = null,
        bool $isSuperAdmin = false
    ): array {
        $meta = (array) ($file->metadata ?? []);
        $isEncrypted = (bool) ($meta['encrypted'] ?? false);

        // Jika terenkripsi & tidak ada password diberikan, gunakan ringkasan dari metadata bila tersedia
        if ($isEncrypted && trim((string) $password) === '' && (!empty($meta['table_counts']) || !empty($meta['media_preview_items']))) {
            $tableCounts = (array) ($meta['table_counts'] ?? []);
            $tables = [];
            foreach ($tableCounts as $tblName => $cnt) {
                $tables[] = [
                    'name' => $tblName,
                    'rows' => (int) $cnt,
                    'columns_count' => null,
                ];
            }
            usort($tables, fn ($a, $b) => strcmp($a['name'], $b['name']));

            return [
                'filename' => $file->original_name,
                'ukuran' => $file->size_formatted,
                'created_at' => self::formatWita($meta['created_at'] ?? $file->created_at, 'd M Y, H:i'),
                'lingkup' => $meta['lingkup'] ?? 'full',
                'tipe_badge' => $meta['tipe_badge'] ?? 'Cadangan Lengkap',
                'is_full_system' => (bool) ($meta['is_full_system'] ?? false),
                'included_units' => $this->resolveIncludedUnitsFromArchive($meta, [], []),
                'encrypted' => true,
                'unlocked' => false,
                'requires_password_for_live_inspect' => true,
                'lokasi' => $meta['lokasi'] ?? 'Penyimpanan Aktif',
                'dibuat_oleh' => $meta['dibuat_oleh'] ?? 'Administrator',
                'keterangan' => $meta['keterangan'] ?? '',
                'total_tables' => count($tables),
                'total_rows' => (int) ($meta['total_rows'] ?? array_sum($tableCounts)),
                'media_count' => (int) ($meta['media_count'] ?? 0),
                'media_bytes' => (int) ($meta['media_bytes'] ?? 0),
                'tables' => $tables,
                'media_by_category' => array_values((array) ($meta['media_summary'] ?? [])),
                'media_items' => array_values((array) ($meta['media_preview_items'] ?? [])),
            ];
        }

        $local = TenantPathResolver::copyTenantFileToLocalReadable($file);
        if (!$local) {
            throw new RuntimeException('Berkas arsip fisik tidak dapat dibaca dari penyimpanan.');
        }

        try {
            $format = $this->detectArchiveFormat($local['path'], $file->original_name);
            $reader = $this->openArchiveReader($local['path'], $format, $password);

            try {
                $manifestRaw = $reader['get']('manifest.json');
                if ($manifestRaw === false || $manifestRaw === null) {
                    throw new RuntimeException($isEncrypted
                        ? 'Kata sandi enkripsi salah atau berkas manifest tidak terbaca.'
                        : 'Berkas arsip tidak valid (manifest.json tidak ditemukan).');
                }

                $manifest = json_decode((string) $manifestRaw, true);
                if (!is_array($manifest) || ($manifest['app'] ?? '') !== 'SIPEGE') {
                    throw new RuntimeException('Format manifest bukan arsip resmi SIPEGE.');
                }

                if (!$isSuperAdmin) {
                    $backupTenantId = isset($manifest['tenant_id']) && $manifest['tenant_id'] !== null ? (int) $manifest['tenant_id'] : null;
                    $backupUnitIds = array_values(array_unique(array_filter(array_map('intval', (array) ($manifest['unit_sppg_ids'] ?? [])), fn ($id) => $id > 0)));
                    if (empty($backupUnitIds) && $backupTenantId) {
                        $backupUnitIds = [$backupTenantId];
                    }
                    if (!$requesterUnitId || !empty($manifest['is_full_system']) || count($backupUnitIds) !== 1 || $backupUnitIds[0] !== (int) $requesterUnitId) {
                        throw new RuntimeException('Anda tidak berhak melihat isi arsip milik Unit SPPG lain, multi-SPPG, atau Semua SPPG.');
                    }
                }

                $schemaMeta = [];
                $schemaRaw = $reader['get']('schema_meta.json');
                if ($schemaRaw !== false && $schemaRaw !== null) {
                    $schemaDecoded = json_decode((string) $schemaRaw, true);
                    $schemaMeta = (array) ($schemaDecoded['tables'] ?? []);
                }

                $tables = [];
                foreach ((array) ($manifest['table_counts'] ?? []) as $tblName => $cnt) {
                    $colsCount = isset($schemaMeta[$tblName]['columns']) ? count($schemaMeta[$tblName]['columns']) : null;
                    $tables[] = [
                        'name' => $tblName,
                        'rows' => (int) $cnt,
                        'columns_count' => $colsCount,
                    ];
                }
                usort($tables, fn ($a, $b) => strcmp($a['name'], $b['name']));

                $mediaItems = [];
                $byCategory = [];
                $mediaRaw = $reader['get']('media_manifest.json');
                if ($mediaRaw !== false && $mediaRaw !== null) {
                    $list = json_decode((string) $mediaRaw, true) ?: [];
                    foreach ($list as $m) {
                        $cat = $m['category'] ?? 'lainnya';
                        $sz = (int) ($m['size_bytes'] ?? 0);
                        if (!isset($byCategory[$cat])) {
                            $byCategory[$cat] = ['category' => $cat, 'count' => 0, 'bytes' => 0];
                        }
                        $byCategory[$cat]['count']++;
                        $byCategory[$cat]['bytes'] += $sz;
                        $mediaItems[] = [
                            'original_name' => $m['original_name'] ?? basename((string) ($m['path'] ?? '')),
                            'category' => $cat,
                            'mime_type' => $m['mime_type'] ?? null,
                            'size_bytes' => $sz,
                            'path' => $m['path'] ?? '',
                        ];
                    }
                }

                $rawUnitJson = $reader['get']('database/unit_sppg.json');
                $unitPayloads = [];
                if ($rawUnitJson !== false && $rawUnitJson !== null) {
                    $decodedUnits = json_decode((string) $rawUnitJson, true);
                    if (is_array($decodedUnits)) {
                        $unitPayloads['unit_sppg'] = $decodedUnits;
                    }
                }
                $previewMediaList = [];
                if ($mediaRaw !== false && $mediaRaw !== null) {
                    $previewMediaList = json_decode((string) $mediaRaw, true) ?: [];
                }
                $previewIncludedUnits = $this->resolveIncludedUnitsFromArchive($manifest, $unitPayloads, $previewMediaList);

                return [
                    'filename' => $file->original_name,
                    'ukuran' => $file->size_formatted,
                    'created_at' => self::formatWita($manifest['created_at'] ?? $file->created_at, 'd M Y, H:i'),
                    'lingkup' => $manifest['lingkup'] ?? ($meta['lingkup'] ?? 'full'),
                    'tipe_badge' => $meta['tipe_badge'] ?? $this->scopeBadge($manifest['lingkup'] ?? 'full'),
                    'is_full_system' => (bool) ($manifest['is_full_system'] ?? false),
                    'included_units' => $previewIncludedUnits,
                    'encrypted' => $isEncrypted,
                    'unlocked' => true,
                    'requires_password_for_live_inspect' => false,
                    'lokasi' => $meta['lokasi'] ?? 'Penyimpanan Aktif',
                    'dibuat_oleh' => $manifest['dibuat_oleh'] ?? ($meta['dibuat_oleh'] ?? 'Administrator'),
                    'keterangan' => $manifest['keterangan'] ?? '',
                    'db_driver' => $manifest['db_driver'] ?? null,
                    'applied_migrations_count' => $manifest['applied_migrations_count'] ?? null,
                    'total_tables' => count($tables),
                    'total_rows' => (int) ($manifest['total_rows'] ?? array_sum(array_column($tables, 'rows'))),
                    'media_count' => count($mediaItems) ?: (int) ($manifest['media_count'] ?? 0),
                    'media_bytes' => (int) ($manifest['media_bytes'] ?? 0),
                    'tables' => $tables,
                    'media_by_category' => array_values($byCategory),
                    'media_items' => $mediaItems,
                ];
            } finally {
                $reader['close']();
            }
        } finally {
            if (!empty($local['cleanup']) && is_file($local['path'])) {
                @unlink($local['path']);
            }
        }
    }

    /**
     * Daftar riwayat aktivitas Cadangan maupun Pemulihan dari registry TenantFile.
     */
    public function getBackupHistory(?int $unitId, bool $isSuperAdmin): array
    {
        $query = TenantFile::query()
            ->with('uploader')
            ->whereIn('category', ['backup', 'restore_log'])
            ->latest();

        if (!$isSuperAdmin) {
            if (!$unitId) {
                return [];
            }
            $query->where('unit_sppg_id', $unitId);
        }

        return $query->get()->map(function (TenantFile $file) use ($unitId) {
            $meta = (array) ($file->metadata ?? []);
            $isRestore = $file->category === 'restore_log';
            $jabatan = trim((string) ($meta['dibuat_oleh_jabatan'] ?? ''));
            if ($jabatan === '') {
                $jabatan = $file->uploader
                    ? self::resolveUserJabatan($file->uploader, $file->unit_sppg_id ?? $unitId)
                    : 'Administrator';
            }

            $namaPelaksana = trim((string) ($meta['dibuat_oleh'] ?? ($file->uploader?->nama_lengkap ?? 'Administrator')));

            return [
                'id' => $file->id,
                'uuid' => $file->uuid,
                'aktivitas' => $isRestore ? 'pemulihan' : 'cadangan',
                'aktivitas_label' => $isRestore ? 'Pemulihan' : 'Cadangan',
                'filename' => $file->original_name,
                'tipe' => $meta['tipe_label'] ?? ($isRestore ? 'Pemulihan Sistem' : 'Full System (DB + Media)'),
                'tipe_badge' => $meta['tipe_badge'] ?? ($isRestore ? 'Pemulihan Data' : 'Cadangan Lengkap'),
                'lingkup' => $meta['lingkup'] ?? 'full',
                'format_kompresi' => $meta['format_kompresi'] ?? (str_ends_with(strtolower((string) $file->original_name), '.tar.gz') ? 'tar_gz' : 'zip'),
                'is_full_system' => (bool) ($meta['is_full_system'] ?? false),
                'included_units' => $this->resolveIncludedUnitsFromArchive($meta, [], []),
                'ukuran' => $isRestore ? ($meta['archive_size_formatted'] ?? '-') : $file->size_formatted,
                'size_bytes' => $isRestore ? 0 : $file->size_bytes,
                'created_at' => self::formatWita($file->created_at, 'Y-m-d H:i:s'),
                'created_at_human' => self::formatWita($file->created_at, 'd M Y, H:i'),
                'dibuat_oleh' => $namaPelaksana,
                'dibuat_oleh_jabatan' => $jabatan,
                'status' => 'Berhasil',
                'lokasi' => $meta['lokasi'] ?? ($file->disk === 'backups' && StorageConfigService::isCloudActive() ? 'Cloudflare R2' : 'Penyimpanan Lokal'),
                'encrypted' => (bool) ($meta['encrypted'] ?? false),
                'keterangan' => $meta['keterangan'] ?? ($isRestore ? 'Pemulihan sistem SIPEGE.' : 'Arsip cadangan SIPEGE.'),
                'total_tables' => $meta['total_tables'] ?? ($meta['restored_tables'] ?? null),
                'total_rows' => $meta['total_rows'] ?? ($meta['restored_rows'] ?? null),
                'media_count' => $meta['media_count'] ?? ($meta['media_restored'] ?? null),
                'restored_tables' => $meta['restored_tables'] ?? null,
                'restored_rows' => $meta['restored_rows'] ?? null,
                'media_restored' => $meta['media_restored'] ?? null,
                'sequences_reset' => $meta['sequences_reset'] ?? null,
                'schema_adaptations' => $meta['schema_adaptations'] ?? [],
                'download_url' => $isRestore ? null : $file->download_url,
            ];
        })->values()->all();
    }

    /**
     * Catat riwayat pemulihan secara permanen agar tetap tampil di tab Riwayat.
     */
    public function recordRestoreLog(array $data): TenantFile
    {
        $uuid = \Illuminate\Support\Str::uuid()->toString();
        $manifest = (array) ($data['manifest'] ?? []);
        $lingkup = $manifest['lingkup'] ?? 'full';

        return TenantFile::create([
            'uuid' => $uuid,
            'unit_sppg_id' => $data['unit_sppg_id'] ?? null,
            'uploaded_by' => $data['user_id'] ?? null,
            'disk' => 'local',
            'path' => "audit/restore_{$uuid}.log",
            'original_name' => $data['filename'] ?? 'arsip_pemulihan.zip',
            'extension' => 'log',
            'mime_type' => 'application/json',
            'size_bytes' => 0,
            'sha256_hash' => null,
            'category' => 'restore_log',
            'visibility' => 'private',
            'metadata' => [
                'aktivitas' => 'pemulihan',
                'lingkup' => $lingkup,
                'tipe_label' => 'Pemulihan ' . $this->scopeLabel($lingkup),
                'tipe_badge' => 'Pemulihan ' . $this->scopeBadge($lingkup),
                'is_full_system' => (bool) ($manifest['is_full_system'] ?? false),
                'included_units' => array_values((array) ($data['included_units'] ?? ($manifest['included_units'] ?? []))),
                'dibuat_oleh' => $data['dibuat_oleh'] ?? 'Administrator SPPG',
                'dibuat_oleh_jabatan' => $data['dibuat_oleh_jabatan'] ?? 'Administrator',
                'keterangan' => $data['message'] ?? 'Pemulihan basis data & media selesai.',
                'lokasi' => StorageConfigService::isCloudActive() ? 'Cloudflare R2 (Cloud)' : 'Penyimpanan Lokal',
                'archive_size_formatted' => $data['archive_size_formatted'] ?? '-',
                'restored_tables' => (int) ($data['restored_tables'] ?? 0),
                'restored_rows' => (int) ($data['restored_rows'] ?? 0),
                'media_restored' => (int) ($data['media_restored'] ?? 0),
                'sequences_reset' => (int) ($data['sequences_reset'] ?? 0),
                'schema_adaptations' => (array) ($data['schema_adaptations'] ?? []),
                'sumber_pemulihan' => $data['sumber_pemulihan'] ?? 'riwayat',
            ],
        ]);
    }

    /**
     * Resolve jabatan pengguna secara konsisten dengan tampilan header aplikasi.
     */
    public static function resolveUserJabatan(?\App\Models\User $user, ?int $unitId = null): string
    {
        if (!$user) {
            return 'Administrator';
        }

        if ($user->isSuperAdmin()) {
            return '-';
        }

        if (!empty($user->jabatan)) {
            return (string) $user->jabatan;
        }

        $effectiveUnit = $unitId ?: ($user->unit_sppg_id ?? null);
        if (!$effectiveUnit) {
            try {
                $effectiveUnit = $user->getCachedUnitSppg()?->id;
            } catch (\Throwable $e) {
            }
        }

        try {
            $q = \App\Models\Petugas::query();
            if ($effectiveUnit) {
                $q->where('unit_sppg_id', $effectiveUnit);
            }
            if (!empty($user->nik) || !empty($user->email)) {
                $petugas = $q->where(function ($sub) use ($user) {
                    if (!empty($user->nik)) {
                        $sub->where('nik', $user->nik);
                    }
                    if (!empty($user->email)) {
                        $sub->orWhere('email', $user->email);
                    }
                })->first(['jabatan']);

                if ($petugas && !empty($petugas->jabatan)) {
                    return \App\Models\Petugas::normalizeJabatan((string) $petugas->jabatan) ?: $petugas->jabatan;
                }
            }
        } catch (\Throwable $e) {
        }

        return match ($user->role) {
            \App\Models\User::ROLE_ADMINISTRATOR => $effectiveUnit ? \App\Models\Petugas::JABATAN_KEPALA_SPPG : 'Administrator',
            \App\Models\User::ROLE_MEMBER => 'Member',
            \App\Models\User::ROLE_GUEST => 'Guest',
            default => 'Member',
        };
    }

    /**
     * Ambil & simpan konfigurasi jadwal pencadangan otomatis (default: Manual / Nonaktif).
     */
    public function getScheduleConfig(): array
    {
        $default = [
            'auto_backup' => false,
            'frekuensi' => 'harian',
            'jam_eksekusi' => '01:00',
            'retensi_hari' => 14,
            'simpan_cloud' => StorageConfigService::isCloudActive(),
            'tipe_default' => 'full',
            'last_scheduled_run_at' => null,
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
        $existing = $this->getScheduleConfig();
        $merged = array_merge($existing, $config);
        $merged['simpan_cloud'] = StorageConfigService::isCloudActive();

        $saved = PengaturanLayanan::updateOrCreate(
            ['kategori' => 'backup_schedule'],
            [
                'driver' => !empty($merged['auto_backup']) ? 'cron' : 'manual',
                'konfigurasi' => $merged,
                'is_active' => (bool) ($merged['auto_backup'] ?? false),
                'status_koneksi' => 'terhubung',
                'last_tested_at' => now(),
                'pesan_koneksi' => 'Jadwal pencadangan otomatis diperbarui.',
            ]
        );

        return (array) $saved->konfigurasi;
    }

    /**
     * Tandai waktu eksekusi terjadwal terakhir untuk mencegah eksekusi ganda pada jendela yang sama.
     */
    public function markScheduledRunNow(): void
    {
        $cfg = $this->getScheduleConfig();
        $cfg['last_scheduled_run_at'] = now()->toIso8601String();
        $this->saveScheduleConfig($cfg);
    }

    /**
     * Tentukan apakah pencadangan terjadwal sudah waktunya dijalankan berdasarkan frekuensi & jam_eksekusi.
     */
    public function isScheduledRunDueNow(): bool
    {
        $cfg = $this->getScheduleConfig();
        if (empty($cfg['auto_backup'])) {
            return false;
        }

        $now = now(self::WITA_TIMEZONE);
        $jamStr = trim((string) ($cfg['jam_eksekusi'] ?? '01:00'));
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', $jamStr, $m)) {
            $m = [0, 1, 0];
        }

        $targetToday = $now->copy()->setTime((int) $m[1], (int) $m[2], 0);
        if ($now->lt($targetToday)) {
            return false;
        }

        $lastRun = !empty($cfg['last_scheduled_run_at'])
            ? Carbon::parse($cfg['last_scheduled_run_at'])->timezone(self::WITA_TIMEZONE)
            : null;
        if ($lastRun && $lastRun->isSameDay($now)) {
            return false;
        }

        $freq = $cfg['frekuensi'] ?? 'harian';
        if ($freq === 'mingguan') {
            if ($lastRun && $lastRun->diffInDays($now) < 7) {
                return false;
            }
            // Bila belum pernah jalan, jalankan saat hari Minggu (0) atau sudah >= 7 hari
            if (!$lastRun && $now->dayOfWeek !== Carbon::SUNDAY) {
                return false;
            }
        } elseif ($freq === 'bulanan') {
            if ($lastRun && $lastRun->isSameMonth($now)) {
                return false;
            }
            if (!$lastRun && $now->day !== 1) {
                return false;
            }
        }

        return true;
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
            $tables = array_map(fn ($r) => $r->name, $rows);
        } elseif ($driver === 'pgsql') {
            $rows = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");
            $tables = array_map(fn ($r) => $r->tablename, $rows);
        } elseif ($driver === 'mysql') {
            $rows = DB::select('SHOW TABLES');
            foreach ($rows as $row) {
                $vals = array_values((array) $row);
                if (!empty($vals[0])) {
                    $tables[] = $vals[0];
                }
            }
        }

        return array_values(array_filter($tables, fn ($t) => !in_array($t, self::SKIP_TABLES, true)));
    }

    private function fetchTableRows(string $table, int|array|null $unitIds, bool $includeEncryptedSecrets = false): array
    {
        $query = DB::table($table);
        $ids = is_array($unitIds)
            ? array_values(array_unique(array_filter(array_map('intval', $unitIds), fn ($id) => $id > 0)))
            : ($unitIds ? [(int) $unitIds] : []);

        if (!$includeEncryptedSecrets && in_array($table, ['pengaturan_layanans', 'pengaturan_apis'], true)) {
            return [];
        }

        if (!empty($ids)) {
            if ($table === 'unit_sppg') {
                $query->whereIn('id', $ids);
            } elseif ($table === 'pengaturan_layanans') {
                // Konfigurasi layanan global hanya ikut di cakupan Platform Penuh yang terenkripsi
                return [];
            } elseif ($table === 'pengaturan_apis') {
                $query->whereIn('unit_sppg_id', $ids);
            } elseif ($table === 'users') {
                $unitOwnerIds = DB::table('unit_sppg')->whereIn('id', $ids)->pluck('user_id')->filter()->all();
                $query->where(function ($q) use ($ids, $unitOwnerIds) {
                    $q->whereIn('unit_sppg_id', $ids);
                    if (!empty($unitOwnerIds)) {
                        $q->orWhereIn('id', $unitOwnerIds);
                    }
                });
            } elseif ($table === 'kategori_kpm') {
                $query->where(function ($q) use ($ids) {
                    $q->whereIn('unit_sppg_id', $ids)->orWhereNull('unit_sppg_id');
                });
            } elseif ($table === 'tenant_files') {
                $query->whereNotIn('category', ['backup', 'restore_log', 'bukti_pembayaran_langganan'])
                    ->whereIn('unit_sppg_id', $ids);
            } elseif (Schema::hasColumn($table, 'unit_sppg_id')) {
                $query->whereIn('unit_sppg_id', $ids);
            } elseif (isset(self::TENANT_CHILD_SCOPES[$table])) {
                $spec = self::TENANT_CHILD_SCOPES[$table];
                $parentIds = DB::table($spec['parent'])
                    ->whereIn('unit_sppg_id', $ids)
                    ->pluck($spec['parent_pk'])
                    ->all();
                if (empty($parentIds)) {
                    return [];
                }
                $query->whereIn($spec['fk'], $parentIds);
            }
        } elseif ($table === 'tenant_files') {
            $query->whereNotIn('category', ['backup', 'restore_log']);
        }

        if (Schema::hasColumn($table, 'id')) {
            $query->orderBy('id');
        }

        return $query->get()->map(fn ($row) => (array) $row)->all();
    }

    /**
     * Filter baris dari arsip bila dipulihkan ke cakupan Unit SPPG tertentu (tunggal maupun multi-SPPG).
     */
    private function filterRowsForTenantRestore(string $table, array $rows, int|array $targetTenantIds, array $allPayloads, bool $isSuperAdmin = false): array
    {
        $ids = is_array($targetTenantIds)
            ? array_values(array_unique(array_filter(array_map('intval', $targetTenantIds), fn ($id) => $id > 0)))
            : [(int) $targetTenantIds];

        if ($table === 'unit_sppg') {
            return array_values(array_filter($rows, fn ($r) => in_array((int) ($r['id'] ?? 0), $ids, true)));
        }

        if ($table === 'pengaturan_layanans') {
            return [];
        }

        if ($table === 'users') {
            if ($isSuperAdmin) {
                $ownerIds = [];
                foreach (($allPayloads['unit_sppg'] ?? []) as $uRow) {
                    if (in_array((int) ($uRow['id'] ?? 0), $ids, true) && !empty($uRow['user_id'])) {
                        $ownerIds[(int) $uRow['user_id']] = true;
                    }
                }
                return array_values(array_filter($rows, fn ($r) => isset($r['id']) && (in_array((int) ($r['unit_sppg_id'] ?? 0), $ids, true) || isset($ownerIds[(int) $r['id']]))));
            }
            return array_values(array_filter($rows, fn ($r) => isset($r['id'])));
        }

        if ($table === 'kategori_kpm') {
            return array_values(array_filter($rows, function ($r) use ($ids) {
                return ($r['unit_sppg_id'] ?? null) === null || in_array((int) $r['unit_sppg_id'], $ids, true);
            }));
        }

        if ($table === 'tenant_files') {
            return array_values(array_filter($rows, function ($r) use ($ids) {
                if (in_array($r['category'] ?? '', ['backup', 'restore_log', 'bukti_pembayaran_langganan'], true)) {
                    return false;
                }
                return in_array((int) ($r['unit_sppg_id'] ?? 0), $ids, true);
            }));
        }

        if (Schema::hasColumn($table, 'unit_sppg_id')) {
            return array_values(array_filter($rows, fn ($r) => in_array((int) ($r['unit_sppg_id'] ?? 0), $ids, true)));
        }

        if (isset(self::TENANT_CHILD_SCOPES[$table])) {
            $spec = self::TENANT_CHILD_SCOPES[$table];
            $parentRows = $allPayloads[$spec['parent']] ?? [];
            $validParentIds = [];
            foreach ($parentRows as $pr) {
                if (in_array((int) ($pr['unit_sppg_id'] ?? 0), $ids, true) && isset($pr[$spec['parent_pk']])) {
                    $validParentIds[(int) $pr[$spec['parent_pk']]] = true;
                }
            }
            return array_values(array_filter($rows, fn ($r) => isset($validParentIds[(int) ($r[$spec['fk']] ?? 0)])));
        }

        return [];
    }

    /**
     * Hapus baris eksisting sebelum restore sesuai cakupan tenant vs platform penuh.
     */
    private function deleteExistingRowsForRestore(string $table, int|array|null $targetTenantIds, bool $restoreAsFullPlatform, bool $hasArchiveRows = true): void
    {
        if (in_array($table, ['pengaturan_layanans', 'pengaturan_apis'], true) && !$hasArchiveRows) {
            // Arsip non-enkripsi tidak menyertakan rahasia konfigurasi; pertahankan pengaturan layanan / API key aktif yang ada
            return;
        }

        $ids = is_array($targetTenantIds)
            ? array_values(array_unique(array_filter(array_map('intval', $targetTenantIds), fn ($id) => $id > 0)))
            : ($targetTenantIds ? [(int) $targetTenantIds] : []);

        if ($restoreAsFullPlatform || empty($ids)) {
            if ($table === 'tenant_files') {
                DB::table('tenant_files')->whereNotIn('category', ['backup', 'restore_log'])->delete();
            } else {
                DB::table($table)->delete();
            }
            return;
        }

        if ($table === 'unit_sppg' || $table === 'users' || $table === 'pengaturan_layanans') {
            // Dipulihkan dengan updateOrInsert agar tidak merusak sesi aktif/unit lain
            return;
        }

        if ($table === 'tenant_files') {
            DB::table('tenant_files')
                ->whereNotIn('category', ['backup', 'restore_log', 'bukti_pembayaran_langganan'])
                ->whereIn('unit_sppg_id', $ids)
                ->delete();
            return;
        }

        if (Schema::hasColumn($table, 'unit_sppg_id')) {
            DB::table($table)->whereIn('unit_sppg_id', $ids)->delete();
            return;
        }

        if (isset(self::TENANT_CHILD_SCOPES[$table])) {
            $spec = self::TENANT_CHILD_SCOPES[$table];
            $parentIds = DB::table($spec['parent'])
                ->whereIn('unit_sppg_id', $ids)
                ->pluck($spec['parent_pk'])
                ->all();
            if (!empty($parentIds)) {
                DB::table($table)->whereIn($spec['fk'], $parentIds)->delete();
            }
        }
    }

    /**
     * Analisis awal perbedaan skema antara isi JSON arsip dan struktur kolom tabel tujuan saat ini.
     */
    private function analyzeTableSchemaAdaptation(string $table, array $rows): array
    {
        if (empty($rows)) {
            return [];
        }

        $liveCols = $this->getLiveColumnDefinitions($table);
        $liveColNames = array_keys($liveCols);

        $archiveKeys = [];
        foreach (array_slice($rows, 0, 50) as $r) {
            foreach (array_keys((array) $r) as $k) {
                $archiveKeys[$k] = true;
            }
        }
        $archiveColNames = array_keys($archiveKeys);

        $droppedColumns = array_values(array_diff($archiveColNames, $liveColNames));
        $newColumns = array_values(array_diff($liveColNames, $archiveColNames));

        if (empty($droppedColumns) && empty($newColumns)) {
            return [];
        }

        return [
            'dropped_columns' => $droppedColumns,
            'new_columns' => $newColumns,
        ];
    }

    /**
     * Sesuaikan baris data dengan skema tabel aktif:
     * - Buang kolom lama yang sudah dihapus
     * - Lengkapi kolom baru yang NOT NULL tanpa default secara otomatis
     * - Seragamkan daftar kolom di seluruh baris agar batch INSERT selalu valid
     * - Konversi tipe data per kolom secara aman (boolean, int, numeric, json, date/timestamp)
     */
    private function adaptRowsForTargetTable(string $table, array $rows): array
    {
        $liveCols = $this->getLiveColumnDefinitions($table);
        $liveColNames = array_keys($liveCols);

        $archiveKeys = [];
        foreach ($rows as $r) {
            foreach (array_keys((array) $r) as $k) {
                $archiveKeys[$k] = true;
            }
        }
        $archiveColNames = array_keys($archiveKeys);

        $dropped = array_values(array_diff($archiveColNames, $liveColNames));
        $newCols = array_values(array_diff($liveColNames, $archiveColNames));

        // Pilih kolom yang ada di arsip DAN masih ada di tabel tujuan
        $targetCols = array_values(array_intersect($liveColNames, $archiveColNames));
        $autoFilledCols = [];

        foreach ($newCols as $newCol) {
            $meta = $liveCols[$newCol];
            if (!$meta['nullable'] && $meta['default'] === null && !$meta['auto_increment']) {
                $targetCols[] = $newCol;
                $autoFilledCols[] = $newCol;
            }
        }

        $adaptedRows = [];
        foreach ($rows as $rawRow) {
            $rowArr = (array) $rawRow;
            $out = [];
            foreach ($targetCols as $colName) {
                $meta = $liveCols[$colName];
                if (array_key_exists($colName, $rowArr)) {
                    $out[$colName] = $this->coerceColumnValue($rowArr[$colName], $meta);
                } elseif (in_array($colName, $autoFilledCols, true)) {
                    $out[$colName] = $this->fallbackValueForColumn($meta);
                } else {
                    $out[$colName] = $meta['nullable'] ? null : $this->fallbackValueForColumn($meta);
                }
            }
            $adaptedRows[] = $out;
        }

        $adaptations = [];
        if (!empty($dropped)) {
            $adaptations['dropped_columns'] = $dropped;
        }
        if (!empty($newCols)) {
            $adaptations['new_columns'] = $newCols;
        }
        if (!empty($autoFilledCols)) {
            $adaptations['auto_filled_required_columns'] = $autoFilledCols;
        }

        return [
            'rows' => $adaptedRows,
            'adaptations' => $adaptations,
        ];
    }

    /**
     * Ambil metadata kolom tabel tujuan via Schema::getColumns.
     */
    private function getLiveColumnDefinitions(string $table): array
    {
        $result = [];
        foreach (Schema::getColumns($table) as $col) {
            $name = $col['name'];
            $result[$name] = [
                'name' => $name,
                'type_name' => strtolower((string) ($col['type_name'] ?? $col['type'] ?? 'varchar')),
                'nullable' => (bool) ($col['nullable'] ?? true),
                'default' => $col['default'] ?? null,
                'auto_increment' => (bool) ($col['auto_increment'] ?? false),
            ];
        }
        return $result;
    }

    private function coerceColumnValue(mixed $value, array $meta): mixed
    {
        $type = $meta['type_name'];
        $nullable = $meta['nullable'];

        if ($value === null) {
            return $nullable ? null : $this->fallbackValueForColumn($meta);
        }

        if (in_array($type, ['bool', 'boolean', 'tinyint'], true)) {
            if (is_bool($value)) {
                return $value;
            }
            if (is_string($value)) {
                $lower = strtolower(trim($value));
                if (in_array($lower, ['true', 't', '1', 'yes'], true)) {
                    return true;
                }
                if (in_array($lower, ['false', 'f', '0', 'no', ''], true)) {
                    return false;
                }
            }
            return (bool) $value;
        }

        if (in_array($type, ['json', 'jsonb'], true)) {
            if (is_array($value) || is_object($value)) {
                $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                return $encoded !== false ? $encoded : '[]';
            }
            $str = (string) $value;
            if (trim($str) === '') {
                return $nullable ? null : '[]';
            }
            json_decode($str);
            return json_last_error() === JSON_ERROR_NONE ? $str : json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        if (in_array($type, ['int', 'int2', 'int4', 'int8', 'integer', 'bigint', 'smallint', 'mediumint'], true)) {
            if ($value === '') {
                return $nullable ? null : 0;
            }
            return (int) $value;
        }

        if (in_array($type, ['float', 'float4', 'float8', 'double', 'real', 'numeric', 'decimal'], true)) {
            if ($value === '') {
                return $nullable ? null : 0;
            }
            return is_numeric($value) ? (string) $value : 0;
        }

        if (in_array($type, ['date', 'timestamp', 'timestamptz', 'datetime'], true)) {
            if ($value === '') {
                return $nullable ? null : ($type === 'date' ? now()->format('Y-m-d') : now()->format('Y-m-d H:i:s'));
            }
            if (is_string($value) && str_contains($value, 'T')) {
                try {
                    $c = Carbon::parse($value);
                    return $type === 'date' ? $c->format('Y-m-d') : $c->format('Y-m-d H:i:s');
                } catch (\Throwable $e) {
                    return $value;
                }
            }
            return $value;
        }

        if (is_array($value) || is_object($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        return $value;
    }

    private function fallbackValueForColumn(array $meta): mixed
    {
        $type = $meta['type_name'];
        return match (true) {
            in_array($type, ['bool', 'boolean', 'tinyint'], true) => false,
            in_array($type, ['int', 'int2', 'int4', 'int8', 'integer', 'bigint', 'smallint', 'mediumint', 'float', 'float4', 'float8', 'double', 'real', 'numeric', 'decimal'], true) => 0,
            in_array($type, ['json', 'jsonb'], true) => '[]',
            $type === 'date' => now()->format('Y-m-d'),
            in_array($type, ['timestamp', 'timestamptz', 'datetime'], true) => now()->format('Y-m-d H:i:s'),
            $type === 'uuid' => \Illuminate\Support\Str::uuid()->toString(),
            default => '',
        };
    }

    /**
     * Validasi integritas relasi Foreign Key antar tabel di dalam arsip (anti orphan records).
     */
    private function validateArchiveForeignKeyIntegrity(array $tablePayloads): array
    {
        $violations = [];
        $edges = $this->getForeignKeyEdges();
        $parentLookupCache = [];

        foreach ($edges as $edge) {
            $childTable = $edge['table'];
            $childCol = $edge['column'];
            $parentTable = $edge['foreign_table'];
            $parentCol = $edge['foreign_column'];

            if (empty($tablePayloads[$childTable]) || !isset($tablePayloads[$parentTable])) {
                continue;
            }

            $cacheKey = "{$parentTable}:{$parentCol}";
            if (!isset($parentLookupCache[$cacheKey])) {
                $lookup = [];
                foreach ($tablePayloads[$parentTable] as $pRow) {
                    if (is_array($pRow) && array_key_exists($parentCol, $pRow) && $pRow[$parentCol] !== null && is_scalar($pRow[$parentCol])) {
                        $lookup[(string) $pRow[$parentCol]] = true;
                    }
                }
                // Tabel shared/referensi lintas-tenant (users, unit_sppg, kategori_kpm) boleh mereferensikan record eksisting di DB aktif
                if (in_array($parentTable, ['users', 'unit_sppg', 'kategori_kpm'], true) && Schema::hasTable($parentTable)) {
                    foreach (DB::table($parentTable)->pluck($parentCol) as $liveVal) {
                        if ($liveVal !== null && is_scalar($liveVal)) {
                            $lookup[(string) $liveVal] = true;
                        }
                    }
                }
                $parentLookupCache[$cacheKey] = $lookup;
            }

            $validParents = $parentLookupCache[$cacheKey];
            // Jika parent adalah users dan minimal ada 1 user di arsip atau DB aktif,
            // biarkan orphan user_id (misal user_id=1 pada arsip per-unit lama) lolos validasi
            // karena tahap restore akan memetakannya ke user aktif secara aman.
            if ($parentTable === 'users' && !empty($validParents)) {
                continue;
            }
            foreach ($tablePayloads[$childTable] as $cRow) {
                if (!is_array($cRow) || !array_key_exists($childCol, $cRow)) {
                    continue;
                }
                $val = $cRow[$childCol];
                if ($val === null || $val === '' || !is_scalar($val)) {
                    continue;
                }
                if (!isset($validParents[(string) $val])) {
                    $violations[] = "{$childTable}.{$childCol}={$val} tidak ditemukan pada {$parentTable}.{$parentCol}";
                    if (count($violations) >= 10) {
                        return $violations;
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Petakan kolom user_id (atau audit user) yang yatim ke user aktif agar restore arsip per-unit lama tidak gagal FK.
     */
    private function remapOrphanUserForeignKeys(array $rows, ?int $preferredUserId = null, array $userIdRemap = []): array
    {
        if (empty($rows) || !Schema::hasTable('users')) {
            return $rows;
        }

        $liveUserIds = DB::table('users')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (empty($liveUserIds)) {
            return $rows;
        }

        $validSet = array_flip($liveUserIds);
        $fallbackId = ($preferredUserId && isset($validSet[$preferredUserId]))
            ? $preferredUserId
            : $liveUserIds[0];

        $userFkCols = ['user_id', 'created_by', 'updated_by', 'approved_by', 'uploaded_by', 'deleted_by', 'pelaksana_id'];

        foreach ($rows as &$row) {
            if (!is_array($row)) {
                continue;
            }
            foreach ($userFkCols as $col) {
                if (!array_key_exists($col, $row) || $row[$col] === null || $row[$col] === '') {
                    continue;
                }
                $uid = (int) $row[$col];
                if (isset($userIdRemap[$uid]) && isset($validSet[$userIdRemap[$uid]])) {
                    $row[$col] = $userIdRemap[$uid];
                } elseif (!isset($validSet[$uid])) {
                    $row[$col] = $fallbackId;
                }
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Ambil daftar relasi Foreign Key aktif pada database.
     */
    private function getForeignKeyEdges(): array
    {
        $driver = config('database.default');
        $edges = [];

        try {
            if ($driver === 'pgsql') {
                $rows = DB::select("
                    SELECT
                        tc.table_name AS tbl,
                        kcu.column_name AS col,
                        ccu.table_name AS ftbl,
                        ccu.column_name AS fcol
                    FROM information_schema.table_constraints AS tc
                    JOIN information_schema.key_column_usage AS kcu
                      ON tc.constraint_name = kcu.constraint_name AND tc.table_schema = kcu.table_schema
                    JOIN information_schema.constraint_column_usage AS ccu
                      ON ccu.constraint_name = tc.constraint_name AND ccu.table_schema = tc.table_schema
                    WHERE tc.constraint_type = 'FOREIGN KEY' AND tc.table_schema = 'public'
                ");
                foreach ($rows as $r) {
                    $edges[] = [
                        'table' => $r->tbl,
                        'column' => $r->col,
                        'foreign_table' => $r->ftbl,
                        'foreign_column' => $r->fcol,
                    ];
                }
            } elseif ($driver === 'mysql') {
                $dbName = DB::getDatabaseName();
                $rows = DB::select("
                    SELECT TABLE_NAME AS tbl, COLUMN_NAME AS col, REFERENCED_TABLE_NAME AS ftbl, REFERENCED_COLUMN_NAME AS fcol
                    FROM information_schema.KEY_COLUMN_USAGE
                    WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL
                ", [$dbName]);
                foreach ($rows as $r) {
                    $edges[] = [
                        'table' => $r->tbl,
                        'column' => $r->col,
                        'foreign_table' => $r->ftbl,
                        'foreign_column' => $r->fcol,
                    ];
                }
            } elseif ($driver === 'sqlite') {
                foreach ($this->listExportableTables() as $tbl) {
                    foreach (DB::select("PRAGMA foreign_key_list(\"{$tbl}\")") as $fk) {
                        $edges[] = [
                            'table' => $tbl,
                            'column' => $fk->from,
                            'foreign_table' => $fk->table,
                            'foreign_column' => $fk->to,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal membaca grafik FK database: ' . $e->getMessage());
        }

        return $edges;
    }

    /**
     * Urutkan tabel secara topologis (induk -> anak) berdasarkan grafik FK.
     */
    private function orderTablesTopologically(array $tables): array
    {
        $tableSet = array_flip($tables);
        $deps = [];
        foreach ($tables as $t) {
            $deps[$t] = [];
        }

        foreach ($this->getForeignKeyEdges() as $edge) {
            $child = $edge['table'];
            $parent = $edge['foreign_table'];
            if ($child !== $parent && isset($tableSet[$child], $tableSet[$parent])) {
                $deps[$child][$parent] = true;
            }
        }

        $ordered = [];
        $visited = [];
        $visiting = [];

        $visit = function (string $node) use (&$visit, &$deps, &$ordered, &$visited, &$visiting): void {
            if (isset($visited[$node]) || isset($visiting[$node])) {
                return;
            }
            $visiting[$node] = true;
            foreach (array_keys($deps[$node] ?? []) as $parent) {
                $visit($parent);
            }
            unset($visiting[$node]);
            $visited[$node] = true;
            $ordered[] = $node;
        };

        sort($tables);
        foreach ($tables as $t) {
            $visit($t);
        }

        return $ordered;
    }

    /**
     * Set ulang auto-increment sequence pada PostgreSQL / SQLite setelah insert ID eksplisit.
     */
    private function resetDatabaseSequences(array $tables): int
    {
        $driver = config('database.default');
        $count = 0;

        if ($driver === 'pgsql') {
            foreach ($tables as $table) {
                if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $table) || !Schema::hasTable($table)) {
                    continue;
                }
                foreach (Schema::getColumns($table) as $col) {
                    if (empty($col['auto_increment'])) {
                        continue;
                    }
                    $colName = $col['name'];
                    $seqRow = DB::selectOne("SELECT pg_get_serial_sequence(?, ?) AS seq", ["public.{$table}", $colName]);
                    if (!empty($seqRow->seq)) {
                        $maxVal = DB::table($table)->max($colName);
                        $targetVal = $maxVal !== null ? (int) $maxVal : 1;
                        $isCalled = $maxVal !== null ? 'true' : 'false';
                        DB::select("SELECT setval(?, ?, {$isCalled})", [$seqRow->seq, max(1, $targetVal)]);
                        $count++;
                    }
                }
            }
        } elseif ($driver === 'sqlite') {
            foreach ($tables as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'id')) {
                    $maxVal = (int) DB::table($table)->max('id');
                    if ($maxVal > 0 && Schema::hasTable('sqlite_sequence')) {
                        DB::table('sqlite_sequence')->where('name', $table)->update(['seq' => $maxVal]);
                        $count++;
                    }
                }
            }
        }

        return $count;
    }

    private function applyTransactionFkBypass(string $driver): void
    {
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF');
        } elseif ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        } elseif ($driver === 'pgsql') {
            try {
                // SET LOCAL berlaku pada transaksi aktif di pooler Supabase sekalipun
                DB::statement("SET LOCAL session_replication_role = 'replica'");
            } catch (\Throwable $e) {
                // Tetap aman karena tabel sudah diurutkan secara topologis (induk -> anak)
            }
        }
    }

    private function restoreTransactionFkChecks(string $driver): void
    {
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON');
        } elseif ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        } elseif ($driver === 'pgsql') {
            try {
                DB::statement("SET LOCAL session_replication_role = 'origin'");
            } catch (\Throwable $e) {
            }
        }
    }

    /**
     * Baca biner media TenantFile dengan fallback lintas disk (tanpa dobel HEAD request & deduplikasi kandidat).
     */
    private function readTenantFileBinaryWithFallback(TenantFile $mf): ?string
    {
        $rawPath = ltrim((string) $mf->path, '/');
        if ($rawPath === '') {
            return null;
        }

        // 1. Coba disk yang tercatat di DB terlebih dahulu (1x GET langsung)
        $tried = [];
        $diskCandidates = [
            [$mf->disk, $rawPath],
            [$mf->visibility === 'public' ? 'tenant_public' : 'tenant_private', $rawPath],
        ];

        foreach ($diskCandidates as [$diskName, $path]) {
            $sig = "{$diskName}|{$path}";
            if (empty($diskName) || isset($tried[$sig])) {
                continue;
            }
            $tried[$sig] = true;
            try {
                if (config("filesystems.disks.{$diskName}")) {
                    $content = Storage::disk($diskName)->get($path);
                    if ($content !== null && $content !== false) {
                        return $content;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        // 2. Cek file lokal apabila berkas lama masih berada di storage/app/
        $localPaths = [
            storage_path('app/private/' . $rawPath),
            storage_path('app/public/' . $rawPath),
            storage_path('app/' . $rawPath),
        ];
        foreach ($localPaths as $abs) {
            if (is_file($abs)) {
                $content = @file_get_contents($abs);
                if ($content !== false) {
                    return $content;
                }
            }
        }

        // 3. Fallback ke prefix r2 langsung bila path tercatat tanpa root tenant_private/tenant_public
        if (StorageConfigService::isCloudActive() && config('filesystems.disks.r2')) {
            foreach (['private/' . $rawPath, 'public/' . $rawPath, $rawPath] as $r2Path) {
                $sig = "r2|{$r2Path}";
                if (isset($tried[$sig])) {
                    continue;
                }
                $tried[$sig] = true;
                try {
                    $content = Storage::disk('r2')->get($r2Path);
                    if ($content !== null && $content !== false) {
                        return $content;
                    }
                } catch (\Throwable $e) {
                }
            }
        }

        return null;
    }

    /**
     * Kumpulkan aset kustom di storage/app/public bila direferensikan di DB (mis. /storage/...).
     */
    private function collectReferencedPublicStorageAssets(int|array|null $unitIds): array
    {
        $ids = is_array($unitIds)
            ? array_values(array_unique(array_filter(array_map('intval', $unitIds), fn ($id) => $id > 0)))
            : ($unitIds ? [(int) $unitIds] : []);
        $urls = [];
        $publicRoot = realpath(storage_path('app/public'));
        $pushUrl = function (?string $u) use (&$urls, $publicRoot): void {
            $u = trim((string) $u);
            if ($u === '' || !$publicRoot) {
                return;
            }
            $path = parse_url($u, PHP_URL_PATH) ?: $u;
            $trimmed = ltrim(str_replace('\\', '/', $path), '/');
            if (str_starts_with($trimmed, 'storage/')) {
                $rel = substr($trimmed, strlen('storage/'));
                if ($rel === '' || str_contains($rel, '..')) {
                    return;
                }
                $abs = realpath(storage_path('app/public/' . $rel));
                if ($abs && str_starts_with($abs, $publicRoot . DIRECTORY_SEPARATOR) && is_file($abs)) {
                    $urls[$rel] = $abs;
                }
            }
        };

        $units = DB::table('unit_sppg')->when(!empty($ids), fn ($q) => $q->whereIn('id', $ids))->get();
        foreach ($units as $u) {
            $pushUrl($u->photo ?? null);
        }

        if (Schema::hasTable('setting_kop_dokumens')) {
            $kops = DB::table('setting_kop_dokumens')->when(!empty($ids), fn ($q) => $q->whereIn('unit_sppg_id', $ids))->get();
            foreach ($kops as $k) {
                $pushUrl($k->logo_kiri_url ?? null);
                $pushUrl($k->logo_kanan_url ?? null);
            }
        }

        $users = DB::table('users')->when(!empty($ids), fn ($q) => $q->whereIn('unit_sppg_id', $ids))->get();
        foreach ($users as $usr) {
            $pushUrl($usr->photo ?? null);
        }

        if (Schema::hasTable('work_orders') && Schema::hasColumn('work_orders', 'manual_dokumen')) {
            $wos = DB::table('work_orders')
                ->when(!empty($ids), fn ($q) => $q->whereIn('unit_sppg_id', $ids))
                ->whereNotNull('manual_dokumen')
                ->get(['id', 'manual_dokumen']);
            foreach ($wos as $wo) {
                $docs = is_string($wo->manual_dokumen)
                    ? json_decode($wo->manual_dokumen, true)
                    : (is_array($wo->manual_dokumen) ? $wo->manual_dokumen : []);
                if (!is_array($docs)) {
                    continue;
                }
                foreach ($docs as $slot) {
                    if (!is_array($slot)) {
                        continue;
                    }
                    $rel = ltrim(str_replace('\\', '/', (string) ($slot['path'] ?? '')), '/');
                    if ($rel === '' || str_contains($rel, '..')) {
                        continue;
                    }
                    $abs = $publicRoot ? realpath(storage_path('app/public/' . $rel)) : false;
                    if ($abs && str_starts_with($abs, $publicRoot . DIRECTORY_SEPARATOR) && is_file($abs)) {
                        $urls[$rel] = $abs;
                    }
                }
            }
        }

        if (Schema::hasTable('keuangan_transaksi') && Schema::hasColumn('keuangan_transaksi', 'bukti_dokumen')) {
            $trxs = DB::table('keuangan_transaksi')
                ->when(!empty($ids), fn ($q) => $q->whereIn('unit_sppg_id', $ids))
                ->whereNotNull('bukti_dokumen')
                ->get(['id', 'bukti_dokumen']);
            foreach ($trxs as $trx) {
                $bukti = is_string($trx->bukti_dokumen)
                    ? json_decode($trx->bukti_dokumen, true)
                    : (is_array($trx->bukti_dokumen) ? $trx->bukti_dokumen : []);
                if (!is_array($bukti)) {
                    continue;
                }
                foreach ($bukti as $slot) {
                    if (!is_array($slot)) {
                        continue;
                    }
                    $pushUrl($slot['url'] ?? ($slot['path'] ?? null));
                }
            }
        }

        return $urls;
    }

    private function buildZipArchive(array $entries, bool $encrypt, string $password): string
    {
        $tempZipPath = TenantPathResolver::tempFilePath('backup_build', 'zip', 'backups');
        $zip = new ZipArchive();
        if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP sementara.');
        }

        if ($encrypt) {
            $zip->setPassword($password);
        }

        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
            if ($encrypt) {
                $zip->setEncryptionName($name, ZipArchive::EM_AES_256);
            }
        }

        $zip->close();
        return $tempZipPath;
    }

    private function buildTarGzArchive(array $entries): string
    {
        $baseDir = TenantPathResolver::tempDir('backups');
        $uid = \Illuminate\Support\Str::uuid()->toString();
        $tarPath = $baseDir . DIRECTORY_SEPARATOR . "backup_build_{$uid}.tar";
        $tgzPath = $tarPath . '.gz';

        @unlink($tarPath);
        @unlink($tgzPath);

        $phar = new PharData($tarPath);
        foreach ($entries as $name => $content) {
            $phar->addFromString($name, $content);
        }
        $phar->compress(Phar::GZ);
        unset($phar);
        @unlink($tarPath);

        if (!is_file($tgzPath)) {
            throw new RuntimeException('Gagal membuat arsip TAR.GZ sementara.');
        }

        return $tgzPath;
    }

    private function detectArchiveFormat(string $archivePath, ?string $originalFilename = null): string
    {
        $name = strtolower((string) ($originalFilename ?: $archivePath));
        if (str_ends_with($name, '.tar.gz') || str_ends_with($name, '.tgz')) {
            return 'tar_gz';
        }
        if (str_ends_with($name, '.tar')) {
            return 'tar';
        }
        // Deteksi magic bytes GZIP (1F 8B) bila nama temp tidak berakhiran .tar.gz
        $fp = @fopen($archivePath, 'rb');
        if ($fp) {
            $magic = fread($fp, 2);
            fclose($fp);
            if ($magic === "\x1f\x8b") {
                return 'tar_gz';
            }
        }
        return 'zip';
    }

    /**
     * Pembaca arsip seragam untuk .zip maupun .tar.gz / .tar.
     */
    private function openArchiveReader(string $archivePath, string $format, ?string $password = null): array
    {
        if ($format === 'tar_gz' || $format === 'tar') {
            $extractDir = TenantPathResolver::tempDir('backups') . DIRECTORY_SEPARATOR . 'extract_' . \Illuminate\Support\Str::uuid()->toString();
            mkdir($extractDir, 0755, true);

            try {
                // Pastikan ekstensi nama file dikenali PharData bila berupa path temp tanpa .tar.gz
                $readablePath = $archivePath;
                $tempAlias = null;
                $expectedExt = $format === 'tar_gz' ? '.tar.gz' : '.tar';
                if (!str_ends_with(strtolower($archivePath), $expectedExt)) {
                    $tempAlias = $extractDir . '_src' . $expectedExt;
                    copy($archivePath, $tempAlias);
                    $readablePath = $tempAlias;
                }

                $phar = new PharData($readablePath);
                $entryCount = 0;
                $totalUncompressed = 0;
                $itCheck = new \RecursiveIteratorIterator($phar);
                foreach ($itCheck as $entryInfo) {
                    $entryCount++;
                    if ($entryCount > 5000) {
                        throw new RuntimeException('Arsip melebihi batas maksimal 5.000 entri.');
                    }
                    $relEntry = str_replace('\\', '/', $entryInfo->getSubPathName() ?? $entryInfo->getFilename());
                    if (str_contains($relEntry, '..') || str_starts_with($relEntry, '/')) {
                        throw new RuntimeException('Arsip mengandung path traversal tidak aman.');
                    }
                    if ($entryInfo->isLink()) {
                        throw new RuntimeException('Arsip mengandung symlink yang tidak diizinkan.');
                    }
                    $totalUncompressed += max(0, (int) $entryInfo->getSize());
                    if ($totalUncompressed > 512 * 1024 * 1024) {
                        throw new RuntimeException('Ukuran total hasil ekstraksi arsip melebihi batas 512 MB.');
                    }
                }
                $phar->extractTo($extractDir, null, true);
                unset($phar);
            } catch (\Throwable $e) {
                $this->deleteDirectoryRecursive($extractDir);
                if (!empty($tempAlias) && is_file($tempAlias)) {
                    @unlink($tempAlias);
                }
                throw new RuntimeException('Berkas arsip TAR.GZ tidak valid atau rusak: ' . $e->getMessage());
            }

            $allFiles = [];
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($extractDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($extractDir) + 1));
                    $allFiles[$rel] = $file->getPathname();
                }
            }

            return [
                'get' => function (string $entry) use ($allFiles): string|false {
                    $key = ltrim($entry, '/');
                    return isset($allFiles[$key]) ? @file_get_contents($allFiles[$key]) : false;
                },
                'exists' => function (string $entry) use ($allFiles): bool {
                    return isset($allFiles[ltrim($entry, '/')]);
                },
                'listPrefix' => function (string $prefix) use ($allFiles): array {
                    $p = ltrim($prefix, '/');
                    return array_values(array_filter(array_keys($allFiles), fn ($k) => str_starts_with($k, $p)));
                },
                'close' => function () use ($extractDir, $tempAlias): void {
                    $this->deleteDirectoryRecursive($extractDir);
                    if (!empty($tempAlias) && is_file($tempAlias)) {
                        @unlink($tempAlias);
                    }
                },
            ];
        }

        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            throw new RuntimeException('Berkas bukan arsip ZIP yang valid atau rusak.');
        }

        if ($zip->numFiles > 5000) {
            @$zip->close();
            throw new RuntimeException('Arsip ZIP melebihi batas maksimal 5.000 entri.');
        }

        $totalZipBytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }
            $name = (string) ($stat['name'] ?? '');
            if (str_contains($name, '..') || str_contains($name, '\\') || str_starts_with($name, '/')) {
                @$zip->close();
                throw new RuntimeException('Arsip ZIP mengandung path tidak aman.');
            }
            $unixMode = (($stat['external_attributes'] ?? 0) >> 16) & 0xF000;
            if ($unixMode === 0xA000) {
                @$zip->close();
                throw new RuntimeException('Arsip ZIP mengandung symlink yang tidak diizinkan.');
            }
            $totalZipBytes += max(0, (int) ($stat['size'] ?? 0));
            if ($totalZipBytes > 512 * 1024 * 1024) {
                @$zip->close();
                throw new RuntimeException('Ukuran total isi arsip ZIP melebihi batas 512 MB.');
            }
        }

        if (!empty($password)) {
            $zip->setPassword($password);
        }

        return [
            'get' => fn (string $entry) => @$zip->getFromName(ltrim($entry, '/')),
            'exists' => fn (string $entry): bool => $zip->locateName(ltrim($entry, '/')) !== false,
            'listPrefix' => function (string $prefix) use ($zip): array {
                $p = ltrim($prefix, '/');
                $out = [];
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if ($name !== false && str_starts_with($name, $p) && !str_ends_with($name, '/')) {
                        $out[] = $name;
                    }
                }
                return $out;
            },
            'close' => function () use ($zip): void {
                @$zip->close();
            },
        ];
    }

    private function deleteDirectoryRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    /**
     * Daftar resmi Unit SPPG aktif dari basis data untuk cakupan Cadangkan & Pulihkan.
     */
    public function listAllSppgUnits(int|array|null $onlyUnitIds = null): array
    {
        if (!Schema::hasTable('unit_sppg')) {
            return [];
        }

        $query = DB::table('unit_sppg')->orderBy('id');
        if (is_array($onlyUnitIds)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $onlyUnitIds), fn ($id) => $id > 0)));
            if (empty($ids)) {
                return [];
            }
            $query->whereIn('id', $ids);
        } elseif ($onlyUnitIds) {
            $query->where('id', $onlyUnitIds);
        }

        return $query
            ->get(['id', 'id_sppg', 'kode_sppg', 'nama', 'status', 'kabupaten', 'kecamatan'])
            ->map(fn ($u) => [
                'id' => (int) $u->id,
                'id_sppg' => $u->id_sppg,
                'kode_sppg' => $u->kode_sppg,
                'nama' => $u->nama,
                'status' => $u->status,
                'wilayah' => trim(implode(', ', array_filter([$u->kecamatan ?? '', $u->kabupaten ?? '']))),
            ])
            ->values()
            ->all();
    }

    /**
     * Ekstrak daftar SPPG yang terjaring di dalam arsip (dari manifest maupun fallback tabel unit_sppg/media).
     */
    private function resolveIncludedUnitsFromArchive(array $manifest, array $tablePayloads, array $mediaList): array
    {
        if (!empty($manifest['included_units']) && is_array($manifest['included_units'])) {
            return array_values($manifest['included_units']);
        }

        if (!empty($tablePayloads['unit_sppg']) && is_array($tablePayloads['unit_sppg'])) {
            return array_values(array_map(fn ($u) => [
                'id' => (int) ($u['id'] ?? 0),
                'id_sppg' => $u['id_sppg'] ?? null,
                'kode_sppg' => $u['kode_sppg'] ?? null,
                'nama' => $u['nama'] ?? ('Unit SPPG #' . ($u['id'] ?? '-')),
                'status' => $u['status'] ?? null,
                'wilayah' => trim(implode(', ', array_filter([$u['kecamatan'] ?? '', $u['kabupaten'] ?? '']))),
            ], $tablePayloads['unit_sppg']));
        }

        if (!empty($manifest['tenant_id'])) {
            return $this->listAllSppgUnits((int) $manifest['tenant_id']);
        }

        $unitIdsFromMedia = [];
        foreach ($mediaList as $m) {
            if (!empty($m['unit_sppg_id'])) {
                $unitIdsFromMedia[(int) $m['unit_sppg_id']] = true;
            }
        }
        if (!empty($unitIdsFromMedia) && Schema::hasTable('unit_sppg')) {
            return DB::table('unit_sppg')
                ->whereIn('id', array_keys($unitIdsFromMedia))
                ->orderBy('id')
                ->get(['id', 'id_sppg', 'kode_sppg', 'nama', 'status', 'kabupaten', 'kecamatan'])
                ->map(fn ($u) => [
                    'id' => (int) $u->id,
                    'id_sppg' => $u->id_sppg,
                    'kode_sppg' => $u->kode_sppg,
                    'nama' => $u->nama,
                    'status' => $u->status,
                    'wilayah' => trim(implode(', ', array_filter([$u->kecamatan ?? '', $u->kabupaten ?? '']))),
                ])
                ->values()
                ->all();
        }

        if (!empty($manifest['is_full_system'])) {
            return $this->listAllSppgUnits(null);
        }

        return [];
    }

    private function scopeLabel(string $lingkup): string
    {
        return match ($lingkup) {
            'database' => 'Basis Data Lengkap (JSON + Skema)',
            'media' => 'Aset Media & Berkas Lampiran',
            default => 'Lengkap (Basis Data + Media)',
        };
    }

    private function scopeBadge(string $lingkup): string
    {
        return match ($lingkup) {
            'database' => 'Basis Data',
            'media' => 'Media & Berkas',
            default => 'Cadangan Lengkap',
        };
    }

    private function defaultDescription(string $lingkup, bool $isFullSystem, int $unitCount = 0): string
    {
        $scope = $isFullSystem ? 'Semua SPPG' : ($unitCount > 1 ? "{$unitCount} SPPG Terpilih" : 'Unit SPPG');
        return match ($lingkup) {
            'database' => "Cadangan lengkap seluruh tabel basis data {$scope}.",
            'media' => "Arsip aset media & berkas lampiran {$scope}.",
            default => "Cadangan lengkap basis data beserta seluruh berkas media {$scope}.",
        };
    }
}
