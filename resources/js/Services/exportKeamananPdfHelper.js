import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";
import {
    formatTanggalIndo,
    formatTanggalTanpaHari,
} from "@/Services/exportLaporanMingguanHelper";

const FIXED_24_INTERVALS = [
    { jam: "06.00 - 07.00 WITA", hour: 6, is_next_day: false },
    { jam: "07.00 - 08.00 WITA", hour: 7, is_next_day: false },
    { jam: "08.00 - 09.00 WITA", hour: 8, is_next_day: false },
    { jam: "09.00 - 10.00 WITA", hour: 9, is_next_day: false },
    { jam: "10.00 - 11.00 WITA", hour: 10, is_next_day: false },
    { jam: "11.00 - 12.00 WITA", hour: 11, is_next_day: false },
    { jam: "12.00 - 13.00 WITA", hour: 12, is_next_day: false },
    { jam: "13.00 - 14.00 WITA", hour: 13, is_next_day: false },
    { jam: "14.00 - 15.00 WITA", hour: 14, is_next_day: false },
    { jam: "15.00 - 16.00 WITA", hour: 15, is_next_day: false },
    { jam: "16.00 - 17.00 WITA", hour: 16, is_next_day: false },
    { jam: "17.00 - 18.00 WITA", hour: 17, is_next_day: false },
    { jam: "18.00 - 19.00 WITA", hour: 18, is_next_day: false },
    { jam: "19.00 - 20.00 WITA", hour: 19, is_next_day: false },
    { jam: "20.00 - 21.00 WITA", hour: 20, is_next_day: false },
    { jam: "21.00 - 22.00 WITA", hour: 21, is_next_day: false },
    { jam: "22.00 - 23.00 WITA", hour: 22, is_next_day: false },
    { jam: "23.00 - 00.00 WITA", hour: 23, is_next_day: false },
    { jam: "00.00 - 01.00 WITA", hour: 0, is_next_day: true },
    { jam: "01.00 - 02.00 WITA", hour: 1, is_next_day: true },
    { jam: "02.00 - 03.00 WITA", hour: 2, is_next_day: true },
    { jam: "03.00 - 04.00 WITA", hour: 3, is_next_day: true },
    { jam: "04.00 - 05.00 WITA", hour: 4, is_next_day: true },
    { jam: "05.00 - 06.00 WITA", hour: 5, is_next_day: true },
];

export function normalizeDetailsTo24Hours(existingDetails = []) {
    const detailsGrouped = {};
    (existingDetails || []).forEach((d) => {
        if (!d?.jam) return;
        const key = String(d.jam).trim();
        const groupKey = `${d.is_next_day ? "next_" : "cur_"}${key}`;
        if (!detailsGrouped[groupKey]) detailsGrouped[groupKey] = [];
        detailsGrouped[groupKey].push(d);
        if (!detailsGrouped[key]) detailsGrouped[key] = [];
        detailsGrouped[key].push(d);
    });

    return FIXED_24_INTERVALS.map((intObj) => {
        const intervalStr = intObj.jam;
        const hourPrefix = String(intObj.hour).padStart(2, "0");
        const legacyFormat = `${hourPrefix}:00`;
        const groupKey = `${intObj.is_next_day ? "next_" : "cur_"}${intervalStr}`;
        const legacyGroupKey = `${intObj.is_next_day ? "next_" : "cur_"}${legacyFormat}`;

        const list =
            detailsGrouped[groupKey] ||
            detailsGrouped[legacyGroupKey] ||
            detailsGrouped[intervalStr] ||
            detailsGrouped[legacyFormat] ||
            [];

        const filteredList = list.filter((item) => {
            if (typeof item.is_next_day !== "undefined") {
                return Boolean(item.is_next_day) === intObj.is_next_day;
            }
            return true;
        });

        const activeList = [...(filteredList.length > 0 ? filteredList : list)];
        activeList.sort(
            (a, b) =>
                (a.waktu_cek || "").localeCompare(b.waktu_cek || "") ||
                Number(a.id || 0) - Number(b.id || 0),
        );

        const reports = activeList.map((item) => {
            const isRep = Boolean(
                item.waktu_cek ||
                    item.data_pengecekan ||
                    item.latitude ||
                    (item.petugas_id && item.uraian_kejadian),
            );
            return {
                id: item.id || null,
                jam: intervalStr,
                is_next_day: intObj.is_next_day,
                hour: intObj.hour,
                is_reported: isRep,
                waktu_cek: item.waktu_cek || "",
                petugas_id: item.petugas_id || null,
                petugas_nama: item.petugas_nama || item.petugas?.nama || "",
                tipe_laporan: item.tipe_laporan || (item.is_klarifikasi ? "klarifikasi" : null),
                kategori_label: item.kategori_label || null,
                is_klarifikasi: Boolean(item.is_klarifikasi),
                klarifikasi_alasan: item.klarifikasi_alasan || "",
                waktu_klarifikasi_label: item.waktu_klarifikasi_label || "",
                kondisi: item.kondisi || (isRep ? "Aman" : ""),
                uraian_kejadian: item.uraian_kejadian || "",
                data_pengecekan: item.data_pengecekan || null,
                latitude: item.latitude ? Number(item.latitude) : null,
                longitude: item.longitude ? Number(item.longitude) : null,
                lokasi_nama: item.lokasi_nama || "Pos Penjagaan SPPG",
                foto_uuid: item.foto_uuid || null,
                foto_url: item.foto_url || null,
                mutasi_tanggal: item.mutasi_tanggal || null,
            };
        });

        const isReported = reports.length > 0;
        const hasRegularReport = reports.some(
            (r) => !r.is_klarifikasi && r.tipe_laporan !== "klarifikasi",
        );
        const isKlarifikasiOnly = isReported && !hasRegularReport;
        const primary = reports[reports.length - 1] || null;

        return {
            jam: intervalStr,
            is_next_day: intObj.is_next_day,
            hour: intObj.hour,
            is_reported: isReported,
            has_regular_report: hasRegularReport,
            is_klarifikasi_only: isKlarifikasiOnly,
            report_count: reports.length,
            reports,
            id: primary?.id || null,
            waktu_cek: primary?.waktu_cek || "",
            petugas_id: primary?.petugas_id || null,
            petugas_nama: primary?.petugas_nama || "",
            tipe_laporan: primary?.tipe_laporan || null,
            kategori_label: primary?.kategori_label || null,
            is_klarifikasi: Boolean(primary?.is_klarifikasi),
            klarifikasi_alasan: primary?.klarifikasi_alasan || "",
            waktu_klarifikasi_label: primary?.waktu_klarifikasi_label || "",
            kondisi: reports.some((r) => r.kondisi === "Tidak Aman")
                ? "Tidak Aman"
                : primary?.kondisi || (isReported ? "Aman" : ""),
            uraian_kejadian: primary?.uraian_kejadian || "",
            data_pengecekan: primary?.data_pengecekan || null,
            latitude: primary?.latitude || null,
            longitude: primary?.longitude || null,
            lokasi_nama: primary?.lokasi_nama || "Pos Penjagaan SPPG",
            foto_uuid: primary?.foto_uuid || null,
            foto_url: primary?.foto_url || null,
            mutasi_tanggal: primary?.mutasi_tanggal || null,
        };
    });
}

function resolveNextDateStr(baseDateStr) {
    const iso = String(baseDateStr || "").slice(0, 10);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return "";
    const [yy, mm, dd] = iso.split("-").map(Number);
    const dt = new Date(Date.UTC(yy, mm - 1, dd + 1));
    return dt.toISOString().slice(0, 10);
}

function formatDDMMYYYY(val) {
    const parts = String(val || "").substring(0, 10).split("-");
    if (parts.length === 3 && parts[0].length === 4) {
        return `${parts[2].padStart(2, "0")}-${parts[1].padStart(2, "0")}-${parts[0]}`;
    }
    return "";
}

function formatWaktuWita(val) {
    if (!val) return "-";
    const clean = String(val).replace(/\s*WITA/gi, "").trim();
    return clean ? `${clean} WITA` : "-";
}

function cleanTextForPdf(val) {
    if (val === null || val === undefined) return "";
    return String(val)
        .replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE00}-\u{FE0F}]/gu, "")
        .replace(/\s+/g, " ")
        .trim();
}

function cleanMultilineTextForPdf(val) {
    if (val === null || val === undefined) return "";
    return String(val)
        .replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE00}-\u{FE0F}]/gu, "")
        .split(/\r?\n/)
        .map((line) => line.replace(/[ \t]+/g, " ").trim())
        .filter(Boolean)
        .join("\n");
}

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
 * Render HTMLImageElement ke DataURL JPEG dengan object-fit contain agar
 * seluruh isi foto termasuk timemark waktu/tanggal/alamat tetap utuh 100%.
 */
function renderContainJpegDataUrl(img, maxWmm, maxHmm, maxPx = 960) {
    if (!img || !img.width || !img.height) return null;

    const boxRatio = maxWmm / Math.max(1, maxHmm);
    const imgRatio = img.width / Math.max(1, img.height);

    let drawWmm = maxWmm;
    let drawHmm = maxHmm;
    if (imgRatio > boxRatio) {
        drawHmm = maxWmm / imgRatio;
    } else {
        drawWmm = maxHmm * imgRatio;
    }

    const scale = Math.min(1, maxPx / Math.max(img.width, img.height));
    const canvasW = Math.max(120, Math.round(img.width * scale));
    const canvasH = Math.max(90, Math.round(img.height * scale));
    const canvas = document.createElement("canvas");
    canvas.width = canvasW;
    canvas.height = canvasH;

    const ctx = canvas.getContext("2d");
    if (!ctx) return null;
    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0, 0, canvasW, canvasH);
    ctx.drawImage(img, 0, 0, canvasW, canvasH);

    return {
        dataUrl: canvas.toDataURL("image/jpeg", 0.86),
        drawWmm,
        drawHmm,
    };
}

