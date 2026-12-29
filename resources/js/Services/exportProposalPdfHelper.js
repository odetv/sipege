import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";

function formatNumber(val) {
    return new Intl.NumberFormat("id-ID", {
        maximumFractionDigits: 0,
    }).format(val || 0);
}

function formatRupiahPlain(val) {
    return new Intl.NumberFormat("id-ID", {
        maximumFractionDigits: 0,
    }).format(val || 0);
}

function formatTanggalIndo(dateStr) {
    if (!dateStr) return "........................";
    const dt = new Date(dateStr);
    if (Number.isNaN(dt.getTime())) return String(dateStr);
    return dt.toLocaleDateString("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
    });
}

async function loadImageAsDataUrl(url, maxPx = 240) {
    if (!url) return null;
    try {
        const res = await fetch(url, { mode: "cors" });
        if (!res.ok) return null;
        const blob = await res.blob();
        const rawUrl = await new Promise((resolve) => {
            const reader = new FileReader();
            reader.onloadend = () => resolve(reader.result);
            reader.onerror = () => resolve(null);
            reader.readAsDataURL(blob);
        });
        if (!rawUrl || typeof document === "undefined") return rawUrl;

        return await new Promise((resolve) => {
            const img = new Image();
            img.onload = () => {
                const scale = Math.min(1, maxPx / Math.max(img.width || maxPx, img.height || maxPx));
                const w = Math.max(1, Math.round((img.width || maxPx) * scale));
                const h = Math.max(1, Math.round((img.height || maxPx) * scale));
                const canvas = document.createElement("canvas");
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext("2d");
                if (!ctx) {
                    resolve(rawUrl);
                    return;
                }
                ctx.drawImage(img, 0, 0, w, h);
                resolve(canvas.toDataURL("image/png"));
            };
            img.onerror = () => resolve(rawUrl);
            img.src = rawUrl;
        });
    } catch {
        return null;
    }
}

