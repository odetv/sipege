const EXACT_ROUTE_META = [
    { match: "dashboard", trail: ["Dashboard"], title: "Dashboard", description: "Ringkasan operasional, status unit SPPG, dan ikhtisar harian." },
    { match: "profile.*", trail: ["Profil Saya"], title: "Profil Saya", description: "Pengaturan biodata lengkap dan keamanan kata sandi akun SIPEGE." },

    // Data Master & Laporan Petugas
    { match: ["petugas.rekap-kehadiran", "petugas.kehadiran"], trail: ["Laporan Petugas", "Rekap Kehadiran"], title: "Rekap Kehadiran", description: "Rekap presensi dan kehadiran harian petugas SPPG." },
    { match: "petugas.rekap-bonus", trail: ["Laporan Petugas", "Rekap Bonus"], title: "Rekap Bonus", description: "Perhitungan dan rekapitulasi bonus kinerja petugas SPPG." },
    { match: "petugas.pembayaran-gaji-pengawas-gizi", trail: ["Laporan Petugas", "Pembayaran Gaji Pengawas Gizi"], title: "Pembayaran Gaji Pengawas Gizi", description: "Pengelolaan pembayaran gaji Pengawas Gizi SPPG." },
    { match: "petugas.pembayaran-gaji-pengawas-keuangan", trail: ["Laporan Petugas", "Pembayaran Gaji Pengawas Keuangan"], title: "Pembayaran Gaji Pengawas Keuangan", description: "Pengelolaan pembayaran gaji Pengawas Keuangan SPPG." },
    { match: "petugas.pembayaran-gaji-relawan", trail: ["Laporan Petugas", "Pembayaran Gaji Relawan"], title: "Pembayaran Gaji Relawan", description: "Pengelolaan pembayaran gaji Relawan SPPG." },
    { match: "petugas.pembayaran-gaji", trail: ["Laporan Petugas", "Pembayaran Gaji"], title: "Pembayaran Gaji", description: "Pengelolaan pembayaran gaji petugas SPPG." },
    { match: "petugas.*", trail: ["Data Master", "Petugas"], title: "Petugas", description: "Manajemen data personil dan petugas operasional SPPG." },

    // Data Master & Laporan Penyaluran
    { match: "penerima-manfaat.create", trail: ["Data Master", "Daftar KPM", "Tambah KPM"], title: "Tambah KPM", description: "Formulir penambahan Kelompok Penerima Manfaat SPPG." },
    { match: "penerima-manfaat.edit", trail: ["Data Master", "Daftar KPM", "Edit KPM"], title: "Edit KPM", description: "Pembaruan data Kelompok Penerima Manfaat SPPG." },
    { match: ["penerima-manfaat.kategori-kpm.*", "pengaturan.kategori-kpm.*"], trail: ["Data Master", "Kategori KPM"], title: "Kategori KPM", description: "Pengaturan klasifikasi dan kategori Kelompok Penerima Manfaat." },
    { match: "penerima-manfaat.rekap-distribusi", trail: ["Laporan Penyaluran", "Rekap Distribusi"], title: "Rekap Distribusi", description: "Rekapitulasi distribusi porsi ke Kelompok Penerima Manfaat." },
    { match: "penerima-manfaat.pembayaran-insentif*", trail: ["Laporan Penyaluran", "Pembayaran Insentif PIC PM"], title: "Pembayaran Insentif PIC PM", description: "Pengelolaan pembayaran insentif Penanggung Jawab (PIC) Penerima Manfaat." },
    { match: "penerima-manfaat.bnba.sheet", trail: ["Data Master", "Daftar BNBA", "Spreadsheet BNBA"], title: "Spreadsheet BNBA", description: "Pengelolaan data By Name By Address (BNBA) per sub-kategori KPM." },
    { match: "penerima-manfaat.bnba.*", trail: ["Data Master", "Daftar BNBA"], title: "Daftar BNBA", description: "Daftar lengkap data By Name By Address (BNBA) penerima manfaat SPPG." },
    { match: "penerima-manfaat.*", trail: ["Data Master", "Daftar KPM"], title: "Daftar KPM", description: "Daftar lengkap Kelompok Penerima Manfaat (KPM) SPPG." },

    // Data Master lainnya
    { match: "supplier.*", trail: ["Data Master", "Supplier"], title: "Supplier", description: "Manajemen data supplier dan rekanan pengadaan SPPG." },
    { match: "periode.*", trail: ["Data Master", "Periode"], title: "Periode", description: "Pengelolaan periode operasional dan penyesuaian kalender SPPG." },
    { match: "kas-bank.rekening-bank*", trail: ["Data Master", "Kas & Bank", "Rekening Bank"], title: "Rekening Bank", description: "Pengelolaan rekening bank operasional SPPG." },
    { match: "kas-bank.saldo-awal*", trail: ["Data Master", "Kas & Bank", "Saldo Awal"], title: "Saldo Awal", description: "Pengelolaan saldo awal kas dan rekening bank SPPG." },
    { match: "kas-bank.*", trail: ["Data Master", "Kas & Bank"], title: "Kas & Bank", description: "Pengelolaan rekening kas dan bank unit SPPG." },

    // Operasional -> Menu Utama
    { match: "penerimaan.*", trail: ["Penerimaan"], title: "Penerimaan", description: "Pencatatan penerimaan bahan baku dan barang operasional SPPG." },

    // Data Master -> Proposal
    { match: "proposal.*", trail: ["Data Master", "Proposal"], title: "Proposal", description: "Penyusunan dokumen proposal resmi SPPG serta perencanaan RAB Bulanan & Tahunan." },
    { match: ["laporan.laporan-mingguan*", "laporan.mingguan*"], trail: ["Laporan Umum", "Mingguan"], title: "Laporan Mingguan", description: "Kompilasi dokumentasi dan laporan operasional mingguan SPPG." },
    { match: "laporan.*", trail: ["Laporan Umum", "Harian"], title: "Laporan Harian", description: "Laporan harian penyaluran Program Makan Bergizi Gratis (MBG)." },
    { match: "laporan-gizi.pemeriksaan-bahan-pangan", trail: ["Laporan Gizi", "Cheklist Pemeriksaan Bahan Pangan"], title: "Cheklist Pemeriksaan Bahan Pangan", description: "Verifikasi mutu dan kelayakan bahan pangan yang diterima SPPG." },
    { match: "laporan-gizi.sample-makanan", trail: ["Laporan Gizi", "Checklist Sample Makanan"], title: "Checklist Sample Makanan", description: "Pencatatan pengambilan dan penyimpanan food sample SPPG." },
    { match: "laporan-gizi.uji-organoleptik", trail: ["Laporan Gizi", "Checklist Uji Organoleptik"], title: "Checklist Uji Organoleptik", description: "Penilaian sensori rasa, aroma, warna, dan tekstur sebelum distribusi." },
    { match: "laporan-gizi.rekapitulasi-porsi", trail: ["Laporan Gizi", "Rekapitulasi Perhitungan Porsi SPPG"], title: "Rekapitulasi Perhitungan Porsi SPPG", description: "Rekapitulasi perhitungan porsi harian dan periodik SPPG (Lampiran X.a)." },
    { match: "laporan-gizi.bast-distribusi", trail: ["Laporan Gizi", "BAST Distribusi"], title: "BAST Distribusi", description: "Berita Acara Serah Terima distribusi makanan bergizi gratis ke KPM." },
    { match: "laporan-keuangan.harian", trail: ["Laporan Keuangan", "Laporan Harian"], title: "Laporan Harian", description: "Laporan Penggunaan Dana Harian (Lampiran IX.a)." },
    { match: "laporan-keuangan.2-mingguan", trail: ["Laporan Keuangan", "Laporan 2 Mingguan"], title: "Laporan 2 Mingguan", description: "Laporan Penggunaan Dana 2 Mingguan (Lampiran IX.b)." },
    { match: "laporan-keuangan.bulanan", trail: ["Laporan Keuangan", "Laporan Bulanan"], title: "Laporan Bulanan", description: "Laporan Penggunaan Dana Bulanan (Lampiran IX.c)." },
    { match: "laporan-penggunaan-dana.*", trail: ["Laporan Keuangan", "Laporan Harian"], title: "Laporan Keuangan", description: "Laporan Penggunaan Dana Program MBG (TA 2026)." },

    // Operasional, Laporan Residu & Arsip Surat
    { match: "label.buat", trail: ["Label Kemasan", "Buat Label"], title: "Buat Label Kemasan", description: "Pembuatan label kemasan dan distribusi makanan SPPG." },
    { match: "label.daftar", trail: ["Label Kemasan", "Daftar Label"], title: "Daftar Label Kemasan", description: "Arsip dan daftar label distribusi makanan SPPG." },
    { match: "label.*", trail: ["Label Kemasan"], title: "Label Kemasan", description: "Pembuatan dan pencetakan label distribusi makanan SPPG." },
    { match: "residu.*", trail: ["Laporan Residu"], title: "Laporan Residu", description: "Pencatatan dan pemantauan limbah serta residu harian SPPG." },
    { match: "keamanan.*", trail: ["Keamanan"], title: "Keamanan", description: "Laporan mutasi, patroli, dan pemantauan keamanan SPPG." },
    { match: "persuratan.*", trail: ["Surat"], title: "Surat", description: "Pengelolaan surat masuk, surat keluar, dan disposisi SPPG." },

    // Lainnya -> Petunjuk
    { match: ["petunjuk.sop", "sop.*"], trail: ["Petunjuk", "SOP"], title: "SOP", description: "Standar Operasional Prosedur (SOP) resmi penyelenggaraan SPPG." },
    { match: "petunjuk.juknis", trail: ["Petunjuk", "Juknis"], title: "Juknis", description: "Petunjuk teknis pelaksanaan Program Makan Bergizi Gratis." },
    { match: "petunjuk.pedoman", trail: ["Petunjuk", "Pedoman"], title: "Pedoman", description: "Pedoman operasional dan tata kelola unit SPPG." },
    { match: "petunjuk.buku-saku", trail: ["Petunjuk", "Buku Saku"], title: "Buku Saku", description: "Buku saku ringkas panduan praktis dan manajemen krisis SPPG." },
    { match: "petunjuk.sistem", trail: ["Petunjuk", "Panduan Sistem"], title: "Panduan Sistem", description: "Panduan penggunaan sistem aplikasi SIPEGE." },
    { match: "petunjuk.index", trail: ["Petunjuk"], title: "Petunjuk", description: "Kumpulan SOP, juknis, dan pedoman operasional SPPG." },

    // Lainnya -> Aset Digital
    { match: "aset-digital.logo", trail: ["Aset Digital", "Logo"], title: "Logo", description: "Manajemen logo resmi unit SPPG dan dokumen ekspor." },
    { match: "aset-digital.denah", trail: ["Aset Digital", "Denah"], title: "Denah", description: "Arsip denah lokasi dan tata ruang unit SPPG." },
    { match: "aset-digital.struktur", trail: ["Aset Digital", "Struktur"], title: "Struktur", description: "Struktur organisasi dan bagan kepengurusan SPPG." },
    { match: "aset-digital.plang-ruangan", trail: ["Aset Digital", "Plang Ruangan"], title: "Plang Ruangan", description: "Aset plang dan penanda ruangan unit SPPG." },
    { match: "aset-digital.poster", trail: ["Aset Digital", "Poster"], title: "Poster", description: "Poster edukasi dan informasi operasional SPPG." },
    { match: "aset-digital.kop-dokumen", trail: ["Aset Digital", "Kop Dokumen"], title: "Kop Dokumen", description: "Konfigurasi kop surat dan dokumen resmi SPPG." },
    { match: "aset-digital.lainnya", trail: ["Aset Digital", "Lainnya"], title: "Lainnya", description: "Arsip aset digital pendukung unit SPPG lainnya." },
    { match: "aset-digital.index", trail: ["Aset Digital"], title: "Aset Digital", description: "Repositori logo, kop dokumen, denah, dan aset digital SPPG." },

    // Admin Panel & Lainnya
    { match: "admin.sppg.*", trail: ["Kelola", "Kelola SPPG"], title: "Kelola SPPG", description: "Pengelolaan seluruh Unit SPPG pada platform SIPEGE." },
    { match: "admin.pengguna.*", trail: ["Kelola", "Kelola Pengguna"], title: "Kelola Pengguna", description: "Manajemen akun pengguna dan hak akses admin SIPEGE." },
    { match: "admin.berita-informasi.*", trail: ["Kelola", "Berita & Informasi"], title: "Berita & Informasi", description: "Pengelolaan berita dan informasi yang tampil sebagai modal di halaman awal SIPEGE." },
    { match: "admin.pengaturan.paket-langganan.*", trail: ["Pengaturan", "Paket Langganan"], title: "Paket Langganan", description: "Pengaturan tarif, durasi trial, fitur paket, dan rekening langganan pengguna SIPEGE." },
    { match: "admin.pengaturan.hak-akses.*", trail: ["Pengaturan", "Hak Akses"], title: "Hak Akses", description: "Pengaturan hak akses modul dan tindakan berdasarkan role, paket, serta jabatan." },
    { match: "cadangkan-pulihkan.*", trail: ["Cadangkan & Pulihkan"], title: "Cadangkan & Pulihkan", description: "Pencadangan dan pemulihan data unit SPPG." },
    { match: ["admin.pengaturan.cadangkan-pulihkan.*", "pengaturan.cadangkan-pulihkan.*"], trail: ["Pengaturan", "Cadangkan & Pulihkan"], title: "Cadangkan & Pulihkan", description: "Pencadangan dan pemulihan basis data sistem SIPEGE." },
    { match: ["admin.pengaturan.layanan.*", "pengaturan.layanan.*"], trail: ["Pengaturan", "Layanan"], title: "Layanan", description: "Konfigurasi layanan basis data, penyimpanan, email, dan AI." },

    // Work Order
    { match: "work-order.daftar*", trail: ["Work Order", "Daftar Work Order"], title: "Daftar Work Order", description: "Daftar seluruh Work Order operasional dan distribusi SPPG." },
    { match: "work-order.*", trail: ["Work Order", "Buat Work Order"], title: "Buat Work Order", description: "Penyusunan dan perencanaan Work Order operasional SPPG." },
];

