import ExcelJS from "exceljs";
import jsPDF from "jspdf";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";
import { formatSppgTitleCase } from "@/Services/keuanganBuktiConfig";
import {
    appendWorkOrderToExcelSheet,
    appendWorkOrderToPdfDoc,
    expandWorkOrderPerMenu,
} from "@/Services/exportDocHelper";

function normalizeDaftarMenuDateKey(rawDate) {
    const s = String(rawDate || "").trim();
    if (!s) return "9999-99-99";
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
    const d = new Date(s);
    if (!isNaN(d.getTime())) {
        return new Intl.DateTimeFormat("en-CA", {
            timeZone: "Asia/Makassar",
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
        }).format(d);
    }
    return s.substring(0, 10);
}

function formatDaftarMenuSheetName(menu, idx, usedNames) {
    const dateKey = normalizeDaftarMenuDateKey(menu?.tanggal || menu?.tanggal_distribusi);
    let base = `Menu ${idx + 1}`;
    if (dateKey !== "9999-99-99") {
        const parts = dateKey.split("-");
        if (parts.length === 3) {
            base = `${parts[2]}-${parts[1]}-${parts[0]}`;
        }
    }
    if (menu?._menu_variant_label) {
        const suffixLabel = ` (${menu._menu_variant_label})`;
        base = `${base.slice(0, 31 - suffixLabel.length)}${suffixLabel}`;
    }

    let candidate = base;
    let counter = 2;
    while (usedNames.has(candidate)) {
        const suffix = ` (${counter++})`;
        candidate = `${base.slice(0, 31 - suffix.length)}${suffix}`;
    }
    usedNames.add(candidate);
    return candidate;
}

function sortMenusByDate(menuList) {
    return [...(menuList || [])].sort((a, b) => {
        const da = normalizeDaftarMenuDateKey(a?.tanggal || a?.tanggal_distribusi);
        const db = normalizeDaftarMenuDateKey(b?.tanggal || b?.tanggal_distribusi);
        if (da !== db) return da.localeCompare(db);
        return Number(a?.id || 0) - Number(b?.id || 0);
    });
}

function formatDdMmYyyy(dateStr) {
    const key = normalizeDaftarMenuDateKey(dateStr);
    if (!key || key === "9999-99-99") return "";
    const parts = key.split("-");
    return parts.length === 3 ? `${parts[2]}-${parts[1]}-${parts[0]}` : "";
}

function buildDaftarMenuFileBase(sortedMenus, periodInfo, activeKop) {
    const rawSppg =
        periodInfo?.sppgName ||
        periodInfo?.unitSppg?.nama ||
        activeKop?.nama_instansi_1 ||
        activeKop?.nama_unit ||
        "SPPG";
    const safeSppg = formatSppgTitleCase(String(rawSppg).replace(/[\\/:*?"<>|]/g, " ").replace(/\s+/g, " ").trim() || "SPPG");

    const todayStr = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Makassar",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    }).format(new Date());

    const startD = formatDdMmYyyy(periodInfo?.startDate);
    const endD = formatDdMmYyyy(periodInfo?.endDate);
    let dateSuffix = "";
    if (!periodInfo?.isAllTime && startD && endD) {
        dateSuffix = startD === endD ? startD : `${startD} sd ${endD}`;
    } else if (sortedMenus.length > 0) {
        const firstD = formatDdMmYyyy(sortedMenus[0]?.tanggal || sortedMenus[0]?.tanggal_distribusi);
        const lastD = formatDdMmYyyy(sortedMenus[sortedMenus.length - 1]?.tanggal || sortedMenus[sortedMenus.length - 1]?.tanggal_distribusi);
        if (firstD && lastD) {
            dateSuffix = firstD === lastD ? firstD : `${firstD} sd ${lastD}`;
        }
    }
    if (!dateSuffix) {
        dateSuffix = formatDdMmYyyy(todayStr);
    }
    return `Daftar Menu MBG ${safeSppg} ${dateSuffix}`;
}

/**
 * Export gabungan Daftar Menu Gizi ke Excel (.xlsx):
 * - 1 workbook berisi 1 sheet per menu (rincian lengkap Work Order per baris, tidak dipisah-pisah).
 */
export async function exportDaftarMenuTableExcel(menuList, periodInfo = {}) {
    if (!Array.isArray(menuList) || menuList.length === 0) {
        return false;
    }
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Export Daftar Menu Gizi Excel");
    if (!confirmed) return false;

    const sortedMenus = sortMenusByDate(menuList);
    const activeKop = getActiveKopConfig(periodInfo.unitSppg || sortedMenus[0]?.unit_sppg || null);
    const fileBase = buildDaftarMenuFileBase(sortedMenus, periodInfo, activeKop);

    const workbook = new ExcelJS.Workbook();
    workbook.creator = "SIPEGE SPPG";
    workbook.created = new Date();

    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await resolveKopLogosForExport(activeKop, "Export Daftar Menu Gizi Excel");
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
    } catch (e) {
        console.warn("Gagal memuat logo ke Excel:", e);
    }

    const expandedMenus = sortedMenus.flatMap((m) => expandWorkOrderPerMenu(m));
    const usedSheetNames = new Set();
    expandedMenus.forEach((menu, idx) => {
        const sheetName = formatDaftarMenuSheetName(menu, idx, usedSheetNames);
        const sheet = workbook.addWorksheet(sheetName, {
            views: [{ showGridLines: true }],
        });
        appendWorkOrderToExcelSheet(workbook, sheet, menu, logoBgnId, logoYayasanId, {
            pejabatSppg: periodInfo.pejabatSppg || null,
        });
    });

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `${fileBase}.xlsx`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    return true;
}

/**
 * Export gabungan Daftar Menu Gizi ke PDF (.pdf) Landscape A4:
 * - Menggabungkan seluruh dokumen rinci detail tiap baris menu dalam 1 PDF.
 */
export async function exportDaftarMenuTablePdf(menuList, periodInfo = {}) {
    if (!Array.isArray(menuList) || menuList.length === 0) {
        return false;
    }
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Export Daftar Menu Gizi PDF");
    if (!confirmed) return false;

    const sortedMenus = sortMenusByDate(menuList);
    const activeKop = getActiveKopConfig(periodInfo.unitSppg || sortedMenus[0]?.unit_sppg || null);
    const kopLogos = await resolveKopLogosForExport(activeKop, "Export Daftar Menu Gizi PDF");
    const fileBase = buildDaftarMenuFileBase(sortedMenus, periodInfo, activeKop);

    const doc = new jsPDF({
        orientation: "landscape",
        unit: "mm",
        format: "a4",
        compress: true,
    });

    const expandedMenus = sortedMenus.flatMap((m) => expandWorkOrderPerMenu(m));
    expandedMenus.forEach((menu, idx) => {
        appendWorkOrderToPdfDoc(doc, menu, kopLogos, idx === 0, {
            pejabatSppg: periodInfo.pejabatSppg || null,
        });
    });

    doc.save(`${fileBase}.pdf`);
    return true;
}
