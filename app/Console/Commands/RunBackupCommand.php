<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class RunBackupCommand extends Command
{
    protected $signature = 'sipege:backup-run
                            {--scope= : Lingkup backup (full|database|media)}
                            {--unit= : ID Unit SPPG (kosongkan untuk full system)}
                            {--scheduled : Jalankan hanya jika jadwal auto_backup aktif}';

    protected $description = 'Jalankan pencadangan database & media SIPEGE beserta pembersihan retensi otomatis.';

    public function handle(BackupService $backupService): int
    {
        $schedule = $backupService->getScheduleConfig();

        if ($this->option('scheduled') && empty($schedule['auto_backup'])) {
            $this->info('Auto-backup sedang nonaktif di Pengaturan.');
            return self::SUCCESS;
        }

        $lingkup = $this->option('scope') ?: ($schedule['tipe_default'] ?? 'full');
        $unitOpt = $this->option('unit');
        $unitId = $unitOpt ? (int) $unitOpt : null;

        $file = $backupService->createBackup([
            'lingkup' => $lingkup,
            'unit_sppg_id' => $unitId,
            'is_full_system' => $unitId === null,
            'dibuat_oleh' => 'Sistem Otomatis (Cron)',
            'catatan' => $this->option('scheduled')
                ? 'Pencadangan terjadwal otomatis server.'
                : 'Pencadangan melalui CLI Artisan.',
        ]);

        $retention = (int) ($schedule['retensi_hari'] ?? 14);
        $pruned = $backupService->pruneExpiredBackups($retention);

        $this->info("Backup selesai: {$file->original_name} ({$file->size_formatted}) [disk: {$file->disk}].");
        if ($pruned > 0) {
            $this->info("Retensi otomatis: {$pruned} arsip lama (>{$retention} hari) dihapus.");
        }

        return self::SUCCESS;
    }
}
