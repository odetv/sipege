<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PaketLanggananService
{
    public const CATEGORY = 'paket_langganan';
    public const CACHE_KEY = 'sipege.paket_langganan.config.v1';

    /**
     * Kembalikan konfigurasi bawaan seluruh paket langganan & rekening transfer.
     */
    public static function getDefaults(): array
    {
        $base = User::DAFTAR_PAKET;

        $pakets = [
            User::PAKET_FREE => [
                'kode' => User::PAKET_FREE,
                'nama' => $base[User::PAKET_FREE]['nama'] ?? 'Paket Free',
                'badge' => $base[User::PAKET_FREE]['badge'] ?? 'Trial 3 Hari',
                'is_free' => true,
                'is_active' => true,
                'is_popular' => false,
                'trial_days' => 3,
                'harga_bulanan' => 0,
                'harga_tahunan' => 0,
                'keterangan' => $base[User::PAKET_FREE]['keterangan'] ?? 'Akses uji coba gratis 3 hari operasional (Bila disetujui admin).',
                'fitur' => [
                    'Akses penuh fitur operasional SPPG selama masa uji coba',
                    'Berlaku satu kali per akun terdaftar',
                    'Aktivasi diproses setelah disetujui Administrator',
                ],
            ],
            User::PAKET_BASIC => [
                'kode' => User::PAKET_BASIC,
                'nama' => $base[User::PAKET_BASIC]['nama'] ?? 'Paket Basic',
                'badge' => $base[User::PAKET_BASIC]['badge'] ?? '100rb / bln',
                'is_free' => false,
                'is_active' => true,
                'is_popular' => false,
                'trial_days' => 0,
                'harga_bulanan' => (int) ($base[User::PAKET_BASIC]['harga_bulanan'] ?? 100000),
                'harga_tahunan' => (int) ($base[User::PAKET_BASIC]['harga_tahunan'] ?? 1000000),
                'keterangan' => $base[User::PAKET_BASIC]['keterangan'] ?? 'Akses Standar Operasional SPPG, Perencanaan Menu & Distribusi.',
                'fitur' => [
                    'Dashboard & Data Master Unit SPPG',
                    'Perencanaan Menu Harian & Work Order',
                    'Pencatatan Penerimaan & Cetak Label Makanan',
                ],
            ],
            User::PAKET_STANDART => [
                'kode' => User::PAKET_STANDART,
                'nama' => $base[User::PAKET_STANDART]['nama'] ?? 'Paket Standart',
                'badge' => $base[User::PAKET_STANDART]['badge'] ?? '200rb / bln',
                'is_free' => false,
                'is_active' => true,
                'is_popular' => true,
                'trial_days' => 0,
                'harga_bulanan' => (int) ($base[User::PAKET_STANDART]['harga_bulanan'] ?? 200000),
                'harga_tahunan' => (int) ($base[User::PAKET_STANDART]['harga_tahunan'] ?? 2000000),
                'keterangan' => $base[User::PAKET_STANDART]['keterangan'] ?? 'Akses Lengkap SPPG, Manajemen Petugas & Kelompok Penerima Manfaat.',
                'fitur' => [
                    'Seluruh fitur operasional pada Paket Basic',
                    'Manajemen Petugas, Presensi & Pembayaran Gaji',
                    'Rekapitulasi Distribusi & Insentif Penerima Manfaat',
                ],
            ],
            User::PAKET_PRO => [
                'kode' => User::PAKET_PRO,
                'nama' => $base[User::PAKET_PRO]['nama'] ?? 'Paket Pro',
                'badge' => $base[User::PAKET_PRO]['badge'] ?? '350rb / bln',
                'is_free' => false,
                'is_active' => true,
                'is_popular' => false,
                'trial_days' => 0,
                'harga_bulanan' => (int) ($base[User::PAKET_PRO]['harga_bulanan'] ?? 350000),
                'harga_tahunan' => (int) ($base[User::PAKET_PRO]['harga_tahunan'] ?? 3500000),
                'keterangan' => $base[User::PAKET_PRO]['keterangan'] ?? 'Akses Prioritas Unlimited, Analisis AI Residu Makanan, dan Export Dokumen Lengkap.',
                'fitur' => [
                    'Seluruh fitur Manajemen & Keuangan Paket Standart',
                    'Analisis Residu Berbasis AI & Pemantauan Keamanan',
                    'Ekspor Dokumen Resmi PDF, Excel & Word Lengkap',
                ],
            ],
        ];

        $rekening = [
            [
                'bank' => 'BCA',
                'nomor' => '8270958258',
                'atas_nama' => 'I Gede Gelgel Abdiutama',
                'is_active' => true,
            ],
        ];

        return [
            'pakets' => $pakets,
            'rekening' => $rekening,
            'updated_at' => null,
        ];
    }

    /**
     * Ambil konfigurasi paket & rekening aktif (ter-cache dengan fallback aman ke default).
     */
    public static function getConfig(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, now()->addHours(6), function () {
                return self::loadNormalizedFromDatabase();
            });
        } catch (\Throwable) {
            return self::getDefaults();
        }
    }

    /**
     * Muat konfigurasi dari tabel pengaturan_layanans dan gabungkan dengan skema default.
     */
    protected static function loadNormalizedFromDatabase(): array
    {
        $defaults = self::getDefaults();

        try {
            if (!Schema::hasTable('pengaturan_layanans')) {
                return $defaults;
            }

            $record = PengaturanLayanan::where('kategori', self::CATEGORY)->first();
            if (!$record || !is_array($record->konfigurasi)) {
                return $defaults;
            }

            $stored = $record->konfigurasi;
            $pakets = self::normalizePakets($stored['pakets'] ?? [], $defaults['pakets']);
            $rekening = self::normalizeRekening($stored['rekening'] ?? [], $defaults['rekening']);

            return [
                'pakets' => $pakets,
                'rekening' => $rekening,
                'updated_at' => $record->updated_at ? $record->updated_at->format('d M Y, H:i') : null,
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * Ambil daftar paket siap konsumsi untuk frontend/controller.
     */
    public static function getDaftarPaket(bool $onlyActive = false): array
    {
        $pakets = self::getConfig()['pakets'] ?? self::getDefaults()['pakets'];

        if (!$onlyActive) {
            return $pakets;
        }

        return array_filter($pakets, fn (array $p) => (bool) ($p['is_active'] ?? true));
    }

    /**
     * Ambil daftar rekening tujuan transfer aktif.
     */
    public static function getRekening(bool $onlyActive = true): array
    {
        $list = self::getConfig()['rekening'] ?? self::getDefaults()['rekening'];

        if ($onlyActive) {
            $active = array_values(array_filter($list, fn (array $r) => (bool) ($r['is_active'] ?? true)));
            if (!empty($active)) {
                return $active;
            }
        }

        return $list;
    }

    /**
     * Ambil jumlah hari masa uji coba paket Free.
     */
    public static function getTrialDays(): int
    {
        $pakets = self::getDaftarPaket(false);
        $days = (int) ($pakets[User::PAKET_FREE]['trial_days'] ?? 3);

        return max(1, min(30, $days));
    }

    /**
     * Simpan konfigurasi paket langganan dan rekening ke database serta bersihkan cache.
     */
    public static function saveConfig(array $payload): array
    {
        $defaults = self::getDefaults();
        $pakets = self::normalizePakets($payload['pakets'] ?? [], $defaults['pakets']);
        $rekening = self::normalizeRekening($payload['rekening'] ?? [], $defaults['rekening']);

        $normalized = [
            'pakets' => $pakets,
            'rekening' => $rekening,
        ];

        $record = PengaturanLayanan::updateOrCreate(
            ['kategori' => self::CATEGORY],
            [
                'driver' => 'system',
                'konfigurasi' => $normalized,
                'is_active' => true,
                'status_koneksi' => 'terhubung',
                'last_tested_at' => now(),
                'pesan_koneksi' => 'Konfigurasi paket langganan dan rekening tujuan aktif.',
            ],
        );

        Cache::forget(self::CACHE_KEY);

        return [
            'pakets' => $pakets,
            'rekening' => $rekening,
            'updated_at' => $record->updated_at ? $record->updated_at->format('d M Y, H:i') : null,
        ];
    }

    /**
     * Kembalikan konfigurasi paket langganan ke pengaturan bawaan.
     */
    public static function resetToDefault(): array
    {
        $defaults = self::getDefaults();

        return self::saveConfig([
            'pakets' => $defaults['pakets'],
            'rekening' => $defaults['rekening'],
        ]);
    }

    /**
     * Normalisasi seluruh atribut 4 paket agar konsisten dengan kontrak controller & UI.
     */
    protected static function normalizePakets(array $incoming, array $defaults): array
    {
        $result = [];

        foreach ([User::PAKET_FREE, User::PAKET_BASIC, User::PAKET_STANDART, User::PAKET_PRO] as $kode) {
            $def = $defaults[$kode];
            $src = is_array($incoming[$kode] ?? null) ? $incoming[$kode] : [];
            $isFree = $kode === User::PAKET_FREE;

            $hargaBulanan = $isFree ? 0 : max(0, (int) ($src['harga_bulanan'] ?? $def['harga_bulanan']));
            $hargaTahunan = $isFree ? 0 : max(0, (int) ($src['harga_tahunan'] ?? $def['harga_tahunan']));
            $trialDays = $isFree ? max(1, min(30, (int) ($src['trial_days'] ?? $def['trial_days'] ?? 3))) : 0;

            $nama = trim((string) ($src['nama'] ?? $def['nama']));
            if ($nama === '') {
                $nama = $def['nama'];
            }

            $badge = trim((string) ($src['badge'] ?? ''));
            if ($badge === '') {
                $badge = $isFree
                    ? "Trial {$trialDays} Hari"
                    : self::formatCompactPriceBadge($hargaBulanan);
            }

            $keterangan = trim((string) ($src['keterangan'] ?? $def['keterangan']));
            if ($keterangan === '') {
                $keterangan = $def['keterangan'];
            }

            $rawFitur = is_array($src['fitur'] ?? null) ? $src['fitur'] : ($def['fitur'] ?? []);
            $fitur = array_values(array_filter(
                array_map(fn ($item) => trim((string) $item), $rawFitur),
                fn (string $item) => $item !== '',
            ));
            if (empty($fitur)) {
                $fitur = $def['fitur'] ?? [];
            }

            $result[$kode] = [
                'kode' => $kode,
                'nama' => $nama,
                'badge' => $badge,
                'is_free' => $isFree,
                'is_active' => array_key_exists('is_active', $src) ? (bool) $src['is_active'] : (bool) $def['is_active'],
                'is_popular' => $isFree ? false : (array_key_exists('is_popular', $src) ? (bool) $src['is_popular'] : (bool) $def['is_popular']),
                'trial_days' => $trialDays,
                'harga_bulanan' => $hargaBulanan,
                'harga_tahunan' => $hargaTahunan,
                'durasi_label' => $isFree
                    ? "Free {$trialDays} Hari (Bila Disetujui)"
                    : self::formatCompactPriceBadge($hargaBulanan, 'bulan'),
                'keterangan' => $keterangan,
                'fitur' => array_slice($fitur, 0, 8),
            ];
        }

        // Pastikan minimal satu paket berbayar tetap aktif agar pengguna tidak buntu
        $hasActivePaid = false;
        foreach ([User::PAKET_BASIC, User::PAKET_STANDART, User::PAKET_PRO] as $paidKode) {
            if (!empty($result[$paidKode]['is_active'])) {
                $hasActivePaid = true;
                break;
            }
        }
        if (!$hasActivePaid) {
            $result[User::PAKET_BASIC]['is_active'] = true;
        }

        return $result;
    }

    /**
     * Normalisasi daftar rekening tujuan transfer.
     */
    protected static function normalizeRekening(array $incoming, array $defaults): array
    {
        $clean = [];
        foreach ($incoming as $row) {
            if (!is_array($row)) {
                continue;
            }
            $bank = strtoupper(trim((string) ($row['bank'] ?? '')));
            $nomor = preg_replace('/\s+/', '', trim((string) ($row['nomor'] ?? '')));
            $atasNama = trim((string) ($row['atas_nama'] ?? ''));
            if ($bank === '' || $nomor === '' || $atasNama === '') {
                continue;
            }
            $clean[] = [
                'bank' => mb_substr($bank, 0, 30),
                'nomor' => mb_substr($nomor, 0, 40),
                'atas_nama' => mb_substr($atasNama, 0, 100),
                'is_active' => array_key_exists('is_active', $row) ? (bool) $row['is_active'] : true,
            ];
        }

        if (empty($clean)) {
            return $defaults;
        }

        return array_slice($clean, 0, 5);
    }

    /**
     * Format ringkas tarif bulanan untuk badge, mis. "100rb / bln" atau "1,2jt / bln".
     */
    public static function formatCompactPriceBadge(int|float $amount, string $suffix = 'bln'): string
    {
        $val = (float) $amount;
        if ($val <= 0) {
            return 'Gratis';
        }
        if ($val >= 1000000) {
            $jt = rtrim(rtrim(number_format($val / 1000000, 1, ',', ''), '0'), ',');
            return "{$jt}jt / {$suffix}";
        }
        if ($val >= 1000) {
            $rb = rtrim(rtrim(number_format($val / 1000, 1, ',', ''), '0'), ',');
            return "{$rb}rb / {$suffix}";
        }

        return 'Rp ' . number_format($val, 0, ',', '.') . " / {$suffix}";
    }
}
