<?php

namespace App\Services;

use App\Models\User;

class SystemGuideCatalog
{
    /**
     * Daftar lengkap panduan penggunaan fitur SIPEGE yang disusun mengikuti struktur Sidebar terbaru.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return array_values(array_map(
            fn (array $guide) => self::stripInternalKeys($guide),
            self::definitions()
        ));
    }

    /**
     * Mengembalikan daftar panduan sistem yang disesuaikan dengan Role, Paket Langganan,
     * Jabatan, serta izin sub-menu dan tindakan milik pengguna yang sedang masuk.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forUser(?User $user): array
    {
        if (!$user) {
            return self::all();
        }

        $out = [];
        foreach (self::definitions() as $guide) {
            $filtered = self::filterGuideForUser($guide, $user);
            if ($filtered !== null) {
                $out[] = $filtered;
            }
        }

        return $out;
    }

    /**
     * Cari panduan sistem berdasarkan slug atau id tanpa filter user.
     */
    public static function findBySlug(string $slugOrFilename): ?array
    {
        $clean = strtolower(trim(str_replace('.html', '', basename($slugOrFilename))));

        foreach (self::all() as $guide) {
            if (strtolower($guide['slug']) === $clean || strtolower($guide['id']) === $clean) {
                return $guide;
            }
        }

        return null;
    }

