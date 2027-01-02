import ExcelJS from "exceljs";
import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";

async function downscaleLogoItem(logoObj, maxPx = 200) {
    if (!logoObj || !logoObj.dataUrl || logoObj.isBlank || typeof document === 'undefined') {
        return logoObj;
    }
    try {
        const img = await new Promise((resolve, reject) => {
            const el = new Image();
            el.crossOrigin = 'anonymous';
            el.onload = () => resolve(el);
            el.onerror = reject;
            el.src = logoObj.dataUrl;
        });
        const srcW = img.naturalWidth || img.width || maxPx;
        const srcH = img.naturalHeight || img.height || maxPx;
        if (srcW <= maxPx && srcH <= maxPx) {
            return logoObj;
        }
        const scale = Math.min(maxPx / srcW, maxPx / srcH);
        const w = Math.max(1, Math.round(srcW * scale));
        const h = Math.max(1, Math.round(srcH * scale));
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        if (!ctx) return logoObj;
        ctx.drawImage(img, 0, 0, w, h);
        const dataUrl = canvas.toDataURL('image/png');
        const rawBase64 = dataUrl.split(',')[1] || logoObj.rawBase64;
        return {
            ...logoObj,
            dataUrl,
            rawBase64,
            format: 'PNG',
            extension: 'png',
        };
    } catch {
        return logoObj;
    }
}

async function optimizeKopLogosForExport(kopLogos, maxPx = 200) {
    if (!kopLogos) return kopLogos;
    const [kiri, kanan] = await Promise.all([
        downscaleLogoItem(kopLogos.kiri, maxPx),
        downscaleLogoItem(kopLogos.kanan, maxPx),
    ]);
    return { ...kopLogos, kiri, kanan };
}

const MONTHS_INDO = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

export function formatTanggalIndo(dateObj) {
    if (!dateObj) return '-';
    try {
        const d = new Date(dateObj);
        if (isNaN(d.getTime())) return String(dateObj);
        const day = d.getDate();
        const month = MONTHS_INDO[d.getMonth()];
        const year = d.getFullYear();
        return `${day} ${month} ${year}`;
    } catch {
        return String(dateObj);
    }
}

export function formatTanggalWaktuIndo(dateObj) {
    if (!dateObj) return '-';
    try {
        const d = new Date(dateObj);
        if (isNaN(d.getTime())) return String(dateObj);
        const day = d.getDate();
        const month = MONTHS_INDO[d.getMonth()];
        const year = d.getFullYear();
        const jam = String(d.getHours()).padStart(2, '0');
        const menit = String(d.getMinutes()).padStart(2, '0');
        const detik = String(d.getSeconds()).padStart(2, '0');
        return `${day} ${month} ${year} pukul ${jam}:${menit}:${detik} WITA`;
    } catch {
        return String(dateObj);
    }
}

/**
 * Konversi angka kolom 1-based (1, 2, 3...) ke huruf Excel ('A', 'B', 'AA', dll)
 */
export function colToLetter(n) {
    let s = '';
    while (n > 0) {
        let m = (n - 1) % 26;
        s = String.fromCharCode(65 + m) + s;
        n = Math.floor((n - m) / 26);
    }
    return s;
}

/**
 * Helper untuk menerapkan Kop Surat Resmi SPPG di Excel
 */
export function applyKopSurat(sheet, maxCols, logoBgnId, logoYayasanId, unitSppg = null) {
    const kopConfig = getActiveKopConfig(unitSppg);
    const lastColLetter = colToLetter(maxCols);

    sheet.getRow(1).height = 24;
    sheet.getRow(2).height = 18;
    sheet.getRow(3).height = 15;
    sheet.getRow(4).height = 15;

    sheet.mergeCells(`A1:${lastColLetter}1`);
    sheet.getCell('A1').value = (kopConfig?.nama_instansi_1 || unitSppg?.nama || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase();
    sheet.getCell('A1').font = { name: 'Times New Roman', size: 13, bold: true };
    sheet.getCell('A1').alignment = { horizontal: 'center', vertical: 'middle' };

    sheet.mergeCells(`A2:${lastColLetter}2`);
    sheet.getCell('A2').value = (kopConfig?.nama_instansi_2 || unitSppg?.nama_yayasan || '').toUpperCase();
    sheet.getCell('A2').font = { name: 'Times New Roman', size: 12, bold: true };
    sheet.getCell('A2').alignment = { horizontal: 'center', vertical: 'middle' };

    sheet.mergeCells(`A3:${lastColLetter}3`);
    sheet.getCell('A3').value = kopConfig?.alamat_lengkap || unitSppg?.alamat_lengkap || '';
    sheet.getCell('A3').font = { name: 'Times New Roman', size: 9 };
    sheet.getCell('A3').alignment = { horizontal: 'center', vertical: 'middle' };

    sheet.mergeCells(`A4:${lastColLetter}4`);
    const resolvedEmail = kopConfig?.email || unitSppg?.email || '';
    sheet.getCell('A4').value = resolvedEmail ? `E-mail: ${resolvedEmail}` : '';
    sheet.getCell('A4').font = { name: 'Times New Roman', size: 9, italic: true };
    sheet.getCell('A4').alignment = { horizontal: 'center', vertical: 'middle' };

    // Garis pemisah bawah kop (hitam medium)
    for (let c = 1; c <= maxCols; c++) {
        sheet.getRow(4).getCell(c).border = { bottom: { style: 'medium', color: { argb: 'FF000000' } } };
    }

    // Offset logo simetris
    const colPxOffsets = [0];
    let totalPx = 0;
    for (let c = 1; c <= maxCols; c++) {
        const w = sheet.getColumn(c).width || 12;
        const px = Math.floor((w * 7.5) + 5);
        totalPx += px;
        colPxOffsets.push(totalPx);
    }

    function findColAndOffset(targetPx) {
        for (let c = 0; c < colPxOffsets.length - 1; c++) {
            if (targetPx >= colPxOffsets[c] && targetPx < colPxOffsets[c + 1]) {
                const offPx = Math.round(targetPx - colPxOffsets[c]);
                return { nativeCol: c, nativeColOff: Math.max(0, offPx) * 9525 };
            }
        }
        return { nativeCol: Math.max(0, colPxOffsets.length - 2), nativeColOff: 0 };
    }

    const marginPx = 14;
    const logoW = 56;
    const logoH = 56;
    const targetBgnPx = marginPx;
    const targetYayasanPx = Math.max(0, totalPx - marginPx - logoW);

    const bgnPos = findColAndOffset(targetBgnPx);
    const yayasanPos = findColAndOffset(targetYayasanPx);
    const nativeRowOff = 8 * 9525;

    if (logoBgnId !== null) {
        try {
            sheet.addImage(logoBgnId, {
                tl: { nativeCol: bgnPos.nativeCol, nativeColOff: bgnPos.nativeColOff, nativeRow: 0, nativeRowOff },
                ext: { width: logoW, height: logoH },
            });
        } catch (e) {
            console.warn('Gagal menempelkan Logo BGN:', e);
        }
    }
    if (logoYayasanId !== null) {
        try {
            sheet.addImage(logoYayasanId, {
                tl: { nativeCol: yayasanPos.nativeCol, nativeColOff: yayasanPos.nativeColOff, nativeRow: 0, nativeRowOff },
                ext: { width: logoW, height: logoH },
            });
        } catch (e) {
            console.warn('Gagal menempelkan Logo Yayasan:', e);
        }
    }
}

/**
 * Helper untuk mendapatkan data nama & jabatan resmi penandatangan SPPG
 * Pihak 1 (Kiri): Kepala SPPG
 * Pihak 2 (Kanan): Pengawas Keuangan atau Gizi
 * Nama diambil dari data petugas / user; bila belum ada diisi titik-titik ( .................................................... )
 */
export function getPenandatanganSppg(petugas = [], user = null) {
    // 1. Kepala SPPG
    let kepala = (petugas || []).find(p => {
        const j = (p.jabatan || '').toLowerCase();
        return j === 'kepala sppg' || j.includes('kepala sppg');
    });

    let namaKepala = '';
    if (kepala && kepala.nama) {
        namaKepala = kepala.nama;
    }
    // Jika ada user login dengan nama lengkap (berisi gelar dsb) yang sesuai atau sebagai fallback
    if (user) {
        const userFullName = user.nama_lengkap || user.nama || user.name || '';
        if (userFullName) {
            if (!namaKepala) {
                namaKepala = userFullName;
            } else if (userFullName.toLowerCase().includes(namaKepala.toLowerCase()) || namaKepala.toLowerCase().includes((user.nama || '').toLowerCase())) {
                namaKepala = userFullName;
            }
        }
    }

    const ttdKepala = namaKepala ? `( ${namaKepala} )` : '( .................................................... )';
    const jabatanKepala = 'Kepala SPPG';
    const subKepala = 'Penanggung Jawab Operasional SPPG';

    // 2. Pengawas Keuangan atau Gizi
    const pengawasKeu = (petugas || []).find(p => {
        const j = (p.jabatan || '').toLowerCase();
        return j === 'pengawas keuangan' || j.includes('pengawas keuangan');
    });

    const pengawasGizi = (petugas || []).find(p => {
        const j = (p.jabatan || '').toLowerCase();
        return j === 'pengawas gizi' || j.includes('pengawas gizi');
    });

    let jabatanPengawas = 'Pengawas Keuangan / Gizi';
    let subPengawas = 'Pengawas Operasional SPPG';
    let namaPengawas = '';

    if (pengawasKeu && pengawasKeu.nama) {
        jabatanPengawas = 'Pengawas Keuangan';
        subPengawas = 'Pengawas Administrasi & Keuangan';
        namaPengawas = pengawasKeu.nama;
    } else if (pengawasGizi && pengawasGizi.nama) {
        jabatanPengawas = 'Pengawas Gizi';
        subPengawas = 'Pengawas Standar Gizi & Mutu';
        namaPengawas = pengawasGizi.nama;
    }

    const ttdPengawas = namaPengawas ? `( ${namaPengawas} )` : '( .................................................... )';

    return {
        kepala: {
            jabatan: jabatanKepala,
            sub: subKepala,
            nama: namaKepala,
            ttdText: ttdKepala,
        },
        pengawas: {
            jabatan: jabatanPengawas,
            sub: subPengawas,
            nama: namaPengawas,
            ttdText: ttdPengawas,
        }
    };
}

/**
 * Helper untuk menerapkan blok pengesahan resmi (Tanda Tangan) di akhir lembar Excel
 * Format simetris di sisi kiri (Kepala SPPG) dan sisi kanan (Pengawas Keuangan / Gizi)
 */
export function applyLembarPengesahan(sheet, {
    maxCols,
    leftStartCol = 2,
    leftEndCol = 5,
    rightColsWidth = 4,
    unitSppg = null,
    petugas = [],
    user = null,
    tanggal = null,
}) {
    sheet.addRow([]);
    sheet.addRow([]);

    const tglCetak = formatTanggalIndo(tanggal || new Date());
    const rightStartCol = Math.max(leftEndCol + 2, maxCols - rightColsWidth + 1);
    const rightEndCol = maxCols;

    const letterLeftStart = colToLetter(leftStartCol);
    const letterLeftEnd = colToLetter(leftEndCol);
    const letterRightStart = colToLetter(rightStartCol);
    const letterRightEnd = colToLetter(rightEndCol);

    const signers = getPenandatanganSppg(petugas, user);
    const kota = unitSppg?.kabupaten || unitSppg?.kecamatan || '-';

    // Baris 1: Tanggal Cetak Dokumen (Sisi Kanan)
    const ttdDateRowVals = Array(maxCols).fill('');
    ttdDateRowVals[rightStartCol - 1] = `${kota}, ${tglCetak}`;
    const rTtdTgl = sheet.addRow(ttdDateRowVals);
    sheet.mergeCells(`${letterRightStart}${rTtdTgl.number}:${letterRightEnd}${rTtdTgl.number}`);
    rTtdTgl.getCell(rightStartCol).font = { name: 'Times New Roman', size: 9.5 };
    rTtdTgl.getCell(rightStartCol).alignment = { horizontal: 'center', vertical: 'middle' };

    // Baris 2: Header Frasa Pengesahan (Kiri & Kanan)
    const ttdHeadRowVals = Array(maxCols).fill('');
    ttdHeadRowVals[leftStartCol - 1] = 'Mengetahui,';
    const rTtdHead = sheet.addRow(ttdHeadRowVals);
    sheet.mergeCells(`${letterLeftStart}${rTtdHead.number}:${letterLeftEnd}${rTtdHead.number}`);
    rTtdHead.getCell(leftStartCol).font = { name: 'Times New Roman', size: 9.5 };
    rTtdHead.getCell(leftStartCol).alignment = { horizontal: 'center', vertical: 'middle' };

    // Baris 3: Jabatan Resmi (Kiri: Kepala SPPG, Kanan: Pengawas Keuangan / Gizi)
    const ttdJabRowVals = Array(maxCols).fill('');
    ttdJabRowVals[leftStartCol - 1] = signers.kepala.jabatan;
    ttdJabRowVals[rightStartCol - 1] = signers.pengawas.jabatan;
    const rTtdJab = sheet.addRow(ttdJabRowVals);
    sheet.mergeCells(`${letterLeftStart}${rTtdJab.number}:${letterLeftEnd}${rTtdJab.number}`);
    sheet.mergeCells(`${letterRightStart}${rTtdJab.number}:${letterRightEnd}${rTtdJab.number}`);
    rTtdJab.getCell(leftStartCol).font = { name: 'Times New Roman', size: 9.5 };
    rTtdJab.getCell(rightStartCol).font = { name: 'Times New Roman', size: 9.5 };
    rTtdJab.getCell(leftStartCol).alignment = { horizontal: 'center', vertical: 'middle' };
    rTtdJab.getCell(rightStartCol).alignment = { horizontal: 'center', vertical: 'middle' };

    // Baris Ruang Tanda Tangan Fisik (4 baris tinggi 22pt agar leluasa)
    const s1 = sheet.addRow([]); s1.height = 22;
    const s2 = sheet.addRow([]); s2.height = 22;
    const s3 = sheet.addRow([]); s3.height = 22;
    const s4 = sheet.addRow([]); s4.height = 22;

    // Baris 4: Nama Terang Penandatangan
    const ttdNamaRowVals = Array(maxCols).fill('');
    ttdNamaRowVals[leftStartCol - 1] = signers.kepala.ttdText;
    ttdNamaRowVals[rightStartCol - 1] = signers.pengawas.ttdText;
    const rTtdNama = sheet.addRow(ttdNamaRowVals);
    sheet.mergeCells(`${letterLeftStart}${rTtdNama.number}:${letterLeftEnd}${rTtdNama.number}`);
    sheet.mergeCells(`${letterRightStart}${rTtdNama.number}:${letterRightEnd}${rTtdNama.number}`);
    rTtdNama.getCell(leftStartCol).font = { name: 'Times New Roman', size: 9.5, bold: true };
    rTtdNama.getCell(rightStartCol).font = { name: 'Times New Roman', size: 9.5, bold: true };
    rTtdNama.getCell(leftStartCol).alignment = { horizontal: 'center', vertical: 'middle' };
    rTtdNama.getCell(rightStartCol).alignment = { horizontal: 'center', vertical: 'middle' };
}

/**
 * Konversi tanggal YYYY-MM-DD ke nama sheet DD-MM-YYYY
 */
export function formatDateToSheetName(dateStr) {
    if (!dateStr) return '01-01-2026';
    try {
        const parts = String(dateStr).split('-');
        if (parts.length === 3) {
            const y = parts[0];
            const m = parts[1].padStart(2, '0');
            const d = parts[2].padStart(2, '0');
            return `${d}-${m}-${y}`;
        }
        const d = new Date(dateStr);
        const day = String(d.getDate()).padStart(2, '0');
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const year = d.getFullYear();
        return `${day}-${month}-${year}`;
    } catch {
        return String(dateStr).substring(0, 10);
    }
}

/**
 * Builder Sheet Harian Tunggal (1 Sheet per Tanggal bernama DD-MM-YYYY)
 * Berisi:
 * 1. Kop Dokumen Resmi
 * 2. Tabel tanda tangan personil per orang
 * 3. Total nominal pembayaran harian (Gaji BGN, Bonus Mitra, Total Diterima)
 * 4. Keterangan rekapitulasi kehadiran (berapa hadir, izin, sakit, alpa, libur)
 * 5. Tanda tangan pengesahan resmi (Kepala SPPG & Pengawas Keuangan/Gizi)
 */
export function buildSingleDayTandaTerimaSheet(workbook, {
    dateStr,
    dayName = '',
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    unitSppg = null,
    periode = null,
    logoBgnId = null,
    logoYayasanId = null,
    user = null,
}) {
    const sheetName = formatDateToSheetName(dateStr);
    const sheet = workbook.addWorksheet(sheetName, {
        views: [{ showGridLines: true }],
        pageSetup: {
            orientation: 'landscape',
            paperSize: 9, // A4
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
        },
    });

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FF000000' } },
        bottom: { style: 'thin', color: { argb: 'FF000000' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const headerBorder = borderThin;

    const totalBorder = borderThin;

    const maxCols = 9;
    sheet.columns = [
        { width: 6 },   // 1: No
        { width: 18 },  // 2: NIK
        { width: 28 },  // 3: Nama Petugas
        { width: 22 },  // 4: Jabatan / Divisi
        { width: 18 },  // 5: Status Presensi
        { width: 16 },  // 6: Hak Honor BGN
        { width: 22 },  // 7: Rekening
        { width: 18 },  // 8: Total Diterima
        { width: 26 },  // 9: Tanda Tangan
    ];

    applyKopSurat(sheet, maxCols, logoBgnId, logoYayasanId, unitSppg);

    sheet.addRow([]);
    sheet.getRow(5).height = 10;

    const rJudul = sheet.addRow(['REKAP KEHADIRAN & GAJI PETUGAS HARIAN']);
    sheet.mergeCells(`A${rJudul.number}:I${rJudul.number}`);
    rJudul.getCell(1).font = { name: 'Times New Roman', size: 12, bold: true, color: { argb: 'FF000000' } };
    rJudul.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rJudul.height = 20;

    const rSppg = sheet.addRow([(unitSppg?.nama || 'SPPG').toUpperCase()]);
    sheet.mergeCells(`A${rSppg.number}:I${rSppg.number}`);
    rSppg.getCell(1).font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF000000' } };
    rSppg.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSppg.height = 17;

    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Operasional Berjalan');

    const dayNameMap = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    let computedDayName = dayName;
    if (!computedDayName && dateStr) {
        try {
            const curD = new Date(dateStr + 'T00:00:00');
            computedDayName = dayNameMap[curD.getDay()] || '';
        } catch {}
    }

    const rSub = sheet.addRow([
        `Hari & Tanggal: ${computedDayName ? computedDayName + ', ' : ''}${formatTanggalIndo(dateStr)} | ${periodeNama}`
    ]);
    sheet.mergeCells(`A${rSub.number}:I${rSub.number}`);
    rSub.getCell(1).font = { name: 'Times New Roman', size: 9.5, italic: true, color: { argb: 'FF000000' } };
    rSub.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSub.height = 17;

    const rGap = sheet.addRow([]);
    rGap.height = 8;

    const headValues = [
        'No',
        'NIK',
        'Nama Petugas',
        'Jabatan / Divisi',
        'Status Presensi',
        'Hak Honor BGN',
        'Rekening',
        'Total Diterima',
        'Tanda Tangan',
    ];
    const rHead = sheet.addRow(headValues);
    rHead.height = 26;
    rHead.eachCell({ includeEmpty: true }, cell => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        cell.border = borderThin;
    });

    let sumGajiBgn = 0;
    let sumBpjsTk = 0;
    let sumTotalDiterima = 0;

    let countHadirPenuh = 0;
    let countHadirSetengah = 0;
    let countIzin = 0;
    let countSakit = 0;
    let countAlpa = 0;
    let countLibur = 0;
    let countBelumDiisi = 0;

    petugas.forEach((p, idx) => {
        const personAttendance = presensiMap[p.id] || {};
        const st = personAttendance[dateStr] || '';
        const snap = presensiDetailsMap?.[p.id]?.[dateStr];

        const nama = snap?.nama || p.nama || '-';
        const nik = snap?.nik || p.nik || '-';
        const jabatan = snap?.jabatan || p.jabatan || '-';

        const defaultGaji = Number(p.gaji_harian_bgn) || 0;
        const gajiHarian = (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null)
            ? Number(snap.gaji_harian_bgn)
            : defaultGaji;
        const bpjsTk = Number(p.iuran_bpjs_tk) || (snap?.iuran_bpjs_tk !== undefined ? Number(snap.iuran_bpjs_tk) : 16800);

        let mandays = 0;
        let statusLabel = 'Belum Diisi (-)';
        if (st === 'H') {
            mandays = 1.0;
            statusLabel = 'Hadir Penuh (H)';
            countHadirPenuh++;
        } else if (st === 'H2' || st === '½') {
            mandays = 0.5;
            statusLabel = 'Hadir ½ Hari (½)';
            countHadirSetengah++;
        } else if (st === 'L') {
            mandays = 0;
            statusLabel = 'Libur (L)';
            countLibur++;
        } else if (st === 'I') {
            mandays = 0;
            statusLabel = 'Izin (I)';
            countIzin++;
        } else if (st === 'S') {
            mandays = 0;
            statusLabel = 'Sakit (S)';
            countSakit++;
        } else if (st === 'TK') {
            mandays = 0;
            statusLabel = 'Tanpa Keterangan (TK)';
            countAlpa++;
        } else {
            countBelumDiisi++;
        }

        const hakGaji = mandays * gajiHarian;
        const totalHak = hakGaji;

        sumGajiBgn += hakGaji;
        sumBpjsTk += bpjsTk;
        sumTotalDiterima += totalHak;

        const personIdx = idx + 1;
        const isOdd = personIdx % 2 === 1;
        let ttdPattern = '-';
        if (mandays > 0) {
            ttdPattern = isOdd
                ? `${personIdx}. ................................`
                : `           ${personIdx}. ................................`;
        } else if (st === 'L') {
            ttdPattern = '- Libur Operasional -';
        } else if (st === 'I') {
            ttdPattern = '- Izin -';
        } else if (st === 'S') {
            ttdPattern = '- Sakit -';
        } else if (st === 'TK') {
            ttdPattern = '- Alpa (TK) -';
        }

        const noRek = p.nomor_rekening ? `${p.jenis_bank || p.nama_bank || 'BNI'} ${p.nomor_rekening}` : '-';
        const row = sheet.addRow([
            personIdx,
            nik,
            nama,
            jabatan,
            statusLabel,
            hakGaji,
            noRek,
            totalHak,
            ttdPattern,
        ]);
        row.height = 28;

        row.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            cell.font = { name: 'Times New Roman', size: 9, color: { argb: 'FF0F172A' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFFFFFF' } };
            cell.border = borderThin;
            cell.alignment = { vertical: 'middle' };

            if (colNumber === 1 || colNumber === 2 || colNumber === 7) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            }
            if (colNumber === 3) {
                cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
            }
            if (colNumber === 5) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            }
            if (colNumber === 6 || colNumber === 8) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                cell.numFmt = '"Rp "#,##0';
                if (colNumber === 8) {
                    cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
                }
            }
            if (colNumber === 9) {
                cell.font = { name: 'Times New Roman', size: 9, bold: mandays > 0, color: { argb: 'FF0F172A' } };
                if (mandays > 0) {
                    cell.alignment = {
                        horizontal: isOdd ? 'left' : 'center',
                        vertical: 'bottom',
                        indent: isOdd ? 1 : 0
                    };
                } else {
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                    cell.font = { name: 'Times New Roman', size: 8.5, color: { argb: 'FF94A3B8' }, italic: true };
                }
            }
        });
    });

    // 1. Baris Grand Total Nominal Pembayaran
    const rTot = sheet.addRow([
        'TOTAL PEMBAYARAN HARIAN',
        '',
        '',
        '',
        '',
        sumGajiBgn,
        '',
        sumTotalDiterima,
        '',
    ]);
    sheet.mergeCells(`A${rTot.number}:E${rTot.number}`);
    rTot.height = 24;
    rTot.eachCell({ includeEmpty: true }, (cell, colNumber) => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        cell.border = borderThin;
        cell.alignment = { vertical: 'middle' };

        if (colNumber === 1) {
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        }
        if (colNumber === 6 || colNumber === 8) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
            cell.numFmt = '"Rp "#,##0';
            if (colNumber === 8) {
                cell.font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF0F172A' } };
            }
        }
    });

    // 2. Baris Ringkasan Sederhana (Sesuai PDF)
    sheet.addRow([]);
    const totalMandays = countHadirPenuh + (countHadirSetengah * 0.5);
    const rRingkasan = sheet.addRow([
        `Ringkasan: Hadir Penuh (${countHadirPenuh}) | Hadir 1/2 Hari (${countHadirSetengah}) | Izin (${countIzin}) | Sakit (${countSakit}) | TK (${countAlpa}) | Libur (${countLibur}) | Total Mandays: ${totalMandays}`,
    ]);
    sheet.mergeCells(`A${rRingkasan.number}:I${rRingkasan.number}`);
    rRingkasan.getCell(1).font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0F172A' } };
    rRingkasan.getCell(1).alignment = { horizontal: 'left', vertical: 'middle' };
    rRingkasan.height = 18;

    // 3. Baru isi Tanda Tangan Paling Bawah (Kepala SPPG & Pengawas Keuangan/Gizi)
    applyLembarPengesahan(sheet, {
        maxCols: 9,
        leftStartCol: 2,
        leftEndCol: 4,
        rightColsWidth: 4,
        unitSppg,
        petugas,
        user,
        tanggal: dateStr,
    });

    return sheet;
}

