import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";
import {
    formatTanggalIndo,
    formatTanggalTanpaHari,
} from "@/Services/exportLaporanMingguanHelper";

async function loadUrlAsImage(url) {
    if (!url) return null;
    try {
        let src = url;
        let revoke = false;
        if (!(typeof url === "string" && url.startsWith("data:image/"))) {
            const res = await fetch(url, { credentials: "same-origin" });
            if (!res.ok) return null;
            const blob = await res.blob();
            src = URL.createObjectURL(blob);
            revoke = true;
        }
        try {
            const img = await new Promise((resolve, reject) => {
                const el = new Image();
                el.onload = () => resolve(el);
                el.onerror = reject;
                el.src = src;
            });
            return img;
        } finally {
            if (revoke) URL.revokeObjectURL(src);
        }
    } catch {
        return null;
    }
}

/**
 * Render HTMLImageElement ke DataURL JPEG dengan center-crop (object-fit: cover)
 * agar foto selalu memenuhi penuh kotak sel tabel tanpa distorsi.
 */
function renderCoverDataUrl(img, boxWmm, boxHmm, maxPxW = 900) {
    if (!img || !img.width || !img.height) return null;
    const targetRatio = boxWmm / Math.max(1, boxHmm);
    const imgRatio = img.width / img.height;

    let sx = 0;
    let sy = 0;
    let sw = img.width;
    let sh = img.height;

    if (imgRatio > targetRatio) {
        // Gambar lebih lebar: crop sisi kiri & kanan secara seimbang
        sw = Math.round(img.height * targetRatio);
        sx = Math.round((img.width - sw) / 2);
    } else if (imgRatio < targetRatio) {
        // Gambar lebih tinggi (portrait): crop sisi atas & bawah secara seimbang
        sh = Math.round(img.width / targetRatio);
        sy = Math.round((img.height - sh) / 2);
    }

    const canvasW = Math.min(maxPxW, Math.max(360, Math.round(boxWmm * 10)));
    const canvasH = Math.max(120, Math.round(canvasW / targetRatio));
    const canvas = document.createElement("canvas");
    canvas.width = canvasW;
    canvas.height = canvasH;

    const ctx = canvas.getContext("2d");
    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0, 0, canvasW, canvasH);
    ctx.drawImage(img, sx, sy, sw, sh, 0, 0, canvasW, canvasH);
    return canvas.toDataURL("image/jpeg", 0.86);
}

async function resolveLogoDataUrl(configuredUrl, fallbackBase64, defaultPaths = []) {
    if (!configuredUrl || defaultPaths.includes(configuredUrl)) {
        return fallbackBase64;
    }
    const img = await loadUrlAsImage(configuredUrl);
    if (!img) return fallbackBase64;
    const canvas = document.createElement("canvas");
    const scale = img.width > 400 ? 400 / img.width : 1;
    canvas.width = Math.round(img.width * scale);
    canvas.height = Math.round(img.height * scale);
    const ctx = canvas.getContext("2d");
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    return canvas.toDataURL("image/png");
}

function findPetugasNameByRoles(petugasList = [], matchers = []) {
    const list = Array.isArray(petugasList) ? petugasList : [];
    for (const matcher of matchers) {
        const found = list.find((pt) => {
            const j = String(pt?.jabatan || "").toLowerCase().trim();
            return matcher(j);
        });
        if (found?.nama) return String(found.nama).trim();
    }
    return "";
}

/**
 * Susun layout kotak foto agar memenuhi seluruh area sel kolom Dokumentasi Foto:
 * - Jika 1 foto: 1 kotak penuh (lebar penuh sel & tinggi besar)
 * - Jika genap (2,4,6,8,10): grid 2 kolom ukuran penuh
 * - Jika ganjil >1 (3,5,7,9): baris berpasangan 2 kolom + foto terakhir melebar penuh
 */