const GIZI_TAB_META = {
    "rancang-menu-manual": { trail: ["Gizi", "Rancang Menu", "Manual"], title: "Rancang Menu Manual", description: "Penyusunan rancangan menu dan Work Order secara manual." },
    "rancang-menu-otomatis": { trail: ["Gizi", "Rancang Menu", "Otomatis"], title: "Rancang Menu Otomatis", description: "Perancangan menu gizi otomatis dan kalkulasi kebutuhan bahan." },
    "rancang-menu": { trail: ["Gizi", "Rancang Menu", "Otomatis"], title: "Rancang Menu Otomatis", description: "Perancangan menu gizi dan Work Order operasional SPPG." },
    "buat-menu": { trail: ["Gizi", "Rancang Menu", "Otomatis"], title: "Rancang Menu Otomatis", description: "Pembuatan menu gizi harian unit SPPG." },
    "analisa-pm": { trail: ["Gizi", "Analisa PM"], title: "Analisa PM", description: "Analisis kecukupan gizi berdasarkan Kelompok Penerima Manfaat." },
    "daftar-menu": { trail: ["Gizi", "Daftar Menu"], title: "Daftar Menu", description: "Katalog dan daftar menu makanan unit SPPG." },
    "kalender-menu": { trail: ["Gizi", "Kalender Menu"], title: "Kalender Menu", description: "Jadwal dan kalender menu harian unit SPPG." },
    "resep-makanan": { trail: ["Gizi", "Resep Makanan"], title: "Resep Makanan", description: "Kumpulan resep makanan terstandar unit SPPG." },
    resep: { trail: ["Gizi", "Resep Makanan"], title: "Resep Makanan", description: "Kumpulan resep makanan terstandar unit SPPG." },
    "database-pangan": { trail: ["Gizi", "Database Pangan"], title: "Database Pangan", description: "Basis data komposisi pangan dan nilai gizi bahan makanan." },
    tkpi: { trail: ["Gizi", "Database Pangan"], title: "Database Pangan", description: "Basis data komposisi pangan dan nilai gizi bahan makanan." },
};