/**
 * Helper pembuat seluruh sheet tanda terima harian (1 sheet per tanggal DD-MM-YYYY)
 */
export function buildTandaTerimaHarianSheet(workbook, {
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    logoBgnId = null,
    logoYayasanId = null,
    modeLabel = 'Bulanan 28 Hari',
    user = null,
}) {
    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 1);

    finalDateList.forEach(dt => {
        buildSingleDayTandaTerimaSheet(workbook, {
            dateStr: dt.dateStr,
            dayName: dt.dayName,
            petugas,
            presensiMap,
            presensiDetailsMap,
            unitSppg,
            periode,
            logoBgnId,
            logoYayasanId,
            user,
        });
    });
}

/**
 * Export File Excel Baru Khusus Buku Tanda Terima Honor Harian Petugas SPPG
 * Format per tanggal dipisah per sheet dengan nama sheet DD-MM-YYYY
 * Setiap lembar sheet berisi tabel tanda tangan personil, total nominal, rincian kehadiran (hadir, izin, sakit, dll), dan lembar pengesahan TTD.
 */
export async function downloadBukuTandaTerimaHarianExcel({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    kehadiranMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    user = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Buku Tanda Terima Gaji Harian Excel");
    if (!confirmed) return false;
    const finalPresensiMap = (presensiMap && Object.keys(presensiMap).length > 0) ? presensiMap : (kehadiranMap || {});
    const workbook = new ExcelJS.Workbook();
    workbook.creator = unitSppg?.nama ? `SIPEGE - ${unitSppg.nama}` : 'SIPEGE SPPG';
    workbook.created = new Date();

    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(getActiveKopConfig(unitSppg)));
        if (kopLogos.kiri?.rawBase64) {
            logoBgnId = workbook.addImage({
                base64: kopLogos.kiri.rawBase64,
                extension: kopLogos.kiri.extension || 'png',
            });
        }
        if (kopLogos.kanan?.rawBase64) {
            logoYayasanId = workbook.addImage({
                base64: kopLogos.kanan.rawBase64,
                extension: kopLogos.kanan.extension || 'png',
            });
        }
    } catch (e) {
        console.warn('Gagal memuat logo ke workbook Excel:', e);
    }

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 1);

    // Buat 1 sheet per tanggal dengan format nama DD-MM-YYYY
    finalDateList.forEach(dt => {
        buildSingleDayTandaTerimaSheet(workbook, {
            dateStr: dt.dateStr,
            dayName: dt.dayName,
            petugas,
            presensiMap: finalPresensiMap,
            presensiDetailsMap,
            unitSppg,
            periode,
            logoBgnId,
            logoYayasanId,
            user,
        });
    });

    const isSingleDay = finalDateList.length === 1;
    const startStr = finalDateList[0]?.dateStr || 'tanggal';
    const endStr = finalDateList[finalDateList.length - 1]?.dateStr || startStr;
    const sheetNameStart = formatDateToSheetName(startStr);
    const sheetNameEnd = formatDateToSheetName(endStr);

    const filename = (isSingleDay || sheetNameStart === sheetNameEnd)
        ? `Rekap Kehadiran & Gaji Petugas Harian ${sheetNameStart}.xlsx`
        : `Rekap Kehadiran & Gaji Petugas Harian ${sheetNameStart} s.d. ${sheetNameEnd}.xlsx`;

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

/**
 * Pembuat 1 sheet tanda terima bonus harian (Nama sheet format: DD-MM-YYYY)
 */
export function buildSingleDayTandaTerimaBonusSheet(workbook, {
    dateStr,
    dayName = '',
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    unitSppg = null,
    periode = null,
    logoBgnId = null,
    logoYayasanId = null,
    user = null,
}) {
    const sheetName = formatDateToSheetName(dateStr);
    const sheet = workbook.addWorksheet(sheetName, {
        views: [{ showGridLines: true }],
        pageSetup: {
            orientation: 'landscape',
            paperSize: 9, // A4
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
        },
    });

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FF000000' } },
        bottom: { style: 'thin', color: { argb: 'FF000000' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const maxCols = 9;
    sheet.columns = [
        { width: 6 },   // 1: No
        { width: 18 },  // 2: NIK
        { width: 28 },  // 3: Nama Petugas
        { width: 22 },  // 4: Jabatan / Divisi
        { width: 18 },  // 5: Status Presensi
        { width: 16 },  // 6: Hak Bonus
        { width: 22 },  // 7: Rekening
        { width: 18 },  // 8: Total Diterima
        { width: 26 },  // 9: Tanda Tangan
    ];

    applyKopSurat(sheet, maxCols, logoBgnId, logoYayasanId, unitSppg);

    sheet.addRow([]);
    sheet.getRow(5).height = 10;

    const rJudul = sheet.addRow(['REKAP KEHADIRAN & BONUS PETUGAS HARIAN']);
    sheet.mergeCells(`A${rJudul.number}:I${rJudul.number}`);
    rJudul.getCell(1).font = { name: 'Times New Roman', size: 12, bold: true, color: { argb: 'FF000000' } };
    rJudul.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rJudul.height = 20;

    const rSppg = sheet.addRow([(unitSppg?.nama || 'SPPG').toUpperCase()]);
    sheet.mergeCells(`A${rSppg.number}:I${rSppg.number}`);
    rSppg.getCell(1).font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF000000' } };
    rSppg.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSppg.height = 17;

    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Operasional Berjalan');

    const dayNameMap = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    let computedDayName = dayName;
    if (!computedDayName && dateStr) {
        try {
            const curD = new Date(dateStr + 'T00:00:00');
            computedDayName = dayNameMap[curD.getDay()] || '';
        } catch {}
    }

    const rSub = sheet.addRow([
        `Hari & Tanggal: ${computedDayName ? computedDayName + ', ' : ''}${formatTanggalIndo(dateStr)} | ${periodeNama}`
    ]);
    sheet.mergeCells(`A${rSub.number}:I${rSub.number}`);
    rSub.getCell(1).font = { name: 'Times New Roman', size: 9.5, italic: true, color: { argb: 'FF000000' } };
    rSub.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSub.height = 17;

    const rGap = sheet.addRow([]);
    rGap.height = 8;

    const headValues = [
        'No',
        'NIK',
        'Nama Petugas',
        'Jabatan / Divisi',
        'Status Presensi',
        'Hak Bonus',
        'Rekening',
        'Total Diterima',
        'Tanda Tangan',
    ];
    const rHead = sheet.addRow(headValues);
    rHead.height = 26;
    rHead.eachCell({ includeEmpty: true }, cell => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        cell.border = borderThin;
    });

    let sumTarifBonus = 0;
    let sumHakBonus = 0;

    let countHadirPenuh = 0;
    let countHadirSetengah = 0;
    let countIzin = 0;
    let countSakit = 0;
    let countAlpa = 0;
    let countLibur = 0;
    let countBelumDiisi = 0;

    petugas.forEach((p, idx) => {
        const personAttendance = presensiMap[p.id] || {};
        const st = personAttendance[dateStr] || '';
        const snap = presensiDetailsMap?.[p.id]?.[dateStr];

        const nama = snap?.nama || p.nama || '-';
        const nik = snap?.nik || p.nik || '-';
        const jabatan = snap?.jabatan || p.jabatan || '-';

        const defaultBonus = Number(p.bonus_harian_mitra) || 0;
        const dailyBonus = (snap && snap.bonus_harian_mitra !== undefined && snap.bonus_harian_mitra !== null)
            ? Number(snap.bonus_harian_mitra)
            : defaultBonus;
        const rekening = p.nomor_rekening_bni || p.no_rekening || p.rekening_bni || '-';

        let mandays = 0;
        let statusLabel = 'Belum Diisi (-)';
        if (st === 'H') {
            mandays = 1.0;
            statusLabel = 'Hadir Penuh (H)';
            countHadirPenuh++;
        } else if (st === 'H2' || st === '½') {
            mandays = 0.5;
            statusLabel = 'Hadir ½ Hari (½)';
            countHadirSetengah++;
        } else if (st === 'L') {
            mandays = 0;
            statusLabel = 'Libur (L)';
            countLibur++;
        } else if (st === 'I') {
            mandays = 0;
            statusLabel = 'Izin (I)';
            countIzin++;
        } else if (st === 'S') {
            mandays = 0;
            statusLabel = 'Sakit (S)';
            countSakit++;
        } else if (st === 'TK') {
            mandays = 0;
            statusLabel = 'Tanpa Keterangan (TK)';
            countAlpa++;
        } else {
            countBelumDiisi++;
        }

        const hakBonus = mandays * dailyBonus;

        sumTarifBonus += dailyBonus;
        sumHakBonus += hakBonus;

        const personIdx = idx + 1;
        const isOdd = personIdx % 2 === 1;
        let ttdPattern = '-';
        if (mandays > 0) {
            ttdPattern = isOdd
                ? `${personIdx}. ................................`
                : `           ${personIdx}. ................................`;
        } else if (st === 'L') {
            ttdPattern = '- Libur Operasional -';
        } else if (st === 'I') {
            ttdPattern = '- Izin -';
        } else if (st === 'S') {
            ttdPattern = '- Sakit -';
        } else if (st === 'TK') {
            ttdPattern = '- Alpa (TK) -';
        }

        const noRek = p.nomor_rekening ? `${p.jenis_bank || p.nama_bank || 'BNI'} ${p.nomor_rekening}` : (p.nomor_rekening_bni || p.no_rekening || p.rekening_bni || '-');
        const row = sheet.addRow([
            personIdx,
            nik,
            nama,
            jabatan,
            statusLabel,
            hakBonus,
            noRek,
            hakBonus,
            ttdPattern,
        ]);
        row.height = 28;

        row.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            cell.font = { name: 'Times New Roman', size: 9, color: { argb: 'FF0F172A' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFFFFFF' } };
            cell.border = borderThin;
            cell.alignment = { vertical: 'middle' };

            if (colNumber === 1 || colNumber === 2 || colNumber === 5 || colNumber === 7) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            }
            if (colNumber === 3) {
                cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
            }
            if (colNumber === 6 || colNumber === 8) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                cell.numFmt = '"Rp "#,##0';
                if (colNumber === 8) {
                    cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
                }
            }
            if (colNumber === 9) {
                cell.font = { name: 'Times New Roman', size: 9, bold: mandays > 0, color: { argb: 'FF0F172A' } };
                if (mandays > 0) {
                    cell.alignment = {
                        horizontal: isOdd ? 'left' : 'center',
                        vertical: 'bottom',
                        indent: isOdd ? 1 : 0
                    };
                } else {
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                    cell.font = { name: 'Times New Roman', size: 8.5, color: { argb: 'FF94A3B8' }, italic: true };
                }
            }
        });
    });

    // 1. Baris Grand Total Nominal Pembayaran Bonus
    const rTot = sheet.addRow([
        'TOTAL PEMBAYARAN HARIAN',
        '',
        '',
        '',
        '',
        sumHakBonus,
        '',
        sumHakBonus,
        '',
    ]);
    sheet.mergeCells(`A${rTot.number}:E${rTot.number}`);
    rTot.height = 24;
    rTot.eachCell({ includeEmpty: true }, (cell, colNumber) => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        cell.border = borderThin;
        cell.alignment = { vertical: 'middle' };

        if (colNumber === 1) {
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        }
        if (colNumber === 6 || colNumber === 8) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
            cell.numFmt = '"Rp "#,##0';
            if (colNumber === 8) {
                cell.font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF0F172A' } };
            }
        }
    });

    // 2. Baris Ringkasan Sederhana (Sesuai PDF)
    sheet.addRow([]);
    const totalMandays = countHadirPenuh + (countHadirSetengah * 0.5);
    const rRingkasan = sheet.addRow([
        `Ringkasan: Hadir Penuh (${countHadirPenuh}) | Hadir 1/2 Hari (${countHadirSetengah}) | Izin (${countIzin}) | Sakit (${countSakit}) | TK (${countAlpa}) | Libur (${countLibur}) | Total Mandays: ${totalMandays}`,
    ]);
    sheet.mergeCells(`A${rRingkasan.number}:I${rRingkasan.number}`);
    rRingkasan.getCell(1).font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0F172A' } };
    rRingkasan.getCell(1).alignment = { horizontal: 'left', vertical: 'middle' };
    rRingkasan.height = 18;

    // 3. Tanda Tangan Paling Bawah (Kepala SPPG & Pengawas Keuangan/Gizi)
    applyLembarPengesahan(sheet, {
        maxCols: 9,
        leftStartCol: 2,
        leftEndCol: 4,
        rightColsWidth: 4,
        unitSppg,
        petugas,
        user,
        tanggal: dateStr,
    });

    return sheet;
}

/**
 * Export File Excel Baru Khusus Buku Tanda Terima Bonus Harian Petugas SPPG
 * Format per tanggal dipisah per sheet dengan nama sheet DD-MM-YYYY
 */
export async function downloadBukuTandaTerimaBonusHarianExcel({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    kehadiranMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    user = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Buku Tanda Terima Bonus Harian Excel");
    if (!confirmed) return false;
    const finalPresensiMap = (presensiMap && Object.keys(presensiMap).length > 0) ? presensiMap : (kehadiranMap || {});
    const workbook = new ExcelJS.Workbook();
    workbook.creator = unitSppg?.nama ? `SIPEGE - ${unitSppg.nama}` : 'SIPEGE SPPG';
    workbook.created = new Date();

    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(getActiveKopConfig(unitSppg)));
        if (kopLogos.kiri?.rawBase64) {
            logoBgnId = workbook.addImage({
                base64: kopLogos.kiri.rawBase64,
                extension: kopLogos.kiri.extension || 'png',
            });
        }
        if (kopLogos.kanan?.rawBase64) {
            logoYayasanId = workbook.addImage({
                base64: kopLogos.kanan.rawBase64,
                extension: kopLogos.kanan.extension || 'png',
            });
        }
    } catch (e) {
        console.warn('Gagal memuat logo ke workbook Excel:', e);
    }

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 1);

    // Buat 1 sheet per tanggal dengan format nama DD-MM-YYYY
    finalDateList.forEach(dt => {
        buildSingleDayTandaTerimaBonusSheet(workbook, {
            dateStr: dt.dateStr,
            dayName: dt.dayName,
            petugas,
            presensiMap: finalPresensiMap,
            presensiDetailsMap,
            unitSppg,
            periode,
            logoBgnId,
            logoYayasanId,
            user,
        });
    });

    const isSingleDay = finalDateList.length === 1;
    const startStr = finalDateList[0]?.dateStr || 'tanggal';
    const endStr = finalDateList[finalDateList.length - 1]?.dateStr || startStr;
    const sheetNameStart = formatDateToSheetName(startStr);
    const sheetNameEnd = formatDateToSheetName(endStr);

    const filename = (isSingleDay || sheetNameStart === sheetNameEnd)
        ? `Rekap Kehadiran & Bonus Petugas Harian ${sheetNameStart}.xlsx`
        : `Rekap Kehadiran & Bonus Petugas Harian ${sheetNameStart} s.d. ${sheetNameEnd}.xlsx`;

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

/**
 * Generate daftar tanggal default jika tidak diberikan
 */
function generateDefaultDateList(startDateStr, daysCount) {
    const list = [];
    const base = startDateStr ? new Date(startDateStr + 'T00:00:00') : new Date();
    for (let i = 0; i < daysCount; i++) {
        const cur = new Date(base);
        cur.setDate(base.getDate() + i);
        const y = cur.getFullYear();
        const m = String(cur.getMonth() + 1).padStart(2, '0');
        const d = String(cur.getDate()).padStart(2, '0');
        list.push({
            dateStr: `${y}-${m}-${d}`,
            dayNum: d,
            label: String(i + 1),
        });
    }
    return list;
}

