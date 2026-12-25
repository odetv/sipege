export const KEUANGAN_KATEGORI_LIST = [
    "Bahan Baku",
    "Operasional",
    "Insentif Fasilitas",
    "Gaji Pengawas Gizi",
    "Gaji Pengawas Keuangan",
    "Dana Bantuan Pemerintah",
];

export const KEUANGAN_OPERASIONAL_SUB_LIST = [
    "Gaji Relawan",
    "Insentif Satuan Pendidikan",
    "Insentif Satuan Posyandu",
    "Petty Cash",
    "Iuran Sampah",
    "Iuran BPJS Ketenagakerjaan",
    "Bensin",
    "Gas",
    "Listrik",
    "Air Desa",
    "Air PDAM",
    "Air Galon",
    "Air Minum Kemasan",
    "Internet Pulsa",
    "Internet Kuota",
    "Internet Wifi",
    "ATK Pulpen",
    "ATK Map Berkas",
    "ATK Kertas",
    "ATK Tinta Printer",
    "APD Masker Hijab",
    "APD Masker Non-Hijab",
    "APD Sarung Tangan Plastik",
    "APD Sarung Tangan Karet",
    "APD Penutup Kepala",
    "Tali Rafia",
    "Trash Bag",
    "Kresek",
    "Plastik",
    "Cairan Pembersih",
    "Sabun Cuci",
    "Tisu",
    "Wrap Makanan",
    "Perjalanan Survei Pasar",
    "Rapat",
    "Lainnya",
];

