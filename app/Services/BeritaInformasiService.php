<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use Carbon\Carbon;
use Illuminate\Support\Str;

class BeritaInformasiService
{
    public const KATEGORI = 'berita_informasi';
    public const WITA_TIMEZONE = 'Asia/Makassar';

    public const KATEGORI_LIST = [
        'Pengumuman',
        'Pembaruan Sistem',
        'Panduan',
        'Peringatan',
        'Berita',
    ];

    /**
     * Ambil seluruh konfigurasi Berita & Informasi dari PengaturanLayanan.
     *
     * @return array{is_modal_enabled: bool, modal_title: string, show_once_per_session: bool, items: array<int, array<string, mixed>>, updated_at: ?string}
     */
    public static function getConfig(): array
    {
        $defaults = [
            'is_modal_enabled' => false,
            'modal_title' => 'Informasi & Berita Terkini',
            'show_once_per_session' => false,
            'items' => [],
            'updated_at' => null,
        ];

        try {
            $record = PengaturanLayanan::getKategori(self::KATEGORI);
            if (!$record || !is_array($record->konfigurasi)) {
                return $defaults;
            }

            $cfg = $record->konfigurasi;
            $items = is_array($cfg['items'] ?? null) ? $cfg['items'] : [];

            return [
                'is_modal_enabled' => (bool) ($cfg['is_modal_enabled'] ?? false),
                'modal_title' => trim((string) ($cfg['modal_title'] ?? '')) ?: $defaults['modal_title'],
                'show_once_per_session' => (bool) ($cfg['show_once_per_session'] ?? false),
                'items' => self::sortItems(array_values(array_map([self::class, 'normalizeItem'], $items))),
                'updated_at' => $cfg['updated_at'] ?? null,
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * Simpan konfigurasi lengkap ke PengaturanLayanan.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public static function saveConfig(array $config): array
    {
        $nowWita = Carbon::now(self::WITA_TIMEZONE)->format('Y-m-d H:i:s') . ' WITA';
        $payload = [
            'is_modal_enabled' => (bool) ($config['is_modal_enabled'] ?? false),
            'modal_title' => trim((string) ($config['modal_title'] ?? '')) ?: 'Informasi & Berita Terkini',
            'show_once_per_session' => (bool) ($config['show_once_per_session'] ?? false),
            'items' => self::sortItems(array_values(array_map(
                [self::class, 'normalizeItem'],
                is_array($config['items'] ?? null) ? $config['items'] : []
            ))),
            'updated_at' => $nowWita,
        ];

        PengaturanLayanan::updateOrCreate(
            ['kategori' => self::KATEGORI],
            [
                'driver' => 'json',
                'konfigurasi' => $payload,
                'is_active' => true,
                'status_koneksi' => 'terhubung',
                'pesan_koneksi' => 'Konfigurasi Berita & Informasi tersimpan.',
            ]
        );

        PengaturanLayanan::forgetKategoriCache(self::KATEGORI);

        return $payload;
    }

    /**
     * Ambil payload Berita & Informasi aktif untuk ditampilkan di Modal halaman awal (/).
     * Hanya aktif jika Superadmin mengaktifkan `is_modal_enabled` DAN minimal ada 1 item aktif.
     *
     * @return array{enabled: bool, modal_title: string, show_once_per_session: bool, items: array<int, array<string, mixed>>}
     */
    public static function getActiveForLanding(): array
    {
        $config = self::getConfig();
        if (!$config['is_modal_enabled']) {
            return [
                'enabled' => false,
                'modal_title' => $config['modal_title'],
                'show_once_per_session' => $config['show_once_per_session'],
                'items' => [],
            ];
        }

        $nowWitaCarbon = Carbon::now(self::WITA_TIMEZONE);
        $nowDateTime = $nowWitaCarbon->format('Y-m-d H:i');
        $nowTime = $nowWitaCarbon->format('H:i');

        $activeItems = array_values(array_filter($config['items'], function (array $item) use ($nowDateTime, $nowTime, $nowWitaCarbon): bool {
            if (empty($item['is_active'])) {
                return false;
            }
            $startDate = $item['tanggal_mulai'] ?? null;
            $endDate = $item['tanggal_selesai'] ?? null;
            $startTime = $item['waktu_mulai'] ?? null;
            $endTime = $item['waktu_selesai'] ?? null;

            if (!empty($startDate)) {
                $startDt = $startDate . ' ' . ($startTime ?: '00:00');
                if ($nowDateTime < $startDt) {
                    return false;
                }
            } elseif (!empty($startTime) && $nowTime < $startTime) {
                return false;
            }

            if (!empty($endDate)) {
                $endDt = $endDate . ' ' . ($endTime ?: '23:59');
                if ($nowDateTime > $endDt) {
                    return false;
                }
            } elseif (!empty($endTime) && $nowTime > $endTime) {
                return false;
            }

            return true;
        }));

        return [
            'enabled' => count($activeItems) > 0,
            'modal_title' => $config['modal_title'],
            'show_once_per_session' => $config['show_once_per_session'],
            'items' => $activeItems,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function normalizeItem(array $raw): array
    {
        $nowWita = Carbon::now(self::WITA_TIMEZONE)->format('Y-m-d H:i:s') . ' WITA';
        $kategori = trim((string) ($raw['kategori'] ?? 'Pengumuman'));
        if (!in_array($kategori, self::KATEGORI_LIST, true)) {
            $kategori = 'Pengumuman';
        }

        return [
            'id' => trim((string) ($raw['id'] ?? '')) ?: (string) Str::uuid(),
            'judul' => trim((string) ($raw['judul'] ?? '')),
            'kategori' => $kategori,
            'ringkasan' => trim((string) ($raw['ringkasan'] ?? '')),
            'konten' => trim((string) ($raw['konten'] ?? '')),
            'tautan_label' => trim((string) ($raw['tautan_label'] ?? '')),
            'tautan_url' => trim((string) ($raw['tautan_url'] ?? '')),
            'tanggal_mulai' => !empty($raw['tanggal_mulai']) ? substr((string) $raw['tanggal_mulai'], 0, 10) : null,
            'waktu_mulai' => !empty($raw['waktu_mulai']) ? substr((string) $raw['waktu_mulai'], 0, 5) : null,
            'tanggal_selesai' => !empty($raw['tanggal_selesai']) ? substr((string) $raw['tanggal_selesai'], 0, 10) : null,
            'waktu_selesai' => !empty($raw['waktu_selesai']) ? substr((string) $raw['waktu_selesai'], 0, 5) : null,
            'is_active' => array_key_exists('is_active', $raw) ? (bool) $raw['is_active'] : true,
            'is_pinned' => (bool) ($raw['is_pinned'] ?? false),
            'urutan' => (int) ($raw['urutan'] ?? 0),
            'created_at' => $raw['created_at'] ?? $nowWita,
            'updated_at' => $raw['updated_at'] ?? $nowWita,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function sortItems(array $items): array
    {
        usort($items, function (array $a, array $b): int {
            $pinCmp = ((int) ($b['is_pinned'] ?? false)) <=> ((int) ($a['is_pinned'] ?? false));
            if ($pinCmp !== 0) {
                return $pinCmp;
            }
            $orderCmp = ((int) ($a['urutan'] ?? 0)) <=> ((int) ($b['urutan'] ?? 0));
            if ($orderCmp !== 0) {
                return $orderCmp;
            }
            return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
        });

        return $items;
    }
}