/**
 * Builder Sheet Rekap Presensi & Gaji
 * Mendukung status: H (Hadir Penuh), H2 (Hadir 1/2 Hari), L (Libur), I (Izin), S (Sakit), TK (Tanpa Keterangan)
 */
function buildRekapSheet(workbook, {
    sheetName = 'Rekap Presensi & Gaji',
    daysCount = 28,
    dateList = null,
    startDate = null,
    endDate = null,
    modeLabel = 'Bulanan 28 Hari',
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    unitSppg = null,
    periode = null,
    logoBgnId = null,
    logoYayasanId = null,
    user = null,
}) {
    const sheet = workbook.addWorksheet(sheetName, {
        views: [{ showGridLines: true }],
        pageSetup: {
            orientation: 'landscape',
            paperSize: 9, // A4
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
        },
    });

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FF000000' } },
        bottom: { style: 'thin', color: { argb: 'FF000000' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const headerBorder = borderThin;

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, daysCount);

    const actualDays = finalDateList.length;

    // Posisi Kolom
    // Col 1..3: No, Nama, Jabatan
    // Col 4..(3 + actualDays): Tanggal 1 s.d. actualDays
    // Col Kehadiran: S, I, TK, L (Libur), H2 (Hadir 1/2), Hadir (Total Mandays)
    const colDayStart = 4;
    const colDayEnd = 3 + actualDays;
    const colSIdx = colDayEnd + 1;
    const colIIdx = colDayEnd + 2;
    const colTKIdx = colDayEnd + 3;
    const colLIdx = colDayEnd + 4;
    const colH2Idx = colDayEnd + 5;
    const colHadirIdx = colDayEnd + 6; // Total Mandays
    const colBPJSIdx = colDayEnd + 7;
    const colBGNIdx = colDayEnd + 8;
    const colTotBGNIdx = colDayEnd + 9;

    const maxCols = colTotBGNIdx;

    const letterDayStart = colToLetter(colDayStart);
    const letterDayEnd = colToLetter(colDayEnd);
    const letterS = colToLetter(colSIdx);
    const letterI = colToLetter(colIIdx);
    const letterTK = colToLetter(colTKIdx);
    const letterL = colToLetter(colLIdx);
    const letterH2 = colToLetter(colH2Idx);
    const letterHadir = colToLetter(colHadirIdx);
    const letterBPJS = colToLetter(colBPJSIdx);
    const letterBGN = colToLetter(colBGNIdx);
    const letterTotBGN = colToLetter(colTotBGNIdx);

    const isHariIni = actualDays === 1 || (startDate && endDate && startDate === endDate);

    // Konfigurasi Lebar Kolom
    const colDefs = [
        { key: 'no', width: 5 },          // A: No
        { key: 'nama', width: 27 },       // B: Nama Petugas
        { key: 'jabatan', width: 23 },    // C: Jabatan / Divisi
    ];

    const dayColWidth = actualDays === 1 ? 16 : (actualDays > 20 ? 5.6 : 6.4);
    for (let d = 1; d <= actualDays; d++) {
        colDefs.push({ key: `d${d}`, width: dayColWidth });
    }

    colDefs.push({ key: 's', width: 5.5 });
    colDefs.push({ key: 'i', width: 5.5 });
    colDefs.push({ key: 'tk', width: 6.0 }); // TK (Tanpa Keterangan)
    colDefs.push({ key: 'l', width: 5.5 });  // L (Libur)
    colDefs.push({ key: 'h2', width: 6.0 }); // ½ (Hadir 1/2 Hari)
    colDefs.push({ key: 'hadir', width: 8.0 }); // Total Hadir Mandays
    colDefs.push({ key: 'bpjs', width: 17 });
    colDefs.push({ key: 'bgn', width: 16 });
    colDefs.push({ key: 'tot_bgn', width: 22 });

    sheet.columns = colDefs;

    // 1. Terapkan Kop Surat Resmi di Baris 1-4
    applyKopSurat(sheet, maxCols, logoBgnId, logoYayasanId, unitSppg);

    // 2. Judul Dokumen
    sheet.addRow([]);
    sheet.getRow(5).height = 10;

    const rJudul = sheet.addRow(['REKAP KEHADIRAN & GAJI PETUGAS PER PERIODE']);
    sheet.mergeCells(`A${rJudul.number}:${letterTotBGN}${rJudul.number}`);
    rJudul.getCell(1).font = { name: 'Times New Roman', size: 12, bold: true, color: { argb: 'FF000000' } };
    rJudul.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rJudul.height = 20;

    const rSppg = sheet.addRow([(unitSppg?.nama || 'SPPG').toUpperCase()]);
    sheet.mergeCells(`A${rSppg.number}:${letterTotBGN}${rSppg.number}`);
    rSppg.getCell(1).font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF000000' } };
    rSppg.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSppg.height = 17;

    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Operasional Berjalan');
    const rangeText = isHariIni
        ? `Tanggal: ${formatTanggalIndo(startDate || finalDateList[0]?.dateStr)} (Rekap Harian)`
        : ((startDate && endDate)
            ? `Rentang Tanggal: ${formatTanggalIndo(startDate)} s.d. ${formatTanggalIndo(endDate)} (${actualDays} Hari Kerja)`
            : `Standar Siklus: ${modeLabel} Kerja`);

    const rSubJudul = sheet.addRow([
        `${periodeNama} | ${rangeText}`
    ]);
    sheet.mergeCells(`A${rSubJudul.number}:${letterTotBGN}${rSubJudul.number}`);
    rSubJudul.getCell(1).font = { name: 'Times New Roman', size: 9.5, italic: true, color: { argb: 'FF000000' } };
    rSubJudul.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSubJudul.height = 17;

    const rGap = sheet.addRow([]);
    rGap.height = 8;

    // 3. Header Tabel (2 Baris: Baris 9 & 10)
    const head1Values = [
        'No',
        'Nama Petugas',
        'Jabatan / Divisi',
        actualDays === 1 ? `Tanggal` : `Tanggal (${modeLabel})`,
    ];
    for (let d = 2; d <= actualDays; d++) head1Values.push('');

    head1Values.push('Kehadiran', '', '', '', '', '');
    head1Values.push('Iuran BPJS TK');
    head1Values.push('Gaji Harian\nBGN');
    head1Values.push('Total Gaji');

    const rHead1 = sheet.addRow(head1Values);
    rHead1.height = 26;

    // Baris 10: Sub-Header
    const head2Values = ['', '', ''];
    finalDateList.forEach((dt, idx) => {
        let label = dt.dayNum ? String(dt.dayNum) : String(idx + 1);
        if (dt.dateStr) {
            if (actualDays === 1) {
                try {
                    const curD = new Date(dt.dateStr + 'T00:00:00');
                    label = `${curD.getDate()} ${MONTHS_INDO[curD.getMonth()] || ''}`;
                } catch {
                    label = String(dt.dayNum || '1');
                }
            } else if (dt.dateStr.length >= 10) {
                label = `${dt.dateStr.slice(8, 10)}/${dt.dateStr.slice(5, 7)}`;
            }
        }
        head2Values.push(label);
    });
    head2Values.push('S', 'I', 'TK', 'L', '½', 'Total');
    head2Values.push('', '', '');

    const rHead2 = sheet.addRow(head2Values);
    rHead2.height = 22;

    const h1 = rHead1.number;
    const h2 = rHead2.number;

    // Merge Cells Header
    sheet.mergeCells(`A${h1}:A${h2}`); // No
    sheet.mergeCells(`B${h1}:B${h2}`); // Nama Petugas
    sheet.mergeCells(`C${h1}:C${h2}`); // Jabatan/Divisi
    sheet.mergeCells(`${letterDayStart}${h1}:${letterDayEnd}${h1}`); // Tanggal
    sheet.mergeCells(`${letterS}${h1}:${letterHadir}${h1}`); // Presensi
    sheet.mergeCells(`${letterBPJS}${h1}:${letterBPJS}${h2}`); // Iuran BPJS TK
    sheet.mergeCells(`${letterBGN}${h1}:${letterBGN}${h2}`); // Gaji Harian BGN
    sheet.mergeCells(`${letterTotBGN}${h1}:${letterTotBGN}${h2}`); // Total Gaji BGN

    [rHead1, rHead2].forEach(r => {
        r.eachCell({ includeEmpty: true }, cell => {
            cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0F172A' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
            cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
            cell.border = borderThin;
        });
    });

    // 4. Baris Data Petugas
    const dataStartRow = h2 + 1;
    petugas.forEach((p, idx) => {
        const rowNum = dataStartRow + idx;
        const isAktif = p.status === 'Aktif';
        const personAttendance = presensiMap[p.id] || {};

        let effHadirPenuh = 0;
        let effHadirSetengah = 0;
        let effIzin = 0;
        let effSakit = 0;
        let effAlpa = 0;
        let effLibur = 0;
        let effTotalBgn = 0;
        const defaultGaji = Number(p.gaji_harian_bgn) || 0;

        const dayMarks = finalDateList.map(dt => {
            const st = personAttendance[dt.dateStr] || personAttendance[dt.label] || '';
            if (!st || st === '-') return '-';

            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyGaji = (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null) ? Number(snap.gaji_harian_bgn) : defaultGaji;

            if (st === 'H') {
                effHadirPenuh++;
                effTotalBgn += dailyGaji * 1.0;
            } else if (st === 'H2' || st === '½') {
                effHadirSetengah++;
                effTotalBgn += dailyGaji * 0.5;
            } else if (st === 'L') effLibur++;
            else if (st === 'I') effIzin++;
            else if (st === 'S') effSakit++;
            else if (st === 'TK') effAlpa++;

            // Tampilkan simbol yang rapi di sel
            return st === 'H2' ? '½' : st;
        });

        const effMandays = effHadirPenuh + (effHadirSetengah * 0.5);
        const gajiHarianBgn = defaultGaji;
        const bpjsTk = Number(p.iuran_bpjs_tk) || 16800;

        const rowValues = [
            idx + 1,
            p.nama || '-',
            formatJabatanStandard(p.jabatan),
            ...dayMarks,
            // S
            { formula: `COUNTIF(${letterDayStart}${rowNum}:${letterDayEnd}${rowNum},"S")`, result: effSakit },
            // I
            { formula: `COUNTIF(${letterDayStart}${rowNum}:${letterDayEnd}${rowNum},"I")`, result: effIzin },
            // TK (Tanpa Keterangan)
            { formula: `COUNTIF(${letterDayStart}${rowNum}:${letterDayEnd}${rowNum},"TK")`, result: effAlpa },
            // L (Libur)
            { formula: `COUNTIF(${letterDayStart}${rowNum}:${letterDayEnd}${rowNum},"L")`, result: effLibur },
            // ½ (Hadir Setengah Hari)
            { formula: `COUNTIF(${letterDayStart}${rowNum}:${letterDayEnd}${rowNum},"½")`, result: effHadirSetengah },
            // Total Hadir (Mandays: Hadir Penuh + 0.5 * Setengah Hari)
            { formula: `COUNTIF(${letterDayStart}${rowNum}:${letterDayEnd}${rowNum},"H")+(0.5*COUNTIF(${letterDayStart}${rowNum}:${letterDayEnd}${rowNum},"½"))`, result: effMandays },
            // BPJS TK
            bpjsTk,
            // Gaji BGN
            gajiHarianBgn,
            // Total BGN -> Hadir Mandays * Gaji BGN
            { formula: `${letterHadir}${rowNum}*${letterBGN}${rowNum}`, result: effTotalBgn > 0 ? effTotalBgn : (effMandays * gajiHarianBgn) },
        ];

        const row = sheet.addRow(rowValues);
        row.height = 20;

        const isEven = idx % 2 === 1;
        const rowBg = isEven ? 'FFF8FAFC' : 'FFFFFFFF';

        row.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            cell.font = { name: 'Times New Roman', size: 9, color: { argb: 'FF0F172A' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFFFFFF' } };
            cell.border = borderThin;
            cell.alignment = { vertical: 'middle' };

            if (colNumber === 1) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            } else if (colNumber === 2) {
                cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0F172A' } };
            } else if (colNumber >= colDayStart && colNumber <= colDayEnd) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
                const val = cell.value;
                cell.font = { name: 'Times New Roman', size: 9, bold: val === 'H' || val === '½' || val === 'H2', color: { argb: 'FF0F172A' } };
            } else if (colNumber >= colSIdx && colNumber <= colHadirIdx) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
                if (colNumber === colHadirIdx) {
                    cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
                }
            } else if (colNumber >= colBPJSIdx && colNumber <= colTotBGNIdx) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                cell.numFmt = '"Rp "#,##0';
                if (colNumber === colTotBGNIdx) {
                    cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
                }
            }
        });
    });

    const lastDataRow = dataStartRow + petugas.length - 1;
    const totRow = lastDataRow + 1;

    // 5. Baris Total Rekapitulasi
    const totalRowValues = [
        `TOTAL REKAPITULASI (${petugas.length} PERSONIL)`, '', ''
    ];

    for (let c = colDayStart; c <= colDayEnd; c++) {
        const colLet = colToLetter(c);
        // Total hadir penuh di tanggal tersebut
        totalRowValues.push({ formula: `COUNTIF(${colLet}${dataStartRow}:${colLet}${lastDataRow},"H")` });
    }

    // Totals S, I, TK, L, ½, Hadir
    totalRowValues.push({ formula: `SUM(${letterS}${dataStartRow}:${letterS}${lastDataRow})` });
    totalRowValues.push({ formula: `SUM(${letterI}${dataStartRow}:${letterI}${lastDataRow})` });
    totalRowValues.push({ formula: `SUM(${letterTK}${dataStartRow}:${letterTK}${lastDataRow})` });
    totalRowValues.push({ formula: `SUM(${letterL}${dataStartRow}:${letterL}${lastDataRow})` });
    totalRowValues.push({ formula: `SUM(${letterH2}${dataStartRow}:${letterH2}${lastDataRow})` });
    totalRowValues.push({ formula: `SUM(${letterHadir}${dataStartRow}:${letterHadir}${lastDataRow})` });

    totalRowValues.push({ formula: `SUM(${letterBPJS}${dataStartRow}:${letterBPJS}${lastDataRow})` });
    totalRowValues.push('-');
    totalRowValues.push({ formula: `SUM(${letterTotBGN}${dataStartRow}:${letterTotBGN}${lastDataRow})` });

    const rTot = sheet.addRow(totalRowValues);
    sheet.mergeCells(`A${totRow}:C${totRow}`);
    rTot.height = 24;

    const totalBorder = {
        top: { style: 'thin', color: { argb: 'FF065F46' } },
        bottom: { style: 'double', color: { argb: 'FF065F46' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    rTot.eachCell({ includeEmpty: true }, (cell, colNumber) => {
        cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0F172A' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        cell.border = borderThin;
        cell.alignment = { vertical: 'middle' };

        if (colNumber === 1) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
        } else if (colNumber >= colDayStart && colNumber <= colHadirIdx) {
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        } else if (colNumber >= colBPJSIdx && colNumber <= colTotBGNIdx) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
            if (colNumber === colBPJSIdx || colNumber === colTotBGNIdx) {
                cell.numFmt = '"Rp "#,##0';
            } else {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            }
            if (colNumber === colTotBGNIdx) {
                cell.font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF0F172A' } };
            }
        }
    });

    // 6. Lembar Tanda Tangan Resmi Pengesahan
    applyLembarPengesahan(sheet, {
        maxCols,
        leftStartCol: 2,
        leftEndCol: Math.min(5, colDayEnd),
        rightColsWidth: 4,
        unitSppg,
        petugas,
        user,
        tanggal: endDate || startDate || new Date(),
    });

    return sheet;
}

/**
 * Builder Sheet Ringkasan per Divisi (Executive Summary)
 */
function buildRingkasanDivisiSheet(workbook, {
    petugas = [],
    presensiMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    logoBgnId = null,
    logoYayasanId = null,
    modeLabel = 'Bulanan 28 Hari',
    user = null,
}) {
    const sheet2 = workbook.addWorksheet('Ringkasan per Divisi', {
        views: [{ showGridLines: true }],
    });

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FF000000' } },
        bottom: { style: 'thin', color: { argb: 'FF000000' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const headerBorder = borderThin;

    const totalBorder = borderThin;

    const maxColsS2 = 9;
    sheet2.columns = [
        { width: 6 },   // A: No
        { width: 28 },  // B: Divisi / Jabatan
        { width: 14 },  // C: Jumlah Personil
        { width: 14 },  // D: Total Hadir (Mandays)
        { width: 12 },  // E: Total Izin
        { width: 12 },  // F: Total Sakit
        { width: 12 },  // G: Total TK (Tanpa Keterangan)
        { width: 20 },  // H: Total Iuran BPJS TK
        { width: 24 },  // I: Total Gaji BGN
    ];

    applyKopSurat(sheet2, maxColsS2, logoBgnId, logoYayasanId, unitSppg);

    sheet2.addRow([]);
    sheet2.getRow(5).height = 10;

    const rJ2 = sheet2.addRow(['RINGKASAN REKAPITULASI PRESENSI & KOMPENSASI PER DIVISI']);
    sheet2.mergeCells(`A${rJ2.number}:I${rJ2.number}`);
    rJ2.getCell(1).font = { name: 'Times New Roman', size: 12, bold: true, color: { argb: 'FF0F172A' } };
    rJ2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rJ2.height = 22;

    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Operasional Berjalan');
    const isSingleDay = (startDate && endDate && startDate === endDate) || (dateList && dateList.length === 1);
    const rangeText = isSingleDay
        ? `Tanggal: ${formatTanggalIndo(startDate || (dateList && dateList[0]?.dateStr))} (Rekap Harian)`
        : ((startDate && endDate)
            ? `Rentang: ${formatTanggalIndo(startDate)} s.d. ${formatTanggalIndo(endDate)}`
            : `Standar: ${modeLabel} Kerja`);

    const rSub2 = sheet2.addRow([
        `Unit: ${unitSppg?.nama || 'SPPG'} | ${periodeNama} | ${rangeText}`
    ]);
    sheet2.mergeCells(`A${rSub2.number}:I${rSub2.number}`);
    rSub2.getCell(1).font = { name: 'Times New Roman', size: 9.5, italic: true, color: { argb: 'FF475569' } };
    rSub2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSub2.height = 18;

    sheet2.addRow([]);
    sheet2.getRow(8).height = 8;

    const rHeadS2 = sheet2.addRow([
        'No',
        'Divisi / Jabatan',
        'Jumlah Personil',
        'Total Mandays',
        'Izin (I)',
        'Sakit (S)',
        'Tanpa Ket. (TK)',
        'Total Iuran BPJS TK',
        'Total Gaji BGN'
    ]);
    rHeadS2.height = 24;
    rHeadS2.eachCell({ includeEmpty: true }, cell => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FFFFFFFF' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF065F46' } };
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
        cell.border = headerBorder;
    });

    const finalDates = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 28);

    // Grouping per Divisi
    const divisiMap = {};
    petugas.forEach(p => {
        const jab = p.jabatan || 'Lainnya';
        if (!divisiMap[jab]) {
            divisiMap[jab] = {
                jabatan: jab,
                count: 0,
                mandays: 0,
                izin: 0,
                sakit: 0,
                alpa: 0,
                bpjsTk: 0,
                gajiBgn: 0,
            };
        }
        divisiMap[jab].count += 1;
        const isAktif = p.status === 'Aktif';
        const pAtt = presensiMap[p.id] || {};

        let mDays = 0, iz = 0, s = 0, a = 0;
        if (isAktif) {
            finalDates.forEach(dt => {
                const st = pAtt[dt.dateStr] || pAtt[dt.label] || '';
                if (!st || st === '-') return;
                if (st === 'H') mDays += 1;
                else if (st === 'H2' || st === '½') mDays += 0.5;
                else if (st === 'I') iz++;
                else if (st === 'S') s++;
                else if (st === 'TK') a++;
            });
        }

        const gBgn = Number(p.gaji_harian_bgn) || 0;
        const bpjs = Number(p.iuran_bpjs_tk) || 16800;

        divisiMap[jab].mandays += mDays;
        divisiMap[jab].izin += iz;
        divisiMap[jab].sakit += s;
        divisiMap[jab].alpa += a;
        divisiMap[jab].bpjsTk += bpjs;
        divisiMap[jab].gajiBgn += (mDays * gBgn);
    });

    const divisiList = Object.values(divisiMap);
    const startRowS2 = 10;
    divisiList.forEach((d, idx) => {
        const r = sheet2.addRow([
            idx + 1,
            d.jabatan,
            `${d.count} Orang`,
            `${d.mandays} Mandays`,
            d.izin,
            d.sakit,
            d.alpa,
            d.bpjsTk,
            d.gajiBgn
        ]);
        r.height = 20;

        const isEven = idx % 2 === 1;
        const rowBg = isEven ? 'FFF8FAFC' : 'FFFFFFFF';

        r.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            cell.font = { name: 'Times New Roman', size: 9 };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: rowBg } };
            cell.border = borderThin;
            cell.alignment = { vertical: 'middle' };

            if (colNumber === 1 || colNumber === 3 || colNumber === 4 || colNumber === 5 || colNumber === 6 || colNumber === 7) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            }
            if (colNumber === 2) {
                cell.font = { name: 'Times New Roman', size: 9, bold: true };
            }
            if (colNumber >= 8 && colNumber <= 9) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                cell.numFmt = '"Rp "#,##0';
                if (colNumber === 9) {
                    cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF065F46' } };
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF0FDF4' } };
                }
            }
        });
    });

    // Total Row Sheet 2
    const lastRowS2 = startRowS2 + divisiList.length;
    const rTotS2 = sheet2.addRow([
        'TOTAL',
        'SELURUH DIVISI',
        `${petugas.length} Orang`,
        { formula: `SUM(D10:D${lastRowS2 - 1})` },
        { formula: `SUM(E10:E${lastRowS2 - 1})` },
        { formula: `SUM(F10:F${lastRowS2 - 1})` },
        { formula: `SUM(G10:G${lastRowS2 - 1})` },
        { formula: `SUM(H10:H${lastRowS2 - 1})` },
        { formula: `SUM(I10:I${lastRowS2 - 1})` },
    ]);
    rTotS2.height = 24;
    rTotS2.eachCell({ includeEmpty: true }, (cell, colNumber) => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFECFDF5' } };
        cell.border = totalBorder;
        cell.alignment = { vertical: 'middle' };

        if (colNumber === 1 || colNumber === 3 || colNumber === 4 || colNumber === 5 || colNumber === 6 || colNumber === 7) {
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        }
        if (colNumber >= 8 && colNumber <= 9) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
            cell.numFmt = '"Rp "#,##0';
            if (colNumber === 9) {
                cell.font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF065F46' } };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFD1FAE5' } };
            }
        }
    });

    applyLembarPengesahan(sheet2, {
        maxCols: maxColsS2,
        leftStartCol: 2,
        leftEndCol: 4,
        rightColsWidth: 4,
        unitSppg,
        petugas,
        user,
        tanggal: endDate || startDate || new Date(),
    });

    return sheet2;
}

