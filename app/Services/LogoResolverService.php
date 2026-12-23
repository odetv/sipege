<?php

namespace App\Services;

use App\Models\SettingKopDokumen;
use App\Models\TenantFile;
use App\Models\UnitSppg;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class LogoResolverService
{
    public const SLOT_KOP_KIRI = 'kop_kiri';
    public const SLOT_KOP_KANAN = 'kop_kanan';
    public const SLOT_LABEL_1 = 'label_template_1';
    public const SLOT_LABEL_2 = 'label_template_2';
    public const SLOT_WEB_LOGO = 'web_logo';

    public const SLOTS = [
        self::SLOT_KOP_KIRI => [
            'key' => self::SLOT_KOP_KIRI,
            'label' => 'Logo Kiri Kop Surat (BGN / Utama)',
            'short_label' => 'Kop Kiri / BGN',
            'description' => 'Wajib untuk ekspor Kop Surat PDF/Word/Excel, Sampul Laporan Mingguan, Survei Harga, Penerimaan, Kwitansi, RAB, Residu, Distribusi, & Keamanan.',
            'default_filename' => 'BGN_LOGO_MAIN.png',
            'required_for_export' => true,
        ],
        self::SLOT_KOP_KANAN => [
            'key' => self::SLOT_KOP_KANAN,
            'label' => 'Logo Kanan Kop Surat (Yayasan / Mitra)',
            'short_label' => 'Kop Kanan / Yayasan',
            'description' => 'Wajib untuk ekspor dokumen ber-kop ganda: Penerimaan PDF, Work Order, PO, Daftar Menu, Gaji/Bonus Petugas, Distribusi, RAB, Residu, Insentif, & Keamanan.',
            'default_filename' => 'Logo_Yayasan.png',
            'required_for_export' => true,
        ],
        self::SLOT_LABEL_1 => [
            'key' => self::SLOT_LABEL_1,
            'label' => 'Logo Label Kemasan (Template 1)',
            'short_label' => 'Label Template 1',
            'description' => 'Wajib untuk cetak tampilan web & ekspor PDF Label Kemasan Makanan Template 1.',
            'default_filename' => 'BGN_LOGOTYPE_MAIN.png',
            'required_for_export' => true,
        ],
        self::SLOT_LABEL_2 => [
            'key' => self::SLOT_LABEL_2,
            'label' => 'Logo Label Kemasan (Template 2)',
            'short_label' => 'Label Template 2',
            'description' => 'Wajib untuk cetak tampilan web & ekspor PDF Label Kemasan Makanan Template 2.',
            'default_filename' => 'label_bgn_logo_template2.png',
            'required_for_export' => true,
        ],
        self::SLOT_WEB_LOGO => [
            'key' => self::SLOT_WEB_LOGO,
            'label' => 'Logo Tampilan Web (Sidebar & Footer)',
            'short_label' => 'Logo Web Aplikasi',
            'description' => 'Ditampilkan pada Sidebar navigasi dan Footer aplikasi web untuk Unit SPPG ini.',
            'default_filename' => 'BGN_LOGO_MAIN.png',
            'required_for_export' => false,
        ],
    ];

    /**
     * Kembalikan metadata daftar slot penandaan logo untuk UI.
     */
    public static function getSlotsMeta(): array
    {
        return array_values(self::SLOTS);
    }

    /**
     * Daftar kunci slot valid.
     */
    public static function validSlotKeys(): array
    {
        return array_keys(self::SLOTS);
    }

    /**
     * Resolve seluruh slot logo untuk Unit SPPG tertentu dengan urutan ketat:
     * 1. Berkas Pribadi (private) milik Unit SPPG yang dipilih/ditandai untuk slot tersebut
     * 2. Jika tidak ada -> Berkas Publik (public milik unit atau Publik Global public/images/logo) yang dipilih pada slot tersebut
     * 3. Jika belum diisi sama sekali -> is_filled = false (menahan ekspor dokumen terkait dengan peringatan wajib diisi)
     *
     * @return array<string, array<string, mixed>>
     */
    public static function resolveAllForUnit(?int $unitSppgId): array
    {
        if (!$unitSppgId) {
            return self::resolveUnconfiguredDefaults();
        }

        if (!app()->runningUnitTests()) {
            return Cache::remember("inertia_v1_logos_{$unitSppgId}", 300, fn () => self::computeAllForUnit($unitSppgId));
        }

        return self::computeAllForUnit($unitSppgId);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function computeAllForUnit(int $unitSppgId): array
    {
        StorageConfigService::applyConfig();

        $kopConfig = SettingKopDokumen::query()
            ->where('unit_sppg_id', $unitSppgId)
            ->where('is_aktif', true)
            ->first();

        $extra = is_array($kopConfig?->extra_attributes) ? $kopConfig->extra_attributes : [];
        $slotSelections = is_array($extra['logo_slots'] ?? null) ? $extra['logo_slots'] : [];

        $unitLogos = TenantFile::query()
            ->where('unit_sppg_id', $unitSppgId)
            ->where('category', 'aset_logo')
            ->latest()
            ->get();

        $byUuid = $unitLogos->keyBy('uuid');
        $resolved = [];

        foreach (self::SLOTS as $slotKey => $meta) {
            $slotConfig = is_array($slotSelections[$slotKey] ?? null) ? $slotSelections[$slotKey] : [];
            $resolved[$slotKey] = self::resolveSingleSlot(
                $slotKey,
                $meta,
                $slotConfig,
                $kopConfig,
                $unitLogos,
                $byUuid
            );
        }

        return $resolved;
    }

    /**
     * Resolve 1 slot spesifik untuk Unit SPPG.
     */
    public static function resolveSlot(?int $unitSppgId, string $slotKey): array
    {
        if (!isset(self::SLOTS[$slotKey])) {
            $slotKey = self::SLOT_KOP_KIRI;
        }

        $all = self::resolveAllForUnit($unitSppgId);
        return $all[$slotKey] ?? self::buildUnconfiguredEntry($slotKey, self::SLOTS[$slotKey]);
    }

    /**
     * Resolve default Publik untuk mode pratinjau tanpa tenant.
     */
    public static function resolveGlobalDefaults(): array
    {
        $resolved = [];
        foreach (self::SLOTS as $slotKey => $meta) {
            $resolved[$slotKey] = self::buildGlobalEntry($slotKey, $meta, null, false);
        }
        return $resolved;
    }

    /**
     * Resolve status belum diisi untuk semua slot.
     */
    public static function resolveUnconfiguredDefaults(): array
    {
        $resolved = [];
        foreach (self::SLOTS as $slotKey => $meta) {
            if ($slotKey === self::SLOT_WEB_LOGO) {
                $resolved[$slotKey] = self::buildGlobalEntry($slotKey, $meta, 'BGN_LOGO_MAIN.png', false);
            } else {
                $resolved[$slotKey] = self::buildUnconfiguredEntry($slotKey, $meta);
            }
        }
        return $resolved;
    }

    /**
     * Tetapkan logo tertentu (berkas unit Pribadi atau logo Publik Global) ke sebuah slot.
     */
    public static function assignSlot(
        UnitSppg $unit,
        string $slotKey,
        ?string $fileUuid = null,
        ?string $globalFilename = null
    ): SettingKopDokumen {
        if (!isset(self::SLOTS[$slotKey])) {
            throw new \InvalidArgumentException('Slot pemakaian logo tidak valid.');
        }

        $config = SettingKopDokumen::getActiveConfig($unit->id);
        $extra = is_array($config->extra_attributes) ? $config->extra_attributes : [];
        $logoSlots = is_array($extra['logo_slots'] ?? null) ? $extra['logo_slots'] : [];

        $unitLogoFiles = TenantFile::query()
            ->where('unit_sppg_id', $unit->id)
            ->where('category', 'aset_logo')
            ->get();

        $assignedFile = null;

        if ($fileUuid) {
            $assignedFile = $unitLogoFiles->firstWhere('uuid', $fileUuid);
            if (!$assignedFile) {
                throw new \RuntimeException('Berkas logo milik unit tidak ditemukan.');
            }
        }

        foreach ($unitLogoFiles as $tf) {
            $meta = is_array($tf->metadata) ? $tf->metadata : [];
            $slots = array_values(array_unique(array_filter((array) ($meta['usage_slots'] ?? []))));
            $changed = false;

            if ($assignedFile && $tf->id === $assignedFile->id) {
                if (!in_array($slotKey, $slots, true)) {
                    $slots[] = $slotKey;
                    $changed = true;
                }
            } else {
                if (in_array($slotKey, $slots, true)) {
                    $slots = array_values(array_diff($slots, [$slotKey]));
                    $changed = true;
                }
            }

            if ($changed) {
                $meta['usage_slots'] = $slots;
                if ($assignedFile && $tf->id === $assignedFile->id) {
                    $meta['usage_slot'] = $slotKey;
                } elseif (($meta['usage_slot'] ?? null) === $slotKey) {
                    $meta['usage_slot'] = $slots[0] ?? null;
                }
                $tf->metadata = $meta;
                $tf->save();
            }
        }

        if ($assignedFile) {
            $logoSlots[$slotKey] = [
                'file_uuid' => $assignedFile->uuid,
                'global_filename' => null,
            ];
            $targetUrl = $assignedFile->visibility === 'public'
                ? route('aset-digital.public-stream', $assignedFile->uuid)
                : $assignedFile->stream_url;
        } elseif ($globalFilename) {
            $safeName = basename($globalFilename);
            $globalPath = public_path('images/logo/' . $safeName);
            if (!is_file($globalPath)) {
                throw new \RuntimeException('Berkas logo publik global tidak ditemukan.');
            }
            $logoSlots[$slotKey] = [
                'file_uuid' => null,
                'global_filename' => $safeName,
            ];
            $targetUrl = '/images/logo/' . rawurlencode($safeName);
        } else {
            unset($logoSlots[$slotKey]);
            $defaultFilename = self::SLOTS[$slotKey]['default_filename'];
            $targetUrl = '/images/logo/' . rawurlencode($defaultFilename);
        }

        $extra['logo_slots'] = $logoSlots;
        $config->extra_attributes = $extra;

        if ($slotKey === self::SLOT_KOP_KIRI) {
            $config->logo_kiri_url = $targetUrl;
        } elseif ($slotKey === self::SLOT_KOP_KANAN) {
            $config->logo_kanan_url = $targetUrl;
        }

        $config->save();

        return $config;
    }

    /**
     * Kosongkan kembali pilihan slot (menjadi status Wajib Diisi / belum dipilih).
     */
    public static function resetSlot(UnitSppg $unit, string $slotKey): SettingKopDokumen
    {
        return self::assignSlot($unit, $slotKey, null, null);
    }

    /**
     * Sinkronkan metadata usage_slots pada TenantFile (dan mapping SettingKopDokumen) saat upload/edit/hapus.
     *
     * @param array<int, string> $slots
     */
    public static function syncFileUsageSlots(TenantFile $file, array $slots): TenantFile
    {
        $validSlots = array_values(array_unique(array_filter(
            $slots,
            fn ($s) => is_string($s) && isset(self::SLOTS[$s])
        )));

        $meta = is_array($file->metadata) ? $file->metadata : [];
        $oldSlots = array_values(array_unique(array_filter((array) ($meta['usage_slots'] ?? []))));
        $meta['usage_slots'] = $validSlots;
        $meta['usage_slot'] = $validSlots[0] ?? null;
        $file->metadata = $meta;
        $file->save();

        $unit = $file->unit_sppg_id ? UnitSppg::find($file->unit_sppg_id) : null;
        if (!$unit) {
            return $file;
        }

        foreach ($validSlots as $slotKey) {
            self::assignSlot($unit, $slotKey, $file->uuid, null);
        }

        $removedSlots = array_diff($oldSlots, $validSlots);
        if (!empty($removedSlots)) {
            $config = SettingKopDokumen::query()
                ->where('unit_sppg_id', $unit->id)
                ->where('is_aktif', true)
                ->first();

            if ($config) {
                $extra = is_array($config->extra_attributes) ? $config->extra_attributes : [];
                $logoSlots = is_array($extra['logo_slots'] ?? null) ? $extra['logo_slots'] : [];
                $changed = false;

                foreach ($removedSlots as $rmSlot) {
                    if (($logoSlots[$rmSlot]['file_uuid'] ?? null) === $file->uuid) {
                        unset($logoSlots[$rmSlot]);
                        $changed = true;
                        $defaultUrl = '/images/logo/' . rawurlencode(self::SLOTS[$rmSlot]['default_filename']);
                        if ($rmSlot === self::SLOT_KOP_KIRI) {
                            $config->logo_kiri_url = $defaultUrl;
                        } elseif ($rmSlot === self::SLOT_KOP_KANAN) {
                            $config->logo_kanan_url = $defaultUrl;
                        }
                    }
                }

                if ($changed) {
                    $extra['logo_slots'] = $logoSlots;
                    $config->extra_attributes = $extra;
                    $config->save();
                }
            }
        }

        return $file;
    }

    private static function resolveSingleSlot(
        string $slotKey,
        array $meta,
        array $slotConfig,
        ?SettingKopDokumen $kopConfig,
        $unitLogos,
        $byUuid
    ): array {
        $selectedUuid = $slotConfig['file_uuid'] ?? null;
        $explicitUrl = match ($slotKey) {
            self::SLOT_KOP_KIRI => $kopConfig?->logo_kiri_url,
            self::SLOT_KOP_KANAN => $kopConfig?->logo_kanan_url,
            default => null,
        };

        // ── LANGKAH 1: CEK BERKAS PRIBADI MILIK UNIT SPPG TERLEBIH DAHULU ──────
        if ($selectedUuid && $byUuid->has($selectedUuid)) {
            $candidate = $byUuid->get($selectedUuid);
            if ($candidate->visibility === 'private' && self::physicalFileExists($candidate)) {
                return self::formatTenantEntry($slotKey, $meta, $candidate, 'private_tenant');
            }
        }

        if ($explicitUrl && preg_match('#/files/([0-9a-fA-F-]{36})/(?:stream|download)#', $explicitUrl, $m)) {
            $candidate = $byUuid->get($m[1]);
            if ($candidate && $candidate->visibility === 'private' && self::physicalFileExists($candidate)) {
                return self::formatTenantEntry($slotKey, $meta, $candidate, 'private_tenant');
            }
        }

        $taggedPrivate = $unitLogos->first(function (TenantFile $tf) use ($slotKey) {
            if ($tf->visibility !== 'private') {
                return false;
            }
            $m = is_array($tf->metadata) ? $tf->metadata : [];
            $slots = (array) ($m['usage_slots'] ?? []);
            return in_array($slotKey, $slots, true) || ($m['usage_slot'] ?? null) === $slotKey;
        });

        if ($taggedPrivate && self::physicalFileExists($taggedPrivate)) {
            return self::formatTenantEntry($slotKey, $meta, $taggedPrivate, 'private_tenant');
        }

        // ── LANGKAH 2: JIKA TIDAK ADA PRIBADI, CEK BERKAS PUBLIK YANG DIPILIH ──
        if ($selectedUuid && $byUuid->has($selectedUuid)) {
            $candidate = $byUuid->get($selectedUuid);
            if ($candidate->visibility === 'public' && self::physicalFileExists($candidate)) {
                return self::formatTenantEntry($slotKey, $meta, $candidate, 'public_tenant');
            }
        }

        if ($explicitUrl && preg_match('#/(?:files|aset-digital/public)/([0-9a-fA-F-]{36})#', $explicitUrl, $m)) {
            $candidate = $byUuid->get($m[1]);
            if ($candidate && $candidate->visibility === 'public' && self::physicalFileExists($candidate)) {
                return self::formatTenantEntry($slotKey, $meta, $candidate, 'public_tenant');
            }
        }

        $taggedPublic = $unitLogos->first(function (TenantFile $tf) use ($slotKey) {
            if ($tf->visibility !== 'public') {
                return false;
            }
            $m = is_array($tf->metadata) ? $tf->metadata : [];
            $slots = (array) ($m['usage_slots'] ?? []);
            return in_array($slotKey, $slots, true) || ($m['usage_slot'] ?? null) === $slotKey;
        });

        if ($taggedPublic && self::physicalFileExists($taggedPublic)) {
            return self::formatTenantEntry($slotKey, $meta, $taggedPublic, 'public_tenant');
        }

        // Pilihan eksplisit Logo Publik Global di extra_attributes['logo_slots'][$slotKey]
        $chosenGlobalName = $slotConfig['global_filename'] ?? null;
        if ($chosenGlobalName && is_file(public_path('images/logo/' . basename($chosenGlobalName)))) {
            return self::buildGlobalEntry($slotKey, $meta, basename($chosenGlobalName), true);
        }

        // ── LANGKAH 3: SLOT WEB OTOMATIS DEFAULT BGN_LOGO_MAIN.png (PUBLIK); SLOT EKSPOR KOSONG (PLACEHOLDER) ──
        if ($slotKey === self::SLOT_WEB_LOGO) {
            return self::buildGlobalEntry($slotKey, $meta, 'BGN_LOGO_MAIN.png', false);
        }

        return self::buildUnconfiguredEntry($slotKey, $meta);
    }

    private static function physicalFileExists(TenantFile $file): bool
    {
        try {
            return Storage::disk($file->disk)->exists($file->path);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function formatTenantEntry(string $slotKey, array $meta, TenantFile $file, string $source): array
    {
        $tfMeta = is_array($file->metadata) ? $file->metadata : [];
        $customTitle = trim((string) ($tfMeta['title'] ?? ''));
        $isPublic = $file->visibility === 'public';
        $url = $isPublic
            ? route('aset-digital.public-stream', $file->uuid)
            : $file->stream_url;
        $previewFallback = '/images/logo/' . rawurlencode($meta['default_filename']);

        return [
            'slot' => $slotKey,
            'label' => $meta['label'],
            'short_label' => $meta['short_label'],
            'description' => $meta['description'],
            'required_for_export' => (bool) ($meta['required_for_export'] ?? true),
            'is_filled' => true,
            'source' => $source,
            'source_label' => $isPublic ? 'Publik (Unit SPPG)' : 'Pribadi (Unit SPPG)',
            'visibility' => $file->visibility,
            'is_public' => $isPublic,
            'is_custom' => true,
            'file_uuid' => $file->uuid,
            'global_filename' => null,
            'title' => $customTitle !== '' ? $customTitle : pathinfo($file->original_name, PATHINFO_FILENAME),
            'filename' => $file->original_name,
            'extension' => strtoupper((string) $file->extension),
            'url' => $url,
            'preview_url' => $url,
            'fallback_url' => $previewFallback,
        ];
    }

    private static function buildGlobalEntry(
        string $slotKey,
        array $meta,
        ?string $overrideFilename = null,
        bool $isExplicitGlobal = false
    ): array {
        $filename = $overrideFilename ?: $meta['default_filename'];
        $url = '/images/logo/' . rawurlencode($filename);

        return [
            'slot' => $slotKey,
            'label' => $meta['label'],
            'short_label' => $meta['short_label'],
            'description' => $meta['description'],
            'required_for_export' => (bool) ($meta['required_for_export'] ?? true),
            'is_filled' => true,
            'source' => 'public_global',
            'source_label' => $isExplicitGlobal ? 'Terisi • Publik Global' : 'Publik Global',
            'visibility' => 'public',
            'is_public' => true,
            'is_custom' => $isExplicitGlobal,
            'file_uuid' => null,
            'global_filename' => $filename,
            'title' => str_replace(['_', '-'], ' ', pathinfo($filename, PATHINFO_FILENAME)),
            'filename' => $filename,
            'extension' => strtoupper(pathinfo($filename, PATHINFO_EXTENSION) ?: 'PNG'),
            'url' => $url,
            'preview_url' => $url,
            'fallback_url' => '/images/logo/' . rawurlencode($meta['default_filename']),
        ];
    }

    private static function buildUnconfiguredEntry(string $slotKey, array $meta): array
    {
        return [
            'slot' => $slotKey,
            'label' => $meta['label'],
            'short_label' => $meta['short_label'],
            'description' => $meta['description'],
            'required_for_export' => (bool) ($meta['required_for_export'] ?? true),
            'is_filled' => false,
            'source' => 'unconfigured',
            'source_label' => 'Belum Diisi',
            'visibility' => null,
            'is_public' => false,
            'is_custom' => false,
            'file_uuid' => null,
            'global_filename' => null,
            'title' => 'Belum Dipilih / Diunggah',
            'filename' => 'Placeholder (Kosong)',
            'extension' => '-',
            'url' => null,
            'preview_url' => null,
            'fallback_url' => null,
        ];
    }
}