function computePhotoLayouts(photosCount, innerW) {
    if (!photosCount || photosCount <= 0) {
        return { slots: [], totalHeight: 14 };
    }

    const gapX = 2;
    const gapY = 2;
    const halfW = (innerW - gapX) / 2;

    if (photosCount === 1) {
        const singleH = 44;
        return {
            slots: [{ xOffset: 0, yOffset: 0, w: innerW, h: singleH }],
            totalHeight: singleH,
        };
    }

    const isOdd = photosCount % 2 === 1;
    const pairPhotosCount = isOdd ? photosCount - 1 : photosCount;
    const pairRows = pairPhotosCount / 2;
    const pairH = photosCount <= 4 ? 26 : photosCount <= 6 ? 24 : 22;
    const oddTailH = photosCount === 3 ? 32 : 28;

    const slots = [];
    for (let i = 0; i < pairPhotosCount; i++) {
        const col = i % 2;
        const row = Math.floor(i / 2);
        slots.push({
            xOffset: col * (halfW + gapX),
            yOffset: row * (pairH + gapY),
            w: halfW,
            h: pairH,
        });
    }

    let totalHeight =
        pairRows * pairH + Math.max(0, pairRows - 1) * gapY;

    if (isOdd) {
        const tailY = totalHeight + gapY;
        slots.push({
            xOffset: 0,
            yOffset: tailY,
            w: innerW,
            h: oddTailH,
        });
        totalHeight = tailY + oddTailH;
    }

    return { slots, totalHeight };
}

/**
 * Generate & download PDF Landscape A4 Laporan Penerimaan per Tanggal:
 * - Kertas Landscape A4 (297 x 210 mm) agar setiap isian memiliki 1 kolom tersendiri
 * - Kop resmi standar SIPEGE (Logo BGN kiri + Logo Yayasan kanan + garis ganda)
 * - Dokumentasi foto besar langsung berada di kolom baris bahan/barang (1/ganjil melebar penuh)
 * - Blok TTD 4 pihak: Pengawas Keuangan, Pengawas Gizi, Koordinator Lapangan, Kepala SPPG
 */
export async function generatePenerimaanHarianPdf({
    tanggal,
    items = [],
    unitSppg = null,
    petugasList = [],
    onProgress = null,
}) {
    return generatePenerimaanPdf({
        startDate: tanggal,
        endDate: tanggal,
        isAllTime: false,
        items,
        unitSppg,
        petugasList,
        onProgress,
    });
}