/**
 * Builder Sheet Rincian Detail Harian Per Personil (Log Detail Presensi Harian Lengkap)
 */
function buildDetailHarianSheet(workbook, {
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    logoBgnId = null,
    logoYayasanId = null,
    modeLabel = 'Bulanan 28 Hari',
    user = null,
}) {
    const sheet3 = workbook.addWorksheet('Rincian Detail Harian', {
        views: [{ showGridLines: true }],
        pageSetup: {
            orientation: 'landscape',
            paperSize: 9, // A4
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
        },
    });

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FF000000' } },
        bottom: { style: 'thin', color: { argb: 'FF000000' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const headerBorder = borderThin;

    const totalBorder = borderThin;

    const maxColsS3 = 12;
    sheet3.columns = [
        { width: 6 },   // A: No
        { width: 14 },  // B: Tanggal
        { width: 10 },  // C: Hari
        { width: 18 },  // D: NIK
        { width: 28 },  // E: Nama Petugas
        { width: 22 },  // F: Jabatan / Divisi
        { width: 22 },  // G: Status Kehadiran
        { width: 11 },  // H: Mandays
        { width: 16 },  // I: Gaji Harian BGN
        { width: 16 },  // J: Iuran BPJS TK
        { width: 20 },  // K: Hak Gaji Diterima
        { width: 13 },  // L: Status Petugas
    ];

    applyKopSurat(sheet3, maxColsS3, logoBgnId, logoYayasanId, unitSppg);

    sheet3.addRow([]);
    sheet3.getRow(5).height = 10;

    const rJ3 = sheet3.addRow(['RINCIAN DETAIL LOG PRESENSI & HAK HONORARIUM PETUGAS SPPG']);
    sheet3.mergeCells(`A${rJ3.number}:L${rJ3.number}`);
    rJ3.getCell(1).font = { name: 'Times New Roman', size: 12, bold: true, color: { argb: 'FF0F172A' } };
    rJ3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rJ3.height = 22;

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 28);
    const actualDays = finalDateList.length;

    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Operasional Berjalan');
    const isSingleDay = actualDays === 1 || (startDate && endDate && startDate === endDate);
    const rangeText = isSingleDay
        ? `Tanggal: ${formatTanggalIndo(startDate || finalDateList[0]?.dateStr)} (Rekap Harian)`
        : ((startDate && endDate)
            ? `Rentang: ${formatTanggalIndo(startDate)} s.d. ${formatTanggalIndo(endDate)} (${actualDays} Hari Kerja)`
            : `Standar: ${modeLabel} Kerja`);

    const rSub3 = sheet3.addRow([
        `Unit: ${unitSppg?.nama || 'SPPG'} | ${periodeNama} | ${rangeText}`
    ]);
    sheet3.mergeCells(`A${rSub3.number}:L${rSub3.number}`);
    rSub3.getCell(1).font = { name: 'Times New Roman', size: 9.5, italic: true, color: { argb: 'FF475569' } };
    rSub3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSub3.height = 18;

    sheet3.addRow([]);
    sheet3.getRow(8).height = 8;

    // Header Tabel Baris 9
    const headValuesS3 = [
        'No',
        'Tanggal',
        'Hari',
        'NIK',
        'Nama Petugas',
        'Jabatan / Divisi',
        'Status Presensi',
        'Mandays',
        'Gaji Harian BGN',
        'Iuran BPJS TK',
        'Hak Gaji Diterima',
        'Status',
    ];
    const rHeadS3 = sheet3.addRow(headValuesS3);
    rHeadS3.height = 25;
    rHeadS3.eachCell({ includeEmpty: true }, cell => {
        cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FFFFFFFF' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF065F46' } };
        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        cell.border = headerBorder;
    });

    const dayNameMap = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const startDataRow = 10;
    let counter = 1;

    // Iterasi per tanggal lalu per petugas (kronologis log harian lengkap)
    finalDateList.forEach(dt => {
        const dateStr = dt.dateStr;
        let dayName = dt.dayName || '';
        if (!dayName && dateStr) {
            try {
                const curD = new Date(dateStr + 'T00:00:00');
                dayName = dayNameMap[curD.getDay()] || '';
            } catch {
                dayName = '';
            }
        } else if (dayName.length <= 3 && dateStr) {
            try {
                const curD = new Date(dateStr + 'T00:00:00');
                dayName = dayNameMap[curD.getDay()] || dayName;
            } catch {}
        }

        petugas.forEach(p => {
            const personAttendance = presensiMap[p.id] || {};
            const st = personAttendance[dateStr] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dateStr];

            const nama = snap?.nama || p.nama || '-';
            const nik = snap?.nik || p.nik || '-';
            const jabatan = snap?.jabatan || p.jabatan || '-';
            const statusPetugas = snap?.status_petugas || p.status || 'Aktif';

            const defaultGaji = Number(p.gaji_harian_bgn) || 0;
            const gajiHarian = (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null)
                ? Number(snap.gaji_harian_bgn)
                : defaultGaji;
            const bpjsTk = Number(p.iuran_bpjs_tk) || (snap?.iuran_bpjs_tk !== undefined ? Number(snap.iuran_bpjs_tk) : 16800);

            let mandays = 0;
            let statusLabel = 'Belum Diisi (-)';
            if (st === 'H') {
                mandays = 1.0;
                statusLabel = 'Hadir Penuh (H)';
            } else if (st === 'H2' || st === '½') {
                mandays = 0.5;
                statusLabel = 'Hadir ½ Hari (½)';
            } else if (st === 'L') {
                mandays = 0;
                statusLabel = 'Libur (L)';
            } else if (st === 'I') {
                mandays = 0;
                statusLabel = 'Izin (I)';
            } else if (st === 'S') {
                mandays = 0;
                statusLabel = 'Sakit (S)';
            } else if (st === 'TK') {
                mandays = 0;
                statusLabel = 'Tanpa Keterangan (TK)';
            }

            const hakGaji = mandays * gajiHarian;
            const totalHak = hakGaji;

            const rData = sheet3.addRow([
                counter,
                dateStr,
                dayName,
                nik,
                nama,
                jabatan,
                statusLabel,
                mandays,
                gajiHarian,
                bpjsTk,
                totalHak,
                statusPetugas,
            ]);
            rData.height = 19;

            const isEven = counter % 2 === 0;
            const rowBg = isEven ? 'FFF8FAFC' : 'FFFFFFFF';

            rData.eachCell({ includeEmpty: true }, (cell, colNumber) => {
                cell.font = { name: 'Times New Roman', size: 9 };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: rowBg } };
                cell.border = borderThin;
                cell.alignment = { vertical: 'middle' };

                if ([1, 2, 3, 4, 7, 8, 12].includes(colNumber)) {
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                }
                if (colNumber === 5) {
                    cell.font = { name: 'Times New Roman', size: 9, bold: true };
                }
                if (colNumber >= 9 && colNumber <= 11) {
                    cell.alignment = { horizontal: 'right', vertical: 'middle' };
                    cell.numFmt = '"Rp "#,##0';
                    if (colNumber === 11) {
                        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF065F46' } };
                        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF0FDF4' } };
                    }
                }
                if (colNumber === 7) {
                    if (st === 'H') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF065F46' } };
                    else if (st === 'H2' || st === '½') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0D9488' } };
                    else if (st === 'L') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF64748B' } };
                    else if (st === 'I') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FFB45309' } };
                    else if (st === 'S') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF1D4ED8' } };
                    else if (st === 'TK') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FFE11D48' } };
                }
            });

            counter++;
        });
    });

    const lastDataRowS3 = startDataRow + counter - 2;

    // Total Row Sheet 3
    if (lastDataRowS3 >= startDataRow) {
        const rTotS3 = sheet3.addRow([
            'TOTAL',
            '',
            '',
            '',
            '',
            '',
            `${counter - 1} Catatan Log`,
            { formula: `SUM(H${startDataRow}:H${lastDataRowS3})` },
            '-',
            { formula: `SUM(J${startDataRow}:J${lastDataRowS3})` },
            { formula: `SUM(K${startDataRow}:K${lastDataRowS3})` },
            '',
        ]);
        sheet3.mergeCells(`A${rTotS3.number}:F${rTotS3.number}`);
        rTotS3.height = 24;

        rTotS3.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            cell.font = { name: 'Times New Roman', size: 9.5, bold: true };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFECFDF5' } };
            cell.border = totalBorder;
            cell.alignment = { vertical: 'middle' };

            if (colNumber === 1) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            } else if (colNumber === 7 || colNumber === 8) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            } else if ([9, 10, 11].includes(colNumber)) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                if ([10, 11].includes(colNumber)) {
                    cell.numFmt = '"Rp "#,##0';
                } else {
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                }
                if (colNumber === 11) {
                    cell.font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF065F46' } };
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFD1FAE5' } };
                }
            }
        });
    }

    // Auto-filter di baris 9 agar pengguna Excel bisa filter per nama, tanggal, jabatan, atau presensi
    sheet3.autoFilter = `A9:L9`;

    applyLembarPengesahan(sheet3, {
        maxCols: maxColsS3,
        leftStartCol: 2,
        leftEndCol: 5,
        rightColsWidth: 4,
        unitSppg,
        petugas,
        user,
        tanggal: endDate || startDate || new Date(),
    });

    return sheet3;
}

/**
 * Download File Excel Rekap Presensi & Gaji Petugas SPPG
 */
export async function downloadRekapAbsenGajiExcel({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    kehadiranMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    modeHariKerja = 28,
    user = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Absensi & Gaji Petugas Excel");
    if (!confirmed) return false;
    const finalPresensiMap = (presensiMap && Object.keys(presensiMap).length > 0) ? presensiMap : (kehadiranMap || {});
    const workbook = new ExcelJS.Workbook();
    workbook.creator = unitSppg?.nama ? `SIPEGE - ${unitSppg.nama}` : 'SIPEGE SPPG';
    workbook.created = new Date();

    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(getActiveKopConfig(unitSppg)));
        if (kopLogos.kiri?.rawBase64) {
            logoBgnId = workbook.addImage({
                base64: kopLogos.kiri.rawBase64,
                extension: kopLogos.kiri.extension || 'png',
            });
        }
        if (kopLogos.kanan?.rawBase64) {
            logoYayasanId = workbook.addImage({
                base64: kopLogos.kanan.rawBase64,
                extension: kopLogos.kanan.extension || 'png',
            });
        }
    } catch (e) {
        console.warn('Gagal memuat logo ke workbook Excel:', e);
    }

    const isBulanan = Number(modeHariKerja) === 28;
    const isSingleDay = Number(modeHariKerja) === 1 || (startDate && endDate && startDate === endDate) || (dateList && dateList.length === 1);
    const modeLabel = isSingleDay
        ? `Hari Ini (${formatTanggalIndo(startDate || (dateList && dateList[0]?.dateStr))})`
        : (isBulanan ? 'Bulanan 28 Hari' : (Number(modeHariKerja) === 14 ? 'Periodik 14 Hari' : `${modeHariKerja} Hari`));

    // =========================================================
    // SHEET 1: Rekap Presensi & Gaji (Primary Matriks)
    // =========================================================
    buildRekapSheet(workbook, {
        sheetName: 'Rekap Presensi & Gaji',
        daysCount: isSingleDay ? 1 : (Number(modeHariKerja) || 28),
        dateList,
        startDate,
        endDate,
        modeLabel,
        petugas,
        presensiMap: finalPresensiMap,
        presensiDetailsMap,
        unitSppg,
        periode,
        logoBgnId,
        logoYayasanId,
        user,
    });

    // Export & Download (1 sheet polos sesuai PDF Rekap Periode)
    const actualStartStr = startDate || (dateList && dateList[0]?.dateStr) || 'tanggal';
    const actualEndStr = endDate || (dateList && dateList[dateList.length - 1]?.dateStr) || actualStartStr;
    const sheetNameStart = formatDateToSheetName(actualStartStr);
    const sheetNameEnd = formatDateToSheetName(actualEndStr);
    const filename = (isSingleDay || sheetNameStart === sheetNameEnd)
        ? `Rekap Kehadiran & Gaji Petugas Periode ${sheetNameStart}.xlsx`
        : `Rekap Kehadiran & Gaji Petugas Periode ${sheetNameStart} s.d. ${sheetNameEnd}.xlsx`;
    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

/**
 * Sheet 2: Ringkasan per Divisi untuk Laporan Bonus
 */
export function buildRingkasanDivisiBonusSheet(workbook, {
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    dateList = null,
    startDate = null,
    daysCount = 28,
    unitSppg = null,
    periode = null,
    logoBgnId = null,
    logoYayasanId = null,
    modeLabel = 'Bulanan 28 Hari',
    user = null,
}) {
    const finalDates = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, daysCount);

    const sheet2 = workbook.addWorksheet('Ringkasan per Divisi', {
        pageSetup: { orientation: 'portrait', paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0 }
    });

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FF000000' } },
        bottom: { style: 'thin', color: { argb: 'FF000000' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const headerBorder = {
        top: { style: 'thin', color: { argb: 'FFB45309' } },
        bottom: { style: 'thin', color: { argb: 'FFB45309' } },
        left: { style: 'thin', color: { argb: 'FFB45309' } },
        right: { style: 'thin', color: { argb: 'FFB45309' } },
    };

    const totalBorder = {
        top: { style: 'thin', color: { argb: 'FFB45309' } },
        bottom: { style: 'double', color: { argb: 'FFB45309' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const maxColsS2 = 8;
    sheet2.columns = [
        { width: 6 },   // 1: No
        { width: 26 },  // 2: Divisi / Jabatan
        { width: 16 },  // 3: Jumlah Personil
        { width: 16 },  // 4: Total Mandays
        { width: 10 },  // 5: Izin
        { width: 10 },  // 6: Sakit
        { width: 10 },  // 7: TK
        { width: 22 },  // 8: Total Hak Bonus
    ];

    applyKopSurat(sheet2, maxColsS2, logoBgnId, logoYayasanId, unitSppg);

    sheet2.addRow([]);
    sheet2.getRow(5).height = 10;

    const rJudulS2 = sheet2.addRow(['RINGKASAN REKAPITULASI BONUS PER DIVISI / JABATAN']);
    sheet2.mergeCells(`A${rJudulS2.number}:H${rJudulS2.number}`);
    rJudulS2.getCell(1).font = { name: 'Times New Roman', size: 12, bold: true, color: { argb: 'FF0F172A' } };
    rJudulS2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rJudulS2.height = 22;

    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Operasional Berjalan');
    const rSubS2 = sheet2.addRow([
        `Unit: ${unitSppg?.nama || 'SPPG'} | ${periodeNama} | Standar: ${modeLabel}`
    ]);
    sheet2.mergeCells(`A${rSubS2.number}:H${rSubS2.number}`);
    rSubS2.getCell(1).font = { name: 'Times New Roman', size: 9.5, italic: true, color: { argb: 'FF475569' } };
    rSubS2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSubS2.height = 18;

    sheet2.addRow([]);
    sheet2.getRow(8).height = 8;

    const rHeadS2 = sheet2.addRow([
        'No',
        'Divisi / Jabatan',
        'Jumlah Personil',
        'Total Mandays',
        'Izin (I)',
        'Sakit (S)',
        'Tanpa Ket (TK)',
        'Total Hak Bonus Mitra',
    ]);
    rHeadS2.height = 24;
    rHeadS2.eachCell({ includeEmpty: true }, cell => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FFFFFFFF' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF92400E' } };
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
        cell.border = headerBorder;
    });

    const divisiMap = {};
    petugas.forEach(p => {
        const jab = p.jabatan || 'Lainnya';
        if (!divisiMap[jab]) {
            divisiMap[jab] = {
                jabatan: jab,
                count: 0,
                mandays: 0,
                izin: 0,
                sakit: 0,
                alpa: 0,
                bonusMitra: 0,
            };
        }
        divisiMap[jab].count += 1;
        const pAtt = presensiMap[p.id] || {};

        let mDays = 0, iz = 0, s = 0, a = 0, bTot = 0;
        finalDates.forEach(dt => {
            const st = pAtt[dt.dateStr] || pAtt[dt.label] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyBonus = (snap && snap.bonus_harian_mitra !== undefined && snap.bonus_harian_mitra !== null)
                ? Number(snap.bonus_harian_mitra)
                : (Number(p.bonus_harian_mitra) || 0);

            if (!st || st === '-') return;
            if (st === 'H') {
                mDays += 1;
                bTot += dailyBonus * 1.0;
            } else if (st === 'H2' || st === '½') {
                mDays += 0.5;
                bTot += dailyBonus * 0.5;
            } else if (st === 'I') iz++;
            else if (st === 'S') s++;
            else if (st === 'TK') a++;
        });

        divisiMap[jab].mandays += mDays;
        divisiMap[jab].izin += iz;
        divisiMap[jab].sakit += s;
        divisiMap[jab].alpa += a;
        divisiMap[jab].bonusMitra += bTot;
    });

    const divisiList = Object.values(divisiMap);
    const startRowS2 = 10;
    divisiList.forEach((d, idx) => {
        const r = sheet2.addRow([
            idx + 1,
            d.jabatan,
            `${d.count} Orang`,
            `${d.mandays} Mandays`,
            d.izin,
            d.sakit,
            d.alpa,
            d.bonusMitra,
        ]);
        r.height = 20;

        const isEven = idx % 2 === 1;
        const rowBg = isEven ? 'FFFDFBF7' : 'FFFFFFFF';

        r.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            cell.font = { name: 'Times New Roman', size: 9 };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: rowBg } };
            cell.border = borderThin;
            cell.alignment = { vertical: 'middle' };

            if ([1, 3, 4, 5, 6, 7].includes(colNumber)) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            }
            if (colNumber === 2) {
                cell.font = { name: 'Times New Roman', size: 9, bold: true };
            }
            if (colNumber === 8) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                cell.numFmt = '"Rp "#,##0';
                cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF92400E' } };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
            }
        });
    });

    const lastRowS2 = startRowS2 + divisiList.length;
    const rTotS2 = sheet2.addRow([
        'TOTAL',
        'SELURUH DIVISI',
        `${petugas.length} Orang`,
        { formula: `SUM(D10:D${lastRowS2 - 1})` },
        { formula: `SUM(E10:E${lastRowS2 - 1})` },
        { formula: `SUM(F10:F${lastRowS2 - 1})` },
        { formula: `SUM(G10:G${lastRowS2 - 1})` },
        { formula: `SUM(H10:H${lastRowS2 - 1})` },
    ]);
    rTotS2.height = 24;
    rTotS2.eachCell({ includeEmpty: true }, (cell, colNumber) => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
        cell.border = totalBorder;
        cell.alignment = { vertical: 'middle' };

        if ([1, 3, 4, 5, 6, 7].includes(colNumber)) {
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        }
        if (colNumber === 8) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
            cell.numFmt = '"Rp "#,##0';
            cell.font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF92400E' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFDE68A' } };
        }
    });

    applyLembarPengesahan(sheet2, {
        maxCols: maxColsS2,
        leftStartCol: 2,
        leftEndCol: 4,
        rightColsWidth: 4,
        unitSppg,
        petugas,
        user,
        tanggal: startDate || new Date(),
    });

    return sheet2;
}

