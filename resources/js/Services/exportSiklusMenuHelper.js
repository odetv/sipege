import ExcelJS from "exceljs";
import { applyKopSurat, colToLetter } from "@/Services/exportPetugasHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";

const DAYS_INDO = ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"];
const MONTHS_SHORT = [
    "Jan", "Feb", "Mar", "Apr", "Mei", "Jun",
    "Jul", "Agu", "Sep", "Okt", "Nov", "Des"
];
const MONTHS_FULL = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember"
];

const borderThin = {
    top: { style: "thin", color: { argb: "FFCBD5E1" } },
    left: { style: "thin", color: { argb: "FFCBD5E1" } },
    bottom: { style: "thin", color: { argb: "FFCBD5E1" } },
    right: { style: "thin", color: { argb: "FFCBD5E1" } },
};

export function formatHeaderDateIndo(dateStr) {
    if (!dateStr) return "-";
    try {
        const d = new Date(dateStr.length <= 10 ? dateStr + "T00:00:00" : dateStr);
        if (isNaN(d.getTime())) return String(dateStr);
        const dayName = DAYS_INDO[d.getDay()];
        const day = d.getDate();
        const month = MONTHS_SHORT[d.getMonth()];
        const year = d.getFullYear();
        return `${dayName}, ${day} ${month} ${year}`;
    } catch {
        return String(dateStr);
    }
}

export function formatLongDateIndo(dateStr) {
    if (!dateStr) return "-";
    try {
        const d = new Date(dateStr.length <= 10 ? dateStr + "T00:00:00" : dateStr);
        if (isNaN(d.getTime())) return String(dateStr);
        const dayName = DAYS_INDO[d.getDay()];
        const day = d.getDate();
        const month = MONTHS_FULL[d.getMonth()];
        const year = d.getFullYear();
        return `${dayName}, ${day} ${month} ${year}`;
    } catch {
        return String(dateStr);
    }
}

/**
 * Ekstraksi komponen menu dan alergi dari Work Order
 */
