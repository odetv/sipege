<?php

namespace App\Services;

use App\Models\PengaturanLayanan;
use App\Models\Petugas;
use App\Models\User;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Cache;

class HakAksesService
{
    public const CACHE_KEY = 'sipege_hak_akses_config_v6';
    public const CATEGORY = 'hak_akses';

    /** @var array<string, array<string, mixed>> */
    private static array $memoryConfig = [];

    public const ROLE_OPTIONS = [
        User::ROLE_GUEST => 'Guest',
        User::ROLE_MEMBER => 'Member',
        User::ROLE_ADMINISTRATOR => 'Administrator',
        User::ROLE_SUPERADMIN => 'Superadmin',
    ];

    public const PAKET_OPTIONS = [
        User::PAKET_FREE => 'Free (Trial)',
        User::PAKET_BASIC => 'Basic',
        User::PAKET_STANDART => 'Standart',
        User::PAKET_PRO => 'Pro',
    ];

    public const JABATAN_OPTIONS = Petugas::JABATAN_LIST;

    private const LEGACY_JABATAN_MAP = [
        'kepala_sppg' => Petugas::JABATAN_KEPALA_SPPG,
        'pengawas_keuangan' => Petugas::JABATAN_PENGAWAS_KEUANGAN,
        'pengawas_gizi' => Petugas::JABATAN_PENGAWAS_GIZI,
        'admin' => Petugas::JABATAN_ADMIN,
        'koordinator' => Petugas::JABATAN_KOORDINATOR,
        'koordinator_lapangan' => Petugas::JABATAN_KOORDINATOR_LAPANGAN,
        'asisten_lapangan' => Petugas::JABATAN_KOORDINATOR_LAPANGAN,
        'chef' => Petugas::JABATAN_CHEF,
        'persiapan' => Petugas::JABATAN_PERSIAPAN,
        'pengolahan' => Petugas::JABATAN_PENGOLAHAN,
        'pemorsian' => Petugas::JABATAN_PEMORSIAN,
        'pengemudi' => Petugas::JABATAN_PENGEMUDI,
        'cuci_ompreng' => Petugas::JABATAN_CUCI_OMPRENG,
        'kebersihan' => Petugas::JABATAN_KEBERSIHAN,
        'keamanan' => Petugas::JABATAN_KEAMANAN,
    ];