/**
 * Sheet 3: Rincian Detail Harian untuk Laporan Bonus
 */
export function buildDetailHarianBonusSheet(workbook, {
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    logoBgnId = null,
    logoYayasanId = null,
    modeLabel = 'Bulanan 28 Hari',
    user = null,
}) {
    const finalDates = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 28);

    const sheet3 = workbook.addWorksheet('Rincian Detail Harian', {
        pageSetup: { orientation: 'landscape', paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0 }
    });

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FF000000' } },
        bottom: { style: 'thin', color: { argb: 'FF000000' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const headerBorder = {
        top: { style: 'thin', color: { argb: 'FFB45309' } },
        bottom: { style: 'thin', color: { argb: 'FFB45309' } },
        left: { style: 'thin', color: { argb: 'FFB45309' } },
        right: { style: 'thin', color: { argb: 'FFB45309' } },
    };

    const totalBorder = {
        top: { style: 'thin', color: { argb: 'FFB45309' } },
        bottom: { style: 'double', color: { argb: 'FFB45309' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const maxColsS3 = 12;
    sheet3.columns = [
        { width: 6 },   // 1: No
        { width: 14 },  // 2: Tanggal
        { width: 10 },  // 3: Hari
        { width: 18 },  // 4: NIK
        { width: 28 },  // 5: Nama Petugas
        { width: 22 },  // 6: Jabatan / Divisi
        { width: 18 },  // 7: Status Presensi
        { width: 10 },  // 8: Mandays
        { width: 18 },  // 9: Tarif Bonus Harian
        { width: 18 },  // 10: Hak Bonus Diterima
        { width: 18 },  // 11: No Rekening BNI
        { width: 14 },  // 12: Status Petugas
    ];

    applyKopSurat(sheet3, maxColsS3, logoBgnId, logoYayasanId, unitSppg);

    sheet3.addRow([]);
    sheet3.getRow(5).height = 10;

    const rJudulS3 = sheet3.addRow(['LOG RINCIAN DETAIL HARIAN BONUS PETUGAS SPPG']);
    sheet3.mergeCells(`A${rJudulS3.number}:L${rJudulS3.number}`);
    rJudulS3.getCell(1).font = { name: 'Times New Roman', size: 12, bold: true, color: { argb: 'FF0F172A' } };
    rJudulS3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rJudulS3.height = 22;

    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Operasional Berjalan');
    const rangeText = (startDate && endDate)
        ? `Rentang Tanggal: ${formatTanggalIndo(startDate)} s.d. ${formatTanggalIndo(endDate)} (${finalDates.length} Hari Kerja)`
        : `Standar: ${modeLabel}`;

    const rSubS3 = sheet3.addRow([
        `Unit: ${unitSppg?.nama || 'SPPG'} | ${periodeNama} | ${rangeText}`
    ]);
    sheet3.mergeCells(`A${rSubS3.number}:L${rSubS3.number}`);
    rSubS3.getCell(1).font = { name: 'Times New Roman', size: 9.5, italic: true, color: { argb: 'FF475569' } };
    rSubS3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSubS3.height = 18;

    sheet3.addRow([]);
    sheet3.getRow(8).height = 8;

    const rHeadS3 = sheet3.addRow([
        'No',
        'Tanggal',
        'Hari',
        'NIK',
        'Nama Petugas',
        'Jabatan / Divisi',
        'Status Presensi',
        'Mandays',
        'Bonus Harian',
        'Hak Bonus Diterima',
        'No Rekening BNI',
        'Status',
    ]);
    rHeadS3.height = 24;
    rHeadS3.eachCell({ includeEmpty: true }, cell => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FFFFFFFF' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF92400E' } };
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
        cell.border = headerBorder;
    });

    const dayNameMap = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    let counter = 1;
    const startDataRow = 10;

    finalDates.forEach(dt => {
        const dateStr = dt.dateStr;
        let dayName = dt.dayName;
        if (!dayName && dateStr) {
            try {
                const curD = new Date(dateStr + 'T00:00:00');
                dayName = dayNameMap[curD.getDay()] || '';
            } catch {}
        }

        petugas.forEach(p => {
            const personAttendance = presensiMap[p.id] || {};
            const st = personAttendance[dateStr] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dateStr];

            const nama = snap?.nama || p.nama || '-';
            const nik = snap?.nik || p.nik || '-';
            const jabatan = snap?.jabatan || p.jabatan || '-';
            const statusPetugas = snap?.status_petugas || p.status || 'Aktif';

            const defaultBonus = Number(p.bonus_harian_mitra) || 0;
            const dailyBonus = (snap && snap.bonus_harian_mitra !== undefined && snap.bonus_harian_mitra !== null)
                ? Number(snap.bonus_harian_mitra)
                : defaultBonus;
            const rekening = p.nomor_rekening_bni || p.no_rekening || p.rekening_bni || '-';

            let mandays = 0;
            let statusLabel = 'Belum Diisi (-)';
            if (st === 'H') {
                mandays = 1.0;
                statusLabel = 'Hadir Penuh (H)';
            } else if (st === 'H2' || st === '½') {
                mandays = 0.5;
                statusLabel = 'Hadir ½ Hari (½)';
            } else if (st === 'L') {
                mandays = 0;
                statusLabel = 'Libur (L)';
            } else if (st === 'I') {
                mandays = 0;
                statusLabel = 'Izin (I)';
            } else if (st === 'S') {
                mandays = 0;
                statusLabel = 'Sakit (S)';
            } else if (st === 'TK') {
                mandays = 0;
                statusLabel = 'Tanpa Keterangan (TK)';
            }

            const hakBonus = mandays * dailyBonus;

            const rData = sheet3.addRow([
                counter,
                dateStr,
                dayName,
                nik,
                nama,
                jabatan,
                statusLabel,
                mandays,
                dailyBonus,
                hakBonus,
                rekening,
                statusPetugas,
            ]);
            rData.height = 19;

            const isEven = counter % 2 === 0;
            const rowBg = isEven ? 'FFFDFBF7' : 'FFFFFFFF';

            rData.eachCell({ includeEmpty: true }, (cell, colNumber) => {
                cell.font = { name: 'Times New Roman', size: 9 };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: rowBg } };
                cell.border = borderThin;
                cell.alignment = { vertical: 'middle' };

                if ([1, 2, 3, 4, 7, 8, 11, 12].includes(colNumber)) {
                    cell.alignment = { horizontal: 'center', vertical: 'middle' };
                }
                if (colNumber === 5) {
                    cell.font = { name: 'Times New Roman', size: 9, bold: true };
                }
                if (colNumber === 9 || colNumber === 10) {
                    cell.alignment = { horizontal: 'right', vertical: 'middle' };
                    cell.numFmt = '"Rp "#,##0';
                    if (colNumber === 10) {
                        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF92400E' } };
                        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
                    }
                }
                if (colNumber === 7) {
                    if (st === 'H') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF065F46' } };
                    else if (st === 'H2' || st === '½') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0D9488' } };
                    else if (st === 'L') cell.font = { name: 'Times New Roman', size: 9, color: { argb: 'FF64748B' } };
                    else if (st === 'I') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FFB45309' } };
                    else if (st === 'S') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF1D4ED8' } };
                    else if (st === 'TK') cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FFE11D48' } };
                }
            });

            counter++;
        });
    });

    const lastDataRowS3 = startDataRow + counter - 2;

    if (lastDataRowS3 >= startDataRow) {
        const rTotS3 = sheet3.addRow([
            'TOTAL',
            '',
            '',
            '',
            '',
            '',
            `${counter - 1} Catatan Log`,
            { formula: `SUM(H${startDataRow}:H${lastDataRowS3})` },
            '-',
            { formula: `SUM(J${startDataRow}:J${lastDataRowS3})` },
            '',
            '',
        ]);
        sheet3.mergeCells(`A${rTotS3.number}:F${rTotS3.number}`);
        rTotS3.height = 24;

        rTotS3.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            cell.font = { name: 'Times New Roman', size: 9.5, bold: true };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
            cell.border = totalBorder;
            cell.alignment = { vertical: 'middle' };

            if (colNumber === 1 || colNumber === 7 || colNumber === 8) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            } else if (colNumber === 9 || colNumber === 10) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                if (colNumber === 10) {
                    cell.numFmt = '"Rp "#,##0';
                    cell.font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF92400E' } };
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFDE68A' } };
                }
            }
        });
    }

    sheet3.autoFilter = `A9:L9`;

    applyLembarPengesahan(sheet3, {
        maxCols: maxColsS3,
        leftStartCol: 2,
        leftEndCol: 5,
        rightColsWidth: 4,
        unitSppg,
        petugas,
        user,
        tanggal: endDate || startDate || new Date(),
    });

    return sheet3;
}

/**
 * Export File Excel untuk Rekapitulasi Hak Bonus Harian Petugas SPPG
 */
export async function downloadRekapBonusExcel({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    dateList = [],
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    modeLabel = 'Bulanan (28 Hari Kerja)',
    user = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Bonus Petugas Excel");
    if (!confirmed) return false;

    const workbook = new ExcelJS.Workbook();
    workbook.creator = 'SIPEGE - SPPG System';
    workbook.created = new Date();

    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(getActiveKopConfig(unitSppg)));
        if (kopLogos.kiri?.rawBase64) {
            logoBgnId = workbook.addImage({ base64: kopLogos.kiri.rawBase64, extension: kopLogos.kiri.extension || 'png' });
        }
        if (kopLogos.kanan?.rawBase64) {
            logoYayasanId = workbook.addImage({ base64: kopLogos.kanan.rawBase64, extension: kopLogos.kanan.extension || 'png' });
        }
    } catch (e) {
        console.warn('Gagal memuat logo:', e);
    }

    const sheet = workbook.addWorksheet('Rekap Bonus', {
        pageSetup: { orientation: 'landscape', paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0 }
    });

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 14);
    const actualDays = finalDateList.length;

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FF000000' } },
        bottom: { style: 'thin', color: { argb: 'FF000000' } },
        left: { style: 'thin', color: { argb: 'FF000000' } },
        right: { style: 'thin', color: { argb: 'FF000000' } },
    };

    const colDayStart = 4;
    const colDayEnd = 3 + actualDays;
    const colHIdx = colDayEnd + 1;
    const colH2Idx = colDayEnd + 2;
    const colIIdx = colDayEnd + 3;
    const colSIdx = colDayEnd + 4;
    const colTKIdx = colDayEnd + 5;
    const colTotalIdx = colDayEnd + 6;
    const colTotBonusIdx = colDayEnd + 7;
    const maxCols = colTotBonusIdx;

    const letterDayStart = colToLetter(colDayStart);
    const letterDayEnd = colToLetter(colDayEnd);
    const letterH = colToLetter(colHIdx);
    const letterTotal = colToLetter(colTotalIdx);
    const letterTotBonus = colToLetter(colTotBonusIdx);

    const colDefs = [
        { width: 5 },   // No
        { width: 27 },  // Nama Petugas
        { width: 23 },  // Jabatan
    ];
    const dayColWidth = actualDays === 1 ? 16 : (actualDays > 20 ? 5.6 : 6.4);
    for (let d = 0; d < actualDays; d++) {
        colDefs.push({ width: dayColWidth });
    }
    colDefs.push({ width: 5.5 }, { width: 5.5 }, { width: 5.5 }, { width: 5.5 }, { width: 5.5 }, { width: 7.5 }, { width: 20 });
    sheet.columns = colDefs;

    applyKopSurat(sheet, maxCols, logoBgnId, logoYayasanId, unitSppg);

    sheet.addRow([]);
    sheet.getRow(5).height = 10;

    const rJudul = sheet.addRow(['REKAP KEHADIRAN & BONUS PETUGAS PER PERIODE']);
    sheet.mergeCells(`A${rJudul.number}:${letterTotBonus}${rJudul.number}`);
    rJudul.getCell(1).font = { name: 'Times New Roman', size: 12, bold: true, color: { argb: 'FF000000' } };
    rJudul.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rJudul.height = 20;

    const rSppg = sheet.addRow([(unitSppg?.nama || 'SPPG').toUpperCase()]);
    sheet.mergeCells(`A${rSppg.number}:${letterTotBonus}${rSppg.number}`);
    rSppg.getCell(1).font = { name: 'Times New Roman', size: 10, bold: true, color: { argb: 'FF000000' } };
    rSppg.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSppg.height = 17;

    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Operasional Berjalan');
    const rangeText = (startDate && endDate)
        ? `Rentang: ${formatTanggalIndo(startDate)} s.d. ${formatTanggalIndo(endDate)}`
        : `Standar: ${modeLabel}`;

    const rSub = sheet.addRow([`${periodeNama} | ${rangeText}`]);
    sheet.mergeCells(`A${rSub.number}:${letterTotBonus}${rSub.number}`);
    rSub.getCell(1).font = { name: 'Times New Roman', size: 9.5, italic: true, color: { argb: 'FF000000' } };
    rSub.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rSub.height = 17;

    const rGap = sheet.addRow([]);
    rGap.height = 8;

    const head1Values = ['No', 'Nama Petugas', 'Jabatan', 'Tanggal'];
    for (let d = 2; d <= actualDays; d++) head1Values.push('');
    head1Values.push('Kehadiran', '', '', '', '', '', 'Total Bonus');
    const rHead1 = sheet.addRow(head1Values);
    rHead1.height = 24;

    const head2Values = ['', '', ''];
    finalDateList.forEach((dt, idx) => {
        let label = dt.dayNum ? String(dt.dayNum) : String(idx + 1);
        if (dt.dateStr && dt.dateStr.length >= 10) {
            label = `${dt.dateStr.slice(8, 10)}/${dt.dateStr.slice(5, 7)}`;
        }
        head2Values.push(label);
    });
    head2Values.push('H', '½', 'I', 'S', 'TK', 'Total', '');
    const rHead2 = sheet.addRow(head2Values);
    rHead2.height = 22;

    const h1 = rHead1.number;
    const h2 = rHead2.number;
    sheet.mergeCells(`A${h1}:A${h2}`);
    sheet.mergeCells(`B${h1}:B${h2}`);
    sheet.mergeCells(`C${h1}:C${h2}`);
    sheet.mergeCells(`${letterDayStart}${h1}:${letterDayEnd}${h1}`);
    sheet.mergeCells(`${letterH}${h1}:${letterTotal}${h1}`);
    sheet.mergeCells(`${letterTotBonus}${h1}:${letterTotBonus}${h2}`);

    [rHead1, rHead2].forEach(r => {
        r.eachCell({ includeEmpty: true }, cell => {
            cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0F172A' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
            cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
            cell.border = borderThin;
        });
    });

    let sumMandays = 0;
    let sumBonus = 0;

    petugas.forEach((p, idx) => {
        const pAtt = presensiMap[p.id] || {};
        const rateBonus = Number(p.bonus_harian_mitra) || 0;
        let cH = 0, cH2 = 0, cI = 0, cS = 0, cTK = 0, effTotalBonus = 0;

        const dayMarks = finalDateList.map(dt => {
            const st = pAtt[dt.dateStr] || pAtt[dt.label] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyBonus = (snap && snap.bonus_harian_mitra !== undefined && snap.bonus_harian_mitra !== null)
                ? Number(snap.bonus_harian_mitra)
                : rateBonus;

            if (st === 'H') { cH++; effTotalBonus += dailyBonus; return 'H'; }
            if (st === 'H2' || st === '½') { cH2++; effTotalBonus += dailyBonus * 0.5; return '½'; }
            if (st === 'I') { cI++; return 'I'; }
            if (st === 'S') { cS++; return 'S'; }
            if (st === 'TK') { cTK++; return 'TK'; }
            if (st === 'L') { return 'L'; }
            return '-';
        });

        const effMandays = cH + (cH2 * 0.5);
        const totalBonus = Math.round(effTotalBonus);
        sumMandays += effMandays;
        sumBonus += totalBonus;

        const row = sheet.addRow([
            idx + 1,
            p.nama || '-',
            formatJabatanStandard(p.jabatan),
            ...dayMarks,
            cH,
            cH2,
            cI,
            cS,
            cTK,
            effMandays,
            totalBonus,
        ]);
        row.height = 20;

        row.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            cell.font = { name: 'Times New Roman', size: 9, color: { argb: 'FF0F172A' } };
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFFFFFF' } };
            cell.border = borderThin;
            cell.alignment = { vertical: 'middle' };

            if (colNumber === 1 || (colNumber >= colDayStart && colNumber <= colTotalIdx)) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            }
            if (colNumber === 2 || colNumber === colTotalIdx) {
                cell.font = { name: 'Times New Roman', size: 9, bold: true, color: { argb: 'FF0F172A' } };
            }
            if (colNumber === colTotBonusIdx) {
                cell.numFmt = '"Rp "#,##0';
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
            }
        });
    });

    const totalRowVals = Array(maxCols).fill('');
    totalRowVals[0] = 'TOTAL KESELURUHAN';
    totalRowVals[colTotalIdx - 1] = sumMandays;
    totalRowVals[colTotBonusIdx - 1] = sumBonus;
    const rTot = sheet.addRow(totalRowVals);
    sheet.mergeCells(`A${rTot.number}:${colToLetter(colTotalIdx - 1)}${rTot.number}`);
    rTot.height = 22;
    rTot.eachCell({ includeEmpty: true }, (cell, colNumber) => {
        cell.font = { name: 'Times New Roman', size: 9.5, bold: true, color: { argb: 'FF0F172A' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        cell.border = borderThin;
        cell.alignment = { vertical: 'middle' };
        if (colNumber === 1) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
        } else if (colNumber === colTotalIdx) {
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        } else if (colNumber === colTotBonusIdx) {
            cell.numFmt = '"Rp "#,##0';
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
        }
    });

    applyLembarPengesahan(sheet, {
        maxCols,
        leftStartCol: 2,
        leftEndCol: Math.min(5, colDayEnd),
        rightColsWidth: 4,
        unitSppg,
        petugas,
        user,
        tanggal: endDate || startDate || new Date(),
    });

    const actualStartStr = startDate || (finalDateList[0]?.dateStr) || 'tanggal';
    const actualEndStr = endDate || (finalDateList[finalDateList.length - 1]?.dateStr) || actualStartStr;
    const sheetNameStart = formatDateToSheetName(actualStartStr);
    const sheetNameEnd = formatDateToSheetName(actualEndStr);
    const filename = (actualDays === 1 || sheetNameStart === sheetNameEnd)
        ? `Rekap Kehadiran & Bonus Petugas Periode ${sheetNameStart}.xlsx`
        : `Rekap Kehadiran & Bonus Petugas Periode ${sheetNameStart} s.d. ${sheetNameEnd}.xlsx`;

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

/**
 * Helper Format Jabatan Standar (Sinkronisasi Multi-Jabatan)
 */
export function formatJabatanStandard(str) {
    if (!str || str === '-') return '-';
    const normalized = String(str)
        .replace(/\(a\.k\.a\.?\s*([^)]+)\)/gi, ", $1")
        .replace(/\ba\.k\.a\.?\s+/gi, ", ")
        .replace(/\((Koordinator[^)]*)\)/gi, ", $1")
        .replace(/\bKoordinator\s*[12]\b/gi, "Koordinator");
    const parts = normalized.split(/[,&/]/).map(s => s.trim().replace(/^[\s()]+|[\s()]+$/g, "")).filter(Boolean);
    return parts.length ? parts.join(", ") : '-';
}

