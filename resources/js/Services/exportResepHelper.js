import ExcelJS from "exceljs";
import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";

function formatNumberId(val, decimals = 1) {
    const n = Number(val || 0);
    if (!Number.isFinite(n)) return "0";
    return n.toLocaleString("id-ID", {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    });
}

function getResepItems(resep) {
    const items = resep?.data_resep?.items;
    return Array.isArray(items) ? items : [];
}

function getResepNutrition(resep) {
    const dr = resep?.data_resep || {};
    const pk = dr.total_nutrisi_pk || { energi: 0, protein: 0, lemak: 0, karbohidrat: 0 };
    const pb = dr.total_nutrisi_pb || { energi: 0, protein: 0, lemak: 0, karbohidrat: 0 };
    return { pk, pb };
}

function formatResepTipe(tipe) {
    return tipe === "paket_menu" ? "Paket Menu" : "Sub Menu";
}

function formatBahanSummary(items) {
    if (!items.length) return "-";
    return items
        .map((it, i) => {
            const nama = it.nama_bahan || it.nama || "-";
            const gPk = Number(it.gram_pk ?? it.gramasi_pk ?? 0);
            const gPb = Number(it.gram_pb ?? it.gramasi_pb ?? 0);
            return `${i + 1}. ${nama} (PK: ${gPk}g | PB: ${gPb}g)`;
        })
        .join("\n");
}

/**
 * Export Bank Resep Makanan ke Excel (.xlsx) dalam 1 sheet & 1 tabel lengkap dengan Kop SPPG resmi.
 */
