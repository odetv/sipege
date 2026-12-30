import axios from "axios";
import ExcelJS from "exceljs";
import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";

function detectKind(sheetName) {
    const s = String(sheetName || "").toLowerCase();
    if (s.includes("bumil") || s.includes("hamil")) return "bumil";
    if (s.includes("busui") || s.includes("menyusui")) return "busui";
    if (s.includes("balita") || s.includes("paud")) return "balita";
    if (s.includes("kader")) return "kader";
    if (s.includes("guru")) return "guru";
    if (s.includes("tendik") || s.includes("kependidikan")) return "tendik";
    return "peserta_didik";
}

function safeVal(v, fallback = "") {
    if (v === null || v === undefined) return fallback;
    const str = String(v).trim();
    return str === "" ? fallback : str;
}

function sanitizeFilename(name) {
    return String(name || "BNBA")
        .replace(/[\\/:*?"<>|]/g, "_")
        .replace(/\s+/g, " ")
        .trim();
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
        const dd = String(now.getDate()).padStart(2, "0");
        const mm = String(now.getMonth() + 1).padStart(2, "0");
        const yyyy = now.getFullYear();
        const hh = String(now.getHours()).padStart(2, "0");
        const mi = String(now.getMinutes()).padStart(2, "0");
        const ss = String(now.getSeconds()).padStart(2, "0");
        return `${dd}-${mm}-${yyyy} ${hh}:${mi}:${ss} WITA`;
    }
}

function buildProfileEntries(kelompok) {
    const isPosyandu = kelompok.satuan_type === "posyandu";
    return [
        [isPosyandu ? "Nama Posyandu" : "Nama Sekolah", safeVal(kelompok.nama_kelompok, "-")],
        ["Jenis Kepemilikan", safeVal(kelompok.jenis_kepemilikan, "-")],
        [
            isPosyandu
                ? `Kode ${safeVal(kelompok.tipe_identitas, "TPK")}`
                : "Kode Kelompok Sekolah",
            safeVal(kelompok.kode_identitas, "-"),
        ],
        [isPosyandu ? "Nama Ketua / Kepala" : "Nama Kepala Sekolah", safeVal(kelompok.nama_kepala, "-")],
        [isPosyandu ? "No. Telp Ketua / Kepala" : "No. Telp Kepala Sekolah", safeVal(kelompok.telepon_kepala, "-")],
        [isPosyandu ? "Email Posyandu" : "Email Sekolah", safeVal(kelompok.email_kepala, "-")],
        ["Provinsi", safeVal(kelompok.provinsi, "-")],
        ["Kabupaten", safeVal(kelompok.kabupaten, "-")],
        ["Kecamatan", safeVal(kelompok.kecamatan, "-")],
        ["Desa/Kelurahan", safeVal(kelompok.desa_kelurahan, "-")],
        ["Alamat Lengkap", safeVal(kelompok.alamat_lengkap, "-")],
        ["Kode Pos", safeVal(kelompok.kode_pos, "-")],
        ["Posisi Latitude", safeVal(kelompok.latitude, "-")],
        ["Posisi Longitude", safeVal(kelompok.longitude, "-")],
        [isPosyandu ? "Nama PIC Posyandu" : "Nama PIC Sekolah", safeVal(kelompok.nama_pic, "-")],
        [isPosyandu ? "No. Telp PIC Posyandu" : "No. Telp PIC Sekolah", safeVal(kelompok.telepon_pic, "-")],
        [isPosyandu ? "Email PIC Posyandu" : "Email PIC Sekolah", safeVal(kelompok.email_pic, "-")],
    ];
}

function countGender(rows) {
    let l = 0;
    let p = 0;
    for (const r of rows) {
        const g = String(r.jenis_kelamin || "").trim().toUpperCase();
        if (g === "L") l++;
        else if (g === "P") p++;
    }
    return { total: rows.length, l, p };
}

function prepareGroups(payload) {
    const { kelompok, schema, rowsBySheet } = payload;
    const sheetNames = Object.keys(schema?.sheets || rowsBySheet || {});
    const isPosyandu = kelompok.satuan_type === "posyandu";

    const groups = {
        peserta_didik: [],
        guru: [],
        tendik: [],
        bumil: [],
        busui: [],
        balita: [],
        kader: [],
    };

    for (const sName of sheetNames) {
        const kind = detectKind(sName);
        const rows = Array.isArray(rowsBySheet?.[sName]) ? rowsBySheet[sName] : [];
        for (const r of rows) {
            const rowData =
                r && typeof r.data === "object" && r.data !== null ? r.data : r;
            groups[kind].push({
                ...rowData,
                _sheetName: sName,
                _kind: kind,
            });
        }
    }

    const summaryStats = isPosyandu
        ? [
              ["Jumlah Ibu Hamil", countGender(groups.bumil)],
              ["Jumlah Ibu Menyusui", countGender(groups.busui)],
              ["Jumlah Balita", countGender(groups.balita)],
              ["Jumlah Kader", countGender(groups.kader)],
          ]
        : [
              ["Jumlah Peserta Didik", countGender(groups.peserta_didik)],
              ["Jumlah Guru", countGender(groups.guru)],
              ["Jumlah Tenaga Kependidikan", countGender(groups.tendik)],
          ];

    const allRows = isPosyandu
        ? [...groups.bumil, ...groups.busui, ...groups.balita]
        : [...groups.peserta_didik, ...groups.guru, ...groups.tendik];
    const kaderRows = isPosyandu ? [...groups.kader] : [];

    const totalStat = countGender(allRows);
    summaryStats.push(["Total Penerima Manfaat", totalStat]);

    return { isPosyandu, groups, summaryStats, allRows, kaderRows };
}

function buildPosyanduKaderTableData(kaderRows) {
    const headers = [
        "No",
        "NIK",
        "Nama",
        "Jabatan",
        "Tanggal Lahir (DD-MM-YYYY)",
        "Jenis Kelamin (L/P)",
        "Agama",
        "Alergi",
        "Status Penerima",
    ];
    const body = kaderRows.map((r, idx) => [
        idx + 1,
        safeVal(r.nik),
        safeVal(r.nama),
        safeVal(r.jabatan, "Kader"),
        safeVal(r.tanggal_lahir),
        safeVal(r.jenis_kelamin),
        safeVal(r.agama),
        safeVal(r.alergi, "-"),
        safeVal(r.status_penerima, "Nonaktif"),
    ]);
    return { headers, body, textCols: [1, 4], centerCols: [0, 3, 4, 5, 8] };
}

function buildRekapTableData(isPosyandu, allRows) {
    if (isPosyandu) {
        const headers = [
            "No",
            "NIK",
            "Kategori",
            "Nama",
            "Tanggal Lahir (DD-MM-YYYY)",
            "Jenis Kelamin (L/P)",
            "Agama",
            "Alergi",
            "HPHT",
            "Nama Anak",
            "NIK Anak",
            "Tgl Lahir Anak",
            "Nama Ibu",
            "NIK Ibu",
            "Status Penerima",
        ];
        const kindLabels = {
            bumil: "Ibu Hamil",
            busui: "Ibu Menyusui",
            balita: "Balita",
        };
        const body = allRows.map((r, idx) => [
            idx + 1,
            safeVal(r.nik),
            kindLabels[r._kind] || r._sheetName,
            safeVal(r.nama),
            safeVal(r.tanggal_lahir),
            safeVal(r.jenis_kelamin),
            safeVal(r.agama),
            safeVal(r.alergi, "-"),
            r._kind === "bumil" ? safeVal(r.hpht, "-") : "-",
            r._kind === "busui" ? safeVal(r.nama_anak, "-") : "-",
            r._kind === "busui" ? safeVal(r.nik_anak, "-") : "-",
            r._kind === "busui" ? safeVal(r.tanggal_lahir_anak, "-") : "-",
            r._kind === "balita" ? safeVal(r.nama_ibu, "-") : "-",
            r._kind === "balita" ? safeVal(r.nik_ibu, "-") : "-",
            safeVal(r.status_penerima, "-"),
        ]);
        return {
            headers,
            body,
            textCols: [1, 4, 8, 10, 11, 13],
            centerCols: [0, 4, 5, 8, 11, 14],
        };
    }

    const headers = [
        "No",
        "NIK",
        "NISN/NIP",
        "Nama",
        "Kelas/Jabatan",
        "Tanggal Lahir (DD-MM-YYYY)",
        "Jenis Kelamin (L/P)",
        "Agama",
        "Alergi",
        "Nama Orang Tua/Wali",
        "Status Penerima",
    ];
    const body = allRows.map((r, idx) => {
        const isPd = r._kind === "peserta_didik";
        return [
            idx + 1,
            safeVal(r.nik),
            isPd ? safeVal(r.nisn) : safeVal(r.nip),
            safeVal(r.nama),
            isPd
                ? safeVal(r.kelas, r._sheetName)
                : safeVal(r.jabatan, r._kind === "guru" ? "Guru" : "Tendik"),
            safeVal(r.tanggal_lahir),
            safeVal(r.jenis_kelamin),
            safeVal(r.agama),
            safeVal(r.alergi, "-"),
            isPd ? safeVal(r.nama_orang_tua, "-") : "-",
            safeVal(r.status_penerima, "-"),
        ];
    });
    return {
        headers,
        body,
        textCols: [1, 2, 5],
        centerCols: [0, 4, 5, 6, 10],
    };
}

function styleDataSheet(ws, headers, rows, colWidths, textColIndices = []) {
    const headerRow = ws.addRow(headers);
    headerRow.height = 24;
    headerRow.eachCell((cell) => {
        cell.font = { bold: true, size: 10, name: "Times New Roman" };
        cell.fill = {
            type: "pattern",
            pattern: "solid",
            fgColor: { argb: "FFD9E1F2" },
        };
        cell.alignment = {
            vertical: "middle",
            horizontal: "center",
            wrapText: true,
        };
        cell.border = {
            top: { style: "thin", color: { argb: "FFBFBFBF" } },
            left: { style: "thin", color: { argb: "FFBFBFBF" } },
            bottom: { style: "thin", color: { argb: "FF808080" } },
            right: { style: "thin", color: { argb: "FFBFBFBF" } },
        };
    });

    for (const rowVals of rows) {
        const r = ws.addRow(rowVals);
        r.height = 19;
        r.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            const idx = colNumber - 1;
            cell.font = { size: 10, name: "Times New Roman" };
            cell.alignment = {
                vertical: "middle",
                horizontal:
                    idx === 0 || idx === 4 || idx === 6
                        ? "center"
                        : "left",
            };
            if (textColIndices.includes(idx)) {
                cell.numFmt = "@";
            }
            cell.border = {
                top: { style: "thin", color: { argb: "FFD9D9D9" } },
                left: { style: "thin", color: { argb: "FFD9D9D9" } },
                bottom: { style: "thin", color: { argb: "FFD9D9D9" } },
                right: { style: "thin", color: { argb: "FFD9D9D9" } },
            };
        });
    }

    colWidths.forEach((w, i) => {
        ws.getColumn(i + 1).width = w;
    });

    const lastColLetter = ws.getColumn(headers.length).letter;
    ws.autoFilter = `A1:${lastColLetter}1`;
    ws.views = [{ state: "frozen", ySplit: 1 }];
}