function computePhotoSlots(photosCount, innerW) {
    if (!photosCount || photosCount <= 0) {
        return { slots: [], totalHeight: 10 };
    }

    const gapY = 2.5;
    // Gunakan ukuran seragam seperti foto tunggal (tinggi 34mm, lebar penuh innerW).
    // Untuk >= 5 foto dalam satu sel, sesuaikan tinggi sedikit agar tetap muat 1 halaman A4 landscape.
    const itemH = photosCount <= 4 ? 34 : Math.max(24, Math.floor((156 - gapY * (photosCount - 1)) / photosCount));
    const slots = [];

    for (let i = 0; i < photosCount; i++) {
        slots.push({
            xOffset: 0,
            yOffset: i * (itemH + gapY),
            w: innerW,
            h: itemH,
        });
    }

    const totalHeight = photosCount * itemH + Math.max(0, photosCount - 1) * gapY;
    return { slots, totalHeight };
}

function buildChecklistNarrativeLines(item) {
    const lines = [];
    const dp = item?.data_pengecekan;

    if (dp && typeof dp === "object") {
        const lk = Array.isArray(dp.lingkungan_kerja) ? dp.lingkungan_kerja : [];
        const unsafeAreas = lk.filter((a) => a.status === "Tidak Aman");
        if (lk.length > 0) {
            if (unsafeAreas.length === 0) {
                lines.push(`Lingkungan Kerja: ${lk.length}/${lk.length} Area Aman`);
            } else {
                const details = unsafeAreas
                    .map((a) => `${a.label}${a.uraian ? ` (${cleanTextForPdf(a.uraian)})` : ""}`)
                    .join("; ");
                lines.push(
                    `Lingkungan Kerja: ${unsafeAreas.length}/${lk.length} Area Tidak Aman -> ${details}`,
                );
            }
        }

        const pu = Array.isArray(dp.pengecekan_umum) ? dp.pengecekan_umum : [];
        const puCatatan = [];
        for (const u of pu) {
            const st = String(u.status || "");
            const ur = cleanTextForPdf(u.uraian || u.catatan || "");
            if (u.key === "relawan" && st === "Ada") {
                const who = u.petugas_nama
                    ? `${u.petugas_nama}${u.petugas_jabatan ? ` (${u.petugas_jabatan})` : ""}`
                    : "";
                puCatatan.push(`${u.label}: Ada${who ? ` - ${who}` : ""}${ur ? ` (${ur})` : ""}`);
            } else if ((u.key === "kunjungan_tamu" || u.key === "kedatangan_supplier") && st === "Ada") {
                puCatatan.push(`${u.label}: Ada${ur ? ` (${ur})` : ""}`);
            } else if (st === "Tidak Aman" || st === "Bermasalah") {
                puCatatan.push(`${u.label}: ${st}${ur ? ` (${ur})` : ""}`);
            }
        }
        if (puCatatan.length > 0) {
            lines.push(`Pengecekan Umum: ${puCatatan.join(" | ")}`);
        } else if (pu.length > 0) {
            lines.push(`Pengecekan Umum: ${pu.length}/${pu.length} Item Kondusif`);
        }

        if (dp.catatan_tambahan) {
            lines.push(`Catatan: ${cleanMultilineTextForPdf(dp.catatan_tambahan)}`);
        }
    }

    const uraian = cleanMultilineTextForPdf(item?.uraian_kejadian || "");
    if (uraian) {
        if (!dp || uraian.indexOf("Lingkungan") === -1) {
            lines.push(dp ? `Uraian: ${uraian}` : uraian);
        }
    } else if (item?.is_reported && lines.length === 0) {
        lines.push("Situasi aman terkendali, area steril dan terpantau normal.");
    }

    return lines;
}

function getCurrentWitaEpochMsPdf() {
    try {
        const parts = new Intl.DateTimeFormat("en-CA", {
            timeZone: "Asia/Makassar",
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit",
            hour12: false,
        }).formatToParts(new Date());
        const get = (t) => Number(parts.find((p) => p.type === t)?.value || 0);
        return Date.UTC(
            get("year"),
            get("month") - 1,
            get("day"),
            get("hour") % 24,
            get("minute"),
            get("second"),
        );
    } catch {
        return Date.now() + 8 * 3600 * 1000;
    }
}

function isDaySlotPastPdf(day, slot, nowWitaMs) {
    const baseIso = String(day?.tanggal || "").slice(0, 10);
    const nextIso = String(day?.hariKedua || resolveNextDateStr(baseIso)).slice(0, 10);
    const dateIso = slot?.is_next_day ? nextIso : baseIso;
    const hourNum =
        typeof slot?.hour === "number"
            ? slot.hour
            : parseInt(String(slot?.jam || "").slice(0, 2), 10);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(dateIso) || !Number.isFinite(hourNum)) {
        return false;
    }
    const [y, m, d] = dateIso.split("-").map(Number);
    const slotEndUtc = Date.UTC(y, m - 1, d, hourNum, 0, 0) + 3600 * 1000;
    return nowWitaMs >= slotEndUtc;
}

function formatJamPdfLabel(val) {
    const num = Number(val || 0);
    if (!Number.isFinite(num)) return "0";
    if (Number.isInteger(num)) return String(num);
    return String(Number(num.toFixed(1))).replace(".", ",");
}

function buildPetugasRosterForPdf(petugasKeamanan, daysList) {
    const roster = [];
    const seenKeys = new Set();

    const pushOfficer = (idVal, namaVal) => {
        const cleanNama = cleanTextForPdf(namaVal);
        if (!cleanNama) return;
        const nameKey = `name:${cleanNama.toLowerCase()}`;
        const idNum = idVal ? Number(idVal) : null;
        const idKey = idNum ? `id:${idNum}` : null;
        if (seenKeys.has(nameKey) || (idKey && seenKeys.has(idKey))) return;
        seenKeys.add(nameKey);
        if (idKey) seenKeys.add(idKey);
        roster.push({ id: idNum, nama: cleanNama });
    };

    for (const p of petugasKeamanan || []) {
        pushOfficer(p?.id, p?.nama);
    }

    if (roster.length === 0) {
        for (const day of daysList || []) {
            for (const d of day.details24Jam || []) {
                const reps = Array.isArray(d.reports) && d.reports.length > 0 ? d.reports : [d];
                for (const r of reps) pushOfficer(r?.petugas_id, r?.petugas_nama);
            }
            for (const st of day.serahTerimas || []) pushOfficer(st?.petugas_id, st?.petugas_nama);
            for (const iz of day.izins || []) pushOfficer(iz?.petugas_id, iz?.petugas_nama);
        }
    }

    return roster;
}

function summarizeDayStats(day, petugasRoster = [], nowWitaMs = getCurrentWitaEpochMsPdf()) {
    const details = day.details24Jam || [];
    const slotHasRegular = (d) =>
        Boolean(d.has_regular_report ?? (d.is_reported && !d.is_klarifikasi && d.tipe_laporan !== "klarifikasi"));
    const totalReported = details.filter((d) => slotHasRegular(d)).length;
    let totalTerlewat = 0;
    let totalDiklarifikasi = 0;
    let totalSisaBelum = 0;
    for (const d of details) {
        if (slotHasRegular(d)) continue;
        if (isDaySlotPastPdf(day, d, nowWitaMs)) {
            totalTerlewat++;
            if (d.is_klarifikasi_only || d.is_klarifikasi || d.tipe_laporan === "klarifikasi") {
                totalDiklarifikasi++;
            }
        } else {
            totalSisaBelum++;
        }
    }
    const totalBelum = Math.max(0, 24 - totalReported);

    const totalReportsCount = details.reduce((sum, d) => {
        if (!d.is_reported) return sum;
        return sum + (Array.isArray(d.reports) && d.reports.length > 0 ? d.reports.length : 1);
    }, 0);
    const totalAman = details.reduce((sum, d) => {
        if (!d.is_reported) return sum;
        const reps = Array.isArray(d.reports) && d.reports.length > 0 ? d.reports : [d];
        return sum + reps.filter((r) => r.kondisi !== "Tidak Aman").length;
    }, 0);
    const totalInsiden = details.reduce((sum, d) => {
        if (!d.is_reported) return sum;
        const reps = Array.isArray(d.reports) && d.reports.length > 0 ? d.reports : [d];
        return sum + reps.filter((r) => r.kondisi === "Tidak Aman").length;
    }, 0);
    const stCount = (day.serahTerimas || []).length;
    const izCount = (day.izins || []).length;

    const jumlahPetugas = Math.max(1, petugasRoster.length);
    const targetJamPerOrang =
        24 % jumlahPetugas === 0 ? 24 / jumlahPetugas : Number((24 / jumlahPetugas).toFixed(1));

    const petugasKerjaStats = petugasRoster.map((pet) => {
        const petId = pet.id ? Number(pet.id) : null;
        const petNamaLower = pet.nama.toLowerCase();
        let jamSudah = 0;
        let sisaSesiSiklus = 0;

        for (const slot of details) {
            const reps =
                Array.isArray(slot.reports) && slot.reports.length > 0
                    ? slot.reports
                    : slot.is_reported
                      ? [slot]
                      : [];

            const worked = reps.some((r) => {
                const repId = r?.petugas_id ? Number(r.petugas_id) : null;
                const repNama = cleanTextForPdf(r?.petugas_nama).toLowerCase();
                const matchesPet =
                    (petId && repId && repId === petId) ||
                    (repNama && repNama === petNamaLower);
                if (!matchesPet) return false;
                if (r?.is_klarifikasi || r?.tipe_laporan === "klarifikasi") {
                    return false;
                }
                if (r?.tipe_laporan === "serah_terima") {
                    return String(r?.kategori_label || "").toLowerCase().includes("masuk jaga");
                }
                return true;
            });

            if (worked) {
                jamSudah++;
            } else if (!isDaySlotPastPdf(day, slot, nowWitaMs)) {
                sisaSesiSiklus++;
            }
        }

        const jamBelum = Math.max(0, Number((targetJamPerOrang - jamSudah).toFixed(1)));
        const jamTerlewat = Math.max(0, Number((jamBelum - sisaSesiSiklus).toFixed(1)));
        return {
            id: pet.id,
            nama: pet.nama,
            targetJam: targetJamPerOrang,
            jamSudah,
            jamBelum,
            jamTerlewat,
        };
    });

    const fotoDayUrls = new Set();
    for (const d of details) {
        const reps = Array.isArray(d.reports) && d.reports.length > 0 ? d.reports : [d];
        for (const r of reps) {
            if (r?.foto_url) fotoDayUrls.add(r.foto_url);
        }
        if (d?.foto_url) fotoDayUrls.add(d.foto_url);
    }
    for (const st of day.serahTerimas || []) {
        if (st?.foto_url) fotoDayUrls.add(st.foto_url);
    }
    for (const iz of day.izins || []) {
        if (iz?.foto_keluar_url) fotoDayUrls.add(iz.foto_keluar_url);
        if (iz?.foto_diluar_url) fotoDayUrls.add(iz.foto_diluar_url);
        if (iz?.foto_kembali_url) fotoDayUrls.add(iz.foto_kembali_url);
    }

    return {
        totalReported,
        totalBelum,
        totalTerlewat,
        totalDiklarifikasi,
        totalSisaBelum,
        totalReportsCount,
        totalAman,
        totalInsiden,
        pct: Math.round((totalReported / 24) * 100),
        stCount,
        izCount,
        jumlahPetugas,
        targetJamPerOrang,
        petugasKerjaStats,
        fotoCount: fotoDayUrls.size,
        hasAnyData: details.some((d) => d.is_reported) || stCount > 0 || izCount > 0,
    };
}

