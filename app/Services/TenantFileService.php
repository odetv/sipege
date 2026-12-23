<?php

namespace App\Services;

use App\Jobs\OptimizeTenantImageJob;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantFileService
{
    /**
     * Kuota penyimpanan standar per SPPG (dalam bytes) = 100 MB per SPPG.
     */
    public const SPPG_STORAGE_QUOTA_BYTES = 100 * 1024 * 1024; // 100 MB per SPPG

    private const DEFAULT_QUOTA = self::SPPG_STORAGE_QUOTA_BYTES;

    /**
     * Simpan file upload user ke storage aktif (Lokal / Cloudflare R2) dengan deduplikasi & cek kuota.
     */
    public function storeUploadedFile(
        UploadedFile $uploadedFile,
        string $category,
        array $options = []
    ): TenantFile {
        StorageConfigService::applyConfig();

        $unitId = $options['unit_sppg_id'] ?? TenantPathResolver::resolveUnitId();
        $visibility = ($options['visibility'] ?? 'private') === 'public' ? 'public' : 'private';
        $disk = $options['disk'] ?? ($visibility === 'public'
            ? StorageConfigService::getTenantPublicDisk()
            : StorageConfigService::getTenantPrivateDisk());
        $datePartition = (bool) ($options['date_partition'] ?? false);
        $skipQuota = (bool) ($options['skip_quota'] ?? false);
        $optimizeImage = (bool) ($options['optimize_image'] ?? false);
        $fileable = $options['fileable'] ?? null;
        $metadata = (array) ($options['metadata'] ?? []);

        $realPath = $uploadedFile->getRealPath();
        $sizeBytes = (int) ($uploadedFile->getSize() ?: ($realPath && is_file($realPath) ? filesize($realPath) : 0));

        if (!$skipQuota) {
            $this->assertWithinQuota($unitId, $sizeBytes);
        }

        $originalName = $uploadedFile->getClientOriginalName() ?: ('file_' . time());
        $extension = strtolower($uploadedFile->getClientOriginalExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION));
        $mimeType = $uploadedFile->getMimeType() ?: $uploadedFile->getClientMimeType() ?: 'application/octet-stream';
        $isSvg = ($extension === 'svg' || str_contains(strtolower((string) $mimeType), 'svg'));
        if ($isSvg) {
            $visibility = 'private';
        }
        $hash = $realPath && is_file($realPath) ? hash_file('sha256', $realPath) : null;

        // Cek deduplikasi dalam tenant & disk yang sama
        $existingPath = $this->findReusablePath($unitId, $disk, $hash);
        $targetPath = $existingPath;

        if ($targetPath === null) {
            $uniqueName = ($options['custom_filename'] ?? null)
                ?: (pathinfo(TenantPathResolver::sanitizeFilename($originalName), PATHINFO_FILENAME)
                    . '_' . Str::lower(Str::random(8))
                    . ($extension ? ".{$extension}" : ''));

            $targetPath = TenantPathResolver::tenantPath($category, $uniqueName, $unitId, $datePartition);

            if ($isSvg && $realPath && is_file($realPath)) {
                $svgRaw = (string) @file_get_contents($realPath);
                $sanitizedSvg = self::sanitizeSvgContent($svgRaw);
                $sizeBytes = strlen($sanitizedSvg);
                $mimeType = 'image/svg+xml';
                $ok = Storage::disk($disk)->put($targetPath, $sanitizedSvg, [
                    'visibility' => $visibility,
                    'ContentType' => 'image/svg+xml',
                ]);
            } else {
                $stream = fopen($realPath, 'rb');
                try {
                    $ok = Storage::disk($disk)->put($targetPath, $stream, [
                        'visibility' => $visibility,
                        'ContentType' => $mimeType,
                    ]);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            }

            if (!$ok) {
                throw new RuntimeException('Gagal menulis berkas ke disk penyimpanan aktif.');
            }
        } else {
            $metadata['deduplicated'] = true;
        }

        $record = TenantFile::create([
            'unit_sppg_id' => $unitId,
            'uploaded_by' => $options['uploaded_by'] ?? Auth::id(),
            'disk' => $disk,
            'path' => $targetPath,
            'original_name' => $originalName,
            'extension' => $extension,
            'mime_type' => $mimeType,
            'size_bytes' => $sizeBytes,
            'sha256_hash' => $hash,
            'category' => $category,
            'visibility' => $visibility,
            'fileable_type' => $fileable instanceof Model ? $fileable->getMorphClass() : ($options['fileable_type'] ?? null),
            'fileable_id' => $fileable instanceof Model ? $fileable->getKey() : ($options['fileable_id'] ?? null),
            'metadata' => !empty($metadata) ? $metadata : null,
        ]);

        if ($optimizeImage && $existingPath === null && in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            OptimizeTenantImageJob::dispatch($record->id);
        }

        return $record;
    }

    /**
     * Simpan file lokal yang sudah digenerate (mis. ZIP backup, Excel export, Word DOCX) ke registry TenantFile.
     */
    public function storeLocalFile(
        string $localFilePath,
        string $category,
        string $originalName,
        array $options = []
    ): TenantFile {
        StorageConfigService::applyConfig();

        if (!is_file($localFilePath)) {
            throw new RuntimeException("Berkas lokal tidak ditemukan: {$localFilePath}");
        }

        $unitId = $options['unit_sppg_id'] ?? TenantPathResolver::resolveUnitId();
        $visibility = ($options['visibility'] ?? 'private') === 'public' ? 'public' : 'private';
        $disk = $options['disk'] ?? ($visibility === 'public'
            ? StorageConfigService::getTenantPublicDisk()
            : StorageConfigService::getTenantPrivateDisk());
        $datePartition = (bool) ($options['date_partition'] ?? false);
        $skipQuota = (bool) ($options['skip_quota'] ?? false);
        $fileable = $options['fileable'] ?? null;
        $metadata = (array) ($options['metadata'] ?? []);

        $sizeBytes = (int) filesize($localFilePath);
        if (!$skipQuota) {
            $this->assertWithinQuota($unitId, $sizeBytes);
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $mimeType = $options['mime_type'] ?? (@mime_content_type($localFilePath) ?: 'application/octet-stream');
        $hash = hash_file('sha256', $localFilePath);

        $existingPath = !empty($options['allow_dedup']) ? $this->findReusablePath($unitId, $disk, $hash) : null;
        $targetPath = $existingPath;

        if ($targetPath === null) {
            $targetFilename = $options['custom_filename'] ?? TenantPathResolver::sanitizeFilename($originalName);
            $targetPath = TenantPathResolver::tenantPath($category, $targetFilename, $unitId, $datePartition);

            $stream = fopen($localFilePath, 'rb');
            try {
                $ok = Storage::disk($disk)->put($targetPath, $stream, [
                    'visibility' => $visibility,
                    'ContentType' => $mimeType,
                ]);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (!$ok) {
                throw new RuntimeException('Gagal mengarsipkan berkas ke disk penyimpanan.');
            }
        }

        return TenantFile::create([
            'unit_sppg_id' => $unitId,
            'uploaded_by' => $options['uploaded_by'] ?? Auth::id(),
            'disk' => $disk,
            'path' => $targetPath,
            'original_name' => $originalName,
            'extension' => $extension,
            'mime_type' => $mimeType,
            'size_bytes' => $sizeBytes,
            'sha256_hash' => $hash,
            'category' => $category,
            'visibility' => $visibility,
            'fileable_type' => $fileable instanceof Model ? $fileable->getMorphClass() : ($options['fileable_type'] ?? null),
            'fileable_id' => $fileable instanceof Model ? $fileable->getKey() : ($options['fileable_id'] ?? null),
            'metadata' => !empty($metadata) ? $metadata : null,
        ]);
    }

    /**
     * Respons unduhan cepat: langsung alihkan ke Presigned URL Cloudflare R2 (0 buffering PHP)
     * atau kirim file lokal via BinaryFileResponse agar browser segera memunculkan unduhan.
     */
    public function downloadResponse(TenantFile $file): Response
    {
        StorageConfigService::applyConfig();

        $safeName = str_replace(['"', "\r", "\n"], '', $file->original_name ?: basename($file->path));
        $isSvg = strtolower((string) $file->extension) === 'svg' || str_contains((string) $file->mime_type, 'svg');
        $mimeType = $file->mime_type ?: 'application/octet-stream';
        $driver = (string) config("filesystems.disks.{$file->disk}.driver", 'local');

        if ($driver === 's3' && !$isSvg) {
            try {
                $storage = Storage::disk($file->disk);
                if (method_exists($storage, 'temporaryUrl')) {
                    $signedUrl = $storage->temporaryUrl(
                        $file->path,
                        now()->addMinutes(5),
                        [
                            'ResponseContentDisposition' => 'attachment; filename="' . $safeName . '"',
                            'ResponseContentType' => $mimeType,
                        ]
                    );

                    return redirect()->away($signedUrl, 302, [
                        'Cache-Control' => 'no-store, no-cache, must-revalidate',
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::warning("Gagal membuat presigned download URL untuk {$file->disk}:{$file->path}, fallback ke stream — {$e->getMessage()}");
            }
        }

        if ($driver === 'local' && !$isSvg) {
            try {
                $storage = Storage::disk($file->disk);
                $fullPath = $storage->path($file->path);
                if (is_file($fullPath)) {
                    return response()->download($fullPath, $safeName, [
                        'Content-Type' => $mimeType,
                        'X-Content-Type-Options' => 'nosniff',
                        'Cache-Control' => 'private, max-age=3600',
                    ]);
                }
            } catch (\Throwable) {
                // Fallback ke streamResponse
            }
        }

        return $this->streamResponse($file, true);
    }

    /**
     * Stream atau download file langsung dari disk (lokal maupun Cloudflare R2).
     */
    public function streamResponse(TenantFile $file, bool $download = false): StreamedResponse
    {
        StorageConfigService::applyConfig();

        $storage = Storage::disk($file->disk);
        $stream = null;
        try {
            $stream = $storage->readStream($file->path);
        } catch (\Throwable $e) {
            $stream = false;
        }

        if ($stream === false || !is_resource($stream)) {
            abort(404, 'Berkas fisik tidak ditemukan di penyimpanan.');
        }

        // Hindari tulis DB pada setiap request thumbnail: cukup catat maksimal sekali per jam
        if (!$download && (!$file->last_accessed_at || $file->last_accessed_at->lt(now()->subHour()))) {
            try {
                $file->forceFill(['last_accessed_at' => now()])->saveQuietly();
            } catch (\Throwable $e) {
                // Abaikan jika gagal update timestamp akses
            }
        }

        $safeName = str_replace('"', '', $file->original_name ?: basename($file->path));
        $isSvg = strtolower((string) $file->extension) === 'svg' || str_contains((string) $file->mime_type, 'svg');
        $disposition = (($download || $isSvg) ? 'attachment' : 'inline') . '; filename="' . $safeName . '"';
        $mimeType = $file->mime_type ?: 'application/octet-stream';
        $contentLength = $file->size_bytes ?: $storage->size($file->path);

        $headers = [
            'Content-Type' => $mimeType,
            'Content-Disposition' => $disposition,
            'Content-Length' => (string) $contentLength,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $file->visibility === 'public' ? 'public, max-age=86400' : 'private, max-age=3600',
        ];

        if ($isSvg) {
            $headers['Content-Security-Policy'] = "sandbox; default-src 'none'; style-src 'unsafe-inline'";
        }

        return response()->stream(function () use ($stream) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            try {
                while (!feof($stream)) {
                    echo fread($stream, 65536);
                    flush();
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, $headers);
    }

    private static function sanitizeSvgContent(string $svg): string
    {
        if (trim($svg) === '') {
            return '';
        }

        $allowedTags = [
            'svg', 'g', 'path', 'circle', 'rect', 'line', 'polyline', 'polygon',
            'ellipse', 'defs', 'lineargradient', 'radialgradient', 'stop',
            'clippath', 'mask', 'pattern', 'title', 'desc', 'text', 'tspan',
        ];
        $dropTags = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'animate', 'set', 'animatetransform', 'animatemotion', 'use'];

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $loaded = @$dom->loadXML($svg, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded || !$dom->documentElement || strtolower($dom->documentElement->localName ?: $dom->documentElement->tagName) !== 'svg') {
            return '';
        }

        $sanitizeAttributes = static function (\DOMElement $el): void {
            $removeAttrs = [];
            foreach ($el->attributes as $attr) {
                $aName = strtolower($attr->name);
                $aVal = strtolower(trim($attr->value));
                if (
                    str_starts_with($aName, 'on')
                    || str_contains($aVal, 'javascript:')
                    || str_contains($aVal, 'vbscript:')
                    || str_contains($aVal, 'data:')
                    || ($aName === 'style' && (str_contains($aVal, 'url(') || str_contains($aVal, 'expression')))
                ) {
                    $removeAttrs[] = $attr->name;
                }
            }
            foreach ($removeAttrs as $r) {
                $el->removeAttribute($r);
            }
        };

        $sanitizeAttributes($dom->documentElement);

        $walk = static function (\DOMNode $node) use (&$walk, $allowedTags, $dropTags, $sanitizeAttributes): void {
            $children = [];
            foreach ($node->childNodes as $c) {
                $children[] = $c;
            }
            foreach ($children as $child) {
                if (!$child instanceof \DOMElement) {
                    continue;
                }
                $tag = strtolower($child->localName ?: $child->tagName);
                if (in_array($tag, $dropTags, true) || !in_array($tag, $allowedTags, true)) {
                    $node->removeChild($child);
                    continue;
                }
                $sanitizeAttributes($child);
                $walk($child);
            }
        };

        $walk($dom->documentElement);
        $out = $dom->saveXML($dom->documentElement);

        return is_string($out) ? $out : '';
    }

    /**
     * Hapus record TenantFile; file fisik hanya dihapus jika tidak dipakai record aktif lain (aman untuk deduplikasi).
     */
    public function deleteFile(TenantFile $file, bool $forcePhysical = false): bool
    {
        StorageConfigService::applyConfig();

        $disk = $file->disk;
        $path = $file->path;
        $id = $file->id;

        if ($forcePhysical) {
            $file->forceDelete();
        } else {
            $file->delete();
        }

        $stillReferenced = TenantFile::withTrashed(false)
            ->where('id', '!=', $id)
            ->where('disk', $disk)
            ->where('path', $path)
            ->exists();

        if (!$stillReferenced) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    Storage::disk($disk)->delete($path);
                }
            } catch (\Throwable $e) {
                // Catat log tapi jangan gagalkan penghapusan record
                \Log::warning("Gagal menghapus berkas fisik {$disk}:{$path} — {$e->getMessage()}");
            }
        }

        return true;
    }

    /**
     * Ubah visibilitas berkas ('public' <-> 'private') sekaligus memindahkan objek antara disk tenant_public dan tenant_private.
     */
    public function updateVisibility(TenantFile $file, string $targetVisibility): TenantFile
    {
        $normalized = $targetVisibility === 'public' ? 'public' : 'private';
        StorageConfigService::applyConfig();

        $targetDisk = $normalized === 'public'
            ? StorageConfigService::getTenantPublicDisk()
            : StorageConfigService::getTenantPrivateDisk();

        $oldDisk = $file->disk;
        $oldPath = $file->path;

        if ($oldDisk === $targetDisk) {
            if ($file->visibility !== $normalized) {
                $file->visibility = $normalized;
                $file->save();
            }

            try {
                if (Storage::disk($targetDisk)->exists($oldPath)) {
                    Storage::disk($targetDisk)->setVisibility($oldPath, $normalized);
                }
            } catch (\Throwable $e) {
                // Abaikan bila adapter disk tidak mendukung setVisibility langsung
            }

            return $file;
        }

        $reusablePath = $this->findReusablePath($file->unit_sppg_id, $targetDisk, $file->sha256_hash);
        $targetPath = $reusablePath ?: $oldPath;

        if (!Storage::disk($targetDisk)->exists($targetPath)) {
            if (!Storage::disk($oldDisk)->exists($oldPath)) {
                throw new RuntimeException("Berkas fisik asal ({$oldDisk}) tidak ditemukan saat memperbarui visibilitas.");
            }

            $readStream = Storage::disk($oldDisk)->readStream($oldPath);
            if ($readStream === false) {
                throw new RuntimeException('Gagal membaca aliran berkas dari penyimpanan asal.');
            }

            try {
                $ok = Storage::disk($targetDisk)->put($targetPath, $readStream, [
                    'visibility' => $normalized,
                    'ContentType' => $file->mime_type ?: 'application/octet-stream',
                ]);
            } finally {
                if (is_resource($readStream)) {
                    fclose($readStream);
                }
            }

            if (!$ok) {
                throw new RuntimeException("Gagal memindahkan berkas ke ruang penyimpanan {$normalized}.");
            }
        }

        $file->disk = $targetDisk;
        $file->path = $targetPath;
        $file->visibility = $normalized;
        $file->save();

        $stillReferenced = TenantFile::withTrashed(false)
            ->where('id', '!=', $file->id)
            ->where('disk', $oldDisk)
            ->where('path', $oldPath)
            ->exists();

        if (!$stillReferenced) {
            try {
                if (Storage::disk($oldDisk)->exists($oldPath)) {
                    Storage::disk($oldDisk)->delete($oldPath);
                }
            } catch (\Throwable $e) {
                \Log::warning("Gagal membersihkan berkas lama {$oldDisk}:{$oldPath} setelah migrasi visibilitas — {$e->getMessage()}");
            }
        }

        return $file;
    }

    public function getQuotaBytesForUnit(?int $unitSppgId): int
    {
        return self::SPPG_STORAGE_QUOTA_BYTES;
    }

    public function getUsedBytes(?int $unitSppgId): int
    {
        if (!$unitSppgId) {
            return 0;
        }

        return (int) TenantFile::query()
            ->whereNotIn('category', ['backup', 'restore_log'])
            ->where('unit_sppg_id', $unitSppgId)
            ->sum('size_bytes');
    }

    public function assertWithinQuota(?int $unitSppgId, int $incomingBytes): void
    {
        $quota = $this->getQuotaBytesForUnit($unitSppgId);
        $used = $this->getUsedBytes($unitSppgId);

        if (($used + $incomingBytes) > $quota) {
            $quotaFmt = TenantFile::formatBytes($quota);
            $usedFmt = TenantFile::formatBytes($used);
            throw new RuntimeException("Kuota penyimpanan SPPG terlampaui ({$usedFmt} terpakai dari batas {$quotaFmt} per SPPG). Hapus atau kompres berkas lama terlebih dahulu.");
        }
    }

    public function getStorageUsageSummary(?int $unitSppgId): array
    {
        $quota = $this->getQuotaBytesForUnit($unitSppgId);
        $used = $this->getUsedBytes($unitSppgId);

        if (!$unitSppgId) {
            return [
                'unit_sppg_id' => null,
                'active_driver' => StorageConfigService::getActiveDriver(),
                'used_bytes' => 0,
                'used_formatted' => TenantFile::formatBytes(0),
                'quota_bytes' => $quota,
                'quota_formatted' => TenantFile::formatBytes($quota),
                'usage_percent' => 0,
                'total_files' => 0,
                'by_category' => [],
            ];
        }

        $byCategory = TenantFile::query()
            ->where('category', '!=', 'restore_log')
            ->where('unit_sppg_id', $unitSppgId)
            ->selectRaw('category, COUNT(*) as total_files, COALESCE(SUM(size_bytes), 0) as total_bytes')
            ->groupBy('category')
            ->get()
            ->map(fn($row) => [
                'category' => $row->category,
                'total_files' => (int) $row->total_files,
                'total_bytes' => (int) $row->total_bytes,
                'size_formatted' => TenantFile::formatBytes((int) $row->total_bytes),
            ])
            ->values()
            ->all();

        return [
            'unit_sppg_id' => $unitSppgId,
            'active_driver' => StorageConfigService::getActiveDriver(),
            'used_bytes' => $used,
            'used_formatted' => TenantFile::formatBytes($used),
            'quota_bytes' => $quota,
            'quota_formatted' => TenantFile::formatBytes($quota),
            'usage_percent' => $quota > 0 ? min(100, round(($used / $quota) * 100, 1)) : 0,
            'total_files' => TenantFile::query()->where('category', '!=', 'restore_log')->where('unit_sppg_id', $unitSppgId)->count(),
            'by_category' => $byCategory,
        ];
    }

    /**
     * Ringkasan pemakaian penyimpanan media & cadangan seluruh platform (khusus Superadmin).
     */
    public function getGlobalStorageUsageSummary(): array
    {
        $usedMedia = (int) TenantFile::query()
            ->whereNotIn('category', ['backup', 'restore_log'])
            ->sum('size_bytes');
        $unitCount = UnitSppg::query()->count();
        $totalQuota = max($this->getQuotaBytesForUnit(null), $unitCount * self::SPPG_STORAGE_QUOTA_BYTES);

        $byCategory = TenantFile::query()
            ->where('category', '!=', 'restore_log')
            ->selectRaw('category, COUNT(*) as total_files, COALESCE(SUM(size_bytes), 0) as total_bytes')
            ->groupBy('category')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'total_files' => (int) $row->total_files,
                'total_bytes' => (int) $row->total_bytes,
                'size_formatted' => TenantFile::formatBytes((int) $row->total_bytes),
            ])
            ->values()
            ->all();

        return [
            'unit_sppg_id' => null,
            'is_global' => true,
            'active_driver' => StorageConfigService::getActiveDriver(),
            'used_bytes' => $usedMedia,
            'used_formatted' => TenantFile::formatBytes($usedMedia),
            'quota_bytes' => $totalQuota,
            'quota_formatted' => TenantFile::formatBytes($totalQuota),
            'usage_percent' => $totalQuota > 0 ? min(100, round(($usedMedia / $totalQuota) * 100, 1)) : 0,
            'total_files' => TenantFile::query()->where('category', '!=', 'restore_log')->count(),
            'by_category' => $byCategory,
        ];
    }

    private function findReusablePath(?int $unitSppgId, string $disk, ?string $hash): ?string
    {
        if (empty($hash)) {
            return null;
        }

        $match = TenantFile::query()
            ->where('unit_sppg_id', $unitSppgId)
            ->where('disk', $disk)
            ->where('sha256_hash', $hash)
            ->first();

        if ($match && Storage::disk($disk)->exists($match->path)) {
            return $match->path;
        }

        return null;
    }
}
