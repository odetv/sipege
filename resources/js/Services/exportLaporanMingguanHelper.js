import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { LOGO_BGN_BASE64 } from "@/Services/logoBase64Helper";
import { confirmLogoWarningIfNeeded, resolveLogoForExport } from "@/Services/unitLogoResolver";

const DAYS_ID = [
    "Minggu",
    "Senin",
    "Selasa",
    "Rabu",
    "Kamis",
    "Jumat",
    "Sabtu",
];

const MONTHS_ID = [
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

export function formatTanggalIndo(dateStr) {
    if (!dateStr) return "-";
    const parts = String(dateStr).substring(0, 10).split("-");
    if (parts.length !== 3) return dateStr;
    const year = parseInt(parts[0], 10);
    const month = parseInt(parts[1], 10) - 1;
    const day = parseInt(parts[2], 10);
    const d = new Date(year, month, day);
    if (isNaN(d.getTime())) return dateStr;

    const hari = DAYS_ID[d.getDay()];
    const tgl = String(day).padStart(2, "0");
    const bln = MONTHS_ID[month] || "";
    return `${hari}, ${tgl} ${bln} ${year}`;
}

export function formatTanggalTanpaHari(dateStr) {
    if (!dateStr) return "-";
    const parts = String(dateStr).substring(0, 10).split("-");
    if (parts.length !== 3) return dateStr;
    const year = parseInt(parts[0], 10);
    const month = parseInt(parts[1], 10) - 1;
    const day = parseInt(parts[2], 10);
    const tgl = String(day).padStart(2, "0");
    const bln = MONTHS_ID[month] || "";
    return `${tgl} ${bln} ${year}`;
}

export function formatRentangPeriode(startDate, endDate) {
    if (!startDate && !endDate) return "-";
    const sStr = String(startDate || endDate).substring(0, 10);
    const eStr = String(endDate || startDate).substring(0, 10);
    const sParts = sStr.split("-");
    const eParts = eStr.split("-");
    if (sParts.length !== 3 || eParts.length !== 3) {
        return `${sStr} - ${eStr}`;
    }

    const sYear = parseInt(sParts[0], 10);
    const sMonth = parseInt(sParts[1], 10) - 1;
    const sDay = String(parseInt(sParts[2], 10)).padStart(2, "0");

    const eYear = parseInt(eParts[0], 10);
    const eMonth = parseInt(eParts[1], 10) - 1;
    const eDay = String(parseInt(eParts[2], 10)).padStart(2, "0");

    if (sStr === eStr) {
        return `${sDay} ${MONTHS_ID[sMonth]} ${sYear}`;
    }
    if (sYear === eYear && sMonth === eMonth) {
        return `${sDay} - ${eDay} ${MONTHS_ID[eMonth]} ${eYear}`;
    }
    if (sYear === eYear) {
        return `${sDay} ${MONTHS_ID[sMonth]} - ${eDay} ${MONTHS_ID[eMonth]} ${eYear}`;
    }
    return `${sDay} ${MONTHS_ID[sMonth]} ${sYear} - ${eDay} ${MONTHS_ID[eMonth]} ${eYear}`;
}

export function getCalendarDatesInRange(startDate, endDate) {
    if (!startDate || !endDate) return [];
    const sParts = String(startDate).substring(0, 10).split("-");
    const eParts = String(endDate).substring(0, 10).split("-");
    if (sParts.length !== 3 || eParts.length !== 3) return [];

    let current = new Date(
        parseInt(sParts[0], 10),
        parseInt(sParts[1], 10) - 1,
        parseInt(sParts[2], 10),
    );
    const end = new Date(
        parseInt(eParts[0], 10),
        parseInt(eParts[1], 10) - 1,
        parseInt(eParts[2], 10),
    );
    if (isNaN(current.getTime()) || isNaN(end.getTime())) return [];

    const dates = [];
    let guard = 0;
    while (current <= end && guard < 120) {
        const y = current.getFullYear();
        const m = String(current.getMonth() + 1).padStart(2, "0");
        const d = String(current.getDate()).padStart(2, "0");
        dates.push(`${y}-${m}-${d}`);
        current.setDate(current.getDate() + 1);
        guard++;
    }
    return dates;
}

function getValidRincian(k) {
    const kel = k.kelompok || {};
    if (
        Array.isArray(k.rincian) &&
        k.rincian.some((r) => Number(r.total || 0) > 0)
    ) {
        return k.rincian;
    }
    if (Array.isArray(kel.rincian) && kel.rincian.length > 0) {
        return kel.rincian;
    }
    if (Array.isArray(k.rincian)) {
        return k.rincian;
    }
    return [];
}

export function extractKelompokMasterRow(k) {
    const kat = String(k.kategori || "").toLowerCase();
    const isPosyandu = kat === "posyandu";
    const rincian = Array.isArray(k.rincian) ? k.rincian : [];

    let siswa = 0;
    let guru = 0;
    let tendik = 0;
    let bumil = 0;
    let busui = 0;
    let balita = 0;

    rincian.forEach((r) => {
        const sub = String(r.sub_kategori || "").toLowerCase();
        const tot =
            Number(
                r.total ??
                    Number(r.jumlah_laki_laki || 0) +
                        Number(r.jumlah_perempuan || 0),
            ) || 0;

        if (isPosyandu) {
            if (sub.includes("hamil") || sub.includes("bumil")) {
                bumil += tot;
            } else if (sub.includes("menyusui") || sub.includes("busui")) {
                busui += tot;
            } else {
                balita += tot;
            }
        } else {
            if (
                sub.includes("tendik") ||
                sub.includes("tenaga kependidikan") ||
                sub.includes("kependidikan") ||
                sub.includes("satpam") ||
                sub.includes("tata usaha") ||
                sub.includes("tu") ||
                sub.includes("penjaga")
            ) {
                tendik += tot;
            } else if (sub.includes("guru") || sub.includes("pendidik")) {
                guru += tot;
            } else {
                siswa += tot;
            }
        }
    });

    const total = Number(k.total_penerima ?? 0) ||
        (isPosyandu ? bumil + busui + balita : siswa + guru + tendik);

    if (isPosyandu && bumil === 0 && busui === 0 && balita === 0 && total > 0) {
        balita = Number(k.total_porsi_kecil || 0) || total;
        busui = Number(k.total_porsi_besar || 0);
    }
    if (!isPosyandu && siswa === 0 && guru === 0 && tendik === 0 && total > 0) {
        siswa = Number(k.total_porsi_kecil || 0) || total;
        guru = Number(k.total_porsi_besar || 0);
    }

    return {
        id: k.id,
        nama: k.nama_kelompok || (isPosyandu ? "Posyandu" : "Sekolah"),
        kategori: k.kategori || "",
        isPosyandu,
        kabupaten: k.kabupaten || "-",
        kecamatan: k.kecamatan || "-",
        desa: k.desa_kelurahan || "-",
        siswa,
        guru,
        tendik,
        bumil,
        busui,
        balita,
        total,
    };
}

export function buildSasaranSummary(kelompokList = [], unitSppg = null) {
    const mapped = (kelompokList || []).map(extractKelompokMasterRow);
    const sekolahList = mapped.filter((m) => !m.isPosyandu);
    const posyanduList = mapped.filter((m) => m.isPosyandu);

    const totalSekolah = sekolahList.reduce((acc, s) => acc + s.total, 0);
    const totalPosyandu = posyanduList.reduce((acc, p) => acc + p.total, 0);
    const totalKeseluruhan = totalSekolah + totalPosyandu;

    const desaSekolah = [
        ...new Set(sekolahList.map((s) => s.desa).filter((d) => d && d !== "-")),
    ];
    const desaPosyandu = [
        ...new Set(posyanduList.map((p) => p.desa).filter((d) => d && d !== "-")),
    ];
    const kecList = [
        ...new Set(
            mapped
                .map((m) => m.kecamatan)
                .filter((k) => k && k !== "-"),
        ),
    ];

    const joinDenganDan = (arr) => {
        if (arr.length === 0) return "-";
        if (arr.length === 1) return `Desa ${arr[0]}`;
        if (arr.length === 2) return `Desa ${arr[0]} dan Desa ${arr[1]}`;
        return (
            arr
                .slice(0, -1)
                .map((d) => `Desa ${d}`)
                .join(", ") + `, dan Desa ${arr[arr.length - 1]}`
        );
    };

    const kecamatanText =
        kecList.length > 0 ? kecList.join(", ") : unitSppg?.kecamatan || "-";

    return {
        allList: mapped,
        sekolahList,
        posyanduList,
        totalSekolah,
        totalPosyandu,
        totalKeseluruhan,
        desaSekolahText: joinDenganDan(desaSekolah),
        desaPosyanduText: joinDenganDan(desaPosyandu),
        kecamatanText,
    };
}

function hasNutrisi(gizi) {
    if (!gizi || typeof gizi !== "object") return false;
    const e = Math.abs(Number(gizi.energi ?? gizi.energy ?? gizi.energi_pk ?? gizi.energi_pb ?? 0) || 0);
    const p = Math.abs(Number(gizi.protein ?? gizi.prot ?? gizi.protein_pk ?? gizi.protein_pb ?? gizi.prot_pk ?? gizi.prot_pb ?? 0) || 0);
    const l = Math.abs(Number(gizi.lemak ?? gizi.lmk ?? gizi.lemak_pk ?? gizi.lemak_pb ?? gizi.lmk_pk ?? gizi.lmk_pb ?? 0) || 0);
    const k = Math.abs(Number(gizi.karbohidrat ?? gizi.karbo ?? gizi.karbohidrat_pk ?? gizi.karbohidrat_pb ?? gizi.karbo_pk ?? gizi.karbo_pb ?? 0) || 0);
    const s = Math.abs(Number(gizi.serat ?? gizi.serat_pk ?? gizi.serat_pb ?? 0) || 0);
    return e > 0.001 || p > 0.001 || l > 0.001 || k > 0.001 || s > 0.001;
}

function extractCleanJenis(val) {
    if (!val) return "";
    if (typeof val === "object" && val !== null) {
        return String(val.value || val.label || "").trim();
    }
    const str = String(val).trim();
    if (str.startsWith("{") && str.endsWith("}")) {
        try {
            const parsed = JSON.parse(str);
            return String(parsed.value || parsed.label || "").trim();
        } catch {
            return str;
        }
    }
    return str;
}

function matchAllergyKey(objKey, targetKey) {
    if (!objKey || !targetKey) return false;
    const cleanObj = String(objKey).toLowerCase().replace(/[^a-z0-9]/g, "");
    const cleanTarget = String(targetKey).toLowerCase().replace(/[^a-z0-9]/g, "");
    return (
        cleanObj === cleanTarget ||
        cleanObj.includes(cleanTarget) ||
        cleanTarget.includes(cleanObj)
    );
}

function normalizeAkgObj(raw, wo = {}, suffix = "pk") {
    if (typeof raw === "string") {
        try {
            raw = JSON.parse(raw);
        } catch {
            raw = {};
        }
    }
    return {
        energi: Number(raw?.energi ?? raw?.energy ?? raw?.[`energi_${suffix}`] ?? wo[`energi_${suffix}`] ?? 0) || 0,
        protein: Number(raw?.protein ?? raw?.prot ?? raw?.[`protein_${suffix}`] ?? raw?.[`prot_${suffix}`] ?? wo[`protein_${suffix}`] ?? 0) || 0,
        lemak: Number(raw?.lemak ?? raw?.lmk ?? raw?.[`lemak_${suffix}`] ?? raw?.[`lmk_${suffix}`] ?? wo[`lemak_${suffix}`] ?? 0) || 0,
        karbohidrat: Number(raw?.karbohidrat ?? raw?.karbo ?? raw?.[`karbohidrat_${suffix}`] ?? raw?.[`karbo_${suffix}`] ?? wo[`karbo_${suffix}`] ?? 0) || 0,
        serat: Number(raw?.serat ?? raw?.[`serat_${suffix}`] ?? wo[`serat_${suffix}`] ?? 0) || 0,
    };
}

function formatGiziAngka(val) {
    const num = Number(val) || 0;
    if (Number.isInteger(num)) return String(num);
    return String(Number(num.toFixed(2)));
}

export function parsePorsiTambahan(wo, kpmMenerimaCount = 0) {
    let raw = wo?.porsi_tambahan;
    if (typeof raw === "string") {
        try {
            raw = JSON.parse(raw);
        } catch {
            raw = null;
        }
    }
    if (!raw || typeof raw !== "object") {
        const organoleptik = kpmMenerimaCount * 1;
        const sampel = 2;
        const buffer = 12;
        return {
            organoleptik,
            organoleptikPk: 0,
            organoleptikPb: organoleptik,
            sampel,
            sampelPk: sampel,
            sampelPb: 0,
            buffer,
            bufferPk: Math.floor(buffer / 2),
            bufferPb: Math.ceil(buffer / 2),
            totalPk: sampel + Math.floor(buffer / 2),
            totalPb: organoleptik + Math.ceil(buffer / 2),
            total: organoleptik + sampel + buffer,
        };
    }

    const organoleptikPk = Number(raw.organoleptik?.pk || 0);
    const organoleptikPb = Number(raw.organoleptik?.pb || 0);
    const organoleptik =
        Number(raw.organoleptik?.total ?? organoleptikPk + organoleptikPb) || 0;

    const sampelPk = Number(raw.sampel?.pk || 0);
    const sampelPb = Number(raw.sampel?.pb || 0);
    const sampel = Number(raw.sampel?.total ?? sampelPk + sampelPb) || 0;

    const bufferPk = Number(raw.buffer?.pk || 0);
    const bufferPb = Number(raw.buffer?.pb || 0);
    const buffer = Number(raw.buffer?.total ?? bufferPk + bufferPb) || 0;

    const totalPk = Number(raw.total_pk ?? organoleptikPk + sampelPk + bufferPk) || 0;
    const totalPb = Number(raw.total_pb ?? organoleptikPb + sampelPb + bufferPb) || 0;
    const total =
        Number(raw.total ?? totalPk + totalPb) ||
        organoleptik + sampel + buffer;

    return {
        organoleptik,
        organoleptikPk,
        organoleptikPb,
        sampel,
        sampelPk,
        sampelPb,
        buffer,
        bufferPk,
        bufferPb,
        totalPk,
        totalPb,
        total,
    };
}

export function parseWorkOrderForWeekly(wo) {
    if (!wo) return null;
    const fmtLocal = (n) => Number(n || 0).toLocaleString("id-ID");
    const rawMenus =
        Array.isArray(wo.menus) && wo.menus.length > 0
            ? wo.menus
            : wo.catatan && typeof wo.catatan === "object" && Array.isArray(wo.catatan.menus)
              ? wo.catatan.menus
              : [];
    const kelompokMenerima = (wo.kelompoks || []).filter(
        (k) => k.is_menerima !== false,
    );

    const buildKpmMenuCols = (k) => {
        if (rawMenus.length <= 1) return [];
        const rincian = getValidRincian(k);
        const byMenu = new Map();
        const shortenSub = (s) =>
            String(s || "")
                .replace(/Pendukung\s*\(Tenaga Kependidikan\)/gi, "Tendik")
                .replace(/Pendukung\s*\(Guru\)/gi, "Guru")
                .trim();

        if (Array.isArray(rincian) && rincian.length > 0) {
            rincian.forEach((r) => {
                if (r.is_menerima === false) return;
                const mk = r.menu_key || k.menu_key || "menu_1";
                const tot =
                    Number(
                        r.total ??
                            Number(r.jumlah_laki_laki || 0) +
                                Number(r.jumlah_perempuan || 0),
                    ) || 0;
                if (tot <= 0) return;
                if (!byMenu.has(mk)) byMenu.set(mk, { total: 0, subs: [] });
                const entry = byMenu.get(mk);
                entry.total += tot;
                if (r.sub_kategori) {
                    entry.subs.push(`${shortenSub(r.sub_kategori)} (${fmtLocal(tot)})`);
                }
            });
        }

        const activeMenuKeys = Array.from(byMenu.keys());
        const fallbackMk = k.menu_key || "menu_1";

        return rawMenus.map((mv, idx) => {
            const mk = mv.menu_key || `menu_${idx + 1}`;
            const nama = mv.nama_menu || mv.label || `Menu ${idx + 1}`;
            if (byMenu.size === 0) {
                return mk === fallbackMk ? nama : "-";
            }
            const data = byMenu.get(mk);
            if (!data) return "-";
            if (activeMenuKeys.length === 1) {
                return `${nama} (${fmtLocal(data.total)})`;
            }
            return data.subs.length > 0
                ? `${fmtLocal(data.total)} Porsi: ${data.subs.join(", ")}`
                : `${nama} (${fmtLocal(data.total)})`;
        });
    };

    const sekolahList = kelompokMenerima
        .filter((k) => {
            const kat = String(k.kategori || k.kelompok?.kategori || "").toLowerCase();
            return kat !== "posyandu";
        })
        .map((k) => {
            const kel = k.kelompok || {};
            const nama = k.nama_kelompok || kel.nama_kelompok || "Sekolah";
            const rincian = getValidRincian(k);

            let siswa = 0;
            let guru = 0;
            let tendik = 0;

            if (Array.isArray(rincian) && rincian.length > 0) {
                rincian.forEach((r) => {
                    if (r.is_menerima === false) return;
                    const sub = String(r.sub_kategori || "").toLowerCase();
                    const tot =
                        Number(
                            r.total ??
                                Number(r.jumlah_laki_laki || 0) +
                                    Number(r.jumlah_perempuan || 0),
                        ) || 0;

                    if (
                        sub.includes("tendik") ||
                        sub.includes("tenaga kependidikan") ||
                        sub.includes("kependidikan") ||
                        sub.includes("satpam") ||
                        sub.includes("tata usaha") ||
                        sub.includes("tu") ||
                        sub.includes("penjaga")
                    ) {
                        tendik += tot;
                    } else if (sub.includes("guru") || sub.includes("pendidik")) {
                        guru += tot;
                    } else {
                        siswa += tot;
                    }
                });
            }

            const totalPorsi =
                Number(k.total_penerima ?? siswa + guru + tendik) || 0;

            if (siswa === 0 && guru === 0 && tendik === 0 && totalPorsi > 0) {
                siswa = Number(k.porsi_kecil ?? k.total_porsi_kecil ?? 0);
                guru = Number(k.porsi_besar ?? k.total_porsi_besar ?? 0);
            }

            return {
                nama,
                menuCols: buildKpmMenuCols(k),
                siswa,
                guru,
                tendik,
                totalPorsi: totalPorsi || siswa + guru + tendik,
            };
        });

    const posyanduList = kelompokMenerima
        .filter((k) => {
            const kat = String(k.kategori || k.kelompok?.kategori || "").toLowerCase();
            return kat === "posyandu";
        })
        .map((k) => {
            const kel = k.kelompok || {};
            const nama = k.nama_kelompok || kel.nama_kelompok || "Posyandu";
            const rincian = getValidRincian(k);

            let bumil = 0;
            let busui = 0;
            let balita = 0;

            if (Array.isArray(rincian) && rincian.length > 0) {
                rincian.forEach((r) => {
                    if (r.is_menerima === false) return;
                    const sub = String(r.sub_kategori || "").toLowerCase();
                    const tot =
                        Number(
                            r.total ??
                                Number(r.jumlah_laki_laki || 0) +
                                    Number(r.jumlah_perempuan || 0),
                        ) || 0;

                    if (sub.includes("hamil") || sub.includes("bumil")) {
                        bumil += tot;
                    } else if (
                        sub.includes("menyusui") ||
                        sub.includes("busui")
                    ) {
                        busui += tot;
                    } else {
                        balita += tot;
                    }
                });
            }

            const totalPorsi =
                Number(k.total_penerima ?? bumil + busui + balita) || 0;

            if (bumil === 0 && busui === 0 && balita === 0 && totalPorsi > 0) {
                balita = Number(k.porsi_kecil ?? k.total_porsi_kecil ?? 0);
                busui = Number(k.porsi_besar ?? k.total_porsi_besar ?? 0);
            }

            return {
                nama,
                menuCols: buildKpmMenuCols(k),
                bumil,
                busui,
                balita,
                totalPorsi: totalPorsi || bumil + busui + balita,
            };
        });

    const totalSekolahPorsi = sekolahList.reduce((acc, s) => acc + s.totalPorsi, 0);
    const totalPosyanduPorsi = posyanduList.reduce((acc, p) => acc + p.totalPorsi, 0);
    const totalSiswa = sekolahList.reduce((acc, s) => acc + s.siswa, 0);
    const totalGuru = sekolahList.reduce((acc, s) => acc + s.guru, 0);
    const totalTendik = sekolahList.reduce((acc, s) => acc + s.tendik, 0);
    const totalBumil = posyanduList.reduce((acc, p) => acc + p.bumil, 0);
    const totalBusui = posyanduList.reduce((acc, p) => acc + p.busui, 0);
    const totalBalita = posyanduList.reduce((acc, p) => acc + p.balita, 0);
    const totalPorsi =
        Number(wo.total_pm) || totalSekolahPorsi + totalPosyanduPorsi;
    const totalPkUtama = Number(wo.total_pk) || 0;
    const totalPbUtama = Number(wo.total_pb) || 0;
    const totalAlergi = Number(wo.total_alergi) || 0;
    const porsiTambahan = parsePorsiTambahan(
        wo,
        sekolahList.length + posyanduList.length,
    );
    const totalPorsiAkhir = totalPorsi + porsiTambahan.total;

    // Rincian porsi per menu (bila > 1 menu dalam 1 WO)
    const isSubKategoriPorsiKecil = (subKat, kat, namaKel) => {
        const s = String(subKat || "").toLowerCase();
        const kStr = String(kat || "").toLowerCase();
        const nStr = String(namaKel || "").toLowerCase();
        if (s.includes("guru") || s.includes("pendidik") || s.includes("tendik") || s.includes("kependidikan") || s.includes("hamil") || s.includes("bumil") || s.includes("menyusui") || s.includes("busui")) {
            return false;
        }
        if (s.includes("balita") || s.includes("paud") || s.includes("tk") || s.includes("ra ") || s === "ra" || s.includes("kb ") || s.includes("tpa") || /kelas\s*[123]\b|kls\s*[123]\b/.test(s)) {
            return true;
        }
        if (s.includes("kelas") || s.includes("kls")) {
            return false;
        }
        if (kStr.includes("tk") || kStr.includes("paud") || kStr.includes("ra") || nStr.includes("tk ") || nStr.includes("paud") || nStr.includes("ra ")) {
            return true;
        }
        return false;
    };

    const menuStatsMap = {};
    kelompokMenerima.forEach((k) => {
        const rincian = getValidRincian(k);
        const kat = k.kategori || k.kelompok?.kategori || "";
        const namaKel = k.nama_kelompok || k.kelompok?.nama_kelompok || "";
        if (Array.isArray(rincian) && rincian.length > 0) {
            rincian.forEach((r) => {
                if (r.is_menerima === false) return;
                const mk = r.menu_key || k.menu_key || "menu_1";
                const tot =
                    Number(
                        r.total ??
                            Number(r.jumlah_laki_laki || 0) +
                                Number(r.jumlah_perempuan || 0),
                    ) || 0;
                if (tot <= 0) return;
                if (!menuStatsMap[mk]) menuStatsMap[mk] = { total: 0, pk: 0, pb: 0 };
                menuStatsMap[mk].total += tot;
                if (r.porsi_type === "pk" || (r.porsi_type !== "pb" && isSubKategoriPorsiKecil(r.sub_kategori, kat, namaKel))) {
                    menuStatsMap[mk].pk += tot;
                } else {
                    menuStatsMap[mk].pb += tot;
                }
            });
        } else {
            const mk = k.menu_key || "menu_1";
            const pk = Number(k.porsi_kecil ?? k.total_porsi_kecil ?? 0) || 0;
            const pb = Number(k.porsi_besar ?? k.total_porsi_besar ?? 0) || 0;
            const tot = Number(k.total_penerima ?? pk + pb) || 0;
            if (!menuStatsMap[mk]) menuStatsMap[mk] = { total: 0, pk: 0, pb: 0 };
            menuStatsMap[mk].total += tot;
            menuStatsMap[mk].pk += pk;
            menuStatsMap[mk].pb += pb;
        }
    });

    // Menu normal (mendukung > 1 menu dalam 1 WO)
    let subMenus = [];
    if (rawMenus.length > 1) {
        rawMenus.forEach((mv, idx) => {
            const label = mv.label || `Menu ${idx + 1}`;
            const subs = Array.isArray(mv.sub_menus) ? mv.sub_menus.filter(Boolean) : [];
            if (subs.length > 0) {
                subs.forEach((s) => subMenus.push(`[${label}] ${s}`));
            } else if (mv.nama_menu) {
                subMenus.push(`[${label}] ${mv.nama_menu}`);
            }
        });
    } else {
        subMenus =
            Array.isArray(wo.sub_menus) && wo.sub_menus.length > 0
                ? wo.sub_menus.filter(Boolean)
                : [
                      wo.sub_menu_1,
                      wo.sub_menu_2,
                      wo.sub_menu_3,
                      wo.sub_menu_4,
                      wo.sub_menu_5,
                  ].filter(Boolean);
    }

    const subMenuNormalList =
        subMenus.length > 0
            ? subMenus
            : wo.nama_menu
              ? [wo.nama_menu]
              : ["Nasi Putih", "Lauk Utama", "Lauk Pendamping", "Sayur", "Buah"];

    const akgPK = normalizeAkgObj(wo.akg_pk, wo, "pk");
    const akgPB = normalizeAkgObj(wo.akg_pb, wo, "pb");
    const hasNormalPK = hasNutrisi(akgPK);
    const hasNormalPB = hasNutrisi(akgPB);

    const items = wo.items || [];
    const sumNutrisiFromItems = (filteredItems, fieldKey, suffix) => {
        const acc = { energi: 0, protein: 0, lemak: 0, karbohidrat: 0, serat: 0 };
        filteredItems.forEach((it) => {
            const src = it[fieldKey] || {};
            ["energi", "protein", "lemak", "karbohidrat", "serat"].forEach((nut) => {
                acc[nut] += Number(src[nut] ?? src[`${nut}_${suffix}`] ?? 0) || 0;
            });
        });
        ["energi", "protein", "lemak", "karbohidrat", "serat"].forEach((nut) => {
            acc[nut] = Number(acc[nut].toFixed(1));
        });
        return acc;
    };

    const normalMenusPerMenu =
        rawMenus.length > 1
            ? rawMenus.map((mv, idx) => {
                  const menuKey = mv.menu_key || `menu_${idx + 1}`;
                  const label = mv.label || `Menu ${idx + 1}`;
                  const namaMenu = mv.nama_menu || label;
                  const subs = Array.isArray(mv.sub_menus) ? mv.sub_menus.filter(Boolean) : [];
                  const menuSubList = subs.length > 0 ? subs : [namaMenu];

                  let mPK = normalizeAkgObj(mv.akg_pk || {}, {}, "pk");
                  let mPB = normalizeAkgObj(mv.akg_pb || {}, {}, "pb");
                  const menuNormalItems = items.filter(
                      (it) => it.tipe_porsi === "normal" && (it.menu_key || "menu_1") === menuKey,
                  );
                  if (!hasNutrisi(mPK) && menuNormalItems.length > 0) {
                      mPK = sumNutrisiFromItems(menuNormalItems, "nutrisi_pk", "pk");
                  }
                  if (!hasNutrisi(mPB) && menuNormalItems.length > 0) {
                      mPB = sumNutrisiFromItems(menuNormalItems, "nutrisi_pb", "pb");
                  }
                  if (!hasNutrisi(mPK) && idx === 0 && hasNormalPK) mPK = akgPK;
                  if (!hasNutrisi(mPB) && idx === 0 && hasNormalPB) mPB = akgPB;

                  return {
                      menuKey,
                      label,
                      namaMenu,
                      subMenus: menuSubList,
                      rawTotalPm: mv.total_pm !== undefined ? Number(mv.total_pm || 0) : null,
                      rawTotalPk: mv.total_pk !== undefined ? Number(mv.total_pk || 0) : null,
                      rawTotalPb: mv.total_pb !== undefined ? Number(mv.total_pb || 0) : null,
                      akgPK: mPK,
                      akgPB: mPB,
                      hasPK: hasNutrisi(mPK),
                      hasPB: hasNutrisi(mPB),
                  };
              })
            : [
                  {
                      menuKey: "menu_1",
                      label: "Menu 1",
                      namaMenu: wo.nama_menu || subMenuNormalList.join(", "),
                      subMenus: subMenuNormalList,
                      akgPK,
                      akgPB,
                      hasPK: hasNormalPK,
                      hasPB: hasNormalPB,
                  },
              ];

    // Varian alergi (mendukung per-menu dari rawMenus[].sub_menu_alergi & rawMenus[].akg_alergi)
    const alergiMap = {};
    const akgAlergiByMenu = {};

    const ensureAlergiEntry = (jenis) => {
        if (!alergiMap[jenis]) {
            alergiMap[jenis] = { jenis, pengganti: {}, penggantiByMenu: {} };
        }
        return alergiMap[jenis];
    };

    const ingestSubAlergi = (rawSubAlergi, defaultMenuKey = "menu_1") => {
        if (!rawSubAlergi) return;
        if (Array.isArray(rawSubAlergi)) {
            rawSubAlergi.forEach((al) => {
                if (!al) return;
                const j = extractCleanJenis(al.jenis_alergi);
                if (!j) return;
                const entry = ensureAlergiEntry(j);
                const key = al.sub_menu_key || "sub_menu_2";
                const mk = al.menu_key || defaultMenuKey;
                const penggantiStr =
                    typeof al.menu_pengganti === "object" && al.menu_pengganti !== null
                        ? al.menu_pengganti?.nama || al.menu_pengganti?.nama_menu || ""
                        : String(al.menu_pengganti || al.nama || al.nama_menu || "-");
                entry.pengganti[key] = penggantiStr || "-";
                if (!entry.penggantiByMenu[mk]) entry.penggantiByMenu[mk] = {};
                entry.penggantiByMenu[mk][key] = penggantiStr || "-";
            });
        } else if (typeof rawSubAlergi === "object" && rawSubAlergi !== null) {
            Object.entries(rawSubAlergi).forEach(([key, list]) => {
                if (Array.isArray(list)) {
                    list.forEach((al) => {
                        if (!al) return;
                        const j = extractCleanJenis(al.jenis_alergi);
                        if (!j) return;
                        const entry = ensureAlergiEntry(j);
                        const mk = al.menu_key || defaultMenuKey;
                        const penggantiStr =
                            typeof al.menu_pengganti === "object" && al.menu_pengganti !== null
                                ? al.menu_pengganti?.nama || al.menu_pengganti?.nama_menu || ""
                                : String(al.menu_pengganti || al.nama || al.nama_menu || "-");
                        entry.pengganti[key] = penggantiStr || "-";
                        if (!entry.penggantiByMenu[mk]) entry.penggantiByMenu[mk] = {};
                        entry.penggantiByMenu[mk][key] = penggantiStr || "-";
                    });
                }
            });
        }
    };

    const parseAkgAlergiObj = (raw) => {
        let obj = raw;
        if (typeof obj === "string") {
            try {
                obj = JSON.parse(obj);
            } catch {
                obj = {};
            }
        }
        return obj && typeof obj === "object" ? obj : {};
    };

    if (rawMenus.length > 0) {
        rawMenus.forEach((mv, idx) => {
            const mk = mv.menu_key || `menu_${idx + 1}`;
            if (mv.sub_menu_alergi) {
                ingestSubAlergi(mv.sub_menu_alergi, mk);
            }
            const mvAkg = parseAkgAlergiObj(mv.akg_alergi);
            if (Object.keys(mvAkg).length > 0) {
                akgAlergiByMenu[mk] = mvAkg;
                Object.keys(mvAkg).forEach((k) => {
                    const j = extractCleanJenis(k);
                    if (j) {
                        const data = mvAkg[k];
                        const pkE = Number(data?.akg_pk?.energi ?? data?.pk?.energi ?? 0);
                        const pbE = Number(data?.akg_pb?.energi ?? data?.pb?.energi ?? 0);
                        const pkP = Number(data?.akg_pk?.protein ?? data?.pk?.protein ?? 0);
                        const pbP = Number(data?.akg_pb?.protein ?? data?.pb?.protein ?? 0);
                        if (pkE > 0 || pbE > 0 || pkP > 0 || pbP > 0) {
                            const entry = ensureAlergiEntry(j);
                            if (!entry.penggantiByMenu[mk]) entry.penggantiByMenu[mk] = {};
                        }
                    }
                });
            }
        });
    }

    ingestSubAlergi(wo.sub_menu_alergi || {}, "menu_1");

    items.forEach((it) => {
        if (it.tipe_porsi === "alergi") {
            const j = extractCleanJenis(it.jenis_alergi);
            if (j) {
                const entry = ensureAlergiEntry(j);
                const key = it.sub_menu_key || "sub_menu_2";
                const mk = it.menu_key || "menu_1";
                if (it.nama_sub_menu && !entry.pengganti[key]) {
                    entry.pengganti[key] = it.nama_sub_menu;
                }
                if (it.nama_sub_menu) {
                    if (!entry.penggantiByMenu[mk]) entry.penggantiByMenu[mk] = {};
                    if (!entry.penggantiByMenu[mk][key]) {
                        entry.penggantiByMenu[mk][key] = it.nama_sub_menu;
                    }
                }
            }
        }
    });

    const safeAkgAlergi = parseAkgAlergiObj(wo.akg_alergi);

    Object.keys(safeAkgAlergi).forEach((k) => {
        const j = extractCleanJenis(k);
        if (j && !alergiMap[j]) {
            const data = safeAkgAlergi[k];
            const pkE = Number(data?.akg_pk?.energi ?? data?.pk?.energi ?? 0);
            const pbE = Number(data?.akg_pb?.energi ?? data?.pb?.energi ?? 0);
            const pkP = Number(data?.akg_pk?.protein ?? data?.pk?.protein ?? 0);
            const pbP = Number(data?.akg_pb?.protein ?? data?.pb?.protein ?? 0);
            if (pkE > 0 || pbE > 0 || pkP > 0 || pbP > 0) {
                ensureAlergiEntry(j);
            }
        }
    });

    const varianAlergiList = Object.values(alergiMap)
        .flatMap((al) => {
            let specificAkg = safeAkgAlergi[al.jenis];
            if (!specificAkg) {
                const found = Object.entries(safeAkgAlergi).find(([k]) =>
                    matchAllergyKey(k, al.jenis),
                );
                if (found) specificAkg = found[1];
            }

            if (typeof specificAkg === "string") {
                try {
                    specificAkg = JSON.parse(specificAkg);
                } catch {
                    specificAkg = null;
                }
            }

            let baseTempPK = null;
            let baseTempPB = null;
            if (specificAkg && typeof specificAkg === "object") {
                const rawPK =
                    specificAkg.pk !== undefined
                        ? specificAkg.pk
                        : specificAkg.akg_pk !== undefined
                          ? specificAkg.akg_pk
                          : specificAkg.energi_pk !== undefined
                            ? specificAkg
                            : null;
                const rawPB =
                    specificAkg.pb !== undefined
                        ? specificAkg.pb
                        : specificAkg.akg_pb !== undefined
                          ? specificAkg.akg_pb
                          : specificAkg.energi_pb !== undefined
                            ? specificAkg
                            : null;
                if (rawPK && typeof rawPK === "object") {
                    baseTempPK = normalizeAkgObj(rawPK, {}, "pk");
                }
                if (rawPB && typeof rawPB === "object") {
                    baseTempPB = normalizeAkgObj(rawPB, {}, "pb");
                }
            }

            if (normalMenusPerMenu.length > 1) {
                const explicitKeys = Object.keys(al.penggantiByMenu || {});
                const targetMenus =
                    explicitKeys.length > 0
                        ? normalMenusPerMenu.filter((nm) => explicitKeys.includes(nm.menuKey))
                        : [normalMenusPerMenu[0]];
                const resolvedTargets = targetMenus.length > 0 ? targetMenus : [normalMenusPerMenu[0]];

                return resolvedTargets.map((nm) => {
                    const menuPengganti = al.penggantiByMenu?.[nm.menuKey] || al.pengganti || {};
                    const menuList = nm.subMenus
                        .map((baseName, idx) => {
                            const subKey = `sub_menu_${idx + 1}`;
                            return menuPengganti[subKey] || baseName || "";
                        })
                        .filter(Boolean);

                    const menuAkgMap = akgAlergiByMenu[nm.menuKey] || {};
                    let menuSpecAkg = menuAkgMap[al.jenis];
                    if (!menuSpecAkg) {
                        const foundM = Object.entries(menuAkgMap).find(([k]) =>
                            matchAllergyKey(k, al.jenis),
                        );
                        if (foundM) menuSpecAkg = foundM[1];
                    }
                    let menuSpecPK = baseTempPK;
                    let menuSpecPB = baseTempPB;
                    if (menuSpecAkg && typeof menuSpecAkg === "object") {
                        const rPK = menuSpecAkg.pk ?? menuSpecAkg.akg_pk ?? (menuSpecAkg.energi_pk !== undefined ? menuSpecAkg : null);
                        const rPB = menuSpecAkg.pb ?? menuSpecAkg.akg_pb ?? (menuSpecAkg.energi_pb !== undefined ? menuSpecAkg : null);
                        if (rPK && typeof rPK === "object") menuSpecPK = normalizeAkgObj(rPK, {}, "pk");
                        if (rPB && typeof rPB === "object") menuSpecPB = normalizeAkgObj(rPB, {}, "pb");
                    }

                    const menuAlergiItems = items.filter(
                        (it) =>
                            it.tipe_porsi === "alergi" &&
                            matchAllergyKey(it.jenis_alergi, al.jenis) &&
                            (it.menu_key || "menu_1") === nm.menuKey,
                    );
                    let tempPK =
                        menuAlergiItems.length > 0
                            ? sumNutrisiFromItems(menuAlergiItems, "nutrisi_pk", "pk")
                            : menuSpecPK;
                    let tempPB =
                        menuAlergiItems.length > 0
                            ? sumNutrisiFromItems(menuAlergiItems, "nutrisi_pb", "pb")
                            : menuSpecPB;
                    if (!hasNutrisi(tempPK)) tempPK = menuSpecPK;
                    if (!hasNutrisi(tempPB)) tempPB = menuSpecPB;

                    return {
                        jenis: al.jenis,
                        menuLabel: nm.label,
                        menuNama: nm.namaMenu,
                        menuList: menuList.length > 0 ? menuList : nm.subMenus,
                        akgPK: tempPK || { energi: 0, protein: 0, lemak: 0, karbohidrat: 0, serat: 0 },
                        akgPB: tempPB || { energi: 0, protein: 0, lemak: 0, karbohidrat: 0, serat: 0 },
                        hasPK: hasNutrisi(tempPK),
                        hasPB: hasNutrisi(tempPB),
                    };
                });
            }

            const menuList = subMenuNormalList
                .map((baseName, idx) => {
                    const subKey = `sub_menu_${idx + 1}`;
                    return al.pengganti[subKey] || baseName || "";
                })
                .filter(Boolean);

            const hasPK = hasNutrisi(baseTempPK);
            const hasPB = hasNutrisi(baseTempPB);

            return [
                {
                    jenis: al.jenis,
                    menuLabel: "",
                    menuNama: "",
                    menuList: menuList.length > 0 ? menuList : subMenuNormalList,
                    akgPK: baseTempPK || { energi: 0, protein: 0, lemak: 0, karbohidrat: 0, serat: 0 },
                    akgPB: baseTempPB || { energi: 0, protein: 0, lemak: 0, karbohidrat: 0, serat: 0 },
                    hasPK,
                    hasPB,
                },
            ];
        })
        .filter((al) => al.hasPK || al.hasPB || (al.menuList && al.menuList.length > 0));

    const fmt = (n) => Number(n || 0).toLocaleString("id-ID");

    // Format Nama Kelompok text persis seperti contoh-laporan-mingguan.pdf + detail porsi tambahan
    const kelompokLines = [
        "Rincian Pembagian Penyaluran MBG Kepada Penerima Manfaat",
        `Porsi Utama (PM): ${fmt(totalPorsi)} Porsi (PK: ${fmt(totalPkUtama)}, PB: ${fmt(totalPbUtama)}) dengan rincian:`,
        "",
        `Sekolah: ${sekolahList.length} Sekolah dengan ${fmt(totalSekolahPorsi)} Porsi`,
    ];

    sekolahList.forEach((s) => {
        kelompokLines.push(
            `- ${s.nama} (Siswa: ${fmt(s.siswa)} + Guru: ${fmt(s.guru)} + Tendik: ${fmt(s.tendik)} = ${fmt(s.totalPorsi)} Porsi)`,
        );
    });

    kelompokLines.push("");
    kelompokLines.push(
        `Posyandu 3B (Bumil, Busui, Balita): ${posyanduList.length} Posyandu dengan ${fmt(totalPosyanduPorsi)} Porsi`,
    );
    if (posyanduList.length > 0) {
        posyanduList.forEach((p) => {
            kelompokLines.push(
                `- ${p.nama} (Bumil: ${fmt(p.bumil)} + Busui: ${fmt(p.busui)} + Balita: ${fmt(p.balita)} = ${fmt(p.totalPorsi)} Porsi)`,
            );
        });
    } else {
        kelompokLines.push("- Tidak ada jadwal pendistribusian ke Posyandu 3B");
    }

    kelompokLines.push("");
    kelompokLines.push(
        `Porsi Tambahan Produksi: +${fmt(porsiTambahan.total)} Porsi (PK: ${fmt(porsiTambahan.totalPk)}, PB: ${fmt(porsiTambahan.totalPb)})`,
    );
    kelompokLines.push(
        `- Uji Organoleptik: ${fmt(porsiTambahan.organoleptik)} Porsi (PK: ${fmt(porsiTambahan.organoleptikPk)}, PB: ${fmt(porsiTambahan.organoleptikPb)})`,
    );
    kelompokLines.push(
        `- Sampel Makanan: ${fmt(porsiTambahan.sampel)} Porsi (PK: ${fmt(porsiTambahan.sampelPk)}, PB: ${fmt(porsiTambahan.sampelPb)})`,
    );
    kelompokLines.push(
        `- Buffer / Cadangan: ${fmt(porsiTambahan.buffer)} Porsi (PK: ${fmt(porsiTambahan.bufferPk)}, PB: ${fmt(porsiTambahan.bufferPb)})`,
    );
    kelompokLines.push("");
    kelompokLines.push(`Total Porsi Produksi Akhir: ${fmt(totalPorsiAkhir)} Porsi`);

    // Format Jenis Menu text persis seperti contoh-laporan-mingguan.pdf
    const sasaranHeader =
        posyanduList.length > 0
            ? "Menu MBG Sekolah dan 3B (Bumil, Busui, Balita)"
            : "Menu MBG Sekolah";

    const menuLines = [sasaranHeader, "", "Porsi Menu Normal"];

    const pushGizi = (label, akg) => {
        menuLines.push(label);
        menuLines.push(`- Energi: ${formatGiziAngka(akg.energi)} Kkal`);
        menuLines.push(`- Protein: ${formatGiziAngka(akg.protein)} gr`);
        menuLines.push(`- Lemak: ${formatGiziAngka(akg.lemak)} gr`);
        menuLines.push(`- Karbohidrat: ${formatGiziAngka(akg.karbohidrat)} gr`);
        menuLines.push(`- Serat: ${formatGiziAngka(akg.serat)} gr`);
    };

    if (normalMenusPerMenu.length > 1) {
        normalMenusPerMenu.forEach((nm, idx) => {
            if (idx > 0) menuLines.push("");
            menuLines.push(`${nm.label}: ${nm.namaMenu}`);
            if (nm.hasPK || !nm.hasPB) {
                menuLines.push(`Menu Normal (${nm.label}) Porsi Kecil:`);
                nm.subMenus.forEach((m) => menuLines.push(`- ${m}`));
                pushGizi(`Kandungan Gizi ${nm.label} Porsi Kecil:`, nm.akgPK);
            }
            if (nm.hasPB) {
                if (nm.hasPK) menuLines.push("");
                menuLines.push(`Menu Normal (${nm.label}) Porsi Besar:`);
                nm.subMenus.forEach((m) => menuLines.push(`- ${m}`));
                pushGizi(`Kandungan Gizi ${nm.label} Porsi Besar:`, nm.akgPB);
            }
        });
    } else {
        if (hasNormalPK || !hasNormalPB) {
            menuLines.push("Menu Normal Porsi Kecil:");
            subMenuNormalList.forEach((m) => menuLines.push(`- ${m}`));
            pushGizi("Kandungan Gizi Menu Normal Porsi Kecil:", akgPK);
        }
        if (hasNormalPB) {
            if (hasNormalPK) menuLines.push("");
            menuLines.push("Menu Normal Porsi Besar:");
            subMenuNormalList.forEach((m) => menuLines.push(`- ${m}`));
            pushGizi("Kandungan Gizi Menu Normal Porsi Besar:", akgPB);
        }
    }

    varianAlergiList.forEach((al) => {
        menuLines.push("");
        menuLines.push(
            al.menuLabel
                ? `Porsi Menu Alergi ${al.jenis} (${al.menuLabel})`
                : `Porsi Menu Alergi ${al.jenis}`,
        );
        if (al.hasPK) {
            menuLines.push(`Menu Alergi ${al.jenis} Porsi Kecil:`);
            al.menuList.forEach((m) => menuLines.push(`- ${m}`));
            pushGizi(`Kandungan Gizi Menu Alergi ${al.jenis} Porsi Kecil:`, al.akgPK);
        }
        if (al.hasPB) {
            if (al.hasPK) menuLines.push("");
            menuLines.push(`Menu Alergi ${al.jenis} Porsi Besar:`);
            al.menuList.forEach((m) => menuLines.push(`- ${m}`));
            pushGizi(`Kandungan Gizi Menu Alergi ${al.jenis} Porsi Besar:`, al.akgPB);
        }
    });

    return {
        sekolahList,
        posyanduList,
        totalSekolahPorsi,
        totalPosyanduPorsi,
        totalSiswa,
        totalGuru,
        totalTendik,
        totalBumil,
        totalBusui,
        totalBalita,
        totalPorsi,
        totalPkUtama,
        totalPbUtama,
        totalAlergi,
        porsiTambahan,
        totalPorsiAkhir,
        subMenuNormalList,
        normalMenusPerMenu,
        porsiPerMenu:
            normalMenusPerMenu.length > 1
                ? normalMenusPerMenu.map((nm) => {
                      const st = menuStatsMap[nm.menuKey] || { total: 0, pk: 0, pb: 0 };
                      const useRaw = nm.rawTotalPm !== null && nm.rawTotalPm > 0;
                      return {
                          menuKey: nm.menuKey,
                          label: nm.label,
                          namaMenu: nm.namaMenu,
                          total: useRaw ? nm.rawTotalPm : st.total,
                          pk: useRaw && nm.rawTotalPk !== null ? nm.rawTotalPk : st.pk,
                          pb: useRaw && nm.rawTotalPb !== null ? nm.rawTotalPb : st.pb,
                      };
                  })
                : [],
        akgPK,
        akgPB,
        hasNormalPK,
        hasNormalPB,
        varianAlergiList,
        namaKelompokText: kelompokLines.join("\n"),
        jenisMenuText: menuLines.join("\n"),
    };
}

async function urlToJpegDataUrl(url) {
    if (!url) return null;
    try {
        const res = await fetch(url, { credentials: "same-origin" });
        if (!res.ok) return null;
        const blob = await res.blob();
        const objectUrl = URL.createObjectURL(blob);
        try {
            const img = await new Promise((resolve, reject) => {
                const el = new Image();
                el.onload = () => resolve(el);
                el.onerror = reject;
                el.src = objectUrl;
            });
            const canvas = document.createElement("canvas");
            const maxW = 1000;
            const scale = img.width > maxW ? maxW / img.width : 1;
            canvas.width = Math.round(img.width * scale);
            canvas.height = Math.round(img.height * scale);
            const ctx = canvas.getContext("2d");
            ctx.fillStyle = "#ffffff";
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            return canvas.toDataURL("image/jpeg", 0.85);
        } finally {
            URL.revokeObjectURL(objectUrl);
        }
    } catch {
        return null;
    }
}

/**
 * Generate PDF Laporan Mingguan persis format contoh-laporan-mingguan.pdf
 */
export async function generateLaporanMingguanPdf({
    startDate,
    endDate,
    periodeNomor = null,
    unitSppg,
    kopConfig,
    kelompokList = [],
    workOrders = [],
    baseHariKe = 1,
    latarBelakangParagraphs = [],
    tujuanList = [],
    sasaranIntro = "",
    persiapanIntro = "",
    persiapanList = [],
    penutupText = "",
    woNotesMap = {},
    kendalaRows = [],
    skipLogoConfirm = false,
}) {
    if (!skipLogoConfirm) {
        const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri"], "Laporan Mingguan PDF");
        if (!confirmed) return null;
    }
    const resolvedCoverLogo = await resolveLogoForExport("kop_kiri", {
        fallbackDataUrl: LOGO_BGN_BASE64,
        enforceRequired: false,
    });

    const doc = new jsPDF({
        orientation: "portrait",
        unit: "mm",
        format: "a4",
    });

    const pageWidth = doc.internal.pageSize.getWidth(); // 210
    const pageHeight = doc.internal.pageSize.getHeight(); // 297
    const marginX = 25;
    const marginTop = 25;
    const marginBottom = 25;
    const contentWidth = pageWidth - marginX * 2; // 160
    const maxY = pageHeight - marginBottom;

    const namaSppgDb =
        unitSppg?.nama ||
        kopConfig?.nama_unit ||
        "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)";
    const namaSppgUpper = String(namaSppgDb).toUpperCase();

    const periodeText = formatRentangPeriode(startDate, endDate);
    const periodeTextUpper = periodeText.toUpperCase();

    const sasaran = buildSasaranSummary(kelompokList, unitSppg);

    // Helper tulis satu baris rata kanan-kiri (justify) atau rata kiri
    const drawJustifiedLine = (lineWords, xStart, yPos, targetW, justify = true) => {
        if (!lineWords.length) return;
        if (!justify || lineWords.length === 1) {
            doc.text(lineWords.join(" "), xStart, yPos);
            return;
        }
        const wordsWidth = lineWords.reduce(
            (sum, w) => sum + doc.getTextWidth(w),
            0,
        );
        const gapW = Math.max(
            doc.getTextWidth(" "),
            (targetW - wordsWidth) / (lineWords.length - 1),
        );
        let curX = xStart;
        for (let idx = 0; idx < lineWords.length; idx++) {
            const w = lineWords[idx];
            doc.text(w, curX, yPos);
            curX += doc.getTextWidth(w) + gapW;
        }
    };

    // Helper tulis paragraf dengan indentasi baris pertama, rata kanan-kiri, dan page break otomatis
    const writeIndentedParagraph = (text, startY, indent = 12, lineHeight = 5.5) => {
        let y = startY;
        doc.setFont("times", "normal");
        doc.setFontSize(11);
        const words = String(text || "")
            .trim()
            .split(/\s+/)
            .filter(Boolean);
        if (!words.length) return y;

        const firstLineWidth = contentWidth - indent;
        let lineWords = [];
        let isFirst = true;

        for (let i = 0; i < words.length; i++) {
            const word = words[i];
            const testLine = lineWords.length
                ? `${lineWords.join(" ")} ${word}`
                : word;
            const limitW = isFirst ? firstLineWidth : contentWidth;

            if (doc.getTextWidth(testLine) > limitW && lineWords.length > 0) {
                if (y > maxY) {
                    doc.addPage();
                    y = marginTop;
                }
                drawJustifiedLine(
                    lineWords,
                    isFirst ? marginX + indent : marginX,
                    y,
                    limitW,
                    true,
                );
                y += lineHeight;
                lineWords = [word];
                isFirst = false;
            } else {
                lineWords.push(word);
            }
        }

        if (lineWords.length > 0) {
            if (y > maxY) {
                doc.addPage();
                y = marginTop;
            }
            const limitW = isFirst ? firstLineWidth : contentWidth;
            drawJustifiedLine(
                lineWords,
                isFirst ? marginX + indent : marginX,
                y,
                limitW,
                false,
            );
            y += lineHeight;
        }
        return y;
    };

    const writeWrappedLines = (text, x, startY, maxW, lineHeight = 5.5) => {
        let y = startY;
        const words = String(text || "")
            .trim()
            .split(/\s+/)
            .filter(Boolean);
        if (!words.length) return y;

        let lineWords = [];
        for (let i = 0; i < words.length; i++) {
            const word = words[i];
            const testLine = lineWords.length
                ? `${lineWords.join(" ")} ${word}`
                : word;
            if (doc.getTextWidth(testLine) > maxW && lineWords.length > 0) {
                if (y > maxY) {
                    doc.addPage();
                    y = marginTop;
                }
                drawJustifiedLine(lineWords, x, y, maxW, true);
                y += lineHeight;
                lineWords = [word];
            } else {
                lineWords.push(word);
            }
        }

        if (lineWords.length > 0) {
            if (y > maxY) {
                doc.addPage();
                y = marginTop;
            }
            drawJustifiedLine(lineWords, x, y, maxW, false);
            y += lineHeight;
        }
        return y;
    };

    // =========================================================================
    // HALAMAN 1: COVER / SAMPUL
    // =========================================================================
    doc.setFont("times", "bold");
    doc.setFontSize(11.5);
    doc.setTextColor(0, 0, 0);
    doc.text(
        "LAPORAN PELAKSANAAN PROGRAM MAKAN BERGIZI GRATIS",
        pageWidth / 2,
        34,
        { align: "center" },
    );
    doc.text("SATUAN PELAYANAN PEMENUHAN GIZI", pageWidth / 2, 41, {
        align: "center",
    });
    doc.text(namaSppgUpper, pageWidth / 2, 48, { align: "center" });

    // Logo di tengah sampul (kosong / clear bila belum diisi)
    if (resolvedCoverLogo?.dataUrl && !resolvedCoverLogo?.isBlank) {
        try {
            const logoSize = 84;
            doc.addImage(
                resolvedCoverLogo.dataUrl,
                resolvedCoverLogo.format,
                (pageWidth - logoSize) / 2,
                98,
                logoSize,
                logoSize,
            );
        } catch {
            // Skip jika logo gagal dimuat
        }
    }

    doc.setFont("times", "bold");
    doc.setFontSize(11.5);
    doc.text("LAPORAN MINGGUAN", pageWidth / 2, 248, { align: "center" });
    doc.text(`PERIODE ${periodeTextUpper}`, pageWidth / 2, 255, {
        align: "center",
    });

    // =========================================================================
    // HALAMAN 2+: BAB I PENDAHULUAN
    // =========================================================================
    doc.addPage();
    let y = marginTop;

    doc.setFont("times", "bold");
    doc.setFontSize(12);
    doc.text("BAB I", pageWidth / 2, y, { align: "center" });
    y += 6;
    doc.text("PENDAHULUAN", pageWidth / 2, y, { align: "center" });
    y += 12;

    // a. Latar Belakang
    doc.setFont("times", "bold");
    doc.setFontSize(11);
    doc.text("a.  Latar Belakang", marginX, y);
    y += 6.5;

    for (const para of latarBelakangParagraphs) {
        if (!para || !para.trim()) continue;
        y = writeIndentedParagraph(para.trim(), y, 12, 5.5);
        y += 2;
    }

    // b. Tujuan
    y += 3;
    if (y > maxY - 25) {
        doc.addPage();
        y = marginTop;
    }
    doc.setFont("times", "bold");
    doc.setFontSize(11);
    doc.text("b.  Tujuan", marginX, y);
    y += 6.5;

    doc.setFont("times", "normal");
    doc.text("Program ini bertujuan untuk:", marginX + 6, y);
    y += 6;

    tujuanList.forEach((item, idx) => {
        if (y > maxY - 8) {
            doc.addPage();
            y = marginTop;
        }
        doc.text(`${idx + 1}.`, marginX + 12, y);
        y = writeWrappedLines(item, marginX + 18, y, contentWidth - 18, 5.5);
        y += 0.5;
    });

    // c. Sasaran
    y += 4;
    if (y > maxY - 25) {
        doc.addPage();
        y = marginTop;
    }
    doc.setFont("times", "bold");
    doc.setFontSize(11);
    doc.text("c.  Sasaran", marginX, y);
    y += 6.5;

    y = writeIndentedParagraph(sasaranIntro, y, 12, 5.5);
    y += 3;

    // 1. Kelompok Sekolah
    const sekolahBody = sasaran.sekolahList.map((s, idx) => [
        String(idx + 1),
        s.nama,
        String(s.siswa),
        String(s.guru),
        String(s.tendik),
        String(s.total),
    ]);
    sekolahBody.push([
        {
            content: "Total Penerima Manfaat Sekolah",
            colSpan: 5,
            styles: { halign: "right", fontStyle: "bold" },
        },
        {
            content: String(sasaran.totalSekolah),
            styles: { halign: "center", fontStyle: "bold" },
        },
    ]);

    const estSekolahH = 16 + sekolahBody.length * 6.5;
    if (
        (y + estSekolahH > maxY && estSekolahH <= maxY - marginTop) ||
        y > maxY - 30
    ) {
        doc.addPage();
        y = marginTop;
    }
    doc.setFont("times", "normal");
    doc.setFontSize(11);
    doc.text("1.  Kelompok Sekolah", marginX + 6, y);
    y += 3.5;

    autoTable(doc, {
        startY: y,
        margin: { left: marginX + 6, right: marginX, top: marginTop, bottom: marginBottom },
        theme: "grid",
        rowPageBreak: "avoid",
        styles: {
            font: "times",
            fontSize: 9.5,
            textColor: [0, 0, 0],
            lineColor: [0, 0, 0],
            lineWidth: 0.2,
            cellPadding: 1.3,
            valign: "middle",
        },
        headStyles: {
            fillColor: [255, 255, 255],
            textColor: [0, 0, 0],
            fontStyle: "bold",
            halign: "center",
            valign: "middle",
        },
        head: [
            [
                { content: "No", rowSpan: 2, styles: { halign: "center", valign: "middle" } },
                { content: "Nama Kelompok", rowSpan: 2, styles: { halign: "center", valign: "middle" } },
                { content: "Jumlah Penerima Manfaat", colSpan: 3, styles: { halign: "center" } },
                { content: "Jumlah\nPM", rowSpan: 2, styles: { halign: "center", valign: "middle" } },
            ],
            [
                { content: "Siswa", styles: { halign: "center" } },
                { content: "Guru", styles: { halign: "center" } },
                { content: "Tendik", styles: { halign: "center" } },
            ],
        ],
        body: sekolahBody,
        columnStyles: {
            0: { cellWidth: 10, halign: "center" },
            1: { cellWidth: 56, halign: "left" },
            2: { cellWidth: 22, halign: "center" },
            3: { cellWidth: 22, halign: "center" },
            4: { cellWidth: 22, halign: "center" },
            5: { cellWidth: 22, halign: "center" },
        },
    });

    y = doc.lastAutoTable.finalY + 7;

    // 2. Kelompok Posyandu 3B
    if (sasaran.posyanduList.length > 0) {
        const posyanduBody = sasaran.posyanduList.map((p, idx) => [
            String(idx + 1),
            p.nama,
            String(p.bumil),
            String(p.busui),
            String(p.balita),
            String(p.total),
        ]);
        posyanduBody.push([
            {
                content: "Total Penerima Manfaat Posyandu 3B",
                colSpan: 5,
                styles: { halign: "right", fontStyle: "bold" },
            },
            {
                content: String(sasaran.totalPosyandu),
                styles: { halign: "center", fontStyle: "bold" },
            },
        ]);

        const estPosyanduH = 16 + posyanduBody.length * 6.5;
        if (
            (y + estPosyanduH > maxY && estPosyanduH <= maxY - marginTop) ||
            y > maxY - 30
        ) {
            doc.addPage();
            y = marginTop;
        }
        doc.setFont("times", "normal");
        doc.setFontSize(11);
        doc.text("2.  Kelompok Posyandu 3B", marginX + 6, y);
        y += 3.5;

        autoTable(doc, {
            startY: y,
            margin: { left: marginX + 6, right: marginX, top: marginTop, bottom: marginBottom },
            theme: "grid",
            rowPageBreak: "avoid",
            styles: {
                font: "times",
                fontSize: 9.5,
                textColor: [0, 0, 0],
                lineColor: [0, 0, 0],
                lineWidth: 0.2,
                cellPadding: 1.3,
                valign: "middle",
            },
            headStyles: {
                fillColor: [255, 255, 255],
                textColor: [0, 0, 0],
                fontStyle: "bold",
                halign: "center",
                valign: "middle",
            },
            head: [
                [
                    { content: "No", rowSpan: 2, styles: { halign: "center", valign: "middle" } },
                    { content: "Nama Kelompok", rowSpan: 2, styles: { halign: "center", valign: "middle" } },
                    { content: "Jumlah Penerima Manfaat", colSpan: 3, styles: { halign: "center" } },
                    { content: "Jumlah\nPM", rowSpan: 2, styles: { halign: "center", valign: "middle" } },
                ],
                [
                    { content: "Bumil", styles: { halign: "center" } },
                    { content: "Busui", styles: { halign: "center" } },
                    { content: "Balita", styles: { halign: "center" } },
                ],
            ],
            body: posyanduBody,
            columnStyles: {
                0: { cellWidth: 10, halign: "center" },
                1: { cellWidth: 56, halign: "left" },
                2: { cellWidth: 22, halign: "center" },
                3: { cellWidth: 22, halign: "center" },
                4: { cellWidth: 22, halign: "center" },
                5: { cellWidth: 22, halign: "center" },
            },
        });
    }

    // =========================================================================
    // BAB II: PELAKSANAAN KEGIATAN
    // =========================================================================
    doc.addPage();
    y = marginTop;

    doc.setFont("times", "bold");
    doc.setFontSize(12);
    doc.text("BAB II", pageWidth / 2, y, { align: "center" });
    y += 6;
    doc.text("PELAKSANAAN KEGIATAN", pageWidth / 2, y, { align: "center" });
    y += 12;

    // a. Persiapan
    doc.setFont("times", "bold");
    doc.setFontSize(11);
    doc.text("a.  Persiapan", marginX, y);
    y += 6.5;

    y = writeIndentedParagraph(persiapanIntro, y, 12, 5.5);
    y += 2;
    doc.setFont("times", "normal");
    doc.text("Rangkaian kegiatan meliputi:", marginX + 6, y);
    y += 6;

    persiapanList.forEach((item, idx) => {
        if (y > maxY - 8) {
            doc.addPage();
            y = marginTop;
        }
        doc.text(`${idx + 1}.`, marginX + 12, y);
        y = writeWrappedLines(item, marginX + 18, y, contentWidth - 18, 5.5);
        y += 0.5;
    });

    // b. Pelaksanaan
    y += 4;
    if (y > maxY - 30) {
        doc.addPage();
        y = marginTop;
    }
    doc.setFont("times", "bold");
    doc.setFontSize(11);
    doc.text("b.  Pelaksanaan", marginX, y);
    y += 6.5;

    const pelaksanaanIntro = `Kegiatan pemberian makan bergizi gratis dilaksanakan pada tanggal ${periodeText}. Selama kegiatan penerima manfaat menerima makanan bergizi yang telah disusun sesuai dengan pedoman gizi seimbang. Berikut rincian pelaksanaannya:`;
    y = writeIndentedParagraph(pelaksanaanIntro, y, 12, 5.5);
    y += 3;

    // 1. Kelompok Penerima Manfaat Program MBG
    const kpmRows = sasaran.allList.map((k, idx) => [
        String(idx + 1),
        k.nama,
        k.kabupaten,
        k.desa,
    ]);

    const estKpmH = 14 + Math.max(1, kpmRows.length) * 6.5;
    if (
        (y + estKpmH > maxY && estKpmH <= maxY - marginTop) ||
        y > maxY - 25
    ) {
        doc.addPage();
        y = marginTop;
    }
    doc.setFont("times", "normal");
    doc.setFontSize(11);
    doc.text("1.  Kelompok Penerima Manfaat Program MBG", marginX + 6, y);
    y += 3.5;

    autoTable(doc, {
        startY: y,
        margin: { left: marginX + 6, right: marginX, top: marginTop, bottom: marginBottom },
        theme: "grid",
        rowPageBreak: "avoid",
        styles: {
            font: "times",
            fontSize: 9.5,
            textColor: [0, 0, 0],
            lineColor: [0, 0, 0],
            lineWidth: 0.2,
            cellPadding: 1.3,
            valign: "middle",
        },
        headStyles: {
            fillColor: [255, 255, 255],
            textColor: [0, 0, 0],
            fontStyle: "bold",
            halign: "center",
        },
        head: [["No", "Nama Kelompok", "Kabupaten/Kota", "Alamat/Desa"]],
        body: kpmRows.length > 0 ? kpmRows : [["-", "Belum ada kelompok penerima manfaat", "-", "-"]],
        columnStyles: {
            0: { cellWidth: 10, halign: "center" },
            1: { cellWidth: 68, halign: "left" },
            2: { cellWidth: 38, halign: "center" },
            3: { cellWidth: 38, halign: "center" },
        },
    });

    // 2. Menu MBG yang Diberikan (Halaman Khusus Landscape A4 agar Tabel Rinci Rapi)
    const landMarginX = 14;
    const landMarginTop = 9;
    const landMarginBottom = 9;
    const landPageW = 297;
    const landContentW = landPageW - landMarginX * 2; // 269 mm

    doc.addPage("a4", "landscape");
    y = landMarginTop + 3;
    doc.setFont("times", "normal");
    doc.setFontSize(10.5);
    doc.text("2.  Menu MBG yang Diberikan", landMarginX, y);
    y += 3.5;

    const parsedWos = (workOrders || []).map((wo, idx) => {
        const parsed = parseWorkOrderForWeekly(wo);
        const hariKe = Number(baseHariKe || 1) + idx;
        const ket = woNotesMap[wo.id]?.ket || "Nihil";
        return {
            wo,
            parsed,
            hariKe,
            ket,
        };
    });

    const fmtNum = (n) => Number(n || 0).toLocaleString("id-ID");
    const formatGiziBlock = (akg) =>
        [
            `• Energi: ${formatGiziAngka(akg?.energi)} Kkal`,
            `• Protein: ${formatGiziAngka(akg?.protein)} gr`,
            `• Lemak: ${formatGiziAngka(akg?.lemak)} gr`,
            `• Karbohidrat: ${formatGiziAngka(akg?.karbohidrat)} gr`,
            `• Serat: ${formatGiziAngka(akg?.serat)} gr`,
        ].join("\n");

    if (parsedWos.length === 0) {
        autoTable(doc, {
            startY: y,
            margin: {
                left: landMarginX,
                right: landMarginX,
                top: landMarginTop,
                bottom: landMarginBottom,
            },
            tableWidth: landContentW,
            theme: "grid",
            styles: {
                font: "times",
                fontSize: 10,
                textColor: [0, 0, 0],
                lineColor: [0, 0, 0],
                lineWidth: 0.2,
                cellPadding: 3,
                halign: "center",
            },
            head: [["No", "Hari/Tanggal", "Hari Ke-", "Keterangan"]],
            body: [
                [
                    "-",
                    "-",
                    "-",
                    "Tidak ada data Work Order pada rentang tanggal yang dipilih.",
                ],
            ],
        });
    } else {
        for (let i = 0; i < parsedWos.length; i++) {
            const { wo, parsed, hariKe, ket } = parsedWos[i];
            if (i > 0) {
                doc.addPage("a4", "landscape");
                y = landMarginTop;
            }

            // A. Header Bar Hari Operasional (269 mm)
            autoTable(doc, {
                startY: y,
                margin: {
                    left: landMarginX,
                    right: landMarginX,
                    top: landMarginTop,
                    bottom: landMarginBottom,
                },
                tableWidth: landContentW,
                theme: "grid",
                styles: {
                    font: "times",
                    fontSize: 8,
                    textColor: [0, 0, 0],
                    lineColor: [0, 0, 0],
                    lineWidth: 0.2,
                    cellPadding: { top: 0.9, right: 1.2, bottom: 0.9, left: 1.2 },
                    valign: "middle",
                },
                headStyles: {
                    fillColor: [241, 245, 249],
                    textColor: [0, 0, 0],
                    fontStyle: "bold",
                    halign: "center",
                    valign: "middle",
                },
                head: [
                    [
                        { content: "No", rowSpan: 2 },
                        { content: "Hari / Tanggal Pemberian", rowSpan: 2 },
                        { content: "Hari Ke-", rowSpan: 2 },
                        { content: "Nomor Work Order", rowSpan: 2 },
                        { content: "Ringkasan Total Porsi", colSpan: 3 },
                        { content: "Ket", rowSpan: 2 },
                    ],
                    ["Porsi Utama", "Tambahan", "Porsi Akhir"],
                ],
                body: [
                    [
                        { content: String(i + 1), styles: { halign: "center", fontStyle: "bold" } },
                        { content: formatTanggalIndo(wo.tanggal_distribusi), styles: { fontStyle: "bold" } },
                        { content: String(hariKe), styles: { halign: "center", fontStyle: "bold" } },
                        { content: wo.nomor_wo || "-", styles: { halign: "center" } },
                        { content: fmtNum(parsed.totalPorsi), styles: { halign: "center", fontStyle: "bold" } },
                        { content: `+${fmtNum(parsed.porsiTambahan?.total)}`, styles: { halign: "center", fontStyle: "bold" } },
                        { content: fmtNum(parsed.totalPorsiAkhir), styles: { halign: "center", fontStyle: "bold" } },
                        { content: ket, styles: { halign: "center" } },
                    ],
                ],
                columnStyles: {
                    0: { cellWidth: 10 },
                    1: { cellWidth: 50 },
                    2: { cellWidth: 20 },
                    3: { cellWidth: 48 },
                    4: { cellWidth: 37 },
                    5: { cellWidth: 37 },
                    6: { cellWidth: 37 },
                    7: { cellWidth: 30 },
                },
            });

            const sideStartY = doc.lastAutoTable.finalY + 2;
            const startPage = doc.getNumberOfPages();
            const leftW = 154;
            const gapW = 5;
            const rightW = landContentW - leftW - gapW; // 110 mm
            const rightX = landMarginX + leftW + gapW;

            const menuColList = parsed.normalMenusPerMenu || [];
            const menuColCount = menuColList.length;
            const isMultiMenuDay = menuColCount > 1;
            const menuLabels = isMultiMenuDay
                ? menuColList.map((nm, i) => nm.label || `Menu ${i + 1}`)
                : [];

            // B1. Tabel Kiri (154 mm): Kelompok Sekolah
            const sekolahRows =
                parsed.sekolahList.length > 0
                    ? parsed.sekolahList.map((s, sIdx) => [
                          String(sIdx + 1),
                          s.nama,
                          ...(isMultiMenuDay
                              ? Array.from({ length: menuColCount }, (_, mIdx) => s.menuCols?.[mIdx] || "-")
                              : []),
                          fmtNum(s.siswa),
                          fmtNum(s.guru),
                          fmtNum(s.tendik),
                          fmtNum(s.totalPorsi),
                      ])
                    : [
                          [
                              "-",
                              "Tidak ada jadwal pengantaran ke Sekolah",
                              ...(isMultiMenuDay ? Array(menuColCount).fill("-") : []),
                              "0",
                              "0",
                              "0",
                              "0",
                          ],
                      ];
            sekolahRows.push([
                {
                    content: `Subtotal Sekolah (${parsed.sekolahList.length} Sekolah)`,
                    colSpan: isMultiMenuDay ? 2 + menuColCount : 2,
                    styles: { fontStyle: "bold", halign: "right", fillColor: [248, 250, 252] },
                },
                { content: fmtNum(parsed.totalSiswa), styles: { fontStyle: "bold", halign: "center", fillColor: [248, 250, 252] } },
                { content: fmtNum(parsed.totalGuru), styles: { fontStyle: "bold", halign: "center", fillColor: [248, 250, 252] } },
                { content: fmtNum(parsed.totalTendik), styles: { fontStyle: "bold", halign: "center", fillColor: [248, 250, 252] } },
                { content: fmtNum(parsed.totalSekolahPorsi), styles: { fontStyle: "bold", halign: "center", fillColor: [248, 250, 252] } },
            ]);

            const sekolahColStyles = {};
            if (isMultiMenuDay) {
                const perMenuW = Number((57 / menuColCount).toFixed(2));
                sekolahColStyles[0] = { cellWidth: 7, halign: "center" };
                sekolahColStyles[1] = { cellWidth: 35, halign: "left" };
                for (let i = 0; i < menuColCount; i++) {
                    sekolahColStyles[2 + i] = { cellWidth: perMenuW, halign: "left" };
                }
                sekolahColStyles[2 + menuColCount] = { cellWidth: 13, halign: "center" };
                sekolahColStyles[3 + menuColCount] = { cellWidth: 13, halign: "center" };
                sekolahColStyles[4 + menuColCount] = { cellWidth: 13, halign: "center" };
                sekolahColStyles[5 + menuColCount] = { cellWidth: 16, halign: "center" };
            } else {
                sekolahColStyles[0] = { cellWidth: 8, halign: "center" };
                sekolahColStyles[1] = { cellWidth: 76, halign: "left" };
                sekolahColStyles[2] = { cellWidth: 17, halign: "center" };
                sekolahColStyles[3] = { cellWidth: 16, halign: "center" };
                sekolahColStyles[4] = { cellWidth: 16, halign: "center" };
                sekolahColStyles[5] = { cellWidth: 21, halign: "center" };
            }

            autoTable(doc, {
                startY: sideStartY,
                margin: {
                    left: landMarginX,
                    right: landPageW - landMarginX - leftW,
                    top: landMarginTop,
                    bottom: landMarginBottom,
                },
                tableWidth: leftW,
                theme: "grid",
                styles: {
                    font: "times",
                    fontSize: isMultiMenuDay ? 6.5 : 7.4,
                    textColor: [0, 0, 0],
                    lineColor: [0, 0, 0],
                    lineWidth: 0.2,
                    cellPadding: { top: 0.65, right: 0.8, bottom: 0.65, left: 0.8 },
                    valign: "middle",
                    overflow: "linebreak",
                },
                headStyles: {
                    fillColor: [241, 245, 249],
                    textColor: [0, 0, 0],
                    fontStyle: "bold",
                    halign: "center",
                    valign: "middle",
                },
                head: [
                    [
                        { content: "No", rowSpan: 2 },
                        { content: `Nama Kelompok Sekolah (${parsed.sekolahList.length} Sekolah)`, rowSpan: 2 },
                        ...(isMultiMenuDay ? [{ content: "Menu Diberikan", colSpan: menuColCount }] : []),
                        { content: "Penerima Manfaat", colSpan: 3 },
                        { content: "Total", rowSpan: 2 },
                    ],
                    [...menuLabels, "Siswa", "Guru", "Tendik"],
                ],
                body: sekolahRows,
                columnStyles: sekolahColStyles,
            });

            const leftEndPage = doc.getNumberOfPages();
            const leftEndY = doc.lastAutoTable.finalY;

            // B2. Tabel Kanan Atas (110 mm): Posyandu 3B
            doc.setPage(startPage);
            const posyanduRows =
                parsed.posyanduList.length > 0
                    ? parsed.posyanduList.map((p, pIdx) => [
                          String(pIdx + 1),
                          p.nama,
                          ...(isMultiMenuDay
                              ? Array.from({ length: menuColCount }, (_, mIdx) => p.menuCols?.[mIdx] || "-")
                              : []),
                          fmtNum(p.bumil),
                          fmtNum(p.busui),
                          fmtNum(p.balita),
                          fmtNum(p.totalPorsi),
                      ])
                    : [
                          [
                              "-",
                              "Tidak ada jadwal ke Posyandu 3B",
                              ...(isMultiMenuDay ? Array(menuColCount).fill("-") : []),
                              "0",
                              "0",
                              "0",
                              "0",
                          ],
                      ];
            posyanduRows.push([
                {
                    content: `Subtotal Posyandu 3B (${parsed.posyanduList.length} Posyandu)`,
                    colSpan: isMultiMenuDay ? 2 + menuColCount : 2,
                    styles: { fontStyle: "bold", halign: "right", fillColor: [248, 250, 252] },
                },
                { content: fmtNum(parsed.totalBumil), styles: { fontStyle: "bold", halign: "center", fillColor: [248, 250, 252] } },
                { content: fmtNum(parsed.totalBusui), styles: { fontStyle: "bold", halign: "center", fillColor: [248, 250, 252] } },
                { content: fmtNum(parsed.totalBalita), styles: { fontStyle: "bold", halign: "center", fillColor: [248, 250, 252] } },
                { content: fmtNum(parsed.totalPosyanduPorsi), styles: { fontStyle: "bold", halign: "center", fillColor: [248, 250, 252] } },
            ]);

            const posyanduColStyles = {};
            if (isMultiMenuDay) {
                const perMenuW = Number((34 / menuColCount).toFixed(2));
                posyanduColStyles[0] = { cellWidth: 7, halign: "center" };
                posyanduColStyles[1] = { cellWidth: 24, halign: "left" };
                for (let i = 0; i < menuColCount; i++) {
                    posyanduColStyles[2 + i] = { cellWidth: perMenuW, halign: "left" };
                }
                posyanduColStyles[2 + menuColCount] = { cellWidth: 11, halign: "center" };
                posyanduColStyles[3 + menuColCount] = { cellWidth: 11, halign: "center" };
                posyanduColStyles[4 + menuColCount] = { cellWidth: 11, halign: "center" };
                posyanduColStyles[5 + menuColCount] = { cellWidth: 12, halign: "center" };
            } else {
                posyanduColStyles[0] = { cellWidth: 8, halign: "center" };
                posyanduColStyles[1] = { cellWidth: 44, halign: "left" };
                posyanduColStyles[2] = { cellWidth: 14, halign: "center" };
                posyanduColStyles[3] = { cellWidth: 14, halign: "center" };
                posyanduColStyles[4] = { cellWidth: 14, halign: "center" };
                posyanduColStyles[5] = { cellWidth: 16, halign: "center" };
            }

            autoTable(doc, {
                startY: sideStartY,
                margin: {
                    left: rightX,
                    right: landMarginX,
                    top: landMarginTop,
                    bottom: landMarginBottom,
                },
                tableWidth: rightW,
                theme: "grid",
                styles: {
                    font: "times",
                    fontSize: isMultiMenuDay ? 6.5 : 7.4,
                    textColor: [0, 0, 0],
                    lineColor: [0, 0, 0],
                    lineWidth: 0.2,
                    cellPadding: { top: 0.65, right: 0.7, bottom: 0.65, left: 0.7 },
                    valign: "middle",
                    overflow: "linebreak",
                },
                headStyles: {
                    fillColor: [241, 245, 249],
                    textColor: [0, 0, 0],
                    fontStyle: "bold",
                    halign: "center",
                    valign: "middle",
                },
                head: [
                    [
                        { content: "No", rowSpan: 2 },
                        { content: "Posyandu 3B", rowSpan: 2 },
                        ...(isMultiMenuDay ? [{ content: "Menu Diberikan", colSpan: menuColCount }] : []),
                        { content: "Sasaran 3B", colSpan: 3 },
                        { content: "Total", rowSpan: 2 },
                    ],
                    [...menuLabels, "Bumil", "Busui", "Balita"],
                ],
                body: posyanduRows,
                columnStyles: posyanduColStyles,
            });

            // B3. Tabel Kanan Bawah (110 mm): Rekap Porsi Utama & Detail Porsi Tambahan
            const pt = parsed.porsiTambahan || {};
            const finalPk = Number(parsed.totalPkUtama || 0) + Number(pt.totalPk || 0);
            const finalPb = Number(parsed.totalPbUtama || 0) + Number(pt.totalPb || 0);

            autoTable(doc, {
                startY: doc.lastAutoTable.finalY + 2,
                margin: {
                    left: rightX,
                    right: landMarginX,
                    top: landMarginTop,
                    bottom: landMarginBottom,
                },
                tableWidth: rightW,
                theme: "grid",
                styles: {
                    font: "times",
                    fontSize: 7.4,
                    textColor: [0, 0, 0],
                    lineColor: [0, 0, 0],
                    lineWidth: 0.2,
                    cellPadding: { top: 0.65, right: 1.0, bottom: 0.65, left: 1.0 },
                    valign: "middle",
                },
                headStyles: {
                    fillColor: [241, 245, 249],
                    textColor: [0, 0, 0],
                    fontStyle: "bold",
                    halign: "center",
                },
                head: [["Komposisi Porsi Harian", "PK", "PB", "Total"]],
                body: [
                    [
                        { content: "Porsi Utama (Sekolah + 3B)", styles: { fontStyle: "bold" } },
                        fmtNum(parsed.totalPkUtama),
                        fmtNum(parsed.totalPbUtama),
                        { content: fmtNum(parsed.totalPorsi), styles: { fontStyle: "bold" } },
                    ],
                    [
                        "• Uji Organoleptik",
                        fmtNum(pt.organoleptikPk),
                        fmtNum(pt.organoleptikPb),
                        fmtNum(pt.organoleptik),
                    ],
                    [
                        "• Sampel Makanan",
                        fmtNum(pt.sampelPk),
                        fmtNum(pt.sampelPb),
                        fmtNum(pt.sampel),
                    ],
                    [
                        "• Buffer / Cadangan",
                        fmtNum(pt.bufferPk),
                        fmtNum(pt.bufferPb),
                        fmtNum(pt.buffer),
                    ],
                    [
                        { content: "Subtotal Porsi Tambahan", styles: { fontStyle: "bold" } },
                        { content: fmtNum(pt.totalPk), styles: { fontStyle: "bold" } },
                        { content: fmtNum(pt.totalPb), styles: { fontStyle: "bold" } },
                        { content: `+${fmtNum(pt.total)}`, styles: { fontStyle: "bold" } },
                    ],
                    [
                        {
                            content: "TOTAL PORSI AKHIR",
                            styles: { fontStyle: "bold", fillColor: [239, 246, 255] },
                        },
                        { content: fmtNum(finalPk), styles: { fontStyle: "bold", fillColor: [239, 246, 255] } },
                        { content: fmtNum(finalPb), styles: { fontStyle: "bold", fillColor: [239, 246, 255] } },
                        { content: fmtNum(parsed.totalPorsiAkhir), styles: { fontStyle: "bold", fillColor: [239, 246, 255] } },
                    ],
                ],
                columnStyles: {
                    0: { cellWidth: 54, halign: "left" },
                    1: { cellWidth: 17, halign: "center" },
                    2: { cellWidth: 17, halign: "center" },
                    3: { cellWidth: 22, halign: "center" },
                },
            });

            const rightEndPage = doc.getNumberOfPages();
            const rightEndY = doc.lastAutoTable.finalY;

            if (rightEndPage > leftEndPage) {
                doc.setPage(rightEndPage);
                y = rightEndY + 2;
            } else if (leftEndPage > rightEndPage) {
                doc.setPage(leftEndPage);
                y = leftEndY + 2;
            } else {
                doc.setPage(leftEndPage);
                y = Math.max(leftEndY, rightEndY) + 2;
            }

            // C. Tabel Jenis Menu & Kandungan Gizi (269 mm, setiap komponen & variabel gizi terpisah per cell)
            const normalMenuList =
                Array.isArray(parsed.normalMenusPerMenu) && parsed.normalMenusPerMenu.length > 0
                    ? parsed.normalMenusPerMenu
                    : [
                          {
                              label: "Menu 1",
                              namaMenu: wo.nama_menu || parsed.subMenuNormalList.join(", "),
                              subMenus: parsed.subMenuNormalList,
                              akgPK: parsed.akgPK,
                              akgPB: parsed.akgPB,
                              hasPK: parsed.hasNormalPK,
                              hasPB: parsed.hasNormalPB,
                          },
                      ];

            const isMultiMenu = normalMenuList.length > 1;
            const buildMenuSplitRows = (varianTitle, subList, akgPkObj, akgPbObj, showPk, showPb) => {
                const cleanSubs = Array.isArray(subList) ? subList.filter(Boolean) : [];
                const compCells = Array.from({ length: 5 }, (_, idx) => {
                    if (idx < 4) return cleanSubs[idx] || "-";
                    return cleanSubs.length > 5
                        ? cleanSubs.slice(4).join(", ")
                        : cleanSubs[4] || "-";
                });
                const gPk = akgPkObj || {};
                const gPb = akgPbObj || {};
                const pkVals = showPk
                    ? [
                          formatGiziAngka(gPk.energi),
                          formatGiziAngka(gPk.protein),
                          formatGiziAngka(gPk.lemak),
                          formatGiziAngka(gPk.karbohidrat),
                          formatGiziAngka(gPk.serat),
                      ]
                    : ["-", "-", "-", "-", "-"];
                const pbVals = showPb
                    ? [
                          formatGiziAngka(gPb.energi),
                          formatGiziAngka(gPb.protein),
                          formatGiziAngka(gPb.lemak),
                          formatGiziAngka(gPb.karbohidrat),
                          formatGiziAngka(gPb.serat),
                      ]
                    : ["-", "-", "-", "-", "-"];

                return [
                    [
                        {
                            content: varianTitle,
                            rowSpan: 2,
                            styles: { fontStyle: "bold", valign: "middle" },
                        },
                        ...compCells.map((c) => ({
                            content: c,
                            rowSpan: 2,
                            styles: { valign: "middle" },
                        })),
                        { content: "PK", styles: { fontStyle: "bold", halign: "center" } },
                        ...pkVals.map((v) => ({ content: v, styles: { halign: "center" } })),
                    ],
                    [
                        { content: "PB", styles: { fontStyle: "bold", halign: "center" } },
                        ...pbVals.map((v) => ({ content: v, styles: { halign: "center" } })),
                    ],
                ];
            };

            const menuRows = [];
            normalMenuList.forEach((nm) => {
                const title = isMultiMenu
                    ? `Menu Normal (${nm.label})\n${nm.namaMenu}`
                    : `Menu Normal\n${nm.namaMenu}`;
                menuRows.push(
                    ...buildMenuSplitRows(
                        title,
                        nm.subMenus,
                        nm.akgPK,
                        nm.akgPB,
                        nm.hasPK || !nm.hasPB,
                        nm.hasPB,
                    ),
                );
            });

            (parsed.varianAlergiList || []).forEach((al) => {
                const title = al.menuLabel
                    ? `Menu Alergi (${al.menuLabel})\n${al.jenis}`
                    : `Menu Alergi\n${al.jenis}`;
                menuRows.push(
                    ...buildMenuSplitRows(
                        title,
                        al.menuList,
                        al.akgPK,
                        al.akgPB,
                        al.hasPK,
                        al.hasPB,
                    ),
                );
            });

            autoTable(doc, {
                startY: y,
                margin: {
                    left: landMarginX,
                    right: landMarginX,
                    top: landMarginTop,
                    bottom: landMarginBottom,
                },
                tableWidth: landContentW,
                theme: "grid",
                rowPageBreak: "avoid",
                styles: {
                    font: "times",
                    fontSize: 7.0,
                    textColor: [0, 0, 0],
                    lineColor: [0, 0, 0],
                    lineWidth: 0.2,
                    cellPadding: { top: 0.7, right: 0.8, bottom: 0.7, left: 0.8 },
                    valign: "middle",
                    overflow: "linebreak",
                },
                headStyles: {
                    fillColor: [241, 245, 249],
                    textColor: [0, 0, 0],
                    fontStyle: "bold",
                    halign: "center",
                    valign: "middle",
                },
                head: [
                    [
                        { content: "Varian & Nama Menu", rowSpan: 2 },
                        { content: "Susunan Menu", colSpan: 5 },
                        { content: "Porsi", rowSpan: 2 },
                        { content: "Energi\n(Kkal)", rowSpan: 2 },
                        { content: "Protein\n(gr)", rowSpan: 2 },
                        { content: "Lemak\n(gr)", rowSpan: 2 },
                        { content: "Karbohidrat\n(gr)", rowSpan: 2 },
                        { content: "Serat\n(gr)", rowSpan: 2 },
                    ],
                    ["Sub Menu 1", "Sub Menu 2", "Sub Menu 3", "Sub Menu 4", "Sub Menu 5"],
                ],
                body: menuRows,
                columnStyles: {
                    0: { cellWidth: 38, halign: "left" },
                    1: { cellWidth: 24, halign: "left" },
                    2: { cellWidth: 24, halign: "left" },
                    3: { cellWidth: 24, halign: "left" },
                    4: { cellWidth: 24, halign: "left" },
                    5: { cellWidth: 24, halign: "left" },
                    6: { cellWidth: 12, halign: "center" },
                    7: { cellWidth: 20, halign: "center" },
                    8: { cellWidth: 19, halign: "center" },
                    9: { cellWidth: 19, halign: "center" },
                    10: { cellWidth: 24, halign: "center" },
                    11: { cellWidth: 17, halign: "center" },
                },
            });
        }

        // D. Rekapitulasi Porsi Utama & Detail Porsi Tambahan Selama Periode (Landscape A4)
        doc.addPage("a4", "landscape");
        y = landMarginTop;
        doc.setFont("times", "normal");
        doc.setFontSize(11);
        doc.text(
            "Rekapitulasi Porsi Utama & Detail Porsi Tambahan Produksi (Selama Periode Laporan)",
            landMarginX,
            y,
        );
        y += 4;

        const sumRekap = parsedWos.reduce(
            (acc, { parsed }) => {
                acc.utama += Number(parsed.totalPorsi || 0);
                acc.sekolah += Number(parsed.totalSekolahPorsi || 0);
                acc.posyandu += Number(parsed.totalPosyanduPorsi || 0);
                acc.pkUtama += Number(parsed.totalPkUtama || 0);
                acc.pbUtama += Number(parsed.totalPbUtama || 0);
                acc.org += Number(parsed.porsiTambahan?.organoleptik || 0);
                acc.orgPk += Number(parsed.porsiTambahan?.organoleptikPk || 0);
                acc.orgPb += Number(parsed.porsiTambahan?.organoleptikPb || 0);
                acc.sampel += Number(parsed.porsiTambahan?.sampel || 0);
                acc.sampelPk += Number(parsed.porsiTambahan?.sampelPk || 0);
                acc.sampelPb += Number(parsed.porsiTambahan?.sampelPb || 0);
                acc.buffer += Number(parsed.porsiTambahan?.buffer || 0);
                acc.bufferPk += Number(parsed.porsiTambahan?.bufferPk || 0);
                acc.bufferPb += Number(parsed.porsiTambahan?.bufferPb || 0);
                acc.tambahan += Number(parsed.porsiTambahan?.total || 0);
                acc.tambahanPk += Number(parsed.porsiTambahan?.totalPk || 0);
                acc.tambahanPb += Number(parsed.porsiTambahan?.totalPb || 0);
                acc.akhir += Number(parsed.totalPorsiAkhir || 0);
                return acc;
            },
            {
                utama: 0,
                sekolah: 0,
                posyandu: 0,
                pkUtama: 0,
                pbUtama: 0,
                org: 0,
                orgPk: 0,
                orgPb: 0,
                sampel: 0,
                sampelPk: 0,
                sampelPb: 0,
                buffer: 0,
                bufferPk: 0,
                bufferPb: 0,
                tambahan: 0,
                tambahanPk: 0,
                tambahanPb: 0,
                akhir: 0,
            },
        );

        const maxMenusInPeriod = parsedWos.reduce(
            (max, { parsed }) => Math.max(max, (parsed.porsiPerMenu || []).length),
            0,
        );
        const hasMultiMenuCols = maxMenusInPeriod > 1;
        const menuPeriodTotals = Array.from({ length: maxMenusInPeriod }, () => ({
            total: 0,
            pk: 0,
            pb: 0,
        }));

        // Tabel 1: Rekapitulasi Porsi Utama (PM) & Rincian Per Menu (setiap variabel terpisah per cell)
        const rekapUtamaBody = parsedWos.map(({ wo, parsed, hariKe }) => {
            const menuCols = hasMultiMenuCols
                ? Array.from({ length: maxMenusInPeriod }, (_, mIdx) => {
                      const pm = parsed.porsiPerMenu?.[mIdx];
                      if (!pm) return ["-", "-", "-", "-"];
                      menuPeriodTotals[mIdx].total += Number(pm.total || 0);
                      menuPeriodTotals[mIdx].pk += Number(pm.pk || 0);
                      menuPeriodTotals[mIdx].pb += Number(pm.pb || 0);
                      return [
                          pm.namaMenu || "-",
                          fmtNum(pm.pk),
                          fmtNum(pm.pb),
                          { content: fmtNum(pm.total), styles: { fontStyle: "bold" } },
                      ];
                  }).flat()
                : [];

            return [
                `Hari ke-${hariKe} — ${formatTanggalIndo(wo.tanggal_distribusi)}`,
                fmtNum(parsed.totalSekolahPorsi),
                fmtNum(parsed.totalPosyanduPorsi),
                fmtNum(parsed.totalPkUtama),
                fmtNum(parsed.totalPbUtama),
                { content: fmtNum(parsed.totalPorsi), styles: { fontStyle: "bold" } },
                ...menuCols,
            ];
        });

        const totalMenuCells = hasMultiMenuCols
            ? menuPeriodTotals.flatMap((mt) => [
                  { content: "-", styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
                  { content: fmtNum(mt.pk), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
                  { content: fmtNum(mt.pb), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
                  { content: fmtNum(mt.total), styles: { fontStyle: "bold", halign: "center", fillColor: [239, 246, 255] } },
              ])
            : [];

        rekapUtamaBody.push([
            {
                content: `Total Periode (${parsedWos.length} Hari)`,
                styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] },
            },
            { content: fmtNum(sumRekap.sekolah), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.posyandu), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.pkUtama), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.pbUtama), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.utama), styles: { fontStyle: "bold", halign: "center", fillColor: [239, 246, 255] } },
            ...totalMenuCells,
        ]);

        const rekapUtamaHeadRow1 = [
            { content: "Hari / Tanggal", rowSpan: 2 },
            { content: "Porsi Utama (PM)", colSpan: 5 },
            ...(hasMultiMenuCols
                ? Array.from({ length: maxMenusInPeriod }, (_, i) => ({
                      content: `Menu ${i + 1}`,
                      colSpan: 4,
                  }))
                : []),
        ];
        const rekapUtamaHeadRow2 = [
            "Sekolah",
            "3B",
            "PK",
            "PB",
            "Total",
            ...(hasMultiMenuCols
                ? Array.from({ length: maxMenusInPeriod }, () => [
                      "Nama Menu",
                      "PK",
                      "PB",
                      "Total",
                  ]).flat()
                : []),
        ];

        const rekapUtamaColStyles = {};
        if (hasMultiMenuCols) {
            const fixedHariW = 36;
            const pmColsW = [15, 13, 14, 14, 15]; // 71mm
            const remainingW = landContentW - fixedHariW - pmColsW.reduce((a, b) => a + b, 0);
            const perMenuBlockW = remainingW / maxMenusInPeriod;
            const numW = Math.min(14, Number((perMenuBlockW * 0.17).toFixed(2)));
            const namaW = Number((perMenuBlockW - numW * 3).toFixed(2));
            rekapUtamaColStyles[0] = { cellWidth: fixedHariW, halign: "left" };
            pmColsW.forEach((w, idx) => {
                rekapUtamaColStyles[1 + idx] = { cellWidth: w, halign: "center" };
            });
            for (let i = 0; i < maxMenusInPeriod; i++) {
                const base = 6 + i * 4;
                rekapUtamaColStyles[base] = { cellWidth: namaW, halign: "left" };
                rekapUtamaColStyles[base + 1] = { cellWidth: numW, halign: "center" };
                rekapUtamaColStyles[base + 2] = { cellWidth: numW, halign: "center" };
                rekapUtamaColStyles[base + 3] = { cellWidth: numW, halign: "center" };
            }
        } else {
            rekapUtamaColStyles[0] = { cellWidth: 69, halign: "left" };
            rekapUtamaColStyles[1] = { cellWidth: 40, halign: "center" };
            rekapUtamaColStyles[2] = { cellWidth: 40, halign: "center" };
            rekapUtamaColStyles[3] = { cellWidth: 40, halign: "center" };
            rekapUtamaColStyles[4] = { cellWidth: 40, halign: "center" };
            rekapUtamaColStyles[5] = { cellWidth: 40, halign: "center" };
        }

        autoTable(doc, {
            startY: y,
            margin: {
                left: landMarginX,
                right: landMarginX,
                top: landMarginTop,
                bottom: landMarginBottom,
            },
            tableWidth: landContentW,
            theme: "grid",
            styles: {
                font: "times",
                fontSize: hasMultiMenuCols ? 7.2 : 8,
                textColor: [0, 0, 0],
                lineColor: [0, 0, 0],
                lineWidth: 0.2,
                cellPadding: { top: 1.0, right: 0.9, bottom: 1.0, left: 0.9 },
                valign: "middle",
                overflow: "linebreak",
            },
            headStyles: {
                fillColor: [241, 245, 249],
                textColor: [0, 0, 0],
                fontStyle: "bold",
                halign: "center",
                valign: "middle",
            },
            head: [rekapUtamaHeadRow1, rekapUtamaHeadRow2],
            body: rekapUtamaBody,
            columnStyles: rekapUtamaColStyles,
        });

        // Tabel 2: Rekapitulasi Porsi Tambahan & Total Porsi Produksi Akhir (setiap variabel terpisah per cell)
        const totalPkAkhirAll = sumRekap.pkUtama + sumRekap.tambahanPk;
        const totalPbAkhirAll = sumRekap.pbUtama + sumRekap.tambahanPb;

        const rekapTambahanBody = parsedWos.map(({ wo, parsed, hariKe }) => {
            const pt = parsed.porsiTambahan || {};
            const rowPkAkhir = Number(parsed.totalPkUtama || 0) + Number(pt.totalPk || 0);
            const rowPbAkhir = Number(parsed.totalPbUtama || 0) + Number(pt.totalPb || 0);
            return [
                `Hari ke-${hariKe} — ${formatTanggalIndo(wo.tanggal_distribusi)}`,
                fmtNum(pt.organoleptikPk),
                fmtNum(pt.organoleptikPb),
                fmtNum(pt.organoleptik),
                fmtNum(pt.sampelPk),
                fmtNum(pt.sampelPb),
                fmtNum(pt.sampel),
                fmtNum(pt.bufferPk),
                fmtNum(pt.bufferPb),
                fmtNum(pt.buffer),
                fmtNum(pt.totalPk),
                fmtNum(pt.totalPb),
                { content: `+${fmtNum(pt.total)}`, styles: { fontStyle: "bold" } },
                fmtNum(rowPkAkhir),
                fmtNum(rowPbAkhir),
                { content: fmtNum(parsed.totalPorsiAkhir), styles: { fontStyle: "bold" } },
            ];
        });

        rekapTambahanBody.push([
            {
                content: `Total Periode (${parsedWos.length} Hari)`,
                styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] },
            },
            { content: fmtNum(sumRekap.orgPk), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.orgPb), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.org), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.sampelPk), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.sampelPb), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.sampel), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.bufferPk), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.bufferPb), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.buffer), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.tambahanPk), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: fmtNum(sumRekap.tambahanPb), styles: { fontStyle: "bold", halign: "center", fillColor: [241, 245, 249] } },
            { content: `+${fmtNum(sumRekap.tambahan)}`, styles: { fontStyle: "bold", halign: "center", fillColor: [254, 243, 199] } },
            { content: fmtNum(totalPkAkhirAll), styles: { fontStyle: "bold", halign: "center", fillColor: [239, 246, 255] } },
            { content: fmtNum(totalPbAkhirAll), styles: { fontStyle: "bold", halign: "center", fillColor: [239, 246, 255] } },
            { content: fmtNum(sumRekap.akhir), styles: { fontStyle: "bold", halign: "center", fillColor: [239, 246, 255] } },
        ]);

        const rekapTambahanColStyles = { 0: { cellWidth: 44, halign: "left" } };
        for (let i = 1; i <= 15; i++) {
            rekapTambahanColStyles[i] = { cellWidth: 15, halign: "center" };
        }

        autoTable(doc, {
            startY: doc.lastAutoTable.finalY + 3,
            margin: {
                left: landMarginX,
                right: landMarginX,
                top: landMarginTop,
                bottom: landMarginBottom,
            },
            tableWidth: landContentW,
            theme: "grid",
            styles: {
                font: "times",
                fontSize: 7.4,
                textColor: [0, 0, 0],
                lineColor: [0, 0, 0],
                lineWidth: 0.2,
                cellPadding: { top: 1.0, right: 0.8, bottom: 1.0, left: 0.8 },
                valign: "middle",
                overflow: "linebreak",
            },
            headStyles: {
                fillColor: [241, 245, 249],
                textColor: [0, 0, 0],
                fontStyle: "bold",
                halign: "center",
                valign: "middle",
            },
            head: [
                [
                    { content: "Hari / Tanggal", rowSpan: 2 },
                    { content: "Uji Organoleptik", colSpan: 3 },
                    { content: "Sampel Makanan", colSpan: 3 },
                    { content: "Buffer / Cadangan", colSpan: 3 },
                    { content: "Total Tambahan", colSpan: 3 },
                    { content: "Total Porsi Akhir", colSpan: 3 },
                ],
                [
                    "PK", "PB", "Jml",
                    "PK", "PB", "Jml",
                    "PK", "PB", "Jml",
                    "PK", "PB", "Jml",
                    "PK", "PB", "Total",
                ],
            ],
            body: rekapTambahanBody,
            columnStyles: rekapTambahanColStyles,
        });

        // Ringkasan Total Periode (Setiap variabel terpisah per cell)
        const summaryColStyles = {};
        const summaryWidths = [19, 17, 18, 18, 20, 21, 18, 18, 18, 18, 20, 20, 21, 23]; // Total = 269mm
        summaryWidths.forEach((w, idx) => {
            summaryColStyles[idx] = { cellWidth: w, halign: "center" };
        });

        autoTable(doc, {
            startY: doc.lastAutoTable.finalY + 3,
            margin: {
                left: landMarginX,
                right: landMarginX,
                top: landMarginTop,
                bottom: landMarginBottom,
            },
            tableWidth: landContentW,
            theme: "grid",
            rowPageBreak: "avoid",
            styles: {
                font: "times",
                fontSize: 7.8,
                textColor: [0, 0, 0],
                lineColor: [0, 0, 0],
                lineWidth: 0.2,
                cellPadding: 1.5,
                valign: "middle",
                halign: "center",
            },
            headStyles: {
                fillColor: [241, 245, 249],
                textColor: [0, 0, 0],
                fontStyle: "bold",
                halign: "center",
                valign: "middle",
            },
            head: [
                [
                    { content: "TOTAL PORSI UTAMA (PM)", colSpan: 5 },
                    { content: "TOTAL PORSI TAMBAHAN", colSpan: 6 },
                    { content: "TOTAL PORSI PRODUKSI AKHIR", colSpan: 3 },
                ],
                [
                    "Sekolah",
                    "3B",
                    "PK",
                    "PB",
                    "Total",
                    "Organoleptik",
                    "Sampel",
                    "Buffer",
                    "PK",
                    "PB",
                    "Total",
                    "PK",
                    "PB",
                    "Total",
                ],
            ],
            body: [
                [
                    { content: fmtNum(sumRekap.sekolah), styles: { fillColor: [255, 255, 255] } },
                    { content: fmtNum(sumRekap.posyandu), styles: { fillColor: [255, 255, 255] } },
                    { content: fmtNum(sumRekap.pkUtama), styles: { fillColor: [255, 255, 255] } },
                    { content: fmtNum(sumRekap.pbUtama), styles: { fillColor: [255, 255, 255] } },
                    { content: fmtNum(sumRekap.utama), styles: { fontStyle: "bold", fillColor: [248, 250, 252] } },
                    { content: fmtNum(sumRekap.org), styles: { fillColor: [255, 251, 235] } },
                    { content: fmtNum(sumRekap.sampel), styles: { fillColor: [255, 251, 235] } },
                    { content: fmtNum(sumRekap.buffer), styles: { fillColor: [255, 251, 235] } },
                    { content: fmtNum(sumRekap.tambahanPk), styles: { fillColor: [255, 251, 235] } },
                    { content: fmtNum(sumRekap.tambahanPb), styles: { fillColor: [255, 251, 235] } },
                    { content: `+${fmtNum(sumRekap.tambahan)}`, styles: { fontStyle: "bold", fillColor: [254, 243, 199] } },
                    { content: fmtNum(totalPkAkhirAll), styles: { fontStyle: "bold", fillColor: [239, 246, 255] } },
                    { content: fmtNum(totalPbAkhirAll), styles: { fontStyle: "bold", fillColor: [239, 246, 255] } },
                    { content: fmtNum(sumRekap.akhir), styles: { fontStyle: "bold", fillColor: [219, 234, 254] } },
                ],
            ],
            columnStyles: summaryColStyles,
        });
    }

    // 3. Dokumentasi Kegiatan (Kembali ke Portrait A4)
    doc.addPage("a4", "portrait");
    y = marginTop;
    doc.setFont("times", "normal");
    doc.setFontSize(11);
    doc.text("3.  Dokumentasi Kegiatan", marginX + 6, y);
    y += 7;

    if (parsedWos.length === 0) {
        doc.setFont("times", "italic");
        doc.setFontSize(10);
        doc.text("Belum ada data Work Order pada rentang tanggal ini.", marginX + 12, y);
    } else {
        for (let i = 0; i < parsedWos.length; i++) {
            const { wo, hariKe } = parsedWos[i];

            const photoUrls = (wo.dokumentasi_files || [])
                .map((f) => f.stream_url)
                .filter(Boolean)
                .slice(0, 8);

            const loadedPhotos = [];
            for (const url of photoUrls) {
                const dataUrl = await urlToJpegDataUrl(url);
                if (dataUrl) loadedPhotos.push(dataUrl);
            }

            const slotCount = Math.min(8, loadedPhotos.length);
            const totalRows = slotCount > 0 ? Math.ceil(slotCount / 2) : 0;

            const cellW = 74;
            const cellH = 45;
            const gapX = 4;
            const gapY = 3.5;
            const gridHeight =
                slotCount > 0
                    ? totalRows * cellH + Math.max(0, totalRows - 1) * gapY
                    : 6;
            const blockHeight = 12 + gridHeight;

            if (y + blockHeight > maxY) {
                doc.addPage();
                y = marginTop;
            }

            doc.setFont("times", "normal");
            doc.setFontSize(11);
            doc.text(
                `•  Pemberian Hari ke-${hariKe} (${formatTanggalIndo(wo.tanggal_distribusi)})`,
                marginX + 12,
                y,
            );
            y += 5;

            if (slotCount === 0) {
                doc.setFont("times", "italic");
                doc.setFontSize(9.5);
                doc.setTextColor(100, 116, 139);
                doc.text(
                    "Belum ada foto dokumentasi yang diunggah.",
                    marginX + 16,
                    y + 1,
                );
                doc.setTextColor(0, 0, 0);
            } else {
                for (let slot = 0; slot < slotCount; slot++) {
                    const col = slot % 2;
                    const row = Math.floor(slot / 2);
                    const xPos = marginX + 16 + col * (cellW + gapX);
                    const yPos = y + row * (cellH + gapY);

                    const imgData = loadedPhotos[slot];
                    const fmt = imgData.startsWith("data:image/png") ? "PNG" : "JPEG";
                    doc.addImage(imgData, fmt, xPos, yPos, cellW, cellH);
                    doc.setDrawColor(100, 116, 139);
                    doc.setLineWidth(0.2);
                    doc.rect(xPos, yPos, cellW, cellH);
                }
            }

            y += gridHeight + 8;
        }
    }

    // =========================================================================
    // BAB III: PERMASALAHAN KENDALA DAN PENANGANAN
    // =========================================================================
    doc.addPage();
    y = marginTop;

    doc.setFont("times", "bold");
    doc.setFontSize(12);
    doc.text("BAB III", pageWidth / 2, y, { align: "center" });
    y += 6;
    doc.text("PERMASALAHAN KENDALA DAN PENANGANAN", pageWidth / 2, y, {
        align: "center",
    });
    y += 11;

    const bab3MarginX = 20;
    doc.setFont("times", "normal");
    doc.setFontSize(11);
    doc.text("Permasalahan Kendala dan Penanganan", bab3MarginX, y);
    y += 3.5;

    const kendalaBody = (kendalaRows || []).map((row, idx) => [
        String(idx + 1),
        formatTanggalIndo(row.tanggal),
        row.kegiatan,
        row.permasalahan || "Nihil",
        row.penanganan || "Nihil",
    ]);

    autoTable(doc, {
        startY: y,
        margin: { left: bab3MarginX, right: bab3MarginX, top: marginTop, bottom: marginBottom },
        tableWidth: pageWidth - bab3MarginX * 2,
        theme: "grid",
        rowPageBreak: "avoid",
        styles: {
            font: "times",
            fontSize: 9.2,
            textColor: [0, 0, 0],
            lineColor: [0, 0, 0],
            lineWidth: 0.2,
            cellPadding: 1.3,
            valign: "middle",
            overflow: "linebreak",
        },
        headStyles: {
            fillColor: [255, 255, 255],
            textColor: [0, 0, 0],
            fontStyle: "bold",
            halign: "center",
        },
        head: [["No", "Hari/Tanggal", "Kegiatan", "Permasalahan", "Penanganan"]],
        body: kendalaBody,
        columnStyles: {
            0: { cellWidth: 10, halign: "center" },
            1: { cellWidth: 46, halign: "left" },
            2: { cellWidth: 44, halign: "center" },
            3: { cellWidth: 35, halign: "center" },
            4: { cellWidth: 35, halign: "center" },
        },
    });

    // =========================================================================
    // BAB IV: PENUTUP
    // =========================================================================
    doc.addPage();
    y = marginTop;

    doc.setFont("times", "bold");
    doc.setFontSize(12);
    doc.text("BAB IV", pageWidth / 2, y, { align: "center" });
    y += 6;
    doc.text("PENUTUP", pageWidth / 2, y, { align: "center" });
    y += 12;

    writeIndentedParagraph(penutupText, y, 12, 6);

    const rangeLabel = formatRentangPeriode(startDate, endDate);
    const rawName = periodeNomor
        ? `Laporan Mingguan Periode ${periodeNomor} (${rangeLabel}).pdf`
        : `Laporan Mingguan (${rangeLabel}).pdf`;
    const filename = rawName.replace(/[\\/:*?"<>|]/g, "-");

    const blob = doc.output("blob");
    const blobUrl = URL.createObjectURL(blob);

    return {
        doc,
        blob,
        blobUrl,
        filename,
        save: () => doc.save(filename),
    };
}
