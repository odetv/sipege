import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { getRincianBatasMakanList, sortRincianByKategori } from "@/Services/penerimaManfaatConfig";

const ROMAN_MONTHS = ["I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX", "X", "XI", "XII"];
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

function isPosyanduKategori(kategori) {
    const k = String(kategori || "").toLowerCase();
    return k.includes("posyandu") || k.includes("balita") || k.includes("bumil") || k.includes("busui");
}

function buildAlergiSummary(kpm) {
    const total = (Number(kpm?.alergi_porsi_kecil) || 0) + (Number(kpm?.alergi_porsi_besar) || 0);
    const list = Array.isArray(kpm?.keterangan_alergi) ? kpm.keterangan_alergi : [];
    const details = list
        .map((al) => {
            if (typeof al === "string") return al.trim();
            const jenis = al?.jenis_alergi_lainnya || al?.jenis_alergi || "";
            const jml = (Number(al?.porsi_kecil) || 0) + (Number(al?.porsi_besar) || 0);
            if (!jenis) return "";
            return jml > 0 ? `${jenis} (${jml})` : jenis;
        })
        .filter(Boolean);

    if (total === 0 && details.length === 0) {
        return "0 orang (tidak ada)";
    }
    if (details.length > 0) {
        return `${total} orang (${details.join(", ")})`;
    }
    return `${total} orang`;
}

function buildJadwalMakanText(kpm) {
    const list = getRincianBatasMakanList(kpm);
    if (!Array.isArray(list) || list.length === 0) {
        return "-";
    }
    const uniqueTimes = [...new Set(list.map((r) => r?.waktu_batas_makan || "11:00"))];
    if (uniqueTimes.length === 1) {
        return `Pukul ${uniqueTimes[0]} WITA`;
    }
    return list
        .map((r) => `${r.sub_kategori}: Pukul ${r.waktu_batas_makan || "11:00"} WITA`)
        .join(", ");
}

