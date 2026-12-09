<?php

namespace App\Console\Commands;

use App\Services\TenantPathResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CleanupTempFilesCommand extends Command
{
    protected $signature = 'sipege:cleanup-temp {--hours=2 : Hapus berkas temp yang lebih lama dari N jam}';

    protected $description = 'Bersihkan berkas sementara (Excel, Word, Reader R2, Backup stage) di storage/app/temp.';

    public function handle(): int
    {
        $hours = max(0, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours)->getTimestamp();
        $tempRoot = TenantPathResolver::tempDir();

        if (!is_dir($tempRoot)) {
            $this->info('Direktori temp belum ada, tidak ada yang dibersihkan.');
            return self::SUCCESS;
        }

        $deletedFiles = 0;
        $freedBytes = 0;

        foreach (File::allFiles($tempRoot) as $file) {
            if ($file->getMTime() <= $cutoff) {
                $size = $file->getSize();
                if (@unlink($file->getPathname())) {
                    $deletedFiles++;
                    $freedBytes += $size;
                }
            }
        }

        // Hapus subdirektori kosong
        $dirs = File::directories($tempRoot);
        foreach ($dirs as $dir) {
            if (count(File::allFiles($dir)) === 0 && count(File::directories($dir)) === 0) {
                @rmdir($dir);
            }
        }

        $mb = round($freedBytes / 1048576, 2);
        $this->info("Pembersihan temp selesai: {$deletedFiles} berkas dihapus ({$mb} MB dibebaskan).");

        return self::SUCCESS;
    }
}