    /**
     * Cari panduan sistem berdasarkan slug/id sekaligus memverifikasi hak akses user.
     */
    public static function findBySlugForUser(string $slugOrFilename, ?User $user): ?array
    {
        $clean = strtolower(trim(str_replace('.html', '', basename($slugOrFilename))));

        foreach (self::forUser($user) as $guide) {
            if (strtolower($guide['slug']) === $clean || strtolower($guide['id']) === $clean) {
                return $guide;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function definitions(): array
    {
        return [
            // =================================================================
            // BAGIAN 1: UTAMA -> DASHBOARD, PROFIL & PAKET LANGGANAN
            // =================================================================
            self::buildGuide(
                number: 1,
                code: 'SYS-01',
                slug: 'panduan-dashboard-profil-dan-paket-langganan',
                category: 'Panduan Awal & Dashboard',
                shortTitle: 'Dashboard, Profil & Paket',
                title: 'Panduan Dashboard, Profil Akun, Keamanan 2FA & Paket Langganan',
                menuPath: 'Utama -> Dashboard (plus Menu Akun /profil & /paket-langganan)',
                targetRoute: 'dashboard',
                targetRequires: ['dashboard', 'view'],
                targetLabel: 'Buka Dashboard',
                quickLinks: [
                    ['label' => 'Dashboard Utama', 'route' => 'dashboard', 'requires' => ['dashboard', 'view']],
                    ['label' => 'Profil Akun & 2FA', 'route' => 'profile.index'],
                    ['label' => 'Paket Langganan Unit', 'route' => 'paket-langganan.index'],
                ],
                roleAccess: 'Administrator & Member Unit SPPG (tab & fitur disesuaikan oleh Hak Akses)',
                description: 'Ringkasan operasional unit, 4 kartu keuangan SPPG, modal pengingat kelengkapan wajib, profil akun dengan cek NIK realtime & 2FA, serta status/perpanjangan paket langganan.',
                overview: 'Halaman Dashboard menyajikan profil operasional Unit SPPG, posisi keuangan hari ini, sebaran sasaran KPM, serta data pimpinan unit. Melalui menu akun di pojok kanan atas, setiap pengguna juga mengelola profil pribadi (/profil), autentikasi 2FA, serta melihat rincian dan masa aktif paket langganan unit (/paket-langganan).',
                requires: ['dashboard', null],
                prerequisites: [
                    'Akun pengguna telah terverifikasi email dan terhubung ke Unit SPPG operasional.',
                    ['text' => 'Untuk memperbarui profil unit & pin peta SPPG, pastikan memiliki izin Kelola Profil Unit SPPG.', 'requires' => ['dashboard', 'update_unit']],
                ],
                steps: [
                    [
                        'title' => 'Tinjau Banner Unit SPPG & Modal Kelengkapan Data Unit',
                        'requires' => ['dashboard', 'view'],
                        'detail' => 'Saat masuk ke Dashboard, periksa kartu hero unit di bagian atas (Nama Unit SPPG, Kode SPPG, Status Aktif, Foto Unit 4:3, waktu Terdaftar & Diperbaharui WITA). Jika muncul modal "Kelengkapan Data Unit SPPG", tinjau seluruh item wajib lalu klik tombol "Ya, Mengerti" untuk menutupnya.',
                        'sub_steps' => [
                            'Item yang dipantau modal peringatan: Kepala SPPG, Pengawas Gizi, Pengawas Keuangan, Supplier Belum Lengkap (NIB/PDF NIB/NPWP/PDF NPWP/Bank/Rekening), Saldo Awal Kas & Bank, dan Titik Peta Unit SPPG.',
                            'Modal kelengkapan sengaja dikunci agar tidak tertutup jika mengklik area luar sehingga operator tidak melewatkan kekurangan data kritikal.',
                            'Gunakan tombol pintasan di sebelah kanan item peringatan (misalnya "Lengkapi Supplier") untuk langsung menuju halaman perbaikan.',
                        ],
                        'fields' => ['Hero Unit SPPG', 'Modal Kelengkapan Data Unit SPPG', 'Tombol Ya, Mengerti', 'Statistik KPM Porsi Kecil & Besar'],
                    ],
                    [
                        'title' => 'Pantau 4 Kartu Ringkasan Keuangan SPPG & Pencairan Hari Ini',
                        'requires' => ['dashboard', 'view'],
                        'detail' => 'Di bawah banner utama tersedia panel "Ringkasan Keuangan SPPG" yang menampilkan posisi kas unit per hari berjalan dalam zona waktu WITA beserta Arus Kas Bersih Hari Ini.',
                        'sub_steps' => [
                            'Kartu 1: Saldo Akhir (Kas & Bank) beserta informasi Saldo Awal.',
                            'Kartu 2: Uang Masuk Hari Ini (penerimaan & transaksi masuk hari berjalan).',
                            'Kartu 3: Uang Keluar Hari Ini (belanja operasional & pengeluaran hari berjalan).',
                            'Kartu 4: Transaksi Tertunda (jumlah transaksi yang masih menunggu penyelesaian).',
                            'Jika akun Anda mendapat hak akses Keuangan, tombol "Penyesuaian", "Transaksi", dan "Lihat Buku Kas Umum & Transaksi Lengkap" dapat langsung diklik.',
                        ],
                        'fields' => ['Saldo Akhir (Kas & Bank)', 'Uang Masuk Hari Ini', 'Uang Keluar Hari Ini', 'Transaksi Tertunda', 'Arus Kas Bersih Hari Ini'],
                    ],
                    [
                        'title' => 'Jelajahi 5 Tab Informasi Unit, Pimpinan & Sebaran KPM',
                        'requires_any' => [
                            ['dashboard', 'tab_overview'],
                            ['dashboard', 'tab_profile'],
                            ['dashboard', 'tab_pengawas_gizi'],
                            ['dashboard', 'tab_pengawas_keuangan'],
                            ['dashboard', 'tab_maps'],
                        ],
                        'detail' => 'Gunakan bar tab di Dashboard untuk berpindah antar data Unit SPPG, Kepala SPPG, Pengawas Gizi, Pengawas Keuangan, dan Peta & Geospasial.',
                        'sub_steps' => [
                            'Tab Data Unit SPPG: alamat unit, status operasional, foto bangunan 4:3, serta profil ringkas unit.',
                            'Tab Data Kepala SPPG, Data Pengawas Gizi, & Data Pengawas Keuangan: identitas pejabat penanggung jawab yang terhubung langsung dengan Daftar Petugas.',
                            'Tab Peta & Geospasial: visualisasi koordinat lokasi dapur SPPG terhadap sebaran seluruh titik penerima manfaat (KPM).',
                        ],
                        'fields' => ['Tab Data Unit SPPG', 'Tab Data Kepala SPPG', 'Tab Data Pengawas Gizi', 'Tab Data Pengawas Keuangan', 'Tab Peta & Geospasial'],
                    ],
                    [
                        'title' => 'Perbarui Data Unit SPPG, Pin Peta & Foto Unit 4:3',
                        'requires' => ['dashboard', 'update_unit'],
                        'detail' => 'Klik "Edit Data Unit" pada tab Data Unit SPPG untuk melengkapi alamat administratif, kode yayasan/SPPG, koordinat latitude/longitude pada peta interaktif, dan mengunggah foto unit rasio 4:3.',
                        'fields' => ['Nama Unit SPPG', 'Alamat Lengkap & Wilayah', 'Koordinat Peta Unit', 'Foto Unit 4:3'],
                    ],
                    [
                        'title' => 'Lengkapi Profil Pribadi, Cek NIK Realtime & Aktifkan 2FA (/profil)',
                        'requires' => ['dashboard', 'update_profile'],
                        'detail' => 'Klik menu nama Anda di pojok kanan atas lalu pilih "Profil & Akun". Di sini Anda memperbarui biodata lengkap, memeriksa keunikan NIK secara realtime langsung pada kolom input, mengganti kata sandi, dan mengaktifkan Autentikasi 2 Langkah (2FA).',
                        'sub_steps' => [
                            'Jika akun Anda adalah Role Member atau pejabat SPPG yang terdaftar sebagai Petugas, perubahan data diri di Profil/Dashboard akan otomatis disinkronkan ke Daftar Petugas.',
                            'Kolom NIK 16 digit memvalidasi langsung ke server apakah NIK sudah digunakan akun/petugas lain sebelum tombol Simpan ditekan.',
                            'Aktifkan 2FA menggunakan aplikasi Authenticator (Google Authenticator/Authy) lalu simpan Recovery Codes di tempat aman.',
                        ],
                        'fields' => ['NIK 16 Digit Realtime', 'NIP & Biodata Lengkap', 'Alamat KTP & Domisili', 'Kata Sandi Baru', 'Two-Factor Authentication (2FA)'],
                    ],
                    [
                        'title' => 'Cek Informasi & Perpanjang Paket Langganan (/paket-langganan)',
                        'requires' => ['dashboard', 'view'],
                        'detail' => 'Di halaman Profil maupun menu Paket Langganan (/paket-langganan), Anda dapat memantau paket aktif (Trial, Basic, Standart, atau Pro), daftar fitur yang didapat, tanggal mulai, dan tanggal berakhir dalam WITA.',
                        'sub_steps' => [
                            'Akun cabang/Member di bawah satu Unit SPPG otomatis mewarisi status dan paket dari akun induk/root SPPG.',
                            'Untuk memperpanjang atau naik paket, buka halaman Paket Langganan -> pilih paket -> tinjau estimasi tanggal masa berlaku baru -> unggah bukti transfer sesuai nominal.',
                            'Pengajuan perpanjangan akan ditinjau Superadmin sebelum masa aktif diperbarui.',
                        ],
                        'fields' => ['Nama Paket & Status', 'Masa Berlaku (WITA)', 'Fitur Didapat vs Tidak Didapat', 'Ajukan Perpanjangan Paket'],
                    ],
                ],
                rules: [
                    'Seluruh format tanggal dan jam sistem diseragamkan menggunakan format Indonesia dan zona waktu WITA.',
                    'Jika akun Member berada di bawah induk SPPG dengan masa aktif habis, akses akan tertahan hingga akun induk melakukan perpanjangan.',
                    'NIK dan Email tidak boleh ganda dengan pengguna/petugas aktif lain di sistem.',
                ],
                outputs: 'Profil unit, pejabat SPPG, profil akun pribadi (2FA aktif), serta status paket langganan terdokumentasi akurat dan siap digunakan oleh seluruh modul operasional.',
            ),

            // =================================================================
            // BAGIAN 2: UTAMA -> DATA MASTER
            // =================================================================
            self::buildGuide(
                number: 2,
                code: 'SYS-02',
                slug: 'panduan-data-master-petugas',
                category: 'Panduan Data Master',
                shortTitle: 'Data Master: Petugas',
                title: 'Panduan Data Master: Manajemen Petugas, Akun Member & Excel',
                menuPath: 'Utama -> Data Master -> Petugas',
                targetRoute: 'petugas.index',
                targetLabel: 'Buka Data Petugas',
                quickLinks: [
                    ['label' => 'Data Petugas', 'route' => 'petugas.index'],
                ],
                roleAccess: 'Administrator & Member berizin Data Master -> Petugas',
                description: 'Pengelolaan database relawan & staf SPPG, pemisahan tabel Petugas Aktif vs Nonaktif, pembuatan akun login Member, snapshot historis per tanggal, serta Export/Import Excel 2 tahap.',
                overview: 'Menu Data Master -> Petugas menyimpan seluruh profil personel dapur SPPG beserta jabatan, jadwal shift, gaji harian BGN & iuran BPJS TK, serta rekening BNI. Mulai versi terbaru, petugas Nonaktif ditampilkan pada tabel terpisah di bawah tabel Petugas Aktif.',
                requires: ['data_master', 'menu_petugas'],
                prerequisites: [
                    'Siapkan KTP (NIK 16 digit unik), email aktif berformat valid, jabatan sesuai 14 jabatan standar SPPG, jam shift, nominal gaji harian/BPJS TK, dan nomor rekening BNI.',
                ],
                steps: [
                    [
                        'title' => 'Tambah atau Perbarui Data Petugas SPPG',
                        'requires' => ['data_master', 'create'],
                        'detail' => 'Klik "+ Tambah Petugas" (atau ikon Edit pada baris petugas). Isikan identitas lengkap, NIK (dicek keunikannya secara realtime), email valid, pilihan Jabatan kanonik, Tanggal Lahir (umur dihitung otomatis), Jadwal Shift, Gaji Harian BGN, BPJS TK, Nomor Rekening BNI, serta Status Aktif/Nonaktif.',
                        'sub_steps' => [
                            'Gunakan tombol salin "Alamat Domisili = Alamat KTP" bila tempat tinggal sama.',
                            'Kolom Total Harian dihitung otomatis dari Gaji Harian BGN dan komponen BPJS TK.',
                        ],
                        'fields' => ['NIK 16 Digit (Cek Realtime)', 'Email Aktif', 'Jabatan (14 Pilihan Baku)', 'Jam Shift', 'Gaji Harian & BPJS TK', 'No. Rekening BNI', 'Status Aktif/Nonaktif'],
                    ],
                    [
                        'title' => 'Kelola Tabel Terpisah Petugas Aktif & Nonaktif serta Snapshot Tanggal',
                        'detail' => 'Gunakan filter pencarian/jabatan serta pemilih tanggal "Lihat Data per Tanggal" (Snapshot Historis) untuk meninjau komposisi petugas yang berlaku pada tanggal tertentu. Petugas berstatus Nonaktif otomatis terpisah ke tabel khusus "Petugas Nonaktif".',
                        'sub_steps' => [
                            'Pemisahan tabel Aktif & Nonaktif memastikan tim aktif mudah dipantau tanpa tercampur data petugas yang sudah berhenti.',
                            'Riwayat snapshot berguna untuk melacak perubahan gaji atau status petugas pada periode lampau.',
                        ],
                        'fields' => ['Tabel Petugas Aktif', 'Tabel Petugas Nonaktif', 'Filter Jabatan', 'Lihat Data per Tanggal (Snapshot)'],
                    ],
                    [
                        'title' => 'Buat & Kirim Ulang Akun Login Member untuk Petugas',
                        'requires' => ['data_master', 'create_account'],
                        'detail' => 'Pada baris petugas yang memiliki email valid dan belum memiliki akun login (atau perlu kirim ulang tautan atur sandi), klik menu aksi -> "Buat Akun Login" / "Kirim Ulang Aktivasi".',
                        'sub_steps' => [
                            'Akun baru berstatus Role Member dengan Jabatan sesuai data petugas tersebut dan otomatis mewarisi Paket Langganan dari induk SPPG.',
                            'Email berisi tautan setup password akan dikirim agar petugas dapat login ke SIPEGE.',
                        ],
                        'fields' => ['Tombol Buat Akun Member', 'Kirim Ulang Setup Password', 'Sinkronisasi Jabatan Otomatis'],
                    ],
                    [
                        'title' => 'Export Excel, Unduh Template & Import 2 Tahap (Validasi Dulu -> Import)',
                        'requires_any' => [['data_master', 'export'], ['data_master', 'import']],
                        'detail' => 'Gunakan tombol "Export" untuk mengunduh file "Data Petugas {Nama SPPG} {DD-MM-YYYY}.xlsx" atau tombol "Import" untuk mengunduh "Template Import Petugas SIPEGE.xlsx" lalu melakukan proses validasi dan unggah massal.',
                        'sub_steps' => [
                            'Template Excel mengunci kolom Jabatan, Jenis Kelamin, Agama, Pendidikan, Status Perkawinan, dan Status dengan Dropdown resmi serta memvalidasi format Email langsung di sel Excel.',
                            'Kolom Umur dan Total Harian di Excel otomatis terisi menggunakan rumus Excel begitu Tanggal Lahir / Gaji diisi.',
                            'Tahap 1: Pilih file, Mode Sinkronisasi (Upsert / Tambah Baru Saja / Perbarui Saja), Tanggal Berlaku Efektif & Catatan Riwayat, lalu klik "Validasi File Excel". Sistem memeriksa baris error sebelum data disentuh.',
                            'Tahap 2: Setelah hasil validasi dinyatakan aman (atau setelah baris salah diperbaiki), klik "Proses Import Excel".',
                        ],
                        'fields' => ['Data Petugas {Nama SPPG} {DD-MM-YYYY}.xlsx', 'Template Import Petugas SIPEGE.xlsx', 'Validasi Email & Dropdown Excel', 'Validasi Dulu -> Import'],
                    ],
                ],
                rules: [
                    'NIK dan Email petugas wajib unik dan format email harus valid (validasi aktif di form, Excel, dan server).',
                    'Jabatan menentukan izin akses modul bila petugas dibuatkan akun Member.',
                    'Untuk melihat Rekap Kehadiran, Rekap Bonus, dan Pembayaran Gaji, gunakan menu Laporan -> Laporan Petugas.',
                ],
                outputs: 'Database Petugas Aktif & Nonaktif terpisah rapi, akun Member tersinkron jabatan/paket, serta berkas Excel Export/Import tervalidasi.',
            ),

            self::buildGuide(
                number: 3,
                code: 'SYS-03',
                slug: 'panduan-data-master-kategori-dan-daftar-kpm',
                category: 'Panduan Data Master',
                shortTitle: 'Kategori & Daftar KPM',
                title: 'Panduan Data Master: Kategori KPM & Daftar KPM (Export/Import 3-Sheet)',
                menuPath: 'Utama -> Data Master -> Kategori KPM & Daftar KPM',
                targetRoute: 'penerima-manfaat.daftar-kpm',
                targetRequires: ['data_master', 'menu_daftar_kpm'],
                targetLabel: 'Buka Daftar KPM',
                quickLinks: [
                    ['label' => 'Kategori KPM', 'route' => 'penerima-manfaat.kategori-kpm.index', 'requires' => ['data_master', 'menu_kategori_kpm']],
                    ['label' => 'Daftar KPM', 'route' => 'penerima-manfaat.daftar-kpm', 'requires' => ['data_master', 'menu_daftar_kpm']],
                ],
                roleAccess: 'Administrator & Member berizin Data Master -> Kategori KPM / Daftar KPM',
                description: 'Pengaturan kategori pagu porsi BGN (Rp 8.000 & Rp 10.000), pendataan lembaga/sasaran KPM, sub-kategori L/P & alergi, pin koordinat GPS, serta Export/Import Excel 3-Sheet tanpa JSON.',
                overview: 'Menu Kategori KPM dan Daftar KPM menjadi dasar perhitungan total porsi harian, pagu anggaran di Gizi/Keuangan, distribusi pengemudi, hingga sebaran peta di Dashboard. Kedua menu dilengkapi Export & Template Import Excel dengan rumus hitung otomatis serta validasi 2 tahap.',
                requiresAny: [['data_master', 'menu_kategori_kpm'], ['data_master', 'menu_daftar_kpm']],
                prerequisites: [
                    ['text' => 'Pastikan Kategori KPM beserta Pagu per Porsi sudah sesuai standar BGN sebelum mendaftarkan sasaran di Daftar KPM.', 'requires' => ['data_master', 'menu_kategori_kpm']],
                    ['text' => 'Siapkan data nama sekolah/posyandu, jumlah penerima per sub-kategori (Laki-laki & Perempuan), catatan alergi, kontak PIC, koordinat GPS, dan rekening insentif (jika ada).', 'requires' => ['data_master', 'menu_daftar_kpm']],
                ],
                steps: [
                    [
                        'title' => 'Kelola Kategori KPM & Pagu Standar BGN',
                        'requires' => ['data_master', 'menu_kategori_kpm'],
                        'detail' => 'Buka Data Master -> Kategori KPM. Kartu statistik interaktif di atas dapat diklik untuk menyaring "Semua", "Porsi Kecil (Rp 8.000)", atau "Porsi Besar (Rp 10.000)". Klik "+ Tambah Kategori" untuk menambah kategori baru atau "Reset ke Default" untuk mengembalikan daftar baku BGN.',
                        'fields' => ['Nama Kategori KPM', 'Pagu per Porsi (Rp)', 'Tipe Porsi (Kecil/Besar)', 'Deskripsi Sasaran', 'Status Aktif', 'Tombol Reset ke Default'],
                    ],
                    [
                        'title' => 'Export & Import Excel Kategori KPM (Validasi 2 Tahap)',
                        'requires_all' => [['data_master', 'menu_kategori_kpm']],
                        'requires_any' => [['data_master', 'export'], ['data_master', 'import']],
                        'detail' => 'Unduh data melalui "Export Excel" ("Data Kategori KPM {Nama SPPG} {DD-MM-YYYY}.xlsx") atau unduh "Template Import Kategori KPM SIPEGE.xlsx". Tipe Porsi & Status telah dikunci dropdown dan tervalidasi sebelum import.',
                        'fields' => ['Data Kategori KPM {Nama SPPG} {DD-MM-YYYY}.xlsx', 'Template Import Kategori KPM SIPEGE.xlsx', 'Validasi File Excel -> Import'],
                    ],
                    [
                        'title' => 'Tambah & Lengkapi Daftar KPM (Identitas, Peta GPS, Sub-Kategori & Alergi)',
                        'requires' => ['data_master', 'menu_daftar_kpm'],
                        'detail' => 'Buka Data Master -> Daftar KPM -> "+ Tambah Penerima Manfaat". Isi identitas lembaga/kelompok sasaran, pilih Kategori KPM, atur titik lokasi peta GPS, isi rincian jumlah L/P tiap kelas/sub-kategori, catat daftar alergi spesifik siswa/penerima, serta data PIC & Rekening Insentif.',
                        'sub_steps' => [
                            'Total penerima (Laki-laki, Perempuan, dan Total Porsi) dihitung otomatis dari penjumlahan baris Rincian Sub Kategori.',
                            'Data Alergi disimpan terstruktur (nama penerima/kelas, pemicu alergi, kategori/alternatif) agar muncul otomatis pada Rancang Menu Gizi dan Label Kemasan.',
                        ],
                        'fields' => ['Identitas & NPSN/Kode Lembaga', 'Kategori KPM', 'Pin Peta Koordinat GPS', 'Rincian Sub Kategori (L/P)', 'Daftar Alergi', 'Kontak PIC & Rekening Insentif'],
                    ],
                    [
                        'title' => 'Export & Import Excel Daftar KPM (3-Sheet Rapi Tanpa JSON & Rumus Otomatis)',
                        'requires_all' => [['data_master', 'menu_daftar_kpm']],
                        'requires_any' => [['data_master', 'export'], ['data_master', 'import']],
                        'detail' => 'Workbook Daftar KPM disusun menjadi 3 sheet agar mudah diisi pengguna awam tanpa teks mentah JSON sama sekali, lengkap dengan rumus Excel otomatis dan validasi 2 tahap.',
                        'sub_steps' => [
                            'Sheet 1 ("Daftar KPM"): data utama lembaga, Kategori (dropdown), Jenis Porsi (VLOOKUP otomatis dari sheet Referensi), Harga Porsi, Total L/P/Jumlah (SUMIF otomatis dari Sheet 2), Jumlah Alergi (COUNTIF otomatis dari Sheet 3), Status GPS, dan validasi format Email PIC.',
                            'Sheet 2 ("Rincian Sub Kategori"): isi per kelas/kelompok (Nama KPM dengan dropdown merujuk Sheet 1, Sub Kategori, Jumlah L, Jumlah P, Total Baris otomatis =L+P).',
                            'Sheet 3 ("Rincian Alergi"): isi daftar individu alergi (Nama KPM dropdown, Nama Penerima/Kelas, Jenis Alergi, Alternatif Menu/Catatan).',
                            'Unggah pada modal Import Excel -> klik "Validasi File Excel" untuk memeriksa duplikasi/referensi sheet -> klik "Proses Import Excel".',
                        ],
                        'fields' => ['Sheet 1 Daftar KPM', 'Sheet 2 Rincian Sub Kategori', 'Sheet 3 Rincian Alergi', 'Rumus Otomatis VLOOKUP/SUMIF/COUNTIF', 'Validasi 2 Tahap'],
                    ],
                ],
                rules: [
                    'Pastikan Nama KPM pada Sheet 2 & Sheet 3 sama persis dengan dropdown Nama KPM dari Sheet 1 agar rincian & alergi tertaut utuh.',
                    'Untuk melihat Rekap Distribusi dan Pembayaran Insentif KPM, buka menu Laporan -> Laporan PM.',
                ],
                outputs: 'Master Kategori KPM & Daftar KPM utuh (termasuk rincian L/P, alergi, dan pin koordinat) yang terhubung ke Gizi, Label Kemasan, Dashboard Peta, dan Laporan PM.',
            ),

            self::buildGuide(
                number: 4,
                code: 'SYS-04',
                slug: 'panduan-data-master-supplier',
                category: 'Panduan Data Master',
                shortTitle: 'Data Master: Supplier',
                title: 'Panduan Data Master: Supplier & Kelengkapan Berkas Legalitas',
                menuPath: 'Utama -> Data Master -> Supplier',
                targetRoute: 'supplier.index',
                targetLabel: 'Buka Data Supplier',
                quickLinks: [
                    ['label' => 'Data Supplier', 'route' => 'supplier.index'],
                ],
                roleAccess: 'Administrator & Member berizin Data Master -> Supplier',
                description: 'Pengelolaan database pemasok, pemantauan 8 komponen legalitas wajib (NIB, PDF NIB, NPWP, PDF NPWP, Rekening), filter Belum Lengkap, snapshot tanggal, dan Export/Import Excel Pakem.',
                overview: 'Menu Data Master -> Supplier mencatat identitas pemasok bahan baku maupun operasional beserta berkas legalitas dan rekening pembayaran. Kelengkapan data supplier dipantau langsung oleh sistem peringatan Dashboard.',
                requires: ['data_master', 'menu_supplier'],
                prerequisites: [
                    'Siapkan data identitas supplier (Nama Usaha, Kategori, Alamat, PIC, Telepon, Email), Nomor & file PDF NIB, Nomor & file PDF NPWP, serta Bank & Nomor Rekening.',
                ],
                steps: [
                    [
                        'title' => 'Tambah / Ubah Data Supplier & Unggah PDF NIB/NPWP',
                        'requires' => ['data_master', 'create'],
                        'detail' => 'Klik "+ Tambah Supplier" atau tombol Edit. Isikan identitas supplier, lalu unggah file PDF NIB dan PDF NPWP (sistem mendukung pratinjau langsung serta menjaga ukuran berkas agar efisien).',
                        'sub_steps' => [
                            'Pastikan 8 komponen wajib terpenuhi agar tidak masuk hitungan Belum Lengkap: NIB, PDF NIB, Nama Sesuai NIB, NPWP, PDF NPWP, Nama Bank, No. Rekening, dan Pemilik Rekening.',
                        ],
                        'fields' => ['Nama & Kategori Supplier', 'NIB & PDF NIB', 'Nama Sesuai NIB', 'NPWP & PDF NPWP', 'Bank, No. Rekening & Pemilik Rekening'],
                    ],
                    [
                        'title' => 'Gunakan Filter Belum Lengkap & Snapshot Tanggal',
                        'detail' => 'Klik tab/filter "Belum Lengkap" untuk segera melacak supplier yang berkas NIB/NPWP atau rekeningnya masih kosong, atau pilih "Lihat Data per Tanggal" untuk memantau riwayat data.',
                        'fields' => ['Filter Belum Lengkap', 'Badge Jumlah Belum Lengkap di Sidebar', 'Snapshot per Tanggal'],
                    ],
                    [
                        'title' => 'Export & Import Excel Pakem Supplier (2 Tahap Validasi)',
                        'requires_any' => [['data_master', 'export'], ['data_master', 'import']],
                        'detail' => 'Gunakan Export ("Data Supplier {Nama SPPG} {DD-MM-YYYY}.xlsx") atau Template ("Template Import Supplier SIPEGE.xlsx") berisi 21 kolom terstruktur lengkap dengan dropdown kategori/bank/status, validasi format Email, serta Status Kelengkapan otomatis.',
                        'sub_steps' => [
                            'Saat Import Excel, lakukan tahap "Validasi File Excel" terlebih dahulu untuk melihat laporan baris valid/error sebelum mengeksekusi import ke database.',
                        ],
                        'fields' => ['Data Supplier {Nama SPPG} {DD-MM-YYYY}.xlsx', 'Template Import Supplier SIPEGE.xlsx', 'Validasi 2 Tahap'],
                    ],
                ],
                rules: [
                    'Supplier dengan 8 komponen wajib yang belum lengkap akan muncul di notifikasi Dashboard dan badge angka pada Sidebar Data Master.',
                    'Berkas PDF NIB/NPWP tetap diunggah per unit secara terisolasi melalui antarmuka web (Excel menyimpan metadata teks & nomor legalitas).',
                ],
                outputs: 'Daftar Supplier lengkap dengan status legalitas tervalidasi siap dipilih di RAB, Pembelanjaan, dan Pembayaran Keuangan.',
            ),

            self::buildGuide(
                number: 5,
                code: 'SYS-05',
                slug: 'panduan-data-master-periode',
                category: 'Panduan Data Master',
                shortTitle: 'Data Master: Periode',
                title: 'Panduan Data Master: Periode Operasional & Penyesuaian',
                menuPath: 'Utama -> Data Master -> Periode',
                targetRoute: 'periode.index',
                targetLabel: 'Buka Data Periode',
                quickLinks: [
                    ['label' => 'Daftar Periode', 'route' => 'periode.index'],
                ],
                roleAccess: 'Administrator & Member berizin Data Master -> Periode',
                description: 'Pengaturan siklus periode operasional SPPG, 5 tab filter status, penyesuaian jadwal, visibilitas list modul, dan Export/Import Excel dengan Status & Durasi otomatis.',
                overview: 'Periode menjadi pengikat waktu operasional pada perencanaan Gizi (Work Order), pembukuan Keuangan, hingga Laporan. Anda dapat memisahkan periode yang ditampilkan atau disembunyikan pada dropdown seluruh modul.',
                requires: ['data_master', 'menu_periode'],
                prerequisites: [
                    'Tentukan nama periode/tahap, tanggal mulai, dan tanggal selesai dalam format tanggal yang konsisten.',
                ],
                steps: [
                    [
                        'title' => 'Buat Periode Operasional & Gunakan 5 Tab Status',
                        'requires' => ['data_master', 'create'],
                        'detail' => 'Klik "+ Tambah Periode", masukkan Nama Periode, Tanggal Mulai, Tanggal Selesai, dan pilih apakah ditampilkan di list modul lain. Gunakan 5 tab di halaman ("Semua", "Aktif Berjalan", "Akan Datang", "Selesai", "Ditampilkan") untuk navigasi cepat.',
                        'fields' => ['Nama Periode', 'Tanggal Mulai', 'Tanggal Selesai', 'Toggle Tampil di List', '5 Tab Status'],
                    ],
                    [
                        'title' => 'Lakukan Penyesuaian & Toggle Visibilitas Periode',
                        'requires' => ['data_master', 'update'],
                        'detail' => 'Klik tombol "Penyesuaian Periode" atau ikon toggle "Tampil di List" pada baris periode jika ingin memindahkan rentang tanggal aktif atau menyembunyikan periode lama dari pilihan dropdown transaksi.',
                        'fields' => ['Penyesuaian Periode', 'Toggle Tampil di List'],
                    ],
                    [
                        'title' => 'Export & Import Excel Periode (Rumus Status & Durasi Otomatis)',
                        'requires_any' => [['data_master', 'export'], ['data_master', 'import']],
                        'detail' => 'Unduh "Data Periode {Nama SPPG} {DD-MM-YYYY}.xlsx" atau "Template Import Periode SIPEGE.xlsx". Di dalam Excel, kolom Durasi (Hari) dan Status Otomatis (Aktif Berjalan / Akan Datang / Selesai) otomatis terhitung memakai rumus tanggal Excel. Lakukan Validasi Dulu sebelum Import.',
                        'fields' => ['Rumus Durasi & Status Otomatis', 'Validasi File Excel -> Import'],
                    ],
                ],
                rules: [
                    'Tanggal Selesai tidak boleh lebih awal dari Tanggal Mulai.',
                    'Menyembunyikan periode dari "Tampil di List" tidak menghapus transaksi historis pada periode tersebut.',
                ],
                outputs: 'Daftar periode operasional tersinkron rapi ke Gizi, Keuangan, Persuratan, dan Laporan.',
            ),

            self::buildGuide(
                number: 6,
                code: 'SYS-06',
                slug: 'panduan-data-master-kas-bank',
                category: 'Panduan Data Master',
                shortTitle: 'Data Master: Kas & Bank',
                title: 'Panduan Data Master: Kas & Bank (Rekening VA & Saldo Awal)',
                menuPath: 'Utama -> Data Master -> Kas & Bank',
                targetRoute: 'kas-bank.index',
                targetLabel: 'Buka Kas & Bank',
                quickLinks: [
                    ['label' => 'Kas & Bank', 'route' => 'kas-bank.index'],
                ],
                roleAccess: 'Administrator & Member berizin Data Master -> Kas & Bank',
                description: 'Pengelolaan 1 Rekening Virtual Account (VA) Resmi Unit SPPG, pencatatan & penguncian Saldo Awal Kas/Bank, serta Export/Import Excel 2-Sheet.',
                overview: 'Menu Data Master -> Kas & Bank memastikan hanya 1 Rekening Virtual Account (VA) resmi BGN Unit SPPG yang aktif digunakan dan menjadi patokan Saldo Awal pada kartu Keuangan di Dashboard serta Buku Pembantu Keuangan.',
                requires: ['data_master', 'menu_kas_bank'],
                prerequisites: [
                    'Siapkan nomor Virtual Account (VA) resmi unit SPPG beserta nama bank, cabang, pemilik rekening, dan nominal Saldo Awal resmi.',
                ],
                steps: [
                    [
                        'title' => 'Daftarkan & Aktifkan 1 Rekening VA Resmi SPPG',
                        'requires' => ['data_master', 'create'],
                        'detail' => 'Pada Tab Rekening Bank, klik tambah/edit rekening untuk mengisi Nama Bank, Nomor Rekening / VA, Atas Nama / Unit SPPG, Kantor Cabang, serta menandai sebagai Rekening Utama Aktif.',
                        'fields' => ['Nama Bank', 'Nomor Rekening / VA', 'Atas Nama', 'Cabang Bank', 'Status Utama (1 VA Aktif)'],
                    ],
                    [
                        'title' => 'Catat & Kunci Saldo Awal Unit',
                        'requires' => ['data_master', 'update'],
                        'detail' => 'Buka Tab Saldo Awal untuk menginput nominal Saldo Awal kas/bank unit, tanggal efektif saldo, dan catatan. Kunci saldo awal setelah diverifikasi agar histori pembukuan terlindungi.',
                        'fields' => ['Nominal Saldo Awal', 'Tanggal Berlaku', 'Rekening Terkait', 'Kunci Saldo Awal'],
                    ],
                    [
                        'title' => 'Export & Import Excel 2-Sheet Kas & Bank',
                        'requires_any' => [['data_master', 'export'], ['data_master', 'import']],
                        'detail' => 'Gunakan Export ("Data Kas dan Bank {Nama SPPG} {DD-MM-YYYY}.xlsx") atau Template ("Template Import Kas dan Bank SIPEGE.xlsx") yang memuat 2 sheet terpisah ("Rekening Bank" dan "Saldo Awal"), validasi otomatis kode/nominal, dan mekanisme Validasi Dulu -> Import.',
                        'fields' => ['Sheet Rekening Bank', 'Sheet Saldo Awal', 'Validasi 2 Tahap'],
                    ],
                ],
                rules: [
                    'Unit SPPG hanya boleh memiliki maksimal 1 rekening VA resmi aktif utama.',
                    'Saldo Awal di halaman ini otomatis terbaca oleh Dashboard Ringkasan Keuangan dan Buku Kas Umum.',
                ],
                outputs: 'Rekening VA tunggal resmi dan Saldo Awal terkunci menjadi fondasi seluruh transaksi & pembukuan SPPG.',
            ),

            // =================================================================
            // BAGIAN 3: OPERASIONAL -> PENERIMAAN & GIZI
            // =================================================================
            self::buildGuide(
                number: 7,
                code: 'SYS-07',
                slug: 'panduan-operasional-penerimaan',
                category: 'Panduan Operasional & Gizi',
                shortTitle: 'Operasional: Penerimaan',
                title: 'Panduan Operasional: Penerimaan Bahan Baku, Foto Bukti & Form Mandiri',
                menuPath: 'Operasional -> Penerimaan',
                targetRoute: 'penerimaan.index',
                targetLabel: 'Buka Penerimaan',
                quickLinks: [
                    ['label' => 'Daftar Penerimaan', 'route' => 'penerimaan.index'],
                ],
                roleAccess: 'Administrator & seluruh Member Unit SPPG (aksi hapus & token dibatasi per jabatan)',
                description: 'Pencatatan penerimaan barang masuk harian (multi-item), kaitan Work Order, unggah 1-10 foto bukti per item, link mandiri pos penerimaan (/lapor-penerimaan), dan PDF A4 WITA.',
                overview: 'Modul Operasional -> Penerimaan digunakan untuk mencatat setiap kedatangan bahan baku maupun barang operasional di dapur SPPG, melampirkan dokumentasi foto kondisi barang saat diterima, dan memfasilitasi pelaporan cepat oleh petugas penerima melalui tautan token mandiri.',
                requires: ['penerimaan', null],
                prerequisites: [
                    'Jika penerimaan merujuk belanja harian, pastikan Work Order atau catatan PO sudah tersedia.',
                    'Gunakan kamera/foto barang dalam kondisi jelas beserta timbangan atau surat jalan supplier.',
                ],
                steps: [
                    [
                        'title' => 'Catat Penerimaan Barang Baru (Multi-Item)',
                        'requires' => ['penerimaan', 'create'],
                        'detail' => 'Klik "+ Catat Penerimaan". Pilih Tanggal Terima, Jam (WITA), Supplier/Sumber, kaitkan ke Work Order bila ada, lalu tambahkan daftar barang yang diterima (nama bahan, qty, satuan, kondisi barang).',
                        'fields' => ['Tanggal & Jam WITA', 'Work Order Terkait', 'Supplier', 'Daftar Item (Nama, Qty, Satuan, Kondisi)'],
                    ],
                    [
                        'title' => 'Unggah & Kelola 1 s.d. 10 Foto Bukti per Item',
                        'requires' => ['penerimaan', 'update'],
                        'detail' => 'Unggah minimal 1 dan maksimal 10 foto bukti pada tiap item penerimaan sebagai validasi kualitas kesegaran/timbangan sebelum barang masuk ke pengolahan atau ruang penyimpanan.',
                        'fields' => ['Foto Barang (1-10 per Item)', 'Ubah / Ganti Foto Bukti'],
                    ],
                    [
                        'title' => 'Bagikan & Regenerate Tautan Form Mandiri (/lapor-penerimaan)',
                        'requires' => ['penerimaan', 'manage_token'],
                        'detail' => 'Klik tombol "Tautan Form Mandiri" untuk menyalin URL publik bertoken (/lapor-penerimaan) agar petugas penerimaan di lapangan bisa melapor langsung dari HP. Gunakan tombol "Regenerate Token" kapan saja untuk menonaktifkan tautan lama.',
                        'fields' => ['Salin Link Form Mandiri', 'QR Code Form Mandiri', 'Regenerate Token'],
                    ],
                    [
                        'title' => 'Filter Riwayat & Unduh Laporan PDF A4 Landscape WITA',
                        'requires' => ['penerimaan', 'export'],
                        'detail' => 'Gunakan filter rentang tanggal atau pencarian nama bahan/supplier, lalu klik "Unduh PDF" untuk mencetak berita acara penerimaan format A4 Landscape lengkap dengan foto bukti dan stempel waktu WITA.',
                        'fields' => ['Filter Tanggal & Pencarian', 'Export PDF A4 Landscape WITA'],
                    ],
                ],
                rules: [
                    'Setiap foto bukti dikompresi otomatis saat diunggah agar hemat kuota storage unit SPPG.',
                    'Menghapus catatan penerimaan dan foto hanya dapat dilakukan oleh jabatan yang memiliki izin Hapus.',
                ],
                outputs: 'Log penerimaan harian terverifikasi foto, tautan pelaporan mandiri aman bertoken, dan laporan PDF siap arsip.',
            ),

            self::buildGuide(
                number: 8,
                code: 'SYS-08',
                slug: 'panduan-gizi-pangan-analisa-kalender-resep',
                category: 'Panduan Operasional & Gizi',
                shortTitle: 'Gizi: Pangan, Analisa & Resep',
                title: 'Panduan Gizi: Database Pangan, Analisa PM, Kalender Menu & Resep',
                menuPath: 'Operasional -> Gizi',
                targetRoute: 'gizi.database-pangan',
                targetRequires: ['gizi', 'menu_database_pangan'],
                targetLabel: 'Buka Database Pangan',
                quickLinks: [
                    ['label' => 'Database Pangan', 'route' => 'gizi.database-pangan', 'requires' => ['gizi', 'menu_database_pangan']],
                    ['label' => 'Analisa PM', 'route' => 'gizi.analisa-pm', 'requires' => ['gizi', 'menu_analisa_pm']],
                    ['label' => 'Kalender Menu', 'route' => 'gizi.kalender-menu', 'requires' => ['gizi', 'menu_kalender_menu']],
                    ['label' => 'Resep Makanan', 'route' => 'gizi.resep-makanan', 'requires' => ['gizi', 'menu_resep']],
                ],
                roleAccess: 'Administrator & Member berizin Gizi (umumnya Kepala SPPG & Pengawas Gizi)',
                description: 'Pencarian kandungan gizi TKPI/NutriSurvey/FatSecret, Analisa Kebutuhan Gizi KPM, Kalender Menu bulanan, dan Master Resep Makanan SPPG.',
                overview: 'Keempat sub-menu Gizi ini mendukung Pengawas Gizi menyiapkan referensi bahan pangan bergizi seimbang, memetakan kebutuhan kalori sasaran penerima manfaat, menjadwalkan kalender menu, serta membakukan resep masakan.',
                requiresAny: [
                    ['gizi', 'menu_database_pangan'],
                    ['gizi', 'menu_analisa_pm'],
                    ['gizi', 'menu_kalender_menu'],
                    ['gizi', 'menu_resep'],
                ],
                prerequisites: [
                    'Kategori KPM dan Daftar KPM (beserta rincian alergi) sudah terisi pada Data Master agar Analisa PM membaca data sasaran aktual.',
                ],
                steps: [
                    [
                        'title' => 'Telusuri & Simpan Bahan di Database Pangan (TKPI, NutriSurvey, FatSecret)',
                        'requires' => ['gizi', 'menu_database_pangan'],
                        'detail' => 'Buka Operasional -> Gizi -> Database Pangan. Cari bahan pangan dari database bawaan TKPI Indonesia, NutriSurvey, maupun pencarian langsung FatSecret API (jika diaktifkan), lalu simpan bahan kustom bila perlu.',
                        'fields' => ['Database TKPI & NutriSurvey', 'Pencarian FatSecret', 'Nilai Energi, Protein, Lemak, Karbohidrat'],
                    ],
                    [
                        'title' => 'Tinjau Analisa PM & Kebutuhan Zat Gizi per Kelompok Porsi',
                        'requires' => ['gizi', 'menu_analisa_pm'],
                        'detail' => 'Buka Operasional -> Gizi -> Analisa PM untuk melihat rekap jumlah sasaran penerima manfaat per kategori (PAUD/SD Bawah vs SD Atas/SMP/SMA/Khusus), target AKG energi/makronutrien, serta daftar alergi KPM.',
                        'fields' => ['Rekap Sasaran KPM Aktif', 'Target Gizi per Porsi Kecil & Besar', 'Ringkasan Alergi Sasaran'],
                    ],
                    [
                        'title' => 'Pantau Jadwal Siklus Menu di Kalender Menu',
                        'requires' => ['gizi', 'menu_kalender_menu'],
                        'detail' => 'Buka Operasional -> Gizi -> Kalender Menu untuk melihat tampilan kalender harian/bulanan menu yang sudah dijadwalkan dari Work Order beserta status pengerjaan & pengajuannya.',
                        'fields' => ['Tampilan Kalender Bulanan/Harian', 'Status Work Order per Tanggal'],
                    ],
                    [
                        'title' => 'Kelola Standar Master Resep Makanan SPPG',
                        'requires' => ['gizi', 'menu_resep'],
                        'detail' => 'Buka Operasional -> Gizi -> Resep Makanan untuk membuat, mengubah, atau menduplikasi resep standar lengkap dengan daftar bahan, gramasi per porsi, nilai gizi otomatis, serta catatan cara pengolahan untuk tim Chef.',
                        'fields' => ['Nama & Kategori Hidangan', 'Komposisi Bahan & Gramasi', 'Estimasi Gizi & Instruksi Masak'],
                    ],
                ],
                rules: [
                    'Resep standar yang akurat mempercepat penyusunan Work Order Otomatis maupun Manual tanpa menghitung ulang gramasi.',
                ],
                outputs: 'Referensi bahan pangan akurat, analisa target gizi KPM, jadwal kalender menu, dan bank resep standar SPPG.',
            ),

            self::buildGuide(
                number: 9,
                code: 'SYS-09',
                slug: 'panduan-gizi-rancang-dan-daftar-menu',
                category: 'Panduan Operasional & Gizi',
                shortTitle: 'Gizi: Rancang & Daftar Menu',
                title: 'Panduan Gizi: Rancang Menu (Otomatis & Manual) & Daftar Menu (Work Order)',
                menuPath: 'Operasional -> Gizi -> Rancang Menu & Daftar Menu',
                targetRoute: 'gizi.daftar-menu',
                targetRequires: ['gizi', 'menu_daftar_menu'],
                targetLabel: 'Buka Daftar Menu',
                quickLinks: [
                    ['label' => 'Rancang Menu: Otomatis', 'route' => 'gizi.rancang-menu-otomatis', 'requires' => ['gizi', 'menu_rancang_otomatis']],
                    ['label' => 'Rancang Menu: Manual', 'route' => 'gizi.rancang-menu-manual', 'requires' => ['gizi', 'menu_rancang_manual']],
                    ['label' => 'Daftar Menu (Work Order)', 'route' => 'gizi.daftar-menu', 'requires' => ['gizi', 'menu_daftar_menu']],
                ],
                roleAccess: 'Administrator & Member berizin Gizi (Pengajuan ke Keuangan mengikuti Paket & Hak Akses)',
                description: 'Pembuatan Work Order menu harian otomatis & manual (mendukung 1 atau lebih menu dalam 1 tanggal hingga ke level sub-kategori KPM), pengelolaan Daftar Menu, export PDF/Excel, dan pengajuan ke Keuangan.',
                overview: 'Rancang Menu dan Daftar Menu (Work Order) adalah jantung perencanaan produksi SPPG: mendukung penyusunan 1 atau lebih varian menu dalam 1 Work Order yang dapat diatur per sub-kategori/kelas KPM beserta AKG dan alergi masing-masing menu, menghubungkan sasaran Daftar KPM, gramasi bahan baku, kebutuhan belanja, hingga alur pengajuan PO ke modul Keuangan.',
                requiresAny: [
                    ['gizi', 'menu_rancang_otomatis'],
                    ['gizi', 'menu_rancang_manual'],
                    ['gizi', 'menu_daftar_menu'],
                ],
                prerequisites: [
                    'Data Master Periode (aktif & tampil di list), Kategori KPM, dan Daftar KPM sudah siap.',
                ],
                steps: [
                    [
                        'title' => 'Buat Work Order Melalui Rancang Menu -> Otomatis (Mendukung Multi-Menu)',
                        'requires' => ['gizi', 'menu_rancang_otomatis'],
                        'detail' => 'Buka Operasional -> Gizi -> Rancang Menu -> Otomatis (atau klik tombol cepat "Buat Work Order" di kiri bawah Sidebar). Pilih Periode, Tanggal Pelaksanaan, tambah 1 atau lebih varian menu dalam 1 Work Order bila diperlukan, atur penetapan menu per KPM maupun per sub-kategori/kelas KPM, dan susun komposisi hidangan otomatis atau generate menu sesuai pagu.',
                        'fields' => ['Pilih Periode & Tanggal', 'Multi-Menu dalam 1 WO (Opsional)', 'Penetapan Menu per Sub-Kategori KPM', 'Simpan Work Order'],
                    ],
                    [
                        'title' => 'Susun atau Edit Terperinci di Rancang Menu -> Manual',
                        'requires' => ['gizi', 'menu_rancang_manual'],
                        'detail' => 'Buka Operasional -> Gizi -> Rancang Menu -> Manual (atau klik "Edit Manual" pada Work Order yang sudah ada) untuk mengatur setiap detail menu: nama hidangan, rincian bahan baku, gramasi & kandungan gizi terpisah per menu (PK & PB), catatan alergi per menu, estimasi biaya, dan jadwal masak.',
                        'fields' => ['Editor Detail Hidangan per Menu', 'Kandungan Gizi Terpisah per Menu', 'Daftar Kebutuhan Bahan Total', 'Catatan Alergi Khusus per Menu'],
                    ],
                    [
                        'title' => 'Kelola Status, Detail & Cetak Dokumen di Daftar Menu (Work Order)',
                        'requires' => ['gizi', 'menu_daftar_menu'],
                        'detail' => 'Buka Operasional -> Gizi -> Daftar Menu untuk melihat seluruh Work Order. Anda dapat membuka pop-up detail WO (menampilkan rincian per menu & sub-kategori KPM), memantau kecukupan gizi & rincian bahan, memperbarui status pengerjaan, menduplikasi WO, atau mengekspor PDF/Excel (otomatis terpisah per menu bila > 1 menu).',
                        'fields' => ['Daftar Work Order', 'Detail WO Multi-Menu & Analisa Gizi', 'Ubah Status / Status Massal', 'Export PDF/Excel Work Order & Kalender Menu'],
                    ],
                    [
                        'title' => 'Ajukan Work Order ke Modul Keuangan (Proses PO & RAB)',
                        'requires' => ['gizi', 'submit_finance'],
                        'detail' => 'Setelah Work Order dinyatakan final oleh Pengawas Gizi, klik tombol "Ajukan ke Keuangan" pada Daftar Menu agar daftar kebutuhan bahan dan estimasi biaya otomatis masuk ke antrean Persetujuan Keuangan.',
                        'fields' => ['Tombol Ajukan ke Keuangan', 'Status Pengajuan Keuangan'],
                    ],
                ],
                rules: [
                    ['text' => 'Fitur pengajuan Work Order ke Keuangan hanya tersedia pada paket dan hak akses yang mengaktifkan modul Keuangan (Standart ke atas).', 'requires' => ['gizi', 'submit_finance']],
                    'Pastikan perubahan jumlah KPM atau alergi di Daftar KPM telah disinkronkan sebelum mengunci Work Order final.',
                ],
                outputs: 'Work Order harian lengkap dengan rekap bahan baku, panduan masak dapur, serta pengajuan terstruktur ke tim Keuangan.',
            ),

            // =================================================================
            // BAGIAN 4: OPERASIONAL -> KEUANGAN
            // =================================================================
            self::buildGuide(
                number: 10,
                code: 'SYS-10',
                slug: 'panduan-keuangan-persetujuan-penyesuaian-rab',
                category: 'Panduan Keuangan & Pengadaan',
                shortTitle: 'Keuangan: Persetujuan & RAB',
                title: 'Panduan Keuangan: Persetujuan, Penyesuaian & RAB (+ Survei Harga)',
                menuPath: 'Operasional -> Keuangan',
                targetRoute: 'keuangan.persetujuan',
                targetRequires: ['keuangan', 'menu_persetujuan'],
                targetLabel: 'Buka Persetujuan Keuangan',
                quickLinks: [
                    ['label' => 'Persetujuan & PO', 'route' => 'keuangan.persetujuan', 'requires' => ['keuangan', 'menu_persetujuan']],
                    ['label' => 'Penyesuaian Saldo', 'route' => 'keuangan.penyesuaian', 'requires' => ['keuangan', 'menu_penyesuaian']],
                    ['label' => 'RAB', 'route' => 'keuangan.rab', 'requires' => ['keuangan', 'menu_rab']],
                    ['label' => 'Survei Harga Pasar', 'route' => 'keuangan.survei-harga-pasar', 'requires' => ['keuangan', 'menu_rab']],
                ],
                roleAccess: 'Administrator & Member berizin Keuangan (umumnya Kepala SPPG & Pengawas Keuangan; Paket Standart ke atas)',
                description: 'Alur verifikasi & persetujuan pengajuan PO dari Gizi maupun Gaji/Insentif, penyesuaian saldo awal/kas, penyusunan RAB periode, serta Survei Harga Pasar pembanding.',
                overview: 'Bagian perencanaan & otorisasi Keuangan menangani seluruh usulan belanja sebelum eksekusi pembayaran: memverifikasi Purchase Order (PO) dari Work Order Gizi, meninjau pengajuan Gaji Petugas/Insentif KPM, mencatat penyesuaian kas, serta menyusun RAB dan Survei Harga Pasar.',
                requiresAny: [
                    ['keuangan', 'menu_persetujuan'],
                    ['keuangan', 'menu_penyesuaian'],
                    ['keuangan', 'menu_rab'],
                ],
                prerequisites: [
                    'Rekening VA dan Saldo Awal pada Data Master -> Kas & Bank telah terisi.',
                    'Untuk Verifikasi PO, pastikan Work Order sudah diajukan dari menu Gizi -> Daftar Menu atau Gaji/Insentif sudah diajukan dari Laporan.',
                ],
                steps: [
                    [
                        'title' => 'Verifikasi & Setujui Pengajuan pada Menu Persetujuan',
                        'requires' => ['keuangan', 'menu_persetujuan'],
                        'detail' => 'Buka Operasional -> Keuangan -> Persetujuan. Tinjau tab Verifikasi PO & Daftar PO dari Work Order Gizi maupun antrean persetujuan pengeluaran lainnya, periksa kesesuaian item, supplier, dan harga satuan.',
                        'sub_steps' => [
                            'Gunakan tombol Setujui / Verifikasi (sesuai izin Approve) untuk menerbitkan PO resmi agar siap dibelanjakan dan dibayarkan.',
                            'PO yang ditolak/dikembalikan harus disertai catatan revisi yang jelas.',
                        ],
                        'fields' => ['Tab Verifikasi PO', 'Daftar PO', 'Rincian Item & Supplier', 'Setujui / Tolak PO'],
                    ],
                    [
                        'title' => 'Catat Penyesuaian Kas, Koreksi & Saldo Awal',
                        'requires' => ['keuangan', 'menu_penyesuaian'],
                        'detail' => 'Buka Operasional -> Keuangan -> Penyesuaian (bisa juga diakses lewat pintasan tombol "Penyesuaian" di Dashboard). Gunakan menu ini untuk penyesuaian posisi kas awal periode, koreksi selisih kas/bank, maupun rekonsiliasi saldo.',
                        'fields' => ['Nominal Penyesuaian', 'Jenis Penyesuaian (Kas/Bank)', 'Keterangan & Periode'],
                    ],
                    [
                        'title' => 'Susun Rencana Anggaran Belanja (RAB)',
                        'requires' => ['keuangan', 'menu_rab'],
                        'detail' => 'Buka Operasional -> Keuangan -> RAB untuk menyusun rencana anggaran periode berjalan (kebutuhan bahan baku, operasional, insentif fasilitas, dan gaji relawan) dibandingkan terhadap pagu sasaran KPM.',
                        'fields' => ['Periode RAB', 'Pagu Anggaran', 'Rincian Komponen Biaya', 'Cetak Dokumen RAB'],
                    ],
                    [
                        'title' => 'Dokumentasikan Survei Harga Pasar & Dokumen Pendukung Keuangan',
                        'requires' => ['keuangan', 'menu_rab'],
                        'detail' => 'Melalui sub-halaman Survei Harga Pasar (keuangan.survei-harga-pasar) dan tab dokumen pendukung di area RAB/Keuangan, catat hasil survei harga pembanding dari minimal 3 supplier/pasar serta siapkan dokumen LPA, SPTJ, dan BAPSD sesuai format SPPG.',
                        'fields' => ['Survei Harga Pembanding', 'LPA', 'SPTJ', 'BAPSD'],
                    ],
                ],
                rules: [
                    'Menu Keuangan tersedia mulai paket Standart ke atas (serta Trial) sesuai pengaturan Paket Langganan & Hak Akses.',
                    'Setiap persetujuan PO dan penyesuaian otomatis memengaruhi pelacakan realisasi dan saldo kas unit.',
                ],
                outputs: 'PO terverifikasi, posisi penyesuaian kas sinkron, dokumen RAB & Survei Harga Pasar tersusun rapi.',
            ),

            self::buildGuide(
                number: 11,
                code: 'SYS-11',
                slug: 'panduan-keuangan-pembelanjaan-transaksi-pembukuan',
                category: 'Panduan Keuangan & Pengadaan',
                shortTitle: 'Pembelanjaan & Pembukuan',
                title: 'Panduan Keuangan: Pembelanjaan, Transaksi & Pembukuan Lengkap',
                menuPath: 'Operasional -> Keuangan -> Pembelanjaan & Transaksi',
                targetRoute: 'keuangan.transaksi',
                targetRequires: ['keuangan', 'menu_transaksi'],
                targetLabel: 'Buka Transaksi Keuangan',
                quickLinks: [
                    ['label' => 'Belanja Bahan Baku', 'route' => 'keuangan.pembelanjaan.bahan-baku', 'requires' => ['keuangan', 'menu_pembelanjaan_bahan_baku']],
                    ['label' => 'Belanja Operasional', 'route' => 'keuangan.pembelanjaan.operasional', 'requires' => ['keuangan', 'menu_pembelanjaan_operasional']],
                    ['label' => 'Belanja Insentif Fasilitas', 'route' => 'keuangan.pembelanjaan.insentif-fasilitas', 'requires' => ['keuangan', 'menu_pembelanjaan_fasilitas']],
                    ['label' => 'Transaksi', 'route' => 'keuangan.transaksi', 'requires' => ['keuangan', 'menu_transaksi']],
                    ['label' => 'Buku Kas Umum (BKU)', 'route' => 'keuangan.bku', 'requires' => ['keuangan', 'menu_transaksi']],
                    ['label' => 'BP Bank', 'route' => 'keuangan.bp-bank', 'requires' => ['keuangan', 'menu_transaksi']],
                    ['label' => 'BP Petty Cash', 'route' => 'keuangan.bp-petty-cash', 'requires' => ['keuangan', 'menu_transaksi']],
                    ['label' => 'Stok Bahan', 'route' => 'keuangan.stok', 'requires' => ['keuangan', 'menu_transaksi']],
                ],
                roleAccess: 'Administrator & Member berizin Keuangan (Paket Standart ke atas)',
                description: 'Eksekusi Pembelanjaan Bahan Baku, Operasional, & Insentif Fasilitas, pencatatan Transaksi & kwitansi, serta seluruh buku pembukuan (BKU, BP Bank, BP Petty Cash, Stok, LPA, SPTJ, BAPSD).',
                overview: 'Setelah anggaran dan PO disetujui, tim Keuangan mencatat realisasi pembelanjaan per pos anggaran, menerbitkan transaksi pembayaran beserta kwitansi, dan mengunduh buku pembukuan resmi BGN yang tersinkronisasi ke Kartu Ringkasan Keuangan Dashboard.',
                requiresAny: [
                    ['keuangan', 'menu_pembelanjaan_bahan_baku'],
                    ['keuangan', 'menu_pembelanjaan_operasional'],
                    ['keuangan', 'menu_pembelanjaan_fasilitas'],
                    ['keuangan', 'menu_transaksi'],
                ],
                prerequisites: [
                    'Pastikan PO/RAB terkait sudah diverifikasi (jika berbasis PO) dan data Supplier beserta rekening sudah lengkap.',
                ],
                steps: [
                    [
                        'title' => 'Catat Pembelanjaan Bahan Baku',
                        'requires' => ['keuangan', 'menu_pembelanjaan_bahan_baku'],
                        'detail' => 'Buka Operasional -> Keuangan -> Pembelanjaan -> Bahan Baku untuk mencatat realisasi pembelian bahan makanan harian ke supplier berdasarkan PO/Work Order beserta nota belanja dan harga riil.',
                        'fields' => ['Supplier Bahan Baku', 'Item & Qty Belanja', 'Nominal & Bukti Nota'],
                    ],
                    [
                        'title' => 'Catat Pembelanjaan Operasional (Gas, Listrik, BBM, Perlengkapan)',
                        'requires' => ['keuangan', 'menu_pembelanjaan_operasional'],
                        'detail' => 'Buka Operasional -> Keuangan -> Pembelanjaan -> Operasional untuk merekam pengeluaran biaya operasional dapur (LPG, air, listrik, ATK, bahan kebersihan, BBM armada distribusi).',
                        'fields' => ['Pos Biaya Operasional', 'Nominal', 'Tanggal & Bukti Pembayaran'],
                    ],
                    [
                        'title' => 'Catat Pembelanjaan Insentif Fasilitas & Sewa',
                        'requires' => ['keuangan', 'menu_pembelanjaan_fasilitas'],
                        'detail' => 'Buka Operasional -> Keuangan -> Pembelanjaan -> Insentif Fasilitas untuk mencatat pembayaran sewa gedung/dapur, insentif fasilitas, maupun perlengkapan sarana SPPG.',
                        'fields' => ['Komponen Insentif Fasilitas', 'Penerima & Rekening', 'Nominal Pembayaran'],
                    ],
                    [
                        'title' => 'Kelola Transaksi Kas/Bank, Kwitansi & Buku Pembantu (BKU, BP Bank, Petty Cash, Stok)',
                        'requires' => ['keuangan', 'menu_transaksi'],
                        'detail' => 'Buka Operasional -> Keuangan -> Transaksi untuk melihat seluruh arus uang masuk/keluar, mencetak kwitansi transaksi, memantau BKU (Buku Kas Umum), BP Bank, BP Petty Cash, Stok Bahan, serta laporan pertanggungjawaban (LPA, SPTJ, BAPSD).',
                        'sub_steps' => [
                            'Gunakan tombol Cetak / PDF pada masing-masing tab buku pembantu untuk keperluan laporan audit berkala.',
                            'Semua transaksi masuk dan keluar pada hari berjalan otomatis diperbarui pada 4 Kartu Ringkasan Keuangan di Dashboard.',
                        ],
                        'fields' => ['Transaksi Masuk/Keluar', 'Kwitansi Transaksi', 'BKU & BP Bank & BP Petty Cash', 'Stok Bahan', 'LPA, SPTJ & BAPSD'],
                    ],
                ],
                rules: [
                    'Pastikan setiap transaksi pengeluaran memiliki tanggal, kategori pos anggaran, dan bukti/keterangan agar neraca BKU selalu seimbang.',
                ],
                outputs: 'Catatan pembelanjaan tertib per kategori, kwitansi resmi, dan pembukuan BKU/BP/LPA/SPTJ/BAPSD siap diaudit.',
            ),

            // =================================================================
            // BAGIAN 5: OPERASIONAL -> LABEL KEMASAN & KEAMANAN
            // =================================================================
            self::buildGuide(
                number: 12,
                code: 'SYS-12',
                slug: 'panduan-operasional-label-kemasan',
                category: 'Panduan Operasional & Gizi',
                shortTitle: 'Label Kemasan',
                title: 'Panduan Operasional: Label Kemasan Makanan 90x60 mm',
                menuPath: 'Operasional -> Label Kemasan',
                targetRoute: 'label.index',
                targetRequires: ['label', 'menu_buat'],
                targetLabel: 'Buka Label Kemasan',
                quickLinks: [
                    ['label' => 'Buat Label Kemasan', 'route' => 'label.buat', 'requires' => ['label', 'menu_buat']],
                    ['label' => 'Daftar Label Kemasan', 'route' => 'label.daftar', 'requires' => ['label', 'menu_daftar']],
                ],
                roleAccess: 'Administrator & seluruh Member Unit SPPG (aksi cetak/buat menyesuaikan Hak Akses)',
                description: 'Pembuatan dan pencetakan label kemasan makanan penerima manfaat ukuran 90x60 mm (Template 01 & Template 02, format Label Multi 9/lembar, Label Tunggal, atau Kustom, serta pemisahan file per menu M1/M2/dst. dan waktu batas makan).',
                overview: 'Menu Operasional -> Label Kemasan menyediakan generator label kemasan otomatis berukuran presisi 90 x 60 mm dengan pilihan Template 01 dan Template 02 (mode warna atau polos), opsi Label Multi (Selembar 9 Label), Label Tunggal (Selembar 1 Label), dan Kustom, serta dukungan filter & pemisahan unduhan per menu (M1, M2, M3, dst.) dan waktu batas makan (WITA).',
                requiresAny: [['label', 'menu_buat'], ['label', 'menu_daftar']],
                prerequisites: [
                    'Daftar KPM (termasuk rincian alergi) dan menu/Work Order harian sudah tersedia.',
                ],
                steps: [
                    [
                        'title' => 'Rancang Label Kemasan & Pilih Menu / Template',
                        'requires' => ['label', 'menu_buat'],
                        'detail' => 'Buka Operasional -> Label Kemasan. Pilih Template 01 (default) atau Template 02, pilih Work Order harian, tentukan filter Semua Menu atau menu tertentu (Menu 1, Menu 2, dst.), pilih format cetak (default Label Multi - Selembar 9 Label), serta verifikasi peringatan alergen khusus dan waktu batas makan (WITA).',
                        'fields' => ['Template 01 / Template 02', 'Filter Menu (Semua / M1 / M2)', 'Format Label Multi / Tunggal / Kustom', 'Tag Alergi & Waktu Batas Makan (WITA)'],
                    ],
                    [
                        'title' => 'Generate & Cetak PDF Label Kemasan (Terpisah per Menu & Waktu)',
                        'requires' => ['label', 'create'],
                        'detail' => 'Klik tombol "Download PDF". Bila Work Order memiliki lebih dari 1 menu atau lebih dari 1 waktu batas makan, sistem menampilkan modal pilihan agar Anda dapat mengunduh file PDF terpisah dengan kode menu (M1, M2, dst.) dan waktu masing-masing, atau mengunduh semuanya sekaligus.',
                        'fields' => ['Pratinjau Kartu Label (Berikan Warna)', 'Modal Pilihan Menu & Waktu', 'Penamaan File M1/M2/M3 Otomatis'],
                    ],
                    [
                        'title' => 'Kelola Arsip di Daftar Label Kemasan',
                        'requires' => ['label', 'menu_daftar'],
                        'detail' => 'Gunakan halaman/tab Daftar Label Kemasan untuk menelusuri riwayat label yang pernah diterbitkan, mencetak ulang label tanggal sebelumnya, atau memeriksa jumlah porsi tercetak.',
                        'fields' => ['Riwayat Label Tercetak', 'Pencarian & Cetak Ulang'],
                    ],
                ],
                rules: [
                    'Periksa ulang informasi alergi penerima manfaat sebelum menempelkan label pada paket ompreng khusus.',
                ],
                outputs: 'File PDF Label Kemasan standar 90x60 mm siap cetak & tempel di lini pemorsian.',
            ),

            self::buildGuide(
                number: 13,
                code: 'SYS-13',
                slug: 'panduan-operasional-keamanan',
                category: 'Panduan Operasional & Gizi',
                shortTitle: 'Operasional: Keamanan',
                title: 'Panduan Operasional: Keamanan Pos Jaga, Patroli, Serah Terima & Izin',
                menuPath: 'Operasional -> Keamanan',
                targetRoute: 'keamanan.index',
                targetLabel: 'Buka Keamanan',
                quickLinks: [
                    ['label' => 'Dashboard Keamanan', 'route' => 'keamanan.index'],
                ],
                roleAccess: 'Administrator & Member berizin Keamanan (umumnya Paket Pro/Trial; seluruh jabatan atau petugas jaga)',
                description: 'Pengelolaan 5 tab keamanan pos jaga (Jurnal Patroli & Cuaca, Serah Terima Shift, Izin Keluar, Kembali Jaga, Riwayat), peta, foto live kamera, Tautan Form Mandiri, & QR Monitoring.',
                overview: 'Modul Operasional -> Keamanan mengontrol pengawasan pos jaga 24 jam SPPG secara digital mulai dari jurnal patroli & kondisi cuaca, checklist serah terima pergantian shift, perizinan keluar/kembali staf & tamu, hingga akses tautan mandiri di pos jaga.',
                requires: ['keamanan', null],
                prerequisites: [
                    'Pastikan daftar petugas berjaga telah terdata di Data Master -> Petugas.',
                ],
                steps: [
                    [
                        'title' => 'Catat Jurnal Mutasi & Patroli Pos Jaga',
                        'requires' => ['keamanan', 'tab_jurnal'],
                        'detail' => 'Buka Tab Jurnal Mutasi & Patroli untuk mencatat pemeriksaan keliling area dapur/gudang, kondisi cuaca (Cerah, Berawan, Hujan, Badai, dll.), foto langsung pos jaga, dan checklist kelengkapan keamanan.',
                        'fields' => ['Tab Jurnal Mutasi & Patroli', 'Kondisi Cuaca', 'Checklist Pos & Foto', 'Titik Lokasi Peta'],
                    ],
                    [
                        'title' => 'Lakukan Serah Terima Pergantian Shift',
                        'requires' => ['keamanan', 'tab_serah_terima'],
                        'detail' => 'Pada Tab Serah Terima Shift, petugas jaga lama dan petugas jaga baru mencatat kondisi inventaris pos, kunci area, situasi terkini, dan bukti serah terima pergantian jaga.',
                        'fields' => ['Petugas Menyerahkan & Menerima', 'Inventaris & Situasi Shift', 'Bukti Serah Terima'],
                    ],
                    [
                        'title' => 'Catat Izin Keluar & Konfirmasi Kembali Jaga',
                        'requires_any' => [['keamanan', 'tab_izin'], ['keamanan', 'tab_kembali_jaga']],
                        'detail' => 'Gunakan Tab Izin Keluar untuk mendata personel/pengemudi atau tamu yang keluar-masuk area SPPG beserta jam & keperluan, lalu catat kepulangan melalui Tab Kembali Jaga.',
                        'fields' => ['Nama & Keperluan Izin', 'Jam Keluar & Kembali (WITA)', 'Tab Kembali Jaga'],
                    ],
                    [
                        'title' => 'Tinjau Riwayat & Export Data Keamanan',
                        'requires' => ['keamanan', 'tab_riwayat'],
                        'detail' => 'Buka Tab Riwayat Laporan Keamanan untuk melihat rekap historis seluruh aktivitas jaga dan gunakan tombol Export/Cetak PDF bila diperlukan laporan pengawasan.',
                        'fields' => ['Tab Riwayat Laporan', 'Filter Tanggal', 'Export & Cetak Laporan'],
                    ],
                    [
                        'title' => 'Kelola Tautan Form Mandiri Pos Jaga & Layar Monitoring QR',
                        'requires' => ['keamanan', 'manage_token'],
                        'detail' => 'Salin Tautan Form Mandiri atau QR Code Monitoring untuk dipasang di perangkat pos jaga. Jika pergantian petugas/kebocoran tautan terjadi, klik "Regenerate Token" untuk mengganti kunci akses publik dengan cepat.',
                        'fields' => ['Tautan Form Mandiri Keamanan', 'Monitoring Pos Jaga', 'QR Code', 'Regenerate Token'],
                    ],
                ],
                rules: [
                    'Modul Keamanan tersedia sesuai paket langganan (Pro / Trial) dan pengaturan Hak Akses.',
                    'Gunakan fitur Regenerate Token segera apabila link publik lama tidak lagi digunakan di pos jaga.',
                ],
                outputs: 'Log keamanan pos jaga 24 jam tertelusur lengkap (patroli, cuaca, izin, serah terima) beserta link/QR monitoring.',
            ),

            // =================================================================
            // BAGIAN 6: LAPORAN (UMUM, PETUGAS, PM, RESIDU)
            // =================================================================
            self::buildGuide(
                number: 14,
                code: 'SYS-14',
                slug: 'panduan-laporan-umum',
                category: 'Panduan Pelaporan',
                shortTitle: 'Laporan Umum',
                title: 'Panduan Laporan: Laporan Umum (Harian Lintas Sektor & Mingguan)',
                menuPath: 'Laporan -> Laporan Umum -> Harian & Mingguan',
                targetRoute: 'laporan.laporan-harian',
                targetRequires: ['laporan', 'menu_harian'],
                targetLabel: 'Buka Laporan Harian',
                quickLinks: [
                    ['label' => 'Laporan Harian', 'route' => 'laporan.laporan-harian', 'requires' => ['laporan', 'menu_harian']],
                    ['label' => 'Laporan Mingguan', 'route' => 'laporan.laporan-mingguan', 'requires' => ['laporan', 'menu_mingguan']],
                ],
                roleAccess: 'Administrator & seluruh Member Unit SPPG (aksi cetak/hapus disesuaikan Hak Akses)',
                description: 'Penyusunan & ekspor Laporan Harian Lintas Sektor (porsi distribusi, dokumentasi foto kegiatan, desain menu harian) serta Laporan Mingguan terpadu SPPG.',
                overview: 'Menu Laporan -> Laporan Umum menyajikan rekap operasional lintas sektor harian dan rangkuman kegiatan mingguan unit SPPG lengkap dengan foto dokumentasi lapangan, statistik distribusi porsi KPM, dan dokumen cetak standar BGN.',
                requiresAny: [['laporan', 'menu_harian'], ['laporan', 'menu_mingguan']],
                prerequisites: [
                    'Data KPM, Work Order/Daftar Menu, dan dokumentasi foto kegiatan harian telah disiapkan.',
                ],
                steps: [
                    [
                        'title' => 'Susun & Ekspor Laporan Harian Lintas Sektor',
                        'requires' => ['laporan', 'menu_harian'],
                        'detail' => 'Buka Laporan -> Laporan Umum -> Harian. Pilih tanggal laporan, periksa narasi otomatis & rincian porsi/alergi yang otomatis dipisah per menu bila Work Order memiliki lebih dari 1 menu, atur desain tampilan menu harian (opsi per menu), unggah foto dokumentasi, dan ekspor PDF.',
                        'fields' => ['Tanggal Laporan', 'Rekap & Narasi Multi-Menu Lintas Sektor', 'Desain Menu Harian per Menu', 'Dokumentasi Kegiatan'],
                    ],
                    [
                        'title' => 'Tinjau & Cetak Laporan Mingguan SPPG',
                        'requires' => ['laporan', 'menu_mingguan'],
                        'detail' => 'Buka Laporan -> Laporan Umum -> Mingguan. Pilih rentang tanggal/minggu operasional untuk meninjau rincian KPM per menu & sub-kategori, susunan menu & kandungan gizi PK/PB per cell, rekapitulasi porsi utama/tambahan, dan foto dokumentasi mingguan lalu ekspor PDF.',
                        'fields' => ['Rentang Tanggal Mingguan', 'Tabel Rincian KPM & Susunan Menu per Cell', 'Rekap Porsi Utama & Tambahan', 'Export PDF Laporan Mingguan'],
                    ],
                    [
                        'title' => 'Simpan Dokumentasi & Cetak / Unduh Laporan',
                        'requires_any' => [['laporan', 'create'], ['laporan', 'print']],
                        'detail' => 'Gunakan tombol Simpan Desain/Unggah Dokumentasi untuk merekam lampiran visual, kemudian klik "Cetak / Export PDF" untuk menghasilkan laporan resmi lengkap dengan kop unit SPPG (jika sudah diatur di Aset Digital).',
                        'fields' => ['Simpan Dokumentasi', 'Cetak / Export PDF'],
                    ],
                ],
                rules: [
                    'Pastikan foto dokumentasi yang diunggah jelas dan sesuai tanggal laporan.',
                ],
                outputs: 'Laporan Harian Lintas Sektor dan Laporan Mingguan resmi SPPG siap serah ke koordinator wilayah/BGN.',
            ),

            self::buildGuide(
                number: 15,
                code: 'SYS-15',
                slug: 'panduan-laporan-petugas',
                category: 'Panduan Pelaporan',
                shortTitle: 'Laporan Petugas',
                title: 'Panduan Laporan: Laporan Petugas (Kehadiran, Bonus & Gaji BNI)',
                menuPath: 'Laporan -> Laporan Petugas',
                targetRoute: 'petugas.rekap-kehadiran',
                targetRequires: ['laporan_petugas', 'menu_rekap_kehadiran'],
                targetLabel: 'Buka Rekap Kehadiran',
                quickLinks: [
                    ['label' => 'Rekap Kehadiran', 'route' => 'petugas.rekap-kehadiran', 'requires' => ['laporan_petugas', 'menu_rekap_kehadiran']],
                    ['label' => 'Rekap Bonus', 'route' => 'petugas.rekap-bonus', 'requires' => ['laporan_petugas', 'menu_rekap_bonus']],
                    ['label' => 'Pembayaran Gaji', 'route' => 'petugas.pembayaran-gaji', 'requires' => ['laporan_petugas', 'menu_pembayaran_gaji']],
                ],
                roleAccess: 'Administrator & Member berizin Laporan Petugas (Paket Standart ke atas)',
                description: 'Pencatatan matriks presensi harian petugas, penghitungan rekap bonus, rekap gaji & ekspor BNI Direct CSV/XLS serta pengajuan pembayaran gaji ke Keuangan.',
                overview: 'Modul Laporan -> Laporan Petugas mengelola seluruh siklus kehadiran hingga penggajian relawan SPPG: mencatat absensi harian per periode, menghitung bonus petugas, menerbitkan berkas transfer massal BNI CSV/XLS & daftar relawan harian, dan mengajukan pembayaran ke modul Keuangan.',
                requiresAny: [
                    ['laporan_petugas', 'menu_rekap_kehadiran'],
                    ['laporan_petugas', 'menu_rekap_bonus'],
                    ['laporan_petugas', 'menu_pembayaran_gaji'],
                ],
                prerequisites: [
                    'Data Petugas (jabatan, gaji harian BGN, BPJS TK, nomor rekening BNI) dan Periode aktif sudah tercatat di Data Master.',
                ],
                steps: [
                    [
                        'title' => 'Isi Matriks Presensi di Rekap Kehadiran',
                        'requires' => ['laporan_petugas', 'menu_rekap_kehadiran'],
                        'detail' => 'Buka Laporan -> Laporan Petugas -> Rekap Kehadiran. Pilih Periode operasional lalu tandai kehadiran harian setiap petugas (Hadir / Izin / Sakit / Alpa) dan simpan presensi.',
                        'fields' => ['Pilih Periode', 'Matriks Presensi Harian', 'Simpan Presensi'],
                    ],
                    [
                        'title' => 'Kelola Tambahan / Insentif di Rekap Bonus',
                        'requires' => ['laporan_petugas', 'menu_rekap_bonus'],
                        'detail' => 'Buka Laporan -> Laporan Petugas -> Rekap Bonus untuk meninjau atau menyesuaikan nominal bonus kinerja/lembur petugas sesuai kebijakan unit SPPG pada periode berjalan.',
                        'fields' => ['Rekap Bonus Petugas', 'Filter Periode & Jabatan'],
                    ],
                    [
                        'title' => 'Tinjau Nominal & Kwitansi di Pembayaran Gaji',
                        'requires' => ['laporan_petugas', 'menu_pembayaran_gaji'],
                        'detail' => 'Buka Laporan -> Laporan Petugas -> Pembayaran Gaji. Sistem mengkalkulasi total hari kerja, gaji harian BGN, potongan/komponen BPJS TK, bonus, dan total bersih per petugas beserta pratinjau kwitansi gaji.',
                        'fields' => ['Total Hari Kerja', 'Gaji Harian & BPJS TK', 'Rekening BNI Petugas', 'Kwitansi Gaji'],
                    ],
                    [
                        'title' => 'Export BNI CSV/XLS & Ajukan Pembayaran ke Keuangan',
                        'requires_any' => [['laporan_petugas', 'export'], ['laporan_petugas', 'submit_payment']],
                        'detail' => 'Gunakan tombol Export untuk mengunduh format payroll BNI Direct CSV/XLS dan Daftar Relawan Harian, lalu klik "Ajukan Pembayaran Gaji ke Keuangan" bila tersedia agar masuk ke antrean Persetujuan Keuangan.',
                        'fields' => ['Export BNI CSV/XLS', 'Download Relawan Harian', 'Ajukan ke Keuangan'],
                    ],
                ],
                rules: [
                    'Laporan Petugas tersedia mulai paket Standart ke atas (dan Trial) bagi Kepala SPPG, Pengawas Keuangan, & Admin.',
                    'Pastikan nomor rekening BNI setiap petugas sudah benar sebelum mengekspor berkas CSV/XLS payroll.',
                ],
                outputs: 'Rekap kehadiran sah, perhitungan bonus & gaji terperinci, file payroll BNI siap bayar, dan pengajuan tercatat di Keuangan.',
            ),

            self::buildGuide(
                number: 16,
                code: 'SYS-16',
                slug: 'panduan-laporan-pm',
                category: 'Panduan Pelaporan',
                shortTitle: 'Laporan PM',
                title: 'Panduan Laporan: Laporan PM (Rekap Distribusi & Pembayaran Insentif)',
                menuPath: 'Laporan -> Laporan PM',
                targetRoute: 'penerima-manfaat.rekap-distribusi',
                targetRequires: ['laporan_pm', 'menu_rekap_distribusi'],
                targetLabel: 'Buka Rekap Distribusi',
                quickLinks: [
                    ['label' => 'Rekap Distribusi', 'route' => 'penerima-manfaat.rekap-distribusi', 'requires' => ['laporan_pm', 'menu_rekap_distribusi']],
                    ['label' => 'Pembayaran Insentif', 'route' => 'penerima-manfaat.pembayaran-insentif', 'requires' => ['laporan_pm', 'menu_pembayaran_insentif']],
                ],
                roleAccess: 'Administrator & Member berizin Laporan PM (Paket Standart ke atas)',
                description: 'Pencatatan matriks distribusi harian porsi per lembaga KPM, perhitungan pembayaran insentif KPM, ekspor CSV/XLS, kwitansi, dan pengajuan ke Keuangan.',
                overview: 'Modul Laporan -> Laporan PM mencatat realisasi pengiriman makanan ke masing-masing lembaga KPM setiap hari dalam satu periode, kemudian otomatis menghitung besaran insentif/kontribusi KPM beserta pembuatan berkas pembayaran & pengajuan ke Keuangan.',
                requiresAny: [
                    ['laporan_pm', 'menu_rekap_distribusi'],
                    ['laporan_pm', 'menu_pembayaran_insentif'],
                ],
                prerequisites: [
                    'Daftar KPM (beserta nomor rekening insentif) dan Periode aktif sudah tercatat di Data Master.',
                ],
                steps: [
                    [
                        'title' => 'Catat Matriks Realisasi Harian di Rekap Distribusi',
                        'requires' => ['laporan_pm', 'menu_rekap_distribusi'],
                        'detail' => 'Buka Laporan -> Laporan PM -> Rekap Distribusi. Pilih Periode operasional, lihat matriks distribusi per tanggal & lembaga KPM, klik sel untuk meninjau Detail Alokasi KPM (termasuk rincian menu & sub-kategori penerima bila terdapat > 1 menu dalam 1 WO), isi atau sesuaikan jumlah porsi tersalurkan, lalu simpan.',
                        'fields' => ['Matriks Distribusi KPM per Tanggal', 'Detail Alokasi KPM & Multi-Menu', 'Export Rekap Distribusi'],
                    ],
                    [
                        'title' => 'Hitung Aturan & Tinjau Pembayaran Insentif KPM',
                        'requires' => ['laporan_pm', 'menu_pembayaran_insentif'],
                        'detail' => 'Buka Laporan -> Laporan PM -> Pembayaran Insentif. Sistem menghitung hak insentif berdasarkan realisasi distribusi & aturan nominal insentif yang ditetapkan, lengkap dengan pratinjau penerima & kwitansi insentif.',
                        'fields' => ['Aturan Tarif Insentif', 'Total Porsi Terealisasi', 'Rekening Penerima KPM', 'Kwitansi Insentif'],
                    ],
                    [
                        'title' => 'Export Berkas Pembayaran & Ajukan Insentif ke Keuangan',
                        'requires_any' => [['laporan_pm', 'export'], ['laporan_pm', 'submit_payment']],
                        'detail' => 'Gunakan tombol Export CSV Insentif / Daftar Relawan Harian untuk kebutuhan administrasi transfer, serta tombol "Ajukan Pembayaran Insentif ke Keuangan" agar diteruskan ke modul Keuangan.',
                        'fields' => ['Generate CSV Insentif', 'Download Daftar Harian', 'Ajukan ke Keuangan'],
                    ],
                ],
                rules: [
                    'Laporan PM tersedia mulai paket Standart ke atas (dan Trial).',
                    'Realisasi jumlah distribusi KPM sangat memengaruhi akurasi perhitungan nominal insentif.',
                ],
                outputs: 'Matriks Rekap Distribusi akurat, rincian pembayaran & kwitansi insentif KPM, CSV pembayaran, serta pengajuan resmi ke Keuangan.',
            ),

            self::buildGuide(
                number: 17,
                code: 'SYS-17',
                slug: 'panduan-laporan-residu',
                category: 'Panduan Pelaporan',
                shortTitle: 'Laporan Residu',
                title: 'Panduan Laporan: Pencatatan Limbah Residu & Asisten AI Parser',
                menuPath: 'Laporan -> Laporan Residu',
                targetRoute: 'residu.index',
                targetLabel: 'Buka Laporan Residu',
                quickLinks: [
                    ['label' => 'Laporan Residu', 'route' => 'residu.index'],
                ],
                roleAccess: 'Administrator & Member berizin Laporan Residu (Paket Pro / Trial)',
                description: 'Pencatatan limbah & sisa makanan (food waste / sisa pengolahan), input cepat satuan maupun massal, dan ekstraksi catatan teks bebas menggunakan Asisten AI Residu.',
                overview: 'Menu Laporan -> Laporan Residu mendokumentasikan sisa bahan/limbah pengolahan maupun sisa makanan kembali dari KPM setiap hari untuk evaluasi efisiensi porsi, pengendalian limbah, serta laporan lingkungan operasional SPPG.',
                requires: ['residu', null],
                prerequisites: [
                    'Siapkan estimasi berat/volume limbah (kg/gram/porsi), kategori jenis limbah, sumber (persiapan/pengolahan/ompreng kembali), dan cara penanganannya.',
                ],
                steps: [
                    [
                        'title' => 'Catat Limbah Residu Secara Manual / Input Massal',
                        'requires' => ['residu', 'create'],
                        'detail' => 'Buka Laporan -> Laporan Residu -> "+ Tambah Residu". Isi Tanggal, Nama Item/Limbah, Jumlah & Satuan, Jenis Limbah, Sumber Limbah, serta metode Penanganan (kompos/pakan/buang terpilah).',
                        'fields' => ['Tanggal & Jenis Limbah', 'Jumlah & Satuan', 'Sumber Limbah', 'Metode Penanganan'],
                    ],
                    [
                        'title' => 'Gunakan Asisten AI Residu untuk Ekstraksi Catatan Cepat',
                        'requires' => ['residu', 'ai_parse'],
                        'detail' => 'Klik tombol "Asisten AI Residu", lalu tempelkan laporan teks mentah dari grup WhatsApp/catatan lapangan dapur. AI akan mengekstrak item, angka berat, satuan, sumber, dan kategori secara otomatis untuk ditinjau sebelum disimpan massal.',
                        'fields' => ['Modal Asisten AI Residu', 'Input Teks Laporan Lapangan', 'Pratinjau & Simpan Massal'],
                    ],
                    [
                        'title' => 'Filter, Ubah atau Hapus Massal Catatan Residu',
                        'requires_any' => [['residu', 'update'], ['residu', 'delete']],
                        'detail' => 'Gunakan filter periode/tanggal & jenis limbah untuk meninjau tren pemborosan porsi, perbarui catatan yang keliru, atau hapus massal catatan duplikat (sesuai izin Hapus).',
                        'fields' => ['Filter Tanggal & Pencarian', 'Edit Baris Residu', 'Hapus Satuan / Massal'],
                    ],
                ],
                rules: [
                    'Menu Laporan Residu termasuk dalam fitur Paket Pro (serta Trial) dan mengikuti Hak Akses Jabatan.',
                ],
                outputs: 'Rekaman limbah harian terstruktur yang membantu pengawas mengevaluasi efisiensi gramasi menu & menekan sisa makanan.',
            ),

            // =================================================================
            // BAGIAN 7: ARSIP & LAINNYA
            // =================================================================
            self::buildGuide(
                number: 18,
                code: 'SYS-18',
                slug: 'panduan-arsip-aset-digital',
                category: 'Panduan Arsip & Lainnya',
                shortTitle: 'Aset Digital & Kop',
                title: 'Panduan Arsip: Aset Digital, 5 Slot Logo & Kop Dokumen Resmi',
                menuPath: 'Arsip -> Aset Digital',
                targetRoute: 'aset-digital.index',
                targetLabel: 'Buka Aset Digital',
                quickLinks: [
                    ['label' => 'Galeri Aset Digital', 'route' => 'aset-digital.index', 'requires' => ['aset_digital', 'view']],
                    ['label' => 'Slot Logo Unit', 'route' => 'aset-digital.logo', 'requires' => ['aset_digital', 'view']],
                    ['label' => 'Kop Dokumen Resmi', 'route' => 'aset-digital.kop-dokumen', 'requires' => ['aset_digital', 'kop_dokumen']],
                ],
                roleAccess: 'Administrator & Member berizin Aset Digital (Kepala SPPG & Admin; Paket Standart ke atas)',
                description: 'Pengelolaan galeri visual unit (Logo, Denah, Struktur, Plang Ruangan, Poster, Lainnya), 5 Slot Logo utama, kompresi media, serta konfigurasi Kop Dokumen & template surat resmi.',
                overview: 'Menu Arsip -> Aset Digital menyimpan seluruh aset grafis resmi Unit SPPG dalam penyimpanan terisolasi per unit (termasuk pengelolaan 5 slot logo dan Kop Dokumen yang dipakai otomatis saat mencetak Surat dan Laporan PDF).',
                requires: ['aset_digital', null],
                prerequisites: [
                    'Siapkan berkas visual unit berkualitas baik (PNG transparan/JPG untuk logo/denah/poster).',
                ],
                steps: [
                    [
                        'title' => 'Unggah & Kelompokkan Media di Galeri Aset (6 Kategori)',
                        'requires' => ['aset_digital', 'create'],
                        'detail' => 'Buka Arsip -> Aset Digital -> pilih tab kategori (Logo, Denah, Struktur, Plang Ruangan, Poster, atau Lainnya). Klik "+ Unggah Aset", atur judul & visibilitas, lalu unggah file. Sistem otomatis mengompresi aset agar ringan dan cepat dimuat.',
                        'fields' => ['Kategori: Logo/Denah/Struktur/Plang/Poster/Lainnya', 'Judul & Keterangan', 'Ganti Kompresi Asset'],
                    ],
                    [
                        'title' => 'Atur 5 Slot Logo Utama Unit SPPG',
                        'requires' => ['aset_digital', 'view'],
                        'detail' => 'Buka sub-tab "Logo" pada Aset Digital untuk menetapkan 5 Slot Logo utama unit (Logo BGN, Logo SPPG/Yayasan, Mitra, dll.) yang dapat dipasangkan ke template dokumen & tampilan unit.',
                        'fields' => ['5 Slot Logo Unit', 'Simpan / Reset Slot Logo'],
                    ],
                    [
                        'title' => 'Konfigurasikan Kop Dokumen Resmi & Unduh Template Kop',
                        'requires' => ['aset_digital', 'kop_dokumen'],
                        'detail' => 'Buka tab "Kop Dokumen". Atur nama instansi/yayasan, nama SPPG, alamat resmi kop, logo kiri/kanan kop, ukuran font & garis pembatas. Kop yang disimpan otomatis digunakan pada cetak Surat dan dokumen unit.',
                        'fields' => ['Logo Kiri & Kanan Kop', 'Teks Baris 1-4 Kop Surat', 'Simpan Konfigurasi & Unduh Template Kop'],
                    ],
                ],
                rules: [
                    'Aset Digital tersedia mulai paket Standart ke atas (dan Trial).',
                    'Seluruh aset terisolasi per Unit SPPG menggunakan jalur tenant dan tidak dapat diakses unit lain.',
                ],
                outputs: 'Galeri visual SPPG terorganisir, slot logo baku siap pakai, dan Kop Dokumen resmi aktif untuk seluruh cetakan PDF/Surat.',
            ),

            self::buildGuide(
                number: 19,
                code: 'SYS-19',
                slug: 'panduan-arsip-surat',
                category: 'Panduan Arsip & Lainnya',
                shortTitle: 'Arsip: Surat',
                title: 'Panduan Arsip: Pengelolaan Surat Masuk/Keluar, Klasifikasi & Disposisi',
                menuPath: 'Arsip -> Surat',
                targetRoute: 'persuratan.index',
                targetLabel: 'Buka Arsip Surat',
                quickLinks: [
                    ['label' => 'Daftar & Agenda Surat', 'route' => 'persuratan.index'],
                ],
                roleAccess: 'Administrator & Member berizin Surat (Kepala SPPG & Admin; Paket Pro / Trial)',
                description: 'Pencatatan Surat Masuk, Surat Keluar, dan Tindak Lanjut, generator nomor surat otomatis, Klasifikasi Surat kustom, Disposisi Pimpinan, cetak Surat PDF berkop, dan Buku Agenda.',
                overview: 'Modul Arsip -> Surat mendigitalkan tata persuratan resmi Unit SPPG: mencatat surat masuk & keluar per tahun/periode, penomoran otomatis memakai format klasifikasi unit, pencetakan PDF menggunakan Kop Dokumen dari Aset Digital, disposisi pimpinan ke petugas, serta ekspor Buku Agenda PDF.',
                requires: ['persuratan', null],
                prerequisites: [
                    'Lengkapi Kop Dokumen di menu Arsip -> Aset Digital terlebih dahulu agar hasil cetak surat PDF menampilkan kop resmi SPPG.',
                ],
                steps: [
                    [
                        'title' => 'Tinjau Tab Surat & Saring Buku Agenda (Masuk, Keluar, Tindak Lanjut)',
                        'requires' => ['persuratan', 'view'],
                        'detail' => 'Buka Arsip -> Surat. Gunakan filter Tahun, Bulan, Periode, Status, serta tab Semua / Surat Masuk / Surat Keluar / Tindak Lanjut. Klik "Cetak Buku Agenda PDF" untuk mengunduh rekap agenda persuratan.',
                        'fields' => ['Filter Tahun, Bulan & Periode', 'Status Surat', 'Lampiran Berkas', 'Cetak Surat & Buku Agenda PDF'],
                    ],
                    [
                        'title' => 'Buat / Catat Surat dengan Penomoran Otomatis',
                        'requires' => ['persuratan', 'create'],
                        'detail' => 'Klik "+ Buat / Catat Surat". Pilih Jenis (Surat Masuk atau Surat Keluar), pilih Klasifikasi Surat agar sistem membentuk Nomor Surat otomatis sesuai pola SPPG, isi perihal, tujuan/pengirim, isi ringkas, dan unggah file lampiran bila ada.',
                        'fields' => ['Jenis Masuk/Keluar', 'Klasifikasi & Nomor Otomatis', 'Perihal & Isi Surat', 'Lampiran PDF/Gambar'],
                    ],
                    [
                        'title' => 'Kelola Disposisi Pimpinan & Ubah Status Cepat',
                        'requires' => ['persuratan', 'disposisi'],
                        'detail' => 'Buka detail surat lalu masuk ke panel Disposisi Pimpinan untuk menunjuk pejabat/petugas penerima disposisi, instruksi tindak lanjut, tenggat waktu, serta mencatat status penyelesaian.',
                        'fields' => ['Tujuan Disposisi (User/Petugas)', 'Instruksi Pimpinan', 'Status Tindak Lanjut'],
                    ],
                    [
                        'title' => 'Atur Format & Kode Klasifikasi Surat Unit',
                        'requires' => ['persuratan', 'klasifikasi'],
                        'detail' => 'Buka tab "Klasifikasi" untuk menambah atau mengubah kode klasifikasi (contoh: UND, SK, SP) beserta template format nomor ({NO}/SPPG-{KODE_UNIT}/{KLASIFIKASI}/{BULAN_ROMAWI}/{TAHUN}).',
                        'fields' => ['Tab Klasifikasi', 'Kode & Nama Klasifikasi', 'Template Format Nomor Otomatis'],
                    ],
                ],
                rules: [
                    'Menu Surat termasuk dalam fitur Paket Pro (dan Trial) dengan izin khusus Kepala SPPG & Admin.',
                ],
                outputs: 'Arsip surat masuk/keluar terdokumentasi rapi dengan nomor sistematis, riwayat disposisi, PDF surat berkop resmi, dan Buku Agenda.',
            ),

            self::buildGuide(
                number: 20,
                code: 'SYS-20',
                slug: 'panduan-lainnya-cadangkan-pulihkan',
                category: 'Panduan Arsip & Lainnya',
                shortTitle: 'Cadangkan & Pulihkan',
                title: 'Panduan Lainnya: Cadangkan (Backup) & Pulihkan (Restore) Data SPPG',
                menuPath: 'Lainnya -> Cadangkan & Pulihkan',
                targetRoute: 'cadangkan-pulihkan.index',
                targetLabel: 'Buka Cadangkan & Pulihkan',
                quickLinks: [
                    ['label' => 'Cadangkan & Pulihkan', 'route' => 'cadangkan-pulihkan.index'],
                ],
                roleAccess: 'Administrator & Member berizin Cadangkan & Pulihkan (Kepala SPPG & Admin; Paket Standart ke atas)',
                description: 'Pembuatan arsip backup terisolasi per Unit SPPG (database + media berkas), unduh langsung file ZIP, pratinjau isi tabel/berkas sebelum restore, dan restore dengan progres bar persentase live.',
                overview: 'Menu Lainnya -> Cadangkan & Pulihkan melindungi kesinambungan data operasional Unit SPPG Anda. Administrator unit dapat membuat cadangan berkala, memeriksa rincian tabel dan media di dalam arsip lewat modal Pratinjau, mengunduh arsip ZIP langsung, serta melakukan pemulihan data dengan pelacakan progres langkah demi langkah.',
                requires: ['cadangkan_pulihkan', null],
                prerequisites: [
                    'Pastikan tidak ada proses import massal atau transaksi besar yang sedang berjalan saat mengeksekusi Restore.',
                    'Simpan arsip cadangan penting secara berkala sebelum melakukan perubahan data besar.',
                ],
                steps: [
                    [
                        'title' => 'Pantau Ringkasan Penyimpanan & Riwayat Cadangan Unit',
                        'requires' => ['cadangkan_pulihkan', 'view'],
                        'detail' => 'Buka Lainnya -> Cadangkan & Pulihkan. Halaman menampilkan penggunaan kuota penyimpanan cadangan unit, daftar arsip cadangan yang tersedia beserta ukuran file, pembuat (nama & jabatan), dan waktu pembuatan (WITA).',
                        'fields' => ['Ringkasan Storage Unit', 'Daftar Riwayat Backup', 'Pelaksana & Waktu (WITA)'],
                    ],
                    [
                        'title' => 'Buat Cadangan Baru (Backup ZIP Terisolasi Unit SPPG)',
                        'requires' => ['cadangkan_pulihkan', 'create'],
                        'detail' => 'Klik tombol "Buat Cadangan Baru" untuk mengemas seluruh tabel operasional milik Unit SPPG Anda beserta aset foto/dokumen terkait ke dalam arsip ZIP terkompresi. Gunakan tombol "Unduh" pada riwayat untuk langsung mengunduh berkas tanpa menunggu di halaman.',
                        'fields' => ['Tombol Buat Cadangan Baru', 'Arsip DB + Media Terisolasi Unit', 'Unduh Langsung Berkas ZIP'],
                    ],
                    [
                        'title' => 'Pratinjau Isi Tabel & File di Dalam Arsip Backup',
                        'requires' => ['cadangkan_pulihkan', 'preview'],
                        'detail' => 'Sebelum memulihkan data, klik ikon "Pratinjau" (Preview) pada salah satu arsip untuk memeriksa daftar tabel database, jumlah baris rekaman, dan berkas media yang tersimpan di dalam arsip tersebut.',
                        'fields' => ['Modal Pratinjau Arsip', 'Daftar Tabel & Jumlah Baris', 'Daftar File Media'],
                    ],
                    [
                        'title' => 'Pulihkan (Restore) dari Riwayat atau Unggah File Cadangan',
                        'requires' => ['cadangkan_pulihkan', 'restore'],
                        'detail' => 'Klik "Pulihkan" pada riwayat arsip atau gunakan "Unggah & Pulihkan File (.zip)" untuk mengunggah arsip dari perangkat Anda. Selama proses berlangsung, sistem menampilkan Progress Bar persentase dan status tahap yang sedang berjalan.',
                        'sub_steps' => [
                            'Validasi integritas berkas ZIP & kecocokan tenant dijalankan otomatis sebelum database unit ditimpa.',
                            'Tombol lain tetap responsif dan hanya proses pemulihan aktif yang menampilkan indikator kemajuan agar pengguna tidak bingung.',
                        ],
                        'fields' => ['Pulihkan dari Riwayat', 'Unggah File Restore (.zip)', 'Progress Bar & Persentase Live'],
                    ],
                    [
                        'title' => 'Hapus Arsip Cadangan Lama untuk Menghemat Storage',
                        'requires' => ['cadangkan_pulihkan', 'delete'],
                        'detail' => 'Jika kapasitas penyimpanan unit mulai penuh, hapus arsip cadangan lama yang sudah diunduh secara aman ke komputer/penyimpanan eksternal melalui tombol Hapus.',
                        'fields' => ['Tombol Hapus Arsip'],
                    ],
                ],
                rules: [
                    'Cadangkan & Pulihkan tersedia mulai paket Standart ke atas (serta Trial).',
                    'Satu Unit SPPG hanya dapat mem-backup, mempratinjau, mengunduh, dan me-restore data milik unitnya sendiri (terisolasi ketat).',
                ],
                outputs: 'Arsip cadangan berkala aman (ZIP lengkap dengan database & media unit) serta kemampuan pemulihan cepat dan transparan.',
            ),
        ];
    }

    /**
     * Filter satu panduan sistem berdasarkan izin lengkap User (Role + Paket + Jabatan + Action).
     *
     * @param  array<string, mixed>  $guide
     * @return array<string, mixed>|null
     */
    private static function filterGuideForUser(array $guide, User $user): ?array
    {
        if (!self::passesPermissionSpec($user, $guide)) {
            return null;
        }

        // Filter quick_links yang diizinkan
        $allowedQuickLinks = [];
        foreach ($guide['quick_links'] ?? [] as $ql) {
            if (self::passesPermissionSpec($user, $ql)) {
                $allowedQuickLinks[] = [
                    'label' => $ql['label'],
                    'route' => $ql['route'],
                ];
            }
        }

        // Tentukan target_route utama yang valid untuk user
        $targetRoute = $guide['target_route'] ?? null;
        $targetLabel = $guide['target_label'] ?? null;
        if (!empty($guide['target_requires'])) {
            [$mod, $act] = $guide['target_requires'];
            if (!HakAksesService::can($user, $mod, $act)) {
                if (!empty($allowedQuickLinks)) {
                    $targetRoute = $allowedQuickLinks[0]['route'];
                    $targetLabel = 'Buka ' . $allowedQuickLinks[0]['label'];
                } else {
                    $targetRoute = null;
                    $targetLabel = null;
                }
            }
        } elseif ($targetRoute && empty($allowedQuickLinks) === false) {
            // Biarkan apa adanya jika target utama sudah sama dengan salah satu module yang lolos
        }

        // Filter steps berdasarkan sub-menu / action yang didapat user
        $allowedSteps = [];
        foreach ($guide['steps'] ?? [] as $step) {
            if (!self::passesPermissionSpec($user, $step)) {
                continue;
            }
            $cleanStep = $step;
            unset($cleanStep['requires'], $cleanStep['requires_all'], $cleanStep['requires_any']);
            $allowedSteps[] = $cleanStep;
        }

        if (empty($allowedSteps)) {
            return null;
        }

        $filterStringItems = static function (array $items) use ($user): array {
            $result = [];
            foreach ($items as $item) {
                if (is_array($item)) {
                    if (!self::passesPermissionSpec($user, $item)) {
                        continue;
                    }
                    $text = trim((string) ($item['text'] ?? ''));
                    if ($text !== '') {
                        $result[] = $text;
                    }
                } else {
                    $text = trim((string) $item);
                    if ($text !== '') {
                        $result[] = $text;
                    }
                }
            }
            return $result;
        };

        $clean = self::stripInternalKeys($guide);
        $stepCount = count($allowedSteps);
        $clean['target_route'] = $targetRoute;
        $clean['target_label'] = $targetLabel;
        $clean['quick_links'] = $allowedQuickLinks;
        $clean['steps'] = $allowedSteps;
        $clean['size_bytes'] = max(1024, $stepCount * 2048);
        $clean['size_formatted'] = $stepCount . ' Langkah';
        $clean['prerequisites'] = $filterStringItems($guide['prerequisites'] ?? []);
        $clean['rules'] = $filterStringItems($guide['rules'] ?? []);

        return $clean;
    }

    /**
     * Evaluasi specification izin ('requires', 'requires_all', 'requires_any') memakai HakAksesService.
     *
     * @param  array<string, mixed>  $spec
     */
    private static function passesPermissionSpec(User $user, array $spec): bool
    {
        if (!empty($spec['requires']) && is_array($spec['requires'])) {
            [$mod, $act] = $spec['requires'];
            if (!HakAksesService::can($user, (string) $mod, $act !== null ? (string) $act : null)) {
                return false;
            }
        }

        if (!empty($spec['requires_all']) && is_array($spec['requires_all'])) {
            foreach ($spec['requires_all'] as $pair) {
                [$mod, $act] = $pair;
                if (!HakAksesService::can($user, (string) $mod, $act !== null ? (string) $act : null)) {
                    return false;
                }
            }
        }

        if (!empty($spec['requires_any']) && is_array($spec['requires_any'])) {
            $anyPassed = false;
            foreach ($spec['requires_any'] as $pair) {
                [$mod, $act] = $pair;
                if (HakAksesService::can($user, (string) $mod, $act !== null ? (string) $act : null)) {
                    $anyPassed = true;
                    break;
                }
            }
            if (!$anyPassed) {
                return false;
            }
        }

        return true;
    }

    /**
     * Buang kunci metadata izin internal sebelum dikirim ke view/PDF/Inertia.
     *
     * @param  array<string, mixed>  $guide
     * @return array<string, mixed>
     */
    private static function stripInternalKeys(array $guide): array
    {
        unset($guide['requires'], $guide['requires_all'], $guide['requires_any'], $guide['target_requires']);

        if (!empty($guide['quick_links']) && is_array($guide['quick_links'])) {
            $guide['quick_links'] = array_values(array_map(fn ($ql) => [
                'label' => $ql['label'],
                'route' => $ql['route'],
            ], $guide['quick_links']));
        }

        if (!empty($guide['steps']) && is_array($guide['steps'])) {
            $guide['steps'] = array_values(array_map(function ($step) {
                unset($step['requires'], $step['requires_all'], $step['requires_any']);
                return $step;
            }, $guide['steps']));
        }

        foreach (['prerequisites', 'rules'] as $listKey) {
            if (!empty($guide[$listKey]) && is_array($guide[$listKey])) {
                $guide[$listKey] = array_values(array_map(
                    fn ($item) => is_array($item) ? (string) ($item['text'] ?? '') : (string) $item,
                    $guide[$listKey]
                ));
            }
        }

        return $guide;
    }

    /**
     * Helper konstruksi item panduan sistem standar agar seragam dengan struktur Petunjuk.
     *
     * @param  array<int, array<string, mixed>>  $quickLinks
     * @param  array<int, mixed>  $prerequisites
     * @param  array<int, array<string, mixed>>  $steps
     * @param  array<int, mixed>  $rules
     * @param  array{0:string,1:?string}|null  $requires
     * @param  array<int, array{0:string,1:?string}>  $requiresAny
     * @param  array<int, array{0:string,1:?string}>  $requiresAll
     * @param  array{0:string,1:?string}|null  $targetRequires
     * @return array<string, mixed>
     */
    private static function buildGuide(
        int $number,
        string $code,
        string $slug,
        string $category,
        string $shortTitle,
        string $title,
        string $menuPath,
        string $targetRoute,
        string $targetLabel,
        array $quickLinks,
        string $roleAccess,
        string $description,
        string $overview,
        array $prerequisites,
        array $steps,
        array $rules,
        string $outputs,
        ?array $requires = null,
        array $requiresAny = [],
        array $requiresAll = [],
        ?array $targetRequires = null
    ): array {
        $stepCount = count($steps);

        return [
            'id' => 'sistem-' . $slug,
            'type' => 'sistem',
            'type_label' => 'Sistem SIPEGE',
            'number' => $number,
            'code' => $code,
            'slug' => $slug,
            'title' => $title,
            'short_title' => $shortTitle,
            'category' => $category,
            'menu_path' => $menuPath,
            'target_route' => $targetRoute,
            'target_requires' => $targetRequires,
            'target_label' => $targetLabel,
            'quick_links' => $quickLinks,
            'role_access' => $roleAccess,
            'description' => $description,
            'overview' => $overview,
            'prerequisites' => $prerequisites,
            'steps' => $steps,
            'rules' => $rules,
            'outputs' => $outputs,
            'requires' => $requires,
            'requires_any' => $requiresAny,
            'requires_all' => $requiresAll,
            'filename' => $slug . '.html',
            'size_bytes' => max(1024, $stepCount * 2048),
            'size_formatted' => $stepCount . ' Langkah',
            'stream_url' => route('petunjuk.stream', ['type' => 'sistem', 'filename' => $slug]),
            'download_url' => route('petunjuk.download', ['type' => 'sistem', 'filename' => $slug]),
        ];
    }
}