function renderJurnal24JamTable(doc, ctx, day, y, headingText) {
    const { marginX, marginTop, marginBottom, contentW, maxY, loadedImageMap, checklistDetailsForAppendix } = ctx;
    if (y + 28 > maxY) {
        doc.addPage("a4", "landscape");
        y = marginTop + 2;
    }

    doc.setFont("times", "bold");
    doc.setFontSize(10);
    doc.setTextColor(15, 23, 42);
    doc.text(headingText, marginX, y);
    y += 3.5;

    const photoColW1 = 58;
    const cellPad1 = 1.8;
    const photoInnerW1 = photoColW1 - cellPad1 * 2;
    const rowPhotoMap1 = [];
    const hariPertama = day.tanggal;
    const hariKedua = day.hariKedua;

    const bodyRows1 = day.details24Jam.map((item, idx) => {
        const reps = item.is_reported
            ? Array.isArray(item.reports) && item.reports.length > 0
                ? item.reports
                : [item]
            : [];

        const dayLabel = item.is_next_day
            ? `Hari Berikutnya\n(${formatTanggalTanpaHari(hariKedua || item.mutasi_tanggal)})`
            : formatTanggalTanpaHari(hariPertama);

        const timeLines = [item.jam || "-", dayLabel];
        if (reps.length === 1 && reps[0]?.waktu_cek) {
            timeLines.push(`Cek: ${formatWaktuWita(reps[0].waktu_cek)}`);
        } else if (reps.length > 1) {
            timeLines.push(`${reps.length} Laporan Masuk`);
        } else if (!item.is_reported) {
            timeLines.push("Belum Lapor");
        }

        const petugasLines = [];
        const cuacaStatusLines = [];
        const rincianLines = [];
        const lokasiLines = [];
        const rowPhotos = [];

        if (!item.is_reported || reps.length === 0) {
            petugasLines.push("-");
            cuacaStatusLines.push("Belum Lapor");
            rincianLines.push("Belum ada laporan masuk untuk rentang jam ini.");
            lokasiLines.push("-");
        } else {
            reps.forEach((rep, rIdx) => {
                const prefix = reps.length > 1 ? `#${rIdx + 1} ` : "";
                const isKlarifikasiRep = Boolean(rep.is_klarifikasi || rep.tipe_laporan === "klarifikasi");
                const pNama = cleanTextForPdf(rep.petugas_nama || "Petugas Keamanan");
                const kat = isKlarifikasiRep
                    ? " [Klarifikasi Terlambat]"
                    : rep.kategori_label
                      ? ` [${cleanTextForPdf(rep.kategori_label)}]`
                      : "";
                const jamCekStr =
                    reps.length > 1 && rep.waktu_cek ? ` (${formatWaktuWita(rep.waktu_cek)})` : "";
                petugasLines.push(`${prefix}${pNama}${kat}${jamCekStr}`);

                const cuaca = cleanTextForPdf(rep.data_pengecekan?.cuaca || "");
                const kond = cleanTextForPdf(rep.kondisi || "Aman");
                cuacaStatusLines.push(
                    isKlarifikasiRep
                        ? `${prefix}${kond}\n(Klarifikasi Terlambat)`
                        : `${prefix}${kond}${cuaca ? `\nCuaca: ${cuaca}` : ""}`,
                );

                const narr = buildChecklistNarrativeLines(rep);
                if (reps.length > 1) {
                    rincianLines.push(`[#${rIdx + 1} - ${pNama}] ${narr.join(" | ")}`);
                } else {
                    rincianLines.push(...narr);
                }

                if (rep.data_pengecekan) {
                    checklistDetailsForAppendix.push({
                        jam: item.jam,
                        waktu_cek: formatWaktuWita(rep.waktu_cek),
                        tanggal: item.is_next_day ? hariKedua || rep.mutasi_tanggal : hariPertama,
                        petugas: pNama,
                        kondisi: kond,
                        cuaca: cuaca || "-",
                        data_pengecekan: rep.data_pengecekan,
                    });
                }

                const lokNama = cleanTextForPdf(rep.lokasi_nama || "Pos Penjagaan SPPG");
                const hasCoords = rep.latitude && rep.longitude;
                const gpsStr = hasCoords
                    ? `${Number(rep.latitude).toFixed(5)}, ${Number(rep.longitude).toFixed(5)}`
                    : "";
                lokasiLines.push(`${prefix}${lokNama}${gpsStr ? `\n${gpsStr}` : ""}`);

                if (rep.foto_url && loadedImageMap.has(rep.foto_url)) {
                    rowPhotos.push({
                        img: loadedImageMap.get(rep.foto_url),
                        caption: `#${rowPhotos.length + 1} ${rep.waktu_cek ? formatWaktuWita(rep.waktu_cek) : ""}`.trim(),
                    });
                }
            });
        }

        const limitedPhotos = rowPhotos.slice(0, 6);
        const layout = computePhotoSlots(limitedPhotos.length, photoInnerW1);
        const preparedPhotos = limitedPhotos.map((p, pIdx) => ({
            rendered: renderContainJpegDataUrl(p.img, layout.slots[pIdx].w, layout.slots[pIdx].h, 960),
            slot: layout.slots[pIdx],
            caption: p.caption,
        }));

        rowPhotoMap1.push({
            items: preparedPhotos,
            minHeight: preparedPhotos.length > 0 ? cellPad1 * 2 + layout.totalHeight : 10,
        });

        return [
            String(idx + 1),
            timeLines.join("\n"),
            petugasLines.join("\n\n"),
            cuacaStatusLines.join("\n\n"),
            rincianLines.join("\n"),
            lokasiLines.join("\n\n"),
            preparedPhotos.length > 0 ? "" : item.is_reported ? "Tanpa foto" : "-",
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
            fontSize: 7.7,
            textColor: [15, 23, 42],
            lineColor: [148, 163, 184],
            lineWidth: 0.2,
            cellPadding: { top: 1.8, right: 1.6, bottom: 1.8, left: 1.6 },
            valign: "top",
            overflow: "linebreak",
        },
        headStyles: {
            fillColor: [15, 23, 42],
            textColor: [255, 255, 255],
            fontStyle: "bold",
            halign: "center",
            valign: "middle",
            fontSize: 7.8,
        },
        head: [[
            "No",
            "Rentang Jam &\nWaktu Cek",
            "Petugas Jaga",
            "Kondisi &\nCuaca",
            "Rincian Pengecekan, Checklist & Temuan",
            "Lokasi &\nKoordinat GPS",
            "Dokumentasi Foto",
        ]],
        body: bodyRows1,
        columnStyles: {
            0: { cellWidth: 9, halign: "center", valign: "middle", fontStyle: "bold" },
            1: { cellWidth: 37, halign: "center", fontStyle: "bold" },
            2: { cellWidth: 33, halign: "left" },
            3: { cellWidth: 24, halign: "center" },
            4: { cellWidth: 78, halign: "left" },
            5: { cellWidth: 34, halign: "center" },
            6: { cellWidth: photoColW1, halign: "center", valign: "middle" },
        },
        didParseCell(data) {
            if (data.section === "body") {
                const textVal = String(data.cell.raw || "");
                if (data.column.index === 3) {
                    if (textVal.includes("Tidak Aman")) {
                        data.cell.styles.textColor = [185, 28, 28];
                        data.cell.styles.fillColor = [254, 242, 242];
                        data.cell.styles.fontStyle = "bold";
                    } else if (textVal.includes("Aman")) {
                        data.cell.styles.textColor = [21, 128, 61];
                        data.cell.styles.fillColor = [240, 253, 244];
                        data.cell.styles.fontStyle = "bold";
                    } else {
                        data.cell.styles.textColor = [148, 163, 184];
                        data.cell.styles.fontStyle = "italic";
                    }
                }
                if (data.column.index === 6) {
                    const info = rowPhotoMap1[data.row.index];
                    data.cell.styles.minCellHeight = info?.minHeight || 10;
                    if (!info?.items?.length) {
                        data.cell.styles.textColor = [148, 163, 184];
                        data.cell.styles.fontStyle = "italic";
                    }
                }
            }
        },
        didDrawCell(data) {
            if (data.section !== "body" || data.column.index !== 6) return;
            const info = rowPhotoMap1[data.row.index];
            const photos = info?.items || [];
            if (!photos.length) return;

            const cellX = data.cell.x + cellPad1;
            const cellY = data.cell.y + cellPad1;

            photos.forEach(({ rendered, slot, caption }) => {
                if (!rendered?.dataUrl || !slot) return;
                const boxX = cellX + slot.xOffset;
                const boxY = cellY + slot.yOffset;
                const drawW = rendered.drawWmm;
                const drawH = rendered.drawHmm;
                const xPos = boxX + (slot.w - drawW) / 2;
                const yPos = boxY + (slot.h - drawH) / 2;

                try {
                    doc.addImage(rendered.dataUrl, "JPEG", xPos, yPos, drawW, drawH);
                    doc.setDrawColor(148, 163, 184);
                    doc.setLineWidth(0.2);
                    doc.rect(xPos, yPos, drawW, drawH);
                } catch {
                    // Lewati
                }
            });
        },
    });

    return doc.lastAutoTable.finalY + 9.5;
}

