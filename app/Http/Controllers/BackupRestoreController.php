<?php

namespace App\Http\Controllers;

use App\Models\TenantFile;
use App\Services\BackupService;
use App\Services\BackupTaskService;
use App\Services\StorageConfigService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BackupRestoreController extends Controller
{
    public function __construct(
        private readonly BackupService $backupService,
        private readonly BackupTaskService $taskService,
        private readonly TenantFileService $fileService
    ) {
    }

    /**
     * Tampilkan Halaman UI Cadangkan & Pulihkan Sistem SPPG.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        $scheduleConfig = $this->backupService->getScheduleConfig();

        $memoBackup = null;
        $resolveBackup = function () use (&$memoBackup, $unitSppg, $isSuperAdmin, $scheduleConfig): array {
            if ($memoBackup !== null) {
                return $memoBackup;
            }

            $dbConnection = config('database.default');
            $dbName = config("database.connections.{$dbConnection}.database", 'sipege_db');
            $tableCount = $this->backupService->countDatabaseTables();

            $backupHistory = $this->backupService->getBackupHistory($unitSppg?->id, $isSuperAdmin);

            $onlyBackups = array_values(array_filter($backupHistory, fn ($item) => ($item['aktivitas'] ?? 'cadangan') === 'cadangan'));
            $totalBytes = array_sum(array_column($onlyBackups, 'size_bytes'));
            $latestBackup = $onlyBackups[0] ?? null;

            $summary = [
                'total_cadangan' => count($onlyBackups),
                'total_ukuran' => TenantFile::formatBytes((int) $totalBytes),
                'cadangan_terakhir' => $latestBackup ? ($latestBackup['created_at_human'] ?? $latestBackup['created_at']) : 'Belum ada cadangan',
                'cadangan_terakhir_ukuran' => $latestBackup['ukuran'] ?? '0 B',
                'status_sistem' => 'Optimal & Aman',
                'db_name' => basename((string) $dbName),
                'db_driver' => strtoupper($dbConnection),
                'total_tabel' => $tableCount,
                'auto_backup_status' => !empty($scheduleConfig['auto_backup'])
                    ? 'Otomatis (' . ucfirst($scheduleConfig['frekuensi']) . ' ' . $scheduleConfig['jam_eksekusi'] . ' WITA)'
                    : 'Manual (Nonaktif)',
                'retensi_hari' => (int) ($scheduleConfig['retensi_hari'] ?? 14),
                'active_storage_driver' => StorageConfigService::getActiveDriver(),
                'is_cloud_active' => StorageConfigService::isCloudActive(),
            ];

            $allUnitsSppg = $this->backupService->listAllSppgUnits(
                $isSuperAdmin ? null : ($unitSppg?->id ? [$unitSppg->id] : [])
            );

            $storageUsage = $isSuperAdmin
                ? $this->fileService->getGlobalStorageUsageSummary()
                : $this->fileService->getStorageUsageSummary($unitSppg?->id);

            return $memoBackup = [
                'allUnitsSppg' => $allUnitsSppg,
                'summary' => $summary,
                'backupHistory' => $backupHistory,
                'storageUsage' => $storageUsage,
                'activeTasks' => $this->taskService->listRecentTasks($unitSppg?->id, $isSuperAdmin),
            ];
        };

        return Inertia::render('Pengaturan/BackupRestore', [
            'unitSppg' => $unitSppg,
            'allUnitsSppg' => Inertia::defer(fn () => $resolveBackup()['allUnitsSppg']),
            'isSuperAdmin' => $isSuperAdmin,
            'summary' => Inertia::defer(fn () => $resolveBackup()['summary']),
            'backupHistory' => Inertia::defer(fn () => $resolveBackup()['backupHistory']),
            'scheduleConfig' => $scheduleConfig,
            'storageUsage' => Inertia::defer(fn () => $resolveBackup()['storageUsage']),
            'activeTasks' => Inertia::defer(fn () => $resolveBackup()['activeTasks']),
        ]);
    }

    /**
     * Buat cadangan baru di latar belakang dan kembalikan task_id untuk dipantau progresnya.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lingkup' => 'required|string|in:full,database,media',
            'format_kompresi' => 'nullable|string|in:zip,tar_gz',
            'cakupan_unit' => 'nullable|string|in:unit,platform,semua_sppg,pilihan',
            'unit_sppg_ids' => 'nullable|array',
            'unit_sppg_ids.*' => 'integer|min:1',
            'gunakan_enkripsi' => 'nullable|boolean',
            'kata_sandi' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:500',
        ]);

        $encrypt = (bool) ($validated['gunakan_enkripsi'] ?? false);
        $password = (string) ($validated['kata_sandi'] ?? '');
        if ($encrypt && strlen($password) < 8) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi enkripsi minimal 8 karakter.',
            ], 422);
        }

        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;
        if (!$isSuperAdmin && !$unit) {
            return response()->json([
                'success' => false,
                'message' => 'Unit SPPG tidak ditemukan untuk melakukan pencadangan.',
            ], 403);
        }

        $requestedScope = $validated['cakupan_unit'] ?? ($unit ? 'unit' : 'semua_sppg');
        $targetUnitIds = [];
        $isFullSystem = false;

        if ($isSuperAdmin) {
            $allKnownUnitIds = array_column($this->backupService->listAllSppgUnits(), 'id');
            if (empty($allKnownUnitIds)) {
                $isFullSystem = true;
            } elseif ($requestedScope === 'pilihan' || array_key_exists('unit_sppg_ids', $validated)) {
                $requestedIds = array_values(array_unique(array_filter(
                    array_map('intval', (array) ($validated['unit_sppg_ids'] ?? [])),
                    fn ($id) => $id > 0
                )));
                $selectedIds = array_values(array_intersect($allKnownUnitIds, $requestedIds));

                if (empty($selectedIds)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Pilih minimal 1 Unit SPPG yang akan dicadangkan.',
                    ], 422);
                }

                $allUnitsSelected = empty(array_diff($allKnownUnitIds, $selectedIds));
                $isFullSystem = $allUnitsSelected;
                $targetUnitIds = $allUnitsSelected ? [] : $selectedIds;
            } elseif (in_array($requestedScope, ['platform', 'semua_sppg'], true) || !$unit) {
                $isFullSystem = true;
            } else {
                $targetUnitIds = [$unit->id];
            }
        } else {
            $targetUnitIds = [$unit->id];
        }

        $taskUnitId = (!$isFullSystem && count($targetUnitIds) === 1) ? $targetUnitIds[0] : null;
        $jabatan = BackupService::resolveUserJabatan($user, $taskUnitId);
        $namaPelaksana = $user?->nama_lengkap ?? $user?->nama ?? 'Administrator SPPG';

        $task = $this->taskService->dispatchTask(
            'backup',
            [
                'lingkup' => $validated['lingkup'],
                'format_kompresi' => $validated['format_kompresi'] ?? 'zip',
                'unit_sppg_id' => $taskUnitId,
                'unit_sppg_ids' => $targetUnitIds,
                'is_full_system' => $isFullSystem,
                'gunakan_enkripsi' => $encrypt,
                'kata_sandi' => $password,
                'catatan' => $validated['catatan'] ?? '',
                'dibuat_oleh' => $namaPelaksana,
                'dibuat_oleh_jabatan' => $jabatan,
                'user_id' => $user?->id,
            ],
            $taskUnitId,
            $isSuperAdmin,
            $user?->id
        );

        return response()->json([
            'success' => true,
            'async' => true,
            'task' => $task,
            'message' => 'Proses pencadangan dimulai di latar belakang. Anda dapat memantau progresnya secara langsung.',
        ], 202);
    }

    /**
     * Pratinjau isi arsip cadangan (tabel, jumlah baris, kategori & daftar berkas media).
     */
    public function preview(Request $request, string $uuid): JsonResponse
    {
        $file = TenantFile::where('uuid', $uuid)->where('category', 'backup')->firstOrFail();
        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        if (!$isSuperAdmin && (!$unit || (int) $file->unit_sppg_id !== (int) $unit->id)) {
            return response()->json(['success' => false, 'message' => 'Arsip bukan milik unit Anda.'], 403);
        }

        try {
            $preview = $this->backupService->previewBackupArchive(
                $file,
                $request->query('password') ?: null,
                $unit?->id,
                $isSuperAdmin
            );

            return response()->json([
                'success' => true,
                'preview' => $preview,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    private const VALIDATION_TTL_MINUTES = 15;

    private function issueValidationToken(
        ?int $userId,
        ?int $unitId,
        string $archiveSha256,
        ?string $sourceUuid,
        string $originalFilename,
        ?string $password,
        ?string $stagedPath = null
    ): string {
        $token = Str::uuid()->toString();
        Cache::put("backup_restore_validation:{$token}", [
            'user_id' => $userId,
            'unit_id' => $unitId,
            'archive_sha256' => $archiveSha256,
            'source_uuid' => $sourceUuid,
            'original_filename' => $originalFilename,
            'password_sha256' => hash('sha256', (string) ($password ?? '')),
            'staged_path' => $stagedPath,
            'validated_at' => now()->toIso8601String(),
        ], now()->addMinutes(self::VALIDATION_TTL_MINUTES));

        return $token;
    }

    private function assertAndConsumeValidationToken(
        string $token,
        ?int $userId,
        ?string $archiveSha256,
        ?string $sourceUuid,
        ?string $password,
        bool $consume = false
    ): ?string {
        $key = "backup_restore_validation:{$token}";
        $cached = Cache::get($key);

        if (!is_array($cached)) {
            return 'Validasi arsip belum dilakukan atau sudah kedaluwarsa (lebih dari 15 menit). Harap jalankan Validasi Berkas (Dry Run) terlebih dahulu.';
        }

        if ((int) ($cached['user_id'] ?? 0) !== (int) ($userId ?? 0)) {
            return 'Token validasi tidak sesuai dengan akun yang masuk saat ini. Harap validasi ulang arsip.';
        }

        if ($sourceUuid !== null && ($cached['source_uuid'] ?? null) !== $sourceUuid) {
            return 'Token validasi bukan milik berkas cadangan ini. Harap jalankan Uji Validasi ulang.';
        }

        if ($archiveSha256 !== null && !hash_equals((string) ($cached['archive_sha256'] ?? ''), $archiveSha256)) {
            return 'Isi berkas arsip berubah setelah validasi dilakukan. Harap jalankan Validasi Berkas ulang sebelum memulihkan.';
        }

        $pwdHash = hash('sha256', (string) ($password ?? ''));
        if (!hash_equals((string) ($cached['password_sha256'] ?? ''), $pwdHash)) {
            return 'Kata sandi enkripsi berubah setelah validasi. Harap jalankan Validasi ulang dengan kata sandi terbaru.';
        }

        if ($consume) {
            Cache::forget($key);
        }

        return null;
    }

    /**
     * Validasi (Dry Run) atau Pulihkan (Direct Restore di latar belakang) dari arsip riwayat.
     */
    public function restore(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'mode' => 'nullable|string|in:dry_run,direct',
            'password' => 'nullable|string|max:100',
            'validation_token' => 'nullable|string|uuid',
            'target_unit_ids' => 'nullable|array',
            'target_unit_ids.*' => 'integer|min:1',
        ]);

        $file = TenantFile::where('uuid', $uuid)->where('category', 'backup')->firstOrFail();
        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        if (!$isSuperAdmin && (!$unit || (int) $file->unit_sppg_id !== (int) $unit->id)) {
            return response()->json(['success' => false, 'message' => 'Arsip bukan milik unit Anda.'], 403);
        }

        $mode = $validated['mode'] ?? 'dry_run';

        if ($mode === 'dry_run') {
            $local = TenantPathResolver::copyTenantFileToLocalReadable($file);
            if (!$local) {
                return response()->json(['success' => false, 'message' => 'Berkas arsip fisik tidak dapat dibaca.'], 404);
            }

            try {
                $result = $this->backupService->inspectOrRestoreFromArchive(
                    $local['path'],
                    'dry_run',
                    $validated['password'] ?? null,
                    $unit?->id,
                    $isSuperAdmin,
                    $file->original_name
                );

                $validationToken = $this->issueValidationToken(
                    $user?->id,
                    $unit?->id,
                    (string) ($result['archive_sha256'] ?? ''),
                    $file->uuid,
                    $file->original_name,
                    $validated['password'] ?? null
                );

                return response()->json(array_merge([
                    'success' => true,
                    'async' => false,
                    'validation_token' => $validationToken,
                    'validation_ttl_minutes' => self::VALIDATION_TTL_MINUTES,
                ], $result));
            } catch (\Throwable $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            } finally {
                if ($local['cleanup'] && is_file($local['path'])) {
                    @unlink($local['path']);
                }
            }
        }

        if (empty($validated['validation_token'])) {
            return response()->json([
                'success' => false,
                'message' => 'Langkah wajib belum terpenuhi: jalankan Uji Validasi (Dry Run) hingga lulus 100% sebelum memulihkan data.',
            ], 422);
        }

        $targetRestoreUnitIds = null;
        if ($isSuperAdmin && array_key_exists('target_unit_ids', $validated)) {
            $targetRestoreUnitIds = array_values(array_unique(array_filter(
                array_map('intval', (array) $validated['target_unit_ids']),
                fn ($id) => $id > 0
            )));
            if (empty($targetRestoreUnitIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pilih minimal 1 Unit SPPG yang akan dipulihkan.',
                ], 422);
            }
        }

        $tokenErr = $this->assertAndConsumeValidationToken(
            $validated['validation_token'],
            $user?->id,
            null,
            $file->uuid,
            $validated['password'] ?? null,
            true
        );
        if ($tokenErr !== null) {
            return response()->json(['success' => false, 'message' => $tokenErr], 422);
        }

        $jabatan = BackupService::resolveUserJabatan($user, $unit?->id);
        $namaPelaksana = $user?->nama_lengkap ?? $user?->nama ?? 'Administrator SPPG';

        $task = $this->taskService->dispatchTask(
            'restore',
            [
                'source_uuid' => $file->uuid,
                'password' => $validated['password'] ?? null,
                'requester_unit_id' => $unit?->id,
                'is_super_admin' => $isSuperAdmin,
                'target_unit_ids' => $targetRestoreUnitIds,
                'original_filename' => $file->original_name,
                'dibuat_oleh' => $namaPelaksana,
                'dibuat_oleh_jabatan' => $jabatan,
            ],
            $unit?->id,
            $isSuperAdmin,
            $user?->id
        );

        return response()->json([
            'success' => true,
            'async' => true,
            'task' => $task,
            'message' => 'Proses pemulihan data dimulai di latar belakang. Pantau progres secara langsung pada panel pemantauan.',
        ], 202);
    }

    /**
     * Upload berkas arsip cadangan (.zip / .tar.gz) eksternal untuk Dry Run (wajib) atau Direct Restore (latar belakang).
     */
    public function uploadRestore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => 'required_without:validation_token|nullable|file|max:512000',
            'mode' => 'nullable|string|in:dry_run,direct',
            'password' => 'nullable|string|max:100',
            'validation_token' => 'nullable|string|uuid',
            'target_unit_ids' => 'nullable|array',
            'target_unit_ids.*' => 'integer|min:1',
        ]);

        $uploaded = $request->file('file');
        $originalName = $uploaded ? $uploaded->getClientOriginalName() : '';
        $lowerName = strtolower($originalName);

        if ($uploaded && !str_ends_with($lowerName, '.zip') && !str_ends_with($lowerName, '.tar.gz') && !str_ends_with($lowerName, '.tgz') && !str_ends_with($lowerName, '.tar')) {
            return response()->json([
                'success' => false,
                'message' => 'Format berkas tidak didukung. Gunakan arsip resmi SIPEGE berformat .zip atau .tar.gz.',
            ], 422);
        }

        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;
        if (!$isSuperAdmin && !$unit) {
            return response()->json([
                'success' => false,
                'message' => 'Unit SPPG Anda belum terhubung sehingga tidak dapat memulihkan arsip.',
            ], 403);
        }
        $mode = $validated['mode'] ?? 'dry_run';

        if ($mode === 'dry_run') {
            if (!$uploaded) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pilih berkas arsip cadangan (.zip atau .tar.gz) terlebih dahulu.',
                ], 422);
            }

            try {
                $result = $this->backupService->inspectOrRestoreFromArchive(
                    $uploaded->getRealPath(),
                    'dry_run',
                    $validated['password'] ?? null,
                    $unit?->id,
                    $isSuperAdmin,
                    $originalName
                );

                // Simpan arsip tervalidasi sementara agar Langkah 2 tidak perlu mengunggah ulang berkas besar
                $stageExt = str_ends_with($lowerName, '.tar.gz') ? 'tar.gz' : ($uploaded->getClientOriginalExtension() ?: 'zip');
                $stagedName = 'restore_staged_' . Str::uuid()->toString() . '.' . $stageExt;
                $stageDir = $this->taskService->uploadStageDir();
                $uploaded->move($stageDir, $stagedName);
                $stagedPath = $stageDir . DIRECTORY_SEPARATOR . $stagedName;

                $validationToken = $this->issueValidationToken(
                    $user?->id,
                    $unit?->id,
                    (string) ($result['archive_sha256'] ?? ''),
                    null,
                    $originalName,
                    $validated['password'] ?? null,
                    $stagedPath
                );

                return response()->json(array_merge([
                    'success' => true,
                    'async' => false,
                    'validation_token' => $validationToken,
                    'validation_ttl_minutes' => self::VALIDATION_TTL_MINUTES,
                ], $result));
            } catch (\Throwable $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
        }

        if (empty($validated['validation_token'])) {
            return response()->json([
                'success' => false,
                'message' => 'Langkah wajib belum terpenuhi: berkas arsip harus lolos Validasi Ketat (Dry Run) terlebih dahulu sebelum dipulihkan.',
            ], 422);
        }

        $targetRestoreUnitIds = null;
        if ($isSuperAdmin && array_key_exists('target_unit_ids', $validated)) {
            $targetRestoreUnitIds = array_values(array_unique(array_filter(
                array_map('intval', (array) $validated['target_unit_ids']),
                fn ($id) => $id > 0
            )));
            if (empty($targetRestoreUnitIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pilih minimal 1 Unit SPPG yang akan dipulihkan.',
                ], 422);
            }
        }

        $cachedToken = Cache::get("backup_restore_validation:{$validated['validation_token']}");
        $stagedFromToken = is_array($cachedToken) ? ($cachedToken['staged_path'] ?? null) : null;
        $cachedOriginalName = is_array($cachedToken) ? ($cachedToken['original_filename'] ?? null) : null;

        if ($uploaded) {
            $uploadedSha256 = hash_file('sha256', $uploaded->getRealPath()) ?: '';
            $tokenErr = $this->assertAndConsumeValidationToken(
                $validated['validation_token'],
                $user?->id,
                $uploadedSha256,
                null,
                $validated['password'] ?? null,
                true
            );
            if ($tokenErr !== null) {
                return response()->json(['success' => false, 'message' => $tokenErr], 422);
            }

            $stageExt = str_ends_with($lowerName, '.tar.gz') ? 'tar.gz' : ($uploaded->getClientOriginalExtension() ?: 'zip');
            $stagedName = 'restore_upload_' . Str::uuid()->toString() . '.' . $stageExt;
            $stageDir = $this->taskService->uploadStageDir();
            $uploaded->move($stageDir, $stagedName);
            $stagedPath = $stageDir . DIRECTORY_SEPARATOR . $stagedName;

            if (is_string($stagedFromToken) && $stagedFromToken !== $stagedPath && is_file($stagedFromToken)) {
                @unlink($stagedFromToken);
            }
        } elseif (is_string($stagedFromToken) && is_file($stagedFromToken)) {
            $stagedSha256 = hash_file('sha256', $stagedFromToken) ?: '';
            $tokenErr = $this->assertAndConsumeValidationToken(
                $validated['validation_token'],
                $user?->id,
                $stagedSha256,
                null,
                $validated['password'] ?? null,
                true
            );
            if ($tokenErr !== null) {
                return response()->json(['success' => false, 'message' => $tokenErr], 422);
            }

            $stagedPath = $stagedFromToken;
            $originalName = $cachedOriginalName ?: basename($stagedFromToken);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Berkas arsip tidak ditemukan atau sesi validasi telah kedaluwarsa. Harap unggah dan validasi ulang berkas arsip.',
            ], 422);
        }

        $jabatan = BackupService::resolveUserJabatan($user, $unit?->id);
        $namaPelaksana = $user?->nama_lengkap ?? $user?->nama ?? 'Administrator SPPG';

        $task = $this->taskService->dispatchTask(
            'restore',
            [
                'archive_path' => $stagedPath,
                'cleanup_archive' => true,
                'password' => $validated['password'] ?? null,
                'requester_unit_id' => $unit?->id,
                'is_super_admin' => $isSuperAdmin,
                'target_unit_ids' => $targetRestoreUnitIds,
                'original_filename' => $originalName,
                'dibuat_oleh' => $namaPelaksana,
                'dibuat_oleh_jabatan' => $jabatan,
            ],
            $unit?->id,
            $isSuperAdmin,
            $user?->id
        );

        return response()->json([
            'success' => true,
            'async' => true,
            'task' => $task,
            'message' => 'Arsip diunggah & proses pemulihan dijalankan di latar belakang.',
        ], 202);
    }

    /**
     * Daftar tugas cadangkan/pulihkan yang sedang berjalan atau baru selesai.
     */
    public function activeTasks(Request $request): JsonResponse
    {
        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        return response()->json([
            'success' => true,
            'tasks' => $this->taskService->listRecentTasks($unit?->id, $isSuperAdmin),
        ]);
    }

    /**
     * Cek progres terkini satu tugas latar belakang.
     */
    public function taskStatus(Request $request, string $taskId): JsonResponse
    {
        $task = $this->taskService->getSanitizedTask($taskId);
        if (!$task) {
            return response()->json(['success' => false, 'message' => 'Tugas tidak ditemukan.'], 404);
        }

        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;

        if (!$isSuperAdmin && (!empty($task['is_super_admin']) || !$unit || ($task['unit_sppg_id'] ?? null) === null || (int) $task['unit_sppg_id'] !== (int) $unit->id)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        return response()->json([
            'success' => true,
            'task' => $task,
        ]);
    }

    /**
     * Simpan konfigurasi jadwal pencadangan otomatis & retensi.
     */
    public function updateSchedule(Request $request): JsonResponse
    {
        if (!$request->user()?->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Hanya Superadmin yang dapat mengubah jadwal pencadangan global.'], 403);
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
            'message' => 'Konfigurasi jadwal pencadangan berhasil disimpan.',
            'schedule' => $saved,
        ]);
    }

    /**
     * Hapus arsip cadangan atau catatan riwayat pemulihan.
     */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $file = TenantFile::where('uuid', $uuid)->whereIn('category', ['backup', 'restore_log'])->firstOrFail();
        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();

        if (!$user?->isSuperAdmin() && (!$unit || (int) $file->unit_sppg_id !== (int) $unit->id)) {
            return response()->json(['success' => false, 'message' => 'Tidak diizinkan menghapus riwayat ini.'], 403);
        }

        $isRestoreLog = $file->category === 'restore_log';
        if ($isRestoreLog) {
            $file->forceDelete();
        } else {
            $this->fileService->deleteFile($file, true);
        }

        return response()->json([
            'success' => true,
            'message' => $isRestoreLog ? 'Catatan riwayat pemulihan berhasil dihapus.' : 'Arsip cadangan berhasil dihapus.',
        ]);
    }
}
