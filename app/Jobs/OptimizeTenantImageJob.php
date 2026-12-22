<?php

namespace App\Jobs;

use App\Models\TenantFile;
use App\Services\StorageConfigService;
use App\Services\TenantPathResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class OptimizeTenantImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $tenantFileId,
        public int $maxWidth = 1600,
        public int $quality = 82
    ) {
    }

    public function handle(): void
    {
        if (!extension_loaded('gd')) {
            return;
        }

        $file = TenantFile::find($this->tenantFileId);
        if (!$file || !$file->isImage()) {
            return;
        }

        // Jangan optimasi ulang jika file dipakai bersama lewat deduplikasi
        $sharedCount = TenantFile::where('disk', $file->disk)->where('path', $file->path)->count();
        if ($sharedCount > 1) {
            return;
        }

        StorageConfigService::applyConfig();
        $local = TenantPathResolver::copyTenantFileToLocalReadable($file);
        if (!$local) {
            return;
        }

        $tempWork = TenantPathResolver::tempFilePath('opt_img', $file->extension ?: 'jpg', 'optimize');

        try {
            $info = @getimagesize($local['path']);
            if (!$info || empty($info[0]) || empty($info[1])) {
                return;
            }

            [$width, $height, $type] = $info;
            // Cegah pixel-flood DoS saat GD mendekode gambar berukuran ekstrem
            if ($width > 12000 || $height > 12000 || ($width * $height) > 40000000) {
                return;
            }
            if ($width <= $this->maxWidth && $file->size_bytes <= 450 * 1024) {
                return;
            }

            $src = match ($type) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($local['path']),
                IMAGETYPE_PNG => @imagecreatefrompng($local['path']),
                default => null,
            };

            if (!$src) {
                return;
            }

            $newWidth = $width > $this->maxWidth ? $this->maxWidth : $width;
            $newHeight = (int) round(($height / $width) * $newWidth);

            $dst = imagecreatetruecolor($newWidth, $newHeight);
            if ($type === IMAGETYPE_PNG) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }

            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

            if ($type === IMAGETYPE_PNG) {
                imagepng($dst, $tempWork, 7);
            } else {
                imagejpeg($dst, $tempWork, $this->quality);
            }

            imagedestroy($src);
            imagedestroy($dst);

            if (is_file($tempWork) && filesize($tempWork) < $file->size_bytes) {
                $stream = fopen($tempWork, 'rb');
                try {
                    Storage::disk($file->disk)->put($file->path, $stream, [
                        'visibility' => $file->visibility,
                        'ContentType' => $file->mime_type,
                    ]);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                $meta = (array) ($file->metadata ?? []);
                $meta['optimized'] = true;
                $meta['original_size_bytes'] = $file->size_bytes;

                $file->update([
                    'size_bytes' => filesize($tempWork),
                    'sha256_hash' => hash_file('sha256', $tempWork),
                    'metadata' => $meta,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning("OptimizeTenantImageJob gagal untuk TenantFile #{$this->tenantFileId}: {$e->getMessage()}");
        } finally {
            if ($local['cleanup'] && is_file($local['path'])) {
                @unlink($local['path']);
            }
            if (is_file($tempWork)) {
                @unlink($tempWork);
            }
        }
    }
}