function triggerDownload(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export async function exportBnbaExcel(payload) {
    const { unitSppg, kelompok, asOfDate } = payload;
    const { isPosyandu, groups, summaryStats, allRows, kaderRows } = prepareGroups(payload);
    const profileEntries = buildProfileEntries(kelompok);

    const wb = new ExcelJS.Workbook();
    wb.creator = "SIPEGE";
    wb.created = new Date();

    // 1. Sheet Profil Sekolah / Profil Posyandu
    const profileSheetName = isPosyandu ? "Profil Posyandu" : "Profil Sekolah";
    const wsProfile = wb.addWorksheet(profileSheetName);
    const titleRow = wsProfile.addRow([
        `PROFIL ${(kelompok.satuan_label || "").toUpperCase()} ${(kelompok.nama_kelompok || "").toUpperCase()}`,
    ]);
    wsProfile.mergeCells("A1:C1");
    titleRow.height = 26;
    titleRow.getCell(1).font = { bold: true, size: 13, name: "Times New Roman" };
    titleRow.getCell(1).alignment = { vertical: "middle", horizontal: "left" };

    for (const [label, val] of profileEntries) {
        const r = wsProfile.addRow([label, ":", val]);
        r.height = 19;
        r.getCell(1).font = { size: 11, name: "Times New Roman" };
        r.getCell(2).font = { size: 11, name: "Times New Roman" };
        r.getCell(3).font = { size: 11, name: "Times New Roman" };
        r.getCell(3).numFmt = "@";
    }
    wsProfile.getColumn(1).width = 28;
    wsProfile.getColumn(2).width = 3;
    wsProfile.getColumn(3).width = 65;

    // 2. Data Sheets
    if (!isPosyandu) {
        // Peserta Didik (digabungkan kategori kelasnya)
        const wsPd = wb.addWorksheet("Peserta Didik");
        const pdHeaders = [
            "No",
            "NIK",
            "NISN",
            "Nama",
            "Kelas",
            "Tanggal Lahir (DD-MM-YYYY)",
            "Jenis Kelamin (L/P)",
            "Agama",
            "Alergi",
            "Nama Orang Tua/Wali",
            "Status Penerima",
        ];
        const pdRows = groups.peserta_didik.map((r, i) => [
            i + 1,
            safeVal(r.nik),
            safeVal(r.nisn),
            safeVal(r.nama),
            safeVal(r.kelas, r._sheetName),
            safeVal(r.tanggal_lahir),
            safeVal(r.jenis_kelamin),
            safeVal(r.agama),
            safeVal(r.alergi, "-"),
            safeVal(r.nama_orang_tua, "-"),
            safeVal(r.status_penerima, "-"),
        ]);
        styleDataSheet(wsPd, pdHeaders, pdRows, [6, 20, 15, 28, 12, 24, 18, 12, 14, 26, 16], [1, 2, 5]);

        // Guru
        const wsGuru = wb.addWorksheet("Guru");
        const staffHeaders = [
            "No",
            "NIK",
            "NIP",
            "Nama",
            "Jabatan",
            "Tanggal Lahir (DD-MM-YYYY)",
            "Jenis Kelamin (L/P)",
            "Agama",
            "Alergi",
            "Status Penerima",
        ];
        const guruRows = groups.guru.map((r, i) => [
            i + 1,
            safeVal(r.nik),
            safeVal(r.nip),
            safeVal(r.nama),
            safeVal(r.jabatan, "Guru"),
            safeVal(r.tanggal_lahir),
            safeVal(r.jenis_kelamin),
            safeVal(r.agama),
            safeVal(r.alergi, "-"),
            safeVal(r.status_penerima, "-"),
        ]);
        styleDataSheet(wsGuru, staffHeaders, guruRows, [6, 20, 22, 28, 18, 24, 18, 12, 14, 16], [1, 2, 5]);

        // Tendik
        const wsTendik = wb.addWorksheet("Tendik");
        const tendikRows = groups.tendik.map((r, i) => [
            i + 1,
            safeVal(r.nik),
            safeVal(r.nip),
            safeVal(r.nama),
            safeVal(r.jabatan, "Tendik"),
            safeVal(r.tanggal_lahir),
            safeVal(r.jenis_kelamin),
            safeVal(r.agama),
            safeVal(r.alergi, "-"),
            safeVal(r.status_penerima, "-"),
        ]);
        styleDataSheet(wsTendik, staffHeaders, tendikRows, [6, 20, 22, 28, 18, 24, 18, 12, 14, 16], [1, 2, 5]);
    } else {
        // Satuan Posyandu sheets
        const wsBumil = wb.addWorksheet("Bumil");
        styleDataSheet(
            wsBumil,
            ["No", "NIK", "Nama", "Tanggal Lahir (DD-MM-YYYY)", "Jenis Kelamin (L/P)", "Agama", "Alergi", "HPHT (DD-MM-YYYY)", "Status Penerima"],
            groups.bumil.map((r, i) => [
                i + 1,
                safeVal(r.nik),
                safeVal(r.nama),
                safeVal(r.tanggal_lahir),
                safeVal(r.jenis_kelamin),
                safeVal(r.agama),
                safeVal(r.alergi, "-"),
                safeVal(r.hpht),
                safeVal(r.status_penerima, "-"),
            ]),
            [6, 20, 28, 24, 18, 12, 16, 22, 16],
            [1, 3, 7]
        );

        const wsBusui = wb.addWorksheet("Busui");
        styleDataSheet(
            wsBusui,
            ["No", "NIK", "Nama", "Tanggal Lahir (DD-MM-YYYY)", "Jenis Kelamin (L/P)", "Agama", "Alergi", "Nama Lengkap Anak", "NIK Anak", "Tanggal Lahir Anak", "Status Penerima"],
            groups.busui.map((r, i) => [
                i + 1,
                safeVal(r.nik),
                safeVal(r.nama),
                safeVal(r.tanggal_lahir),
                safeVal(r.jenis_kelamin),
                safeVal(r.agama),
                safeVal(r.alergi, "-"),
                safeVal(r.nama_anak),
                safeVal(r.nik_anak),
                safeVal(r.tanggal_lahir_anak),
                safeVal(r.status_penerima, "-"),
            ]),
            [6, 20, 26, 24, 18, 12, 14, 24, 20, 20, 16],
            [1, 3, 8, 9]
        );

        const wsBalita = wb.addWorksheet("Balita");
        styleDataSheet(
            wsBalita,
            ["No", "NIK", "Nama", "Tanggal Lahir (DD-MM-YYYY)", "Jenis Kelamin (L/P)", "Agama", "Alergi", "Nama Lengkap Ibu", "NIK Ibu", "Status Penerima"],
            groups.balita.map((r, i) => [
                i + 1,
                safeVal(r.nik),
                safeVal(r.nama),
                safeVal(r.tanggal_lahir),
                safeVal(r.jenis_kelamin),
                safeVal(r.agama),
                safeVal(r.alergi, "-"),
                safeVal(r.nama_ibu),
                safeVal(r.nik_ibu),
                safeVal(r.status_penerima, "-"),
            ]),
            [6, 20, 26, 24, 18, 12, 14, 24, 20, 16],
            [1, 3, 8]
        );

        const wsKader = wb.addWorksheet("Kader");
        styleDataSheet(
            wsKader,
            ["No", "NIK", "Nama", "Jabatan", "Tanggal Lahir (DD-MM-YYYY)", "Jenis Kelamin (L/P)", "Agama", "Status Penerima"],
            groups.kader.map((r, i) => [
                i + 1,
                safeVal(r.nik),
                safeVal(r.nama),
                safeVal(r.jabatan, "Kader"),
                safeVal(r.tanggal_lahir),
                safeVal(r.jenis_kelamin),
                safeVal(r.agama),
                safeVal(r.status_penerima, "Nonaktif"),
            ]),
            [6, 20, 28, 20, 24, 18, 12, 16],
            [1, 4]
        );
    }

    // 3. Sheet Rekap
    const wsRekap = wb.addWorksheet("Rekap");
    wsRekap.properties.outlineProperties = { summaryBelow: false };
    const titleLastCol = isPosyandu ? "O" : "K";

    const r1 = wsRekap.addRow([
        `DATA PENERIMA MANFAAT ${(kelompok.satuan_label || "").toUpperCase()} ${(kelompok.nama_kelompok || "").toUpperCase()}`,
    ]);
    wsRekap.mergeCells(`A1:${titleLastCol}1`);
    r1.height = 20;
    r1.getCell(1).font = { bold: true, size: 12, name: "Times New Roman" };
    r1.getCell(1).alignment = { vertical: "middle", horizontal: "center" };

    const r2 = wsRekap.addRow([
        `PROGRAM MAKAN BERGIZI GRATIS ${(unitSppg?.nama || "SPPG").toUpperCase()}`,
    ]);
    wsRekap.mergeCells(`A2:${titleLastCol}2`);
    r2.height = 20;
    r2.getCell(1).font = { bold: true, size: 11, name: "Times New Roman" };
    r2.getCell(1).alignment = { vertical: "middle", horizontal: "center" };

    wsRekap.addRow([]);

    const secRow = wsRekap.addRow([`Profil ${kelompok.satuan_label || "KPM"}`]);
    secRow.getCell(1).font = { bold: true, size: 10, name: "Times New Roman" };

    for (const [label, val] of profileEntries) {
        const row = wsRekap.addRow([label, "", `: ${val}`]);
        wsRekap.mergeCells(row.number, 1, row.number, 2);
        row.getCell(1).font = { size: 10, name: "Times New Roman" };
        row.getCell(3).font = { size: 10, name: "Times New Roman" };
        row.getCell(3).numFmt = "@";
    }

    for (const [label, stat] of summaryStats) {
        const row = wsRekap.addRow([
            label,
            "",
            `: ${stat.total} Orang (L=${stat.l} | P=${stat.p})`,
        ]);
        wsRekap.mergeCells(row.number, 1, row.number, 2);
        row.getCell(1).font = {
            size: 10,
            bold: label.startsWith("Total"),
            name: "Times New Roman",
        };
        row.getCell(3).font = {
            size: 10,
            bold: label.startsWith("Total"),
            name: "Times New Roman",
        };
    }

    wsRekap.addRow([]);

    const rekapData = buildRekapTableData(isPosyandu, allRows);
    if (isPosyandu) {
        const pmTitleRow = wsRekap.addRow(["Data Penerima Manfaat Posyandu"]);
        pmTitleRow.getCell(1).font = {
            bold: true,
            size: 11,
            name: "Times New Roman",
        };
    }
    const rekapHeaderRowIndex = wsRekap.rowCount + 1;
    const hRow = wsRekap.addRow(rekapData.headers);
    hRow.height = 30;
    const lastColIdx = rekapData.headers.length;
    hRow.eachCell((cell, colNumber) => {
        cell.font = { bold: true, size: 10, name: "Times New Roman" };
        cell.fill = {
            type: "pattern",
            pattern: "solid",
            fgColor: { argb: "FFD9E1F2" },
        };
        cell.alignment = {
            vertical: "middle",
            horizontal: "center",
            wrapText: true,
        };
        cell.border = {
            top: { style: "medium", color: { argb: "FF475569" } },
            left:
                colNumber === 1
                    ? { style: "medium", color: { argb: "FF475569" } }
                    : { style: "thin", color: { argb: "FFBFBFBF" } },
            bottom: { style: "thin", color: { argb: "FF64748B" } },
            right:
                colNumber === lastColIdx
                    ? { style: "medium", color: { argb: "FF475569" } }
                    : { style: "thin", color: { argb: "FFBFBFBF" } },
        };
    });

    const pmRowsToWrite = rekapData.body.length
        ? rekapData.body
        : [rekapData.headers.map((_, i) => (i === 3 ? "Belum ada data BNBA" : "-"))];
    pmRowsToWrite.forEach((rowVals, rIdx) => {
        const r = wsRekap.addRow(rowVals);
        r.height = 18;
        if (isPosyandu) {
            r.outlineLevel = 1;
        }
        const isLast = rIdx === pmRowsToWrite.length - 1;
        r.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            const idx = colNumber - 1;
            cell.font = { size: 10, name: "Times New Roman" };
            const centerSet = rekapData.centerCols || [0, 4, 6];
            cell.alignment = {
                vertical: "middle",
                horizontal: centerSet.includes(idx) ? "center" : "left",
            };
            if (rekapData.textCols.includes(idx)) {
                cell.numFmt = "@";
            }
            cell.border = {
                top: { style: "thin", color: { argb: "FFD9D9D9" } },
                left:
                    colNumber === 1
                        ? { style: "medium", color: { argb: "FF475569" } }
                        : { style: "thin", color: { argb: "FFD9D9D9" } },
                bottom: isLast
                    ? { style: "medium", color: { argb: "FF475569" } }
                    : { style: "thin", color: { argb: "FFD9D9D9" } },
                right:
                    colNumber === lastColIdx
                        ? { style: "medium", color: { argb: "FF475569" } }
                        : { style: "thin", color: { argb: "FFD9D9D9" } },
            };
        });
    });

    const colWidths = isPosyandu
        ? [9, 19, 15, 26, 20, 16, 14, 14, 14, 22, 19, 18, 22, 19, 16]
        : [9, 19, 19, 28, 16, 22, 16, 14, 14, 26, 16];
    colWidths.forEach((w, i) => {
        wsRekap.getColumn(i + 1).width = w;
    });
    const lastColLetter = String.fromCharCode(64 + rekapData.headers.length);
    wsRekap.autoFilter = `A${rekapHeaderRowIndex}:${lastColLetter}${rekapHeaderRowIndex}`;

    if (isPosyandu) {
        wsRekap.addRow([]);
        wsRekap.addRow([]);
        const kaderTitleRow = wsRekap.addRow(["Data Kader Posyandu"]);
        kaderTitleRow.getCell(1).font = {
            bold: true,
            size: 11,
            name: "Times New Roman",
        };
        const kaderData = buildPosyanduKaderTableData(kaderRows);
        const khRow = wsRekap.addRow(kaderData.headers);
        khRow.height = 28;
        const kaderLastColIdx = kaderData.headers.length;
        khRow.eachCell((cell, colNumber) => {
            cell.font = { bold: true, size: 10, name: "Times New Roman" };
            cell.fill = {
                type: "pattern",
                pattern: "solid",
                fgColor: { argb: "FFD9E1F2" },
            };
            cell.alignment = {
                vertical: "middle",
                horizontal: "center",
                wrapText: true,
            };
            cell.border = {
                top: { style: "medium", color: { argb: "FF475569" } },
                left:
                    colNumber === 1
                        ? { style: "medium", color: { argb: "FF475569" } }
                        : { style: "thin", color: { argb: "FFBFBFBF" } },
                bottom: { style: "thin", color: { argb: "FF64748B" } },
                right:
                    colNumber === kaderLastColIdx
                        ? { style: "medium", color: { argb: "FF475569" } }
                        : { style: "thin", color: { argb: "FFBFBFBF" } },
            };
        });
        const kaderRowsToWrite = kaderData.body.length
            ? kaderData.body
            : [["-", "-", "Belum ada data kader", "-", "-", "-", "-", "-", "-"]];
        kaderRowsToWrite.forEach((kVals, rIdx) => {
            const kr = wsRekap.addRow(kVals);
            kr.height = 18;
            kr.outlineLevel = 1;
            const isLast = rIdx === kaderRowsToWrite.length - 1;
            kr.eachCell({ includeEmpty: true }, (cell, colNumber) => {
                const idx = colNumber - 1;
                cell.font = { size: 10, name: "Times New Roman" };
                cell.alignment = {
                    vertical: "middle",
                    horizontal: kaderData.centerCols.includes(idx)
                        ? "center"
                        : "left",
                };
                if (kaderData.textCols.includes(idx)) {
                    cell.numFmt = "@";
                }
                cell.border = {
                    top: { style: "thin", color: { argb: "FFD9D9D9" } },
                    left:
                        colNumber === 1
                            ? { style: "medium", color: { argb: "FF475569" } }
                            : { style: "thin", color: { argb: "FFD9D9D9" } },
                    bottom: isLast
                        ? { style: "medium", color: { argb: "FF475569" } }
                        : { style: "thin", color: { argb: "FFD9D9D9" } },
                    right:
                        colNumber === kaderLastColIdx
                            ? { style: "medium", color: { argb: "FF475569" } }
                            : { style: "thin", color: { argb: "FFD9D9D9" } },
                };
            });
        });
    }

    const suffix = asOfDate ? ` (${asOfDate})` : "";
    const filename = `${sanitizeFilename(`Rekap BNBA ${kelompok.nama_kelompok}${suffix}`)}.xlsx`;
    const buf = await wb.xlsx.writeBuffer();
    triggerDownload(
        new Blob([buf], {
            type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        }),
        filename
    );
}