    /**
     * Definisi default seluruh modul & tindakan detail SIPEGE.
     */
    public static function getDefaults(): array
    {
        $allJabatans = array_keys(self::JABATAN_OPTIONS);
        $allPakets = array_keys(self::PAKET_OPTIONS);
        $standartUpPakets = [User::PAKET_FREE, User::PAKET_STANDART, User::PAKET_PRO];
        $proPakets = [User::PAKET_FREE, User::PAKET_PRO];

        return [
            'modules' => [
                'dashboard' => self::buildModuleDefault(
                    key: 'dashboard',
                    label: 'Dashboard',
                    description: 'Ringkasan operasional, statistik KPM, tab informasi unit/pejabat/peta, profil pribadi & unit SPPG.',
                    group: 'utama',
                    roles: [User::ROLE_SUPERADMIN, User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'view' => ['label' => 'Halaman Utama & Ringkasan Statistik Dashboard', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_overview' => ['label' => 'Tab: Data Unit SPPG', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_yayasan' => ['label' => 'Tab: Data Yayasan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_mitra' => ['label' => 'Tab: Data Mitra', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_profile' => ['label' => 'Tab: Data Kepala SPPG', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_pengawas_gizi' => ['label' => 'Tab: Data Pengawas Gizi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_pengawas_keuangan' => ['label' => 'Tab: Data Pengawas Keuangan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_maps' => ['label' => 'Tab: Peta Wilayah & Sebaran KPM', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update_profile' => ['label' => 'Ubah Profil & Biodata Pribadi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update_unit' => ['label' => 'Kelola Profil, Alamat & Foto Unit SPPG', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN]],
                    ]
                ),
                'data_master' => self::buildModuleDefault(
                    key: 'data_master',
                    label: 'Data Master',
                    description: 'Petugas, Kategori KPM, Daftar KPM, Supplier, Periode, dan Kas & Bank.',
                    group: 'utama',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN],
                    superadminOnly: false,
                    actions: [
                        'menu_petugas' => ['label' => 'Sub-menu: Petugas', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'menu_kategori_kpm' => ['label' => 'Sub-menu: Kategori KPM', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'menu_daftar_kpm' => ['label' => 'Sub-menu: Daftar KPM', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'menu_supplier' => ['label' => 'Sub-menu: Supplier', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'menu_periode' => ['label' => 'Sub-menu: Periode', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'menu_kas_bank' => ['label' => 'Sub-menu: Kas & Bank (Rekening Bank & Saldo Awal)', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'create' => ['label' => 'Tambah Data Master Baru', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'update' => ['label' => 'Ubah Data / Status / Penyesuaian / Rekening Utama', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'delete' => ['label' => 'Hapus Data Master', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'import' => ['label' => 'Import Excel Data Master', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'export' => ['label' => 'Export Excel & Unduh Template', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'create_account' => ['label' => 'Buat & Kirim Ulang Akun Login Petugas', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN]],
                    ]
                ),
                'penerimaan' => self::buildModuleDefault(
                    key: 'penerimaan',
                    label: 'Penerimaan',
                    description: 'Pencatatan penerimaan bahan baku & barang operasional, unggah foto bukti, dan link form mandiri.',
                    group: 'operasional',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'view' => ['label' => 'Lihat Halaman & Daftar Penerimaan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'create' => ['label' => 'Catat Penerimaan Barang Baru', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update' => ['label' => 'Ubah Data & Unggah / Ganti Foto Bukti', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'delete' => ['label' => 'Hapus Catatan & Foto Penerimaan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI]],
                        'export' => ['label' => 'Export / Unduh Data Penerimaan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'manage_token' => ['label' => 'Regenerate Token Form Mandiri', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN]],
                    ]
                ),
                'gizi' => self::buildModuleDefault(
                    key: 'gizi',
                    label: 'Gizi',
                    description: 'Database Pangan, Analisa PM, Rancang Menu (Otomatis & Manual), Daftar Menu, Kalender Menu & Resep Makanan.',
                    group: 'operasional',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG],
                    superadminOnly: false,
                    actions: [
                        'menu_database_pangan' => ['label' => 'Sub-menu: Database Pangan (TKPI, NutriSurvey & FatSecret)', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_analisa_pm' => ['label' => 'Sub-menu: Analisa PM', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_rancang_otomatis' => ['label' => 'Sub-menu: Rancang Menu > Otomatis', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_rancang_manual' => ['label' => 'Sub-menu: Rancang Menu > Manual', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_daftar_menu' => ['label' => 'Sub-menu: Daftar Menu (Work Order)', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_kalender_menu' => ['label' => 'Sub-menu: Kalender Menu', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_resep' => ['label' => 'Sub-menu: Resep Makanan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'create' => ['label' => 'Buat / Duplikasi Work Order & Tambah Resep', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'update' => ['label' => 'Ubah Work Order, Status WO & Resep', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'delete' => ['label' => 'Hapus Work Order & Resep', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                        'submit_finance' => ['label' => 'Ajukan Work Order ke Keuangan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_KEPALA_SPPG]],
                    ]
                ),
                'keuangan' => self::buildModuleDefault(
                    key: 'keuangan',
                    label: 'Keuangan',
                    description: 'Persetujuan, Penyesuaian, RAB, Pembelanjaan (Bahan Baku, Operasional, Insentif Fasilitas), & Transaksi.',
                    group: 'operasional',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $standartUpPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG],
                    superadminOnly: false,
                    actions: [
                        'menu_persetujuan' => ['label' => 'Sub-menu: Persetujuan Transaksi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_penyesuaian' => ['label' => 'Sub-menu: Penyesuaian Kas', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_rab' => ['label' => 'Sub-menu: Perencanaan, Survei Harga & Dokumen Keuangan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_pembelanjaan_bahan_baku' => ['label' => 'Sub-menu: Pembelanjaan > Bahan Baku', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_pembelanjaan_operasional' => ['label' => 'Sub-menu: Pembelanjaan > Operasional', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_pembelanjaan_fasilitas' => ['label' => 'Sub-menu: Pembelanjaan > Insentif Fasilitas', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'menu_transaksi' => ['label' => 'Sub-menu: Pencatatan Transaksi & Buku Pembantu', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'create' => ['label' => 'Buat Transaksi / RAB / PO / Survei Harga', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'update' => ['label' => 'Ubah Transaksi / Penyesuaian / Saldo / PO', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'delete' => ['label' => 'Hapus Transaksi / RAB / PO / Penyesuaian', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                        'approve' => ['label' => 'Verifikasi & Setujui PO / Transaksi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_KEPALA_SPPG]],
                    ]
                ),
                'label' => self::buildModuleDefault(
                    key: 'label',
                    label: 'Label Kemasan',
                    description: 'Pembuatan dan daftar label kemasan makanan penerima manfaat.',
                    group: 'operasional',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'menu_buat' => ['label' => 'Halaman: Buat & Generator Label Kemasan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_daftar' => ['label' => 'Halaman: Daftar Label Kemasan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'create' => ['label' => 'Cetak / Unduh PDF Label Kemasan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'keamanan' => self::buildModuleDefault(
                    key: 'keamanan',
                    label: 'Keamanan',
                    description: 'Jurnal mutasi & patroli, serah terima shift, izin keluar/kembali, riwayat, link mandiri & monitoring.',
                    group: 'operasional',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $proPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'tab_jurnal' => ['label' => 'Tab: Jurnal Mutasi & Patroli', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_serah_terima' => ['label' => 'Tab: Serah Terima Shift', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_izin' => ['label' => 'Tab: Izin Keluar', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_kembali_jaga' => ['label' => 'Tab: Kembali Jaga', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'tab_riwayat' => ['label' => 'Tab: Riwayat Laporan Keamanan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'create' => ['label' => 'Catat Patroli / Checklist / Izin Baru', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update' => ['label' => 'Ubah Izin Keluar/Kembali & Serah Terima', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'delete' => ['label' => 'Hapus Catatan / Detail / Izin / Serah Terima', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN]],
                        'export' => ['label' => 'Export & Cetak Data Keamanan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'manage_token' => ['label' => 'Regenerate Token Form Mandiri & Monitoring QR', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN]],
                    ]
                ),
                'proposal' => self::buildModuleDefault(
                    key: 'proposal',
                    label: 'Proposal',
                    description: 'Penyusunan Proposal Bulanan dan Tahunan unit SPPG.',
                    group: 'laporan',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN],
                    superadminOnly: false,
                    actions: [
                        'menu_bulanan' => ['label' => 'Sub-menu: Bulanan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'menu_tahunan' => ['label' => 'Sub-menu: Tahunan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                    ]
                ),
                'laporan' => self::buildModuleDefault(
                    key: 'laporan',
                    label: 'Laporan Umum',
                    description: 'Laporan Harian Lintas Sektor & Laporan Mingguan beserta dokumentasi kegiatan.',
                    group: 'laporan',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'menu_harian' => ['label' => 'Sub-menu: Laporan Harian', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_mingguan' => ['label' => 'Sub-menu: Laporan Mingguan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'create' => ['label' => 'Simpan Desain Menu Harian & Unggah Dokumentasi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'delete' => ['label' => 'Hapus Dokumentasi Laporan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN, Petugas::JABATAN_PENGAWAS_GIZI]],
                        'print' => ['label' => 'Cetak / Export Laporan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'laporan_penggunaan_dana' => self::buildModuleDefault(
                    key: 'laporan_penggunaan_dana',
                    label: 'Laporan Keuangan',
                    description: 'Laporan Harian (IX.a), Laporan 2 Mingguan (IX.b), dan Laporan Bulanan (IX.c) TA 2026.',
                    group: 'laporan',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'view' => ['label' => 'Lihat & Susun Laporan Keuangan (IX.a, IX.b, IX.c)', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_harian' => ['label' => 'Sub-menu: Laporan Harian', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_2_mingguan' => ['label' => 'Sub-menu: Laporan 2 Mingguan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_bulanan' => ['label' => 'Sub-menu: Laporan Bulanan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'print' => ['label' => 'Cetak / Simpan PDF Laporan Resmi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'laporan_gizi' => self::buildModuleDefault(
                    key: 'laporan_gizi',
                    label: 'Laporan Gizi',
                    description: 'Checklist Pemeriksaan Bahan Pangan, Sample Makanan, Uji Organoleptik, Rekapitulasi Perhitungan Porsi SPPG, dan BAST Distribusi.',
                    group: 'laporan',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'menu_pemeriksaan_bahan' => ['label' => 'Sub-menu: Checklist Pemeriksaan Bahan Pangan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_sample_makanan' => ['label' => 'Sub-menu: Checklist Sample Makanan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_uji_organoleptik' => ['label' => 'Sub-menu: Checklist Uji Organoleptik', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_rekap_porsi' => ['label' => 'Sub-menu: Rekapitulasi Perhitungan Porsi SPPG', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_bast_distribusi' => ['label' => 'Sub-menu: BAST Distribusi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'print' => ['label' => 'Cetak / Unduh PDF Laporan Gizi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'laporan_petugas' => self::buildModuleDefault(
                    key: 'laporan_petugas',
                    label: 'Laporan Petugas',
                    description: 'Rekap Kehadiran, Rekap Bonus, Pembayaran Gaji, ekspor BNI CSV/XLS, & pengajuan ke Keuangan.',
                    group: 'laporan',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $standartUpPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN],
                    superadminOnly: false,
                    actions: [
                        'menu_rekap_kehadiran' => ['label' => 'Sub-menu: Rekap Kehadiran', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                        'menu_rekap_bonus' => ['label' => 'Sub-menu: Rekap Bonus', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                        'menu_pembayaran_gaji' => ['label' => 'Sub-menu: Pembayaran Gaji', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                        'update' => ['label' => 'Simpan Presensi & Ubah Gaji Harian Petugas', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                        'export' => ['label' => 'Export CSV BNI / XLS & Daftar Relawan Harian', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                        'submit_payment' => ['label' => 'Ajukan Pembayaran Gaji ke Keuangan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                    ]
                ),
                'laporan_pm' => self::buildModuleDefault(
                    key: 'laporan_pm',
                    label: 'Laporan Penyaluran',
                    description: 'Rekap Distribusi Penerima Manfaat, Pembayaran Insentif PIC PM, ekspor CSV & pengajuan insentif.',
                    group: 'laporan',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $standartUpPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN],
                    superadminOnly: false,
                    actions: [
                        'menu_rekap_distribusi' => ['label' => 'Sub-menu: Rekap Distribusi', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'menu_pembayaran_insentif' => ['label' => 'Sub-menu: Pembayaran Insentif PIC PM', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                        'update' => ['label' => 'Simpan Data Rekap Distribusi KPM', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_PENGAWAS_GIZI, Petugas::JABATAN_ADMIN]],
                        'export' => ['label' => 'Export CSV Insentif & Daftar Relawan Harian', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                        'submit_payment' => ['label' => 'Ajukan Pembayaran Insentif ke Keuangan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_PENGAWAS_KEUANGAN, Petugas::JABATAN_ADMIN]],
                    ]
                ),
                'residu' => self::buildModuleDefault(
                    key: 'residu',
                    label: 'Laporan Residu',
                    description: 'Pencatatan limbah harian SPPG, input cepat, dan asisten parser AI.',
                    group: 'laporan',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $proPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'view' => ['label' => 'Lihat Halaman & Daftar Residu', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'create' => ['label' => 'Catat Limbah Residu Manual & Massal', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'ai_parse' => ['label' => 'Ekstraksi & Asisten AI Residu', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update' => ['label' => 'Ubah Catatan Residu', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'delete' => ['label' => 'Hapus Catatan Residu (Satuan & Massal)', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_KEPALA_SPPG, Petugas::JABATAN_ADMIN, Petugas::JABATAN_KOORDINATOR, Petugas::JABATAN_KOORDINATOR_LAPANGAN]],
                    ]
                ),
                'aset_digital' => self::buildModuleDefault(
                    key: 'aset_digital',
                    label: 'Aset Digital',
                    description: 'Galeri Aset (Logo, Denah, Struktur, Plang, Poster), Slot Logo, Kop Dokumen & File Tenant.',
                    group: 'arsip',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $standartUpPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG],
                    superadminOnly: false,
                    actions: [
                        'view' => ['label' => 'Lihat Galeri Aset (Logo, Denah, Struktur, Plang, Poster) & File', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'create' => ['label' => 'Unggah Aset, Ganti Kompresi & Atur Slot Logo', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'update' => ['label' => 'Ubah Info Aset & Tampil/Sembunyikan Visibilitas', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'kop_dokumen' => ['label' => 'Halaman Kop Dokumen, Logo Kop & Unduh Template', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'delete' => ['label' => 'Hapus Aset, Reset Slot Logo & Hapus File Tenant', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                    ]
                ),
                'persuratan' => self::buildModuleDefault(
                    key: 'persuratan',
                    label: 'Surat',
                    description: 'Surat masuk/keluar, tindak lanjut, disposisi pimpinan, klasifikasi surat, & arsip lampiran.',
                    group: 'arsip',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $proPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG],
                    superadminOnly: false,
                    actions: [
                        'view' => ['label' => 'Tab: Daftar Surat (Semua/Masuk/Keluar/Tindak Lanjut) & File', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'create' => ['label' => 'Buat / Catat Surat & Nomor Otomatis', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'update' => ['label' => 'Ubah Surat & Ubah Status Cepat', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'disposisi' => ['label' => 'Kelola Disposisi Pimpinan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'klasifikasi' => ['label' => 'Tab & Manajemen Klasifikasi Surat', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'delete' => ['label' => 'Hapus Surat / Arsip', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $proPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                    ]
                ),
                'petunjuk' => self::buildModuleDefault(
                    key: 'petunjuk',
                    label: 'Petunjuk',
                    description: 'Dokumen SOP, Juknis, Pedoman BGN, dan panduan penggunaan sistem SIPEGE.',
                    group: 'lainnya',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: false,
                    actions: [
                        'menu_sop' => ['label' => 'Tab / Halaman: SOP', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_juknis' => ['label' => 'Tab / Halaman: Juknis', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_pedoman' => ['label' => 'Tab / Halaman: Pedoman BGN', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_buku_saku' => ['label' => 'Tab / Halaman: Buku Saku', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'menu_sistem' => ['label' => 'Tab / Halaman: Panduan Sistem', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'export' => ['label' => 'Pratinjau & Unduh Dokumen Petunjuk', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'cadangkan_pulihkan' => self::buildModuleDefault(
                    key: 'cadangkan_pulihkan',
                    label: 'Cadangkan & Pulihkan',
                    description: 'Backup database & berkas tenant SPPG, pratinjau isi cadangan, jadwal otomatis, dan restore sistem.',
                    group: 'lainnya',
                    roles: [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER],
                    pakets: $standartUpPakets,
                    allJabatan: false,
                    jabatans: [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG],
                    superadminOnly: false,
                    actions: [
                        'view' => ['label' => 'Lihat Riwayat Cadangan & Monitor Tugas', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'create' => ['label' => 'Buat Cadangan (Backup) Baru', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'preview' => ['label' => 'Pratinjau Isi Arsip Cadangan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'restore' => ['label' => 'Pulihkan (Restore) / Unggah File Restore', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                        'update_schedule' => ['label' => 'Atur Jadwal Backup Otomatis Global', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'delete' => ['label' => 'Hapus Arsip Cadangan', 'roles' => [User::ROLE_ADMINISTRATOR, User::ROLE_MEMBER], 'pakets' => $standartUpPakets, 'all_jabatan' => false, 'jabatans' => [Petugas::JABATAN_ADMIN, Petugas::JABATAN_KEPALA_SPPG]],
                    ]
                ),
                'sppg_platform' => self::buildModuleDefault(
                    key: 'sppg_platform',
                    label: 'Kelola SPPG',
                    description: 'Manajemen seluruh unit SPPG operasional lintas platform, penetapan Kepala/Pengawas, & token link mandiri.',
                    group: 'sistem',
                    roles: [User::ROLE_SUPERADMIN],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: true,
                    actions: [
                        'view' => ['label' => 'Lihat Daftar & Detail Unit SPPG', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update' => ['label' => 'Ubah Profil, Status & Penugasan Pejabat SPPG', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'manage_token' => ['label' => 'Sinkron Kepala SPPG & Regenerate Token Unit', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'delete' => ['label' => 'Hapus Unit SPPG Platform', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'pengguna' => self::buildModuleDefault(
                    key: 'pengguna',
                    label: 'Kelola Pengguna',
                    description: 'Manajemen akun pengguna lintas SPPG, impersonasi akun, verifikasi email manual & tinjauan langganan.',
                    group: 'sistem',
                    roles: [User::ROLE_SUPERADMIN],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: true,
                    actions: [
                        'view' => ['label' => 'Lihat Daftar Pengguna Platform', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'impersonate' => ['label' => 'Masuk Sebagai Pengguna (Impersonate)', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update' => ['label' => 'Ubah Role & Status Aktif Pengguna', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'approve' => ['label' => 'Setujui / Tolak Pengajuan Langganan', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'verify_email' => ['label' => 'Verifikasi Email Manual', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'delete' => ['label' => 'Hapus Akun Pengguna', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'paket_langganan' => self::buildModuleDefault(
                    key: 'paket_langganan',
                    label: 'Paket Langganan',
                    description: 'Konfigurasi tarif paket, masa uji coba, daftar fitur tiap paket, & rekening tujuan transfer.',
                    group: 'sistem',
                    roles: [User::ROLE_SUPERADMIN],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: true,
                    actions: [
                        'view' => ['label' => 'Lihat Pengaturan Paket Langganan', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update' => ['label' => 'Ubah Tarif, Checklist Fitur & Rekening', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'import_export' => ['label' => 'Impor & Ekspor JSON Paket Langganan', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'reset' => ['label' => 'Reset Paket ke Bawaan', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'hak_akses' => self::buildModuleDefault(
                    key: 'hak_akses',
                    label: 'Hak Akses',
                    description: 'Matriks izin role, paket langganan, dan jabatan hingga tingkat halaman & tindakan.',
                    group: 'sistem',
                    roles: [User::ROLE_SUPERADMIN],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: true,
                    actions: [
                        'view' => ['label' => 'Lihat Role & Capability Editor', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update' => ['label' => 'Simpan Perubahan Matriks Hak Akses', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'import_export' => ['label' => 'Impor & Ekspor JSON Hak Akses', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'reset' => ['label' => 'Reset Hak Akses ke Bawaan', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'pengaturan' => self::buildModuleDefault(
                    key: 'pengaturan',
                    label: 'Layanan',
                    description: 'Konfigurasi koneksi Database, Storage R2, Mail SMTP, FatSecret API, & AI Gateway.',
                    group: 'sistem',
                    roles: [User::ROLE_SUPERADMIN],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: true,
                    actions: [
                        'view' => ['label' => 'Lihat Halaman Layanan', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'update' => ['label' => 'Simpan & Impor Konfigurasi Layanan', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'test_connection' => ['label' => 'Uji Koneksi Database / Storage / Mail / AI / FatSecret', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
                'backup_platform' => self::buildModuleDefault(
                    key: 'backup_platform',
                    label: 'Cadangkan & Pulihkan (Platform)',
                    description: 'Backup & restore lintas multi-unit SPPG di tingkat platform.',
                    group: 'sistem',
                    roles: [User::ROLE_SUPERADMIN],
                    pakets: $allPakets,
                    allJabatan: true,
                    jabatans: $allJabatans,
                    superadminOnly: true,
                    actions: [
                        'view' => ['label' => 'Lihat & Pratinjau Arsip Backup Global', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'create' => ['label' => 'Buat Backup Multi-Unit & Jadwal Global', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'restore' => ['label' => 'Restore Backup Global / Unggah Arsip', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                        'delete' => ['label' => 'Hapus Arsip Backup Global', 'roles' => [User::ROLE_SUPERADMIN], 'pakets' => $allPakets, 'all_jabatan' => true, 'jabatans' => $allJabatans],
                    ]
                ),
            ],
            'updated_at' => null,
        ];
    }

    private static function buildModuleDefault(
        string $key,
        string $label,
        string $description,
        string $group,
        array $roles,
        array $pakets,
        bool $allJabatan,
        array $jabatans,
        bool $superadminOnly,
        array $actions
    ): array {
        $normalizedActions = [];
        foreach ($actions as $actionKey => $actionMeta) {
            $normalizedActions[$actionKey] = [
                'key' => $actionKey,
                'label' => $actionMeta['label'],
                'enabled' => true,
                'roles' => array_values(array_unique(array_merge(
                    $actionMeta['roles'] ?? $roles,
                    [User::ROLE_SUPERADMIN]
                ))),
                'pakets' => array_values(array_unique($actionMeta['pakets'] ?? $pakets)),
                'all_jabatan' => (bool) ($actionMeta['all_jabatan'] ?? $allJabatan),
                'jabatans' => array_values($actionMeta['jabatans'] ?? $jabatans),
            ];
        }

        return [
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'group' => $group,
            'superadmin_only' => $superadminOnly,
            'roles' => array_values(array_unique(array_merge($roles, [User::ROLE_SUPERADMIN]))),
            'pakets' => array_values(array_unique($pakets)),
            'all_jabatan' => $allJabatan,
            'jabatans' => array_values($jabatans),
            'actions' => $normalizedActions,
        ];
    }

    public static function getConfig(): array
    {
        $sig = SchemaCache::connectionSignature();
        if (isset(self::$memoryConfig[$sig])) {
            return self::$memoryConfig[$sig];
        }

        try {
            $config = Cache::remember(self::CACHE_KEY, 1800, function () {
                if (!SchemaCache::hasTable('pengaturan_layanans')) {
                    return self::getDefaults();
                }

                $row = PengaturanLayanan::where('kategori', self::CATEGORY)->first();
                if (!$row || !is_array($row->konfigurasi)) {
                    return self::getDefaults();
                }

                return self::mergeWithDefaults($row->konfigurasi, $row->updated_at?->toIso8601String());
            });

            self::$memoryConfig[$sig] = $config;

            return $config;
        } catch (\Throwable) {
            return self::getDefaults();
        }
    }

    public static function saveConfig(array $input): array
    {
        $sanitized = self::sanitizeConfig($input);

        PengaturanLayanan::updateOrCreate(
            ['kategori' => self::CATEGORY],
            [
                'driver' => 'json_config',
                'konfigurasi' => $sanitized,
                'is_active' => true,
                'status_koneksi' => 'terhubung',
                'last_tested_at' => now(),
                'pesan_koneksi' => 'Konfigurasi Hak Akses aktif.',
            ]
        );

        self::clearCache();

        return self::getConfig();
    }

    public static function resetToDefaults(): array
    {
        $defaults = self::getDefaults();

        PengaturanLayanan::updateOrCreate(
            ['kategori' => self::CATEGORY],
            [
                'driver' => 'json_config',
                'konfigurasi' => $defaults,
                'is_active' => true,
                'status_koneksi' => 'terhubung',
                'last_tested_at' => now(),
                'pesan_koneksi' => 'Konfigurasi Hak Akses direset ke bawaan.',
            ]
        );

        self::clearCache();

        return self::getConfig();
    }

    public static function clearCache(): void
    {
        self::$memoryConfig = [];
        Cache::forget(self::CACHE_KEY);
    }

    public static function flushMemory(): void
    {
        self::$memoryConfig = [];
    }

    /**
     * Normalisasi daftar jabatan yang dipilih (mendukung kunci legacy snake_case).
     *
     * @param  array<int, mixed>  $rawList
     * @return array<int, string>
     */
    private static function sanitizeJabatanList(array $rawList): array
    {
        $allowedJabatans = array_keys(self::JABATAN_OPTIONS);
        $out = [];

        foreach ($rawList as $item) {
            $str = trim((string) $item);
            if ($str === '') {
                continue;
            }
            if ($str === 'lainnya') {
                foreach ([
                    Petugas::JABATAN_CHEF,
                    Petugas::JABATAN_PERSIAPAN,
                    Petugas::JABATAN_PENGOLAHAN,
                    Petugas::JABATAN_PEMORSIAN,
                    Petugas::JABATAN_PENGEMUDI,
                    Petugas::JABATAN_CUCI_OMPRENG,
                    Petugas::JABATAN_KEBERSIHAN,
                ] as $extra) {
                    $out[] = $extra;
                }
                continue;
            }
            $mapped = self::LEGACY_JABATAN_MAP[strtolower($str)] ?? Petugas::normalizeJabatan($str);
            if (in_array($mapped, $allowedJabatans, true)) {
                $out[] = $mapped;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Normalisasi daftar role (guest, member, administrator, superadmin).
     *
     * @param  array<int, mixed>  $rawRoles
     * @return array<int, string>
     */
    private static function sanitizeRoleList(array $rawRoles): array
    {
        $allowedRoles = array_keys(self::ROLE_OPTIONS);
        $out = [];

        foreach ($rawRoles as $r) {
            $roleStr = strtolower(trim((string) $r));
            $canonical = match ($roleStr) {
                'admin' => User::ROLE_ADMINISTRATOR,
                'staf_gizi', 'staf_keuangan', 'petugas_keamanan' => User::ROLE_MEMBER,
                default => $roleStr,
            };
            if (in_array($canonical, $allowedRoles, true)) {
                $out[] = $canonical;
            }
        }

        if (!in_array(User::ROLE_SUPERADMIN, $out, true)) {
            $out[] = User::ROLE_SUPERADMIN;
        }

        return array_values(array_unique($out));
    }

    /**
     * Normalisasi daftar jenis paket langganan (free, basic, standart, pro).
     *
     * @param  array<int, mixed>  $rawPakets
     * @return array<int, string>
     */
    private static function sanitizePaketList(array $rawPakets): array
    {
        $allowedPakets = array_keys(self::PAKET_OPTIONS);
        $out = [];

        foreach ($rawPakets as $p) {
            $paketStr = strtolower(trim((string) $p));
            $canonical = match ($paketStr) {
                'standard' => User::PAKET_STANDART,
                default => $paketStr,
            };
            if (in_array($canonical, $allowedPakets, true)) {
                $out[] = $canonical;
            }
        }

        return array_values(array_unique($out));
    }

    public static function sanitizeConfig(array $input): array
    {
        $defaults = self::getDefaults();
        $allowedJabatans = array_keys(self::JABATAN_OPTIONS);
        $allPakets = array_keys(self::PAKET_OPTIONS);
        $rawModules = $input['modules'] ?? [];

        $cleanModules = [];

        foreach ($defaults['modules'] as $moduleKey => $defModule) {
            $rawMod = is_array($rawModules[$moduleKey] ?? null) ? $rawModules[$moduleKey] : [];
            $isSuperOnly = (bool) ($defModule['superadmin_only'] ?? false);

            if ($isSuperOnly) {
                $roles = [User::ROLE_SUPERADMIN];
                $pakets = $allPakets;
            } else {
                $candidateRoles = is_array($rawMod['roles'] ?? null) ? $rawMod['roles'] : $defModule['roles'];
                $roles = self::sanitizeRoleList($candidateRoles);
                $candidatePakets = array_key_exists('pakets', $rawMod) && is_array($rawMod['pakets'])
                    ? $rawMod['pakets']
                    : $defModule['pakets'];
                $pakets = self::sanitizePaketList($candidatePakets);
            }

            $allJabatan = $isSuperOnly ? true : (bool) ($rawMod['all_jabatan'] ?? $defModule['all_jabatan']);
            $rawJabatans = is_array($rawMod['jabatans'] ?? null) ? $rawMod['jabatans'] : $defModule['jabatans'];
            $jabatans = $allJabatan ? $allowedJabatans : self::sanitizeJabatanList($rawJabatans);

            $rawActions = is_array($rawMod['actions'] ?? null) ? $rawMod['actions'] : [];
            $cleanActions = [];

            foreach ($defModule['actions'] as $actionKey => $defAction) {
                $rawAct = is_array($rawActions[$actionKey] ?? null) ? $rawActions[$actionKey] : [];

                if ($isSuperOnly) {
                    $actRoles = [User::ROLE_SUPERADMIN];
                    $actPakets = $allPakets;
                    $actAllJab = true;
                    $actJabatans = $allowedJabatans;
                } else {
                    $candActRoles = is_array($rawAct['roles'] ?? null) ? $rawAct['roles'] : $defAction['roles'];
                    $actRoles = self::sanitizeRoleList($candActRoles);

                    $candActPakets = array_key_exists('pakets', $rawAct) && is_array($rawAct['pakets'])
                        ? $rawAct['pakets']
                        : ($defAction['pakets'] ?? $pakets);
                    $actPakets = self::sanitizePaketList($candActPakets);

                    $actAllJab = array_key_exists('all_jabatan', $rawAct)
                        ? (bool) $rawAct['all_jabatan']
                        : (bool) $defAction['all_jabatan'];

                    $candActJab = is_array($rawAct['jabatans'] ?? null) ? $rawAct['jabatans'] : $defAction['jabatans'];
                    $actJabatans = $actAllJab ? $allowedJabatans : self::sanitizeJabatanList($candActJab);
                }

                $cleanActions[$actionKey] = [
                    'key' => $actionKey,
                    'label' => $defAction['label'],
                    'enabled' => array_key_exists('enabled', $rawAct) ? (bool) $rawAct['enabled'] : true,
                    'roles' => $actRoles,
                    'pakets' => $actPakets,
                    'all_jabatan' => $actAllJab,
                    'jabatans' => $actJabatans,
                ];
            }

            $cleanModules[$moduleKey] = [
                'key' => $moduleKey,
                'label' => $defModule['label'],
                'description' => $defModule['description'],
                'group' => $defModule['group'],
                'superadmin_only' => $isSuperOnly,
                'roles' => $roles,
                'pakets' => $pakets,
                'all_jabatan' => $allJabatan,
                'jabatans' => $jabatans,
                'actions' => $cleanActions,
            ];
        }

        return [
            'modules' => $cleanModules,
            'updated_at' => now()->toIso8601String(),
        ];
    }

    private static function mergeWithDefaults(array $stored, ?string $updatedAt = null): array
    {
        $sanitized = self::sanitizeConfig($stored);
        $sanitized['updated_at'] = $stored['updated_at'] ?? $updatedAt;

        return $sanitized;
    }

    /**
     * Petakan role ke 4 role kanonik: guest, member, administrator, superadmin.
     */
    public static function resolveCanonicalRole(User $user): string
    {
        $role = strtolower((string) $user->role);

        return match ($role) {
            User::ROLE_SUPERADMIN => User::ROLE_SUPERADMIN,
            User::ROLE_ADMINISTRATOR => User::ROLE_ADMINISTRATOR,
            User::ROLE_GUEST => User::ROLE_GUEST,
            default => User::ROLE_MEMBER,
        };
    }

    /**
     * Resolusi paket langganan efektif pengguna (selalu mengikuti akun induk Unit SPPG bila akun cabang).
     */
    public static function resolveUserPaket(User $user): string
    {
        $owner = $user->resolveSubscriptionOwner();
        $rawPaket = strtolower(trim((string) ($owner->paket_langganan ?? User::PAKET_BASIC)));

        if ($rawPaket === 'standard') {
            $rawPaket = User::PAKET_STANDART;
        }

        return isset(self::PAKET_OPTIONS[$rawPaket]) ? $rawPaket : User::PAKET_BASIC;
    }

    /**
     * Petakan jabatan user ke dalam daftar 14 jabatan kanonik SPPG.
     *
     * @return array<int, string>
     */
    public static function resolveUserJabatans(User $user): array
    {
        // Superadmin khusus tidak memiliki jabatan unit dan melewati pemeriksaan jabatan di can()
        if ($user->isSuperAdmin()) {
            return [];
        }

        $resolved = [];
        $rawJabatan = trim((string) ($user->jabatan ?? ''));

        if ($rawJabatan === '' && $user->role === User::ROLE_MEMBER && $user->unit_sppg_id && $user->email) {
            try {
                $rawJabatan = (string) Cache::remember(
                    "user_petugas_jabatan_v1_{$user->unit_sppg_id}_{$user->id}",
                    300,
                    function () use ($user) {
                        $petugasRow = Petugas::where('unit_sppg_id', $user->unit_sppg_id)
                            ->whereRaw('LOWER(email) = ?', [strtolower($user->email)])
                            ->first(['jabatan']);

                        return (string) ($petugasRow?->jabatan ?? '');
                    }
                );
            } catch (\Throwable) {
                // Abaikan jika skema belum siap
            }
        }

        if ($rawJabatan !== '') {
            $cleaned = preg_replace('/\ba\.k\.a\.?\s+/i', ',', $rawJabatan) ?? $rawJabatan;
            $parts = preg_split('/[,;|\/()]+/', $cleaned) ?: [];
            foreach ($parts as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                $canonical = Petugas::normalizeJabatan($part);
                if (isset(self::JABATAN_OPTIONS[$canonical])) {
                    $resolved[] = $canonical;
                }
            }
        }

        if ($user->role === User::ROLE_ADMINISTRATOR && empty($resolved)) {
            $resolved[] = Petugas::JABATAN_KEPALA_SPPG;
        }
        if ($user->role === 'staf_gizi') {
            $resolved[] = Petugas::JABATAN_PENGAWAS_GIZI;
        }
        if ($user->role === 'staf_keuangan') {
            $resolved[] = Petugas::JABATAN_PENGAWAS_KEUANGAN;
        }
        if ($user->role === 'petugas_keamanan') {
            $resolved[] = Petugas::JABATAN_KEAMANAN;
        }

        return array_values(array_unique($resolved));
    }

    /**
     * Cek apakah user diizinkan mengakses suatu modul dan tindakan tertentu.
     */
    public static function can(?User $user, string $moduleKey, ?string $actionKey = null): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        // Alias kompatibilitas mundur agar pemeriksaan lama tetap sinkron ke modul laporan terbaru
        if ($moduleKey === 'data_master' && $actionKey === 'presensi_gaji') {
            return self::can($user, 'laporan_petugas', null) || self::can($user, 'laporan_pm', 'menu_pembayaran_insentif');
        }
        if ($moduleKey === 'data_master' && $actionKey === 'rekap_distribusi') {
            return self::can($user, 'laporan_pm', 'menu_rekap_distribusi');
        }

        $config = self::getConfig();
        $module = $config['modules'][$moduleKey] ?? null;
        if (!$module || !empty($module['superadmin_only'])) {
            return false;
        }

        $canonicalRole = self::resolveCanonicalRole($user);
        $userPaket = self::resolveUserPaket($user);
        $userJabatans = self::resolveUserJabatans($user);

        return self::evaluateModuleAccess($module, $actionKey, $canonicalRole, $userPaket, $userJabatans);
    }

    /**
     * Bangun peta izin ringkas untuk dishare ke frontend Inertia (resolusi user cukup 1x).
     */
    public static function getPermissionsForUser(?User $user): array
    {
        if (!$user) {
            return [];
        }

        $config = self::getConfig();
        $isSuperAdmin = $user->isSuperAdmin();
        $canonicalRole = $isSuperAdmin ? User::ROLE_SUPERADMIN : self::resolveCanonicalRole($user);
        $userPaket = $isSuperAdmin ? User::PAKET_PRO : self::resolveUserPaket($user);
        $userJabatans = $isSuperAdmin ? [] : self::resolveUserJabatans($user);

        $permissions = [];

        foreach ($config['modules'] as $moduleKey => $module) {
            if ($isSuperAdmin) {
                $permissions[$moduleKey] = [
                    'access' => true,
                    'actions' => array_fill_keys(array_keys($module['actions'] ?? []), true),
                ];
                continue;
            }

            if (!empty($module['superadmin_only'])) {
                $permissions[$moduleKey] = [
                    'access' => false,
                    'actions' => array_fill_keys(array_keys($module['actions'] ?? []), false),
                ];
                continue;
            }

            $canModule = self::evaluateModuleAccess($module, null, $canonicalRole, $userPaket, $userJabatans);
            $actions = [];

            foreach (array_keys($module['actions'] ?? []) as $actionKey) {
                $actions[$actionKey] = $canModule && self::evaluateModuleAccess($module, $actionKey, $canonicalRole, $userPaket, $userJabatans);
            }

            $permissions[$moduleKey] = [
                'access' => $canModule,
                'actions' => $actions,
            ];
        }

        return $permissions;
    }

    private static function evaluateModuleAccess(
        array $module,
        ?string $actionKey,
        string $canonicalRole,
        string $userPaket,
        array $userJabatans
    ): bool {
        $moduleRoles = $module['roles'] ?? [];
        if (!in_array($canonicalRole, $moduleRoles, true)) {
            return false;
        }

        $modulePakets = $module['pakets'] ?? array_keys(self::PAKET_OPTIONS);
        if (!in_array($userPaket, $modulePakets, true)) {
            return false;
        }

        if (empty($module['all_jabatan'])) {
            $allowedModuleJabatans = $module['jabatans'] ?? [];
            if (empty(array_intersect($userJabatans, $allowedModuleJabatans))) {
                return false;
            }
        }

        $pageActions = [];
        foreach ($module['actions'] ?? [] as $k => $act) {
            if (str_starts_with((string) $k, 'menu_') || str_starts_with((string) $k, 'tab_')) {
                $pageActions[$k] = $act;
            }
        }

        $passesAction = static function (array $action) use ($canonicalRole, $moduleRoles, $userPaket, $modulePakets, $userJabatans): bool {
            if (array_key_exists('enabled', $action) && !$action['enabled']) {
                return false;
            }
            $actionRoles = $action['roles'] ?? $moduleRoles;
            if (!in_array($canonicalRole, $actionRoles, true)) {
                return false;
            }
            $actionPakets = $action['pakets'] ?? $modulePakets;
            if (!in_array($userPaket, $actionPakets, true)) {
                return false;
            }
            if (empty($action['all_jabatan'])) {
                $allowedActionJabatans = $action['jabatans'] ?? [];
                if (empty(array_intersect($userJabatans, $allowedActionJabatans))) {
                    return false;
                }
            }
            return true;
        };

        if ($actionKey === null || $actionKey === '') {
            if (!empty($pageActions) && !isset($module['actions']['view'])) {
                foreach ($pageActions as $pageAct) {
                    if ($passesAction($pageAct)) {
                        return true;
                    }
                }
                return false;
            }
            return true;
        }

        $action = $module['actions'][$actionKey] ?? null;
        if (!$action) {
            if ($actionKey === 'view' && !empty($pageActions)) {
                foreach ($pageActions as $pageAct) {
                    if ($passesAction($pageAct)) {
                        return true;
                    }
                }
            }
            return false;
        }

        return $passesAction($action);
    }
}