export const KEUANGAN_SIMPLIFIED_KATEGORI = [
    "Insentif Fasilitas",
    "Gaji Pengawas Gizi",
    "Gaji Pengawas Keuangan",
    "Gaji Relawan",
    "Insentif PIC PM",
    "Dana Bantuan Pemerintah",
    "Petty Cash",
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
    "Petty Cash": [
        { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
        { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
    ],
};

export function getBuktiSlotsForKategori(kategori, options = {}) {
    if (kategori === "Penyesuaian Kas") {
        return [{ key: "bukti_penyesuaian", label: "Bukti Penyesuaian Kas", optional: false }];
    }

    const baseSlots = (
        BUKTI_SLOTS_BY_KATEGORI[kategori] || [
            { key: "kuitansi_pembayaran", label: "Kuitansi Pembayaran", optional: false },
            { key: "bukti_pembayaran", label: "Bukti Pembayaran", optional: false },
        ]
    ).map((slot) => ({ ...slot }));

    if (options.perluNpo === true) {
        const idx = baseSlots.findIndex((s) => s.key === "nota_po");
        if (idx !== -1) {
            baseSlots[idx].optional = false;
        } else {
            baseSlots.unshift({ key: "nota_po", label: "Nota PO", optional: false });
        }
        return baseSlots;
    }

    if (options.perluNpo === false) {
        return baseSlots.filter((s) => s.key !== "nota_po");
    }

    return baseSlots;
}

const KATEGORI_SINGKATAN_MAP = {
    "Bahan Baku": "BB",
    Operasional: "OPS",
    "Insentif Fasilitas": "IF",
    "Gaji Pengawas Gizi": "GPG",
    "Gaji Pengawas Keuangan": "GPK",
    "Gaji Relawan": "GR",
    "Insentif PIC PM": "IPM",
    "Dana Bantuan Pemerintah": "DBP",
    "Petty Cash": "PC",
};

const ROMAN_MONTHS = ["I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX", "X", "XI", "XII"];

export function getKategoriSingkatan(kategori) {
    if (KATEGORI_SINGKATAN_MAP[kategori]) {
        return KATEGORI_SINGKATAN_MAP[kategori];
    }
    const words = String(kategori || "TRX")
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (words.length === 0) return "TRX";
    return words.map((w) => w[0].toUpperCase()).join("").slice(0, 4);
}

export function formatNomorDokumenKeuangan(row, prefix = "KUI", fallbackIdx = 0) {
    let seq = String(fallbackIdx + 1).padStart(3, "0");
    const rawNo = String(row?.nomor_transaksi || "");
    const matchSeq = rawNo.match(/(\d{1,4})$/);
    if (matchSeq) {
        seq = String(parseInt(matchSeq[1], 10) || fallbackIdx + 1).padStart(3, "0");
    }

    const rawDate = String(row?.tanggal || row?.tanggal_pesanan || "").substring(0, 10);
    let year = new Date().getFullYear();
    let monthIdx = new Date().getMonth();
    const parts = rawDate.split("-");
    if (parts.length === 3) {
        const y = parseInt(parts[0], 10);
        const m = parseInt(parts[1], 10);
        if (!isNaN(y) && !isNaN(m) && m >= 1 && m <= 12) {
            year = y;
            monthIdx = m - 1;
        }
    }

    const singkatan = getKategoriSingkatan(row?.kategori);
    const roman = ROMAN_MONTHS[monthIdx] || "I";
    return `${seq}/${prefix}-${singkatan}/${roman}/${year}`;
}

export function formatSppgTitleCase(name) {
    if (!name) return "Satuan Pelayanan Pemenuhan Gizi (SPPG)";
    return String(name)
        .trim()
        .split(/\s+/)
        .map((word) => {
            if (/^sppg$/i.test(word)) return "SPPG";
            if (/^bgn$/i.test(word)) return "BGN";
            return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
        })
        .join(" ");
}

function toDdmmyyyy(isoStr) {
    const clean = String(isoStr || "").substring(0, 10);
    const parts = clean.split("-");
    if (parts.length === 3) {
        return `${parts[2]}-${parts[1]}-${parts[0]}`;
    }
    const now = new Date();
    const d = String(now.getDate()).padStart(2, "0");
    const m = String(now.getMonth() + 1).padStart(2, "0");
    return `${d}-${m}-${now.getFullYear()}`;
}

export function formatKeuanganExportFilename(docLabel, _unitSppg, startDate, endDate, ext = "pdf", itemPrefix = "") {
    const sDate = toDdmmyyyy(startDate);
    const eDate = endDate ? toDdmmyyyy(endDate) : sDate;
    const datePart = eDate && eDate !== sDate ? `${sDate} sd ${eDate}` : sDate;
    const mid = itemPrefix && itemPrefix !== "-" ? ` ${String(itemPrefix).replace(/[\\/:*?"<>|]+/g, "").trim()}` : "";
    return `${docLabel}${mid} ${datePart}.${ext}`;
}

export function expandKuitansiRows(rows) {
    const out = [];
    (rows || []).forEach((row) => {
        if (!row) return;
        const pList = Array.isArray(row.snapshot_supplier?.penerima_list)
            ? row.snapshot_supplier.penerima_list
            : [];
        if (pList.length > 0) {
            pList.forEach((p, idx) => {
                out.push({
                    ...row,
                    nominal: Number(p.nominal) || 0,
                    vendor: p.nama || row.vendor,
                    _recipient_item: p,
                    _recipient_index: idx,
                    _recipient_total: pList.length,
                });
            });
        } else {
            out.push(row);
        }
    });
    return out;
}

export function downscaleLogoForPdf(dataUrl, maxPx = 120) {
    if (!dataUrl || typeof document === "undefined") {
        return Promise.resolve(dataUrl);
    }
    return new Promise((resolve) => {
        const img = new Image();
        img.onload = () => {
            try {
                const w = img.naturalWidth || img.width || maxPx;
                const h = img.naturalHeight || img.height || maxPx;
                const scale = Math.min(1, maxPx / Math.max(w, h));
                const cw = Math.max(1, Math.round(w * scale));
                const ch = Math.max(1, Math.round(h * scale));
                const canvas = document.createElement("canvas");
                canvas.width = cw;
                canvas.height = ch;
                const ctx = canvas.getContext("2d");
                ctx.fillStyle = "#ffffff";
                ctx.fillRect(0, 0, cw, ch);
                ctx.drawImage(img, 0, 0, cw, ch);
                resolve(canvas.toDataURL("image/jpeg", 0.8));
            } catch {
                resolve(dataUrl);
            }
        };
        img.onerror = () => resolve(dataUrl);
        img.src = dataUrl;
    });
}