const KEUANGAN_TAB_META = {
    "bp-bahan-baku": { trail: ["Keuangan", "Pembelanjaan", "Bahan Baku"], title: "Pembelanjaan Bahan Baku", description: "Buku pembantu dan pencatatan pembelanjaan bahan baku SPPG." },
    bp_bahan_baku: { trail: ["Keuangan", "Pembelanjaan", "Bahan Baku"], title: "Pembelanjaan Bahan Baku", description: "Buku pembantu dan pencatatan pembelanjaan bahan baku SPPG." },
    "bahan-baku": { trail: ["Keuangan", "Pembelanjaan", "Bahan Baku"], title: "Pembelanjaan Bahan Baku", description: "Buku pembantu dan pencatatan pembelanjaan bahan baku SPPG." },
    "bp-operasional": { trail: ["Keuangan", "Pembelanjaan", "Operasional"], title: "Pembelanjaan Operasional", description: "Buku pembantu dan pencatatan belanja operasional SPPG." },
    bp_operasional: { trail: ["Keuangan", "Pembelanjaan", "Operasional"], title: "Pembelanjaan Operasional", description: "Buku pembantu dan pencatatan belanja operasional SPPG." },
    operasional: { trail: ["Keuangan", "Pembelanjaan", "Operasional"], title: "Pembelanjaan Operasional", description: "Buku pembantu dan pencatatan belanja operasional SPPG." },
    "bp-fasilitas": { trail: ["Keuangan", "Pembelanjaan", "Insentif Fasilitas"], title: "Pembelanjaan Insentif Fasilitas", description: "Buku pembantu pencatatan belanja insentif fasilitas SPPG." },
    bp_fasilitas: { trail: ["Keuangan", "Pembelanjaan", "Insentif Fasilitas"], title: "Pembelanjaan Insentif Fasilitas", description: "Buku pembantu pencatatan belanja insentif fasilitas SPPG." },
    "insentif-fasilitas": { trail: ["Keuangan", "Pembelanjaan", "Insentif Fasilitas"], title: "Pembelanjaan Insentif Fasilitas", description: "Buku pembantu pencatatan belanja insentif fasilitas SPPG." },
    fasilitas: { trail: ["Keuangan", "Pembelanjaan", "Insentif Fasilitas"], title: "Pembelanjaan Insentif Fasilitas", description: "Buku pembantu pencatatan belanja insentif fasilitas SPPG." },
    persetujuan: { trail: ["Keuangan", "Persetujuan Transaksi"], title: "Persetujuan Transaksi", description: "Persetujuan Purchase Order dan pengajuan transaksi SPPG." },
    "persetujuan-transaksi": { trail: ["Keuangan", "Persetujuan Transaksi"], title: "Persetujuan Transaksi", description: "Persetujuan Purchase Order dan pengajuan transaksi SPPG." },
    verifikasi: { trail: ["Keuangan", "Persetujuan Transaksi"], title: "Persetujuan Transaksi", description: "Verifikasi dan persetujuan Purchase Order SPPG." },
    "verifikasi-po": { trail: ["Keuangan", "Persetujuan Transaksi"], title: "Persetujuan Transaksi", description: "Verifikasi dan persetujuan Purchase Order SPPG." },
    verifikasi_po: { trail: ["Keuangan", "Persetujuan Transaksi"], title: "Persetujuan Transaksi", description: "Verifikasi dan persetujuan Purchase Order SPPG." },
    penyesuaian: { trail: ["Keuangan", "Penyesuaian Kas"], title: "Penyesuaian Kas", description: "Penyesuaian kas dan pencatatan saldo keuangan SPPG." },
    "penyesuaian-kas": { trail: ["Keuangan", "Penyesuaian Kas"], title: "Penyesuaian Kas", description: "Penyesuaian kas dan pencatatan saldo keuangan SPPG." },
    rab: { trail: ["Keuangan", "Perencanaan"], title: "Perencanaan", description: "Perencanaan anggaran biaya operasional SPPG." },
    perencanaan: { trail: ["Keuangan", "Perencanaan"], title: "Perencanaan", description: "Perencanaan anggaran biaya operasional SPPG." },
    transaksi: { trail: ["Keuangan", "Pencatatan Transaksi"], title: "Pencatatan Transaksi", description: "Pencatatan transaksi penerimaan dan pengeluaran kas SPPG." },
    "pencatatan-transaksi": { trail: ["Keuangan", "Pencatatan Transaksi"], title: "Pencatatan Transaksi", description: "Pencatatan transaksi penerimaan dan pengeluaran kas SPPG." },
    "buku-bantu-bahan-baku": { trail: ["Keuangan", "Buku Bantu Transaksi", "Bahan Baku"], title: "Buku Bantu Bahan Baku", description: "Rekapitulasi transaksi berhasil kategori Bahan Baku." },
    "buku-bantu-operasional": { trail: ["Keuangan", "Buku Bantu Transaksi", "Operasional"], title: "Buku Bantu Operasional", description: "Rekapitulasi transaksi berhasil kategori Operasional, Gaji Relawan & Insentif PIC PM." },
    "buku-bantu-gaji-pengawas-gizi": { trail: ["Keuangan", "Buku Bantu Transaksi", "Gaji Pengawas Gizi"], title: "Buku Bantu Gaji Pengawas Gizi", description: "Rekapitulasi transaksi berhasil kategori Gaji Pengawas Gizi." },
    "buku-bantu-gaji-pengawas-keuangan": { trail: ["Keuangan", "Buku Bantu Transaksi", "Gaji Pengawas Keuangan"], title: "Buku Bantu Gaji Pengawas Keuangan", description: "Rekapitulasi transaksi berhasil kategori Gaji Pengawas Keuangan." },
    "buku-bantu-insentif-fasilitas": { trail: ["Keuangan", "Buku Bantu Transaksi", "Insentif Fasilitas"], title: "Buku Bantu Insentif Fasilitas", description: "Rekapitulasi transaksi berhasil kategori Insentif Fasilitas." },
    "buku-bantu-dana-bantuan-pemerintah": { trail: ["Keuangan", "Buku Bantu Transaksi", "Dana Bantuan Pemerintah"], title: "Buku Bantu Dana Bantuan Pemerintah", description: "Rekapitulasi transaksi berhasil kategori Dana Bantuan Pemerintah." },
    "buku-bantu-petty-cash": { trail: ["Keuangan", "Buku Bantu Transaksi", "Petty Cash"], title: "Buku Bantu Petty Cash", description: "Rekapitulasi transaksi tunai / kas kecil yang telah berhasil." },
    "buku-bantu-neraca-besar": { trail: ["Keuangan", "Buku Bantu Transaksi", "Neraca Besar"], title: "Buku Bantu Neraca Besar", description: "Rekapitulasi seluruh transaksi berhasil lintas kategori." },
    anggaran: { trail: ["Keuangan", "Anggaran"], title: "Anggaran", description: "Pemantauan pagu dan realisasi anggaran SPPG." },
    "daftar-po": { trail: ["Keuangan", "Daftar PO"], title: "Daftar PO", description: "Daftar Purchase Order pengadaan SPPG." },
    daftar_po: { trail: ["Keuangan", "Daftar PO"], title: "Daftar PO", description: "Daftar Purchase Order pengadaan SPPG." },
    bku: { trail: ["Keuangan", "Buku Kas Umum"], title: "Buku Kas Umum", description: "Buku Kas Umum (BKU) pengelolaan keuangan SPPG." },
    "bp-bank": { trail: ["Keuangan", "Buku Pembantu Bank"], title: "Buku Pembantu Bank", description: "Buku Pembantu Bank transaksi non-tunai SPPG." },
    "bp-petty-cash": { trail: ["Keuangan", "Buku Pembantu Petty Cash"], title: "Buku Pembantu Petty Cash", description: "Buku Pembantu Kas Kecil operasional SPPG." },
    lpa: { trail: ["Keuangan", "LPA"], title: "LPA", description: "Laporan Pertanggungjawaban Anggaran (LPA) SPPG." },
    sptj: { trail: ["Keuangan", "SPTJ"], title: "SPTJ", description: "Surat Pernyataan Tanggung Jawab Mutlak (SPTJ) SPPG." },
    bapsd: { trail: ["Keuangan", "BAPSD"], title: "BAPSD", description: "Berita Acara Pemeriksaan Sisa Dana (BAPSD) SPPG." },
    stok: { trail: ["Keuangan", "Stok Bahan"], title: "Stok Bahan", description: "Pemantauan stok bahan baku dan persediaan SPPG." },
    "laporan-harian": { trail: ["Keuangan", "Laporan Harian"], title: "Laporan Harian", description: "Laporan harian transaksi keuangan unit SPPG." },
    "laporan-periodik": { trail: ["Keuangan", "Laporan Periodik"], title: "Laporan Periodik", description: "Rekapitulasi laporan periodik keuangan unit SPPG." },
    "survei-harga-pasar": { trail: ["Keuangan", "Survei Harga Pasar"], title: "Survei Harga Pasar", description: "Referensi harga pasar dan estimasi pengadaan bahan baku." },
    "survei-harga": { trail: ["Keuangan", "Survei Harga Pasar"], title: "Survei Harga Pasar", description: "Referensi harga pasar dan estimasi pengadaan bahan baku." },
};

