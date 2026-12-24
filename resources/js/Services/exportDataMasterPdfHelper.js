import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { drawKopSppgPdf } from "@/Services/exportLaporanPenggunaanDanaPdfHelper";

function todayDdMmYyyy() {
    const now = new Date();
    const dd = String(now.getDate()).padStart(2, "0");
    const mm = String(now.getMonth() + 1).padStart(2, "0");
    const yyyy = now.getFullYear();
    return `${dd}-${mm}-${yyyy}`;
}

function nowWitaTimestamp() {
    const now = new Date();
    try {
        const parts = new Intl.DateTimeFormat("en-GB", {
            timeZone: "Asia/Makassar",
            day: "2-digit",
            month: "2-digit",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit",
            hour12: false,
        }).formatToParts(now);
        const get = (t) => parts.find((p) => p.type === t)?.value || "00";
        return `${get("day")}-${get("month")}-${get("year")} ${get("hour")}:${get("minute")}:${get("second")} WITA`;
    } catch {
        const hh = String(now.getHours()).padStart(2, "0");
        const mi = String(now.getMinutes()).padStart(2, "0");
        const ss = String(now.getSeconds()).padStart(2, "0");
        return `${todayDdMmYyyy()} ${hh}:${mi}:${ss} WITA`;
    }
}

function extractWitaYmd(dateStr) {
    if (!dateStr) return "";
    const raw = String(dateStr).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
        return raw;
    }
    const d = new Date(raw);
    if (Number.isNaN(d.getTime())) {
        return raw.substring(0, 10);
    }
    try {
        return new Intl.DateTimeFormat("en-CA", {
            timeZone: "Asia/Makassar",
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
        }).format(d);
    } catch {
        const dd = String(d.getDate()).padStart(2, "0");
        const mm = String(d.getMonth() + 1).padStart(2, "0");
        return `${d.getFullYear()}-${mm}-${dd}`;
    }
}

function formatYmd(dateStr) {
    const ymd = extractWitaYmd(dateStr);
    return ymd || "-";
}

function formatIndoDate(dateStr) {
    const ymd = extractWitaYmd(dateStr);
    if (!ymd) return "-";
    const parts = ymd.split("-");
    if (parts.length !== 3) return String(dateStr);
    const months = [
        "Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember",
    ];
    const mIdx = Number(parts[1]) - 1;
    if (mIdx < 0 || mIdx > 11) return ymd;
    return `${parts[2]} ${months[mIdx]} ${parts[0]}`;
}

function formatRp(val) {
    const num = Number(val || 0);
    // Gunakan non-breaking space agar "Rp" tidak terpisah baris dengan angkanya
    return "Rp\u00A0" + new Intl.NumberFormat("id-ID").format(Math.round(num));
}

function formatPhonePlus62(raw) {
    const digits = String(raw || "").replace(/\D+/g, "");
    if (!digits) return "-";
    if (digits.startsWith("08")) return "+62" + digits.slice(1);
    if (digits.startsWith("8")) return "+62" + digits;
    if (digits.startsWith("62")) return "+" + digits;
    return "+" + digits;
}

function computeAgeYears(tglLahir) {
    const ymd = extractWitaYmd(tglLahir);
    if (!ymd) return "-";
    const d = new Date(ymd + "T00:00:00");
    if (Number.isNaN(d.getTime())) return "-";
    const now = new Date();
    let age = now.getFullYear() - d.getFullYear();
    const m = now.getMonth() - d.getMonth();
    if (m < 0 || (m === 0 && now.getDate() < d.getDate())) {
        age--;
    }
    return age >= 0 ? age : "-";
}

function haversineKm(lat1, lon1, lat2, lon2) {
    const a1 = Number(lat1);
    const o1 = Number(lon1);
    const a2 = Number(lat2);
    const o2 = Number(lon2);
    if (!Number.isFinite(a1) || !Number.isFinite(o1) || !Number.isFinite(a2) || !Number.isFinite(o2)) {
        return null;
    }
    const R = 6371;
    const dLat = ((a2 - a1) * Math.PI) / 180;
    const dLon = ((o2 - o1) * Math.PI) / 180;
    const x =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos((a1 * Math.PI) / 180) *
            Math.cos((a2 * Math.PI) / 180) *
            Math.sin(dLon / 2) *
            Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(x), Math.sqrt(1 - x));
    return Math.round(R * c * 100) / 100;
}

function isPosyanduKategori(kategori) {
    const k = String(kategori || "").toLowerCase();
    return k.includes("posyandu") || k.includes("bumil") || k.includes("busui") || k.includes("balita");
}

function parseKpmAlergiItems(kpm) {
    const raw = kpm?.keterangan_alergi;
    const items = [];
    if (Array.isArray(raw)) {
        raw.forEach((entry) => {
            if (entry && typeof entry === "object") {
                const jenis = String(entry.jenis_alergi || entry.nama_alergen || entry.nama || "").trim();
                const pk = Number(entry.porsi_kecil ?? entry.alergi_porsi_kecil ?? 0);
                const pb = Number(entry.porsi_besar ?? entry.alergi_porsi_besar ?? 0);
                if (jenis || pk > 0 || pb > 0) {
                    items.push({ jenis_alergi: jenis || "-", porsi_kecil: pk, porsi_besar: pb, total: pk + pb });
                }
            }
        });
    }
    if (items.length === 0) {
        const pk = Number(kpm?.alergi_porsi_kecil ?? 0);
        const pb = Number(kpm?.alergi_porsi_besar ?? 0);
        if (pk > 0 || pb > 0) {
            items.push({
                jenis_alergi: typeof raw === "string" && raw.trim() ? raw.trim() : "Alergi Khusus",
                porsi_kecil: pk,
                porsi_besar: pb,
                total: pk + pb,
            });
        }
    }
    return items;
}

