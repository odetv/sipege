import jsPDF from "jspdf";
import { drawKopSppgPdf } from "@/Services/exportLaporanPenggunaanDanaPdfHelper";

export function buildSupplierPksForm(supplier = {}, unitSppg = {}, kepalaSppg = "") {
    const sup = supplier || {};
    const unit = unitSppg || {};
    const now = new Date();
    const days = ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"];
    const months = [
        "Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember",
    ];
    const dd = String(now.getDate()).padStart(2, "0");
    const mm = String(now.getMonth() + 1).padStart(2, "0");
    const yyyy = now.getFullYear();
    const romanMonths = [
        "I", "II", "III", "IV", "V", "VI",
        "VII", "VIII", "IX", "X", "XI", "XII",
    ];
    const romanMonth = romanMonths[now.getMonth()] || "XII";
    const nomorUrut = String(sup.id || 1).padStart(3, "0");

    const isPerseorangan =
        String(unit.jenis_legalitas || "Yayasan").toLowerCase() === "perseorangan" ||
        String(unit.mitra_jenis_instansi || "").toLowerCase() === "perseorangan";

    const instansiYayasan = isPerseorangan
        ? (unit.mitra_nama_instansi || unit.mitra_nama_pimpinan || "")
        : (unit.yayasan_nama || unit.mitra_nama_instansi || unit.nama_yayasan || "");

    const pihakKesatuNama = unit.mitra_nama_pimpinan || "";

    const pihakKesatuJabatan = pihakKesatuNama
        ? (isPerseorangan ? "Pimpinan" : "Perwakilan Yayasan")
        : "";

    const unitAlamatParts = isPerseorangan
        ? [
              unit.alamat_lengkap,
              unit.desa_kelurahan,
              unit.kecamatan ? `Kec. ${unit.kecamatan}` : "",
              unit.kabupaten,
              unit.provinsi,
              unit.kode_pos,
          ].filter(Boolean)
        : [
              unit.yayasan_alamat_lengkap,
              unit.yayasan_desa_kelurahan,
              unit.yayasan_kecamatan ? `Kec. ${unit.yayasan_kecamatan}` : "",
              unit.yayasan_kabupaten,
              unit.yayasan_provinsi,
              unit.yayasan_kode_pos,
          ].filter(Boolean);

    const rawPhone = String(unit.mitra_no_telp || (!isPerseorangan ? unit.yayasan_no_telp : "") || "").trim();
    const formattedPhone = rawPhone
        ? (rawPhone.startsWith("+") ? rawPhone : `+${rawPhone.replace(/^0/, "62")}`)
        : "";

    const supAlamatParts = [
        sup.alamat_lengkap,
        sup.kelurahan,
        sup.kecamatan ? `Kec. ${sup.kecamatan}` : "",
        sup.kabupaten,
        sup.provinsi,
        sup.kode_pos,
    ].filter(Boolean);

    const komoditasText =
        Array.isArray(sup.komoditas) && sup.komoditas.length > 0
            ? sup.komoditas.join(", ")
            : "Bahan baku pangan dan non-pangan sesuai kebutuhan operasional SPPG";

    const kodeInstansiPks = (!isPerseorangan && unit.yayasan_id)
        ? unit.yayasan_id
        : (unit.kode_sppg || unit.id_sppg || "SPPG");

    return {
        nomor_pks: `${nomorUrut}/PKS/SUP/${kodeInstansiPks}/${romanMonth}/${yyyy}`,
        hari: days[now.getDay()],
        tanggal_kata: String(now.getDate()),
        bulan_kata: months[now.getMonth()],
        tahun_kata: "Dua Ribu Dua Puluh Enam",
        tanggal_angka: `${dd}-${mm}-${yyyy}`,
        is_perseorangan: isPerseorangan,
        pihak_kesatu_instansi: instansiYayasan,
        pihak_kesatu_nama: pihakKesatuNama,
        pihak_kesatu_jabatan: pihakKesatuJabatan,
        pihak_kesatu_id: isPerseorangan ? (unit.mitra_nik || "") : (unit.yayasan_id || unit.yayasan_nib || ""),
        pihak_kesatu_alamat: unitAlamatParts.join(", "),
        pihak_kesatu_telepon: formattedPhone,
        pihak_kesatu_ttd_label: isPerseorangan ? "Pimpinan," : "Perwakilan Yayasan,",
        pihak_kesatu_peran: isPerseorangan
            ? `Pimpinan ${instansiYayasan || "Mitra Perseorangan"} selaku pihak penerima Bantuan Pemerintah Perseorangan`
            : `Perwakilan Yayasan ${instansiYayasan || ""} selaku pihak penerima Bantuan Pemerintah`,
        nama_sppg: unit.nama || "",
        kabupaten_sppg: unit.kabupaten || "",
        pihak_kedua_nama: sup.nama_pemilik || sup.nama_sesuai_nib || sup.nama_usaha || "-",
        pihak_kedua_nik: sup.nik_pemilik || "-",
        pihak_kedua_nib: sup.nib || sup.npwp || "-",
        pihak_kedua_alamat: supAlamatParts.join(", ") || "-",
        pihak_kedua_usaha: sup.nama_usaha || sup.nama_sesuai_nib || "-",
        pihak_kedua_jabatan: "Direktur / Perwakilan / Pemilik",
        bahan_baku: komoditasText,
        toleransi_menit: "30",
        rekening_bank: sup.nama_bank || "-",
        rekening_nomor: sup.nomor_rekening || "-",
        rekening_atas_nama: sup.nama_pemilik_rekening || "-",
        tanggal_berakhir: `31 Desember ${yyyy}`,
        jangka_waktu_bulan: "12",
        kepala_sppg: kepalaSppg || "",
    };
}

