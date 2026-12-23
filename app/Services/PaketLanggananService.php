<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use App\Models\UnitSppg;
use App\Models\User;
use App\Support\SchemaCache;
use App\Support\WitaDateFormatter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PaketLanggananService
{
    public const CATEGORY = 'paket_langganan';
    public const CACHE_KEY = 'sipege.paket_langganan.config.v2';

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
                'keterangan' => $base[User::PAKET_FREE]['keterangan'] ?? 'Akses uji coba gratis 3 hari seluruh fitur SIPEGE (Bila disetujui admin).',
                'fitur' => [
                    'Akses seluruh modul Utama, Operasional, Laporan, Arsip & Lainnya',
                    'Termasuk Keuangan, Keamanan, Residu, Surat & Cadangkan/Pulihkan',
                    'Berlaku satu kali per akun setelah disetujui Administrator',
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
                'keterangan' => 'Operasional inti SPPG: Data Master, Penerimaan, Gizi, Label Kemasan, Laporan Umum & Petunjuk.',
                'fitur' => [
                    'Dashboard, Data Master lengkap & Penerimaan Barang',
                    'Gizi lengkap, Label Kemasan, Laporan Umum & Petunjuk',
                    'Tidak termasuk Keuangan, Laporan Petugas/PM, Residu, Keamanan & Arsip',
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
                'keterangan' => 'Seluruh fitur Basic ditambah Keuangan, Laporan Petugas & PM, Aset Digital & Cadangkan.',
                'fitur' => [
                    'Seluruh fitur Basic + Keuangan lengkap (RAB, Pembelanjaan, Transaksi)',
                    'Laporan Petugas (Gaji/Bonus), Laporan PM, Aset Digital & Cadangkan',
                    'Tidak termasuk Keamanan, Laporan Residu & Surat',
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
                'keterangan' => 'Akses penuh tanpa batas ke seluruh modul operasional, keamanan, residu, persuratan & arsip.',
                'fitur' => [
                    'Seluruh fitur Paket Standart lengkap',
                    'Keamanan & Patroli, Laporan Residu (AI) & Surat/Disposisi',
                    'Akses penuh seluruh fitur platform SIPEGE',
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
            if (!SchemaCache::hasTable('pengaturan_layanans')) {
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
                'updated_at' => WitaDateFormatter::dateTime($record->updated_at),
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
            'updated_at' => WitaDateFormatter::dateTime($record->updated_at),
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

    /**
     * Hitung periode mulai & berakhir saat aktivasi atau perpanjangan langganan.
     * Bila pengguna masih memiliki masa aktif di masa depan, siklus berbayar
     * melanjutkan dari tanggal berakhir saat ini agar sisa hari tidak hilang.
     */
    public static function computeSubscriptionPeriod(User $user, string $siklus, ?Carbon $referenceNow = null): array
    {
        $now = ($referenceNow ? $referenceNow->copy() : now());
        $trialDays = self::getTrialDays();
        $isTrial = $siklus === User::SIKLUS_TRIAL_3_HARI;

        $isExtendingActive = !$isTrial
            && !$user->isGuest()
            && $user->isPaymentVerified()
            && $user->isSubscriptionActive()
            && $user->tgl_berakhir_langganan !== null
            && $user->tgl_berakhir_langganan->gt($now);

        $anchorAt = $isExtendingActive
            ? $user->tgl_berakhir_langganan->copy()
            : $now->copy();

        $endAt = match ($siklus) {
            User::SIKLUS_TRIAL_3_HARI => $anchorAt->copy()->addDays($trialDays),
            User::SIKLUS_TAHUNAN => $anchorAt->copy()->addYear(),
            default => $anchorAt->copy()->addMonth(),
        };

        $durationDays = max(1, (int) $anchorAt->copy()->startOfDay()->diffInDays($endAt->copy()->startOfDay()));

        return [
            'start_at' => $now,
            'anchor_at' => $anchorAt,
            'end_at' => $endAt,
            'trial_days' => $trialDays,
            'duration_days' => $durationDays,
            'is_akumulasi' => $isExtendingActive,
        ];
    }

    /**
     * Siapkan pratinjau rincian masa berlaku untuk setiap siklus tagihan.
     */
    public static function buildValidityPreviews(User $user, ?Carbon $referenceNow = null): array
    {
        $now = ($referenceNow ? $referenceNow->copy() : now());
        $trialDays = self::getTrialDays();
        $previews = [];

        foreach ([User::SIKLUS_TRIAL_3_HARI, User::SIKLUS_BULANAN, User::SIKLUS_TAHUNAN] as $siklus) {
            $period = self::computeSubscriptionPeriod($user, $siklus, $now);
            $anchorAt = $period['anchor_at'];
            $endAt = $period['end_at'];
            $durationDays = $period['duration_days'];
            $isAkumulasi = $period['is_akumulasi'];

            $durasiLabel = match ($siklus) {
                User::SIKLUS_TRIAL_3_HARI => "{$trialDays} Hari Kalender",
                User::SIKLUS_TAHUNAN => "1 Tahun / 12 Bulan ({$durationDays} Hari)",
                default => "1 Bulan ({$durationDays} Hari)",
            };

            $siklusLabel = match ($siklus) {
                User::SIKLUS_TRIAL_3_HARI => "Trial {$trialDays} Hari",
                User::SIKLUS_TAHUNAN => 'Tahunan (12 Bulan)',
                default => 'Bulanan (1 Bulan)',
            };

            $mulaiLabel = $isAkumulasi
                ? 'Melanjutkan akhir masa aktif (' . WitaDateFormatter::dateTime($anchorAt) . ')'
                : 'Sejak disetujui Admin (contoh mulai hari ini ' . WitaDateFormatter::date($now) . ')';

            $ringkasan = $isAkumulasi
                ? "Menambah {$durasiLabel} dari masa aktif saat ini hingga " . WitaDateFormatter::dateTime($endAt) . '.'
                : "Berlaku {$durasiLabel} sejak pengajuan disetujui Admin (estimasi s.d. " . WitaDateFormatter::date($endAt) . ' bila disetujui hari ini).';

            $previews[$siklus] = [
                'siklus' => $siklus,
                'siklus_label' => $siklusLabel,
                'durasi_label' => $durasiLabel,
                'durasi_hari' => $durationDays,
                'mulai_label' => $mulaiLabel,
                'estimasi_mulai' => WitaDateFormatter::date($anchorAt),
                'estimasi_mulai_waktu' => WitaDateFormatter::dateTime($anchorAt),
                'estimasi_berakhir' => WitaDateFormatter::date($endAt),
                'estimasi_berakhir_waktu' => WitaDateFormatter::dateTime($endAt),
                'is_akumulasi' => $isAkumulasi,
                'ringkasan' => $ringkasan,
            ];
        }

        return $previews;
    }

    /**
     * Susun rincian paket langganan untuk halaman profil pengguna non-superadmin.
     */
    public static function buildUserSubscriptionSummary(User $user): ?array
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        $unitSppg = $user->getCachedUnitSppg();
        $parentAccount = $user->resolveParentAccount();
        $inheritedFromOwner = $parentAccount !== null;
        $billingUser = $parentAccount ?? $user;
        $daftarPaket = self::getDaftarPaket(false);
        $trialDays = self::getTrialDays();

        $paketKode = $billingUser->paket_langganan ?? User::PAKET_BASIC;
        $infoPaket = $daftarPaket[$paketKode] ?? $daftarPaket[User::PAKET_BASIC];

        $siklusKode = $paketKode === User::PAKET_FREE
            ? User::SIKLUS_TRIAL_3_HARI
            : ($billingUser->siklus_langganan === User::SIKLUS_TAHUNAN ? User::SIKLUS_TAHUNAN : User::SIKLUS_BULANAN);

        $siklusLabel = match ($siklusKode) {
            User::SIKLUS_TRIAL_3_HARI => "Trial {$trialDays} Hari",
            User::SIKLUS_TAHUNAN => 'Tahunan (1 Tahun / 12 Bulan)',
            default => 'Bulanan (1 Bulan)',
        };

        $nominal = (float) ($billingUser->nominal_langganan ?? 0);
        if ($paketKode !== User::PAKET_FREE && $nominal <= 0 && !$inheritedFromOwner) {
            $nominal = $siklusKode === User::SIKLUS_TAHUNAN
                ? (float) ($infoPaket['harga_tahunan'] ?? 0)
                : (float) ($infoPaket['harga_bulanan'] ?? 0);
        }

        $effectiveEnd = $billingUser->tgl_berakhir_langganan?->copy();
        if (!$effectiveEnd && $billingUser->tgl_pembayaran) {
            $effectiveEnd = match ($siklusKode) {
                User::SIKLUS_TRIAL_3_HARI => $billingUser->tgl_pembayaran->copy()->addDays($trialDays),
                User::SIKLUS_TAHUNAN => $billingUser->tgl_pembayaran->copy()->addYear(),
                default => $billingUser->tgl_pembayaran->copy()->addMonth(),
            };
        }

        $isSubActive = $user->isSubscriptionActive();
        $statusPembayaran = $billingUser->status_pembayaran ?: 'belum_bayar';
        $isExpired = !$billingUser->isGuest() && $billingUser->isPaymentVerified() && !$isSubActive;

        $statusPembayaranLabel = match ($statusPembayaran) {
            'lunas' => 'Lunas',
            'menunggu_pembayaran' => 'Menunggu Verifikasi',
            default => 'Belum Bayar',
        };

        if ($user->isGuest()) {
            $statusLanggananLabel = $statusPembayaran === 'menunggu_pembayaran'
                ? 'Menunggu Verifikasi Admin'
                : 'Belum Aktif';
        } elseif ($isExpired) {
            $statusLanggananLabel = 'Masa Aktif Habis';
        } elseif ($isSubActive) {
            $statusLanggananLabel = $statusPembayaran === 'menunggu_pembayaran'
                ? 'Aktif (Perpanjangan Menunggu Verifikasi)'
                : 'Aktif';
        } else {
            $statusLanggananLabel = 'Belum Aktif';
        }

        $sisaHari = $effectiveEnd
            ? (int) now()->startOfDay()->diffInDays($effectiveEnd->copy()->startOfDay(), false)
            : null;

        $canManageSubscription = !$inheritedFromOwner
            && ($user->isAdministrator() || $user->isGuest() || (int) ($unitSppg?->user_id ?? $user->id) === (int) $user->id);

        return [
            'paket_kode' => $paketKode,
            'paket_nama' => $infoPaket['nama'] ?? ('Paket ' . ucfirst($paketKode)),
            'paket_badge' => $infoPaket['badge'] ?? null,
            'paket_keterangan' => $infoPaket['keterangan'] ?? null,
            'paket_fitur' => array_values($infoPaket['fitur'] ?? []),
            'paket_feature_matrix' => self::getPackageFeatureMatrix()[$paketKode] ?? null,
            'siklus_kode' => $siklusKode,
            'siklus_label' => $siklusLabel,
            'nominal' => $nominal,
            'status_pembayaran' => $statusPembayaran,
            'status_pembayaran_label' => $statusPembayaranLabel,
            'is_subscription_active' => $isSubActive,
            'is_expired' => $isExpired,
            'status_langganan_label' => $statusLanggananLabel,
            'tgl_mulai' => WitaDateFormatter::dateTime($billingUser->tgl_pembayaran),
            'tgl_berakhir' => WitaDateFormatter::dateTime($effectiveEnd),
            'tgl_diperpanjang' => WitaDateFormatter::dateTime($billingUser->tgl_diperpanjang_at),
            'sisa_hari' => $sisaHari,
            'has_used_trial' => (bool) $billingUser->hasUsedTrial(),
            'trial_activated_at' => WitaDateFormatter::dateTime($billingUser->trial_activated_at),
            'pengajuan_at' => WitaDateFormatter::dateTime($billingUser->pengajuan_langganan_at),
            'catatan_pembayaran' => $billingUser->catatan_pembayaran,
            'inherited_from_owner' => $inheritedFromOwner,
            'owner_nama' => $inheritedFromOwner ? ($parentAccount->nama_lengkap ?: $parentAccount->nama) : null,
            'can_manage_subscription' => $canManageSubscription,
            'extend_url' => ($isSubActive && !$user->isGuest())
                ? route('paket-langganan.perpanjang', [], false)
                : route('paket-langganan.index', [], false),
        ];
    }

    /**
     * Sinkronkan kolom langganan seluruh akun cabang di bawah unit milik akun induk
     * agar filter, statistik, dan data basis data selalu selaras dengan induknya.
     */
    public static function syncChildrenFromParent(User $parent, ?UnitSppg $unit = null): int
    {
        if ($parent->isSuperAdmin()) {
            return 0;
        }

        $unitIds = $unit
            ? [$unit->id]
            : UnitSppg::where('user_id', $parent->id)->pluck('id')->all();

        if (empty($unitIds)) {
            return 0;
        }

        $childPaymentStatus = match ($parent->status_pembayaran) {
            'lunas' => 'lunas',
            'menunggu_pembayaran' => ($parent->isPaymentVerified() && $parent->isSubscriptionActive()) ? 'lunas' : 'belum_bayar',
            default => 'belum_bayar',
        };

        $parentLabel = $parent->nama_lengkap ?: $parent->nama;

        return User::whereIn('unit_sppg_id', $unitIds)
            ->where('id', '!=', $parent->id)
            ->where('role', '!=', User::ROLE_SUPERADMIN)
            ->update([
                'paket_langganan' => $parent->paket_langganan,
                'siklus_langganan' => $parent->siklus_langganan,
                'nominal_langganan' => 0,
                'status_pembayaran' => $childPaymentStatus,
                'tgl_pembayaran' => $parent->tgl_pembayaran,
                'tgl_berakhir_langganan' => $parent->tgl_berakhir_langganan,
                'tgl_diperpanjang_at' => $parent->tgl_diperpanjang_at,
                'has_used_trial' => (bool) $parent->hasUsedTrial(),
                'trial_activated_at' => $parent->trial_activated_at,
                'pengajuan_langganan_at' => null,
                'catatan_pembayaran' => "Mengikuti status langganan akun induk ({$parentLabel}).",
            ]);
    }

    /**
     * Katalog kanonik 15 fitur platform untuk halaman Paket Langganan & sinkronisasi Hak Akses.
     */
    public static function getFeatureCatalog(): array
    {
        return [
            ['key' => 'dashboard', 'section' => 'Utama', 'label' => 'Dashboard', 'module' => 'dashboard'],
            ['key' => 'data_master', 'section' => 'Utama', 'label' => 'Data Master (Petugas, Kategori KPM, Daftar KPM, Supplier, Periode, Kas & Bank)', 'module' => 'data_master'],
            ['key' => 'penerimaan', 'section' => 'Operasional', 'label' => 'Penerimaan', 'module' => 'penerimaan'],
            ['key' => 'gizi', 'section' => 'Operasional', 'label' => 'Gizi (Database Pangan, Analisa PM, Rancang, Daftar, Kalender & Resep Menu)', 'module' => 'gizi'],
            ['key' => 'keuangan', 'section' => 'Operasional', 'label' => 'Keuangan (Persetujuan, Penyesuaian, RAB, Pembelanjaan & Transaksi)', 'module' => 'keuangan'],
            ['key' => 'label', 'section' => 'Operasional', 'label' => 'Label Kemasan', 'module' => 'label'],
            ['key' => 'keamanan', 'section' => 'Operasional', 'label' => 'Keamanan', 'module' => 'keamanan'],
            ['key' => 'laporan', 'section' => 'Laporan', 'label' => 'Laporan Umum (Harian & Mingguan)', 'module' => 'laporan'],
            ['key' => 'laporan_petugas', 'section' => 'Laporan', 'label' => 'Laporan Petugas (Rekap Kehadiran, Bonus & Pembayaran Gaji)', 'module' => 'laporan_petugas'],
            ['key' => 'laporan_pm', 'section' => 'Laporan', 'label' => 'Laporan PM (Rekap Distribusi & Pembayaran Insentif)', 'module' => 'laporan_pm'],
            ['key' => 'residu', 'section' => 'Laporan', 'label' => 'Laporan Residu', 'module' => 'residu'],
            ['key' => 'aset_digital', 'section' => 'Arsip', 'label' => 'Aset Digital', 'module' => 'aset_digital'],
            ['key' => 'persuratan', 'section' => 'Arsip', 'label' => 'Surat', 'module' => 'persuratan'],
            ['key' => 'petunjuk', 'section' => 'Lainnya', 'label' => 'Petunjuk', 'module' => 'petunjuk'],
            ['key' => 'cadangkan_pulihkan', 'section' => 'Lainnya', 'label' => 'Cadangkan & Pulihkan', 'module' => 'cadangkan_pulihkan'],
        ];
    }

    /**
     * Daftar matriks fitur per paket langganan (didapat & tidak didapat) disinkronkan dari HakAksesService.
     */
    public static function getPackageFeatureMatrix(): array
    {
        $config = HakAksesService::getConfig();
        $modules = $config['modules'] ?? [];
        $catalog = self::getFeatureCatalog();

        $matrix = [];

        foreach (array_keys(HakAksesService::PAKET_OPTIONS) as $paketKode) {
            $items = [];
            $included = [];
            $excluded = [];

            foreach ($catalog as $entry) {
                $mod = $modules[$entry['module']] ?? null;
                $isIncluded = is_array($mod) && in_array($paketKode, $mod['pakets'] ?? [], true);

                if ($isIncluded && !empty($entry['action'])) {
                    $act = $mod['actions'][$entry['action']] ?? null;
                    $isIncluded = is_array($act)
                        && !empty($act['enabled'])
                        && in_array($paketKode, $act['pakets'] ?? [], true);
                }

                $row = [
                    'key' => $entry['key'],
                    'section' => $entry['section'],
                    'label' => $entry['label'],
                    'included' => $isIncluded,
                ];
                $items[] = $row;
                if ($isIncluded) {
                    $included[] = $row;
                } else {
                    $excluded[] = $row;
                }
            }

            $matrix[$paketKode] = [
                'included_count' => count($included),
                'total_count' => count($items),
                'included' => $included,
                'excluded' => $excluded,
                'items' => $items,
            ];
        }

        return $matrix;
    }

    /**
     * Peta ringkas boolean [paket => [featureKey => bool]] untuk form Superadmin & ekspor JSON.
     */
    public static function exportPackageAccessMap(): array
    {
        $matrix = self::getPackageFeatureMatrix();
        $out = [];

        foreach ($matrix as $paketKode => $data) {
            $out[$paketKode] = [];
            foreach ($data['items'] ?? [] as $item) {
                $out[$paketKode][$item['key']] = (bool) ($item['included'] ?? false);
            }
        }

        return $out;
    }

    /**
     * Sinkronkan izin paket pada konfigurasi Hak Akses berdasarkan checklist Paket Langganan Superadmin.
     */
    public static function syncHakAksesFromPackageMatrix(array $packageAccess): array
    {
        $config = HakAksesService::getConfig();
        $modules = $config['modules'] ?? [];
        $allPakets = array_keys(HakAksesService::PAKET_OPTIONS);

        $collectAllowed = function (string $featureKey, array $fallbackPakets) use ($packageAccess, $allPakets): array {
            $out = [];
            foreach ($allPakets as $paketKode) {
                $pktMap = $packageAccess[$paketKode] ?? null;
                if (is_array($pktMap) && array_key_exists($featureKey, $pktMap)) {
                    if (filter_var($pktMap[$featureKey], FILTER_VALIDATE_BOOLEAN)) {
                        $out[] = $paketKode;
                    }
                } elseif (in_array($paketKode, $fallbackPakets, true)) {
                    $out[] = $paketKode;
                }
            }

            return array_values(array_unique($out));
        };

        $directModules = [
            'dashboard' => 'dashboard',
            'data_master' => 'data_master',
            'penerimaan' => 'penerimaan',
            'keuangan' => 'keuangan',
            'label' => 'label',
            'keamanan' => 'keamanan',
            'laporan' => 'laporan',
            'laporan_petugas' => 'laporan_petugas',
            'laporan_pm' => 'laporan_pm',
            'residu' => 'residu',
            'aset_digital' => 'aset_digital',
            'persuratan' => 'persuratan',
            'petunjuk' => 'petunjuk',
            'cadangkan_pulihkan' => 'cadangkan_pulihkan',
        ];

        foreach ($directModules as $featureKey => $moduleKey) {
            if (!isset($modules[$moduleKey])) {
                continue;
            }
            $oldPakets = array_values($modules[$moduleKey]['pakets'] ?? []);
            $newPakets = $collectAllowed($featureKey, $oldPakets);
            $added = array_diff($newPakets, $oldPakets);
            $removed = array_diff($oldPakets, $newPakets);

            $modules[$moduleKey]['pakets'] = $newPakets;
            foreach ($modules[$moduleKey]['actions'] ?? [] as $actionKey => $actionMeta) {
                $actPakets = array_values($actionMeta['pakets'] ?? $oldPakets);
                $actPakets = array_values(array_diff(array_unique(array_merge($actPakets, $added)), $removed));
                $modules[$moduleKey]['actions'][$actionKey]['pakets'] = $actPakets;
            }
        }

        // Gizi (modul + aksi standar; submit_finance mensyaratkan gizi & keuangan)
        if (isset($modules['gizi'])) {
            $oldGiziPakets = array_values($modules['gizi']['pakets'] ?? []);
            $newGiziPakets = $collectAllowed('gizi', $oldGiziPakets);
            $addedGizi = array_diff($newGiziPakets, $oldGiziPakets);
            $removedGizi = array_diff($oldGiziPakets, $newGiziPakets);
            $modules['gizi']['pakets'] = $newGiziPakets;

            foreach ($modules['gizi']['actions'] ?? [] as $actionKey => $actionMeta) {
                if ($actionKey === 'submit_finance') {
                    $keuPakets = $modules['keuangan']['pakets'] ?? [];
                    $modules['gizi']['actions'][$actionKey]['pakets'] = array_values(array_intersect($newGiziPakets, $keuPakets));
                    continue;
                }
                $actPakets = array_values($actionMeta['pakets'] ?? $oldGiziPakets);
                $modules['gizi']['actions'][$actionKey]['pakets'] = array_values(
                    array_diff(array_unique(array_merge($actPakets, $addedGizi)), $removedGizi)
                );
            }
        }

        $config['modules'] = $modules;

        return HakAksesService::saveConfig($config);
    }

    /**
     * Kembalikan izin paket pada konfigurasi Hak Akses ke bawaan tanpa menghapus aturan role/jabatan khusus.
     */
    public static function resetHakAksesPaketsToDefaults(): array
    {
        $config = HakAksesService::getConfig();
        $defaults = HakAksesService::getDefaults();

        foreach ($defaults['modules'] ?? [] as $moduleKey => $defModule) {
            if (!isset($config['modules'][$moduleKey])) {
                continue;
            }
            $config['modules'][$moduleKey]['pakets'] = $defModule['pakets'] ?? [];
            foreach ($defModule['actions'] ?? [] as $actionKey => $defAction) {
                if (isset($config['modules'][$moduleKey]['actions'][$actionKey])) {
                    $config['modules'][$moduleKey]['actions'][$actionKey]['pakets'] = $defAction['pakets'] ?? [];
                    $config['modules'][$moduleKey]['actions'][$actionKey]['enabled'] = $defAction['enabled'] ?? true;
                }
            }
        }

        return HakAksesService::saveConfig($config);
    }
}