const PETUNJUK_TAB_META = {
    sop: { trail: ["Petunjuk", "SOP"], title: "SOP", description: "Standar Operasional Prosedur (SOP) resmi penyelenggaraan SPPG." },
    juknis: { trail: ["Petunjuk", "Juknis"], title: "Juknis", description: "Petunjuk teknis pelaksanaan Program Makan Bergizi Gratis." },
    pedoman: { trail: ["Petunjuk", "Pedoman"], title: "Pedoman", description: "Pedoman operasional dan tata kelola unit SPPG." },
    "buku-saku": { trail: ["Petunjuk", "Buku Saku"], title: "Buku Saku", description: "Buku saku ringkas panduan praktis dan manajemen krisis SPPG." },
    sistem: { trail: ["Petunjuk", "Panduan Sistem"], title: "Panduan Sistem", description: "Panduan penggunaan sistem aplikasi SIPEGE." },
};

const ASET_DIGITAL_TAB_META = {
    logo: { trail: ["Aset Digital", "Logo"], title: "Logo", description: "Manajemen logo resmi unit SPPG dan dokumen ekspor." },
    denah: { trail: ["Aset Digital", "Denah"], title: "Denah", description: "Arsip denah lokasi dan tata ruang unit SPPG." },
    struktur: { trail: ["Aset Digital", "Struktur"], title: "Struktur", description: "Struktur organisasi dan bagan kepengurusan SPPG." },
    "plang-ruangan": { trail: ["Aset Digital", "Plang Ruangan"], title: "Plang Ruangan", description: "Aset plang dan penanda ruangan unit SPPG." },
    poster: { trail: ["Aset Digital", "Poster"], title: "Poster", description: "Poster edukasi dan informasi operasional SPPG." },
    "kop-dokumen": { trail: ["Aset Digital", "Kop Dokumen"], title: "Kop Dokumen", description: "Konfigurasi kop surat dan dokumen resmi SPPG." },
    lainnya: { trail: ["Aset Digital", "Lainnya"], title: "Lainnya", description: "Arsip aset digital pendukung unit SPPG lainnya." },
};

