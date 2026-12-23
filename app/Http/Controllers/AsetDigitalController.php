<?php

namespace App\Http\Controllers;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\JcTable;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use PhpOffice\PhpWord\Shared\Converter;

use App\Models\Supplier;
use App\Models\SupplierHistory;
use App\Models\UnitSppg;
use App\Models\SettingKopDokumen;
use App\Models\TenantFile;
use App\Services\LogoResolverService;
use App\Services\StorageConfigService;
use App\Services\TenantFileService;
use App\Services\TenantPathResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AsetDigitalController extends Controller
{
    public const CATEGORY_MAP = [
        'logo' => 'aset_logo',
        'denah' => 'aset_denah',
        'struktur' => 'aset_struktur',
        'plang-ruangan' => 'aset_plang',
        'poster' => 'aset_poster',
        'lainnya' => 'aset_lainnya',
    ];

    public const CATEGORY_ALIASES = [
        'logo' => 'logo',
        'denah' => 'denah',
        'struktur' => 'struktur',
        'plang-ruangan' => 'plang-ruangan',
        'plang' => 'plang-ruangan',
        'poster' => 'poster',
        'lainnya' => 'lainnya',
    ];

    public const MAX_FILE_SIZE_KB = 5120; // Maks 5 MB untuk PDF
    public const MAX_IMAGE_SIZE_KB = 100; // Maks 100 KB untuk seluruh file gambar
    public const MAX_PDF_SIZE_KB = 5120;  // Maks 5 MB untuk file PDF
    public const MAX_BATCH_FILES = 20;
    public const MAX_ASSET_TOTAL_BYTES = 104857600; // Maksimal 100 MB (100 * 1024 * 1024) total per SPPG

    /**
     * Hitung pemakaian kuota Aset Digital (seluruh berkas SPPG selain backup/restore_log) & total kapasitas 100 MB.
     * Jumlah file tidak dibatasi (unlimited), hanya kapasitas penyimpanan maksimal 100 MB per SPPG.
     *
     * @return array<string, mixed>
     */
    public static function getAssetQuotaSummary(?int $unitId): array
    {
        $usedFiles = 0;
        $usedBytes = 0;

        if ($unitId) {
            $agg = TenantFile::query()
                ->where('unit_sppg_id', $unitId)
                ->whereNotIn('category', ['backup', 'restore_log'])
                ->selectRaw('COUNT(*) as file_count, COALESCE(SUM(size_bytes), 0) as total_bytes')
                ->first();

            $usedFiles = (int) ($agg->file_count ?? 0);
            $usedBytes = (int) ($agg->total_bytes ?? 0);
        }

        $maxBytes = self::MAX_ASSET_TOTAL_BYTES;
        $remainingBytes = max(0, $maxBytes - $usedBytes);
        $isSizeLimitReached = $usedBytes >= $maxBytes;

        StorageConfigService::applyConfig();
        $storageMeta = StorageConfigService::getMeta();
        $isCloudActive = (bool) ($storageMeta['cloud_active'] ?? false);

        return [
            'used_files' => $usedFiles,
            'max_files' => null,
            'remaining_files' => null,
            'files_percent' => 0,
            'used_bytes' => $usedBytes,
            'max_bytes' => $maxBytes,
            'remaining_bytes' => $remainingBytes,
            'used_mb' => round($usedBytes / (1024 * 1024), 2),
            'max_mb' => 100,
            'remaining_mb' => round($remainingBytes / (1024 * 1024), 2),
            'size_percent' => min(100, (int) round(($usedBytes / max(1, $maxBytes)) * 100)),
            'is_file_limit_reached' => false,
            'is_size_limit_reached' => $isSizeLimitReached,
            'is_limit_reached' => $isSizeLimitReached,
            'limit_reason' => $isSizeLimitReached ? 'size' : null,
            'is_cloud_active' => $isCloudActive,
            'storage_driver' => (string) ($storageMeta['driver'] ?? 'local'),
            'storage_provider' => $isCloudActive ? 'Cloudflare R2' : 'Penyimpanan Lokal',
            'storage_bucket' => $storageMeta['bucket'] ?? null,
        ];
    }

    /**
     * Validasi ketat sebelum menyimpan file Aset Digital baru berdasarkan batas kapasitas penyimpanan (100 MB per SPPG).
     *
     * @param array<int, \Illuminate\Http\UploadedFile> $incomingFiles
     */
    private function assertAssetQuotaAvailable(int $unitId, array $incomingFiles): void
    {
        $quota = self::getAssetQuotaSummary($unitId);
        $incomingBytes = 0;
        foreach ($incomingFiles as $f) {
            if ($f) {
                $incomingBytes += (int) ($f->getSize() ?: 0);
            }
        }

        if ($quota['used_bytes'] >= self::MAX_ASSET_TOTAL_BYTES) {
            throw new \RuntimeException(
                "Batas kapasitas penyimpanan tercapai: maksimal 100 MB per SPPG (terpakai {$quota['used_mb']} MB / 100 MB). Hapus atau kompres berkas lama terlebih dahulu."
            );
        }

        if ($quota['used_bytes'] + $incomingBytes > self::MAX_ASSET_TOTAL_BYTES) {
            $incomingMb = round($incomingBytes / (1024 * 1024), 2);
            throw new \RuntimeException(
                "Total ukuran unggahan ({$incomingMb} MB) melebihi sisa kapasitas penyimpanan SPPG (tersisa {$quota['remaining_mb']} MB dari batas 100 MB per SPPG)."
            );
        }
    }

    /**
     * Validasi batas ukuran per berkas di Aset Digital: gambar maks. 100 KB, PDF maks. 5 MB.
     */
    private function validateSingleUploadedAssetSize(UploadedFile $file): void
    {
        $name = $file->getClientOriginalName() ?: 'berkas';
        $ext = strtolower($file->getClientOriginalExtension() ?: pathinfo($name, PATHINFO_EXTENSION));
        $mime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType() ?: ''));
        $isPdf = $ext === 'pdf' || $mime === 'application/pdf';
        $sizeBytes = (int) ($file->getSize() ?: 0);

        if ($isPdf) {
            $maxPdfBytes = self::MAX_PDF_SIZE_KB * 1024;
            if ($sizeBytes > $maxPdfBytes) {
                throw new \RuntimeException("Ukuran file PDF \"{$name}\" melebihi batas maksimal 5 MB. Kompres PDF terlebih dahulu sebelum mengunggah.");
            }
            return;
        }

        $maxImgBytes = self::MAX_IMAGE_SIZE_KB * 1024;
        if ($sizeBytes > $maxImgBytes) {
            throw new \RuntimeException("Ukuran file gambar \"{$name}\" melebihi batas maksimal 100 KB. Kompres gambar terlebih dahulu sebelum mengunggah.");
        }
    }

    /**
     * Deteksi keterangan sumber fitur lain untuk file tenant non-Aset-Digital agar muncul di kategori Lainnya.
     *
     * @return array{source_label: string, title_prefix: ?string, description: string}
     */
    private function resolveExternalSourceDetails(TenantFile $tf): array
    {
        $cat = (string) ($tf->category ?? '');
        $meta = is_array($tf->metadata) ? $tf->metadata : [];
        $fileable = null;
        try {
            $fileable = $tf->relationLoaded('fileable') ? $tf->fileable : null;
        } catch (\Throwable $e) {
            $fileable = null;
        }

        $sourceLabel = match ($cat) {
            'dokumen_supplier' => 'Data Master -> Supplier',
            'unit_sppg_photo', 'profil_unit' => 'Dashboard -> Profil Unit SPPG',
            'kop_logo' => 'Kop Dokumen Resmi',
            'wo_dokumentasi', 'laporan_harian' => 'Operasional -> Laporan Harian',
            'desain_menu_asset' => 'Operasional -> Desain Menu Harian',
            'laporan_mingguan' => 'Operasional -> Laporan Mingguan',
            'penerimaan_foto' => 'Operasional -> Penerimaan',
            'keamanan' => 'Operasional -> Keamanan',
            'bukti_keuangan' => 'Operasional -> Keuangan (Transaksi)',
            'bukti_po' => 'Operasional -> Keuangan (PO)',
            'bukti_residu' => 'Operasional -> Residu',
            'dokumen_petugas' => 'Data Master -> Petugas',
            'profil_avatar' => 'Profil Akun Pengguna',
            'distribusi' => 'Operasional -> Distribusi',
            'export_payroll', 'export_dokumen' => 'Ekspor Dokumen / Penggajian',
            default => 'Fitur ' . ucwords(str_replace('_', ' ', $cat ?: 'Lainnya')),
        };

        $detailParts = [];
        $titlePrefix = null;

        if ($cat === 'dokumen_supplier') {
            $docType = strtoupper((string) ($meta['dokumen'] ?? 'PDF'));
            $supName = $fileable?->nama_usaha ?? null;
            $titlePrefix = "Dokumen {$docType} Supplier" . ($supName ? " - {$supName}" : '');
            $detailParts[] = "Diunggah dari fitur {$sourceLabel}" . ($supName ? " ({$supName})" : '');
        } elseif ($cat === 'wo_dokumentasi' || $cat === 'laporan_harian') {
            $woNo = $fileable?->nomor_wo ?? null;
            $woMenu = $fileable?->nama_menu ?? null;
            $titlePrefix = 'Foto Dokumentasi' . ($woNo ? " ({$woNo})" : '');
            $detailParts[] = "Diunggah dari fitur {$sourceLabel}" . ($woNo ? " — {$woNo}" . ($woMenu ? " ({$woMenu})" : '') : '');
        } elseif ($cat === 'penerimaan_foto') {
            $itemName = $fileable?->nama_barang ?? ($fileable?->supplier?->nama_usaha ?? null);
            $titlePrefix = 'Foto Penerimaan' . ($itemName ? " - {$itemName}" : '');
            $detailParts[] = "Diunggah dari fitur {$sourceLabel}" . ($itemName ? " ({$itemName})" : '');
        } elseif ($cat === 'unit_sppg_photo' || $cat === 'profil_unit') {
            $unitName = $fileable?->nama ?? null;
            $titlePrefix = 'Foto Profil Unit SPPG';
            $detailParts[] = "Diunggah dari fitur {$sourceLabel}" . ($unitName ? " ({$unitName})" : '');
        } else {
            $detailParts[] = "Diunggah dari fitur {$sourceLabel}";
        }

        if (!empty($meta['keterangan'])) {
            $detailParts[] = trim((string) $meta['keterangan']);
        } elseif (!empty($meta['description'])) {
            $detailParts[] = trim((string) $meta['description']);
        }

        $joined = rtrim(implode('. ', array_filter($detailParts)), '. ');
        return [
            'source_label' => $sourceLabel,
            'title_prefix' => $titlePrefix,
            'description' => $joined !== '' ? ($joined . '.') : '',
        ];
    }

    /**
     * Format 1 entri TenantFile menjadi payload item Aset Digital (termasuk status sumber & oversize).
     *
     * @return array<string, mixed>
     */
    private function formatTenantAssetItem(TenantFile $tf, array $activeSlotsByUuid = []): array
    {
        $categoryToTab = array_flip(self::CATEGORY_MAP);
        $isAsetDirect = array_key_exists($tf->category, $categoryToTab);
        $tabKey = $isAsetDirect ? $categoryToTab[$tf->category] : 'lainnya';
        $meta = is_array($tf->metadata) ? $tf->metadata : [];
        $customTitle = trim((string) ($meta['title'] ?? ''));
        $description = trim((string) ($meta['description'] ?? ''));
        $visibility = $tf->visibility === 'public' ? 'public' : 'private';
        $isPublic = $visibility === 'public';

        $sourceLabel = 'Aset Digital SPPG';
        $isExternalSource = !$isAsetDirect;
        if ($isExternalSource) {
            $extInfo = $this->resolveExternalSourceDetails($tf);
            $sourceLabel = $extInfo['source_label'];
            if ($customTitle === '' && !empty($extInfo['title_prefix'])) {
                $customTitle = $extInfo['title_prefix'];
            }
            if ($description === '') {
                $description = $extInfo['description'];
            } else {
                $description = "Sumber: {$sourceLabel} — {$description}";
            }
        }

        $uploadedAtWita = $tf->created_at
            ? $tf->created_at->copy()->timezone('Asia/Makassar')->format('d M Y, H:i') . ' WITA'
            : '-';

        $taggedSlots = array_values(array_unique(array_merge(
            array_filter((array) ($meta['usage_slots'] ?? [])),
            $activeSlotsByUuid[$tf->uuid] ?? []
        )));

        $sizeBytes = (int) $tf->size_bytes;
        $isImage = $tf->isImage();
        $isPdf = $tf->isPdf();
        $maxAllowedBytes = $isPdf ? (self::MAX_PDF_SIZE_KB * 1024) : (self::MAX_IMAGE_SIZE_KB * 1024);
        $isOversized = ($isImage || $isPdf) && ($sizeBytes > $maxAllowedBytes);

        return [
            'id' => $tf->uuid,
            'uuid' => $tf->uuid,
            'category' => $tabKey,
            'raw_category' => $tf->category,
            'title' => $customTitle !== '' ? $customTitle : pathinfo($tf->original_name, PATHINFO_FILENAME),
            'description' => $description,
            'source_label' => $sourceLabel,
            'is_external_source' => $isExternalSource,
            'filename' => $tf->original_name,
            'size' => $tf->size_formatted,
            'size_bytes' => $sizeBytes,
            'mime' => $tf->mime_type,
            'extension' => strtoupper((string) $tf->extension),
            'visibility' => $visibility,
            'is_public' => $isPublic,
            'url' => $tf->stream_url,
            'stream_url' => $tf->stream_url,
            'download_url' => $tf->download_url,
            'public_url' => $isPublic ? route('aset-digital.public-stream', $tf->uuid) : null,
            'public_download_url' => $isPublic ? route('aset-digital.public-download', $tf->uuid) : null,
            'uploaded_at' => $uploadedAtWita,
            'uploader_name' => $tf->uploader?->nama ?? 'Admin SPPG',
            'is_image' => $isImage,
            'is_pdf' => $isPdf,
            'is_oversized' => $isOversized,
            'max_allowed_bytes' => $maxAllowedBytes,
            'max_allowed_label' => $isPdf ? '5 MB' : '100 KB',
            'scope' => 'tenant',
            'is_tenant_owned' => true,
            'is_global' => false,
            'is_readonly' => $isExternalSource,
            'can_compress' => $isOversized,
            'usage_slots' => $tabKey === 'logo' ? $taggedSlots : [],
        ];
    }

    /**
     * Halaman Utama Menu Aset Digital.
     */
    public function index(Request $request): Response
    {
        $requested = strtolower((string) $request->query('tab', 'logo'));
        $activeTab = self::CATEGORY_ALIASES[$requested] ?? 'logo';
        return $this->renderAsetView($activeTab, $request);
    }

    /**
     * Sub-menu 1: Logo.
     */
    public function logo(Request $request): Response
    {
        return $this->renderAsetView('logo', $request);
    }

    /**
     * Sub-menu 2: Denah.
     */
    public function denah(Request $request): Response
    {
        return $this->renderAsetView('denah', $request);
    }

    /**
     * Sub-menu 3: Struktur Organisasi SPPG.
     */
    public function struktur(Request $request): Response
    {
        return $this->renderAsetView('struktur', $request);
    }

    /**
     * Sub-menu 4: Plang Ruangan.
     */
    public function plangRuangan(Request $request): Response
    {
        return $this->renderAsetView('plang-ruangan', $request);
    }

    /**
     * Sub-menu 5: Poster.
     */
    public function poster(Request $request): Response
    {
        return $this->renderAsetView('poster', $request);
    }

    /**
     * Sub-menu 6: Lainnya.
     */
    public function lainnya(Request $request): Response
    {
        return $this->renderAsetView('lainnya', $request);
    }

    /**
     * Sub-menu 6: Kop Dokumen (dialihkan ke index karena menu telah dihapus).
     */
    public function kopDokumen(Request $request): RedirectResponse
    {
        return redirect()->route('aset-digital.index');
    }

    /**
     * Stream / Preview berkas aset digital milik Unit SPPG aktif.
     */
    public function stream(Request $request, string $category, string $filename, TenantFileService $fileService): StreamedResponse
    {
        return $this->serveTenantAsset($request, $category, $filename, $fileService, false);
    }

    /**
     * Download berkas aset digital milik Unit SPPG aktif.
     */
    public function download(Request $request, string $category, string $filename, TenantFileService $fileService): StreamedResponse
    {
        return $this->serveTenantAsset($request, $category, $filename, $fileService, true);
    }

    private function serveTenantAsset(
        Request $request,
        string $category,
        string $filename,
        TenantFileService $fileService,
        bool $download
    ): StreamedResponse {
        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }
        $tabKey = self::CATEGORY_ALIASES[strtolower($category)] ?? null;
        $tenantCategory = $tabKey ? (self::CATEGORY_MAP[$tabKey] ?? null) : null;

        if (!$unit || !$tenantCategory) {
            abort(404, 'Berkas aset tidak ditemukan.');
        }

        $file = TenantFile::query()
            ->where('unit_sppg_id', $unit->id)
            ->where('category', $tenantCategory)
            ->where('original_name', basename($filename))
            ->latest()
            ->first();

        if (!$file) {
            abort(404, 'Berkas aset tidak ditemukan.');
        }

        return $fileService->streamResponse($file, $download);
    }

    /**
     * Helper render view ke Inertia — 100% terisolasi per Unit SPPG (default kosong untuk unit baru).
     * Payload aset & kuota ditunda via Inertia::defer agar shell + skeleton langsung tampil instan.
     */
    private function renderAsetView(string $activeTab, Request $request): Response
    {
        $user = $request->user();
        $unitSppg = $user?->getCachedUnitSppg();

        return Inertia::render('AsetDigital/Index', [
            'activeTab' => $activeTab,
            'unitSppg' => $unitSppg,
            'logoSlotsMeta' => LogoResolverService::getSlotsMeta(),
            'asetData' => Inertia::defer(fn () => $this->buildAsetPayload($unitSppg)),
        ]);
    }

    /**
     * Menyusun payload lengkap aset digital, slot logo, statistik, dan kuota penyimpanan SPPG.
     *
     * @return array<string, mixed>
     */
    private function buildAsetPayload(?UnitSppg $unitSppg): array
    {
        $logoItems = [];
        $denahItems = [];
        $strukturItems = [];
        $plangItems = [];
        $posterItems = [];
        $lainnyaItems = [];
        $totalPublic = 0;
        $totalPrivate = 0;

        $resolvedLogos = LogoResolverService::resolveAllForUnit($unitSppg?->id);

        $activeSlotsByUuid = [];
        $activeSlotsByGlobalName = [];
        foreach ($resolvedLogos as $slotKey => $entry) {
            if (!empty($entry['file_uuid'])) {
                $activeSlotsByUuid[$entry['file_uuid']][] = $slotKey;
            } elseif (!empty($entry['global_filename'])) {
                $activeSlotsByGlobalName[$entry['global_filename']][] = $slotKey;
            }
        }

        if ($unitSppg) {
            $tenantFiles = TenantFile::query()
                ->with(['uploader:id,nama', 'fileable'])
                ->where('unit_sppg_id', $unitSppg->id)
                ->whereNotIn('category', ['backup', 'restore_log'])
                ->latest()
                ->get();

            foreach ($tenantFiles as $tf) {
                $item = $this->formatTenantAssetItem($tf, $activeSlotsByUuid);
                if (!empty($item['is_public'])) {
                    $totalPublic++;
                } else {
                    $totalPrivate++;
                }

                $tabKey = $item['category'];
                if ($tabKey === 'logo') {
                    $logoItems[] = $item;
                } elseif ($tabKey === 'denah') {
                    $denahItems[] = $item;
                } elseif ($tabKey === 'struktur') {
                    $strukturItems[] = $item;
                } elseif ($tabKey === 'plang-ruangan') {
                    $plangItems[] = $item;
                } elseif ($tabKey === 'poster') {
                    $posterItems[] = $item;
                } else {
                    $lainnyaItems[] = $item;
                }
            }
        }

        // Gabungkan aset Logo Global (public/images/logo) sebagai aset Publik read-only untuk seluruh Unit SPPG
        $globalLogos = $this->getGlobalPublicLogoItems($activeSlotsByGlobalName);
        if (!empty($globalLogos)) {
            $logoItems = array_merge($logoItems, $globalLogos);
            $totalPublic += count($globalLogos);
        }

        return [
            'logos' => $logoItems,
            'denahs' => $denahItems,
            'strukturs' => $strukturItems,
            'plangs' => $plangItems,
            'posters' => $posterItems,
            'lainnyas' => $lainnyaItems,
            'resolvedLogos' => $resolvedLogos,
            'stats' => [
                'total_logo' => count($logoItems),
                'total_denah' => count($denahItems),
                'total_struktur' => count($strukturItems),
                'total_plang' => count($plangItems),
                'total_poster' => count($posterItems),
                'total_lainnya' => count($lainnyaItems),
                'total_all' => count($logoItems) + count($denahItems) + count($strukturItems) + count($plangItems) + count($posterItems) + count($lainnyaItems),
                'total_public' => $totalPublic,
                'total_private' => $totalPrivate,
            ],
            'quota' => self::getAssetQuotaSummary($unitSppg?->id),
        ];
    }

    /**
     * Simpan / Perbarui konfigurasi Kop Dokumen resmi.
     */
    public function saveKopDokumen(Request $request)
    {
        $validated = $request->validate([
            'nama_instansi_1' => 'required|string|max:255',
            'nama_instansi_2' => 'required|string|max:255',
            'nama_unit' => 'required|string|max:255',
            'kode_unit' => 'nullable|string|max:100',
            'id_sppg' => 'nullable|string|max:100',
            'alamat_lengkap' => 'required|string',
            'desa_kelurahan' => 'nullable|string|max:100',
            'kecamatan' => 'nullable|string|max:100',
            'kabupaten' => 'nullable|string|max:100',
            'provinsi' => 'nullable|string|max:100',
            'kode_pos' => 'nullable|string|max:20',
            'telepon' => 'nullable|string|max:50',
            'whatsapp' => 'nullable|string|max:50',
            'email' => 'nullable|string|max:100',
            'website' => 'nullable|string|max:100',
            'logo_kiri_url' => 'nullable|string',
            'logo_kanan_url' => 'nullable|string',
            'layout_logo' => 'required|string|in:dual,kiri,tengah',
            'gaya_garis' => 'required|string|in:ganda_kedinasan,tunggal_tebal,modern_aksen,minimalis',
            'template_style' => 'required|string|in:kedinasan_resmi,modern_sppg,klasik_formal',
            'is_aktif' => 'nullable|boolean',
            'extra_attributes' => 'nullable|array',
        ]);

        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }

        foreach (['logo_kiri_url', 'logo_kanan_url'] as $urlField) {
            $urlVal = trim((string) ($validated[$urlField] ?? ''));
            if ($urlVal !== '' && !preg_match('#^(https?://|/(?!/))#i', $urlVal)) {
                abort(422, 'Skema URL logo tidak valid.');
            }
        }

        $config = SettingKopDokumen::where('unit_sppg_id', $unit->id)
            ->where('is_aktif', true)->first();

        if ($config) {
            $config->update($validated);
        } else {
            $validated['unit_sppg_id'] = $unit->id;
            $config = SettingKopDokumen::create($validated);
        }

        if ($unit) {
            $syncUnitData = [];
            if (array_key_exists('email', $validated)) {
                $syncUnitData['email'] = $validated['email'] ?: null;
            }
            if (array_key_exists('nama_instansi_2', $validated)) {
                $syncUnitData['nama_yayasan'] = $validated['nama_instansi_2'] ?: null;
            }
            if (!empty($syncUnitData)) {
                $unit->update($syncUnitData);
            }
            Cache::forget("unit_sppg_user_{$request->user()->id}");
            foreach ($unit->users()->pluck('id') as $uid) {
                Cache::forget("unit_sppg_user_{$uid}");
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Konfigurasi Kop Dokumen berhasil disimpan.',
                'data' => $config,
            ]);
        }

        return redirect()->back()->with('success', 'Konfigurasi Kop Dokumen resmi berhasil disimpan.');
    }

    /**
     * Unggah aset digital (single / multi berkas) khusus milik Unit SPPG aktif.
     */
    public function uploadAsset(Request $request, TenantFileService $fileService)
    {
        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            $msg = 'Akun Anda belum terhubung ke Unit SPPG. Pilih atau daftarkan Unit SPPG terlebih dahulu.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->withErrors(['file' => $msg]);
        }

        $validated = $request->validate([
            'category' => 'required|string|in:logo,denah,struktur,plang-ruangan,poster,lainnya',
            'file' => 'required_without:files|file|mimes:png,jpg,jpeg,webp,svg,pdf|max:' . self::MAX_FILE_SIZE_KB,
            'files' => 'required_without:file|array|min:1|max:' . self::MAX_BATCH_FILES,
            'files.*' => 'file|mimes:png,jpg,jpeg,webp,svg,pdf|max:' . self::MAX_FILE_SIZE_KB,
            'title' => 'nullable|string|max:160',
            'titles' => 'nullable|array',
            'titles.*' => 'nullable|string|max:160',
            'description' => 'nullable|string|max:500',
            'usage_slots' => 'nullable|array',
            'usage_slots.*' => 'string|in:kop_kiri,kop_kanan,label_template_1,label_template_2,web_logo',
        ], [
            'category.required' => 'Kategori aset wajib dipilih.',
            'category.in' => 'Kategori aset tidak valid.',
            'visibility.in' => 'Flag visibilitas harus Publik atau Pribadi.',
            'file.required_without' => 'Pilih minimal satu berkas untuk diunggah.',
            'files.required_without' => 'Pilih minimal satu berkas untuk diunggah.',
            'files.max' => 'Maksimal ' . self::MAX_BATCH_FILES . ' berkas dalam satu kali unggahan.',
            'file.mimes' => 'Format berkas harus PNG, JPG, JPEG, WEBP, SVG, atau PDF.',
            'files.*.mimes' => 'Semua berkas harus berformat PNG, JPG, JPEG, WEBP, SVG, atau PDF.',
            'file.max' => 'Ukuran maksimal tiap file PDF adalah 5 MB dan gambar adalah 100 KB.',
            'files.*.max' => 'Ukuran maksimal tiap file PDF adalah 5 MB dan gambar adalah 100 KB.',
        ]);

        $uploadedFiles = $request->hasFile('files')
            ? $request->file('files')
            : [$request->file('file')];
        $titlesInput = (array) ($validated['titles'] ?? []);
        $singleTitle = trim((string) ($validated['title'] ?? ''));
        $description = trim((string) ($validated['description'] ?? ''));
        // Semua unggahan milik SPPG otomatis berstatus Pribadi untuk unit SPPG di akun aktif
        $visibility = 'private';
        $tenantCategory = self::CATEGORY_MAP[$validated['category']];

        $savedRecords = [];

        try {
            foreach ($uploadedFiles as $uf) {
                if ($uf) {
                    $this->validateSingleUploadedAssetSize($uf);
                }
            }
            $this->assertAssetQuotaAvailable($unit->id, $uploadedFiles);

            foreach ($uploadedFiles as $idx => $uploadedFile) {
                $itemTitle = trim((string) ($titlesInput[$idx] ?? ''));
                if ($itemTitle === '' && count($uploadedFiles) === 1 && $singleTitle !== '') {
                    $itemTitle = $singleTitle;
                }
                if ($itemTitle === '') {
                    $itemTitle = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
                }

                $record = $fileService->storeUploadedFile(
                    $uploadedFile,
                    $tenantCategory,
                    [
                        'unit_sppg_id' => $unit->id,
                        'uploaded_by' => $request->user()?->id,
                        'visibility' => $visibility,
                        'fileable' => $unit,
                        'optimize_image' => false,
                        'metadata' => [
                            'title' => $itemTitle,
                            'description' => $description,
                        ],
                    ]
                );
                $savedRecords[] = $record;
            }

            if ($validated['category'] === 'logo' && !empty($validated['usage_slots']) && !empty($savedRecords[0])) {
                if (!$savedRecords[0]->isPdf()) {
                    LogoResolverService::syncFileUsageSlots($savedRecords[0], (array) $validated['usage_slots']);
                }
            }

            $count = count($savedRecords);
            $msg = $count === 1
                ? '1 berkas aset unit berhasil diunggah.'
                : "{$count} berkas aset unit berhasil diunggah.";

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'count' => $count,
                    'files' => $savedRecords,
                ]);
            }

            return redirect()->back()->with('success', $msg);
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->withErrors(['file' => $e->getMessage()]);
        }
    }

    /**
     * Perbarui judul, keterangan, kategori, atau visibilitas aset digital milik Unit SPPG.
     */
    public function updateAsset(Request $request, string $uuid, TenantFileService $fileService)
    {
        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif tidak ditemukan.');
        }

        $file = TenantFile::query()
            ->where('uuid', $uuid)
            ->whereIn('category', array_values(self::CATEGORY_MAP))
            ->firstOrFail();

        if ((int) $file->unit_sppg_id !== (int) $unit->id) {
            abort(403, 'Aset ini bukan milik Unit SPPG Anda.');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:160',
            'description' => 'nullable|string|max:500',
            'category' => 'required|string|in:logo,denah,struktur,plang-ruangan,poster,lainnya',
            'usage_slots' => 'nullable|array',
            'usage_slots.*' => 'string|in:kop_kiri,kop_kanan,label_template_1,label_template_2,web_logo',
        ], [
            'title.required' => 'Judul aset wajib diisi.',
            'title.max' => 'Judul aset maksimal 160 karakter.',
            'description.max' => 'Keterangan maksimal 500 karakter.',
            'category.required' => 'Kategori wajib dipilih.',
            'category.in' => 'Kategori tidak valid.',
        ]);

        try {
            // Pastikan berkas milik unit SPPG selalu berstatus Pribadi
            if ($file->visibility !== 'private') {
                $file = $fileService->updateVisibility($file, 'private');
            }

            $meta = is_array($file->metadata) ? $file->metadata : [];
            $meta['title'] = trim($validated['title']);
            $meta['description'] = trim((string) ($validated['description'] ?? ''));

            $file->category = self::CATEGORY_MAP[$validated['category']];
            $file->metadata = $meta;
            $file->save();

            if ($validated['category'] === 'logo' && $request->has('usage_slots')) {
                if ($file->isPdf() && !empty($validated['usage_slots'])) {
                    throw new \RuntimeException('Berkas berformat PDF tidak dapat dipakai langsung pada slot logo kop/label. Gunakan PNG, JPG, WEBP, atau SVG.');
                }
                LogoResolverService::syncFileUsageSlots($file, (array) ($validated['usage_slots'] ?? []));
            } elseif ($validated['category'] !== 'logo' && !empty($meta['usage_slots'])) {
                LogoResolverService::syncFileUsageSlots($file, []);
            }
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->withErrors(['visibility' => $e->getMessage()]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Informasi & flag visibilitas aset unit berhasil diperbarui.',
                'visibility' => $file->visibility,
            ]);
        }

        return redirect()->back()->with('success', 'Informasi & flag visibilitas aset unit berhasil diperbarui.');
    }

    /**
     * Ubah cepat flag visibilitas aset digital ('public' <-> 'private') termasuk migrasi ruang penyimpanan R2.
     */
    public function toggleVisibility(Request $request, string $uuid, TenantFileService $fileService)
    {
        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif tidak ditemukan.');
        }

        $file = TenantFile::query()
            ->where('uuid', $uuid)
            ->whereIn('category', array_values(self::CATEGORY_MAP))
            ->firstOrFail();

        if ((int) $file->unit_sppg_id !== (int) $unit->id) {
            abort(403, 'Aset ini bukan milik Unit SPPG Anda.');
        }

        $validated = $request->validate([
            'visibility' => 'required|string|in:private,public',
        ], [
            'visibility.required' => 'Flag visibilitas wajib dipilih.',
            'visibility.in' => 'Flag visibilitas harus Publik atau Pribadi.',
        ]);

        $isSvg = strtolower((string) $file->extension) === 'svg' || str_contains(strtolower((string) $file->mime_type), 'svg');
        if ($isSvg && $validated['visibility'] === 'public') {
            $msg = 'Berkas SVG selalu dijaga berstatus Pribadi untuk mencegah risiko eksekusi skrip di domain publik.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->withErrors(['visibility' => $msg]);
        }

        try {
            $file = $fileService->updateVisibility($file, $validated['visibility']);
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->withErrors(['visibility' => $e->getMessage()]);
        }

        $label = $file->visibility === 'public' ? 'Publik' : 'Pribadi';
        $msg = "Berkas berhasil ditandai sebagai {$label}.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'visibility' => $file->visibility,
                'public_url' => $file->visibility === 'public' ? route('aset-digital.public-stream', $file->uuid) : null,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Stream berkas Aset Digital yang ditandai Publik tanpa memerlukan login.
     */
    public function publicStream(string $uuid, TenantFileService $fileService): StreamedResponse
    {
        $file = TenantFile::query()
            ->where('uuid', $uuid)
            ->whereIn('category', array_values(self::CATEGORY_MAP))
            ->where('visibility', 'public')
            ->firstOrFail();

        return $fileService->streamResponse($file, false);
    }

    /**
     * Unduh berkas Aset Digital yang ditandai Publik tanpa memerlukan login.
     */
    public function publicDownload(string $uuid, TenantFileService $fileService): StreamedResponse
    {
        $file = TenantFile::query()
            ->where('uuid', $uuid)
            ->whereIn('category', array_values(self::CATEGORY_MAP))
            ->where('visibility', 'public')
            ->firstOrFail();

        return $fileService->streamResponse($file, true);
    }

    /**
     * Unduh berkas Logo Global (public/images/logo) tanpa bisa diubah atau dihapus oleh Unit SPPG.
     */
    public function publicDownloadGlobalLogo(string $filename): BinaryFileResponse
    {
        $safeName = basename($filename);
        if ($safeName === '' || $safeName !== $filename || str_contains($filename, '..')) {
            abort(404, 'Berkas logo global tidak ditemukan.');
        }

        $logoDir = realpath(public_path('images/logo'));
        $fullPath = $logoDir ? realpath($logoDir . DIRECTORY_SEPARATOR . $safeName) : false;

        if (!$logoDir || !$fullPath || !str_starts_with($fullPath, $logoDir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
            abort(404, 'Berkas logo global tidak ditemukan.');
        }

        return response()->download($fullPath, $safeName);
    }

    /**
     * Tetapkan atau unggah logo langsung ke sebuah slot pemakaian dokumen/label milik Unit SPPG.
     */
    public function saveLogoSlot(Request $request, TenantFileService $fileService)
    {
        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif tidak ditemukan.');
        }

        $validated = $request->validate([
            'slot' => 'required|string|in:kop_kiri,kop_kanan,label_template_1,label_template_2,web_logo',
            'mode' => 'required|string|in:tenant,global,upload,reset',
            'file_uuid' => 'required_if:mode,tenant|nullable|string|uuid',
            'global_filename' => 'required_if:mode,global|nullable|string|max:255',
            'file' => 'required_if:mode,upload|nullable|file|mimes:png,jpg,jpeg,webp,svg|max:' . self::MAX_IMAGE_SIZE_KB,
            'title' => 'nullable|string|max:160',
            'visibility' => 'nullable|string|in:private,public',
        ], [
            'slot.required' => 'Slot pemakaian logo wajib dipilih.',
            'slot.in' => 'Slot pemakaian logo tidak valid.',
            'mode.required' => 'Metode pengaturan slot wajib dipilih.',
            'file.required_if' => 'Pilih berkas gambar logo untuk diunggah.',
            'file.mimes' => 'Logo slot dokumen/label harus berupa gambar (PNG, JPG, JPEG, WEBP, atau SVG).',
            'file.max' => 'Ukuran maksimal gambar logo adalah 100 KB.',
        ]);

        $slotKey = $validated['slot'];
        $slotLabel = LogoResolverService::SLOTS[$slotKey]['short_label'] ?? $slotKey;

        try {
            if ($validated['mode'] === 'upload') {
                $uploadedFile = $request->file('file');
                $this->validateSingleUploadedAssetSize($uploadedFile);
                $this->assertAssetQuotaAvailable($unit->id, [$uploadedFile]);
                $visibility = 'private'; // Unggahan slot unit selalu otomatis Pribadi SPPG
                $title = trim((string) ($validated['title'] ?? ''));
                if ($title === '') {
                    $title = $slotLabel . ' - ' . pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
                }

                $record = $fileService->storeUploadedFile(
                    $uploadedFile,
                    'aset_logo',
                    [
                        'unit_sppg_id' => $unit->id,
                        'uploaded_by' => $request->user()?->id,
                        'visibility' => $visibility,
                        'fileable' => $unit,
                        'optimize_image' => false,
                        'metadata' => [
                            'title' => $title,
                            'description' => "Ditetapkan untuk slot {$slotLabel}.",
                            'usage_slot' => $slotKey,
                            'usage_slots' => [$slotKey],
                        ],
                    ]
                );

                LogoResolverService::assignSlot($unit, $slotKey, $record->uuid, null);
                $msg = "Logo baru berhasil diunggah & ditetapkan ke slot {$slotLabel}.";
            } elseif ($validated['mode'] === 'tenant') {
                $tf = TenantFile::query()
                    ->where('unit_sppg_id', $unit->id)
                    ->where('category', 'aset_logo')
                    ->where('uuid', $validated['file_uuid'])
                    ->firstOrFail();

                if ($tf->isPdf()) {
                    throw new \RuntimeException('Berkas PDF tidak bisa ditetapkan ke slot gambar logo.');
                }

                LogoResolverService::assignSlot($unit, $slotKey, $tf->uuid, null);
                $msg = "Berkas unit berhasil ditetapkan untuk slot {$slotLabel}.";
            } elseif ($validated['mode'] === 'global') {
                LogoResolverService::assignSlot($unit, $slotKey, null, $validated['global_filename']);
                $msg = "Logo Publik Global berhasil dipilih untuk slot {$slotLabel}.";
            } else {
                LogoResolverService::resetSlot($unit, $slotKey);
                $msg = "Slot {$slotLabel} dikembalikan ke mode otomatis (Cek Pribadi → Publik Global).";
            }
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            return redirect()->back()->withErrors(['slot' => $e->getMessage()]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'resolvedLogos' => LogoResolverService::resolveAllForUnit($unit->id),
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Reset slot logo tertentu ke default fallback (Cek Pribadi -> Publik).
     */
    public function resetLogoSlot(Request $request, string $slot)
    {
        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif tidak ditemukan.');
        }
        if (!isset(LogoResolverService::SLOTS[$slot])) {
            abort(404, 'Slot logo tidak ditemukan.');
        }

        LogoResolverService::resetSlot($unit, $slot);
        $slotLabel = LogoResolverService::SLOTS[$slot]['short_label'] ?? $slot;

        return redirect()->back()->with('success', "Slot {$slotLabel} direset ke fallback otomatis (Pribadi → Publik Global).");
    }

    /**
     * Kumpulkan daftar berkas Logo Global dari public/images/logo (Publik & Read-Only untuk seluruh SPPG).
     */
    private function getGlobalPublicLogoItems(array $activeSlotsByGlobalName = []): array
    {
        $logoDir = public_path('images/logo');
        if (!is_dir($logoDir)) {
            return [];
        }

        $files = @scandir($logoDir);
        if (!is_array($files)) {
            return [];
        }

        $allowedExts = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'pdf'];
        $validNames = [];
        foreach ($files as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $fullPath = $logoDir . DIRECTORY_SEPARATOR . $entry;
            if (!is_file($fullPath)) {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (in_array($ext, $allowedExts, true)) {
                $validNames[] = $entry;
            }
        }

        natcasesort($validNames);

        $items = [];
        foreach ($validNames as $filename) {
            $fullPath = $logoDir . DIRECTORY_SEPARATOR . $filename;
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $sizeBytes = (int) (@filesize($fullPath) ?: 0);
            $mimeType = @mime_content_type($fullPath) ?: ($ext === 'svg' ? 'image/svg+xml' : ($ext === 'pdf' ? 'application/pdf' : 'image/png'));
            $staticPath = '/images/logo/' . rawurlencode($filename);

            $items[] = [
                'id' => 'global_logo_' . md5($filename),
                'uuid' => null,
                'category' => 'logo',
                'title' => str_replace(['_', '-'], ' ', pathinfo($filename, PATHINFO_FILENAME)),
                'description' => 'Logo resmi bawaan sistem (Publik Global) yang tersedia untuk seluruh Unit SPPG. Hanya dapat dilihat dan diunduh.',
                'filename' => $filename,
                'size' => TenantFile::formatBytes($sizeBytes),
                'size_bytes' => $sizeBytes,
                'mime' => $mimeType,
                'extension' => strtoupper($ext),
                'visibility' => 'public',
                'is_public' => true,
                'url' => $staticPath,
                'stream_url' => $staticPath,
                'download_url' => route('aset-digital.global-logo-download', ['filename' => $filename]),
                'public_url' => url($staticPath),
                'public_download_url' => route('aset-digital.global-logo-download', ['filename' => $filename]),
                'uploaded_at' => 'Aset Bawaan Global',
                'uploader_name' => 'Sistem Global (Publik)',
                'is_image' => in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true),
                'is_pdf' => $ext === 'pdf',
                'scope' => 'global',
                'is_tenant_owned' => false,
                'is_global' => true,
                'is_readonly' => true,
                'usage_slots' => array_values(array_unique((array) ($activeSlotsByGlobalName[$filename] ?? []))),
                'source_label' => 'Sistem Publik Global',
                'is_external_source' => false,
                'is_oversized' => false,
                'max_allowed_bytes' => ($ext === 'pdf' ? self::MAX_PDF_SIZE_KB : self::MAX_IMAGE_SIZE_KB) * 1024,
                'max_allowed_label' => $ext === 'pdf' ? '5 MB' : '100 KB',
                'can_compress' => false,
            ];
        }

        return $items;
    }

    /**
     * Gantikan file Aset Digital (atau file fitur terkait) yang terlanjur melebihi batas ukuran dengan versi terkompresi.
     */
    public function replaceCompressedAsset(Request $request, string $uuid, TenantFileService $fileService): JsonResponse
    {
        $user = $request->user();
        $unit = $user?->getCachedUnitSppg();
        if (!$unit) {
            return response()->json(['success' => false, 'message' => 'Unit SPPG aktif tidak ditemukan.'], 403);
        }

        $oldFile = TenantFile::query()
            ->where('uuid', $uuid)
            ->whereNotIn('category', ['backup', 'restore_log', 'bukti_pembayaran_langganan'])
            ->firstOrFail();

        if ((int) $oldFile->unit_sppg_id !== (int) $unit->id && !$user?->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Aset ini bukan milik Unit SPPG Anda.'], 403);
        }

        $request->validate([
            'file' => 'required|file|mimes:png,jpg,jpeg,webp,svg,pdf|max:' . self::MAX_PDF_SIZE_KB,
        ], [
            'file.required' => 'Berkas hasil kompresi wajib dilampirkan.',
            'file.mimes' => 'Format berkas harus PNG, JPG, JPEG, WEBP, SVG, atau PDF.',
            'file.max' => 'Ukuran hasil kompresi melebihi batas maksimal 5 MB.',
        ]);

        try {
            $uploadedFile = $request->file('file');
            $this->validateSingleUploadedAssetSize($uploadedFile);
            $deltaBytes = max(0, (int) $uploadedFile->getSize() - (int) $oldFile->size_bytes);
            if ($deltaBytes > 0) {
                $fileService->assertWithinQuota($oldFile->unit_sppg_id, $deltaBytes);
            }

            $oldMeta = is_array($oldFile->metadata) ? $oldFile->metadata : [];
            $newMeta = array_merge($oldMeta, [
                'compressed_from_bytes' => (int) $oldFile->size_bytes,
                'compressed_at' => now()->toIso8601String(),
            ]);

            $record = $fileService->storeUploadedFile(
                $uploadedFile,
                $oldFile->category,
                [
                    'unit_sppg_id' => $oldFile->unit_sppg_id,
                    'uploaded_by' => $user?->id,
                    'visibility' => $oldFile->visibility,
                    'fileable_type' => $oldFile->fileable_type,
                    'fileable_id' => $oldFile->fileable_id,
                    'optimize_image' => false,
                    'skip_quota' => true,
                    'date_partition' => str_contains((string) $oldFile->path, '/' . date('Y') . '/'),
                    'metadata' => $newMeta,
                ]
            );

            // Sinkronisasi slot logo Unit SPPG bila file lama tertaut pada slot
            foreach (LogoResolverService::SLOTS as $slotKey => $slotMeta) {
                $col = $slotMeta['column'];
                if ($unit->{$col} === $oldFile->uuid) {
                    $unit->{$col} = $record->uuid;
                }
            }
            if ($oldFile->category === 'unit_sppg_photo') {
                $unit->photo = $record->stream_url;
            }
            $unit->save();

            // Sinkronisasi cache unit & referensi UUID pada Supplier / SupplierHistory
            Cache::forget("unit_sppg_user_{$user->id}");
            foreach ($unit->users()->pluck('id') as $uid) {
                Cache::forget("unit_sppg_user_{$uid}");
            }

            Supplier::where('unit_sppg_id', $unit->id)
                ->where('nib_file_uuid', $oldFile->uuid)
                ->update(['nib_file_uuid' => $record->uuid]);
            Supplier::where('unit_sppg_id', $unit->id)
                ->where('npwp_file_uuid', $oldFile->uuid)
                ->update(['npwp_file_uuid' => $record->uuid]);
            SupplierHistory::where('unit_sppg_id', $unit->id)
                ->where('nib_file_uuid', $oldFile->uuid)
                ->update(['nib_file_uuid' => $record->uuid]);
            SupplierHistory::where('unit_sppg_id', $unit->id)
                ->where('npwp_file_uuid', $oldFile->uuid)
                ->update(['npwp_file_uuid' => $record->uuid]);

            $fileService->deleteFile($oldFile, true);

            $resolvedLogos = LogoResolverService::resolveAllForUnit($unit->id);
            $activeSlotsByUuid = [];
            foreach ($resolvedLogos as $sk => $entry) {
                if (!empty($entry['file_uuid'])) {
                    $activeSlotsByUuid[$entry['file_uuid']][] = $sk;
                }
            }

            return response()->json([
                'success' => true,
                'replaced_uuid' => $uuid,
                'file' => $this->formatTenantAssetItem($record->fresh('uploader', 'fileable'), $activeSlotsByUuid),
                'quota' => self::getAssetQuotaSummary($unit->id),
                'message' => 'Berkas berhasil dikompresi dan diperbarui.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Hapus aset digital milik Unit SPPG.
     */
    public function destroyAsset(Request $request, string $uuid, TenantFileService $fileService)
    {
        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif tidak ditemukan.');
        }

        $file = TenantFile::query()
            ->where('uuid', $uuid)
            ->whereIn('category', array_values(self::CATEGORY_MAP))
            ->firstOrFail();

        if ((int) $file->unit_sppg_id !== (int) $unit->id) {
            abort(403, 'Aset ini bukan milik Unit SPPG Anda.');
        }

        if ($file->category === 'aset_logo') {
            LogoResolverService::syncFileUsageSlots($file, []);
        }

        $fileService->deleteFile($file, true);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Aset berhasil dihapus permanen.']);
        }

        return redirect()->back()->with('success', 'Aset berhasil dihapus permanen.');
    }

    /**
     * Upload logo untuk Kop Dokumen (Isolasi Storage per Tenant via TenantFileService).
     */
    public function uploadKopLogo(Request $request, TenantFileService $fileService)
    {
        $request->validate([
            'logo' => 'required|image|mimes:png,jpg,jpeg,svg,webp|max:4096',
            'position' => 'nullable|string|in:kiri,kanan',
        ]);

        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }
        $position = $request->input('position', 'kiri');
        $file = $request->file('logo');
        $extension = $file->getClientOriginalExtension();
        $filename = 'kop_logo_' . $position . '_' . time() . '.' . $extension;

        try {
            $record = $fileService->storeUploadedFile($file, 'kop_logo', [
                'unit_sppg_id' => $unit?->id,
                'uploaded_by' => $request->user()?->id,
                'visibility' => 'public',
                'custom_filename' => $filename,
                'fileable' => $unit,
                'metadata' => ['position' => $position],
            ]);

            return response()->json([
                'success' => true,
                'uuid' => $record->uuid,
                'url' => $record->stream_url,
                'filename' => $record->original_name,
                'message' => 'Logo kop berhasil diunggah.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Unduh template dokumen kosong ber-kop resmi (Word DOCX / HTML / Print).
     */
    public function downloadKopTemplate(Request $request, string $format)
    {
        $unit = $request->user()?->getCachedUnitSppg();
        if (!$unit) {
            abort(403, 'Unit SPPG aktif Anda tidak ditemukan.');
        }
        $config = SettingKopDokumen::getActiveConfig($unit->id);
        $orientation = $request->query('orientation', 'portrait');

        $resolvedKiri = LogoResolverService::resolveSlot($config->unit_sppg_id, LogoResolverService::SLOT_KOP_KIRI);
        $resolvedKanan = LogoResolverService::resolveSlot($config->unit_sppg_id, LogoResolverService::SLOT_KOP_KANAN);
        $missing = [];
        if (empty($resolvedKiri['is_filled'])) {
            $missing[] = $resolvedKiri['label'];
        }
        if ($config->layout_logo === 'dual' && empty($resolvedKanan['is_filled'])) {
            $missing[] = $resolvedKanan['label'];
        }

        if ($format === 'docx' || $format === 'word' || $format === 'doc') {
            return $this->generateNativeDocxResponse($config, $orientation, $missing);
        }

        $html = $this->generateKopPrintHtml($config, $orientation, $missing);
        $headers = ['Content-Type' => 'text/html; charset=utf-8'];
        if (!empty($missing)) {
            $headers['X-Missing-Logo-Warning'] = implode(', ', $missing);
        }
        return response($html, 200, $headers);
    }

    /**
     * Menghasilkan berkas .docx native resmi Microsoft Word (OpenXML) dengan Header asli.
     */
    private function generateNativeDocxResponse(SettingKopDokumen $config, string $orientation = 'portrait', array $missingSlots = [])
    {
        $phpWord = new PhpWord();

        $isLandscape = ($orientation === 'landscape');
        $sectionWidth = $isLandscape ? 29.7 : 21.0;
        $marginSide = 2.0;
        $printableWidthCm = $sectionWidth - ($marginSide * 2);

        $sectionStyle = [
            'orientation' => $isLandscape ? 'landscape' : 'portrait',
            'marginTop' => Converter::cmToTwip(1.8),
            'marginBottom' => Converter::cmToTwip(2.0),
            'marginLeft' => Converter::cmToTwip($marginSide),
            'marginRight' => Converter::cmToTwip($marginSide),
            'headerHeight' => Converter::cmToTwip(1.0),
        ];

        $section = $phpWord->addSection($sectionStyle);

        // ==========================================
        // 1. ADD OFFICIAL NATIVE WORD HEADER
        // ==========================================
        $header = $section->addHeader();

        $logoCellWidthCm = 2.4;
        $textCellWidthCm = $printableWidthCm - ($logoCellWidthCm * 2);

        $table = $header->addTable([
            'alignment' => JcTable::CENTER,
            'cellSpacing' => 0,
        ]);
        $table->addRow();

        $tempCleanups = [];

        $resolvedKiri = LogoResolverService::resolveSlot($config->unit_sppg_id, LogoResolverService::SLOT_KOP_KIRI);
        $resolvedKanan = LogoResolverService::resolveSlot($config->unit_sppg_id, LogoResolverService::SLOT_KOP_KANAN);

        // Logo Kiri: pakai aset unit jika sudah diisi, jika belum biarkan sel kosong (clear)
        $logoKiriResolved = !empty($resolvedKiri['is_filled']) && !empty($resolvedKiri['url'])
            ? TenantPathResolver::resolveLocalReadablePath($resolvedKiri['url'], '/images/logo/BGN_LOGO_MAIN.png')
            : null;
        $cellKiri = $table->addCell(Converter::cmToTwip($logoCellWidthCm), ['valign' => 'center']);
        if ($logoKiriResolved && file_exists($logoKiriResolved['path'])) {
            $cellKiri->addImage($logoKiriResolved['path'], [
                'width' => 55,
                'height' => 55,
                'alignment' => Jc::CENTER,
            ]);
            if ($logoKiriResolved['cleanup']) {
                $tempCleanups[] = $logoKiriResolved['path'];
            }
        }

        // Teks Tengah Kop
        $cellTengah = $table->addCell(Converter::cmToTwip($textCellWidthCm), ['valign' => 'center']);

        $instansi1 = strtoupper($config->nama_instansi_1 ?: ($config->nama_unit ?: 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)'));
        $instansi2 = strtoupper($config->nama_instansi_2 ?? '');
        $namaUnit = strtoupper($config->nama_unit ?? '');
        $alamat = $config->alamat_lengkap ?? '';

        $showUnitLine = (!empty($namaUnit) && $namaUnit !== $instansi1 && $namaUnit !== $instansi2 && !str_contains($instansi1, $namaUnit));

        $contacts = [];
        if ($config->telepon) $contacts[] = 'Telp: ' . $config->telepon;
        if ($config->whatsapp) $contacts[] = 'WA: ' . $config->whatsapp;
        if ($config->email) $contacts[] = 'E-mail: ' . $config->email;
        if ($config->website) $contacts[] = 'Web: ' . $config->website;

        $kontakStr = !empty($contacts) ? implode(' | ', $contacts) : ($config->email ? 'E-mail: ' . $config->email : '');

        $cellTengah->addText($instansi1, [
            'name' => 'Times New Roman',
            'size' => 12.5,
            'bold' => true,
            'color' => '000000',
        ], [
            'alignment' => Jc::CENTER,
            'spaceAfter' => 20,
            'spaceBefore' => 0,
        ]);

        $cellTengah->addText($instansi2, [
            'name' => 'Times New Roman',
            'size' => 11.5,
            'bold' => true,
            'color' => '000000',
        ], [
            'alignment' => Jc::CENTER,
            'spaceAfter' => 20,
            'spaceBefore' => 0,
        ]);

        if ($showUnitLine) {
            $cellTengah->addText($namaUnit, [
                'name' => 'Times New Roman',
                'size' => 11,
                'bold' => true,
                'color' => '000000',
            ], [
                'alignment' => Jc::CENTER,
                'spaceAfter' => 20,
                'spaceBefore' => 0,
            ]);
        }

        $cellTengah->addText($alamat, [
            'name' => 'Times New Roman',
            'size' => 9.5,
            'color' => '000000',
        ], [
            'alignment' => Jc::CENTER,
            'spaceAfter' => 15,
            'spaceBefore' => 0,
        ]);

        $cellTengah->addText($kontakStr, [
            'name' => 'Times New Roman',
            'size' => 9.5,
            'color' => '000000',
        ], [
            'alignment' => Jc::CENTER,
            'spaceAfter' => 30,
            'spaceBefore' => 0,
        ]);

        // Logo Kanan: pakai aset unit jika sudah diisi, jika belum biarkan sel kosong (clear)
        $logoKananResolved = null;
        if ($config->layout_logo === 'dual') {
            $logoKananResolved = !empty($resolvedKanan['is_filled']) && !empty($resolvedKanan['url'])
                ? TenantPathResolver::resolveLocalReadablePath($resolvedKanan['url'], '/images/logo/Logo_Yayasan.png')
                : null;
        }
        $cellKanan = $table->addCell(Converter::cmToTwip($logoCellWidthCm), ['valign' => 'center']);
        if ($logoKananResolved && file_exists($logoKananResolved['path'])) {
            $cellKanan->addImage($logoKananResolved['path'], [
                'width' => 55,
                'height' => 55,
                'alignment' => Jc::CENTER,
            ]);
            if ($logoKananResolved['cleanup']) {
                $tempCleanups[] = $logoKananResolved['path'];
            }
        }

        // Garis Pembatas Ganda Kedinasan
        $header->addText('', [], [
            'borderBottomSize' => 24,
            'borderBottomStyle' => 'thinThickMediumGap',
            'borderBottomColor' => '000000',
            'spaceBefore' => 60,
            'spaceAfter' => 0,
        ]);

        // ==========================================
        // 2. DOCUMENT BODY CONTENT
        // ==========================================
        $section->addText('SURAT PERNYATAAN / DOKUMEN RESMI', [
            'name' => 'Times New Roman',
            'size' => 12,
            'bold' => true,
            'underline' => 'single',
        ], [
            'alignment' => Jc::CENTER,
            'spaceBefore' => 250,
            'spaceAfter' => 40,
        ]);

        $section->addText('Nomor: B-...../SPPG/...../2026', [
            'name' => 'Times New Roman',
            'size' => 10.5,
        ], [
            'alignment' => Jc::CENTER,
            'spaceAfter' => 250,
        ]);

        $section->addText('Yang bertanda tangan di bawah ini:', [
            'name' => 'Times New Roman',
            'size' => 10.5,
        ], ['spaceAfter' => 100]);

        $tableBody = $section->addTable(['cellSpacing' => 0]);
        $r1 = $tableBody->addRow();
        $r1->addCell(Converter::cmToTwip(3.0))->addText('Nama', ['name' => 'Times New Roman', 'size' => 10.5]);
        $r1->addCell(Converter::cmToTwip(13.0))->addText(': ..............................................................', ['name' => 'Times New Roman', 'size' => 10.5]);

        $r2 = $tableBody->addRow();
        $r2->addCell(Converter::cmToTwip(3.0))->addText('Jabatan', ['name' => 'Times New Roman', 'size' => 10.5]);
        $r2->addCell(Converter::cmToTwip(13.0))->addText(': Kepala Satuan Pelayanan Program Gizi', ['name' => 'Times New Roman', 'size' => 10.5]);

        $r3 = $tableBody->addRow();
        $r3->addCell(Converter::cmToTwip(3.0))->addText('Unit Kerja', ['name' => 'Times New Roman', 'size' => 10.5]);
        $r3->addCell(Converter::cmToTwip(13.0))->addText(': ' . ($config->nama_unit ?: ($config->nama_instansi_1 ?: 'Unit SPPG')), ['name' => 'Times New Roman', 'size' => 10.5]);

        $section->addTextBreak(1);

        $section->addText('[ AREA FORMAT ISI DOKUMEN / SURAT / FORMULIR RESMI ]', [
            'name' => 'Times New Roman',
            'size' => 10,
            'bold' => true,
            'color' => '475569',
        ], [
            'alignment' => Jc::CENTER,
            'spaceBefore' => 150,
            'spaceAfter' => 150,
        ]);

        $section->addText('Dokumen ini telah dilengkapi dengan Kop Dokumen Resmi SPPG pada bagian Header Microsoft Word. Anda dapat langsung menyunting teks isi dokumen ini tanpa merusak tata letak kop.', [
            'name' => 'Times New Roman',
            'size' => 9.5,
            'italic' => true,
            'color' => '64748B',
        ], [
            'alignment' => Jc::CENTER,
            'spaceAfter' => 300,
        ]);

        // Kolom Tanda Tangan
        $ttdTable = $section->addTable(['cellSpacing' => 0]);
        $trTtd = $ttdTable->addRow();
        $trTtd->addCell(Converter::cmToTwip($isLandscape ? 17.0 : 9.5)); // Spacer
        $cTtd = $trTtd->addCell(Converter::cmToTwip(7.5), ['valign' => 'top']);
        $cTtd->addText('Ditetapkan di: ' . ($config->kabupaten ?: '-'), ['name' => 'Times New Roman', 'size' => 10.5], ['alignment' => Jc::CENTER]);
        $cTtd->addText('Pada tanggal: ' . \App\Support\WitaDateFormatter::fullDate(\App\Support\WitaDateFormatter::now()), ['name' => 'Times New Roman', 'size' => 10.5], ['alignment' => Jc::CENTER]);
        $cTtd->addText('Kepala ' . ($config->nama_unit ?: 'SPPG'), ['name' => 'Times New Roman', 'size' => 10.5, 'bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => 800]);
        $cTtd->addText('( .................................................... )', ['name' => 'Times New Roman', 'size' => 10.5, 'bold' => true, 'underline' => 'single'], ['alignment' => Jc::CENTER]);
        $cTtd->addText('NIP. ....................................................', ['name' => 'Times New Roman', 'size' => 10.5], ['alignment' => Jc::CENTER]);

        $cleanUnit = preg_replace('/[^a-zA-Z0-9_-]/', '_', $config->nama_unit ?? 'SPPG');
        $filename = 'Template_Kop_Resmi_' . $cleanUnit . '_' . ucfirst($orientation) . '.docx';

        $tempFile = TenantPathResolver::tempFilePath('sppg_docx', 'docx', 'exports');
        try {
            $writer = IOFactory::createWriter($phpWord, 'Word2007');
            $writer->save($tempFile);
        } finally {
            foreach ($tempCleanups as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        $downloadHeaders = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ];
        if (!empty($missingSlots)) {
            $downloadHeaders['X-Missing-Logo-Warning'] = implode(', ', $missingSlots);
        }

        return response()->download($tempFile, $filename, $downloadHeaders)->deleteFileAfterSend(true);
    }

    /**
     * Membuat berkas PNG placeholder netral sementara untuk dokumen yang belum memiliki logo.
     */
    private function createPlaceholderLogoPngFile(): array
    {
        $path = TenantPathResolver::tempFilePath('placeholder_logo', 'png', 'exports');

        if (function_exists('imagecreatetruecolor')) {
            $size = 160;
            $im = imagecreatetruecolor($size, $size);
            $bg = imagecolorallocate($im, 248, 250, 252); // #F8FAFC
            $border = imagecolorallocate($im, 203, 213, 225); // #CBD5E1
            $textColor = imagecolorallocate($im, 148, 163, 184); // #94A3B8
            imagefilledrectangle($im, 0, 0, $size - 1, $size - 1, $bg);

            // Garis putus-putus tepi
            $style = [$border, $border, $border, $border, $bg, $bg, $bg, $bg];
            imagesetstyle($im, $style);
            imageline($im, 6, 6, $size - 7, 6, IMG_COLOR_STYLED);
            imageline($im, $size - 7, 6, $size - 7, $size - 7, IMG_COLOR_STYLED);
            imageline($im, $size - 7, $size - 7, 6, $size - 7, IMG_COLOR_STYLED);
            imageline($im, 6, $size - 7, 6, 6, IMG_COLOR_STYLED);

            $label = 'LOGO';
            $font = 3;
            $tw = imagefontwidth($font) * strlen($label);
            $th = imagefontheight($font);
            imagestring($im, $font, (int) (($size - $tw) / 2), (int) (($size - $th) / 2), $label, $textColor);

            imagepng($im, $path);
            imagedestroy($im);
        } else {
            // Fallback 1x1 PNG transparan valid
            file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII='));
        }

        return [
            'path' => $path,
            'cleanup' => true,
        ];
    }

    private function resolvePublicOrStreamUrl(?string $raw, string $defaultRelative): string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return asset(ltrim($defaultRelative, '/'));
        }
        if (str_starts_with($val, 'http://') || str_starts_with($val, 'https://') || str_starts_with($val, '/files/')) {
            return $val;
        }
        return asset(ltrim($val, '/'));
    }

    /**
     * Helper membuat markup dokumen template ber-kop untuk cetak print/PDF browser.
     */
    private function generateKopPrintHtml(SettingKopDokumen $config, string $orientation = 'portrait', array $missingSlots = []): string
    {
        $resolvedKiri = LogoResolverService::resolveSlot($config->unit_sppg_id, LogoResolverService::SLOT_KOP_KIRI);
        $resolvedKanan = LogoResolverService::resolveSlot($config->unit_sppg_id, LogoResolverService::SLOT_KOP_KANAN);
        $hasKiri = !empty($resolvedKiri['is_filled']) && !empty($resolvedKiri['url']);
        $hasKanan = ($config->layout_logo === 'dual') && !empty($resolvedKanan['is_filled']) && !empty($resolvedKanan['url']);
        $logoKiriSrc = $hasKiri ? $this->resolvePublicOrStreamUrl($resolvedKiri['url'], '/images/logo/BGN_LOGO_MAIN.png') : '';
        $logoKananSrc = $hasKanan ? $this->resolvePublicOrStreamUrl($resolvedKanan['url'], '/images/logo/Logo_Yayasan.png') : '';

        $esc = static fn (?string $val): string => htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');

        $instansi1Raw = strtoupper($config->nama_instansi_1 ?: ($config->nama_unit ?: 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)'));
        $instansi2Raw = strtoupper($config->nama_instansi_2 ?? '');
        $namaUnitRaw = strtoupper($config->nama_unit ?? '');

        $instansi1 = $esc($instansi1Raw);
        $instansi2 = $esc($instansi2Raw);
        $alamat = $esc($config->alamat_lengkap ?? '');

        $showUnitLine = (!empty($namaUnitRaw) && $namaUnitRaw !== $instansi1Raw && $namaUnitRaw !== $instansi2Raw && !str_contains($instansi1Raw, $namaUnitRaw));

        $contacts = [];
        if ($config->telepon) $contacts[] = 'Telp: ' . $config->telepon;
        if ($config->whatsapp) $contacts[] = 'WA: ' . $config->whatsapp;
        if ($config->email) $contacts[] = 'E-mail: ' . $config->email;
        if ($config->website) $contacts[] = 'Web: ' . $config->website;

        $kontakStr = $esc(!empty($contacts) ? implode(' | ', $contacts) : ($config->email ? 'E-mail: ' . $config->email : ''));

        $dateNow = $esc(\App\Support\WitaDateFormatter::fullDate(\App\Support\WitaDateFormatter::now()));
        $namaUnitEsc = $esc($config->nama_unit ?? '');
        $kabupatenEsc = $esc($config->kabupaten ?? '');

        $isLandscape = ($orientation === 'landscape');
        $pageSizeCss = $isLandscape ? 'A4 landscape' : 'A4 portrait';
        $pageWidthCss = $isLandscape ? '297mm' : '210mm';
        $unitLinePrint = $showUnitLine ? '<div class="unit-text">' . $esc($namaUnitRaw) . '</div>' : '';

        $logoKiriHtml = $hasKiri
            ? '<img src="' . htmlspecialchars($logoKiriSrc, ENT_QUOTES, 'UTF-8') . '" class="kop-logo" alt="Logo Kiri">'
            : '<div class="kop-logo-clear"></div>';

        $logoKananHtml = ($config->layout_logo === 'dual')
            ? ($hasKanan
                ? '<img src="' . htmlspecialchars($logoKananSrc, ENT_QUOTES, 'UTF-8') . '" class="kop-logo" alt="Logo Kanan">'
                : '<div class="kop-logo-clear"></div>')
            : '';

        $missingBannerHtml = '';
        if (!empty($missingSlots)) {
            $missingText = htmlspecialchars(implode(', ', $missingSlots), ENT_QUOTES, 'UTF-8');
            $asetUrl = htmlspecialchars(route('aset-digital.logo'), ENT_QUOTES, 'UTF-8');
            $missingBannerHtml = '<div class="no-print" style="background: #fffbeb; border-bottom: 1px solid #fde68a; color: #92400e; padding: 8px 20px; font-family: sans-serif; font-size: 12px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">'
                . '<span><strong>Peringatan:</strong> Slot logo belum diisi (' . $missingText . '). Hasil cetak dibiarkan kosong/clear pada bagian logo yang belum diisi.</span>'
                . '<a href="' . $asetUrl . '" style="background: #d97706; color: #fff; text-decoration: none; padding: 4px 10px; border-radius: 5px; font-weight: bold; white-space: nowrap;">Isi di Aset Digital</a>'
                . '</div>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak Dokumen Resmi - {$namaUnitEsc}</title>
    <style>
        @page {
            size: {$pageSizeCss};
            margin: 1.5cm 2.0cm 2.0cm 2.0cm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Times New Roman', Times, serif;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
            line-height: 1.25;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .kop-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin-bottom: 4px;
        }
        .kop-table td {
            vertical-align: middle;
            border: none;
            padding: 0;
        }
        .kop-logo {
            width: 70px;
            height: 70px;
            object-fit: contain;
            display: block;
            margin: 0 auto;
        }
        .kop-logo-clear {
            width: 70px;
            height: 70px;
            margin: 0 auto;
        }
        .instansi-1 {
            font-size: 13.5pt;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            letter-spacing: 0.5px;
            margin: 0;
        }
        .instansi-2 {
            font-size: 12.5pt;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            letter-spacing: 0.5px;
            margin: 2px 0 0 0;
        }
        .unit-text {
            font-size: 11pt;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            margin: 2px 0 0 0;
        }
        .alamat-text {
            font-size: 9.5pt;
            text-align: center;
            margin: 4px 0 0 0;
        }
        .kontak-text {
            font-size: 9.5pt;
            text-align: center;
            margin: 2px 0 0 0;
        }
        .border-ganda {
            width: 100%;
            margin-top: 6px;
            margin-bottom: 25px;
        }
        .border-thick {
            border-bottom: 3px solid #000;
            width: 100%;
        }
        .border-thin {
            border-bottom: 1px solid #000;
            width: 100%;
            margin-top: 2px;
        }
        .content {
            font-size: 10.5pt;
            line-height: 1.5;
        }
        .doc-title {
            text-align: center;
            font-size: 12pt;
            font-weight: bold;
            text-decoration: underline;
            text-transform: uppercase;
            margin-top: 15px;
            margin-bottom: 2px;
        }
        .doc-number {
            text-align: center;
            font-size: 10pt;
            margin-bottom: 20px;
        }
        @media print {
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="background: #0f172a; color: white; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center;">
        <span style="font-family: sans-serif; font-size: 12px; font-weight: bold;">Pratinjau Cetak / Print Lembar Naskah Ber-Kop Resmi</span>
        <button onclick="window.print()" style="background: #0d9488; color: white; border: none; padding: 6px 16px; border-radius: 6px; font-weight: bold; cursor: pointer;">Cetak Sekarang</button>
    </div>
    {$missingBannerHtml}

    <div style="padding: 10px 0;">
        <table class="kop-table">
            <tr>
                <td style="width: 80px; text-align: center;">
                    {$logoKiriHtml}
                </td>
                <td style="text-align: center; padding: 0 10px;">
                    <div class="instansi-1">{$instansi1}</div>
                    <div class="instansi-2">{$instansi2}</div>
                    {$unitLinePrint}
                    <div class="alamat-text">{$alamat}</div>
                    <div class="kontak-text">{$kontakStr}</div>
                </td>
                <td style="width: 80px; text-align: center;">
                    {$logoKananHtml}
                </td>
            </tr>
        </table>
        <div class="border-ganda">
            <div class="border-thick"></div>
            <div class="border-thin"></div>
        </div>
        <div class="content">
            <div class="doc-title">SURAT PERNYATAAN / DOKUMEN RESMI</div>
            <div class="doc-number">Nomor: B-...../SPPG/...../2026</div>
            <p>Yang bertanda tangan di bawah ini:</p>
            <table style="width: 100%; border-collapse: collapse; margin-left: 15px; margin-bottom: 15px;">
                <tr><td style="width: 120px; padding: 3px 0;">Nama</td><td style="padding: 3px 0;">: ..............................................................</td></tr>
                <tr><td style="padding: 3px 0;">Jabatan</td><td style="padding: 3px 0;">: Kepala Satuan Pelayanan Program Gizi</td></tr>
                <tr><td style="padding: 3px 0;">Unit Kerja</td><td style="padding: 3px 0;">: {$namaUnitEsc}</td></tr>
            </table>
            <p style="text-align: justify;">Menyatakan dengan sesungguhnya bahwa naskah dinas ini dibuat sesuai dengan ketentuan tata naskah dinas dan petunjuk teknis Badan Gizi Nasional (BGN).</p>
            <div style="margin-top: 50px; float: right; width: 250px; text-align: center;">
                <div>{$kabupatenEsc}, {$dateNow}</div>
                <div style="font-weight: bold; margin-bottom: 60px;">Kepala {$namaUnitEsc}</div>
                <div style="font-weight: bold; text-decoration: underline;">( .................................................... )</div>
                <div>NIP. ....................................................</div>
            </div>
        </div>
    </div>
</body>
</html>
HTML;
    }
}
