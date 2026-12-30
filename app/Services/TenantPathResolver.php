<?php

namespace App\Services;

use App\Models\UnitSppg;
use App\Traits\BelongsToTenant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TenantPathResolver
{
    /**
     * Cache per-request untuk pemetaan unit_sppg.id -> id_sppg.
     *
     * @var array<int, string>
     */
    private static array $unitIdSppgCache = [];
    /**
     * Peta kategori ke subfolder terstandar di dalam direktori tenant.
     */
    private const TENANT_CATEGORY_FOLDERS = [
        'profil_unit' => 'profil/unit',
        'unit_sppg_photo' => 'profil/unit',
        'profil_avatar' => 'profil/avatar',
        'kop_logo' => 'aset/kop',
        'aset_logo' => 'aset/logo',
        'aset_denah' => 'aset/denah',
        'aset_struktur' => 'aset/struktur',
        'aset_plang' => 'aset/plang-ruangan',
        'aset_poster' => 'aset/poster',
        'aset_lainnya' => 'aset/lainnya',
        'petunjuk_sop' => 'petunjuk/sop',
        'petunjuk_juknis' => 'petunjuk/juknis',
        'petunjuk_pedoman' => 'petunjuk/pedoman',
        'petunjuk_buku_saku' => 'petunjuk/buku-saku',
        'wo_dokumentasi' => 'operasional/work-order/dokumentasi',
        'laporan_harian' => 'operasional/laporan/harian',
        'laporan_mingguan' => 'operasional/laporan/mingguan',
        'bukti_keuangan' => 'operasional/keuangan',
        'bukti_po' => 'operasional/po',
        'bukti_residu' => 'operasional/residu',
        'penerimaan_foto' => 'operasional/penerimaan/foto',
        'keamanan' => 'operasional/keamanan',
        'dokumen_petugas' => 'operasional/petugas',
        'dokumen_supplier' => 'operasional/supplier',
        'distribusi' => 'operasional/distribusi',
        'export_payroll' => 'exports/payroll',
        'export_dokumen' => 'exports/dokumen',
        'backup' => 'backups',
        'lainnya' => 'lainnya',
    ];

    /**
     * Resolve ID unit tenant aktif jika parameter null.
     */
    public static function resolveUnitId(?int $unitSppgId = null): ?int
    {
        if ($unitSppgId !== null && $unitSppgId > 0) {
            return $unitSppgId;
        }

        return BelongsToTenant::resolveCurrentTenantId();
    }

    /**
     * Resolve kode ID SPPG (mis. QQCV0LUG) berdasarkan unit_sppg.id, fallback ke unit_{id}.
     */
    public static function resolveIdSppg(?int $unitSppgId = null): ?string
    {
        $resolved = self::resolveUnitId($unitSppgId);
        if (!$resolved) {
            return null;
        }

        if (array_key_exists($resolved, self::$unitIdSppgCache)) {
            return self::$unitIdSppgCache[$resolved];
        }

        try {
            $unit = UnitSppg::find($resolved, ['id', 'id_sppg']);
            $code = $unit && !empty($unit->id_sppg)
                ? strtoupper(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $unit->id_sppg))
                : null;
        } catch (\Throwable $e) {
            $code = null;
        }

        self::$unitIdSppgCache[$resolved] = $code ?: "unit_{$resolved}";

        return self::$unitIdSppgCache[$resolved];
    }

    /**
     * Prefix root folder untuk tenant tertentu menggunakan ID SPPG.
     */
    public static function tenantRoot(?int $unitSppgId = null): string
    {
        $folder = self::resolveIdSppg($unitSppgId);
        return $folder ? "tenants/{$folder}" : 'tenants/shared';
    }

    /**
     * Bangun path relatif terstandar untuk penyimpanan di disk tenant_private / tenant_public / backups.
     */
    public static function tenantPath(
        string $category,
        string $filename,
        ?int $unitSppgId = null,
        bool $datePartition = false
    ): string {
        $cleanCategory = self::sanitizeSegment($category);
        $folder = self::TENANT_CATEGORY_FOLDERS[$cleanCategory] ?? $cleanCategory;
        $cleanFilename = self::sanitizeFilename($filename);

        $parts = [
            self::tenantRoot($unitSppgId),
            $folder,
        ];

        if ($datePartition) {
            $parts[] = date('Y');
            $parts[] = date('m');
        }

        $parts[] = $cleanFilename;

        return implode('/', $parts);
    }

    /**
     * Lokasi template sistem (Excel/Word) dengan urutan prioritas terstandar.
     */
    public static function systemTemplatePath(string $filename): ?string
    {
        $clean = basename($filename);
        $candidates = [
            storage_path("app/system/templates/{$clean}"),
            database_path("data/templates/{$clean}"),
            database_path("data/{$clean}"),
            public_path("templates/{$clean}"),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Lokasi aset gambar/PDF bawaan sistem BGN (read-only).
     */
    public static function systemAssetPath(string $folder, string $filename): ?string
    {
        $cleanFolder = self::sanitizeSegment($folder);
        $cleanFile = basename($filename);

        $candidates = [
            public_path("images/{$cleanFolder}/{$cleanFile}"),
            database_path("data/aset/{$cleanFolder}/{$cleanFile}"),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Direktori aset bawaan sistem.
     */
    public static function systemAssetDir(string $folder): ?string
    {
        $cleanFolder = self::sanitizeSegment($folder);
        $candidates = [
            public_path("images/{$cleanFolder}"),
            database_path("data/aset/{$cleanFolder}"),
        ];

        foreach ($candidates as $candidate) {
            if (is_dir($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Lokasi dokumen SOP / Juknis / Pedoman bawaan sistem.
     */
    public static function systemDocPath(string $type, string $filename): ?string
    {
        $cleanType = self::sanitizeSegment($type);
        $cleanFile = basename($filename);

        $candidates = [
            public_path("files/{$cleanType}/{$cleanFile}"),
            database_path("data/{$cleanType}/{$cleanFile}"),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Direktori dokumen SOP / Juknis / Pedoman bawaan sistem.
     */
    public static function systemDocDir(string $type): ?string
    {
        $cleanType = self::sanitizeSegment($type);
        $candidates = [
            public_path("files/{$cleanType}"),
            database_path("data/{$cleanType}"),
        ];

        foreach ($candidates as $candidate) {
            if (is_dir($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Direktori temp lokal yang aman dan terkelola (dibersihkan otomatis oleh scheduler).
     */
    public static function tempDir(?string $scope = null): string
    {
        $base = storage_path('app/temp');
        if ($scope) {
            $base .= DIRECTORY_SEPARATOR . self::sanitizeSegment($scope);
        }

        if (!is_dir($base)) {
            mkdir($base, 0755, true);
        }

        return $base;
    }

    /**
     * Buat path file sementara unik di storage/app/temp.
     */
    public static function tempFilePath(string $prefix, string $extension, ?string $scope = null): string
    {
        $dir = self::tempDir($scope);
        $ext = ltrim(preg_replace('/[^a-zA-Z0-9]/', '', $extension), '.');
        $safePrefix = self::sanitizeSegment($prefix);
        $name = $safePrefix . '_' . Str::uuid()->toString() . ($ext ? ".{$ext}" : '');

        return $dir . DIRECTORY_SEPARATOR . $name;
    }

    /**
     * Resolve path lokal yang bisa dibaca langsung oleh library PHP seperti PhpWord / PhpSpreadsheet
     * (mendukung file public/, URL /files/{uuid}/stream, maupun disk remote R2 dengan mengunduhnya ke temp).
     *
     * @return array{path: string, cleanup: bool}|null
     */
    public static function resolveLocalReadablePath(?string $urlOrPath, ?string $fallbackPublicPath = null, ?int $expectedUnitId = null): ?array
    {
        $target = trim((string) $urlOrPath);
        if ($target === '' && $fallbackPublicPath) {
            $target = $fallbackPublicPath;
        }

        if ($target === '') {
            return null;
        }

        // 1. Jika URL merujuk ke endpoint internal /files/{uuid}/stream atau /aset-digital/public/{uuid}
        if (
            preg_match('#/files/([0-9a-fA-F-]{36})/(?:stream|download)#', $target, $matches)
            || preg_match('#/aset-digital/public/([0-9a-fA-F-]{36})(?:/download)?#', $target, $matches)
        ) {
            $tenantFile = \App\Models\TenantFile::where('uuid', $matches[1])->first();
            if ($tenantFile) {
                if ($expectedUnitId !== null && $tenantFile->unit_sppg_id !== null && (int) $tenantFile->unit_sppg_id !== $expectedUnitId) {
                    return null;
                }
                return self::copyTenantFileToLocalReadable($tenantFile);
            }
        }

        // 2. Jika URL penuh milik domain lokal atau path relatif ke public/ (cegah path traversal)
        $pathPart = parse_url($target, PHP_URL_PATH) ?: $target;
        $trimmed = ltrim(str_replace('\\', '/', $pathPart), '/');
        if (str_contains($trimmed, '..')) {
            return null;
        }

        if (str_starts_with($trimmed, 'storage/')) {
            $relStorage = substr($trimmed, strlen('storage/'));
            $storageRoot = realpath(storage_path('app/public'));
            $storageReal = $storageRoot ? realpath($storageRoot . DIRECTORY_SEPARATOR . $relStorage) : false;
            if ($storageRoot && $storageReal && str_starts_with($storageReal, $storageRoot . DIRECTORY_SEPARATOR) && is_file($storageReal)) {
                return ['path' => $storageReal, 'cleanup' => false];
            }
        }

        $publicRoot = realpath(public_path());
        $publicReal = $publicRoot ? realpath($publicRoot . DIRECTORY_SEPARATOR . $trimmed) : false;
        if ($publicRoot && $publicReal && str_starts_with($publicReal, $publicRoot . DIRECTORY_SEPARATOR) && is_file($publicReal)) {
            return ['path' => $publicReal, 'cleanup' => false];
        }

        if ($fallbackPublicPath && $target !== $fallbackPublicPath) {
            return self::resolveLocalReadablePath($fallbackPublicPath, null, $expectedUnitId);
        }

        return null;
    }

    /**
     * Ambil path lokal untuk record TenantFile (unduh ke temp jika disk remote R2/S3).
     *
     * @return array{path: string, cleanup: bool}|null
     */
    public static function copyTenantFileToLocalReadable(\App\Models\TenantFile $file): ?array
    {
        StorageConfigService::applyConfig();

        try {
            $disk = Storage::disk($file->disk);
            if (!$disk->exists($file->path)) {
                return null;
            }

            if (StorageConfigService::isDiskLocalDriver($file->disk)) {
                $localPath = $disk->path($file->path);
                if (is_file($localPath)) {
                    return ['path' => $localPath, 'cleanup' => false];
                }
            }

            $ext = $file->extension ?: pathinfo($file->original_name, PATHINFO_EXTENSION) ?: 'tmp';
            $tempPath = self::tempFilePath('remote_read', $ext, 'readers');
            $stream = $disk->readStream($file->path);
            if ($stream === false) {
                return null;
            }

            $out = fopen($tempPath, 'wb');
            stream_copy_to_stream($stream, $out);
            fclose($out);
            if (is_resource($stream)) {
                fclose($stream);
            }

            return ['path' => $tempPath, 'cleanup' => true];
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function sanitizeSegment(string $segment): string
    {
        $clean = strtolower(trim($segment));
        $clean = preg_replace('/[^a-z0-9_-]+/', '-', $clean);
        return trim((string) $clean, '-_') ?: 'default';
    }

    public static function sanitizeFilename(string $filename): string
    {
        $base = basename(str_replace('\\', '/', $filename));
        $ext = pathinfo($base, PATHINFO_EXTENSION);
        $name = pathinfo($base, PATHINFO_FILENAME);

        $safeName = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $name);
        $safeName = trim((string) $safeName, '._-') ?: 'file';
        $safeExt = preg_replace('/[^a-zA-Z0-9]+/', '', (string) $ext);

        return $safeExt !== '' ? "{$safeName}.{$safeExt}" : $safeName;
    }
}
