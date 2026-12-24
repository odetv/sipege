export const KEUANGAN_KATEGORI_LIST = [
    "Bahan Baku",
    "Operasional",
    "Insentif Fasilitas",
    "Gaji Pengawas Gizi",
    "Gaji Pengawas Keuangan",
    "Gaji Relawan",
    "Insentif PIC PM",
    "Dana Bantuan Pemerintah",
];

export const KEUANGAN_SIMPLIFIED_KATEGORI = [
    "Insentif Fasilitas",
    "Gaji Pengawas Gizi",
    "Gaji Pengawas Keuangan",
    "Gaji Relawan",
    "Insentif PIC PM",
    "Dana Bantuan Pemerintah",
];

const BUKTI_SLOTS_BY_KATEGORI = {
    "Bahan Baku": [
        { key: "nota_po", label: "Nota PO", optional: true },
        { key: "nota_lunas", label: "Nota Lunas", optional: false },
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
    ],
    Operasional: [
        { key: "nota_po", label: "Nota PO", optional: true },
        { key: "nota_lunas", label: "Nota Lunas", optional: false },
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
    ],
    "Insentif Fasilitas": [
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
    ],
    "Gaji Pengawas Gizi": [
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
    ],
    "Gaji Pengawas Keuangan": [
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
    ],
    "Gaji Relawan": [
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
        { key: "bukti_tanda_terima", label: "Bukti Tanda Terima", optional: false },
    ],
    "Insentif PIC PM": [
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
        { key: "bukti_tanda_terima", label: "Bukti Tanda Terima", optional: false },
    ],
    "Dana Bantuan Pemerintah": [
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
        { key: "bukti_tanda_terima", label: "Bukti Tanda Terima", optional: false },
    ],
};

export function getBuktiSlotsForKategori(kategori) {
    return (
        BUKTI_SLOTS_BY_KATEGORI[kategori] || [
            { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
            { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
        ]
    );
}