/**
 * Helper format rupiah & ribuan
 */
export function formatRupiah(val) {
    if (val === null || val === undefined || isNaN(val)) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val);
}

export function formatRibuan(num) {
    if (num === null || num === undefined || isNaN(num) || num === '') return '0';
    return new Intl.NumberFormat('id-ID').format(num);
}

/**
 * Helper konversi angka ke terbilang bahasa Indonesia
 */
export function terbilang(n) {
    n = Math.floor(Math.abs(Number(n) || 0));
    if (n === 0) return 'Nol Rupiah';
    const satuan = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
    function toWords(num) {
        if (num < 12) return satuan[num];
        if (num < 20) return toWords(num - 10) + ' Belas';
        if (num < 100) return toWords(Math.floor(num / 10)) + ' Puluh ' + toWords(num % 10);
        if (num < 200) return 'Seratus ' + toWords(num - 100);
        if (num < 1000) return toWords(Math.floor(num / 100)) + ' Ratus ' + toWords(num % 100);
        if (num < 2000) return 'Seribu ' + toWords(num - 1000);
        if (num < 1000000) return toWords(Math.floor(num / 1000)) + ' Ribu ' + toWords(num % 1000);
        if (num < 1000000000) return toWords(Math.floor(num / 1000000)) + ' Juta ' + toWords(num % 1000000);
        if (num < 1000000000000) return toWords(Math.floor(num / 1000000000)) + ' Miliar ' + toWords(num % 1000000000);
        return toWords(Math.floor(num / 1000000000000)) + ' Triliun ' + toWords(num % 1000000000000);
    }
    const res = toWords(n).replace(/\s+/g, ' ').trim();
    return res + ' Rupiah';
}

/**
 * ─────────────────────────────────────────────────────────────────────────────
 * EXPORT SLIP GAJI PETUGAS SPPG (.PDF)
 * Menghasilkan dokumen PDF berisi slip per personil (1 slip per lembar A4 portrait)
 * ─────────────────────────────────────────────────────────────────────────────
 */
export async function downloadSlipGajiPdf({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    dateList = [],
    startDate = '',
    endDate = '',
    unitSppg = null,
    periode = null,
    user = null,
    allPetugas = null,
}) {
    if (!petugas || petugas.length === 0) {
        throw new Error('Tidak ada data petugas untuk dicetak slip gaji.');
    }

    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Slip Gaji Petugas PDF");
    if (!confirmed) return false;

    const kopConfig = getActiveKopConfig(unitSppg);
    const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(kopConfig, "Slip Gaji Petugas PDF"));
    const signerSource = (allPetugas && allPetugas.length > 0) ? allPetugas : petugas;
    const penandatangan = getPenandatanganSppg(signerSource, user);

    const doc = new jsPDF({
        orientation: 'portrait',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    const activeList = petugas.filter(p => p.status === 'Aktif');
    const targetList = activeList.length > 0 ? activeList : petugas;

    const pengawasKeuPetugas = (signerSource || []).find(pt => {
        const j = (pt.jabatan || '').toLowerCase();
        return j === 'pengawas keuangan' || j.includes('pengawas keuangan');
    });
    const namaPengawas = pengawasKeuPetugas?.nama || penandatangan?.pengawas?.nama || '';
    const tglCetak = formatTanggalIndo(new Date());
    const kotaStr = kopConfig?.kabupaten || unitSppg?.kabupaten || unitSppg?.kecamatan || 'SPPG';

    const formatRpCompact = (val) => `Rp${Math.round(Number(val) || 0).toLocaleString('id-ID')}`;

    targetList.forEach((p, idx) => {
        if (idx > 0) {
            doc.addPage();
        }

        // Hitung statistik kehadiran personil
        const personAtt = presensiMap[p.id] || {};
        let hadir = 0;
        let setengahHari = 0;
        let libur = 0;
        let izin = 0;
        let sakit = 0;
        let tk = 0;
        let totalGaji = 0;

        const defaultRate = Number(p.gaji_harian_bgn) || 0;
        const rateBreakdownMap = new Map();

        dateList.forEach(dt => {
            const st = personAtt[dt.dateStr] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyGaji = (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null)
                ? Number(snap.gaji_harian_bgn)
                : defaultRate;

            if (st === 'H') {
                hadir++;
                totalGaji += dailyGaji * 1.0;
                rateBreakdownMap.set(dailyGaji, (rateBreakdownMap.get(dailyGaji) || 0) + 1.0);
            } else if (st === 'H2' || st === '½') {
                setengahHari++;
                totalGaji += dailyGaji * 0.5;
                rateBreakdownMap.set(dailyGaji, (rateBreakdownMap.get(dailyGaji) || 0) + 0.5);
            } else if (st === 'L') {
                libur++;
            } else if (st === 'I') {
                izin++;
            } else if (st === 'S') {
                sakit++;
            } else if (st === 'TK') {
                tk++;
            }
        });

        const rateEntries = Array.from(rateBreakdownMap.entries()).sort((a, b) => a[0] - b[0]);
        const hasMixedRates = rateEntries.length > 1;

        const mandays = hadir + (setengahHari * 0.5);
        const honorMandays = Math.round(totalGaji);
        const bpjsTk = Number(p.iuran_bpjs_tk) || 16800;
        const jumlahKotor = honorMandays;
        const jumlahPotongan = 0;
        const penghasilanBersih = Math.max(0, jumlahKotor - jumlahPotongan);

        const rangeText = (startDate && endDate && startDate !== endDate)
            ? `Periode ${formatTanggalIndo(startDate)} s.d. ${formatTanggalIndo(endDate)}`
            : `Tanggal ${formatTanggalIndo(startDate || endDate)}`;

        // 0. Kop Surat SPPG (Logo Kiri & Kanan + Instansi + Alamat + Garis Pembatas)
        try {
            if (kopLogos?.kiri?.dataUrl) {
                doc.addImage(kopLogos.kiri.dataUrl, kopLogos.kiri.format || 'PNG', 16, 11, 17, 17, 'kop_kiri', 'FAST');
            }
        } catch (e) {}

        try {
            if (kopLogos?.kanan?.dataUrl) {
                doc.addImage(kopLogos.kanan.dataUrl, kopLogos.kanan.format || 'PNG', 177, 11, 17, 17, 'kop_kanan', 'FAST');
            }
        } catch (e) {}

        doc.setFont('times', 'bold');
        doc.setFontSize(10.5);
        doc.setTextColor(0, 0, 0);
        doc.text((kopConfig?.nama_instansi_1 || unitSppg?.nama || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase(), 105, 15, { align: 'center' });

        const instansi2 = (kopConfig?.nama_instansi_2 || unitSppg?.nama_yayasan || '').toUpperCase();
        if (instansi2) {
            doc.setFontSize(9);
            doc.setTextColor(0, 0, 0);
            doc.text(instansi2, 105, 19.5, { align: 'center' });
        }

        const alamatKop = kopConfig?.alamat_lengkap || unitSppg?.alamat_lengkap || '';
        if (alamatKop) {
            doc.setFont('times', 'normal');
            doc.setFontSize(7);
            doc.setTextColor(0, 0, 0);
            doc.text(alamatKop, 105, 23.5, { align: 'center' });
        }

        const emailKop = kopConfig?.email || unitSppg?.email || '';
        if (emailKop) {
            doc.setFont('times', 'italic');
            doc.setFontSize(7);
            doc.setTextColor(0, 0, 0);
            doc.text(`E-mail: ${emailKop}`, 105, 27, { align: 'center' });
        }

        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(0.5);
        doc.line(16, 30, 194, 30);
        doc.setLineWidth(0.2);
        doc.line(16, 30.7, 194, 30.7);

        // 1. Judul Minimalis (Sesuai Referensi)
        doc.setFont('times', 'bold');
        doc.setFontSize(12.5);
        doc.setTextColor(0, 0, 0);
        doc.text('SLIP GAJI PETUGAS', 105, 39, { align: 'center' });

        doc.setFontSize(9.5);
        doc.setTextColor(0, 0, 0);
        doc.text((unitSppg?.nama || 'SPPG').toUpperCase(), 105, 44.5, { align: 'center' });

        doc.setFontSize(9.5);
        doc.setTextColor(0, 0, 0);
        doc.text(rangeText, 105, 50, { align: 'center' });

        // 2. Box Identitas 2 Kolom
        const metaTop = 56;
        const metaHeight = 22;
        doc.setDrawColor(203, 213, 225);
        doc.setLineWidth(0.3);
        doc.rect(16, metaTop, 178, metaHeight);

        doc.setFontSize(8.5);
        // Kolom Kiri
        doc.setFont('times', 'normal');
        doc.setTextColor(71, 85, 105);
        doc.text('Nama', 20, metaTop + 6);
        doc.text(':', 44, metaTop + 6);
        doc.setFont('times', 'bold');
        doc.setTextColor(15, 23, 42);
        doc.text(p.nama || '-', 47, metaTop + 6);

        doc.setFont('times', 'normal');
        doc.setTextColor(71, 85, 105);
        doc.text('NIK', 20, metaTop + 12);
        doc.text(':', 44, metaTop + 12);
        doc.setTextColor(15, 23, 42);
        doc.text(p.nik || '-', 47, metaTop + 12);

        doc.setTextColor(71, 85, 105);
        doc.text('Jabatan', 20, metaTop + 18);
        doc.text(':', 44, metaTop + 18);
        doc.setTextColor(15, 23, 42);
        doc.text(p.jabatan || '-', 47, metaTop + 18);

        // Kolom Kanan
        doc.setTextColor(71, 85, 105);
        doc.text('Bank', 118, metaTop + 6);
        doc.text(':', 142, metaTop + 6);
        doc.setTextColor(15, 23, 42);
        doc.text(p.jenis_bank || p.nama_bank || '-', 145, metaTop + 6);

        doc.setTextColor(71, 85, 105);
        doc.text('No Rekening', 118, metaTop + 12);
        doc.text(':', 142, metaTop + 12);
        doc.setTextColor(15, 23, 42);
        doc.text(p.nomor_rekening || '-', 145, metaTop + 12);

        doc.setTextColor(71, 85, 105);
        doc.text('Mandays', 118, metaTop + 18);
        doc.text(':', 142, metaTop + 18);
        doc.setTextColor(15, 23, 42);
        doc.text(`${mandays} Hari (H:${hadir}, 1/2:${setengahHari}, I:${izin}, S:${sakit}, TK:${tk})`, 145, metaTop + 18);

        let curY = metaTop + metaHeight + 7;

        // Helper Bar Tabel Bersih (Sesuai Referensi)
        const drawSectionHeader = (title) => {
            doc.setFillColor(226, 232, 240);
            doc.rect(16, curY, 178, 7, 'F');
            doc.setFont('times', 'bold');
            doc.setFontSize(8.5);
            doc.setTextColor(15, 23, 42);
            doc.text(title, 19, curY + 4.8);
            curY += 7;
        };

        const drawItemRow = (label, valueStr, isBold = false) => {
            doc.setDrawColor(226, 232, 240);
            doc.setLineWidth(0.2);
            doc.line(16, curY + 7, 194, curY + 7);
            doc.setFont('times', isBold ? 'bold' : 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(15, 23, 42);
            doc.text(label, 19, curY + 4.8);
            doc.text(valueStr, 191, curY + 4.8, { align: 'right' });
            curY += 7;
        };

        // 3. A. PENGHASILAN
        drawSectionHeader('A. PENGHASILAN');
        let itemNo = 1;
        if (rateEntries.length > 1) {
            rateEntries.forEach(([rateVal, mdVal]) => {
                drawItemRow(
                    `${itemNo}. Honorarium Harian BGN (${mdVal} Mandays x ${formatRpCompact(rateVal)})*`,
                    formatRpCompact(Math.round(mdVal * rateVal))
                );
                itemNo++;
            });
        } else {
            const singleRate = rateEntries.length === 1 ? rateEntries[0][0] : defaultRate;
            drawItemRow(`${itemNo}. Honorarium Harian BGN (${mandays} Mandays x ${formatRpCompact(singleRate)})`, formatRpCompact(honorMandays));
            itemNo++;
        }
        drawItemRow(`${itemNo}. Iuran BPJS Ketenagakerjaan`, `${formatRpCompact(bpjsTk)} (Sudah Dibayarkan)`);
        drawItemRow('Jumlah Kotor', formatRpCompact(jumlahKotor), true);

        curY += 5;

        // 4. B. POTONGAN
        drawSectionHeader('B. POTONGAN');
        drawItemRow('1. Potongan Lainnya', formatRpCompact(0));
        drawItemRow('Jumlah Potongan', formatRpCompact(jumlahPotongan), true);

        curY += 6;

        // 5. C. PENGHASILAN BERSIH (Dark Slate Bar)
        doc.setFillColor(30, 41, 59);
        doc.rect(16, curY, 178, 8, 'F');
        doc.setFont('times', 'bold');
        doc.setFontSize(9.5);
        doc.setTextColor(255, 255, 255);
        doc.text('C. PENGHASILAN BERSIH', 19, curY + 5.4);
        doc.text(formatRpCompact(penghasilanBersih), 191, curY + 5.4, { align: 'right' });

        curY += hasMixedRates ? 12 : 15;

        if (hasMixedRates) {
            doc.setFont('times', 'italic');
            doc.setFontSize(7.5);
            doc.setTextColor(100, 116, 139);
            doc.text('* Tarif harian bervariasi sesuai riwayat penyesuaian tarif per tanggal kehadiran.', 16, curY - 4);
        }

        // 6. Kalimat Penutup
        doc.setFont('times', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(30, 41, 59);
        doc.text('Demikian keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.', 16, curY);

        curY += 16;

        // 7. Tanda Tangan Tunggal (Hanya Pengawas Keuangan di Kanan Bawah)
        const sigX = 162;
        doc.setFont('times', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(30, 41, 59);
        doc.text(`${kotaStr}, ${tglCetak}`, sigX, curY, { align: 'center' });
        doc.text('Pengawas Keuangan,', sigX, curY + 5, { align: 'center' });

        doc.setFont('times', 'bold');
        doc.setFontSize(8.5);
        doc.setTextColor(15, 23, 42);
        doc.text(namaPengawas || '( .................................... )', sigX, curY + 26, { align: 'center' });

        // Footer dengan timestamp cetak
        const tglWaktuCetak = formatTanggalWaktuIndo(new Date());
        doc.setFont('times', 'italic');
        doc.setFontSize(6.5);
        doc.setTextColor(148, 163, 184);
        doc.text(`Sistem Informasi SPPG (SIPEGE) • Dicetak pada ${tglWaktuCetak} • Halaman ${idx + 1} dari ${targetList.length}`, 105, 284, { align: 'center' });
    });

    const sheetNameStart = formatDateToSheetName(startDate || (dateList && dateList[0]?.dateStr));
    const sheetNameEnd = formatDateToSheetName(endDate || (dateList && dateList[dateList.length - 1]?.dateStr) || startDate);
    const filename = sheetNameStart === sheetNameEnd
        ? `Slip Gaji Petugas ${sheetNameStart}.pdf`
        : `Slip Gaji Petugas ${sheetNameStart} s.d. ${sheetNameEnd}.pdf`;
    doc.save(filename);
}

/**
 * Helper internal header Kop Surat PDF (Landscape A4: 297mm lebar)
 */
function applyPdfKopLandscape(doc, kopConfig, kopLogos, unitSppg) {
    try {
        if (kopLogos?.kiri?.dataUrl) {
            doc.addImage(kopLogos.kiri.dataUrl, kopLogos.kiri.format || 'PNG', 14, 10, 16, 16, 'kop_kiri', 'FAST');
        }
    } catch (e) {}
    try {
        if (kopLogos?.kanan?.dataUrl) {
            doc.addImage(kopLogos.kanan.dataUrl, kopLogos.kanan.format || 'PNG', 267, 10, 16, 16, 'kop_kanan', 'FAST');
        }
    } catch (e) {}

    doc.setFont('times', 'bold');
    doc.setFontSize(11);
    doc.setTextColor(0, 0, 0);
    doc.text((kopConfig?.nama_instansi_1 || unitSppg?.nama || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase(), 148.5, 14, { align: 'center' });

    const instansi2 = (kopConfig?.nama_instansi_2 || unitSppg?.nama_yayasan || '').toUpperCase();
    if (instansi2) {
        doc.setFontSize(9.5);
        doc.setTextColor(0, 0, 0);
        doc.text(instansi2, 148.5, 18.5, { align: 'center' });
    }

    const alamat = kopConfig?.alamat_lengkap || unitSppg?.alamat_lengkap || '';
    if (alamat) {
        doc.setFont('times', 'normal');
        doc.setFontSize(7.5);
        doc.setTextColor(0, 0, 0);
        doc.text(alamat, 148.5, 22.5, { align: 'center' });
    }

    const email = kopConfig?.email || unitSppg?.email || '';
    if (email) {
        doc.setFont('times', 'italic');
        doc.setFontSize(7.5);
        doc.setTextColor(0, 0, 0);
        doc.text(`E-mail: ${email}`, 148.5, 26, { align: 'center' });
    }

    doc.setDrawColor(0, 0, 0);
    doc.setLineWidth(0.5);
    doc.line(14, 28.5, 283, 28.5);
    doc.setLineWidth(0.2);
    doc.line(14, 29.2, 283, 29.2);
}

/**
 * Helper tanda tangan 2 pihak di PDF Landscape
 */
function applyPdfSignatureLandscape(doc, startY, penandatangan, kopConfig, unitSppg) {
    let y = startY;
    if (y > 165) {
        doc.addPage();
        y = 20;
    }

    const kotaStr = kopConfig?.kabupaten || unitSppg?.kabupaten || unitSppg?.kecamatan || 'SPPG';
    const tglCetak = formatTanggalIndo(new Date());

    doc.setFont('times', 'normal');
    doc.setFontSize(8.5);
    doc.setTextColor(30, 41, 59);

    doc.text('Mengetahui,', 58, y + 4, { align: 'center' });
    doc.text(penandatangan?.kepala?.jabatan || 'Kepala SPPG', 58, y + 8.5, { align: 'center' });

    doc.text(`${kotaStr}, ${tglCetak}`, 235, y, { align: 'center' });
    doc.text(penandatangan?.pengawas?.jabatan || 'Pengawas Keuangan', 235, y + 8.5, { align: 'center' });

    doc.setFont('times', 'bold');
    doc.setTextColor(15, 23, 42);
    doc.text(penandatangan?.kepala?.ttdText || '( .................................... )', 58, y + 32, { align: 'center' });
    doc.text(penandatangan?.pengawas?.ttdText || '( .................................... )', 235, y + 32, { align: 'center' });
}

/**
 * Export Rekap Harian PDF (Dipisah dengan halaman baru untuk setiap tanggal dalam rentang)
 */
export async function downloadRekapHarianPdf({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    kehadiranMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    user = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Harian Petugas PDF");
    if (!confirmed) return false;

    const finalPresensiMap = (presensiMap && Object.keys(presensiMap).length > 0) ? presensiMap : (kehadiranMap || {});
    const kopConfig = getActiveKopConfig(unitSppg);
    const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(kopConfig, "Rekap Harian Petugas PDF"));
    const penandatangan = getPenandatanganSppg(petugas, user);

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 1);

    const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    const dayNameMap = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Berjalan');

    finalDateList.forEach((dt, pageIdx) => {
        if (pageIdx > 0) {
            doc.addPage();
        }

        applyPdfKopLandscape(doc, kopConfig, kopLogos, unitSppg);

        let dayName = dt.dayName || '';
        if (!dayName && dt.dateStr) {
            try {
                const curD = new Date(dt.dateStr + 'T00:00:00');
                dayName = dayNameMap[curD.getDay()] || '';
            } catch {}
        }

        doc.setFont('times', 'bold');
        doc.setFontSize(11);
        doc.setTextColor(0, 0, 0);
        doc.text('REKAP KEHADIRAN & GAJI PETUGAS HARIAN', 148.5, 36, { align: 'center' });

        doc.setFontSize(9.5);
        doc.setTextColor(0, 0, 0);
        doc.text((unitSppg?.nama || 'SPPG').toUpperCase(), 148.5, 41, { align: 'center' });

        doc.setFont('times', 'italic');
        doc.setFontSize(8.5);
        doc.setTextColor(0, 0, 0);
        doc.text(
            `Hari & Tanggal: ${dayName ? dayName + ', ' : ''}${formatTanggalIndo(dt.dateStr)} | ${periodeNama}`,
            148.5,
            45.5,
            { align: 'center' }
        );

        let countH = 0, countH2 = 0, countI = 0, countS = 0, countTK = 0, countL = 0;
        let sumGajiBgn = 0, sumBpjsTk = 0, sumTotal = 0;

        const bodyRows = petugas.map((p, idx) => {
            const st = finalPresensiMap[p.id]?.[dt.dateStr] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyGaji = (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null)
                ? Number(snap.gaji_harian_bgn)
                : (Number(p.gaji_harian_bgn) || 0);
            const bpjsTk = 0;

            let mandays = 0;
            let statusLabel = 'Belum Diisi';
            if (st === 'H') { mandays = 1; statusLabel = 'Hadir Penuh'; countH++; }
            else if (st === 'H2' || st === '½') { mandays = 0.5; statusLabel = 'Hadir 1/2 Hari'; countH2++; }
            else if (st === 'I') { statusLabel = 'Izin'; countI++; }
            else if (st === 'S') { statusLabel = 'Sakit'; countS++; }
            else if (st === 'TK') { statusLabel = 'Alpa / TK'; countTK++; }
            else if (st === 'L') { statusLabel = 'Libur'; countL++; }

            const hakGaji = Math.round(dailyGaji * mandays);
            const totalHak = hakGaji + bpjsTk;
            sumGajiBgn += hakGaji;
            sumBpjsTk += bpjsTk;
            sumTotal += totalHak;

            const noRek = p.nomor_rekening ? `${p.jenis_bank || p.nama_bank || 'BNI'} ${p.nomor_rekening}` : '-';
            const personIdx = idx + 1;
            const isOdd = personIdx % 2 === 1;
            const ttdCell = mandays > 0
                ? {
                    content: `${personIdx}.`,
                    styles: {
                        halign: 'left',
                        cellPadding: { top: 1.4, bottom: 1.4, right: 1.4, left: isOdd ? 2 : 16 },
                    },
                }
                : { content: '-', styles: { halign: 'center' } };

            return [
                String(personIdx),
                p.nik || '-',
                p.nama || '-',
                p.jabatan || '-',
                statusLabel,
                formatRupiah(hakGaji),
                noRek,
                formatRupiah(totalHak),
                ttdCell,
            ];
        });

        autoTable(doc, {
            startY: 50,
            margin: { left: 14, right: 14 },
            tableWidth: 269,
            theme: 'grid',
            showFoot: 'lastPage',
            head: [['No', 'NIK', 'Nama Petugas', 'Jabatan / Divisi', 'Status Presensi', 'Hak Honor BGN', 'Rekening', 'Total Diterima', 'Tanda Tangan']],
            body: bodyRows,
            foot: [[
                { content: 'TOTAL PEMBAYARAN HARIAN', colSpan: 5, styles: { halign: 'center', fontStyle: 'bold' } },
                { content: formatRupiah(sumGajiBgn), styles: { halign: 'right', fontStyle: 'bold' } },
                { content: '', styles: { halign: 'center' } },
                { content: formatRupiah(sumTotal), styles: { halign: 'right', fontStyle: 'bold' } },
                { content: '', styles: { halign: 'center' } },
            ]],
            styles: { font: 'times', fontSize: 7.2, cellPadding: 1.4, fillColor: [255, 255, 255], textColor: [0, 0, 0], lineColor: [0, 0, 0], lineWidth: 0.2, valign: 'middle' },
            headStyles: { fillColor: [241, 245, 249], textColor: [0, 0, 0], fontStyle: 'bold', halign: 'center', lineColor: [0, 0, 0], lineWidth: 0.2 },
            footStyles: { fillColor: [241, 245, 249], textColor: [0, 0, 0], fontStyle: 'bold', lineColor: [0, 0, 0], lineWidth: 0.2 },
            columnStyles: {
                0: { halign: 'center', cellWidth: 9 },
                1: { halign: 'center', cellWidth: 30 },
                2: { cellWidth: 48, fontStyle: 'bold' },
                3: { cellWidth: 36 },
                4: { halign: 'center', cellWidth: 26 },
                5: { halign: 'right', cellWidth: 28 },
                6: { halign: 'center', cellWidth: 33 },
                7: { halign: 'right', cellWidth: 28, fontStyle: 'bold' },
                8: { halign: 'left', cellWidth: 31 },
            },
        });

        const afterY = (doc.lastAutoTable?.finalY || 120) + 6;
        const totalMd = countH + (countH2 * 0.5);
        doc.setFont('times', 'bold');
        doc.setFontSize(8);
        doc.setTextColor(15, 23, 42);
        doc.text(
            `Ringkasan: Hadir Penuh (${countH}) | Hadir 1/2 Hari (${countH2}) | Izin (${countI}) | Sakit (${countS}) | TK (${countTK}) | Libur (${countL}) | Total Mandays: ${totalMd}`,
            14,
            afterY
        );

        applyPdfSignatureLandscape(doc, afterY + 11, penandatangan, kopConfig, unitSppg);
    });

    const startStr = finalDateList[0]?.dateStr || 'tanggal';
    const endStr = finalDateList[finalDateList.length - 1]?.dateStr || startStr;
    const sheetNameStart = formatDateToSheetName(startStr);
    const sheetNameEnd = formatDateToSheetName(endStr);
    const filename = (finalDateList.length === 1 || sheetNameStart === sheetNameEnd)
        ? `Rekap Kehadiran & Gaji Petugas Harian ${sheetNameStart}.pdf`
        : `Rekap Kehadiran & Gaji Petugas Harian ${sheetNameStart} s.d. ${sheetNameEnd}.pdf`;
    doc.save(filename);
}

/**
 * Export Rekap Periode PDF (Matriks Kehadiran & Gaji sesuai rentang aktif)
 */
export async function downloadRekapPeriodePdf({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    kehadiranMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    modeHariKerja = 28,
    user = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Periode Petugas PDF");
    if (!confirmed) return false;

    const finalPresensiMap = (presensiMap && Object.keys(presensiMap).length > 0) ? presensiMap : (kehadiranMap || {});
    const kopConfig = getActiveKopConfig(unitSppg);
    const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(kopConfig, "Rekap Periode Petugas PDF"));
    const penandatangan = getPenandatanganSppg(petugas, user);

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, Number(modeHariKerja) || 14);

    const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    applyPdfKopLandscape(doc, kopConfig, kopLogos, unitSppg);

    const actualStartStr = startDate || finalDateList[0]?.dateStr || '';
    const actualEndStr = endDate || finalDateList[finalDateList.length - 1]?.dateStr || actualStartStr;
    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : `${finalDateList.length} Hari`);

    doc.setFont('times', 'bold');
    doc.setFontSize(11);
    doc.setTextColor(0, 0, 0);
    doc.text('REKAP KEHADIRAN & GAJI PETUGAS PER PERIODE', 148.5, 36, { align: 'center' });

    doc.setFontSize(9.5);
    doc.setTextColor(0, 0, 0);
    doc.text((unitSppg?.nama || 'SPPG').toUpperCase(), 148.5, 41, { align: 'center' });

    doc.setFont('times', 'italic');
    doc.setFontSize(8.5);
    doc.setTextColor(0, 0, 0);
    doc.text(
        `Rentang: ${formatTanggalIndo(actualStartStr)} s.d. ${formatTanggalIndo(actualEndStr)} (${periodeNama})`,
        148.5,
        45.5,
        { align: 'center' }
    );

    const dateHeaders = finalDateList.map(dt => {
        if (dt.dateStr && dt.dateStr.length >= 10) {
            return `${dt.dateStr.slice(8, 10)}/${dt.dateStr.slice(5, 7)}`;
        }
        return dt.dayNum || '';
    });
    const headRow1 = [
        { content: 'No', rowSpan: 2, styles: { valign: 'middle', halign: 'center' } },
        { content: 'Nama Petugas', rowSpan: 2, styles: { valign: 'middle', halign: 'center' } },
        { content: 'Jabatan', rowSpan: 2, styles: { valign: 'middle', halign: 'center' } },
        { content: 'Tanggal', colSpan: finalDateList.length, styles: { halign: 'center' } },
        { content: 'Kehadiran', colSpan: 6, styles: { halign: 'center' } },
        { content: 'Total Gaji', rowSpan: 2, styles: { valign: 'middle', halign: 'center' } },
    ];
    const headRow2 = [...dateHeaders, 'H', '½', 'I', 'S', 'TK', 'Total'];

    let grandMandays = 0;
    let grandGaji = 0;

    const bodyRows = petugas.map((p, idx) => {
        const personAtt = finalPresensiMap[p.id] || {};
        const defaultRate = Number(p.gaji_harian_bgn) || 0;
        let cH = 0, cH2 = 0, cI = 0, cS = 0, cTK = 0, totalGaji = 0;

        const dayCells = finalDateList.map(dt => {
            const st = personAtt[dt.dateStr] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyGaji = (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null)
                ? Number(snap.gaji_harian_bgn)
                : defaultRate;

            if (st === 'H') { cH++; totalGaji += dailyGaji; return 'H'; }
            if (st === 'H2' || st === '½') { cH2++; totalGaji += dailyGaji * 0.5; return '½'; }
            if (st === 'I') { cI++; return 'I'; }
            if (st === 'S') { cS++; return 'S'; }
            if (st === 'TK') { cTK++; return 'TK'; }
            if (st === 'L') { return 'L'; }
            return '-';
        });

        const md = cH + (cH2 * 0.5);
        const roundedGaji = Math.round(totalGaji);
        grandMandays += md;
        grandGaji += roundedGaji;

        return [
            String(idx + 1),
            p.nama || '-',
            p.jabatan || '-',
            ...dayCells,
            String(cH),
            String(cH2),
            String(cI),
            String(cS),
            String(cTK),
            String(md),
            formatRupiah(roundedGaji),
        ];
    });

    const totalColSpan = 3 + finalDateList.length + 5;
    const usableWidth = 269;
    const statW = 6.5;
    const mdW = 8.5;
    const honorW = 24;
    const noW = 7;
    const dateColWidth = finalDateList.length > 20 ? 5.2 : (finalDateList.length > 10 ? 8.2 : 11);
    const fixedSum = noW + (finalDateList.length * dateColWidth) + (statW * 5) + mdW + honorW;
    const remainW = Math.max(46, usableWidth - fixedSum);
    const namaW = Math.round(remainW * 0.58 * 10) / 10;
    const jabW = Math.round((remainW - namaW) * 10) / 10;

    const columnStyles = {
        0: { halign: 'center', cellWidth: noW },
        1: { cellWidth: namaW, fontStyle: 'bold' },
        2: { cellWidth: jabW },
    };
    for (let i = 0; i < finalDateList.length; i++) {
        columnStyles[3 + i] = { halign: 'center', cellWidth: dateColWidth };
    }
    const statStart = 3 + finalDateList.length;
    columnStyles[statStart] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 1] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 2] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 3] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 4] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 5] = { halign: 'center', cellWidth: mdW, fontStyle: 'bold' };
    columnStyles[statStart + 6] = { halign: 'right', cellWidth: honorW, fontStyle: 'bold' };

    autoTable(doc, {
        startY: 50,
        margin: { left: 14, right: 14 },
        tableWidth: usableWidth,
        theme: 'grid',
        showFoot: 'lastPage',
        head: [headRow1, headRow2],
        body: bodyRows,
        foot: [[
            { content: 'TOTAL KESELURUHAN', colSpan: totalColSpan, styles: { halign: 'right', fontStyle: 'bold' } },
            { content: String(grandMandays), styles: { halign: 'center', fontStyle: 'bold' } },
            { content: formatRupiah(grandGaji), styles: { halign: 'right', fontStyle: 'bold' } },
        ]],
        styles: {
            font: 'times',
            fontSize: finalDateList.length > 20 ? 5.8 : 6.8,
            cellPadding: 1.2,
            fillColor: [255, 255, 255],
            textColor: [0, 0, 0],
            lineColor: [0, 0, 0],
            lineWidth: 0.2,
            valign: 'middle',
        },
        headStyles: { fillColor: [241, 245, 249], textColor: [0, 0, 0], fontStyle: 'bold', halign: 'center', lineColor: [0, 0, 0], lineWidth: 0.2 },
        footStyles: { fillColor: [241, 245, 249], textColor: [0, 0, 0], fontStyle: 'bold', lineColor: [0, 0, 0], lineWidth: 0.2 },
        columnStyles,
    });

    const afterY = (doc.lastAutoTable?.finalY || 120) + 11;
    applyPdfSignatureLandscape(doc, afterY, penandatangan, kopConfig, unitSppg);

    const sheetNameStart = formatDateToSheetName(actualStartStr);
    const sheetNameEnd = formatDateToSheetName(actualEndStr);
    const filename = sheetNameStart === sheetNameEnd
        ? `Rekap Kehadiran & Gaji Petugas Periode ${sheetNameStart}.pdf`
        : `Rekap Kehadiran & Gaji Petugas Periode ${sheetNameStart} s.d. ${sheetNameEnd}.pdf`;
    doc.save(filename);
}

