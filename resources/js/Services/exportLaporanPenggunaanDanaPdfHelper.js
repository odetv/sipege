import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { resolveKopLogosForExport, resolveLogoForExport } from "@/Services/unitLogoResolver";
import { LOGO_BGN_BASE64, LOGO_YAYASAN_BASE64 } from "@/Services/logoBase64Helper";

async function downscaleLogoDataUrl(dataUrl, maxPx = 220) {
    if (!dataUrl || typeof dataUrl !== "string") return dataUrl;
    try {
        const img = await new Promise((resolve, reject) => {
            const el = new Image();
            el.onload = () => resolve(el);
            el.onerror = reject;
            el.src = dataUrl;
        });
        const w = img.naturalWidth || img.width || 0;
        const h = img.naturalHeight || img.height || 0;
        if (!w || !h || (w <= maxPx && h <= maxPx)) {
            return dataUrl;
        }
        const scale = maxPx / Math.max(w, h);
        const canvas = document.createElement("canvas");
        canvas.width = Math.max(1, Math.round(w * scale));
        canvas.height = Math.max(1, Math.round(h * scale));
        const ctx = canvas.getContext("2d");
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        return canvas.toDataURL("image/png");
    } catch {
        return dataUrl;
    }
}

async function loadImageDataUrl(url, fallbackBase64 = null) {
    if (!url) return fallbackBase64;
    if (typeof url === "string" && url.startsWith("data:image/")) {
        if (!url.startsWith("data:image/svg")) return url;
        return fallbackBase64;
    }
    try {
        const res = await fetch(url, { credentials: "same-origin" });
        if (!res.ok) return fallbackBase64;
        const blob = await res.blob();
        const objUrl = URL.createObjectURL(blob);
        try {
            const img = await new Promise((resolve, reject) => {
                const el = new Image();
                el.onload = () => resolve(el);
                el.onerror = reject;
                el.src = objUrl;
            });
            const canvas = document.createElement("canvas");
            const scale = img.width > 500 ? 500 / img.width : 1;
            canvas.width = Math.max(1, Math.round(img.width * scale));
            canvas.height = Math.max(1, Math.round(img.height * scale));
            const ctx = canvas.getContext("2d");
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            return canvas.toDataURL("image/png");
        } finally {
            URL.revokeObjectURL(objUrl);
        }
    } catch {
        return fallbackBase64;
    }
}

