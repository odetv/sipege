<?php

namespace App\Support;

use App\Models\UnitSppg;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PageMetadata
{
    /**
     * Pemetaan route name (atau prefix/pola) ke judul & deskripsi halaman.
     *
     * @var array<string, array{title: string, description: string}>
     */
    private const ROUTE_MAP = [
        'home' => [
            'title' => 'SIPEGE - Sistem Pengelolaan SPPG (Badan Gizi Nasional)',
            'description' => 'SIPEGE adalah platform terintegrasi untuk operasional, gizi, keuangan, kepegawaian, keamanan, dan pelaporan unit SPPG Badan Gizi Nasional.',
        ],
        'login' => [
            'title' => 'Masuk',
            'description' => 'Masuk ke portal pengelolaan operasional unit SPPG pada aplikasi SIPEGE.',
        ],
        'register' => [
            'title' => 'Daftar Akun',
            'description' => 'Pendaftaran akun pengelola unit SPPG baru pada aplikasi SIPEGE.',
        ],
        'password.request' => [
            'title' => 'Lupa Kata Sandi',
            'description' => 'Permintaan tautan pengaturan ulang kata sandi akun SIPEGE.',
        ],
        'password.reset' => [
            'title' => 'Atur Ulang Kata Sandi',
            'description' => 'Formulir pembaruan kata sandi baru akun SIPEGE.',
        ],
        'verification.notice' => [
            'title' => 'Verifikasi Alamat Email',
            'description' => 'Konfirmasi dan verifikasi alamat email akun SIPEGE.',
        ],
        'password.confirm' => [
            'title' => 'Konfirmasi Kata Sandi',
            'description' => 'Konfirmasi keamanan kata sandi sebelum melanjutkan akses pada SIPEGE.',
        ],
        'paket-langganan.index' => [
            'title' => 'Pilihan Paket Langganan',
            'description' => 'Pemilihan dan aktivasi paket langganan operasional unit SPPG di SIPEGE.',
        ],
        'paket-langganan.perpanjang' => [
            'title' => 'Perpanjang Paket Langganan',
            'description' => 'Perpanjangan masa aktif paket langganan unit SPPG di SIPEGE.',
        ],
        'onboarding.index' => [
            'title' => 'Aktivasi & Kelengkapan Data SPPG',
            'description' => 'Tahap awal pengisian profil Kepala SPPG dan identitas unit operasional.',
        ],
        'dashboard' => [
            'title' => 'Dashboard',
            'description' => 'Ringkasan operasional, status unit SPPG, dan ikhtisar kegiatan harian.',
        ],

        // Data Master -> Petugas
        'petugas.rekap-kehadiran' => [
            'title' => 'Rekap Kehadiran',
            'description' => 'Rekapitulasi presensi dan kehadiran harian petugas unit SPPG.',
        ],
        'petugas.kehadiran' => [
            'title' => 'Rekap Kehadiran',
            'description' => 'Rekapitulasi presensi dan kehadiran harian petugas unit SPPG.',
        ],
        'petugas.rekap-bonus' => [
            'title' => 'Rekap Bonus',
            'description' => 'Perhitungan dan rekapitulasi bonus kinerja petugas SPPG.',
        ],
        'petugas.pembayaran-gaji' => [
            'title' => 'Pembayaran Gaji',
            'description' => 'Pengelolaan daftar dan pencairan pembayaran gaji petugas SPPG.',
        ],
        'petugas.*' => [
            'title' => 'Petugas',
            'description' => 'Manajemen data personil dan petugas operasional unit SPPG.',
        ],

        // Data Master -> Penerima Manfaat
        'penerima-manfaat.create' => [
            'title' => 'Tambah KPM',
            'description' => 'Formulir penambahan data Kelompok Penerima Manfaat SPPG.',
        ],
        'penerima-manfaat.edit' => [
            'title' => 'Edit KPM',
            'description' => 'Pembaruan data Kelompok Penerima Manfaat unit SPPG.',
        ],
        'penerima-manfaat.kategori-kpm.*' => [
            'title' => 'Kategori KPM',
            'description' => 'Pengaturan klasifikasi dan kategori Kelompok Penerima Manfaat.',
        ],
        'pengaturan.kategori-kpm.*' => [
            'title' => 'Kategori KPM',
            'description' => 'Pengaturan klasifikasi dan kategori Kelompok Penerima Manfaat.',
        ],
        'bnba.public-hub' => [
            'title' => 'Portal Data BNBA Penerima Manfaat',
            'description' => 'Portal tautan resmi pengisian dan peninjauan data BNBA (By Name By Address) penerima manfaat unit SPPG pada SIPEGE.',
        ],
        'bnba.public-show' => [
            'title' => 'Spreadsheet Data BNBA',
            'description' => 'Pengisian dan peninjauan data BNBA (By Name By Address) penerima manfaat secara realtime pada SIPEGE.',
        ],
        'penerima-manfaat.bnba.*' => [
            'title' => 'Daftar BNBA',
            'description' => 'Pengelolaan rincian data By Name By Address (BNBA) per sub-kategori penerima manfaat unit SPPG.',
        ],
        'penerima-manfaat.rekap-distribusi' => [
            'title' => 'Rekap Distribusi',
            'description' => 'Rekapitulasi distribusi porsi ke Kelompok Penerima Manfaat.',
        ],
        'penerima-manfaat.pembayaran-insentif*' => [
            'title' => 'Pembayaran Insentif',
            'description' => 'Pengelolaan pembayaran insentif penerima manfaat SPPG.',
        ],
        'penerima-manfaat.*' => [
            'title' => 'Daftar KPM',
            'description' => 'Daftar lengkap Kelompok Penerima Manfaat (KPM) unit SPPG.',
        ],

        // Data Master lainnya
        'supplier.*' => [
            'title' => 'Supplier',
            'description' => 'Manajemen data supplier dan rekanan pengadaan SPPG.',
        ],
        'periode.*' => [
            'title' => 'Periode',
            'description' => 'Pengelolaan periode operasional dan penyesuaian kalender SPPG.',
        ],
        'kas-bank.rekening-bank*' => [
            'title' => 'Rekening Bank - Kas & Bank',
            'description' => 'Pengelolaan rekening bank operasional unit SPPG.',
        ],
        'kas-bank.saldo-awal*' => [
            'title' => 'Saldo Awal - Kas & Bank',
            'description' => 'Pengelolaan saldo awal kas dan rekening bank unit SPPG.',
        ],
        'kas-bank.*' => [
            'title' => 'Kas & Bank',
            'description' => 'Pengelolaan rekening kas dan perbankan operasional SPPG.',
        ],

        // Operasional -> Penerimaan
        'penerimaan.index' => [
            'title' => 'Penerimaan',
            'description' => 'Pencatatan penerimaan bahan baku dan barang operasional SPPG.',
        ],

        // Operasional -> Gizi
        'gizi.rancang-menu-manual' => [
            'title' => 'Rancang Menu Manual',
            'description' => 'Penyusunan rancangan menu dan Work Order operasional secara manual.',
        ],
        'gizi.rancang-menu-otomatis' => [
            'title' => 'Rancang Menu Otomatis',
            'description' => 'Perancangan menu gizi otomatis dan kalkulasi kebutuhan bahan.',
        ],
        'gizi.rancang-menu' => [
            'title' => 'Rancang Menu Otomatis',
            'description' => 'Perancangan menu gizi dan Work Order operasional SPPG.',
        ],
        'gizi.buat-menu' => [
            'title' => 'Rancang Menu Otomatis',
            'description' => 'Pembuatan rancangan menu gizi harian unit SPPG.',
        ],
        'gizi.analisa-pm' => [
            'title' => 'Analisa PM',
            'description' => 'Analisis kecukupan gizi berdasarkan Kelompok Penerima Manfaat.',
        ],
        'gizi.daftar-menu' => [
            'title' => 'Daftar Menu',
            'description' => 'Katalog dan daftar menu makanan unit SPPG.',
        ],
        'gizi.kalender-menu' => [
            'title' => 'Kalender Menu',
            'description' => 'Jadwal dan kalender menu harian unit SPPG.',
        ],
        'gizi.resep-makanan' => [
            'title' => 'Resep Makanan',
            'description' => 'Kumpulan resep makanan terstandar unit SPPG.',
        ],
        'gizi.resep' => [
            'title' => 'Resep Makanan',
            'description' => 'Kumpulan resep makanan terstandar unit SPPG.',
        ],
        'gizi.*' => [
            'title' => 'Database Pangan',
            'description' => 'Basis data komposisi pangan dan nilai gizi bahan makanan.',
        ],

        // Operasional -> Keuangan
        'keuangan.bp-bahan-baku' => [
            'title' => 'Pembelanjaan Bahan Baku',
            'description' => 'Buku pembantu dan pencatatan pembelanjaan bahan baku SPPG.',
        ],
        'keuangan.pembelanjaan.bahan-baku' => [
            'title' => 'Pembelanjaan Bahan Baku',
            'description' => 'Buku pembantu dan pencatatan pembelanjaan bahan baku SPPG.',
        ],
        'keuangan.bp-operasional' => [
            'title' => 'Pembelanjaan Operasional',
            'description' => 'Buku pembantu dan pencatatan belanja operasional SPPG.',
        ],
        'keuangan.pembelanjaan.operasional' => [
            'title' => 'Pembelanjaan Operasional',
            'description' => 'Buku pembantu dan pencatatan belanja operasional SPPG.',
        ],
        'keuangan.bp-fasilitas' => [
            'title' => 'Pembelanjaan Insentif Fasilitas',
            'description' => 'Buku pembantu pencatatan belanja insentif fasilitas SPPG.',
        ],
        'keuangan.pembelanjaan.insentif-fasilitas' => [
            'title' => 'Pembelanjaan Insentif Fasilitas',
            'description' => 'Buku pembantu pencatatan belanja insentif fasilitas SPPG.',
        ],
        'keuangan.penyesuaian' => [
            'title' => 'Penyesuaian Keuangan',
            'description' => 'Penyesuaian saldo dan pencatatan keuangan SPPG.',
        ],
        'keuangan.rab' => [
            'title' => 'RAB',
            'description' => 'Rencana Anggaran Biaya (RAB) operasional unit SPPG.',
        ],
        'keuangan.transaksi' => [
            'title' => 'Transaksi Keuangan',
            'description' => 'Pencatatan transaksi penerimaan dan pengeluaran kas SPPG.',
        ],
        'keuangan.anggaran' => [
            'title' => 'Anggaran',
            'description' => 'Pemantauan pagu dan realisasi anggaran unit SPPG.',
        ],
        'keuangan.daftar-po' => [
            'title' => 'Daftar PO',
            'description' => 'Daftar Purchase Order pengadaan unit SPPG.',
        ],
        'keuangan.daftar_po' => [
            'title' => 'Daftar PO',
            'description' => 'Daftar Purchase Order pengadaan unit SPPG.',
        ],
        'keuangan.bku' => [
            'title' => 'Buku Kas Umum',
            'description' => 'Buku Kas Umum (BKU) pengelolaan keuangan SPPG.',
        ],
        'keuangan.bp-bank' => [
            'title' => 'Buku Pembantu Bank',
            'description' => 'Buku Pembantu Bank transaksi non-tunai SPPG.',
        ],
        'keuangan.bp-petty-cash' => [
            'title' => 'Buku Pembantu Petty Cash',
            'description' => 'Buku Pembantu Kas Kecil operasional SPPG.',
        ],
        'keuangan.lpa' => [
            'title' => 'LPA',
            'description' => 'Laporan Pertanggungjawaban Anggaran (LPA) SPPG.',
        ],
        'keuangan.sptj' => [
            'title' => 'SPTJ',
            'description' => 'Surat Pernyataan Tanggung Jawab Mutlak (SPTJ) SPPG.',
        ],
        'keuangan.bapsd' => [
            'title' => 'BAPSD',
            'description' => 'Berita Acara Pemeriksaan Sisa Dana (BAPSD) SPPG.',
        ],
        'keuangan.stok' => [
            'title' => 'Stok Bahan',
            'description' => 'Pemantauan stok bahan baku dan persediaan SPPG.',
        ],
        'keuangan.laporan-harian' => [
            'title' => 'Laporan Harian Keuangan',
            'description' => 'Laporan harian transaksi keuangan unit SPPG.',
        ],
        'keuangan.laporan-periodik' => [
            'title' => 'Laporan Periodik Keuangan',
            'description' => 'Rekapitulasi laporan periodik keuangan unit SPPG.',
        ],
        'keuangan.survei-harga-pasar' => [
            'title' => 'Survei Harga Pasar',
            'description' => 'Referensi harga pasar dan estimasi pengadaan bahan baku.',
        ],
        'keuangan.survei-harga' => [
            'title' => 'Survei Harga Pasar',
            'description' => 'Referensi harga pasar dan estimasi pengadaan bahan baku.',
        ],
        'keuangan.*' => [
            'title' => 'Persetujuan Keuangan',
            'description' => 'Persetujuan Purchase Order dan pengajuan anggaran SPPG.',
        ],

        // Operasional -> Laporan
        'laporan.laporan-mingguan*' => [
            'title' => 'Laporan Mingguan',
            'description' => 'Kompilasi dokumentasi dan laporan operasional mingguan SPPG.',
        ],
        'laporan.mingguan*' => [
            'title' => 'Laporan Mingguan',
            'description' => 'Kompilasi dokumentasi dan laporan operasional mingguan SPPG.',
        ],
        'laporan.*' => [
            'title' => 'Laporan Harian',
            'description' => 'Laporan harian penyaluran Program Makan Bergizi Gratis (MBG).',
        ],

        // Operasional -> Menu Langsung
        'label.buat' => [
            'title' => 'Buat Label',
            'description' => 'Pembuatan label kemasan dan distribusi makanan SPPG.',
        ],
        'label.daftar' => [
            'title' => 'Daftar Label',
            'description' => 'Arsip dan daftar label distribusi makanan SPPG.',
        ],
        'label.*' => [
            'title' => 'Label Kemasan',
            'description' => 'Pembuatan dan pencetakan label distribusi makanan SPPG.',
        ],
        'residu.*' => [
            'title' => 'Laporan Residu',
            'description' => 'Pencatatan dan pemantauan limbah serta residu harian SPPG.',
        ],
        'keamanan.*' => [
            'title' => 'Keamanan',
            'description' => 'Laporan mutasi, patroli, dan pemantauan keamanan SPPG.',
        ],
        'persuratan.*' => [
            'title' => 'Surat',
            'description' => 'Pengelolaan surat masuk, surat keluar, dan disposisi SPPG.',
        ],

        // Lainnya
        'petunjuk.sop' => [
            'title' => 'SOP - Petunjuk',
            'description' => 'Standar Operasional Prosedur (SOP) resmi penyelenggaraan SPPG.',
        ],
        'sop.*' => [
            'title' => 'SOP - Petunjuk',
            'description' => 'Standar Operasional Prosedur (SOP) resmi penyelenggaraan SPPG.',
        ],
        'petunjuk.juknis' => [
            'title' => 'Juknis - Petunjuk',
            'description' => 'Petunjuk teknis pelaksanaan Program Makan Bergizi Gratis.',
        ],
        'petunjuk.pedoman' => [
            'title' => 'Pedoman - Petunjuk',
            'description' => 'Pedoman operasional dan tata kelola unit SPPG.',
        ],
        'petunjuk.sistem' => [
            'title' => 'Panduan Sistem - Petunjuk',
            'description' => 'Panduan penggunaan sistem aplikasi SIPEGE.',
        ],
        'petunjuk.*' => [
            'title' => 'Petunjuk',
            'description' => 'Kumpulan SOP, juknis, dan pedoman operasional SPPG.',
        ],
        'aset-digital.logo' => [
            'title' => 'Logo - Aset Digital',
            'description' => 'Manajemen logo resmi unit SPPG dan dokumen ekspor.',
        ],
        'aset-digital.denah' => [
            'title' => 'Denah - Aset Digital',
            'description' => 'Arsip denah lokasi dan tata ruang unit SPPG.',
        ],
        'aset-digital.struktur' => [
            'title' => 'Struktur - Aset Digital',
            'description' => 'Struktur organisasi dan bagan kepengurusan SPPG.',
        ],
        'aset-digital.plang-ruangan' => [
            'title' => 'Plang Ruangan - Aset Digital',
            'description' => 'Aset plang dan penanda ruangan unit SPPG.',
        ],
        'aset-digital.poster' => [
            'title' => 'Poster - Aset Digital',
            'description' => 'Poster edukasi dan informasi operasional SPPG.',
        ],
        'aset-digital.kop-dokumen' => [
            'title' => 'Kop Dokumen - Aset Digital',
            'description' => 'Konfigurasi kop surat dan dokumen resmi SPPG.',
        ],
        'aset-digital.lainnya' => [
            'title' => 'Lainnya - Aset Digital',
            'description' => 'Arsip aset digital pendukung unit SPPG lainnya.',
        ],
        'aset-digital.*' => [
            'title' => 'Aset Digital',
            'description' => 'Repositori logo, kop dokumen, denah, dan aset digital SPPG.',
        ],

        // Platform Admin
        'admin.sppg.*' => [
            'title' => 'Kelola SPPG',
            'description' => 'Pengelolaan seluruh Unit SPPG pada platform SIPEGE.',
        ],
        'admin.pengguna.*' => [
            'title' => 'Kelola Pengguna',
            'description' => 'Manajemen akun pengguna dan hak akses platform SIPEGE.',
        ],
        'admin.pengaturan.paket-langganan.*' => [
            'title' => 'Paket Langganan',
            'description' => 'Pengaturan tarif, durasi trial, fitur paket, dan rekening langganan pengguna SIPEGE.',
        ],
        'admin.pengaturan.hak-akses.*' => [
            'title' => 'Hak Akses',
            'description' => 'Pengaturan hak akses modul dan tindakan berdasarkan role, paket, serta jabatan.',
        ],
        'admin.pengaturan.cadangkan-pulihkan.*' => [
            'title' => 'Cadangkan & Pulihkan',
            'description' => 'Pencadangan dan pemulihan basis data sistem SIPEGE.',
        ],
        'admin.pengaturan.layanan.*' => [
            'title' => 'Layanan',
            'description' => 'Konfigurasi layanan basis data, penyimpanan, email, dan AI.',
        ],

        // Work Order
        'work-order.daftar*' => [
            'title' => 'Daftar Work Order',
            'description' => 'Daftar seluruh Work Order operasional dan distribusi SPPG.',
        ],
        'work-order.*' => [
            'title' => 'Buat Work Order',
            'description' => 'Penyusunan dan perencanaan Work Order operasional SPPG.',
        ],
    ];

    /**
     * Menghasilkan metadata lengkap untuk HTML <title> dan OpenGraph/Twitter preview.
     *
     * @return array{title: string, full_title: string, description: string, url: string, image: string}
     */
    public static function forRequest(Request $request): array
    {
        $appName = config('app.name', 'SIPEGE');
        $route = $request->route();
        $routeName = (string) ($route?->getName() ?? '');

        $resolved = self::resolvePublicTokenPage($routeName, $route);

        if (!$resolved && $routeName !== '') {
            $tab = strtolower(trim((string) $request->query('tab', '')));
            if ($tab !== '') {
                $tabRoute = self::resolveRouteWithTab($routeName, $tab);
                if ($tabRoute !== null) {
                    $resolved = $tabRoute;
                }
            }
            if (!$resolved) {
                $resolved = self::matchRouteMap($routeName);
            }
        }

        if (!$resolved) {
            $resolved = self::fallbackFromPath($request->path());
        }

        $title = $resolved['title'];
        $description = $resolved['description'];

        $unitName = $resolved['unit_name'] ?? self::resolveAuthenticatedUnitName($request);
        if ($unitName && !Str::contains($description, $unitName)) {
            $description .= ' (' . $unitName . ')';
        }

        $fullTitle = $title === $appName || Str::contains($title, $appName)
            ? $title
            : $title . ' - ' . $appName;

        return [
            'title' => $title,
            'full_title' => $fullTitle,
            'description' => $description,
            'url' => $request->fullUrl(),
            'image' => asset('images/logo/BGN_LOGO_MAIN.png'),
        ];
    }

    /**
     * Resolusi metadata khusus tautan publik bertoken (menampilkan nama Unit SPPG asli di preview link).
     *
     * @return array{title: string, description: string, unit_name?: string}|null
     */
    private static function resolvePublicTokenPage(string $routeName, mixed $route): ?array
    {
        $token = $route ? (string) ($route->parameter('token') ?? '') : '';
        if ($token === '') {
            return null;
        }

        try {
            if ($routeName === 'keamanan.public-form') {
                $unitNama = UnitSppg::where('token_keamanan', $token)->value('nama');
                $unitLabel = $unitNama ?: 'Unit SPPG';

                return [
                    'title' => 'Formulir Laporan Mutasi Keamanan - ' . $unitLabel,
                    'description' => 'Formulir pelaporan aktivitas dan mutasi keamanan harian petugas ' . $unitLabel . '.',
                    'unit_name' => $unitLabel,
                ];
            }

            if ($routeName === 'keamanan.public-monitoring') {
                $unitNama = UnitSppg::where('token_monitoring', $token)
                    ->orWhere('token_keamanan', $token)
                    ->value('nama');
                $unitLabel = $unitNama ?: 'Unit SPPG';

                return [
                    'title' => 'Monitoring Petugas Keamanan - ' . $unitLabel,
                    'description' => 'Pemantauan status, jadwal jaga, dan laporan keamanan realtime ' . $unitLabel . '.',
                    'unit_name' => $unitLabel,
                ];
            }

            if ($routeName === 'penerimaan.public-form') {
                $unitNama = UnitSppg::where('token_penerimaan', $token)->value('nama');
                $unitLabel = $unitNama ?: 'Unit SPPG';

                return [
                    'title' => 'Form Penerimaan Barang - ' . $unitLabel,
                    'description' => 'Formulir pencatatan penerimaan bahan baku dan barang operasional ' . $unitLabel . '.',
                    'unit_name' => $unitLabel,
                ];
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return array{title: string, description: string}|null
     */
    private static function resolveRouteWithTab(string $routeName, string $tab): ?array
    {
        if (Str::startsWith($routeName, 'gizi.')) {
            return self::ROUTE_MAP['gizi.' . $tab] ?? null;
        }
        if (Str::startsWith($routeName, 'keuangan.')) {
            return self::ROUTE_MAP['keuangan.' . $tab] ?? null;
        }
        if (Str::startsWith($routeName, 'petunjuk.')) {
            return self::ROUTE_MAP['petunjuk.' . $tab] ?? null;
        }
        if (Str::startsWith($routeName, 'aset-digital.')) {
            return self::ROUTE_MAP['aset-digital.' . $tab] ?? null;
        }

        return null;
    }

    /**
     * @return array{title: string, description: string}|null
     */
    private static function matchRouteMap(string $routeName): ?array
    {
        if (isset(self::ROUTE_MAP[$routeName])) {
            return self::ROUTE_MAP[$routeName];
        }

        foreach (self::ROUTE_MAP as $pattern => $meta) {
            if (Str::is($pattern, $routeName)) {
                return $meta;
            }
        }

        return null;
    }

    /**
     * @return array{title: string, description: string}
     */
    private static function fallbackFromPath(string $path): array
    {
        $trimmed = trim($path, '/');
        if ($trimmed === '') {
            return self::ROUTE_MAP['home'];
        }

        $segments = array_values(array_filter(explode('/', $trimmed), function ($seg) {
            return $seg !== '' && !is_numeric($seg) && !Str::isUuid($seg);
        }));

        $last = end($segments) ?: 'SIPEGE';
        $formatted = Str::title(str_replace(['-', '_'], ' ', (string) $last));

        return [
            'title' => $formatted,
            'description' => $formatted . ' pada Sistem Pengelolaan SPPG (SIPEGE).',
        ];
    }

    private static function resolveAuthenticatedUnitName(Request $request): ?string
    {
        try {
            $user = $request->user();
            if (!$user) {
                return null;
            }
            $unit = method_exists($user, 'getCachedUnitSppg')
                ? $user->getCachedUnitSppg()
                : $user->unitSppg;

            return $unit?->nama ?: null;
        } catch (\Throwable) {
            return null;
        }
    }
}
