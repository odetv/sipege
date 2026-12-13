<?php

namespace App\Http\Controllers;

use App\Models\TenantFile;
use App\Services\BackupService;
use App\Services\StorageConfigService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BackupRestoreController extends Controller
{
    public function __construct(
        private readonly BackupService $backupService,
        private readonly TenantFileService $fileService
    ) {
    }

    /**
     * Tampilkan Halaman UI Backup & Restore Sistem SPPG (Data Riil).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        $dbConnection = config('database.default');
        $dbName = config("database.connections.{$dbConnection}.database", 'sipege_db');
        $tableCount = $this->backupService->countDatabaseTables();

        $backupHistory = $this->backupService->getBackupHistory($unitSppg?->id, $isSuperAdmin);
        $scheduleConfig = $this->backupService->getScheduleConfig();

        $totalBytes = array_sum(array_column($backupHistory, 'size_bytes'));
        $latestBackup = $backupHistory[0] ?? null;

        $summary = [
            'total_cadangan' => count($backupHistory),
            'total_ukuran' => TenantFile::formatBytes((int) $totalBytes),
            'cadangan_terakhir' => $latestBackup ? ($latestBackup['created_at_human'] ?? $latestBackup['created_at']) : 'Belum ada cadangan',
            'cadangan_terakhir_ukuran' => $latestBackup['ukuran'] ?? '0 B',
            'status_sistem' => 'Optimal & Aman',
            'db_name' => basename((string) $dbName),
            'db_driver' => strtoupper($dbConnection),
            'total_tabel' => $tableCount,
            'auto_backup_status' => !empty($scheduleConfig['auto_backup'])
                ? 'Aktif (' . ucfirst($scheduleConfig['frekuensi']) . ' ' . $scheduleConfig['jam_eksekusi'] . ')'
                : 'Nonaktif (Manual)',
            'retensi_hari' => (int) ($scheduleConfig['retensi_hari'] ?? 14),
            'active_storage_driver' => StorageConfigService::getActiveDriver(),
        ];

        return Inertia::render('Pengaturan/BackupRestore', [
            'unitSppg' => $unitSppg,
            'summary' => $summary,
            'backupHistory' => $backupHistory,
            'scheduleConfig' => $scheduleConfig,
            'storageUsage' => $this->fileService->getStorageUsageSummary($unitSppg?->id),
        ]);
    }

    /**
     * Buat cadangan baru (Full / Database / Media) secara nyata.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lingkup' => 'required|string|in:full,database,media',
            'gunakan_enkripsi' => 'nullable|boolean',
            'kata_sandi' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:500',
        ]);

        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        try {
            $backupFile = $this->backupService->createBackup([
                'lingkup' => $validated['lingkup'],
                'unit_sppg_id' => $unit?->id,
                'is_full_system' => $isSuperAdmin && !$unit,
                'gunakan_enkripsi' => (bool) ($validated['gunakan_enkripsi'] ?? false),
                'kata_sandi' => $validated['kata_sandi'] ?? '',
                'catatan' => $validated['catatan'] ?? '',
                'dibuat_oleh' => $user?->nama_lengkap ?? $user?->name ?? 'Administrator SPPG',
                'user_id' => $user?->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => "Cadangan {$backupFile->original_name} ({$backupFile->size_formatted}) berhasil dibuat.",
                'backup' => $backupFile,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Validasi atau pulihkan dari berkas arsip riwayat yang sudah ada.
     */
    public function restore(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'mode' => 'nullable|string|in:dry_run,direct',
            'password' => 'nullable|string|max:100',
        ]);

        $file = TenantFile::where('uuid', $uuid)->where('category', 'backup')->firstOrFail();
        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        if (!$isSuperAdmin && (!$unit || (int) $file->unit_sppg_id !== (int) $unit->id)) {
            return response()->json(['success' => false, 'message' => 'Arsip bukan milik unit Anda.'], 403);
        }

        $local = TenantPathResolver::copyTenantFileToLocalReadable($file);
        if (!$local) {
            return response()->json(['success' => false, 'message' => 'Berkas arsip fisik tidak dapat dibaca.'], 404);
        }

        try {
            $result = $this->backupService->inspectOrRestoreFromZip(
                $local['path'],
                $validated['mode'] ?? 'direct',
                $validated['password'] ?? null,
                $unit?->id,
                $isSuperAdmin
            );

            return response()->json(array_merge(['success' => true], $result));
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } finally {
            if ($local['cleanup'] && is_file($local['path'])) {
                @unlink($local['path']);
            }
        }
    }

    /**
     * Upload berkas .zip backup eksternal untuk Dry Run atau Direct Restore.
     */
    public function uploadRestore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => 'required|file|mimes:zip|max:102400',
            'mode' => 'nullable|string|in:dry_run,direct',
            'password' => 'nullable|string|max:100',
        ]);

        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        try {
            $result = $this->backupService->inspectOrRestoreFromZip(
                $request->file('file')->getRealPath(),
                $validated['mode'] ?? 'dry_run',
                $validated['password'] ?? null,
                $unit?->id,
                $isSuperAdmin
            );

            return response()->json(array_merge(['success' => true], $result));
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Simpan konfigurasi jadwal pencadangan otomatis & retensi.
     */
    public function updateSchedule(Request $request): JsonResponse
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Hanya Superadmin yang dapat mengubah jadwal backup global.'], 403);
        }

        $validated = $request->validate([
            'auto_backup' => 'required|boolean',
            'frekuensi' => 'required|string|in:harian,mingguan,bulanan',
            'jam_eksekusi' => 'required|string|max:10',
            'retensi_hari' => 'required|integer|min:1|max:365',
            'simpan_cloud' => 'nullable|boolean',
            'tipe_default' => 'nullable|string|in:full,database,media',
        ]);

        $saved = $this->backupService->saveScheduleConfig($validated);

        return response()->json([
            'success' => true,
            'message' => 'Konfigurasi jadwal pencadangan otomatis berhasil disimpan.',
            'schedule' => $saved,
        ]);
    }

    /**
     * Hapus arsip cadangan.
     */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $file = TenantFile::where('uuid', $uuid)->where('category', 'backup')->firstOrFail();
        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();

        if (!$user?->isSuperAdmin() && (!$unit || (int) $file->unit_sppg_id !== (int) $unit->id)) {
            return response()->json(['success' => false, 'message' => 'Tidak diizinkan menghapus arsip ini.'], 403);
        }

        $this->fileService->deleteFile($file, true);

        return response()->json([
            'success' => true,
            'message' => 'Arsip cadangan berhasil dihapus.',
        ]);
    }
}
