import ExcelJS from "exceljs";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";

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

export function colToLetter(n) {
    let s = '';
    while (n > 0) {
        let m = (n - 1) % 26;
        s = String.fromCharCode(65 + m) + s;
        n = Math.floor((n - m) / 26);
    }
    return s;
}

export async function downloadRekapInsentifExcel({
    insentifList = [],
    summary = {},
    startDate = null,
    endDate = null,
    unitSppg = null,
}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Insentif Tunai PM Excel");
    if (!confirmed) return false;

    const workbook = new ExcelJS.Workbook();
    workbook.creator = unitSppg?.nama ? `SIPEGE - ${unitSppg.nama}` : 'SIPEGE SPPG';
    workbook.created = new Date();

    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await resolveKopLogosForExport(getActiveKopConfig(unitSppg));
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

    const sheet = workbook.addWorksheet('Daftar Insentif Tunai PM', {
        pageSetup: { orientation: 'landscape', paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0 }
    });

    const maxCols = 10;
    const kopConfig = getActiveKopConfig(unitSppg);
    const lastColLetter = colToLetter(maxCols);

    // Kop Surat
    sheet.getRow(1).height = 24;
    sheet.getRow(2).height = 18;
    sheet.getRow(3).height = 15;
    sheet.getRow(4).height = 15;

    sheet.mergeCells(`A1:${lastColLetter}1`);
    sheet.getCell('A1').value = (kopConfig?.nama_instansi_1 || unitSppg?.nama || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase();
    sheet.getCell('A1').font = { name: 'Arial', size: 13, bold: true };
    sheet.getCell('A1').alignment = { horizontal: 'center', vertical: 'middle' };

    sheet.mergeCells(`A2:${lastColLetter}2`);
    sheet.getCell('A2').value = (kopConfig?.nama_instansi_2 || unitSppg?.nama_yayasan || '').toUpperCase();
    sheet.getCell('A2').font = { name: 'Arial', size: 12, bold: true };
    sheet.getCell('A2').alignment = { horizontal: 'center', vertical: 'middle' };

    sheet.mergeCells(`A3:${lastColLetter}3`);
    sheet.getCell('A3').value = kopConfig?.alamat_lengkap || unitSppg?.alamat_lengkap || '';
    sheet.getCell('A3').font = { name: 'Arial', size: 9 };
    sheet.getCell('A3').alignment = { horizontal: 'center', vertical: 'middle' };

    sheet.mergeCells(`A4:${lastColLetter}4`);
    const resolvedEmail = kopConfig?.email || unitSppg?.email || '';
    sheet.getCell('A4').value = resolvedEmail ? `E-mail: ${resolvedEmail}` : '';
    sheet.getCell('A4').font = { name: 'Arial', size: 9, italic: true };
    sheet.getCell('A4').alignment = { horizontal: 'center', vertical: 'middle' };

    for (let c = 1; c <= maxCols; c++) {
        sheet.getRow(4).getCell(c).border = { bottom: { style: 'medium', color: { argb: 'FF000000' } } };
    }

    if (logoBgnId !== null) {
        sheet.addImage(logoBgnId, {
            tl: { col: 0.2, row: 0.2 },
            ext: { width: 55, height: 55 }
        });
    }
    if (logoYayasanId !== null) {
        sheet.addImage(logoYayasanId, {
            tl: { col: maxCols - 1.2, row: 0.2 },
            ext: { width: 55, height: 55 }
        });
    }

    // Judul Dokumen
    sheet.getRow(6).height = 22;
    sheet.mergeCells(`A6:${lastColLetter}6`);
    sheet.getCell('A6').value = 'DAFTAR PEMBAYARAN INSENTIF TUNAI PENANGGUNG JAWAB & KADER PM';
    sheet.getCell('A6').font = { name: 'Arial', size: 12, bold: true };
    sheet.getCell('A6').alignment = { horizontal: 'center', vertical: 'middle' };

    const periodeText = startDate === endDate
        ? `Tanggal Pelaksanaan: ${formatTanggalIndo(startDate)}`
        : `Periode Operasional: ${formatTanggalIndo(startDate)} s/d ${formatTanggalIndo(endDate)}`;

    sheet.getRow(7).height = 18;
    sheet.mergeCells(`A7:${lastColLetter}7`);
    sheet.getCell('A7').value = `${periodeText} • Metode Pembayaran: Tunai Langsung`;
    sheet.getCell('A7').font = { name: 'Arial', size: 10, italic: true };
    sheet.getCell('A7').alignment = { horizontal: 'center', vertical: 'middle' };

    // Header Tabel
    const headerRow = sheet.getRow(9);
    headerRow.height = 28;
    const headers = [
        'NO',
        'NAMA SATUAN / KELOMPOK',
        'KATEGORI',
        'PENANGGUNG JAWAB (PIC)',
        'SASARAN (PM)',
        'SKEMA TARIF HARIAN',
        'HARI KERJA',
        'TOTAL DITERIMA (RP)',
        'METODE',
        'TANDA TANGAN PENERIMA'
    ];

    headers.forEach((h, idx) => {
        const cell = headerRow.getCell(idx + 1);
        cell.value = h;
        cell.font = { name: 'Arial', size: 9.5, bold: true, color: { argb: 'FFFFFFFF' } };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E293B' } };
        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        cell.border = {
            top: { style: 'thin' },
            left: { style: 'thin' },
            bottom: { style: 'medium' },
            right: { style: 'thin' }
        };
    });

    // Baris Data
    let currentRow = 10;
    insentifList.forEach((item, index) => {
        const row = sheet.getRow(currentRow);
        row.height = 28;

        row.getCell(1).value = index + 1;
        row.getCell(2).value = item.nama_kelompok;
        row.getCell(3).value = item.kategori;
        row.getCell(4).value = `${item.nama_pic || '-'} (${item.telepon_pic || '-'})`;
        row.getCell(5).value = Number(item.total_penerima) || 0;
        row.getCell(6).value = item.deskripsi_tarif || '-';
        row.getCell(7).value = Number(item.hari_distribusi ?? item.hari_operasional) || 1;
        row.getCell(8).value = Number(item.amount) || 0;
        row.getCell(9).value = 'Tunai Langsung';
        row.getCell(10).value = `${index + 1}. ......................................`;

        for (let c = 1; c <= maxCols; c++) {
            const cell = row.getCell(c);
            cell.font = { name: 'Arial', size: 9 };
            cell.border = {
                top: { style: 'thin', color: { argb: 'FFE2E8F0' } },
                left: { style: 'thin', color: { argb: 'FFE2E8F0' } },
                bottom: { style: 'thin', color: { argb: 'FFE2E8F0' } },
                right: { style: 'thin', color: { argb: 'FFE2E8F0' } }
            };
            cell.alignment = { vertical: 'middle' };

            if ([1, 3, 7, 9].includes(c)) {
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            } else if (c === 5) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                cell.numFmt = '#,##0';
            } else if (c === 8) {
                cell.alignment = { horizontal: 'right', vertical: 'middle' };
                cell.numFmt = '"Rp "#,##0';
                cell.font = { name: 'Arial', size: 9.5, bold: true, color: { argb: 'FF065F46' } };
            } else if (c === 10) {
                cell.alignment = { horizontal: 'left', vertical: 'bottom' };
                cell.font = { name: 'Arial', size: 8, italic: true, color: { argb: 'FF64748B' } };
            }
        }
        currentRow++;

        // Jika baris memiliki rincian posyandu penyusun skema 3B
        if (item.rincian_posyandu && item.rincian_posyandu.length > 0) {
            item.rincian_posyandu.forEach((sub, sIdx) => {
                const subRow = sheet.getRow(currentRow);
                subRow.height = 22;

                subRow.getCell(1).value = `   ${index + 1}.${sIdx + 1}`;
                subRow.getCell(2).value = `      ↳ ${sub.nama_kelompok} (${sub.desa_kelurahan || '-'})`;
                subRow.getCell(3).value = 'Posyandu';
                subRow.getCell(4).value = `${sub.nama_pic || '-'} (${sub.telepon_pic || '-'})`;
                subRow.getCell(5).value = Number(sub.total_penerima) || 0;
                subRow.getCell(6).value = `Porsi ${sub.persentase_pm}% (${sub.skema_tier || ''})`;
                subRow.getCell(7).value = Number(sub.hari_distribusi) || 1;
                subRow.getCell(8).value = Number(sub.amount) || 0;
                subRow.getCell(9).value = 'Tunai';
                subRow.getCell(10).value = `       [ Kuitansi Sub #${sIdx + 1} ]`;

                for (let c = 1; c <= maxCols; c++) {
                    const subCell = subRow.getCell(c);
                    subCell.font = { name: 'Arial', size: 8.5, italic: true, color: { argb: 'FF334155' } };
                    subCell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF8FAFC' } };
                    subCell.border = {
                        top: { style: 'hair', color: { argb: 'FFE2E8F0' } },
                        left: { style: 'thin', color: { argb: 'FFE2E8F0' } },
                        bottom: { style: 'hair', color: { argb: 'FFE2E8F0' } },
                        right: { style: 'thin', color: { argb: 'FFE2E8F0' } }
                    };
                    subCell.alignment = { vertical: 'middle' };

                    if ([1, 3, 7, 9].includes(c)) {
                        subCell.alignment = { horizontal: 'center', vertical: 'middle' };
                    } else if (c === 5) {
                        subCell.alignment = { horizontal: 'right', vertical: 'middle' };
                        subCell.numFmt = '#,##0';
                    } else if (c === 8) {
                        subCell.alignment = { horizontal: 'right', vertical: 'middle' };
                        subCell.numFmt = '"Rp "#,##0';
                        subCell.font = { name: 'Arial', size: 8.5, bold: true, color: { argb: 'FF047857' } };
                    } else if (c === 10) {
                        subCell.alignment = { horizontal: 'left', vertical: 'middle' };
                        subCell.font = { name: 'Arial', size: 7.5, color: { argb: 'FF94A3B8' } };
                    }
                }
                currentRow++;
            });
        }
    });

    // Baris Total
    const totalRow = sheet.getRow(currentRow);
    totalRow.height = 24;
    totalRow.getCell(1).value = 'TOTAL KESELURUHAN';
    sheet.mergeCells(`A${currentRow}:D${currentRow}`);
    totalRow.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };

    totalRow.getCell(5).value = { formula: `SUM(E10:E${currentRow - 1})` };
    totalRow.getCell(8).value = { formula: `SUM(H10:H${currentRow - 1})` };

    for (let c = 1; c <= maxCols; c++) {
        const cell = totalRow.getCell(c);
        cell.font = { name: 'Arial', size: 9.5, bold: true };
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFECFDF5' } };
        cell.border = {
            top: { style: 'medium', color: { argb: 'FF000000' } },
            bottom: { style: 'double', color: { argb: 'FF000000' } },
            left: { style: 'thin' },
            right: { style: 'thin' }
        };
        if (c === 5) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
            cell.numFmt = '#,##0';
        } else if (c === 8) {
            cell.alignment = { horizontal: 'right', vertical: 'middle' };
            cell.numFmt = '"Rp "#,##0';
            cell.font = { name: 'Arial', size: 10, bold: true, color: { argb: 'FF065F46' } };
        }
    }

    // Tanda Tangan SPPG di Bawah
    currentRow += 2;
    const signDateStr = formatTanggalIndo(new Date());
    sheet.mergeCells(`H${currentRow}:J${currentRow}`);
    sheet.getCell(`H${currentRow}`).value = `${unitSppg?.kabupaten || unitSppg?.kecamatan || '-'}, ${signDateStr}`;
    sheet.getCell(`H${currentRow}`).font = { name: 'Arial', size: 9 };
    sheet.getCell(`H${currentRow}`).alignment = { horizontal: 'center', vertical: 'middle' };

    currentRow++;
    sheet.mergeCells(`B${currentRow}:D${currentRow}`);
    sheet.getCell(`B${currentRow}`).value = 'Mengetahui,\nKepala Unit SPPG';
    sheet.getCell(`B${currentRow}`).font = { name: 'Arial', size: 9, bold: true };
    sheet.getCell(`B${currentRow}`).alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };

    sheet.mergeCells(`H${currentRow}:J${currentRow}`);
    sheet.getCell(`H${currentRow}`).value = 'Dibuat Oleh,\nBendahara / Kasir SPPG';
    sheet.getCell(`H${currentRow}`).font = { name: 'Arial', size: 9, bold: true };
    sheet.getCell(`H${currentRow}`).alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };

    currentRow += 4;
    sheet.mergeCells(`B${currentRow}:D${currentRow}`);
    sheet.getCell(`B${currentRow}`).value = `( ${unitSppg?.nama_kepala || 'Kepala SPPG'} )`;
    sheet.getCell(`B${currentRow}`).font = { name: 'Arial', size: 9, bold: true };
    sheet.getCell(`B${currentRow}`).alignment = { horizontal: 'center', vertical: 'middle' };

    sheet.mergeCells(`H${currentRow}:J${currentRow}`);
    sheet.getCell(`H${currentRow}`).value = `( ${unitSppg?.nama_bendahara || 'Bendahara SPPG'} )`;
    sheet.getCell(`H${currentRow}`).font = { name: 'Arial', size: 9, bold: true };
    sheet.getCell(`H${currentRow}`).alignment = { horizontal: 'center', vertical: 'middle' };

    // Column widths
    sheet.columns = [
        { width: 6 },  // No
        { width: 32 }, // Nama Satuan
        { width: 12 }, // Kategori
        { width: 28 }, // PIC
        { width: 14 }, // Sasaran PM
        { width: 24 }, // Skema Tarif
        { width: 12 }, // Hari Kerja
        { width: 18 }, // Total Diterima
        { width: 16 }, // Metode
        { width: 26 }, // Tanda Tangan
    ];

    // Download
    const filename = `Daftar_Insentif_Tunai_PM_${startDate}_sd_${endDate}.xlsx`;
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