function renderSerahTerimaTable(doc, ctx, serahTerimas, fallbackTanggalIndo, y, headingText) {
    const { marginX, marginTop, marginBottom, contentW, maxY, loadedImageMap } = ctx;
    if (y + 28 > maxY) {
        doc.addPage("a4", "landscape");
        y = marginTop + 2;
    }

    doc.setFont("times", "bold");
    doc.setFontSize(10);
    doc.setTextColor(15, 23, 42);
    doc.text(headingText, marginX, y);
    y += 3.5;

    const photoColW2 = 56;
    const cellPad2 = 1.8;
    const photoInnerW2 = photoColW2 - cellPad2 * 2;
    const rowPhotoMap2 = [];

    const stList = Array.isArray(serahTerimas) ? serahTerimas : [];
    const bodyRows2 =
        stList.length === 0
            ? [["-", "-", "-", "-", "Belum ada laporan serah terima jaga pada siklus tanggal ini.", "-"]]
            : stList.map((st, idx) => {
                  const gps =
                      st.latitude && st.longitude
                          ? `${Number(st.latitude).toFixed(5)}, ${Number(st.longitude).toFixed(5)}`
                          : "";
                  const lokasiStr = `${cleanTextForPdf(st.lokasi_nama || "Pos Penjagaan SPPG")}${gps ? `\n${gps}` : ""}`;
                  const imgEl = st.foto_url ? loadedImageMap.get(st.foto_url) : null;
                  const layout = imgEl ? computePhotoSlots(1, photoInnerW2) : { slots: [], totalHeight: 10 };
                  const items = imgEl
                      ? [
                            {
                                rendered: renderContainJpegDataUrl(imgEl, layout.slots[0].w, layout.slots[0].h, 960),
                                slot: layout.slots[0],
                            },
                        ]
                      : [];
                  rowPhotoMap2.push({
                      items,
                      minHeight: items.length > 0 ? cellPad2 * 2 + layout.totalHeight : 10,
                  });

                  return [
                      String(idx + 1),
                      `${formatWaktuWita(st.waktu)}\n${st.tanggal ? formatTanggalTanpaHari(st.tanggal) : fallbackTanggalIndo}`,
                      cleanTextForPdf(st.jenis || "-"),
                      cleanTextForPdf(st.petugas_nama || st.petugas?.nama || "Petugas Keamanan"),
                      `${lokasiStr}\nCatatan: ${cleanMultilineTextForPdf(st.catatan || "-")}`,
                      items.length > 0 ? "" : "Tanpa foto",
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
            fontSize: 7.8,
            textColor: [15, 23, 42],
            lineColor: [148, 163, 184],
            lineWidth: 0.2,
            cellPadding: { top: 1.8, right: 1.8, bottom: 1.8, left: 1.8 },
            valign: "top",
        },
        headStyles: {
            fillColor: [67, 56, 202],
            textColor: [255, 255, 255],
            fontStyle: "bold",
            halign: "center",
            valign: "middle",
            fontSize: 7.8,
        },
        head: [[
            "No",
            "Waktu & Tanggal",
            "Jenis Serah Terima",
            "Nama Petugas",
            "Lokasi, GPS & Catatan Inventaris",
            "Dokumentasi Foto",
        ]],
        body: bodyRows2,
        columnStyles: {
            0: { cellWidth: 10, halign: "center", valign: "middle", fontStyle: "bold" },
            1: { cellWidth: 36, halign: "center", fontStyle: "bold" },
            2: { cellWidth: 30, halign: "center", fontStyle: "bold" },
            3: { cellWidth: 42, halign: "left" },
            4: { cellWidth: 99, halign: "left" },
            5: { cellWidth: photoColW2, halign: "center", valign: "middle" },
        },
        didParseCell(data) {
            if (data.section === "body" && stList.length > 0 && data.column.index === 5) {
                const info = rowPhotoMap2[data.row.index];
                data.cell.styles.minCellHeight = info?.minHeight || 10;
                if (!info?.items?.length) {
                    data.cell.styles.fontStyle = "italic";
                    data.cell.styles.textColor = [148, 163, 184];
                }
            }
        },
        didDrawCell(data) {
            if (data.section !== "body" || stList.length === 0 || data.column.index !== 5) return;
            const info = rowPhotoMap2[data.row.index];
            const photos = info?.items || [];
            if (!photos.length) return;

            const cellX = data.cell.x + cellPad2;
            const cellY = data.cell.y + cellPad2;
            photos.forEach(({ rendered, slot }) => {
                if (!rendered?.dataUrl || !slot) return;
                const xPos = cellX + slot.xOffset + (slot.w - rendered.drawWmm) / 2;
                const yPos = cellY + slot.yOffset + (slot.h - rendered.drawHmm) / 2;
                try {
                    doc.addImage(rendered.dataUrl, "JPEG", xPos, yPos, rendered.drawWmm, rendered.drawHmm);
                    doc.setDrawColor(148, 163, 184);
                    doc.setLineWidth(0.2);
                    doc.rect(xPos, yPos, rendered.drawWmm, rendered.drawHmm);
                } catch {
                    // Lewati
                }
            });
        },
    });

    return doc.lastAutoTable.finalY + 9.5;
}

