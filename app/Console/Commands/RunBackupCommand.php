<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class RunBackupCommand extends Command
{
    protected $signature = 'sipege:backup-run
                            {--scope= : Lingkup pencadangan (full|database|media)}
                            {--unit= : ID Unit SPPG (kosongkan untuk platform penuh)}
                            {--scheduled : Jalankan hanya jika jadwal otomatis aktif dan waktunya sesuai}';

    protected $description = 'Jalankan pencadangan database & media SIPEGE beserta pembersihan retensi otomatis.';

    public function handle(BackupService $backupService): int
    {
        $schedule = $backupService->getScheduleConfig();

        if ($this->option('scheduled')) {
            if (empty($schedule['auto_backup'])) {
                $this->info('Pencadangan otomatis sedang nonaktif di Pengaturan.');
                return self::SUCCESS;
            }
            if (!$backupService->isScheduledRunDueNow()) {
                $this->info('Belum waktunya eksekusi pencadangan terjadwal sesuai frekuensi & jam.');
                return self::SUCCESS;
            }
        }

        $lingkup = $this->option('scope') ?: ($schedule['tipe_default'] ?? 'full');
        $unitOpt = $this->option('unit');
        $unitId = $unitOpt ? (int) $unitOpt : null;

        $file = $backupService->createBackup([
            'lingkup' => $lingkup,
            'unit_sppg_id' => $unitId,
            'is_full_system' => $unitId === null,
            'dibuat_oleh' => 'Cron Scheduler',
            'dibuat_oleh_jabatan' => 'Sistem Otomatis',
            'catatan' => $this->option('scheduled')
                ? 'Pencadangan terjadwal otomatis server.'
                : 'Pencadangan melalui CLI Artisan.',
        ]);

        if ($this->option('scheduled')) {
            $backupService->markScheduledRunNow();
        }

        $retention = (int) ($schedule['retensi_hari'] ?? 14);
        $pruned = $backupService->pruneExpiredBackups($retention);

        $this->info("Pencadangan selesai: {$file->original_name} ({$file->size_formatted}) [disk: {$file->disk}].");
        if ($pruned > 0) {
            $this->info("Retensi otomatis: {$pruned} arsip lama (>{$retention} hari) dihapus.");
        }

        return self::SUCCESS;
    }
}