export async function downloadProposalPdf({
    tahun,
    identitas,
    unitSppg,
    penerimaManfaatSummary,
    totalPenerimaManfaat,
    strukturOrganisasi,
    bab5Items,
    operasionalPerPosHarian,
    rabTahunanRows,
    rabTahunanTotals,
    rabBulananBreakdown,
    logoYayasanUrl,
}) {
    const doc = new jsPDF({
        orientation: "portrait",
        unit: "mm",
        format: "a4",
        compress: true,
    });

    const marginX = 22;
    const pageW = 210;
    const contentW = pageW - marginX * 2;
    const fontFamily = "times";

    const drawJustifiedParagraph = (text, x, y, maxW, lineHeight = 5.2) => {
        const lines = doc.splitTextToSize(text, maxW);
        lines.forEach((line, idx) => {
            if (idx === 0) {
                doc.text(`      ${line}`, x, y);
            } else {
                doc.text(line, x, y);
            }
            y += lineHeight;
        });
        return y;
    };

    // ========================
    // HALAMAN 1: COVER + BAB I (1.1 Bagian 1)
    // ========================
    let y = 20;
    const logoData = await loadImageAsDataUrl(logoYayasanUrl);
    if (logoData) {
        try {
            doc.addImage(logoData, "PNG", pageW / 2 - 13, y, 26, 26, "logo_yayasan", "FAST");
        } catch {
            doc.setFillColor(68, 114, 196);
            doc.circle(pageW / 2, y + 13, 13, "F");
        }
    } else {
        doc.setFillColor(68, 114, 196);
        doc.circle(pageW / 2, y + 13, 13, "F");
        doc.setFont(fontFamily, "normal");
        doc.setFontSize(8);
        doc.setTextColor(255, 255, 255);
        doc.text("Logo", pageW / 2, y + 11.5, { align: "center" });
        doc.text("Yayasan", pageW / 2, y + 15.5, { align: "center" });
    }

    y += 34;
    doc.setTextColor(15, 23, 42);
    doc.setFont(fontFamily, "bold");
    doc.setFontSize(12);
    doc.text("PROPOSAL", pageW / 2, y, { align: "center" });

    y += 7;
    doc.text(`PROGRAM MAKAN BERGIZI GRATIS TAHUN ${tahun}`, pageW / 2, y, { align: "center" });

    y += 7;
    doc.setFont(fontFamily, "normal");
    doc.setFontSize(11);
    doc.text(
        `Pihak penerima Bantuan Pemerintah ${identitas.pihak_penerima || "...................................."}`,
        pageW / 2,
        y,
        { align: "center" },
    );

    y += 14;
    doc.setFont(fontFamily, "bold");
    doc.setFontSize(11.5);
    doc.text("BAB I", pageW / 2, y, { align: "center" });
    y += 6;
    doc.text("PENDAHULUAN", pageW / 2, y, { align: "center" });

    y += 9;
    doc.setFontSize(11);
    doc.text("1.1. LATAR BELAKANG", marginX, y);
    y += 7;

    doc.setFont(fontFamily, "normal");
    doc.setFontSize(11);

    const p1 =
        "Masalah gizi buruk masih menjadi tantangan besar di berbagai daerah, terutama di desa terpencil yang memiliki akses terbatas terhadap makanan bergizi. Kondisi ini dapat berdampak negatif pada kesehatan dan perkembangan anak-anak serta produktivitas masyarakat. Oleh karena itu, diperlukan langkah nyata untuk memberikan akses makanan untuk perbaikan bergizi kepada Penerima Manfaat sekaligus meningkatkan kesadaran akan pentingnya pola makan sehat, disamping itu juga untuk mengurangi angka kemiskinan serta peningkatan ekonomi lokal.";
    const p2 =
        "Indonesia menghadapi berbagai tantangan permasalahan gizi yaitu stunting, wasting dan obesitas, salah satunya adalah prevalensi stunting yang tinggi akibat kekurangan gizi kronis. Data dari Kementerian Kesehatan menunjukkan bahwa anak-anak di bawah usia lima tahun di beberapa wilayah mengalami kekurangan gizi, yang berdampak pada tingkat kecerdasan dan daya saing mereka di masa depan. Program intervensi yang terfokus pada penyediaan makanan bergizi menjadi solusi yang mendesak untuk diterapkan.";

    const p3 =
        "Selain itu, akses makanan sehat sangat mahal serta kesadaran masyarakat tentang pentingnya pola makan sehat masih rendah. Banyak keluarga, terutama di wilayah pedesaan, belum memahami pentingnya asupan makanan bergizi untuk menunjang kesehatan. Hal ini diperparah oleh keterbatasan ekonomi yang membuat sebagian besar keluarga hanya mampu menyediakan makanan pokok tanpa memikirkan kandungan nutrisinya.";

    y = drawJustifiedParagraph(p1, marginX, y, contentW);
    y += 3;
    y = drawJustifiedParagraph(p2, marginX, y, contentW);
    y += 3;
    y = drawJustifiedParagraph(p3, marginX, y, contentW);

    // ========================
    // HALAMAN 2: BAB I LANJUTAN + 1.2 TUJUAN
    // ========================
    doc.addPage("a4", "portrait");
    y = 24;

    const p4 =
        "Program ini dirancang untuk memberikan dampak jangka pendek dan jangka panjang. Dalam jangka pendek, diharapkan masyarakat dapat merasakan manfaat langsung dari makanan bergizi yang disediakan. Dalam jangka panjang, program ini bertujuan untuk meningkatkan kualitas hidup masyarakat melalui edukasi berkelanjutan tentang pentingnya pola makan yang sehat.";

    y = drawJustifiedParagraph(p4, marginX, y, contentW);

    y += 10;
    doc.setFont(fontFamily, "bold");
    doc.text("1.2. TUJUAN", marginX, y);
    y += 6;
    doc.setFont(fontFamily, "normal");
    doc.text("Program ini bertujuan untuk:", marginX, y);
    y += 6;

    const tujuanList = [
        "Memberikan makanan bergizi secara gratis kepada kelompok penerima manfaat sesuai dengan Peraturan Presiden Nomor 115 Tahun 2025 tentang Tata Kelola Penyelenggaraan Program Makan Bergizi Gratis dengan target sesuai dengan Peraturan Badan Gizi Nasional Republik Indonesia Nomor 5 Tahun 2025 tentang Rencana Strategi Badan Gizi Nasional Tahun 2025-2029.",
        "Meningkatkan kesadaran masyarakat akan pentingnya pola makan sehat.",
        "Meningkatkan akses makanan gizi seimbang masyarakat di lokasi sasaran.",
    ];
    tujuanList.forEach((item, idx) => {
        const numText = `${idx + 1}.`;
        doc.text(numText, marginX + 4, y);
        const lines = doc.splitTextToSize(item, contentW - 10);
        lines.forEach((ln) => {
            doc.text(ln, marginX + 10, y);
            y += 5.2;
        });
        y += 1.5;
    });

    // ========================
    // HALAMAN 3: BAB II PELAKSANAAN KEGIATAN
    // ========================
    doc.addPage("a4", "portrait");
    y = 22;
    doc.setFont(fontFamily, "bold");
    doc.setFontSize(11.5);
    doc.text("BAB II", pageW / 2, y, { align: "center" });
    y += 6;
    doc.text("PELAKSANAAN KEGIATAN", pageW / 2, y, { align: "center" });

    y += 9;
    doc.setFontSize(11);
    doc.text("2.1. LOKASI", marginX, y);
    y += 6;
    doc.setFont(fontFamily, "normal");
    doc.text(`Kegiatan ini akan dilaksanakan di: ${unitSppg?.nama || "-"}`, marginX, y);
    y += 6;

    const lokasiRows = [
        ["Alamat", unitSppg?.alamat_lengkap || "-"],
        ["Desa/Kelurahan", unitSppg?.desa_kelurahan || "-"],
        ["Kecamatan", unitSppg?.kecamatan || "-"],
        ["Kabupaten/Kota", unitSppg?.kabupaten || "-"],
        ["Provinsi", unitSppg?.provinsi || "-"],
    ];
    lokasiRows.forEach(([lbl, val]) => {
        doc.text(lbl, marginX, y);
        doc.text(":", marginX + 35, y);
        const valLines = doc.splitTextToSize(String(val), contentW - 40);
        valLines.forEach((ln) => {
            doc.text(ln, marginX + 39, y);
            y += 5.2;
        });
    });

    y += 6;
    doc.setFont(fontFamily, "bold");
    doc.text("2.2. PENERIMA MANFAAT", marginX, y);
    y += 6;
    doc.setFont(fontFamily, "normal");
    const pmIntro =
        "(Diisi sesuai dengan jumlah penerima manfaat yang akan dilayani di sekitar SPPG, dengan radius jarak tempuh maksimal 30 menit. Untuk menjaga mutu dan keamanan pangan, makanan yang telah diporsikan wajib dikonsumsi oleh penerima manfaat maksimal 4 (empat) jam dan 2 (dua) jam untuk balita 6-11 bulan setelah diproduksi. Menetapkan jumlah penerima manfaat hasil sinkronisasi sesuai kategori:";
    const pmLines = doc.splitTextToSize(pmIntro, contentW);
    pmLines.forEach((ln) => {
        doc.text(ln, marginX, y);
        y += 5;
    });
    y += 3;

    const pesertaDidik = (penerimaManfaatSummary || []).filter((r) => r.group === "Kelompok Peserta Didik");
    const nonPesertaDidik = (penerimaManfaatSummary || []).filter((r) => r.group === "Kelompok Non Peserta Didik");

    const pmTableBody = [
        [{ content: "Kelompok Peserta Didik", colSpan: 3, styles: { fontStyle: "bold" } }],
        ...pesertaDidik.map((r) => [
            { content: `${r.no}.`, styles: { halign: "center" } },
            r.label,
            { content: formatNumber(r.jumlah), styles: { halign: "right" } },
        ]),
        [{ content: "Kelompok Non Peserta Didik", colSpan: 3, styles: { fontStyle: "bold" } }],
        ...nonPesertaDidik.map((r) => [
            { content: `${r.no}.`, styles: { halign: "center" } },
            r.label,
            { content: formatNumber(r.jumlah), styles: { halign: "right" } },
        ]),
        [
            { content: "TOTAL PENERIMA MANFAAT", colSpan: 2, styles: { fontStyle: "bold", halign: "right" } },
            { content: formatNumber(totalPenerimaManfaat), styles: { fontStyle: "bold", halign: "right" } },
        ],
    ];

    autoTable(doc, {
        startY: y,
        margin: { left: marginX, right: marginX },
        head: [[
            { content: "NO", styles: { halign: "center" } },
            "JENIS KELOMPOK PENERIMA MANFAAT",
            { content: "JUMLAH", styles: { halign: "center" } },
        ]],
        body: pmTableBody,
        theme: "grid",
        styles: {
            font: fontFamily,
            fontSize: 10,
            textColor: [15, 23, 42],
            lineColor: [51, 65, 85],
            lineWidth: 0.2,
            cellPadding: 2,
        },
        headStyles: {
            fillColor: [248, 250, 252],
            textColor: [15, 23, 42],
            fontStyle: "bold",
        },
        columnStyles: {
            0: { cellWidth: 14 },
            2: { cellWidth: 32 },
        },
    });

    // ========================
    // HALAMAN 4: BAB III PROFIL ORGANISASI
    // ========================
    doc.addPage("a4", "portrait");
    y = 22;
    doc.setFont(fontFamily, "bold");
    doc.setFontSize(11.5);
    doc.text("BAB III", pageW / 2, y, { align: "center" });
    y += 6;
    doc.text("PROFIL ORGANISASI", pageW / 2, y, { align: "center" });

    y += 9;
    doc.setFontSize(11);
    doc.text("3.1. VISI", marginX, y);
    y += 6;
    doc.setFont(fontFamily, "normal");
    doc.text("Mewujudkan masyarakat sehat dan sejahtera melalui pola makan bergizi.", marginX + 6, y);

    y += 9;
    doc.setFont(fontFamily, "bold");
    doc.text("3.2. MISI", marginX, y);
    y += 6;
    doc.setFont(fontFamily, "normal");
    const misiList = [
        "Memberikan makanan bergizi kepada penerima manfaat (peserta didik, non peserta didik) untuk program makan bergizi gratis.",
        "Menyediakan edukasi tentang pentingnya makanan beragam, bergizi seimbang dan keamanan pangan.",
        "Bekerja sama dengan berbagai pihak untuk mendukung keberlanjutan program.",
    ];
    misiList.forEach((m, i) => {
        doc.text(`${i + 1}.`, marginX + 4, y);
        const lines = doc.splitTextToSize(m, contentW - 10);
        lines.forEach((ln) => {
            doc.text(ln, marginX + 10, y);
            y += 5.2;
        });
    });

    y += 6;
    doc.setFont(fontFamily, "bold");
    doc.text("3.3. PROGRAM KERJA", marginX, y);
    y += 6;
    doc.setFont(fontFamily, "normal");
    doc.text("Pihak penerima bantuan pemerintah memiliki beberapa program kerja, termasuk:", marginX, y);
    y += 6;
    const progList = [
        "Penyiapan SPPG makan bergizi gratis.",
        "Penyediaan makanan bergizi gratis.",
        "Pemantauan dan evaluasi program makan bergizi gratis.",
    ];
    progList.forEach((p, i) => {
        doc.text(`${i + 1}.`, marginX + 4, y);
        doc.text(p, marginX + 10, y);
        y += 5.5;
    });

    y += 6;
    doc.setFont(fontFamily, "bold");
    doc.text("3.4. KEGIATAN", marginX, y);
    y += 6;
    doc.setFont(fontFamily, "normal");
    const kegiatanItems = [
        "1. Nama Kegiatan: Program Makan Bergizi Gratis.",
        "2. Bentuk Kegiatan: Penyediaan makanan bergizi secara gratis kepada kelompok penerima manfaat, disertai dengan edukasi singkat tentang pola makan sehat.",
        "3. Dasar Pemikiran: Gizi yang baik merupakan fondasi untuk kesehatan dan produktivitas kelompok penerima manfaat. Memberikan akses makanan bergizi seimbang dapat membantu mengatasi masalah gizi buruk secara langsung.",
        "4. Tujuan Kegiatan: Meningkatkan status gizi penerima manfaat dan kesadaran tentang pentingnya pola makan sehat.",
    ];
    kegiatanItems.forEach((k) => {
        const lines = doc.splitTextToSize(k, contentW - 6);
        lines.forEach((ln) => {
            doc.text(ln, marginX + 4, y);
            y += 5.2;
        });
        y += 1;
    });

    doc.text("5. Pelaksanaan Kegiatan", marginX + 4, y);
    y += 5.5;
    const locLine = `a) Lokasi: ${unitSppg?.alamat_lengkap || "-"}, Desa/Kel. ${unitSppg?.desa_kelurahan || "-"}, Kecamatan ${unitSppg?.kecamatan || "-"}, Kabupaten/Kota ${unitSppg?.kabupaten || "-"}, Provinsi ${unitSppg?.provinsi || "-"}.`;
    doc.splitTextToSize(locLine, contentW - 12).forEach((ln) => {
        doc.text(ln, marginX + 10, y);
        y += 5.2;
    });
    const pmDesc = `b) Penerima Manfaat: Peserta didik Satuan Pendidikan dari semua jenjang pendidikan, Pendidik, Tenaga Kependidikan, Ibu hamil (bumil), ibu menyusui (busui), dan anak balita (usia 6-59 bulan) sebanyak ${formatNumber(totalPenerimaManfaat)} orang.`;
    doc.splitTextToSize(pmDesc, contentW - 12).forEach((ln) => {
        doc.text(ln, marginX + 10, y);
        y += 5.2;
    });

    // ========================
    // HALAMAN 5: BAB IV STRUKTUR ORGANISASI
    // ========================
    doc.addPage("a4", "portrait");
    y = 24;
    doc.setFont(fontFamily, "bold");
    doc.setFontSize(11.5);
    doc.text("BAB IV", pageW / 2, y, { align: "center" });
    y += 6;
    doc.text("STRUKTUR ORGANISASI", pageW / 2, y, { align: "center" });

    y += 10;
    doc.setFont(fontFamily, "normal");
    doc.setFontSize(11);
    doc.text("Struktur organisasi yang terlibat dalam pelaksanaan program ini adalah:", marginX, y);
    y += 8;

    (strukturOrganisasi || []).forEach((row, idx) => {
        const num = `${idx + 1}.`;
        doc.text(num, marginX, y);
        const labelLines = doc.splitTextToSize(row.label, 84);
        labelLines.forEach((ln, lIdx) => {
            doc.text(ln, marginX + 7, y + lIdx * 5);
        });
        doc.text(":", marginX + 93, y);
        doc.text(row.nama || "-", marginX + 97, y);
        y += Math.max(8, labelLines.length * 5.2 + 2.5);
    });

    // ========================
    // HALAMAN 6-8 (LANDSCAPE): BAB V RINCIAN BIAYA OPERASIONAL
    // ========================
    doc.addPage("a4", "landscape");
    const landW = 297;
    const landMargin = 18;
    y = 20;
    doc.setFont(fontFamily, "bold");
    doc.setFontSize(11.5);
    doc.text("BAB V", landW / 2, y, { align: "center" });
    y += 6;
    doc.text("RINCIAN BIAYA OPERASIONAL", landW / 2, y, { align: "center" });

    autoTable(doc, {
        startY: y + 6,
        margin: { left: landMargin, right: landMargin },
        head: [[
            { content: "No", styles: { halign: "center" } },
            "Kebutuhan",
            { content: "Biaya per hari (Rp)\nKeterangan", styles: { halign: "center" } },
            { content: "Keterangan", styles: { halign: "center" } },
        ]],
        body: (bab5Items || []).map((item) => [
            { content: `${item.no}.`, styles: { halign: "center" } },
            item.kebutuhan,
            {
                content:
                    operasionalPerPosHarian[item.no] > 0
                        ? formatRupiahPlain(operasionalPerPosHarian[item.no])
                        : "-",
                styles: { halign: "right" },
            },
            item.keterangan,
        ]),
        theme: "grid",
        styles: {
            font: fontFamily,
            fontSize: 9.5,
            textColor: [15, 23, 42],
            lineColor: [51, 65, 85],
            lineWidth: 0.2,
            cellPadding: 2.5,
            valign: "top",
        },
        headStyles: {
            fillColor: [248, 250, 252],
            textColor: [15, 23, 42],
            fontStyle: "bold",
            valign: "middle",
        },
        columnStyles: {
            0: { cellWidth: 12 },
            1: { cellWidth: 48 },
            2: { cellWidth: 34 },
        },
    });

    // ========================
    // HALAMAN 9+ (LANDSCAPE): BAB VI RAB TAHUNAN (1 HALAMAN)
    // ========================
    doc.addPage("a4", "landscape");
    y = 14;
    doc.setFont(fontFamily, "bold");
    doc.setFontSize(11);
    doc.text("BAB VI", landW / 2, y, { align: "center" });
    y += 5;
    doc.text("RAB (RENCANA ANGGARAN BIAYA) TAHUNAN", landW / 2, y, { align: "center" });

    const rabBody = (rabTahunanRows || []).map((row) => [
        { content: String(row.no), styles: { halign: "center" } },
        row.kebutuhan,
        { content: row.jumlahPaket > 0 ? formatNumber(row.jumlahPaket) : "...", styles: { halign: "right" } },
        { content: formatNumber(row.hargaSatuan), styles: { halign: "right" } },
        { content: row.biayaHari > 0 ? formatNumber(row.biayaHari) : "...", styles: { halign: "right" } },
        { content: row.biaya2Minggu > 0 ? formatNumber(row.biaya2Minggu) : "...", styles: { halign: "right" } },
        { content: row.biayaBulan > 0 ? formatNumber(row.biayaBulan) : "...", styles: { halign: "right" } },
        { content: row.biayaTahunan > 0 ? formatNumber(row.biayaTahunan) : "...", styles: { halign: "right" } },
        row.keterangan,
    ]);

    rabBody.push([
        { content: "Total", colSpan: 4, styles: { fontStyle: "bold", halign: "center" } },
        { content: formatNumber(rabTahunanTotals?.biayaHari || 0), styles: { fontStyle: "bold", halign: "right" } },
        { content: formatNumber(rabTahunanTotals?.biaya2Minggu || 0), styles: { fontStyle: "bold", halign: "right" } },
        { content: formatNumber(rabTahunanTotals?.biayaBulan || 0), styles: { fontStyle: "bold", halign: "right" } },
        { content: formatNumber(rabTahunanTotals?.biayaTahunan || 0), styles: { fontStyle: "bold", halign: "right" } },
        "",
    ]);

    autoTable(doc, {
        startY: y + 4,
        margin: { left: 14, right: 14, bottom: 10 },
        head: [
            [
                "No",
                "Kebutuhan",
                "Jumlah paket MBG*\n(Paket)",
                "Harga Satuan\n(Rp)",
                "Biaya per hari\n(Rp)",
                "Biaya per 2 mingguan\n(Rp)",
                "Biaya per bulan\n(Rp)",
                `Jumlah Biaya s/d 31 Des ${tahun}\n(Rp)`,
                "Keterangan",
            ],
            ["1", "2", "3", "4", "5", "6", "7", "8", "9"],
        ],
        body: rabBody,
        theme: "grid",
        styles: {
            font: fontFamily,
            fontSize: 8.2,
            textColor: [15, 23, 42],
            lineColor: [51, 65, 85],
            lineWidth: 0.2,
            cellPadding: 1.5,
            valign: "top",
        },
        headStyles: {
            fillColor: [248, 250, 252],
            textColor: [15, 23, 42],
            fontStyle: "bold",
            halign: "center",
            valign: "middle",
        },
        columnStyles: {
            0: { cellWidth: 9 },
            1: { cellWidth: 68 },
            2: { cellWidth: 20 },
            3: { cellWidth: 19 },
            4: { cellWidth: 22 },
            5: { cellWidth: 24 },
            6: { cellWidth: 24 },
            7: { cellWidth: 28 },
        },
    });

    let noteY = (doc.lastAutoTable?.finalY || 135) + 5;
    if (noteY > 196) {
        doc.addPage("a4", "landscape");
        noteY = 16;
    }
    doc.setFont(fontFamily, "normal");
    doc.setFontSize(8.2);
    const notes = [
        "Keterangan:",
        "*) Diisi sesuai jumlah penerima manfaat yang akan dilayani di sekitar SPPG dengan jarak sekitar 6 km dan/atau dengan jarak tempuh maksimal 30 menit dari lokasi SPPG.",
        "**) Biaya Riil: besarannya berdasarkan kebutuhan riil dengan merujuk kepada Harga Eceran tertinggi (HET) perwilayah untuk beras premium, sedangkan bahan baku lainnya merujuk kepada Harga Acuan Pembelian (HAP) di tingkat konsumen.",
        "***) Jumlah hari penyaluran efektif per bulan dihitung berdasarkan 5 (lima) hari KBM dalam seminggu dikurangi hari libur nasional dan hari libur kalender akademik, serta hari pembelajaran jarak jauh (jika ada).",
        "****) Memasukan sisa uang yang ada dalam Virtual Account sebagai pengurang jumlah anggaran yg diajukan dalam proposal.",
    ];
    notes.forEach((n) => {
        const lines = doc.splitTextToSize(n, landW - 28);
        lines.forEach((ln) => {
            doc.text(ln, 14, noteY);
            noteY += 3.8;
        });
        noteY += 0.6;
    });

    if (Array.isArray(rabBulananBreakdown) && rabBulananBreakdown.length > 0) {
        rabBulananBreakdown.forEach((m) => {
            doc.addPage("a4", "landscape");
            let mY = 14;
            doc.setFont(fontFamily, "normal");
            doc.setFontSize(10);
            doc.text(`Rencana Anggaran Biaya Bulan ${m.bulanNama}`, 14, mY);

            const mBody = (m.rows || []).map((r) => [
                { content: String(r.no), styles: { halign: "center" } },
                r.kebutuhan,
                { content: r.jumlahPaket > 0 ? formatNumber(r.jumlahPaket) : "...", styles: { halign: "right" } },
                { content: formatNumber(r.hargaSatuan), styles: { halign: "right" } },
                { content: r.biayaHari > 0 ? formatNumber(r.biayaHari) : "...", styles: { halign: "right" } },
                { content: r.biaya2Minggu > 0 ? formatNumber(r.biaya2Minggu) : "...", styles: { halign: "right" } },
                { content: String(r.hariEfektif), styles: { halign: "center" } },
                { content: r.biayaBulan > 0 ? formatNumber(r.biayaBulan) : "...", styles: { halign: "right" } },
                r.keterangan,
            ]);

            mBody.push([
                { content: "Total", colSpan: 4, styles: { fontStyle: "bold", halign: "center" } },
                { content: formatNumber(m.totalHari || 0), styles: { fontStyle: "bold", halign: "right" } },
                { content: formatNumber(m.total2Minggu || 0), styles: { fontStyle: "bold", halign: "right" } },
                "",
                { content: formatNumber(m.totalBulan || 0), styles: { fontStyle: "bold", halign: "right" } },
                "",
            ]);

            autoTable(doc, {
                startY: mY + 3,
                margin: { left: 14, right: 14, bottom: 10 },
                head: [
                    [
                        "No",
                        "Kebutuhan",
                        "Jumlah paket MBG*\n(Paket)",
                        "Harga Satuan\n(Rp)",
                        "Biaya per hari\n(Rp)",
                        "Biaya per 2 mingguan\n(Rp)",
                        "Jumlah hari pelayanan efektif dalam 1 bulan",
                        "Biaya per bulan\n(Rp)",
                        "Keterangan",
                    ],
                    ["1", "2", "3", "4", "5", "6", "7", "8", "9"],
                    ["", "", "", "", "(5)=(3)*(4)", "(6)=(5)*12", "", "(8)=(7)*(5)", ""],
                ],
                body: mBody,
                theme: "grid",
                styles: {
                    font: fontFamily,
                    fontSize: 8.0,
                    textColor: [15, 23, 42],
                    lineColor: [51, 65, 85],
                    lineWidth: 0.2,
                    cellPadding: 1.4,
                    valign: "top",
                },
                headStyles: {
                    fillColor: [248, 250, 252],
                    textColor: [15, 23, 42],
                    fontStyle: "bold",
                    halign: "center",
                    valign: "middle",
                },
                columnStyles: {
                    0: { cellWidth: 9 },
                    1: { cellWidth: 64 },
                    2: { cellWidth: 19 },
                    3: { cellWidth: 18 },
                    4: { cellWidth: 21 },
                    5: { cellWidth: 23 },
                    6: { cellWidth: 22 },
                    7: { cellWidth: 24 },
                },
            });

            let cY = (doc.lastAutoTable?.finalY || 140) + 5;
            if (cY > 196) {
                doc.addPage("a4", "landscape");
                cY = 16;
            }
            doc.setFont(fontFamily, "normal");
            doc.setFontSize(8.5);
            doc.text("Catatan :", 14, cY);
            cY += 4.2;
            doc.text(`*Jumlah hari pelayanan efektif = ${m.hariEfektif} hari`, 14, cY);
            cY += 4.2;
            doc.text("Hari pelayanan efektif belum memperhitungkan hari libur nasional dan kalender akademik", 14, cY);
        });
    }

    // ========================
    // HALAMAN 13 (PORTRAIT): BAB VII PENUTUP
    // ========================
    doc.addPage("a4", "portrait");
    y = 26;
    doc.setFont(fontFamily, "bold");
    doc.setFontSize(11.5);
    doc.text("BAB VII", pageW / 2, y, { align: "center" });
    y += 6;
    doc.text("PENUTUP", pageW / 2, y, { align: "center" });

    y += 10;
    doc.setFont(fontFamily, "normal");
    doc.setFontSize(11);
    doc.text("Program ini diharapkan bermanfaat bagi masyarakat. Informasi lebih lanjut:", marginX, y);
    y += 8;

    const penutupRows = [
        [identitas.is_perseorangan ? "Nama Mitra" : "Nama Yayasan", identitas.nama_yayasan || "-"],
        [identitas.is_perseorangan ? "Nomor Rekening" : "Nomor Rekening Yayasan", identitas.nomor_rekening_yayasan || "-"],
        ["NPWP", identitas.npwp || "-"],
        ["Nomor HP contact person", identitas.contact_person || "-"],
    ];
    penutupRows.forEach(([lbl, val]) => {
        doc.setFont(fontFamily, "bold");
        doc.text(lbl, marginX, y);
        doc.text(":", marginX + 52, y);
        doc.setFont(fontFamily, "normal");
        doc.text(String(val), marginX + 56, y);
        y += 6.5;
    });

    y += 14;
    doc.text(
        `${identitas.tempat_ttd || "................"}, ${formatTanggalIndo(identitas.tanggal_ttd)}`,
        pageW / 2 + 12,
        y,
    );
    y += 6;
    doc.text(
        identitas.is_perseorangan ? "Perwakilan Mitra" : "Perwakilan Yayasan",
        marginX,
        y,
    );
    doc.text("Kepala SPPG", pageW / 2 + 12, y);

    y += 28;
    doc.text(`(${identitas.perwakilan_yayasan || "...................................."})`, marginX, y);
    doc.text(`(${identitas.kepala_sppg_nama || "...................................."})`, pageW / 2 + 12, y);

    y += 16;
    const namaOrgFooter = identitas.is_perseorangan
        ? `Mitra ${identitas.nama_yayasan || "...................."}`
        : /^yayasan\b/i.test(identitas.nama_yayasan || "")
            ? identitas.nama_yayasan
            : `Yayasan ${identitas.nama_yayasan || "...................."}`;
    doc.text(namaOrgFooter, marginX, y);
    y += 6;
    doc.text(identitas.is_perseorangan ? "(Pimpinan Mitra)" : "(Ketua Yayasan)", marginX, y);

    // Tanda materai kecil buram di dalam space tanda tangan
    doc.setDrawColor(190, 198, 208);
    doc.setLineDashPattern([1.2, 1.2], 0);
    doc.rect(marginX + 2, y + 6, 18, 12);
    doc.setLineDashPattern([], 0);
    doc.setFontSize(8);
    doc.setTextColor(175, 184, 196);
    doc.text("Materai", marginX + 11, y + 13, { align: "center" });
    doc.setFontSize(11);
    doc.setTextColor(15, 23, 42);

    y += 28;
    doc.text(`(${identitas.ketua_yayasan || "...................................."})`, marginX, y);

    const cleanSppgName = String(unitSppg?.nama || "SPPG")
        .replace(/[\\/:*?"<>|]+/g, " ")
        .replace(/\s+/g, " ")
        .trim();
    doc.save(`Proposal MBG ${cleanSppgName} Tahun ${tahun}.pdf`);
}
