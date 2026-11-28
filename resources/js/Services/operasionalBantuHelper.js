/**
 * Helper & Master Definisi Tabel Bantu Rincian Pengeluaran Operasional SPPG
 * Sesuai template Excel rincian operasional harian, mingguan, periode (10 hari), dan bulanan.
 */

export const DEFAULT_TABEL_BANTU_OPERASIONAL = [
    { no: 1, nama: "Gaji Pengawas Gizi", harga_pokok: 5000000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 17, is_auto_supported: true },
    { no: 2, nama: "Gaji Pengawas Keuangan", harga_pokok: 5000000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 17, is_auto_supported: true },
    { no: 3, nama: "Gaji Relawan", harga_pokok: 2270000, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 1, is_auto_supported: true },
    { no: 4, nama: "Insentif PIC Satuan Pendidikan", harga_pokok: 350000, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 2, is_auto_supported: true },
    { no: 5, nama: "Insentif PIC Satuan Posyandu", harga_pokok: 128000, qty_hari: 0, qty_minggu: 2, qty_periode: 0, qty_bulan: 0, pos_ref: 3, is_auto_supported: true },
    { no: 6, nama: "BBM", harga_pokok: 300000, qty_hari: 0, qty_minggu: 2, qty_periode: 0, qty_bulan: 0, pos_ref: 8 },
    { no: 7, nama: "Listrik", harga_pokok: 2000000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 5 },
    { no: 8, nama: "Air", harga_pokok: 700000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 7 },
    { no: 9, nama: "Wifi", harga_pokok: 259740, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 9 },
    { no: 10, nama: "Iuran Sampah", harga_pokok: 750000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 12 },
    { no: 11, nama: "Iuran BPJS", harga_pokok: 722399, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 4, is_auto_supported: true },
    { no: 12, nama: "Pulpen", harga_pokok: 10000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 11 },
    { no: 13, nama: "Map Berkas", harga_pokok: 35000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 11 },
    { no: 14, nama: "Kertas HVS 1 Rim", harga_pokok: 43000, qty_hari: 0, qty_minggu: 6, qty_periode: 0, qty_bulan: 0, pos_ref: 11 },
    { no: 15, nama: "Isolasi Fresh Segel", harga_pokok: 900000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 11 },
    { no: 16, nama: "Isolasi Bening", harga_pokok: 15000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 11 },
    { no: 17, nama: "Tinta Printer", harga_pokok: 100000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 4, pos_ref: 11 },
    { no: 18, nama: "Air Aqua Galon", harga_pokok: 20000, qty_hari: 6, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 6 },
    { no: 19, nama: "Gas Elpiji 12kg", harga_pokok: 245000, qty_hari: 2, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 10 },
    { no: 20, nama: "Tali Rafia Hitam", harga_pokok: 100000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 11 },
    { no: 21, nama: "Tali Rafia Hijau", harga_pokok: 100000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 11 },
    { no: 22, nama: "Tali Rafia Merah", harga_pokok: 100000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 11 },
    { no: 23, nama: "APD Masker Earloop", harga_pokok: 20000, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 14 },
    { no: 24, nama: "APD Masker Hijab", harga_pokok: 35000, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 14 },
    { no: 25, nama: "APD Slop Tangan Nitrile", harga_pokok: 60000, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 14 },
    { no: 26, nama: "APD Hair Cap", harga_pokok: 40000, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 14 },
    { no: 27, nama: "APD Selop Tangan Plastik Food Grade", harga_pokok: 9000, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 14 },
    { no: 28, nama: "Trash Bag Size Sedang", harga_pokok: 41000, qty_hari: 0, qty_minggu: 0, qty_periode: 1, qty_bulan: 0, pos_ref: 13 },
    { no: 29, nama: "Trash Bag Size Besar", harga_pokok: 41000, qty_hari: 0, qty_minggu: 1, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 30, nama: "Keresek Merah", harga_pokok: 30000, qty_hari: 0, qty_minggu: 1, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 31, nama: "Plastik Es", harga_pokok: 14000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 13 },
    { no: 32, nama: "Cairan Pembersih Lantai", harga_pokok: 13000, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 33, nama: "Cairan Pembersih Tangan", harga_pokok: 23000, qty_hari: 0, qty_minggu: 1, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 34, nama: "Cairan Pembersih Kamar Mandi", harga_pokok: 30000, qty_hari: 0, qty_minggu: 0, qty_periode: 1, qty_bulan: 0, pos_ref: 13 },
    { no: 35, nama: "Cairan Pembersih Kaca", harga_pokok: 8000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 13 },
    { no: 36, nama: "Cairan Pembersih Meja Stainless", harga_pokok: 17000, qty_hari: 0, qty_minggu: 1, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 37, nama: "Sabun Pembersih Peralatan Food Grade", harga_pokok: 9000, qty_hari: 3, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 38, nama: "Sabun Cuci Mobil", harga_pokok: 20000, qty_hari: 0, qty_minggu: 0, qty_periode: 1, qty_bulan: 0, pos_ref: 13 },
    { no: 39, nama: "Sabun Cuci Lap", harga_pokok: 20000, qty_hari: 0, qty_minggu: 1, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 40, nama: "Tissu Facial", harga_pokok: 32000, qty_hari: 0, qty_minggu: 1, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 41, nama: "Tissu Makan", harga_pokok: 23000, qty_hari: 0, qty_minggu: 1, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 42, nama: "Tissu Gulung", harga_pokok: 2400, qty_hari: 1, qty_minggu: 0, qty_periode: 0, qty_bulan: 0, pos_ref: 13 },
    { no: 43, nama: "Wrap Makanan", harga_pokok: 150000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 13 },
    { no: 44, nama: "Uang Perjalanan Survei Pasar", harga_pokok: 50000, qty_hari: 0, qty_minggu: 2, qty_periode: 0, qty_bulan: 0, pos_ref: 8 },
    { no: 45, nama: "Konsumsi Rapat Koordinasi", harga_pokok: 350000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 15 },
    { no: 46, nama: "Pemeliharaan (AC, Sterilisasi, APAR, IPAL)", harga_pokok: 250000, qty_hari: 0, qty_minggu: 0, qty_periode: 0, qty_bulan: 1, pos_ref: 16 },
];