export async function exportResepMakananExcel(resepList = [], unitSppg = null) {
    if (!Array.isArray(resepList) || resepList.length === 0) {
        return false;
    }
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Export Resep Makanan Excel");
    if (!confirmed) return false;

    const activeKop = getActiveKopConfig(unitSppg);
    const instansi1 = (
        activeKop?.nama_instansi_1 ||
        activeKop?.nama_unit ||
        unitSppg?.nama ||
        "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)"
    ).toUpperCase();
    const instansi2 = (activeKop?.nama_instansi_2 || unitSppg?.nama_yayasan || "").toUpperCase();
    const alamatKop = activeKop?.alamat_lengkap || unitSppg?.alamat_lengkap || "";
    const emailKop = activeKop?.email ? `E-mail: ${activeKop.email}` : "";

    const todayDdMmYyyy = new Intl.DateTimeFormat("en-GB", {
        timeZone: "Asia/Makassar",
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
    }).format(new Date()).replace(/\//g, "-");
    const safeSppg = String(unitSppg?.nama || activeKop?.nama_instansi_1 || "SPPG")
        .replace(/[\\/:*?"<>|]/g, " ")
        .replace(/\s+/g, " ")
        .trim() || "SPPG";

    const workbook = new ExcelJS.Workbook();
    workbook.creator = "SIPEGE SPPG";
    workbook.created = new Date();

    const borderThin = {
        top: { style: "thin", color: { argb: "FFCBD5E1" } },
        bottom: { style: "thin", color: { argb: "FFCBD5E1" } },
        left: { style: "thin", color: { argb: "FFCBD5E1" } },
        right: { style: "thin", color: { argb: "FFCBD5E1" } },
    };

    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await resolveKopLogosForExport(activeKop, "Export Resep Makanan Excel");
        if (kopLogos.kiri?.rawBase64 && !kopLogos.kiri?.isBlank) {
            logoBgnId = workbook.addImage({
                base64: kopLogos.kiri.rawBase64,
                extension: kopLogos.kiri.extension || "png",
            });
        }
        if (kopLogos.kanan?.rawBase64 && !kopLogos.kanan?.isBlank) {
            logoYayasanId = workbook.addImage({
                base64: kopLogos.kanan.rawBase64,
                extension: kopLogos.kanan.extension || "png",
            });
        }
    } catch {
        // Abaikan jika logo gagal dimuat
    }

    const sheet = workbook.addWorksheet("Bank Resep Makanan", { views: [{ showGridLines: true }] });
    sheet.columns = [
        { width: 6 },
        { width: 28 },
        { width: 14 },
        { width: 22 },
        { width: 48 },
        { width: 18 },
        { width: 16 },
        { width: 16 },
        { width: 18 },
        { width: 14 },
    ];

    const r1 = sheet.addRow([instansi1]);
    sheet.mergeCells(`A${r1.number}:J${r1.number}`);
    r1.getCell(1).font = { name: "Arial", size: 13, bold: true };
    r1.getCell(1).alignment = { horizontal: "center", vertical: "middle" };
    r1.height = 24;

    const r2 = sheet.addRow([instansi2]);
    sheet.mergeCells(`A${r2.number}:J${r2.number}`);
    r2.getCell(1).font = { name: "Arial", size: 12, bold: true };
    r2.getCell(1).alignment = { horizontal: "center", vertical: "middle" };
    r2.height = instansi2 ? 18 : 6;

    const r3 = sheet.addRow([alamatKop]);
    sheet.mergeCells(`A${r3.number}:J${r3.number}`);
    r3.getCell(1).font = { name: "Arial", size: 9 };
    r3.getCell(1).alignment = { horizontal: "center", vertical: "middle" };
    r3.height = alamatKop ? 15 : 6;

    const r4 = sheet.addRow([emailKop]);
    sheet.mergeCells(`A${r4.number}:J${r4.number}`);
    r4.getCell(1).font = { name: "Arial", size: 9, italic: true };
    r4.getCell(1).alignment = { horizontal: "center", vertical: "middle" };
    r4.height = 15;
    for (let c = 1; c <= 10; c++) {
        r4.getCell(c).border = { bottom: { style: "medium", color: { argb: "FF000000" } } };
    }

    if (logoBgnId !== null) {
        sheet.addImage(logoBgnId, {
            tl: { nativeCol: 0, nativeColOff: 12 * 9525, nativeRow: 0, nativeRowOff: 4 * 9525 },
            ext: { width: 52, height: 52 },
        });
    }
    if (logoYayasanId !== null) {
        sheet.addImage(logoYayasanId, {
            tl: { nativeCol: 9, nativeColOff: 20 * 9525, nativeRow: 0, nativeRowOff: 4 * 9525 },
            ext: { width: 52, height: 52 },
        });
    }

    sheet.addRow([]);

    const b1 = sheet.addRow([`REKAPITULASI BANK RESEP SUB MENU & PAKET GIZI (${resepList.length} RESEP)`]);
    sheet.mergeCells(`A${b1.number}:J${b1.number}`);
    b1.getCell(1).font = { name: "Arial", size: 11.5, bold: true, color: { argb: "FFFFFFFF" } };
    b1.getCell(1).fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF047857" } };
    b1.getCell(1).alignment = { horizontal: "center", vertical: "middle" };
    b1.height = 24;

    sheet.addRow([]);

    const h1 = sheet.addRow([
        "No",
        "Nama Resep",
        "Tipe",
        "Kategori / Asal Menu",
        "Daftar Bahan & Gramasi (PK / PB)",
        "Energi PK / PB (kkal)",
        "Protein PK / PB (g)",
        "Lemak PK / PB (g)",
        "Karbohidrat PK / PB (g)",
        "Jumlah Bahan",
    ]);
    h1.height = 26;
    h1.font = { bold: true };
    h1.eachCell((cell) => {
        cell.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FFF1F5F9" } };
        cell.border = borderThin;
        cell.alignment = { horizontal: "center", vertical: "middle", wrapText: true };
    });

    resepList.forEach((r, idx) => {
        const items = getResepItems(r);
        const { pk, pb } = getResepNutrition(r);
        const bahanStr = formatBahanSummary(items);
        const row = sheet.addRow([
            idx + 1,
            r.nama_resep || "-",
            formatResepTipe(r.tipe),
            r.kategori || r.data_resep?.asal_menu || "-",
            bahanStr,
            `${formatNumberId(pk.energi)} / ${formatNumberId(pb.energi)}`,
            `${formatNumberId(pk.protein)} / ${formatNumberId(pb.protein)}`,
            `${formatNumberId(pk.lemak)} / ${formatNumberId(pb.lemak)}`,
            `${formatNumberId(pk.karbohidrat)} / ${formatNumberId(pb.karbohidrat)}`,
            items.length,
        ]);
        row.getCell(1).alignment = { horizontal: "center", vertical: "middle" };
        row.getCell(2).font = { bold: true };
        row.getCell(2).alignment = { vertical: "middle", wrapText: true };
        row.getCell(3).alignment = { horizontal: "center", vertical: "middle" };
        row.getCell(4).alignment = { vertical: "middle", wrapText: true };
        row.getCell(5).alignment = { vertical: "top", wrapText: true };
        [6, 7, 8, 9].forEach((c) => {
            row.getCell(c).alignment = { horizontal: "center", vertical: "middle" };
        });
        row.getCell(10).alignment = { horizontal: "center", vertical: "middle" };
        row.height = Math.max(22, bahanStr.split("\n").length * 14.5);
        row.eachCell((cell) => {
            cell.border = borderThin;
        });
    });

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `Resep Makanan ${safeSppg} ${todayDdMmYyyy}.xlsx`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    return true;
}

/**
 * Export Bank Resep Makanan ke PDF (.pdf) Landscape A4 dalam 1 tabel lengkap dengan Kop SPPG resmi.
 */
export async function exportResepMakananPdf(resepList = [], unitSppg = null) {
    if (!Array.isArray(resepList) || resepList.length === 0) {
        return false;
    }
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Export Resep Makanan PDF");
    if (!confirmed) return false;

    const activeKop = getActiveKopConfig(unitSppg);
    const instansi1 = (
        activeKop?.nama_instansi_1 ||
        activeKop?.nama_unit ||
        unitSppg?.nama ||
        "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)"
    ).toUpperCase();
    const instansi2 = (activeKop?.nama_instansi_2 || unitSppg?.nama_yayasan || "").toUpperCase();
    const alamatKop = activeKop?.alamat_lengkap || unitSppg?.alamat_lengkap || "";
    const emailKop = activeKop?.email ? `E-mail: ${activeKop.email}` : "";

    const todayDdMmYyyy = new Intl.DateTimeFormat("en-GB", {
        timeZone: "Asia/Makassar",
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
    }).format(new Date()).replace(/\//g, "-");
    const safeSppg = String(unitSppg?.nama || activeKop?.nama_instansi_1 || "SPPG")
        .replace(/[\\/:*?"<>|]/g, " ")
        .replace(/\s+/g, " ")
        .trim() || "SPPG";

    const kopLogos = await resolveKopLogosForExport(activeKop, "Export Resep Makanan PDF");

    const doc = new jsPDF({ orientation: "landscape", unit: "mm", format: "a4", compress: true });
    const pageWidth = doc.internal.pageSize.getWidth();
    const pageHeight = doc.internal.pageSize.getHeight();

    function drawKop(topY = 7) {
        if (kopLogos.kiri?.dataUrl && !kopLogos.kiri?.isBlank) {
            try {
                doc.addImage(kopLogos.kiri.dataUrl, kopLogos.kiri.format || "PNG", 20, topY, 16, 16, "kop_kiri", "FAST");
            } catch {}
        }

        doc.setFont("helvetica", "bold");
        doc.setFontSize(11);
        doc.setTextColor(0, 0, 0);
        doc.text(instansi1, 148.5, topY + 4, { align: "center" });

        doc.setFontSize(9.5);
        if (instansi2) {
            doc.text(instansi2, 148.5, topY + 8.5, { align: "center" });
        }

        doc.setFont("helvetica", "normal");
        doc.setFontSize(7.5);
        if (alamatKop) {
            doc.text(alamatKop, 148.5, topY + 12.5, { align: "center" });
        }
        if (emailKop) {
            doc.text(emailKop, 148.5, topY + 16, { align: "center" });
        }

        if (kopLogos.kanan?.dataUrl && !kopLogos.kanan?.isBlank) {
            try {
                doc.addImage(kopLogos.kanan.dataUrl, kopLogos.kanan.format || "PNG", 261, topY, 16, 16, "kop_kanan", "FAST");
            } catch {}
        }

        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(0.6);
        doc.line(10, topY + 18, 287, topY + 18);
        doc.setLineWidth(0.2);
        doc.line(10, topY + 19, 287, topY + 19);
        return topY + 21;
    }

    const y = drawKop(7);
    doc.setFillColor(4, 120, 87);
    doc.rect(10, y, pageWidth - 20, 8.5, "F");
    doc.setFont("helvetica", "bold");
    doc.setFontSize(9.5);
    doc.setTextColor(255, 255, 255);
    doc.text(`REKAPITULASI BANK RESEP SUB MENU & PAKET GIZI (${resepList.length} RESEP)`, pageWidth / 2, y + 5.6, {
        align: "center",
    });

    const summaryRows = resepList.map((r, idx) => {
        const items = getResepItems(r);
        const { pk, pb } = getResepNutrition(r);
        return [
            String(idx + 1),
            r.nama_resep || "-",
            formatResepTipe(r.tipe),
            r.kategori || r.data_resep?.asal_menu || "-",
            formatBahanSummary(items),
            `${formatNumberId(pk.energi)} / ${formatNumberId(pb.energi)}`,
            `${formatNumberId(pk.protein)} / ${formatNumberId(pb.protein)}`,
            `${formatNumberId(pk.lemak)} / ${formatNumberId(pb.lemak)}`,
            `${formatNumberId(pk.karbohidrat)} / ${formatNumberId(pb.karbohidrat)}`,
            String(items.length),
        ];
    });

    autoTable(doc, {
        startY: y + 11,
        margin: { left: 10, right: 10, bottom: 14 },
        head: [
            [
                "No",
                "Nama Resep",
                "Tipe",
                "Kategori / Asal Menu",
                "Daftar Bahan & Gramasi (PK / PB)",
                "Energi PK/PB",
                "Protein PK/PB",
                "Lemak PK/PB",
                "Karbo PK/PB",
                "Jml Bahan",
            ],
        ],
        body: summaryRows,
        theme: "grid",
        styles: {
            font: "helvetica",
            fontSize: 6.5,
            cellPadding: 1.4,
            lineColor: [203, 213, 225],
            lineWidth: 0.15,
            valign: "top",
        },
        headStyles: {
            fillColor: [241, 245, 249],
            textColor: [15, 23, 42],
            fontStyle: "bold",
            halign: "center",
            valign: "middle",
        },
        columnStyles: {
            0: { halign: "center", cellWidth: 8 },
            1: { cellWidth: 34, fontStyle: "bold" },
            2: { halign: "center", cellWidth: 18 },
            3: { cellWidth: 26 },
            4: { cellWidth: 91 },
            5: { halign: "center", cellWidth: 22 },
            6: { halign: "center", cellWidth: 21 },
            7: { halign: "center", cellWidth: 21 },
            8: { halign: "center", cellWidth: 21 },
            9: { halign: "center", cellWidth: 15 },
        },
    });

    const totalPages = doc.getNumberOfPages();
    for (let p = 1; p <= totalPages; p++) {
        doc.setPage(p);
        doc.setFont("helvetica", "italic");
        doc.setFontSize(7);
        doc.setTextColor(100, 116, 139);
        doc.text(`${instansi1} • Export Bank Resep Makanan`, 10, pageHeight - 6);
        doc.text(`Halaman ${p} dari ${totalPages}`, pageWidth - 10, pageHeight - 6, { align: "right" });
    }

    doc.save(`Resep Makanan ${safeSppg} ${todayDdMmYyyy}.pdf`);
    return true;
}