export async function downloadKpmPksPdf({ kpm, kpmIndex = 1, unitSppg = null, kepalaSppg = "" }) {
    if (!kpm) return;

    const doc = new jsPDF({
        orientation: "portrait",
        unit: "mm",
        format: "a4",
        compress: true,
        putOnlyUsedFonts: true,
        floatPrecision: 2,
    });

    const pageW = doc.internal.pageSize.getWidth();
    const marginX = 20;
    const contentW = pageW - marginX * 2;
    const isPosyandu = isPosyanduKategori(kpm.kategori);
    const sppgName = unitSppg?.nama || "-";
    const sppgId = unitSppg?.id_sppg || unitSppg?.kode_sppg || "SPPG";

    const now = new Date();
    const dd = String(now.getDate()).padStart(2, "0");
    const mm = String(now.getMonth() + 1).padStart(2, "0");
    const yyyy = now.getFullYear();
    const romanMonth = ROMAN_MONTHS[now.getMonth()] || "XII";
    const tglIndoLengkap = `${now.getDate()} ${BULAN_INDO[now.getMonth()]} ${yyyy}`;
    const seqNo = String(Math.max(1, Number(kpmIndex) || 1)).padStart(3, "0");
    const nomorSurat = `${seqNo}/PKS/SPK/SPPG-${sppgId}/${romanMonth}/${yyyy}`;

    // ─── PAGE 1: JUDUL (TANPA KOP), IDENTITAS & REKAPITULASI ─────────────
    let y = 18;
    doc.setFont("times", "bold");
    doc.setFontSize(11.5);
    doc.setTextColor(15, 23, 42);
    doc.text("SURAT PERNYATAAN KESEDIAAN", pageW / 2, y, { align: "center" });
    y += 5.5;
    doc.text("MENERIMA PROGRAM MAKAN BERGIZI GRATIS (MBG)", pageW / 2, y, { align: "center" });
    y += 5.5;
    doc.text(isPosyandu ? "POSYANDU / KELOMPOK PENERIMA MANFAAT" : "SATUAN PENDIDIKAN", pageW / 2, y, { align: "center" });
    y += 5.5;
    doc.setFont("times", "normal");
    doc.setFontSize(10.5);
    doc.text(`Nomor: ${nomorSurat}`, pageW / 2, y, { align: "center" });
    y += 8;

    const introText = isPosyandu
        ? "Yang bertanda tangan di bawah ini, selaku Ketua / Penanggung Jawab Posyandu, menyatakan kesediaan untuk menerima dan mendukung pelaksanaan Program Makan Bergizi Gratis (MBG) bagi sasaran penerima manfaat di wilayah binaan kami, dengan data dan keterangan sebagai berikut:"
        : "Yang bertanda tangan di bawah ini, selaku Kepala Satuan Pendidikan, menyatakan kesediaan untuk menerima dan mendukung pelaksanaan Program Makan Bergizi Gratis (MBG) bagi peserta didik di satuan pendidikan yang kami pimpin, dengan data dan keterangan sebagai berikut:";

    doc.setFontSize(10);
    const introLines = doc.splitTextToSize(introText, contentW);
    doc.text(introLines, marginX, y);
    y += introLines.length * 4.5 + 3;

    // Section I: Identitas
    doc.setFont("times", "bold");
    doc.setFontSize(10.5);
    doc.text(
        isPosyandu ? "I. IDENTITAS POSYANDU / PENERIMA MANFAAT" : "I. IDENTITAS SATUAN PENDIDIKAN",
        marginX,
        y
    );
    y += 2.5;

    const kecKab = [kpm.kecamatan, kpm.kabupaten].filter(Boolean).join(" / ") || "-";
    const telp = kpm.telepon_kepala || kpm.telepon_pic || "-";
    const jenjangText = kpm.kategori || "-";

    const identityRows = isPosyandu
        ? [
              ["Nama Posyandu / KPM", kpm.nama_kelompok || "-"],
              ["Kode Identitas", kpm.kode_identitas || "-"],
              ["Kategori", jenjangText],
              ["Alamat Lengkap", kpm.alamat_lengkap || "-"],
              ["Kecamatan / Kabupaten-Kota", kecKab],
              ["Nama Ketua / Penanggung Jawab", kpm.nama_kepala || kpm.nama_pic || "-"],
              ["No. Telepon/HP", telp],
              ["SPPG / ID SPPG", `${sppgName} / ${sppgId}`],
          ]
        : [
              ["Nama Satuan Pendidikan", kpm.nama_kelompok || "-"],
              [kpm.tipe_identitas || "NPSN", kpm.kode_identitas || "-"],
              ["Jenjang", jenjangText],
              ["Alamat Satuan Pendidikan", kpm.alamat_lengkap || "-"],
              ["Kecamatan / Kabupaten-Kota", kecKab],
              ["Nama Kepala Satuan Pendidikan", kpm.nama_kepala || "-"],
              ["No. Telepon/HP", telp],
              ["SPPG / ID SPPG", `${sppgName} / ${sppgId}`],
          ];

    autoTable(doc, {
        startY: y,
        margin: { left: marginX, right: marginX },
        body: identityRows,
        theme: "grid",
        styles: {
            font: "times",
            fontSize: 9.5,
            cellPadding: 2.2,
            lineColor: [148, 163, 184],
            lineWidth: 0.25,
            textColor: [15, 23, 42],
        },
        columnStyles: {
            0: {
                cellWidth: 56,
                fillColor: [191, 219, 254],
                fontStyle: "normal",
            },
            1: {
                cellWidth: "auto",
                fillColor: [255, 255, 255],
            },
        },
    });

    y = (doc.lastAutoTable?.finalY || y + 60) + 7;

    // Section II: Rekapitulasi Calon Penerima Manfaat (Hanya yang masuk / dimiliki KPM)
    doc.setFont("times", "bold");
    doc.setFontSize(10.5);
    doc.text("II. REKAPITULASI CALON PENERIMA MANFAAT", marginX, y);
    y += 2.5;

    const sortedRincian = sortRincianByKategori(Array.isArray(kpm.rincian) ? kpm.rincian : []);
    let lSum = 0;
    let pSum = 0;
    let tSum = 0;

    let rekapRows = [];
    if (sortedRincian.length > 0) {
        rekapRows = sortedRincian.map((r, idx) => {
            const rl = Number(r.jumlah_laki_laki || 0);
            const rp = Number(r.jumlah_perempuan || 0);
            const rt = Number(r.total || rl + rp);
            lSum += rl;
            pSum += rp;
            tSum += rt;
            return [
                String(idx + 1),
                r.sub_kategori || kpm.kategori || "-",
                String(rl),
                String(rp),
                String(rt),
                r.jenis_porsi || "",
            ];
        });
    } else {
        const lCount = Number(kpm.jumlah_laki_laki || 0);
        const pCount = Number(kpm.jumlah_perempuan || 0);
        const tCount = Number(kpm.total_penerima || lCount + pCount);
        lSum = lCount;
        pSum = pCount;
        tSum = tCount;
        rekapRows = [
            [
                "1",
                kpm.kategori || "-",
                String(lCount),
                String(pCount),
                String(tCount),
                "",
            ],
        ];
    }

    autoTable(doc, {
        startY: y,
        margin: { left: marginX, right: marginX },
        head: [["No", "Kelompok Kelas / Jenjang", "Laki-laki", "Perempuan", "Jumlah", "Keterangan"]],
        body: rekapRows,
        foot: [
            [
                "",
                { content: "TOTAL", styles: { halign: "center", fontStyle: "bold" } },
                String(lSum),
                String(pSum),
                String(tSum),
                "",
            ],
        ],
        theme: "grid",
        styles: {
            font: "times",
            fontSize: 9.5,
            cellPadding: 2.3,
            lineColor: [148, 163, 184],
            lineWidth: 0.25,
            textColor: [15, 23, 42],
        },
        headStyles: {
            fillColor: [30, 58, 95],
            textColor: [255, 255, 255],
            fontStyle: "bold",
            halign: "center",
        },
        footStyles: {
            fillColor: [248, 250, 252],
            textColor: [15, 23, 42],
            fontStyle: "bold",
            halign: "center",
        },
        columnStyles: {
            0: { halign: "center", cellWidth: 10 },
            1: { cellWidth: 52 },
            2: { halign: "center", cellWidth: 23 },
            3: { halign: "center", cellWidth: 25 },
            4: { halign: "center", cellWidth: 22 },
            5: { cellWidth: "auto" },
        },
    });

    y = (doc.lastAutoTable?.finalY || y + 35) + 4.5;
    doc.setFont("times", "italic");
    doc.setFontSize(9.5);
    const noteLines = doc.splitTextToSize(
        "Catatan: rekapitulasi disesuaikan dengan struktur kelas/rombongan belajar pada satuan pendidikan masing-masing.",
        contentW
    );
    doc.text(noteLines, marginX, y);

    // ─── PAGE 2: KETERANGAN TAMBAHAN, KOMITMEN & TANDA TANGAN ─────────────
    doc.addPage("a4", "portrait");
    y = 20;

    doc.setFont("times", "bold");
    doc.setFontSize(10.5);
    doc.text("III. KETERANGAN TAMBAHAN YANG PERLU DIPERHATIKAN", marginX, y);
    y += 5.5;

    const picInfo = kpm.nama_pic ? `${kpm.nama_pic} (PIC)` : (kpm.nama_kepala || "-");
    const totalKapasitas = tSum || Number(kpm.total_penerima || 0);
    const bulletsKet = [
        `Jumlah peserta didik dengan kondisi kesehatan khusus/alergi makanan: ${buildAlergiSummary(kpm)}`,
        `Jadwal makan yang diusulkan: ${buildJadwalMakanText(kpm)}`,
        `Ketersediaan ruang/area makan bersama: Ada (kapasitas ± ${totalKapasitas} orang)`,
        "Ketersediaan sarana cuci tangan dan sanitasi di lokasi penyaluran: Ada",
        `Titik/lokasi serah terima penyaluran MBG: ${kpm.nama_kelompok || "-"}`,
        `Penanggung jawab teknis dari ${isPosyandu ? "posyandu" : "satuan pendidikan"}: ${picInfo}`,
        "Hal lain yang perlu disampaikan: -",
    ];

    doc.setFont("times", "normal");
    doc.setFontSize(10);
    for (const b of bulletsKet) {
        doc.text("•", marginX + 2, y);
        const lines = doc.splitTextToSize(b, contentW - 7);
        doc.text(lines, marginX + 7, y);
        y += lines.length * 4.7 + 1.5;
    }

    y += 4;
    doc.setFont("times", "bold");
    doc.setFontSize(10.5);
    doc.text("IV. PERNYATAAN KESEDIAAN DAN KOMITMEN", marginX, y);
    y += 5.5;

    doc.setFont("times", "normal");
    doc.setFontSize(10);
    doc.text("Dengan ini kami menyatakan bersedia dan berkomitmen untuk:", marginX, y);
    y += 5.5;

    const bulletsKomitmen = [
        "Menyediakan data calon penerima manfaat yang akurat dan memutakhirkannya secara berkala;",
        `Menyediakan dan/atau memfasilitasi sarana pendukung penyaluran dan konsumsi MBG di lingkungan ${isPosyandu ? "posyandu" : "satuan pendidikan"};`,
        `Mendukung kelancaran pelaksanaan penyaluran, termasuk penunjukan penanggung jawab teknis di ${isPosyandu ? "posyandu" : "satuan pendidikan"};`,
        "Melaporkan setiap kendala, perubahan data, maupun kondisi khusus peserta didik kepada SPPG/Koordinator KPPG-Tim Pendamping Keluarga (TPK) secara berkala;",
        "Mematuhi ketentuan dan prosedur operasional (SOP) Program MBG yang berlaku.",
    ];

    for (const b of bulletsKomitmen) {
        doc.text("•", marginX + 2, y);
        const lines = doc.splitTextToSize(b, contentW - 7);
        doc.text(lines, marginX + 7, y);
        y += lines.length * 4.7 + 1.5;
    }

    y += 3;
    const closingLines = doc.splitTextToSize(
        "Demikian surat pernyataan kesediaan ini dibuat dengan sebenarnya-benarnya untuk dapat dipergunakan sebagaimana mestinya.",
        contentW
    );
    doc.text(closingLines, marginX, y);
    y += closingLines.length * 4.7 + 12;

    // Blok Tanda Tangan
    const kabName = kpm.kabupaten || unitSppg?.kabupaten || "Buleleng";
    const leftX = marginX + 36;
    const rightX = pageW - marginX - 36;

    doc.text(`${kabName}, ${tglIndoLengkap}`, rightX, y, { align: "center" });
    y += 5.5;
    doc.text("Yang Menyatakan,", leftX, y, { align: "center" });
    doc.text("Mengetahui,", rightX, y, { align: "center" });
    y += 22;

    doc.setFont("times", "italic");
    doc.text(isPosyandu ? "Ketua / Penanggung Jawab" : "Kepala Satuan Pendidikan", leftX, y, { align: "center" });
    doc.text("Kepala SPPG", rightX, y, { align: "center" });
    y += 5.5;

    doc.setFont("times", "normal");
    const namaKepalaSekolah = kpm.nama_kepala || kpm.nama_pic || "....................................";
    const namaKepalaSppg = kepalaSppg || "....................................";
    doc.text(`( ${namaKepalaSekolah} )`, leftX, y, { align: "center" });
    doc.text(`( ${namaKepalaSppg} )`, rightX, y, { align: "center" });

    const safeName = String(kpm.nama_kelompok || "KPM")
        .replace(/[\\/:*?"<>|]+/g, "")
        .trim();
    doc.save(`SPK ${safeName} ${dd}-${mm}-${yyyy}.pdf`);
}