export async function generatePenerimaanPdf({
    startDate = "",
    endDate = "",
    isAllTime = false,
    items = [],
    unitSppg = null,
    petugasList = [],
    onProgress = null,
}) {
    if (!items || !items.length) {
        throw new Error("Tidak ada data penerimaan pada rentang filter yang dipilih.");
    }
    const cleanStart = String(startDate || "").substring(0, 10);
    const cleanEnd = String(endDate || "").substring(0, 10);
    const isSingleDay = Boolean(!isAllTime && cleanStart && cleanEnd && cleanStart === cleanEnd);
    const tanggal = cleanEnd || cleanStart || new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Makassar",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    }).format(new Date());

    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Laporan Penerimaan Pengadaan PDF");
    if (!confirmed) {
        return null;
    }

    const kopConfig = getActiveKopConfig(unitSppg);

    const doc = new jsPDF({
        orientation: "landscape",
        unit: "mm",
        format: "a4",
        compress: true,
    });

    const pageWidth = doc.internal.pageSize.getWidth(); // 297 mm
    const pageHeight = doc.internal.pageSize.getHeight(); // 210 mm
    const marginX = 14;
    const marginTop = 12;
    const marginBottom = 14;
    const contentW = pageWidth - marginX * 2; // 269 mm
    const maxY = pageHeight - marginBottom;

    // ─── 1. KOP DOKUMEN RESMI (CEK PRIBADI -> PUBLIK) ───────────────────────
    const kopLogos = await resolveKopLogosForExport(kopConfig, "Laporan Penerimaan Pengadaan PDF");
    const logoKiri = !kopLogos.kiri?.isBlank ? (kopLogos.kiri?.dataUrl || null) : null;
    const fmtKiri = kopLogos.kiri?.format || "PNG";
    const logoKanan = !kopLogos.kanan?.isBlank ? (kopLogos.kanan?.dataUrl || null) : null;
    const fmtKanan = kopLogos.kanan?.format || "PNG";

    const layoutLogo = kopConfig?.layout_logo || "dual";
    const showLogoKiri = layoutLogo === "dual" || layoutLogo === "kiri";
    const showLogoKanan = layoutLogo === "dual";

    let y = marginTop;

    if (showLogoKiri && logoKiri) {
        try {
            doc.addImage(logoKiri, fmtKiri, marginX + 2, y, 18.5, 18.5);
        } catch {
            // Abaikan jika gagal memuat logo kiri
        }
    }

    if (showLogoKanan && logoKanan) {
        try {
            doc.addImage(logoKanan, fmtKanan, pageWidth - marginX - 19, y + 0.5, 17, 17);
        } catch {
            // Abaikan jika gagal memuat logo kanan
        }
    }

    const textMaxW = contentW - 48;
    const centerX = pageWidth / 2;

    doc.setFont("times", "bold");
    doc.setFontSize(12.5);
    doc.setTextColor(15, 23, 42);
    const instansi1 = String(
        kopConfig?.nama_instansi_1 ||
            unitSppg?.nama ||
            "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)",
    ).toUpperCase();
    doc.text(instansi1, centerX, y + 4.5, { align: "center", maxWidth: textMaxW });

    doc.setFont("times", "bold");
    doc.setFontSize(11);
    doc.setTextColor(30, 41, 59);
    const instansi2 = String(
        kopConfig?.nama_instansi_2 ||
            unitSppg?.nama_yayasan ||
            "",
    ).toUpperCase();
    if (instansi2) {
        doc.text(instansi2, centerX, y + 9.5, { align: "center", maxWidth: textMaxW });
    }

    doc.setFont("times", "normal");
    doc.setFontSize(8.5);
    doc.setTextColor(51, 65, 85);
    const alamatKop =
        kopConfig?.alamat_lengkap ||
        unitSppg?.alamat_lengkap ||
        "";
    if (alamatKop) {
        doc.text(alamatKop, centerX, y + 14, { align: "center", maxWidth: textMaxW });
    }

    const contactParts = [];
    if (kopConfig?.email) contactParts.push(`E-mail: ${kopConfig.email}`);
    if (kopConfig?.telepon) contactParts.push(`Telp: ${kopConfig.telepon}`);
    if (kopConfig?.whatsapp && kopConfig.whatsapp !== kopConfig.telepon) {
        contactParts.push(`WA: ${kopConfig.whatsapp}`);
    }
    if (contactParts.length > 0) {
        doc.setFont("times", "italic");
        doc.setFontSize(8.2);
        doc.setTextColor(71, 85, 105);
        doc.text(contactParts.join(" | "), centerX, y + 18, {
            align: "center",
            maxWidth: textMaxW,
        });
    }

    const kopBottomY = y + 20.5;
    doc.setDrawColor(15, 23, 42);
    doc.setLineWidth(0.75);
    doc.line(marginX, kopBottomY, pageWidth - marginX, kopBottomY);
    doc.setLineWidth(0.25);
    doc.line(marginX, kopBottomY + 1.1, pageWidth - marginX, kopBottomY + 1.1);

    y = kopBottomY + 9.5;

    // ─── 2. JUDUL LAPORAN ───────────────────────────────────────────────────
    doc.setTextColor(0, 0, 0);
    doc.setFont("times", "bold");
    doc.setFontSize(11.5);
    doc.text(
        isSingleDay
            ? "LAPORAN HARIAN PENERIMAAN BAHAN BAKU & BARANG OPERASIONAL"
            : "LAPORAN PENERIMAAN BAHAN BAKU & BARANG OPERASIONAL",
        centerX,
        y,
        { align: "center" },
    );
    y += 4.8;
    doc.setFont("times", "normal");
    doc.setFontSize(9.2);
    doc.setTextColor(51, 65, 85);
    const periodeLabel = isAllTime
        ? "Periode: Semua Waktu"
        : isSingleDay
            ? `Hari / Tanggal: ${formatTanggalIndo(cleanStart)}`
            : cleanStart && cleanEnd
                ? `Periode: ${formatTanggalTanpaHari(cleanStart)} s.d. ${formatTanggalTanpaHari(cleanEnd)}`
                : `Tanggal: ${formatTanggalTanpaHari(tanggal)}`;
    doc.text(periodeLabel, centerX, y, { align: "center" });
    y += 4.5;

    const totalItems = items.length;
    const totalBahanBaku = items.filter((i) => i.kategori === "Bahan Baku").length;
    const totalOperasional = items.filter((i) => i.kategori === "Operasional").length;
    const totalWo = items.filter((i) => Boolean(i.work_order_id)).length;
    const totalPhotos = items.reduce(
        (sum, i) => sum + (i.dokumentasi_files?.length || 0),
        0,
    );

    // ─── 3. PRELOAD FOTO & HITUNG LAYOUT ADAPTIF PER BARIS ───────────────────
    const sortedItems = [...items].sort((a, b) => {
        const da = String(a.tanggal_terima || "");
        const db = String(b.tanggal_terima || "");
        if (da !== db) return da.localeCompare(db);
        const ta = String(a.waktu_terima || "");
        const tb = String(b.waktu_terima || "");
        if (ta !== tb) return ta.localeCompare(tb);
        return Number(a.id || 0) - Number(b.id || 0);
    });

    const photoColWidth = 75;
    const cellPadX = 2;
    const cellPadY = 2;
    const photoInnerW = photoColWidth - cellPadX * 2; // 71 mm

    const rowPhotosLayoutMap = [];
    let fetchedCount = 0;
    const totalToFetch = Math.max(1, totalPhotos);

    for (let i = 0; i < sortedItems.length; i++) {
        const rawPhotos = (sortedItems[i].dokumentasi_files || []).slice(0, 10);
        const loadedImgs = [];
        for (const f of rawPhotos) {
            fetchedCount++;
            if (typeof onProgress === "function") {
                onProgress({
                    current: fetchedCount,
                    total: totalToFetch,
                    label: `Memuat foto ${sortedItems[i].nama_barang} (${fetchedCount}/${totalToFetch})...`,
                });
            }
            const imgEl = await loadUrlAsImage(f.stream_url);
            if (imgEl) loadedImgs.push(imgEl);
        }

        const layout = computePhotoLayouts(loadedImgs.length, photoInnerW);
        const prepared = loadedImgs.map((imgEl, idx) => {
            const slot = layout.slots[idx];
            const dataUrl = renderCoverDataUrl(imgEl, slot.w, slot.h, 960);
            return { dataUrl, slot };
        });

        rowPhotosLayoutMap.push({
            items: prepared,
            requiredCellHeight:
                prepared.length > 0 ? cellPadY * 2 + layout.totalHeight : 14,
        });
    }

    // ─── 4. TABEL LANDSCAPE A4 (MASING-MASING ISIAN 1 KOLOM + FOTO BESAR) ────
    // Lebar total: 8+23+15+26+16+16+15+21+18+16+20+75 = 269 mm (contentW)
    const formatWaktuWita = (waktu) => {
        const raw = String(waktu || "").trim();
        if (!raw || raw === "-") return "-";
        return /wita$/i.test(raw) ? raw : `${raw} WITA`;
    };

    const tableRows = sortedItems.map((it, idx) => {
        const jumlahFmt = `${Number(it.jumlah || 0).toLocaleString("id-ID")} ${it.satuan || ""}`.trim();
        const hasPhotos = (rowPhotosLayoutMap[idx]?.items?.length || 0) > 0;
        const tglIndo = formatTanggalIndo(it.tanggal_terima || tanggal);
        return [
            String(idx + 1),
            tglIndo,
            formatWaktuWita(it.waktu_terima),
            it.nama_barang || "-",
            it.kategori || "-",
            jumlahFmt,
            it.kondisi || "-",
            it.supplier_nama || "-",
            it.penerima_nama || "-",
            it.work_order?.nomor_wo || "-",
            it.keterangan || "-",
            hasPhotos ? "" : "Belum ada foto",
        ];
    });

    autoTable(doc, {
        startY: y,
        margin: { left: marginX, right: marginX, top: marginTop, bottom: marginBottom },
        tableWidth: contentW,
        theme: "grid",
        rowPageBreak: "avoid",
        styles: {
            font: "times",
            fontSize: 8.0,
            textColor: [15, 23, 42],
            lineColor: [100, 116, 139],
            lineWidth: 0.2,
            cellPadding: { top: 2, right: 1.5, bottom: 2, left: 1.5 },
            valign: "middle",
            overflow: "linebreak",
        },
        headStyles: {
            fillColor: [236, 253, 245],
            textColor: [6, 78, 59],
            fontStyle: "bold",
            halign: "center",
            valign: "middle",
            fontSize: 7.8,
        },
        head: [[
            "No",
            "Hari / Tanggal",
            "Waktu\n(WITA)",
            "Nama Bahan /\nBarang",
            "Kategori",
            "Jumlah &\nSatuan",
            "Kondisi",
            "Supplier",
            "Penerima",
            "Work\nOrder",
            "Keterangan",
            "Dokumentasi Foto",
        ]],
        body: tableRows,
        columnStyles: {
            0: { cellWidth: 8, halign: "center" },
            1: { cellWidth: 23, halign: "center" },
            2: { cellWidth: 15, halign: "center" },
            3: { cellWidth: 26, halign: "left", fontStyle: "bold" },
            4: { cellWidth: 16, halign: "center" },
            5: { cellWidth: 16, halign: "center", fontStyle: "bold" },
            6: { cellWidth: 15, halign: "center" },
            7: { cellWidth: 21, halign: "left" },
            8: { cellWidth: 18, halign: "left" },
            9: { cellWidth: 16, halign: "center" },
            10: { cellWidth: 20, halign: "left" },
            11: { cellWidth: photoColWidth, halign: "center" },
        },
        didParseCell(data) {
            if (data.section === "body" && data.column.index === 11) {
                const info = rowPhotosLayoutMap[data.row.index];
                data.cell.styles.minCellHeight = info?.requiredCellHeight || 14;
                if (!info?.items?.length) {
                    data.cell.styles.fontStyle = "italic";
                    data.cell.styles.textColor = [100, 116, 139];
                }
            }
        },
        didDrawCell(data) {
            if (data.section !== "body" || data.column.index !== 11) return;
            const info = rowPhotosLayoutMap[data.row.index];
            const photos = info?.items || [];
            if (!photos.length) return;

            const cellX = data.cell.x + cellPadX;
            const cellY = data.cell.y + cellPadY;

            for (let pIdx = 0; pIdx < photos.length; pIdx++) {
                const { dataUrl, slot } = photos[pIdx];
                if (!dataUrl || !slot) continue;
                const xPos = cellX + slot.xOffset;
                const yPos = cellY + slot.yOffset;

                try {
                    doc.addImage(dataUrl, "JPEG", xPos, yPos, slot.w, slot.h);
                    doc.setDrawColor(148, 163, 184);
                    doc.setLineWidth(0.2);
                    doc.rect(xPos, yPos, slot.w, slot.h);

                    // Badge nomor kecil di pojok kiri bawah foto
                    doc.setFillColor(15, 23, 42);
                    doc.rect(xPos, yPos + slot.h - 4.2, 8.5, 4.2, "F");
                    doc.setFont("times", "bold");
                    doc.setFontSize(6.5);
                    doc.setTextColor(255, 255, 255);
                    doc.text(`#${pIdx + 1}`, xPos + 4.25, yPos + slot.h - 1.3, {
                        align: "center",
                    });
                    doc.setTextColor(15, 23, 42);
                } catch {
                    // Lewati foto yang gagal digambar
                }
            }
        },
    });

    y = doc.lastAutoTable.finalY + 6;

    // ─── 5. KESIMPULAN / RINGKASAN PENERIMAAN BARANG (DI AKHIR TABEL) ───────
    if (y + 20 > maxY) {
        doc.addPage("a4", "landscape");
        y = marginTop + 2;
    }

    doc.setFont("times", "bold");
    doc.setFontSize(9.5);
    doc.setTextColor(15, 23, 42);
    doc.text("Kesimpulan Penerimaan Barang:", marginX, y);
    y += 2.5;

    autoTable(doc, {
        startY: y,
        margin: { left: marginX, right: marginX, top: marginTop, bottom: marginBottom },
        tableWidth: contentW,
        theme: "grid",
        rowPageBreak: "avoid",
        styles: {
            font: "times",
            fontSize: 8.4,
            textColor: [15, 23, 42],
            lineColor: [100, 116, 139],
            lineWidth: 0.2,
            cellPadding: { top: 1.5, right: 2, bottom: 1.5, left: 2 },
            halign: "center",
            valign: "middle",
        },
        headStyles: {
            fillColor: [241, 245, 249],
            textColor: [15, 23, 42],
            fontStyle: "bold",
            fontSize: 8.2,
        },
        head: [[
            "Total Barang Masuk",
            "Bahan Baku",
            "Operasional",
            "Terkait Work Order",
            "Total Dokumentasi Foto",
        ]],
        body: [[
            `${totalItems} Item`,
            `${totalBahanBaku} Item`,
            `${totalOperasional} Item`,
            `${totalWo} Item`,
            `${totalPhotos} Foto`,
        ]],
    });

    y = doc.lastAutoTable.finalY + 6.5;

    // ─── 6. BLOK TANDA TANGAN 4 PIHAK RESMI ─────────────────────────────────
    // Pengawas Keuangan, Pengawas Gizi, Koordinator Lapangan, dan Kepala SPPG
    const signBlockHeight = 36;
    if (y + signBlockHeight > maxY) {
        doc.addPage("a4", "landscape");
        y = marginTop + 2;
    }

    const kotaLokasi =
        kopConfig?.kabupaten || unitSppg?.kabupaten || unitSppg?.kecamatan || "-";

    const namaPengawasKeu = findPetugasNameByRoles(petugasList, [
        (j) => j === "pengawas keuangan" || j.includes("pengawas keuangan"),
    ]);
    const namaPengawasGizi = findPetugasNameByRoles(petugasList, [
        (j) => j === "pengawas gizi" || j.includes("pengawas gizi"),
    ]);
    const namaKoorLap = findPetugasNameByRoles(petugasList, [
        (j) => j === "koordinator lapangan" || j.includes("koordinator lapangan"),
        (j) => j === "asisten lapangan" || j.includes("asisten lapangan"),
        (j) => j === "koordinator",
    ]);
    const namaKepalaSppg =
        findPetugasNameByRoles(petugasList, [
            (j) => j === "kepala sppg" || j.includes("kepala sppg"),
        ]) ||
        unitSppg?.nama_kepala_sppg ||
        unitSppg?.kepala_sppg ||
        "";

    const signers = [
        { role: "Pengawas Keuangan,", name: namaPengawasKeu },
        { role: "Pengawas Gizi,", name: namaPengawasGizi },
        { role: "Koordinator Lapangan,", name: namaKoorLap },
        { role: "Kepala SPPG,", name: namaKepalaSppg },
    ];

    const colSignW = contentW / 4; // 67.25 mm
    const roleY = y + 8.5;
    const signNameY = y + 27.5;

    doc.setFont("times", "normal");
    doc.setFontSize(8.8);
    doc.setTextColor(15, 23, 42);

    const lastColCenterX = marginX + colSignW * 3 + colSignW / 2;
    doc.text(`${kotaLokasi}, ${formatTanggalTanpaHari(tanggal)}`, lastColCenterX, y, {
        align: "center",
    });
    doc.text("Mengetahui,", lastColCenterX, y + 4.2, { align: "center" });

    signers.forEach((s, idx) => {
        const cx = marginX + colSignW * idx + colSignW / 2;
        doc.setFont("times", "normal");
        doc.setFontSize(8.8);
        doc.text(s.role, cx, roleY, { align: "center" });

        const displayStr = s.name
            ? `( ${s.name} )`
            : "( ............................................ )";
        doc.setFont("times", "bold");
        doc.setFontSize(8.5);
        const wrappedName = doc.splitTextToSize(displayStr, colSignW - 4);
        doc.text(wrappedName, cx, signNameY, { align: "center" });
    });

    const formatTanggalDDMMYYYY = (dateStr) => {
        const parts = String(dateStr || "").substring(0, 10).split("-");
        if (parts.length !== 3) return String(dateStr || "");
        const [yyyy, mm, dd] = parts;
        return `${dd.padStart(2, "0")}-${mm.padStart(2, "0")}-${yyyy}`;
    };
    const formattedDateDDMMYYYY = formatTanggalDDMMYYYY(tanggal);
    const rangeTag = isAllTime
        ? "Semua Waktu"
        : isSingleDay
            ? formatTanggalDDMMYYYY(cleanStart)
            : (cleanStart && cleanEnd)
                ? `${formatTanggalDDMMYYYY(cleanStart)} sd ${formatTanggalDDMMYYYY(cleanEnd)}`
                : formattedDateDDMMYYYY;

    // ─── 6. FOOTER NOMOR HALAMAN ─────────────────────────────────────────────
    const totalPages = doc.getNumberOfPages();
    for (let p = 1; p <= totalPages; p++) {
        doc.setPage(p);
        doc.setFont("times", "italic");
        doc.setFontSize(7.8);
        doc.setTextColor(100, 116, 139);
        doc.text(
            `${instansi1} • Laporan Penerimaan Pengadaan (${rangeTag})`,
            marginX,
            pageHeight - 7,
        );
        doc.text(
            `Halaman ${p} dari ${totalPages}`,
            pageWidth - marginX,
            pageHeight - 7,
            { align: "right" },
        );
    }

    const fileName = `Laporan Penerimaan Pengadaan ${rangeTag}.pdf`;
    doc.save(fileName);
    return fileName;
}