export const POS_17_NAMES = {
    1: "Insentif Relawan",
    2: "Insentif PJ Satuan Pendidikan",
    3: "Insentif PJ 3B (Kader/TPK)",
    4: "BPJS Ketenagakerjaan",
    5: "Listrik (PLN)",
    6: "Air Kemasan Galon",
    7: "Air PDAM",
    8: "Biaya BBM (Kendaraan & Genset)",
    9: "Internet",
    10: "Gas LPG",
    11: "ATK & Stiker Label",
    12: "Retribusi Sampah / Limbah",
    13: "Alat Kebersihan & Sanitasi",
    14: "APD (Alat Pelindung Diri)",
    15: "Konsumsi Rapat Koordinasi",
    16: "Pemeliharaan (AC, Sterilisasi, APAR, IPAL)",
    17: "Gaji Pengawas Gizi & Keuangan",
};

// Nilai Patokan Riil per 1 Orang PM per 1 Hari (Dihitung dari data tersimpan: 21 hari efektif & 1.585 PM)
// Rumus: Nominal Tersimpan ÷ 21 Hari ÷ 1.585 PM
export const BASELINE_OPERASIONAL_RATES = {
    1: 0,           // Gaji Pengawas Gizi (flat Rp 5.000.000 / bulan)
    2: 0,           // Gaji Pengawas Keuangan (flat Rp 5.000.000 / bulan)
    3: 1394.321767, // Gaji Relawan (Rp 46.410.000 ÷ 21 hr ÷ 1.585 PM)
    4: 220.820189,  // Insentif PIC Satuan Pendidikan (Rp 7.350.000 ÷ 21 hr ÷ 1.585 PM)
    5: 82.271293,   // Insentif PIC Satuan Posyandu (Rp 2.738.400 ÷ 21 hr ÷ 1.585 PM)
    6: 75.709779,   // BBM (Rp 2.520.000 ÷ 21 hr ÷ 1.585 PM)
    7: 126.293375,  // Listrik (Rp 4.203.675 ÷ 21 hr ÷ 1.585 PM)
    8: 21.030494,   // Air PDAM (Rp 700.000 ÷ 21 hr ÷ 1.585 PM) = ~Rp 21,03 / PM / hari
    9: 7.803515,    // Wifi (Rp 259.740 ÷ 21 hr ÷ 1.585 PM)
    10: 22.532672,  // Iuran Sampah (Rp 750.000 ÷ 21 hr ÷ 1.585 PM)
    11: 18.675079,  // Iuran BPJS (Rp 621.600 ÷ 21 hr ÷ 1.585 PM)
    12: 0.300436,   // Pulpen (Rp 10.000 ÷ 21 hr ÷ 1.585 PM)
    13: 1.051525,   // Map Berkas (Rp 35.000 ÷ 21 hr ÷ 1.585 PM)
    14: 32.555205,  // Kertas HVS 1 Rim (Rp 1.083.600 ÷ 21 hr ÷ 1.585 PM)
    15: 27.039207,  // Isolasi Fresh Segel (Rp 900.000 ÷ 21 hr ÷ 1.585 PM)
    16: 0.450653,   // Isolasi Bening (Rp 15.000 ÷ 21 hr ÷ 1.585 PM)
    17: 12.017425,  // Tinta Printer (Rp 400.000 ÷ 21 hr ÷ 1.585 PM)
    18: 100.946372, // Air Aqua Galon (Rp 3.360.000 ÷ 21 hr ÷ 1.585 PM)
    19: 541.009464, // Gas Elpiji 12kg (Rp 18.007.500 ÷ 21 hr ÷ 1.585 PM)
    20: 3.004356,   // Tali Rafia Hitam (Rp 100.000 ÷ 21 hr ÷ 1.585 PM)
    21: 3.004356,   // Tali Rafia Hijau (Rp 100.000 ÷ 21 hr ÷ 1.585 PM)
    22: 3.004356,   // Tali Rafia Merah (Rp 100.000 ÷ 21 hr ÷ 1.585 PM)
    23: 12.618297,  // APD Masker Earloop (Rp 420.000 ÷ 21 hr ÷ 1.585 PM)
    24: 22.082019,  // APD Masker Hijab (Rp 735.000 ÷ 21 hr ÷ 1.585 PM)
    25: 75.709779,  // APD Slop Tangan Nitrile (Rp 2.520.000 ÷ 21 hr ÷ 1.585 PM)
    26: 25.236593,  // APD Hair Cap (Rp 840.000 ÷ 21 hr ÷ 1.585 PM)
    27: 5.678233,   // APD Selop Tangan Plastik Food Grade (Rp 189.000 ÷ 21 hr ÷ 1.585 PM)
    28: 2.586751,   // Trash Bag Size Sedang (Rp 86.100 ÷ 21 hr ÷ 1.585 PM)
    29: 5.173502,   // Trash Bag Size Besar (Rp 172.200 ÷ 21 hr ÷ 1.585 PM)
    30: 3.785489,   // Keresek Merah (Rp 126.000 ÷ 21 hr ÷ 1.585 PM)
    31: 0.420610,   // Plastik Es (Rp 14.000 ÷ 21 hr ÷ 1.585 PM)
    32: 8.201893,   // Cairan Pembersih Lantai (Rp 273.000 ÷ 21 hr ÷ 1.585 PM)
    33: 2.902208,   // Cairan Pembersih Tangan (Rp 96.600 ÷ 21 hr ÷ 1.585 PM)
    34: 1.892744,   // Cairan Pembersih Kamar Mandi (Rp 63.000 ÷ 21 hr ÷ 1.585 PM)
    35: 0.240349,   // Cairan Pembersih Kaca (Rp 8.000 ÷ 21 hr ÷ 1.585 PM)
    36: 2.145110,   // Cairan Pembersih Meja Stainless (Rp 71.400 ÷ 21 hr ÷ 1.585 PM)
    37: 45.425868,  // Sabun Pembersih Peralatan Food Grade (Rp 1.512.000 ÷ 21 hr ÷ 1.585 PM)
    38: 1.261830,   // Sabun Cuci Mobil (Rp 42.000 ÷ 21 hr ÷ 1.585 PM)
    39: 2.523659,   // Sabun Cuci Lap (Rp 84.000 ÷ 21 hr ÷ 1.585 PM)
    40: 4.037855,   // Tissu Facial (Rp 134.400 ÷ 21 hr ÷ 1.585 PM)
    41: 2.902208,   // Tissu Makan (Rp 96.600 ÷ 21 hr ÷ 1.585 PM)
    42: 1.514196,   // Tissu Gulung (Rp 50.400 ÷ 21 hr ÷ 1.585 PM)
    43: 4.506534,   // Wrap Makanan (Rp 150.000 ÷ 21 hr ÷ 1.585 PM)
    44: 12.618297,  // Uang Perjalanan Survei Pasar (Rp 420.000 ÷ 21 hr ÷ 1.585 PM)
    45: 12.618297,  // Lainnya (Rp 420.000 ÷ 21 hr ÷ 1.585 PM)
};

