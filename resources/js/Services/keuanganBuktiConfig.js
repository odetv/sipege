import jsPDF from "jspdf";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";
import { formatTanggalIndo } from "@/Services/exportPetugasHelper";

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
    "Gaji Petugas": "GP",
    "Insentif PIC PM": "IPM",
    "Dana Bantuan Pemerintah": "DBP",
    "Petty Cash": "PC",
};

const ROMAN_MONTHS = ["I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX", "X", "XI", "XII"];

export function generateSppgAbbreviation(unitSppgOrName) {
    const rawName =
        typeof unitSppgOrName === "string"
            ? unitSppgOrName
            : unitSppgOrName?.nama_sppg || unitSppgOrName?.nama || "";
    const cleaned = String(rawName).replace(/^SPPG\s+/i, "").trim();
    if (!cleaned) return "SPPG";
    const initials = cleaned
        .split(/\s+/)
        .filter(Boolean)
        .map((w) => w[0].toUpperCase())
        .join("");
    return initials ? `SPPG.${initials}` : "SPPG";
}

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

export function formatNomorDokumenKeuangan(row, prefix = "KUI", fallbackIdx = 0, unitSppg = null) {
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
    const sppgAbbr = generateSppgAbbreviation(unitSppg || row?.unit_sppg);
    const roman = ROMAN_MONTHS[monthIdx] || "I";
    return `${seq}/${prefix}-${singkatan}/${sppgAbbr}/${roman}/${year}`;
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

export function angkaKeTerbilang(n) {
    const angka = Math.floor(Math.abs(Number(n) || 0));
    if (angka === 0) return "Nol";
    const satuan = [
        "",
        "Satu",
        "Dua",
        "Tiga",
        "Empat",
        "Lima",
        "Enam",
        "Tujuh",
        "Delapan",
        "Sembilan",
        "Sepuluh",
        "Sebelas",
    ];
    if (angka < 12) return satuan[angka];
    if (angka < 20) return angkaKeTerbilang(angka - 10) + " Belas";
    if (angka < 100) {
        const sisa = angka % 10;
        return angkaKeTerbilang(Math.floor(angka / 10)) + " Puluh" + (sisa !== 0 ? " " + satuan[sisa] : "");
    }
    if (angka < 200) {
        const sisa = angka - 100;
        return "Seratus" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 1000) {
        const sisa = angka % 100;
        return angkaKeTerbilang(Math.floor(angka / 100)) + " Ratus" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 2000) {
        const sisa = angka - 1000;
        return "Seribu" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 1000000) {
        const sisa = angka % 1000;
        return angkaKeTerbilang(Math.floor(angka / 1000)) + " Ribu" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 1000000000) {
        const sisa = angka % 1000000;
        return angkaKeTerbilang(Math.floor(angka / 1000000)) + " Juta" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 1000000000000) {
        const sisa = angka % 1000000000;
        return (
            angkaKeTerbilang(Math.floor(angka / 1000000000)) +
            " Miliar" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    return (
        angkaKeTerbilang(Math.floor(angka / 1000000000000)) +
        " Triliun" +
        (angka % 1000000000000 !== 0 ? " " + angkaKeTerbilang(angka % 1000000000000) : "")
    );
}

/**
 * Mengunduh langsung PDF Kuitansi resmi (sama persis dengan Kuitansi Pencatatan Transaksi)
 * tanpa menampilkan modal terlebih dahulu.
 */
export async function downloadKuitansiPdfDirect(trx, options = {}) {
    if (!trx) return false;
    const { unitSppg = null, pejabatSppg = null, defaultPengawasKeuangan = "" } = options;

    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Kuitansi Pembayaran PDF");
    if (!confirmed) return false;

    const doc = new jsPDF({
        orientation: "portrait",
        unit: "mm",
        format: "a4",
        compress: true,
    });

    const kuitansiRows = expandKuitansiRows([trx]);
    const kopConfig = getActiveKopConfig(unitSppg);
    const kopLogos = await resolveKopLogosForExport(kopConfig);
    const logoKiriSmall = kopLogos.kiri?.dataUrl ? await downscaleLogoForPdf(kopLogos.kiri.dataUrl, 120) : null;
    const logoKananSmall = kopLogos.kanan?.dataUrl ? await downscaleLogoForPdf(kopLogos.kanan.dataUrl, 120) : null;
    const rawSppgName =
        kopConfig?.nama_instansi_1 ||
        unitSppg?.nama_sppg ||
        unitSppg?.nama ||
        "Satuan Pelayanan Pemenuhan Gizi (SPPG)";
    const titleSppgName = formatSppgTitleCase(rawSppgName);

    const pengawasNama =
        pejabatSppg?.pengawas_keuangan ||
        unitSppg?.nama_pengawas_keuangan ||
        defaultPengawasKeuangan ||
        "Pengawas Keuangan";

    const todayIso = new Date().toISOString().slice(0, 10);

    kuitansiRows.forEach((row, idx) => {
        if (idx > 0) doc.addPage();
        const noKwt = formatNomorDokumenKeuangan(row, "KUI", idx, unitSppg);

        // 1. Kop Dokumen Resmi
        try {
            if (logoKiriSmall) {
                doc.addImage(logoKiriSmall, "JPEG", 18, 14, 18, 18, "kop_kiri", "FAST");
            }
        } catch (e) {}

        try {
            if (logoKananSmall) {
                doc.addImage(logoKananSmall, "JPEG", 174, 14, 18, 18, "kop_kanan", "FAST");
            }
        } catch (e) {}

        doc.setFont("times", "bold");
        doc.setFontSize(11.5);
        doc.setTextColor(0, 0, 0);
        doc.text(
            (kopConfig?.nama_instansi_1 || unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)").toUpperCase(),
            105,
            18.5,
            { align: "center" }
        );

        const instansi2Pdf = (kopConfig?.nama_instansi_2 || unitSppg?.nama_yayasan || "").toUpperCase();
        if (instansi2Pdf) {
            doc.setFontSize(10.5);
            doc.text(instansi2Pdf, 105, 23.5, { align: "center" });
        }

        doc.setFont("times", "normal");
        doc.setFontSize(8.5);
        doc.setTextColor(30, 41, 59);
        const alamatPdf = kopConfig?.alamat_lengkap || unitSppg?.alamat_lengkap || "";
        if (alamatPdf) {
            doc.text(alamatPdf, 105, 28, { align: "center" });
        }

        const emailStr =
            kopConfig?.email || unitSppg?.email ? `E-mail: ${kopConfig?.email || unitSppg?.email}` : "";
        if (emailStr) {
            doc.text(emailStr, 105, 32, { align: "center" });
        }

        // Garis Ganda Pembatas Kop
        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(0.6);
        doc.line(18, 36, 192, 36);
        doc.setLineWidth(0.2);
        doc.line(18, 37, 192, 37);

        // 2. Judul K U I T A N S I & Nomor
        doc.setFont("times", "bold");
        doc.setFontSize(15);
        doc.setTextColor(0, 0, 0);
        doc.text("K U I T A N S I", 105, 47, { align: "center" });

        doc.setLineWidth(0.4);
        doc.line(82, 48.5, 128, 48.5);

        doc.setFont("times", "normal");
        doc.setFontSize(10.5);
        doc.setTextColor(30, 41, 59);
        doc.text(noKwt, 105, 54, { align: "center" });

        // 3. Rincian Badan Kuitansi
        let curY = 66;
        doc.setFont("times", "normal");
        doc.setFontSize(11);
        doc.setTextColor(0, 0, 0);

        doc.text("Sudah Terima dari", 20, curY);
        doc.text(":", 58, curY);
        doc.text(`Pengawas Keuangan ${titleSppgName}`, 62, curY);

        curY += 5.5;
        doc.setFont("times", "normal");
        doc.text("ID SPPG : ", 62, curY);
        const idW = doc.getTextWidth("ID SPPG : ");
        doc.setFont("times", "bold");
        doc.text(unitSppg?.id_sppg || "-", 62 + idW, curY);

        curY += 10.5;
        doc.setFont("times", "normal");
        doc.text("Uang Sejumlah", 20, curY);
        doc.text(":", 58, curY);

        doc.setFont("times", "italic");
        doc.setFontSize(10.5);
        const terbilangText = `${angkaKeTerbilang(row.nominal || 0)} Rupiah`;
        const terbilangLines = doc.splitTextToSize(terbilangText, 122);
        const boxH = Math.max(9, terbilangLines.length * 4.8 + 4.5);

        doc.setFillColor(248, 250, 252);
        doc.setDrawColor(203, 213, 225);
        doc.setLineWidth(0.25);
        doc.roundedRect(62, curY - 5, 128, boxH, 1.5, 1.5, "FD");

        doc.setTextColor(15, 23, 42);
        doc.text(terbilangLines, 65, curY);

        curY += boxH + 4.5;
        doc.setFont("times", "bold");
        doc.setFontSize(13);
        doc.setTextColor(0, 0, 0);
        const fmtNom = new Intl.NumberFormat("id-ID").format(row.nominal || 0);
        doc.text(`Rp. ${fmtNom},-`, 62, curY);

        curY += 10.5;
        doc.setFont("times", "normal");
        doc.setFontSize(11);
        doc.text("Untuk Pembayaran", 20, curY);
        doc.text(":", 58, curY);

        const uraianParts = [];
        if (row.nama_transaksi) {
            const nm = String(row.nama_transaksi).trim();
            const isAlreadyPaymentTitle = /^(pembayaran|gaji|insentif|dana|honor)/i.test(nm);
            uraianParts.push(isAlreadyPaymentTitle ? nm : `Pembelian ${nm}`);
        }
        if (row.kategori) uraianParts.push(`- Kategori ${row.kategori}`);
        const rec =
            row._recipient_item ||
            (Array.isArray(row.snapshot_supplier?.penerima_list) &&
            row.snapshot_supplier.penerima_list.length === 1
                ? row.snapshot_supplier.penerima_list[0]
                : null);
        if (rec && rec.nama) {
            const hariKerja = Number(rec.hari_kerja) || 0;
            const detailParts = [
                rec.jabatan && rec.jabatan !== "-" ? rec.jabatan : null,
                hariKerja > 0 ? `${hariKerja} hari kerja` : null,
            ].filter(Boolean);
            uraianParts.push(`Penerima: ${rec.nama}${detailParts.length ? ` (${detailParts.join(", ")})` : ""}`);
        } else if (row.vendor && row.vendor !== "-") {
            uraianParts.push(`Penerima: ${row.vendor}`);
        }
        const ketText = uraianParts.join(" ");
        const ketLines = doc.splitTextToSize(ketText, 128);
        doc.text(ketLines, 62, curY);

        // 4. Tanda Tangan 2 Kolom
        const sigY = curY + ketLines.length * 5.2 + 16;
        const tglBayar = row.tanggal ? formatTanggalIndo(row.tanggal) : formatTanggalIndo(new Date());

        doc.setFont("times", "normal");
        doc.setFontSize(11);
        const lokasiUnit = unitSppg?.kabupaten || unitSppg?.desa || "Lokasi Unit SPPG";
        doc.text(`${lokasiUnit}, ${tglBayar}`, 152, sigY, { align: "center" });

        doc.text("Pengawas Keuangan", 58, sigY + 6, { align: "center" });
        doc.text(titleSppgName, 58, sigY + 11.5, { align: "center" });

        doc.setFont("times", "bold");
        const namaKiri = `( ${pengawasNama} )`;
        doc.text(namaKiri, 58, sigY + 42, { align: "center" });
        const namaKiriW = doc.getTextWidth(namaKiri);
        doc.setLineWidth(0.3);
        doc.line(58 - namaKiriW / 2, sigY + 43, 58 + namaKiriW / 2, sigY + 43);

        const namaDagang = row._recipient_item
            ? row._recipient_item.jabatan && row._recipient_item.jabatan !== "-"
                ? row._recipient_item.jabatan
                : ""
            : "";
        const penerimaNama = row._recipient_item
            ? row._recipient_item.nama && row._recipient_item.nama !== "-"
                ? row._recipient_item.nama
                : "Penerima"
            : row.vendor && row.vendor !== "-"
              ? row.vendor
              : "Penerima";

        doc.setFont("times", "normal");
        doc.text("Yang Menerima,", 152, sigY + 6, { align: "center" });
        if (namaDagang) {
            doc.text(namaDagang, 152, sigY + 11.5, { align: "center" });
        }

        doc.setFont("times", "bold");
        const namaKanan = `( ${penerimaNama} )`;
        doc.text(namaKanan, 152, sigY + 42, { align: "center" });
        const namaKananW = doc.getTextWidth(namaKanan);
        doc.setLineWidth(0.3);
        doc.line(152 - namaKananW / 2, sigY + 43, 152 + namaKananW / 2, sigY + 43);
    });

    const kuitansiLabel =
        kuitansiRows.length > 1
            ? trx.kategori || "Gaji Petugas"
            : kuitansiRows[0]?._recipient_item?.nama || trx.kategori || "Gaji Petugas";
    const filename = formatKeuanganExportFilename(
        "Kuitansi",
        unitSppg,
        trx.tanggal || todayIso,
        trx.tanggal || todayIso,
        "pdf",
        kuitansiLabel
    );
    doc.save(filename);
    return true;
}