function safeUnitFileName(unitSppg) {
    return String(unitSppg?.nama || "SIPEGE")
        .replace(/[\\/:*?"<>|]+/g, " ")
        .replace(/\s+/g, " ")
        .trim()
        .slice(0, 45);
}

function addPageFooters(doc, unitSppg) {
    const pageCount = doc.internal.getNumberOfPages();
    const unitName = unitSppg?.nama || "SIPEGE";
    const nowText = nowWitaTimestamp();
    for (let i = 1; i <= pageCount; i++) {
        doc.setPage(i);
        const pageW = doc.internal.pageSize.getWidth();
        const pageH = doc.internal.pageSize.getHeight();
        doc.setFont("helvetica", "normal");
        doc.setFontSize(7.5);
        doc.setTextColor(100, 116, 139);
        doc.text(`Dicetak melalui SIPEGE — ${unitName} (${nowText})`, 12, pageH - 8);
        doc.text(`Halaman ${i} dari ${pageCount}`, pageW - 12, pageH - 8, { align: "right" });
    }
    doc.setTextColor(15, 23, 42);
}

async function createBaseDoc({ orientation = "landscape", title, subtitle, summaryItems = [], unitSppg = null, kopConfig = null }) {
    const doc = new jsPDF({ orientation, unit: "mm", format: "a4" });
    const pageW = doc.internal.pageSize.getWidth();
    const margin = 12;

    let y = await drawKopSppgPdf(doc, kopConfig, unitSppg);
    y += 5;

    doc.setFont("helvetica", "bold");
    doc.setFontSize(12);
    doc.setTextColor(15, 23, 42);
    doc.text(title.toUpperCase(), pageW / 2, y, { align: "center" });
    y += 5.5;

    if (subtitle) {
        doc.setFont("helvetica", "normal");
        doc.setFontSize(8.5);
        doc.setTextColor(71, 85, 105);
        doc.text(subtitle, pageW / 2, y, { align: "center" });
        y += 5.5;
    }

    if (summaryItems.length > 0) {
        const usableW = pageW - margin * 2;
        const boxW = usableW / summaryItems.length;
        const boxH = 13;
        doc.setDrawColor(226, 232, 240);
        doc.setFillColor(248, 250, 252);
        doc.roundedRect(margin, y, usableW, boxH, 1.5, 1.5, "FD");

        summaryItems.forEach((item, idx) => {
            const bx = margin + idx * boxW;
            if (idx > 0) {
                doc.line(bx, y + 2, bx, y + boxH - 2);
            }
            doc.setFont("helvetica", "normal");
            doc.setFontSize(7);
            doc.setTextColor(100, 116, 139);
            doc.text(String(item.label || ""), bx + 3, y + 4.8);

            doc.setFont("helvetica", "bold");
            doc.setFontSize(8.5);
            doc.setTextColor(15, 23, 42);
            doc.text(String(item.value ?? "-"), bx + 3, y + 10);
        });
        y += boxH + 7;
    }

    return { doc, startY: y, margin };
}

function drawSectionHeading(doc, text, margin, y) {
    const pageH = doc.internal.pageSize.getHeight();
    if (y > pageH - 36) {
        doc.addPage();
        y = 14;
    }
    doc.setFont("helvetica", "bold");
    doc.setFontSize(9.5);
    doc.setTextColor(30, 58, 138);
    doc.text(text, margin, y);
    return y + 3.5;
}

// ─── 1. PETUGAS (Tanpa kolom Urutan, Aktif & Nonaktif terpisah, Total Pendapatan) ──
export async function exportPetugasPdf(petugasList = [], unitSppg = null, asOfDate = null, kopConfig = null) {
    const list = Array.isArray(petugasList) ? petugasList : [];
    const aktif = list.filter((p) => String(p.status || "Aktif") === "Aktif");
    const nonaktif = list.filter((p) => String(p.status || "Aktif") !== "Aktif");
    const totalPendapatan = aktif.reduce(
        (acc, p) => acc + Number(p.gaji_harian_bgn || 0) + Number(p.bonus_harian_mitra || 0),
        0
    );

    const { doc, startY, margin } = await createBaseDoc({
        orientation: "landscape",
        title: "Data Master Petugas SPPG",
        subtitle: asOfDate ? `Data per tanggal: ${formatIndoDate(asOfDate)}` : "",
        summaryItems: [
            { label: "Total Petugas", value: `${list.length} Orang` },
            { label: "Petugas Aktif", value: `${aktif.length} Orang` },
            { label: "Petugas Nonaktif", value: `${nonaktif.length} Orang` },
            { label: "Total Pendapatan", value: formatRp(totalPendapatan) },
        ],
        unitSppg,
        kopConfig,
    });

    const renderPetugasGroup = (groupList, sectionPrefix, groupLabel, startAtY) => {
        let curY = drawSectionHeading(doc, `${sectionPrefix}1. ${groupLabel} — IDENTITAS & KONTAK`, margin, startAtY);
        const rowsA = groupList.map((p, idx) => [
            idx + 1,
            p.nama || "-",
            p.nik || "-",
            p.jenis_kelamin || "-",
            p.tempat_lahir || "-",
            formatYmd(p.tanggal_lahir),
            computeAgeYears(p.tanggal_lahir),
            formatPhonePlus62(p.no_telp),
            p.email || "-",
            p.alamat || "-",
        ]);

        autoTable(doc, {
            startY: curY,
            margin: { left: margin, right: margin, bottom: 14 },
            head: [["No", "Nama Lengkap", "NIK", "JK (L/P)", "Tempat Lahir", "Tgl Lahir", "Umur", "No. Telp / WA", "Email", "Alamat Lengkap"]],
            body: rowsA.length > 0 ? rowsA : [["-", `Tidak ada data ${groupLabel.toLowerCase()}.`, "-", "-", "-", "-", "-", "-", "-", "-"]],
            theme: "grid",
            styles: { fontSize: 7.2, cellPadding: 2, valign: "top", textColor: [15, 23, 42] },
            headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
            columnStyles: {
                0: { halign: "center", cellWidth: 8 },
                2: { cellWidth: 28 },
                3: { halign: "center", cellWidth: 13 },
                5: { halign: "center", cellWidth: 20 },
                6: { halign: "center", cellWidth: 11 },
                7: { cellWidth: 28 },
            },
        });

        curY = (doc.lastAutoTable?.finalY || curY) + 10;
        curY = drawSectionHeading(doc, `${sectionPrefix}2. ${groupLabel} — JABATAN, REKENING & PENDAPATAN`, margin, curY);
        const rowsB = groupList.map((p, idx) => {
            const gaji = Number(p.gaji_harian_bgn || 0);
            const bonus = Number(p.bonus_harian_mitra || 0);
            const bpjs = Number(p.iuran_bpjs_tk || 0);
            const total = gaji + bonus;
            return [
                idx + 1,
                p.nama || "-",
                p.jabatan || "-",
                p.jam_kerja || "-",
                p.jenis_bank || "-",
                p.nomor_rekening || "-",
                formatRp(gaji),
                formatRp(bonus),
                formatRp(bpjs),
                formatRp(total),
                p.status || "Aktif",
                formatYmd(p.tanggal_mulai_aktif),
                formatYmd(p.tanggal_nonaktif),
                p.keterangan || "-",
            ];
        });

        autoTable(doc, {
            startY: curY,
            margin: { left: margin, right: margin, bottom: 14 },
            head: [["No", "Nama Lengkap", "Jabatan", "Jam Kerja", "Bank", "No. Rekening", "Gaji BGN", "Bonus Mitra", "BPJS TK", "Total Harian", "Status", "Mulai Aktif", "Nonaktif", "Keterangan"]],
            body: rowsB.length > 0 ? rowsB : [["-", `Tidak ada data ${groupLabel.toLowerCase()}.`, "-", "-", "-", "-", "-", "-", "-", "-", "-", "-", "-", "-"]],
            theme: "grid",
            styles: { fontSize: 6.9, cellPadding: 1.9, valign: "top", textColor: [15, 23, 42] },
            headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
            columnStyles: {
                0: { halign: "center", cellWidth: 8 },
                3: { halign: "center", cellWidth: 20 },
                5: { cellWidth: 24 },
                6: { halign: "right", cellWidth: 21 },
                7: { halign: "right", cellWidth: 21 },
                8: { halign: "right", cellWidth: 20 },
                9: { halign: "right", cellWidth: 22 },
                10: { halign: "center", cellWidth: 14 },
                11: { halign: "center", cellWidth: 19 },
                12: { halign: "center", cellWidth: 19 },
            },
        });

        return (doc.lastAutoTable?.finalY || curY) + 11;
    };

    let y = renderPetugasGroup(aktif, "A.", "PETUGAS AKTIF", startY);
    if (nonaktif.length > 0) {
        renderPetugasGroup(nonaktif, "B.", "PETUGAS NONAKTIF", y);
    }

    addPageFooters(doc, unitSppg);
    doc.save(`Data Petugas ${safeUnitFileName(unitSppg)} ${todayDdMmYyyy()}.pdf`);
}

// ─── 2. KATEGORI KPM (Tanpa Urutan, 100% sesuai field Kategori KPM) ───────────
export async function exportKategoriKpmPdf(kategoriList = [], unitSppg = null, kopConfig = null) {
    const list = Array.isArray(kategoriList) ? kategoriList : [];
    const aktifCount = list.filter((k) => String(k.status || "Aktif").toLowerCase() === "aktif" || k.is_aktif === true).length;
    const pkCount = list.filter((k) => k.jenis_porsi === "Porsi Kecil").length;
    const pbCount = list.filter((k) => k.jenis_porsi === "Porsi Besar").length;

    const { doc, startY, margin } = await createBaseDoc({
        orientation: "portrait",
        title: "Data Master Kategori KPM",
        subtitle: "",
        summaryItems: [
            { label: "Total Kategori", value: `${list.length} Kategori` },
            { label: "Kategori Aktif", value: `${aktifCount} Kategori` },
            { label: "Porsi Kecil", value: `${pkCount} Kategori` },
            { label: "Porsi Besar", value: `${pbCount} Kategori` },
        ],
        unitSppg,
        kopConfig,
    });

    const rows = list.map((k, idx) => [
        idx + 1,
        k.nama || "-",
        formatRp(k.pagu_per_porsi ?? 0),
        k.jenis_porsi || "-",
        k.keterangan || "-",
        k.status || (k.is_aktif !== false ? "Aktif" : "Nonaktif"),
    ]);

    autoTable(doc, {
        startY,
        margin: { left: margin, right: margin, bottom: 14 },
        head: [["No", "Nama Kategori KPM", "Pagu per Porsi (Rp)", "Tipe Porsi", "Deskripsi / Sasaran", "Status"]],
        body: rows.length > 0 ? rows : [["-", "Belum ada data kategori KPM.", "-", "-", "-", "-"]],
        theme: "grid",
        styles: { fontSize: 8, cellPadding: 2.4, valign: "top", textColor: [15, 23, 42] },
        headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
        columnStyles: {
            0: { halign: "center", cellWidth: 10 },
            2: { halign: "right", cellWidth: 32 },
            3: { halign: "center", cellWidth: 25 },
            5: { halign: "center", cellWidth: 18 },
        },
    });

    addPageFooters(doc, unitSppg);
    doc.save(`Data Kategori KPM ${safeUnitFileName(unitSppg)} ${todayDdMmYyyy()}.pdf`);
}

// ─── 3. DAFTAR KPM (Identitas, Wilayah, Sub Kategori, Alergi Detail, Rekap Jenis & Total Akhir) ─
export async function exportDaftarKpmPdf(kelompokList = [], unitSppg = null, asOfDate = null, kopConfig = null) {
    const list = Array.isArray(kelompokList) ? kelompokList : [];
    const aktif = list.filter((k) => k.is_aktif !== false);
    const nonaktif = list.filter((k) => k.is_aktif === false);
    const totalPk = aktif.reduce((acc, k) => acc + Number(k.total_porsi_kecil ?? 0), 0);
    const totalPb = aktif.reduce((acc, k) => acc + Number(k.total_porsi_besar ?? 0), 0);
    const totalPenerima = aktif.reduce((acc, k) => acc + Number(k.total_penerima ?? 0), 0);

    const { doc, startY, margin } = await createBaseDoc({
        orientation: "landscape",
        title: "Data Master Daftar Penerima Manfaat (KPM)",
        subtitle: asOfDate ? `Data per tanggal: ${formatIndoDate(asOfDate)}` : "",
        summaryItems: [
            { label: "Total KPM Terdaftar", value: `${list.length} Satuan` },
            { label: "KPM Aktif", value: `${aktif.length} Satuan` },
            { label: "KPM Nonaktif", value: `${nonaktif.length} Satuan` },
            { label: "Total Porsi Kecil (Aktif)", value: `${new Intl.NumberFormat("id-ID").format(totalPk)} Porsi` },
            { label: "Total Porsi Besar (Aktif)", value: `${new Intl.NumberFormat("id-ID").format(totalPb)} Porsi` },
            { label: "Total Penerima (Aktif)", value: `${new Intl.NumberFormat("id-ID").format(totalPenerima)} Porsi` },
        ],
        unitSppg,
        kopConfig,
    });

    const renderKpmGroupTables = (groupList, sectionPrefix, groupLabel, startAtY) => {
        // Tabel 1: Identitas, Kepala & PIC KPM
        let curY = drawSectionHeading(doc, `${sectionPrefix}1. ${groupLabel} — IDENTITAS, LEGALITAS, KEPALA & PIC PENERIMA MANFAAT`, margin, startAtY);
        const rowsA = groupList.map((k, idx) => [
            idx + 1,
            k.nama_kelompok || "-",
            k.kategori || "-",
            k.jenis_kepemilikan || "-",
            k.tipe_identitas || "-",
            k.kode_identitas || "-",
            k.is_aktif !== false ? "Aktif" : "Nonaktif",
            k.nama_kepala || "-",
            k.email_kepala || "-",
            formatPhonePlus62(k.telepon_kepala),
            k.nama_pic || "-",
            k.email_pic || "-",
            formatPhonePlus62(k.telepon_pic),
        ]);

        autoTable(doc, {
            startY: curY,
            margin: { left: margin, right: margin, bottom: 14 },
            head: [["No", "Nama Kelompok / Satuan", "Kategori", "Kepemilikan", "Tipe ID", "Kode ID", "Status", "Nama Kepala", "Email Kepala", "Telp Kepala", "Nama PIC", "Email PIC", "Telp PIC"]],
            body: rowsA.length > 0 ? rowsA : [["-", `Belum ada data ${groupLabel.toLowerCase()}.`, "-", "-", "-", "-", "-", "-", "-", "-", "-", "-", "-"]],
            theme: "grid",
            styles: { fontSize: 6.7, cellPadding: 1.8, valign: "top", textColor: [15, 23, 42] },
            headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
            columnStyles: {
                0: { halign: "center", cellWidth: 7 },
                4: { halign: "center", cellWidth: 17 },
                5: { halign: "center", cellWidth: 19 },
                6: { halign: "center", cellWidth: 14 },
                9: { cellWidth: 25 },
                12: { cellWidth: 25 },
            },
        });

        // Tabel 2: Wilayah, Geospasial, Rekening, Alergi & Rekap Porsi
        curY = (doc.lastAutoTable?.finalY || curY) + 10;
        curY = drawSectionHeading(doc, `${sectionPrefix}2. ${groupLabel} — WILAYAH, GEOSPASIAL, REKENING, ALERGI & REKAP PORSI KPM`, margin, curY);
        const rowsB = groupList.map((k, idx) => {
            const jarak = haversineKm(unitSppg?.latitude, unitSppg?.longitude, k.latitude, k.longitude);
            const alergiItems = parseKpmAlergiItems(k);
            const alergiSummary = alergiItems.length > 0
                ? alergiItems.map((a) => `${a.jenis_alergi} (PK:${a.porsi_kecil}, PB:${a.porsi_besar})`).join("; ")
                : "-";
            return [
                idx + 1,
                k.nama_kelompok || "-",
                [k.provinsi, k.kabupaten, k.kecamatan, k.desa_kelurahan].filter(Boolean).join(", ") || "-",
                k.kode_pos || "-",
                k.alamat_lengkap || "-",
                (k.latitude && k.longitude) ? `${k.latitude}, ${k.longitude}` : "-",
                jarak !== null ? `${jarak} km` : "-",
                `${k.nama_bank || "-"} / ${k.nomor_rekening || "-"}\na.n. ${k.nama_pemilik_rekening || "-"}`,
                k.jumlah_kader ?? 0,
                `${k.alergi_porsi_kecil ?? 0} / ${k.alergi_porsi_besar ?? 0}\n${alergiSummary}`,
                k.total_laki_laki ?? 0,
                k.total_perempuan ?? 0,
                k.total_porsi_kecil ?? 0,
                k.total_porsi_besar ?? 0,
                k.total_penerima ?? 0,
            ];
        });

        autoTable(doc, {
            startY: curY,
            margin: { left: margin, right: margin, bottom: 14 },
            head: [["No", "Nama Kelompok", "Prov/Kab/Kec/Desa", "Kd Pos", "Alamat Lengkap", "Koordinat", "Jarak", "Rekening Bank", "Kader", "Alergi (PK/PB)", "L", "P", "PK", "PB", "Total"]],
            body: rowsB.length > 0 ? rowsB : [["-", `Belum ada data ${groupLabel.toLowerCase()}.`, "-", "-", "-", "-", "-", "-", "-", "-", "-", "-", "-", "-", "-"]],
            theme: "grid",
            styles: { fontSize: 6.7, cellPadding: 1.7, valign: "top", textColor: [15, 23, 42] },
            headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
            columnStyles: {
                0: { halign: "center", cellWidth: 7 },
                3: { halign: "center", cellWidth: 12 },
                6: { halign: "center", cellWidth: 14 },
                8: { halign: "center", cellWidth: 10 },
                10: { halign: "right", cellWidth: 9 },
                11: { halign: "right", cellWidth: 9 },
                12: { halign: "right", cellWidth: 10 },
                13: { halign: "right", cellWidth: 10 },
                14: { halign: "right", cellWidth: 11 },
            },
        });

        // Tabel 3: Rincian Sub Kategori & Porsi per KPM
        const rincianRows = [];
        let rNo = 1;
        groupList.forEach((k) => {
            if (Array.isArray(k.rincian) && k.rincian.length > 0) {
                k.rincian.forEach((r) => {
                    const jl = Number(r.jumlah_laki_laki ?? 0);
                    const jp = Number(r.jumlah_perempuan ?? 0);
                    rincianRows.push([
                        rNo++,
                        k.nama_kelompok || "-",
                        r.sub_kategori || "-",
                        r.jenis_porsi || "-",
                        r.waktu_batas_makan || "-",
                        jl,
                        jp,
                        jl + jp,
                    ]);
                });
            }
        });

        if (rincianRows.length > 0) {
            curY = (doc.lastAutoTable?.finalY || curY) + 10;
            curY = drawSectionHeading(doc, `${sectionPrefix}3. ${groupLabel} — RINCIAN SUB KATEGORI, BATAS MAKAN & PORSI PER KPM`, margin, curY);
            autoTable(doc, {
                startY: curY,
                margin: { left: margin, right: margin, bottom: 14 },
                head: [["No", "Nama Kelompok / Satuan", "Sub Kategori", "Jenis Porsi", "Waktu Batas Makan", "Jumlah Laki-Laki", "Jumlah Perempuan", "Total Porsi"]],
                body: rincianRows,
                theme: "grid",
                styles: { fontSize: 7.3, cellPadding: 2, valign: "top", textColor: [15, 23, 42] },
                headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
                columnStyles: {
                    0: { halign: "center", cellWidth: 9 },
                    4: { halign: "center", cellWidth: 26 },
                    5: { halign: "right", cellWidth: 22 },
                    6: { halign: "right", cellWidth: 22 },
                    7: { halign: "right", cellWidth: 20 },
                },
            });
        }

        // Tabel 4: Rincian Alergi per Sekolah / KPM
        const alergiRows = [];
        let aNo = 1;
        groupList.forEach((k) => {
            const items = parseKpmAlergiItems(k);
            items.forEach((a) => {
                alergiRows.push([
                    aNo++,
                    k.nama_kelompok || "-",
                    k.kategori || "-",
                    a.jenis_alergi,
                    a.porsi_kecil,
                    a.porsi_besar,
                    a.total,
                ]);
            });
        });

        curY = (doc.lastAutoTable?.finalY || curY) + 10;
        curY = drawSectionHeading(doc, `${sectionPrefix}4. ${groupLabel} — RINCIAN ALERGI / PANTANGAN PER SEKOLAH & SATUAN KPM`, margin, curY);
        autoTable(doc, {
            startY: curY,
            margin: { left: margin, right: margin, bottom: 14 },
            head: [["No", "Nama Kelompok / Satuan", "Kategori", "Jenis Alergi / Pantangan", "Alergi Porsi Kecil", "Alergi Porsi Besar", "Total Porsi Alergi"]],
            body: alergiRows.length > 0 ? alergiRows : [["-", `Tidak ada data alergi tercatat pada ${groupLabel.toLowerCase()}.`, "-", "-", 0, 0, 0]],
            theme: "grid",
            styles: { fontSize: 7.4, cellPadding: 2, valign: "top", textColor: [15, 23, 42] },
            headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
            columnStyles: {
                0: { halign: "center", cellWidth: 9 },
                2: { halign: "center", cellWidth: 24 },
                4: { halign: "right", cellWidth: 28 },
                5: { halign: "right", cellWidth: 28 },
                6: { halign: "right", cellWidth: 28 },
            },
        });

        // Tabel 5: Rekapitulasi Jenis & Jumlah PM per Kategori + Klasifikasi + Total Akhir
        const katMap = new Map();
        let pendSatuan = 0;
        let pendPk = 0;
        let pendPb = 0;
        let pendTot = 0;
        let posSatuan = 0;
        let posPk = 0;
        let posPb = 0;
        let posTot = 0;

        groupList.forEach((k) => {
            const katName = String(k.kategori || "Lainnya").trim() || "Lainnya";
            const pk = Number(k.total_porsi_kecil ?? 0);
            const pb = Number(k.total_porsi_besar ?? 0);
            const tot = Number(k.total_penerima ?? (pk + pb));
            const cur = katMap.get(katName) || { kategori: katName, klasifikasi: isPosyanduKategori(katName) ? "Posyandu / Non-Pendidikan" : "Satuan Pendidikan", jumlahTitik: 0, pk: 0, pb: 0, tot: 0 };
            cur.jumlahTitik += 1;
            cur.pk += pk;
            cur.pb += pb;
            cur.tot += tot;
            katMap.set(katName, cur);

            if (isPosyanduKategori(katName)) {
                posSatuan += 1;
                posPk += pk;
                posPb += pb;
                posTot += tot;
            } else {
                pendSatuan += 1;
                pendPk += pk;
                pendPb += pb;
                pendTot += tot;
            }
        });

        const rekapKatRows = Array.from(katMap.values()).map((r, idx) => [
            idx + 1,
            r.kategori,
            r.klasifikasi,
            r.jumlahTitik,
            r.pk,
            r.pb,
            r.tot,
        ]);
        rekapKatRows.push([
            "",
            `TOTAL AKHIR (${groupLabel})`,
            `Satuan Pendidikan: ${pendSatuan}  |  Posyandu: ${posSatuan}`,
            groupList.length,
            pendPk + posPk,
            pendPb + posPb,
            pendTot + posTot,
        ]);

        curY = (doc.lastAutoTable?.finalY || curY) + 10;
        curY = drawSectionHeading(doc, `${sectionPrefix}5. ${groupLabel} — REKAPITULASI JENIS & JUMLAH PENERIMA MANFAAT`, margin, curY);
        autoTable(doc, {
            startY: curY,
            margin: { left: margin, right: margin, bottom: 14 },
            head: [["No", "Kategori PM", "Klasifikasi", "Jumlah Titik / Satuan", "Porsi Kecil", "Porsi Besar", "Total Penerima"]],
            body: rekapKatRows,
            theme: "grid",
            styles: { fontSize: 7.6, cellPadding: 2.1, valign: "middle", textColor: [15, 23, 42] },
            headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
            columnStyles: {
                0: { halign: "center", cellWidth: 10 },
                3: { halign: "right", cellWidth: 32 },
                4: { halign: "right", cellWidth: 26 },
                5: { halign: "right", cellWidth: 26 },
                6: { halign: "right", cellWidth: 28 },
            },
            didParseCell: (data) => {
                if (data.row.index === rekapKatRows.length - 1) {
                    data.cell.styles.fontStyle = "bold";
                    data.cell.styles.fillColor = [239, 246, 255];
                }
            },
        });

        return (doc.lastAutoTable?.finalY || curY) + 12;
    };

    const nextY = renderKpmGroupTables(aktif, "A.", "KPM AKTIF", startY);
    if (nonaktif.length > 0) {
        renderKpmGroupTables(nonaktif, "B.", "KPM NONAKTIF", nextY);
    }

    addPageFooters(doc, unitSppg);
    doc.save(`Data Daftar KPM ${safeUnitFileName(unitSppg)} ${todayDdMmYyyy()}.pdf`);
}

// ─── 4. SUPPLIER (100% sesuai SupplierExcelService::DETAIL_COLUMNS) ─────────
export async function exportSupplierPdf(suppliers = [], unitSppg = null, asOfDate = null, kopConfig = null) {
    const list = Array.isArray(suppliers) ? suppliers : [];
    const aktif = list.filter((s) => s.is_aktif !== false && s.is_aktif !== 0);
    const pksCount = list.filter((s) => Boolean(s.pks_file_uuid || s.pks_file)).length;

    const { doc, startY, margin } = await createBaseDoc({
        orientation: "landscape",
        title: "Data Master Supplier Rekanan SPPG",
        subtitle: asOfDate ? `Data per tanggal: ${formatIndoDate(asOfDate)}` : "",
        summaryItems: [
            { label: "Total Supplier", value: `${list.length} Rekanan` },
            { label: "Supplier Aktif", value: `${aktif.length} Rekanan` },
            { label: "Supplier Nonaktif", value: `${list.length - aktif.length} Rekanan` },
            { label: "PKS Terunggah", value: `${pksCount} / ${list.length}` },
        ],
        unitSppg,
        kopConfig,
    });

    let y = drawSectionHeading(doc, "A. LEGALITAS & IDENTITAS SUPPLIER", margin, startY);
    const rowsA = list.map((s, idx) => [
        idx + 1,
        s.jenis_supplier || "-",
        s.jenis_usaha || (s.jenis_supplier === "UMKM" ? "Perorangan" : "Badan Usaha"),
        s.nib || "-",
        s.nama_sesuai_nib || "-",
        s.npwp || "-",
        s.nama_usaha || "-",
        s.nama_pemilik || "-",
        s.nik_pemilik || "-",
        formatPhonePlus62(s.no_telp),
    ]);

    autoTable(doc, {
        startY: y,
        margin: { left: margin, right: margin, bottom: 14 },
        head: [["No", "Jenis Supplier", "Jenis Usaha", "NIB", "Nama Sesuai NIB", "NPWP", "Nama Dagang / Usaha", "Nama Pemilik", "NIK Pemilik", "No. Telp"]],
        body: rowsA.length > 0 ? rowsA : [["-", "-", "-", "-", "-", "-", "Belum ada data supplier.", "-", "-", "-"]],
        theme: "grid",
        styles: { fontSize: 7.2, cellPadding: 2, valign: "top", textColor: [15, 23, 42] },
        headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
        columnStyles: {
            0: { halign: "center", cellWidth: 8 },
            9: { cellWidth: 28 },
        },
    });

    y = (doc.lastAutoTable?.finalY || y) + 10;
    y = drawSectionHeading(doc, "B. KOMODITAS, ALAMAT WILAYAH & REKENING SUPPLIER", margin, y);
    const rowsB = list.map((s, idx) => [
        idx + 1,
        s.nama_usaha || "-",
        Array.isArray(s.komoditas) && s.komoditas.length > 0 ? s.komoditas.join(", ") : "-",
        s.provinsi || "-",
        s.kabupaten || "-",
        s.kecamatan || "-",
        s.kelurahan || "-",
        s.alamat_lengkap || "-",
        s.kode_pos || "-",
        s.nama_bank || "-",
        s.nomor_rekening || "-",
        s.nama_pemilik_rekening || "-",
    ]);

    autoTable(doc, {
        startY: y,
        margin: { left: margin, right: margin, bottom: 14 },
        head: [["No", "Nama Dagang / Usaha", "Komoditas Bahan", "Provinsi", "Kabupaten", "Kecamatan", "Kelurahan", "Alamat Lengkap", "Kd Pos", "Bank", "Nomor Rekening", "Pemilik Rekening"]],
        body: rowsB.length > 0 ? rowsB : [["-", "Belum ada data supplier.", "-", "-", "-", "-", "-", "-", "-", "-", "-", "-"]],
        theme: "grid",
        styles: { fontSize: 7, cellPadding: 1.9, valign: "top", textColor: [15, 23, 42] },
        headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
        columnStyles: {
            0: { halign: "center", cellWidth: 8 },
            8: { halign: "center", cellWidth: 13 },
            10: { cellWidth: 26 },
        },
    });

    addPageFooters(doc, unitSppg);
    doc.save(`Data Supplier ${safeUnitFileName(unitSppg)} ${todayDdMmYyyy()}.pdf`);
}

// ─── 5. PERIODE (Fix status === 'aktif' lowercase) ──────────────────────────
export async function exportPeriodePdf(periodes = [], unitSppg = null, kopConfig = null) {
    const list = Array.isArray(periodes) ? periodes : [];
    const aktifCount = list.filter((p) => {
        const st = String(p.status || "").toLowerCase();
        return st === "aktif" || st === "berjalan";
    }).length;

    const { doc, startY, margin } = await createBaseDoc({
        orientation: "landscape",
        title: "Data Master Periode Operasional",
        subtitle: "",
        summaryItems: [
            { label: "Total Periode", value: `${list.length} Periode` },
            { label: "Periode Berjalan", value: `${aktifCount} Periode` },
        ],
        unitSppg,
        kopConfig,
    });

    const statusLabelMap = {
        aktif: "Sedang Berjalan",
        akan_datang: "Akan Datang",
        selesai: "Selesai",
    };

    const rows = list.map((p, idx) => {
        const sYmd = extractWitaYmd(p.tanggal_mulai);
        const eYmd = extractWitaYmd(p.tanggal_selesai);
        const s = sYmd ? new Date(sYmd + "T00:00:00") : null;
        const e = eYmd ? new Date(eYmd + "T00:00:00") : null;
        const days = s && e && !Number.isNaN(s.getTime()) && !Number.isNaN(e.getTime())
            ? Math.round((e - s) / 86400000) + 1
            : "-";
        const stKey = String(p.status || "").toLowerCase();
        return [
            idx + 1,
            p.nomor_periode || "-",
            formatYmd(p.tanggal_mulai),
            formatYmd(p.tanggal_selesai),
            p.is_penyesuaian ? "Ya" : "Tidak",
            p.tampilkan_di_list !== false ? "Ya" : "Tidak",
            statusLabelMap[stKey] || p.status || "-",
            days !== "-" ? `${days} Hari` : "-",
            p.keterangan || "-",
        ];
    });

    autoTable(doc, {
        startY,
        margin: { left: margin, right: margin, bottom: 14 },
        head: [["No", "Nomor Periode", "Tanggal Mulai", "Tanggal Selesai", "Periode Penyesuaian", "Tampilkan Di List", "Status Otomatis", "Durasi (Hari)", "Keterangan"]],
        body: rows.length > 0 ? rows : [["-", "Belum ada data periode.", "-", "-", "-", "-", "-", "-", "-"]],
        theme: "grid",
        styles: { fontSize: 7.8, cellPadding: 2.2, valign: "middle", textColor: [15, 23, 42] },
        headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
        columnStyles: {
            0: { halign: "center", cellWidth: 10 },
            1: { halign: "center", cellWidth: 22 },
            2: { halign: "center", cellWidth: 26 },
            3: { halign: "center", cellWidth: 26 },
            4: { halign: "center", cellWidth: 28 },
            5: { halign: "center", cellWidth: 26 },
            6: { halign: "center", cellWidth: 28 },
            7: { halign: "center", cellWidth: 22 },
        },
    });

    addPageFooters(doc, unitSppg);
    doc.save(`Data Periode ${safeUnitFileName(unitSppg)} ${todayDdMmYyyy()}.pdf`);
}

// ─── 6. KAS & BANK (100% sesuai KasBankExcelService::REKENING & SALDO_AWAL) ─
export async function exportKasBankPdf(rekeningList = [], saldoAwal = null, unitSppg = null, kopConfig = null) {
    const list = Array.isArray(rekeningList) ? rekeningList : [];
    const aktifCount = list.filter((r) => r.status_aktif !== false).length;

    const { doc, startY, margin } = await createBaseDoc({
        orientation: "landscape",
        title: "Data Master Kas & Bank SPPG",
        subtitle: "",
        summaryItems: [
            { label: "Total Rekening", value: `${list.length} Rekening` },
            { label: "Rekening Aktif", value: `${aktifCount} Rekening` },
            { label: "Nominal Saldo Awal", value: formatRp(saldoAwal?.nominal || 0) },
        ],
        unitSppg,
        kopConfig,
    });

    let y = drawSectionHeading(doc, "A. DAFTAR REKENING BANK", margin, startY);
    const rows = list.map((r, idx) => [
        idx + 1,
        r.jenis_bank || r.nama_bank || "-",
        r.nama_bank_lainnya || "-",
        r.nama_rekening || r.atas_nama || "-",
        r.nomor_rekening || "-",
        r.nomor_virtual_account || "-",
        r.kantor_cabang || "-",
        r.is_utama ? "Ya" : "Tidak",
        r.status_aktif !== false ? "Aktif" : "Nonaktif",
        r.keterangan || "-",
    ]);

    autoTable(doc, {
        startY: y,
        margin: { left: margin, right: margin, bottom: 14 },
        head: [["No", "Jenis Bank", "Nama Bank Lainnya", "Nama Pemilik / Rekening", "Nomor Rekening", "Nomor Virtual Account (VA)", "Kantor Cabang", "Rekening Utama", "Status", "Keterangan"]],
        body: rows.length > 0 ? rows : [["-", "Belum ada data rekening Kas & Bank.", "-", "-", "-", "-", "-", "-", "-", "-"]],
        theme: "grid",
        styles: { fontSize: 7.4, cellPadding: 2, valign: "top", textColor: [15, 23, 42] },
        headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
        columnStyles: {
            0: { halign: "center", cellWidth: 8 },
            4: { cellWidth: 28 },
            5: { cellWidth: 28 },
            7: { halign: "center", cellWidth: 20 },
            8: { halign: "center", cellWidth: 16 },
        },
    });

    y = (doc.lastAutoTable?.finalY || y) + 10;
    y = drawSectionHeading(doc, "B. SALDO AWAL KAS & BANK", margin, y);
    autoTable(doc, {
        startY: y,
        margin: { left: margin, right: margin, bottom: 14 },
        head: [["Tanggal Saldo Awal (YYYY-MM-DD)", "Nominal Saldo Awal (Rp)", "Status Kunci", "Keterangan"]],
        body: saldoAwal
            ? [[
                  formatYmd(saldoAwal.tanggal),
                  formatRp(saldoAwal.nominal || 0),
                  saldoAwal.is_locked ? "Ya" : "Tidak",
                  saldoAwal.keterangan || "-",
              ]]
            : [["-", "Rp\u00A00", "Tidak", "Belum ada saldo awal tercatat."]],
        theme: "grid",
        styles: { fontSize: 8, cellPadding: 2.3, textColor: [15, 23, 42] },
        headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
        columnStyles: {
            0: { halign: "center", cellWidth: 48 },
            1: { halign: "right", cellWidth: 44 },
            2: { halign: "center", cellWidth: 26 },
        },
    });

    addPageFooters(doc, unitSppg);
    doc.save(`Data Kas & Bank ${safeUnitFileName(unitSppg)} ${todayDdMmYyyy()}.pdf`);
}

// ─── 7. PROFIL LENGKAP SPPG (Dashboard Hero Banner) ──────────────────────────
async function fetchImageAsDataUrl(url) {
    if (!url) return null;
    try {
        const res = await fetch(url, { credentials: "same-origin" });
        if (!res.ok) return null;
        const blob = await res.blob();
        const objUrl = URL.createObjectURL(blob);
        try {
            const img = await new Promise((resolve, reject) => {
                const el = new Image();
                el.onload = () => resolve(el);
                el.onerror = reject;
                el.src = objUrl;
            });
            const maxW = 480;
            const scale = img.width > maxW ? maxW / img.width : 1;
            const canvas = document.createElement("canvas");
            canvas.width = Math.max(1, Math.round(img.width * scale));
            canvas.height = Math.max(1, Math.round(img.height * scale));
            const ctx = canvas.getContext("2d");
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            return canvas.toDataURL("image/jpeg", 0.86);
        } finally {
            URL.revokeObjectURL(objUrl);
        }
    } catch {
        return null;
    }
}

export async function exportProfilSppgPdf({
    unitSppg = null,
    user = null,
    pengawasGizi = null,
    pengawasKeuangan = null,
    kelompokList = [],
    kopConfig = null,
} = {}) {
    const u = unitSppg || {};
    const doc = new jsPDF({ orientation: "portrait", unit: "mm", format: "a4" });
    const pageW = doc.internal.pageSize.getWidth();
    const margin = 12;

    let y = await drawKopSppgPdf(doc, kopConfig, u);
    y += 6;

    const unitTitle = String(u.nama || "UNIT SPPG").toUpperCase();
    doc.setFont("helvetica", "bold");
    doc.setFontSize(13);
    doc.setTextColor(15, 23, 42);
    doc.text(`PROFIL ${unitTitle}`, pageW / 2, y, { align: "center" });
    y += 5.5;

    doc.setFont("helvetica", "normal");
    doc.setFontSize(8.5);
    doc.setTextColor(71, 85, 105);
    doc.text(
        `ID SPPG: ${u.id_sppg || "-"}  |  Kode SPPG: ${u.kode_sppg || "-"}`,
        pageW / 2,
        y,
        { align: "center" }
    );
    y += 7;

    if (u.photo) {
        const photoData = await fetchImageAsDataUrl(u.photo);
        if (photoData) {
            const imgW = 68;
            const imgH = 51;
            doc.setDrawColor(203, 213, 225);
            doc.rect((pageW - imgW) / 2 - 0.5, y - 0.5, imgW + 1, imgH + 1);
            doc.addImage(photoData, "JPEG", (pageW - imgW) / 2, y, imgW, imgH);
            y += imgH + 9;
        }
    }

    const renderSectionTable = (sectionTitle, pairs) => {
        const pageH = doc.internal.pageSize.getHeight();
        if (y > pageH - 42) {
            doc.addPage();
            y = 14;
        }
        doc.setFont("helvetica", "bold");
        doc.setFontSize(10);
        doc.setTextColor(30, 58, 138);
        doc.text(sectionTitle, margin, y);
        y += 3.5;

        autoTable(doc, {
            startY: y,
            margin: { left: margin, right: margin, bottom: 14 },
            body: pairs.map(([k, v]) => [k, v !== undefined && v !== null && String(v).trim() !== "" ? String(v) : "-"]),
            theme: "grid",
            styles: { fontSize: 8.2, cellPadding: { top: 2.6, bottom: 2.6, left: 3, right: 3 }, textColor: [15, 23, 42], valign: "top" },
            columnStyles: {
                0: { cellWidth: 56, fontStyle: "bold", fillColor: [248, 250, 252], textColor: [51, 65, 85] },
            },
        });
        y = (doc.lastAutoTable?.finalY || y) + 9;
    };

    // 1. Data Unit SPPG
    renderSectionTable("1. DATA UNIT SPPG", [
        ["ID SPPG", u.id_sppg],
        ["Kode SPPG", u.kode_sppg],
        ["Nama Unit SPPG", u.nama],
        ["Email Unit SPPG", u.email],
        ["Kerjasama Legalitas", u.jenis_legalitas || "Yayasan"],
        ["Status Operasional", u.status],
        ["Tanggal Operasional", formatIndoDate(u.tanggal_operasional)],
        ["Alamat Lengkap", u.alamat_lengkap],
        ["Wilayah Administrasi", [u.desa_kelurahan, u.kecamatan ? `Kec. ${u.kecamatan}` : "", u.kabupaten, u.provinsi].filter(Boolean).join(", ")],
        ["Kode Pos", u.kode_pos],
        ["Titik Koordinat", (u.latitude && u.longitude) ? `${u.latitude}, ${u.longitude}` : "-"],
    ]);

    // 2. Data Yayasan (jika bukan Perseorangan)
    const isPerseorangan = String(u.jenis_legalitas || "Yayasan").toLowerCase() === "perseorangan";
    if (!isPerseorangan) {
        renderSectionTable("2. DATA YAYASAN", [
            ["ID Yayasan", u.yayasan_id],
            ["Nama Mitra / Yayasan", u.yayasan_nama || u.nama_yayasan],
            ["Nama Ketua Yayasan", u.yayasan_nama_ketua],
            ["NPWP Yayasan", u.yayasan_npwp],
            ["NIB Yayasan", u.yayasan_nib],
            ["No. HP / Telepon", formatPhonePlus62(u.yayasan_no_telp)],
            ["Email Yayasan", u.yayasan_email],
            ["Alamat Lengkap Yayasan", u.yayasan_alamat_lengkap],
            ["Wilayah Yayasan", [u.yayasan_desa_kelurahan, u.yayasan_kecamatan ? `Kec. ${u.yayasan_kecamatan}` : "", u.yayasan_kabupaten, u.yayasan_provinsi].filter(Boolean).join(", ")],
            ["Kode Pos", u.yayasan_kode_pos],
        ]);
    }

    // 3. Data Mitra
    renderSectionTable(isPerseorangan ? "2. DATA MITRA SPPG" : "3. DATA MITRA SPPG", [
        ["Jenis Mitra / Instansi", u.mitra_jenis_instansi],
        ["Nama Mitra / Instansi", u.mitra_nama_instansi],
        ["Nama Pimpinan", u.mitra_nama_pimpinan],
        ["NIK Pimpinan", u.mitra_nik],
        ["No. HP / Telepon", formatPhonePlus62(u.mitra_no_telp)],
        ["Email Mitra", u.mitra_email],
    ]);

    // 4. Data Kepala SPPG (gunakan kolom users: telepon, alamat_lengkap_domisili, dst.)
    const kep = user || {};
    const kepFullName = [kep.gelar_depan, kep.nama, kep.gelar_belakang].filter(Boolean).join(" ") || kep.nama_lengkap;
    const kepSectionNum = isPerseorangan ? 3 : 4;
    renderSectionTable(`${kepSectionNum}. DATA KEPALA SPPG`, [
        ["Nama Lengkap", kepFullName],
        ["NIK", kep.nik],
        ["Jabatan", kep.jabatan || "Kepala SPPG"],
        ["Email", kep.email],
        ["No. HP / Telepon", formatPhonePlus62(kep.telepon || kep.no_telp || kep.no_hp)],
        ["Jenis Kelamin", kep.jenis_kelamin === "P" ? "Perempuan" : (kep.jenis_kelamin === "L" ? "Laki-laki" : kep.jenis_kelamin)],
        ["Tempat, Tanggal Lahir", [kep.tempat_lahir, formatIndoDate(kep.tanggal_lahir)].filter((x) => x && x !== "-").join(", ")],
        ["Alamat Domisili", [
            kep.alamat_lengkap_domisili || kep.alamat_lengkap || kep.alamat,
            kep.desa_kelurahan_domisili || kep.desa_kelurahan,
            kep.kecamatan_domisili || kep.kecamatan,
            kep.kabupaten_domisili || kep.kabupaten_kota || kep.kabupaten,
            kep.provinsi_domisili || kep.provinsi,
        ].filter(Boolean).join(", ")],
    ]);

    const formatPengawasRows = (p) => {
        if (!p) return [["Status", "Belum ada petugas yang ditugaskan"]];
        return [
            ["Nama Lengkap", p.nama],
            ["NIK", p.nik],
            ["Jabatan", p.jabatan],
            ["Email", p.email],
            ["No. HP / Telepon", formatPhonePlus62(p.no_telp)],
            ["Jam Kerja Operasional", p.jam_kerja || "-"],
            ["Jenis Kelamin", p.jenis_kelamin === "P" ? "Perempuan" : (p.jenis_kelamin === "L" ? "Laki-laki" : p.jenis_kelamin)],
            ["Tempat, Tanggal Lahir", [p.tempat_lahir, formatIndoDate(p.tanggal_lahir)].filter((x) => x && x !== "-").join(", ")],
            ["Alamat Domisili", p.alamat || p.alamat_lengkap || "-"],
        ];
    };

    // 5. Data Pengawas Gizi
    renderSectionTable(`${kepSectionNum + 1}. DATA PENGAWAS GIZI`, formatPengawasRows(pengawasGizi));

    // 6. Data Pengawas Keuangan
    renderSectionTable(`${kepSectionNum + 2}. DATA PENGAWAS KEUANGAN`, formatPengawasRows(pengawasKeuangan));

    // 7. Peta, Geospasial & Klasifikasi Penerima Manfaat
    const kpmList = Array.isArray(kelompokList) ? kelompokList : [];
    const kpmAktif = kpmList.filter((k) => k.is_aktif !== false);
    const pendAktif = kpmAktif.filter((k) => !isPosyanduKategori(k.kategori));
    const posAktif = kpmAktif.filter((k) => isPosyanduKategori(k.kategori));

    const sumPorsi = (arr, field) => arr.reduce((acc, k) => acc + Number(k[field] ?? 0), 0);
    const pendPk = sumPorsi(pendAktif, "total_porsi_kecil");
    const pendPb = sumPorsi(pendAktif, "total_porsi_besar");
    const pendTot = sumPorsi(pendAktif, "total_penerima");
    const posPk = sumPorsi(posAktif, "total_porsi_kecil");
    const posPb = sumPorsi(posAktif, "total_porsi_besar");
    const posTot = sumPorsi(posAktif, "total_penerima");

    const mapsLink = (u.latitude && u.longitude) ? `https://maps.google.com/?q=${u.latitude},${u.longitude}` : "-";

    renderSectionTable(`${kepSectionNum + 3}. PETA, GEOSPASIAL & KLASIFIKASI PENERIMA MANFAAT`, [
        ["Latitude Unit SPPG", u.latitude],
        ["Longitude Unit SPPG", u.longitude],
        ["Tautan Google Maps", mapsLink],
        ["Satuan Pendidikan (Aktif)", `${pendAktif.length} Satuan  (PK: ${pendPk} | PB: ${pendPb} | Total: ${pendTot} Porsi)`],
        ["Posyandu / Non-Pendidikan (Aktif)", `${posAktif.length} Titik  (PK: ${posPk} | PB: ${posPb} | Total: ${posTot} Porsi)`],
        ["Total Akhir Penerima Manfaat (Aktif)", `${kpmAktif.length} Titik dari ${kpmList.length} Terdaftar  (PK: ${pendPk + posPk} | PB: ${pendPb + posPb} | Total: ${pendTot + posTot} Porsi)`],
    ]);

    if (kpmList.length > 0) {
        y = drawSectionHeading(doc, `DAFTAR SEBARAN TITIK KPM (${kpmList.length} TITIK)`, margin, y);
        const geoRows = kpmList.map((k, idx) => {
            const lat = k.latitude ?? "-";
            const lng = k.longitude ?? "-";
            const jarak = haversineKm(u.latitude, u.longitude, k.latitude, k.longitude);
            const pk = Number(k.total_porsi_kecil ?? 0);
            const pb = Number(k.total_porsi_besar ?? 0);
            const tot = Number(k.total_penerima ?? (pk + pb));
            return [
                idx + 1,
                k.nama_kelompok || "-",
                k.kategori || "-",
                [k.desa_kelurahan, k.kecamatan].filter(Boolean).join(", ") || "-",
                (lat !== "-" && lng !== "-") ? `${lat}, ${lng}` : "-",
                jarak !== null ? `${jarak} km` : "-",
                pk,
                pb,
                tot,
            ];
        });
        const pendTotalCount = kpmList.filter((k) => !isPosyanduKategori(k.kategori)).length;
        const posTotalCount = kpmList.filter((k) => isPosyanduKategori(k.kategori)).length;
        geoRows.push([
            {
                content: `TOTAL AKHIR (${kpmList.length} Titik: ${pendTotalCount} Satuan Pendidikan, ${posTotalCount} Posyandu)`,
                colSpan: 6,
                styles: { halign: "left", fontStyle: "bold" },
            },
            sumPorsi(kpmList, "total_porsi_kecil"),
            sumPorsi(kpmList, "total_porsi_besar"),
            sumPorsi(kpmList, "total_penerima"),
        ]);

        autoTable(doc, {
            startY: y,
            margin: { left: margin, right: margin, bottom: 14 },
            head: [["No", "Nama Titik KPM", "Kategori", "Wilayah", "Koordinat", "Jarak", "PK", "PB", "Total"]],
            body: geoRows,
            theme: "grid",
            styles: { fontSize: 7.1, cellPadding: 2, textColor: [15, 23, 42], valign: "top" },
            headStyles: { fillColor: [30, 58, 138], textColor: 255, fontStyle: "bold", halign: "center" },
            columnStyles: {
                0: { halign: "center", cellWidth: 8 },
                2: { halign: "center", cellWidth: 16 },
                5: { halign: "center", cellWidth: 15 },
                6: { halign: "right", cellWidth: 11 },
                7: { halign: "right", cellWidth: 11 },
                8: { halign: "right", cellWidth: 13 },
            },
            didParseCell: (data) => {
                if (data.row.index === geoRows.length - 1) {
                    data.cell.styles.fontStyle = "bold";
                    data.cell.styles.fillColor = [239, 246, 255];
                }
            },
        });
    }

    addPageFooters(doc, u);
    doc.save(`Profil ${safeUnitFileName(u)} ${todayDdMmYyyy()}.pdf`);
}