export async function drawKopSppgPdf(doc, rawKopConfig = null, unitInfo = null) {
    const conf = getActiveKopConfig(rawKopConfig || unitInfo);
    const pageW = doc.internal.pageSize.getWidth();
    const margin = 14;
    let y = 10;

    let logoKiriData = LOGO_BGN_BASE64;
    let logoKiriFormat = "PNG";
    let logoKananData = null;
    let logoKananFormat = "PNG";

    try {
        let logos = null;
        try {
            logos = await resolveKopLogosForExport(conf, "Dokumen Ber-Kop Resmi");
        } catch {
            const [kiriRes, kananRes] = await Promise.all([
                resolveLogoForExport("kop_kiri", { enforceRequired: false }),
                resolveLogoForExport("kop_kanan", { enforceRequired: false }),
            ]);
            logos = { kiri: kiriRes, kanan: kananRes };
        }

        if (logos?.kiri?.dataUrl && !logos?.kiri?.isBlank) {
            logoKiriData = logos.kiri.dataUrl;
            logoKiriFormat = logos.kiri.format || "PNG";
        } else if (typeof logos?.kiri === "string") {
            logoKiriData = await loadImageDataUrl(logos.kiri, LOGO_BGN_BASE64);
        }

        if ((conf?.layout_logo || "dual") === "dual") {
            if (logos?.kanan?.dataUrl && !logos?.kanan?.isBlank) {
                logoKananData = logos.kanan.dataUrl;
                logoKananFormat = logos.kanan.format || "PNG";
            } else if (typeof logos?.kanan === "string") {
                logoKananData = await loadImageDataUrl(logos.kanan, null);
            } else if (conf?.logo_kanan_url) {
                logoKananData = await loadImageDataUrl(conf.logo_kanan_url, null);
            } else {
                logoKananData = LOGO_YAYASAN_BASE64;
            }
        }
    } catch {
        // fallback to default logos
        if ((conf?.layout_logo || "dual") === "dual") {
            logoKananData = LOGO_YAYASAN_BASE64;
        }
    }

    const logoSize = 18;
    if (logoKiriData) {
        try {
            const compactKiri = await downscaleLogoDataUrl(logoKiriData, 220);
            doc.addImage(compactKiri, "PNG", margin, y, logoSize, logoSize, "kop_kiri", "FAST");
        } catch {
            // ignore bad image
        }
    }
    if (logoKananData) {
        try {
            const compactKanan = await downscaleLogoDataUrl(logoKananData, 220);
            doc.addImage(compactKanan, "PNG", pageW - margin - logoSize, y, logoSize, logoSize, "kop_kanan", "FAST");
        } catch {
            // ignore bad image
        }
    }

    const instansi1 = String(conf?.nama_instansi_1 || conf?.nama_unit || unitInfo?.nama_sppg || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)").toUpperCase();
    const instansi2 = String(conf?.nama_instansi_2 || unitInfo?.nama_yayasan || "").toUpperCase();
    const alamat = String(conf?.alamat_lengkap || "").trim();
    const contacts = [];
    if (conf?.telepon) contacts.push(`Telp: ${conf.telepon}`);
    if (conf?.whatsapp) contacts.push(`WA: ${conf.whatsapp}`);
    if (conf?.email) contacts.push(`E-mail: ${conf.email}`);
    const kontakLine = contacts.join(" | ");

    const centerX = pageW / 2;
    const textMaxW = pageW - margin * 2 - logoSize * 2 - 8;
    let ty = y + 4;

    doc.setFont("times", "bold");
    doc.setFontSize(11);
    const l1 = doc.splitTextToSize(instansi1, textMaxW);
    doc.text(l1, centerX, ty, { align: "center" });
    ty += l1.length * 4.5;

    if (instansi2 && instansi2 !== instansi1) {
        doc.setFontSize(10);
        const l2 = doc.splitTextToSize(instansi2, textMaxW);
        doc.text(l2, centerX, ty, { align: "center" });
        ty += l2.length * 4.2;
    }

    doc.setFont("times", "normal");
    doc.setFontSize(8.5);
    if (alamat) {
        const la = doc.splitTextToSize(alamat, textMaxW);
        doc.text(la, centerX, ty, { align: "center" });
        ty += la.length * 3.6;
    }
    if (kontakLine) {
        const lk = doc.splitTextToSize(kontakLine, textMaxW);
        doc.text(lk, centerX, ty, { align: "center" });
        ty += lk.length * 3.6;
    }

    const lineY = Math.max(y + logoSize + 2, ty + 1);
    doc.setLineWidth(0.8);
    doc.line(margin, lineY, pageW - margin, lineY);
    doc.setLineWidth(0.3);
    doc.line(margin, lineY + 1.2, pageW - margin, lineY + 1.2);

    return lineY + 6;
}

function fmtRp(val) {
    return "Rp " + (Number(val) || 0).toLocaleString("id-ID");
}

function fmtNum(val) {
    const n = Number(val) || 0;
    return n === 0 ? "" : n.toLocaleString("id-ID");
}

function fmtDateIndo(dateStr) {
    if (!dateStr) return "-";
    const p = String(dateStr).substring(0, 10).split("-");
    if (p.length !== 3) return dateStr;
    const m = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"][Number(p[1]) - 1] || p[1];
    return `${Number(p[2])} ${m} ${p[0]}`;
}

function fmtDdMmYyyy(dateStr) {
    if (!dateStr) return "";
    const p = String(dateStr).substring(0, 10).split("-");
    if (p.length !== 3) return dateStr;
    return `${p[2]}-${p[1]}-${p[0]}`;
}