export function getPosRefForItem(item) {
    if (!item) return 16;
    
    const no = Number(item.no);
    if (no === 1 || no === 2) return 17;
    if (no === 3) return 1;
    if (no === 4) return 2;
    if (no === 5) return 3;
    if (no === 6) return 8;
    if (no === 7) return 5;
    if (no === 8) return 7;
    if (no === 9) return 9;
    if (no === 10) return 12;
    if (no === 11) return 4;
    if ([12, 13, 14, 15, 16, 17, 20, 21, 22].includes(no)) return 11;
    if (no === 18) return 6;
    if (no === 19) return 10;
    if ([23, 24, 25, 26, 27].includes(no)) return 14;
    if (no >= 28 && no <= 43) return 13;
    if (no === 44) return 8;
    if (no === 45) return 15;
    if (no === 46) return 16;

    const name = String(item.nama || "").toLowerCase();
    if (name.includes("pengawas gizi") || name.includes("pengawas keuangan") || name.includes("gaji non-asn")) return 17;
    if (name.includes("relawan")) return 1;
    if (name.includes("satuan pendidikan") || name.includes("pj sekolah") || name.includes("pic sekolah")) return 2;
    if (name.includes("posyandu") || name.includes("3b") || name.includes("kader")) return 3;
    if (name.includes("bpjs")) return 4;
    if (name.includes("listrik") || name.includes("pln")) return 5;
    if (name.includes("galon") || name.includes("aqua galon") || name.includes("air kemasan") || name.includes("air minum")) return 6;
    if (name.includes("pdam") || (name.includes("air") && !name.includes("galon") && !name.includes("aqua"))) return 7;
    if (name.includes("bbm") || name.includes("bensin") || name.includes("solar") || name.includes("genset") || name.includes("survei pasar")) return 8;
    if (name.includes("wifi") || name.includes("internet") || name.includes("indihome")) return 9;
    if (name.includes("gas") || name.includes("elpiji") || name.includes("lpg")) return 10;
    if (name.includes("sampah") || name.includes("limbah") || name.includes("retribusi")) return 12;
    if (name.includes("pulpen") || name.includes("map") || name.includes("kertas") || name.includes("hvs") || name.includes("isolasi") || name.includes("tinta") || name.includes("rafia") || name.includes("atk") || name.includes("stiker") || name.includes("label")) return 11;
    if (name.includes("masker") || name.includes("hair cap") || name.includes("hairnet") || name.includes("slop") || name.includes("sarung tangan") || name.includes("celemek") || name.includes("apd")) return 14;
    if (name.includes("trash bag") || name.includes("keresek") || name.includes("plastik") || name.includes("pembersih") || name.includes("sabun") || name.includes("tissu") || name.includes("tissue") || name.includes("wrap") || name.includes("sapu") || name.includes("pel") || name.includes("sanitasi") || name.includes("kebersihan")) return 13;
    if (name.includes("rapat") || name.includes("konsumsi") || name.includes("snack") || name.includes("koordinasi")) return 15;
    if (name.includes("ac") || name.includes("apar") || name.includes("ipal") || name.includes("sterilisasi") || name.includes("pemeliharaan") || name.includes("perawatan") || name.includes("service")) return 16;
    
    return Number(item.pos_ref) || 16;
}