function extractMenuCycleData(wo) {
    if (!wo) {
        return {
            namaMenu: "-",
            karbohidrat: "-",
            proteinHewani: "-",
            proteinNabati: "-",
            seratSayur: "-",
            buah: "-",
            susu: "-",
            alergiNasi: "-",
            alergiHewani: "-",
            extraAlergi: {},
        };
    }

    const namaMenu = wo.nama_menu || wo.namaMenu || "-";
    const karbohidrat = wo.sub_menu_1 || (wo.sub_menus && wo.sub_menus[0]) || "-";
    const proteinHewani = wo.sub_menu_2 || (wo.sub_menus && wo.sub_menus[1]) || "-";
    const proteinNabati = wo.sub_menu_3 || (wo.sub_menus && wo.sub_menus[2]) || "-";
    const seratSayur = wo.sub_menu_4 || (wo.sub_menus && wo.sub_menus[3]) || "-";
    const buah = wo.sub_menu_5 || (wo.sub_menus && wo.sub_menus[4]) || "-";

    // Susu
    let susu = "-";
    if (wo.sub_menu_6 && typeof wo.sub_menu_6 === "string" && wo.sub_menu_6.trim() && wo.sub_menu_6 !== "-") {
        susu = wo.sub_menu_6.trim();
    } else if (wo.items && Array.isArray(wo.items)) {
        const susuItem = wo.items.find((it) => {
            const n = (it.nama_bahan || it.nama || it.nama_po || "").toLowerCase();
            return n.includes("susu") && it.tipe_porsi !== "alergi";
        });
        if (susuItem) {
            susu = susuItem.nama_bahan || susuItem.nama || "Susu";
        }
    }

    // Alergi
    let alergiNasi = "-";
    let alergiHewani = "-";
    const extraAlergi = {};

    const rawAlergi = wo.sub_menu_alergi;
    if (rawAlergi) {
        if (typeof rawAlergi === "object" && !Array.isArray(rawAlergi)) {
            // sub_menu_1 (Karbohidrat / Nasi)
            if (Array.isArray(rawAlergi.sub_menu_1) && rawAlergi.sub_menu_1.length > 0) {
                const names = rawAlergi.sub_menu_1
                    .map((a) => a.menu_pengganti || a.nama || a.nama_menu)
                    .filter((v) => v && v !== "-");
                if (names.length > 0) alergiNasi = names.join(" / ");
            }
            // sub_menu_2 (Protein Hewani: Ayam / Telur / Ikan)
            if (Array.isArray(rawAlergi.sub_menu_2) && rawAlergi.sub_menu_2.length > 0) {
                const names = rawAlergi.sub_menu_2
                    .map((a) => a.menu_pengganti || a.nama || a.nama_menu)
                    .filter((v) => v && v !== "-");
                if (names.length > 0) alergiHewani = names.join(" / ");
            }
            // Keys lain
            Object.keys(rawAlergi).forEach((k) => {
                if (
                    k !== "sub_menu_1" &&
                    k !== "sub_menu_2" &&
                    Array.isArray(rawAlergi[k]) &&
                    rawAlergi[k].length > 0
                ) {
                    const names = rawAlergi[k]
                        .map((a) => a.menu_pengganti || a.nama || a.nama_menu)
                        .filter((v) => v && v !== "-");
                    if (names.length > 0) {
                        const label =
                            rawAlergi[k][0]?.jenis_alergi ||
                            `Alergi ${k.replace("_", " ")}`;
                        extraAlergi[label] = names.join(" / ");
                    }
                }
            });
        } else if (Array.isArray(rawAlergi)) {
            rawAlergi.forEach((al) => {
                const jenis = (al.jenis_alergi || al.alergen || "").toLowerCase();
                const replacement = al.menu_pengganti || al.nama || al.nama_menu;
                if (!replacement || replacement === "-") return;

                if (
                    al.sub_menu_key === "sub_menu_1" ||
                    jenis.includes("nasi") ||
                    jenis.includes("beras")
                ) {
                    alergiNasi =
                        alergiNasi === "-" ? replacement : `${alergiNasi} / ${replacement}`;
                } else if (
                    al.sub_menu_key === "sub_menu_2" ||
                    jenis.includes("ayam") ||
                    jenis.includes("telur") ||
                    jenis.includes("ikan") ||
                    jenis.includes("daging")
                ) {
                    alergiHewani =
                        alergiHewani === "-" ? replacement : `${alergiHewani} / ${replacement}`;
                } else {
                    const label = al.jenis_alergi || "Alergi Khusus";
                    extraAlergi[label] = extraAlergi[label]
                        ? `${extraAlergi[label]} / ${replacement}`
                        : replacement;
                }
            });
        }
    }

    return {
        namaMenu,
        karbohidrat,
        proteinHewani,
        proteinNabati,
        seratSayur,
        buah,
        susu,
        alergiNasi,
        alergiHewani,
        extraAlergi,
    };
}

/**
 * Render 1 sheet tabel siklus menu
 */