function drawSignatureBlock(doc, startY, { pihakPertamaOrg, tempatTanggal, namaSppg, pengawasKeuangan, kepalaSppg }) {
    const pageH = doc.internal.pageSize.getHeight();
    const pageW = doc.internal.pageSize.getWidth();
    let y = startY + 6;
    if (y + 58 > pageH - 12) {
        doc.addPage();
        y = 18;
    }

    const leftX = pageW * 0.27;
    const rightX = pageW * 0.73;
    const centerX = pageW / 2;

    doc.setFont("times", "normal");
    doc.setFontSize(10);
    doc.text(tempatTanggal || "", rightX, y, { align: "center" });
    y += 5;

    doc.text("Pihak Pertama", leftX, y, { align: "center" });
    doc.text("Pihak Kedua", rightX, y, { align: "center" });
    y += 4.5;

    doc.text(`(${pihakPertamaOrg || "Nama pihak penerima Bantuan Pemerintah"})`, leftX, y, { align: "center", maxWidth: 75 });
    doc.text(`Pengawas Keuangan SPPG ${namaSppg || ""}`, rightX, y, { align: "center", maxWidth: 75 });
    y += 20;

    doc.setFont("times", "bold");
    doc.text(`(${pihakPertamaOrg ? "Ketua / Mewakili" : "Nama Lengkap"})`, leftX, y, { align: "center" });
    doc.text(`(${pengawasKeuangan || "Nama Lengkap"})`, rightX, y, { align: "center" });
    y += 4.5;
    doc.setFont("times", "normal");
    doc.text("Ketua/Mewakili", leftX, y, { align: "center" });

    y += 8;
    doc.text("Mengetahui,", centerX, y, { align: "center" });
    y += 4.5;
    doc.text(`Kepala SPPG ${namaSppg || ""}`, centerX, y, { align: "center" });
    y += 18;
    doc.setFont("times", "bold");
    doc.text(`(${kepalaSppg || "Nama Lengkap"})`, centerX, y, { align: "center" });
}

