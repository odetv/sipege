<?php

namespace App\Services;

use App\Models\TenantFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class BackupTaskService
{
    public function __construct(private readonly BackupService $backupService)
    {
    }

    /**
     * Direktori penyimpanan status tugas latar belakang (terpisah dari DB agar aman saat restore).
     */
    public function taskDir(): string
    {
        return TenantPathResolver::tempDir('backup_tasks');
    }

    public function uploadStageDir(): string
    {
        $dir = $this->taskDir() . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public function taskFilePath(string $taskId): string
    {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $taskId);
        return $this->taskDir() . DIRECTORY_SEPARATOR . "{$safeId}.json";
    }

    /**
     * Daftarkan tugas latar belakang baru (backup atau restore) dan langsung jalankan di background.
     */
    public function dispatchTask(string $type, array $payload, ?int $unitId, bool $isSuperAdmin, ?int $userId = null): array
    {
        $taskId = Str::uuid()->toString();
        $now = now()->toIso8601String();

        $state = [
            'task_id' => $taskId,
            'type' => $type, // 'backup' | 'restore'
            'unit_sppg_id' => $unitId,
            'is_super_admin' => $isSuperAdmin,
            'user_id' => $userId,
            'status' => 'queued',
            'progress' => 2,
            'phase' => 'queued',
            'message' => $type === 'backup'
                ? 'Menyiapkan antrean pencadangan latar belakang...'
                : 'Menyiapkan antrean pemulihan data latar belakang...',
            'detail' => null,
            'payload' => $this->protectTaskPayload($payload),
            'result' => null,
            'error' => null,
            'started_at' => $now,
            'updated_at' => $now,
            'finished_at' => null,
        ];

        $this->writeTaskState($taskId, $state);
        $this->spawnBackgroundWorker($taskId);

        return $this->sanitizeForClient($state);
    }

    public function getTask(string $taskId): ?array
    {
        $path = $this->taskFilePath($taskId);
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function getSanitizedTask(string $taskId): ?array
    {
        $state = $this->getTask($taskId);
        return $state ? $this->sanitizeForClient($state) : null;
    }

    /**
     * Ambil tugas yang sedang aktif atau baru selesai (<= 180 detik terakhir) milik unit/admin.
     */
    public function listRecentTasks(?int $unitId, bool $isSuperAdmin): array
    {
        $dir = $this->taskDir();
        if (!is_dir($dir)) {
            return [];
        }

        $tasks = [];
        $nowTs = time();

        foreach (File::files($dir) as $file) {
            if (strtolower($file->getExtension()) !== 'json') {
                continue;
            }
            $raw = @file_get_contents($file->getPathname());
            if ($raw === false) {
                continue;
            }
            $state = json_decode($raw, true);
            if (!is_array($state) || empty($state['task_id'])) {
                continue;
            }

            if (!$isSuperAdmin) {
                if (!empty($state['is_super_admin']) || !$unitId || ($state['unit_sppg_id'] ?? null) === null || (int) $state['unit_sppg_id'] !== (int) $unitId) {
                    continue;
                }
            } elseif ($unitId && ($state['unit_sppg_id'] ?? null) !== null && (int) $state['unit_sppg_id'] !== (int) $unitId) {
                continue;
            }

            $status = $state['status'] ?? 'queued';
            $updatedTs = !empty($state['updated_at']) ? strtotime($state['updated_at']) : $file->getMTime();

            // Tampilkan task yang masih berjalan atau selesai dalam 3 menit terakhir
            if (in_array($status, ['queued', 'running'], true) || ($nowTs - $updatedTs) <= 180) {
                $tasks[] = $this->sanitizeForClient($state);
            }
        }

        usort($tasks, fn ($a, $b) => strcmp((string) ($b['started_at'] ?? ''), (string) ($a['started_at'] ?? '')));

        return $tasks;
    }

    /**
     * Eksekusi task (dipanggil oleh command `sipege:backup-execute {taskId}`).
     */
    public function executeTask(string $taskId): void
    {
        $state = $this->getTask($taskId);
        if (!$state) {
            throw new RuntimeException("Task {$taskId} tidak ditemukan.");
        }

        $this->updateTaskProgress($taskId, [
            'status' => 'running',
            'progress' => 5,
            'phase' => 'starting',
            'message' => ($state['type'] ?? 'backup') === 'backup'
                ? 'Memulai pencadangan di latar belakang...'
                : 'Memulai pemulihan data di latar belakang...',
        ]);

        $onProgress = function (int $progress, string $phase, string $message, ?array $detail = null) use ($taskId): void {
            $this->updateTaskProgress($taskId, [
                'status' => 'running',
                'progress' => max(1, min(99, $progress)),
                'phase' => $phase,
                'message' => $message,
                'detail' => $detail,
            ]);
        };

        $cleanupPaths = [];

        try {
            $payload = $this->unprotectTaskPayload((array) ($state['payload'] ?? []));
            $type = $state['type'] ?? 'backup';

            if ($type === 'backup') {
                $file = $this->backupService->createBackup($payload, $onProgress);

                $this->updateTaskProgress($taskId, [
                    'status' => 'completed',
                    'progress' => 100,
                    'phase' => 'done',
                    'message' => "Cadangan {$file->original_name} ({$file->size_formatted}) selesai dibuat.",
                    'result' => [
                        'success' => true,
                        'type' => 'backup',
                        'message' => "Cadangan {$file->original_name} ({$file->size_formatted}) berhasil dibuat.",
                        'backup' => [
                            'uuid' => $file->uuid,
                            'original_name' => $file->original_name,
                            'size_formatted' => $file->size_formatted,
                        ],
                    ],
                    'finished_at' => now()->toIso8601String(),
                ]);
                return;
            }

            if ($type === 'restore') {
                $archivePath = $payload['archive_path'] ?? null;
                $originalFilename = $payload['original_filename'] ?? null;
                $sourceUuid = $payload['source_uuid'] ?? null;

                if (!empty($payload['cleanup_archive']) && $archivePath) {
                    $cleanupPaths[] = $archivePath;
                }

                if (!$archivePath && $sourceUuid) {
                    $onProgress(8, 'download_archive', 'Mengunduh berkas arsip cadangan dari penyimpanan...');
                    $file = TenantFile::where('uuid', $sourceUuid)->where('category', 'backup')->firstOrFail();
                    $local = TenantPathResolver::copyTenantFileToLocalReadable($file);
                    if (!$local) {
                        throw new RuntimeException('Berkas arsip fisik tidak dapat dibaca dari penyimpanan.');
                    }
                    $archivePath = $local['path'];
                    $originalFilename = $file->original_name;
                    if (!empty($local['cleanup'])) {
                        $cleanupPaths[] = $archivePath;
                    }
                }

                if (!$archivePath || !is_file($archivePath)) {
                    throw new RuntimeException('Berkas arsip pemulihan tidak ditemukan.');
                }

                $archiveBytes = @filesize($archivePath) ?: 0;
                $targetUnitIds = isset($payload['target_unit_ids']) && is_array($payload['target_unit_ids'])
                    ? array_values(array_unique(array_filter(array_map('intval', $payload['target_unit_ids']), fn ($id) => $id > 0)))
                    : null;

                $result = $this->backupService->inspectOrRestoreFromArchive(
                    $archivePath,
                    'direct',
                    $payload['password'] ?? null,
                    $payload['requester_unit_id'] ?? null,
                    (bool) ($payload['is_super_admin'] ?? false),
                    $originalFilename,
                    $onProgress,
                    $targetUnitIds
                );

                // Simpan catatan riwayat pemulihan agar permanen di tab Riwayat
                $restoredUnitIds = (array) ($result['restored_unit_ids'] ?? []);
                $logUnitId = !empty($result['is_full_restore'])
                    ? null
                    : (count($restoredUnitIds) === 1
                        ? $restoredUnitIds[0]
                        : (!empty($restoredUnitIds) ? null : ($payload['requester_unit_id'] ?? ($result['manifest']['tenant_id'] ?? null))));

                $this->backupService->recordRestoreLog([
                    'unit_sppg_id' => $logUnitId,
                    'user_id' => $state['user_id'] ?? null,
                    'filename' => $originalFilename ?: basename($archivePath),
                    'archive_size_formatted' => TenantFile::formatBytes((int) $archiveBytes),
                    'manifest' => array_merge((array) ($result['manifest'] ?? []), [
                        'is_full_system' => (bool) ($result['is_full_restore'] ?? ($result['manifest']['is_full_system'] ?? false)),
                    ]),
                    'included_units' => $result['included_units'] ?? [],
                    'dibuat_oleh' => $payload['dibuat_oleh'] ?? 'Administrator SPPG',
                    'dibuat_oleh_jabatan' => $payload['dibuat_oleh_jabatan'] ?? 'Administrator',
                    'message' => $result['message'] ?? 'Pemulihan selesai.',
                    'restored_tables' => $result['restored_tables'] ?? 0,
                    'restored_rows' => $result['restored_rows'] ?? 0,
                    'media_restored' => $result['media_restored'] ?? 0,
                    'sequences_reset' => $result['sequences_reset'] ?? 0,
                    'schema_adaptations' => $result['schema_adaptations'] ?? [],
                    'sumber_pemulihan' => $sourceUuid ? 'riwayat' : 'unggah_berkas',
                ]);

                $this->updateTaskProgress($taskId, [
                    'status' => 'completed',
                    'progress' => 100,
                    'phase' => 'done',
                    'message' => $result['message'] ?? 'Pemulihan selesai sempurna.',
                    'result' => array_merge(['success' => true, 'type' => 'restore'], $result),
                    'finished_at' => now()->toIso8601String(),
                ]);
            }
        } catch (\Throwable $e) {
            $this->updateTaskProgress($taskId, [
                'status' => 'failed',
                'progress' => 100,
                'phase' => 'failed',
                'message' => $e->getMessage(),
                'error' => $e->getMessage(),
                'finished_at' => now()->toIso8601String(),
            ]);
        } finally {
            foreach ($cleanupPaths as $p) {
                if ($p && is_file($p)) {
                    @unlink($p);
                }
            }
            $this->scrubTaskPayload($taskId);
        }
    }

    public function updateTaskProgress(string $taskId, array $patch): void
    {
        $current = $this->getTask($taskId) ?: ['task_id' => $taskId];
        $updated = array_merge($current, $patch, [
            'updated_at' => now()->toIso8601String(),
        ]);
        $this->writeTaskState($taskId, $updated);
    }

    public function sanitizeForClient(array $state): array
    {
        unset($state['payload']);
        return $state;
    }

    private function protectTaskPayload(array $payload): array
    {
        foreach (['kata_sandi', 'password'] as $key) {
            if (!empty($payload[$key]) && is_string($payload[$key])) {
                $payload[$key] = 'enc:' . \Illuminate\Support\Facades\Crypt::encryptString($payload[$key]);
            }
        }
        return $payload;
    }

    private function unprotectTaskPayload(array $payload): array
    {
        foreach (['kata_sandi', 'password'] as $key) {
            if (!empty($payload[$key]) && is_string($payload[$key]) && str_starts_with($payload[$key], 'enc:')) {
                try {
                    $payload[$key] = \Illuminate\Support\Facades\Crypt::decryptString(substr($payload[$key], 4));
                } catch (\Throwable) {
                    $payload[$key] = '';
                }
            }
        }
        return $payload;
    }

    private function scrubTaskPayload(string $taskId): void
    {
        $current = $this->getTask($taskId);
        if (is_array($current) && array_key_exists('payload', $current)) {
            unset($current['payload']);
            $this->writeTaskState($taskId, $current);
        }
    }

    private function writeTaskState(string $taskId, array $state): void
    {
        $path = $this->taskFilePath($taskId);
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        @file_put_contents($path, $json !== false ? $json : '{}', LOCK_EX);
    }

    private function spawnBackgroundWorker(string $taskId): void
    {
        $artisan = base_path('artisan');
        $phpBin = $this->resolvePhpCliBinary();

        if (function_exists('popen')) {
            if (PHP_OS_FAMILY === 'Windows') {
                $cmd = 'start "" /B ' . escapeshellarg($phpBin) . ' ' . escapeshellarg($artisan)
                    . ' sipege:backup-execute ' . escapeshellarg($taskId) . ' > NUL 2>&1';
                $handle = @popen($cmd, 'r');
                if ($handle !== false) {
                    @pclose($handle);
                    return;
                }
            } else {
                $cmd = 'nohup ' . escapeshellarg($phpBin) . ' ' . escapeshellarg($artisan)
                    . ' sipege:backup-execute ' . escapeshellarg($taskId) . ' > /dev/null 2>&1 &';
                $handle = @popen($cmd, 'r');
                if ($handle !== false) {
                    @pclose($handle);
                    return;
                }
            }
        }

        // Fallback sinkron apabila OS/hosting memblokir popen
        $this->executeTask($taskId);
    }

    private function resolvePhpCliBinary(): string
    {
        $bin = PHP_BINARY;
        if (PHP_OS_FAMILY === 'Windows') {
            if (stripos(basename($bin), 'php.exe') !== false && is_file($bin)) {
                return $bin;
            }
            $candidate = dirname($bin) . DIRECTORY_SEPARATOR . 'php.exe';
            if (is_file($candidate)) {
                return $candidate;
            }
            return 'php';
        }

        if (stripos(basename($bin), 'fpm') !== false || stripos(basename($bin), 'cgi') !== false) {
            return 'php';
        }

        return is_file($bin) ? $bin : 'php';
    }
}