function renderIzinKeluarTable(doc, ctx, izins, y, headingText) {
    const { marginX, marginTop, marginBottom, contentW, maxY, loadedImageMap } = ctx;
    if (y + 28 > maxY) {
        doc.addPage("a4", "landscape");
        y = marginTop + 2;
    }

    const izinList = Array.isArray(izins) ? izins : [];
    doc.setFont("times", "bold");
    doc.setFontSize(10);
    doc.setTextColor(15, 23, 42);
    doc.text(headingText, marginX, y);
    y += 3.5;

    const photoColW3 = 60;
    const cellPad3 = 1.8;
    const photoInnerW3 = photoColW3 - cellPad3 * 2;
    const rowPhotoMap3 = [];

    const bodyRows3 =
        izinList.length === 0
            ? [["-", "-", "-", "-", "-", "Belum ada catatan izin keluar penjagaan / kembali jaga pada siklus tanggal ini.", "-"]]
            : izinList.map((iz, idx) => {
                  const faseKeluar = [
                      iz.waktu_izin ? `Izin: ${formatWaktuWita(iz.waktu_izin)}` : null,
                      iz.waktu_keluar ? `Keluar: ${formatWaktuWita(iz.waktu_keluar)}` : null,
                      cleanTextForPdf(iz.lokasi_awal || "Pos SPPG"),
                      iz.lat_awal && iz.lng_awal
                          ? `${Number(iz.lat_awal).toFixed(5)}, ${Number(iz.lng_awal).toFixed(5)}`
                          : null,
                  ]
                      .filter(Boolean)
                      .join("\n");

                  const tujuan = [
                      cleanTextForPdf(iz.lokasi_tujuan || "-"),
                      iz.keperluan ? `Keperluan: ${cleanTextForPdf(iz.keperluan)}` : null,
                      iz.lat_tujuan && iz.lng_tujuan
                          ? `${Number(iz.lat_tujuan).toFixed(5)}, ${Number(iz.lng_tujuan).toFixed(5)}`
                          : null,
                  ]
                      .filter(Boolean)
                      .join("\n");

                  const durasiStr = iz.durasi_keluar_menit ? `${iz.durasi_keluar_menit} Menit` : "-";
                  const faseKembali =
                      iz.status === "Sudah Kembali" || iz.waktu_kembali
                          ? [
                                `Kembali: ${formatWaktuWita(iz.waktu_kembali)}`,
                                `Durasi: ${durasiStr}`,
                                cleanTextForPdf(iz.lokasi_kembali || "Pos SPPG"),
                                iz.lat_kembali && iz.lng_kembali
                                    ? `${Number(iz.lat_kembali).toFixed(5)}, ${Number(iz.lng_kembali).toFixed(5)}`
                                    : null,
                            ]
                                .filter(Boolean)
                                .join("\n")
                          : "Status: Sedang di Luar Pos";

                  const izPhotosRaw = [];
                  if (iz.foto_keluar_url && loadedImageMap.has(iz.foto_keluar_url)) {
                      izPhotosRaw.push({ img: loadedImageMap.get(iz.foto_keluar_url), caption: "Keluar" });
                  }
                  if (
                      iz.foto_diluar_url &&
                      iz.foto_diluar_url !== iz.foto_keluar_url &&
                      loadedImageMap.has(iz.foto_diluar_url)
                  ) {
                      izPhotosRaw.push({ img: loadedImageMap.get(iz.foto_diluar_url), caption: "Di Luar" });
                  }
                  if (iz.foto_kembali_url && loadedImageMap.has(iz.foto_kembali_url)) {
                      izPhotosRaw.push({ img: loadedImageMap.get(iz.foto_kembali_url), caption: "Kembali" });
                  }

                  const layout = computePhotoSlots(izPhotosRaw.length, photoInnerW3);
                  const prepared = izPhotosRaw.map((p, pIdx) => ({
                      rendered: renderContainJpegDataUrl(p.img, layout.slots[pIdx].w, layout.slots[pIdx].h, 960),
                      slot: layout.slots[pIdx],
                      caption: p.caption,
                  }));

                  rowPhotoMap3.push({
                      items: prepared,
                      minHeight: prepared.length > 0 ? cellPad3 * 2 + layout.totalHeight : 10,
                  });

                  return [
                      String(idx + 1),
                      cleanTextForPdf(iz.petugas_nama || iz.petugas?.nama || "Petugas Keamanan"),
                      faseKeluar || "-",
                      tujuan || "-",
                      faseKembali,
                      cleanMultilineTextForPdf(iz.laporan_kegiatan || "-"),
                      prepared.length > 0 ? "" : "Tanpa foto",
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
            fontSize: 7.6,
            textColor: [15, 23, 42],
            lineColor: [148, 163, 184],
            lineWidth: 0.2,
            cellPadding: { top: 1.8, right: 1.6, bottom: 1.8, left: 1.6 },
            valign: "top",
        },
        headStyles: {
            fillColor: [180, 83, 9],
            textColor: [255, 255, 255],
            fontStyle: "bold",
            halign: "center",
            valign: "middle",
            fontSize: 7.7,
        },
        head: [[
            "No",
            "Petugas Jaga",
            "Izin & Keluar Pos",
            "Tujuan & Keperluan",
            "Waktu Kembali & Durasi",
            "Pelaporan Kegiatan",
            "Dokumentasi Foto",
        ]],
        body: bodyRows3,
        columnStyles: {
            0: { cellWidth: 9, halign: "center", valign: "middle", fontStyle: "bold" },
            1: { cellWidth: 32, halign: "left", fontStyle: "bold" },
            2: { cellWidth: 42, halign: "left" },
            3: { cellWidth: 46, halign: "left" },
            4: { cellWidth: 42, halign: "left" },
            5: { cellWidth: 42, halign: "left" },
            6: { cellWidth: photoColW3, halign: "center", valign: "middle" },
        },
        didParseCell(data) {
            if (data.section === "body" && izinList.length > 0 && data.column.index === 6) {
                const info = rowPhotoMap3[data.row.index];
                data.cell.styles.minCellHeight = info?.minHeight || 10;
                if (!info?.items?.length) {
                    data.cell.styles.fontStyle = "italic";
                    data.cell.styles.textColor = [148, 163, 184];
                }
            }
        },
        didDrawCell(data) {
            if (data.section !== "body" || izinList.length === 0 || data.column.index !== 6) return;
            const info = rowPhotoMap3[data.row.index];
            const photos = info?.items || [];
            if (!photos.length) return;

            const cellX = data.cell.x + cellPad3;
            const cellY = data.cell.y + cellPad3;
            photos.forEach(({ rendered, slot, caption }) => {
                if (!rendered?.dataUrl || !slot) return;
                const boxX = cellX + slot.xOffset;
                const boxY = cellY + slot.yOffset;
                const xPos = boxX + (slot.w - rendered.drawWmm) / 2;
                const yPos = boxY + (slot.h - rendered.drawHmm) / 2;
                try {
                    doc.addImage(rendered.dataUrl, "JPEG", xPos, yPos, rendered.drawWmm, rendered.drawHmm);
                    doc.setDrawColor(148, 163, 184);
                    doc.setLineWidth(0.2);
                    doc.rect(xPos, yPos, rendered.drawWmm, rendered.drawHmm);
                } catch {
                    // Lewati
                }
            });
        },
    });

    return doc.lastAutoTable.finalY + 9.5;
}

/**
 * Ekspor Laporan Mutasi Keamanan SPPG lengkap dalam format PDF A4 Landscape
 * (mendukung 1 hari / siklus 24 jam, Per Periode, maupun Pilih Rentang Tanggal).
 */