function renderCycleSheet(workbook, sheetName, dates, workOrdersMap, options = {}) {
    const {
        unitSppg,
        periodeTitle = "SIKLUS MENU MAKAN BERGIZI GRATIS (MBG)",
        subtitle = "",
        pejabatSppg = {},
        logoBgnId,
        logoYayasanId,
    } = options;

    const sheet = workbook.addWorksheet(sheetName, {
        views: [{ showGridLines: true }],
        pageSetup: {
            orientation: "landscape",
            paperSize: 9, // A4
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
        },
    });

    const maxCols = Math.max(dates.length + 1, 6);
    const lastColLetter = colToLetter(maxCols);

    // Columns configuration
    const colDefs = [{ width: 30 }]; // Col 1: Kategori / Kebutuhan
    dates.forEach(() => {
        colDefs.push({ width: 28 }); // Date columns
    });
    // Padding if less than 6 columns
    while (colDefs.length < maxCols) {
        colDefs.push({ width: 20 });
    }
    sheet.columns = colDefs;

    // Apply Kop Surat Resmi SPPG
    applyKopSurat(sheet, maxCols, logoBgnId, logoYayasanId, unitSppg);

    // Row 5: Spacing
    sheet.getRow(5).height = 10;

    // Row 6: Title
    sheet.mergeCells(`A6:${lastColLetter}6`);
    const titleCell = sheet.getCell("A6");
    titleCell.value = periodeTitle;
    titleCell.font = { name: "Arial", size: 13, bold: true, color: { argb: "FF1E3A5F" } };
    titleCell.alignment = { horizontal: "center", vertical: "middle" };
    sheet.getRow(6).height = 24;

    // Row 7: Subtitle
    sheet.mergeCells(`A7:${lastColLetter}7`);
    const subCell = sheet.getCell("A7");
    subCell.value = subtitle;
    subCell.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF475569" } };
    subCell.alignment = { horizontal: "center", vertical: "middle" };
    sheet.getRow(7).height = 18;

    // Row 8: Spacing
    sheet.getRow(8).height = 12;

    // Row 9: Table Header
    const headerRow = sheet.getRow(9);
    headerRow.height = 28;
    headerRow.getCell(1).value = "Kategori / Kebutuhan";
    headerRow.getCell(1).font = { name: "Arial", size: 10.5, bold: true, color: { argb: "FFFFFFFF" } };
    headerRow.getCell(1).fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF23496D" } };
    headerRow.getCell(1).alignment = { horizontal: "center", vertical: "middle" };
    headerRow.getCell(1).border = borderThin;

    dates.forEach((dateStr, idx) => {
        const colIdx = idx + 2;
        const cell = headerRow.getCell(colIdx);
        cell.value = formatHeaderDateIndo(dateStr);
        cell.font = { name: "Arial", size: 10.5, bold: true, color: { argb: "FFFFFFFF" } };
        cell.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF23496D" } };
        cell.alignment = { horizontal: "center", vertical: "middle", wrapText: true };
        cell.border = borderThin;
    });

    // Extract data for each date
    const dayDataList = dates.map((d) => {
        const wo = (workOrdersMap[d] && workOrdersMap[d][0]) || null;
        return extractMenuCycleData(wo);
    });

    // Check if any extra alergi exists across dayDataList
    const allExtraAlergiKeys = new Set();
    dayDataList.forEach((dd) => {
        Object.keys(dd.extraAlergi || {}).forEach((k) => allExtraAlergiKeys.add(k));
    });

    let currentRowIdx = 10;

    // Row 10: "Nama Menu" (Background Abu-abu medium / taupe)
    const rowNamaMenu = sheet.getRow(currentRowIdx);
    rowNamaMenu.height = 26;
    rowNamaMenu.getCell(1).value = "Nama Menu";
    rowNamaMenu.getCell(1).font = { name: "Arial", size: 10, bold: true, color: { argb: "FF000000" } };
    rowNamaMenu.getCell(1).fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FFA8A29E" } };
    rowNamaMenu.getCell(1).alignment = { horizontal: "left", vertical: "middle", indent: 1 };
    rowNamaMenu.getCell(1).border = borderThin;

    dayDataList.forEach((dd, idx) => {
        const colIdx = idx + 2;
        const cell = rowNamaMenu.getCell(colIdx);
        cell.value = dd.namaMenu;
        cell.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF000000" } };
        cell.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FFA8A29E" } };
        cell.alignment = { horizontal: "center", vertical: "middle", wrapText: true };
        cell.border = borderThin;
    });
    currentRowIdx++;

    // Standard Category Rows definition (sesuai contoh gambar)
    const standardCategories = [
        { label: "Karbohidrat", key: "karbohidrat" },
        { label: "Protein Hewani", key: "proteinHewani" },
        { label: "Protein Nabati", key: "proteinNabati" },
        { label: "Serat / Sayur", key: "seratSayur" },
        { label: "Buah", key: "buah" },
        { label: "Susu", key: "susu" },
        { label: "Alergi Nasi", key: "alergiNasi" },
        { label: "Alergi Ayam/Telur/Ikan Pindang", key: "alergiHewani" },
    ];

    standardCategories.forEach((cat) => {
        const row = sheet.getRow(currentRowIdx);
        row.height = 24;

        // Col 1: Label (Warna Biru Bold)
        const cellLabel = row.getCell(1);
        cellLabel.value = cat.label;
        cellLabel.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF1D4ED8" } };
        cellLabel.alignment = { horizontal: "left", vertical: "middle", indent: 1 };
        cellLabel.border = borderThin;

        // Col 2..N: Values
        dayDataList.forEach((dd, idx) => {
            const colIdx = idx + 2;
            const cellVal = row.getCell(colIdx);
            cellVal.value = dd[cat.key] || "-";
            cellVal.font = { name: "Arial", size: 10, color: { argb: "FF1E293B" } };
            cellVal.alignment = { horizontal: "center", vertical: "middle", wrapText: true };
            cellVal.border = borderThin;
        });

        currentRowIdx++;
    });

    // Extra Alergi Rows if present
    allExtraAlergiKeys.forEach((extraKey) => {
        const row = sheet.getRow(currentRowIdx);
        row.height = 24;

        const cellLabel = row.getCell(1);
        cellLabel.value = extraKey;
        cellLabel.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF1D4ED8" } };
        cellLabel.alignment = { horizontal: "left", vertical: "middle", indent: 1 };
        cellLabel.border = borderThin;

        dayDataList.forEach((dd, idx) => {
            const colIdx = idx + 2;
            const cellVal = row.getCell(colIdx);
            cellVal.value = dd.extraAlergi[extraKey] || "-";
            cellVal.font = { name: "Arial", size: 10, color: { argb: "FF1E293B" } };
            cellVal.alignment = { horizontal: "center", vertical: "middle", wrapText: true };
            cellVal.border = borderThin;
        });

        currentRowIdx++;
    });

    // Spacing before signatures
    currentRowIdx += 2;

    // Date line above signatures (Sisi Kanan)
    const todayFormatted = new Date().toLocaleDateString("id-ID", {
        timeZone: "Asia/Makassar",
        day: "numeric",
        month: "long",
        year: "numeric",
    });
    const kota = pejabatSppg?.kota || unitSppg?.kabupaten || unitSppg?.kecamatan || "-";
    const tglCetak = pejabatSppg?.tanggal_cetak || todayFormatted;
    const dateLineRow = sheet.getRow(currentRowIdx);
    dateLineRow.height = 18;

    const rightStartCol = Math.max(3, maxCols - 2);
    sheet.mergeCells(
        `${colToLetter(rightStartCol)}${currentRowIdx}:${lastColLetter}${currentRowIdx}`
    );
    const dateCell = sheet.getCell(`${colToLetter(rightStartCol)}${currentRowIdx}`);
    dateCell.value = `${kota}, ${tglCetak}`;
    dateCell.font = { name: "Arial", size: 9.5, italic: true };
    dateCell.alignment = { horizontal: "center", vertical: "middle" };

    currentRowIdx++;

    // Jabatan Row
    const jabRow = sheet.getRow(currentRowIdx);
    jabRow.height = 18;

    // Kiri: Tim / Pengawas Gizi SPPG (Cols 1 to 2)
    const jabatanKiri = pejabatSppg?.jabatan_kiri || "Tim / Pengawas Gizi SPPG";
    sheet.mergeCells(`A${currentRowIdx}:B${currentRowIdx}`);
    const jabKiri = sheet.getCell(`A${currentRowIdx}`);
    jabKiri.value = jabatanKiri;
    jabKiri.font = { name: "Arial", size: 9.5, bold: true };
    jabKiri.alignment = { horizontal: "center", vertical: "middle" };

    // Kanan: Kepala SPPG
    const jabatanKanan = pejabatSppg?.jabatan_kanan || "Kepala SPPG";
    sheet.mergeCells(
        `${colToLetter(rightStartCol)}${currentRowIdx}:${lastColLetter}${currentRowIdx}`
    );
    const jabKanan = sheet.getCell(`${colToLetter(rightStartCol)}${currentRowIdx}`);
    jabKanan.value = jabatanKanan;
    jabKanan.font = { name: "Arial", size: 9.5, bold: true };
    jabKanan.alignment = { horizontal: "center", vertical: "middle" };

    // Space for TTD
    currentRowIdx += 4;
    const nameRow = sheet.getRow(currentRowIdx);
    nameRow.height = 18;

    // Nama Kiri
    const namaKiriVal =
        pejabatSppg?.nama_kiri ||
        pejabatSppg?.pengawas_gizi ||
        pejabatSppg?.ahli_gizi ||
        "";
    sheet.mergeCells(`A${currentRowIdx}:B${currentRowIdx}`);
    const nameKiri = sheet.getCell(`A${currentRowIdx}`);
    nameKiri.value = namaKiriVal
        ? `( ${namaKiriVal} )`
        : "( .................................................... )";
    nameKiri.font = { name: "Arial", size: 9.5, bold: true };
    nameKiri.alignment = { horizontal: "center", vertical: "middle" };

    // Nama Kanan
    const namaKananVal =
        pejabatSppg?.nama_kanan ||
        pejabatSppg?.kepala_sppg ||
        unitSppg?.nama_kepala ||
        "";
    sheet.mergeCells(
        `${colToLetter(rightStartCol)}${currentRowIdx}:${lastColLetter}${currentRowIdx}`
    );
    const nameKanan = sheet.getCell(`${colToLetter(rightStartCol)}${currentRowIdx}`);
    nameKanan.value = namaKananVal
        ? `( ${namaKananVal} )`
        : "( .................................................... )";
    nameKanan.font = { name: "Arial", size: 9.5, bold: true };
    nameKanan.alignment = { horizontal: "center", vertical: "middle" };
}