export function exportBnbaPdf(payload) {
    const { unitSppg, kelompok, asOfDate } = payload;
    const { isPosyandu, summaryStats, allRows, kaderRows } = prepareGroups(payload);
    const profileEntries = buildProfileEntries(kelompok);
    const rekapData = buildRekapTableData(isPosyandu, allRows);

    const doc = new jsPDF({
        orientation: "landscape",
        unit: "mm",
        format: "a4",
    });

    const pageWidth = doc.internal.pageSize.getWidth();
    const pageHeight = doc.internal.pageSize.getHeight();
    const margin = 10;

    // Judul
    doc.setFont("times", "bold");
    doc.setFontSize(11);
    doc.text(
        `DATA PENERIMA MANFAAT ${(kelompok.satuan_label || "").toUpperCase()} ${(kelompok.nama_kelompok || "").toUpperCase()}`,
        pageWidth / 2,
        12,
        { align: "center" }
    );
    doc.setFontSize(9.5);
    doc.text(
        `PROGRAM MAKAN BERGIZI GRATIS ${(unitSppg?.nama || "SPPG").toUpperCase()}${asOfDate ? ` (PER TANGGAL ${asOfDate})` : ""}`,
        pageWidth / 2,
        17,
        { align: "center" }
    );

    // Profil & Ringkasan Jumlah (2 kolom rapi agar hemat ruang di A4 landscape)
    const leftItems = profileEntries.slice(0, 11);
    const rightItems = [
        ...profileEntries.slice(11),
        ...summaryStats.map(([label, stat]) => [
            label,
            `${stat.total} Orang (L=${stat.l} | P=${stat.p})`,
        ]),
    ];

    const maxRows = Math.max(leftItems.length, rightItems.length);
    const infoBody = [];
    for (let i = 0; i < maxRows; i++) {
        const l = leftItems[i];
        const r = rightItems[i];
        infoBody.push([
            l ? l[0] : "",
            l ? `: ${l[1]}` : "",
            r ? r[0] : "",
            r ? `: ${r[1]}` : "",
        ]);
    }

    autoTable(doc, {
        startY: 25,
        margin: { left: margin, right: margin },
        theme: "plain",
        styles: {
            font: "times",
            fontSize: 7.2,
            cellPadding: { top: 0.6, right: 1.5, bottom: 0.6, left: 0 },
            textColor: [30, 41, 59],
            overflow: "linebreak",
        },
        columnStyles: {
            0: { cellWidth: 38, fontStyle: "bold" },
            1: { cellWidth: 100 },
            2: { cellWidth: 44, fontStyle: "bold" },
            3: { cellWidth: pageWidth - margin * 2 - 182 },
        },
        body: infoBody,
    });

    const tableStartY = (doc.lastAutoTable?.finalY || 60) + 5;

    const pdfColumnStyles = isPosyandu
        ? {
              0: { cellWidth: 7, halign: "center" },
              1: { cellWidth: 23 },
              2: { cellWidth: 16 },
              3: { cellWidth: "auto" },
              4: { cellWidth: 15, halign: "center" },
              5: { cellWidth: 9, halign: "center" },
              6: { cellWidth: 11 },
              7: { cellWidth: 12 },
              8: { cellWidth: 15, halign: "center" },
              9: { cellWidth: 20 },
              10: { cellWidth: 23 },
              11: { cellWidth: 15, halign: "center" },
              12: { cellWidth: 20 },
              13: { cellWidth: 23 },
              14: { cellWidth: 14, halign: "center" },
          }
        : {
              0: { cellWidth: 8, halign: "center" },
              1: { cellWidth: 30 },
              2: { cellWidth: 32 },
              3: { cellWidth: 40 },
              4: { cellWidth: 22, halign: "center" },
              5: { cellWidth: 22, halign: "center" },
              6: { cellWidth: 13, halign: "center" },
              7: { cellWidth: 14 },
              8: { cellWidth: 16 },
              9: { cellWidth: "auto" },
              10: { cellWidth: 17, halign: "center" },
          };

    autoTable(doc, {
        startY: tableStartY,
        margin: { left: margin, right: margin, bottom: 12 },
        head: [rekapData.headers],
        body: rekapData.body.length
            ? rekapData.body
            : [rekapData.headers.map((_, i) => (i === 3 ? "Belum ada data BNBA" : "-"))],
        theme: "grid",
        styles: {
            font: "times",
            fontSize: isPosyandu ? 6.2 : 7,
            cellPadding: isPosyandu ? 1.0 : 1.3,
            lineColor: [203, 213, 225],
            lineWidth: 0.15,
            textColor: [15, 23, 42],
            valign: "middle",
        },
        headStyles: {
            fillColor: [217, 225, 242],
            textColor: [15, 23, 42],
            font: "times",
            fontStyle: "bold",
            halign: "center",
        },
        columnStyles: pdfColumnStyles,
    });

    if (isPosyandu) {
        const kaderData = buildPosyanduKaderTableData(kaderRows);
        let kaderY = (doc.lastAutoTable?.finalY || tableStartY + 20) + 7;
        if (kaderY > pageHeight - 32) {
            doc.addPage();
            kaderY = 14;
        }
        doc.setFont("times", "bold");
        doc.setFontSize(9.5);
        doc.setTextColor(15, 23, 42);
        doc.text("Data Kader Posyandu", margin, kaderY);

        autoTable(doc, {
            startY: kaderY + 2.5,
            margin: { left: margin, right: margin, bottom: 12 },
            head: [kaderData.headers],
            body: kaderData.body.length
                ? kaderData.body
                : [["-", "-", "Belum ada data kader", "-", "-", "-", "-", "-", "-"]],
            theme: "grid",
            styles: {
                font: "times",
                fontSize: 7,
                cellPadding: 1.3,
                lineColor: [203, 213, 225],
                lineWidth: 0.15,
                textColor: [15, 23, 42],
                valign: "middle",
            },
            headStyles: {
                fillColor: [217, 225, 242],
                textColor: [15, 23, 42],
                font: "times",
                fontStyle: "bold",
                halign: "center",
            },
            columnStyles: {
                0: { cellWidth: 8, halign: "center" },
                1: { cellWidth: 30 },
                2: { cellWidth: 50 },
                3: { cellWidth: 26, halign: "center" },
                4: { cellWidth: 24, halign: "center" },
                5: { cellWidth: 15, halign: "center" },
                6: { cellWidth: 18 },
                7: { cellWidth: "auto" },
                8: { cellWidth: 20, halign: "center" },
            },
        });
    }

    const printedAt = nowWitaTimestamp();
    const totalPages = doc.internal.getNumberOfPages();
    for (let p = 1; p <= totalPages; p++) {
        doc.setPage(p);
        doc.setFont("times", "normal");
        doc.setFontSize(7.5);
        doc.setTextColor(100, 116, 139);
        doc.text(
            `SIPEGE • Rekap BNBA ${kelompok.nama_kelompok} • Dicetak ${printedAt}`,
            margin,
            pageHeight - 5
        );
        doc.text(
            `Halaman ${p} dari ${totalPages}`,
            pageWidth - margin,
            pageHeight - 5,
            { align: "right" }
        );
    }

    const suffix = asOfDate ? ` (${asOfDate})` : "";
    const filename = `${sanitizeFilename(`Rekap BNBA ${kelompok.nama_kelompok}${suffix}`)}.pdf`;
    doc.save(filename);
}

export async function downloadBnbaExport(url, format) {
    const { data } = await axios.get(url);
    if (format === "pdf") {
        exportBnbaPdf(data);
    } else {
        await exportBnbaExcel(data);
    }
}