export async function exportKeamananPdf({
    unitSppg = null,
    kopConfig = null,
    selectedTanggal = "",
    hariPertama = "",
    hariKedua = "",
    details24Jam = [],
    serahTerimas = [],
    izins = [],
    days = null,
    periodeInfo = null,
    rangeInfo = null,
    petugasKeamanan = [],
    pejabatSppg = {},
    onProgress = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(
        ["kop_kiri", "kop_kanan"],
        "Laporan Mutasi Keamanan PDF",
    );
    if (!confirmed) return null;

    const activeKop = getActiveKopConfig(kopConfig || unitSppg);
    const kopLogos = await resolveKopLogosForExport(activeKop, "Laporan Mutasi Keamanan PDF");

    // Normalisasi menjadi array hari (`daysList`), baik mode 1 hari maupun multi-hari
    let daysList = [];
    if (Array.isArray(days) && days.length > 0) {
        daysList = days.map((d) => ({
            tanggal: d.tanggal,
            hariKedua: d.hari_kedua || d.hariKedua || resolveNextDateStr(d.tanggal),
            details24Jam: normalizeDetailsTo24Hours(d.details || []),
            serahTerimas: Array.isArray(d.serah_terimas) ? d.serah_terimas : d.serahTerimas || [],
            izins: Array.isArray(d.izins) ? d.izins : [],
        }));
    } else {
        const baseTgl = hariPertama || selectedTanggal;
        daysList = [
            {
                tanggal: baseTgl,
                hariKedua: hariKedua || resolveNextDateStr(baseTgl),
                details24Jam: Array.isArray(details24Jam) && details24Jam.length === 24
                    ? details24Jam
                    : normalizeDetailsTo24Hours(details24Jam || []),
                serahTerimas: Array.isArray(serahTerimas) ? serahTerimas : [],
                izins: Array.isArray(izins) ? izins : [],
            },
        ];
    }

    const isMultiDay = daysList.length > 1;
    const firstDay = daysList[0];
    const lastDay = daysList[daysList.length - 1];
    const tglUtama = firstDay?.tanggal || selectedTanggal;
    const tglAkhirShift = lastDay?.hariKedua || resolveNextDateStr(lastDay?.tanggal || tglUtama);

    // ─── PRELOAD SELURUH FOTO DOKUMENTASI ─────────────────────────────────────
    const urlSet = new Set();
    for (const day of daysList) {
        for (const item of day.details24Jam) {
            const reps = Array.isArray(item.reports) && item.reports.length > 0 ? item.reports : [item];
            for (const r of reps) {
                if (r?.foto_url) urlSet.add(r.foto_url);
            }
            if (item?.foto_url) urlSet.add(item.foto_url);
        }
        for (const st of day.serahTerimas || []) {
            if (st?.foto_url) urlSet.add(st.foto_url);
        }
        for (const iz of day.izins || []) {
            if (iz?.foto_keluar_url) urlSet.add(iz.foto_keluar_url);
            if (iz?.foto_diluar_url) urlSet.add(iz.foto_diluar_url);
            if (iz?.foto_kembali_url) urlSet.add(iz.foto_kembali_url);
        }
    }

    const uniqueUrls = Array.from(urlSet);
    const loadedImageMap = new Map();
    for (let i = 0; i < uniqueUrls.length; i++) {
        onProgress?.({
            current: i + 1,
            total: uniqueUrls.length,
            label: `Memuat dokumentasi foto (${i + 1}/${uniqueUrls.length})...`,
        });
        const imgEl = await loadUrlAsImage(uniqueUrls[i]);
        if (imgEl) {
            loadedImageMap.set(uniqueUrls[i], imgEl);
        }
    }

    onProgress?.({
        current: uniqueUrls.length,
        total: uniqueUrls.length,
        label: "Menyusun dokumen PDF A4 Landscape...",
    });

    const doc = new jsPDF({
        orientation: "landscape",
        unit: "mm",
        format: "a4",
        compress: true,
    });

    const pageWidth = doc.internal.pageSize.getWidth(); // 297 mm
    const pageHeight = doc.internal.pageSize.getHeight(); // 210 mm
    const marginX = 12;
    const marginTop = 12;
    const marginBottom = 14;
    const contentW = pageWidth - marginX * 2; // 273 mm
    const maxY = pageHeight - marginBottom;
    const centerX = pageWidth / 2;

    const instansi1 = cleanTextForPdf(
        activeKop?.nama_instansi_1 || unitSppg?.nama || "SPPG",
    ).toUpperCase();
    const instansi2 = cleanTextForPdf(
        activeKop?.nama_instansi_2 || unitSppg?.nama_yayasan || "",
    ).toUpperCase();
    const alamatKop = cleanTextForPdf(
        activeKop?.alamat_lengkap || unitSppg?.alamat_lengkap || "",
    );

    const drawKopSurat = (startY = marginTop) => {
        const logoKiri = !kopLogos.kiri?.isBlank ? kopLogos.kiri?.dataUrl || null : null;
        const fmtKiri = kopLogos.kiri?.format || "PNG";
        const logoKanan = !kopLogos.kanan?.isBlank ? kopLogos.kanan?.dataUrl || null : null;
        const fmtKanan = kopLogos.kanan?.format || "PNG";

        const layoutLogo = activeKop?.layout_logo || "dual";
        const showLogoKiri = layoutLogo === "dual" || layoutLogo === "kiri";
        const showLogoKanan = layoutLogo === "dual";

        if (showLogoKiri && logoKiri) {
            try {
                doc.addImage(logoKiri, fmtKiri, marginX + 4, startY, 18, 18);
            } catch {
                // Abaikan
            }
        }
        if (showLogoKanan && logoKanan) {
            try {
                doc.addImage(logoKanan, fmtKanan, pageWidth - marginX - 22, startY + 0.5, 17, 17);
            } catch {
                // Abaikan
            }
        }

        const textMaxW = contentW - 56;
        let ty = startY + 4;

        doc.setFont("times", "bold");
        doc.setFontSize(12.5);
        doc.setTextColor(15, 23, 42);
        doc.text(instansi1, centerX, ty, { align: "center", maxWidth: textMaxW });
        ty += 4.8;

        if (instansi2) {
            doc.setFont("times", "bold");
            doc.setFontSize(10.8);
            doc.setTextColor(30, 41, 59);
            doc.text(instansi2, centerX, ty, { align: "center", maxWidth: textMaxW });
            ty += 4.3;
        }

        if (alamatKop) {
            doc.setFont("times", "normal");
            doc.setFontSize(8.5);
            doc.setTextColor(51, 65, 85);
            doc.text(alamatKop, centerX, ty, { align: "center", maxWidth: textMaxW });
            ty += 3.9;
        }

        const contactParts = [];
        if (activeKop?.email) contactParts.push(`E-mail: ${activeKop.email}`);
        if (activeKop?.telepon) contactParts.push(`Telp: ${activeKop.telepon}`);
        if (activeKop?.whatsapp && activeKop.whatsapp !== activeKop.telepon) {
            contactParts.push(`WA: ${activeKop.whatsapp}`);
        }
        if (activeKop?.website) contactParts.push(`Web: ${activeKop.website}`);

        if (contactParts.length > 0) {
            doc.setFont("times", "italic");
            doc.setFontSize(8.0);
            doc.setTextColor(71, 85, 105);
            doc.text(contactParts.join(" | "), centerX, ty, {
                align: "center",
                maxWidth: textMaxW,
            });
            ty += 3.2;
        }

        const kopBottomY = Math.max(startY + 19.5, ty + 0.5);
        doc.setDrawColor(15, 23, 42);
        doc.setLineWidth(0.75);
        doc.line(marginX, kopBottomY, pageWidth - marginX, kopBottomY);
        doc.setLineWidth(0.25);
        doc.line(marginX, kopBottomY + 1.1, pageWidth - marginX, kopBottomY + 1.1);

        return kopBottomY + 10.5;
    };

    // ─── DAFTAR SELURUH PETUGAS KEAMANAN ──────────────────────────────────────
    const petugasRoster = buildPetugasRosterForPdf(petugasKeamanan, daysList);
    const securityNameList = petugasRoster.map((p) => p.nama);
    const nowWitaMs = getCurrentWitaEpochMsPdf();

    // ─── HEADER HALAMAN 1 ─────────────────────────────────────────────────────
    let y = drawKopSurat(marginTop);

    const tgl1Periode = formatTanggalTanpaHari(tglUtama);
    const tgl2Periode = tglAkhirShift ? formatTanggalTanpaHari(tglAkhirShift) : "";
    const periodePrefix = periodeInfo?.nomor_periode ? `Periode ${periodeInfo.nomor_periode} • ` : "";
    const periodeTugasJagaLabel = tgl2Periode
        ? `Periode Tugas Jaga ${periodePrefix}${tgl1Periode} Pukul 06.00 WITA s/d ${tgl2Periode} Pukul 06.00 WITA`
        : `Periode Tugas Jaga ${periodePrefix}${tgl1Periode} (24 Jam)`;

    doc.setTextColor(15, 23, 42);
    doc.setFont("times", "bold");
    doc.setFontSize(12);
    doc.text("LAPORAN MUTASI KEAMANAN SPPG", centerX, y, { align: "center" });
    y += 5.0;

    doc.setFont("times", "italic");
    doc.setFontSize(8.8);
    doc.setTextColor(71, 85, 105);
    doc.text(periodeTugasJagaLabel, centerX, y, { align: "center" });
    y += 5.5;

    const ctx = {
        marginX,
        marginTop,
        marginBottom,
        contentW,
        maxY,
        loadedImageMap,
        checklistDetailsForAppendix: [],
    };

    if (!isMultiDay) {
        // ══════════════════════════════════════════════════════════════════════
        // MODE 1 HARI / SIKLUS 24 JAM TUNGGAL
        // ══════════════════════════════════════════════════════════════════════
        const day = firstDay;
        const stats = summarizeDayStats(day, petugasRoster, nowWitaMs);
        const tglIndo = formatTanggalIndo(day.tanggal);
        const petugasKerjaLines =
            stats.petugasKerjaStats.length > 0
                ? stats.petugasKerjaStats
                      .map(
                          (pk) =>
                              `• ${pk.nama}: ${formatJamPdfLabel(pk.jamSudah)}/${formatJamPdfLabel(pk.targetJam)} Jam\n  Belum: ${formatJamPdfLabel(pk.jamBelum)} Jam | Terlewat: ${formatJamPdfLabel(pk.jamTerlewat)} Jam`,
                      )
                      .join("\n")
                : "Petugas Keamanan";

        autoTable(doc, {
            startY: y,
            margin: { left: marginX, right: marginX },
            tableWidth: contentW,
            theme: "grid",
            styles: {
                font: "times",
                fontSize: 8.1,
                textColor: [15, 23, 42],
                lineColor: [148, 163, 184],
                lineWidth: 0.2,
                cellPadding: { top: 1.8, right: 2.2, bottom: 1.8, left: 2.2 },
                valign: "middle",
            },
            headStyles: {
                fillColor: [241, 245, 249],
                textColor: [15, 23, 42],
                fontStyle: "bold",
                halign: "center",
                fontSize: 8.0,
            },
            head: [[
                "Hari / Tanggal Operasional",
                "Progres Tugas Jaga 24 Jam",
                "Status Lingkungan",
                "Serah Terima & Izin Keluar",
                "Petugas Divisi Keamanan",
                "Dokumentasi Foto",
            ]],
            body: [[
                tglIndo,
                `${stats.totalReported}/24 Jam (${stats.pct}%) • ${stats.totalReportsCount} Laporan\nBelum: ${stats.totalSisaBelum} Jam | Terlewat: ${stats.totalTerlewat} Jam${stats.totalDiklarifikasi > 0 ? ` (${stats.totalDiklarifikasi} Diklarifikasi)` : ""}\nTarget: ${formatJamPdfLabel(stats.targetJamPerOrang)} Jam/Org (24 ÷ ${stats.jumlahPetugas})`,
                stats.totalInsiden > 0
                    ? `${stats.totalInsiden} Insiden\n(${stats.totalAman} Aman)`
                    : stats.totalReported > 0
                      ? `Aman Terkendali\n(${stats.totalAman} Laporan)`
                      : "Belum Ada Laporan",
                `Serah Terima: ${stats.stCount}\nIzin Keluar: ${stats.izCount}`,
                petugasKerjaLines,
                `${uniqueUrls.length} Foto Terekam`,
            ]],
            columnStyles: {
                0: { cellWidth: 40, halign: "center", fontStyle: "bold" },
                1: { cellWidth: 52, halign: "center" },
                2: {
                    cellWidth: 36,
                    halign: "center",
                    fontStyle: "bold",
                    textColor: stats.totalInsiden > 0 ? [185, 28, 28] : [21, 128, 61],
                },
                3: { cellWidth: 39, halign: "center" },
                4: { cellWidth: 78, halign: "left" },
                5: { cellWidth: 28, halign: "center", fontStyle: "bold" },
            },
        });

        y = doc.lastAutoTable.finalY + 9;
        y = renderJurnal24JamTable(
            doc,
            ctx,
            day,
            y,
            "I. JURNAL PENGECEKAN TUGAS JAGA KEAMANAN SIKLUS 24 JAM",
        );
        y = renderSerahTerimaTable(
            doc,
            ctx,
            day.serahTerimas,
            tglIndo,
            y,
            `II. LOG & LAPORAN SERAH TERIMA JAGA (${day.serahTerimas.length} Catatan)`,
        );
        y = renderIzinKeluarTable(
            doc,
            ctx,
            day.izins,
            y,
            `III. REKAP MUTASI IZIN KELUAR PENJAGAAN & KEMBALI JAGA (${day.izins.length} Catatan)`,
        );
    } else {
        // ══════════════════════════════════════════════════════════════════════
        // MODE MULTI-HARI (PER PERIODE / RENTANG TANGGAL)
        // ══════════════════════════════════════════════════════════════════════
        const dayStatsList = daysList.map((d) => ({
            day: d,
            stats: summarizeDayStats(d, petugasRoster, nowWitaMs),
        }));
        const sumHours = dayStatsList.reduce((acc, x) => acc + x.stats.totalReported, 0);
        const sumSisaBelum = dayStatsList.reduce((acc, x) => acc + x.stats.totalSisaBelum, 0);
        const sumTerlewat = dayStatsList.reduce((acc, x) => acc + x.stats.totalTerlewat, 0);
        const maxHours = daysList.length * 24;
        const sumInsiden = dayStatsList.reduce((acc, x) => acc + x.stats.totalInsiden, 0);
        const sumSt = dayStatsList.reduce((acc, x) => acc + x.stats.stCount, 0);
        const sumIz = dayStatsList.reduce((acc, x) => acc + x.stats.izCount, 0);
        const activeDaysCount = dayStatsList.filter((x) => x.stats.hasAnyData).length;
        const jumlahPetugasMulti = Math.max(1, petugasRoster.length);
        const targetPerHari =
            24 % jumlahPetugasMulti === 0
                ? 24 / jumlahPetugasMulti
                : Number((24 / jumlahPetugasMulti).toFixed(1));
        const targetPeriodePerOrg = Number((targetPerHari * daysList.length).toFixed(1));

        const multiPetugasLines =
            petugasRoster.length > 0
                ? petugasRoster
                      .map((pet) => {
                          let pSudah = 0;
                          let pTerlewat = 0;
                          for (const item of dayStatsList) {
                              const found = item.stats.petugasKerjaStats.find(
                                  (pk) =>
                                      (pet.id && pk.id && Number(pk.id) === Number(pet.id)) ||
                                      pk.nama.toLowerCase() === pet.nama.toLowerCase(),
                              );
                              if (found) {
                                  pSudah += found.jamSudah;
                                  pTerlewat += found.jamTerlewat;
                              }
                          }
                          const pBelum = Math.max(
                              0,
                              Number((targetPeriodePerOrg - pSudah).toFixed(1)),
                          );
                          return `• ${pet.nama}: ${formatJamPdfLabel(pSudah)}/${formatJamPdfLabel(targetPeriodePerOrg)} Jam\n  Belum: ${formatJamPdfLabel(pBelum)} Jam | Terlewat: ${formatJamPdfLabel(pTerlewat)} Jam`;
                      })
                      .join("\n")
                : "Petugas Keamanan";

        const startDateIndo = formatTanggalTanpaHari(
            periodeInfo?.tanggal_mulai || rangeInfo?.start_date || firstDay.tanggal,
        );
        const endDateIndo = formatTanggalTanpaHari(
            periodeInfo?.tanggal_selesai || rangeInfo?.end_date || lastDay.tanggal,
        );
        const rangeHeading = periodeInfo?.nomor_periode
            ? `Periode ${periodeInfo.nomor_periode}\n(${startDateIndo} s/d ${endDateIndo})`
            : `${startDateIndo}\ns/d ${endDateIndo}`;

        autoTable(doc, {
            startY: y,
            margin: { left: marginX, right: marginX },
            tableWidth: contentW,
            theme: "grid",
            styles: {
                font: "times",
                fontSize: 7.9,
                textColor: [15, 23, 42],
                lineColor: [148, 163, 184],
                lineWidth: 0.2,
                cellPadding: { top: 2.0, right: 2.0, bottom: 2.0, left: 2.0 },
                valign: "middle",
            },
            headStyles: {
                fillColor: [241, 245, 249],
                textColor: [15, 23, 42],
                fontStyle: "bold",
                halign: "center",
                fontSize: 7.8,
            },
            head: [[
                "Rentang / Periode",
                "Hari Aktif Terlapor",
                "Total Jam Tugas Jaga",
                "Status Lingkungan",
                "Serah Terima & Izin",
                "Petugas Divisi Keamanan",
                "Dokumentasi Foto",
            ]],
            body: [[
                rangeHeading,
                `${activeDaysCount} dari ${daysList.length} Hari`,
                `${sumHours} / ${maxHours} Jam (${Math.round((sumHours / Math.max(1, maxHours)) * 100)}%)\nBelum: ${sumSisaBelum} Jam | Terlewat: ${sumTerlewat} Jam\nTarget: ${formatJamPdfLabel(targetPeriodePerOrg)} Jam/Org`,
                sumInsiden > 0 ? `${sumInsiden} Insiden` : sumHours > 0 ? "Aman Terkendali" : "Belum Ada Laporan",
                `Serah Terima: ${sumSt}\nIzin Keluar: ${sumIz}`,
                multiPetugasLines,
                `${uniqueUrls.length} Foto`,
            ]],
            columnStyles: {
                0: { cellWidth: 56, halign: "center", fontStyle: "bold" },
                1: { cellWidth: 24, halign: "center" },
                2: { cellWidth: 46, halign: "center" },
                3: {
                    cellWidth: 27,
                    halign: "center",
                    fontStyle: "bold",
                    textColor: sumInsiden > 0 ? [185, 28, 28] : [21, 128, 61],
                },
                4: { cellWidth: 29, halign: "center" },
                5: { cellWidth: 67, halign: "left" },
                6: { cellWidth: 24, halign: "center", fontStyle: "bold" },
            },
        });

        y = doc.lastAutoTable.finalY + 9;

        doc.setFont("times", "bold");
        doc.setFontSize(10);
        doc.setTextColor(15, 23, 42);
        doc.text(`I. REKAPITULASI HARIAN TUGAS JAGA KEAMANAN (${daysList.length} HARI)`, marginX, y);
        y += 3.5;

        autoTable(doc, {
            startY: y,
            margin: { left: marginX, right: marginX, top: marginTop, bottom: marginBottom },
            tableWidth: contentW,
            theme: "grid",
            styles: {
                font: "times",
                fontSize: 7.8,
                textColor: [15, 23, 42],
                lineColor: [148, 163, 184],
                lineWidth: 0.2,
                cellPadding: { top: 1.5, right: 2, bottom: 1.5, left: 2 },
                valign: "middle",
            },
            headStyles: {
                fillColor: [15, 23, 42],
                textColor: [255, 255, 255],
                fontStyle: "bold",
                halign: "center",
                fontSize: 7.8,
            },
            head: [[
                "No",
                "Hari / Tanggal Tugas Jaga",
                "Progres Tugas Jaga 24 Jam",
                "Status Lingkungan",
                "Serah Terima",
                "Izin Keluar",
                "Dokumentasi Foto",
            ]],
            body: dayStatsList.map(({ day, stats }, idx) => [
                String(idx + 1),
                `${formatTanggalIndo(day.tanggal)}\n(06.00 WITA s/d ${formatTanggalTanpaHari(day.hariKedua)} 06.00 WITA)`,
                `${stats.totalReported}/24 Jam (${stats.pct}%) • ${stats.totalReportsCount} Lap.\nBelum: ${stats.totalSisaBelum} Jam | Terlewat: ${stats.totalTerlewat} Jam`,
                stats.totalInsiden > 0
                    ? `${stats.totalInsiden} Insiden`
                    : stats.totalReported > 0
                      ? "Aman"
                      : "Belum Lapor",
                `${stats.stCount} Laporan`,
                `${stats.izCount} Catatan`,
                `${stats.fotoCount} Foto`,
            ]),
            columnStyles: {
                0: { cellWidth: 10, halign: "center", fontStyle: "bold" },
                1: { cellWidth: 75, halign: "left", fontStyle: "bold" },
                2: { cellWidth: 58, halign: "center" },
                3: { cellWidth: 36, halign: "center", fontStyle: "bold" },
                4: { cellWidth: 30, halign: "center" },
                5: { cellWidth: 30, halign: "center" },
                6: { cellWidth: 34, halign: "center" },
            },
            didParseCell(data) {
                if (data.section === "body" && data.column.index === 3) {
                    const txt = String(data.cell.raw || "");
                    if (txt.includes("Insiden")) {
                        data.cell.styles.textColor = [185, 28, 28];
                        data.cell.styles.fillColor = [254, 242, 242];
                    } else if (txt === "Aman") {
                        data.cell.styles.textColor = [21, 128, 61];
                        data.cell.styles.fillColor = [240, 253, 244];
                    } else {
                        data.cell.styles.textColor = [148, 163, 184];
                        data.cell.styles.fontStyle = "italic";
                    }
                }
            },
        });

        y = doc.lastAutoTable.finalY + 6;

        const activeEntries = dayStatsList.filter((x) => x.stats.hasAnyData);
        if (activeEntries.length === 0) {
            if (y + 14 > maxY) {
                doc.addPage("a4", "landscape");
                y = marginTop;
            }
            doc.setFont("times", "italic");
            doc.setFontSize(9);
            doc.setTextColor(100, 116, 139);
            doc.text(
                "Belum ada data laporan tugas jaga keamanan, serah terima, maupun izin keluar pada periode/rentang tanggal ini.",
                centerX,
                y + 4,
                { align: "center" },
            );
            y += 12;
        } else {
            for (let aIdx = 0; aIdx < activeEntries.length; aIdx++) {
                const { day, stats } = activeEntries[aIdx];
                const tglIndo = formatTanggalIndo(day.tanggal);

                // Setiap rentang hari penugasan (siklus 24 jam) selalu dimulai di halaman baru
                doc.addPage("a4", "landscape");
                y = marginTop;

                // Banner Pemisah Hari Aktif
                const bannerText = `RINCIAN HARIAN #${aIdx + 1}: ${tglIndo.toUpperCase()} (${formatTanggalTanpaHari(day.tanggal)} Pukul 06.00 WITA s/d ${formatTanggalTanpaHari(day.hariKedua)} Pukul 06.00 WITA) • ${stats.totalReported}/24 Jam`;
                doc.setFillColor(241, 245, 249);
                doc.setDrawColor(148, 163, 184);
                doc.setLineWidth(0.25);
                doc.rect(marginX, y, contentW, 8.5, "FD");
                doc.setFont("times", "bold");
                let bannerFontSize = 9.2;
                doc.setFontSize(bannerFontSize);
                while (bannerFontSize > 7.4 && doc.getTextWidth(bannerText) > contentW - 6) {
                    bannerFontSize -= 0.3;
                    doc.setFontSize(bannerFontSize);
                }
                doc.setTextColor(15, 23, 42);
                doc.text(bannerText, marginX + 3, y + 5.7);
                y += 14.5;

                y = renderJurnal24JamTable(
                    doc,
                    ctx,
                    day,
                    y,
                    `A. Jurnal Pengecekan Tugas Jaga 24 Jam (${formatTanggalTanpaHari(day.tanggal)})`,
                );

                if (day.serahTerimas.length > 0) {
                    y = renderSerahTerimaTable(
                        doc,
                        ctx,
                        day.serahTerimas,
                        tglIndo,
                        y,
                        `B. Log Serah Terima Jaga (${day.serahTerimas.length} Catatan)`,
                    );
                }

                if (day.izins.length > 0) {
                    y = renderIzinKeluarTable(
                        doc,
                        ctx,
                        day.izins,
                        y,
                        `C. Rekap Mutasi Izin Keluar & Kembali Jaga (${day.izins.length} Catatan)`,
                    );
                }
            }
        }
    }

    // ─── LAMPIRAN RINCIAN CHECKLIST 21 AREA KERJA & UMUM ──────────────────────
    if (ctx.checklistDetailsForAppendix.length > 0) {
        if (isMultiDay || y + 28 > maxY) {
            doc.addPage("a4", "landscape");
            y = marginTop + 2;
        }

        doc.setFont("times", "bold");
        doc.setFontSize(10);
        doc.setTextColor(15, 23, 42);
        doc.text(
            `${isMultiDay ? "II" : "IV"}. LAMPIRAN RINCIAN CHECKLIST PENGECEKAN UMUM & 21 AREA LINGKUNGAN KERJA`,
            marginX,
            y,
        );
        y += 3.5;

        const checklistRows = ctx.checklistDetailsForAppendix.map((entry, idx) => {
            const dp = entry.data_pengecekan || {};
            const puText = (dp.pengecekan_umum || [])
                .map((u) => {
                    const extra = u.catatan || u.uraian ? ` (${cleanTextForPdf(u.catatan || u.uraian)})` : "";
                    return `${cleanTextForPdf(u.label)}: ${cleanTextForPdf(u.status || "-")}${extra}`;
                })
                .join(" | ");
            const lkText = (dp.lingkungan_kerja || [])
                .map((a, aIdx) => {
                    const ket = a.uraian ? ` (${cleanTextForPdf(a.uraian)})` : "";
                    return `${aIdx + 1}. ${cleanTextForPdf(a.label)}: ${cleanTextForPdf(a.status || "Aman")}${ket}`;
                })
                .join(" | ");
            const catatan = dp.catatan_tambahan
                ? `\nCatatan: ${cleanMultilineTextForPdf(dp.catatan_tambahan)}`
                : "";

            return [
                String(idx + 1),
                `${entry.jam}\nCek: ${entry.waktu_cek}\n${formatTanggalTanpaHari(entry.tanggal)}`,
                `${entry.petugas}\n(${entry.kondisi} • ${entry.cuaca})`,
                puText || "-",
                `${lkText || "-"}${catatan}`,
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
                fontSize: 7.1,
                textColor: [15, 23, 42],
                lineColor: [148, 163, 184],
                lineWidth: 0.2,
                cellPadding: { top: 1.5, right: 1.6, bottom: 1.5, left: 1.6 },
                valign: "top",
            },
            headStyles: {
                fillColor: [15, 118, 110],
                textColor: [255, 255, 255],
                fontStyle: "bold",
                halign: "center",
                valign: "middle",
                fontSize: 7.5,
            },
            head: [[
                "No",
                "Jam & Waktu Cek",
                "Petugas & Status",
                "Rincian Pengecekan Umum",
                "Rincian 21 Area Lingkungan Kerja & Catatan",
            ]],
            body: checklistRows,
            columnStyles: {
                0: { cellWidth: 9, halign: "center", fontStyle: "bold" },
                1: { cellWidth: 34, halign: "center", fontStyle: "bold" },
                2: { cellWidth: 38, halign: "left" },
                3: { cellWidth: 74, halign: "left" },
                4: { cellWidth: 118, halign: "left" },
            },
        });

        y = doc.lastAutoTable.finalY + 10;
    }

    // ─── BLOK TANDA TANGAN PENGESAHAN ─────────────────────────────────────────
    const signersSecurity =
        securityNameList.length > 0
            ? securityNameList.map((nama, idx) => ({
                  role: securityNameList.length > 1 ? `Petugas Keamanan ${idx + 1},` : "Petugas Keamanan,",
                  name: nama,
              }))
            : [{ role: "Petugas Keamanan,", name: "" }];

    const namaKepalaSppg = cleanTextForPdf(
        pejabatSppg?.kepala_sppg ||
            unitSppg?.nama_kepala_sppg ||
            unitSppg?.nama_kepala ||
            unitSppg?.kepala_sppg ||
            "",
    );
    const kepalaSigner = {
        role: "Kepala SPPG,",
        name: namaKepalaSppg || "Kepala SPPG",
        isKepala: true,
    };

    const kotaLokasi = cleanTextForPdf(
        activeKop?.kabupaten || unitSppg?.kabupaten || unitSppg?.kecamatan || "Buleleng",
    );
    const tglSign = isMultiDay ? (lastDay?.tanggal || tglUtama) : tglUtama;

    const allSigners = [...signersSecurity, kepalaSigner];
    const rowsOfSigners = [];
    if (allSigners.length <= 5) {
        rowsOfSigners.push(allSigners);
    } else {
        for (let i = 0; i < signersSecurity.length; i += 4) {
            rowsOfSigners.push(signersSecurity.slice(i, i + 4));
        }
        rowsOfSigners.push([kepalaSigner]);
    }

    const neededSignHeight = rowsOfSigners.length * 33 + 6;
    if (y + neededSignHeight > maxY) {
        doc.addPage("a4", "landscape");
        y = marginTop + 4;
    }

    rowsOfSigners.forEach((rowItems, rIdx) => {
        const cols = rowItems.length;
        const colW = contentW / cols;
        const topRowY = y;

        rowItems.forEach((signer, cIdx) => {
            const cx = marginX + colW * cIdx + colW / 2;

            doc.setTextColor(15, 23, 42);
            doc.setFont("times", "normal");
            doc.setFontSize(8.8);

            if (signer.isKepala) {
                doc.text(`${kotaLokasi}, ${formatTanggalTanpaHari(tglSign)}`, cx, topRowY, {
                    align: "center",
                });
                doc.text("Mengetahui,", cx, topRowY + 4.2, { align: "center" });
            } else if (rIdx === 0 && cIdx === 0) {
                doc.text("Dilaporkan Oleh,", cx, topRowY + 4.2, { align: "center" });
            }

            doc.setFont("times", "bold");
            doc.setFontSize(8.8);
            doc.text(signer.role, cx, topRowY + 8.8, { align: "center" });

            const displayName = signer.name
                ? `( ${signer.name} )`
                : "( ............................................ )";
            const wrappedName = doc.splitTextToSize(displayName, colW - 6);
            doc.text(wrappedName, cx, topRowY + 26.5, { align: "center" });
        });

        y += 33;
    });

    // ─── FOOTER DINAMIS NAMA SPPG & RENTANG TANGGAL ───────────────────────────
    const formattedDDMMYYYY1 = formatDDMMYYYY(tglUtama) || String(tglUtama || "Harian");
    const formattedDDMMYYYY2 = formatDDMMYYYY(tglAkhirShift);
    const footerDateRange = formattedDDMMYYYY2
        ? `${formattedDDMMYYYY1} s/d ${formattedDDMMYYYY2}`
        : formattedDDMMYYYY1;
    const footerSppgName = cleanTextForPdf(
        unitSppg?.nama || activeKop?.nama_instansi_1 || "SPPG",
    );

    const totalPages = doc.getNumberOfPages();
    for (let p = 1; p <= totalPages; p++) {
        doc.setPage(p);
        doc.setFont("times", "italic");
        doc.setFontSize(7.8);
        doc.setTextColor(100, 116, 139);
        doc.text(
            `${footerSppgName} • Laporan Mutasi Keamanan 24 Jam (${footerDateRange})`,
            marginX,
            pageHeight - 6,
        );
        doc.text(
            `Halaman ${p} dari ${totalPages}`,
            pageWidth - marginX,
            pageHeight - 6,
            { align: "right" },
        );
    }

    const fileName = periodeInfo?.nomor_periode
        ? `Laporan Mutasi Keamanan SPPG Periode ${periodeInfo.nomor_periode} (${formattedDDMMYYYY1} s_d ${formattedDDMMYYYY2}).pdf`
        : formattedDDMMYYYY2
          ? `Laporan Mutasi Keamanan SPPG ${formattedDDMMYYYY1} s_d ${formattedDDMMYYYY2}.pdf`
          : `Laporan Mutasi Keamanan SPPG ${formattedDDMMYYYY1}.pdf`;
    doc.save(fileName);
    return fileName;
}
