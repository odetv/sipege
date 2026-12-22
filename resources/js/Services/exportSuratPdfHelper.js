import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import {
    confirmLogoWarningIfNeeded,
    resolveKopLogosForExport,
} from "@/Services/unitLogoResolver";

export const SURAT_TEMPLATES = [
    {
        kode: "undangan",
        nama: "Surat Undangan",
        kategori_kode: "UND",
        deskripsi: "Undangan rapat, koordinasi lintas sektor, atau kegiatan SPPG lengkap dengan jadwal.",
    },
    {
        kode: "permohonan",
        nama: "Surat Permohonan",
        kategori_kode: "PMH",
        deskripsi: "Permohonan dukungan, data sasaran, peminjaman fasilitas, atau pengajuan resmi.",
    },
    {
        kode: "pemberitahuan",
        nama: "Surat Pemberitahuan",
        kategori_kode: "PBT",
        deskripsi: "Pemberitahuan operasional, jadwal distribusi menu, libur layanan, atau edaran mitra.",
    },
    {
        kode: "surat_tugas",
        nama: "Surat Tugas",
        kategori_kode: "ST",
        deskripsi: "Penugasan resmi personel/petugas SPPG untuk dinas luar, survei, atau pendampingan.",
    },
    {
        kode: "keterangan",
        nama: "Surat Keterangan",
        kategori_kode: "KET",
        deskripsi: "Surat keterangan resmi keaktifan petugas, kemitraan supplier, atau status layanan.",
    },
    {
        kode: "berita_acara",
        nama: "Berita Acara",
        kategori_kode: "BA",
        deskripsi: "Berita acara pemeriksaan, serah terima aset/dokumen, atau hasil koordinasi.",
    },
    {
        kode: "custom",
        nama: "Surat Umum / Custom",
        kategori_kode: "UM",
        deskripsi: "Format surat dinas bebas sesuai kebutuhan khusus SPPG.",
    },
];

const BULAN_INDO = [
    "Januari",
    "Februari",
    "Maret",
    "April",
    "Mei",
    "Juni",
    "Juli",
    "Agustus",
    "September",
    "Oktober",
    "November",
    "Desember",
];

const HARI_INDO = [
    "Minggu",
    "Senin",
    "Selasa",
    "Rabu",
    "Kamis",
    "Jumat",
    "Sabtu",
];

export function formatTanggalIndoSurat(dateStr) {
    if (!dateStr) return "-";
    const parsed = new Date(`${String(dateStr).slice(0, 10)}T00:00:00`);
    if (Number.isNaN(parsed.getTime())) return String(dateStr);
    return `${parsed.getDate()} ${BULAN_INDO[parsed.getMonth()]} ${parsed.getFullYear()}`;
}

export function formatHariTanggalIndo(dateStr) {
    if (!dateStr) return "-";
    const parsed = new Date(`${String(dateStr).slice(0, 10)}T00:00:00`);
    if (Number.isNaN(parsed.getTime())) return String(dateStr);
    return `${HARI_INDO[parsed.getDay()]}, ${parsed.getDate()} ${BULAN_INDO[parsed.getMonth()]} ${parsed.getFullYear()}`;
}