/**
 * Main Export Function: Export Siklus Menu ke Format Excel (.xlsx)
 */
export async function exportSiklusMenuExcel({
    unitSppg = null,
    periode = null,
    workOrdersList = [],
    selectedDates = null, // array of YYYY-MM-DD
    title = "JADWAL SIKLUS MENU MAKAN BERGIZI GRATIS (MBG)",
    subtitle = "",
    pejabatSppg = {},
    customFilename = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Jadwal Siklus Menu Excel");
    if (!confirmed) return false;

    const workbook = new ExcelJS.Workbook();
    workbook.creator = unitSppg?.nama ? `SIPEGE - ${unitSppg.nama}` : "SIPEGE SPPG";
    workbook.created = new Date();

    // Embed Logos (cek Pribadi -> Publik)
    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await resolveKopLogosForExport(unitSppg);
        if (kopLogos.kiri?.rawBase64) {
            logoBgnId = workbook.addImage({
                base64: kopLogos.kiri.rawBase64,
                extension: kopLogos.kiri.extension || "png",
            });
        }
        if (kopLogos.kanan?.rawBase64) {
            logoYayasanId = workbook.addImage({
                base64: kopLogos.kanan.rawBase64,
                extension: kopLogos.kanan.extension || "png",
            });
        }
    } catch {
        // Fallback jika logo gagal decode
    }

    // Build workOrdersMap dictionary
    const workOrdersMap = {};
    (workOrdersList || []).forEach((wo) => {
        if (!wo || !wo.tanggal_distribusi) return;
        const dStr =
            typeof wo.tanggal_distribusi === "string"
                ? wo.tanggal_distribusi.substring(0, 10)
                : new Date(wo.tanggal_distribusi).toISOString().substring(0, 10);
        if (!workOrdersMap[dStr]) workOrdersMap[dStr] = [];
        workOrdersMap[dStr].push(wo);
    });

    // Tentukan tanggal-tanggal yang akan diekspor
    let datesToExport = [];
    if (Array.isArray(selectedDates) && selectedDates.length > 0) {
        datesToExport = [...selectedDates].sort();
    } else if (periode && periode.tanggal_mulai && periode.tanggal_selesai) {
        // Ambil hari-hari dalam periode yang ada menu atau hari kerja
        const start = new Date(periode.tanggal_mulai.substring(0, 10) + "T00:00:00");
        const end = new Date(periode.tanggal_selesai.substring(0, 10) + "T00:00:00");
        const cur = new Date(start);
        while (cur <= end) {
            const y = cur.getFullYear();
            const m = String(cur.getMonth() + 1).padStart(2, "0");
            const d = String(cur.getDate()).padStart(2, "0");
            const dStr = `${y}-${m}-${d}`;
            const dayOfWeek = cur.getDay(); // 0 is Sunday, 6 is Saturday
            // Include if has menu or is weekday (Senin - Jumat)
            if (workOrdersMap[dStr] || (dayOfWeek >= 1 && dayOfWeek <= 5)) {
                datesToExport.push(dStr);
            }
            cur.setDate(cur.getDate() + 1);
        }
    } else {
        // Fallback: seluruh tanggal yang ada WorkOrder-nya
        datesToExport = Object.keys(workOrdersMap).sort();
    }

    if (datesToExport.length === 0) {
        throw new Error("Tidak ada data tanggal atau jadwal menu yang dapat diekspor.");
    }

    // Jika lebih dari 7 hari, kelompokkan per minggu (5 hari kerja per minggu)
    const weeks = [];
    let currentWeek = [];
    datesToExport.forEach((dStr) => {
        const d = new Date(dStr + "T00:00:00");
        const dayOfWeek = d.getDay(); // 1 = Senin, 5 = Jumat
        // Jika kembali ke hari Senin dan currentWeek sudah terisi, buat minggu baru
        if (dayOfWeek === 1 && currentWeek.length > 0) {
            weeks.push(currentWeek);
            currentWeek = [];
        }
        currentWeek.push(dStr);
        // Jika hari Jumat atau sudah 5 hari, bisa potong jadi 1 minggu
        if (currentWeek.length >= 5 || dayOfWeek === 5) {
            weeks.push(currentWeek);
            currentWeek = [];
        }
    });
    if (currentWeek.length > 0) {
        weeks.push(currentWeek);
    }

    const defaultSubtitle =
        subtitle ||
        (periode
            ? `Periode ${periode.nomor_periode} (${formatHeaderDateIndo(datesToExport[0])} s.d. ${formatHeaderDateIndo(datesToExport[datesToExport.length - 1])})`
            : `Siklus Menu: ${formatHeaderDateIndo(datesToExport[0])} s.d. ${formatHeaderDateIndo(datesToExport[datesToExport.length - 1])}`);

    // Jika hanya 1 minggu (<= 7 hari) atau user secara spesifik memilih rentang tertentu
    if (weeks.length <= 1 || (selectedDates && selectedDates.length <= 7)) {
        renderCycleSheet(workbook, "Siklus Menu", datesToExport, workOrdersMap, {
            unitSppg,
            periodeTitle: title,
            subtitle: defaultSubtitle,
            pejabatSppg,
            logoBgnId,
            logoYayasanId,
        });
    } else {
        // Multi-week export: buat sheet untuk masing-masing minggu agar pas di landscape
        weeks.forEach((wkDates, wkIdx) => {
            const wkNum = wkIdx + 1;
            const wkSubtitle = `Minggu ${wkNum} (${formatHeaderDateIndo(wkDates[0])} s.d. ${formatHeaderDateIndo(wkDates[wkDates.length - 1])})`;
            renderCycleSheet(workbook, `Minggu ${wkNum}`, wkDates, workOrdersMap, {
                unitSppg,
                periodeTitle: title,
                subtitle: `${defaultSubtitle} • ${wkSubtitle}`,
                pejabatSppg,
                logoBgnId,
                logoYayasanId,
            });
        });

        // Tambahkan juga sheet gabungan lengkap
        renderCycleSheet(workbook, "Siklus Lengkap", datesToExport, workOrdersMap, {
            unitSppg,
            periodeTitle: title,
            subtitle: defaultSubtitle,
            pejabatSppg,
            logoBgnId,
            logoYayasanId,
        });
    }

    // Trigger Download
    const filename =
        customFilename ||
        `Siklus_Menu_MBG_${(datesToExport[0] || "periode").replace(/-/g, "")}_sd_${(datesToExport[datesToExport.length - 1] || "").replace(/-/g, "")}.xlsx`;

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
}