/**
 * ─────────────────────────────────────────────────────────────────────────────
 * EXPORT SLIP BONUS MITRA PETUGAS SPPG (.PDF)
 * Menghasilkan dokumen PDF berisi slip bonus per personil (1 slip per lembar A4 portrait)
 * ─────────────────────────────────────────────────────────────────────────────
 */
export async function downloadSlipBonusPdf({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    dateList = [],
    startDate = '',
    endDate = '',
    unitSppg = null,
    periode = null,
    user = null,
    allPetugas = null,
}) {
    if (!petugas || petugas.length === 0) {
        throw new Error('Tidak ada data petugas untuk dicetak slip bonus.');
    }

    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Slip Bonus Petugas PDF");
    if (!confirmed) return false;

    const kopConfig = getActiveKopConfig(unitSppg);
    const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(kopConfig, "Slip Bonus Petugas PDF"));
    const signerSource = (allPetugas && allPetugas.length > 0) ? allPetugas : petugas;
    const penandatangan = getPenandatanganSppg(signerSource, user);

    const doc = new jsPDF({
        orientation: 'portrait',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    const activeList = petugas.filter(p => p.status === 'Aktif');
    const targetList = activeList.length > 0 ? activeList : petugas;

    const pengawasKeuPetugas = (signerSource || []).find(pt => {
        const j = (pt.jabatan || '').toLowerCase();
        return j === 'pengawas keuangan' || j.includes('pengawas keuangan');
    });
    const namaPengawas = pengawasKeuPetugas?.nama || penandatangan?.pengawas?.nama || '';
    const tglCetak = formatTanggalIndo(new Date());
    const kotaStr = kopConfig?.kabupaten || unitSppg?.kabupaten || unitSppg?.kecamatan || 'SPPG';
    const formatRpCompact = (val) => `Rp${Math.round(Number(val) || 0).toLocaleString('id-ID')}`;

    targetList.forEach((p, idx) => {
        if (idx > 0) {
            doc.addPage();
        }

        const personAtt = presensiMap[p.id] || {};
        let hadir = 0;
        let setengahHari = 0;
        let libur = 0;
        let izin = 0;
        let sakit = 0;
        let tk = 0;
        let totalBonus = 0;

        const defaultBonus = Number(p.bonus_harian_mitra) || 0;
        const rateBreakdownMap = new Map();

        dateList.forEach(dt => {
            const st = personAtt[dt.dateStr] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyBonus = (snap && snap.bonus_harian_mitra !== undefined && snap.bonus_harian_mitra !== null)
                ? Number(snap.bonus_harian_mitra)
                : defaultBonus;

            if (st === 'H') {
                hadir++;
                totalBonus += dailyBonus * 1.0;
                rateBreakdownMap.set(dailyBonus, (rateBreakdownMap.get(dailyBonus) || 0) + 1.0);
            } else if (st === 'H2' || st === '½') {
                setengahHari++;
                totalBonus += dailyBonus * 0.5;
                rateBreakdownMap.set(dailyBonus, (rateBreakdownMap.get(dailyBonus) || 0) + 0.5);
            } else if (st === 'L') {
                libur++;
            } else if (st === 'I') {
                izin++;
            } else if (st === 'S') {
                sakit++;
            } else if (st === 'TK') {
                tk++;
            }
        });

        const rateEntries = Array.from(rateBreakdownMap.entries()).sort((a, b) => a[0] - b[0]);
        const hasMixedRates = rateEntries.length > 1;

        const mandays = hadir + (setengahHari * 0.5);
        const jumlahKotor = Math.round(totalBonus);
        const jumlahPotongan = 0;
        const penghasilanBersih = Math.max(0, jumlahKotor - jumlahPotongan);

        const rangeText = (startDate && endDate && startDate !== endDate)
            ? `Periode ${formatTanggalIndo(startDate)} s.d. ${formatTanggalIndo(endDate)}`
            : `Tanggal ${formatTanggalIndo(startDate || endDate)}`;

        // 0. Kop Surat SPPG
        try {
            if (kopLogos?.kiri?.dataUrl) {
                doc.addImage(kopLogos.kiri.dataUrl, kopLogos.kiri.format || 'PNG', 16, 11, 17, 17, 'kop_kiri', 'FAST');
            }
        } catch (e) {}

        try {
            if (kopLogos?.kanan?.dataUrl) {
                doc.addImage(kopLogos.kanan.dataUrl, kopLogos.kanan.format || 'PNG', 177, 11, 17, 17, 'kop_kanan', 'FAST');
            }
        } catch (e) {}

        doc.setFont('times', 'bold');
        doc.setFontSize(10.5);
        doc.setTextColor(0, 0, 0);
        doc.text((kopConfig?.nama_instansi_1 || unitSppg?.nama || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase(), 105, 15, { align: 'center' });

        const instansi2 = (kopConfig?.nama_instansi_2 || unitSppg?.nama_yayasan || '').toUpperCase();
        if (instansi2) {
            doc.setFontSize(9);
            doc.setTextColor(0, 0, 0);
            doc.text(instansi2, 105, 19.5, { align: 'center' });
        }

        const alamatKop = kopConfig?.alamat_lengkap || unitSppg?.alamat_lengkap || '';
        if (alamatKop) {
            doc.setFont('times', 'normal');
            doc.setFontSize(7);
            doc.setTextColor(0, 0, 0);
            doc.text(alamatKop, 105, 23.5, { align: 'center' });
        }

        const emailKop = kopConfig?.email || unitSppg?.email || '';
        if (emailKop) {
            doc.setFont('times', 'italic');
            doc.setFontSize(7);
            doc.setTextColor(0, 0, 0);
            doc.text(`E-mail: ${emailKop}`, 105, 27, { align: 'center' });
        }

        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(0.5);
        doc.line(16, 30, 194, 30);
        doc.setLineWidth(0.2);
        doc.line(16, 30.7, 194, 30.7);

        // 1. Judul
        doc.setFont('times', 'bold');
        doc.setFontSize(12.5);
        doc.setTextColor(0, 0, 0);
        doc.text('SLIP BONUS PETUGAS', 105, 39, { align: 'center' });

        doc.setFontSize(9.5);
        doc.setTextColor(0, 0, 0);
        doc.text((unitSppg?.nama || 'SPPG').toUpperCase(), 105, 44.5, { align: 'center' });

        doc.setFontSize(9.5);
        doc.setTextColor(0, 0, 0);
        doc.text(rangeText, 105, 50, { align: 'center' });

        // 2. Box Identitas 2 Kolom
        const metaTop = 56;
        const metaHeight = 22;
        doc.setDrawColor(203, 213, 225);
        doc.setLineWidth(0.3);
        doc.rect(16, metaTop, 178, metaHeight);

        doc.setFontSize(8.5);
        doc.setFont('times', 'normal');
        doc.setTextColor(71, 85, 105);
        doc.text('Nama', 20, metaTop + 6);
        doc.text(':', 44, metaTop + 6);
        doc.setFont('times', 'bold');
        doc.setTextColor(15, 23, 42);
        doc.text(p.nama || '-', 47, metaTop + 6);

        doc.setFont('times', 'normal');
        doc.setTextColor(71, 85, 105);
        doc.text('NIK', 20, metaTop + 12);
        doc.text(':', 44, metaTop + 12);
        doc.setTextColor(15, 23, 42);
        doc.text(p.nik || '-', 47, metaTop + 12);

        doc.setTextColor(71, 85, 105);
        doc.text('Jabatan', 20, metaTop + 18);
        doc.text(':', 44, metaTop + 18);
        doc.setTextColor(15, 23, 42);
        doc.text(p.jabatan || '-', 47, metaTop + 18);

        doc.setTextColor(71, 85, 105);
        doc.text('Bank', 118, metaTop + 6);
        doc.text(':', 142, metaTop + 6);
        doc.setTextColor(15, 23, 42);
        doc.text(p.jenis_bank || p.nama_bank || '-', 145, metaTop + 6);

        doc.setTextColor(71, 85, 105);
        doc.text('No Rekening', 118, metaTop + 12);
        doc.text(':', 142, metaTop + 12);
        doc.setTextColor(15, 23, 42);
        doc.text(p.nomor_rekening || '-', 145, metaTop + 12);

        doc.setTextColor(71, 85, 105);
        doc.text('Mandays', 118, metaTop + 18);
        doc.text(':', 142, metaTop + 18);
        doc.setTextColor(15, 23, 42);
        doc.text(`${mandays} Hari (H:${hadir}, 1/2:${setengahHari}, I:${izin}, S:${sakit}, TK:${tk})`, 145, metaTop + 18);

        let curY = metaTop + metaHeight + 7;

        const drawSectionHeader = (title) => {
            doc.setFillColor(226, 232, 240);
            doc.rect(16, curY, 178, 7, 'F');
            doc.setFont('times', 'bold');
            doc.setFontSize(8.5);
            doc.setTextColor(15, 23, 42);
            doc.text(title, 19, curY + 4.8);
            curY += 7;
        };

        const drawItemRow = (label, valueStr, isBold = false) => {
            doc.setDrawColor(226, 232, 240);
            doc.setLineWidth(0.2);
            doc.line(16, curY + 7, 194, curY + 7);
            doc.setFont('times', isBold ? 'bold' : 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(15, 23, 42);
            doc.text(label, 19, curY + 4.8);
            doc.text(valueStr, 191, curY + 4.8, { align: 'right' });
            curY += 7;
        };

        // 3. A. PENGHASILAN BONUS
        drawSectionHeader('A. PENGHASILAN BONUS');
        if (rateEntries.length > 1) {
            rateEntries.forEach(([rateVal, mdVal], rIdx) => {
                drawItemRow(
                    `${rIdx + 1}. Bonus Harian Mitra (${mdVal} Mandays x ${formatRpCompact(rateVal)})*`,
                    formatRpCompact(Math.round(mdVal * rateVal))
                );
            });
        } else {
            const singleRate = rateEntries.length === 1 ? rateEntries[0][0] : defaultBonus;
            drawItemRow(`1. Bonus Harian Mitra (${mandays} Mandays x ${formatRpCompact(singleRate)})`, formatRpCompact(jumlahKotor));
        }
        drawItemRow('Jumlah Kotor', formatRpCompact(jumlahKotor), true);

        curY += 5;

        // 4. B. POTONGAN
        drawSectionHeader('B. POTONGAN');
        drawItemRow('1. Potongan Lainnya', formatRpCompact(0));
        drawItemRow('Jumlah Potongan', formatRpCompact(jumlahPotongan), true);

        curY += 6;

        // 5. C. BONUS BERSIH
        doc.setFillColor(30, 41, 59);
        doc.rect(16, curY, 178, 8, 'F');
        doc.setFont('times', 'bold');
        doc.setFontSize(9.5);
        doc.setTextColor(255, 255, 255);
        doc.text('C. BONUS BERSIH', 19, curY + 5.4);
        doc.text(formatRpCompact(penghasilanBersih), 191, curY + 5.4, { align: 'right' });

        curY += hasMixedRates ? 12 : 15;

        if (hasMixedRates) {
            doc.setFont('times', 'italic');
            doc.setFontSize(7.5);
            doc.setTextColor(100, 116, 139);
            doc.text('* Tarif harian bervariasi sesuai riwayat penyesuaian tarif per tanggal kehadiran.', 16, curY - 4);
        }

        // 6. Kalimat Penutup
        doc.setFont('times', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(30, 41, 59);
        doc.text('Demikian keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.', 16, curY);

        curY += 16;

        // 7. Tanda Tangan Tunggal (Hanya Pengawas Keuangan)
        const sigX = 162;
        doc.setFont('times', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(30, 41, 59);
        doc.text(`${kotaStr}, ${tglCetak}`, sigX, curY, { align: 'center' });
        doc.text('Pengawas Keuangan,', sigX, curY + 5, { align: 'center' });

        doc.setFont('times', 'bold');
        doc.setFontSize(8.5);
        doc.setTextColor(15, 23, 42);
        doc.text(namaPengawas || '( .................................... )', sigX, curY + 26, { align: 'center' });

        // Footer dengan timestamp cetak
        const tglWaktuCetak = formatTanggalWaktuIndo(new Date());
        doc.setFont('times', 'italic');
        doc.setFontSize(6.5);
        doc.setTextColor(148, 163, 184);
        doc.text(`Sistem Informasi SPPG (SIPEGE) • Dicetak pada ${tglWaktuCetak} • Halaman ${idx + 1} dari ${targetList.length}`, 105, 284, { align: 'center' });
    });

    const sheetNameStart = formatDateToSheetName(startDate || (dateList && dateList[0]?.dateStr));
    const sheetNameEnd = formatDateToSheetName(endDate || (dateList && dateList[dateList.length - 1]?.dateStr) || startDate);
    const filename = sheetNameStart === sheetNameEnd
        ? `Slip Bonus Petugas ${sheetNameStart}.pdf`
        : `Slip Bonus Petugas ${sheetNameStart} s.d. ${sheetNameEnd}.pdf`;
    doc.save(filename);
}

/**
 * Export Rekap Bonus Harian PDF (Dipisah halaman baru per tanggal dalam rentang)
 */
export async function downloadRekapBonusHarianPdf({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    kehadiranMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    user = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Bonus Harian Petugas PDF");
    if (!confirmed) return false;

    const finalPresensiMap = (presensiMap && Object.keys(presensiMap).length > 0) ? presensiMap : (kehadiranMap || {});
    const kopConfig = getActiveKopConfig(unitSppg);
    const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(kopConfig, "Rekap Bonus Harian Petugas PDF"));
    const penandatangan = getPenandatanganSppg(petugas, user);

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, 1);

    const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    const dayNameMap = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : 'Periode Berjalan');

    finalDateList.forEach((dt, pageIdx) => {
        if (pageIdx > 0) {
            doc.addPage();
        }

        applyPdfKopLandscape(doc, kopConfig, kopLogos, unitSppg);

        let dayName = dt.dayName || '';
        if (!dayName && dt.dateStr) {
            try {
                const curD = new Date(dt.dateStr + 'T00:00:00');
                dayName = dayNameMap[curD.getDay()] || '';
            } catch {}
        }

        doc.setFont('times', 'bold');
        doc.setFontSize(11);
        doc.setTextColor(0, 0, 0);
        doc.text('REKAP KEHADIRAN & BONUS PETUGAS HARIAN', 148.5, 36, { align: 'center' });

        doc.setFontSize(9.5);
        doc.setTextColor(0, 0, 0);
        doc.text((unitSppg?.nama || 'SPPG').toUpperCase(), 148.5, 41, { align: 'center' });

        doc.setFont('times', 'italic');
        doc.setFontSize(8.5);
        doc.setTextColor(0, 0, 0);
        doc.text(
            `Hari & Tanggal: ${dayName ? dayName + ', ' : ''}${formatTanggalIndo(dt.dateStr)} | ${periodeNama}`,
            148.5,
            45.5,
            { align: 'center' }
        );

        let countH = 0, countH2 = 0, countI = 0, countS = 0, countTK = 0, countL = 0;
        let sumBonus = 0;

        const bodyRows = petugas.map((p, idx) => {
            const st = finalPresensiMap[p.id]?.[dt.dateStr] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyBonus = (snap && snap.bonus_harian_mitra !== undefined && snap.bonus_harian_mitra !== null)
                ? Number(snap.bonus_harian_mitra)
                : (Number(p.bonus_harian_mitra) || 0);

            let mandays = 0;
            let statusLabel = 'Belum Diisi';
            if (st === 'H') { mandays = 1; statusLabel = 'Hadir Penuh'; countH++; }
            else if (st === 'H2' || st === '½') { mandays = 0.5; statusLabel = 'Hadir 1/2 Hari'; countH2++; }
            else if (st === 'I') { statusLabel = 'Izin'; countI++; }
            else if (st === 'S') { statusLabel = 'Sakit'; countS++; }
            else if (st === 'TK') { statusLabel = 'Alpa / TK'; countTK++; }
            else if (st === 'L') { statusLabel = 'Libur'; countL++; }

            const hakBonus = Math.round(dailyBonus * mandays);
            sumBonus += hakBonus;

            const noRek = p.nomor_rekening ? `${p.jenis_bank || p.nama_bank || 'BNI'} ${p.nomor_rekening}` : '-';
            const personIdx = idx + 1;
            const isOdd = personIdx % 2 === 1;
            const ttdCell = mandays > 0
                ? {
                    content: `${personIdx}.`,
                    styles: {
                        halign: 'left',
                        cellPadding: { top: 1.4, bottom: 1.4, right: 1.4, left: isOdd ? 2 : 16 },
                    },
                }
                : { content: '-', styles: { halign: 'center' } };

            return [
                String(personIdx),
                p.nik || '-',
                p.nama || '-',
                p.jabatan || '-',
                statusLabel,
                formatRupiah(hakBonus),
                noRek,
                formatRupiah(hakBonus),
                ttdCell,
            ];
        });

        autoTable(doc, {
            startY: 50,
            margin: { left: 14, right: 14 },
            tableWidth: 269,
            theme: 'grid',
            showFoot: 'lastPage',
            head: [['No', 'NIK', 'Nama Petugas', 'Jabatan / Divisi', 'Status Presensi', 'Hak Bonus', 'Rekening', 'Total Diterima', 'Tanda Tangan']],
            body: bodyRows,
            foot: [[
                { content: 'TOTAL PEMBAYARAN HARIAN', colSpan: 5, styles: { halign: 'center', fontStyle: 'bold' } },
                { content: formatRupiah(sumBonus), styles: { halign: 'right', fontStyle: 'bold' } },
                { content: '', styles: { halign: 'center' } },
                { content: formatRupiah(sumBonus), styles: { halign: 'right', fontStyle: 'bold' } },
                { content: '', styles: { halign: 'center' } },
            ]],
            styles: { font: 'times', fontSize: 7.2, cellPadding: 1.4, fillColor: [255, 255, 255], textColor: [0, 0, 0], lineColor: [0, 0, 0], lineWidth: 0.2, valign: 'middle' },
            headStyles: { fillColor: [241, 245, 249], textColor: [0, 0, 0], fontStyle: 'bold', halign: 'center', lineColor: [0, 0, 0], lineWidth: 0.2 },
            footStyles: { fillColor: [241, 245, 249], textColor: [0, 0, 0], fontStyle: 'bold', lineColor: [0, 0, 0], lineWidth: 0.2 },
            columnStyles: {
                0: { halign: 'center', cellWidth: 9 },
                1: { halign: 'center', cellWidth: 30 },
                2: { cellWidth: 48, fontStyle: 'bold' },
                3: { cellWidth: 36 },
                4: { halign: 'center', cellWidth: 26 },
                5: { halign: 'right', cellWidth: 28 },
                6: { halign: 'center', cellWidth: 33 },
                7: { halign: 'right', cellWidth: 28, fontStyle: 'bold' },
                8: { halign: 'left', cellWidth: 31 },
            },
        });

        const afterY = (doc.lastAutoTable?.finalY || 120) + 6;
        const totalMd = countH + (countH2 * 0.5);
        doc.setFont('times', 'bold');
        doc.setFontSize(8);
        doc.setTextColor(15, 23, 42);
        doc.text(
            `Ringkasan: Hadir Penuh (${countH}) | Hadir 1/2 Hari (${countH2}) | Izin (${countI}) | Sakit (${countS}) | TK (${countTK}) | Libur (${countL}) | Total Mandays: ${totalMd}`,
            14,
            afterY
        );

        applyPdfSignatureLandscape(doc, afterY + 11, penandatangan, kopConfig, unitSppg);
    });

    const startStr = finalDateList[0]?.dateStr || 'tanggal';
    const endStr = finalDateList[finalDateList.length - 1]?.dateStr || startStr;
    const sheetNameStart = formatDateToSheetName(startStr);
    const sheetNameEnd = formatDateToSheetName(endStr);
    const filename = (finalDateList.length === 1 || sheetNameStart === sheetNameEnd)
        ? `Rekap Kehadiran & Bonus Petugas Harian ${sheetNameStart}.pdf`
        : `Rekap Kehadiran & Bonus Petugas Harian ${sheetNameStart} s.d. ${sheetNameEnd}.pdf`;
    doc.save(filename);
}

/**
 * Export Rekap Bonus Periode PDF (Matriks Kehadiran & Bonus sesuai rentang aktif)
 */
export async function downloadRekapBonusPeriodePdf({
    petugas = [],
    presensiMap = {},
    presensiDetailsMap = {},
    kehadiranMap = {},
    dateList = null,
    startDate = null,
    endDate = null,
    unitSppg = null,
    periode = null,
    modeHariKerja = 28,
    user = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Bonus Periode Petugas PDF");
    if (!confirmed) return false;

    const finalPresensiMap = (presensiMap && Object.keys(presensiMap).length > 0) ? presensiMap : (kehadiranMap || {});
    const kopConfig = getActiveKopConfig(unitSppg);
    const kopLogos = await optimizeKopLogosForExport(await resolveKopLogosForExport(kopConfig, "Rekap Bonus Periode Petugas PDF"));
    const penandatangan = getPenandatanganSppg(petugas, user);

    const finalDateList = (dateList && dateList.length > 0)
        ? dateList
        : generateDefaultDateList(startDate, Number(modeHariKerja) || 14);

    const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    applyPdfKopLandscape(doc, kopConfig, kopLogos, unitSppg);

    const actualStartStr = startDate || finalDateList[0]?.dateStr || '';
    const actualEndStr = endDate || finalDateList[finalDateList.length - 1]?.dateStr || actualStartStr;
    const periodeNama = periode?.label || (periode?.nomor_periode ? `Periode ${periode.nomor_periode}` : `${finalDateList.length} Hari`);

    doc.setFont('times', 'bold');
    doc.setFontSize(11);
    doc.setTextColor(0, 0, 0);
    doc.text('REKAP KEHADIRAN & BONUS PETUGAS PER PERIODE', 148.5, 36, { align: 'center' });

    doc.setFontSize(9.5);
    doc.setTextColor(0, 0, 0);
    doc.text((unitSppg?.nama || 'SPPG').toUpperCase(), 148.5, 41, { align: 'center' });

    doc.setFont('times', 'italic');
    doc.setFontSize(8.5);
    doc.setTextColor(0, 0, 0);
    doc.text(
        `Rentang: ${formatTanggalIndo(actualStartStr)} s.d. ${formatTanggalIndo(actualEndStr)} (${periodeNama})`,
        148.5,
        45.5,
        { align: 'center' }
    );

    const dateHeaders = finalDateList.map(dt => {
        if (dt.dateStr && dt.dateStr.length >= 10) {
            return `${dt.dateStr.slice(8, 10)}/${dt.dateStr.slice(5, 7)}`;
        }
        return dt.dayNum || '';
    });
    const headRow1 = [
        { content: 'No', rowSpan: 2, styles: { valign: 'middle', halign: 'center' } },
        { content: 'Nama Petugas', rowSpan: 2, styles: { valign: 'middle', halign: 'center' } },
        { content: 'Jabatan', rowSpan: 2, styles: { valign: 'middle', halign: 'center' } },
        { content: 'Tanggal', colSpan: finalDateList.length, styles: { halign: 'center' } },
        { content: 'Kehadiran', colSpan: 6, styles: { halign: 'center' } },
        { content: 'Total Bonus', rowSpan: 2, styles: { valign: 'middle', halign: 'center' } },
    ];
    const headRow2 = [...dateHeaders, 'H', '½', 'I', 'S', 'TK', 'Total'];

    let grandMandays = 0;
    let grandBonus = 0;

    const bodyRows = petugas.map((p, idx) => {
        const personAtt = finalPresensiMap[p.id] || {};
        const defaultRate = Number(p.bonus_harian_mitra) || 0;
        let cH = 0, cH2 = 0, cI = 0, cS = 0, cTK = 0, totalBonus = 0;

        const dayCells = finalDateList.map(dt => {
            const st = personAtt[dt.dateStr] || '';
            const snap = presensiDetailsMap?.[p.id]?.[dt.dateStr];
            const dailyBonus = (snap && snap.bonus_harian_mitra !== undefined && snap.bonus_harian_mitra !== null)
                ? Number(snap.bonus_harian_mitra)
                : defaultRate;

            if (st === 'H') { cH++; totalBonus += dailyBonus; return 'H'; }
            if (st === 'H2' || st === '½') { cH2++; totalBonus += dailyBonus * 0.5; return '½'; }
            if (st === 'I') { cI++; return 'I'; }
            if (st === 'S') { cS++; return 'S'; }
            if (st === 'TK') { cTK++; return 'TK'; }
            if (st === 'L') { return 'L'; }
            return '-';
        });

        const md = cH + (cH2 * 0.5);
        const roundedBonus = Math.round(totalBonus);
        grandMandays += md;
        grandBonus += roundedBonus;

        return [
            String(idx + 1),
            p.nama || '-',
            p.jabatan || '-',
            ...dayCells,
            String(cH),
            String(cH2),
            String(cI),
            String(cS),
            String(cTK),
            String(md),
            formatRupiah(roundedBonus),
        ];
    });

    const totalColSpan = 3 + finalDateList.length + 5;
    const usableWidth = 269;
    const statW = 6.5;
    const mdW = 8.5;
    const honorW = 24;
    const noW = 7;
    const dateColWidth = finalDateList.length > 20 ? 5.2 : (finalDateList.length > 10 ? 8.2 : 11);
    const fixedSum = noW + (finalDateList.length * dateColWidth) + (statW * 5) + mdW + honorW;
    const remainW = Math.max(46, usableWidth - fixedSum);
    const namaW = Math.round(remainW * 0.58 * 10) / 10;
    const jabW = Math.round((remainW - namaW) * 10) / 10;

    const columnStyles = {
        0: { halign: 'center', cellWidth: noW },
        1: { cellWidth: namaW, fontStyle: 'bold' },
        2: { cellWidth: jabW },
    };
    for (let i = 0; i < finalDateList.length; i++) {
        columnStyles[3 + i] = { halign: 'center', cellWidth: dateColWidth };
    }
    const statStart = 3 + finalDateList.length;
    columnStyles[statStart] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 1] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 2] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 3] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 4] = { halign: 'center', cellWidth: statW };
    columnStyles[statStart + 5] = { halign: 'center', cellWidth: mdW, fontStyle: 'bold' };
    columnStyles[statStart + 6] = { halign: 'right', cellWidth: honorW, fontStyle: 'bold' };

    autoTable(doc, {
        startY: 50,
        margin: { left: 14, right: 14 },
        tableWidth: usableWidth,
        theme: 'grid',
        showFoot: 'lastPage',
        head: [headRow1, headRow2],
        body: bodyRows,
        foot: [[
            { content: 'TOTAL KESELURUHAN', colSpan: totalColSpan, styles: { halign: 'right', fontStyle: 'bold' } },
            { content: String(grandMandays), styles: { halign: 'center', fontStyle: 'bold' } },
            { content: formatRupiah(grandBonus), styles: { halign: 'right', fontStyle: 'bold' } },
        ]],
        styles: {
            font: 'times',
            fontSize: finalDateList.length > 20 ? 5.8 : 6.8,
            cellPadding: 1.2,
            fillColor: [255, 255, 255],
            textColor: [0, 0, 0],
            lineColor: [0, 0, 0],
            lineWidth: 0.2,
            valign: 'middle',
        },
        headStyles: { fillColor: [241, 245, 249], textColor: [0, 0, 0], fontStyle: 'bold', halign: 'center', lineColor: [0, 0, 0], lineWidth: 0.2 },
        footStyles: { fillColor: [241, 245, 249], textColor: [0, 0, 0], fontStyle: 'bold', lineColor: [0, 0, 0], lineWidth: 0.2 },
        columnStyles,
    });

    const afterY = (doc.lastAutoTable?.finalY || 120) + 11;
    applyPdfSignatureLandscape(doc, afterY, penandatangan, kopConfig, unitSppg);

    const sheetNameStart = formatDateToSheetName(actualStartStr);
    const sheetNameEnd = formatDateToSheetName(actualEndStr);
    const filename = (finalDateList.length === 1 || sheetNameStart === sheetNameEnd)
        ? `Rekap Kehadiran & Bonus Petugas Periode ${sheetNameStart}.pdf`
        : `Rekap Kehadiran & Bonus Petugas Periode ${sheetNameStart} s.d. ${sheetNameEnd}.pdf`;
    doc.save(filename);
}
