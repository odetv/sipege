<?php

namespace App\Services;

class SystemGuideCatalog
{
    /**
     * Daftar lengkap panduan penggunaan fitur sistem SIPEGE yang terarah step-by-step
     * dan akurat sesuai antarmuka aktual aplikasi.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        $raw = [
            [
                'number' => 1,
                'slug' => 'panduan-dashboard-profil-sppg-dan-pengingat',
                'code' => 'SYS-01',
                'title' => 'Panduan Dashboard, Profil Unit SPPG, Foto 4:3 & Pengingat Sistem',
                'short_title' => 'Dashboard, Profil SPPG & Pengingat Sistem',
                'category' => 'Panduan Awal & Dashboard',
                'menu_path' => 'Menu Utama -> Dashboard',
                'description' => 'Panduan langkah demi langkah memahami KPI Dashboard, navigasi 5 tab profil SPPG, mengganti & crop foto unit rasio 4:3, hingga menindaklanjuti modal pengingat.',
                'target_route' => 'dashboard',
                'target_label' => 'Buka Dashboard',
                'quick_links' => [
                    ['label' => 'Dashboard', 'route' => 'dashboard'],
                ],
                'role_access' => 'Semua Pengguna Terdaftar',
                'prerequisites' => [
                    'Akun sudah login, email terverifikasi, paket langganan aktif, dan proses Onboarding Unit SPPG sudah selesai.',
                ],
                'overview' => 'Menu Dashboard adalah halaman utama setelah masuk aplikasi untuk memantau ringkasan operasional SPPG harian, mengelola profil unit & pejabat, mengganti foto gedung/dapur SPPG berasio 4:3, memantau titik lokasi peta, serta mengecek pengingat kelengkapan data.',
                'steps' => [
                    [
                        'title' => 'Menindaklanjuti Modal Pengingat Kelengkapan Saat Awal Buka Web',
                        'detail' => 'Setiap kali membuka web di sesi browser/tab baru, sistem mengecek 4 kelengkapan utama. Bila ada yang belum terpenuhi, modal Pengingat Kelengkapan & Status SPPG muncul otomatis.',
                        'sub_steps' => [
                            'Periksa daftar peringatan yang muncul: Periode hampir berakhir/belum dibuat, Rekening Virtual Account (Kas & Bank) belum diisi, Slot Logo Wajib Aset Digital belum diisi, atau Dokumentasi Foto Laporan Harian periode aktif belum lengkap (< 4 foto).',
                            'Klik tombol aksi berwarna pada salah satu kartu peringatan (misal "Isi Rekening Bank" atau "Atur Aset Digital") untuk langsung lompat ke halaman yang perlu dilengkapi.',
                            'Jika ingin mengerjakannya nanti, klik "Mengerti, Tutup" (modal tidak akan mengganggu lagi selama tab browser belum ditutup).',
                        ],
                        'fields' => ['Modal Pengingat Awal', 'Tombol Aksi Per Kartu', 'Mengerti, Tutup'],
                    ],
                    [
                        'title' => 'Memantau Ringkasan & Navigasi 5 Tab Profil Dashboard',
                        'detail' => 'Di bawah Hero Banner Dashboard terdapat kartu statistik operasional serta bar navigasi 5 tab untuk memeriksa data identitas unit SPPG.',
                        'sub_steps' => [
                            'Klik tab "Data Unit SPPG" untuk melihat profil lembaga, ID/kode SPPG, alamat lengkap, nomor kontak, dan informasi operasional unit.',
                            'Klik tab "Data Kepala SPPG", "Data Pengawas Gizi", atau "Data Pengawas Keuangan" untuk mengecek data pejabat penanggung jawab unit.',
                            'Klik tab "Peta & Geospasial" untuk meninjau lokasi koordinat unit SPPG dan sebaran titik penerima manfaat di peta.',
                        ],
                        'fields' => ['Data Unit SPPG', 'Data Kepala SPPG', 'Data Pengawas Gizi', 'Data Pengawas Keuangan', 'Peta & Geospasial'],
                    ],
                    [
                        'title' => 'Mengubah & Memotong (Crop) Foto Unit SPPG Rasio 4:3 di Hero Banner',
                        'detail' => 'Foto profil Unit SPPG berada di sisi kanan atas Hero Banner Dashboard (melebar penuh kiri-kanan pada layar HP). Tombol aksi hanya muncul saat kursor diarahkan (hover) atau area foto disentuh.',
                        'sub_steps' => [
                            'Arahkan kursor (desktop) atau sentuh area foto Unit SPPG di Hero Banner (HP) hingga tombol "Pratinjau", "Ubah Foto", dan ikon Hapus muncul.',
                            'Klik tombol "Ubah Foto", lalu pilih berkas gambar dari komputer atau galeri HP.',
                            'Pada modal editor crop, geser dan sesuaikan kotak seleksi (terkunci otomatis pada rasio 4:3).',
                            'Klik Simpan untuk memperbarui foto unit SPPG.',
                        ],
                        'fields' => ['Hero Banner (Foto Unit SPPG)', 'Ubah Foto', 'Crop Rasio 4:3', 'Hapus Foto Unit SPPG'],
                    ],
                    [
                        'title' => 'Membuka Pratinjau Foto Unit SPPG Ukuran Penuh',
                        'detail' => 'Untuk memeriksa kualitas foto gedung/dapur SPPG secara detail, Anda dapat membuka pratinjau ukuran besar.',
                        'sub_steps' => [
                            'Klik langsung gambar foto Unit SPPG atau klik tombol "Pratinjau" saat hover/sentuh.',
                            'Modal pratinjau penuh akan terbuka agar foto dapat dilihat dengan jelas.',
                            'Tekan tombol tutup (X) atau klik area luar modal untuk kembali ke Dashboard.',
                        ],
                        'fields' => ['Tombol Pratinjau', 'Modal Pratinjau Penuh'],
                    ],
                ],
                'rules' => [
                    'Rasio pemotongan foto SPPG terkunci di 4:3 dan tanpa teks keterangan rasio di tampilan publik kartu.',
                    'Pada layar HP, area foto SPPG membentang penuh kiri-kanan agar jelas dilihat.',
                ],
                'outputs' => 'Dashboard terpantau, foto Unit SPPG terpasang rapi rasio 4:3, dan peringatan kelengkapan sistem tertangani.',
            ],
            [
                'number' => 2,
                'slug' => 'panduan-data-master-petugas-absensi-bonus-gaji',
                'code' => 'SYS-02',
                'title' => 'Panduan Data Master Petugas (Daftar, Kehadiran, Bonus & Pembayaran Gaji)',
                'short_title' => 'Data Master Petugas, Kehadiran, Bonus & Gaji',
                'category' => 'Panduan Data Master',
                'menu_path' => 'Data Master -> Petugas',
                'description' => 'Langkah lengkap mengelola Daftar Petugas + riwayat snapshot, mengisi presensi Rekap Kehadiran, mengatur Rekap Bonus, dan mencetak berkas Pembayaran Gaji BNI Direct.',
                'target_route' => 'petugas.index',
                'target_label' => 'Buka Daftar Petugas',
                'quick_links' => [
                    ['label' => 'Daftar Petugas', 'route' => 'petugas.index'],
                    ['label' => 'Rekap Kehadiran', 'route' => 'petugas.rekap-kehadiran'],
                    ['label' => 'Rekap Bonus', 'route' => 'petugas.rekap-bonus'],
                    ['label' => 'Pembayaran Gaji', 'route' => 'petugas.pembayaran-gaji'],
                ],
                'role_access' => 'Administrator, Kepala SPPG, Staf Keuangan, Member',
                'prerequisites' => [
                    'Data Unit SPPG aktif dan daftar Periode kerja sudah terdaftar.',
                ],
                'overview' => 'Menu Data Master -> Petugas mengelola seluruh SDM SPPG mulai dari pendaftaran biodata & shift kerja, pencatatan absensi harian, perhitungan bonus, hingga pengajuan pembayaran gaji & ekspor format BNI Direct.',
                'steps' => [
                    [
                        'title' => 'Membuka Sub-Menu Daftar Petugas & Menambah Data Baru',
                        'detail' => 'Daftarkan seluruh pejabat struktural maupun relawan/petugas lapangan SPPG agar tercatat resmi di sistem.',
                        'sub_steps' => [
                            'Buka Sidebar -> Data Master -> Petugas -> Daftar Petugas.',
                            'Klik tombol "Tambah Petugas" di kanan atas halaman.',
                            'Isi identitas lengkap (Nama, NIK, Jabatan seperti Kepala SPPG, Pengawas Gizi, Pengawas Keuangan, Koordinator Lapangan, Ahli Gizi, Petugas Keamanan, atau Relawan/Produksi).',
                            'Masukkan No. Telp setelah prefiks +62 (mulai langsung dari angka 8, hanya angka) dan email bila ada.',
                        ],
                        'fields' => ['Tambah Petugas', 'Identitas & Jabatan', 'No. Telp (+62 diawali 8)'],
                    ],
                    [
                        'title' => 'Mengatur Shift Kerja, Data Rekening & Menyimpan Petugas',
                        'detail' => 'Atur jadwal jam jaga/kerja dan rekening penerima gaji pada form yang sama sebelum disimpan.',
                        'sub_steps' => [
                            'Pada bagian Shift Kerja, klik "Tambah Shift" bila petugas memiliki jadwal jam khusus (format jam tersimpan misal 05.00).',
                            'Isi rincian Nama Bank, Nomor Rekening, dan Nama Pemilik Rekening untuk keperluan transfer gaji.',
                            'Tentukan tanggal efektif bila merupakan perubahan data, isi Keterangan Tambahan bila perlu, lalu klik "Simpan Petugas" (atau "Simpan Perubahan" saat mengedit).',
                        ],
                        'fields' => ['Tambah Shift', 'Data Rekening Bank', 'Simpan Petugas / Simpan Perubahan'],
                    ],
                    [
                        'title' => 'Memantau Riwayat Snapshot Perubahan Petugas',
                        'detail' => 'SIPEGE menyimpan snapshot petugas secara historis sehingga pergantian petugas atau pejabat tidak mengubah riwayat laporan tanggal-tanggal sebelumnya.',
                        'sub_steps' => [
                            'Cari baris petugas pada tabel Daftar Petugas.',
                            'Klik tombol ikon Riwayat untuk membuka timeline perubahan data petugas.',
                            'Periksa tanggal efektif setiap versi data pejabat/petugas yang tercatat.',
                        ],
                        'fields' => ['Timeline Riwayat Snapshot'],
                    ],
                    [
                        'title' => 'Mengisi Rekap Kehadiran & Penyesuaian Gaji Harian',
                        'detail' => 'Catat presensi kerja harian setiap petugas agar perhitungan hak gaji berjalan otomatis.',
                        'sub_steps' => [
                            'Buka Data Master -> Petugas -> Rekap Kehadiran.',
                            'Pilih periode atau tanggal kerja yang akan dicatat.',
                            'Tandai status kehadiran tiap petugas (Hadir / Izin / Sakit / Alpha) lalu simpan presensi.',
                            'Jika ada penyesuaian upah harian pada tanggal tertentu, buka modal edit nominal gaji harian lalu klik "Simpan Nominal".',
                        ],
                        'fields' => ['Filter Tanggal/Periode', 'Status Kehadiran', 'Simpan Nominal'],
                    ],
                    [
                        'title' => 'Mengelola Rekap Bonus & Mengajukan Pembayaran Gaji (BNI Direct)',
                        'detail' => 'Setelah presensi periode lengkap, hitung bonus (bila ada) lalu ajukan pembayaran dan unduh berkas transfer bank.',
                        'sub_steps' => [
                            'Buka Data Master -> Petugas -> Rekap Bonus untuk menginput bonus periode dan klik "Simpan Bonus".',
                            'Masuk ke Data Master -> Petugas -> Pembayaran Gaji dan pilih periode penggajian.',
                            'Klik "Download CSV" untuk menghasilkan format BNI Direct, "Download XLS" untuk rekap Excel, atau "Daftar Relawan Harian" untuk lampiran daftar hadir.',
                            'Klik "Ya, Ajukan Pembayaran" untuk meneruskan pengajuan gaji ke modul Keuangan.',
                        ],
                        'fields' => ['Simpan Bonus', 'Download CSV (BNI Direct)', 'Download XLS', 'Daftar Relawan Harian', 'Ya, Ajukan Pembayaran'],
                    ],
                ],
                'rules' => [
                    'Jabatan inti (Kepala SPPG, Pengawas Gizi, Pengawas Keuangan, Koordinator Lapangan) digunakan otomatis pada blok tanda tangan PDF laporan.',
                    'Riwayat snapshot menjaga agar perubahan nama pejabat hari ini tidak mengubah pejabat penandatangan pada PDF tanggal minggu lalu.',
                ],
                'outputs' => 'Database petugas + snapshot per tanggal, rekap kehadiran & bonus, file BNI Direct CSV, file Excel gaji, dan pengajuan transaksi Keuangan.',
            ],
            [
                'number' => 3,
                'slug' => 'panduan-penerima-manfaat-kpm-distribusi-insentif',
                'code' => 'SYS-03',
                'title' => 'Panduan Penerima Manfaat (Daftar KPM, Kategori, Distribusi & Insentif)',
                'short_title' => 'Penerima Manfaat (KPM), Kategori, Distribusi & Insentif',
                'category' => 'Panduan Data Master',
                'menu_path' => 'Data Master -> Penerima Manfaat',
                'description' => 'Langkah detail mengelola Kategori KPM, menambah Daftar Kelompok Penerima Manfaat (KPM) dengan rincian porsi & alergi, meninjau Rekap Distribusi, dan Pembayaran Insentif.',
                'target_route' => 'penerima-manfaat.daftar-kpm',
                'target_label' => 'Buka Daftar KPM',
                'quick_links' => [
                    ['label' => 'Daftar KPM', 'route' => 'penerima-manfaat.daftar-kpm'],
                    ['label' => 'Kategori KPM', 'route' => 'penerima-manfaat.kategori-kpm.index'],
                    ['label' => 'Rekap Distribusi', 'route' => 'penerima-manfaat.rekap-distribusi'],
                    ['label' => 'Pembayaran Insentif', 'route' => 'penerima-manfaat.pembayaran-insentif'],
                ],
                'role_access' => 'Administrator, Staf Gizi, Staf Keuangan, Member',
                'prerequisites' => [
                    'Daftar Kategori KPM sasaran sudah tersedia.',
                ],
                'overview' => 'Sub-menu Penerima Manfaat mengatur seluruh lembaga sasaran program MBG (sekolah, posyandu, balita, ibu hamil/menyusui) beserta rincian jumlah porsi kecil, porsi besar, dan catatan alergi per anak/penerima.',
                'steps' => [
                    [
                        'title' => 'Menyesuaikan Kategori KPM Sasaran',
                        'detail' => 'Pastikan klasifikasi kelompok penerima manfaat dan jenis porsi sudah sesuai sebelum menambah kelompok.',
                        'sub_steps' => [
                            'Buka Data Master -> Penerima Manfaat -> Kategori KPM.',
                            'Periksa daftar kategori (misalnya PAUD/TK, SD, SMP, SMA/SMK, Ibu Hamil, Ibu Menyusui, Posyandu/Balita).',
                            'Tambahkan atau ubah sub-kategori beserta penentuan apakah masuk Porsi Kecil atau Porsi Besar.',
                        ],
                        'fields' => ['Kategori KPM', 'Sub-Kategori', 'Jenis Porsi (Kecil / Besar)'],
                    ],
                    [
                        'title' => 'Menambah Kelompok Penerima Manfaat (Daftar KPM)',
                        'detail' => 'Masukkan setiap titik sekolah atau posyandu yang dilayani SPPG beserta rincian jumlah siswanya.',
                        'sub_steps' => [
                            'Buka Data Master -> Penerima Manfaat -> Daftar KPM lalu klik "Tambah Kelompok".',
                            'Isi Nama Kelompok (nama sekolah/posyandu), pilih Kategori, serta lengkapi Desa/Kelurahan dan Kecamatan.',
                            'Isi rincian jumlah penerima pada setiap tingkatan/kelas; sistem otomatis menghitung total Porsi Kecil dan Porsi Besar.',
                            'Tambahkan catatan Alergi (nama/kelas & jenis alergen) apabila ada penerima dengan pantangan pangan, lalu simpan.',
                        ],
                        'fields' => ['Tambah Kelompok', 'Nama Kelompok & Kategori', 'Rincian Porsi Kecil & Besar', 'Keterangan Alergi'],
                    ],
                    [
                        'title' => 'Meninjau Riwayat Snapshot KPM saat Jumlah Sasaran Berubah',
                        'detail' => 'Jika di tengah periode terdapat penambahan/pengurangan siswa pada sebuah sekolah, edit data KPM terkait agar snapshot tercatat per tanggal.',
                        'sub_steps' => [
                            'Klik Ubah pada kelompok KPM yang jumlah penerimanya berubah, perbarui angka rinciannya, lalu simpan.',
                            'Klik ikon Riwayat pada baris KPM untuk melihat perubahan jumlah porsi dari tanggal ke tanggal.',
                        ],
                        'fields' => ['Riwayat Snapshot KPM', 'Tanggal Efektif'],
                    ],
                    [
                        'title' => 'Memantau Rekap Distribusi & Mengajukan Pembayaran Insentif',
                        'detail' => 'Gunakan sub-menu Rekap Distribusi dan Pembayaran Insentif untuk memverifikasi realisasi pengiriman porsi.',
                        'sub_steps' => [
                            'Buka Data Master -> Penerima Manfaat -> Rekap Distribusi dan pilih periode untuk melihat total porsi terkirim per kelompok.',
                            'Buka Data Master -> Penerima Manfaat -> Pembayaran Insentif untuk memeriksa perhitungan insentif sasaran/kader lalu klik "Ya, Ajukan Pembayaran".',
                        ],
                        'fields' => ['Rekap Distribusi', 'Pembayaran Insentif', 'Ya, Ajukan Pembayaran'],
                    ],
                ],
                'rules' => [
                    'Jumlah Porsi Kecil, Porsi Besar, dan daftar Alergi pada Daftar KPM langsung tersinkron ke form Work Order / Rancang Menu serta Label Kemasan.',
                    'Riwayat perubahan KPM menjaga konsistensi jumlah porsi pada Work Order tanggal sebelumnya.',
                ],
                'outputs' => 'Master KPM + timeline snapshot historis, kalkulasi porsi sasaran otomatis, rekap distribusi, dan ajuan insentif.',
            ],
            [
                'number' => 4,
                'slug' => 'panduan-data-master-supplier-dan-rekanan',
                'code' => 'SYS-04',
                'title' => 'Panduan Data Master Supplier (Identitas Legal, NIB, NPWP & Rekening)',
                'short_title' => 'Data Master Supplier & Kelengkapan Legalitas',
                'category' => 'Panduan Data Master',
                'menu_path' => 'Data Master -> Supplier',
                'description' => 'Tata cara mengisi data Supplier dengan lengkap: identitas usaha, validasi nomor HP & kode pos, NIB, Nama Sesuai NIB, NPWP, Data Rekening Bank, dan snapshot riwayat.',
                'target_route' => 'supplier.index',
                'target_label' => 'Buka Daftar Supplier',
                'quick_links' => [
                    ['label' => 'Daftar Supplier', 'route' => 'supplier.index'],
                ],
                'role_access' => 'Administrator, Staf Keuangan, Member',
                'prerequisites' => [
                    'Memiliki data legalitas dan rekening supplier: NIB, Nama Sesuai NIB, NPWP, Nama Bank, Nomor Rekening, dan Nama Pemilik Rekening.',
                ],
                'overview' => 'Menu Data Master -> Supplier menyimpan daftar seluruh rekanan penyedia bahan baku pangan (KDMP, Koperasi, BUMDes, UMKM) dan vendor barang operasional SPPG.',
                'steps' => [
                    [
                        'title' => 'Membuka Modal Tambah Supplier & Mengisi Profil Usaha',
                        'detail' => 'Masukkan identitas dasar dan kontak rekanan penyedia barang/bahan baku.',
                        'sub_steps' => [
                            'Buka Data Master -> Supplier dan klik tombol "Tambah Supplier Baru" (atau "Tambah Supplier Pertama").',
                            'Isi Nama Supplier, Kategori/Jenis (Bahan Baku atau Operasional), serta No. Telp / WhatsApp setelah kode +62 (dimulai angka 8, hanya angka).',
                            'Lengkapi wilayah (Provinsi, Kabupaten/Kota, Kecamatan, Desa/Kelurahan), alamat lengkap, dan Kode Pos (hanya angka).',
                        ],
                        'fields' => ['Tambah Supplier Baru', 'Nama & Kategori Supplier', 'No. Telp / WhatsApp (+62)', 'Alamat & Kode Pos (Angka)'],
                    ],
                    [
                        'title' => 'Mengisi Field Wajib Legalitas (NIB, Nama Sesuai NIB, NPWP)',
                        'detail' => 'Setiap supplier wajib dilengkapi nomor legalitas usaha resmi.',
                        'sub_steps' => [
                            'Ketik NIB (Nomor Induk Berusaha) dengan karakter angka saja.',
                            'Isi Nama Sesuai NIB persis sesuai dokumen perizinan.',
                            'Ketik NPWP supplier dengan karakter angka saja.',
                        ],
                        'fields' => ['NIB (Wajib Angka)', 'Nama Sesuai NIB (Wajib)', 'NPWP (Wajib Angka)'],
                    ],
                    [
                        'title' => 'Mengisi Data Rekening Bank Supplier & Menyimpan',
                        'detail' => 'Lengkapi informasi rekening pembayaran rekanan agar siap dipakai pada pengajuan/verifikasi PO.',
                        'sub_steps' => [
                            'Pilih Nama Bank dari dropdown daftar bank resmi.',
                            'Masukkan Nomor Rekening dengan angka saja.',
                            'Ketik Nama Pemilik Rekening sesuai buku tabungan/rekening koran.',
                            'Klik Simpan untuk mendaftarkan supplier dan membentuk snapshot awal.',
                        ],
                        'fields' => ['Bank (Dropdown)', 'Nomor Rekening (Wajib Angka)', 'Nama Pemilik Rekening (Wajib)'],
                    ],
                    [
                        'title' => 'Mengelola Status Aktif & Riwayat Perubahan Supplier',
                        'detail' => 'Pantau perubahan data rekening atau kontak supplier secara historis tanpa kehilangan catatan transaksi lama.',
                        'sub_steps' => [
                            'Gunakan tombol status untuk mengaktifkan atau menonaktifkan sementara seorang supplier.',
                            'Klik tombol "Riwayat" pada baris supplier untuk melihat seluruh snapshot perubahan sebelumnya.',
                        ],
                        'fields' => ['Status Aktif/Nonaktif', 'Tombol Riwayat'],
                    ],
                ],
                'rules' => [
                    'Kolom No. Telp, Kode Pos, NIB, NPWP, dan Nomor Rekening divalidasi ketat hanya menerima angka.',
                    'NIB, Nama Sesuai NIB, NPWP, Bank, Nomor Rekening, dan Nama Pemilik Rekening wajib diisi.',
                ],
                'outputs' => 'Daftar Supplier valid yang muncul otomatis pada Verifikasi PO Keuangan dan form Penerimaan.',
            ],
            [
                'number' => 5,
                'slug' => 'panduan-manajemen-periode-operasional',
                'code' => 'SYS-05',
                'title' => 'Panduan Manajemen Periode Operasional SPPG',
                'short_title' => 'Manajemen Periode Operasional',
                'category' => 'Panduan Data Master',
                'menu_path' => 'Data Master -> Periode',
                'description' => 'Cara mengecek periode aktif lewat 5 tab filter, membuat periode baru sebelum H-1/H-0 berakhir, dan memahami keterkaitannya dengan filter & laporan mingguan.',
                'target_route' => 'periode.index',
                'target_label' => 'Buka Menu Periode',
                'quick_links' => [
                    ['label' => 'Menu Periode', 'route' => 'periode.index'],
                ],
                'role_access' => 'Administrator, Kepala SPPG, Staf Keuangan, Member',
                'prerequisites' => [
                    'Mengetahui nomor urut periode dan tanggal mulai hingga tanggal selesai operasional SPPG.',
                ],
                'overview' => 'Menu Data Master -> Periode mengatur periode operasional SPPG (biasanya siklus 14 hari). Periode menjadi dasar filter waktu di modul Gizi, Penerimaan, Keuangan, Residu, dan Laporan Mingguan.',
                'steps' => [
                    [
                        'title' => 'Memantau & Memfilter Daftar Periode',
                        'detail' => 'Gunakan 5 filter tab yang tersedia untuk memeriksa status seluruh periode pada unit SPPG Anda.',
                        'sub_steps' => [
                            'Buka Sidebar -> Data Master -> Periode.',
                            'Klik tab filter: "Semua Periode", "Aktif Berjalan", "Penyesuaian", "Tampil di List", atau "Sembunyi di List".',
                            'Periksa rentang Tanggal Mulai dan Tanggal Selesai periode yang sedang berjalan.',
                        ],
                        'fields' => ['Semua Periode / Aktif Berjalan', 'Penyesuaian', 'Tampil di List / Sembunyi di List'],
                    ],
                    [
                        'title' => 'Menambahkan Periode Baru & Penyesuaian Periode Lampau',
                        'detail' => 'Buat periode baru sebelum periode berjalan berakhir, atau atur penyesuaian awal bila SPPG pernah berjalan sebelum menggunakan aplikasi.',
                        'sub_steps' => [
                            'Klik tombol "Tambah Periode [Nomor]" (atau klik tombol Buat Periode Baru pada modal pengingat saat web dibuka).',
                            'Masukkan Nomor Periode berikutnya, pilih Tanggal Mulai dan Tanggal Selesai, lalu atur opsi Penyesuaian atau Tampil di List kemudian simpan.',
                            'Jika perlu mencatat periode lampau sebelum operasional di aplikasi, klik tombol "Penyesuaian Periode" -> lengkapi rentang tanggal -> klik "Simpan & Terapkan Penyesuaian".',
                        ],
                        'fields' => ['Tambah Periode', 'Penyesuaian Periode', 'Simpan & Terapkan Penyesuaian'],
                    ],
                ],
                'rules' => [
                    'Modal pengingat awal web muncul otomatis jika periode aktif tersisa <= 1 hari (H-1 / H-0 / lewat) dan periode berikutnya belum dibuat.',
                    'Nama file PDF Laporan Mingguan otomatis mengikuti Nomor Periode serta rentang tanggal periode terkait.',
                ],
                'outputs' => 'Daftar periode terstruktur yang dipakai di seluruh filter PeriodDateFilterBar dan Laporan Mingguan.',
            ],
            [
                'number' => 6,
                'slug' => 'panduan-kas-bank-rekening-va-dan-saldo-awal',
                'code' => 'SYS-06',
                'title' => 'Panduan Kas & Bank (Rekening Virtual Account & Saldo Awal)',
                'short_title' => 'Kas & Bank (Rekening VA & Saldo Awal)',
                'category' => 'Panduan Data Master',
                'menu_path' => 'Data Master -> Kas & Bank',
                'description' => 'Panduan lengkap pengisian Rekening Virtual Account (VA) wajib SPPG (Jenis Bank, KCP, Nama Rekening, Nomor VA angka) serta pencatatan Saldo Awal Bank dan Petty Cash.',
                'target_route' => 'kas-bank.index',
                'target_label' => 'Buka Kas & Bank',
                'quick_links' => [
                    ['label' => 'Kas & Bank', 'route' => 'kas-bank.index'],
                ],
                'role_access' => 'Administrator, Staf Keuangan, Member',
                'prerequisites' => [
                    'Menyiapkan informasi Jenis Bank, Kantor Cabang (KCP), Nama Rekening atas nama SPPG, dan Nomor Virtual Account (VA).',
                ],
                'overview' => 'Menu Data Master -> Kas & Bank adalah satu menu tunggal untuk mengatur Rekening Bank (VA) resmi SPPG dan Saldo Awal pembukuan. Jika rekening VA wajib belum diisi, muncul badge "Wajib" di Sidebar serta kartu peringatan di modal awal web.',
                'steps' => [
                    [
                        'title' => 'Mengisi Rekening Virtual Account (VA) SPPG (1 Rekening Per SPPG)',
                        'detail' => 'Lengkapi 1 rekening Virtual Account resmi SPPG sebagai syarat wajib kelengkapan data master.',
                        'sub_steps' => [
                            'Buka Sidebar -> Data Master -> Kas & Bank.',
                            'Klik tombol "Tambah Rekening Bank" (atau "Isi Rekening Bank Sekarang").',
                            'Pilih "Jenis Bank" dari daftar bank (seragam dengan daftar bank pada menu Supplier).',
                            'Isi "Kantor Cabang (KCP)" serta ketik "Nama Rekening (Atas Nama)" sesuai rekening resmi SPPG (kolom ini defaultnya kosong).',
                            'Masukkan "Nomor Virtual Account (VA)" hanya berupa angka (contoh format: 9881234567890001), lalu klik "Tambah Rekening".',
                            'Setelah rekening tersimpan, tombol tambah berubah menjadi "Ubah Rekening Bank" / tombol "Edit" dan "Hapus" pada kartu rekening (1 SPPG hanya memiliki 1 rekening).',
                        ],
                        'fields' => ['Jenis Bank (Wajib)', 'Kantor Cabang / KCP (Wajib)', 'Nama Rekening / Atas Nama (Wajib)', 'Nomor Virtual Account / VA (Wajib Angka)'],
                    ],
                    [
                        'title' => 'Mengelola & Memperbarui Saldo Awal Kas dan Bank',
                        'detail' => 'Catat saldo awal pembukaan kas dan bank pada tab/bagian Saldo Awal sebagai dasar saldo permulaan pembukuan Keuangan.',
                        'sub_steps' => [
                            'Buka bagian/tab "Saldo Awal" di halaman Kas & Bank, isi Tanggal Saldo Awal, Nominal Saldo Awal (Rp), dan Keterangan lalu klik "Tetapkan Saldo Awal" -> konfirmasi "Ya, Tetapkan Saldo Awal".',
                            'Bila saldo awal sudah ditetapkan dan perlu dikoreksi, klik "Ubah Saldo Awal" -> perbarui angka -> klik "Simpan Perubahan" (atau gunakan opsi Tarik / Reset bila perlu mengatur ulang).',
                            'Saldo awal langsung terhitung pada modul Keuangan (Transaksi, BKU, BP Bank, dan BP Petty Cash).',
                        ],
                        'fields' => ['Saldo Awal', 'Tetapkan Saldo Awal', 'Ubah Saldo Awal', 'Tarik / Reset Saldo Awal'],
                    ],
                ],
                'rules' => [
                    'Setiap unit SPPG hanya dapat mengisi 1 Rekening Bank (Virtual Account) resmi; gunakan Edit atau Hapus bila ingin mengganti data rekening.',
                    'Seluruh kolom pengisian Rekening Bank (Jenis Bank, KCP, Nama Rekening, dan Nomor VA) wajib diisi.',
                    'Nomor rekening konvensional telah dihapus; hanya menggunakan Nomor Virtual Account (VA) berisi angka.',
                    'Badge peringatan "Wajib" di menu Kas & Bank otomatis hilang setelah rekening VA aktif tersimpan.',
                ],
                'outputs' => 'Rekening VA SPPG aktif (tanpa peringatan Wajib) dan posisi Saldo Awal kas/bank tercatat untuk pembukuan.',
            ],
            [
                'number' => 7,
                'slug' => 'panduan-penerimaan-bahan-baku-dan-barang-operasional',
                'code' => 'SYS-07',
                'title' => 'Panduan Penerimaan Bahan Baku & Barang Operasional (+ Tautan Publik)',
                'short_title' => 'Penerimaan Bahan/Barang, Foto & Ekspor PDF',
                'category' => 'Panduan Operasional & Gizi',
                'menu_path' => 'Operasional -> Penerimaan',
                'description' => 'Langkah detail mencatat penerimaan multi-item, mengunggah foto dokumentasi per barang (1-10 foto), mengaitkan WO, memakai link publik HP, dan unduh PDF A4 Landscape.',
                'target_route' => 'penerimaan.index',
                'target_label' => 'Buka Menu Penerimaan',
                'quick_links' => [
                    ['label' => 'Menu Penerimaan', 'route' => 'penerimaan.index'],
                ],
                'role_access' => 'Administrator, Petugas Penerimaan, Staf Gizi, Staf Keuangan, Member',
                'prerequisites' => [
                    'Data Supplier disarankan sudah terisi pada Data Master agar mudah dipilih.',
                ],
                'overview' => 'Menu Operasional -> Penerimaan menampilkan data kedatangan bahan baku dan barang operasional (default filter Hari Ini dalam zona waktu WITA). Mendukung penginputan banyak item sekaligus, foto dokumentasi langsung pada setiap item, form smartphone publik, serta laporan PDF harian.',
                'steps' => [
                    [
                        'title' => 'Membuka Form & Mengisi Data Penerima, Waktu (WITA) & Work Order',
                        'detail' => 'Mulai pencatatan setiap kali ada pengiriman barang dari pemasok ke gudang/dapur SPPG.',
                        'sub_steps' => [
                            'Buka Sidebar -> Operasional -> Penerimaan lalu klik tombol Catat Penerimaan Baru.',
                            'Tentukan Hari/Tanggal dan Waktu Terima (otomatis mengacu zona waktu WITA).',
                            'Pilih Supplier pengirim dari dropdown dan isi nama Petugas Penerima.',
                            'Jika penerimaan ini terkait pengadaan Work Order tanggal tertentu, pilih Work Order pada dropdown kaitkan WO.',
                        ],
                        'fields' => ['Tanggal & Waktu Terima (WITA)', 'Supplier (Dropdown)', 'Petugas Penerima', 'Kaitkan Work Order (Opsional)'],
                    ],
                    [
                        'title' => 'Mengisi Multi-Item Barang, Satuan Manual/List & Kondisi + Foto Per Item',
                        'detail' => 'Setiap pengisian mendukung lebih dari 1 item sekaligus dengan bukti foto terpasang di masing-masing item.',
                        'sub_steps' => [
                            'Isi Nama Bahan/Barang, pilih Kategori (Bahan Baku atau Operasional), dan masukkan Jumlah serta Satuan (pilih dari daftar satuan seperti di Rancang Menu atau ketik satuan manual jika tidak tersedia).',
                            'Pilih Kondisi Barang dari dropdown: Sesuai, Tidak Sesuai, Kurang, Sebagian Rusak, atau Semua Rusak.',
                            'Pada bagian foto di dalam kartu barang tersebut, ambil foto langsung lewat kamera atau pilih dari galeri (wajib minimal 1 foto, maksimal 10 foto per barang; dikompresi otomatis).',
                            'Klik "Tambah Barang" / "Tambah Barang Lainnya" untuk menambah baris item kedua dan seterusnya, lalu klik Simpan.',
                        ],
                        'fields' => ['Kategori (Bahan Baku / Operasional)', 'Jumlah & Satuan (Dropdown / Manual)', 'Kondisi Barang (5 Pilihan)', 'Foto Per Barang (1-10 Foto)', 'Tambah Barang Lainnya'],
                    ],
                    [
                        'title' => 'Menangani Peringatan Tutup Modal, Lihat Detail & Edit Foto',
                        'detail' => 'Form dilengkapi pengaman pengisian serta pemisahan tegas antara tampilan baca dan edit foto.',
                        'sub_steps' => [
                            'Bila modal atau tab tidak sengaja tersilang saat ada isian belum disimpan, modal peringatan akan menahan agar Anda dapat memilih Lanjut Mengisi atau Keluar.',
                            'Pada daftar tersimpan, klik tombol Lihat untuk meninjau detail barang dan preview foto (hanya lihat).',
                            'Untuk menambah atau menghapus foto dokumentasi sesudah disimpan, buka tombol Edit pada item terkait.',
                        ],
                        'fields' => ['Modal Peringatan Tutup Tidak Sengaja', 'Lihat (Read-Only)', 'Edit (Tambah/Hapus Foto)'],
                    ],
                    [
                        'title' => 'Membagikan Tautan Publik Form Lapor Penerimaan (/lapor-penerimaan)',
                        'detail' => 'Permudah petugas penerima barang menginput langsung lewat HP tanpa perlu login dashboard.',
                        'sub_steps' => [
                            'Klik "Salin Link" pada panel Tautan Publik di halaman Penerimaan dan kirimkan ke petugas penerima.',
                            'Petugas membuka link tersebut di HP, mengisi item + foto langsung (1-10 foto), lalu kirim.',
                            'Di bagian bawah form publik, Riwayat Penerimaan tersembunyi secara default; klik tombol tampilkan riwayat untuk melihat data sekaligus foto dokumentasinya.',
                        ],
                        'fields' => ['Salin Link Lapor Penerimaan', 'Opsi Tampilkan/Sembunyikan Riwayat Publik'],
                    ],
                    [
                        'title' => 'Mengunduh Laporan PDF Harian (A4 Landscape)',
                        'detail' => 'Ekspor dokumen laporan penerimaan resmi per tanggal tunggal siap tanda tangan.',
                        'sub_steps' => [
                            'Filter rentang/periode hanya untuk melihat daftar di tabel. Untuk unduh PDF, pilih tanggal tunggal pada kolom tanggal.',
                            'Klik tombol "Unduh PDF (A4)".',
                            'Sistem menghasilkan file bernama Laporan Penerimaan Pengadaan DD-MM-YYYY.pdf (A4 Landscape) berisi kop BGN & Yayasan, kolom Hari/Tanggal & Waktu WITA di tiap baris, foto besar mengisi tabel, kesimpulan di akhir, dan TTD Pengawas Keuangan, Pengawas Gizi, Koordinator Lapangan, dan Kepala SPPG.',
                        ],
                        'fields' => ['Unduh PDF (A4)', 'Format File: Laporan Penerimaan Pengadaan DD-MM-YYYY.pdf'],
                    ],
                ],
                'rules' => [
                    'Minimal 1 foto dan maksimal 10 foto dokumentasi pada setiap baris item penerimaan.',
                    'Unduh PDF hanya berlaku untuk 1 tanggal tunggal (tidak menggabungkan rentang beberapa hari dalam satu file).',
                ],
                'outputs' => 'Arsip pengadaan penerimaan lengkap dengan foto per item, tautan lapor lapangan HP, dan PDF A4 Landscape WITA.',
            ],
            [
                'number' => 8,
                'slug' => 'panduan-gizi-database-pangan-analisa-pm-resep-kalender',
                'code' => 'SYS-08',
                'title' => 'Panduan Modul Gizi: Database Pangan, Analisa PM, Resep & Kalender Menu',
                'short_title' => 'Database Pangan, Analisa PM, Resep & Kalender Menu',
                'category' => 'Panduan Operasional & Gizi',
                'menu_path' => 'Operasional -> Gizi',
                'description' => 'Panduan bertahap menelusuri komposisi zat gizi di Database Pangan, menghitung target kecukupan gizi di Analisa PM, menyimpan Resep Makanan, dan memantau Kalender Menu.',
                'target_route' => 'gizi.database-pangan',
                'target_label' => 'Buka Database Pangan',
                'quick_links' => [
                    ['label' => 'Database Pangan', 'route' => 'gizi.database-pangan'],
                    ['label' => 'Analisa PM', 'route' => 'gizi.analisa-pm'],
                    ['label' => 'Kalender Menu', 'route' => 'gizi.kalender-menu'],
                    ['label' => 'Resep Makanan', 'route' => 'gizi.resep-makanan'],
                ],
                'role_access' => 'Administrator, Staf Gizi, Kepala SPPG, Member',
                'prerequisites' => [
                    'Daftar KPM pada Data Master sudah terisi agar Analisa PM menghitung target AKG secara akurat.',
                ],
                'overview' => 'Sub-menu pendukung di dalam menu Gizi membantu ahli gizi menyiapkan referensi komposisi bahan pangan, memetakan target kecukupan gizi tiap sasaran, mendokumentasikan resep standar, dan memantau kalender siklus menu.',
                'steps' => [
                    [
                        'title' => 'Menelusuri Nilai Gizi di Database Pangan',
                        'detail' => 'Gunakan tabel pangan terintegrasi untuk mengecek kandungan gizi per 100 gram bahan makanan.',
                        'sub_steps' => [
                            'Buka Sidebar -> Operasional -> Gizi -> Database Pangan.',
                            'Pilih sumber dataset yang diinginkan: TKPI 2020, NutriSurvey (.fta seperti indo.fta), CSV, atau pencarian online FatSecret.',
                            'Ketik nama bahan pangan di kotak pencarian untuk melihat angka Energi (kkal), Protein, Lemak, Karbohidrat, dan Serat.',
                        ],
                        'fields' => ['Dataset TKPI / NutriSurvey .fta / FatSecret', 'Pencarian Bahan Pangan'],
                    ],
                    [
                        'title' => 'Memeriksa Target Gizi Sasaran pada Analisa PM',
                        'detail' => 'Lihat kebutuhan angka kecukupan gizi harian berdasarkan rincian kelompok KPM aktif.',
                        'sub_steps' => [
                            'Buka Gizi -> Analisa PM.',
                            'Periksa total Penerima Manfaat yang dibagi menjadi kelompok Porsi Kecil dan Porsi Besar.',
                            'Cocokkan acuan standar AKG tiap jenjang agar komposisi menu harian memenuhi target.',
                        ],
                        'fields' => ['Ringkasan Porsi Kecil vs Porsi Besar', 'Rujukan Standar AKG'],
                    ],
                    [
                        'title' => 'Menyusun & Mengelola Koleksi Resep Makanan',
                        'detail' => 'Simpan resep sub-menu atau satu paket menu lengkap agar bisa langsung dimuat saat merancang menu harian.',
                        'sub_steps' => [
                            'Buka Gizi -> Resep Makanan.',
                            'Filter berdasarkan tipe ("Sub-Menu" atau "Paket Lengkap") dan kategori resep.',
                            'Buat atau sunting resep baru, lalu gunakan tombol terapkan untuk memasukkannya ke form Rancang Menu.',
                        ],
                        'fields' => ['Filter Tipe (Sub-Menu / Paket Menu)', 'Tambah / Edit / Terapkan Resep'],
                    ],
                    [
                        'title' => 'Memantau Siklus Jadwal pada Kalender Menu',
                        'detail' => 'Pantau kesiapan menu sepanjang periode pada tampilan kalender.',
                        'sub_steps' => [
                            'Buka Gizi -> Kalender Menu dan pilih Periode yang ingin dipantau.',
                            'Tinjau status Work Order dan nama menu pada setiap sel tanggal kalender.',
                            'Klik item tanggal jika ingin langsung membuka atau menyunting Work Order di Rancang Menu.',
                        ],
                        'fields' => ['Filter Periode Kalender', 'Status Menu Per Tanggal'],
                    ],
                ],
                'rules' => [
                    'Setiap tanggal distribusi hanya boleh memiliki 1 Work Order menu.',
                    'Resep juga bisa disimpan langsung dari Langkah 2 saat menyusun bahan pangan di Rancang Menu.',
                ],
                'outputs' => 'Referensi gizi bahan akurat, acuan AKG sasaran, pustaka resep siap pakai ulang, dan visualisasi Kalender Menu.',
            ],
            [
                'number' => 9,
                'slug' => 'panduan-rancang-menu-otomatis-manual-dan-work-order',
                'code' => 'SYS-09',
                'title' => 'Panduan Rancang Menu (Otomatis & Manual), Daftar Menu & Work Order',
                'short_title' => 'Rancang Menu Otomatis/Manual & Work Order',
                'category' => 'Panduan Operasional & Gizi',
                'menu_path' => 'Operasional -> Gizi -> Rancang Menu (Otomatis / Manual)',
                'description' => 'Langkah terurut menyusun Work Order produksi harian: Rancang Menu Otomatis (4 langkah lengkap hingga ajukan PO ke Keuangan) maupun Mode Manual serta Daftar Menu.',
                'target_route' => 'gizi.rancang-menu-otomatis',
                'target_label' => 'Buka Rancang Menu Otomatis',
                'quick_links' => [
                    ['label' => 'Daftar Menu', 'route' => 'gizi.daftar-menu'],
                    ['label' => 'Rancang Menu Otomatis', 'route' => 'gizi.rancang-menu-otomatis'],
                    ['label' => 'Rancang Menu Manual', 'route' => 'gizi.rancang-menu-manual'],
                    ['label' => 'Buat Work Order', 'route' => 'work-order.buat'],
                    ['label' => 'Daftar Work Order', 'route' => 'work-order.daftar'],
                ],
                'role_access' => 'Administrator, Staf Gizi, Kepala SPPG, Member',
                'prerequisites' => [
                    'Periode operasional dan Daftar KPM aktif sudah terisi.',
                    'Survei Harga Pasar di modul Keuangan disarankan terisi untuk perhitungan estimasi biaya bahan.',
                ],
                'overview' => 'Menu Gizi -> Rancang Menu merupakan inti perencanaan produksi harian SPPG. Mode Otomatis membimbing Anda dalam 4 tab terurut (Perencanaan Produksi, Formula Makanan, Catatan Kerja Tim, Review & Pengajuan), sedangkan Mode Manual menyediakan 2 tab mandiri (Perencanaan Produksi & Formula Makanan). Seluruh WO tersimpan juga terpantau pada menu Daftar Work Order dan Daftar Menu.',
                'steps' => [
                    [
                        'title' => 'Memilih Mode Otomatis vs Manual & Menentukan Tanggal WO',
                        'detail' => 'Buka Rancang Menu (atau klik tombol Buat Work Order di Sidebar bawah) lalu tentukan tanggal produksi.',
                        'sub_steps' => [
                            'Pilih Gizi -> Rancang Menu -> Otomatis untuk kalkulasi gramasi bahan & pengajuan PO terintegrasi, atau pilih Manual untuk pengisian formula AKG mandiri.',
                            'Pilih Work Order Draft yang ingin dilanjutkan, atau pilih Tanggal Distribusi baru yang belum memiliki WO (aturan mutlak: 1 tanggal hanya 1 WO).',
                            'Untuk melihat atau membuka kembali WO yang sudah ada, Anda juga dapat memakai Sidebar -> Daftar Work Order atau Gizi -> Daftar Menu.',
                        ],
                        'fields' => ['Mode Otomatis / Manual', 'Tanggal Distribusi (Unik 1 WO/Hari)', 'Daftar Work Order'],
                    ],
                    [
                        'title' => 'Langkah 1 (Perencanaan Produksi): Identitas Menu, Alergi, KPM, Tambahan & Jadwal',
                        'detail' => 'Lengkapi perencanaan produksi pada tab "Perencanaan Produksi".',
                        'sub_steps' => [
                            'Ketik Nama Menu Aktif serta daftar Sub Menu (nasi, lauk hewani, lauk nabati, sayur, buah) dan tambahkan Sub Menu Alergi untuk KPM yang memiliki pantangan.',
                            'Periksa daftar kelompok KPM penerima pada tanggal tersebut (aktifkan/nonaktifkan bila ada sekolah libur).',
                            'Isi seluruh kolom Porsi Tambahan (Uji Organoleptik, Sampel, dan Buffer Produksi — wajib diisi angka, masukkan 0 jika tidak ada).',
                            'Sesuaikan jam Jadwal Operasional (Persiapan, Pengolahan Sesi 1/2, Pemorsian, Distribusi, Pengambilan & Pencucian Ompreng), lalu klik "Simpan Draft" atau lanjut ke langkah berikutnya.',
                        ],
                        'fields' => ['Tab Perencanaan Produksi', 'Nama Menu & Sub Menu Alergi', 'Checklist KPM Penerima', 'Porsi Tambahan (Organoleptik, Sampel, Buffer)', 'Simpan Draft'],
                    ],
                    [
                        'title' => 'Langkah 2 (Formula Makanan): Menyusun Bahan Pangan & Memeriksa Kecukupan AKG',
                        'detail' => 'Rancang kebutuhan bahan pangan per porsi atau isi nilai gizi secara mandiri pada tab "Formula Makanan".',
                        'sub_steps' => [
                            'Pada Mode Otomatis (tab "Formula Makanan"): tambahkan bahan makanan per sub-menu dari Database Pangan atau klik tombol Muat Resep untuk mengambil dari Koleksi Resep, lalu simpan sementara via "Simpan Draft Formula".',
                            'Periksa kalkulasi otomatis kebutuhan berat (Kg/gram) serta bandingkan kecukupan gizinya terhadap standar AKG Porsi Kecil & Porsi Besar.',
                            'Pada Mode Manual: klik "Lanjut ke Formula Makanan" dan input rincian nilai AKG Porsi Kecil, Porsi Besar, dan Alergi secara langsung.',
                        ],
                        'fields' => ['Tab Formula Makanan', 'Muat Resep Tersimpan', 'Simpan Draft Formula', 'Kalkulasi Gramasi & AKG'],
                    ],
                    [
                        'title' => 'Langkah 3 (Catatan Kerja Tim): Melengkapi Instruksi Dapur',
                        'detail' => 'Tambahkan instruksi teknis pengolahan untuk tim dapur pada Mode Otomatis sebelum pengajuan PO.',
                        'sub_steps' => [
                            'Masuk ke tab "Catatan Kerja Tim" (Langkah 3) pada Mode Otomatis.',
                            'Isi catatan teknik pemasakan, pembagian sesi, atau instruksi pengemasan bagi juru masak.',
                            'Klik "Simpan Draft Catatan Tim" bila ingin menyimpan sementara, lalu lanjut ke Langkah 4 ("Review & Pengajuan").',
                        ],
                        'fields' => ['Tab Catatan Kerja Tim', 'Simpan Draft Catatan Tim'],
                    ],
                    [
                        'title' => 'Langkah 4 (Review & Pengajuan): Simpan Draft, Ajukan ke Keuangan & Kembali ke Laporan Harian',
                        'detail' => 'Finalisasi Work Order pada tab "Review & Pengajuan" (Mode Otomatis) atau simpan langsung pada Mode Manual.',
                        'sub_steps' => [
                            'Di tab "Review & Pengajuan" Mode Otomatis, klik "Simpan sebagai Draft" (status Draft) atau klik "Ajukan ke Keuangan" untuk menerbitkan PO belanja bahan.',
                            'Di Mode Manual, klik tombol "Simpan Work Order" pada bagian bawah tab Formula Makanan.',
                            'Jika Anda masuk dari halaman Laporan Harian ("Edit via Rancang Menu"), setelah menyimpan akhir sistem otomatis mengembalikan Anda ke Laporan Harian tanggal terkait (tersedia pula tombol "Kembali ke Laporan Harian" di bagian atas).',
                        ],
                        'fields' => ['Tab Review & Pengajuan', 'Simpan sebagai Draft', 'Ajukan ke Keuangan', 'Simpan Work Order (Manual)', 'Kembali ke Laporan Harian'],
                    ],
                ],
                'rules' => [
                    'Semua field Porsi Tambahan (Uji Organoleptik, Sampel, Buffer) wajib terisi angka (isi 0 jika nihil).',
                    'Sistem menahan perpindahan halaman/tombol Back dengan modal konfirmasi bila terdapat perubahan yang belum disimpan.',
                ],
                'outputs' => 'Work Order harian berstatus Draft atau Diajukan ke Keuangan (PO), daftar rincian belanja bahan, dan sumber data Laporan Harian & Label.',
            ],
            [
                'number' => 10,
                'slug' => 'panduan-keuangan-persetujuan-penyesuaian-rab-survei-harga',
                'code' => 'SYS-10',
                'title' => 'Panduan Keuangan: Persetujuan PO, Penyesuaian, RAB & Survei Harga',
                'short_title' => 'Persetujuan PO, Penyesuaian, RAB & Survei Harga',
                'category' => 'Panduan Keuangan & Pengadaan',
                'menu_path' => 'Operasional -> Keuangan -> Persetujuan / Penyesuaian / RAB',
                'description' => 'Panduan terarah memverifikasi PO pengadaan dari tim Gizi, menetapkan supplier dan harga aktual, mencatat Penyesuaian, menyusun RAB, dan memperbarui Survei Harga Pasar.',
                'target_route' => 'keuangan.persetujuan',
                'target_label' => 'Buka Persetujuan Keuangan',
                'quick_links' => [
                    ['label' => 'Persetujuan (Verifikasi PO)', 'route' => 'keuangan.persetujuan'],
                    ['label' => 'Penyesuaian', 'route' => 'keuangan.penyesuaian'],
                    ['label' => 'RAB', 'route' => 'keuangan.rab'],
                    ['label' => 'Survei Harga Pasar', 'route' => 'keuangan.survei-harga-pasar'],
                ],
                'role_access' => 'Administrator, Kepala SPPG, Staf Keuangan, Member',
                'prerequisites' => [
                    'Rekening VA pada Kas & Bank dan Daftar Supplier sudah terdaftar.',
                    'Work Order / PO sudah diajukan oleh tim Gizi.',
                ],
                'overview' => 'Kelompok fitur perencanaan & verifikasi di modul Keuangan menangani persetujuan belanja bahan pangan (PO), penyesuaian saldo/anggaran, penyusunan Rencana Anggaran Biaya (RAB), serta pengelolaan daftar Survei Harga Pasar.',
                'steps' => [
                    [
                        'title' => 'Memeriksa & Memverifikasi Purchase Order (Menu Persetujuan)',
                        'detail' => 'Tinjau seluruh PO yang diajukan dari Rancang Menu Gizi dan tentukan pemasoknya.',
                        'sub_steps' => [
                            'Buka Sidebar -> Operasional -> Keuangan -> Persetujuan.',
                            'Pilih PO harian yang berstatus menunggu verifikasi untuk melihat daftar kebutuhan bahan baku (qty Kg/satuan dan harga master).',
                            'Tentukan Supplier rekanan untuk setiap item bahan dari daftar Data Master Supplier dan sesuaikan Harga Aktual bila berbeda dari harga estimasi.',
                            'Klik Verifikasi / Setujui PO agar pengadaan resmi tervalidasi.',
                        ],
                        'fields' => ['Daftar PO Masuk', 'Dropdown Supplier per Item', 'Harga Aktual', 'Verifikasi PO'],
                    ],
                    [
                        'title' => 'Mencatat Penyesuaian Saldo atau Anggaran',
                        'detail' => 'Gunakan menu Penyesuaian apabila ada selisih pembukuan atau koreksi nominal periode.',
                        'sub_steps' => [
                            'Buka Keuangan -> Penyesuaian.',
                            'Klik Tambah Penyesuaian, isi tanggal, jenis penyesuaian, nominal, dan keterangannya lalu simpan.',
                        ],
                        'fields' => ['Tambah / Edit Penyesuaian', 'Nominal & Keterangan'],
                    ],
                    [
                        'title' => 'Menyusun Rencana Anggaran Biaya (RAB)',
                        'detail' => 'Kelola rincian pos anggaran operasional SPPG sesuai alokasi periode.',
                        'sub_steps' => [
                            'Buka Keuangan -> RAB.',
                            'Pilih periode yang akan disusun, tambahkan item rincian RAB per kategori (Bahan Baku, Operasional, Fasilitas/Insentif), lalu simpan.',
                        ],
                        'fields' => ['Tab RAB', 'Tambah Item RAB'],
                    ],
                    [
                        'title' => 'Memperbarui Survei Harga Pasar Lokal',
                        'detail' => 'Jaga kesesuaian harga bahan baku di pasar lokal agar perhitungan biaya tim Gizi tetap akurat.',
                        'sub_steps' => [
                            'Buka URL /keuangan/survei-harga-pasar.',
                            'Tambahkan atau perbarui harga satuan per Kg/Liter komoditas pangan sesuai hasil survei pasar terbaru.',
                        ],
                        'fields' => ['Nama Bahan / Komoditas', 'Harga Pasar Terbaru'],
                    ],
                ],
                'rules' => [
                    'Hanya supplier aktif pada Data Master Supplier yang disarankan ditautkan saat verifikasi PO.',
                    'Harga di Survei Harga Pasar langsung menjadi acuan harga master pada Rancang Menu Gizi.',
                ],
                'outputs' => 'PO pengadaan terverifikasi beserta supplier terpilih, log penyesuaian kas, RAB periode, dan database harga pasar terkini.',
            ],
            [
                'number' => 11,
                'slug' => 'panduan-keuangan-pembelanjaan-transaksi-dan-pembukuan',
                'code' => 'SYS-11',
                'title' => 'Panduan Keuangan: Pembelanjaan, Transaksi, BKU, LPA, SPTJ, BAPSD & Stok',
                'short_title' => 'Pembelanjaan, Transaksi & Pembukuan Keuangan',
                'category' => 'Panduan Keuangan & Pengadaan',
                'menu_path' => 'Operasional -> Keuangan -> Pembelanjaan / Transaksi',
                'description' => 'Panduan langkah demi langkah mencatat Pembelanjaan (Bahan Baku, Operasional, Insentif Fasilitas), Transaksi harian/batch, serta melihat buku BKU, BP Bank/Petty Cash, LPA, SPTJ, BAPSD & Stok.',
                'target_route' => 'keuangan.transaksi',
                'target_label' => 'Buka Transaksi Keuangan',
                'quick_links' => [
                    ['label' => 'Pembelanjaan Bahan Baku', 'route' => 'keuangan.bp-bahan-baku'],
                    ['label' => 'Pembelanjaan Operasional', 'route' => 'keuangan.bp-operasional'],
                    ['label' => 'Pembelanjaan Insentif Fasilitas', 'route' => 'keuangan.bp-fasilitas'],
                    ['label' => 'Transaksi', 'route' => 'keuangan.transaksi'],
                    ['label' => 'BKU', 'route' => 'keuangan.bku'],
                    ['label' => 'LPA', 'route' => 'keuangan.lpa'],
                ],
                'role_access' => 'Administrator, Kepala SPPG, Staf Keuangan, Member',
                'prerequisites' => [
                    'Rekening VA dan Saldo Awal pada Data Master -> Kas & Bank sudah terisi.',
                ],
                'overview' => 'Sub-menu Pembelanjaan dan Transaksi mencatat seluruh arus kas masuk/keluar aktual SPPG yang secara otomatis menyusun Buku Kas Umum (BKU), Buku Pembantu (Bank, Petty Cash, Bahan Baku, Operasional, Insentif Fasilitas), hingga dokumen pertanggungjawaban LPA, SPTJ, BAPSD, dan Stok.',
                'steps' => [
                    [
                        'title' => 'Mengelola Buku Pembantu Pembelanjaan (3 Pos Kategori)',
                        'detail' => 'Pantau dan catat pengeluaran pembelanjaan berdasarkan 3 kelompok pos belanja SPPG.',
                        'sub_steps' => [
                            'Buka Sidebar -> Keuangan -> Pembelanjaan.',
                            'Pilih sub-menu "Bahan Baku" untuk belanja bahan pangan produksi.',
                            'Pilih sub-menu "Operasional" untuk pengeluaran listrik, air, gas, kemasan, ATK, atau kebersihan.',
                            'Pilih sub-menu "Insentif Fasilitas" untuk biaya sewa/insentif fasilitas operasional SPPG.',
                        ],
                        'fields' => ['Bahan Baku', 'Operasional', 'Insentif Fasilitas'],
                    ],
                    [
                        'title' => 'Mencatat Transaksi Kas & Bank (Satuan atau Batch)',
                        'detail' => 'Masukkan mutasi uang masuk dan keluar harian lengkap dengan bukti lampiran transaksi.',
                        'sub_steps' => [
                            'Buka Sidebar -> Keuangan -> Transaksi.',
                            'Klik Tambah Transaksi untuk input satuan, atau pilih mode Input Batch untuk memasukkan banyak baris pengeluaran sekaligus.',
                            'Pilih akun/kategori pos, isi tanggal, nominal, keterangan, dan unggah foto bukti kwitansi bila ada.',
                            'Gunakan kontrol status untuk memperbarui status verifikasi/persetujuan transaksi.',
                        ],
                        'fields' => ['Tambah Transaksi', 'Input Batch', 'Bukti Kwitansi', 'Status Transaksi'],
                    ],
                    [
                        'title' => 'Membuka Buku Pembukuan & Mengekspor Laporan Pertanggungjawaban',
                        'detail' => 'Tinjau seluruh buku pembukuan dan cetak dokumen pertanggungjawaban resmi SPPG.',
                        'sub_steps' => [
                            'Akses tab pembukuan pada modul Keuangan: BKU, BP Bank, BP Petty Cash, Stok Bahan, serta Laporan Harian/Periodik.',
                            'Buka LPA (Laporan Pertanggungjawaban Anggaran), SPTJ (Surat Pernyataan Tanggung Jawab), dan BAPSD untuk memeriksa ringkasan final periode.',
                            'Gunakan tombol ekspor (PDF/Excel/Word) untuk mengunduh laporan berkop resmi.',
                        ],
                        'fields' => ['BKU / BP Bank / BP Petty Cash', 'LPA / SPTJ / BAPSD', 'Stok Bahan', 'Ekspor Dokumen'],
                    ],
                ],
                'rules' => [
                    'Pastikan slot logo kop surat kiri dan kanan pada Aset Digital sudah terisi sebelum mengekspor dokumen pertanggungjawaban.',
                    'Apabila slot logo wajib masih kosong, muncul modal konfirmasi di tengah layar untuk melengkapi logo dulu atau lanjut ekspor tanpa logo.',
                ],
                'outputs' => 'Buku Kas Umum (BKU), Buku Pembantu lengkap, pantauan stok bahan, dan arsip dokumen LPA, SPTJ, dan BAPSD.',
            ],
            [
                'number' => 12,
                'slug' => 'panduan-laporan-harian-mingguan-dan-audit-foto',
                'code' => 'SYS-12',
                'title' => 'Panduan Laporan Harian, Audit Kelengkapan Foto & Laporan Mingguan PDF',
                'short_title' => 'Laporan Harian, Audit Foto & Laporan Mingguan',
                'category' => 'Panduan Pelaporan, Label & Keamanan',
                'menu_path' => 'Operasional -> Laporan',
                'description' => 'Langkah detail mengecek panel peringatan 4 foto Laporan Harian, mengedit redaksi melalui Rancang Menu dan kembali otomatis ke tanggal terkait, serta unduh PDF Laporan Mingguan.',
                'target_route' => 'laporan.laporan-harian',
                'target_label' => 'Buka Laporan Harian',
                'quick_links' => [
                    ['label' => 'Laporan Harian', 'route' => 'laporan.laporan-harian'],
                    ['label' => 'Laporan Mingguan', 'route' => 'laporan.laporan-mingguan'],
                ],
                'role_access' => 'Semua Pengguna Operasional',
                'prerequisites' => [
                    'Work Order / Rancang Menu pada tanggal atau periode yang dilaporkan sudah dibuat.',
                ],
                'overview' => 'Menu Operasional -> Laporan terbagi menjadi Laporan Harian (Lintas Sektor) dan Laporan Mingguan. Sistem secara otomatis menghitung kelengkapan dokumentasi foto harian (wajib 4 foto per tanggal pada periode aktif) dan menandai badge jumlah tanggal yang kurang pada Sidebar.',
                'steps' => [
                    [
                        'title' => 'Memeriksa & Menindaklanjuti Peringatan Dokumentasi Foto',
                        'detail' => 'Identifikasi tanggal mana saja yang belum memiliki 4 foto dokumentasi kegiatan SPPG.',
                        'sub_steps' => [
                            'Buka Sidebar -> Operasional -> Laporan -> Laporan Harian.',
                            'Lihat banner "Perhatian: Terdapat X Tanggal Dokumentasi Belum Terpenuhi" di bagian atas (default menampilkan periode aktif sampai hari ini; tersedia tombol untuk menampilkan seluruh periode lampau).',
                            'Klik langsung pil tanggal bertanda "0/4 Kosong" atau "Kurang" pada banner peringatan untuk melompat ke tanggal tersebut.',
                        ],
                        'fields' => ['Banner Peringatan Dokumentasi', 'Toggle Periode Aktif / Semua Periode', 'Pil Tanggal Lompat Cepat'],
                    ],
                    [
                        'title' => 'Mengunggah & Melengkapi 4 Foto Dokumentasi Harian',
                        'detail' => 'Lengkapi foto dokumentasi kegiatan harian agar audit kelengkapan menjadi 4/4 terpenuhi.',
                        'sub_steps' => [
                            'Gulir ke panel Dokumentasi Foto pada tanggal terpilih.',
                            'Unggah foto kegiatan dapur/distribusi (sistem mendukung kompresi otomatis untuk memperkecil ukuran berkas).',
                            'Pastikan seluruh 4 slot foto terisi sehingga badge peringatan pada tanggal tersebut hilang.',
                        ],
                        'fields' => ['Panel Dokumentasi Foto (4 Foto)', 'Kompresi Foto Otomatis'],
                    ],
                    [
                        'title' => 'Menyalin Narasi & Mengedit Data Menu Melalui Rancang Menu',
                        'detail' => 'Redaksi laporan harian diambil langsung dari Work Order agar selalu seragam dengan data Gizi.',
                        'sub_steps' => [
                            'Pilih tampilan tab "Narasi" atau "Visual" sesuai kebutuhan laporan.',
                            'Klik "Salin Narasi" (untuk langsung ditempel ke WhatsApp/grup lintas sektor) atau "Unduh File .txt", serta klik "Salin Foto" jika ingin menyalin foto.',
                            'Jika ada bagian menu, porsi, atau jam yang perlu diperbaiki, klik tombol "Edit via Rancang Menu". Setelah selesai menyimpan perubahan di Rancang Menu, sistem otomatis membawa Anda kembali ke Laporan Harian pada tanggal tersebut.',
                        ],
                        'fields' => ['Tab Narasi / Visual', 'Salin Narasi & Unduh .txt', 'Edit via Rancang Menu'],
                    ],
                    [
                        'title' => 'Menyusun & Mengunduh Laporan Mingguan PDF',
                        'detail' => 'Cetak rekap laporan mingguan lengkap satu periode ke dalam satu file PDF.',
                        'sub_steps' => [
                            'Buka Sidebar -> Operasional -> Laporan -> Laporan Mingguan dan pilih periode yang diinginkan.',
                            'Tinjau dan lengkapi isi pada 4 tab: Ringkasan, Kendala, Naskah, dan Preview.',
                            'Klik tombol "Download PDF" / "Unduh PDF". File akan terunduh dengan format nama resmi: Laporan Mingguan Periode [Nomor] ([Tanggal Mulai] - [Tanggal Selesai]).pdf.',
                        ],
                        'fields' => ['4 Tab Laporan Mingguan', 'Download PDF / Unduh PDF'],
                    ],
                ],
                'rules' => [
                    'Badge peringatan merah pada menu Laporan di Sidebar dan modal pengingat awal web hanya menghitung tanggal belum lengkap pada periode aktif berjalan sampai hari ini.',
                    'Redaksi teks Laporan Harian tidak dapat diedit bebas di tempat melainkan disunting via Work Order di Rancang Menu.',
                ],
                'outputs' => 'Narasi laporan lintas sektor siap kirim, arsip 4 foto dokumentasi per hari, dan file PDF Laporan Mingguan per periode.',
            ],
            [
                'number' => 13,
                'slug' => 'panduan-pembuatan-dan-cetak-label-kemasan',
                'code' => 'SYS-13',
                'title' => 'Panduan Generator & Cetak Label Kemasan Paket Makanan',
                'short_title' => 'Generator & Cetak Label Kemasan (90x60 mm)',
                'category' => 'Panduan Pelaporan, Label & Keamanan',
                'menu_path' => 'Operasional -> Label',
                'description' => 'Panduan step-by-step memilih Work Order, beralih tab Normal/Alergi/Tambahan, membuka opsi tampil/sembunyi blok label, hingga mencetak stiker ukuran 90x60 mm.',
                'target_route' => 'label.index',
                'target_label' => 'Buka Menu Label',
                'quick_links' => [
                    ['label' => 'Menu Label', 'route' => 'label.index'],
                ],
                'role_access' => 'Administrator, Staf Gizi, Member',
                'prerequisites' => [
                    'Work Order pada tanggal distribusi sudah dibuat dan slot logo label pada Aset Digital disarankan sudah diisi.',
                ],
                'overview' => 'Menu Operasional -> Label menyusun dan mencetak stiker label kemasan paket makanan ukuran stiker standar 90mm x 60mm yang memuat nama menu, tanggal, sasaran penerima, kontak pengaduan, dan peringatan alergen.',
                'steps' => [
                    [
                        'title' => 'Memilih Sumber Data Work Order & Template Desain',
                        'detail' => 'Tentukan jadwal produksi Work Order dan desain template label yang akan dicetak.',
                        'sub_steps' => [
                            'Buka Sidebar -> Operasional -> Label.',
                            'Pilih Work Order / tanggal distribusi pada panel sumber data (atau gunakan isian manual bila perlu).',
                            'Pilih Template 01 atau Template 02 sesuai format stiker label yang digunakan SPPG Anda.',
                        ],
                        'fields' => ['Pilihan Work Order', 'Template 01 / Template 02'],
                    ],
                    [
                        'title' => 'Mengatur Bagian Opsional (Tampilkan / Sembunyikan)',
                        'detail' => 'Secara default, 6 panel pengaturan lanjutan disembunyikan agar tampilan ringkas. Buka hanya bagian yang perlu disesuaikan.',
                        'sub_steps' => [
                            'Klik tombol Tampilkan pada bagian yang dibutuhkan: "Area Perekat Label", "Kontak Pengaduan", atau "Kustomisasi Warna Bagian".',
                            'Untuk mengatur target distribusi stiker, buka panel "Sasaran Alergen", "Sasaran Kelompok PM", atau "Cadangan Label (Antisipasi Kerusakan)" guna menambah jumlah cadangan stiker.',
                        ],
                        'fields' => ['Area Perekat Label', 'Kontak Pengaduan', 'Kustomisasi Warna Bagian', 'Sasaran Alergen', 'Sasaran Kelompok PM', 'Cadangan Label'],
                    ],
                    [
                        'title' => 'Memilih Tab Kategori Porsi & Mencetak Label (90x60 mm)',
                        'detail' => 'Pratinjau dan cetak label berdasarkan kelompok porsi Normal, Alergi, maupun Tambahan.',
                        'sub_steps' => [
                            'Pada panel pratinjau kanan, pilih tab "Normal", "Alergi", atau "Tambahan" (Organoleptik, Sampel, Buffer).',
                            'Periksa kelengkapan teks serta logo pada pratinjau kartu 90mm x 60mm.',
                            'Klik Cetak / Download PDF Label (jika logo label di Aset Digital masih kosong, konfirmasi apakah ingin melengkapi logo dulu atau lanjut tanpa logo).',
                        ],
                        'fields' => ['Tab Normal / Alergi / Tambahan', 'Pratinjau 90x60 mm', 'Cetak Label'],
                    ],
                ],
                'rules' => [
                    'Ukuran cetak halaman dikunci tepat 90mm x 60mm per kartu stiker tanpa margin tambahan.',
                    'Blok Kontak Pengaduan, Warna Bagian, Alergen, Kelompok PM, Area Perekat, dan Cadangan Label dapat ditampilkan/disembunyikan kapan saja.',
                ],
                'outputs' => 'Kartu label kemasan box makanan siap cetak untuk seluruh porsi Normal, Alergi, dan Tambahan.',
            ],
            [
                'number' => 14,
                'slug' => 'panduan-pencatatan-residu-dan-limbah',
                'code' => 'SYS-14',
                'title' => 'Panduan Pencatatan Residu & Limbah Operasional (+ AI Assistant)',
                'short_title' => 'Residu & Limbah Operasional (+ AI & Excel)',
                'category' => 'Panduan Pelaporan, Label & Keamanan',
                'menu_path' => 'Operasional -> Residu',
                'description' => 'Panduan mencatat limbah harian (Kg/L), menggunakan AI Assistant Residu untuk parsing laporan teks otomatis, memfilter periode, hapus massal, dan Download Excel (.xlsx).',
                'target_route' => 'residu.index',
                'target_label' => 'Buka Menu Residu',
                'quick_links' => [
                    ['label' => 'Menu Residu', 'route' => 'residu.index'],
                ],
                'role_access' => 'Administrator, Staf Gizi, Member',
                'prerequisites' => [
                    'Untuk memakai AI Assistant Residu: API Key AI di menu Layanan harus sudah aktif dan berstatus Terhubung.',
                ],
                'overview' => 'Menu Operasional -> Residu mencatat seluruh residu sisa makanan dan limbah pengolahan dapur harian dalam satuan Kilogram (Kg) maupun Liter (L), dilengkapi ringkasan KPI periode aktif vs total database serta bantuan input AI.',
                'steps' => [
                    [
                        'title' => 'Mencatat Limbah Harian Secara Manual',
                        'detail' => 'Tambahkan catatan limbah dapur satu per satu melalui form standar.',
                        'sub_steps' => [
                            'Buka Sidebar -> Operasional -> Residu.',
                            'Klik tombol "Catat Limbah Harian Baru".',
                            'Isi Tanggal Pencatatan, Jumlah (boleh angka desimal seperti 14.5 dengan batas minimal 0.01), dan pilih Satuan ("Kg" atau "L").',
                            'Isi Nama Limbah (misal Kulit & Bonggol Sayuran, Minyak Jelantah, Sisa Tulang) beserta rincian penanganannya lalu simpan.',
                        ],
                        'fields' => ['Catat Limbah Harian Baru', 'Tanggal Pencatatan', 'Jumlah (min 0.01)', 'Satuan (Kg / L)', 'Nama Limbah'],
                    ],
                    [
                        'title' => 'Menggunakan AI Assistant Residu (Input Otomatis dari Teks)',
                        'detail' => 'Ubah catatan laporan limbah harian dalam format paragraf atau pesan WhatsApp menjadi data tabel terstruktur.',
                        'sub_steps' => [
                            'Klik tombol "AI Assistant Residu" di bagian atas halaman.',
                            'Tempelkan atau ketik catatan laporan limbah harian pada kotak prompt AI lalu proses parsing.',
                            'Periksa hasil ekstraksi tanggal, nama limbah, jumlah, dan satuan yang ditampilkan AI.',
                            'Klik simpan massal untuk memasukkan seluruh item hasil AI ke tabel sekaligus.',
                        ],
                        'fields' => ['AI Assistant Residu', 'Pratinjau Hasil Parsing', 'Simpan Massal (Bulk Store)'],
                    ],
                    [
                        'title' => 'Mengelola Daftar, Tampilan HP & Unduh Excel (.xlsx)',
                        'detail' => 'Tinjau akumulasi data limbah, bersihkan entri ganda, dan ekspor laporan Excel.',
                        'sub_steps' => [
                            'Bandingkan angka pada KPI Periode Aktif dan badge Total DB di setiap kartu ringkasan.',
                            'Di layar HP, gunakan pengalih tampilan "Kartu" vs "Tabel" di atas daftar.',
                            'Centang beberapa baris bila ingin menghapus sekaligus (Hapus Massal), atau klik tombol Download Excel (.xlsx) untuk mengunduh rekap.',
                        ],
                        'fields' => ['KPI Periode Aktif vs Total DB', 'Pengalih Kartu/Tabel HP', 'Hapus Massal', 'Download Excel (.xlsx)'],
                    ],
                ],
                'rules' => [
                    'Jumlah limbah menerima desimal minimal 0.01 dengan pilihan satuan Kg atau L (Liter).',
                ],
                'outputs' => 'Rekam harian limbah & residu operasional serta laporan rekap format Excel (.xlsx).',
            ],
            [
                'number' => 15,
                'slug' => 'panduan-keamanan-dan-tautan-lapor-publik',
                'code' => 'SYS-15',
                'title' => 'Panduan Pengawasan Keamanan, Serah Terima & Tautan Lapor Publik',
                'short_title' => 'Keamanan, Serah Terima, Izin & Tautan Publik',
                'category' => 'Panduan Pelaporan, Label & Keamanan',
                'menu_path' => 'Operasional -> Keamanan',
                'description' => 'Langkah lengkap mengisi 5 tab Keamanan (Jurnal, Serah Terima, Izin, Kembali Jaga, Riwayat), menggunakan form pos jaga tanpa login (/lapor-keamanan), dan Monitoring Realtime.',
                'target_route' => 'keamanan.index',
                'target_label' => 'Buka Menu Keamanan',
                'quick_links' => [
                    ['label' => 'Menu Keamanan', 'route' => 'keamanan.index'],
                ],
                'role_access' => 'Administrator, Petugas Keamanan, Kepala SPPG, Member',
                'prerequisites' => [
                    'Daftar Petugas pada Data Master sudah terisi agar petugas jaga dan pemohon izin keluar tersedia di pilihan.',
                ],
                'overview' => 'Menu Operasional -> Keamanan memantau kondisi pos jaga SPPG, pergantian shift, pergerakan petugas keluar-masuk area SPPG, kondisi cuaca, dan dilengkapi dua tautan publik smartphone untuk pos satpam.',
                'steps' => [
                    [
                        'title' => 'Mengisi Jurnal Keamanan & Kondisi Cuaca (Tab Jurnal)',
                        'detail' => 'Catat jam jaga operasional, kondisi keamanan pos, dan cuaca harian SPPG.',
                        'sub_steps' => [
                            'Buka Sidebar -> Operasional -> Keamanan (otomatis membuka tab Jurnal).',
                            'Input jam jaga dan pilih kondisi cuaca (Cerah, Panas, Berawan, Berangin, Mendung, Dingin, Hujan, Badai).',
                            'Catat log pengawasan harian atau pemeriksaan cepat (quick check) lalu simpan.',
                        ],
                        'fields' => ['Tab Jurnal', 'Jam Jaga', 'Pilihan Kondisi Cuaca'],
                    ],
                    [
                        'title' => 'Mencatat Serah Terima Shift, Izin Keluar & Kembali Jaga',
                        'detail' => 'Gunakan tab khusus di Keamanan sesuai peristiwa pergerakan petugas di lapangan.',
                        'sub_steps' => [
                            'Buka tab "Serah Terima" untuk mencatat perpindahan tugas jaga antar-petugas shift.',
                            'Buka tab "Izin" saat ada petugas SPPG yang izin keluar area SPPG pada jam kerja.',
                            'Buka tab "Kembali Jaga" untuk mencatat waktu kepulangan petugas kembali ke dalam area SPPG.',
                            'Buka tab "Riwayat" untuk memeriksa seluruh arsip kejadian atau klik "Download" untuk mengunduh rekap laporan.',
                        ],
                        'fields' => ['Tab Serah Terima', 'Tab Izin', 'Tab Kembali Jaga', 'Tab Riwayat', 'Tombol Download'],
                    ],
                    [
                        'title' => 'Membagikan Tautan Publik Form Pos Jaga & Monitoring Realtime',
                        'detail' => 'Memungkinkan petugas keamanan menginput laporan dari HP di pos jaga tanpa perlu login.',
                        'sub_steps' => [
                            'Klik "Salin Link" pada kartu Tautan Formulir Lapor Keamanan (/lapor-keamanan/{token}) lalu kirimkan ke HP petugas jaga.',
                            'Petugas pos dapat mengisi Jam Jaga, Izin Keluar, Sedang Di Luar, Kembali Jaga, dan Serah Terima langsung dari tautan tersebut.',
                            'Klik "Salin Link Monitoring" (/monitoring-keamanan/{token}) untuk memantau status terkini posisi petugas secara realtime.',
                            'Klik tombol Regenerate Token apabila sewaktu-waktu ingin mengganti tautan dan menonaktifkan tautan lama.',
                        ],
                        'fields' => ['Salin Link Form Keamanan', 'Salin Link Monitoring', 'Regenerate Token'],
                    ],
                ],
                'rules' => [
                    'Setiap token tautan publik terisolasi hanya untuk unit SPPG pemiliknya.',
                    'Regenerate token otomatis mematikan akses token sebelumnya.',
                ],
                'outputs' => 'Log pengawasan pos keamanan, catatan izin/kembali jaga realtime, link pos satpam tanpa login, dan rekap unduhan.',
            ],
            [
                'number' => 16,
                'slug' => 'panduan-aset-digital-pengguna-backup-dan-layanan',
                'code' => 'SYS-16',
                'title' => 'Panduan Aset Digital, Pengguna, Cadangkan & Pulihkan, dan Layanan',
                'short_title' => 'Aset Digital, Pengguna, Cadangkan & Layanan',
                'category' => 'Panduan Aset & Administrasi Sistem',
                'menu_path' => 'Lainnya -> Aset Digital & Admin Panel',
                'description' => 'Langkah lengkap mengisi 5 slot logo wajib Aset Digital SPPG, mengelola Pengguna (Admin), menjalankan Cadangkan & Pulihkan dengan Validasi Dulu (Admin), dan mengatur Layanan (Superadmin).',
                'target_route' => 'aset-digital.index',
                'target_label' => 'Buka Aset Digital',
                'quick_links' => [
                    ['label' => 'Aset Digital', 'route' => 'aset-digital.index'],
                    ['label' => 'Manajemen Pengguna', 'route' => 'admin.pengguna.index'],
                    ['label' => 'Cadangkan & Pulihkan', 'route' => 'admin.pengaturan.cadangkan-pulihkan.index'],
                    ['label' => 'Pengaturan Layanan', 'route' => 'admin.pengaturan.layanan.index'],
                ],
                'role_access' => 'Semua Pengguna (Aset Digital); Administrator (Pengguna, Cadangkan & Pulihkan); Superadmin (Layanan)',
                'prerequisites' => [
                    'Siapkan berkas gambar logo resmi SPPG/Yayasan/BGN (PNG/JPG).',
                ],
                'overview' => 'Bagian Lainnya & Admin Panel mengelola aset visual pribadi tiap unit SPPG (Aset Digital) serta panel administrasi sistem (Manajemen Pengguna, Cadangkan & Pulihkan data, dan Pengaturan Layanan teknis).',
                'steps' => [
                    [
                        'title' => 'Mengunggah Berkas Pribadi & Mengisi 5 Slot Logo Wajib di Aset Digital',
                        'detail' => 'Setiap SPPG mengelola aset gambarnya sendiri secara terpisah dari SPPG lain.',
                        'sub_steps' => [
                            'Buka Sidebar -> Aset Digital. Tersedia kategori: Logo, Denah, Struktur, Plang Ruangan, Poster, dan Lainnya.',
                            'Berkas berlabel "Publik" (bawaan sistem) hanya dapat dilihat & diunduh, sedangkan berkas yang Anda unggah/edit otomatis bersifat Pribadi untuk SPPG Anda.',
                            'Pada panel Slot Logo Wajib, isi ke-5 slot (Kop Surat Kiri, Kop Surat Kanan, Logo Label Template 1, Logo Label Template 2, dan Logo Tampilan Web) dengan memilih aset atau mengunggah file baru.',
                            'Jika semua slot wajib sudah terisi, badge peringatan angka di menu Aset Digital otomatis hilang.',
                        ],
                        'fields' => ['Kategori Logo/Denah/Struktur/Plang/Poster/Lainnya', '5 Slot Logo Wajib', 'Flag Publik vs Pribadi'],
                    ],
                    [
                        'title' => 'Mengelola Akun Pengguna pada Admin Panel (Khusus Admin)',
                        'detail' => 'Pantau seluruh akun terdaftar, paket langganan, status pembayaran, dan hak akses peran.',
                        'sub_steps' => [
                            'Buka Admin Panel -> Pengguna.',
                            'Gunakan kotak pencarian dan filter (Role, Paket, Status Pembayaran, Status Onboarding, Verifikasi Email).',
                            'Klik ikon detail atau edit pada baris pengguna untuk mengubah Role, Paket Langganan, atau memverifikasi email akun.',
                        ],
                        'fields' => ['Filter Multi-Kriteria', 'Detail & Edit Role/Status'],
                    ],
                    [
                        'title' => 'Membuat Cadangan & Memulihkan Data (Cadangkan & Pulihkan)',
                        'detail' => 'Amankan seluruh database dan berkas SPPG secara penuh lewat proses latar belakang.',
                        'sub_steps' => [
                            'Buka Admin Panel -> Pengaturan -> Cadangkan & Pulihkan.',
                            'Untuk mencadangkan: klik tombol "Cadangkan" di kanan atas, pilih lingkup SPPG tertentu (ditampilkan kode ID SPPG) atau "Semua SPPG", lalu klik "Mulai Cadangkan" agar diproses di latar belakang sambil memantau progres dan tab "Riwayat" (Riwayat Cadangan menampilkan jabatan di baris atas & nama pembuat di bawahnya).',
                            'Untuk memulihkan arsip: klik "Pulihkan" di kanan atas (atau pilih arsip pada Riwayat -> tombol aksi modal), isi/kosongkan password bila perlu, lalu WAJIB klik "1. Validasi Berkas" (atau Uji Validasi) hingga seluruh isi serta daftar SPPG yang terjaring valid, ketik "PULIHKAN", kemudian klik "2. Mulai Pulihkan".',
                            'Gunakan tab "Penjadwalan" (default Manual) bila ingin mengaktifkan jadwal cadangan otomatis.',
                        ],
                        'fields' => ['Tombol Cadangkan -> Mulai Cadangkan', 'Tombol Pulihkan -> 1. Validasi Berkas -> PULIHKAN', 'Tab Riwayat (Cadangan & Pemulihan)', 'Tab Penjadwalan (Default Manual)'],
                    ],
                    [
                        'title' => 'Mengelola Database, Storage, Mail & AI pada Menu Layanan (Khusus Superadmin)',
                        'detail' => 'Atur konfigurasi infrastruktur aplikasi terpusat tanpa mengedit file server secara manual.',
                        'sub_steps' => [
                            'Buka Admin Panel -> Pengaturan -> Layanan.',
                            'Tab Database: pilih target Database Cloud (Supabase) atau Database Lokal (Server), isi parameter koneksi, lalu klik "Uji Koneksi" sebelum menyimpan.',
                            'Tab Storage: pilih Penyimpanan Lokal atau Cloudflare R2 (Account ID, Bucket, Access Key, Secret Key) dan klik "Uji Koneksi & I/O R2".',
                            'Tab Mail: pilih Google Mail (SMTP) atau Simulasi Lokal (Log Driver), atur template HTML email "Verifikasi" maupun "Reset Sandi", dan uji kirim pratinjau ke inbox.',
                            'Tab AI: pilih AI Provider (misal Google Gemini), masukkan API Key, pilih mode Model Otomatis/Manual, klik "Uji Koneksi Token", lalu simpan.',
                        ],
                        'fields' => ['Tab Database', 'Tab Storage (Lokal / R2)', 'Tab Mail & Template HTML', 'Tab AI & API Key'],
                    ],
                ],
                'rules' => [
                    'Saat mengunduh/mengekspor dokumen namun slot logo wajib di Aset Digital belum diisi, muncul modal konfirmasi di tengah layar (pilih isi dulu atau lanjut unduh tanpa logo).',
                    'Eksekusi pemulihan di Cadangkan & Pulihkan dikunci ketat sampai langkah "1. Validasi Berkas" / Uji Validasi lulus 100% dan konfirmasi "PULIHKAN" diketik.',
                ],
                'outputs' => 'Aset visual SPPG terkelola per unit tanpa peringatan logo, arsip cadangan & pemulihan tervalidasi, serta layanan platform berjalan stabil.',
            ],
        ];

        return array_map(function (array $item) {
            $slug = $item['slug'];
            return [
                ...$item,
                'id' => 'sistem-' . $item['number'],
                'type' => 'sistem',
                'type_label' => 'Panduan Sistem',
                'filename' => $item['code'] . ' - ' . $item['short_title'] . '.pdf',
                'size_bytes' => 0,
                'size_formatted' => count($item['steps']) . ' Langkah',
                'file_url' => route('petunjuk.stream', ['type' => 'sistem', 'filename' => $slug]),
                'stream_url' => route('petunjuk.stream', ['type' => 'sistem', 'filename' => $slug]),
                'download_url' => route('petunjuk.download', ['type' => 'sistem', 'filename' => $slug]),
                'visibility' => 'public',
                'is_public' => true,
                'is_readonly' => true,
            ];
        }, $raw);
    }

    /**
     * Cari 1 panduan sistem berdasarkan slug atau filename.
     *
     * @return array<string, mixed>|null
     */
    public static function findBySlug(string $slugOrFilename): ?array
    {
        $needle = strtolower(preg_replace('/\.pdf$/i', '', trim(basename($slugOrFilename))));
        foreach (self::all() as $guide) {
            if (
                strtolower($guide['slug']) === $needle ||
                strtolower($guide['code']) === $needle ||
                strtolower($guide['id']) === $needle
            ) {
                return $guide;
            }
        }
        return null;
    }
}