export async function downloadSupplierPksPdf(form, kopConfig = null, unitSppg = null) {
    const doc = new jsPDF({
        orientation: "portrait",
        unit: "mm",
        format: "a4",
    });

    const margin = 18;
    const pageW = doc.internal.pageSize.getWidth();
    const pageH = doc.internal.pageSize.getHeight();
    const contentW = pageW - margin * 2;

    let y = await drawKopSppgPdf(doc, kopConfig, unitSppg);
    y += 6;

    const ensureSpace = (needed = 12) => {
        if (y + needed > pageH - 16) {
            doc.addPage();
            y = 18;
        }
    };

    const writeCentered = (text, size = 10.5, bold = false, gap = 4.8) => {
        doc.setFont("times", bold ? "bold" : "normal");
        doc.setFontSize(size);
        const lines = doc.splitTextToSize(String(text || ""), contentW);
        ensureSpace(lines.length * gap);
        doc.text(lines, pageW / 2, y, { align: "center" });
        y += lines.length * gap;
    };

    const writePara = (text, indent = 0, size = 10, bold = false, gap = 4.4) => {
        doc.setFont("times", bold ? "bold" : "normal");
        doc.setFontSize(size);
        const lines = doc.splitTextToSize(String(text || ""), contentW - indent);
        ensureSpace(lines.length * gap);
        doc.text(lines, margin + indent, y);
        y += lines.length * gap;
    };

    const writeKv = (label, val) => {
        doc.setFont("times", "normal");
        doc.setFontSize(10);
        const displayVal = val !== undefined && val !== null && String(val).trim() !== "" ? String(val) : "";
        const valLines = displayVal ? doc.splitTextToSize(displayVal, contentW - 76) : [""];
        ensureSpace(Math.max(1, valLines.length) * 4.6);
        doc.text(label, margin + 4, y);
        doc.text(":", margin + 72, y);
        if (displayVal) {
            doc.text(valLines, margin + 76, y);
        }
        y += Math.max(4.6, valLines.length * 4.6);
    };

    const writeNumbered = (prefix, text, prefixIndent = 0, textIndent = 7.5, gap = 4.4) => {
        doc.setFont("times", "normal");
        doc.setFontSize(10);
        const lines = doc.splitTextToSize(String(text || ""), contentW - textIndent);
        ensureSpace(lines.length * gap);
        doc.text(String(prefix || ""), margin + prefixIndent, y);
        doc.text(lines, margin + textIndent, y);
        y += lines.length * gap + 0.6;
    };

    const writeAyat = (num, text) => writeNumbered(num, text, 0, 7.5, 4.4);
    const writeSub = (letter, text) => writeNumbered(letter, text, 7.5, 13.5, 4.4);

    const writeClauseTitle = (pasal, judul) => {
        y += 4.5;
        ensureSpace(14);
        writeCentered(pasal, 10, true, 4.3);
        writeCentered(judul, 10, true, 4.8);
        y += 1.5;
    };

    // Judul PKS
    writeCentered("PERJANJIAN KERJA SAMA", 11.5, true, 5);
    writeCentered("PENYEDIAAN DAN PENYALURAN BAHAN BAKU DI SPPG", 11, true, 5);
    writeCentered("ANTARA", 10.5, false, 4.8);
    writeCentered(form.pihak_kesatu_instansi || "PIHAK PENERIMA BANTUAN PEMERINTAH", 10.5, true, 4.8);
    writeCentered("DENGAN", 10.5, false, 4.8);
    writeCentered(`PENYEDIA (SUPPLIER) ${form.pihak_kedua_usaha || form.pihak_kedua_nama || ""}`, 10.5, true, 5);
    writeCentered(`Nomor : ${form.nomor_pks || "-"}`, 10, false, 5.5);
    y += 2;

    writePara(
        `Pada Hari Ini ${form.hari || "....."} Tanggal ${form.tanggal_kata || "....."} Bulan ${form.bulan_kata || "....."} Tahun ${form.tahun_kata || "Dua Ribu Dua Puluh Enam"} (${form.tanggal_angka || "xx-xx-2026"}), dibuat dan ditandatangani Perjanjian Kerja Sama oleh dan antara:`,
        0,
        10,
        false,
        4.4
    );
    y += 2;

    writePara("I.   PIHAK KESATU", 0, 10, true, 4.8);
    writeKv("Nama", form.pihak_kesatu_nama);
    writeKv("Jabatan", form.pihak_kesatu_jabatan);
    writeKv("ID pihak penerima Bantuan Pemerintah", form.pihak_kesatu_id);
    writeKv("Alamat pihak penerima Bantuan Pemerintah", form.pihak_kesatu_alamat);
    writeKv("Nomor Telepon/Kontak", form.pihak_kesatu_telepon);
    y += 1.5;
    writePara(
        form.is_perseorangan
            ? `Dalam hal ini bertindak untuk dan atas nama ${form.pihak_kesatu_instansi || "..."} selaku pihak penerima Bantuan Pemerintah Perseorangan yang mengoperasionalkan Satuan Pelayanan Pemenuhan Gizi (SPPG) ${form.nama_sppg || "..."} Kabupaten/Kota ${form.kabupaten_sppg || "..."} yang selanjutnya disebut dengan PIHAK KESATU.`
            : `Dalam hal ini bertindak untuk dan atas nama ${form.pihak_kesatu_instansi || "..."} selaku pihak penerima Bantuan Pemerintah yang mengoperasionalkan Satuan Pelayanan Pemenuhan Gizi (SPPG) ${form.nama_sppg || "..."} Kabupaten/Kota ${form.kabupaten_sppg || "..."} yang selanjutnya disebut dengan PIHAK KESATU.`,
        0
    );
    y += 2;

    writePara("II.  PIHAK KEDUA", 0, 10, true, 4.8);
    writeKv("Nama", form.pihak_kedua_nama);
    writeKv("NIK", form.pihak_kedua_nik);
    writeKv("NIB/SPIRT", form.pihak_kedua_nib);
    writeKv("Alamat", form.pihak_kedua_alamat);
    y += 1.5;
    writePara(
        `Dalam hal ini bertindak untuk dan atas nama ${form.pihak_kedua_usaha || "..."}, selaku ${form.pihak_kedua_jabatan || "Direktur/Perwakilan/Pemilik"}, yang selanjutnya disebut dengan PIHAK KEDUA.`,
        0
    );
    y += 2;

    writePara(
        "Untuk selanjutnya PIHAK KESATU dan PIHAK KEDUA secara bersama-sama dalam Perjanjian ini disebut sebagai PARA PIHAK dan secara sendiri sendiri disebut sebagai PIHAK."
    );
    y += 1.5;
    writePara("PARA PIHAK terlebih dahulu menerangkan hal-hal sebagai berikut:");
    writeNumbered(
        "1.",
        `Bahwa PIHAK KESATU merupakan ${form.pihak_kesatu_peran || "Perwakilan pihak penerima Bantuan Pemerintah"} Satuan Pelayanan Pemenuhan Gizi (SPPG) ${form.nama_sppg || ""} yang mempunyai tugas melaksanakan kegiatan pemenuhan gizi dalam rangka Program Makan Bergizi Gratis.`,
        2,
        8
    );
    writeNumbered(
        "2.",
        "Bahwa PIHAK KEDUA merupakan usaha Perorangan atau Badan Usaha yang memiliki legalitas, kapasitas, dan kompetensi dalam penyediaan dan/atau penyaluran bahan baku serta mampu memenuhi kebutuhan PIHAK KESATU sesuai standar dan spesifikasi yang ditetapkan.",
        2,
        8
    );
    y += 1.5;
    writePara(
        "Maka berdasarkan hal-hal tersebut diatas, PARA PIHAK saling setuju untuk membuat dan melaksanakan perjanjian kerja sama ini dengan ketentuan dan persyaratan sebagai berikut:"
    );

    // Pasal 1
    writeClauseTitle("Pasal 1", "MAKSUD DAN TUJUAN");
    writeAyat("(1)", "Maksud dari Perjanjian Kerja Sama ini sebagai landasan bagi PARA PIHAK untuk melakukan kerja sama penyediaan dan penyaluran bahan baku di SPPG dalam rangka mendukung pelaksanaan program Makan Bergizi Gratis.");
    writeAyat("(2)", "Tujuan dari Perjanjian Kerja Sama ini adalah sebagai landasan hukum bagi PARA PIHAK dalam penyediaan dan/atau penyaluran bahan baku oleh PIHAK KEDUA untuk mendukung pelaksanaan Program Makan Bergizi Gratis oleh PIHAK KESATU.");

    // Pasal 2
    writeClauseTitle("Pasal 2", "RUANG LINGKUP");
    writePara("Ruang lingkup Perjanjian Kerja Sama ini disusun sebagai acuan bagi PARA PIHAK dalam pelaksanaan kegiatan, yang meliputi:", 0, 10, false, 4.6);
    y += 0.8;
    writeAyat("(1)", "Penyediaan bahan baku oleh PIHAK KEDUA sesuai dengan kebutuhan PIHAK KESATU;");
    writeAyat("(2)", `Bahan baku sebagaimana dimaksud pada ayat (1) meliputi ${form.bahan_baku || form.komoditas_disediakan || "... (sesuai kebutuhan SPPG)"};`);
    writeAyat("(3)", "Pemenuhan standar mutu, keamanan, dan kelayakan bahan baku yang disediakan oleh PIHAK KEDUA;");
    writeAyat("(4)", "Pengemasan, pengangkutan, dan/atau penyaluran bahan baku ke lokasi yang ditentukan oleh PIHAK KESATU;");
    writeAyat("(5)", "Penyesuaian jenis, jumlah, dan jadwal penyaluran bahan baku sesuai dengan kebutuhan operasional PIHAK KESATU;");
    writeAyat("(6)", "Koordinasi pelaksanaan penyediaan bahan baku antara PARA PIHAK;");
    writeAyat("(7)", "Pelaksanaan evaluasi dan pengendalian terhadap kualitas dan ketepatan waktu penyediaan bahan baku;");
    writeAyat("(8)", "Penggantian bahan baku yang tidak memenuhi standar mutu dan/atau tidak sesuai dengan kesepakatan.");

    // Pasal 3
    writeClauseTitle("Pasal 3", "STANDAR MUTU DAN SPESIFIKASI");
    writeAyat("(1)", "PIHAK KEDUA wajib menjamin bahwa setiap bahan baku (pangan dan non pangan) memenuhi ketentuan sebagai berikut:");
    writeSub("a.", "Dalam kondisi segar/layak konsumsi;");
    writeSub("b.", "Tidak rusak, tidak busuk, dan tidak tercemar;");
    writeSub("c.", "Memenuhi standar keamanan dan mutu pangan;");
    writeSub("d.", "Sesuai dengan spesifikasi teknis yang ditetapkan oleh BGN.");
    writeAyat("(2)", "PIHAK KESATU berhak melakukan pemeriksaan kualitas dan kuantitas terhadap setiap penyaluran.");
    writeAyat("(3)", "Dalam hal bahan baku tidak memenuhi standar yang ditentukan, PIHAK KESATU berhak menolak seluruh atau sebagian barang.");

    // Pasal 4
    writeClauseTitle("Pasal 4", "HAK DAN KEWAJIBAN PARA PIHAK");
    writeAyat("(1)", "Hak PIHAK KESATU:");
    writeSub("a.", "Menerima bahan baku sesuai standar mutu dan spesifikasi sebagaimana dimaksud dalam Pasal 3 PKS ini;");
    writeSub("b.", "Melakukan pemeriksaan kualitas dan kuantitas atas setiap penyaluran;");
    writeSub("c.", "Menolak sebagian atau seluruh bahan baku yang tidak memenuhi ketentuan;");
    writeSub("d.", "Memperoleh penyaluran tepat waktu sesuai jadwal sebagaimana dimaksud dalam Pasal 5 PKS ini.");
    writeAyat("(2)", "Kewajiban PIHAK KESATU:");
    writeSub("a.", "Melakukan pembayaran sesuai ketentuan Pasal 7 PKS ini;");
    writeSub("b.", "Memberikan daftar spesifikasi bahan baku sesuai standar BGN;");
    writeSub("c.", "Melakukan pemeriksaan dan serah terima barang sesuai ketentuan Pasal 6 PKS ini;");
    writeSub("d.", "Memberikan persetujuan atau penolakan atas barang yang dikirim oleh PIHAK KEDUA.");
    writeAyat("(3)", "Hak PIHAK KEDUA:");
    writeSub("a.", "Menerima pembayaran sesuai ketentuan Pasal 7 PKS ini;");
    writeSub("b.", "Memperoleh daftar spesifikasi bahan baku sesuai standar yang diajukan oleh PIHAK KESATU;");
    writeSub("c.", "Memperoleh kepastian jadwal dan mekanisme penyaluran;");
    writeSub("d.", "Memperoleh hasil pemeriksaan atas barang yang telah dikirim;");
    writeSub("e.", "Memperoleh perlakuan sesuai ketentuan perjanjian dalam hal terjadi keadaan kahar sebagaimana dimaksud dalam Pasal 10 PKS ini.");
    writeAyat("(4)", "Kewajiban PIHAK KEDUA:");
    writeSub("a.", "Menyediakan bahan baku sesuai standar mutu dan spesifikasi sebagaimana dimaksud dalam Pasal 3 PKS ini;");
    writeSub("b.", "Mengirimkan bahan baku sesuai jumlah, jadwal, dan lokasi sebagaimana dimaksud dalam Pasal 5 PKS ini;");
    writeSub("c.", "Mengganti bahan baku yang tidak memenuhi ketentuan dan/atau ditolak oleh PIHAK KESATU;");
    writeSub("d.", "Mematuhi ketentuan serah terima sebagaimana dimaksud dalam Pasal 6 PKS ini;");
    writeSub("e.", "Bertanggung jawab atas risiko yang timbul terhadap bahan baku sebelum dilakukan serah terima oleh PIHAK KESATU;");
    writeAyat("(5)", "Pelaksanaan lebih lanjut atas hak dan kewajiban PARA PIHAK diatur dalam ketentuan pasal-pasal lain dalam Perjanjian ini.");

    // Pasal 5
    writeClauseTitle("Pasal 5", "MEKANISME PENYALURAN");
    writeAyat("(1)", "Jadwal dan Frekuensi penyaluran");
    writeSub("a.", "Penyaluran bahan baku dilaksanakan sesuai jadwal yang ditetapkan oleh PIHAK KESATU;");
    writeSub("b.", "Jadwal penyaluran disampaikan secara tertulis dan/atau melalui media komunikasi resmi;");
    writeSub("c.", "PIHAK KEDUA wajib memenuhi ketepatan waktu penyaluran sesuai jadwal yang telah disepakati;");
    writeSub("d.", "Keterlambatan penyaluran hanya dapat dilakukan atas persetujuan PIHAK KESATU.");
    writeAyat("(2)", "Prosedur penyaluran");
    writeSub("a.", "Setiap proses penyaluran wajib disertai dokumen penyaluran (surat jalan/invoice);");
    writeSub("b.", "Dokumen memuat identitas pengirim, jenis, jumlah, tanggal, dan tujuan penyaluran;");
    writeSub("c.", "Penyaluran dilakukan ke lokasi yang telah ditentukan oleh PIHAK KESATU;");
    writeSub("d.", "Serah terima dilakukan oleh petugas yang ditunjuk PARA PIHAK;");
    writeSub("e.", "PIHAK KEDUA wajib membawa stok cadangan untuk memitigasi apabila terdapat bahan baku yang tidak memenuhi standar dan spesifikasi.");
    writeAyat("(3)", "Standar penyaluran");
    writeSub("a.", "Penyaluran wajib menggunakan kendaraan yang layak jalan, aman, bersih dan higienis;");
    writeSub("b.", "Petugas penyaluran wajib dalam kondisi sehat dan tidak dalam keadaan mengantuk atau kondisi lain yang berpotensi membahayakan keselamatan penyaluran;");
    writeSub("c.", "Bahan baku tidak boleh tercampur dengan barang lain yang berpotensi mencemari;");
    writeSub("d.", "Untuk bahan baku tertentu wajib menggunakan sistem rantai dingin (cold chain);");
    writeSub("e.", "Suhu dan kondisi penyaluran harus dijaga sesuai karakteristik bahan baku.");
    writeAyat("(4)", "Pemeriksaan dan Penerimaan Bahan Baku");
    writeSub("a.", "PIHAK KESATU melakukan pemeriksaan terhadap setiap penyaluran;");
    writeSub("b.", "Pemeriksaan meliputi jenis, kualitas, kuantitas dan kondisi bahan baku;");
    writeSub("c.", "Bahan baku yang tidak sesuai berhak ditolak sebagian atau seluruhnya;");
    writeSub("d.", "Hasil pemeriksaan dituangkan dalam berita acara serah terima.");
    writeAyat("(5)", "Ketentuan Waktu");
    writeSub("a.", "Penyaluran dianggap sah apabila dilakukan sesuai waktu yang ditentukan;");
    writeSub("b.", `Toleransi keterlambatan maksimal ${form.toleransi_menit || "30"} menit;`);
    writeSub("c.", "Keterlambatan melebihi batas dikenakan sanksi berupa teguran hingga pembatalan perjanjian.");
    writeAyat("(6)", "Penggantian dan Tindak Lanjut");
    writeSub("a.", "Barang yang ditolak wajib langsung diganti oleh PIHAK KEDUA saat proses serah terima bahan baku;");
    writeSub("b.", "Seluruh biaya penggantian menjadi tanggung jawab PIHAK KEDUA;");
    writeSub("c.", "Keterlambatan penggantian dianggap sebagai kelalaian.");
    writeAyat("(7)", "Keamanan dan Tanggung Jawab");
    writeSub("a.", "Risiko kerusakan atau kehilangan bahan baku selama proses penyaluran menjadi tanggung jawab PIHAK KEDUA sampai dengan serah terima bahan baku;");
    writeSub("b.", "Setelah serah terima, tanggung jawab beralih kepada PIHAK KESATU.");
    writeAyat("(8)", "Keadaan Darurat");
    writePara("Dalam kondisi tertentu yang menghambat penyaluran, PIHAK KEDUA wajib segera memberitahukan kepada PIHAK KESATU disertai alasan dan rencana tindak lanjut.", 7.5);

    // Pasal 6
    writeClauseTitle("Pasal 6", "MEKANISME SERAH TERIMA");
    writeAyat("(1)", "Mekanisme serah terima bahan baku dalam Perjanjian Kerja Sama ini dilaksanakan berdasarkan prinsip ketepatan jumlah, mutu, waktu, dan administrasi.");
    writeAyat("(2)", "Setiap proses penyaluran wajib disertai dokumen:");
    writeSub("a.", "Surat Jalan;");
    writeSub("b.", "Berita acara serah terima;");
    writeSub("c.", "Dokumen pendukung lain (bila diperlukan).");
    writeAyat("(3)", "Serah terima dinyatakan sah setelah dilakukan pemeriksaan dan ditandatangani berita acara serah terima oleh PARA PIHAK.");
    writeAyat("(4)", "Risiko yang timbul atas bahan baku beralih dari PIHAK KEDUA kepada PIHAK KESATU setelah berita acara serah terima ditandatangani.");

    // Pasal 7
    writeClauseTitle("Pasal 7", "HARGA DAN PEMBAYARAN");
    writeAyat("(1)", "Harga satuan bahan baku ditetapkan berdasarkan kesepakatan PARA PIHAK.");
    writeAyat("(2)", "Perubahan harga hanya dapat dilakukan berdasarkan persetujuan tertulis PIHAK KESATU.");
    writeAyat("(3)", "Pembayaran dilakukan paling lambat 3 (tiga) hari kerja setelah barang diterima dan dinyatakan baik dan sesuai.");
    writeAyat("(4)", `Pembayaran dilakukan oleh PIHAK KESATU melalui transfer ke rekening bank ${form.rekening_bank || "..."} nomor ${form.rekening_nomor || "..."} atas nama ${form.rekening_atas_nama || "..."} sebagai rekening resmi PIHAK KEDUA.`);

    // Pasal 8
    writeClauseTitle("Pasal 8", "JANGKA WAKTU");
    writeAyat("(1)", `Perjanjian Kerja Sama ini berlaku sejak tanggal ditandatangani oleh PARA PIHAK sampai dengan tanggal ${form.tanggal_berakhir || "..."}.`);
    writeAyat("(2)", `Jangka waktu Perjanjian Kerja Sama ini adalah selama ${form.jangka_waktu_bulan || "..."} bulan.`);
    writeAyat("(3)", "Dalam hal diperlukan, Perjanjian Kerja Sama ini dapat diperpanjang berdasarkan kesepakatan tertulis PARA PIHAK yang dituangkan dalam addendum sebelum berakhirnya jangka waktu Perjanjian.");
    writeAyat("(4)", "PIHAK KESATU berhak melakukan evaluasi kinerja terhadap PIHAK KEDUA secara berkala selama masa berlaku Perjanjian Kerja Sama ini.");
    writeAyat("(5)", "Hasil evaluasi sebagaimana dimaksud pada ayat (4) menjadi bahan pertimbangan bagi PIHAK KESATU dalam menentukan perpanjangan atau penghentian Perjanjian Kerja Sama.");
    writeAyat("(6)", "Dalam hal salah satu pihak masih memiliki kewajiban yang belum diselesaikan pada saat berakhirnya jangka waktu, maka ketentuan dalam Perjanjian ini tetap berlaku sampai dengan seluruh kewajiban tersebut diselesaikan.");

    // Pasal 9
    writeClauseTitle("Pasal 9", "PEMBATALAN PERJANJIAN");
    writeAyat("(1)", "Perjanjian ini dapat diakhiri sebelum jangka waktu berakhir berdasarkan kesepakatan tertulis PARA PIHAK.");
    writeAyat("(2)", "Dalam hal salah satu pihak melakukan wanprestasi, pihak lainnya berhak mengakhiri perjanjian secara sepihak setelah memberikan teguran tertulis sebanyak 3 (tiga) kali.");
    writeAyat("(3)", "Pengakhiran perjanjian tidak menghapus kewajiban PARA PIHAK yang timbul sebelum tanggal pengakhiran.");

    // Pasal 10
    writeClauseTitle("Pasal 10", "KEADAAN KAHAR");
    writeAyat("(1)", "Keadaan kahar adalah peristiwa di luar kemampuan dan kendali PARA PIHAK yang mengakibatkan tidak dapat dilaksanakannya sebagian atau seluruh kewajiban dalam Perjanjian ini.");
    writeAyat("(2)", "Keadaan kahar meliputi, tetapi tidak terbatas pada, bencana alam, kebakaran, kerusuhan, perang, epidemi, kebijakan pemerintah, dan peristiwa lain yang secara langsung mempengaruhi pelaksanaan Perjanjian.");
    writeAyat("(3)", "Pihak yang mengalami keadaan kahar wajib memberitahukan secara tertulis kepada pihak lainnya paling lambat 7 (tujuh) hari kalender sejak terjadinya keadaan kahar.");
    writeAyat("(4)", "Selama keadaan kahar berlangsung, kewajiban PARA PIHAK ditangguhkan sampai keadaan tersebut berakhir.");

    // Pasal 11
    writeClauseTitle("Pasal 11", "PENYELESAIAN PERSELISIHAN");
    writeAyat("(1)", "Setiap perselisihan, perbedaan pendapat, atau sengketa yang timbul akibat pelaksanaan Perjanjian ini diselesaikan terlebih dahulu secara musyawarah untuk mufakat oleh PARA PIHAK.");
    writeAyat("(2)", "Dalam hal musyawarah sebagaimana dimaksud pada ayat (1) tidak mencapai kesepakatan dalam jangka waktu 14 (empat belas) hari kalender sejak salah satu pihak menyampaikan pemberitahuan tertulis, PARA PIHAK sepakat untuk menempuh penyelesaian melalui jalur hukum.");
    writeAyat("(3)", "Penyelesaian perselisihan sebagaimana dimaksud pada ayat (2) dilakukan melalui Pengadilan Negeri di wilayah hukum PIHAK KESATU sesuai dengan ketentuan peraturan perundang-undangan.");
    writeAyat("(4)", "Selama proses penyelesaian perselisihan berlangsung, PARA PIHAK tetap wajib melaksanakan bagian perjanjian yang tidak disengketakan.");
    writeAyat("(5)", "Putusan pengadilan bersifat final dan mengikat bagi PARA PIHAK.");

    // Pasal 12
    writeClauseTitle("Pasal 12", "PERUBAHAN");
    writePara("Segala perubahan terhadap ketentuan dalam Perjanjian Kerja Sama ini akan dituangkan secara tertulis dalam bentuk Adendum dan/atau Amandemen yang disepakati oleh PARA PIHAK dan merupakan bagian yang tidak terpisahkan dari Perjanjian Kerja Sama ini.");

    // Pasal 13
    writeClauseTitle("Pasal 13", "KETENTUAN PENUTUP");
    writePara("Demikian Perjanjian Kerja Sama ini dibuat dan ditandatangani di atas kertas bermeterai cukup dan rangkap dua, mempunyai kekuatan hukum yang sama. Masing-masing dipegang oleh PARA PIHAK dan mulai berlaku sejak tanggal ditandatangani serta dibuat dalam keadaan sadar tanpa adanya paksaan dari pihak manapun.");

    // Tanda Tangan
    y += 6;
    ensureSpace(64);
    const leftX = pageW * 0.27;
    const rightX = pageW * 0.73;
    const centerX = pageW / 2;

    doc.setFont("times", "normal");
    doc.setFontSize(10);
    doc.text("PIHAK KESATU,", leftX, y, { align: "center" });
    doc.text("PIHAK KEDUA,", rightX, y, { align: "center" });
    y += 4.5;
    doc.text(form.pihak_kesatu_ttd_label || "Perwakilan Yayasan,", leftX, y, { align: "center" });
    doc.text("Penyedia,", rightX, y, { align: "center" });
    y += 23;
    doc.setFont("times", "bold");
    doc.text(form.pihak_kesatu_nama || "........................", leftX, y, { align: "center" });
    doc.text(form.pihak_kedua_nama || "........................", rightX, y, { align: "center" });

    y += 10;
    doc.setFont("times", "normal");
    doc.text("MENGETAHUI:", centerX, y, { align: "center" });
    y += 4.5;
    doc.text("Kepala SPPG,", centerX, y, { align: "center" });
    y += 21;
    doc.setFont("times", "bold");
    doc.text(form.kepala_sppg || "........................", centerX, y, { align: "center" });

    const safeName = String(form.pihak_kedua_usaha || form.pihak_kedua_nama || "Supplier")
        .replace(/[\\/:*?"<>|]+/g, " ")
        .replace(/\s+/g, " ")
        .trim()
        .slice(0, 60);
    const now = new Date();
    const ddmmyyyy = `${String(now.getDate()).padStart(2, "0")}-${String(now.getMonth() + 1).padStart(2, "0")}-${now.getFullYear()}`;
    const tglStr = form.tanggal_angka && /^\d{2}-\d{2}-\d{4}$/.test(form.tanggal_angka) ? form.tanggal_angka : ddmmyyyy;
    doc.save(`PKS Supplier ${safeName} ${tglStr}.pdf`);
}