export function getAutoValueForBantuItem(no, auto = {}) {
    if (no === 1) return 5000000; // Gaji Pengawas Gizi
    if (no === 2) return 5000000; // Gaji Pengawas Keuangan
    if (no === 3) return Number(auto.relawan_gaji_harian) || 2270000; // Gaji Relawan (harian)
    if (no === 4) return Number(auto.satuan_pendidikan_harian) || 350000; // Insentif PJ Satuan Pendidikan (harian)
    if (no === 5) return Number(auto.insentif_3b_harian) || 128000; // Insentif PJ Posyandu / 3B
    if (no === 11) {
        return Number(auto.bpjs_tk_total) || (Number(auto.petugas_aktif_count || 37) * 16800) || 722399; // BPJS TK
    }
    return null;
}

export function getDefaultTabelBantuOperasional(auto = {}) {
    const items = JSON.parse(JSON.stringify(DEFAULT_TABEL_BANTU_OPERASIONAL));

    // 1. Gaji Pengawas Gizi (Rp 5.000.000)
    items[0].harga_pokok = 5000000;
    items[0].is_auto_supported = true;
    items[0].rumus_dasar = "Honorarium Bulanan Pengawas Gizi (Rp 5.000.000)";

    // 2. Gaji Pengawas Keuangan (Rp 5.000.000)
    items[1].harga_pokok = 5000000;
    items[1].is_auto_supported = true;
    items[1].rumus_dasar = "Honorarium Bulanan Pengawas Keuangan (Rp 5.000.000)";

    // 3. Gaji Relawan
    const relawanHarian = Number(auto.relawan_gaji_harian) || 2270000;
    items[2].harga_pokok = relawanHarian;
    items[2].is_auto_supported = true;
    items[2].rumus_dasar = `${auto.relawan_count || 34} Relawan aktif SPPG (${relawanHarian.toLocaleString('id-ID')}/hari)`;

    // 4. Insentif PIC Satuan Pendidikan
    const sekolahHarian = Number(auto.satuan_pendidikan_harian) || 350000;
    items[3].harga_pokok = sekolahHarian;
    items[3].is_auto_supported = true;
    items[3].rumus_dasar = `${auto.satuan_pendidikan_count || 14} Satuan Pendidikan (${sekolahHarian.toLocaleString('id-ID')}/hari)`;

    // 5. Insentif PIC Satuan Posyandu (3B)
    const insentif3b = Number(auto.insentif_3b_harian) || 128000;
    items[4].harga_pokok = insentif3b;
    items[4].is_auto_supported = true;
    items[4].rumus_dasar = `Sasaran 3B (${auto.total_pm_3b || 326} PM)`;

    // 11. Iuran BPJS TK (Bulanan)
    const bpjsTk = Number(auto.bpjs_tk_total) || (Number(auto.petugas_aktif_count || 37) * 16800) || 722399;
    items[10].harga_pokok = bpjsTk;
    items[10].is_auto_supported = true;
    items[10].rumus_dasar = `${auto.petugas_aktif_count || 37} Petugas SPPG aktif × Iuran BPJS TK`;

    return items;
}

export function calculateTabelBantuItem(item, hariEfektif = 20) {
    const hp = Number(item.harga_pokok) || 0;
    const qHari = Number(item.qty_hari) || 0;
    const qMinggu = Number(item.qty_minggu) || 0;
    const qPeriode = Number(item.qty_periode) || 0;
    const qBulan = Number(item.qty_bulan) || 0;

    const nomHari = hp * qHari;
    const nomMinggu = hp * qMinggu;
    const nomPeriode = hp * qPeriode;
    const nomBulan = hp * qBulan;

    const hEff = Number(hariEfektif) || 20;
    const rerataHarian = (nomHari / 1) + (nomMinggu / 5) + (nomPeriode / 10) + (nomBulan / hEff);
    const estimasiBulanan = Math.round(rerataHarian * hEff);
    const totalPengeluaran = estimasiBulanan;

    return {
        ...item,
        hp,
        qHari,
        qMinggu,
        qPeriode,
        qBulan,
        nomHari,
        nomMinggu,
        nomPeriode,
        nomBulan,
        rerataHarian,
        totalPengeluaran,
        estimasiBulanan,
    };
}

