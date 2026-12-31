<?php

namespace App\Support;

use App\Services\BackupService;

class SystemMaintenance
{
    public static function filePath(): string
    {
        return storage_path('app/system_maintenance.json');
    }

    /**
     * Ambil status mode pemeliharaan manual (tanpa memasukkan lock restore).
     *
     * @return array{is_maintenance: bool, mode: string, message: string, started_at: ?string, updated_by: ?string}
     */
    public static function getManualStatus(): array
    {
        $path = self::filePath();
        $defaultMsg = 'Sistem sedang dalam pemeliharaan dan pembaruan oleh Administrator. Silakan coba beberapa saat lagi.';

        if (!is_file($path)) {
            return [
                'is_maintenance' => false,
                'mode' => 'active',
                'message' => $defaultMsg,
                'started_at' => null,
                'updated_by' => null,
            ];
        }

        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return [
                'is_maintenance' => true,
                'mode' => 'maintenance',
                'message' => $defaultMsg,
                'started_at' => null,
                'updated_by' => null,
            ];
        }

        return [
            'is_maintenance' => true,
            'mode' => 'maintenance',
            'message' => trim((string) ($decoded['message'] ?? '')) ?: $defaultMsg,
            'started_at' => $decoded['started_at'] ?? null,
            'updated_by' => $decoded['updated_by'] ?? null,
        ];
    }

    /**
     * Kembalikan lock pemeliharaan aktif (baik dari proses restore maupun mode Perbaikan manual).
     *
     * @return array<string, mixed>|null
     */
    public static function getActiveLock(): ?array
    {
        $restoreLock = BackupService::getActiveRestoreLock();
        if ($restoreLock !== null) {
            return $restoreLock;
        }

        $manual = self::getManualStatus();
        if ($manual['is_maintenance']) {
            return [
                'type' => 'manual',
                'message' => $manual['message'],
                'started_at' => $manual['started_at'],
                'updated_by' => $manual['updated_by'],
            ];
        }

        return null;
    }

    public static function enable(string $message, ?string $updatedBy = null): void
    {
        $dir = dirname(self::filePath());
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $payload = [
            'message' => trim($message) !== ''
                ? trim($message)
                : 'Sistem sedang dalam pemeliharaan dan pembaruan oleh Administrator. Silakan coba beberapa saat lagi.',
            'started_at' => now()->toIso8601String(),
            'updated_by' => $updatedBy,
        ];

        @file_put_contents(
            self::filePath(),
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    public static function disable(): void
    {
        $path = self::filePath();
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