function isRouteCurrent(pattern) {
    try {
        if (typeof route !== "function") return false;
        const r = route();
        if (!r || typeof r.current !== "function") return false;
        return Boolean(r.current(pattern));
    } catch {
        return false;
    }
}

function getCurrentRouteName() {
    try {
        if (typeof route !== "function") return "";
        const r = route();
        return (r && typeof r.current === "function" && r.current()) || "";
    } catch {
        return "";
    }
}

function normalizePath(url) {
    if (!url || typeof url !== "string") return "";
    return url.split("?")[0].replace(/\/+$/, "") || "/";
}

function normalizeMeta(entry) {
    if (!entry) return null;
    const trail = Array.isArray(entry.trail) && entry.trail.length > 0
        ? entry.trail
        : [entry.title].filter(Boolean);
    return {
        trail,
        title: entry.title || trail[trail.length - 1] || "",
        fullTitle: entry.title || trail[trail.length - 1] || "",
        description: entry.description || "",
    };
}

function resolveTabMeta(tabMap, activeTab, currentRouteName, prefix) {
    const slug = String(activeTab || "").trim().toLowerCase();
    if (slug && tabMap[slug]) {
        return normalizeMeta(tabMap[slug]);
    }
    if (currentRouteName.startsWith(prefix)) {
        const tail = currentRouteName.slice(prefix.length).replace(/\//g, "-");
        if (tabMap[tail]) {
            return normalizeMeta(tabMap[tail]);
        }
        const pembelanjaanTail = tail.replace(/^pembelanjaan\./, "");
        if (tabMap[pembelanjaanTail]) {
            return normalizeMeta(tabMap[pembelanjaanTail]);
        }
    }
    return null;
}

export function resolvePageMeta(page) {
    const props = page?.props || {};
    const activeTab = props.activeTab || props.activeType || props.tab || "";
    const currentRouteName = getCurrentRouteName();

    if (isRouteCurrent("gizi.*")) {
        return (
            resolveTabMeta(GIZI_TAB_META, activeTab, currentRouteName, "gizi.") ||
            normalizeMeta(GIZI_TAB_META["database-pangan"])
        );
    }

    if (isRouteCurrent("keuangan.*")) {
        return (
            resolveTabMeta(KEUANGAN_TAB_META, activeTab, currentRouteName, "keuangan.") ||
            normalizeMeta(KEUANGAN_TAB_META.persetujuan)
        );
    }

    if (isRouteCurrent("petunjuk.*") || isRouteCurrent("sop.*")) {
        const matched = resolveTabMeta(PETUNJUK_TAB_META, activeTab, currentRouteName, "petunjuk.");
        if (matched) return matched;
        if (isRouteCurrent("sop.*")) return normalizeMeta(PETUNJUK_TAB_META.sop);
    }

    if (isRouteCurrent("aset-digital.*")) {
        const matched = resolveTabMeta(ASET_DIGITAL_TAB_META, activeTab, currentRouteName, "aset-digital.");
        if (matched) return matched;
    }

    for (const item of EXACT_ROUTE_META) {
        const patterns = Array.isArray(item.match) ? item.match : [item.match];
        if (patterns.some((p) => isRouteCurrent(p))) {
            return normalizeMeta(item);
        }
    }

    const path = normalizePath(page?.url || (typeof window !== "undefined" ? window.location.pathname : ""));
    if (path.startsWith("/laporan-petugas/rekap-kehadiran") || path.startsWith("/laporan-petugas/kehadiran") || path.startsWith("/petugas/rekap-kehadiran") || path.startsWith("/petugas/kehadiran")) {
        return { trail: ["Laporan Petugas", "Rekap Kehadiran"], title: "Rekap Kehadiran", fullTitle: "Rekap Kehadiran", description: "" };
    }
    if (path.startsWith("/laporan-petugas/rekap-bonus") || path.startsWith("/petugas/rekap-bonus")) {
        return { trail: ["Laporan Petugas", "Rekap Bonus"], title: "Rekap Bonus", fullTitle: "Rekap Bonus", description: "" };
    }
    if (path.startsWith("/laporan-petugas/pembayaran-gaji") || path.startsWith("/petugas/pembayaran-gaji")) {
        return { trail: ["Laporan Petugas", "Pembayaran Gaji"], title: "Pembayaran Gaji", fullTitle: "Pembayaran Gaji", description: "" };
    }
    if (path.startsWith("/data-master/penerima-manfaat/daftar-bnba") || path.startsWith("/data-master/daftar-bnba")) {
        return { trail: ["Data Master", "Daftar BNBA"], title: "Daftar BNBA", fullTitle: "Daftar BNBA", description: "" };
    }
    if (path.startsWith("/data-master/petugas") || path.startsWith("/petugas")) {
        return { trail: ["Data Master", "Petugas"], title: "Petugas", fullTitle: "Petugas", description: "" };
    }

    return null;
}

export function cleanHeaderTitle(title) {
    if (!title || typeof title !== "string") return "";
    return title
        .replace(/\s*[-|]\s*(?:Admin\s+)?SIPEGE$/i, "")
        .trim();
}