export async function downloadLaporanPenggunaanDanaPdf({
    activeTab,
    kopConfig,
    unitInfo,
    harianForm,
    mingguanForm,
    bulananForm,
    bulananSection,
    rekapPorsiForm,
}) {
    const isLandscape = (activeTab === "bulanan" && bulananSection === "pm") || activeTab === "rekap_porsi";
    const doc = new jsPDF({
        orientation: isLandscape ? "landscape" : "portrait",
        unit: "mm",
        format: "a4",
    });

    const margin = 14;
    const pageW = doc.internal.pageSize.getWidth();
    let y = await drawKopSppgPdf(doc, kopConfig, unitInfo);

    if (activeTab === "harian") {
        doc.setFont("times", "bold");
        doc.setFontSize(11.5);
        doc.text("LAPORAN HARIAN PENGGUNAAN DANA PROGRAM MBG TA 2026", pageW / 2, y, { align: "center" });
        y += 6;

        doc.setFont("times", "normal");
        doc.setFontSize(10);
        const metaRows = [
            ["Nomor", harianForm.nomor || "-"],
            ["Nama SPPG", unitInfo.nama_sppg || "-"],
            ["Kecamatan", unitInfo.kecamatan || "-"],
            ["Kab/Kota", unitInfo.kabupaten || "-"],
            ["Provinsi", unitInfo.provinsi || "-"],
            ["Tanggal", fmtDateIndo(harianForm.tanggal)],
        ];
        for (const [k, v] of metaRows) {
            doc.text(k, margin, y);
            doc.text(":", margin + 26, y);
            doc.text(String(v), margin + 30, y);
            y += 4.5;
        }
        y += 2;

        doc.setFont("times", "bold");
        doc.text("Sasaran Penerima Manfaat", margin, y);
        y += 4.5;
        doc.setFont("times", "normal");
        doc.text("A. Peserta Didik", margin, y);
        y += 2;

        let pLaki = 0, pPr = 0, pTot = 0;
        const pesertaBody = (harianForm.peserta_didik || []).map((r) => {
            pLaki += Number(r.jml_laki) || 0;
            pPr += Number(r.jml_perempuan) || 0;
            pTot += Number(r.jumlah) || 0;
            return [r.kelompok, r.nama_sekolah || "", fmtNum(r.jml_laki), fmtNum(r.jml_perempuan), fmtNum(r.jumlah)];
        });
        pesertaBody.push([{ content: "Total", colSpan: 2, styles: { halign: "center", fontStyle: "bold" } }, fmtNum(pLaki) || "0", fmtNum(pPr) || "0", fmtNum(pTot) || "0"]);

        autoTable(doc, {
            startY: y,
            margin: { left: margin, right: margin },
            theme: "grid",
            styles: { font: "times", fontSize: 8.5, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2 },
            headStyles: { fillColor: [191, 226, 247], textColor: [15, 23, 42], fontStyle: "bold", halign: "center", valign: "middle" },
            head: [
                [
                    { content: "Kelompok Penerima Manfaat", rowSpan: 2 },
                    { content: "Nama Sekolah", rowSpan: 2 },
                    { content: "Jenis Kelamin", colSpan: 2 },
                    { content: "Jumlah", rowSpan: 2 },
                ],
                ["Jml Laki-laki", "Jml Perempuan"],
            ],
            body: pesertaBody,
            columnStyles: { 2: { halign: "center" }, 3: { halign: "center" }, 4: { halign: "center", fontStyle: "bold" } },
        });
        y = doc.lastAutoTable.finalY + 5;

        doc.text("B. Non-Peserta Didik", margin, y);
        y += 2;
        let npLaki = 0, npPr = 0, npTot = 0;
        const nonPesertaBody = (harianForm.non_peserta_didik || []).map((r) => {
            npLaki += Number(r.jml_laki) || 0;
            npPr += Number(r.jml_perempuan) || 0;
            npTot += Number(r.jumlah) || 0;
            return [r.kelompok, r.nama_posyandu || "", fmtNum(r.jml_laki), fmtNum(r.jml_perempuan), fmtNum(r.jumlah)];
        });
        nonPesertaBody.push([{ content: "Total", colSpan: 2, styles: { halign: "center", fontStyle: "bold" } }, fmtNum(npLaki) || "0", fmtNum(npPr) || "0", fmtNum(npTot) || "0"]);

        autoTable(doc, {
            startY: y,
            margin: { left: margin, right: margin },
            theme: "grid",
            styles: { font: "times", fontSize: 8.5, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2 },
            headStyles: { fillColor: [191, 226, 247], textColor: [15, 23, 42], fontStyle: "bold", halign: "center", valign: "middle" },
            head: [
                [
                    { content: "Kelompok Penerima Manfaat", rowSpan: 2 },
                    { content: "Nama Posyandu", rowSpan: 2 },
                    { content: "Jenis Kelamin", colSpan: 2 },
                    { content: "Jumlah", rowSpan: 2 },
                ],
                ["Jml Laki-laki", "Jml Perempuan"],
            ],
            body: nonPesertaBody,
            columnStyles: { 2: { halign: "center" }, 3: { halign: "center" }, 4: { halign: "center", fontStyle: "bold" } },
        });
        y = doc.lastAutoTable.finalY + 5;

        doc.setFont("times", "bold");
        doc.text("Rincian Pembelanjaan", margin, y);
        y += 4.5;
        doc.setFont("times", "normal");
        doc.text("A. Bahan Baku Pangan", margin, y);
        y += 2;

        let totBb = 0;
        const bbBody = (harianForm.bahan_baku || []).map((r) => {
            totBb += Number(r.total) || 0;
            return [r.nama_bahan || "", r.jumlah ? String(r.jumlah) : "", r.satuan || "", r.harga_satuan ? fmtRp(r.harga_satuan) : "", r.total ? fmtRp(r.total) : ""];
        });
        bbBody.push([{ content: "Total Belanja Bahan Baku Pangan", colSpan: 4, styles: { halign: "center", fontStyle: "bold" } }, { content: fmtRp(totBb), styles: { halign: "right", fontStyle: "bold" } }]);

        autoTable(doc, {
            startY: y,
            margin: { left: margin, right: margin },
            theme: "grid",
            styles: { font: "times", fontSize: 8.5, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2 },
            headStyles: { fillColor: [191, 226, 247], textColor: [15, 23, 42], fontStyle: "bold", halign: "center" },
            head: [["Nama Bahan Baku", "Jumlah", "Unit Satuan", "Harga Satuan", "Total"]],
            body: bbBody,
            columnStyles: { 1: { halign: "center" }, 2: { halign: "center" }, 3: { halign: "right" }, 4: { halign: "right", fontStyle: "bold" } },
        });
        y = doc.lastAutoTable.finalY + 5;

        doc.text("B. Biaya Operasional", margin, y);
        y += 2;
        let totOp = 0;
        const opBody = (harianForm.biaya_operasional || []).map((r) => {
            totOp += Number(r.biaya_per_hari) || 0;
            return [r.kebutuhan, r.biaya_per_hari ? fmtRp(r.biaya_per_hari) : "", r.keterangan || ""];
        });
        opBody.push([{ content: "Total Biaya Operasional", styles: { halign: "center", fontStyle: "bold" } }, { content: fmtRp(totOp), styles: { halign: "right", fontStyle: "bold" } }, ""]);

        autoTable(doc, {
            startY: y,
            margin: { left: margin, right: margin },
            theme: "grid",
            styles: { font: "times", fontSize: 8.5, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2 },
            headStyles: { fillColor: [191, 226, 247], textColor: [15, 23, 42], fontStyle: "bold", halign: "center" },
            head: [["Kebutuhan", "Biaya per Hari (Rp)", "Keterangan"]],
            body: opBody,
            columnStyles: { 1: { halign: "right" } },
        });

        drawSignatureBlock(doc, doc.lastAutoTable.finalY + 4, {
            pihakPertamaOrg: unitInfo.nama_yayasan,
            tempatTanggal: harianForm.tempat_tanggal,
            namaSppg: unitInfo.nama_sppg,
            pengawasKeuangan: unitInfo.pengawas_keuangan,
            kepalaSppg: unitInfo.kepala_sppg,
        });

        doc.save(`Laporan_Harian_Penggunaan_Dana_${harianForm.tanggal || "SPPG"}.pdf`);
        return;
    }

    if (activeTab === "mingguan") {
        doc.setFont("times", "bold");
        doc.setFontSize(11.5);
        doc.text("LAPORAN 2 (DUA) MINGGUAN PENGGUNAAN DANA PROGRAM MBG TA 2026", pageW / 2, y, { align: "center" });
        y += 5;
        doc.setFont("times", "normal");
        doc.setFontSize(10);
        doc.text(`Nomor: ${mingguanForm.nomor || "-"}`, pageW / 2, y, { align: "center" });
        y += 4.5;
        doc.text(`Periode ${fmtDdMmYyyy(mingguanForm.periode_start)} s/d ${fmtDdMmYyyy(mingguanForm.periode_end)}`, pageW / 2, y, { align: "center" });
        y += 7;

        doc.text("Yang bertandatangan di bawah", margin, y);
        y += 5;

        const idRows = [
            ["Nama", mingguanForm.nama_penandatangan || "-"],
            ["Jabatan", mingguanForm.jabatan_penandatangan || "-"],
            ["pihak penerima Bantuan Pemerintah", mingguanForm.pihak_penerima || "-"],
            ["SPPG", unitInfo.nama_sppg || "-"],
            ["ID SPPG", unitInfo.id_sppg || "-"],
            ["Kecamatan", unitInfo.kecamatan || "-"],
            ["Kab/Kota", unitInfo.kabupaten || "-"],
            ["Provinsi", unitInfo.provinsi || "-"],
        ];
        for (const [k, v] of idRows) {
            doc.text(k, margin, y);
            doc.text(":", margin + 58, y);
            doc.text(String(v), margin + 62, y);
            y += 5;
        }
        y += 3;

        doc.text("Dengan ini menyampaikan laporan penggunaan dana sebagai berikut:", margin, y);
        y += 6;

        const totReal = (Number(mingguanForm.bahan_baku) || 0) + (Number(mingguanForm.operasional) || 0);
        const sisa = (Number(mingguanForm.dana_pemasukan) || 0) - totReal;

        doc.setFont("times", "bold");
        doc.text("a. Rincian Keuangan", margin + 4, y);
        y += 5;
        doc.setFont("times", "normal");
        const finLines = [
            ["Dana Pemasukan — Total", fmtRp(mingguanForm.dana_pemasukan)],
            ["Realisasi Anggaran — Bahan Baku", fmtRp(mingguanForm.bahan_baku)],
            ["Realisasi Anggaran — Operasional", fmtRp(mingguanForm.operasional)],
            ["Realisasi Anggaran — Total", fmtRp(totReal)],
            ["Sisa Anggaran — Total", fmtRp(sisa)],
        ];
        for (const [k, v] of finLines) {
            doc.text(k, margin + 8, y);
            doc.text(":", margin + 68, y);
            doc.text(v, margin + 72, y);
            y += 5;
        }
        y += 3;

        doc.setFont("times", "bold");
        doc.text("b. Keterangan", margin + 4, y);
        y += 5;
        doc.setFont("times", "normal");
        doc.text("Dana yang telah digunakan sesuai dengan kebutuhan kegiatan yang telah direncanakan dengan rincian sebagai berikut:", margin + 8, y, { maxWidth: pageW - margin * 2 - 8 });
        y += 9;

        const ketLines = [
            ["Bahan Baku", mingguanForm.ket_bahan_baku || "-"],
            ["Operasional", mingguanForm.ket_operasional || "-"],
            ["No. Rekening / Virtual Account", mingguanForm.no_rekening_va || "-"],
        ];
        for (const [k, v] of ketLines) {
            doc.text(k, margin + 8, y);
            doc.text(":", margin + 62, y);
            const wrapped = doc.splitTextToSize(String(v), pageW - margin * 2 - 66);
            doc.text(wrapped, margin + 66, y);
            y += Math.max(5, wrapped.length * 4.5);
        }
        y += 3;

        const alihText = `Sisa dana sebesar ${fmtRp(sisa)} akan dialihkan ke periode selanjutnya. Pengalihan sisa dana ini bertujuan untuk mendukung kegiatan yang telah direncanakan pada periode selanjutnya.`;
        const wrappedAlih = doc.splitTextToSize(alihText, pageW - margin * 2 - 8);
        doc.text(wrappedAlih, margin + 8, y);
        y += wrappedAlih.length * 4.5 + 4;

        drawSignatureBlock(doc, y, {
            pihakPertamaOrg: mingguanForm.pihak_penerima,
            tempatTanggal: mingguanForm.tempat_tanggal,
            namaSppg: unitInfo.nama_sppg,
            pengawasKeuangan: unitInfo.pengawas_keuangan,
            kepalaSppg: unitInfo.kepala_sppg,
        });

        doc.save(`Laporan_2_Mingguan_Penggunaan_Dana_${mingguanForm.periode_start}_${mingguanForm.periode_end}.pdf`);
        return;
    }

    if (activeTab === "bulanan") {
        let needNewPage = false;

        if (bulananSection === "semua" || bulananSection === "summary") {
            doc.setFont("times", "bold");
            doc.setFontSize(11.5);
            doc.text("LAPORAN BULANAN PENGGUNAAN DANA PROGRAM MBG TA 2026", pageW / 2, y, { align: "center" });
            y += 5;
            doc.setFont("times", "normal");
            doc.setFontSize(10);
            doc.text(`Nomor: ${bulananForm.nomor || "-"}`, pageW / 2, y, { align: "center" });
            y += 4.5;
            doc.text(`Periode Bulan ${bulananForm.bulan_label || ""}`, pageW / 2, y, { align: "center" });
            y += 6;

            doc.setFont("times", "bold");
            doc.text("A. Laporan Bulanan (Summary)", margin, y);
            y += 5;
            doc.setFont("times", "normal");
            doc.text("Yang bertandatangan di bawah", margin, y);
            y += 5;

            const idRows = [
                ["Nama", bulananForm.nama_penandatangan || "-"],
                ["Jabatan", bulananForm.jabatan_penandatangan || "-"],
                ["pihak penerima Bantuan Pemerintah", bulananForm.pihak_penerima || "-"],
                ["SPPG", unitInfo.nama_sppg || "-"],
                ["ID SPPG", unitInfo.id_sppg || "-"],
                ["Kecamatan", unitInfo.kecamatan || "-"],
                ["Kab/Kota", unitInfo.kabupaten || "-"],
                ["Provinsi", unitInfo.provinsi || "-"],
            ];
            for (const [k, v] of idRows) {
                doc.text(k, margin, y);
                doc.text(":", margin + 58, y);
                doc.text(String(v), margin + 62, y);
                y += 4.6;
            }
            y += 3;

            const totReal = (Number(bulananForm.bahan_baku) || 0) + (Number(bulananForm.operasional) || 0);
            const sisa = (Number(bulananForm.dana_pemasukan) || 0) - totReal;

            autoTable(doc, {
                startY: y,
                margin: { left: margin, right: margin },
                theme: "grid",
                styles: { font: "times", fontSize: 9, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2 },
                headStyles: { fillColor: [255, 255, 255], textColor: [15, 23, 42], fontStyle: "bold", halign: "center" },
                head: [["No", "Uraian", "Jumlah", "Keterangan"]],
                body: [
                    ["I", "Rincian Keuangan Dana Pemasukan", fmtRp(bulananForm.dana_pemasukan), ""],
                    ["", "Realisasi Anggaran", "", ""],
                    ["", "Bahan Baku", fmtRp(bulananForm.bahan_baku), ""],
                    ["", "Operasional", fmtRp(bulananForm.operasional), ""],
                    ["", { content: "Total", styles: { fontStyle: "bold" } }, { content: fmtRp(totReal), styles: { fontStyle: "bold" } }, ""],
                    ["", { content: "Sisa anggaran Total", styles: { fontStyle: "bold" } }, { content: fmtRp(sisa), styles: { fontStyle: "bold" } }, ""],
                ],
                columnStyles: { 0: { halign: "center", cellWidth: 12 }, 2: { halign: "right" } },
            });
            y = doc.lastAutoTable.finalY + 4;

            autoTable(doc, {
                startY: y,
                margin: { left: margin, right: margin },
                theme: "grid",
                styles: { font: "times", fontSize: 9, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2 },
                headStyles: { fillColor: [255, 255, 255], textColor: [15, 23, 42], fontStyle: "bold", halign: "center" },
                head: [["No", "Uraian", "Jumlah", "Keterangan"]],
                body: [
                    ["II", "Keterangan", "", ""],
                    ["", { content: "Dana yang telah digunakan sesuai dengan kebutuhan kegiatan yang telah direncanakan dengan rincian sebagai berikut:", colSpan: 3 }],
                    ["", "Bahan Baku", fmtRp(bulananForm.bahan_baku), bulananForm.ket_bahan_baku || ""],
                    ["", "Operasional", fmtRp(bulananForm.operasional), bulananForm.ket_operasional || ""],
                    ["", "No. Rekening / Virtual Account", { content: bulananForm.no_rekening_va || "-", colSpan: 2 }],
                    ["", { content: "Sisa dana sebesar Rp", styles: { fontStyle: "bold" } }, { content: fmtRp(sisa), styles: { fontStyle: "bold" } }, ""],
                ],
                columnStyles: { 0: { halign: "center", cellWidth: 12 }, 2: { halign: "right" } },
            });

            drawSignatureBlock(doc, doc.lastAutoTable.finalY + 4, {
                pihakPertamaOrg: bulananForm.pihak_penerima,
                tempatTanggal: bulananForm.tempat_tanggal,
                namaSppg: unitInfo.nama_sppg,
                pengawasKeuangan: unitInfo.pengawas_keuangan,
                kepalaSppg: unitInfo.kepala_sppg,
            });
            needNewPage = true;
        }

        if (bulananSection === "semua" || bulananSection === "anggaran") {
            if (needNewPage) {
                doc.addPage("a4", "portrait");
                y = await drawKopSppgPdf(doc, kopConfig, unitInfo);
            }
            doc.setFont("times", "bold");
            doc.setFontSize(11);
            doc.text("B. Laporan Bulanan (Anggaran)", margin, y);
            y += 5;
            doc.setFont("times", "normal");
            doc.setFontSize(10);
            doc.text(`Nomor : ${bulananForm.nomor_anggaran || "-"}`, margin, y);
            y += 4.5;
            doc.text(`Periode Bulan ${bulananForm.bulan_label || ""}`, margin, y);
            y += 3;

            autoTable(doc, {
                startY: y,
                margin: { left: margin, right: margin },
                theme: "grid",
                styles: { font: "times", fontSize: 8.5, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2 },
                headStyles: { fillColor: [191, 226, 247], textColor: [15, 23, 42], fontStyle: "bold", halign: "center" },
                head: [["No", "Tanggal", "Perihal", "Dana Masuk", "Dana Keluar", "Saldo", "Keterangan"]],
                body: (bulananForm.anggaran_rows || []).map((r, idx) => [
                    idx + 1,
                    fmtDdMmYyyy(r.tanggal),
                    r.perihal || "",
                    r.dana_masuk ? fmtRp(r.dana_masuk) : "",
                    r.dana_keluar ? fmtRp(r.dana_keluar) : "",
                    fmtRp(r.saldo),
                    r.keterangan || "",
                ]),
                columnStyles: { 0: { halign: "center" }, 1: { halign: "center" }, 3: { halign: "right" }, 4: { halign: "right" }, 5: { halign: "right", fontStyle: "bold" } },
            });
            y = doc.lastAutoTable.finalY + 4;
            doc.setFontSize(8.5);
            doc.text("*dibuat dari tanggal awal sampai dengan akhir bulan", margin, y);
            needNewPage = true;
        }

        if (bulananSection === "semua" || bulananSection === "pm") {
            if (needNewPage) {
                doc.addPage("a4", "landscape");
                y = await drawKopSppgPdf(doc, kopConfig, unitInfo);
            }
            doc.setFont("times", "bold");
            doc.setFontSize(11);
            doc.text("C. Laporan Bulanan (Penerima Manfaat)", margin, y);
            y += 5;
            doc.setFont("times", "normal");
            doc.setFontSize(10);
            doc.text(`Bulan: ${bulananForm.bulan_label || ""}`, margin, y);
            y += 3;

            const keys = ["paud_tk", "sd_1_3", "sd_4_6", "smp_mts", "sma_ma", "ats_lt_9", "ats_9_18", "pendidik", "tendik", "ibu_hamil", "ibu_menyusui", "balita"];
            const pmBody = (bulananForm.pm_rows || []).map((r, idx) => {
                const rowSum = keys.reduce((acc, k) => acc + (Number(r[k]) || 0), 0);
                return [idx + 1, r.hari || "", r.tanggal || "", r.ket || "", ...keys.map((k) => fmtNum(r[k])), fmtNum(rowSum) || "0"];
            });
            const grand = keys.map((k) => fmtNum((bulananForm.pm_rows || []).reduce((acc, r) => acc + (Number(r[k]) || 0), 0)) || "0");
            const grandSum = (bulananForm.pm_rows || []).reduce((acc, r) => acc + keys.reduce((s, k) => s + (Number(r[k]) || 0), 0), 0);
            pmBody.push([{ content: "Total", colSpan: 4, styles: { halign: "center", fontStyle: "bold" } }, ...grand, fmtNum(grandSum) || "0"]);

            autoTable(doc, {
                startY: y,
                margin: { left: 10, right: 10 },
                theme: "grid",
                styles: { font: "times", fontSize: 7, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2, cellPadding: 1.2 },
                headStyles: { fillColor: [191, 226, 247], textColor: [15, 23, 42], fontStyle: "bold", halign: "center", valign: "middle" },
                head: [
                    [
                        { content: "No", rowSpan: 2 },
                        { content: "Hari", rowSpan: 2 },
                        { content: "Tanggal", rowSpan: 2 },
                        { content: "Ket", rowSpan: 2 },
                        { content: "Peserta Didik", colSpan: 9 },
                        { content: "Non Peserta Didik", colSpan: 3 },
                        { content: "Total", rowSpan: 2 },
                    ],
                    ["PAUD/TK", "SD 1-3", "SD 4-6", "SMP/MTs", "SMA/SMK", "ATS <9", "ATS 9-18", "Pendidik", "Tendik", "Bumil", "Busui", "Balita"],
                ],
                body: pmBody,
            });
        }

        doc.save(`Laporan_Bulanan_Penggunaan_Dana_${bulananForm.bulan || "SPPG"}.pdf`);
        return;
    }

    if (activeTab === "rekap_porsi") {
        doc.setFont("times", "bold");
        doc.setFontSize(11.5);
        doc.text("REKAPITULASI PERHITUNGAN PORSI MBG DI SPPG", pageW / 2, y, { align: "center" });
        y += 6;

        const days = rekapPorsiForm.days || [];
        const blocks = [];
        for (let i = 0; i < days.length; i += 5) blocks.push(days.slice(i, i + 5));
        if (blocks.length === 0) blocks.push([]);

        for (const blockDays of blocks) {
            const headRow1 = [
                { content: "No", rowSpan: 2 },
                { content: "KEBUTUHAN", rowSpan: 2 },
                { content: "ANGGARAN", rowSpan: 2 },
                ...blockDays.map((d) => ({ content: d.label, colSpan: 2 })),
                { content: "TOTAL", rowSpan: 2 },
            ];
            const headRow2 = [];
            for (const _ of blockDays) {
                headRow2.push("JUMLAH PORSI", "BIAYA PER HARI");
            }
            const body = (rekapPorsiForm.rows || []).map((row) => {
                const cells = [row.no, row.kebutuhan, fmtRp(row.anggaran)];
                let blockTotal = 0;
                for (const d of blockDays) {
                    const porsi = row.per_date?.[d.date]?.porsi || 0;
                    const biaya = row.per_date?.[d.date]?.biaya || 0;
                    blockTotal += Number(biaya) || 0;
                    cells.push(fmtNum(porsi), biaya ? fmtRp(biaya) : "");
                }
                cells.push(fmtRp(blockTotal));
                return cells;
            });

            autoTable(doc, {
                startY: y,
                margin: { left: 10, right: 10 },
                theme: "grid",
                styles: { font: "times", fontSize: 7.5, textColor: [15, 23, 42], lineColor: [51, 65, 85], lineWidth: 0.2 },
                headStyles: { fillColor: [255, 255, 255], textColor: [15, 23, 42], fontStyle: "bold", halign: "center", valign: "middle" },
                head: [headRow1, headRow2],
                body,
            });
            y = doc.lastAutoTable.finalY + 6;
        }

        doc.save(`Rekapitulasi_Perhitungan_Porsi_MBG_${rekapPorsiForm.start_date || "SPPG"}.pdf`);
    }
}
