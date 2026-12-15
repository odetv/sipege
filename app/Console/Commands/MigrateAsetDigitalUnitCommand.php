<?php

namespace App\Console\Commands;

use App\Http\Controllers\AsetDigitalController;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MigrateAsetDigitalUnitCommand extends Command
{
    protected $signature = 'aset-digital:migrate-unit {unitId=1 : ID Unit SPPG penerima aset eksisting}';
    protected $description = 'Migrasikan berkas aset digital eksisting di public/images/ ke penyimpanan terisolasi milik Unit SPPG tertentu.';

    public function handle(TenantFileService $fileService): int
    {
        $unitId = (int) $this->argument('unitId');
        $unit = UnitSppg::find($unitId);

        if (!$unit) {
            $this->error("Unit SPPG #{$unitId} tidak ditemukan.");
            return self::FAILURE;
        }

        $folderMap = [
            'logo' => 'aset_logo',
            'denah' => 'aset_denah',
            'struktur' => 'aset_struktur',
            'plang-ruangan' => 'aset_plang',
            'poster' => 'aset_poster',
        ];

        $migrated = 0;
        $skipped = 0;
        $failed = 0;

        $this->info("Memigrasikan Aset Digital ke {$unit->nama} ({$unit->id_sppg})...");

        foreach ($folderMap as $folderName => $tenantCategory) {
            $dir = TenantPathResolver::systemAssetDir($folderName);
            if (!$dir || !File::exists($dir)) {
                continue;
            }

            foreach (File::files($dir) as $file) {
                $filename = $file->getFilename();
                $absPath = $file->getPathname();
                $hash = @hash_file('sha256', $absPath) ?: null;

                $exists = TenantFile::query()
                    ->where('unit_sppg_id', $unit->id)
                    ->where('category', $tenantCategory)
                    ->where(function ($q) use ($hash, $filename) {
                        if ($hash) {
                            $q->where('sha256_hash', $hash);
                        } else {
                            $q->where('original_name', $filename);
                        }
                    })
                    ->exists();

                if ($exists) {
                    $skipped++;
                    continue;
                }

                try {
                    $fileService->storeLocalFile(
                        $absPath,
                        $tenantCategory,
                        $filename,
                        [
                            'unit_sppg_id' => $unit->id,
                            'uploaded_by' => $unit->user_id,
                            'visibility' => 'private',
                            'fileable' => $unit,
                            'metadata' => [
                                'title' => pathinfo($filename, PATHINFO_FILENAME),
                                'description' => '',
                                'migrated_from_global' => true,
                            ],
                        ]
                    );
                    $migrated++;
                    $this->line("  + [{$tenantCategory}] {$filename}");
                } catch (\Throwable $e) {
                    $failed++;
                    $this->error("  ! Gagal [{$tenantCategory}] {$filename}: {$e->getMessage()}");
                }
            }
        }

        $this->info("Selesai: {$migrated} berkas dimigrasikan, {$skipped} sudah ada, {$failed} gagal.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