function escapeHtml(str) {
    return String(str ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
}

function capitalizeWord(s) {
    const val = String(s || "Biasa");
    return val.charAt(0).toUpperCase() + val.slice(1);
}

/**
 * Bangun dokumen HTML lengkap (siap edit di Rich Text Editor) berdasarkan template & metadata surat.
 */
export function buildTemplateHtml(templateKode = "undangan", meta = {}, kopConfig = null, unitSppg = null, pejabatSppg = {}) {
    const activeKop = getActiveKopConfig(kopConfig || unitSppg);
    const namaUnit = activeKop?.nama_unit || unitSppg?.nama || "Satuan Pelayanan Pemenuhan Gizi (SPPG)";
    const kota = activeKop?.kabupaten || unitSppg?.kabupaten || unitSppg?.kecamatan || "Lokasi";
    const tglIndo = formatTanggalIndoSurat(meta.tanggal_surat || new Date().toISOString().slice(0, 10));
    const hariTglIndo = formatHariTanggalIndo(meta.tanggal_surat || new Date().toISOString().slice(0, 10));

    const nomor = escapeHtml(meta.nomor_surat || "001/SPPG/...");
    const sifat = escapeHtml(capitalizeWord(meta.sifat_surat || "biasa"));
    const lampiran = escapeHtml(meta.lampiran || "-");
    const perihal = escapeHtml(meta.perihal || "Perihal Surat");
    const tujuan = escapeHtml(meta.asal_atau_tujuan || "Bapak/Ibu Penerima Surat");
    const namaTtd = escapeHtml(pejabatSppg?.kepala_sppg || "Kepala SPPG");
    const nipKepala = cleanPdfText(pejabatSppg?.kepala_sppg_nip || "");
    const nipLineHtml = nipKepala ? `<div>NIP. ${escapeHtml(nipKepala)}</div>` : "";

    const blokTanggalKanan = `<p style="text-align:right;">${escapeHtml(kota)}, <span data-meta="tanggal_surat">${tglIndo}</span></p>`;

    const blokMetadata = `
        <table style="width:100%;border-collapse:collapse;margin:4px 0 10px 0;">
            <tbody>
                <tr>
                    <td style="width:118px;padding:1px 0;vertical-align:top;">Nomor</td>
                    <td style="width:14px;padding:1px 0;vertical-align:top;">:</td>
                    <td style="padding:1px 0;vertical-align:top;"><span data-meta="nomor_surat">${nomor}</span></td>
                </tr>
                <tr>
                    <td style="width:118px;padding:1px 0;vertical-align:top;">Sifat</td>
                    <td style="width:14px;padding:1px 0;vertical-align:top;">:</td>
                    <td style="padding:1px 0;vertical-align:top;"><span data-meta="sifat">${sifat}</span></td>
                </tr>
                <tr>
                    <td style="width:118px;padding:1px 0;vertical-align:top;">Lampiran</td>
                    <td style="width:14px;padding:1px 0;vertical-align:top;">:</td>
                    <td style="padding:1px 0;vertical-align:top;"><span data-meta="lampiran">${lampiran}</span></td>
                </tr>
                <tr>
                    <td style="width:118px;padding:1px 0;vertical-align:top;">Hal</td>
                    <td style="width:14px;padding:1px 0;vertical-align:top;">:</td>
                    <td style="padding:1px 0;vertical-align:top;"><strong><span data-meta="perihal">${perihal}</span></strong></td>
                </tr>
            </tbody>
        </table>
    `;

    const blokKepada = `
        <p>Kepada Yth.<br><strong><span data-meta="tujuan">${tujuan}</span></strong><br>Di - Tempat</p>
        <p><br></p>
    `;

    const blokTtd = `
        <p><br></p>
        <table style="width:100%;border-collapse:collapse;margin-top:8px;">
            <tbody>
                <tr>
                    <td style="width:52%;"></td>
                    <td style="width:48%;text-align:center;vertical-align:top;">
                        <div>${escapeHtml(kota)}, <span data-meta="tanggal_surat">${tglIndo}</span></div>
                        <div><strong>Kepala SPPG,</strong></div>
                        <div style="height:48px;"></div>
                        <div><strong><u>( ${namaTtd} )</u></strong></div>
                        ${nipLineHtml}
                    </td>
                </tr>
            </tbody>
        </table>
    `;

    const blokTtdCompact = `
        <p><br></p>
        <table style="width:100%;border-collapse:collapse;margin-top:8px;">
            <tbody>
                <tr>
                    <td style="width:52%;"></td>
                    <td style="width:48%;text-align:center;vertical-align:top;">
                        <div><strong>Kepala SPPG,</strong></div>
                        <div style="height:48px;"></div>
                        <div><strong><u>( ${namaTtd} )</u></strong></div>
                        ${nipLineHtml}
                    </td>
                </tr>
            </tbody>
        </table>
    `;

    switch (templateKode) {
        case "undangan":
            return `
                ${blokTanggalKanan}
                ${blokMetadata}
                ${blokKepada}
                <p>Dengan hormat,</p>
                <p style="text-align:justify;">Dalam rangka meningkatkan koordinasi pelaksanaan Program Makan Bergizi Gratis (MBG), bersama ini kami mengundang Bapak/Ibu untuk hadir pada kegiatan rapat koordinasi yang akan diselenggarakan pada:</p>
                <table style="width:100%;border-collapse:collapse;margin:6px 0 8px 16px;">
                    <tbody>
                        <tr>
                            <td style="width:140px;padding:2px 4px;vertical-align:top;">Hari / Tanggal</td>
                            <td style="width:14px;padding:2px 4px;vertical-align:top;">:</td>
                            <td style="padding:2px 4px;vertical-align:top;"><strong>${escapeHtml(hariTglIndo)}</strong></td>
                        </tr>
                        <tr>
                            <td style="width:140px;padding:2px 4px;vertical-align:top;">Waktu</td>
                            <td style="width:14px;padding:2px 4px;vertical-align:top;">:</td>
                            <td style="padding:2px 4px;vertical-align:top;">09.00 WITA - Selesai</td>
                        </tr>
                        <tr>
                            <td style="width:140px;padding:2px 4px;vertical-align:top;">Tempat</td>
                            <td style="width:14px;padding:2px 4px;vertical-align:top;">:</td>
                            <td style="padding:2px 4px;vertical-align:top;">Kantor ${escapeHtml(namaUnit)}</td>
                        </tr>
                        <tr>
                            <td style="width:140px;padding:2px 4px;vertical-align:top;">Agenda</td>
                            <td style="width:14px;padding:2px 4px;vertical-align:top;">:</td>
                            <td style="padding:2px 4px;vertical-align:top;">Koordinasi Distribusi Harian, Evaluasi Menu, dan Administrasi Penerima Manfaat</td>
                        </tr>
                    </tbody>
                </table>
                <p style="text-align:justify;">Mengingat pentingnya agenda tersebut bagi kelancaran pelayanan gizi peserta didik, kami sangat mengharapkan kehadiran Bapak/Ibu tepat pada waktunya atau mengirimkan perwakilan yang berwenang.</p>
                <p style="text-align:justify;">Demikian surat undangan ini kami sampaikan. Atas perhatian dan kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>
                ${blokTtdCompact}
            `.trim();

        case "permohonan":
            return `
                ${blokTanggalKanan}
                ${blokMetadata}
                ${blokKepada}
                <p>Dengan hormat,</p>
                <p style="text-align:justify;">Sehubungan dengan penyelenggaraan layanan operasional pemenuhan gizi masyarakat pada wilayah kerja ${escapeHtml(namaUnit)}, bersama ini kami mengajukan permohonan resmi berupa dukungan serta verifikasi data pendukung operasional agar pelaksanaan penyaluran makanan bergizi dapat berjalan tertib, akuntabel, dan tepat sasaran.</p>
                <p style="text-align:justify;">Sebagai bahan pertimbangan, bersama surat ini kami lampirkan dokumen pendukung terkait.</p>
                <p style="text-align:justify;">Demikian permohonan ini kami ajukan. Besar harapan kami agar permohonan ini dapat dikabulkan. Atas perhatian dan bantuannya, kami ucapkan terima kasih.</p>
                ${blokTtdCompact}
            `.trim();

        case "pemberitahuan":
            return `
                ${blokTanggalKanan}
                ${blokMetadata}
                ${blokKepada}
                <p>Dengan hormat,</p>
                <p style="text-align:justify;">Melalui surat ini kami sampaikan pemberitahuan resmi terkait jadwal dan teknis pelaksanaan pelayanan pemenuhan gizi di lingkungan ${escapeHtml(namaUnit)}:</p>
                <ol>
                    <li>Jadwal pengantaran paket makanan bergizi dilaksanakan sesuai rute dan waktu yang telah disepakati bersama.</li>
                    <li>Mohon bantuan pihak sekolah/mitra untuk memastikan ompreng kosong dikumpulkan dalam kondisi bersih dan lengkap sesuai jumlah pengiriman.</li>
                    <li>Apabila terdapat perubahan jumlah penerima manfaat atau agenda mendadak, harap menginformasikan maksimal H-1 kepada tim admin SPPG.</li>
                </ol>
                <p style="text-align:justify;">Demikian pemberitahuan ini disampaikan untuk menjadi perhatian bersama. Terima kasih atas dukungan dan kerja samanya.</p>
                ${blokTtdCompact}
            `.trim();

        case "surat_tugas":
            return `
                <h2 style="text-align:center;"><u>SURAT TUGAS</u></h2>
                <p style="text-align:center;">Nomor: <span data-meta="nomor_surat">${nomor}</span></p>
                <p><br></p>
                <p style="text-align:justify;">Yang bertanda tangan di bawah ini Kepala ${escapeHtml(namaUnit)} dengan ini menugaskan kepada personel berikut untuk melaksanakan tugas kedinasan:</p>
                <table border="1" style="width:100%;border-collapse:collapse;margin:8px 0;">
                    <tbody>
                        <tr style="background:#f1f5f9;font-weight:bold;">
                            <th style="border:1px solid #475569;padding:5px 8px;width:40px;text-align:center;">No</th>
                            <th style="border:1px solid #475569;padding:5px 8px;">Nama Personel</th>
                            <th style="border:1px solid #475569;padding:5px 8px;">Jabatan / Peran</th>
                            <th style="border:1px solid #475569;padding:5px 8px;">Keterangan</th>
                        </tr>
                        <tr>
                            <td style="border:1px solid #475569;padding:5px 8px;text-align:center;">1</td>
                            <td style="border:1px solid #475569;padding:5px 8px;">Nama Petugas SPPG</td>
                            <td style="border:1px solid #475569;padding:5px 8px;">Koordinator / Staf</td>
                            <td style="border:1px solid #475569;padding:5px 8px;">Pelaksana Tugas</td>
                        </tr>
                    </tbody>
                </table>
                <p style="text-align:justify;">Untuk melaksanakan tugas: <strong><span data-meta="perihal">${perihal}</span></strong> pada tanggal <strong>${escapeHtml(hariTglIndo)}</strong> bertempat di <strong><span data-meta="tujuan">${tujuan}</span></strong> serta melaporkan hasil kegiatan kepada Kepala SPPG setelah tugas selesai dilaksanakan.</p>
                <p style="text-align:justify;">Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab.</p>
                ${blokTtd}
            `.trim();

        case "keterangan":
            return `
                <h2 style="text-align:center;"><u>SURAT KETERANGAN</u></h2>
                <p style="text-align:center;">Nomor: <span data-meta="nomor_surat">${nomor}</span></p>
                <p><br></p>
                <p style="text-align:justify;">Yang bertanda tangan di bawah ini Kepala ${escapeHtml(namaUnit)}, menerangkan dengan sebenarnya bahwa:</p>
                <table style="width:100%;border-collapse:collapse;margin:6px 0 8px 16px;">
                    <tbody>
                        <tr>
                            <td style="width:150px;padding:2px 4px;vertical-align:top;">Nama / Pihak</td>
                            <td style="width:14px;padding:2px 4px;vertical-align:top;">:</td>
                            <td style="padding:2px 4px;vertical-align:top;"><strong><span data-meta="tujuan">${tujuan}</span></strong></td>
                        </tr>
                        <tr>
                            <td style="width:150px;padding:2px 4px;vertical-align:top;">Keperluan</td>
                            <td style="width:14px;padding:2px 4px;vertical-align:top;">:</td>
                            <td style="padding:2px 4px;vertical-align:top;"><span data-meta="perihal">${perihal}</span></td>
                        </tr>
                    </tbody>
                </table>
                <p style="text-align:justify;">Pihak yang tercantum di atas benar merupakan bagian/mitra aktif yang terlibat dalam penyelenggaraan operasional Satuan Pelayanan Pemenuhan Gizi sesuai ketentuan yang berlaku hingga tanggal surat keterangan ini diterbitkan.</p>
                <p style="text-align:justify;">Demikian surat keterangan ini dibuat dengan sebenar-benarnya agar dapat dipergunakan sebagaimana mestinya.</p>
                ${blokTtd}
            `.trim();

        case "berita_acara":
            return `
                <h2 style="text-align:center;"><u>BERITA ACARA</u></h2>
                <p style="text-align:center;">Nomor: <span data-meta="nomor_surat">${nomor}</span></p>
                <p><br></p>
                <p style="text-align:justify;">Pada hari ini, <strong>${escapeHtml(hariTglIndo)}</strong>, bertempat di ${escapeHtml(namaUnit)}, telah dilaksanakan kegiatan pemeriksaan dan serah terima terkait <strong><span data-meta="perihal">${perihal}</span></strong> bersama <strong><span data-meta="tujuan">${tujuan}</span></strong>.</p>
                <p style="text-align:justify;">Seluruh item/dokumen yang diperiksa telah sesuai dengan daftar rincian administrasi dan diterima dalam kondisi baik serta lengkap tanpa catatan keberatan.</p>
                <p style="text-align:justify;">Demikian Berita Acara ini dibuat dalam rangkap secukupnya untuk dipergunakan sebagaimana mestinya.</p>
                ${blokTtd}
            `.trim();

        default:
            return `
                ${blokTanggalKanan}
                ${blokMetadata}
                ${blokKepada}
                <p>Dengan hormat,</p>
                <p style="text-align:justify;">Sehubungan dengan penyelenggaraan operasional ${escapeHtml(namaUnit)}, bersama ini kami sampaikan informasi terkait <strong><span data-meta="perihal">${perihal}</span></strong>.</p>
                <p style="text-align:justify;">Demikian surat ini kami sampaikan. Atas perhatian dan kerja samanya, kami ucapkan terima kasih.</p>
                ${blokTtdCompact}
            `.trim();
    }
}

export function buildDefaultTemplateContent(templateKode = "undangan", unitNama = "SPPG", meta = {}, kopConfig = null, unitSppg = null, pejabatSppg = {}) {
    return {
        body_html: buildTemplateHtml(templateKode, meta, kopConfig, unitSppg || { nama: unitNama }, pejabatSppg),
        jabatan_penandatangan: "Kepala SPPG",
        nama_penandatangan: pejabatSppg?.kepala_sppg || "",
    };
}

/**
 * Konversi payload konten_generator lama (structured fields) menjadi HTML bila body_html belum ada.
 */
export function ensureSuratHtml(surat, kopConfig = null, unitSppg = null, pejabatSppg = {}) {
    const k = surat?.konten_generator || {};
    if (k.body_html && String(k.body_html).trim() !== "") {
        return String(k.body_html);
    }

    // Fallback untuk data lama tanpa body_html
    if (!k.pembuka && !k.isi_utama && !k.penutup) {
        return buildTemplateHtml(surat?.template_kode || "custom", surat || {}, kopConfig, unitSppg, pejabatSppg);
    }

    const parts = [];
    if (k.pembuka) parts.push(`<p>${escapeHtml(k.pembuka).replace(/\n/g, "<br>")}</p>`);
    if (k.isi_utama) parts.push(`<p style="text-align:justify;">${escapeHtml(k.isi_utama).replace(/\n/g, "<br>")}</p>`);
    if (k.penutup) parts.push(`<p>${escapeHtml(k.penutup).replace(/\n/g, "<br>")}</p>`);
    return parts.join("\n");
}

function cleanPdfText(val) {
    return String(val ?? "")
        .replace(/[\r\t]+/g, " ")
        .replace(/[^\S\n]+/g, " ")
        .trim();
}

function drawKopPortraitOrLandscape(doc, activeKop, kopLogos, unitSppg, marginX, startY) {
    const pageW = doc.internal.pageSize.getWidth();
    const contentW = pageW - marginX * 2;
    const centerX = pageW / 2;

    const instansi1 = cleanPdfText(
        activeKop?.nama_instansi_1 || unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI",
    ).toUpperCase();
    const instansi2 = cleanPdfText(
        activeKop?.nama_instansi_2 || unitSppg?.nama_yayasan || "",
    ).toUpperCase();
    const alamatKop = cleanPdfText(
        activeKop?.alamat_lengkap || unitSppg?.alamat_lengkap || "",
    );

    const logoKiri = !kopLogos.kiri?.isBlank ? kopLogos.kiri?.dataUrl || null : null;
    const fmtKiri = kopLogos.kiri?.format || "PNG";
    const logoKanan = !kopLogos.kanan?.isBlank ? kopLogos.kanan?.dataUrl || null : null;
    const fmtKanan = kopLogos.kanan?.format || "PNG";

    const layoutLogo = activeKop?.layout_logo || "dual";
    const showLogoKiri = layoutLogo === "dual" || layoutLogo === "kiri";
    const showLogoKanan = layoutLogo === "dual";

    if (showLogoKiri && logoKiri) {
        try {
            doc.addImage(logoKiri, fmtKiri, marginX + 2, startY, 18, 18);
        } catch {
            // Abaikan
        }
    }
    if (showLogoKanan && logoKanan) {
        try {
            doc.addImage(logoKanan, fmtKanan, pageW - marginX - 20, startY + 0.5, 17, 17);
        } catch {
            // Abaikan
        }
    }

    const textMaxW = contentW - 46;
    let ty = startY + 4;

    doc.setFont("times", "bold");
    doc.setFontSize(12);
    doc.setTextColor(15, 23, 42);
    const l1 = doc.splitTextToSize(instansi1, textMaxW);
    doc.text(l1, centerX, ty, { align: "center" });
    ty += l1.length * 4.6 + 0.5;

    if (instansi2) {
        doc.setFont("times", "bold");
        doc.setFontSize(10.5);
        doc.setTextColor(30, 41, 59);
        const l2 = doc.splitTextToSize(instansi2, textMaxW);
        doc.text(l2, centerX, ty, { align: "center" });
        ty += l2.length * 4.1 + 0.4;
    }

    if (alamatKop) {
        doc.setFont("times", "normal");
        doc.setFontSize(8.5);
        doc.setTextColor(51, 65, 85);
        const l3 = doc.splitTextToSize(alamatKop, textMaxW);
        doc.text(l3, centerX, ty, { align: "center" });
        ty += l3.length * 3.7 + 0.3;
    }

    const contactParts = [];
    if (activeKop?.kontak) {
        contactParts.push(activeKop.kontak);
    } else {
        if (activeKop?.email) contactParts.push(`E-mail: ${activeKop.email}`);
        if (activeKop?.telepon) contactParts.push(`Telp: ${activeKop.telepon}`);
        if (activeKop?.whatsapp && activeKop.whatsapp !== activeKop.telepon) {
            contactParts.push(`WA: ${activeKop.whatsapp}`);
        }
        if (activeKop?.website) contactParts.push(`Web: ${activeKop.website}`);
    }

    if (contactParts.length > 0) {
        doc.setFont("times", "italic");
        doc.setFontSize(8);
        doc.setTextColor(71, 85, 105);
        const l4 = doc.splitTextToSize(contactParts.join(" | "), textMaxW);
        doc.text(l4, centerX, ty, { align: "center" });
        ty += l4.length * 3.4;
    }

    const kopBottomY = Math.max(startY + 20, ty + 1.5);
    doc.setDrawColor(15, 23, 42);
    doc.setLineWidth(0.75);
    doc.line(marginX, kopBottomY, pageW - marginX, kopBottomY);
    doc.setLineWidth(0.25);
    doc.line(marginX, kopBottomY + 1.1, pageW - marginX, kopBottomY + 1.1);

    return kopBottomY + 7;
}

function parseCssRgb(colorStr, fallback = null) {
    if (!colorStr) return fallback;
    const c = String(colorStr).trim().toLowerCase();
    if (!c || c === "transparent" || c === "inherit") return fallback;
    if (c.startsWith("#")) {
        let hex = c.slice(1);
        if (hex.length === 3) {
            hex = hex.split("").map((ch) => ch + ch).join("");
        }
        if (hex.length === 6) {
            const r = parseInt(hex.slice(0, 2), 16);
            const g = parseInt(hex.slice(2, 4), 16);
            const b = parseInt(hex.slice(4, 6), 16);
            if (![r, g, b].some(Number.isNaN)) return [r, g, b];
        }
    }
    const rgbMatch = c.match(/rgba?\((\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
    if (rgbMatch) {
        return [Number(rgbMatch[1]), Number(rgbMatch[2]), Number(rgbMatch[3])];
    }
    return fallback;
}

function parseInlineFontFamily(styleAttr, currentFont) {
    if (!styleAttr) return currentFont;
    if (styleAttr.includes("arial") || styleAttr.includes("sans-serif") || styleAttr.includes("helvetica")) {
        return "helvetica";
    }
    if (styleAttr.includes("courier") || styleAttr.includes("monospace")) {
        return "courier";
    }
    if (styleAttr.includes("times") || styleAttr.includes("georgia") || styleAttr.includes("serif")) {
        return "times";
    }
    return currentFont;
}

function parseInlineFontSizePt(styleAttr, currentSize) {
    if (!styleAttr) return currentSize;
    const m = styleAttr.match(/font-size\s*:\s*([\d.]+)\s*(pt|px)/i);
    if (!m) return currentSize;
    const num = parseFloat(m[1]);
    if (Number.isNaN(num) || num <= 0) return currentSize;
    return m[2].toLowerCase() === "px" ? Math.round(num * 0.75 * 10) / 10 : num;
}

/**
 * Ekstrak token kata & seluruh style (bold/italic/underline/strike/sub/sup/font/size/color/highlight) dari subtree HTML.
 */
function collectInlineTokens(
    node,
    state = {
        bold: false,
        italic: false,
        underline: false,
        strike: false,
        sub: false,
        sup: false,
        fontFamily: "times",
        fontSize: null,
        color: null,
        bgColor: null,
    },
) {
    const tokens = [];

    if (node.nodeType === Node.TEXT_NODE) {
        const text = node.textContent.replace(/\u00A0/g, " ");
        if (!text) return tokens;
        const parts = text.split(/(\s+)/);
        parts.forEach((p) => {
            if (!p) return;
            if (/^\s+$/.test(p)) {
                tokens.push({ type: "space", text: " ", ...state });
            } else {
                tokens.push({ type: "word", text: p, ...state });
            }
        });
        return tokens;
    }

    if (node.nodeType !== Node.ELEMENT_NODE) return tokens;
    const tag = node.tagName.toUpperCase();
    if (tag === "BR") {
        tokens.push({ type: "br" });
        return tokens;
    }

    const styleAttr = String(node.getAttribute?.("style") || "").toLowerCase();
    const colorAttr = node.getAttribute?.("color");
    const colorMatch = styleAttr.match(/(?:^|;)\s*color\s*:\s*([^;]+)/i);
    const bgMatch = styleAttr.match(/background(?:-color)?\s*:\s*([^;]+)/i);

    const nextState = {
        bold:
            state.bold ||
            tag === "B" ||
            tag === "STRONG" ||
            tag === "TH" ||
            styleAttr.includes("font-weight:bold") ||
            styleAttr.includes("font-weight: bold") ||
            styleAttr.includes("700"),
        italic: state.italic || tag === "I" || tag === "EM" || styleAttr.includes("italic"),
        underline: state.underline || tag === "U" || styleAttr.includes("underline"),
        strike: state.strike || tag === "S" || tag === "STRIKE" || tag === "DEL" || styleAttr.includes("line-through"),
        sub: state.sub || tag === "SUB",
        sup: state.sup || tag === "SUP",
        fontFamily: parseInlineFontFamily(styleAttr, state.fontFamily),
        fontSize: parseInlineFontSizePt(styleAttr, state.fontSize),
        color: parseCssRgb(colorMatch?.[1] || colorAttr, state.color),
        bgColor: parseCssRgb(bgMatch?.[1], state.bgColor),
    };

    node.childNodes.forEach((child) => {
        tokens.push(...collectInlineTokens(child, nextState));
    });

    if (tag === "DIV" && node.nextSibling) {
        tokens.push({ type: "br" });
    }

    return tokens;
}

function getAlignment(el, defaultAlign = "left") {
    const style = String(el?.getAttribute?.("style") || "").toLowerCase();
    const alignAttr = String(el?.getAttribute?.("align") || "").toLowerCase();
    const combined = `${style} ${alignAttr}`;
    if (combined.includes("justify")) return "justify";
    if (combined.includes("center")) return "center";
    if (combined.includes("right")) return "right";
    return defaultAlign;
}

function getFontStyleString(bold, italic) {
    if (bold && italic) return "bolditalic";
    if (bold) return "bold";
    if (italic) return "italic";
    return "normal";
}

function getImageFormatFromSrc(src) {
    const low = String(src || "").toLowerCase();
    if (low.includes("image/jpeg") || low.includes("image/jpg")) return "JPEG";
    if (low.includes("image/webp")) return "WEBP";
    return "PNG";
}

/**
 * Render rich HTML content dari RichSuratEditor ke dokumen jsPDF secara vektor & multi-halaman.
 */
function renderRichHtmlToPdf(doc, html, startY, opts) {
    const { marginX, marginBottom, contentW, paperFormat = "a4" } = opts;
    const pageW = doc.internal.pageSize.getWidth();
    const pageH = doc.internal.pageSize.getHeight();
    const maxY = pageH - marginBottom;
    let y = startY;

    const parser = new DOMParser();
    const dom = parser.parseFromString(`<div>${html || ""}</div>`, "text/html");
    const root = dom.body.firstElementChild;

    const ensureSpace = (needed = 8) => {
        if (y + needed > maxY) {
            doc.addPage(paperFormat, "portrait");
            y = 18;
        }
    };

    const drawTokenLines = (
        tokens,
        {
            x = marginX,
            maxW = contentW,
            align = "left",
            fontSize = 10.8,
            lineH = 5.1,
            baseBold = false,
            prefix = "",
            leftAccentBar = false,
        },
    ) => {
        const subParagraphs = [[]];
        tokens.forEach((tok) => {
            if (tok.type === "br") {
                subParagraphs.push([]);
            } else {
                subParagraphs[subParagraphs.length - 1].push(tok);
            }
        });

        let prefixPending = prefix;

        subParagraphs.forEach((subTokens) => {
            while (subTokens.length && subTokens[0].type === "space") subTokens.shift();
            while (subTokens.length && subTokens[subTokens.length - 1].type === "space") subTokens.pop();

            if (!subTokens.length && !prefixPending) {
                y += 3.2;
                return;
            }

            if (prefixPending) {
                doc.setFont("times", baseBold ? "bold" : "normal");
                doc.setFontSize(fontSize);
                doc.setTextColor(15, 23, 42);
                ensureSpace(lineH);
                doc.text(prefixPending, x - 5.5, y);
                prefixPending = "";
            }

            const lines = [];
            let currentLine = [];
            let currentWidth = 0;

            const effSize = (t) => {
                const base = t.fontSize || fontSize;
                return t.sub || t.sup ? Math.max(6.5, base * 0.72) : base;
            };

            const measureTok = (t) => {
                doc.setFont(t.fontFamily || "times", getFontStyleString(baseBold || t.bold, t.italic));
                doc.setFontSize(effSize(t));
                return doc.getTextWidth(t.text);
            };

            subTokens.forEach((tok) => {
                const w = measureTok(tok);
                if (tok.type === "space" && currentLine.length === 0) {
                    return;
                }
                if (currentLine.length > 0 && currentWidth + w > maxW && tok.type === "word") {
                    while (currentLine.length && currentLine[currentLine.length - 1].type === "space") {
                        currentLine.pop();
                    }
                    lines.push(currentLine);
                    currentLine = [tok];
                    currentWidth = w;
                } else {
                    currentLine.push({ ...tok, width: w });
                    currentWidth += w;
                }
            });

            if (currentLine.length > 0) {
                while (currentLine.length && currentLine[currentLine.length - 1].type === "space") {
                    currentLine.pop();
                }
                if (currentLine.length > 0) lines.push(currentLine);
            }

            lines.forEach((lineTokens, lineIdx) => {
                const maxLineFont = Math.max(
                    fontSize,
                    ...lineTokens.map((t) => t.fontSize || fontSize),
                );
                const effLineH = Math.max(lineH, maxLineFont * 0.48);

                ensureSpace(effLineH + 1);
                if (leftAccentBar) {
                    doc.setDrawColor(148, 163, 184);
                    doc.setLineWidth(0.7);
                    doc.line(x - 3, y - 3.3, x - 3, y + 1.2);
                }

                const isLastLine = lineIdx === lines.length - 1;
                const wordsOnly = lineTokens.filter((t) => t.type === "word");
                const spacesOnly = lineTokens.filter((t) => t.type === "space");

                const sumWordWidth = wordsOnly.reduce((acc, t) => acc + (t.width ?? measureTok(t)), 0);
                const totalNaturalWidth = lineTokens.reduce((acc, t) => acc + (t.width ?? measureTok(t)), 0);

                let cursorX = x;
                let extraSpaceEach = 0;

                if (align === "center") {
                    cursorX = x + Math.max(0, (maxW - totalNaturalWidth) / 2);
                } else if (align === "right") {
                    cursorX = x + Math.max(0, maxW - totalNaturalWidth);
                } else if (align === "justify" && !isLastLine && spacesOnly.length > 0) {
                    const remaining = maxW - sumWordWidth;
                    const defaultSpaceSum = spacesOnly.reduce((acc, t) => acc + (t.width ?? measureTok(t)), 0);
                    extraSpaceEach = Math.max(0, (remaining - defaultSpaceSum) / spacesOnly.length);
                    if (extraSpaceEach > 4) extraSpaceEach = 0;
                }

                lineTokens.forEach((tok) => {
                    const w = tok.width ?? measureTok(tok);
                    const sz = effSize(tok);
                    const yOffset = tok.sup ? -1.4 : tok.sub ? 1.1 : 0;
                    const rgb = tok.color || [15, 23, 42];

                    if (tok.bgColor) {
                        const rectW = tok.type === "space" ? w + extraSpaceEach : w;
                        doc.setFillColor(tok.bgColor[0], tok.bgColor[1], tok.bgColor[2]);
                        doc.rect(cursorX, y - 3.4, rectW, 4.3, "F");
                    }

                    doc.setFont(tok.fontFamily || "times", getFontStyleString(baseBold || tok.bold, tok.italic));
                    doc.setFontSize(sz);
                    doc.setTextColor(rgb[0], rgb[1], rgb[2]);
                    doc.setDrawColor(rgb[0], rgb[1], rgb[2]);

                    if (tok.type === "space") {
                        if (tok.underline) {
                            doc.setLineWidth(0.22);
                            doc.line(cursorX, y + 0.7, cursorX + w + extraSpaceEach, y + 0.7);
                        }
                        if (tok.strike) {
                            doc.setLineWidth(0.22);
                            doc.line(cursorX, y - 1.2, cursorX + w + extraSpaceEach, y - 1.2);
                        }
                        cursorX += w + extraSpaceEach;
                    } else {
                        doc.text(tok.text, cursorX, y + yOffset);
                        if (tok.underline) {
                            doc.setLineWidth(0.22);
                            doc.line(cursorX, y + yOffset + 0.7, cursorX + w, y + yOffset + 0.7);
                        }
                        if (tok.strike) {
                            doc.setLineWidth(0.22);
                            doc.line(cursorX, y + yOffset - 1.2, cursorX + w, y + yOffset - 1.2);
                        }
                        cursorX += w;
                    }
                });

                y += effLineH;
            });
        });
    };

    const renderImageElement = (imgEl) => {
        const src = imgEl.getAttribute("src");
        if (!src || !src.startsWith("data:image/")) return;
        try {
            const props = doc.getImageProperties(src);
            const imgStyle = String(imgEl.getAttribute("style") || "");
            const wMatch = imgStyle.match(/(?:^|;)\s*width\s*:\s*([\d.]+)\s*px/i);
            const requestedMm = wMatch ? Math.min(contentW, Math.max(15, parseFloat(wMatch[1]) * 0.264583)) : Math.min(contentW, 65);
            const ratio = props.width && props.height ? props.height / props.width : 0.6;
            const drawW = requestedMm;
            const drawH = Math.min(110, drawW * ratio);
            ensureSpace(drawH + 4);
            const align = getAlignment(imgEl.parentElement, "left");
            let imgX = marginX;
            if (align === "center") imgX = marginX + (contentW - drawW) / 2;
            else if (align === "right") imgX = marginX + contentW - drawW;
            doc.addImage(src, getImageFormatFromSrc(src), imgX, y, drawW, drawH);
            y += drawH + 4;
        } catch {
            // Abaikan gambar tidak valid
        }
    };

    const renderTableElement = (tableEl) => {
        const hasBorderAttr =
            tableEl.getAttribute("border") === "1" ||
            String(tableEl.outerHTML).includes("border:1px solid") ||
            String(tableEl.outerHTML).includes("border: 1px solid");

        const rows = Array.from(tableEl.querySelectorAll("tr"));
        if (!rows.length) return;

        const maxCols = Math.max(...rows.map((r) => r.children.length));
        const body = [];
        const hasThRow = rows[0] && rows[0].querySelectorAll("th").length > 0;
        let head = null;

        rows.forEach((tr, rIdx) => {
            const cells = Array.from(tr.children).map((cell) => {
                const align = getAlignment(cell, hasThRow && rIdx === 0 ? "center" : "left");
                const cellStyle = String(cell.getAttribute("style") || "").toLowerCase();
                const isBoldCell =
                    cell.tagName === "TH" ||
                    cell.querySelector("strong, b") !== null ||
                    cellStyle.includes("bold");

                const bgMatch = cellStyle.match(/background(?:-color)?\s*:\s*([^;]+)/i);
                const textMatch = cellStyle.match(/(?:^|;)\s*color\s*:\s*([^;]+)/i);
                const fillRgb = parseCssRgb(bgMatch?.[1], null);
                const txtRgb = parseCssRgb(textMatch?.[1], null);

                const rawHtml = cell.innerHTML || "";
                const heightMatch = rawHtml.match(/height\s*:\s*(\d+)px/i);
                let cellText = cleanPdfText(
                    rawHtml
                        .replace(/<br\s*\/?>/gi, "\n")
                        .replace(/<\/(div|p|li)>/gi, "\n")
                        .replace(/<div[^>]*height:\s*\d+px[^>]*><\/div>/gi, "\n\n\n\n")
                        .replace(/<[^>]+>/g, ""),
                );
                if (heightMatch && !cellText.includes("\n\n\n")) {
                    cellText = rawHtml
                        .replace(/<div[^>]*height:\s*\d+px[^>]*><\/div>/gi, "\n\n\n\n")
                        .replace(/<br\s*\/?>/gi, "\n")
                        .replace(/<\/(div|p)>/gi, "\n")
                        .replace(/<[^>]+>/g, "")
                        .trim();
                }

                const stylesObj = {
                    halign: align,
                    fontStyle: isBoldCell ? "bold" : "normal",
                };
                if (fillRgb) stylesObj.fillColor = fillRgb;
                if (txtRgb) stylesObj.textColor = txtRgb;

                return {
                    content: cellText,
                    styles: stylesObj,
                };
            });

            if (hasThRow && rIdx === 0) {
                head = [cells];
            } else {
                body.push(cells);
            }
        });

        const columnStyles = {};
        if (!hasBorderAttr && maxCols === 3 && rows[0]?.children[1]?.textContent?.trim() === ":") {
            columnStyles[0] = { cellWidth: 32 };
            columnStyles[1] = { cellWidth: 4, halign: "center" };
            columnStyles[2] = { cellWidth: contentW - 36 };
        } else if (!hasBorderAttr && maxCols === 2) {
            columnStyles[0] = { cellWidth: contentW * 0.5 };
            columnStyles[1] = { cellWidth: contentW * 0.5 };
        }

        const marginLeftOffset = String(tableEl.getAttribute("style") || "").includes("margin:6px 0 8px 16px") ? 5 : 0;

        ensureSpace(16);
        autoTable(doc, {
            startY: y,
            margin: { left: marginX + marginLeftOffset, right: marginX, top: 14, bottom: marginBottom },
            theme: hasBorderAttr ? "grid" : "plain",
            head: head || undefined,
            body,
            columnStyles,
            styles: {
                font: "times",
                fontSize: 10.2,
                textColor: [15, 23, 42],
                cellPadding: hasBorderAttr ? { top: 2, right: 2.5, bottom: 2, left: 2.5 } : { top: 0.9, right: 1, bottom: 0.9, left: 1 },
                lineColor: [71, 85, 105],
                lineWidth: hasBorderAttr ? 0.25 : 0,
                valign: "top",
            },
            headStyles: hasBorderAttr
                ? {
                      fillColor: [241, 245, 249],
                      textColor: [15, 23, 42],
                      fontStyle: "bold",
                  }
                : undefined,
        });

        y = doc.lastAutoTable.finalY + 3.5;
    };

    const walkBlock = (el) => {
        if (!el) return;
        if (el.nodeType === Node.TEXT_NODE) {
            const txt = el.textContent.trim();
            if (txt) {
                drawTokenLines(collectInlineTokens(el), {});
                y += 1.5;
            }
            return;
        }
        if (el.nodeType !== Node.ELEMENT_NODE) return;

        const tag = el.tagName.toUpperCase();

        if (el.getAttribute?.("data-page-break") === "true") {
            doc.addPage(paperFormat, "portrait");
            y = 18;
            return;
        }

        if (tag === "HR") {
            ensureSpace(5);
            doc.setDrawColor(148, 163, 184);
            doc.setLineWidth(0.35);
            doc.line(marginX, y + 1, pageW - marginX, y + 1);
            y += 5;
            return;
        }

        if (tag === "IMG") {
            renderImageElement(el);
            return;
        }

        if (tag === "TABLE") {
            renderTableElement(el);
            return;
        }

        if (tag === "H1" || tag === "H2" || tag === "H3" || tag === "H4") {
            const align = getAlignment(el, "left");
            const size = tag === "H1" ? 14 : tag === "H2" ? 12.5 : 11.5;
            const tokens = collectInlineTokens(el, { bold: true, italic: false, underline: false, strike: false, sub: false, sup: false, fontFamily: "times", fontSize: null, color: null, bgColor: null });
            drawTokenLines(tokens, { align, fontSize: size, lineH: 5.8, baseBold: true });
            y += 2;
            return;
        }

        if (tag === "UL" || tag === "OL") {
            const listType = String(el.getAttribute("type") || "1");
            const items = Array.from(el.children).filter((c) => c.tagName.toUpperCase() === "LI");
            items.forEach((li, idx) => {
                let prefix = "•";
                if (tag === "OL") {
                    if (listType === "a") prefix = `${String.fromCharCode(97 + (idx % 26))}.`;
                    else if (listType === "A") prefix = `${String.fromCharCode(65 + (idx % 26))}.`;
                    else prefix = `${idx + 1}.`;
                }
                const align = getAlignment(li, "justify");
                const tokens = collectInlineTokens(li);
                drawTokenLines(tokens, {
                    x: marginX + 7,
                    maxW: contentW - 7,
                    align,
                    fontSize: 10.6,
                    lineH: 5.0,
                    prefix,
                });
                y += 1.2;
            });
            y += 2;
            return;
        }

        if (tag === "P" || tag === "DIV" || tag === "BLOCKQUOTE") {
            const directImg = el.querySelector(":scope > img");
            if (directImg && el.textContent.trim() === "") {
                renderImageElement(directImg);
                return;
            }

            const hasChildBlocks = Array.from(el.children).some((c) =>
                ["P", "DIV", "TABLE", "UL", "OL", "H1", "H2", "H3", "H4", "HR"].includes(c.tagName.toUpperCase()) ||
                c.getAttribute?.("data-page-break") === "true",
            );
            if (hasChildBlocks) {
                el.childNodes.forEach((child) => walkBlock(child));
                return;
            }

            const align = getAlignment(el, "left");
            const isQuote = tag === "BLOCKQUOTE";
            const styleStr = String(el.getAttribute("style") || "");
            const lhMatch = styleStr.match(/line-height\s*:\s*([\d.]+)/i);
            const customLineH = lhMatch ? Math.max(4.5, parseFloat(lhMatch[1]) * 3.4) : 5.1;

            const tokens = collectInlineTokens(el);
            drawTokenLines(tokens, {
                x: isQuote ? marginX + 5 : marginX,
                maxW: isQuote ? contentW - 5 : contentW,
                align,
                fontSize: 10.8,
                lineH: customLineH,
                leftAccentBar: isQuote,
            });
            y += 1.6;
            return;
        }

        drawTokenLines(collectInlineTokens(el), {});
        y += 1.5;
    };

    root?.childNodes.forEach((child) => walkBlock(child));
    return y;
}

/**
 * Ekspor atau hasilkan Blob PDF Surat Keluar resmi ber-Kop SPPG (A4 Portrait).
 */
export async function exportSuratPdf(surat, options = {}) {
    const {
        kopConfig = null,
        unitSppg = null,
        pejabatSppg = {},
        skipLogoWarning = false,
        returnBlob = false,
    } = options;

    const konten = surat?.konten_generator || {};
    const useKop = konten.show_kop !== false && konten.show_kop !== "0";
    const marginMm = [15, 20, 22, 25].includes(Number(konten.page_margin))
        ? Number(konten.page_margin)
        : 20;
    const paperSize = konten.paper_size === "f4" ? "f4" : "a4";
    const pageNumberMode = ["bottom_center", "bottom_right"].includes(konten.page_number_mode)
        ? konten.page_number_mode
        : "none";

    if (!skipLogoWarning && !returnBlob && useKop) {
        const proceed = await confirmLogoWarningIfNeeded(
            ["kop_kiri", "kop_kanan"],
            "Cetak / Download Surat PDF",
        );
        if (!proceed) return null;
    }

    const baseKop = getActiveKopConfig(kopConfig || unitSppg);
    const activeKop = konten.kop_override
        ? { ...baseKop, ...konten.kop_override }
        : baseKop;
    const kopLogos = useKop
        ? await resolveKopLogosForExport(activeKop, "Surat SPPG PDF")
        : { kiri: { isBlank: true }, kanan: { isBlank: true } };

    const paperFormat = paperSize === "f4" ? [215, 330] : "a4";
    const doc = new jsPDF({
        orientation: "portrait",
        unit: "mm",
        format: paperFormat,
        compress: true,
    });

    const pageW = doc.internal.pageSize.getWidth();
    const pageH = doc.internal.pageSize.getHeight();
    const marginX = marginMm;
    const marginBottom = Math.max(15, marginMm - 2);
    const contentW = pageW - marginX * 2;

    const startY = useKop
        ? drawKopPortraitOrLandscape(doc, activeKop, kopLogos, unitSppg, marginX, 12)
        : Math.max(14, marginMm);
    const htmlBody = ensureSuratHtml(surat, activeKop, unitSppg, pejabatSppg);

    renderRichHtmlToPdf(doc, htmlBody, startY, {
        marginX,
        marginBottom,
        contentW,
        paperFormat,
    });

    if (pageNumberMode !== "none") {
        const totalPages = doc.getNumberOfPages();
        for (let p = 1; p <= totalPages; p++) {
            doc.setPage(p);
            doc.setFont("times", "italic");
            doc.setFontSize(8.5);
            doc.setTextColor(100, 116, 139);
            const label = `Halaman ${p} dari ${totalPages}`;
            if (pageNumberMode === "bottom_center") {
                doc.text(label, pageW / 2, pageH - 8, { align: "center" });
            } else {
                doc.text(label, pageW - marginX, pageH - 8, { align: "right" });
            }
        }
    }

    const safeNomor = String(surat?.nomor_surat || "surat")
        .replace(/[^A-Za-z0-9._-]+/g, "_")
        .slice(0, 60);
    const filename = `Surat_${safeNomor}.pdf`;

    if (returnBlob) {
        return {
            blob: doc.output("blob"),
            filename,
        };
    }

    doc.save(filename);
    return { filename };
}

/**
 * Ekspor Buku Agenda Persuratan (Masuk & Keluar) dalam A4 Landscape ber-Kop SPPG.
 */
export async function exportBukuAgendaPdf(surats = [], options = {}) {
    const {
        kopConfig = null,
        unitSppg = null,
        pejabatSppg = {},
        filterSummary = "Semua Data Persuratan",
    } = options;

    const proceed = await confirmLogoWarningIfNeeded(
        ["kop_kiri", "kop_kanan"],
        "Download Buku Agenda Surat PDF",
    );
    if (!proceed) return;

    const activeKop = getActiveKopConfig(kopConfig || unitSppg);
    const kopLogos = await resolveKopLogosForExport(activeKop, "Buku Agenda Surat PDF");

    const doc = new jsPDF({
        orientation: "landscape",
        unit: "mm",
        format: "a4",
        compress: true,
    });

    const pageW = doc.internal.pageSize.getWidth();
    const pageH = doc.internal.pageSize.getHeight();
    const marginX = 12;

    let y = drawKopPortraitOrLandscape(doc, activeKop, kopLogos, unitSppg, marginX, 10);

    doc.setFont("times", "bold");
    doc.setFontSize(12);
    doc.setTextColor(15, 23, 42);
    doc.text("BUKU AGENDA SURAT MASUK, SURAT KELUAR & TINDAK LANJUT", pageW / 2, y, {
        align: "center",
    });
    y += 4.8;
    doc.setFont("times", "italic");
    doc.setFontSize(9);
    doc.setTextColor(71, 85, 105);
    doc.text(`Cakupan Filter: ${cleanPdfText(filterSummary)} • Total ${surats.length} Surat`, pageW / 2, y, {
        align: "center",
    });
    y += 5;

    const statusLabelMap = {
        draft: "Draft",
        diterima: "Diterima",
        perlu_tindak_lanjut: "Perlu Tindak Lanjut",
        diproses: "Diproses / Disposisi",
        terkirim: "Terkirim",
        selesai: "Selesai",
        diarsipkan: "Diarsipkan",
    };

    const body =
        surats.length === 0
            ? [["-", "-", "-", "-", "-", "-", "Belum ada data persuratan pada filter terpilih.", "-"]]
            : surats.map((s, idx) => {
                  const dispSummary =
                      Array.isArray(s.disposisis) && s.disposisis.length > 0
                          ? s.disposisis
                                .map((d) => `${d.ke_nama} (${d.status_disposisi})`)
                                .join("\n")
                          : "-";
                  return [
                      String(idx + 1),
                      s.jenis_surat === "masuk" ? "Masuk" : "Keluar",
                      cleanPdfText(s.nomor_surat || "-"),
                      formatTanggalIndoSurat(s.tanggal_surat),
                      cleanPdfText(s.asal_atau_tujuan || "-"),
                      cleanPdfText(
                          `${s.perihal || "-"}${s.kategori_nama ? `\n[${s.kategori_kode} - ${s.kategori_nama}]` : ""}`,
                      ),
                      cleanPdfText(
                          `${statusLabelMap[s.status] || s.status}${s.batas_tindak_lanjut ? `\nTenggat: ${formatTanggalIndoSurat(s.batas_tindak_lanjut)}` : ""}`,
                      ),
                      cleanPdfText(dispSummary),
                  ];
              });

    autoTable(doc, {
        startY: y,
        margin: { left: marginX, right: marginX, top: 12, bottom: 14 },
        theme: "grid",
        styles: {
            font: "times",
            fontSize: 8,
            textColor: [15, 23, 42],
            lineColor: [148, 163, 184],
            lineWidth: 0.2,
            cellPadding: 1.8,
            valign: "top",
        },
        headStyles: {
            fillColor: [15, 23, 42],
            textColor: [255, 255, 255],
            fontStyle: "bold",
            halign: "center",
            valign: "middle",
        },
        head: [[
            "No",
            "Jenis",
            "Nomor Surat",
            "Tanggal Surat",
            "Asal / Tujuan",
            "Perihal & Klasifikasi",
            "Status & Tenggat",
            "Disposisi Staf",
        ]],
        body,
        columnStyles: {
            0: { cellWidth: 9, halign: "center" },
            1: { cellWidth: 16, halign: "center", fontStyle: "bold" },
            2: { cellWidth: 42 },
            3: { cellWidth: 26, halign: "center" },
            4: { cellWidth: 42 },
            5: { cellWidth: 64 },
            6: { cellWidth: 34, halign: "center" },
            7: { cellWidth: 40 },
        },
    });

    let fy = doc.lastAutoTable.finalY + 10;
    if (fy + 32 > pageH - 12) {
        doc.addPage("a4", "landscape");
        fy = 16;
    }

    const kota = activeKop?.kabupaten || unitSppg?.kabupaten || "Lokasi";
    const ttdX = pageW - marginX - 36;
    doc.setFont("times", "normal");
    doc.setFontSize(9.5);
    doc.setTextColor(15, 23, 42);
    doc.text(`${kota}, ${formatTanggalIndoSurat(new Date().toISOString().slice(0, 10))}`, ttdX, fy, {
        align: "center",
    });
    doc.text("Mengetahui,", ttdX, fy + 4.5, { align: "center" });
    doc.setFont("times", "bold");
    doc.text("Kepala SPPG,", ttdX, fy + 9, { align: "center" });
    doc.text(`( ${pejabatSppg?.kepala_sppg || "Kepala SPPG"} )`, ttdX, fy + 26, {
        align: "center",
    });
    if (pejabatSppg?.kepala_sppg_nip) {
        doc.setFont("times", "normal");
        doc.setFontSize(9);
        doc.text(`NIP. ${cleanPdfText(pejabatSppg.kepala_sppg_nip)}`, ttdX, fy + 30.5, {
            align: "center",
        });
    }

    const dateTag = new Date().toISOString().slice(0, 10);
    doc.save(`Buku_Agenda_Persuratan_${dateTag}.pdf`);
}
