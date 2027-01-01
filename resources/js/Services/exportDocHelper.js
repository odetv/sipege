import { generateKopHtml, getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { LOGO_BGN_BASE64, LOGO_YAYASAN_BASE64 } from "@/Services/logoBase64Helper";
import { confirmLogoWarningIfNeeded, getResolvedLogoUrl, resolveKopLogosForExport } from "@/Services/unitLogoResolver";
import { escapeHtml } from "@/Services/htmlSanitizer";
import { getAkgStatusBadge } from "@/Services/akgConfig";
import { formatSppgTitleCase } from "@/Services/keuanganBuktiConfig";
import ExcelJS from "exceljs";
import {
    Document,
    Packer,
    Paragraph,
    Table,
    TableRow,
    TableCell,
    TextRun,
    ImageRun,
    AlignmentType,
    WidthType,
    BorderStyle,
    HeadingLevel,
    PageBreak,
    ShadingType,
    VerticalAlign,
    PageOrientation,
} from "docx";
import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import html2canvas from "html2canvas";

// Helper Format Angka & Tanggal
export function formatRupiahNum(val) {
    if (!val && val !== 0) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0
    }).format(Math.round(val));
}

export function formatTanggalIndoFull(tgl) {
    if (!tgl) return '-';
    try {
        const d = new Date(tgl);
        if (isNaN(d.getTime())) return tgl;
        return d.toLocaleDateString('id-ID', {
            timeZone: 'Asia/Makassar',
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        });
    } catch {
        return tgl;
    }
}

export function formatDateIndo(tgl) {
    if (!tgl) return '-';
    try {
        const s = String(tgl).trim();
        const d = /^\d{4}-\d{2}-\d{2}$/.test(s) ? new Date(`${s}T00:00:00+08:00`) : new Date(s);
        if (isNaN(d.getTime())) return tgl;
        return d.toLocaleDateString('id-ID', {
            timeZone: 'Asia/Makassar',
            weekday: 'long',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });
    } catch {
        return tgl;
    }
}

export function formatDateTimeIndo(dt) {
    if (!dt) return '-';
    try {
        const d = new Date(dt);
        if (isNaN(d.getTime())) return dt;
        const formatted = d.toLocaleDateString('id-ID', {
            timeZone: 'Asia/Makassar',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour12: false,
            hour: '2-digit',
            minute: '2-digit',
        }).replace(/(\d{2})\.(\d{2})$/, '$1:$2');
        return `${formatted} WITA`;
    } catch {
        return dt;
    }
}

// -------------------------------------------------------------
// CENTRAL DATA BUILDER UNTUK DOKUMEN WORK ORDER & PERENCANAAN MENU
// -------------------------------------------------------------
export function buildWorkOrderFullExportData(wo) {
    const raw = wo.raw || wo;
    const noWO = wo.id || raw.nomor_wo || raw.id || '-';
    const namaMenu = wo.nama || raw.nama_menu || raw.nama || '-';
    const statusMenu = wo.status_wo || raw.status || 'Draft';
    const metodeWo = wo.metode_wo || raw.metode_wo || 'sistem';
    const isManual = metodeWo === 'manual';
    const metodeWoLabel = isManual ? 'Work Order Manual (Input Mandiri & Non-PO)' : 'Work Order Otomatis (TKPI 2020)';
    const siklus = wo.siklus || (raw.siklus_ke ? `Hari ke-${raw.siklus_ke}` : 'Hari ke-1');
    
    let rawDb = raw.database_pangan || wo.database_pangan || '';
    let dbPangan = isManual ? 'Input Mandiri (Non-TKPI)' : 'Kemenkes (tkpi2020.csv)';
    if (!isManual && rawDb) {
        const s = String(rawDb).toLowerCase().trim();
        if (s === 'tkpi2020' || s === 'xlsx' || s.includes('tkpi') || s.includes('modifikasi')) {
            dbPangan = 'Modifikasi (tkpi2020.xlsx)';
        } else if (s === 'csv' || s.includes('kemenkes')) {
            dbPangan = 'Kemenkes (tkpi2020.csv)';
        } else if (s === 'fta' || s.includes('nutri')) {
            dbPangan = 'NutriSurvey (indo.fta)';
        } else {
            dbPangan = rawDb;
        }
    }

    const tglDist = formatTanggalIndoFull(wo.tanggal || raw.tanggal_distribusi);
    const kopConfig = getActiveKopConfig(wo?.unit_sppg || wo?.unitSppg || null);
    const sppgName = kopConfig?.nama_instansi_1 || kopConfig?.nama_unit || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)';

    const createdAt = formatDateTimeIndo(wo.created_at || raw.created_at);
    const updatedAt = formatDateTimeIndo(wo.updated_at || raw.updated_at);
    const diajukanPada = (wo.diajukan_pada || raw.diajukan_pada) ? formatDateTimeIndo(wo.diajukan_pada || raw.diajukan_pada) : '-';
    const disetujuiPada = (wo.disetujui_pada || raw.disetujui_pada) ? formatDateTimeIndo(wo.disetujui_pada || raw.disetujui_pada) : '-';
    const ditolakPada = (wo.ditolak_pada || raw.ditolak_pada) ? formatDateTimeIndo(wo.ditolak_pada || raw.ditolak_pada) : '-';
    const poNo = wo.po_no || raw.po_no || (raw.purchase_order ? raw.purchase_order.nomor_po : (isManual ? '-' : ('PO-' + String(noWO).replace('WO-MBG-', ''))));
    const catatanKeuangan = wo.catatan_keuangan || raw.catatan_keuangan || '-';

    const rawCatatan = wo.catatan || (raw && raw.catatan) || null;
    let parsedCatatan = rawCatatan;
    if (typeof rawCatatan === 'string') {
        try { parsedCatatan = JSON.parse(rawCatatan); } catch (e) { parsedCatatan = null; }
    }
    const catatanPersiapan = (parsedCatatan && Array.isArray(parsedCatatan.persiapan)) ? parsedCatatan.persiapan : [];
    const catatanPengolahan = (parsedCatatan && Array.isArray(parsedCatatan.pengolahan)) ? parsedCatatan.pengolahan : [];
    const catatanPemorsian  = (parsedCatatan && Array.isArray(parsedCatatan.pemorsian))  ? parsedCatatan.pemorsian  : [];
    const globalPersiapan  = parsedCatatan?.catatan_global?.persiapan  || parsedCatatan?.global?.persiapan || '';
    const globalPengolahan = parsedCatatan?.catatan_global?.pengolahan || parsedCatatan?.global?.pengolahan || '';
    const globalPemorsian  = parsedCatatan?.catatan_global?.pemorsian  || parsedCatatan?.global?.pemorsian || '';
    const catatanResep = parsedCatatan?.catatan_resep || (typeof rawCatatan === 'string' ? rawCatatan : '-');

    // 1. Sub Menus & Rincian (termasuk multi-menu jika ada)
    const rawMenus = (Array.isArray(wo.menus) && wo.menus.length > 0)
        ? wo.menus
        : (Array.isArray(raw.menus) && raw.menus.length > 0)
            ? raw.menus
            : (parsedCatatan && Array.isArray(parsedCatatan.menus) ? parsedCatatan.menus : []);
    const subMenuMap = {};
    const subMenusList = [];
    if (rawMenus.length > 1) {
        rawMenus.forEach((mv, mIdx) => {
            const labelPrefix = mv.label || `Menu ${mIdx + 1}`;
            const smArr = Array.isArray(mv.sub_menus) ? mv.sub_menus : [];
            smArr.forEach((val, sIdx) => {
                if (!val) return;
                const key = `${mv.menu_key || `menu_${mIdx + 1}`}__sub_menu_${sIdx + 1}`;
                subMenuMap[key] = `[${labelPrefix}] ${val}`;
                subMenusList.push({ key, label: `${labelPrefix} • Sub Menu ${sIdx + 1}`, nama: val });
            });
        });
    } else {
        const maxSub = Array.isArray(wo.sub_menus) ? Math.max(5, wo.sub_menus.length) : (Array.isArray(raw.sub_menus) ? Math.max(5, raw.sub_menus.length) : 5);
        const sourceSubMenus = (Array.isArray(wo.sub_menus) && wo.sub_menus.length > 0) ? wo.sub_menus : (Array.isArray(raw.sub_menus) ? raw.sub_menus : []);
        for (let i = 1; i <= maxSub; i++) {
            const key = `sub_menu_${i}`;
            const val = sourceSubMenus[i - 1] || (wo.sub_menus && wo.sub_menus[i - 1]) || raw[key] || '';
            if (val) {
                subMenuMap[key] = val;
                subMenusList.push({ key, label: `Sub Menu ${i}`, nama: val });
            }
        }
    }
    const items = wo.items || raw.items || [];
    items.forEach(it => {
        if (it.sub_menu_key && it.nama_sub_menu && !subMenuMap[it.sub_menu_key]) {
            subMenuMap[it.sub_menu_key] = it.nama_sub_menu;
            const idx = it.sub_menu_key.replace('sub_menu_', '');
            subMenusList.push({ key: it.sub_menu_key, label: `Sub Menu ${idx}`, nama: it.nama_sub_menu });
        }
    });

    const rincianSubMenuStr = subMenusList.length > 0 
        ? subMenusList.map((sm, idx) => `${idx + 1}. ${sm.nama}`).join(', ') 
        : '-';
    const rincianSubMenuMultiline = subMenusList.length > 0 
        ? subMenusList.map((sm, idx) => `${idx + 1}. ${sm.nama}`).join('\n') 
        : '-';

    // 2. Deteksi Alergi Terdampak Berdasarkan Menu Saat Ini (Bahan Alergi / Substitusi)
    const menuAllergenTypes = new Set();
    const subMenusAlergiList = [];
    items.forEach(it => {
        if (it.tipe_porsi === 'alergi' && it.jenis_alergi) {
            menuAllergenTypes.add(it.jenis_alergi.trim());
        }
    });
    if (raw.sub_menu_alergi) {
        if (Array.isArray(raw.sub_menu_alergi)) {
            raw.sub_menu_alergi.forEach(a => {
                const j = typeof a === 'string' ? a : (a?.jenis_alergi || a?.nama || '');
                if (j) {
                    menuAllergenTypes.add(j.trim());
                    subMenusAlergiList.push(j.trim());
                }
            });
        } else if (typeof raw.sub_menu_alergi === 'object') {
            Object.values(raw.sub_menu_alergi).forEach(val => {
                if (Array.isArray(val)) {
                    val.forEach(a => {
                        const j = typeof a === 'string' ? a : (a?.jenis_alergi || a?.nama || '');
                        if (j) {
                            menuAllergenTypes.add(j.trim());
                            subMenusAlergiList.push(j.trim());
                        }
                    });
                }
            });
        }
    } else if (wo.sub_menu_alergi) {
        if (Array.isArray(wo.sub_menu_alergi)) {
            wo.sub_menu_alergi.forEach(a => {
                const j = typeof a === 'string' ? a : (a?.jenis_alergi || a?.nama || '');
                if (j) {
                    menuAllergenTypes.add(j.trim());
                    subMenusAlergiList.push(j.trim());
                }
            });
        } else if (typeof wo.sub_menu_alergi === 'object') {
            Object.values(wo.sub_menu_alergi).forEach(val => {
                if (Array.isArray(val)) {
                    val.forEach(a => {
                        const j = typeof a === 'string' ? a : (a?.jenis_alergi || a?.nama || '');
                        if (j) {
                            menuAllergenTypes.add(j.trim());
                            subMenusAlergiList.push(j.trim());
                        }
                    });
                }
            });
        }
    }
    const rawAkgAlergi = raw.akg_alergi || wo.akg_alergi;
    if (rawAkgAlergi && typeof rawAkgAlergi === 'object') {
        Object.keys(rawAkgAlergi).forEach(k => {
            if (k && typeof k === 'string' && k.trim()) {
                menuAllergenTypes.add(k.trim());
            }
        });
    }
    const subMenusAlergiStr = subMenusAlergiList.length > 0 ? subMenusAlergiList.join(', ') : '-';

    // Helper filter alergi yang HANYA terdampak menu ini
    function filterKpmImpactedAllergens(kpmDetailAlergi) {
        if (!Array.isArray(kpmDetailAlergi) || kpmDetailAlergi.length === 0) return '-';
        if (menuAllergenTypes.size === 0) return '-';

        const matched = [];
        kpmDetailAlergi.forEach(al => {
            const rawJenis = (al.jenis_alergi || (typeof al === 'string' ? al : '')).trim();
            if (!rawJenis) return;

            for (const menuAl of menuAllergenTypes) {
                const mClean = menuAl.toLowerCase().trim();
                const rClean = rawJenis.toLowerCase().trim();
                if (rClean === mClean || rClean.includes(mClean) || mClean.includes(rClean)) {
                    const pk = Number(al.porsi_kecil || 0);
                    const pb = Number(al.porsi_besar || 0);
                    const tot = pk + pb;
                    if (tot > 0) {
                        matched.push(`${rawJenis}: ${tot} PM (${pk} PK, ${pb} PB)`);
                    } else if (al.total || al.jumlah) {
                        matched.push(`${rawJenis}: ${al.total || al.jumlah} PM`);
                    }
                    break;
                }
            }
        });

        return matched.length > 0 ? matched.join('; ') : '-';
    }

    // 3. Kelompoks Penerima Manfaat
    const allKelompoks = wo.kelompoks || raw.kelompoks || [];
    const kpmMenerima = [];
    const kpmTidakMenerima = [];

    allKelompoks.forEach(k => {
        const isMenerima = k.is_menerima === true || k.is_menerima === 1 || k.status_menerima === true || (k.is_menerima !== false && k.is_menerima !== 0 && k.status_menerima !== false);
        const kelData = k.kelompok || k;
        const detailAlergi = k.detail_alergi || k.keterangan_alergi || kelData.detail_alergi || kelData.keterangan_alergi || [];
        const item = {
            id: k.id,
            menu_key: k.menu_key || 'menu_1',
            menu_label: (rawMenus.find(m => (m.menu_key || 'menu_1') === (k.menu_key || 'menu_1'))?.label) || 'Menu 1',
            nama: k.nama_kelompok || kelData.nama_kelompok || kelData.nama || '-',
            kategori: k.kategori || kelData.kategori || '-',
            pk: Number(k.porsi_kecil !== undefined ? k.porsi_kecil : (kelData.total_porsi_kecil || 0)) || 0,
            pb: Number(k.porsi_besar !== undefined ? k.porsi_besar : (kelData.total_porsi_besar || 0)) || 0,
            total: Number(k.total_penerima !== undefined ? k.total_penerima : (kelData.total_penerima || 0)) || 0,
            detail_alergi: detailAlergi,
            keterangan_alergi_terdampak: filterKpmImpactedAllergens(detailAlergi),
        };
        if (item.total === 0 && (item.pk + item.pb) > 0) item.total = item.pk + item.pb;

        if (isMenerima) {
            kpmMenerima.push(item);
        } else {
            kpmTidakMenerima.push(item);
        }
    });

    // Rekap Total KPM Menerima
    const rekapMenerima = kpmMenerima.reduce((acc, k) => {
        acc.pk += k.pk;
        acc.pb += k.pb;
        acc.total += k.total;
        return acc;
    }, { pk: 0, pb: 0, total: 0 });

    // Rekap Total KPM Tidak Menerima
    const rekapTidakMenerima = kpmTidakMenerima.reduce((acc, k) => {
        acc.pk += k.pk;
        acc.pb += k.pb;
        acc.total += k.total;
        return acc;
    }, { pk: 0, pb: 0, total: 0 });

    // Total Sasaran PM
    const totalPK = rekapMenerima.pk || Number(wo.porsi_pk || raw.total_pk || 0);
    const totalPB = rekapMenerima.pb || Number(wo.porsi_pb || raw.total_pb || 0);
    const totalPM = rekapMenerima.total || Number(wo.total_porsi || raw.total_pm || (totalPK + totalPB));

    // 4. Ringkasan Alergi (Tabel 3) - Fokus pada Alergi yang ada di Menu Ini
    const allergenMap = {};
    kpmMenerima.forEach(k => {
        if (Array.isArray(k.detail_alergi)) {
            k.detail_alergi.forEach(al => {
                const jenis = (al.jenis_alergi || (typeof al === 'string' ? al : '')).trim();
                if (!jenis) return;
                
                const isRelevant = menuAllergenTypes.size === 0 || Array.from(menuAllergenTypes).some(ma => {
                    const mClean = ma.toLowerCase();
                    const jClean = jenis.toLowerCase();
                    return jClean === mClean || jClean.includes(mClean) || mClean.includes(jClean);
                });

                if (isRelevant) {
                    if (!allergenMap[jenis]) {
                        allergenMap[jenis] = { jenis, pk: 0, pb: 0, total: 0 };
                    }
                    const apk = Number(al.porsi_kecil) || 0;
                    const apb = Number(al.porsi_besar) || 0;
                    allergenMap[jenis].pk += apk;
                    allergenMap[jenis].pb += apb;
                    allergenMap[jenis].total += (apk + apb);
                }
            });
        }
    });

    const activeAllergens = Object.values(allergenMap).filter(a => a.total > 0);

    // Hitung porsi normal
    let totalAllergenPK = 0;
    let totalAllergenPB = 0;
    activeAllergens.forEach(a => {
        totalAllergenPK += a.pk;
        totalAllergenPB += a.pb;
    });

    const normalPK = Math.max(0, totalPK - totalAllergenPK);
    const normalPB = Math.max(0, totalPB - totalAllergenPB);
    const normalTotal = normalPK + normalPB;

    // 5. Pagu Anggaran (Tabel 4)
    const paguRatePK = 8000;
    const paguRatePB = 10000;
    const paguNominalPK = totalPK * paguRatePK;
    const paguNominalPB = totalPB * paguRatePB;
    const paguTotal = paguNominalPK + paguNominalPB;

    // 6. Formulasi Bahan Pangan (Sheet 2: A)
    let totalNetKg = 0;
    let totalGrossKg = 0;
    let totalBelanja = 0;

    const poObj = wo.purchase_order || raw.purchase_order || null;
    const poItemsList = Array.isArray(poObj?.items) ? poObj.items : [];

    const formattedItems = items.map((it, idx) => {
        const subName = it.nama_sub_menu || subMenuMap[it.sub_menu_key] || (it.sub_menu_key ? `Sub Menu ${it.sub_menu_key.replace('sub_menu_', '')}` : '-');
        const bahanMaster = it.nama || '-';
        const namaPO = it.nama_po || it.nama || '-';
        const satuan = it.satuan || 'Kg';
        const jenis = it.jenis === 'operasional' ? 'Operasional' : 'Bahan Baku';
        
        const isAlergi = it.tipe_porsi === 'alergi';
        const peruntukan = isAlergi ? `Alergi (${it.jenis_alergi || 'Khusus'})` : 'Normal';

        const gramPK = Number(it.gram_pk !== undefined ? it.gram_pk : (it.gram_bersih_pk || 0)) || 0;
        const gramPB = Number(it.gram_pb !== undefined ? it.gram_pb : (it.gram_bersih_pb || 0)) || 0;

        const bdd = Number(it.bdd !== undefined ? it.bdd : 100) || 100;
        const buffer = Number(it.buffer !== undefined ? it.buffer : 0) || 0;

        const grossKgPK = Number(it.gross_kg_pk) || 0;
        const grossKgPB = Number(it.gross_kg_pb) || 0;
        const totalGrossResep = Number(it.total_gross_kg !== undefined ? it.total_gross_kg : (grossKgPK + grossKgPB)) || 0;

        const normPoName = String(it.nama_po || it.nama || '').toLowerCase().trim();
        const normMasterName = String(it.nama || '').toLowerCase().trim();
        const matchedPoIt = poItemsList.find((p) => {
            if (it.id && p.work_order_item_id && Number(p.work_order_item_id) === Number(it.id)) return true;
            const pn = String(p.nama || '').toLowerCase().trim();
            return pn && (pn === normPoName || pn === normMasterName);
        }) || null;

        const stokDigunakanKg = matchedPoIt ? Number(matchedPoIt.stok_digunakan_kg || 0) : 0;
        const totalGross = matchedPoIt && matchedPoIt.qty_beli_po_kg !== null && matchedPoIt.qty_beli_po_kg !== undefined
            ? Number(matchedPoIt.qty_beli_po_kg)
            : totalGrossResep;

        const targetPK = isAlergi ? (allergenMap[it.jenis_alergi]?.pk || 1) : totalPK;
        const targetPB = isAlergi ? (allergenMap[it.jenis_alergi]?.pb || 1) : totalPB;
        const netKg = Number(it.total_net_kg !== undefined ? it.total_net_kg : ((gramPK * targetPK + gramPB * targetPB) / 1000)) || 0;

        const hargaMaster = Number(it.harga_master || matchedPoIt?.harga_master || it.harga || 0);
        const harga = matchedPoIt
            ? Number(matchedPoIt.harga_aktual || hargaMaster)
            : Number(it.harga_master || it.harga_aktual || it.harga || 0);
        const subtotalMaster = Number(it.subtotal_master !== undefined ? it.subtotal_master : Math.round(totalGrossResep * hargaMaster)) || 0;
        const subtotal = matchedPoIt
            ? (matchedPoIt.subtotal_aktual !== null && matchedPoIt.subtotal_aktual !== undefined
                ? Number(matchedPoIt.subtotal_aktual)
                : Math.round(totalGross * harga))
            : (Number(it.subtotal_master !== undefined ? it.subtotal_master : (it.subtotal !== undefined ? it.subtotal : Math.round(totalGross * harga))) || 0);

        totalNetKg += netKg;
        totalGrossKg += totalGross;
        totalBelanja += subtotal;

        // Food cost portion calculation
        const bddFactor = bdd > 0 ? (bdd / 100) : 1;
        const bufferFactor = 1 + (buffer / 100);
        const costPK = jenis === 'Operasional' ? 0 : Math.round(((gramPK / bddFactor) * bufferFactor / 1000) * harga * 100) / 100;
        const costPB = jenis === 'Operasional' ? 0 : Math.round(((gramPB / bddFactor) * bufferFactor / 1000) * harga * 100) / 100;

        return {
            no: idx + 1,
            sub_menu_key: it.sub_menu_key,
            sub_menu: subName,
            bahan_master: bahanMaster,
            nama_po: namaPO,
            satuan,
            jenis,
            peruntukan,
            tipe_porsi: it.tipe_porsi,
            jenis_alergi: it.jenis_alergi,
            gram_pk: gramPK,
            gram_pb: gramPB,
            gross_kg_pk: grossKgPK,
            gross_kg_pb: grossKgPB,
            bdd,
            buffer,
            total_gross: totalGross,
            total_gross_resep: totalGrossResep,
            stok_digunakan_kg: stokDigunakanKg,
            net_kg: netKg,
            harga,
            harga_master: hargaMaster,
            subtotal,
            subtotal_master: subtotalMaster,
            supplier_nama: matchedPoIt?.snapshot_supplier?.nama_usaha || matchedPoIt?.supplier_nama || '',
            keterangan: it.keterangan || '-',
            cost_pk: costPK,
            cost_pb: costPB,
            nutrisi_pk: it.nutrisi_pk || it.nutrisiPK || {},
            nutrisi_pb: it.nutrisi_pb || it.nutrisiPB || {},
        };
    });

    const selisihPagu = paguTotal - totalBelanja;

    // 7. Food Cost per Sub Menu (Normal & Alergi)
    const normalItems = formattedItems.filter(it => it.tipe_porsi !== 'alergi');
    
    const foodCostNormalMap = {};
    subMenusList.forEach(sm => {
        foodCostNormalMap[sm.key] = {
            key: sm.key,
            sub_menu: sm.nama,
            count: 0,
            cost_pk: 0,
            cost_pb: 0,
        };
    });
    normalItems.forEach(it => {
        const k = it.sub_menu_key || 'sub_menu_1';
        if (!foodCostNormalMap[k]) {
            foodCostNormalMap[k] = { key: k, sub_menu: it.sub_menu, count: 0, cost_pk: 0, cost_pb: 0 };
        }
        foodCostNormalMap[k].count++;
        foodCostNormalMap[k].cost_pk += it.cost_pk;
        foodCostNormalMap[k].cost_pb += it.cost_pb;
    });

    const foodCostNormalList = Object.values(foodCostNormalMap);
    const totalFcPKNormal = foodCostNormalList.reduce((acc, row) => acc + row.cost_pk, 0);
    const totalFcPBNormal = foodCostNormalList.reduce((acc, row) => acc + row.cost_pb, 0);

    foodCostNormalList.forEach(row => {
        row.percent_pk = totalFcPKNormal > 0 ? (row.cost_pk / totalFcPKNormal) * 100 : 0;
        row.percent_pb = totalFcPBNormal > 0 ? (row.cost_pb / totalFcPBNormal) * 100 : 0;
    });

    // Food Cost for Allergen Variants in this menu
    const allergenFoodCostTables = [];
    menuAllergenTypes.forEach(jenis => {
        const subItems = formattedItems.filter(it => it.tipe_porsi === 'alergi' && it.jenis_alergi === jenis);
        const alFoodCostMap = {};
        subMenusList.forEach(sm => {
            alFoodCostMap[sm.key] = {
                key: sm.key,
                sub_menu: sm.nama,
                count: 0,
                cost_pk: 0,
                cost_pb: 0,
            };
        });

        formattedItems.forEach(it => {
            const k = it.sub_menu_key || 'sub_menu_1';
            if (!alFoodCostMap[k]) {
                alFoodCostMap[k] = { key: k, sub_menu: it.sub_menu, count: 0, cost_pk: 0, cost_pb: 0 };
            }

            if (it.tipe_porsi === 'alergi') {
                if (it.jenis_alergi === jenis) {
                    alFoodCostMap[k].sub_menu = `${it.sub_menu} (${it.nama_po})`;
                    alFoodCostMap[k].count++;
                    alFoodCostMap[k].cost_pk += it.cost_pk;
                    alFoodCostMap[k].cost_pb += it.cost_pb;
                }
            } else {
                const hasReplacementInSub = subItems.some(si => si.sub_menu_key === it.sub_menu_key);
                if (!hasReplacementInSub) {
                    alFoodCostMap[k].count++;
                    alFoodCostMap[k].cost_pk += it.cost_pk;
                    alFoodCostMap[k].cost_pb += it.cost_pb;
                }
            }
        });

        const list = Object.values(alFoodCostMap);
        const totalPKAl = list.reduce((acc, row) => acc + row.cost_pk, 0);
        const totalPBAl = list.reduce((acc, row) => acc + row.cost_pb, 0);

        list.forEach(row => {
            row.percent_pk = totalPKAl > 0 ? (row.cost_pk / totalPKAl) * 100 : 0;
            row.percent_pb = totalPBAl > 0 ? (row.cost_pb / totalPBAl) * 100 : 0;
        });

        allergenFoodCostTables.push({
            jenis_alergi: jenis,
            list,
            total_pk: totalPKAl,
            total_pb: totalPBAl,
        });
    });

    // 8. Kandungan Gizi (Sheet 2: C)
    const giziList = [];
    const akgPK = raw.akg_pk || wo.akg_pk || {};
    const akgPB = raw.akg_pb || wo.akg_pb || {};

    let energiPK = akgPK.energi || Number(wo.energi_pk) || 0;
    let proteinPK = akgPK.protein || Number(wo.protein_pk) || 0;
    let lemakPK = akgPK.lemak || Number(wo.lemak_pk) || 0;
    let karboPK = akgPK.karbohidrat || Number(wo.karbo_pk) || 0;
    let seratPK = akgPK.serat || Number(wo.serat_pk) || 0;

    let energiPB = akgPB.energi || Number(wo.energi_pb) || 0;
    let proteinPB = akgPB.protein || Number(wo.protein_pb) || 0;
    let lemakPB = akgPB.lemak || Number(wo.lemak_pb) || 0;
    let karboPB = akgPB.karbohidrat || Number(wo.karbo_pb) || 0;
    let seratPB = akgPB.serat || Number(wo.serat_pb) || 0;

    if (energiPK === 0) {
        normalItems.forEach(it => {
            energiPK += Number(it.nutrisi_pk?.energi || 0);
            proteinPK += Number(it.nutrisi_pk?.protein || 0);
            lemakPK += Number(it.nutrisi_pk?.lemak || 0);
            karboPK += Number(it.nutrisi_pk?.karbohidrat || 0);
            seratPK += Number(it.nutrisi_pk?.serat || 0);
        });
    }
    if (energiPB === 0) {
        normalItems.forEach(it => {
            energiPB += Number(it.nutrisi_pb?.energi || 0);
            proteinPB += Number(it.nutrisi_pb?.protein || 0);
            lemakPB += Number(it.nutrisi_pb?.lemak || 0);
            karboPB += Number(it.nutrisi_pb?.karbohidrat || 0);
            seratPB += Number(it.nutrisi_pb?.serat || 0);
        });
    }

    const resolveAkgEvalStatus = (energiVal, isPB) => {
        const res = getAkgStatusBadge({ energi: Number(energiVal) || 0 }, isPB);
        if (res.status === 'memenuhi') return { text: 'Memenuhi', type: 'memenuhi' };
        if (res.status === 'kurang') return { text: 'Di Bawah Rujukan', type: 'kurang' };
        if (res.status === 'lebih') return { text: 'Di Atas Rujukan', type: 'lebih' };
        return { text: 'Belum Ada Formula', type: 'empty' };
    };

    const pkNormalEval = resolveAkgEvalStatus(energiPK, false);
    const pbNormalEval = resolveAkgEvalStatus(energiPB, true);

    giziList.push({
        peruntukan: 'Normal',
        jenis_pm: 'PK & PB',
        pk: { energi: Number(energiPK.toFixed(1)), protein: Number(proteinPK.toFixed(1)), lemak: Number(lemakPK.toFixed(1)), karbo: Number(karboPK.toFixed(1)), serat: Number(seratPK.toFixed(1)), status: pkNormalEval.text, statusType: pkNormalEval.type },
        pb: { energi: Number(energiPB.toFixed(1)), protein: Number(proteinPB.toFixed(1)), lemak: Number(lemakPB.toFixed(1)), karbo: Number(karboPB.toFixed(1)), serat: Number(seratPB.toFixed(1)), status: pbNormalEval.text, statusType: pbNormalEval.type },
        status: pkNormalEval.text,
    });

    menuAllergenTypes.forEach(jenis => {
        const subItems = formattedItems.filter(it => it.tipe_porsi === 'alergi' && it.jenis_alergi === jenis);
        let alEnergiPK = 0, alProteinPK = 0, alLemakPK = 0, alKarboPK = 0, alSeratPK = 0;
        let alEnergiPB = 0, alProteinPB = 0, alLemakPB = 0, alKarboPB = 0, alSeratPB = 0;

        let specificAkg = null;
        if (rawAkgAlergi && typeof rawAkgAlergi === 'object') {
            specificAkg = rawAkgAlergi[jenis];
            if (!specificAkg) {
                const found = Object.entries(rawAkgAlergi).find(([k]) => k.toLowerCase().trim() === jenis.toLowerCase().trim());
                if (found) specificAkg = found[1];
            }
        }

        if (specificAkg && typeof specificAkg === 'object') {
            const spk = specificAkg.pk || specificAkg.akg_pk || {};
            const spb = specificAkg.pb || specificAkg.akg_pb || {};
            alEnergiPK = Number(spk.energi ?? spk.energy ?? 0) || 0;
            alProteinPK = Number(spk.protein ?? spk.prot ?? 0) || 0;
            alLemakPK = Number(spk.lemak ?? spk.lmk ?? 0) || 0;
            alKarboPK = Number(spk.karbohidrat ?? spk.karbo ?? 0) || 0;
            alSeratPK = Number(spk.serat ?? 0) || 0;

            alEnergiPB = Number(spb.energi ?? spb.energy ?? 0) || 0;
            alProteinPB = Number(spb.protein ?? spb.prot ?? 0) || 0;
            alLemakPB = Number(spb.lemak ?? spb.lmk ?? 0) || 0;
            alKarboPB = Number(spb.karbohidrat ?? spb.karbo ?? 0) || 0;
            alSeratPB = Number(spb.serat ?? 0) || 0;
        }

        if (formattedItems.length > 0 && (alEnergiPK === 0 && alEnergiPB === 0)) {
            formattedItems.forEach(it => {
                if (it.tipe_porsi === 'alergi') {
                    if (it.jenis_alergi === jenis) {
                        alEnergiPK += Number(it.nutrisi_pk?.energi || 0);
                        alProteinPK += Number(it.nutrisi_pk?.protein || 0);
                        alLemakPK += Number(it.nutrisi_pk?.lemak || 0);
                        alKarboPK += Number(it.nutrisi_pk?.karbohidrat || 0);
                        alSeratPK += Number(it.nutrisi_pk?.serat || 0);

                        alEnergiPB += Number(it.nutrisi_pb?.energi || 0);
                        alProteinPB += Number(it.nutrisi_pb?.protein || 0);
                        alLemakPB += Number(it.nutrisi_pb?.lemak || 0);
                        alKarboPB += Number(it.nutrisi_pb?.karbohidrat || 0);
                        alSeratPB += Number(it.nutrisi_pb?.serat || 0);
                    }
                } else {
                    const hasReplacementInSub = subItems.some(si => si.sub_menu_key === it.sub_menu_key);
                    if (!hasReplacementInSub) {
                        alEnergiPK += Number(it.nutrisi_pk?.energi || 0);
                        alProteinPK += Number(it.nutrisi_pk?.protein || 0);
                        alLemakPK += Number(it.nutrisi_pk?.lemak || 0);
                        alKarboPK += Number(it.nutrisi_pk?.karbohidrat || 0);
                        alSeratPK += Number(it.nutrisi_pk?.serat || 0);

                        alEnergiPB += Number(it.nutrisi_pb?.energi || 0);
                        alProteinPB += Number(it.nutrisi_pb?.protein || 0);
                        alLemakPB += Number(it.nutrisi_pb?.lemak || 0);
                        alKarboPB += Number(it.nutrisi_pb?.karbohidrat || 0);
                        alSeratPB += Number(it.nutrisi_pb?.serat || 0);
                    }
                }
            });
        }

        if (alEnergiPK === 0 && alEnergiPB === 0) {
            alEnergiPK = energiPK;
            alEnergiPB = energiPB;
        }

        const pkAlEval = resolveAkgEvalStatus(alEnergiPK, false);
        const pbAlEval = resolveAkgEvalStatus(alEnergiPB, true);

        giziList.push({
            peruntukan: `Alergi ${jenis}`,
            jenis_pm: 'PK & PB',
            pk: { energi: Number(alEnergiPK.toFixed(1)), protein: Number(alProteinPK.toFixed(1)), lemak: Number(alLemakPK.toFixed(1)), karbo: Number(alKarboPK.toFixed(1)), serat: Number(alSeratPK.toFixed(1)), status: pkAlEval.text, statusType: pkAlEval.type },
            pb: { energi: Number(alEnergiPB.toFixed(1)), protein: Number(alProteinPB.toFixed(1)), lemak: Number(alLemakPB.toFixed(1)), karbo: Number(alKarboPB.toFixed(1)), serat: Number(alSeratPB.toFixed(1)), status: pbAlEval.text, statusType: pbAlEval.type },
            status: pkAlEval.text,
        });
    });

    const flatGiziRows = [];
    giziList.forEach((g, idx) => {
        flatGiziRows.push({
            no: idx + 1,
            peruntukan: g.peruntukan,
            jenis_pm: 'PK',
            energi: g.pk?.energi ?? 0,
            protein: g.pk?.protein ?? 0,
            lemak: g.pk?.lemak ?? 0,
            karbo: g.pk?.karbo ?? 0,
            serat: g.pk?.serat ?? 0,
            status: g.pk?.status || g.status || 'Memenuhi',
            statusType: g.pk?.statusType || 'memenuhi',
            rowSpan: 2,
        });
        flatGiziRows.push({
            no: idx + 1,
            peruntukan: g.peruntukan,
            jenis_pm: 'PB',
            energi: g.pb?.energi ?? 0,
            protein: g.pb?.protein ?? 0,
            lemak: g.pb?.lemak ?? 0,
            karbo: g.pb?.karbo ?? 0,
            serat: g.pb?.serat ?? 0,
            status: g.pb?.status || g.status || 'Memenuhi',
            statusType: g.pb?.statusType || 'memenuhi',
            rowSpan: 0,
        });
    });

    // 9. Porsi Tambahan Produksi (Organoleptik, Sampel, Buffer)
    let ptRaw = wo.porsi_tambahan || raw.porsi_tambahan || {};
    if (typeof ptRaw === 'string') {
        try { ptRaw = JSON.parse(ptRaw); } catch { ptRaw = {}; }
    }
    const ptOrganoleptikPK = Number(ptRaw.organoleptik?.pk) || 0;
    const ptOrganoleptikPB = Number(ptRaw.organoleptik?.pb) || 0;
    const ptOrganoleptikTotal = ptOrganoleptikPK + ptOrganoleptikPB;

    const ptSampelPK = Number(ptRaw.sampel?.pk) || 0;
    const ptSampelPB = Number(ptRaw.sampel?.pb) || 0;
    const ptSampelTotal = ptSampelPK + ptSampelPB;

    const ptBufferPK = Number(ptRaw.buffer?.pk) || 0;
    const ptBufferPB = Number(ptRaw.buffer?.pb) || 0;
    const ptBufferTotal = ptBufferPK + ptBufferPB;

    const totalPtPK = ptOrganoleptikPK + ptSampelPK + ptBufferPK;
    const totalPtPB = ptOrganoleptikPB + ptSampelPB + ptBufferPB;
    const grandTotalPt = totalPtPK + totalPtPB;

    const totalProduksiPK = totalPK + totalPtPK;
    const totalProduksiPB = totalPB + totalPtPB;
    const grandTotalProduksi = totalPM + grandTotalPt;

    const porsiTambahanData = {
        organoleptik: { pk: ptOrganoleptikPK, pb: ptOrganoleptikPB, total: ptOrganoleptikTotal },
        sampel: { pk: ptSampelPK, pb: ptSampelPB, total: ptSampelTotal },
        buffer: { pk: ptBufferPK, pb: ptBufferPB, total: ptBufferTotal },
        totalPK: totalPtPK,
        totalPB: totalPtPB,
        grandTotal: grandTotalPt,
        totalProduksiPK,
        totalProduksiPB,
        grandTotalProduksi,
    };

    // 10. Jadwal Waktu Kegiatan Operasional SPPG (Fleksibel Multi-Sesi)
    let jadwalRaw = wo.jadwal_operasional || raw.jadwal_operasional || wo.catatan?.jadwal_operasional || {};
    if (typeof jadwalRaw === 'string') {
        try { jadwalRaw = JSON.parse(jadwalRaw); } catch { jadwalRaw = {}; }
    }

    function getStageWeight(key) {
        if (key === "persiapan") return 100;
        if (key === "pengolahan") return 200;
        if (key.startsWith("pengolahan_sesi_")) {
            const num = parseInt(key.replace("pengolahan_sesi_", ""), 10) || 1;
            return 200 + num;
        }
        if (key === "pemorsian") return 300;
        if (key.startsWith("pemorsian_sesi_")) {
            const num = parseInt(key.replace("pemorsian_sesi_", ""), 10) || 1;
            return 300 + num;
        }
        if (key?.includes("organolaptik") || key?.includes("organoleptik")) return 400;
        if (key === "distribusi") return 500;
        if (key.startsWith("distribusi_sesi_")) {
            const num = parseInt(key.replace("distribusi_sesi_", ""), 10) || 1;
            return 500 + num;
        }
        if (key === "pengambilan_ompreng") return 600;
        if (key.startsWith("pengambilan_ompreng_sesi_")) {
            const num = parseInt(key.replace("pengambilan_ompreng_sesi_", ""), 10) || 1;
            return 600 + num;
        }
        if (key === "pencucian_ompreng") return 700;
        if (key.startsWith("pencucian_ompreng_sesi_")) {
            const num = parseInt(key.replace("pencucian_ompreng_sesi_", ""), 10) || 1;
            return 700 + num;
        }
        return 999;
    }

    let jadwalOperasionalRows = [];
    if (Array.isArray(jadwalRaw._stage_order) && jadwalRaw._stage_order.length > 0) {
        jadwalRaw._stage_order.forEach((k, idx) => {
            const item = jadwalRaw[k];
            if (!item || typeof item !== "object" || item.aktif === false) return;
            if (!item.mulai && !item.selesai) return;
            const mulai = item.mulai || '--:--';
            const selesai = item.selesai || '--:--';
            jadwalOperasionalRows.push({
                key: k,
                no: idx + 1,
                nama: item.nama || k,
                mulai,
                selesai,
                rentang: `${mulai} - ${selesai}`,
                deskripsi: `Pukul ${mulai.replace(':', '.')} s.d ${selesai.replace(':', '.')} • ${item.nama || k}`,
            });
        });
    } else {
        const validKeys = Object.keys(jadwalRaw).filter((k) => {
            if (k.startsWith("_")) return false;
            const item = jadwalRaw[k];
            if (!item || typeof item !== "object") return false;
            if (item.aktif === false) return false;
            return Boolean(item.mulai || item.selesai);
        });

        validKeys.sort((a, b) => getStageWeight(a) - getStageWeight(b));

        validKeys.forEach((k, idx) => {
            const item = jadwalRaw[k];
            const mulai = item.mulai || '--:--';
            const selesai = item.selesai || '--:--';
            jadwalOperasionalRows.push({
                key: k,
                no: idx + 1,
                nama: item.nama || k,
                mulai,
                selesai,
                rentang: `${mulai} - ${selesai}`,
                deskripsi: `Pukul ${mulai.replace(':', '.')} s.d ${selesai.replace(':', '.')} • ${item.nama || k}`,
            });
        });
    }

    return {
        noWO,
        namaMenu,
        statusMenu,
        metodeWo,
        isManual,
        metodeWoLabel,
        siklus,
        subMenusAlergiList,
        subMenusAlergiStr,
        createdAt,
        updatedAt,
        diajukanPada,
        disetujuiPada,
        ditolakPada,
        poNo,
        catatanKeuangan,
        catatanResep,
        catatanPersiapan,
        catatanPengolahan,
        catatanPemorsian,
        globalPersiapan,
        globalPengolahan,
        globalPemorsian,
        flatGiziRows,
        dbPangan,
        tglDist,
        rincianSubMenuStr,
        subMenusList,
        rincianSubMenuMultiline,
        sppgName,
        totalPK,
        totalPB,
        totalPM,
        porsiTambahan: porsiTambahanData,
        jadwalOperasional: jadwalOperasionalRows,
        kpmMenerima,
        kpmTidakMenerima,
        rekapMenerima,
        rekapTidakMenerima,
        penerimaMenerimaList: kpmMenerima.map(k => ({
            nama_kpm: k.nama || '-',
            kategori: k.kategori || '-',
            jumlah_pk: k.pk,
            jumlah_pb: k.pb,
            total_pm: k.total,
            alergi_desc: k.keterangan_alergi_terdampak || '-',
        })),
        penerimaLiburList: kpmTidakMenerima.map(k => ({
            nama_kpm: k.nama || '-',
            kategori: k.kategori || '-',
            jumlah_pk: k.pk,
            jumlah_pb: k.pb,
            total_pm: k.total,
            alergi_desc: k.keterangan_alergi_terdampak || '-',
        })),
        menuAllergenTypes: Array.from(menuAllergenTypes),
        activeAllergens,
        normalPK,
        normalPB,
        normalTotal,
        paguRatePK,
        paguRatePB,
        paguNominalPK,
        paguNominalPB,
        paguTotal,
        formattedItems,
        totalNetKg,
        totalGrossKg,
        totalBelanja,
        selisihPagu,
        foodCostNormalList,
        totalFcPKNormal,
        totalFcPBNormal,
        allergenFoodCostTables,
        giziList,
        totalSasaranNormalPK: normalPK,
        totalSasaranNormalPB: normalPB,
        sasaranAlergiPerType: Object.fromEntries(
            activeAllergens.map(a => [a.jenis, { pk: a.pk, pb: a.pb, total: a.total }])
        ),
        paguBahanTotal: paguTotal,
        totalBelanjaPO: totalBelanja,
    };
}

// -------------------------------------------------------------
// 1. EXPORT WORK ORDER EXCEL (.XLSX) DENGAN EXCELJS
// -------------------------------------------------------------
export function expandWorkOrderPerMenu(wo) {
    if (!wo) return [];
    const raw = wo.raw || wo;
    let parsedCatatan = wo.catatan || raw.catatan || null;
    if (typeof parsedCatatan === "string") {
        try {
            parsedCatatan = JSON.parse(parsedCatatan);
        } catch (e) {
            parsedCatatan = null;
        }
    }
    const menusArr =
        Array.isArray(wo.menus) && wo.menus.length > 0
            ? wo.menus
            : Array.isArray(raw.menus) && raw.menus.length > 0
              ? raw.menus
              : parsedCatatan && Array.isArray(parsedCatatan.menus)
                ? parsedCatatan.menus
                : [];
    if (menusArr.length <= 1) {
        return [wo];
    }

    const allKelompoks = wo.kelompoks || raw.kelompoks || [];
    const allItems = wo.items || raw.items || [];

    return menusArr.map((mv, mIdx) => {
        const mKey = mv.menu_key || `menu_${mIdx + 1}`;
        const mLabel = mv.label || `Menu ${mIdx + 1}`;
        const mName = mv.nama_menu || raw.nama_menu || wo.nama || "-";
        const mSubs = Array.isArray(mv.sub_menus) ? mv.sub_menus : [];

        const scopedKelompoks = [];
        let calcPk = 0;
        let calcPb = 0;
        allKelompoks.forEach((k) => {
            const isMenerima = k.is_menerima !== false && k.status_menerima !== false;
            if (!isMenerima) return;
            const rincian = Array.isArray(k.rincian) ? k.rincian : [];
            if (rincian.length > 0) {
                const activeRincian = rincian.filter((r) => r.is_menerima !== false);
                const matchedRincian = activeRincian.filter(
                    (r) => (r.menu_key || k.menu_key || "menu_1") === mKey,
                );
                if (matchedRincian.length === 0) return;
                let kPk = 0;
                let kPb = 0;
                matchedRincian.forEach((r) => {
                    const tot =
                        Number(r.total ?? ((Number(r.jumlah_laki_laki) || 0) + (Number(r.jumlah_perempuan) || 0))) || 0;
                    if (r.jenis_porsi === "Porsi Kecil") kPk += tot;
                    else kPb += tot;
                });
                calcPk += kPk;
                calcPb += kPb;
                const baseNama = k.nama_kelompok || k.kelompok?.nama_kelompok || k.nama || "Kelompok";
                const isSplitAcrossMenus = matchedRincian.length < activeRincian.length;
                const subSuffix = isSplitAcrossMenus
                    ? matchedRincian.map((r) => r.sub_kategori).filter(Boolean).join(", ")
                    : "";
                const displayNama = subSuffix ? `${baseNama} (${subSuffix})` : baseNama;
                scopedKelompoks.push({
                    ...k,
                    nama_kelompok: displayNama,
                    ...(k.kelompok ? { kelompok: { ...k.kelompok, nama_kelompok: displayNama } } : {}),
                    porsi_kecil: kPk,
                    porsi_besar: kPb,
                    total_porsi_kecil: kPk,
                    total_porsi_besar: kPb,
                    total_penerima: kPk + kPb,
                    rincian: matchedRincian,
                });
            } else if ((k.menu_key || "menu_1") === mKey) {
                const kPk = Number(k.porsi_kecil ?? k.total_porsi_kecil ?? 0) || 0;
                const kPb = Number(k.porsi_besar ?? k.total_porsi_besar ?? 0) || 0;
                calcPk += kPk;
                calcPb += kPb;
                scopedKelompoks.push(k);
            }
        });

        const scopedItems = allItems.filter((it) => (it.menu_key || "menu_1") === mKey);
        const finalPk = mv.total_pk !== undefined ? Number(mv.total_pk) : calcPk;
        const finalPb = mv.total_pb !== undefined ? Number(mv.total_pb) : calcPb;
        const finalPm = mv.total_pm !== undefined ? Number(mv.total_pm) : finalPk + finalPb;

        const clonedRaw = {
            ...raw,
            nama_menu: `${mLabel}: ${mName}`,
            menus: [mv],
            sub_menus: mSubs,
            sub_menu_1: mSubs[0] || null,
            sub_menu_2: mSubs[1] || null,
            sub_menu_3: mSubs[2] || null,
            sub_menu_4: mSubs[3] || null,
            sub_menu_5: mSubs[4] || null,
            sub_menu_alergi: mv.sub_menu_alergi || raw.sub_menu_alergi || {},
            akg_pk: mv.akg_pk || raw.akg_pk || {},
            akg_pb: mv.akg_pb || raw.akg_pb || {},
            akg_alergi: mv.akg_alergi || raw.akg_alergi || {},
            total_pk: finalPk,
            total_pb: finalPb,
            total_pm: finalPm,
            porsi_pk: finalPk,
            porsi_pb: finalPb,
            total_porsi: finalPm,
            food_cost_pk: mv.food_cost_pk ?? raw.food_cost_pk ?? 0,
            food_cost_pb: mv.food_cost_pb ?? raw.food_cost_pb ?? 0,
            total_anggaran_master: mv.total_anggaran ?? raw.total_anggaran_master ?? 0,
            porsi_tambahan: mv.porsi_tambahan || raw.porsi_tambahan || null,
            items: scopedItems,
            kelompoks: scopedKelompoks,
            _menu_variant_label: mLabel,
        };

        return {
            ...wo,
            nama: `${mLabel}: ${mName}`,
            nama_menu: `${mLabel}: ${mName}`,
            menus: [mv],
            sub_menus: mSubs,
            sub_menu_alergi: mv.sub_menu_alergi || wo.sub_menu_alergi || {},
            akg_pk: mv.akg_pk || wo.akg_pk || {},
            akg_pb: mv.akg_pb || wo.akg_pb || {},
            akg_alergi: mv.akg_alergi || wo.akg_alergi || {},
            energi_pk: mv.akg_pk?.energi ?? wo.energi_pk ?? 0,
            protein_pk: mv.akg_pk?.protein ?? wo.protein_pk ?? 0,
            lemak_pk: mv.akg_pk?.lemak ?? wo.lemak_pk ?? 0,
            karbo_pk: mv.akg_pk?.karbohidrat ?? wo.karbo_pk ?? 0,
            serat_pk: mv.akg_pk?.serat ?? wo.serat_pk ?? 0,
            energi_pb: mv.akg_pb?.energi ?? wo.energi_pb ?? 0,
            protein_pb: mv.akg_pb?.protein ?? wo.protein_pb ?? 0,
            lemak_pb: mv.akg_pb?.lemak ?? wo.lemak_pb ?? 0,
            karbo_pb: mv.akg_pb?.karbohidrat ?? wo.karbo_pb ?? 0,
            serat_pb: mv.akg_pb?.serat ?? wo.serat_pb ?? 0,
            porsi_pk: finalPk,
            porsi_pb: finalPb,
            total_porsi: finalPm,
            total_pk: finalPk,
            total_pb: finalPb,
            total_pm: finalPm,
            total_kelompok: scopedKelompoks.length,
            cost_pk: mv.food_cost_pk ?? wo.cost_pk ?? 0,
            cost_pb: mv.food_cost_pb ?? wo.cost_pb ?? 0,
            total_anggaran: mv.total_anggaran ?? wo.total_anggaran ?? 0,
            items: scopedItems,
            kelompoks: scopedKelompoks,
            raw: clonedRaw,
            _menu_variant_label: mLabel,
        };
    });
}

export async function exportWorkOrderExcel(wo, options = {}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Work Order Excel");
    if (!confirmed) return false;
    const data = buildWorkOrderFullExportData(wo);
    const rawTgl = String(wo?.tanggal || wo?.tanggal_distribusi || "").substring(0, 10);
    const tglParts = rawTgl.split("-");
    const tglDdMmYyyy = tglParts.length === 3 ? `${tglParts[2]}-${tglParts[1]}-${tglParts[0]}` : new Intl.DateTimeFormat("en-GB", { timeZone: "Asia/Makassar", day: "2-digit", month: "2-digit", year: "numeric" }).format(new Date()).replace(/\//g, "-");
    const safeSppg = formatSppgTitleCase(String(data.sppgName || "SPPG").replace(/[\\/:*?"<>|]/g, " ").replace(/\s+/g, " ").trim() || "SPPG");
    const filename = `Menu MBG ${safeSppg} ${tglDdMmYyyy}.xlsx`;

    const workbook = new ExcelJS.Workbook();
    workbook.creator = 'SIPEGE SPPG';
    workbook.created = new Date();

    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await resolveKopLogosForExport(getActiveKopConfig(wo?.unit_sppg || wo?.unitSppg || null), "Work Order Excel");
        if (kopLogos.kiri?.rawBase64 && !kopLogos.kiri?.isBlank) {
            logoBgnId = workbook.addImage({
                base64: kopLogos.kiri.rawBase64,
                extension: kopLogos.kiri.extension || 'png',
            });
        }
        if (kopLogos.kanan?.rawBase64 && !kopLogos.kanan?.isBlank) {
            logoYayasanId = workbook.addImage({
                base64: kopLogos.kanan.rawBase64,
                extension: kopLogos.kanan.extension || 'png',
            });
        }
    } catch (e) {
        console.warn('Gagal memuat logo ke workbook Excel:', e);
    }

    const expandedMenus = expandWorkOrderPerMenu(wo);
    expandedMenus.forEach((menuWo, idx) => {
        const sheetName =
            expandedMenus.length > 1
                ? menuWo._menu_variant_label || `Menu ${idx + 1}`
                : "Work Order";
        const sheet = workbook.addWorksheet(sheetName, {
            views: [{ showGridLines: true }],
        });
        appendWorkOrderToExcelSheet(workbook, sheet, menuWo, logoBgnId, logoYayasanId, options);
    });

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

export function appendWorkOrderToExcelSheet(workbook, sheet, wo, logoBgnId = null, logoYayasanId = null, options = {}) {
    const data = buildWorkOrderFullExportData(wo);
    const sppgName = data.sppgName;

    // Reusable styles
    const borderThin = {
        top: { style: 'thin', color: { argb: 'FFCBD5E1' } },
        bottom: { style: 'thin', color: { argb: 'FFCBD5E1' } },
        left: { style: 'thin', color: { argb: 'FFCBD5E1' } },
        right: { style: 'thin', color: { argb: 'FFCBD5E1' } },
    };

    const headerFill = {
        type: 'pattern',
        pattern: 'solid',
        fgColor: { argb: 'FFF1F5F9' },
    };

    // Helper terpadu render Kop Surat Excel (Sheet 1, Sheet 2, Sheet 3)
    // Logo BGN rata kiri (sejajar tepi kiri kolom A), Logo Yayasan rata kanan (sejajar tepi kanan kolom terakhir)
    // Teks di tengah-tengah, tidak saling menutupi, peletakan logo simetris dan rapi
    function applyWorkOrderKop(sheet, maxCols, bgnId, yayasanId) {
        const lastColLetter = (function(n) {
            let s = '';
            while (n > 0) {
                let m = (n - 1) % 26;
                s = String.fromCharCode(65 + m) + s;
                n = Math.floor((n - m) / 26);
            }
            return s;
        })(maxCols);

        // Ketinggian baris kop surat
        sheet.getRow(1).height = 24;
        sheet.getRow(2).height = 18;
        sheet.getRow(3).height = 15;
        sheet.getRow(4).height = 15;

        const kopCfg = getActiveKopConfig(wo?.unit_sppg || wo?.unitSppg || null);
        sheet.mergeCells(`A1:${lastColLetter}1`);
        sheet.getCell('A1').value = (kopCfg?.nama_instansi_1 || kopCfg?.nama_unit || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase();
        sheet.getCell('A1').font = { name: 'Arial', size: 13, bold: true };
        sheet.getCell('A1').alignment = { horizontal: 'center', vertical: 'middle' };

        sheet.mergeCells(`A2:${lastColLetter}2`);
        sheet.getCell('A2').value = (kopCfg?.nama_instansi_2 || '').toUpperCase();
        sheet.getCell('A2').font = { name: 'Arial', size: 12, bold: true };
        sheet.getCell('A2').alignment = { horizontal: 'center', vertical: 'middle' };

        sheet.mergeCells(`A3:${lastColLetter}3`);
        sheet.getCell('A3').value = kopCfg?.alamat_lengkap || '';
        sheet.getCell('A3').font = { name: 'Arial', size: 9 };
        sheet.getCell('A3').alignment = { horizontal: 'center', vertical: 'middle' };

        sheet.mergeCells(`A4:${lastColLetter}4`);
        sheet.getCell('A4').value = kopCfg?.email ? `E-mail: ${kopCfg.email}` : '';
        sheet.getCell('A4').font = { name: 'Arial', size: 9, italic: true };
        sheet.getCell('A4').alignment = { horizontal: 'center', vertical: 'middle' };

        // Garis pemisah bawah kop (hitam medium)
        for (let c = 1; c <= maxCols; c++) {
            sheet.getRow(4).getCell(c).border = { bottom: { style: 'medium', color: { argb: 'FF000000' } } };
        }

        // Hitung pixel kumulatif kolom tabel
        const colPxOffsets = [0];
        let totalPx = 0;
        for (let c = 1; c <= maxCols; c++) {
            const w = sheet.getColumn(c).width || 15;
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

        const marginPx = 16;
        const logoW = 58;
        const logoH = 58;
        const targetBgnPx = marginPx;
        const targetYayasanPx = Math.max(0, totalPx - marginPx - logoW);

        const bgnPos = findColAndOffset(targetBgnPx);
        const yayasanPos = findColAndOffset(targetYayasanPx);
        const nativeRowOff = 8 * 9525; // ~8px dari atas baris 1

        if (bgnId !== null) {
            sheet.addImage(bgnId, {
                tl: { nativeCol: bgnPos.nativeCol, nativeColOff: bgnPos.nativeColOff, nativeRow: 0, nativeRowOff },
                ext: { width: logoW, height: logoH },
            });
        }
        if (yayasanId !== null) {
            sheet.addImage(yayasanId, {
                tl: { nativeCol: yayasanPos.nativeCol, nativeColOff: yayasanPos.nativeColOff, nativeRow: 0, nativeRowOff },
                ext: { width: logoW, height: logoH },
            });
        }
    }

    // =========================================================
    // BAGIAN 1: PERENCANAAN PRODUKSI (1 SHEET GABUNGAN)
    // =========================================================
    const sheet1 = sheet;

    let maxLenKpm = 28;
    [...(data.kpmMenerima || []), ...(data.kpmTidakMenerima || [])].forEach(k => {
        if (k.nama && k.nama.length > maxLenKpm) maxLenKpm = k.nama.length;
    });

    let maxLenB = 26;
    let maxLenC = 36;
    let maxLenD = 24;
    let maxLenQ = 24;
    data.formattedItems.forEach(it => {
        if (it.sub_menu && it.sub_menu.length > maxLenB) maxLenB = it.sub_menu.length;
        if (it.bahan_master && it.bahan_master.length > maxLenC) maxLenC = it.bahan_master.length;
        if (it.nama_po && it.nama_po.length > maxLenD) maxLenD = it.nama_po.length;
        if (it.keterangan && it.keterangan.length > maxLenQ) maxLenQ = it.keterangan.length;
    });

    sheet1.columns = [
        { width: 14 },                                                     // A
        { width: Math.min(Math.max(20, maxLenB + 4), 44) },                // B
        { width: Math.min(Math.max(34, maxLenKpm + 4, maxLenC + 4), 55) }, // C
        { width: Math.min(Math.max(24, maxLenD + 4), 38) },                // D
        { width: 16 },                                                     // E
        { width: 16 },                                                     // F
        { width: 32 },                                                     // G
        { width: 42 },                                                     // H
        { width: 14 },                                                     // I
        { width: 14 },                                                     // J
        { width: 14 },                                                     // K
        { width: 10 },                                                     // L
        { width: 10 },                                                     // M
        { width: 16 },                                                     // N
        { width: 16 },                                                     // O
        { width: 18 },                                                     // P
        { width: Math.max(34, Math.min(maxLenQ + 4, 52)) },                // Q
    ];

    // Render Kop Surat (17 kolom: A - Q)
    applyWorkOrderKop(sheet1, 17, logoBgnId, logoYayasanId);

    sheet1.addRow([]); // Gap Baris Kosong (Row 5)

    // Title Banner Bagian 1 (lebar penuh A - Q)
    const rowBanner1 = sheet1.addRow(['LAPORAN PERENCANAAN PRODUKSI MAKAN BERGIZI GRATIS']);
    sheet1.mergeCells(`A${rowBanner1.number}:Q${rowBanner1.number}`);
    rowBanner1.getCell(1).font = { name: 'Arial', size: 12, bold: true, color: { argb: 'FFFFFFFF' } };
    rowBanner1.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E3A8A' } };
    rowBanner1.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rowBanner1.height = 24;

    const rowBanner2 = sheet1.addRow([sppgName]);
    sheet1.mergeCells(`A${rowBanner2.number}:Q${rowBanner2.number}`);
    rowBanner2.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FFE0E7FF' } };
    rowBanner2.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E3A8A' } };
    rowBanner2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rowBanner2.height = 20;

    sheet1.addRow([]); // Gap Baris Kosong

    // A. Informasi Perencanaan
    const rInfoHead = sheet1.addRow(['A. Informasi Perencanaan']);
    sheet1.mergeCells(`A${rInfoHead.number}:H${rInfoHead.number}`);
    rInfoHead.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FF0F172A' } };
    rInfoHead.height = 22;

    // Row Info 1: No WO & Tgl Distribusi
    const rInfo1 = sheet1.addRow([
        'No. Perencanaan Produksi', '', `:  ${data.noWO}`, '',
        'Tanggal Distribusi Menu', '', `:  ${data.tglDist}`, ''
    ]);
    sheet1.mergeCells(`A${rInfo1.number}:B${rInfo1.number}`);
    sheet1.mergeCells(`C${rInfo1.number}:D${rInfo1.number}`);
    sheet1.mergeCells(`E${rInfo1.number}:F${rInfo1.number}`);
    sheet1.mergeCells(`G${rInfo1.number}:H${rInfo1.number}`);
    rInfo1.getCell(1).font = { bold: true };
    rInfo1.getCell(3).font = { bold: true, color: { argb: 'FF0F172A' } };
    rInfo1.getCell(5).font = { bold: true };
    rInfo1.getCell(7).font = { bold: true, color: { argb: 'FF1E3A8A' } };
    rInfo1.height = 20;

    // Row Info 2: Status Menu & Nama Menu
    const rInfo2 = sheet1.addRow([
        'Status Work Order', '', `:  ${data.statusMenu}`, '',
        'Nama Menu Produksi', '', `:  ${data.namaMenu}`, ''
    ]);
    sheet1.mergeCells(`A${rInfo2.number}:B${rInfo2.number}`);
    sheet1.mergeCells(`C${rInfo2.number}:D${rInfo2.number}`);
    sheet1.mergeCells(`E${rInfo2.number}:F${rInfo2.number}`);
    sheet1.mergeCells(`G${rInfo2.number}:H${rInfo2.number}`);
    rInfo2.getCell(1).font = { bold: true };
    rInfo2.getCell(3).font = { bold: true, color: { argb: 'FF047857' } };
    rInfo2.getCell(5).font = { bold: true };
    rInfo2.getCell(7).font = { bold: true };
    rInfo2.height = 20;

    // Row Info 3: Metode WO & Siklus Menu
    const rInfo3 = sheet1.addRow([
        'Metode Work Order', '', `:  ${data.metodeWoLabel}`, '',
        'Siklus Menu', '', `:  ${data.siklus}`, ''
    ]);
    sheet1.mergeCells(`A${rInfo3.number}:B${rInfo3.number}`);
    sheet1.mergeCells(`C${rInfo3.number}:D${rInfo3.number}`);
    sheet1.mergeCells(`E${rInfo3.number}:F${rInfo3.number}`);
    sheet1.mergeCells(`G${rInfo3.number}:H${rInfo3.number}`);
    rInfo3.getCell(1).font = { bold: true };
    rInfo3.getCell(3).font = { bold: true, color: { argb: data.isManual ? 'FF059669' : 'FF2563EB' } };
    rInfo3.getCell(5).font = { bold: true };
    rInfo3.getCell(7).font = { bold: true };
    rInfo3.height = 20;

    // Row Info 4: Database Pangan & Total Sasaran PM
    const rInfo4 = sheet1.addRow([
        'Database Pangan', '', `:  ${data.dbPangan}`, '',
        'Total Sasaran PM', '', `:  ${data.totalPM.toLocaleString('id-ID')} PM (PK: ${data.totalPK.toLocaleString('id-ID')}, PB: ${data.totalPB.toLocaleString('id-ID')})`, ''
    ]);
    sheet1.mergeCells(`A${rInfo4.number}:B${rInfo4.number}`);
    sheet1.mergeCells(`C${rInfo4.number}:D${rInfo4.number}`);
    sheet1.mergeCells(`E${rInfo4.number}:F${rInfo4.number}`);
    sheet1.mergeCells(`G${rInfo4.number}:H${rInfo4.number}`);
    rInfo4.getCell(1).font = { bold: true };
    rInfo4.getCell(5).font = { bold: true };
    rInfo4.getCell(7).font = { bold: true };
    rInfo4.height = 20;

    // Row Info 5: Rincian Sub Menu (Multiline Alt+Enter)
    const subMenuLines = data.subMenusList && data.subMenusList.length > 0
        ? data.subMenusList.map((sm, idx) => (idx === 0 ? `:  ${idx + 1}. ${sm.nama}` : `   ${idx + 1}. ${sm.nama}`)).join('\n')
        : ':  -';
    const rInfo5 = sheet1.addRow(['Rincian Sub Menu', '', subMenuLines, '', '', '', '', '']);
    sheet1.mergeCells(`A${rInfo5.number}:B${rInfo5.number}`);
    sheet1.mergeCells(`C${rInfo5.number}:H${rInfo5.number}`);
    rInfo5.getCell(1).font = { bold: true };
    rInfo5.getCell(1).alignment = { vertical: 'top' };
    rInfo5.getCell(3).alignment = { wrapText: true, vertical: 'top' };
    rInfo5.height = Math.max(26, (data.subMenusList?.length || 1) * 19);

    // Row Info 6: Sub Menu Pengganti Alergi & Ringkasan Alergi
    const rInfo6 = sheet1.addRow([
        'Menu Pengganti Alergi', '', `:  ${data.subMenusAlergiStr}`, '',
        'Ringkasan Alergi Sasaran', '', `:  ${data.activeAllergens.length > 0 ? data.activeAllergens.map(a => `${a.jenis}: ${a.total} PM`).join(', ') : 'Nihil'}`, ''
    ]);
    sheet1.mergeCells(`A${rInfo6.number}:B${rInfo6.number}`);
    sheet1.mergeCells(`C${rInfo6.number}:D${rInfo6.number}`);
    sheet1.mergeCells(`E${rInfo6.number}:F${rInfo6.number}`);
    sheet1.mergeCells(`G${rInfo6.number}:H${rInfo6.number}`);
    rInfo6.getCell(1).font = { bold: true };
    rInfo6.getCell(3).font = { color: { argb: data.subMenusAlergiStr !== '-' ? 'FFDC2626' : 'FF64748B' } };
    rInfo6.getCell(5).font = { bold: true };
    rInfo6.getCell(7).font = { color: { argb: data.activeAllergens.length > 0 ? 'FFDC2626' : 'FF64748B' } };
    rInfo6.height = 20;

    // Row Info 7: Riwayat Waktu & Approval
    const statusApprovalText = data.disetujuiPada !== '-' ? `Disetujui: ${data.disetujuiPada}` : (data.diajukanPada !== '-' ? `Diajukan: ${data.diajukanPada}` : (data.isManual ? 'Siap Produksi & Penyaluran' : 'Draft'));
    const rInfo7 = sheet1.addRow([
        'Riwayat Pembuatan', '', `:  Dibuat ${data.createdAt} • Diperbarui ${data.updatedAt}`, '',
        'Status Approval / PO', '', `:  ${data.poNo !== '-' ? 'No. PO: ' + data.poNo + ' • ' : ''}${statusApprovalText}`, ''
    ]);
    sheet1.mergeCells(`A${rInfo7.number}:B${rInfo7.number}`);
    sheet1.mergeCells(`C${rInfo7.number}:D${rInfo7.number}`);
    sheet1.mergeCells(`E${rInfo7.number}:F${rInfo7.number}`);
    sheet1.mergeCells(`G${rInfo7.number}:H${rInfo7.number}`);
    rInfo7.getCell(1).font = { bold: true };
    rInfo7.getCell(3).font = { size: 9.5 };
    rInfo7.getCell(5).font = { bold: true };
    rInfo7.getCell(7).font = { size: 9.5, bold: true, color: { argb: 'FF047857' } };
    rInfo7.height = 20;

    // Row Info 8 (if catatanResep exists): Petunjuk Resep
    if (data.catatanResep && data.catatanResep !== '-') {
        const rInfo8 = sheet1.addRow(['Catatan Resep / Masak', '', `:  ${data.catatanResep}`, '', '', '', '', '']);
        sheet1.mergeCells(`A${rInfo8.number}:B${rInfo8.number}`);
        sheet1.mergeCells(`C${rInfo8.number}:H${rInfo8.number}`);
        rInfo8.getCell(1).font = { bold: true };
        rInfo8.getCell(1).alignment = { vertical: 'top' };
        rInfo8.getCell(3).alignment = { wrapText: true, vertical: 'top' };
        rInfo8.height = 24;
    }

    sheet1.addRow([]); // Gap Baris Kosong

    // B. Data Penerima Manfaat Terdistribusi
    const rDistHead = sheet1.addRow(['B. Data Penerima Manfaat Terdistribusi']);
    sheet1.mergeCells(`A${rDistHead.number}:H${rDistHead.number}`);
    rDistHead.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FF0F172A' } };
    rDistHead.height = 22;

    sheet1.addRow([]); // Gap Baris Kosong

    // Tabel 1: Menerima
    const rT1Head = sheet1.addRow(['Tabel 1. Data Penerima Manfaat yang Menerima Menu']);
    sheet1.mergeCells(`A${rT1Head.number}:H${rT1Head.number}`);
    rT1Head.getCell(1).font = { name: 'Arial', size: 10.5, bold: true, color: { argb: 'FF047857' } };

    const rT1Cols = sheet1.addRow(['No', 'Status', 'Nama KPM', 'Kategori', 'Jumlah PK', 'Jumlah PB', 'Total PM', 'Keterangan Alergi (Menu Ini)']);
    rT1Cols.font = { bold: true };
    rT1Cols.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDCFCE7' } };
        cell.border = borderThin;
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
    });

    data.kpmMenerima.forEach((k, idx) => {
        const row = sheet1.addRow([
            idx + 1,
            'Menerima',
            k.nama,
            k.kategori,
            k.pk,
            k.pb,
            k.total,
            k.keterangan_alergi_terdampak || '-'
        ]);
        row.getCell(1).alignment = { horizontal: 'center' };
        row.getCell(2).alignment = { horizontal: 'center' };
        row.getCell(2).font = { bold: true, color: { argb: 'FF047857' } };
        row.getCell(3).font = { bold: true };
        row.getCell(4).alignment = { horizontal: 'center' };
        row.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(7).font = { bold: true };
        row.getCell(8).alignment = { wrapText: true };
        row.eachCell(cell => { cell.border = borderThin; });
    });

    const rT1Rekap = sheet1.addRow(['Rekap Total Penerima (Menerima):', '', '', '', data.rekapMenerima.pk, data.rekapMenerima.pb, data.rekapMenerima.total, '']);
    sheet1.mergeCells(`A${rT1Rekap.number}:D${rT1Rekap.number}`);
    rT1Rekap.font = { bold: true };
    rT1Rekap.getCell(1).alignment = { horizontal: 'right' };
    rT1Rekap.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
    rT1Rekap.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
    rT1Rekap.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
    rT1Rekap.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDCFCE7' } };
        cell.border = borderThin;
    });

    sheet1.addRow([]); // Gap Baris Kosong

    // Tabel 2: Tidak Menerima
    const rT2Head = sheet1.addRow(['Tabel 2. Data Penerima Manfaat yang Tidak Menerima Menu (Libur/Off)']);
    sheet1.mergeCells(`A${rT2Head.number}:H${rT2Head.number}`);
    rT2Head.getCell(1).font = { name: 'Arial', size: 10.5, bold: true, color: { argb: 'FFB91C1C' } };

    const rT2Cols = sheet1.addRow(['No', 'Status', 'Nama KPM', 'Kategori', 'Jumlah PK', 'Jumlah PB', 'Total PM', '']);
    sheet1.mergeCells(`G${rT2Cols.number}:H${rT2Cols.number}`);
    rT2Cols.font = { bold: true };
    rT2Cols.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEE2E2' } };
        cell.border = borderThin;
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
    });

    if (data.kpmTidakMenerima.length === 0) {
        const rEmpty = sheet1.addRow(['Seluruh KPM menerima pelayanan makanan pada tanggal ini (Nihil kelompok libur).', '', '', '', '', '', '', '']);
        sheet1.mergeCells(`A${rEmpty.number}:H${rEmpty.number}`);
        rEmpty.getCell(1).alignment = { horizontal: 'center' };
        rEmpty.getCell(1).font = { italic: true, color: { argb: 'FF64748B' } };
        rEmpty.eachCell(cell => { cell.border = borderThin; });
    } else {
        data.kpmTidakMenerima.forEach((k, idx) => {
            const row = sheet1.addRow([
                idx + 1,
                'Libur / Off',
                k.nama,
                k.kategori,
                k.pk,
                k.pb,
                k.total,
                ''
            ]);
            sheet1.mergeCells(`G${row.number}:H${row.number}`);
            row.getCell(1).alignment = { horizontal: 'center' };
            row.getCell(2).alignment = { horizontal: 'center' };
            row.getCell(2).font = { bold: true, color: { argb: 'FFB91C1C' } };
            row.getCell(4).alignment = { horizontal: 'center' };
            row.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
            row.eachCell(cell => { cell.border = borderThin; });
        });
    }

    const rT2Rekap = sheet1.addRow(['Rekap Total (Tidak Menerima):', '', '', '', data.rekapTidakMenerima.pk, data.rekapTidakMenerima.pb, data.rekapTidakMenerima.total, '']);
    sheet1.mergeCells(`A${rT2Rekap.number}:D${rT2Rekap.number}`);
    sheet1.mergeCells(`G${rT2Rekap.number}:H${rT2Rekap.number}`);
    rT2Rekap.font = { bold: true };
    rT2Rekap.getCell(1).alignment = { horizontal: 'right' };
    rT2Rekap.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
    rT2Rekap.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
    rT2Rekap.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
    rT2Rekap.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEE2E2' } };
        cell.border = borderThin;
    });

    sheet1.addRow([]); // Gap Baris Kosong

    // Tabel 3: Ringkasan Sasaran Porsi (Header 2 Baris: Merge Normal & Alergi, Baris 2 PK & PB)
    const rT3Head = sheet1.addRow(['Tabel 3. Ringkasan Sasaran Porsi Normal dan Alergi']);
    sheet1.mergeCells(`A${rT3Head.number}:H${rT3Head.number}`);
    rT3Head.getCell(1).font = { name: 'Arial', size: 10.5, bold: true, color: { argb: 'FF0F172A' } };

    // Baris 1: Grup Kategori (Normal, Alergi X, Alergi Y)
    const t3Row1 = ['Sasaran Normal', ''];
    // Baris 2: Sub Kolom (PK, PB)
    const t3Row2 = ['PK', 'PB'];
    // Baris Nilai: Angka
    const t3Values = [data.normalPK, data.normalPB];

    data.activeAllergens.forEach(al => {
        t3Row1.push(`Alergi ${al.jenis}`, '');
        t3Row2.push('PK', 'PB');
        t3Values.push(al.pk, al.pb);
    });

    // Pastikan lebar kolom cukup lega dan tidak terpotong
    for (let c = 1; c <= t3Row1.length; c++) {
        if (!sheet1.getColumn(c).width || sheet1.getColumn(c).width < 16) {
            sheet1.getColumn(c).width = 16;
        }
    }

    const rT3_1 = sheet1.addRow(t3Row1);
    rT3_1.height = 26;
    rT3_1.font = { bold: true };

    const rT3_2 = sheet1.addRow(t3Row2);
    rT3_2.height = 22;
    rT3_2.font = { bold: true };

    // Lakukan merge Baris 1 untuk setiap kategori 2 kolom
    const t3R1Num = rT3_1.number;
    const t3R2Num = rT3_2.number;

    let curCol = 1;
    // Merge Sasaran Normal (Kolom 1:2)
    sheet1.mergeCells(t3R1Num, curCol, t3R1Num, curCol + 1);
    curCol += 2;

    // Merge setiap Alergi (2 kolom per alergi)
    data.activeAllergens.forEach(() => {
        sheet1.mergeCells(t3R1Num, curCol, t3R1Num, curCol + 1);
        curCol += 2;
    });

    // Styling Header Baris 1 & 2
    [rT3_1, rT3_2].forEach(r => {
        r.eachCell({ includeEmpty: true }, cell => {
            cell.fill = headerFill;
            cell.border = borderThin;
            cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        });
    });

    const rT3Vals = sheet1.addRow(t3Values);
    rT3Vals.height = 24;
    rT3Vals.font = { bold: true };
    rT3Vals.eachCell({ includeEmpty: true }, (cell) => {
        cell.border = borderThin;
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
    });

    sheet1.addRow([]); // Gap Baris Kosong

    // Tabel 4: Porsi Tambahan Produksi (PK & PB)
    const rT4Head = sheet1.addRow(['Tabel 4. Alokasi Porsi Tambahan Produksi (PK & PB)']);
    sheet1.mergeCells(`A${rT4Head.number}:H${rT4Head.number}`);
    rT4Head.getCell(1).font = { name: 'Arial', size: 10.5, bold: true, color: { argb: 'FFB45309' } };

    const rT4Cols = sheet1.addRow([
        'No',
        'Kategori Porsi Tambahan',
        '',
        'Peruntukan & Deskripsi',
        'Porsi Kecil (PK)',
        'Porsi Besar (PB)',
        'Total Tambahan',
        'Keterangan Anggaran'
    ]);
    sheet1.mergeCells(`B${rT4Cols.number}:C${rT4Cols.number}`);
    rT4Cols.font = { bold: true };
    rT4Cols.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
        cell.border = borderThin;
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
    });

    const ptRows = [
        {
            no: 1,
            nama: 'Uji Organoleptik',
            desc: 'Uji sensori mutu rasa, aroma, tekstur & suhu sebelum distribusi',
            pk: data.porsiTambahan.organoleptik.pk,
            pb: data.porsiTambahan.organoleptik.pb,
            total: data.porsiTambahan.organoleptik.total,
            anggaran: 'Di luar pagu anggaran (Bahan diperhitungkan)'
        },
        {
            no: 2,
            nama: 'Sampel Makanan',
            desc: 'Sampel uji retensi keamanan pangan (24 jam) & inspeksi berkala',
            pk: data.porsiTambahan.sampel.pk,
            pb: data.porsiTambahan.sampel.pb,
            total: data.porsiTambahan.sampel.total,
            anggaran: 'Di luar pagu anggaran (Bahan diperhitungkan)'
        },
        {
            no: 3,
            nama: 'Buffer Produksi',
            desc: 'Cadangan darurat / tumpah / toleransi proses pemorsian',
            pk: data.porsiTambahan.buffer.pk,
            pb: data.porsiTambahan.buffer.pb,
            total: data.porsiTambahan.buffer.total,
            anggaran: 'Di luar pagu anggaran (Bahan diperhitungkan)'
        },
    ];

    ptRows.forEach(pt => {
        const row = sheet1.addRow([
            pt.no,
            pt.nama,
            '',
            pt.desc,
            pt.pk,
            pt.pb,
            pt.total,
            pt.anggaran
        ]);
        sheet1.mergeCells(`B${row.number}:C${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(2).font = { bold: true };
        row.getCell(2).alignment = { vertical: 'middle' };
        row.getCell(4).alignment = { wrapText: true, vertical: 'middle' };
        row.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(7).font = { bold: true };
        row.getCell(8).alignment = { wrapText: true, vertical: 'middle' };
        row.eachCell(cell => { cell.border = borderThin; });
    });

    // Baris Total Porsi Tambahan
    const rPtTot = sheet1.addRow([
        'Total Porsi Tambahan Produksi:', '', '', '',
        data.porsiTambahan.totalPK,
        data.porsiTambahan.totalPB,
        data.porsiTambahan.grandTotal,
        'Otomatis Masuk Kebutuhan Belanja PO'
    ]);
    sheet1.mergeCells(`A${rPtTot.number}:D${rPtTot.number}`);
    rPtTot.font = { bold: true };
    rPtTot.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
    rPtTot.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
    rPtTot.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
    rPtTot.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
    rPtTot.getCell(7).font = { bold: true, color: { argb: 'FFB45309' } };
    rPtTot.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
    rPtTot.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
        cell.border = borderThin;
    });

    // Baris Grand Total Produksi Fisik
    const rPtGrand = sheet1.addRow([
        'Grand Total Porsi Fisik Dimasak (Bahan Baku):', '', '', '',
        data.porsiTambahan.totalProduksiPK,
        data.porsiTambahan.totalProduksiPB,
        data.porsiTambahan.grandTotalProduksi,
        'Sasaran PM Reguler + Porsi Tambahan'
    ]);
    sheet1.mergeCells(`A${rPtGrand.number}:D${rPtGrand.number}`);
    rPtGrand.font = { bold: true };
    rPtGrand.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
    rPtGrand.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
    rPtGrand.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
    rPtGrand.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
    rPtGrand.getCell(7).font = { bold: true, color: { argb: 'FF047857' } };
    rPtGrand.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
    rPtGrand.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFD1FAE5' } };
        cell.border = borderThin;
    });

    sheet1.addRow([]); // Gap Baris Kosong

    // Tabel 5: Batas Pagu Anggaran
    const rT5Head = sheet1.addRow(['Tabel 5. Perhitungan Mencari Batas Pagu Anggaran (PK Rp 8.000 dan PB Rp 10.000)']);
    sheet1.mergeCells(`A${rT5Head.number}:H${rT5Head.number}`);
    rT5Head.getCell(1).font = { name: 'Arial', size: 10.5, bold: true, color: { argb: 'FF0F172A' } };

    const rT5Cols = sheet1.addRow(['No', 'Kategori Sasaran Porsi', '', 'Jumlah PM', 'Pagu / Porsi', 'Rumus Pagu', '', 'Total Pagu Anggaran']);
    sheet1.mergeCells(`B${rT5Cols.number}:C${rT5Cols.number}`);
    sheet1.mergeCells(`F${rT5Cols.number}:G${rT5Cols.number}`);
    rT5Cols.font = { bold: true };
    rT5Cols.eachCell(cell => {
        cell.fill = headerFill;
        cell.border = borderThin;
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
    });

    const rT5Pk = sheet1.addRow([1, 'Porsi Kecil (PK - PAUD/TK & SD 1-3)', '', data.totalPK, 8000, `${data.totalPK} PM × Rp 8.000`, '', data.paguNominalPK]);
    sheet1.mergeCells(`B${rT5Pk.number}:C${rT5Pk.number}`);
    sheet1.mergeCells(`F${rT5Pk.number}:G${rT5Pk.number}`);
    rT5Pk.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rT5Pk.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
    rT5Pk.getCell(5).alignment = { horizontal: 'right', vertical: 'middle' };
    rT5Pk.getCell(5).numFmt = '"Rp "#,##0';
    rT5Pk.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
    rT5Pk.getCell(8).alignment = { horizontal: 'right', vertical: 'middle' };
    rT5Pk.getCell(8).font = { bold: true };
    rT5Pk.getCell(8).numFmt = '"Rp "#,##0';
    rT5Pk.eachCell(cell => { cell.border = borderThin; });

    const rT5Pb = sheet1.addRow([2, 'Porsi Besar (PB - SD 4-6, SMP, SMA, Tendik)', '', data.totalPB, 10000, `${data.totalPB} PM × Rp 10.000`, '', data.paguNominalPB]);
    sheet1.mergeCells(`B${rT5Pb.number}:C${rT5Pb.number}`);
    sheet1.mergeCells(`F${rT5Pb.number}:G${rT5Pb.number}`);
    rT5Pb.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rT5Pb.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
    rT5Pb.getCell(5).alignment = { horizontal: 'right', vertical: 'middle' };
    rT5Pb.getCell(5).numFmt = '"Rp "#,##0';
    rT5Pb.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
    rT5Pb.getCell(8).alignment = { horizontal: 'right', vertical: 'middle' };
    rT5Pb.getCell(8).font = { bold: true };
    rT5Pb.getCell(8).numFmt = '"Rp "#,##0';
    rT5Pb.eachCell(cell => { cell.border = borderThin; });

    const rT5Tot = sheet1.addRow(['Total Batas Pagu Anggaran MBG:', '', '', data.totalPM, '', 'Pagu PK + Pagu PB', '', data.paguTotal]);
    sheet1.mergeCells(`A${rT5Tot.number}:C${rT5Tot.number}`);
    sheet1.mergeCells(`F${rT5Tot.number}:G${rT5Tot.number}`);
    rT5Tot.font = { bold: true };
    rT5Tot.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
    rT5Tot.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
    rT5Tot.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
    rT5Tot.getCell(8).alignment = { horizontal: 'right', vertical: 'middle' };
    rT5Tot.getCell(8).font = { bold: true, color: { argb: 'FF1E3A8A' } };
    rT5Tot.getCell(8).numFmt = '"Rp "#,##0';
    rT5Tot.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDBEAFE' } };
        cell.border = borderThin;
    });

    sheet1.addRow([]); // Gap Baris Kosong

    // Tabel 6: Jadwal Waktu Kegiatan Operasional SPPG
    const rT6Head = sheet1.addRow(['Tabel 6. Jadwal Waktu Kegiatan Operasional SPPG (9 Tahapan Kerja)']);
    sheet1.mergeCells(`A${rT6Head.number}:H${rT6Head.number}`);
    rT6Head.getCell(1).font = { name: 'Arial', size: 10.5, bold: true, color: { argb: 'FF312E81' } };

    const rT6Cols = sheet1.addRow([
        'No',
        'Tahapan Kegiatan Operasional',
        '',
        'Jam Mulai',
        'Jam Selesai',
        'Rentang Jam Operasional',
        'Deskripsi Kegiatan Kerja',
        ''
    ]);
    sheet1.mergeCells(`B${rT6Cols.number}:C${rT6Cols.number}`);
    sheet1.mergeCells(`G${rT6Cols.number}:H${rT6Cols.number}`);
    rT6Cols.font = { bold: true };
    rT6Cols.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFE0E7FF' } };
        cell.border = borderThin;
        cell.alignment = { horizontal: 'center', vertical: 'middle' };
    });

    (data.jadwalOperasional || []).forEach(j => {
        const row = sheet1.addRow([
            j.no,
            j.nama,
            '',
            j.mulai,
            j.selesai,
            `${j.mulai} - ${j.selesai}`,
            j.deskripsi,
            ''
        ]);
        sheet1.mergeCells(`B${row.number}:C${row.number}`);
        sheet1.mergeCells(`G${row.number}:H${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(2).font = { bold: true };
        row.getCell(2).alignment = { vertical: 'middle' };
        row.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(6).font = { bold: true, color: { argb: 'FF312E81' } };
        row.getCell(7).alignment = { wrapText: true, vertical: 'middle' };
        row.eachCell(cell => { cell.border = borderThin; });
    });


    // =========================================================
    // BAGIAN 2: FORMULA MAKANAN (LANJUTAN DALAM 1 SHEET)
    // =========================================================
    const sheet2 = sheet1;
    sheet2.addRow([]);
    sheet2.addRow([]);

    // Title Banner Sheet 2
    const rowBanner1_s2 = sheet2.addRow(['LAPORAN FORMULA MAKANAN & KEBUTUHAN BELANJA MBG']);
    sheet2.mergeCells(`A${rowBanner1_s2.number}:Q${rowBanner1_s2.number}`);
    rowBanner1_s2.getCell(1).font = { name: 'Arial', size: 12, bold: true, color: { argb: 'FFFFFFFF' } };
    rowBanner1_s2.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF047857' } };
    rowBanner1_s2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rowBanner1_s2.height = 24;

    const rowBanner2_s2 = sheet2.addRow([sppgName]);
    sheet2.mergeCells(`A${rowBanner2_s2.number}:Q${rowBanner2_s2.number}`);
    rowBanner2_s2.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FFD1FAE5' } };
    rowBanner2_s2.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF047857' } };
    rowBanner2_s2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rowBanner2_s2.height = 20;

    sheet2.addRow([]); // Gap Baris Kosong

    if (data.isManual) {
        // A. Rincian Komponen Hidangan & Ketentuan Work Order Manual
        const rManualHead = sheet2.addRow(['A. Rincian Komponen Hidangan & Ketentuan Work Order Manual']);
        sheet2.mergeCells(`A${rManualHead.number}:Q${rManualHead.number}`);
        rManualHead.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FF0F172A' } };
        rManualHead.height = 22;

        const rManualInfo = sheet2.addRow([
            'Informasi Work Order Manual (Non-PO TKPI): Work order ini berstatus Manual (Input Mandiri). Bahan baku disiapkan dan dikelola langsung oleh unit SPPG tanpa melalui modul belanja Purchase Order (PO) sistem. Standar gizi dievaluasi berdasarkan Standar Angka Kecukupan Gizi (AKG) Badan Gizi Nasional.'
        ]);
        sheet2.mergeCells(`A${rManualInfo.number}:Q${rManualInfo.number}`);
        rManualInfo.getCell(1).font = { name: 'Arial', size: 9, italic: true, color: { argb: 'FF92400E' } };
        rManualInfo.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
        rManualInfo.getCell(1).alignment = { wrapText: true, vertical: 'middle' };
        rManualInfo.height = 28;

        const rManualCols = sheet2.addRow([
            'No',
            'Komponen Sub Menu', '', '', '',
            'Kategori Hidangan', '', '',
            'Status Distribusi', '', '', '', '', '', '', '', ''
        ]);
        sheet2.mergeCells(`B${rManualCols.number}:E${rManualCols.number}`);
        sheet2.mergeCells(`F${rManualCols.number}:H${rManualCols.number}`);
        sheet2.mergeCells(`I${rManualCols.number}:Q${rManualCols.number}`);
        rManualCols.font = { bold: true };
        rManualCols.height = 24;
        rManualCols.eachCell(cell => {
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDCFCE7' } };
            cell.border = borderThin;
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        });

        data.subMenusList.forEach((sm, idx) => {
            const r = sheet2.addRow([
                idx + 1,
                sm.nama, '', '', '',
                sm.label || `Komponen ${idx + 1}`, '', '',
                'Tersaji untuk Seluruh Sasaran Penerima Manfaat', '', '', '', '', '', '', '', ''
            ]);
            sheet2.mergeCells(`B${r.number}:E${r.number}`);
            sheet2.mergeCells(`F${r.number}:H${r.number}`);
            sheet2.mergeCells(`I${r.number}:Q${r.number}`);
            r.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            r.getCell(2).font = { bold: true };
            r.getCell(2).alignment = { vertical: 'middle' };
            r.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            r.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };
            r.getCell(9).font = { color: { argb: 'FF047857' } };
            r.eachCell(cell => { cell.border = borderThin; });
            r.height = 22;
        });

        const rManualPagu = sheet2.addRow([
            'Total Batas Pagu Anggaran MBG:', '', '', '', '', '', '', '',
            `${data.totalPM.toLocaleString('id-ID')} PM Sasaran`, '', '', '',
            data.paguTotal, '', '', '', ''
        ]);
        sheet2.mergeCells(`A${rManualPagu.number}:H${rManualPagu.number}`);
        sheet2.mergeCells(`I${rManualPagu.number}:L${rManualPagu.number}`);
        sheet2.mergeCells(`M${rManualPagu.number}:Q${rManualPagu.number}`);
        rManualPagu.font = { bold: true };
        rManualPagu.height = 24;
        rManualPagu.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
        rManualPagu.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };
        rManualPagu.getCell(13).alignment = { horizontal: 'right', vertical: 'middle' };
        rManualPagu.getCell(13).numFmt = '"Rp "#,##0';
        rManualPagu.eachCell(cell => {
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDBEAFE' } };
            cell.border = borderThin;
        });
    } else {
        // A. Pemilihan Bahan Pangan
        const rBahanHead = sheet2.addRow(['A. Pemilihan Bahan Pangan']);
        sheet2.mergeCells(`A${rBahanHead.number}:Q${rBahanHead.number}`);
        rBahanHead.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FF0F172A' } };
        rBahanHead.height = 22;

    // Header 2 Baris: Baris 1 merge PK PB, Baris 2 PK dan PB pisah kolom
    const rBahanCols1 = sheet2.addRow([
        'No',
        'Sub Menu',
        'Bahan Pangan Master',
        'Nama PO',
        'Satuan',
        'Jenis',
        'Peruntukan Porsi',
        'Berat Bersih (g)',
        '',
        'Berat Kotor (kg)',
        '',
        'BDD (%)',
        'Buffer (%)',
        'Kebutuhan (PO)',
        'Harga/Satuan',
        'Subtotal',
        'Keterangan'
    ]);

    const rBahanCols2 = sheet2.addRow([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        'PK',
        'PB',
        'PK',
        'PB',
        '',
        '',
        '',
        '',
        '',
        ''
    ]);

    const r1Num = rBahanCols1.number;
    const r2Num = rBahanCols2.number;

    // Vertical Merges
    ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'L', 'M', 'N', 'O', 'P', 'Q'].forEach(col => {
        sheet2.mergeCells(`${col}${r1Num}:${col}${r2Num}`);
    });

    // Horizontal Merges
    sheet2.mergeCells(`H${r1Num}:I${r1Num}`); // Berat Bersih (g)
    sheet2.mergeCells(`J${r1Num}:K${r1Num}`); // Berat Kotor (kg)

    [rBahanCols1, rBahanCols2].forEach(r => {
        r.font = { bold: true };
        r.height = 22;
        r.eachCell(cell => {
            cell.fill = headerFill;
            cell.border = borderThin;
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        });
    });

    let totalGramPK = 0;
    let totalGramPB = 0;
    let totalGrossKgPK = 0;
    let totalGrossKgPB = 0;

    data.formattedItems.forEach(it => {
        totalGramPK += it.gram_pk;
        totalGramPB += it.gram_pb;
        totalGrossKgPK += it.gross_kg_pk;
        totalGrossKgPB += it.gross_kg_pb;

        const row = sheet2.addRow([
            it.no,
            it.sub_menu,
            it.bahan_master,
            it.nama_po,
            it.satuan,
            it.jenis,
            it.peruntukan,
            it.gram_pk,                          // Pure number
            it.gram_pb,                          // Pure number
            Number(it.gross_kg_pk.toFixed(2)),   // Pure number
            Number(it.gross_kg_pb.toFixed(2)),   // Pure number
            it.bdd,
            it.buffer,
            it.total_gross,
            it.harga,
            it.subtotal,
            it.keterangan || '-'
        ]);

        row.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(2).alignment = { vertical: 'middle', wrapText: true };
        row.getCell(3).alignment = { vertical: 'middle', wrapText: true };
        row.getCell(4).alignment = { vertical: 'middle', wrapText: true };
        row.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };

        // Angka-angka rata tengah agar mudah dilihat
        row.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(8).numFmt = '#,##0.00';
        row.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(9).numFmt = '#,##0.00';

        row.getCell(10).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(10).numFmt = '#,##0.00';
        row.getCell(11).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(11).numFmt = '#,##0.00';

        row.getCell(12).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(13).alignment = { horizontal: 'center', vertical: 'middle' };

        row.getCell(14).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(14).font = { bold: true };
        row.getCell(14).numFmt = '#,##0.00';

        row.getCell(15).alignment = { horizontal: 'right', vertical: 'middle' };
        row.getCell(15).numFmt = '"Rp "#,##0';

        row.getCell(16).alignment = { horizontal: 'right', vertical: 'middle' };
        row.getCell(16).font = { bold: true };
        row.getCell(16).numFmt = '"Rp "#,##0';

        row.getCell(17).alignment = { vertical: 'middle', wrapText: true };
        row.eachCell(cell => { cell.border = borderThin; });

        // Tinggi baris dinamis agar keterangan/nama menu tidak terpotong
        const colB_w = sheet2.getColumn(2).width || 28;
        const colC_w = sheet2.getColumn(3).width || 38;
        const colD_w = sheet2.getColumn(4).width || 26;
        const colQ_w = sheet2.getColumn(17).width || 36;
        const lB = Math.ceil(((it.sub_menu || '').length) / (colB_w * 0.85));
        const lC = Math.ceil(((it.bahan_master || '').length) / (colC_w * 0.85));
        const lD = Math.ceil(((it.nama_po || '').length) / (colD_w * 0.85));
        const lQ = Math.ceil(((it.keterangan || '').length) / (colQ_w * 0.85));
        const maxL_s2 = Math.max(1, lB, lC, lD, lQ);
        row.height = Math.min(Math.max(20, maxL_s2 * 14 + 4), 65);
    });

    // Total Kebutuhan Bahan (Pisah Total PK dan PB)
    const rTotBahan1 = sheet2.addRow([
        'Total Kebutuhan Bahan:', '', '', '', '', '', '',
        Number(totalGramPK.toFixed(2)),
        Number(totalGramPB.toFixed(2)),
        Number(totalGrossKgPK.toFixed(2)),
        Number(totalGrossKgPB.toFixed(2)),
        '', '',
        data.totalGrossKg,
        '',
        data.totalBelanja,
        ''
    ]);
    sheet2.mergeCells(`A${rTotBahan1.number}:G${rTotBahan1.number}`);
    rTotBahan1.font = { bold: true };
    rTotBahan1.height = 22;
    rTotBahan1.getCell(1).alignment = { horizontal: 'right' };
    [8, 9, 10, 11, 14].forEach(c => {
        rTotBahan1.getCell(c).alignment = { horizontal: 'center', vertical: 'middle' };
        rTotBahan1.getCell(c).numFmt = '#,##0.00';
    });
    rTotBahan1.getCell(16).alignment = { horizontal: 'right', vertical: 'middle' };
    rTotBahan1.getCell(16).numFmt = '"Rp "#,##0';
    rTotBahan1.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        cell.border = borderThin;
    });

    const rTotBahan2 = sheet2.addRow(['Batas Pagu Anggaran MBG:', '', '', '', '', '', '', '', '', '', '', '', '', data.paguTotal, '', '', '']);
    sheet2.mergeCells(`A${rTotBahan2.number}:M${rTotBahan2.number}`);
    sheet2.mergeCells(`N${rTotBahan2.number}:Q${rTotBahan2.number}`);
    rTotBahan2.font = { bold: true };
    rTotBahan2.height = 22;
    rTotBahan2.getCell(1).alignment = { horizontal: 'right' };
    rTotBahan2.getCell(14).alignment = { horizontal: 'right' };
    rTotBahan2.getCell(14).numFmt = '"Rp "#,##0';
    rTotBahan2.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFFFBEB' } };
        cell.border = borderThin;
    });

    const rTotBahan3 = sheet2.addRow(['Total Belanja Formulasi:', '', '', '', '', '', '', '', '', '', '', '', '', data.totalBelanja, '', '', '']);
    sheet2.mergeCells(`A${rTotBahan3.number}:M${rTotBahan3.number}`);
    sheet2.mergeCells(`N${rTotBahan3.number}:Q${rTotBahan3.number}`);
    rTotBahan3.font = { bold: true };
    rTotBahan3.height = 22;
    rTotBahan3.getCell(1).alignment = { horizontal: 'right' };
    rTotBahan3.getCell(14).alignment = { horizontal: 'right' };
    rTotBahan3.getCell(14).numFmt = '"Rp "#,##0';
    rTotBahan3.getCell(14).font = { bold: true, color: { argb: 'FF1E3A8A' } };
    rTotBahan3.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF0FDF4' } };
        cell.border = borderThin;
    });

    const rTotBahan4 = sheet2.addRow(['Selisih / Efisiensi Anggaran:', '', '', '', '', '', '', '', '', '', '', '', '', `${formatRupiahNum(data.selisihPagu)} ${data.selisihPagu >= 0 ? '(Sisa Pagu)' : '(Melebihi Pagu)'}`, '', '', '']);
    sheet2.mergeCells(`A${rTotBahan4.number}:M${rTotBahan4.number}`);
    sheet2.mergeCells(`N${rTotBahan4.number}:Q${rTotBahan4.number}`);
    rTotBahan4.font = { bold: true };
    rTotBahan4.height = 24;
    rTotBahan4.getCell(1).alignment = { horizontal: 'right' };
    rTotBahan4.getCell(14).alignment = { horizontal: 'right' };
    rTotBahan4.getCell(14).font = { bold: true, color: { argb: data.selisihPagu >= 0 ? 'FF15803D' : 'FFB91C1C' } };
    rTotBahan4.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: data.selisihPagu >= 0 ? 'FFDCFCE7' : 'FFFEE2E2' } };
        cell.border = borderThin;
    });

    sheet2.addRow([]); // Gap Baris Kosong

    // B. Food Cost
    const rFcHead = sheet2.addRow(['B. Food Cost']);
    sheet2.mergeCells(`A${rFcHead.number}:Q${rFcHead.number}`);
    rFcHead.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FF0F172A' } };
    rFcHead.height = 22;

    sheet2.addRow([]); // Gap Baris Kosong

    // Tabel 1. Rincian Food Cost Per Sub Menu Normal (Header 2 Baris: Food Cost & Persentase Pisah PK PB)
    const rFc1Head = sheet2.addRow(['Tabel 1. Rincian Food Cost Per Sub Menu Normal']);
    sheet2.mergeCells(`A${rFc1Head.number}:H${rFc1Head.number}`);
    rFc1Head.getCell(1).font = { name: 'Arial', size: 10.5, bold: true, color: { argb: 'FF0369A1' } };

    const rFc1Cols1 = sheet2.addRow(['No', 'Sub Menu', '', 'Jumlah Bahan Baku', 'Food Cost (Rp)', '', 'Persentase (%)', '']);
    const rFc1Cols2 = sheet2.addRow(['', '', '', '', 'PK', 'PB', 'PK', 'PB']);
    const fcR1 = rFc1Cols1.number;
    const fcR2 = rFc1Cols2.number;

    sheet2.mergeCells(`A${fcR1}:A${fcR2}`);
    sheet2.mergeCells(`B${fcR1}:C${fcR2}`);
    sheet2.mergeCells(`D${fcR1}:D${fcR2}`);
    sheet2.mergeCells(`E${fcR1}:F${fcR1}`); // Food Cost (Rp)
    sheet2.mergeCells(`G${fcR1}:H${fcR1}`); // Persentase (%)

    [rFc1Cols1, rFc1Cols2].forEach(r => {
        r.font = { bold: true };
        r.height = 22;
        r.eachCell(cell => {
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFE0F2FE' } };
            cell.border = borderThin;
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        });
    });

    data.foodCostNormalList.forEach((row, idx) => {
        const r = sheet2.addRow([
            idx + 1,
            row.sub_menu,
            '',
            `${row.count} Bahan`,
            row.cost_pk,
            row.cost_pb,
            Number(row.percent_pk.toFixed(1)), // Angka murni
            Number(row.percent_pb.toFixed(1))  // Angka murni
        ]);
        sheet2.mergeCells(`B${r.number}:C${r.number}`);
        r.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        r.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
        r.getCell(5).alignment = { horizontal: 'right', vertical: 'middle' };
        r.getCell(5).numFmt = '"Rp "#,##0';
        r.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
        r.getCell(6).numFmt = '"Rp "#,##0';
        r.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
        r.getCell(7).numFmt = '#,##0.0';
        r.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
        r.getCell(8).numFmt = '#,##0.0';
        r.eachCell(cell => { cell.border = borderThin; });
    });

    const rFc1Rekap = sheet2.addRow(['Rekap Total Food Cost Normal:', '', '', '', data.totalFcPKNormal, data.totalFcPBNormal, 100, 100]);
    sheet2.mergeCells(`A${rFc1Rekap.number}:D${rFc1Rekap.number}`);
    rFc1Rekap.font = { bold: true };
    rFc1Rekap.getCell(1).alignment = { horizontal: 'right' };
    rFc1Rekap.getCell(5).alignment = { horizontal: 'right' };
    rFc1Rekap.getCell(5).numFmt = '"Rp "#,##0';
    rFc1Rekap.getCell(6).alignment = { horizontal: 'right' };
    rFc1Rekap.getCell(6).numFmt = '"Rp "#,##0';
    rFc1Rekap.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
    rFc1Rekap.getCell(7).numFmt = '#,##0.0';
    rFc1Rekap.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
    rFc1Rekap.getCell(8).numFmt = '#,##0.0';
    rFc1Rekap.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFE0F2FE' } };
        cell.border = borderThin;
    });

    // Tabel 2..n Food Cost Alergi (jika ada)
    data.allergenFoodCostTables.forEach((alt, tIdx) => {
        sheet2.addRow([]); // Gap Baris Kosong
        const rAltHead = sheet2.addRow([`Tabel ${tIdx + 2}. Rincian Food Cost Per Sub Menu Alergi ${alt.jenis_alergi}`]);
        sheet2.mergeCells(`A${rAltHead.number}:H${rAltHead.number}`);
        rAltHead.getCell(1).font = { name: 'Arial', size: 10.5, bold: true, color: { argb: 'FFB91C1C' } };

        const rAltCols1 = sheet2.addRow(['No', 'Sub Menu', '', 'Jumlah Bahan Baku', 'Food Cost (Rp)', '', 'Persentase (%)', '']);
        const rAltCols2 = sheet2.addRow(['', '', '', '', 'PK', 'PB', 'PK', 'PB']);
        const alR1 = rAltCols1.number;
        const alR2 = rAltCols2.number;

        sheet2.mergeCells(`A${alR1}:A${alR2}`);
        sheet2.mergeCells(`B${alR1}:C${alR2}`);
        sheet2.mergeCells(`D${alR1}:D${alR2}`);
        sheet2.mergeCells(`E${alR1}:F${alR1}`);
        sheet2.mergeCells(`G${alR1}:H${alR1}`);

        [rAltCols1, rAltCols2].forEach(r => {
            r.font = { bold: true };
            r.height = 22;
            r.eachCell(cell => {
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEE2E2' } };
                cell.border = borderThin;
                cell.alignment = { horizontal: 'center', vertical: 'middle' };
            });
        });

        alt.list.forEach((row, idx) => {
            const r = sheet2.addRow([
                idx + 1,
                row.sub_menu,
                '',
                `${row.count} Bahan`,
                row.cost_pk,
                row.cost_pb,
                Number(row.percent_pk.toFixed(1)), // Angka murni
                Number(row.percent_pb.toFixed(1))  // Angka murni
            ]);
            sheet2.mergeCells(`B${r.number}:C${r.number}`);
            r.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            r.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
            r.getCell(5).alignment = { horizontal: 'right', vertical: 'middle' };
            r.getCell(5).numFmt = '"Rp "#,##0';
            r.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
            r.getCell(6).numFmt = '"Rp "#,##0';
            r.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
            r.getCell(7).numFmt = '#,##0.0';
            r.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
            r.getCell(8).numFmt = '#,##0.0';
            r.eachCell(cell => { cell.border = borderThin; });
        });

        const rAltRekap = sheet2.addRow([`Rekap Total Food Cost Alergi ${alt.jenis_alergi}:`, '', '', '', alt.total_pk, alt.total_pb, 100, 100]);
        sheet2.mergeCells(`A${rAltRekap.number}:D${rAltRekap.number}`);
        rAltRekap.font = { bold: true };
        rAltRekap.getCell(1).alignment = { horizontal: 'right' };
        rAltRekap.getCell(5).alignment = { horizontal: 'right' };
        rAltRekap.getCell(5).numFmt = '"Rp "#,##0';
        rAltRekap.getCell(6).alignment = { horizontal: 'right' };
        rAltRekap.getCell(6).numFmt = '"Rp "#,##0';
        rAltRekap.getCell(7).alignment = { horizontal: 'center', vertical: 'middle' };
        rAltRekap.getCell(7).numFmt = '#,##0.0';
        rAltRekap.getCell(8).alignment = { horizontal: 'center', vertical: 'middle' };
        rAltRekap.getCell(8).numFmt = '#,##0.0';
        rAltRekap.eachCell(cell => {
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEE2E2' } };
            cell.border = borderThin;
        });
    });
}

    sheet2.addRow([]); // Gap Baris Kosong

    // Kandungan Gizi & Evaluasi AKG (Kolom A..I)
    const rGzHead = sheet2.addRow([data.isManual ? 'B. Kandungan Gizi & Evaluasi AKG' : 'C. Kandungan Gizi & Evaluasi AKG']);
    sheet2.mergeCells(`A${rGzHead.number}:I${rGzHead.number}`);
    rGzHead.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FF0F172A' } };
    rGzHead.height = 22;

    const rGzCols = sheet2.addRow([
        'No',
        'Peruntukan Porsi',
        'Jenis PM',
        'Energi (kkal)',
        'Protein (g)',
        'Lemak (g)',
        'Karbohidrat (g)',
        'Serat (g)',
        'Status AKG'
    ]);
    rGzCols.height = 26;
    rGzCols.font = { bold: true };

    for (let c = 1; c <= 9; c++) {
        const cell = rGzCols.getCell(c);
        cell.fill = headerFill;
        cell.border = borderThin;
        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
    }

    data.giziList.forEach((g, idx) => {
        const r1 = sheet2.addRow([
            idx + 1,
            g.peruntukan,
            'PK (Porsi Kecil)',
            g.pk.energi,
            g.pk.protein,
            g.pk.lemak,
            g.pk.karbo,
            g.pk.serat,
            'Memenuhi'
        ]);
        const r2 = sheet2.addRow([
            '',
            '',
            'PB (Porsi Besar)',
            g.pb.energi,
            g.pb.protein,
            g.pb.lemak,
            g.pb.karbo,
            g.pb.serat,
            'Memenuhi'
        ]);

        const r1N = r1.number;
        const r2N = r2.number;

        sheet2.mergeCells(`A${r1N}:A${r2N}`);
        sheet2.mergeCells(`B${r1N}:B${r2N}`); // 1 kolom saja di Kolom B
        sheet2.mergeCells(`I${r1N}:I${r2N}`); // Status AKG merge 2 baris

        r1.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        r1.getCell(2).alignment = { vertical: 'middle', wrapText: true };
        r1.getCell(2).font = { bold: true };
        r1.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };
        r1.getCell(3).font = { bold: true };
        r2.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };
        r2.getCell(3).font = { bold: true };
        
        // Angka-angka rata tengah (horizontal: 'center') agar mudah dilihat: Kolom 4 sampai 8
        for (let c = 4; c <= 8; c++) {
            r1.getCell(c).alignment = { horizontal: 'center', vertical: 'middle' };
            r1.getCell(c).numFmt = '#,##0.0';
            r2.getCell(c).alignment = { horizontal: 'center', vertical: 'middle' };
            r2.getCell(c).numFmt = '#,##0.0';
        }

        // Status AKG (Kolom 9)
        r1.getCell(9).alignment = { horizontal: 'center', vertical: 'middle' };
        r1.getCell(9).font = { bold: true, color: { argb: 'FF047857' } };
        r1.getCell(9).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDCFCE7' } };

        for (let c = 1; c <= 9; c++) {
            r1.getCell(c).border = borderThin;
            r2.getCell(c).border = borderThin;
        }
    });

    // =========================================================
    // BAGIAN 3: CATATAN KERJA TIM PRODUKSI (LANJUTAN DALAM 1 SHEET)
    // =========================================================
    const rawCatatan = wo.catatan_produksi || wo.catatan || (wo.raw && (wo.raw.catatan_produksi || wo.raw.catatan)) || null;
    let parsedCatatan = rawCatatan;
    if (typeof rawCatatan === 'string') {
        try { parsedCatatan = JSON.parse(rawCatatan); } catch (e) { parsedCatatan = null; }
    }
    const catatanPersiapan = (parsedCatatan && Array.isArray(parsedCatatan.persiapan)) ? parsedCatatan.persiapan : [];
    const catatanPengolahan = (parsedCatatan && Array.isArray(parsedCatatan.pengolahan)) ? parsedCatatan.pengolahan : [];
    const catatanPemorsian  = (parsedCatatan && Array.isArray(parsedCatatan.pemorsian))  ? parsedCatatan.pemorsian  : [];
    const globalPersiapan  = parsedCatatan?.catatan_global?.persiapan  || '';
    const globalPengolahan = parsedCatatan?.catatan_global?.pengolahan || '';
    const globalPemorsian  = parsedCatatan?.catatan_global?.pemorsian  || '';

    const sheet3 = sheet1;
    sheet3.addRow([]);
    sheet3.addRow([]);

    // --- Banner dua baris (lebar penuh A - Q) ---
    const rowBannerS3a = sheet3.addRow(['CATATAN KERJA TIM PRODUKSI MBG']);
    sheet3.mergeCells(`A${rowBannerS3a.number}:Q${rowBannerS3a.number}`);
    rowBannerS3a.getCell(1).font = { name: 'Arial', size: 12, bold: true, color: { argb: 'FFFFFFFF' } };
    rowBannerS3a.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF065F46' } };
    rowBannerS3a.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rowBannerS3a.height = 24;

    const rowBannerS3b = sheet3.addRow([sppgName]);
    sheet3.mergeCells(`A${rowBannerS3b.number}:Q${rowBannerS3b.number}`);
    rowBannerS3b.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FFD1FAE5' } };
    rowBannerS3b.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF065F46' } };
    rowBannerS3b.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rowBannerS3b.height = 20;

    sheet3.addRow([]); // Gap Baris Kosong

    // --- Info WO ---
    const rInfoHeadS3 = sheet3.addRow([`No. WO: ${data.noWO}   |   Menu: ${data.namaMenu}   |   Tanggal Distribusi: ${data.tglDist}`]);
    sheet3.mergeCells(`A${rInfoHeadS3.number}:Q${rInfoHeadS3.number}`);
    rInfoHeadS3.getCell(1).font = { name: 'Arial', size: 9, italic: true, color: { argb: 'FF475569' } };
    rInfoHeadS3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rInfoHeadS3.height = 16;

    // --- Helper: render satu blok catatan tim ---
    function renderCatatanTimSection(sheet, label, timColor, items, globalCatatan) {
        sheet.addRow([]); // Spasi

        // Header seksi
        const rSeksiHeader = sheet.addRow([label]);
        sheet.mergeCells(`A${rSeksiHeader.number}:H${rSeksiHeader.number}`);
        rSeksiHeader.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FFFFFFFF' } };
        rSeksiHeader.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: timColor } };
        rSeksiHeader.getCell(1).alignment = { horizontal: 'left', vertical: 'middle', indent: 1 };
        rSeksiHeader.height = 20;

        // Catatan Global (jika ada)
        if (globalCatatan && globalCatatan.trim()) {
            const rGlobal = sheet.addRow(['', 'Catatan Global / Tambahan:', globalCatatan]);
            sheet.mergeCells(`C${rGlobal.number}:H${rGlobal.number}`);
            rGlobal.getCell(2).font = { name: 'Arial', size: 9, bold: true, italic: true, color: { argb: 'FF78350F' } };
            rGlobal.getCell(3).font = { name: 'Arial', size: 9, italic: true, color: { argb: 'FF78350F' } };
            rGlobal.getCell(3).alignment = { wrapText: true, vertical: 'top' };
            rGlobal.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
            rGlobal.getCell(2).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
            rGlobal.getCell(3).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
            for (let c = 4; c <= 8; c++) {
                rGlobal.getCell(c).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFEF3C7' } };
            }
            // Hitung tinggi baris catatan global berdasarkan panjang teks
            const globalColsWidth = (sheet3.getColumn(3).width || 32) + (sheet3.getColumn(4).width || 22) + 28 + (sheet3.getColumn(7).width || 36) + (sheet3.getColumn(8).width || 48);
            const globalLines = Math.ceil(globalCatatan.length / (globalColsWidth * 0.85));
            rGlobal.height = Math.max(22, globalLines * 16 + 6);
        }

        if (items.length === 0) {
            const rEmpty = sheet.addRow(['', '', 'Belum ada catatan kerja yang diinputkan untuk tim ini.']);
            sheet.mergeCells(`C${rEmpty.number}:H${rEmpty.number}`);
            rEmpty.getCell(3).font = { name: 'Arial', size: 9, italic: true, color: { argb: 'FF94A3B8' } };
            rEmpty.getCell(3).alignment = { horizontal: 'center' };
            rEmpty.height = 16;
            return;
        }

        // Header tabel
        const rTblHeader = sheet.addRow(['No', 'Nama Menu', 'Bahan Baku', 'Kuantitas', 'Waktu Mulai', 'Waktu Selesai', 'Perlakuan / Teknik', 'Keterangan']);
        rTblHeader.eachCell({ includeEmpty: true }, (cell, colNumber) => {
            if (colNumber <= 8) {
                cell.font = { name: 'Arial', size: 9, bold: true, color: { argb: 'FFFFFFFF' } };
                cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E293B' } };
                cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                cell.border = {
                    top: { style: 'thin', color: { argb: 'FF334155' } },
                    bottom: { style: 'thin', color: { argb: 'FF334155' } },
                    left: { style: 'thin', color: { argb: 'FF334155' } },
                    right: { style: 'thin', color: { argb: 'FF334155' } },
                };
            }
        });
        rTblHeader.height = 20;

        // Baris data
        items.forEach((item, idx) => {
            const isEven = idx % 2 === 1;
            const rowBg = isEven ? 'FFF8FAFC' : 'FFFFFFFF';
            const rData = sheet.addRow([
                idx + 1,
                item.nama_menu || '-',
                item.bahan_baku || '-',
                item.kuantitas || '-',
                item.waktu_mulai || '-',
                item.waktu_selesai || '-',
                item.perlakuan || '-',
                item.keterangan || '-',
            ]);
            rData.eachCell({ includeEmpty: true }, (cell, colNumber) => {
                if (colNumber <= 8) {
                    cell.font = { name: 'Arial', size: 9 };
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: rowBg } };
                    cell.alignment = { vertical: 'top', wrapText: true };
                    cell.border = {
                        top: { style: 'thin', color: { argb: 'FFCBD5E1' } },
                        bottom: { style: 'thin', color: { argb: 'FFCBD5E1' } },
                        left: { style: 'thin', color: { argb: 'FFCBD5E1' } },
                        right: { style: 'thin', color: { argb: 'FFCBD5E1' } },
                    };
                }
            });
            rData.getCell(1).alignment = { horizontal: 'center', vertical: 'top' };
            
            // Hitung baris teks terpanjang dengan memperhatikan pemisah baris \n dan auto-wrap
            function calcTextLines(text, colWidth) {
                if (!text) return 1;
                const rawLines = String(text).split(/\r?\n/);
                let total = 0;
                const charsPerLine = Math.max(1, Math.floor(colWidth * 0.82));
                for (const line of rawLines) {
                    total += Math.max(1, Math.ceil(line.length / charsPerLine));
                }
                return total;
            }

            const colB_w3 = sheet3.getColumn(2).width || 30;
            const colC_w3 = sheet3.getColumn(3).width || 32;
            const colD_w3 = sheet3.getColumn(4).width || 22;
            const colG_w3 = sheet3.getColumn(7).width || 36;
            const colH_w3 = sheet3.getColumn(8).width || 48;

            const linesB = calcTextLines(item.nama_menu, colB_w3);
            const linesC = calcTextLines(item.bahan_baku, colC_w3);
            const linesD = calcTextLines(item.kuantitas, colD_w3);
            const linesG = calcTextLines(item.perlakuan, colG_w3);
            const linesH = calcTextLines(item.keterangan, colH_w3);
            const maxLines = Math.max(1, linesB, linesC, linesD, linesG, linesH);
            rData.height = Math.min(Math.max(22, maxLines * 15 + 4), 120);
        });

        // Baris rekap
        const rRekap = sheet.addRow(['', `Total: ${items.length} catatan kerja`]);
        sheet.mergeCells(`B${rRekap.number}:H${rRekap.number}`);
        rRekap.getCell(2).font = { name: 'Arial', size: 8, italic: true, bold: true, color: { argb: 'FF64748B' } };
        rRekap.getCell(2).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        rRekap.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF1F5F9' } };
        rRekap.height = 14;
    }

    // Render tiga seksi tim
    renderCatatanTimSection(sheet3, '🔪  TIM PERSIAPAN BAHAN', 'FF1E3A8A', catatanPersiapan, globalPersiapan);
    renderCatatanTimSection(sheet3, '🍳  TIM PENGOLAHAN / MEMASAK', 'FF166534', catatanPengolahan, globalPengolahan);
    renderCatatanTimSection(sheet3, '🥣  TIM PEMORSIAN & DISTRIBUSI', 'FF6B21A8', catatanPemorsian, globalPemorsian);

    // --- Lembar Pengesahan Akhir (Hanya sekali di paling terakhir) ---
    const rawSnapPejabatEx = wo?.snapshot_pejabat ?? wo?.raw?.snapshot_pejabat ?? null;
    const snapPejabatEx = typeof rawSnapPejabatEx === 'string'
        ? (() => { try { return JSON.parse(rawSnapPejabatEx); } catch { return {}; } })()
        : (rawSnapPejabatEx || {});
    const optPejabatEx = options?.pejabatSppg || wo?.pejabat_sppg || {};
    const unitInfoEx = wo?.unit_sppg || wo?.unitSppg || {};

    const pengawasGiziEx = snapPejabatEx?.pengawas_gizi || optPejabatEx?.pengawas_gizi || unitInfoEx?.nama_pengawas_gizi || '';
    const pengawasKeuanganEx = snapPejabatEx?.pengawas_keuangan || optPejabatEx?.pengawas_keuangan || unitInfoEx?.nama_pengawas_keuangan || '';
    const kepalaSppgEx = snapPejabatEx?.kepala_sppg || optPejabatEx?.kepala_sppg || unitInfoEx?.nama_kepala || unitInfoEx?.nama_kepala_sppg || '';

    sheet3.addRow([]);
    sheet3.addRow([]);
    const rTtdTitleS3 = sheet3.addRow(['', 'Direncanakan oleh,', '', 'Disetujui oleh,', '', 'Mengetahui,', '']);
    sheet3.mergeCells(`B${rTtdTitleS3.number}:C${rTtdTitleS3.number}`);
    sheet3.mergeCells(`D${rTtdTitleS3.number}:E${rTtdTitleS3.number}`);
    sheet3.mergeCells(`F${rTtdTitleS3.number}:G${rTtdTitleS3.number}`);
    rTtdTitleS3.getCell(2).alignment = { horizontal: 'center' };
    rTtdTitleS3.getCell(4).alignment = { horizontal: 'center' };
    rTtdTitleS3.getCell(6).alignment = { horizontal: 'center' };

    const rTtdRoleS3 = sheet3.addRow(['', 'Pengawas Gizi', '', 'Pengawas Keuangan', '', 'Kepala SPPG', '']);
    sheet3.mergeCells(`B${rTtdRoleS3.number}:C${rTtdRoleS3.number}`);
    sheet3.mergeCells(`D${rTtdRoleS3.number}:E${rTtdRoleS3.number}`);
    sheet3.mergeCells(`F${rTtdRoleS3.number}:G${rTtdRoleS3.number}`);
    rTtdRoleS3.font = { bold: true };
    rTtdRoleS3.getCell(2).alignment = { horizontal: 'center' };
    rTtdRoleS3.getCell(4).alignment = { horizontal: 'center' };
    rTtdRoleS3.getCell(6).alignment = { horizontal: 'center' };

    sheet3.addRow([]);
    sheet3.addRow([]);
    sheet3.addRow([]);
    sheet3.addRow([]);
    sheet3.addRow([]);

    const rTtdNameS3 = sheet3.addRow([
        '',
        pengawasGiziEx ? `( ${pengawasGiziEx} )` : '( ............................................ )',
        '',
        pengawasKeuanganEx ? `( ${pengawasKeuanganEx} )` : '( ............................................ )',
        '',
        kepalaSppgEx ? `( ${kepalaSppgEx} )` : '( ............................................ )',
        ''
    ]);
    sheet3.mergeCells(`B${rTtdNameS3.number}:C${rTtdNameS3.number}`);
    sheet3.mergeCells(`D${rTtdNameS3.number}:E${rTtdNameS3.number}`);
    sheet3.mergeCells(`F${rTtdNameS3.number}:G${rTtdNameS3.number}`);
    rTtdNameS3.font = { bold: true };
    rTtdNameS3.getCell(2).alignment = { horizontal: 'center' };
    rTtdNameS3.getCell(4).alignment = { horizontal: 'center' };
    rTtdNameS3.getCell(6).alignment = { horizontal: 'center' };
}

// -------------------------------------------------------------
// 2. EXPORT WORK ORDER WORD (.DOCX) DENGAN DOCX (IDENTIK DENGAN EXCEL & RAPI)
// -------------------------------------------------------------
export async function exportWorkOrderWord(wo) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Work Order Word (.docx)");
    if (!confirmed) return false;
    const data = buildWorkOrderFullExportData(wo);
    const sppgName = data.sppgName;
    const filename = `${data.noWO}_${(data.namaMenu || 'Menu').replace(/[^a-zA-Z0-9]/g, '_')}.docx`;

    function base64ToUint8Array(base64) {
        const binaryString = atob(base64);
        const len = binaryString.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) {
            bytes[i] = binaryString.charCodeAt(i);
        }
        return bytes;
    }

    const activeKopDocx = getActiveKopConfig(wo?.unit_sppg || wo?.unitSppg || null);
    const kopLogos = await resolveKopLogosForExport(activeKopDocx, "Work Order Word (.docx)");
    const bgnBytes = kopLogos.kiri?.rawBase64 && !kopLogos.kiri?.isBlank ? base64ToUint8Array(kopLogos.kiri.rawBase64) : null;
    const yayasanBytes = kopLogos.kanan?.rawBase64 && !kopLogos.kanan?.isBlank ? base64ToUint8Array(kopLogos.kanan.rawBase64) : null;

    // Border definitions: TableBorderNone eliminates ALL inside and outside gridlines in Word!
    const docxTableBorderNone = {
        top: { style: BorderStyle.NONE, size: 0, color: 'auto' },
        bottom: { style: BorderStyle.NONE, size: 0, color: 'auto' },
        left: { style: BorderStyle.NONE, size: 0, color: 'auto' },
        right: { style: BorderStyle.NONE, size: 0, color: 'auto' },
        insideHorizontal: { style: BorderStyle.NONE, size: 0, color: 'auto' },
        insideVertical: { style: BorderStyle.NONE, size: 0, color: 'auto' },
    };

    const docxCellBorderNone = {
        top: { style: BorderStyle.NONE, size: 0, color: 'auto' },
        bottom: { style: BorderStyle.NONE, size: 0, color: 'auto' },
        left: { style: BorderStyle.NONE, size: 0, color: 'auto' },
        right: { style: BorderStyle.NONE, size: 0, color: 'auto' },
    };

    const docxBorderThin = {
        top: { style: BorderStyle.SINGLE, size: 4, color: 'CBD5E1' },
        bottom: { style: BorderStyle.SINGLE, size: 4, color: 'CBD5E1' },
        left: { style: BorderStyle.SINGLE, size: 4, color: 'CBD5E1' },
        right: { style: BorderStyle.SINGLE, size: 4, color: 'CBD5E1' },
    };

    function docxCell({
        text = '',
        children = null,
        width = null,
        colSpan = 1,
        rowSpan = 1,
        bold = false,
        italic = false,
        align = AlignmentType.LEFT,
        color = undefined,
        size = 14,
        shading = null,
        borders = docxBorderThin,
        margins = { top: 30, bottom: 30, left: 60, right: 60 },
    }) {
        const cellChildren = children || [
            new Paragraph({
                alignment: align,
                spacing: { before: 0, after: 0, line: 200 },
                children: [
                    new TextRun({
                        text: text != null ? String(text) : '',
                        bold,
                        italic,
                        color,
                        size,
                        font: 'Arial',
                    }),
                ],
            }),
        ];
        const config = {
            borders,
            children: cellChildren,
            verticalAlign: VerticalAlign.CENTER,
            margins,
        };
        if (width) config.width = { size: width, type: WidthType.DXA };
        if (colSpan > 1) config.columnSpan = colSpan;
        if (rowSpan > 1) config.rowSpan = rowSpan;
        if (shading) config.shading = shading;
        return new TableCell(config);
    }

    function createKopDocxTable() {
        return new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: {
                top: { style: BorderStyle.NONE, size: 0, color: 'auto' },
                bottom: { style: BorderStyle.DOUBLE, size: 18, color: '000000' },
                left: { style: BorderStyle.NONE, size: 0, color: 'auto' },
                right: { style: BorderStyle.NONE, size: 0, color: 'auto' },
                insideHorizontal: { style: BorderStyle.NONE, size: 0, color: 'auto' },
                insideVertical: { style: BorderStyle.NONE, size: 0, color: 'auto' },
            },
            rows: [
                new TableRow({
                    cantSplit: true,
                    children: [
                        new TableCell({
                            width: { size: 2600, type: WidthType.DXA },
                            borders: docxCellBorderNone,
                            children: [new Paragraph({ text: '' })],
                        }),
                        new TableCell({
                            width: { size: 1200, type: WidthType.DXA },
                            borders: docxCellBorderNone,
                            verticalAlign: VerticalAlign.CENTER,
                            children: [
                                new Paragraph({
                                    children: bgnBytes
                                        ? [
                                              new ImageRun({
                                                  data: bgnBytes,
                                                  transformation: { width: 48, height: 48 },
                                              }),
                                          ]
                                        : [],
                                    alignment: AlignmentType.RIGHT,
                                }),
                            ],
                        }),
                        new TableCell({
                            width: { size: 7750, type: WidthType.DXA },
                            borders: docxCellBorderNone,
                            verticalAlign: VerticalAlign.CENTER,
                            children: [
                                new Paragraph({
                                    children: [
                                        new TextRun({ text: (activeKopDocx?.nama_instansi_1 || activeKopDocx?.nama_unit || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase(), bold: true, size: 21, font: 'Arial' }),
                                    ],
                                    alignment: AlignmentType.CENTER,
                                    spacing: { before: 0, after: 20 },
                                }),
                                new Paragraph({
                                    children: [
                                        new TextRun({ text: (activeKopDocx?.nama_instansi_2 || '').toUpperCase(), bold: true, size: 19, font: 'Arial' }),
                                    ],
                                    alignment: AlignmentType.CENTER,
                                    spacing: { before: 0, after: 20 },
                                }),
                                new Paragraph({
                                    children: [
                                        new TextRun({ text: activeKopDocx?.alamat_lengkap || '', size: 15, font: 'Arial' }),
                                    ],
                                    alignment: AlignmentType.CENTER,
                                    spacing: { before: 0, after: 10 },
                                }),
                                new Paragraph({
                                    children: [
                                        new TextRun({ text: activeKopDocx?.email ? `E-mail: ${activeKopDocx.email}` : '', size: 14, font: 'Arial' }),
                                    ],
                                    alignment: AlignmentType.CENTER,
                                    spacing: { before: 0, after: 0 },
                                }),
                            ],
                        }),
                        new TableCell({
                            width: { size: 1200, type: WidthType.DXA },
                            borders: docxCellBorderNone,
                            verticalAlign: VerticalAlign.CENTER,
                            children: [
                                new Paragraph({
                                    children: yayasanBytes
                                        ? [
                                              new ImageRun({
                                                  data: yayasanBytes,
                                                  transformation: { width: 48, height: 48 },
                                              }),
                                          ]
                                        : [],
                                    alignment: AlignmentType.LEFT,
                                }),
                            ],
                        }),
                        new TableCell({
                            width: { size: 2600, type: WidthType.DXA },
                            borders: docxCellBorderNone,
                            children: [new Paragraph({ text: '' })],
                        }),
                    ],
                }),
            ],
        });
    }

    function createBannerTable(title, sub, bgColor, textColor = 'FFFFFF') {
        return new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxTableBorderNone,
            rows: [
                new TableRow({
                    cantSplit: true,
                    children: [
                        new TableCell({
                            width: { size: 15350, type: WidthType.DXA },
                            borders: docxCellBorderNone,
                            shading: { fill: bgColor, type: ShadingType.CLEAR },
                            verticalAlign: VerticalAlign.CENTER,
                            margins: { top: 70, bottom: 70, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [
                                        new TextRun({ text: title, bold: true, size: 19, font: 'Arial', color: textColor }),
                                    ],
                                    alignment: AlignmentType.CENTER,
                                    spacing: { before: 0, after: 15 },
                                }),
                                new Paragraph({
                                    children: [
                                        new TextRun({ text: sub, bold: true, size: 15, font: 'Arial', color: textColor }),
                                    ],
                                    alignment: AlignmentType.CENTER,
                                    spacing: { before: 0, after: 0 },
                                }),
                            ],
                        }),
                    ],
                }),
            ],
        });
    }

    // 8 Kolom Tabel 1 & Tabel 2: [600, 1100, 4400, 1250, 1300, 1300, 1400, 4000] = 15350 DXA
    const colW_T1 = [600, 1100, 4400, 1250, 1300, 1300, 1400, 4000];

    // =========================================================================
    // SHEET 1 - HALAMAN 1
    // =========================================================================
    const sheet1Page1Children = [
        createKopDocxTable(),
        new Paragraph({ spacing: { before: 50 } }),
        createBannerTable('LAPORAN PERENCANAAN PRODUKSI MAKAN BERGIZI GRATIS', sppgName, '1E3A8A', 'FFFFFF'),
        new Paragraph({ spacing: { before: 60 } }),

        // A. Informasi Perencanaan (Murni Borderless Sesuai Excel)
        new Paragraph({
            children: [new TextRun({ text: 'A. Informasi Perencanaan', bold: true, size: 17, font: 'Arial', color: '0F172A' })],
            spacing: { before: 40, after: 30 },
        }),
        new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxTableBorderNone,
            rows: [
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'No. Perencanaan Produksi', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.noWO}`, width: 4175, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: 'Tanggal Distribusi Menu', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.tglDist}`, width: 4175, bold: true, color: '1E3A8A', size: 14, borders: docxCellBorderNone }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Status Menu', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.statusMenu}`, width: 4175, bold: true, color: '047857', size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: 'Nama Menu Produksi', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.namaMenu}`, width: 4175, bold: true, size: 14, borders: docxCellBorderNone }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Metode Work Order', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.metodeWoLabel}`, width: 4175, bold: true, color: data.isManual ? 'B45309' : '047857', size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: 'Siklus Menu', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.siklus}`, width: 4175, bold: true, size: 14, borders: docxCellBorderNone }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Database Pangan', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.dbPangan}`, width: 4175, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: 'Total Sasaran PM', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.totalPM.toLocaleString('id-ID')} PM (PK: ${data.totalPK.toLocaleString('id-ID')}, PB: ${data.totalPB.toLocaleString('id-ID')})`, width: 4175, bold: true, size: 14, borders: docxCellBorderNone }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Rincian Sub Menu', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({
                            width: 11850,
                            colSpan: 3,
                            borders: docxCellBorderNone,
                            children: (data.subMenusList && data.subMenusList.length > 0)
                                ? data.subMenusList.map((sm, idx) => new Paragraph({
                                    spacing: { before: 0, after: 0, line: 180 },
                                    children: [new TextRun({ text: idx === 0 ? `:  ${idx + 1}. ${sm.nama}` : `   ${idx + 1}. ${sm.nama}`, size: 14, font: 'Arial' })],
                                }))
                                : [new Paragraph({ children: [new TextRun({ text: ':  -', size: 14, font: 'Arial' })] })],
                        }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Menu Pengganti Alergi', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.subMenusAlergiStr}`, width: 4175, color: data.subMenusAlergiStr !== '-' ? 'DC2626' : undefined, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: 'Ringkasan Alergi Sasaran', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.activeAllergens.length > 0 ? data.activeAllergens.map(a => `${a.jenis}: ${a.total} PM`).join(', ') : 'Nihil'}`, width: 4175, color: data.activeAllergens.length > 0 ? 'DC2626' : undefined, size: 14, borders: docxCellBorderNone }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Riwayat Pembuatan', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  Dibuat ${data.createdAt} • Diperbarui ${data.updatedAt}`, width: 4175, size: 13, borders: docxCellBorderNone }),
                        docxCell({ text: 'Status Approval / PO', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                        docxCell({ text: `:  ${data.poNo !== '-' ? 'No. PO: ' + data.poNo + ' • ' : ''}${data.disetujuiPada !== '-' ? 'Disetujui: ' + data.disetujuiPada : (data.diajukanPada !== '-' ? 'Diajukan: ' + data.diajukanPada : (data.isManual ? 'Siap Produksi & Penyaluran' : 'Draft'))}`, width: 4175, bold: true, color: '047857', size: 13, borders: docxCellBorderNone }),
                    ],
                }),
                ...(data.catatanResep && data.catatanResep !== '-' ? [
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: 'Catatan Resep / Masak', width: 3500, bold: true, size: 14, borders: docxCellBorderNone }),
                            docxCell({ text: `:  ${data.catatanResep}`, width: 11850, colSpan: 3, size: 14, borders: docxCellBorderNone }),
                        ],
                    })
                ] : []),
            ],
        }),
        new Paragraph({ spacing: { before: 40 } }),

        // B. Data Penerima Manfaat Terdistribusi
        new Paragraph({
            children: [new TextRun({ text: 'B. Data Penerima Manfaat Terdistribusi', bold: true, size: 17, font: 'Arial', color: '0F172A' })],
            spacing: { before: 30, after: 20 },
        }),
        new Paragraph({
            children: [new TextRun({ text: 'Tabel 1. Data Penerima Manfaat yang Menerima Menu', bold: true, color: '047857', size: 15, font: 'Arial' })],
            spacing: { before: 10, after: 20 },
        }),
        new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxBorderThin,
            rows: [
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'No', width: colW_T1[0], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: 'Status', width: colW_T1[1], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: 'Nama KPM', width: colW_T1[2], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: 'Kategori', width: colW_T1[3], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: 'Jumlah PK', width: colW_T1[4], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: 'Jumlah PB', width: colW_T1[5], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: 'Total PM', width: colW_T1[6], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: 'Keterangan Alergi (Menu Ini)', width: colW_T1[7], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                    ],
                }),
                ...data.penerimaMenerimaList.map((row, idx) =>
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: String(idx + 1), width: colW_T1[0], align: AlignmentType.CENTER, size: 13 }),
                            docxCell({ text: 'Menerima', width: colW_T1[1], bold: true, align: AlignmentType.CENTER, color: '047857', size: 13 }),
                            docxCell({ text: row.nama_kpm, width: colW_T1[2], bold: true, size: 13 }),
                            docxCell({ text: row.kategori, width: colW_T1[3], align: AlignmentType.CENTER, size: 13 }),
                            docxCell({ text: String(row.jumlah_pk), width: colW_T1[4], align: AlignmentType.CENTER, size: 13 }),
                            docxCell({ text: String(row.jumlah_pb), width: colW_T1[5], align: AlignmentType.CENTER, size: 13 }),
                            docxCell({ text: String(row.total_pm), width: colW_T1[6], bold: true, align: AlignmentType.CENTER, size: 13 }),
                            docxCell({ text: row.alergi_desc || '-', width: colW_T1[7], size: 13 }),
                        ],
                    })
                ),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Rekap Total (Menerima):', colSpan: 4, width: colW_T1[0] + colW_T1[1] + colW_T1[2] + colW_T1[3], bold: true, align: AlignmentType.RIGHT, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: String(data.totalPK), width: colW_T1[4], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: String(data.totalPB), width: colW_T1[5], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: `${data.totalPM.toLocaleString('id-ID')} PM`, width: colW_T1[6], bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '15803D', size: 13 }),
                        docxCell({ text: '', width: colW_T1[7], shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, size: 13 }),
                    ],
                }),
            ],
        }),
    ];

    // =========================================================================
    // SHEET 1 - HALAMAN 2
    // =========================================================================
    const sheet1Page2Children = [
        new Paragraph({
            children: [new TextRun({ text: 'Tabel 2. Data Penerima Manfaat yang Tidak Menerima Menu (Libur/Off)', bold: true, color: 'B91C1C', size: 15, font: 'Arial' })],
            spacing: { before: 20, after: 20 },
        }),
        new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxBorderThin,
            rows: [
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'No', width: colW_T1[0], bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                        docxCell({ text: 'Status', width: colW_T1[1], bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                        docxCell({ text: 'Nama KPM', width: colW_T1[2] + colW_T1[3], colSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                        docxCell({ text: 'Jumlah PK', width: colW_T1[4], bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                        docxCell({ text: 'Jumlah PB', width: colW_T1[5], bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                        docxCell({ text: 'Total PM', width: colW_T1[6] + colW_T1[7], colSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                    ],
                }),
                ...(data.penerimaLiburList.length > 0
                    ? data.penerimaLiburList.map((row, idx) =>
                        new TableRow({
                            cantSplit: true,
                            children: [
                                docxCell({ text: String(idx + 1), width: colW_T1[0], align: AlignmentType.CENTER, size: 13 }),
                                docxCell({ text: 'Libur', width: colW_T1[1], bold: true, align: AlignmentType.CENTER, color: 'B91C1C', size: 13 }),
                                docxCell({ text: row.nama_kpm, width: colW_T1[2] + colW_T1[3], colSpan: 2, bold: true, size: 13 }),
                                docxCell({ text: String(row.jumlah_pk), width: colW_T1[4], align: AlignmentType.CENTER, size: 13 }),
                                docxCell({ text: String(row.jumlah_pb), width: colW_T1[5], align: AlignmentType.CENTER, size: 13 }),
                                docxCell({ text: `${row.total_pm} PM`, width: colW_T1[6] + colW_T1[7], colSpan: 2, bold: true, align: AlignmentType.CENTER, size: 13 }),
                            ],
                        })
                    )
                    : [
                        new TableRow({
                            cantSplit: true,
                            children: [
                                docxCell({
                                    text: 'Seluruh KPM menerima pelayanan makanan pada tanggal ini (Nihil kelompok libur).',
                                    colSpan: 7,
                                    width: 15350,
                                    align: AlignmentType.CENTER,
                                    italic: true,
                                    color: '64748B',
                                    size: 13,
                                }),
                            ],
                        }),
                    ]
                ),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Rekap Total (Tidak Menerima):', colSpan: 4, width: colW_T1[0] + colW_T1[1] + colW_T1[2] + colW_T1[3], bold: true, align: AlignmentType.RIGHT, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                        docxCell({ text: '0', width: colW_T1[4], bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                        docxCell({ text: '0', width: colW_T1[5], bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                        docxCell({ text: '0 PM', width: colW_T1[6] + colW_T1[7], colSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 }),
                    ],
                }),
            ],
        }),
        new Paragraph({ spacing: { before: 50 } }),

        // Tabel 3. Ringkasan Sasaran Porsi Normal dan Alergi
        new Paragraph({
            children: [new TextRun({ text: 'Tabel 3. Ringkasan Sasaran Porsi Normal dan Alergi', bold: true, color: '0F172A', size: 15, font: 'Arial' })],
            spacing: { before: 20, after: 20 },
        }),
        new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxBorderThin,
            rows: [
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Sasaran Normal', colSpan: 2, width: Math.floor(15350 / (1 + data.menuAllergenTypes.length)), bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 13 }),
                        ...data.menuAllergenTypes.map(al =>
                            docxCell({ text: `Alergi ${al}`, colSpan: 2, width: Math.floor(15350 / (1 + data.menuAllergenTypes.length)), bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, color: 'B91C1C', size: 13 })
                        ),
                    ],
                }),
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'PK', width: Math.floor(15350 / ((1 + data.menuAllergenTypes.length) * 2)), bold: true, align: AlignmentType.CENTER, shading: { fill: 'F8FAFC', type: ShadingType.CLEAR }, size: 13 }),
                        docxCell({ text: 'PB', width: Math.floor(15350 / ((1 + data.menuAllergenTypes.length) * 2)), bold: true, align: AlignmentType.CENTER, shading: { fill: 'F8FAFC', type: ShadingType.CLEAR }, size: 13 }),
                        ...data.menuAllergenTypes.flatMap(() => [
                            docxCell({ text: 'PK', width: Math.floor(15350 / ((1 + data.menuAllergenTypes.length) * 2)), bold: true, align: AlignmentType.CENTER, shading: { fill: 'F8FAFC', type: ShadingType.CLEAR }, size: 13 }),
                            docxCell({ text: 'PB', width: Math.floor(15350 / ((1 + data.menuAllergenTypes.length) * 2)), bold: true, align: AlignmentType.CENTER, shading: { fill: 'F8FAFC', type: ShadingType.CLEAR }, size: 13 }),
                        ]),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: String(data.totalSasaranNormalPK), width: Math.floor(15350 / ((1 + data.menuAllergenTypes.length) * 2)), bold: true, align: AlignmentType.CENTER, size: 14 }),
                        docxCell({ text: String(data.totalSasaranNormalPB), width: Math.floor(15350 / ((1 + data.menuAllergenTypes.length) * 2)), bold: true, align: AlignmentType.CENTER, size: 14 }),
                        ...data.menuAllergenTypes.flatMap(al => {
                            const pk = data.sasaranAlergiPerType[al]?.pk || 0;
                            const pb = data.sasaranAlergiPerType[al]?.pb || 0;
                            return [
                                docxCell({ text: String(pk), width: Math.floor(15350 / ((1 + data.menuAllergenTypes.length) * 2)), bold: true, align: AlignmentType.CENTER, color: pk > 0 ? 'B91C1C' : undefined, size: 14 }),
                                docxCell({ text: String(pb), width: Math.floor(15350 / ((1 + data.menuAllergenTypes.length) * 2)), bold: true, align: AlignmentType.CENTER, color: pb > 0 ? 'B91C1C' : undefined, size: 14 }),
                            ];
                        }),
                    ],
                }),
            ],
        }),
        new Paragraph({ spacing: { before: 50 } }),

        // Tabel 4. Batas Pagu Anggaran Operasional dan Bahan Pangan
        new Paragraph({
            children: [new TextRun({ text: 'Tabel 4. Batas Pagu Anggaran Operasional dan Bahan Pangan', bold: true, color: '0F172A', size: 15, font: 'Arial' })],
            spacing: { before: 20, after: 20 },
        }),
        new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxBorderThin,
            rows: [
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'No', width: 700, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                        docxCell({ text: 'Kategori Sasaran PM', width: 5500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                        docxCell({ text: 'Alokasi Sasaran', width: 1400, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                        docxCell({ text: 'Pagu Satuan (Rp)', width: 2900, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                        docxCell({ text: 'Rumus / Estimasi', width: 1650, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                        docxCell({ text: 'Total Pagu Anggaran (Rp)', width: 3200, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: '1', width: 700, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: 'Porsi Kecil (PK - PAUD, TK, RA, SD 1-3)', width: 5500, bold: true, size: 13 }),
                        docxCell({ text: `${data.totalPK.toLocaleString('id-ID')} PM`, width: 1400, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: formatRupiahNum(data.paguRatePK), width: 2900, align: AlignmentType.RIGHT, size: 13 }),
                        docxCell({ text: `${data.totalPK.toLocaleString('id-ID')} Ã— Rp 8.000`, width: 1650, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: formatRupiahNum(data.paguNominalPK), width: 3200, bold: true, align: AlignmentType.RIGHT, size: 13 }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: '2', width: 700, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: 'Porsi Besar (PB - SD 4-6, SMP, SMA, Tendik)', width: 5500, bold: true, size: 13 }),
                        docxCell({ text: `${data.totalPB.toLocaleString('id-ID')} PM`, width: 1400, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: formatRupiahNum(data.paguRatePB), width: 2900, align: AlignmentType.RIGHT, size: 13 }),
                        docxCell({ text: `${data.totalPB.toLocaleString('id-ID')} Ã— Rp 10.000`, width: 1650, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: formatRupiahNum(data.paguNominalPB), width: 3200, bold: true, align: AlignmentType.RIGHT, size: 13 }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Total Batas Pagu Anggaran MBG:', colSpan: 2, width: 6200, bold: true, align: AlignmentType.RIGHT, color: '1E3A8A', shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, size: 13 }),
                        docxCell({ text: `${data.totalPM.toLocaleString('id-ID')} PM`, width: 1400, bold: true, align: AlignmentType.CENTER, color: '1E3A8A', shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, size: 13 }),
                        docxCell({ text: '', width: 2900, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, size: 13 }),
                        docxCell({ text: 'Pagu PK + Pagu PB', width: 1650, align: AlignmentType.CENTER, color: '1E3A8A', shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, size: 13 }),
                        docxCell({ text: formatRupiahNum(data.paguTotal), width: 3200, bold: true, align: AlignmentType.RIGHT, color: '1E3A8A', shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, size: 13 }),
                    ],
                }),
            ],
        }),
        new Paragraph({ spacing: { before: 50 } }),

        // Tabel 5. Alokasi Porsi Tambahan Produksi (PK & PB)
        new Paragraph({
            children: [new TextRun({ text: 'Tabel 5. Alokasi Porsi Tambahan Produksi (PK & PB)', bold: true, color: 'B45309', size: 15, font: 'Arial' })],
            spacing: { before: 20, after: 20 },
        }),
        new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxBorderThin,
            rows: [
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'No', width: 700, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: 'Kategori Porsi Tambahan', width: 3400, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: 'Peruntukan & Deskripsi', width: 5250, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: 'Porsi Kecil (PK)', width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: 'Porsi Besar (PB)', width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: 'Total Tambahan', width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: 'Keterangan Anggaran', width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: '1', width: 700, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: 'Uji Organoleptik', width: 3400, bold: true, size: 13 }),
                        docxCell({ text: 'Uji sensori mutu rasa, aroma, tekstur & suhu sebelum distribusi', width: 5250, size: 12 }),
                        docxCell({ text: `${data.porsiTambahan.organoleptik.pk} Porsi`, width: 1500, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.organoleptik.pb} Porsi`, width: 1500, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.organoleptik.total} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: 'Di luar pagu', width: 1500, align: AlignmentType.CENTER, size: 12 }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: '2', width: 700, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: 'Sampel Lab / Arsip', width: 3400, bold: true, size: 13 }),
                        docxCell({ text: 'Simpan beku/arsip pengujian laboratorium keamanan pangan 1x24 jam', width: 5250, size: 12 }),
                        docxCell({ text: `${data.porsiTambahan.sampel.pk} Porsi`, width: 1500, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.sampel.pb} Porsi`, width: 1500, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.sampel.total} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: 'Di luar pagu', width: 1500, align: AlignmentType.CENTER, size: 12 }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: '3', width: 700, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: 'Buffer / Cadangan Distribusi', width: 3400, bold: true, size: 13 }),
                        docxCell({ text: 'Antisipasi ceceran/tumpah saat pengantaran & pemorsian di lapangan', width: 5250, size: 12 }),
                        docxCell({ text: `${data.porsiTambahan.buffer.pk} Porsi`, width: 1500, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.buffer.pb} Porsi`, width: 1500, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.buffer.total} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, size: 13 }),
                        docxCell({ text: 'Di luar pagu', width: 1500, align: AlignmentType.CENTER, size: 12 }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Total Porsi Tambahan Non-Sasaran:', colSpan: 3, width: 9350, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.totalPK} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.totalPB} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.grandTotal} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, color: 'B45309', size: 13 }),
                        docxCell({ text: '', width: 1500, shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }, size: 13 }),
                    ],
                }),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'Total Produksi Dapur (Sasaran + Tambahan):', colSpan: 3, width: 9350, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.totalProduksiPK.toLocaleString('id-ID')} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.totalProduksiPB.toLocaleString('id-ID')} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 13 }),
                        docxCell({ text: `${data.porsiTambahan.grandTotalProduksi.toLocaleString('id-ID')} Porsi`, width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 13 }),
                        docxCell({ text: 'Total Matang', width: 1500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 12 }),
                    ],
                }),
            ],
        }),

        new Paragraph({ spacing: { before: 50 } }),

        // Tabel 6. Jadwal Waktu Kegiatan Operasional SPPG
        new Paragraph({
            children: [new TextRun({ text: 'Tabel 6. Jadwal Waktu Kegiatan Operasional SPPG (9 Tahapan Kerja)', bold: true, color: '312E81', size: 15, font: 'Arial' })],
            spacing: { before: 20, after: 20 },
        }),
        new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxBorderThin,
            rows: [
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'No', width: 700, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0E7FF', type: ShadingType.CLEAR }, color: '312E81', size: 13 }),
                        docxCell({ text: 'Tahapan Kegiatan Operasional', width: 4500, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0E7FF', type: ShadingType.CLEAR }, color: '312E81', size: 13 }),
                        docxCell({ text: 'Mulai', width: 1200, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0E7FF', type: ShadingType.CLEAR }, color: '312E81', size: 13 }),
                        docxCell({ text: 'Selesai', width: 1200, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0E7FF', type: ShadingType.CLEAR }, color: '312E81', size: 13 }),
                        docxCell({ text: 'Rentang Jam', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0E7FF', type: ShadingType.CLEAR }, color: '312E81', size: 13 }),
                        docxCell({ text: 'Deskripsi & Sasaran Kerja', width: 5750, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0E7FF', type: ShadingType.CLEAR }, color: '312E81', size: 13 }),
                    ],
                }),
                ...(data.jadwalOperasional || []).map((j) =>
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: String(j.no), width: 700, align: AlignmentType.CENTER, size: 13 }),
                            docxCell({ text: j.nama, width: 4500, bold: true, size: 13 }),
                            docxCell({ text: j.mulai, width: 1200, align: AlignmentType.CENTER, size: 13 }),
                            docxCell({ text: j.selesai, width: 1200, align: AlignmentType.CENTER, size: 13 }),
                            docxCell({ text: `${j.mulai} - ${j.selesai}`, width: 2000, bold: true, align: AlignmentType.CENTER, color: '312E81', size: 13 }),
                            docxCell({ text: j.deskripsi, width: 5750, size: 12 }),
                        ],
                    })
                ),
            ],
        }),
    ];

    // =========================================================================
    // SHEET 2 - HALAMAN 3: PEMILIHAN BAHAN PANGAN (17 KOLOM) ATAU KOMPONEN WO MANUAL
    // =========================================================================
    const colW_A = [400, 1600, 2200, 1550, 550, 750, 850, 750, 750, 780, 780, 550, 550, 920, 1100, 1250, 800];

    const sheet2Page1Children = [
        createKopDocxTable(),
        new Paragraph({ spacing: { before: 50 } }),
        createBannerTable(data.isManual ? 'LAPORAN KOMPONEN HIDANGAN & KEBUTUHAN MBG' : 'LAPORAN FORMULA MAKANAN & KEBUTUHAN BELANJA MBG', sppgName, '047857', 'FFFFFF'),
        new Paragraph({ spacing: { before: 60 } }),

        ...(data.isManual ? [
            new Paragraph({
                children: [
                    new TextRun({ text: 'A. Rincian Komponen Hidangan & Ketentuan Work Order Manual', bold: true, size: 17, font: 'Arial', color: '0F172A' })
                ],
                spacing: { before: 40, after: 20 },
            }),
            new Table({
                width: { size: 15350, type: WidthType.DXA },
                borders: docxBorderThin,
                rows: [
                    new TableRow({
                        children: [
                            docxCell({
                                text: 'Informasi Work Order Manual (Non-PO TKPI): Work order ini berstatus Manual (Input Mandiri). Bahan baku disiapkan dan dikelola langsung oleh unit SPPG tanpa melalui modul belanja Purchase Order (PO) sistem. Standar gizi dievaluasi berdasarkan Standar Angka Kecukupan Gizi (AKG) Badan Gizi Nasional.',
                                width: 15350,
                                size: 13,
                                italic: true,
                                color: '92400E',
                                shading: { fill: 'FEF3C7', type: ShadingType.CLEAR }
                            })
                        ]
                    })
                ]
            }),
            new Paragraph({ spacing: { before: 30 } }),
            new Table({
                width: { size: 15350, type: WidthType.DXA },
                borders: docxBorderThin,
                rows: [
                    new TableRow({
                        tableHeader: true,
                        cantSplit: true,
                        children: [
                            docxCell({ text: 'No', width: 800, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 13 }),
                            docxCell({ text: 'Komponen Sub Menu', width: 6550, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 13 }),
                            docxCell({ text: 'Kategori Hidangan', width: 4000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 13 }),
                            docxCell({ text: 'Status Distribusi', width: 4000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, color: '047857', size: 13 }),
                        ]
                    }),
                    ...data.subMenusList.map((sm, idx) =>
                        new TableRow({
                            cantSplit: true,
                            children: [
                                docxCell({ text: String(idx + 1), width: 800, align: AlignmentType.CENTER, size: 13 }),
                                docxCell({ text: sm.nama, width: 6550, bold: true, size: 13 }),
                                docxCell({ text: sm.label || `Komponen ${idx + 1}`, width: 4000, align: AlignmentType.CENTER, size: 13 }),
                                docxCell({ text: 'Tersaji untuk Seluruh Sasaran', width: 4000, align: AlignmentType.CENTER, color: '047857', size: 13 }),
                            ]
                        })
                    ),
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: 'Total Batas Pagu Anggaran MBG:', colSpan: 2, width: 7350, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                            docxCell({ text: `${data.totalPM.toLocaleString('id-ID')} PM Sasaran`, width: 4000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                            docxCell({ text: formatRupiahNum(data.paguTotal), width: 4000, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                        ]
                    })
                ]
            })
        ] : [
            // A. Pemilihan Bahan Pangan
            new Paragraph({
                children: [new TextRun({ text: 'A. Pemilihan Bahan Pangan', bold: true, size: 17, font: 'Arial', color: '0F172A' })],
                spacing: { before: 40, after: 30 },
            }),
            new Table({
                width: { size: 15350, type: WidthType.DXA },
                borders: docxBorderThin,
                rows: [
                    new TableRow({
                        tableHeader: true,
                        cantSplit: true,
                        children: [
                            docxCell({ text: 'No', width: colW_A[0], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Sub Menu', width: colW_A[1], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Bahan Master', width: colW_A[2], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Nama PO', width: colW_A[3], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Sat', width: colW_A[4], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Jenis', width: colW_A[5], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Peruntukan', width: colW_A[6], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Berat Bersih (g)', colSpan: 2, width: colW_A[7] + colW_A[8], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Berat Kotor (kg)', colSpan: 2, width: colW_A[9] + colW_A[10], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'BDD', width: colW_A[11], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Buf', width: colW_A[12], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'PO (Kg)', width: colW_A[13], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Harga Satuan', width: colW_A[14], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Total Biaya', width: colW_A[15], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'Kandungan Gizi', width: colW_A[16], rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                        ],
                    }),
                    new TableRow({
                        tableHeader: true,
                        cantSplit: true,
                        children: [
                            docxCell({ text: 'PK', width: colW_A[7], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'PB', width: colW_A[8], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'PK', width: colW_A[9], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                            docxCell({ text: 'PB', width: colW_A[10], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                        ],
                    }),
                    ...data.formattedItems.map((item, idx) =>
                        new TableRow({
                            cantSplit: true,
                            children: [
                                docxCell({ text: String(idx + 1), width: colW_A[0], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: item.sub_menu, width: colW_A[1], bold: true, size: 12 }),
                                docxCell({ text: item.bahan_master, width: colW_A[2], bold: true, size: 12 }),
                                docxCell({ text: item.nama_po, width: colW_A[3], size: 12 }),
                                docxCell({ text: item.satuan, width: colW_A[4], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: item.jenis, width: colW_A[5], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: item.peruntukan, width: colW_A[6], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: String(item.gram_pk), width: colW_A[7], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: String(item.gram_pb), width: colW_A[8], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: Number(item.gross_kg_pk.toFixed(2)), width: colW_A[9], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: Number(item.gross_kg_pb.toFixed(2)), width: colW_A[10], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: String(item.bdd), width: colW_A[11], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: String(item.buffer), width: colW_A[12], align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: Number(item.total_gross.toFixed(2)), width: colW_A[13], bold: true, align: AlignmentType.CENTER, size: 12 }),
                                docxCell({ text: formatRupiahNum(item.harga), width: colW_A[14], align: AlignmentType.RIGHT, size: 12 }),
                                docxCell({ text: formatRupiahNum(item.subtotal), width: colW_A[15], bold: true, align: AlignmentType.RIGHT, size: 12 }),
                                docxCell({ text: (item.keterangan || '-'), width: colW_A[16], size: 11 }),
                            ],
                        })
                    ),
                ],
            }),
            new Paragraph({ spacing: { before: 30 } }),

            // Rekapitulasi Kebutuhan Belanja
            new Table({
                width: { size: 15350, type: WidthType.DXA },
                borders: docxBorderThin,
                rows: [
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: 'Batas Pagu Anggaran Bahan Makanan:', colSpan: 13, width: 10900, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 13 }),
                            docxCell({ text: formatRupiahNum(data.paguBahanTotal), colSpan: 4, width: 4450, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 13 }),
                        ],
                    }),
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: 'Total Belanja Bahan Makanan (PO):', colSpan: 13, width: 10900, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                            docxCell({ text: formatRupiahNum(data.totalBelanjaPO), colSpan: 4, width: 4450, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'DBEAFE', type: ShadingType.CLEAR }, color: '1E3A8A', size: 13 }),
                        ],
                    }),
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: 'Selisih Anggaran Bahan Makanan:', colSpan: 13, width: 10900, bold: true, align: AlignmentType.RIGHT, shading: { fill: data.selisihPagu >= 0 ? 'DCFCE7' : 'FEE2E2', type: ShadingType.CLEAR }, color: data.selisihPagu >= 0 ? '15803D' : 'B91C1C', size: 13 }),
                            docxCell({ text: `${formatRupiahNum(Math.abs(data.selisihPagu))} (${data.selisihPagu >= 0 ? 'Surplus' : 'Defisit'})`, colSpan: 4, width: 4450, bold: true, align: AlignmentType.RIGHT, shading: { fill: data.selisihPagu >= 0 ? 'DCFCE7' : 'FEE2E2', type: ShadingType.CLEAR }, color: data.selisihPagu >= 0 ? '15803D' : 'B91C1C', size: 13 }),
                        ],
                    }),
                ],
            }),
        ])
    ];

    // =========================================================================
    // SHEET 2 - HALAMAN 4: FOOD COST, KANDUNGAN GIZI & LEMBAR PENGESAHAN TTD
    // =========================================================================
    const ttdTable = new Table({
        width: { size: 15350, type: WidthType.DXA },
        borders: docxTableBorderNone,
        rows: [
            new TableRow({
                cantSplit: true,
                children: [
                    new TableCell({
                        width: { size: 5116, type: WidthType.DXA },
                        borders: docxCellBorderNone,
                        children: [
                            new Paragraph({ children: [new TextRun({ text: 'Direncanakan Oleh:', size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                            new Paragraph({ children: [new TextRun({ text: 'Tim Ahli Gizi SPPG', bold: true, size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                            new Paragraph({ text: '', spacing: { before: 200 } }),
                            new Paragraph({ children: [new TextRun({ text: '( ............................................ )', bold: true, size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                        ],
                    }),
                    new TableCell({
                        width: { size: 5117, type: WidthType.DXA },
                        borders: docxCellBorderNone,
                        children: [
                            new Paragraph({ children: [new TextRun({ text: 'Diperiksa Oleh:', size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                            new Paragraph({ children: [new TextRun({ text: 'Petugas Keuangan / Akuntan', bold: true, size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                            new Paragraph({ text: '', spacing: { before: 200 } }),
                            new Paragraph({ children: [new TextRun({ text: '( ............................................ )', bold: true, size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                        ],
                    }),
                    new TableCell({
                        width: { size: 5117, type: WidthType.DXA },
                        borders: docxCellBorderNone,
                        children: [
                            new Paragraph({ children: [new TextRun({ text: 'Mengetahui & Menyetujui:', size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                            new Paragraph({ children: [new TextRun({ text: 'Kepala SPPG', bold: true, size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                            new Paragraph({ text: '', spacing: { before: 200 } }),
                            new Paragraph({ children: [new TextRun({ text: '( ............................................ )', bold: true, size: 14, font: 'Arial' })], alignment: AlignmentType.CENTER }),
                        ],
                    }),
                ],
            }),
        ],
    });

    const foodCostNormalTable = new Table({
        width: { size: 15350, type: WidthType.DXA },
        borders: docxBorderThin,
        rows: [
            new TableRow({
                tableHeader: true,
                cantSplit: true,
                children: [
                    docxCell({ text: 'No', width: 600, rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Sub Menu', width: 4550, rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Jumlah Bahan Baku', width: 2200, rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Food Cost (Rp)', colSpan: 2, width: 4000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Persentase (%)', colSpan: 2, width: 4000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                ],
            }),
            new TableRow({
                tableHeader: true,
                cantSplit: true,
                children: [
                    docxCell({ text: 'PK', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'PB', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'PK', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'PB', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                ],
            }),
            ...data.foodCostNormalList.map((row, idx) =>
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: String(idx + 1), width: 600, align: AlignmentType.CENTER, size: 12 }),
                        docxCell({ text: row.sub_menu, width: 4550, bold: true, size: 12 }),
                        docxCell({ text: `${row.count} Bahan`, width: 2200, align: AlignmentType.CENTER, size: 12 }),
                        docxCell({ text: formatRupiahNum(row.cost_pk), width: 2000, align: AlignmentType.RIGHT, size: 12 }),
                        docxCell({ text: formatRupiahNum(row.cost_pb), width: 2000, align: AlignmentType.RIGHT, size: 12 }),
                        docxCell({ text: String(row.percent_pk.toFixed(1)), width: 2000, align: AlignmentType.CENTER, size: 12 }),
                        docxCell({ text: String(row.percent_pb.toFixed(1)), width: 2000, align: AlignmentType.CENTER, size: 12 }),
                    ],
                })
            ),
            new TableRow({
                cantSplit: true,
                children: [
                    docxCell({ text: 'Rekap Total Food Cost Normal:', colSpan: 3, width: 7350, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: formatRupiahNum(data.totalFcPKNormal), width: 2000, bold: true, align: AlignmentType.RIGHT, color: '0369A1', shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: formatRupiahNum(data.totalFcPBNormal), width: 2000, bold: true, align: AlignmentType.RIGHT, color: '0369A1', shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: '100', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: '100', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                ],
            }),
        ],
    });

    const allergenFoodCostParagraphsAndTables = data.allergenFoodCostTables.flatMap((alt, tIdx) => [
        new Paragraph({
            children: [new TextRun({ text: `Tabel ${tIdx + 2}: Rincian Food Cost Per Sub Menu Alergi ${alt.jenis_alergi}`, bold: true, color: 'B91C1C', size: 14, font: 'Arial' })],
            spacing: { before: 20, after: 15 },
        }),
        new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxBorderThin,
            rows: [
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'No', width: 600, rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Sub Menu', width: 4550, rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Jumlah Bahan Baku', width: 2200, rowSpan: 2, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Food Cost (Rp)', colSpan: 2, width: 4000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Persentase (%)', colSpan: 2, width: 4000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                    ],
                }),
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'PK', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'PB', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'PK', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'PB', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                    ],
                }),
                ...alt.list.map((row, idx) =>
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: String(idx + 1), width: 600, align: AlignmentType.CENTER, size: 12 }),
                            docxCell({ text: row.sub_menu, width: 4550, bold: true, size: 12 }),
                            docxCell({ text: `${row.count} Bahan`, width: 2200, align: AlignmentType.CENTER, size: 12 }),
                            docxCell({ text: formatRupiahNum(row.cost_pk), width: 2000, align: AlignmentType.RIGHT, size: 12 }),
                            docxCell({ text: formatRupiahNum(row.cost_pb), width: 2000, align: AlignmentType.RIGHT, size: 12 }),
                            docxCell({ text: String(row.percent_pk.toFixed(1)), width: 2000, align: AlignmentType.CENTER, size: 12 }),
                            docxCell({ text: String(row.percent_pb.toFixed(1)), width: 2000, align: AlignmentType.CENTER, size: 12 }),
                        ],
                    })
                ),
                new TableRow({
                    cantSplit: true,
                    children: [
                        docxCell({ text: `Rekap Total Food Cost Alergi ${alt.jenis_alergi}:`, colSpan: 3, width: 7350, bold: true, align: AlignmentType.RIGHT, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: formatRupiahNum(alt.total_pk), width: 2000, bold: true, align: AlignmentType.RIGHT, color: 'B91C1C', shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: formatRupiahNum(alt.total_pb), width: 2000, bold: true, align: AlignmentType.RIGHT, color: 'B91C1C', shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: '100', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: '100', width: 2000, bold: true, align: AlignmentType.CENTER, shading: { fill: 'FEE2E2', type: ShadingType.CLEAR }, size: 12 }),
                    ],
                }),
            ],
        }),
    ]);

    // 9 Kolom Tabel Kandungan Gizi: No (600), Peruntukan Porsi (3000), Jenis PM (1100), Energi (1750), Protein (1750), Lemak (1750), Karbo (1750), Serat (1750), Status AKG (1900) = 15350 DXA
    const colW_Gizi = [600, 3000, 1100, 1750, 1750, 1750, 1750, 1750, 1900];

    const kandunganGiziTable = new Table({
        width: { size: 15350, type: WidthType.DXA },
        borders: docxBorderThin,
        rows: [
            new TableRow({
                tableHeader: true,
                cantSplit: true,
                children: [
                    docxCell({ text: 'No', width: colW_Gizi[0], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Peruntukan Porsi', width: colW_Gizi[1], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Jenis PM', width: colW_Gizi[2], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Energi (kkal)', width: colW_Gizi[3], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Protein (g)', width: colW_Gizi[4], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Lemak (g)', width: colW_Gizi[5], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Karbohidrat (g)', width: colW_Gizi[6], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Serat (g)', width: colW_Gizi[7], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: 'Status AKG', width: colW_Gizi[8], bold: true, align: AlignmentType.CENTER, shading: { fill: 'F1F5F9', type: ShadingType.CLEAR }, size: 12 }),
                ],
            }),
            ...data.flatGiziRows.map((g) => {
                const cells = [];
                if (g.rowSpan > 0) {
                    cells.push(docxCell({ text: String(g.no), width: colW_Gizi[0], rowSpan: g.rowSpan, align: AlignmentType.CENTER, size: 12 }));
                    cells.push(docxCell({ text: g.peruntukan, width: colW_Gizi[1], rowSpan: g.rowSpan, bold: true, size: 12 }));
                }
                cells.push(
                    docxCell({ text: g.jenis_pm, width: colW_Gizi[2], bold: true, align: AlignmentType.CENTER, shading: { fill: g.jenis_pm === 'PK' ? 'FEF9C3' : 'E0F2FE', type: ShadingType.CLEAR }, size: 12 }),
                    docxCell({ text: String(g.energi), width: colW_Gizi[3], align: AlignmentType.CENTER, size: 12 }),
                    docxCell({ text: String(g.protein), width: colW_Gizi[4], align: AlignmentType.CENTER, size: 12 }),
                    docxCell({ text: String(g.lemak), width: colW_Gizi[5], align: AlignmentType.CENTER, size: 12 }),
                    docxCell({ text: String(g.karbo), width: colW_Gizi[6], align: AlignmentType.CENTER, size: 12 }),
                    docxCell({ text: String(g.serat), width: colW_Gizi[7], align: AlignmentType.CENTER, size: 12 }),
                );
                if (g.rowSpan > 0) {
                    cells.push(docxCell({ text: g.status || 'Memenuhi', width: colW_Gizi[8], rowSpan: g.rowSpan, bold: true, align: AlignmentType.CENTER, color: '047857', shading: { fill: 'DCFCE7', type: ShadingType.CLEAR }, size: 12 }));
                }
                return new TableRow({ cantSplit: true, children: cells });
            }),
        ],
    });

    const giziAndTtdSection = [
        new Paragraph({
            children: [new TextRun({ text: 'C. Kandungan Gizi & Evaluasi AKG', bold: true, size: 16, font: 'Arial', color: '0F172A' })],
            spacing: { before: 25, after: 15 },
        }),
        new Paragraph({
            children: [new TextRun({ text: 'Tabel: Evaluasi Kepatuhan Standar AKG Per Porsi Makanan', bold: true, color: '0F172A', size: 14, font: 'Arial' })],
            spacing: { before: 10, after: 15 },
        }),
        kandunganGiziTable,
        new Paragraph({ spacing: { before: 35 } }),
        ttdTable,
    ];

    // Cek apakah tabel food cost sangat panjang (lebih dari 1 allergen)
    const totalFcRows = (data.foodCostNormalList.length + 3) + 
        data.allergenFoodCostTables.reduce((acc, alt) => acc + alt.list.length + 3, 0);

    const sheet2Page2Children = (!data.isManual && data.foodCostNormalList.length > 0) ? [
        new Paragraph({
            children: [new TextRun({ text: 'B. Food Cost', bold: true, size: 16, font: 'Arial', color: '0F172A' })],
            spacing: { before: 20, after: 15 },
        }),
        new Paragraph({
            children: [new TextRun({ text: 'Tabel 1. Rincian Food Cost Per Sub Menu Normal', bold: true, color: '047857', size: 14, font: 'Arial' })],
            spacing: { before: 10, after: 15 },
        }),
        foodCostNormalTable,
        ...allergenFoodCostParagraphsAndTables,
    ] : [];

    let sheet2ChildrenCombined = [];
    if (data.isManual) {
        // Untuk manual WO: gabungkan komponen langsung dengan Evaluasi Gizi & TTD
        sheet2ChildrenCombined = [
            ...sheet2Page1Children,
            new Paragraph({ spacing: { before: 30 } }),
            ...giziAndTtdSection,
        ];
    } else if (totalFcRows > 12) {
        // Jika tabel food cost panjang, pisahkan Kandungan Gizi + TTD ke halaman tersendiri
        sheet2ChildrenCombined = [
            ...sheet2Page1Children,
            new Paragraph({ children: [new PageBreak()] }),
            ...sheet2Page2Children,
            new Paragraph({ children: [new PageBreak()] }),
            ...giziAndTtdSection,
        ];
    } else {
        // Jika muat di 4 halaman, satukan Food Cost + Kandungan Gizi + TTD di halaman 4
        sheet2ChildrenCombined = [
            ...sheet2Page1Children,
            new Paragraph({ children: [new PageBreak()] }),
            ...sheet2Page2Children,
            ...giziAndTtdSection,
        ];
    }

    // =========================================================================
    // SHEET 3: CATATAN KERJA TIM PRODUKSI MBG
    // =========================================================================
    function createCatatanTimWordTable(items, timColor) {
        if (!items || items.length === 0) {
            return new Table({
                width: { size: 15350, type: WidthType.DXA },
                borders: docxBorderThin,
                rows: [
                    new TableRow({
                        children: [
                            docxCell({ text: 'Belum ada catatan kerja yang diinputkan untuk tim ini.', width: 15350, align: AlignmentType.CENTER, italic: true, color: '64748B', size: 13 })
                        ]
                    })
                ]
            });
        }
        return new Table({
            width: { size: 15350, type: WidthType.DXA },
            borders: docxBorderThin,
            rows: [
                new TableRow({
                    tableHeader: true,
                    cantSplit: true,
                    children: [
                        docxCell({ text: 'No', width: 600, bold: true, align: AlignmentType.CENTER, shading: { fill: timColor, type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Nama Menu', width: 2750, bold: true, align: AlignmentType.CENTER, shading: { fill: timColor, type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Bahan Baku', width: 2750, bold: true, align: AlignmentType.CENTER, shading: { fill: timColor, type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Kuantitas', width: 1650, bold: true, align: AlignmentType.CENTER, shading: { fill: timColor, type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Mulai', width: 1000, bold: true, align: AlignmentType.CENTER, shading: { fill: timColor, type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Selesai', width: 1000, bold: true, align: AlignmentType.CENTER, shading: { fill: timColor, type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Perlakuan / Teknik', width: 2800, bold: true, align: AlignmentType.CENTER, shading: { fill: timColor, type: ShadingType.CLEAR }, size: 12 }),
                        docxCell({ text: 'Keterangan Khusus', width: 2800, bold: true, align: AlignmentType.CENTER, shading: { fill: timColor, type: ShadingType.CLEAR }, size: 12 }),
                    ]
                }),
                ...items.map((it, idx) =>
                    new TableRow({
                        cantSplit: true,
                        children: [
                            docxCell({ text: String(idx + 1), width: 600, align: AlignmentType.CENTER, size: 12 }),
                            docxCell({ text: it.nama_menu || '-', width: 2750, bold: true, size: 12 }),
                            docxCell({ text: it.bahan_baku || '-', width: 2750, size: 12 }),
                            docxCell({ text: String(it.kuantitas || '-'), width: 1650, align: AlignmentType.CENTER, size: 12 }),
                            docxCell({ text: it.waktu_mulai || it.mulai || '-', width: 1000, align: AlignmentType.CENTER, size: 12 }),
                            docxCell({ text: it.waktu_selesai || it.selesai || '-', width: 1000, align: AlignmentType.CENTER, size: 12 }),
                            docxCell({ text: it.perlakuan || '-', width: 2800, size: 12 }),
                            docxCell({ text: it.keterangan || '-', width: 2800, size: 12 }),
                        ]
                    })
                )
            ]
        });
    }

    const sheet3Children = [
        createKopDocxTable(),
        new Paragraph({ spacing: { before: 50 } }),
        createBannerTable('CATATAN KERJA TIM PRODUKSI MBG', sppgName, '065F46', 'FFFFFF'),
        new Paragraph({ spacing: { before: 40 } }),

        new Paragraph({
            children: [
                new TextRun({ text: '1. Catatan Kerja Tim Persiapan (Bahan Mentah, Kupas, Potong & Cuci)', bold: true, size: 15, font: 'Arial', color: '047857' })
            ],
            spacing: { before: 20, after: 15 },
        }),
        ...(data.globalPersiapan ? [
            new Paragraph({
                children: [new TextRun({ text: `Catatan Global: ${data.globalPersiapan}`, italic: true, size: 13, font: 'Arial', color: '78350F' })],
                spacing: { before: 5, after: 10 }
            })
        ] : []),
        createCatatanTimWordTable(data.catatanPersiapan, 'DCFCE7'),

        new Paragraph({ spacing: { before: 30 } }),
        new Paragraph({
            children: [
                new TextRun({ text: '2. Catatan Kerja Tim Pengolahan (Memasak, Bumbu & Suhu Masak)', bold: true, size: 15, font: 'Arial', color: 'B45309' })
            ],
            spacing: { before: 20, after: 15 },
        }),
        ...(data.globalPengolahan ? [
            new Paragraph({
                children: [new TextRun({ text: `Catatan Global: ${data.globalPengolahan}`, italic: true, size: 13, font: 'Arial', color: '78350F' })],
                spacing: { before: 5, after: 10 }
            })
        ] : []),
        createCatatanTimWordTable(data.catatanPengolahan, 'FEF3C7'),

        new Paragraph({ spacing: { before: 30 } }),
        new Paragraph({
            children: [
                new TextRun({ text: '3. Catatan Kerja Tim Pemorsian (Plating Ompreng & Kontrol Porsi)', bold: true, size: 15, font: 'Arial', color: '4338CA' })
            ],
            spacing: { before: 20, after: 15 },
        }),
        ...(data.globalPemorsian ? [
            new Paragraph({
                children: [new TextRun({ text: `Catatan Global: ${data.globalPemorsian}`, italic: true, size: 13, font: 'Arial', color: '78350F' })],
                spacing: { before: 5, after: 10 }
            })
        ] : []),
        createCatatanTimWordTable(data.catatanPemorsian, 'E0E7FF'),
    ];

    const doc = new Document({
        styles: {
            default: {
                document: {
                    run: { font: 'Arial', size: 14 },
                },
            },
        },
        sections: [
            {
                properties: {
                    page: {
                        size: { orientation: PageOrientation.LANDSCAPE, width: 16838, height: 11906 },
                        margin: { top: 400, bottom: 400, left: 700, right: 700 },
                    },
                },
                children: [
                    ...sheet1Page1Children,
                    new Paragraph({ children: [new PageBreak()] }),
                    ...sheet1Page2Children,
                ],
            },
            {
                properties: {
                    page: {
                        size: { orientation: PageOrientation.LANDSCAPE, width: 16838, height: 11906 },
                        margin: { top: 400, bottom: 400, left: 700, right: 700 },
                    },
                },
                children: sheet2ChildrenCombined,
            },
            {
                properties: {
                    page: {
                        size: { orientation: PageOrientation.LANDSCAPE, width: 16838, height: 11906 },
                        margin: { top: 400, bottom: 400, left: 700, right: 700 },
                    },
                },
                children: sheet3Children,
            },
        ],
    });

    const blob = await Packer.toBlob(doc);
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

// -------------------------------------------------------------
// 3. GENERATE HTML (UNTUK PRINT & PREVIEW WINDOW)
// -------------------------------------------------------------
export function generateWorkOrderHtml(wo, forPrint = false) {
    const data = buildWorkOrderFullExportData(wo);
    const sppgName = data.sppgName;

    function getKopHtmlSnippet() {
        const kopCfg = getActiveKopConfig(wo?.unit_sppg || wo?.unitSppg || null);
        const logoKiriSrc = escapeHtml(getResolvedLogoUrl('kop_kiri'));
        const logoKananSrc = escapeHtml(getResolvedLogoUrl('kop_kanan'));
        const h1 = escapeHtml((kopCfg?.nama_instansi_1 || kopCfg?.nama_unit || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase());
        const h2 = escapeHtml((kopCfg?.nama_instansi_2 || '').toUpperCase());
        const addr = escapeHtml(kopCfg?.alamat_lengkap || '');
        const emailLine = kopCfg?.email ? escapeHtml(`E-mail: ${kopCfg.email}`) : '';
        return `
        <div class="kop-container">
            <div class="kop-spacer"></div>
            <div class="kop-logo-box"><img src="${logoKiriSrc}" class="kop-logo" alt="Logo BGN"></div>
            <div class="kop-text">
                <h2>${h1}</h2>
                ${h2 ? `<h3>${h2}</h3>` : ''}
                ${addr ? `<p>${addr}</p>` : ''}
                ${emailLine ? `<p class="kop-contact">${emailLine}</p>` : ''}
            </div>
            <div class="kop-logo-box"><img src="${logoKananSrc}" class="kop-logo" alt="Logo Yayasan"></div>
            <div class="kop-spacer"></div>
        </div>
        <div class="kop-line-double"></div>
        `;
    }

    const rowsT1 = data.penerimaMenerimaList.map((row, idx) => `
        <tr>
            <td style="text-align: center;">${idx + 1}</td>
            <td style="text-align: center; font-weight: bold; color: #047857;">Menerima</td>
            <td style="font-weight: bold;">${escapeHtml(row.nama_kpm)}</td>
            <td style="text-align: center;">${escapeHtml(row.kategori)}</td>
            <td style="text-align: center;">${escapeHtml(row.jumlah_pk)}</td>
            <td style="text-align: center;">${escapeHtml(row.jumlah_pb)}</td>
            <td style="text-align: center; font-weight: bold;">${escapeHtml(row.total_pm)}</td>
            <td>${escapeHtml(row.alergi_desc || '-')}</td>
        </tr>
    `).join('');

    const rowsT2 = data.penerimaLiburList.length > 0
        ? data.penerimaLiburList.map((row, idx) => `
            <tr>
                <td style="text-align: center;">${idx + 1}</td>
                <td style="text-align: center; font-weight: bold; color: #b91c1c;">Libur</td>
                <td colspan="2" style="font-weight: bold;">${escapeHtml(row.nama_kpm)}</td>
                <td style="text-align: center;">${escapeHtml(row.jumlah_pk)}</td>
                <td style="text-align: center;">${escapeHtml(row.jumlah_pb)}</td>
                <td colspan="2" style="text-align: center; font-weight: bold;">${escapeHtml(row.total_pm)} PM</td>
            </tr>
        `).join('')
        : `
            <tr>
                <td colspan="7" style="text-align: center; font-style: italic; color: #64748b; padding: 6px;">Seluruh KPM menerima pelayanan makanan pada tanggal ini (Nihil kelompok libur).</td>
            </tr>
        `;

    const thAllergenCols1 = data.menuAllergenTypes.map(al => `<th colspan="2" style="text-align: center; color: #b91c1c;">Alergi ${escapeHtml(al)}</th>`).join('');
    const thAllergenCols2 = data.menuAllergenTypes.map(() => `<th style="text-align: center;">PK</th><th style="text-align: center;">PB</th>`).join('');
    const tdAllergenVals = data.menuAllergenTypes.map(al => {
        const pk = data.sasaranAlergiPerType[al]?.pk || 0;
        const pb = data.sasaranAlergiPerType[al]?.pb || 0;
        return `<td style="text-align: center; font-weight: bold; ${pk > 0 ? 'color: #b91c1c;' : ''}">${pk}</td><td style="text-align: center; font-weight: bold; ${pb > 0 ? 'color: #b91c1c;' : ''}">${pb}</td>`;
    }).join('');

    const rowsItems = data.formattedItems.map((item, idx) => `
        <tr>
            <td style="text-align: center;">${idx + 1}</td>
            <td style="font-weight: bold;">${escapeHtml(item.sub_menu)}</td>
            <td style="font-weight: bold;">${escapeHtml(item.bahan_master)}</td>
            <td>${escapeHtml(item.nama_po)}</td>
            <td style="text-align: center;">${escapeHtml(item.satuan)}</td>
            <td style="text-align: center;">${escapeHtml(item.jenis)}</td>
            <td style="text-align: center;">${escapeHtml(item.peruntukan)}</td>
            <td style="text-align: center;">${escapeHtml(item.gram_pk)}</td>
            <td style="text-align: center;">${escapeHtml(item.gram_pb)}</td>
            <td style="text-align: center;">${Number(item.gross_kg_pk.toFixed(2))}</td>
            <td style="text-align: center;">${Number(item.gross_kg_pb.toFixed(2))}</td>
            <td style="text-align: center;">${escapeHtml(item.bdd)}</td>
            <td style="text-align: center;">${escapeHtml(item.buffer)}</td>
            <td style="text-align: center; font-weight: bold;">${Number(item.total_gross.toFixed(2))}</td>
            <td style="text-align: right;">${escapeHtml(formatRupiahNum(item.harga))}</td>
            <td style="text-align: right; font-weight: bold;">${escapeHtml(formatRupiahNum(item.subtotal))}</td>
            <td style="font-size: 6.5pt;">${escapeHtml(item.keterangan || '-')}</td>
        </tr>
    `).join('');

    const rowsFcNormal = data.foodCostNormalList.map((row, idx) => `
        <tr>
            <td style="text-align: center;">${idx + 1}</td>
            <td style="font-weight: bold;">${escapeHtml(row.sub_menu)}</td>
            <td style="text-align: center;">${row.count} Bahan</td>
            <td style="text-align: right;">${escapeHtml(formatRupiahNum(row.cost_pk))}</td>
            <td style="text-align: right;">${escapeHtml(formatRupiahNum(row.cost_pb))}</td>
            <td style="text-align: center;">${row.percent_pk.toFixed(1)}</td>
            <td style="text-align: center;">${row.percent_pb.toFixed(1)}</td>
        </tr>
    `).join('');

    const allergenFcTablesHtml = data.allergenFoodCostTables.map((alt, tIdx) => {
        const altRows = alt.list.map((row, idx) => `
            <tr>
                <td style="text-align: center;">${idx + 1}</td>
                <td style="font-weight: bold;">${escapeHtml(row.sub_menu)}</td>
                <td style="text-align: center;">${row.count} Bahan</td>
                <td style="text-align: right;">${escapeHtml(formatRupiahNum(row.cost_pk))}</td>
                <td style="text-align: right;">${escapeHtml(formatRupiahNum(row.cost_pb))}</td>
                <td style="text-align: center;">${row.percent_pk.toFixed(1)}</td>
                <td style="text-align: center;">${row.percent_pb.toFixed(1)}</td>
            </tr>
        `).join('');

        return `
        <div style="margin-top: 10px;">
            <p style="margin: 0 0 3px; font-weight: bold; color: #b91c1c;">Tabel ${tIdx + 2}: Rincian Food Cost Per Sub Menu Alergi ${escapeHtml(alt.jenis_alergi)}</p>
            <table>
                <thead>
                    <tr style="background-color: #fee2e2; color: #b91c1c;">
                        <th rowspan="2" style="width: 30px;">No</th>
                        <th rowspan="2">Sub Menu</th>
                        <th rowspan="2" style="width: 120px;">Jumlah Bahan Baku</th>
                        <th colspan="2" style="text-align: center;">Food Cost (Rp)</th>
                        <th colspan="2" style="text-align: center;">Persentase (%)</th>
                    </tr>
                    <tr style="background-color: #fee2e2; color: #b91c1c;">
                        <th style="width: 110px; text-align: center;">PK</th>
                        <th style="width: 110px; text-align: center;">PB</th>
                        <th style="width: 75px; text-align: center;">PK</th>
                        <th style="width: 75px; text-align: center;">PB</th>
                    </tr>
                </thead>
                <tbody>${altRows}</tbody>
                <tfoot>
                    <tr style="background-color: #fee2e2; font-weight: bold;">
                        <td colspan="3" style="text-align: right;">Rekap Total Food Cost Alergi ${escapeHtml(alt.jenis_alergi)}:</td>
                        <td style="text-align: right; color: #b91c1c;">${escapeHtml(formatRupiahNum(alt.total_pk))}</td>
                        <td style="text-align: right; color: #b91c1c;">${escapeHtml(formatRupiahNum(alt.total_pb))}</td>
                        <td style="text-align: center;">100</td>
                        <td style="text-align: center;">100</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        `;
    }).join('');

    const rowsGizi = data.flatGiziRows.map((g) => `
        <tr>
            ${g.rowSpan > 0 ? `<td rowspan="${g.rowSpan}" style="text-align: center; vertical-align: middle;">${escapeHtml(g.no)}</td>` : ''}
            ${g.rowSpan > 0 ? `<td rowspan="${g.rowSpan}" style="font-weight: bold; vertical-align: middle;">${escapeHtml(g.peruntukan)}</td>` : ''}
            <td style="text-align: center; font-weight: bold; background-color: ${g.jenis_pm === 'PK' ? '#fef9c3' : '#e0f2fe'};">${escapeHtml(g.jenis_pm)}</td>
            <td style="text-align: center;">${escapeHtml(g.energi)}</td>
            <td style="text-align: center;">${escapeHtml(g.protein)}</td>
            <td style="text-align: center;">${escapeHtml(g.lemak)}</td>
            <td style="text-align: center;">${escapeHtml(g.karbo)}</td>
            <td style="text-align: center;">${escapeHtml(g.serat)}</td>
            ${g.rowSpan > 0 ? `<td rowspan="${g.rowSpan}" style="text-align: center; font-weight: bold; color: #047857; background-color: #dcfce7; vertical-align: middle;">${escapeHtml(g.status || 'Memenuhi')}</td>` : ''}
        </tr>
    `).join('');

    function renderCatatanTimHtml(title, color, items, globalNote) {
        const rows = (items && items.length > 0)
            ? items.map((it, idx) => `
                <tr>
                    <td style="text-align: center;">${idx + 1}</td>
                    <td style="font-weight: bold;">${escapeHtml(it.nama_menu || '-')}</td>
                    <td>${escapeHtml(it.bahan_baku || '-')}</td>
                    <td style="text-align: center;">${escapeHtml(it.kuantitas || '-')}</td>
                    <td style="text-align: center;">${escapeHtml(it.waktu_mulai || it.mulai || '-')}</td>
                    <td style="text-align: center;">${escapeHtml(it.waktu_selesai || it.selesai || '-')}</td>
                    <td>${escapeHtml(it.perlakuan || '-')}</td>
                    <td>${escapeHtml(it.keterangan || '-')}</td>
                </tr>
            `).join('')
            : `<tr><td colspan="8" style="text-align: center; font-style: italic; color: #94a3b8; padding: 6px;">Belum ada catatan kerja yang diinputkan untuk tim ini.</td></tr>`;

        return `
            <div style="margin-top: 10px;">
                <p style="margin: 0 0 4px; font-weight: bold; color: ${color};">${escapeHtml(title)}</p>
                ${globalNote ? `<div style="background-color: #fef3c7; color: #78350f; font-style: italic; padding: 4px 8px; margin-bottom: 4px; border-radius: 3px; font-size: 7pt;"><strong>Catatan Global:</strong> ${escapeHtml(globalNote)}</div>` : ''}
                <table>
                    <thead>
                        <tr style="background-color: ${color}; color: #ffffff;">
                            <th style="width: 25px; text-align: center;">No</th>
                            <th style="width: 140px;">Nama Menu</th>
                            <th style="width: 140px;">Bahan Baku</th>
                            <th style="width: 75px; text-align: center;">Kuantitas</th>
                            <th style="width: 50px; text-align: center;">Mulai</th>
                            <th style="width: 50px; text-align: center;">Selesai</th>
                            <th>Perlakuan / Teknik</th>
                            <th>Keterangan Khusus</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>
        `;
    }

    return `
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <title>Laporan Work Order - ${escapeHtml(data.noWO)}</title>
            <style>
                @page { size: A4 landscape; margin: 8mm; }
                body {
                    font-family: Arial, sans-serif;
                    font-size: 8pt;
                    color: #0f172a;
                    background: #ffffff;
                    margin: 0;
                    padding: 0;
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }
                .pdf-page-container {
                    width: 100%;
                    page-break-after: always;
                    box-sizing: border-box;
                    padding-bottom: 5px;
                }
                .pdf-page-container:last-child {
                    page-break-after: auto;
                }
                .kop-container {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding-bottom: 4px;
                }
                .kop-spacer { width: 40px; flex-shrink: 0; }
                .kop-logo-box { width: 55px; text-align: center; flex-shrink: 0; }
                .kop-logo { width: 46px; height: 46px; object-fit: contain; }
                .kop-text { flex: 1; text-align: center; padding: 0 10px; }
                .kop-text h2 { margin: 0; font-size: 11pt; font-weight: bold; color: #000; letter-spacing: 0.5px; }
                .kop-text h3 { margin: 2px 0; font-size: 10pt; font-weight: bold; color: #000; }
                .kop-text p { margin: 1px 0; font-size: 7.5pt; color: #334155; }
                .kop-line-double {
                    border-top: 2px solid #000;
                    border-bottom: 1px solid #000;
                    height: 2px;
                    margin: 2px 0 8px 0;
                }
                .banner {
                    color: #ffffff;
                    text-align: center;
                    padding: 6px 10px;
                    border-radius: 4px;
                    margin-bottom: 8px;
                }
                .banner h1 { margin: 0; font-size: 10pt; font-weight: bold; letter-spacing: 0.5px; }
                .banner h2 { margin: 2px 0 0; font-size: 8.5pt; font-weight: bold; }
                .sec-head {
                    font-size: 9pt;
                    font-weight: bold;
                    color: #0f172a;
                    margin: 6px 0 3px;
                }
                .info-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 6px;
                }
                .info-table td {
                    border: none !important;
                    padding: 2px 4px;
                    font-size: 7.5pt;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 6px;
                }
                th, td {
                    border: 1px solid #cbd5e1;
                    padding: 2.5px 3.5px;
                    font-size: 7.2pt;
                }
                th {
                    font-weight: bold;
                }
                .ttd {
                    display: flex;
                    justify-content: space-between;
                    margin-top: 15px;
                    text-align: center;
                }
                .ttd-box { width: 30%; }
                .ttd-box p { margin: 0; font-size: 7.5pt; }
                .ttd-line { margin-top: 35px; font-weight: bold; font-size: 7.5pt; }
            </style>
        </head>
        <body>
            <div class="pdf-page-container">
                ${getKopHtmlSnippet()}
                <div class="banner" style="background-color: #1e3a8a;">
                    <h1>LAPORAN PERENCANAAN PRODUKSI MAKAN BERGIZI GRATIS</h1>
                    <h2>${escapeHtml(sppgName)}</h2>
                </div>
                <div class="sec-head">A. Informasi Perencanaan</div>
                <table class="info-table">
                    <tr>
                        <td style="width: 22%; font-weight: bold;">No. Perencanaan Produksi</td>
                        <td style="width: 28%; font-weight: bold;">:  ${escapeHtml(data.noWO)}</td>
                        <td style="width: 22%; font-weight: bold;">Tanggal Distribusi Menu</td>
                        <td style="width: 28%; font-weight: bold; color: #1e3a8a;">:  ${escapeHtml(data.tglDist)}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Status Menu</td>
                        <td><strong style="color: #047857;">:  ${escapeHtml(data.statusMenu)}</strong></td>
                        <td style="font-weight: bold;">Nama Menu Produksi</td>
                        <td><strong>:  ${escapeHtml(data.namaMenu)}</strong></td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Metode Work Order</td>
                        <td><strong style="color: ${data.isManual ? '#b45309' : '#047857'};">:  ${escapeHtml(data.metodeWoLabel)}</strong></td>
                        <td style="font-weight: bold;">Siklus Menu</td>
                        <td><strong>:  ${escapeHtml(data.siklus)}</strong></td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Database Pangan</td>
                        <td>:  ${escapeHtml(data.dbPangan)}</td>
                        <td style="font-weight: bold;">Total Sasaran PM</td>
                        <td><strong>:  ${data.totalPM.toLocaleString('id-ID')} PM</strong> (PK: ${data.totalPK.toLocaleString('id-ID')}, PB: ${data.totalPB.toLocaleString('id-ID')})</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold; vertical-align: top;">Rincian Sub Menu</td>
                        <td colspan="3" style="vertical-align: top; line-height: 1.3;">
                            ${data.subMenusList && data.subMenusList.length > 0 
                                ? data.subMenusList.map((sm, idx) => `<div>${idx === 0 ? ':  ' : '&nbsp;&nbsp;&nbsp;'}${idx + 1}. ${escapeHtml(sm.nama)}</div>`).join('') 
                                : ':  -'}
                        </td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Menu Pengganti Alergi</td>
                        <td style="color: ${data.subMenusAlergiStr !== '-' ? '#dc2626' : 'inherit'};">:  ${escapeHtml(data.subMenusAlergiStr)}</td>
                        <td style="font-weight: bold;">Ringkasan Alergi Sasaran</td>
                        <td style="color: ${data.activeAllergens.length > 0 ? '#dc2626' : 'inherit'};">:  ${data.activeAllergens.length > 0 ? data.activeAllergens.map(a => `${escapeHtml(a.jenis)}: ${Number(a.total) || 0} PM`).join(', ') : 'Nihil'}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Riwayat Pembuatan</td>
                        <td>:  Dibuat ${escapeHtml(data.createdAt)} • Diperbarui ${escapeHtml(data.updatedAt)}</td>
                        <td style="font-weight: bold;">Status Approval / PO</td>
                        <td><strong style="color: #047857;">:  ${data.poNo !== '-' ? 'No. PO: ' + escapeHtml(data.poNo) + ' • ' : ''}${data.disetujuiPada !== '-' ? 'Disetujui: ' + escapeHtml(data.disetujuiPada) : (data.diajukanPada !== '-' ? 'Diajukan: ' + escapeHtml(data.diajukanPada) : (data.isManual ? 'Siap Produksi' : 'Draft'))}</strong></td>
                    </tr>
                    ${data.catatanResep && data.catatanResep !== '-' ? `
                    <tr>
                        <td style="font-weight: bold; vertical-align: top;">Catatan Resep / Masak</td>
                        <td colspan="3" style="vertical-align: top;">:  ${escapeHtml(data.catatanResep)}</td>
                    </tr>` : ''}
                </table>
                <div class="sec-head">B. Data Penerima Manfaat Terdistribusi</div>
                <p style="margin: 0 0 3px; font-weight: bold; color: #047857;">Tabel 1. Data Penerima Manfaat yang Menerima Menu</p>
                <table>
                    <thead>
                        <tr style="background-color: #dcfce7; color: #15803d;">
                            <th style="width: 4%;">No</th>
                            <th style="width: 8%;">Status</th>
                            <th style="width: 28%;">Nama KPM</th>
                            <th style="width: 8%;">Kategori</th>
                            <th style="width: 9%;">Jumlah PK</th>
                            <th style="width: 9%;">Jumlah PB</th>
                            <th style="width: 9%;">Total PM</th>
                            <th style="width: 25%;">Keterangan Alergi (Menu Ini)</th>
                        </tr>
                    </thead>
                    <tbody>${rowsT1}</tbody>
                    <tfoot>
                        <tr style="background-color: #dcfce7; font-weight: bold; color: #15803d;">
                            <td colspan="4" style="text-align: right;">Rekap Total (Menerima):</td>
                            <td style="text-align: center;">${data.totalPK}</td>
                            <td style="text-align: center;">${data.totalPB}</td>
                            <td style="text-align: center;">${data.totalPM.toLocaleString('id-ID')} PM</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="pdf-page-container">
                <p style="margin: 0 0 3px; font-weight: bold; color: #b91c1c;">Tabel 2. Data Penerima Manfaat yang Tidak Menerima Menu (Libur/Off)</p>
                <table>
                    <thead>
                        <tr style="background-color: #fee2e2; color: #b91c1c;">
                            <th style="width: 4%;">No</th>
                            <th style="width: 8%;">Status</th>
                            <th style="width: 36%;">Nama KPM</th>
                            <th style="width: 9%;">Jumlah PK</th>
                            <th style="width: 9%;">Jumlah PB</th>
                            <th colspan="2" style="width: 34%;">Total PM</th>
                        </tr>
                    </thead>
                    <tbody>${rowsT2}</tbody>
                    <tfoot>
                        <tr style="background-color: #fee2e2; font-weight: bold; color: #b91c1c;">
                            <td colspan="3" style="text-align: right;">Rekap Total (Tidak Menerima):</td>
                            <td style="text-align: center;">0</td>
                            <td style="text-align: center;">0</td>
                            <td colspan="2" style="text-align: center;">0 PM</td>
                        </tr>
                    </tfoot>
                </table>
                <div class="sec-head">Tabel 3. Ringkasan Sasaran Porsi Normal dan Alergi</div>
                <table>
                    <thead>
                        <tr style="background-color: #f1f5f9;">
                            <th colspan="2" style="text-align: center;">Sasaran Normal</th>
                            ${thAllergenCols1}
                        </tr>
                        <tr style="background-color: #f8fafc;">
                            <th style="text-align: center;">PK</th>
                            <th style="text-align: center;">PB</th>
                            ${thAllergenCols2}
                        </tr>
                    </thead>
                    <tbody>
                        <tr style="text-align: center; font-weight: bold;">
                            <td>${data.totalSasaranNormalPK}</td>
                            <td>${data.totalSasaranNormalPB}</td>
                            ${tdAllergenVals}
                        </tr>
                    </tbody>
                </table>
                <div class="sec-head">Tabel 4. Batas Pagu Anggaran Operasional dan Bahan Pangan</div>
                <table>
                    <thead>
                        <tr style="background-color: #dbeafe; color: #1e3a8a;">
                            <th style="width: 4%;">No</th>
                            <th style="width: 36%;">Kategori Sasaran PM</th>
                            <th style="width: 14%;">Alokasi Sasaran</th>
                            <th style="width: 16%;">Pagu Satuan (Rp)</th>
                            <th style="width: 12%;">Rumus / Estimasi</th>
                            <th style="width: 18%;">Total Pagu Anggaran (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="text-align: center;">1</td>
                            <td style="font-weight: bold;">Porsi Kecil (PK - PAUD, TK, RA, SD 1-3)</td>
                            <td style="text-align: center;">${data.totalPK.toLocaleString('id-ID')} PM</td>
                            <td style="text-align: right;">${formatRupiahNum(data.paguRatePK)}</td>
                            <td style="text-align: center;">${data.totalPK.toLocaleString('id-ID')} Ã— Rp 8.000</td>
                            <td style="text-align: right; font-weight: bold;">${formatRupiahNum(data.paguNominalPK)}</td>
                        </tr>
                        <tr>
                            <td style="text-align: center;">2</td>
                            <td style="font-weight: bold;">Porsi Besar (PB - SD 4-6, SMP, SMA, Tendik)</td>
                            <td style="text-align: center;">${data.totalPB.toLocaleString('id-ID')} PM</td>
                            <td style="text-align: right;">${formatRupiahNum(data.paguRatePB)}</td>
                            <td style="text-align: center;">${data.totalPB.toLocaleString('id-ID')} Ã— Rp 10.000</td>
                            <td style="text-align: right; font-weight: bold;">${formatRupiahNum(data.paguNominalPB)}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr style="background-color: #dbeafe; font-weight: bold; color: #1e3a8a;">
                            <td colspan="2" style="text-align: right;">Total Batas Pagu Anggaran MBG:</td>
                            <td style="text-align: center;">${data.totalPM.toLocaleString('id-ID')} PM</td>
                            <td></td>
                            <td style="text-align: center;">Pagu PK + Pagu PB</td>
                            <td style="text-align: right;">${formatRupiahNum(data.paguTotal)}</td>
                        </tr>
                    </tfoot>
                </table>

                <div class="sec-head" style="color: #b45309;">Tabel 5. Alokasi Porsi Tambahan Produksi (PK & PB)</div>
                <table>
                    <thead>
                        <tr style="background-color: #fef3c7; color: #b45309;">
                            <th style="width: 4%;">No</th>
                            <th style="width: 24%;">Kategori Porsi Tambahan</th>
                            <th>Peruntukan & Deskripsi</th>
                            <th style="width: 12%; text-align: center;">Porsi Kecil (PK)</th>
                            <th style="width: 12%; text-align: center;">Porsi Besar (PB)</th>
                            <th style="width: 12%; text-align: center;">Total Tambahan</th>
                            <th style="width: 12%; text-align: center;">Keterangan Anggaran</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="text-align: center;">1</td>
                            <td style="font-weight: bold;">Uji Organoleptik</td>
                            <td>Uji sensori mutu rasa, aroma, tekstur & suhu sebelum distribusi</td>
                            <td style="text-align: center;">${data.porsiTambahan.organoleptik.pk} Porsi</td>
                            <td style="text-align: center;">${data.porsiTambahan.organoleptik.pb} Porsi</td>
                            <td style="text-align: center; font-weight: bold;">${data.porsiTambahan.organoleptik.total} Porsi</td>
                            <td style="text-align: center; font-size: 6.8pt;">Di luar pagu</td>
                        </tr>
                        <tr>
                            <td style="text-align: center;">2</td>
                            <td style="font-weight: bold;">Sampel Lab / Arsip</td>
                            <td>Simpan beku/arsip pengujian laboratorium keamanan pangan 1x24 jam</td>
                            <td style="text-align: center;">${data.porsiTambahan.sampel.pk} Porsi</td>
                            <td style="text-align: center;">${data.porsiTambahan.sampel.pb} Porsi</td>
                            <td style="text-align: center; font-weight: bold;">${data.porsiTambahan.sampel.total} Porsi</td>
                            <td style="text-align: center; font-size: 6.8pt;">Di luar pagu</td>
                        </tr>
                        <tr>
                            <td style="text-align: center;">3</td>
                            <td style="font-weight: bold;">Buffer / Cadangan Distribusi</td>
                            <td>Antisipasi ceceran/tumpah saat pengantaran & pemorsian di lapangan</td>
                            <td style="text-align: center;">${data.porsiTambahan.buffer.pk} Porsi</td>
                            <td style="text-align: center;">${data.porsiTambahan.buffer.pb} Porsi</td>
                            <td style="text-align: center; font-weight: bold;">${data.porsiTambahan.buffer.total} Porsi</td>
                            <td style="text-align: center; font-size: 6.8pt;">Di luar pagu</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr style="background-color: #fef3c7; font-weight: bold; color: #b45309;">
                            <td colspan="3" style="text-align: right;">Total Porsi Tambahan Non-Sasaran:</td>
                            <td style="text-align: center;">${data.porsiTambahan.totalPK} Porsi</td>
                            <td style="text-align: center;">${data.porsiTambahan.totalPB} Porsi</td>
                            <td style="text-align: center;">${data.porsiTambahan.grandTotal} Porsi</td>
                            <td></td>
                        </tr>
                        <tr style="background-color: #dcfce7; font-weight: bold; color: #047857;">
                            <td colspan="3" style="text-align: right;">Total Produksi Dapur (Sasaran + Tambahan):</td>
                            <td style="text-align: center;">${data.porsiTambahan.totalProduksiPK.toLocaleString('id-ID')} Porsi</td>
                            <td style="text-align: center;">${data.porsiTambahan.totalProduksiPB.toLocaleString('id-ID')} Porsi</td>
                            <td style="text-align: center;">${data.porsiTambahan.grandTotalProduksi.toLocaleString('id-ID')} Porsi</td>
                            <td style="text-align: center;">Total Matang</td>
                        </tr>
                    </tfoot>
                </table>

                <div class="sec-head" style="color: #312e81;">Tabel 6. Jadwal Waktu Kegiatan Operasional SPPG (9 Tahapan Kerja)</div>
                <table>
                    <thead>
                        <tr style="background-color: #e0e7ff; color: #312e81;">
                            <th style="width: 4%; text-align: center;">No</th>
                            <th style="width: 28%;">Tahapan Kegiatan Operasional</th>
                            <th style="width: 8%; text-align: center;">Mulai</th>
                            <th style="width: 8%; text-align: center;">Selesai</th>
                            <th style="width: 14%; text-align: center;">Rentang Jam</th>
                            <th>Deskripsi & Sasaran Kerja</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${(data.jadwalOperasional || []).map(j => `
                            <tr>
                                <td style="text-align: center;">${escapeHtml(j.no)}</td>
                                <td style="font-weight: bold;">${escapeHtml(j.nama)}</td>
                                <td style="text-align: center;">${escapeHtml(j.mulai)}</td>
                                <td style="text-align: center;">${escapeHtml(j.selesai)}</td>
                                <td style="text-align: center; font-weight: bold; color: #312e81;">${escapeHtml(j.mulai)} - ${escapeHtml(j.selesai)}</td>
                                <td>${escapeHtml(j.deskripsi)}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>

            <div class="pdf-page-container">
                ${getKopHtmlSnippet()}
                <div class="banner" style="background-color: #047857;">
                    <h1>${data.isManual ? 'LAPORAN KOMPONEN HIDANGAN & KEBUTUHAN MBG' : 'LAPORAN FORMULA MAKANAN & KEBUTUHAN BELANJA MBG'}</h1>
                    <h2>${escapeHtml(sppgName)}</h2>
                </div>
                ${data.isManual ? `
                    <div class="sec-head">A. Rincian Komponen Hidangan & Ketentuan Work Order Manual</div>
                    <div style="background-color: #fef3c7; color: #92400e; font-style: italic; padding: 6px 10px; margin-bottom: 8px; border: 0.5px solid #fde68a; border-radius: 3px; font-size: 7.2pt;">
                        <strong>Informasi Work Order Manual (Non-PO TKPI):</strong> Work order ini berstatus Manual (Input Mandiri). Bahan baku disiapkan dan dikelola langsung oleh unit SPPG tanpa melalui modul belanja Purchase Order (PO) sistem. Standar gizi dievaluasi berdasarkan Standar Angka Kecukupan Gizi (AKG) Badan Gizi Nasional.
                    </div>
                    <table>
                        <thead>
                            <tr style="background-color: #dcfce7; color: #047857;">
                                <th style="width: 4%;">No</th>
                                <th>Komponen Sub Menu</th>
                                <th style="width: 25%; text-align: center;">Kategori Hidangan</th>
                                <th style="width: 30%; text-align: center;">Status Distribusi</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${data.subMenusList.map((sm, idx) => `
                                <tr>
                                    <td style="text-align: center;">${idx + 1}</td>
                                    <td style="font-weight: bold;">${escapeHtml(sm.nama)}</td>
                                    <td style="text-align: center;">${escapeHtml(sm.label || `Komponen ${idx + 1}`)}</td>
                                    <td style="text-align: center; color: #047857;">Tersaji untuk Seluruh Sasaran Penerima Manfaat</td>
                                </tr>
                            `).join('')}
                        </tbody>
                        <tfoot>
                            <tr style="background-color: #dbeafe; font-weight: bold; color: #1e3a8a;">
                                <td colspan="2" style="text-align: right;">Total Batas Pagu Anggaran MBG:</td>
                                <td style="text-align: center;">${data.totalPM.toLocaleString('id-ID')} PM Sasaran</td>
                                <td style="text-align: right;">${formatRupiahNum(data.paguTotal)}</td>
                            </tr>
                        </tfoot>
                    </table>
                ` : `
                    <div class="sec-head">A. Pemilihan Bahan Pangan</div>
                    <table>
                        <thead>
                            <tr style="background-color: #f1f5f9;">
                                <th rowspan="2" style="width: 25px;">No</th>
                                <th rowspan="2">Sub Menu</th>
                                <th rowspan="2">Bahan Master</th>
                                <th rowspan="2">Nama PO</th>
                                <th rowspan="2" style="width: 28px;">Sat</th>
                                <th rowspan="2" style="width: 50px;">Jenis</th>
                                <th rowspan="2" style="width: 55px;">Peruntukan</th>
                                <th colspan="2" style="text-align: center;">Berat Bersih (g)</th>
                                <th colspan="2" style="text-align: center;">Berat Kotor (kg)</th>
                                <th rowspan="2" style="width: 32px;">BDD</th>
                                <th rowspan="2" style="width: 32px;">Buf</th>
                                <th rowspan="2" style="width: 48px;">PO (Kg)</th>
                                <th rowspan="2" style="width: 65px; text-align: right;">Harga Satuan</th>
                                <th rowspan="2" style="width: 75px; text-align: right;">Total Biaya</th>
                                <th rowspan="2" style="width: 170px;">Kandungan Gizi Utama</th>
                            </tr>
                            <tr style="background-color: #f1f5f9;">
                                <th style="width: 40px; text-align: center;">PK</th>
                                <th style="width: 40px; text-align: center;">PB</th>
                                <th style="width: 40px; text-align: center;">PK</th>
                                <th style="width: 40px; text-align: center;">PB</th>
                            </tr>
                        </thead>
                        <tbody>${rowsItems}</tbody>
                    </table>
                    <table>
                        <tr style="background-color: #f1f5f9; font-weight: bold;">
                            <td style="text-align: right;">Batas Pagu Anggaran Bahan Makanan:</td>
                            <td style="width: 160px; text-align: right;">${formatRupiahNum(data.paguBahanTotal)}</td>
                            <td style="width: 45%; color: #64748b; font-style: italic;">Berdasarkan alokasi pagu bahan pangan</td>
                        </tr>
                        <tr style="background-color: #dbeafe; font-weight: bold; color: #1e3a8a;">
                            <td style="text-align: right;">Total Belanja Bahan Makanan (PO):</td>
                            <td style="width: 160px; text-align: right;">${formatRupiahNum(data.totalBelanjaPO)}</td>
                            <td style="width: 45%; font-style: italic;">Total akumulasi biaya pembelanjaan PO</td>
                        </tr>
                        <tr style="background-color: ${data.selisihPagu >= 0 ? '#dcfce7' : '#fee2e2'}; font-weight: bold; color: ${data.selisihPagu >= 0 ? '#15803d' : '#b91c1c'};">
                            <td style="text-align: right;">Selisih Anggaran Bahan Makanan:</td>
                            <td style="width: 160px; text-align: right;">${formatRupiahNum(Math.abs(data.selisihPagu))} (${data.selisihPagu >= 0 ? 'Surplus' : 'Defisit'})</td>
                            <td style="width: 45%; font-style: italic;">${data.selisihPagu >= 0 ? 'Sisa anggaran belanja terkendali' : 'Biaya belanja melebihi pagu anggaran'}</td>
                        </tr>
                    </table>
                `}
            </div>

            <div class="pdf-page-container">
                ${!data.isManual && data.foodCostNormalList.length > 0 ? `
                    <div class="sec-head">B. Food Cost</div>
                    <p style="margin: 0 0 3px; font-weight: bold; color: #047857;">Tabel 1. Rincian Food Cost Per Sub Menu Normal</p>
                    <table>
                        <thead>
                            <tr style="background-color: #e0f2fe; color: #0369a1;">
                                <th rowspan="2" style="width: 30px;">No</th>
                                <th rowspan="2">Sub Menu</th>
                                <th rowspan="2" style="width: 120px;">Jumlah Bahan Baku</th>
                                <th colspan="2" style="text-align: center;">Food Cost (Rp)</th>
                                <th colspan="2" style="text-align: center;">Persentase (%)</th>
                            </tr>
                            <tr style="background-color: #e0f2fe; color: #0369a1;">
                                <th style="width: 110px; text-align: center;">PK</th>
                                <th style="width: 110px; text-align: center;">PB</th>
                                <th style="width: 75px; text-align: center;">PK</th>
                                <th style="width: 75px; text-align: center;">PB</th>
                            </tr>
                        </thead>
                        <tbody>${rowsFcNormal}</tbody>
                        <tfoot>
                            <tr style="background-color: #e0f2fe; font-weight: bold;">
                                <td colspan="3" style="text-align: right;">Rekap Total Food Cost Normal:</td>
                                <td style="text-align: right; color: #0369a1;">${formatRupiahNum(data.totalFcPKNormal)}</td>
                                <td style="text-align: right; color: #0369a1;">${formatRupiahNum(data.totalFcPBNormal)}</td>
                                <td style="text-align: center;">100</td>
                                <td style="text-align: center;">100</td>
                            </tr>
                        </tfoot>
                    </table>
                    ${allergenFcTablesHtml}
                ` : ''}

                <div class="sec-head" style="margin-top: 10px;">C. Kandungan Gizi & Evaluasi AKG</div>
                <p style="margin: 0 0 3px; font-weight: bold;">Tabel: Evaluasi Kepatuhan Standar AKG Per Porsi Makanan</p>
                <table>
                    <thead>
                        <tr style="background-color: #f1f5f9;">
                            <th style="width: 30px; text-align: center;">No</th>
                            <th style="width: 180px;">Peruntukan Porsi</th>
                            <th style="width: 60px; text-align: center;">Jenis PM</th>
                            <th style="text-align: center;">Energi (kkal)</th>
                            <th style="text-align: center;">Protein (g)</th>
                            <th style="text-align: center;">Lemak (g)</th>
                            <th style="text-align: center;">Karbohidrat (g)</th>
                            <th style="text-align: center;">Serat (g)</th>
                            <th style="text-align: center; width: 100px;">Status AKG</th>
                        </tr>
                    </thead>
                    <tbody>${rowsGizi}</tbody>
                </table>
                <div class="ttd">
                    <div class="ttd-box">
                        <p>Direncanakan Oleh:<br><strong>Tim Ahli Gizi SPPG</strong></p>
                        <div class="ttd-line">( ............................................ )</div>
                    </div>
                    <div class="ttd-box">
                        <p>Diperiksa Oleh:<br><strong>Petugas Keuangan / Akuntan</strong></p>
                        <div class="ttd-line">( ............................................ )</div>
                    </div>
                    <div class="ttd-box">
                        <p>Mengetahui & Menyetujui:<br><strong>Kepala SPPG</strong></p>
                        <div class="ttd-line">( ............................................ )</div>
                    </div>
                </div>
            </div>

            <div class="pdf-page-container">
                ${getKopHtmlSnippet()}
                <div class="banner" style="background-color: #065f46;">
                    <h1>CATATAN KERJA TIM PRODUKSI MBG</h1>
                    <h2>${escapeHtml(sppgName)}</h2>
                </div>
                ${renderCatatanTimHtml('1. Catatan Kerja Tim Persiapan (Bahan Mentah, Kupas, Potong & Cuci)', '#047857', data.catatanPersiapan, data.globalPersiapan)}
                ${renderCatatanTimHtml('2. Catatan Kerja Tim Pengolahan (Memasak, Bumbu & Suhu Masak)', '#b45309', data.catatanPengolahan, data.globalPengolahan)}
                ${renderCatatanTimHtml('3. Catatan Kerja Tim Pemorsian (Plating Ompreng & Kontrol Porsi)', '#4338ca', data.catatanPemorsian, data.globalPemorsian)}
            </div>
            ${forPrint ? '<script>window.onload = function() { window.print(); };</script>' : ''}
        </body>
        </html>
    `;
}

// -------------------------------------------------------------
// 4. EXPORT WORK ORDER PDF (.PDF) MURNI TEKS DENGAN JSPDF & AUTOTABLE
// -------------------------------------------------------------
export async function exportWorkOrderPdf(wo, options = {}) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Work Order PDF");
    if (!confirmed) return false;
    const data = buildWorkOrderFullExportData(wo);
    const rawTgl = String(wo?.tanggal || wo?.tanggal_distribusi || "").substring(0, 10);
    const tglParts = rawTgl.split("-");
    const tglDdMmYyyy = tglParts.length === 3 ? `${tglParts[2]}-${tglParts[1]}-${tglParts[0]}` : new Intl.DateTimeFormat("en-GB", { timeZone: "Asia/Makassar", day: "2-digit", month: "2-digit", year: "numeric" }).format(new Date()).replace(/\//g, "-");
    const safeSppg = formatSppgTitleCase(String(data.sppgName || "SPPG").replace(/[\\/:*?"<>|]/g, " ").replace(/\s+/g, " ").trim() || "SPPG");
    const filename = `Menu MBG ${safeSppg} ${tglDdMmYyyy}.pdf`;

    const activeKopPdf = getActiveKopConfig(wo?.unit_sppg || wo?.unitSppg || null);
    const kopLogos = await resolveKopLogosForExport(activeKopPdf, "Work Order PDF");

    const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    const expandedMenus = expandWorkOrderPerMenu(wo);
    expandedMenus.forEach((menuWo, idx) => {
        appendWorkOrderToPdfDoc(doc, menuWo, kopLogos, idx === 0, options);
    });
    doc.save(filename);
}

export function appendWorkOrderToPdfDoc(doc, wo, kopLogos = {}, isFirstMenu = true, options = {}) {
    const data = buildWorkOrderFullExportData(wo);
    const sppgName = data.sppgName;
    const activeKopPdf = getActiveKopConfig(wo?.unit_sppg || wo?.unitSppg || null);

    if (!isFirstMenu) {
        doc.addPage('a4', 'landscape');
    }

    function drawKop(yStart) {
        // Logo Kiri (kosong / clear bila belum diisi)
        if (kopLogos.kiri?.dataUrl && !kopLogos.kiri?.isBlank) {
            try {
                doc.addImage(kopLogos.kiri.dataUrl, kopLogos.kiri.format || 'PNG', 20, yStart, 16, 16, 'kop_kiri', 'FAST');
            } catch (e) {}
        }

        // Teks Kop tengah
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(11);
        doc.setTextColor(0, 0, 0);
        doc.text((activeKopPdf?.nama_instansi_1 || activeKopPdf?.nama_unit || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase(), 148.5, yStart + 4, { align: 'center' });
        doc.setFontSize(9.5);
        if (activeKopPdf?.nama_instansi_2) {
            doc.text(activeKopPdf.nama_instansi_2.toUpperCase(), 148.5, yStart + 8.5, { align: 'center' });
        }
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(7.5);
        if (activeKopPdf?.alamat_lengkap) {
            doc.text(activeKopPdf.alamat_lengkap, 148.5, yStart + 12.5, { align: 'center' });
        }
        if (activeKopPdf?.email) {
            doc.text(`E-mail: ${activeKopPdf.email}`, 148.5, yStart + 16, { align: 'center' });
        }

        // Logo Kanan (kosong / clear bila belum diisi)
        if (kopLogos.kanan?.dataUrl && !kopLogos.kanan?.isBlank) {
            try {
                doc.addImage(kopLogos.kanan.dataUrl, kopLogos.kanan.format || 'PNG', 261, yStart, 16, 16, 'kop_kanan', 'FAST');
            } catch (e) {}
        }

        // Double line pembatas
        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(0.6);
        doc.line(10, yStart + 18, 287, yStart + 18);
        doc.setLineWidth(0.2);
        doc.line(10, yStart + 19, 287, yStart + 19);

        return yStart + 21;
    }

    function drawBanner(title, sub, bgRgb, yStart) {
        doc.setFillColor(bgRgb[0], bgRgb[1], bgRgb[2]);
        doc.rect(10, yStart, 277, 9.5, 'F');
        doc.setTextColor(255, 255, 255);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(9.5);
        doc.text(title, 148.5, yStart + 4.2, { align: 'center' });
        doc.setFontSize(8);
        doc.text(sub, 148.5, yStart + 8, { align: 'center' });
        doc.setTextColor(0, 0, 0);
        return yStart + 12;
    }

    // =========================================================
    // HALAMAN 1: PERENCANAAN PRODUKSI & PENERIMA MANFAAT
    // =========================================================
    let y = drawKop(7);
    y = drawBanner('LAPORAN PERENCANAAN PRODUKSI MAKAN BERGIZI GRATIS', sppgName, [30, 58, 138], y);

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8.5);
    doc.text('A. Informasi Perencanaan', 10, y + 3);

    autoTable(doc, {
        startY: y + 4.5,
        margin: { left: 10, right: 10 },
        theme: 'plain',
        styles: { font: 'helvetica', fontSize: 7, cellPadding: 0.8, textColor: [15, 23, 42] },
        columnStyles: {
            0: { fontStyle: 'bold', cellWidth: 45 },
            1: { cellWidth: 93 },
            2: { fontStyle: 'bold', cellWidth: 45 },
            3: { cellWidth: 94 },
        },
        body: [
            ['No. Perencanaan Produksi', `:  ${data.noWO}`, 'Tanggal Distribusi Menu', `:  ${data.tglDist}`],
            ['Status Menu', `:  ${data.statusMenu}`, 'Nama Menu Produksi', `:  ${data.namaMenu}`],
            ['Metode Work Order', `:  ${data.metodeWoLabel}`, 'Siklus Menu', `:  ${data.siklus}`],
            ['Database Pangan', `:  ${data.dbPangan}`, 'Total Sasaran PM', `:  ${data.totalPM.toLocaleString('id-ID')} PM (PK: ${data.totalPK.toLocaleString('id-ID')}, PB: ${data.totalPB.toLocaleString('id-ID')})`],
            ['Rincian Sub Menu', {
                content: data.subMenusList && data.subMenusList.length > 0
                    ? data.subMenusList.map((sm, i) => `${i === 0 ? ':  ' : '   '}${i + 1}. ${sm.nama}`).join('\n')
                    : ':  -',
                colSpan: 3,
            }],
            ['Menu Pengganti Alergi', `:  ${data.subMenusAlergiStr}`, 'Ringkasan Alergi Sasaran', `:  ${data.activeAllergens.length > 0 ? data.activeAllergens.map(a => `${a.jenis}: ${a.total} PM`).join(', ') : 'Nihil'}`],
            ['Riwayat Pembuatan', `:  Dibuat ${data.createdAt} • Diperbarui ${data.updatedAt}`, 'Status Approval / PO', `:  ${data.poNo !== '-' ? 'No. PO: ' + data.poNo + ' • ' : ''}${data.disetujuiPada !== '-' ? 'Disetujui: ' + data.disetujuiPada : (data.diajukanPada !== '-' ? 'Diajukan: ' + data.diajukanPada : (data.isManual ? 'Siap Produksi' : 'Draft'))}`],
            ...(data.catatanResep && data.catatanResep !== '-' ? [
                ['Catatan Resep / Masak', { content: `:  ${data.catatanResep}`, colSpan: 3 }]
            ] : []),
        ],
    });

    y = doc.lastAutoTable.finalY + 8;
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8.5);
    doc.text('B. Data Penerima Manfaat Terdistribusi', 10, y);
    doc.setFontSize(7.5);
    doc.setTextColor(4, 120, 87);
    doc.text('Tabel 1. Data Penerima Manfaat yang Menerima Menu', 10, y + 4.2);
    doc.setTextColor(0, 0, 0);

    const bodyT1 = data.penerimaMenerimaList.map((row, idx) => [
        String(idx + 1),
        'Menerima',
        row.nama_kpm,
        row.kategori,
        String(row.jumlah_pk),
        String(row.jumlah_pb),
        String(row.total_pm),
        row.alergi_desc || '-'
    ]);

    autoTable(doc, {
        startY: y + 6.5,
        margin: { left: 10, right: 10 },
        head: [['No', 'Status', 'Nama KPM', 'Kategori', 'Jumlah PK', 'Jumlah PB', 'Total PM', 'Keterangan Alergi (Menu Ini)']],
        body: bodyT1,
        foot: [[
            { content: 'Rekap Total (Menerima):', colSpan: 4, styles: { halign: 'right' } },
            String(data.totalPK),
            String(data.totalPB),
            `${data.totalPM.toLocaleString('id-ID')} PM`,
            ''
        ]],
        theme: 'grid',
        styles: { font: 'helvetica', fontSize: 6.8, cellPadding: 1, lineColor: [203, 213, 225], lineWidth: 0.15 },
        headStyles: { fillColor: [220, 252, 231], textColor: [21, 128, 61], fontStyle: 'bold', halign: 'center' },
        footStyles: { fillColor: [220, 252, 231], textColor: [21, 128, 61], fontStyle: 'bold' },
        columnStyles: {
            0: { halign: 'center', cellWidth: 10 },
            1: { halign: 'center', cellWidth: 20, fontStyle: 'bold', textColor: [4, 120, 87] },
            2: { cellWidth: 80, fontStyle: 'bold' },
            3: { halign: 'center', cellWidth: 22 },
            4: { halign: 'center', cellWidth: 22 },
            5: { halign: 'center', cellWidth: 22 },
            6: { halign: 'center', cellWidth: 25, fontStyle: 'bold' },
            7: { cellWidth: 76 }
        }
    });

    // =========================================================
    // HALAMAN 2: LIBUR/OFF, SASARAN PORSI & BATAS PAGU
    // =========================================================
    doc.addPage('a4', 'landscape');
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8);
    doc.setTextColor(185, 28, 28);
    doc.text('Tabel 2. Data Penerima Manfaat yang Tidak Menerima Menu (Libur/Off)', 10, 12);
    doc.setTextColor(0, 0, 0);

    const bodyT2 = data.penerimaLiburList.length > 0
        ? data.penerimaLiburList.map((row, idx) => [
            String(idx + 1),
            'Libur',
            row.nama_kpm,
            String(row.jumlah_pk),
            String(row.jumlah_pb),
            `${row.total_pm} PM`
        ])
        : [
            [{ content: 'Seluruh KPM menerima pelayanan makanan pada tanggal ini (Nihil kelompok libur).', colSpan: 6, styles: { halign: 'center', fontStyle: 'italic', textColor: [100, 116, 139] } }]
        ];

    autoTable(doc, {
        startY: 14,
        margin: { left: 10, right: 10 },
        head: [['No', 'Status', 'Nama KPM', 'Jumlah PK', 'Jumlah PB', 'Total PM']],
        body: bodyT2,
        foot: [[
            { content: 'Rekap Total (Tidak Menerima):', colSpan: 3, styles: { halign: 'right' } },
            '0',
            '0',
            '0 PM'
        ]],
        theme: 'grid',
        styles: { font: 'helvetica', fontSize: 7, cellPadding: 1.2, lineColor: [203, 213, 225], lineWidth: 0.15 },
        headStyles: { fillColor: [254, 226, 226], textColor: [185, 28, 28], fontStyle: 'bold', halign: 'center' },
        footStyles: { fillColor: [254, 226, 226], textColor: [185, 28, 28], fontStyle: 'bold' },
        columnStyles: {
            0: { halign: 'center', cellWidth: 10 },
            1: { halign: 'center', cellWidth: 20 },
            2: { cellWidth: 127 },
            3: { halign: 'center', cellWidth: 30 },
            4: { halign: 'center', cellWidth: 30 },
            5: { halign: 'center', cellWidth: 60 }
        }
    });

    let yP2 = doc.lastAutoTable.finalY + 10;
    if (yP2 > 168) { doc.addPage('a4', 'landscape'); yP2 = 16; }
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8);
    doc.text('Tabel 3. Ringkasan Sasaran Porsi Normal dan Alergi', 10, yP2);

    const t3HeadRow1 = [
        { content: 'Sasaran Normal', colSpan: 2 },
        ...data.menuAllergenTypes.map(al => ({ content: `Alergi ${al}`, colSpan: 2 }))
    ];
    const t3HeadRow2 = [
        'PK', 'PB',
        ...data.menuAllergenTypes.flatMap(() => ['PK', 'PB'])
    ];
    const t3BodyRow = [
        String(data.totalSasaranNormalPK),
        String(data.totalSasaranNormalPB),
        ...data.menuAllergenTypes.flatMap(al => [
            String(data.sasaranAlergiPerType[al]?.pk || 0),
            String(data.sasaranAlergiPerType[al]?.pb || 0),
        ])
    ];

    autoTable(doc, {
        startY: yP2 + 2,
        margin: { left: 10, right: 10 },
        head: [t3HeadRow1, t3HeadRow2],
        body: [t3BodyRow],
        theme: 'grid',
        styles: { font: 'helvetica', fontSize: 7.2, cellPadding: 1.5, lineColor: [203, 213, 225], lineWidth: 0.15, halign: 'center' },
        headStyles: { fillColor: [241, 245, 249], textColor: [15, 23, 42], fontStyle: 'bold' }
    });

    yP2 = doc.lastAutoTable.finalY + 10;
    if (yP2 > 160) { doc.addPage('a4', 'landscape'); yP2 = 16; }
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8);
    doc.text('Tabel 4. Batas Pagu Anggaran Operasional dan Bahan Pangan', 10, yP2);

    autoTable(doc, {
        startY: yP2 + 2.5,
        margin: { left: 10, right: 10 },
        head: [['No', 'Kategori Sasaran PM', 'Alokasi Sasaran', 'Pagu Satuan (Rp)', 'Rumus / Estimasi', 'Total Pagu Anggaran (Rp)']],
        body: [
            ['1', 'Porsi Kecil (PK - PAUD, TK, RA, SD 1-3)', `${data.totalPK.toLocaleString('id-ID')} PM`, formatRupiahNum(data.paguRatePK), `${data.totalPK.toLocaleString('id-ID')} × Rp 8.000`, formatRupiahNum(data.paguNominalPK)],
            ['2', 'Porsi Besar (PB - SD 4-6, SMP, SMA, Tendik)', `${data.totalPB.toLocaleString('id-ID')} PM`, formatRupiahNum(data.paguRatePB), `${data.totalPB.toLocaleString('id-ID')} × Rp 10.000`, formatRupiahNum(data.paguNominalPB)],
        ],
        foot: [[
            { content: 'Total Batas Pagu Anggaran MBG:', colSpan: 2, styles: { halign: 'right' } },
            `${data.totalPM.toLocaleString('id-ID')} PM`,
            '',
            'Pagu PK + Pagu PB',
            formatRupiahNum(data.paguTotal)
        ]],
        theme: 'grid',
        styles: { font: 'helvetica', fontSize: 7.2, cellPadding: 1.5, lineColor: [203, 213, 225], lineWidth: 0.15 },
        headStyles: { fillColor: [219, 234, 254], textColor: [30, 58, 138], fontStyle: 'bold' },
        footStyles: { fillColor: [219, 234, 254], textColor: [30, 58, 138], fontStyle: 'bold' },
        columnStyles: {
            0: { halign: 'center', cellWidth: 12 },
            1: { cellWidth: 95, fontStyle: 'bold' },
            2: { halign: 'center', cellWidth: 35 },
            3: { halign: 'right', cellWidth: 40 },
            4: { halign: 'center', cellWidth: 40 },
            5: { halign: 'right', cellWidth: 55, fontStyle: 'bold' }
        }
    });

    let yP2_pt = doc.lastAutoTable.finalY + 10;
    if (yP2_pt > 152) { doc.addPage('a4', 'landscape'); yP2_pt = 16; }
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8);
    doc.setTextColor(180, 83, 9);
    doc.text('Tabel 5. Alokasi Porsi Tambahan Produksi (PK & PB)', 10, yP2_pt);
    doc.setTextColor(0, 0, 0);

    autoTable(doc, {
        startY: yP2_pt + 2.5,
        margin: { left: 10, right: 10 },
        head: [['No', 'Kategori Porsi Tambahan', 'Peruntukan & Deskripsi', 'Porsi Kecil (PK)', 'Porsi Besar (PB)', 'Total Tambahan', 'Keterangan Anggaran']],
        body: [
            ['1', 'Uji Organoleptik', 'Uji sensori mutu rasa, aroma, tekstur & suhu sebelum distribusi', `${data.porsiTambahan.organoleptik.pk} Porsi`, `${data.porsiTambahan.organoleptik.pb} Porsi`, `${data.porsiTambahan.organoleptik.total} Porsi`, 'Di luar pagu'],
            ['2', 'Sampel Lab / Arsip', 'Simpan beku/arsip pengujian laboratorium keamanan pangan 1x24 jam', `${data.porsiTambahan.sampel.pk} Porsi`, `${data.porsiTambahan.sampel.pb} Porsi`, `${data.porsiTambahan.sampel.total} Porsi`, 'Di luar pagu'],
            ['3', 'Buffer / Cadangan Distribusi', 'Antisipasi ceceran/tumpah saat pengantaran & pemorsian di lapangan', `${data.porsiTambahan.buffer.pk} Porsi`, `${data.porsiTambahan.buffer.pb} Porsi`, `${data.porsiTambahan.buffer.total} Porsi`, 'Di luar pagu'],
        ],
        foot: [
            [
                { content: 'Total Porsi Tambahan Non-Sasaran:', colSpan: 3, styles: { halign: 'right' } },
                `${data.porsiTambahan.totalPK} Porsi`,
                `${data.porsiTambahan.totalPB} Porsi`,
                `${data.porsiTambahan.grandTotal} Porsi`,
                ''
            ],
            [
                { content: 'Total Produksi Dapur (Sasaran + Tambahan):', colSpan: 3, styles: { halign: 'right' } },
                `${data.porsiTambahan.totalProduksiPK.toLocaleString('id-ID')} Porsi`,
                `${data.porsiTambahan.totalProduksiPB.toLocaleString('id-ID')} Porsi`,
                `${data.porsiTambahan.grandTotalProduksi.toLocaleString('id-ID')} Porsi`,
                'Total Matang'
            ],
        ],
        theme: 'grid',
        styles: { font: 'helvetica', fontSize: 6.8, cellPadding: 1.2, lineColor: [203, 213, 225], lineWidth: 0.15 },
        headStyles: { fillColor: [254, 243, 199], textColor: [180, 83, 9], fontStyle: 'bold' },
        footStyles: { fillColor: [254, 243, 199], textColor: [180, 83, 9], fontStyle: 'bold' },
        columnStyles: {
            0: { halign: 'center', cellWidth: 10 },
            1: { cellWidth: 60, fontStyle: 'bold' },
            2: { cellWidth: 97 },
            3: { halign: 'center', cellWidth: 28 },
            4: { halign: 'center', cellWidth: 28 },
            5: { halign: 'center', cellWidth: 28, fontStyle: 'bold' },
            6: { halign: 'center', cellWidth: 26 },
        }
    });

    let yP2_jd = doc.lastAutoTable.finalY + 10;
    if (yP2_jd > 145) { doc.addPage('a4', 'landscape'); yP2_jd = 16; }
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8);
    doc.setTextColor(49, 46, 129);
    doc.text('Tabel 6. Jadwal Waktu Kegiatan Operasional SPPG (9 Tahapan Kerja)', 10, yP2_jd);
    doc.setTextColor(0, 0, 0);

    const jdBody = (data.jadwalOperasional || []).map(j => [
        String(j.no),
        j.nama,
        j.mulai,
        j.selesai,
        `${j.mulai} - ${j.selesai}`,
        j.deskripsi
    ]);

    autoTable(doc, {
        startY: yP2_jd + 2,
        margin: { left: 10, right: 10 },
        head: [['No', 'Tahapan Kegiatan Operasional', 'Mulai', 'Selesai', 'Rentang Jam', 'Deskripsi & Sasaran Kerja']],
        body: jdBody,
        theme: 'grid',
        styles: { font: 'helvetica', fontSize: 6.8, cellPadding: 1.2, lineColor: [203, 213, 225], lineWidth: 0.15 },
        headStyles: { fillColor: [224, 231, 255], textColor: [49, 46, 129], fontStyle: 'bold' },
        columnStyles: {
            0: { halign: 'center', cellWidth: 10 },
            1: { cellWidth: 75, fontStyle: 'bold' },
            2: { halign: 'center', cellWidth: 20 },
            3: { halign: 'center', cellWidth: 20 },
            4: { halign: 'center', cellWidth: 32, fontStyle: 'bold', textColor: [49, 46, 129] },
            5: { cellWidth: 120 }
        }
    });

    // =========================================================
    // HALAMAN 3: PEMILIHAN BAHAN PANGAN ATAU KOMPONEN WO MANUAL
    // =========================================================
    doc.addPage('a4', 'landscape');
    y = drawKop(7);
    y = drawBanner(data.isManual ? 'LAPORAN KOMPONEN HIDANGAN & KEBUTUHAN MBG' : 'LAPORAN FORMULA MAKANAN & KEBUTUHAN BELANJA MBG', sppgName, [4, 120, 87], y);

    if (data.isManual) {
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.text('A. Rincian Komponen Hidangan & Ketentuan Work Order Manual', 10, y + 3);

        autoTable(doc, {
            startY: y + 5,
            margin: { left: 10, right: 10 },
            body: [[
                'Informasi Work Order Manual (Non-PO TKPI): Work order ini berstatus Manual (Input Mandiri). Bahan baku disiapkan dan dikelola langsung oleh unit SPPG tanpa melalui modul belanja Purchase Order (PO) sistem. Standar gizi dievaluasi berdasarkan Standar Angka Kecukupan Gizi (AKG) Badan Gizi Nasional.'
            ]],
            theme: 'plain',
            styles: { font: 'helvetica', fontSize: 7, fontStyle: 'italic', textColor: [146, 64, 14], fillColor: [254, 243, 199], cellPadding: 2 }
        });

        const manualSmBody = data.subMenusList.map((sm, idx) => [
            String(idx + 1),
            sm.nama,
            sm.label || `Komponen ${idx + 1}`,
            'Tersaji untuk Seluruh Sasaran Penerima Manfaat'
        ]);

        autoTable(doc, {
            startY: doc.lastAutoTable.finalY + 6,
            margin: { left: 10, right: 10 },
            head: [['No', 'Komponen Sub Menu', 'Kategori Hidangan', 'Status Distribusi']],
            body: manualSmBody,
            foot: [[
                { content: 'Total Batas Pagu Anggaran MBG:', colSpan: 2, styles: { halign: 'right' } },
                `${data.totalPM.toLocaleString('id-ID')} PM Sasaran`,
                formatRupiahNum(data.paguTotal)
            ]],
            theme: 'grid',
            styles: { font: 'helvetica', fontSize: 7.2, cellPadding: 1.5, lineColor: [203, 213, 225], lineWidth: 0.15 },
            headStyles: { fillColor: [220, 252, 231], textColor: [4, 120, 87], fontStyle: 'bold' },
            footStyles: { fillColor: [219, 234, 254], textColor: [30, 58, 138], fontStyle: 'bold' },
            columnStyles: {
                0: { halign: 'center', cellWidth: 12 },
                1: { cellWidth: 120, fontStyle: 'bold' },
                2: { halign: 'center', cellWidth: 65 },
                3: { halign: 'center', cellWidth: 80, textColor: [4, 120, 87] }
            }
        });
    } else {
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.text('A. Pemilihan Bahan Pangan', 10, y + 3);

        const bpHeadRow1 = [
            { content: 'No', rowSpan: 2 },
            { content: 'Sub Menu', rowSpan: 2 },
            { content: 'Bahan Master', rowSpan: 2 },
            { content: 'Nama PO', rowSpan: 2 },
            { content: 'Sat', rowSpan: 2 },
            { content: 'Jenis', rowSpan: 2 },
            { content: 'Peruntukan', rowSpan: 2 },
            { content: 'Berat Bersih (g)', colSpan: 2 },
            { content: 'Berat Kotor (kg)', colSpan: 2 },
            { content: 'BDD', rowSpan: 2 },
            { content: 'Buf', rowSpan: 2 },
            { content: 'PO (Kg)', rowSpan: 2 },
            { content: 'Harga Satuan', rowSpan: 2 },
            { content: 'Total Biaya', rowSpan: 2 },
            { content: 'Keterangan', rowSpan: 2 },
        ];
        const bpHeadRow2 = ['PK', 'PB', 'PK', 'PB'];

        const bpBody = data.formattedItems.map((item, idx) => {
            const poText = item.stok_digunakan_kg > 0
                ? `${Number(item.total_gross || 0).toFixed(2)}\n(Stok ${Number(item.stok_digunakan_kg).toFixed(2)})`
                : Number(item.total_gross || 0).toFixed(2);
            const hargaText = Math.abs((item.harga || 0) - (item.harga_master || 0)) > 0.01
                ? `${formatRupiahNum(item.harga || 0)}\n(Sblm: ${formatRupiahNum(item.harga_master || 0)})`
                : formatRupiahNum(item.harga || 0);
            const subtotalText = Math.abs((item.subtotal || 0) - (item.subtotal_master || 0)) > 0.5
                ? `${formatRupiahNum(item.subtotal || 0)}\n(Sblm: ${formatRupiahNum(item.subtotal_master || 0)})`
                : formatRupiahNum(item.subtotal || 0);

            return [
                String(idx + 1),
                item.sub_menu || '-',
                item.bahan_master || '-',
                item.supplier_nama ? `${item.nama_po || '-'}\n(${item.supplier_nama})` : (item.nama_po || '-'),
                item.satuan || '-',
                item.jenis || '-',
                item.peruntukan || '-',
                Number(item.gram_pk || 0).toFixed(2),
                Number(item.gram_pb || 0).toFixed(2),
                Number(item.gross_kg_pk || 0).toFixed(2),
                Number(item.gross_kg_pb || 0).toFixed(2),
                `${item.bdd ?? 100}%`,
                `+${item.buffer ?? 0}%`,
                poText,
                hargaText,
                subtotalText,
                item.keterangan || '-',
            ];
        });

        autoTable(doc, {
            startY: y + 4.5,
            margin: { left: 10, right: 10 },
            head: [bpHeadRow1, bpHeadRow2],
            body: bpBody,
            theme: 'grid',
            styles: { font: 'helvetica', fontSize: 6.2, cellPadding: 0.9, lineColor: [203, 213, 225], lineWidth: 0.15 },
            headStyles: { fillColor: [241, 245, 249], textColor: [15, 23, 42], fontStyle: 'bold', halign: 'center' },
            columnStyles: {
                0: { halign: 'center', cellWidth: 7 },
                1: { cellWidth: 20, fontStyle: 'bold' },
                2: { cellWidth: 25, fontStyle: 'bold' },
                3: { cellWidth: 25 },
                4: { halign: 'center', cellWidth: 8 },
                5: { halign: 'center', cellWidth: 14 },
                6: { halign: 'center', cellWidth: 15 },
                7: { halign: 'center', cellWidth: 11 },
                8: { halign: 'center', cellWidth: 11 },
                9: { halign: 'center', cellWidth: 11 },
                10: { halign: 'center', cellWidth: 11 },
                11: { halign: 'center', cellWidth: 9 },
                12: { halign: 'center', cellWidth: 9 },
                13: { halign: 'center', cellWidth: 13, fontStyle: 'bold' },
                14: { halign: 'right', cellWidth: 18 },
                15: { halign: 'right', cellWidth: 21, fontStyle: 'bold' },
                16: { cellWidth: 49, fontSize: 5.8 }
            }
        });

        let yRekap = doc.lastAutoTable.finalY + 4;
        autoTable(doc, {
            startY: yRekap,
            margin: { left: 10, right: 10 },
            body: [
                ['Batas Pagu Anggaran Bahan Makanan:', formatRupiahNum(data.paguBahanTotal), 'Berdasarkan alokasi pagu bahan pangan'],
                ['Total Belanja Bahan Makanan (PO):', formatRupiahNum(data.totalBelanjaPO), 'Total akumulasi biaya pembelanjaan PO'],
                ['Selisih Anggaran Bahan Makanan:', `${formatRupiahNum(Math.abs(data.selisihPagu))} (${data.selisihPagu >= 0 ? 'Surplus' : 'Defisit'})`, data.selisihPagu >= 0 ? 'Sisa anggaran belanja terkendali' : 'Biaya belanja melebihi pagu anggaran']
            ],
            theme: 'grid',
            styles: { font: 'helvetica', fontSize: 7, cellPadding: 1.2, lineColor: [203, 213, 225], lineWidth: 0.15 },
            columnStyles: {
                0: { fontStyle: 'bold', cellWidth: 70 },
                1: { fontStyle: 'bold', halign: 'right', cellWidth: 45 },
                2: { cellWidth: 162, fontStyle: 'italic', textColor: [100, 116, 139] }
            }
        });
    }

    // =========================================================
    // HALAMAN 4: FOOD COST (JIKA FORMULASI), KANDUNGAN GIZI & LEMBAR PENGESAHAN TTD
    // =========================================================
    if (!data.isManual && data.foodCostNormalList.length > 0) {
        doc.addPage('a4', 'landscape');
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.text('B. Food Cost', 10, 12);
        doc.setFontSize(7.5);
        doc.setTextColor(4, 120, 87);
        doc.text('Tabel 1. Rincian Food Cost Per Sub Menu Normal', 10, 16);
        doc.setTextColor(0, 0, 0);

        const fcNormalBody = data.foodCostNormalList.map((row, idx) => [
            String(idx + 1),
            row.sub_menu,
            `${row.count} Bahan`,
            formatRupiahNum(row.cost_pk),
            formatRupiahNum(row.cost_pb),
            row.percent_pk.toFixed(1),
            row.percent_pb.toFixed(1)
        ]);

        autoTable(doc, {
            startY: 18,
            margin: { left: 10, right: 10 },
            head: [
                [
                    { content: 'No', rowSpan: 2 },
                    { content: 'Sub Menu', rowSpan: 2 },
                    { content: 'Jumlah Bahan Baku', rowSpan: 2 },
                    { content: 'Food Cost (Rp)', colSpan: 2 },
                    { content: 'Persentase (%)', colSpan: 2 }
                ],
                ['PK', 'PB', 'PK', 'PB']
            ],
            body: fcNormalBody,
            foot: [[
                { content: 'Rekap Total Food Cost Normal:', colSpan: 3, styles: { halign: 'right' } },
                formatRupiahNum(data.totalFcPKNormal),
                formatRupiahNum(data.totalFcPBNormal),
                '100',
                '100',
            ]],
            theme: 'grid',
            styles: { font: 'helvetica', fontSize: 6.8, cellPadding: 1, lineColor: [203, 213, 225], lineWidth: 0.15 },
            headStyles: { fillColor: [224, 242, 254], textColor: [3, 105, 161], fontStyle: 'bold', halign: 'center' },
            footStyles: { fillColor: [224, 242, 254], textColor: [3, 105, 161], fontStyle: 'bold' },
            columnStyles: {
                0: { halign: 'center', cellWidth: 10 },
                1: { cellWidth: 70, fontStyle: 'bold' },
                2: { halign: 'center', cellWidth: 35 },
                3: { halign: 'right', cellWidth: 40 },
                4: { halign: 'right', cellWidth: 40 },
                5: { halign: 'center', cellWidth: 41 },
                6: { halign: 'center', cellWidth: 41 }
            }
        });

        data.allergenFoodCostTables.forEach((alt, tIdx) => {
            let yAlt = doc.lastAutoTable.finalY + 4;
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(7.5);
            doc.setTextColor(185, 28, 28);
            doc.text(`Tabel ${tIdx + 2}: Rincian Food Cost Per Sub Menu Alergi ${alt.jenis_alergi}`, 10, yAlt);
            doc.setTextColor(0, 0, 0);

            const altBody = alt.list.map((row, idx) => [
                String(idx + 1),
                row.sub_menu,
                `${row.count} Bahan`,
                formatRupiahNum(row.cost_pk),
                formatRupiahNum(row.cost_pb),
                row.percent_pk.toFixed(1),
                row.percent_pb.toFixed(1)
            ]);

            autoTable(doc, {
                startY: yAlt + 2,
                margin: { left: 10, right: 10 },
                head: [
                    [
                        { content: 'No', rowSpan: 2 },
                        { content: 'Sub Menu', rowSpan: 2 },
                        { content: 'Jumlah Bahan Baku', rowSpan: 2 },
                        { content: 'Food Cost (Rp)', colSpan: 2 },
                        { content: 'Persentase (%)', colSpan: 2 }
                    ],
                    ['PK', 'PB', 'PK', 'PB']
                ],
                body: altBody,
                foot: [[
                    { content: `Rekap Total Food Cost Alergi ${alt.jenis_alergi}:`, colSpan: 3, styles: { halign: 'right' } },
                    formatRupiahNum(alt.total_pk),
                    formatRupiahNum(alt.total_pb),
                    '100',
                    '100',
                ]],
                theme: 'grid',
                styles: { font: 'helvetica', fontSize: 6.8, cellPadding: 1, lineColor: [203, 213, 225], lineWidth: 0.15 },
                headStyles: { fillColor: [254, 226, 226], textColor: [185, 28, 28], fontStyle: 'bold', halign: 'center' },
                footStyles: { fillColor: [254, 226, 226], textColor: [185, 28, 28], fontStyle: 'bold' },
                columnStyles: {
                    0: { halign: 'center', cellWidth: 10 },
                    1: { cellWidth: 70, fontStyle: 'bold' },
                    2: { halign: 'center', cellWidth: 35 },
                    3: { halign: 'right', cellWidth: 40 },
                    4: { halign: 'right', cellWidth: 40 },
                    5: { halign: 'center', cellWidth: 41 },
                    6: { halign: 'center', cellWidth: 41 }
                }
            });
        });
    }

    let yP4 = (doc.lastAutoTable ? doc.lastAutoTable.finalY : 14) + 10;
    // Cek jika halaman tidak cukup untuk Kandungan Gizi + TTD, pindah ke halaman baru bersama-sama
    if (yP4 > 115) {
        doc.addPage('a4', 'landscape');
        yP4 = drawKop(7) + 2;
    }

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8.5);
    doc.text('C. Kandungan Gizi & Evaluasi AKG', 10, yP4);
    doc.setFontSize(7.5);
    doc.text('Tabel: Evaluasi Kepatuhan Standar AKG Per Porsi Makanan', 10, yP4 + 3.5);

    const giziBody = data.flatGiziRows.map((g) => {
        const row = [];
        if (g.rowSpan > 0) {
            row.push({ content: String(g.no), rowSpan: g.rowSpan, styles: { halign: 'center', valign: 'middle' } });
            row.push({ content: g.peruntukan, rowSpan: g.rowSpan, styles: { fontStyle: 'bold', valign: 'middle' } });
        }
        row.push(
            { content: g.jenis_pm, styles: { halign: 'center', fontStyle: 'bold', fillColor: g.jenis_pm === 'PK' ? [254, 249, 195] : [224, 242, 254] } },
            String(g.energi),
            String(g.protein),
            String(g.lemak),
            String(g.karbo),
            String(g.serat)
        );
        const statusColorMap = {
            memenuhi: { textColor: [4, 120, 87], fillColor: [220, 252, 231] },
            kurang: { textColor: [146, 64, 14], fillColor: [254, 243, 199] },
            lebih: { textColor: [29, 78, 216], fillColor: [219, 234, 254] },
            empty: { textColor: [100, 116, 139], fillColor: [241, 245, 249] },
        };
        const stStyle = statusColorMap[g.statusType] || statusColorMap.memenuhi;
        row.push({
            content: g.status || 'Belum Ada Formula',
            styles: {
                halign: 'center',
                fontStyle: 'bold',
                textColor: stStyle.textColor,
                fillColor: stStyle.fillColor,
                valign: 'middle',
            },
        });
        return row;
    });

    autoTable(doc, {
        startY: yP4 + 5,
        margin: { left: 10, right: 10 },
        head: [['No', 'Peruntukan Porsi', 'Jenis PM', 'Energi (kkal)', 'Protein (g)', 'Lemak (g)', 'Karbohidrat (g)', 'Serat (g)', 'Status AKG']],
        body: giziBody,
        theme: 'grid',
        styles: { font: 'helvetica', fontSize: 6.8, cellPadding: 1, lineColor: [203, 213, 225], lineWidth: 0.15, halign: 'center' },
        headStyles: { fillColor: [241, 245, 249], textColor: [15, 23, 42], fontStyle: 'bold', halign: 'center' },
        columnStyles: {
            0: { halign: 'center', cellWidth: 10 },
            1: { cellWidth: 50, fontStyle: 'bold', halign: 'left' },
            2: { halign: 'center', cellWidth: 20, fontStyle: 'bold' },
            3: { halign: 'center', cellWidth: 32 },
            4: { halign: 'center', cellWidth: 32 },
            5: { halign: 'center', cellWidth: 32 },
            6: { halign: 'center', cellWidth: 32 },
            7: { halign: 'center', cellWidth: 32 },
            8: { halign: 'center', cellWidth: 35 }
        }
    });

    // =========================================================
    // HALAMAN 5: CATATAN KERJA TIM PRODUKSI MBG
    // =========================================================
    doc.addPage('a4', 'landscape');
    let yS5 = drawKop(7);
    yS5 = drawBanner('CATATAN KERJA TIM PRODUKSI MBG', sppgName, [6, 95, 70], yS5);

    function drawCatatanTimPdf(timTitle, timColor, items, globalNotes, startY) {
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.setTextColor(timColor[0], timColor[1], timColor[2]);
        doc.text(timTitle, 10, startY + 3);
        doc.setTextColor(0, 0, 0);

        let curY = startY + 4.5;
        if (globalNotes) {
            autoTable(doc, {
                startY: curY,
                margin: { left: 10, right: 10 },
                body: [[`Catatan Global: ${globalNotes}`]],
                theme: 'plain',
                styles: { font: 'helvetica', fontSize: 6.8, fontStyle: 'italic', textColor: [120, 53, 15], fillColor: [254, 243, 199], cellPadding: 1.2 }
            });
            curY = doc.lastAutoTable.finalY + 1.5;
        }

        const bodyItems = (items && items.length > 0)
            ? items.map((it, idx) => [
                String(idx + 1),
                it.nama_menu || '-',
                it.bahan_baku || '-',
                String(it.kuantitas || '-'),
                it.waktu_mulai || it.mulai || '-',
                it.waktu_selesai || it.selesai || '-',
                it.perlakuan || '-',
                it.keterangan || '-'
            ])
            : [[{ content: 'Belum ada catatan kerja yang diinputkan untuk tim ini.', colSpan: 8, styles: { halign: 'center', fontStyle: 'italic', textColor: [148, 163, 184] } }]];

        autoTable(doc, {
            startY: curY,
            margin: { left: 10, right: 10 },
            head: [['No', 'Nama Menu', 'Bahan Baku', 'Kuantitas', 'Mulai', 'Selesai', 'Perlakuan / Teknik', 'Keterangan Khusus']],
            body: bodyItems,
            theme: 'grid',
            styles: { font: 'helvetica', fontSize: 6.5, cellPadding: 1, lineColor: [203, 213, 225], lineWidth: 0.15 },
            headStyles: { fillColor: timColor, textColor: [255, 255, 255], fontStyle: 'bold', halign: 'center' },
            columnStyles: {
                0: { halign: 'center', cellWidth: 8 },
                1: { cellWidth: 50, fontStyle: 'bold' },
                2: { cellWidth: 50 },
                3: { halign: 'center', cellWidth: 25 },
                4: { halign: 'center', cellWidth: 16 },
                5: { halign: 'center', cellWidth: 16 },
                6: { cellWidth: 56 },
                7: { cellWidth: 56 }
            }
        });

        return doc.lastAutoTable.finalY + 4;
    }

    let yTim = drawCatatanTimPdf('1. Catatan Kerja Tim Persiapan (Bahan Mentah, Kupas, Potong & Cuci)', [4, 120, 87], data.catatanPersiapan, data.globalPersiapan, yS5);
    yTim = drawCatatanTimPdf('2. Catatan Kerja Tim Pengolahan (Memasak, Bumbu & Suhu Masak)', [180, 83, 9], data.catatanPengolahan, data.globalPengolahan, yTim);
    drawCatatanTimPdf('3. Catatan Kerja Tim Pemorsian (Plating Ompreng & Kontrol Porsi)', [67, 56, 202], data.catatanPemorsian, data.globalPemorsian, yTim);

    // Lembar Pengesahan Tanda Tangan (Hanya sekali di bagian paling terakhir)
    const rawSnapPejabat = wo?.snapshot_pejabat ?? wo?.raw?.snapshot_pejabat ?? null;
    const snapPejabat = typeof rawSnapPejabat === 'string'
        ? (() => { try { return JSON.parse(rawSnapPejabat); } catch { return {}; } })()
        : (rawSnapPejabat || {});
    const optPejabat = options?.pejabatSppg || wo?.pejabat_sppg || {};
    const unitInfo = wo?.unit_sppg || wo?.unitSppg || {};

    const pengawasGiziNama = snapPejabat?.pengawas_gizi || optPejabat?.pengawas_gizi || unitInfo?.nama_pengawas_gizi || '';
    const pengawasKeuanganNama = snapPejabat?.pengawas_keuangan || optPejabat?.pengawas_keuangan || unitInfo?.nama_pengawas_keuangan || '';
    const kepalaSppgNama = snapPejabat?.kepala_sppg || optPejabat?.kepala_sppg || unitInfo?.nama_kepala || unitInfo?.nama_kepala_sppg || '';

    let ttdY = doc.lastAutoTable.finalY + 8;
    if (ttdY > 165) {
        doc.addPage('a4', 'landscape');
        ttdY = 25;
    }

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.8);
    doc.text('Direncanakan oleh,', 55, ttdY, { align: 'center' });
    doc.setFont('helvetica', 'bold');
    doc.text('Pengawas Gizi', 55, ttdY + 3.8, { align: 'center' });
    doc.text(pengawasGiziNama ? `( ${pengawasGiziNama} )` : '( ............................................ )', 55, ttdY + 28, { align: 'center' });

    doc.setFont('helvetica', 'normal');
    doc.text('Disetujui oleh,', 148.5, ttdY, { align: 'center' });
    doc.setFont('helvetica', 'bold');
    doc.text('Pengawas Keuangan', 148.5, ttdY + 3.8, { align: 'center' });
    doc.text(pengawasKeuanganNama ? `( ${pengawasKeuanganNama} )` : '( ............................................ )', 148.5, ttdY + 28, { align: 'center' });

    doc.setFont('helvetica', 'normal');
    doc.text('Mengetahui,', 242, ttdY, { align: 'center' });
    doc.setFont('helvetica', 'bold');
    doc.text('Kepala SPPG', 242, ttdY + 3.8, { align: 'center' });
    doc.text(kepalaSppgNama ? `( ${kepalaSppgNama} )` : '( ............................................ )', 242, ttdY + 28, { align: 'center' });
}

// -------------------------------------------------------------
// 5. PRINT WORK ORDER PREVIEW
// -------------------------------------------------------------
export async function printWorkOrder(wo) {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Cetak Work Order");
    if (!confirmed) return false;
    const printWindow = window.open('', '_blank', 'width=1150,height=800');
    if (!printWindow) {
        alert('Mohon izinkan pop-up pada browser untuk mencetak dokumen.');
        return;
    }
    printWindow.opener = null;
    const html = generateWorkOrderHtml(wo, true);
    printWindow.document.open();
    printWindow.document.write(html);
    printWindow.document.close();
}

// 2. EXPORT PURCHASE ORDER (DAFTAR PO KEUANGAN)
// -------------------------------------------------------------

// 2. EXPORT PURCHASE ORDER (DAFTAR PO KEUANGAN) - MULTI-SHEET EXCEL RESMI
// -------------------------------------------------------------

function sanitizeExcelSheetName(name, existingNames) {
    let clean = (name || 'Sheet').replace(/[\\/?*:[\]]/g, ' ').replace(/\s+/g, ' ').trim();
    if (clean.length > 28) {
        clean = clean.substring(0, 28).trim();
    }
    let finalName = clean;
    let counter = 1;
    while (existingNames.has(finalName)) {
        const suffix = ` (${counter++})`;
        finalName = `${clean.substring(0, 31 - suffix.length)}${suffix}`;
    }
    existingNames.add(finalName);
    return finalName;
}

function renderKopSuratExcel(sheet, maxCols = 8, logoBgnId = null, logoYayasanId = null, customKop = null) {
    const lastColLetter = String.fromCharCode(64 + maxCols);
    const kopCfg = getActiveKopConfig(customKop);

    // Merge teks kop dari kolom A sampai kolom terakhir agar benar-benar tepat di tengah-tengah secara simetris
    sheet.mergeCells(`A1:${lastColLetter}1`);
    const c1 = sheet.getCell('A1');
    c1.value = (kopCfg?.nama_instansi_1 || kopCfg?.nama_unit || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase();
    c1.font = { name: 'Arial', size: 12, bold: true };
    c1.alignment = { horizontal: 'center', vertical: 'middle' };
    sheet.getRow(1).height = 18;

    sheet.mergeCells(`A2:${lastColLetter}2`);
    const c2 = sheet.getCell('A2');
    c2.value = (kopCfg?.nama_instansi_2 || '').toUpperCase();
    c2.font = { name: 'Arial', size: 11, bold: true };
    c2.alignment = { horizontal: 'center', vertical: 'middle' };
    sheet.getRow(2).height = 17;

    sheet.mergeCells(`A3:${lastColLetter}3`);
    const c3 = sheet.getCell('A3');
    c3.value = kopCfg?.alamat_lengkap || '';
    c3.font = { name: 'Arial', size: 9 };
    c3.alignment = { horizontal: 'center', vertical: 'middle' };
    sheet.getRow(3).height = 15;

    sheet.mergeCells(`A4:${lastColLetter}4`);
    const c4 = sheet.getCell('A4');
    c4.value = kopCfg?.email ? `E-mail: ${kopCfg.email}` : '';
    c4.font = { name: 'Arial', size: 9, italic: true };
    c4.alignment = { horizontal: 'center', vertical: 'middle' };
    sheet.getRow(4).height = 16;

    // Garis tebal pemisah bawah kop surat (dari kolom A sampai kolom terakhir)
    for (let c = 1; c <= maxCols; c++) {
        sheet.getRow(4).getCell(c).border = {
            bottom: { style: 'medium', color: { argb: 'FF000000' } }
        };
    }

    // Logo kiri di Kolom A: sejajar dengan margin kiri (jarak ~8px dari tepi kiri tabel)
    if (logoBgnId !== null) {
        sheet.addImage(logoBgnId, {
            tl: { col: 0.15, row: 0.12 },
            ext: { width: 56, height: 56 }
        });
    }
    // Logo kanan di Kolom terakhir: simetris dengan jarak logo kiri ke tepi kanan tabel
    if (logoYayasanId !== null) {
        const rightOffset = maxCols === 8 ? 0.28 : 0.27;
        sheet.addImage(logoYayasanId, {
            tl: { col: maxCols - rightOffset, row: 0.12 },
            ext: { width: 56, height: 56 }
        });
    }
}

export async function exportPoExcel(po, options = {}) {
    if (!po) return false;
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Purchase Order (PO Excel)");
    if (!confirmed) return false;

    try {
        const workbook = new ExcelJS.Workbook();
        workbook.creator = 'SIPEGE SPPG';
        workbook.created = new Date();

        const activeKopPo = getActiveKopConfig(options.kopConfig || options.unitSppg || po?.unit_sppg || null);
        const unitNamaPo = options.unitSppg?.nama || po?.unit_sppg?.nama || activeKopPo?.nama_unit || activeKopPo?.nama_instansi_1 || 'SPPG';
        const unitIdPo = options.unitSppg?.id_sppg || po?.unit_sppg?.id_sppg || activeKopPo?.id_sppg || '-';
        const yayasanNamaPo = options.unitSppg?.nama_yayasan || po?.unit_sppg?.nama_yayasan || activeKopPo?.nama_instansi_2 || '-';
        const kotaPo = options.unitSppg?.kecamatan || options.unitSppg?.kabupaten || po?.unit_sppg?.kecamatan || po?.unit_sppg?.kabupaten || activeKopPo?.kecamatan || activeKopPo?.kabupaten || '-';
        const pejabatPo = options.pejabatSppg || po?.pejabat_sppg || {};
        const keuNamaPo = pejabatPo?.pengawas_keuangan || po?.pengawas_keuangan_nama || options.unitSppg?.nama_pengawas_keuangan || '( .................................... )';
        const kepalaNamaPo = pejabatPo?.kepala_sppg || po?.kepala_sppg_nama || options.unitSppg?.nama_kepala_sppg || '( .................................... )';
        const picYayasanPo = options.unitSppg?.mitra_nama_pimpinan || po?.unit_sppg?.mitra_nama_pimpinan || pejabatPo?.pic_yayasan || po?.pic_yayasan || '( .................................... )';

        // 1. Embed Logos (cek Pribadi -> Publik)
        let logoBgnId = null;
        let logoYayasanId = null;
        try {
            const kopLogos = await resolveKopLogosForExport(activeKopPo, "Nota Pesanan Excel");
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

        // 2. Parse Tanggal Order & Tanggal Kirim
        // Aturan: Tanggal Order = H-1 dari Tanggal Pesanan, Tanggal Kirim = H+1 dari Tanggal Pesanan
        const DAYS_INDO = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const MONTHS_INDO = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        function formatIndoFull(dateObj) {
            const dayName = DAYS_INDO[dateObj.getDay()];
            const d = String(dateObj.getDate()).padStart(2, '0');
            const m = MONTHS_INDO[dateObj.getMonth()];
            const y = dateObj.getFullYear();
            return `${dayName}, ${d} ${m} ${y}`;
        }

        function parseLocalDate(val) {
            if (!val) return new Date();
            if (val instanceof Date) return new Date(val.getTime());
            const str = String(val).substring(0, 10);
            const parts = str.split('-');
            if (parts.length === 3) {
                const y = parseInt(parts[0], 10);
                const m = parseInt(parts[1], 10) - 1;
                const d = parseInt(parts[2], 10);
                return new Date(y, m, d, 12, 0, 0);
            }
            const dObj = new Date(val);
            return isNaN(dObj.getTime()) ? new Date() : dObj;
        }

        // Tentukan Tanggal Pesanan (Base Date)
        const rawPesananDate = options.tanggalPesanan || po.tanggal_pesanan || options.orderDate || po.tanggal || po.created_at;
        const pesananDateObj = parseLocalDate(rawPesananDate);

        // Tanggal Order = H-1 dari Tanggal Pesanan
        const orderDateObj = new Date(pesananDateObj);
        orderDateObj.setDate(orderDateObj.getDate() - 1);

        // Tanggal Kirim = Tanggal Pesanan
        const kirimDateObj = new Date(pesananDateObj);

        const orderDateFormatted = formatIndoFull(orderDateObj);
        const kirimDateFormatted = formatIndoFull(kirimDateObj);

        const ddOrder = String(orderDateObj.getDate()).padStart(2, '0');
        const mmOrder = String(orderDateObj.getMonth() + 1).padStart(2, '0');
        const yyyyOrder = String(orderDateObj.getFullYear());

        const orderDateSlash = `${ddOrder}/${mmOrder}/${yyyyOrder}`;
        const orderDateHyphen = `${ddOrder}-${mmOrder}-${yyyyOrder}`;

        const filename = options.filename || `NPO-${orderDateHyphen}.xlsx`;

        // 3. Klasifikasi Item (BB vs OPS)
        function isItemOps(it) {
            const trx = `${it.jenis_transaksi || ''} ${it.jenis || ''} ${it.kategori || ''}`.toLowerCase();
            return trx.includes('ops') || trx.includes('operasional') || trx.includes('kas bank') || trx.includes('petty cash') || trx.includes('non-pangan');
        }

        // Helper keterangan / catatan riil bahan dari rancang menu (bukan nama sub menu)
        function resolveItemKeterangan(it) {
            const candidates = [
                it.keterangan,
                it.catatan,
                it.spesifikasi,
                it.catatan_bahan,
                it.notes,
            ];
            for (const val of candidates) {
                if (!val) continue;
                const str = String(val).trim();
                if (str && str !== '-' && !str.toLowerCase().startsWith('sub menu') && !str.toLowerCase().startsWith('sub_menu')) {
                    return str;
                }
            }
            return '-';
        }

        const allItems = po.items || [];
        const bbItems = allItems.filter(it => !isItemOps(it));
        const opsItems = allItems.filter(it => isItemOps(it));

        // Grouping items per supplier
        function groupItemsBySupplier(items) {
            const groups = new Map();
            for (const it of items) {
                const sup = it.supplier || po.supplier || {};
                const supId = sup.id || null;
                const namaUsaha = sup.nama_usaha || it.vendor || po.vendor || '-';
                const namaPemilik = sup.namaPemilik || sup.nama_sesuai_nib || sup.nama_pemilik || sup.nama_pemilik_rekening || '-';
                const alamat = sup.alamat_lengkap || sup.alamat || '-';

                const key = supId ? `id_${supId}` : `name_${namaUsaha}`;
                if (!groups.has(key)) {
                    groups.set(key, {
                        supplier: {
                            id: supId,
                            namaUsaha,
                            namaPemilik,
                            alamat,
                        },
                        items: [],
                    });
                }
                groups.get(key).items.push(it);
            }
            return Array.from(groups.values());
        }

        const bbSupplierGroups = groupItemsBySupplier(bbItems);
        const opsSupplierGroups = groupItemsBySupplier(opsItems);

        // Jika tidak ada supplier di item tapi ada supplier PO
        if (bbSupplierGroups.length === 0 && bbItems.length > 0) {
            const defSup = po.supplier || {};
            bbSupplierGroups.push({
                supplier: {
                    id: defSup.id || null,
                    namaUsaha: defSup.nama_usaha || po.vendor || 'Supplier Utama',
                    namaPemilik: defSup.nama_pemilik || '-',
                    alamat: defSup.alamat_lengkap || defSup.alamat || '-',
                },
                items: bbItems,
            });
        }

        // Shared Style Definition
        const borderThinBlack = {
            top: { style: 'thin', color: { argb: 'FF000000' } },
            bottom: { style: 'thin', color: { argb: 'FF000000' } },
            left: { style: 'thin', color: { argb: 'FF000000' } },
            right: { style: 'thin', color: { argb: 'FF000000' } },
        };
        const headerGrayFill = {
            type: 'pattern',
            pattern: 'solid',
            fgColor: { argb: 'FFBFBFBF' },
        };
        const accountingNumFmt = '_("Rp"* #,##0_);_("Rp"* (#,##0);_("Rp"* "-"??_);_(@_)';

        const existingSheetNames = new Set();

        // =========================================================
        // A. SHEET REKAP NOTA PESANAN (REKAP BB & REKAP OPS)
        // =========================================================
        function buildRekapSheet(classification) {
            const isBB = classification === 'BB';
            const sheetTitle = isBB ? 'Rekap BB' : 'Rekap OPS';
            const docTitle = isBB ? 'REKAP NOTA PESANAN BAHAN BAKU' : 'REKAP NOTA PESANAN BARANG OPERASIONAL';
            const currentItems = isBB ? bbItems : opsItems;

            const finalSheetName = sanitizeExcelSheetName(sheetTitle, existingSheetNames);
            const sheet = workbook.addWorksheet(finalSheetName, {
                views: [{ showGridLines: true }],
            });

            // Column Widths (A - H, 8 Kolom) - dilebarkan agar teks tidak terpotong
            sheet.columns = [
                { width: 6 },   // A: No
                { width: 36 },  // B: Uraian Pesanan
                { width: 26 },  // C: Nama Supplier
                { width: 11 },  // D: Kuantitas Jml
                { width: 11 },  // E: Kuantitas Satuan
                { width: 17 },  // F: Harga
                { width: 20 },  // G: Jumlah
                { width: 36 },  // H: Keterangan
            ];

            // Render Kop Surat
            renderKopSuratExcel(sheet, 8, logoBgnId, logoYayasanId, activeKopPo);

            sheet.addRow([]); // Row 5 (gap)
            sheet.getRow(5).height = 10;

            // Row 6: Title
            const rTitle = sheet.addRow([docTitle]);
            sheet.mergeCells(`A${rTitle.number}:H${rTitle.number}`);
            rTitle.getCell(1).font = { name: 'Arial', size: 11, bold: true };
            rTitle.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rTitle.height = 20;

            sheet.addRow([]); // Row 7 (gap)
            sheet.getRow(7).height = 10;

            // Rows 8 - 12: Metadata Kiri & Kotak Porsi Kanan
            const porsiPk = Number(po.porsi_pk || 0);
            const porsiPb = Number(po.porsi_pb || 0);
            const totalPorsi = Number(po.total_porsi || (porsiPk + porsiPb) || 0);

            // Pagu Anggaran
            let paguNominal = 0;
            if (isBB) {
                const costPk = Number(po.cost_pk || 8000);
                const costPb = Number(po.cost_pb || 10000);
                paguNominal = Math.round((porsiPk * costPk) + (porsiPb * costPb));
                if (paguNominal === 0 && po.total_nominal) {
                    paguNominal = Math.round(Number(po.total_nominal));
                }
            }

            const catatanRancangMenu = po.catatan_rancang_menu && po.catatan_rancang_menu !== '-'
                ? po.catatan_rancang_menu
                : '-';

            const metaRows = [
                { label: 'Nama SPPG', val: unitNamaPo, boxLabel: 'Jumlah Porsi Kecil', boxVal: porsiPk, boxFmt: '#,##0' },
                { label: 'ID SPPG', val: unitIdPo, boxLabel: 'Jumlah Porsi Besar', boxVal: porsiPb, boxFmt: '#,##0' },
                { label: 'Nama Yayasan', val: yayasanNamaPo, boxLabel: 'Total Porsi', boxVal: totalPorsi, boxFmt: '#,##0' },
                { label: 'Hari/Tanggal Order', val: orderDateFormatted, boxLabel: 'Pagu Anggaran', boxVal: paguNominal, boxFmt: accountingNumFmt },
                { label: 'Hari/Tanggal Kirim', val: kirimDateFormatted, boxLabel: 'Catatan', boxVal: catatanRancangMenu, boxFmt: '@' },
            ];

            metaRows.forEach((m) => {
                // Merge A:B untuk label dan C:E untuk value agar label dan nilai tidak terpotong
                const r = sheet.addRow([m.label, '', `:  ${m.val}`, '', '', m.boxLabel, '', m.boxVal]);
                const rn = r.number;
                sheet.mergeCells(`A${rn}:B${rn}`);
                sheet.mergeCells(`C${rn}:E${rn}`);
                sheet.mergeCells(`F${rn}:G${rn}`);

                r.getCell(1).font = { name: 'Arial', size: 9.5 };
                r.getCell(1).alignment = { horizontal: 'left', vertical: 'middle' };
                r.getCell(3).font = { name: 'Arial', size: 9.5 };
                r.getCell(3).alignment = { horizontal: 'left', vertical: 'middle' };

                // Styling Kotak Kanan (Cols F, G, H)
                r.getCell(6).font = { name: 'Arial', size: 9.5 };
                r.getCell(6).border = borderThinBlack;
                r.getCell(7).border = borderThinBlack;
                r.getCell(6).alignment = { horizontal: 'left', vertical: 'middle' };

                const cBoxVal = r.getCell(8);
                cBoxVal.font = { name: 'Arial', size: 9.5 };
                cBoxVal.border = borderThinBlack;
                cBoxVal.alignment = { horizontal: m.boxFmt === '@' ? 'center' : 'right', vertical: 'middle', wrapText: true };
                if (m.boxFmt !== '@') {
                    cBoxVal.numFmt = m.boxFmt;
                }
                r.height = 18;
            });

            sheet.addRow([]); // Row 13 (gap)
            sheet.getRow(13).height = 10;

            // Row 14 & 15: Table Header
            const rHead1 = sheet.addRow(['No', 'Uraian Pesanan', 'Nama Supplier', 'Kuantitas', '', 'Harga', 'Jumlah', 'Keterangan']);
            const rHead2 = sheet.addRow(['', '', '', 'Jml', 'Satuan', '', '', '']);

            const h1N = rHead1.number;
            const h2N = rHead2.number;

            sheet.mergeCells(`A${h1N}:A${h2N}`);
            sheet.mergeCells(`B${h1N}:B${h2N}`);
            sheet.mergeCells(`C${h1N}:C${h2N}`);
            sheet.mergeCells(`D${h1N}:E${h1N}`);
            sheet.mergeCells(`F${h1N}:F${h2N}`);
            sheet.mergeCells(`G${h1N}:G${h2N}`);
            sheet.mergeCells(`H${h1N}:H${h2N}`);

            [rHead1, rHead2].forEach(r => {
                r.height = 20;
                r.font = { name: 'Arial', size: 9.5, bold: true };
                for (let c = 1; c <= 8; c++) {
                    const cell = r.getCell(c);
                    cell.fill = headerGrayFill;
                    cell.border = borderThinBlack;
                    cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                }
            });

            // Table Data Rows: Berapapun bahan yang masuk list, HANYA sejumlah bahan itu saja tanpa padding kosong
            const rowCount = currentItems.length;
            const startDataRow = sheet.rowCount + 1;

            if (rowCount === 0) {
                const rEmpty = sheet.addRow(['-', 'Tidak ada data transaksi', '-', 0, '-', 0, 0, '-']);
                rEmpty.height = 19;
                for (let c = 1; c <= 8; c++) {
                    rEmpty.getCell(c).border = borderThinBlack;
                    rEmpty.getCell(c).font = { name: 'Arial', size: 9 };
                }
                rEmpty.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            } else {
                for (let i = 0; i < rowCount; i++) {
                    const it = currentItems[i];
                    const rNum = startDataRow + i;

                    const gross = Number(it.gross_kg) || 0;
                    const stok = Number(it.stok_digunakan_kg || 0);
                    const qtyBeli = it.qty_beli_po_kg !== undefined && it.qty_beli_po_kg !== null
                        ? Number(it.qty_beli_po_kg)
                        : Math.max(0, gross - stok);
                    const rawHarga = Number(it.harga_aktual !== undefined && it.harga_aktual !== null ? it.harga_aktual : (it.harga_master || 0));
                    const explicitTotal = it.total_harga !== undefined && it.total_harga !== null ? Number(it.total_harga) : null;
                    const harga = (explicitTotal !== null && qtyBeli > 0 && Math.abs(qtyBeli * Math.round(rawHarga) - explicitTotal) >= 0.5)
                        ? explicitTotal / qtyBeli
                        : Math.round(rawHarga);
                    const expectedSubtotal = explicitTotal !== null ? Math.round(explicitTotal) : Math.round(qtyBeli * harga);
                    const supplierName = it.supplier?.nama_usaha || po.supplier?.nama_usaha || it.vendor || po.vendor || 'CV. Citra Lestari Abadi';
                    const satuan = it.satuan || 'kg';

                    const ket = resolveItemKeterangan(it);

                    const r = sheet.addRow([
                        i + 1,
                        it.nama || '',
                        supplierName,
                        qtyBeli,
                        satuan,
                        harga,
                        { formula: `ROUND(D${rNum}*F${rNum}, 0)`, result: expectedSubtotal },
                        ket
                    ]);

                    r.height = 19;
                    r.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    r.getCell(2).alignment = { horizontal: 'left', vertical: 'middle' };
                    r.getCell(3).alignment = { horizontal: 'left', vertical: 'middle' };
                    r.getCell(4).alignment = { horizontal: 'right', vertical: 'middle' };

                    // Format angka rapi: tanpa titik desimal gantung jika bilangan bulat
                    const isQtyInt = Math.abs(qtyBeli - Math.round(qtyBeli)) < 0.001;
                    r.getCell(4).numFmt = isQtyInt ? '#,##0' : '#,##0.##';

                    r.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
                    r.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
                    r.getCell(6).numFmt = accountingNumFmt;
                    r.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
                    r.getCell(7).numFmt = accountingNumFmt;
                    r.getCell(8).alignment = { horizontal: 'left', vertical: 'middle', wrapText: true };

                    for (let c = 1; c <= 8; c++) {
                        r.getCell(c).border = borderThinBlack;
                        r.getCell(c).font = { name: 'Arial', size: 9 };
                    }
                }
            }

            const endDataRow = rowCount > 0 ? (startDataRow + rowCount - 1) : startDataRow;

            // Summary Rows (3 Baris: Total Pengeluaran, Pagu Anggaran, Sisa Anggaran)
            // 1. Total Pengeluaran
            const rTot = sheet.addRow(['Total Pengeluaran', '', '', '', '', 'Rp', { formula: `SUM(G${startDataRow}:G${endDataRow})` }, '']);
            const totN = rTot.number;
            sheet.mergeCells(`A${totN}:E${totN}`);
            rTot.height = 20;
            rTot.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rTot.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rTot.getCell(6).font = { name: 'Arial', size: 9.5, bold: true };
            rTot.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            rTot.getCell(7).font = { name: 'Arial', size: 9.5, bold: true };
            rTot.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
            rTot.getCell(7).numFmt = '#,##0;(#,##0);"-"';
            for (let c = 1; c <= 8; c++) rTot.getCell(c).border = borderThinBlack;

            // 2. Pagu Anggaran
            const rPagu = sheet.addRow(['Pagu Anggaran', '', '', '', '', 'Rp', paguNominal, '']);
            const paguN = rPagu.number;
            sheet.mergeCells(`A${paguN}:E${paguN}`);
            rPagu.height = 20;
            rPagu.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rPagu.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rPagu.getCell(6).font = { name: 'Arial', size: 9.5, bold: true };
            rPagu.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            rPagu.getCell(7).font = { name: 'Arial', size: 9.5, bold: true };
            rPagu.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
            rPagu.getCell(7).numFmt = '#,##0;(#,##0);"-"';
            for (let c = 1; c <= 8; c++) rPagu.getCell(c).border = borderThinBlack;

            // 3. Sisa Anggaran
            const rSisa = sheet.addRow(['Sisa Anggaran', '', '', '', '', 'Rp', { formula: `G${paguN}-G${totN}` }, '']);
            const sisaN = rSisa.number;
            sheet.mergeCells(`A${sisaN}:E${sisaN}`);
            rSisa.height = 20;
            rSisa.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSisa.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rSisa.getCell(6).font = { name: 'Arial', size: 9.5, bold: true };
            rSisa.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            rSisa.getCell(7).font = { name: 'Arial', size: 9.5, bold: true };
            rSisa.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
            rSisa.getCell(7).numFmt = '#,##0;(#,##0);"-"';
            for (let c = 1; c <= 8; c++) rSisa.getCell(c).border = borderThinBlack;

            sheet.addRow([]); // Gap row
            sheet.getRow(sheet.rowCount).height = 14;

            // 1. Tanggal Lokasi SPPG: Merge A:D, sejajar dan simetris tepat di atas blok tanda tangan kiri
            const rDate = sheet.addRow([`${kotaPo}, ${orderDateFormatted}`, '', '', '']);
            const dateN = rDate.number;
            sheet.mergeCells(`A${dateN}:D${dateN}`);
            rDate.getCell(1).font = { name: 'Arial', size: 9.5 };
            rDate.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rDate.height = 18;

            sheet.addRow([]); // Gap row
            sheet.getRow(sheet.rowCount).height = 10;

            // 2. Tanda Tangan Baris 1: Pengawas Keuangan SPPG (A:D) dan PIC Yayasan (E:H)
            const rSig1 = sheet.addRow([`Pengawas Keuangan ${unitNamaPo}`, '', '', '', yayasanNamaPo !== '-' ? `PIC ${yayasanNamaPo}` : 'PIC Yayasan', '', '', '']);
            const sig1N = rSig1.number;
            sheet.mergeCells(`A${sig1N}:D${sig1N}`);
            sheet.mergeCells(`E${sig1N}:H${sig1N}`);
            rSig1.getCell(1).font = { name: 'Arial', size: 9.5 };
            rSig1.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig1.getCell(5).font = { name: 'Arial', size: 9.5 };
            rSig1.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig1.height = 20;

            // Space TTD (diperluas)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // 3. Nama Penandatangan Baris 1
            const rSig2 = sheet.addRow([keuNamaPo, '', '', '', picYayasanPo, '', '', '']);
            const sig2N = rSig2.number;
            sheet.mergeCells(`A${sig2N}:D${sig2N}`);
            sheet.mergeCells(`E${sig2N}:H${sig2N}`);
            rSig2.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSig2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig2.getCell(5).font = { name: 'Arial', size: 9.5, bold: true };
            rSig2.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig2.height = 18;

            // Jarak antar orang (atas <-> bawah)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // 4. Baris Jabatan 2: Kepala SPPG di tengah bawah (merge A:H melintasi seluruh lebar tabel)
            const rSig3 = sheet.addRow([`Kepala ${unitNamaPo}`, '', '', '', '', '', '', '']);
            const sig3N = rSig3.number;
            sheet.mergeCells(`A${sig3N}:H${sig3N}`);
            rSig3.getCell(1).font = { name: 'Arial', size: 9.5 };
            rSig3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig3.height = 20;

            // Space TTD (diperluas)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // 5. Nama Penandatangan Baris 2: Kepala SPPG
            const rSig4 = sheet.addRow([kepalaNamaPo, '', '', '', '', '', '', '']);
            const sig4N = rSig4.number;
            sheet.mergeCells(`A${sig4N}:H${sig4N}`);
            rSig4.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSig4.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig4.height = 18;
        }

        // =========================================================
        // B. SHEET NOTA PESANAN PER SUPPLIER
        // =========================================================
        function buildSupplierSheet({ classification, poNumber, supplier, items }) {
            const isBB = classification === 'BB';
            const docTitle = isBB ? 'NOTA PESANAN BAHAN BAKU' : 'NOTA PESANAN BARANG OPERASIONAL';

            // Nama sheet bersih
            const prefix = isBB ? '' : 'OPS - ';
            const rawSheetName = `${prefix}${supplier.namaUsaha || 'Supplier'}`;
            const finalSheetName = sanitizeExcelSheetName(rawSheetName, existingSheetNames);

            const sheet = workbook.addWorksheet(finalSheetName, {
                views: [{ showGridLines: true }],
            });

            // Column Widths (A - G, 7 Kolom) - Seimbang simetris (A:D lebar 68, E:G lebar 70)
            sheet.columns = [
                { width: 6 },   // A: No
                { width: 38 },  // B: Uraian Pesanan
                { width: 12 },  // C: Kuantitas Jml
                { width: 12 },  // D: Kuantitas Satuan
                { width: 18 },  // E: Harga
                { width: 20 },  // F: Jumlah
                { width: 32 },  // G: Keterangan
            ];

            // Kop Surat
            renderKopSuratExcel(sheet, 7, logoBgnId, logoYayasanId, activeKopPo);

            sheet.addRow([]); // Row 5 (gap)
            sheet.getRow(5).height = 10;

            // Row 6: Title
            const rTitle = sheet.addRow([docTitle]);
            sheet.mergeCells(`A${rTitle.number}:G${rTitle.number}`);
            rTitle.getCell(1).font = { name: 'Arial', size: 11, bold: true };
            rTitle.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rTitle.height = 20;

            // Row 7: Subtitle No. PO
            const rSub = sheet.addRow([`No. ${poNumber}`]);
            sheet.mergeCells(`A${rSub.number}:G${rSub.number}`);
            rSub.getCell(1).font = { name: 'Arial', size: 10, bold: true };
            rSub.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSub.height = 18;

            sheet.addRow([]); // Row 8 (gap)
            sheet.getRow(8).height = 10;

            // Metadata Supplier (Rows 9 - 16) - Merge A:B untuk label dan C:G untuk value
            const metaRows = [
                { label: 'Nama SPPG', val: unitNamaPo },
                { label: 'ID SPPG', val: unitIdPo },
                { label: 'Nama Yayasan', val: yayasanNamaPo },
                { label: 'Kepada Supplier', val: supplier.namaUsaha || '-' },
                { label: 'Nama Pemilik Supplier', val: supplier.namaPemilik || '-' },
                { label: 'Alamat Usaha Supplier', val: supplier.alamat || '-' },
                { label: 'Hari/Tanggal Order', val: orderDateFormatted },
                { label: 'Hari/Tanggal Kirim', val: kirimDateFormatted },
            ];

            metaRows.forEach((m) => {
                const r = sheet.addRow([m.label, '', `:  ${m.val}`]);
                const rn = r.number;
                sheet.mergeCells(`A${rn}:B${rn}`);
                sheet.mergeCells(`C${rn}:G${rn}`);
                r.getCell(1).font = { name: 'Arial', size: 9.5 };
                r.getCell(1).alignment = { horizontal: 'left', vertical: 'middle' };
                r.getCell(3).font = { name: 'Arial', size: 9.5 };
                r.getCell(3).alignment = { horizontal: 'left', vertical: 'middle' };
                r.height = 18;
            });

            sheet.addRow([]); // Row 17 (gap)
            sheet.getRow(17).height = 10;

            // Table Header (Rows 18 & 19)
            const rHead1 = sheet.addRow(['No', 'Uraian Pesanan', 'Kuantitas', '', 'Harga', 'Jumlah', 'Keterangan']);
            const rHead2 = sheet.addRow(['', '', 'Jml', 'Satuan', '', '', '']);

            const h1N = rHead1.number;
            const h2N = rHead2.number;

            sheet.mergeCells(`A${h1N}:A${h2N}`);
            sheet.mergeCells(`B${h1N}:B${h2N}`);
            sheet.mergeCells(`C${h1N}:D${h1N}`);
            sheet.mergeCells(`E${h1N}:E${h2N}`);
            sheet.mergeCells(`F${h1N}:F${h2N}`);
            sheet.mergeCells(`G${h1N}:G${h2N}`);

            [rHead1, rHead2].forEach(r => {
                r.height = 20;
                r.font = { name: 'Arial', size: 9.5, bold: true };
                for (let c = 1; c <= 7; c++) {
                    const cell = r.getCell(c);
                    cell.fill = headerGrayFill;
                    cell.border = borderThinBlack;
                    cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                }
            });

            // Table Data Rows: Berapapun bahan yang masuk list, HANYA sejumlah bahan itu saja tanpa padding baris kosong
            const rowCount = items.length;
            const startDataRow = sheet.rowCount + 1;

            if (rowCount === 0) {
                const rEmpty = sheet.addRow(['-', 'Tidak ada data transaksi', 0, '-', 0, 0, '-']);
                rEmpty.height = 19;
                for (let c = 1; c <= 7; c++) {
                    rEmpty.getCell(c).border = borderThinBlack;
                    rEmpty.getCell(c).font = { name: 'Arial', size: 9 };
                }
                rEmpty.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            } else {
                for (let i = 0; i < rowCount; i++) {
                    const it = items[i];
                    const rNum = startDataRow + i;

                    const gross = Number(it.gross_kg) || 0;
                    const stok = Number(it.stok_digunakan_kg || 0);
                    const qtyBeli = it.qty_beli_po_kg !== undefined && it.qty_beli_po_kg !== null
                        ? Number(it.qty_beli_po_kg)
                        : Math.max(0, gross - stok);
                    const rawHarga = Number(it.harga_aktual !== undefined && it.harga_aktual !== null ? it.harga_aktual : (it.harga_master || 0));
                    const explicitTotal = it.total_harga !== undefined && it.total_harga !== null ? Number(it.total_harga) : null;
                    const harga = (explicitTotal !== null && qtyBeli > 0 && Math.abs(qtyBeli * Math.round(rawHarga) - explicitTotal) >= 0.5)
                        ? explicitTotal / qtyBeli
                        : Math.round(rawHarga);
                    const expectedSubtotal = explicitTotal !== null ? Math.round(explicitTotal) : Math.round(qtyBeli * harga);
                    const satuan = it.satuan || 'kg';
                    const ket = resolveItemKeterangan(it);

                    const r = sheet.addRow([
                        i + 1,
                        it.nama || '',
                        qtyBeli,
                        satuan,
                        harga,
                        { formula: `ROUND(C${rNum}*E${rNum}, 0)`, result: expectedSubtotal },
                        ket
                    ]);

                    r.height = 19;
                    r.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    r.getCell(2).alignment = { horizontal: 'left', vertical: 'middle' };
                    r.getCell(3).alignment = { horizontal: 'right', vertical: 'middle' };

                    // Format angka rapi tanpa titik desimal gantung
                    const isQtyInt = Math.abs(qtyBeli - Math.round(qtyBeli)) < 0.001;
                    r.getCell(3).numFmt = isQtyInt ? '#,##0' : '#,##0.##';

                    r.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
                    r.getCell(5).alignment = { horizontal: 'right', vertical: 'middle' };
                    r.getCell(5).numFmt = accountingNumFmt;
                    r.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
                    r.getCell(6).numFmt = accountingNumFmt;
                    r.getCell(7).alignment = { horizontal: 'left', vertical: 'middle', wrapText: true };

                    for (let c = 1; c <= 7; c++) {
                        r.getCell(c).border = borderThinBlack;
                        r.getCell(c).font = { name: 'Arial', size: 9 };
                    }
                }
            }

            const endDataRow = rowCount > 0 ? (startDataRow + rowCount - 1) : startDataRow;

            // Total Row
            const rTot = sheet.addRow(['Total', '', '', '', '', { formula: `SUM(F${startDataRow}:F${endDataRow})` }, '']);
            const totN = rTot.number;
            sheet.mergeCells(`A${totN}:E${totN}`);
            rTot.height = 20;
            rTot.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rTot.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rTot.getCell(6).font = { name: 'Arial', size: 9.5, bold: true };
            rTot.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
            rTot.getCell(6).numFmt = accountingNumFmt;
            for (let c = 1; c <= 7; c++) rTot.getCell(c).border = borderThinBlack;

            sheet.addRow([]); // Gap row
            sheet.getRow(sheet.rowCount).height = 14;

            // 1. Tanggal Lokasi SPPG: Merge A:D, sejajar dan simetris tepat di atas blok tanda tangan kiri
            const rDate = sheet.addRow([`${kotaPo}, ${orderDateFormatted}`, '', '', '']);
            const dateN = rDate.number;
            sheet.mergeCells(`A${dateN}:D${dateN}`);
            rDate.getCell(1).font = { name: 'Arial', size: 9.5 };
            rDate.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rDate.height = 18;

            sheet.addRow([]); // Gap row
            sheet.getRow(sheet.rowCount).height = 10;

            // 2. Baris Jabatan 1:
            const rSig1 = sheet.addRow([
                `Supplier ${supplier.namaUsaha || '-'}`, '', '', '',
                `Pengawas Keuangan\n${unitNamaPo}`, '', ''
            ]);
            const s1N = rSig1.number;
            sheet.mergeCells(`A${s1N}:D${s1N}`);
            sheet.mergeCells(`E${s1N}:G${s1N}`);
            rSig1.getCell(1).font = { name: 'Arial', size: 9.5 };
            rSig1.getCell(1).alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
            rSig1.getCell(5).font = { name: 'Arial', size: 9.5 };
            rSig1.getCell(5).alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
            rSig1.height = 26;

            // Space TTD (diperluas)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // 3. Baris Nama 1:
            const rSig2 = sheet.addRow([
                supplier.namaPemilik || '-', '', '', '',
                keuNamaPo, '', ''
            ]);
            const s2N = rSig2.number;
            sheet.mergeCells(`A${s2N}:D${s2N}`);
            sheet.mergeCells(`E${s2N}:G${s2N}`);
            rSig2.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSig2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig2.getCell(5).font = { name: 'Arial', size: 9.5, bold: true };
            rSig2.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig2.height = 18;

            // Jarak antar orang (atas <-> bawah)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // 4. Baris Jabatan 2:
            const rSig3 = sheet.addRow([
                `Kepala ${unitNamaPo}`, '', '', '',
                yayasanNamaPo !== '-' ? `PIC ${yayasanNamaPo}` : 'PIC Yayasan', '', ''
            ]);
            const s3N = rSig3.number;
            sheet.mergeCells(`A${s3N}:D${s3N}`);
            sheet.mergeCells(`E${s3N}:G${s3N}`);
            rSig3.getCell(1).font = { name: 'Arial', size: 9.5 };
            rSig3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig3.getCell(5).font = { name: 'Arial', size: 9.5 };
            rSig3.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig3.height = 20;

            // Space TTD (diperluas)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // 5. Baris Nama 2:
            const rSig4 = sheet.addRow([
                kepalaNamaPo, '', '', '',
                picYayasanPo, '', ''
            ]);
            const s4N = rSig4.number;
            sheet.mergeCells(`A${s4N}:D${s4N}`);
            sheet.mergeCells(`E${s4N}:G${s4N}`);
            rSig4.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSig4.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig4.getCell(5).font = { name: 'Arial', size: 9.5, bold: true };
            rSig4.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig4.height = 18;
        }

        // =========================================================
        // C. SHEET REKAP AKHIR (GABUNGAN BAHAN BAKU & OPERASIONAL)
        // =========================================================
        function buildRekapAkhirSheet() {
            const sheetTitle = 'Rekap Akhir';
            const docTitle = 'REKAPITULASI AKHIR NOTA PESANAN (BB & OPERASIONAL)';

            const finalSheetName = sanitizeExcelSheetName(sheetTitle, existingSheetNames);
            const sheet = workbook.addWorksheet(finalSheetName, {
                views: [{ showGridLines: true }],
            });

            // Column Widths (A - H, 8 Kolom)
            sheet.columns = [
                { width: 6 },   // A: No
                { width: 36 },  // B: Uraian Pesanan
                { width: 26 },  // C: Nama Supplier
                { width: 11 },  // D: Kuantitas Jml
                { width: 11 },  // E: Kuantitas Satuan
                { width: 17 },  // F: Harga
                { width: 20 },  // G: Jumlah
                { width: 30 },  // H: Keterangan
            ];

            // Render Kop Surat
            renderKopSuratExcel(sheet, 8, logoBgnId, logoYayasanId, activeKopPo);

            sheet.addRow([]); // Row 5 (gap)
            sheet.getRow(5).height = 10;

            // Row 6: Title
            const rTitle = sheet.addRow([docTitle]);
            sheet.mergeCells(`A${rTitle.number}:H${rTitle.number}`);
            rTitle.getCell(1).font = { name: 'Arial', size: 11, bold: true };
            rTitle.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rTitle.height = 20;

            sheet.addRow([]); // Row 7 (gap)
            sheet.getRow(7).height = 10;

            // Rows 8 - 12: Metadata Kiri & Kotak Porsi Kanan
            const porsiPk = Number(po.porsi_pk || 0);
            const porsiPb = Number(po.porsi_pb || 0);
            const totalPorsi = Number(po.total_porsi || (porsiPk + porsiPb) || 0);

            // Pagu Anggaran
            const costPk = Number(po.cost_pk || 8000);
            const costPb = Number(po.cost_pb || 10000);
            let paguNominal = Math.round((porsiPk * costPk) + (porsiPb * costPb));
            if (paguNominal === 0 && po.total_nominal) {
                paguNominal = Math.round(Number(po.total_nominal));
            }

            const catatanRancangMenu = po.catatan_rancang_menu && po.catatan_rancang_menu !== '-'
                ? po.catatan_rancang_menu
                : '-';

            const metaRows = [
                { label: 'Nama SPPG', val: unitNamaPo, boxLabel: 'Jumlah Porsi Kecil', boxVal: porsiPk, boxFmt: '#,##0' },
                { label: 'ID SPPG', val: unitIdPo, boxLabel: 'Jumlah Porsi Besar', boxVal: porsiPb, boxFmt: '#,##0' },
                { label: 'Nama Yayasan', val: yayasanNamaPo, boxLabel: 'Total Porsi', boxVal: totalPorsi, boxFmt: '#,##0' },
                { label: 'Hari/Tanggal Order', val: orderDateFormatted, boxLabel: 'Pagu Anggaran', boxVal: paguNominal, boxFmt: accountingNumFmt },
                { label: 'Hari/Tanggal Kirim', val: kirimDateFormatted, boxLabel: 'Catatan', boxVal: catatanRancangMenu, boxFmt: '@' },
            ];

            metaRows.forEach((m) => {
                const r = sheet.addRow([m.label, '', `:  ${m.val}`, '', '', m.boxLabel, '', m.boxVal]);
                const rn = r.number;
                sheet.mergeCells(`A${rn}:B${rn}`);
                sheet.mergeCells(`C${rn}:E${rn}`);
                sheet.mergeCells(`F${rn}:G${rn}`);

                r.getCell(1).font = { name: 'Arial', size: 9.5 };
                r.getCell(1).alignment = { horizontal: 'left', vertical: 'middle' };
                r.getCell(3).font = { name: 'Arial', size: 9.5 };
                r.getCell(3).alignment = { horizontal: 'left', vertical: 'middle' };

                r.getCell(6).font = { name: 'Arial', size: 9.5 };
                r.getCell(6).border = borderThinBlack;
                r.getCell(7).border = borderThinBlack;
                r.getCell(6).alignment = { horizontal: 'left', vertical: 'middle' };

                const cBoxVal = r.getCell(8);
                cBoxVal.font = { name: 'Arial', size: 9.5 };
                cBoxVal.border = borderThinBlack;
                cBoxVal.alignment = { horizontal: m.boxFmt === '@' ? 'center' : 'right', vertical: 'middle', wrapText: true };
                if (m.boxFmt !== '@') {
                    cBoxVal.numFmt = m.boxFmt;
                }
                r.height = 18;
            });

            sheet.addRow([]); // Row 13 (gap)
            sheet.getRow(13).height = 10;

            // Row 14 & 15: Table Header
            const rHead1 = sheet.addRow(['No', 'Uraian Pesanan', 'Nama Supplier', 'Kuantitas', '', 'Harga', 'Jumlah', 'Keterangan']);
            const rHead2 = sheet.addRow(['', '', '', 'Jml', 'Satuan', '', '', '']);

            const h1N = rHead1.number;
            const h2N = rHead2.number;

            sheet.mergeCells(`A${h1N}:A${h2N}`);
            sheet.mergeCells(`B${h1N}:B${h2N}`);
            sheet.mergeCells(`C${h1N}:C${h2N}`);
            sheet.mergeCells(`D${h1N}:E${h1N}`);
            sheet.mergeCells(`F${h1N}:F${h2N}`);
            sheet.mergeCells(`G${h1N}:G${h2N}`);
            sheet.mergeCells(`H${h1N}:H${h2N}`);

            [rHead1, rHead2].forEach(r => {
                r.height = 20;
                r.font = { name: 'Arial', size: 9.5, bold: true };
                for (let c = 1; c <= 8; c++) {
                    const cell = r.getCell(c);
                    cell.fill = headerGrayFill;
                    cell.border = borderThinBlack;
                    cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                }
            });

            // --- SECTION 1: BAHAN BAKU (BB) ---
            const rSecBB = sheet.addRow(['I. REKAPITULASI KEBUTUHAN BAHAN BAKU (BB)', '', '', '', '', '', '', '']);
            const secBbN = rSecBB.number;
            sheet.mergeCells(`A${secBbN}:H${secBbN}`);
            rSecBB.height = 20;
            rSecBB.getCell(1).font = { name: 'Arial', size: 9.5, bold: true, color: { argb: 'FF0F5132' } };
            rSecBB.getCell(1).alignment = { horizontal: 'left', vertical: 'middle' };
            rSecBB.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFE8F5E9' } };
            for (let c = 1; c <= 8; c++) rSecBB.getCell(c).border = borderThinBlack;

            const bbStartRow = sheet.rowCount + 1;
            if (bbItems.length === 0) {
                const rEmptyBB = sheet.addRow(['-', 'Tidak ada pengadaan bahan baku', '-', 0, '-', 0, 0, '-']);
                rEmptyBB.height = 19;
                for (let c = 1; c <= 8; c++) {
                    rEmptyBB.getCell(c).border = borderThinBlack;
                    rEmptyBB.getCell(c).font = { name: 'Arial', size: 9 };
                }
                rEmptyBB.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            } else {
                for (let i = 0; i < bbItems.length; i++) {
                    const it = bbItems[i];
                    const rNum = bbStartRow + i;

                    const gross = Number(it.gross_kg) || 0;
                    const stok = Number(it.stok_digunakan_kg || 0);
                    const qtyBeli = it.qty_beli_po_kg !== undefined && it.qty_beli_po_kg !== null
                        ? Number(it.qty_beli_po_kg)
                        : Math.max(0, gross - stok);
                    const rawHarga = Number(it.harga_aktual !== undefined && it.harga_aktual !== null ? it.harga_aktual : (it.harga_master || 0));
                    const explicitTotal = it.total_harga !== undefined && it.total_harga !== null ? Number(it.total_harga) : null;
                    const harga = (explicitTotal !== null && qtyBeli > 0 && Math.abs(qtyBeli * Math.round(rawHarga) - explicitTotal) >= 0.5)
                        ? explicitTotal / qtyBeli
                        : Math.round(rawHarga);
                    const expectedSubtotal = explicitTotal !== null ? Math.round(explicitTotal) : Math.round(qtyBeli * harga);
                    const supplierName = it.supplier?.nama_usaha || po.supplier?.nama_usaha || it.vendor || po.vendor || 'CV. Citra Lestari Abadi';
                    const satuan = it.satuan || 'kg';
                    const ket = resolveItemKeterangan(it);

                    const r = sheet.addRow([
                        i + 1,
                        it.nama || '',
                        supplierName,
                        qtyBeli,
                        satuan,
                        harga,
                        { formula: `ROUND(D${rNum}*F${rNum}, 0)`, result: expectedSubtotal },
                        ket
                    ]);

                    r.height = 19;
                    r.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    r.getCell(2).alignment = { horizontal: 'left', vertical: 'middle' };
                    r.getCell(3).alignment = { horizontal: 'left', vertical: 'middle' };
                    r.getCell(4).alignment = { horizontal: 'right', vertical: 'middle' };
                    const isQtyInt = Math.abs(qtyBeli - Math.round(qtyBeli)) < 0.001;
                    r.getCell(4).numFmt = isQtyInt ? '#,##0' : '#,##0.##';
                    r.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
                    r.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
                    r.getCell(6).numFmt = accountingNumFmt;
                    r.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
                    r.getCell(7).numFmt = accountingNumFmt;
                    r.getCell(8).alignment = { horizontal: 'left', vertical: 'middle', wrapText: true };
                    for (let c = 1; c <= 8; c++) {
                        r.getCell(c).border = borderThinBlack;
                        r.getCell(c).font = { name: 'Arial', size: 9 };
                    }
                }
            }
            const bbEndRow = bbItems.length > 0 ? (bbStartRow + bbItems.length - 1) : bbStartRow;

            // Subtotal Bahan Baku (BB) Row
            const rSubBB = sheet.addRow(['Subtotal Bahan Baku (BB)', '', '', '', '', 'Rp', { formula: `SUM(G${bbStartRow}:G${bbEndRow})` }, '']);
            const subBbN = rSubBB.number;
            sheet.mergeCells(`A${subBbN}:E${subBbN}`);
            rSubBB.height = 20;
            rSubBB.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSubBB.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rSubBB.getCell(6).font = { name: 'Arial', size: 9.5, bold: true };
            rSubBB.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            rSubBB.getCell(7).font = { name: 'Arial', size: 9.5, bold: true };
            rSubBB.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
            rSubBB.getCell(7).numFmt = '#,##0;(#,##0);"-"';
            for (let c = 1; c <= 8; c++) rSubBB.getCell(c).border = borderThinBlack;

            // --- SECTION 2: BARANG OPERASIONAL (OPS) ---
            const rSecOPS = sheet.addRow(['II. REKAPITULASI KEBUTUHAN BARANG OPERASIONAL (OPS)', '', '', '', '', '', '', '']);
            const secOpsN = rSecOPS.number;
            sheet.mergeCells(`A${secOpsN}:H${secOpsN}`);
            rSecOPS.height = 20;
            rSecOPS.getCell(1).font = { name: 'Arial', size: 9.5, bold: true, color: { argb: 'FF5925DC' } };
            rSecOPS.getCell(1).alignment = { horizontal: 'left', vertical: 'middle' };
            rSecOPS.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF3F0FF' } };
            for (let c = 1; c <= 8; c++) rSecOPS.getCell(c).border = borderThinBlack;

            const opsStartRow = sheet.rowCount + 1;
            if (opsItems.length === 0) {
                const rEmptyOPS = sheet.addRow(['-', 'Tidak ada pengadaan barang operasional', '-', 0, '-', 0, 0, '-']);
                rEmptyOPS.height = 19;
                for (let c = 1; c <= 8; c++) {
                    rEmptyOPS.getCell(c).border = borderThinBlack;
                    rEmptyOPS.getCell(c).font = { name: 'Arial', size: 9 };
                }
                rEmptyOPS.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            } else {
                for (let i = 0; i < opsItems.length; i++) {
                    const it = opsItems[i];
                    const rNum = opsStartRow + i;

                    const gross = Number(it.gross_kg) || 0;
                    const stok = Number(it.stok_digunakan_kg || 0);
                    const qtyBeli = it.qty_beli_po_kg !== undefined && it.qty_beli_po_kg !== null
                        ? Number(it.qty_beli_po_kg)
                        : Math.max(0, gross - stok);
                    const harga = Math.round(Number(it.harga_aktual !== undefined && it.harga_aktual !== null ? it.harga_aktual : (it.harga_master || 0)));
                    const supplierName = it.supplier?.nama_usaha || po.supplier?.nama_usaha || it.vendor || po.vendor || 'CV. Citra Lestari Abadi';
                    const satuan = it.satuan || 'Pcs';
                    const ket = resolveItemKeterangan(it);

                    const r = sheet.addRow([
                        i + 1,
                        it.nama || '',
                        supplierName,
                        qtyBeli,
                        satuan,
                        harga,
                        { formula: `ROUND(D${rNum}*F${rNum}, 0)`, result: Math.round(qtyBeli * harga) },
                        ket
                    ]);

                    r.height = 19;
                    r.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
                    r.getCell(2).alignment = { horizontal: 'left', vertical: 'middle' };
                    r.getCell(3).alignment = { horizontal: 'left', vertical: 'middle' };
                    r.getCell(4).alignment = { horizontal: 'right', vertical: 'middle' };
                    const isQtyInt = Math.abs(qtyBeli - Math.round(qtyBeli)) < 0.001;
                    r.getCell(4).numFmt = isQtyInt ? '#,##0' : '#,##0.##';
                    r.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
                    r.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
                    r.getCell(6).numFmt = accountingNumFmt;
                    r.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
                    r.getCell(7).numFmt = accountingNumFmt;
                    r.getCell(8).alignment = { horizontal: 'left', vertical: 'middle', wrapText: true };
                    for (let c = 1; c <= 8; c++) {
                        r.getCell(c).border = borderThinBlack;
                        r.getCell(c).font = { name: 'Arial', size: 9 };
                    }
                }
            }
            const opsEndRow = opsItems.length > 0 ? (opsStartRow + opsItems.length - 1) : opsStartRow;

            // Subtotal OPS Row
            const rSubOPS = sheet.addRow(['Subtotal Barang Operasional (OPS)', '', '', '', '', 'Rp', { formula: `SUM(G${opsStartRow}:G${opsEndRow})` }, '']);
            const subOpsN = rSubOPS.number;
            sheet.mergeCells(`A${subOpsN}:E${subOpsN}`);
            rSubOPS.height = 20;
            rSubOPS.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSubOPS.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rSubOPS.getCell(6).font = { name: 'Arial', size: 9.5, bold: true };
            rSubOPS.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            rSubOPS.getCell(7).font = { name: 'Arial', size: 9.5, bold: true };
            rSubOPS.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
            rSubOPS.getCell(7).numFmt = '#,##0;(#,##0);"-"';
            for (let c = 1; c <= 8; c++) rSubOPS.getCell(c).border = borderThinBlack;

            // --- REKAPITULASI AKHIR TOTAL PENGELUARAN ---
            // 1. Total Pengeluaran (BB + OPS)
            const rTot = sheet.addRow(['Total Pengeluaran (BB + OPS)', '', '', '', '', 'Rp', { formula: `G${subBbN}+G${subOpsN}` }, '']);
            const totN = rTot.number;
            sheet.mergeCells(`A${totN}:E${totN}`);
            rTot.height = 22;
            rTot.getCell(1).font = { name: 'Arial', size: 10, bold: true };
            rTot.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rTot.getCell(6).font = { name: 'Arial', size: 10, bold: true };
            rTot.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            rTot.getCell(7).font = { name: 'Arial', size: 10, bold: true };
            rTot.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
            rTot.getCell(7).numFmt = '#,##0;(#,##0);"-"';
            for (let c = 1; c <= 8; c++) rTot.getCell(c).border = borderThinBlack;

            // 2. Pagu Anggaran
            const rPagu = sheet.addRow(['Pagu Anggaran', '', '', '', '', 'Rp', paguNominal, '']);
            const paguN = rPagu.number;
            sheet.mergeCells(`A${paguN}:E${paguN}`);
            rPagu.height = 20;
            rPagu.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rPagu.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rPagu.getCell(6).font = { name: 'Arial', size: 9.5, bold: true };
            rPagu.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            rPagu.getCell(7).font = { name: 'Arial', size: 9.5, bold: true };
            rPagu.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
            rPagu.getCell(7).numFmt = '#,##0;(#,##0);"-"';
            for (let c = 1; c <= 8; c++) rPagu.getCell(c).border = borderThinBlack;

            // 3. Sisa Anggaran
            const rSisa = sheet.addRow(['Sisa Anggaran', '', '', '', '', 'Rp', { formula: `G${paguN}-G${totN}` }, '']);
            const sisaN = rSisa.number;
            sheet.mergeCells(`A${sisaN}:E${sisaN}`);
            rSisa.height = 20;
            rSisa.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSisa.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
            rSisa.getCell(6).font = { name: 'Arial', size: 9.5, bold: true };
            rSisa.getCell(6).alignment = { horizontal: 'center', vertical: 'middle' };
            rSisa.getCell(7).font = { name: 'Arial', size: 9.5, bold: true };
            rSisa.getCell(7).alignment = { horizontal: 'right', vertical: 'middle' };
            rSisa.getCell(7).numFmt = '#,##0;(#,##0);"-"';
            for (let c = 1; c <= 8; c++) rSisa.getCell(c).border = borderThinBlack;

            sheet.addRow([]); // Gap row
            sheet.getRow(sheet.rowCount).height = 14;

            // Tanggal Lokasi SPPG
            const rDate = sheet.addRow([`${kotaPo}, ${orderDateFormatted}`, '', '', '']);
            const dateN = rDate.number;
            sheet.mergeCells(`A${dateN}:D${dateN}`);
            rDate.getCell(1).font = { name: 'Arial', size: 9.5 };
            rDate.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rDate.height = 18;

            sheet.addRow([]); // Gap row
            sheet.getRow(sheet.rowCount).height = 10;

            // Tanda Tangan Baris 1: Pengawas Keuangan SPPG & PIC Yayasan
            const rSig1 = sheet.addRow([`Pengawas Keuangan ${unitNamaPo}`, '', '', '', yayasanNamaPo !== '-' ? `PIC ${yayasanNamaPo}` : 'PIC Yayasan', '', '', '']);
            const sig1N = rSig1.number;
            sheet.mergeCells(`A${sig1N}:D${sig1N}`);
            sheet.mergeCells(`E${sig1N}:H${sig1N}`);
            rSig1.getCell(1).font = { name: 'Arial', size: 9.5 };
            rSig1.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig1.getCell(5).font = { name: 'Arial', size: 9.5 };
            rSig1.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig1.height = 20;

            // Space TTD (diperluas)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // Nama Penandatangan Baris 1
            const rSig2 = sheet.addRow([keuNamaPo, '', '', '', picYayasanPo, '', '', '']);
            const sig2N = rSig2.number;
            sheet.mergeCells(`A${sig2N}:D${sig2N}`);
            sheet.mergeCells(`E${sig2N}:H${sig2N}`);
            rSig2.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSig2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig2.getCell(5).font = { name: 'Arial', size: 9.5, bold: true };
            rSig2.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig2.height = 18;

            // Jarak antar orang (atas <-> bawah)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // Baris Jabatan 2: Kepala SPPG
            const rSig3 = sheet.addRow([`Kepala ${unitNamaPo}`, '', '', '', '', '', '', '']);
            const sig3N = rSig3.number;
            sheet.mergeCells(`A${sig3N}:H${sig3N}`);
            rSig3.getCell(1).font = { name: 'Arial', size: 9.5 };
            rSig3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig3.height = 20;

            // Space TTD (diperluas)
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;
            sheet.addRow([]);
            sheet.getRow(sheet.rowCount).height = 16;

            // Nama Penandatangan Baris 2: Kepala SPPG
            const rSig4 = sheet.addRow([kepalaNamaPo, '', '', '', '', '', '', '']);
            const sig4N = rSig4.number;
            sheet.mergeCells(`A${sig4N}:H${sig4N}`);
            rSig4.getCell(1).font = { name: 'Arial', size: 9.5, bold: true };
            rSig4.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            rSig4.height = 18;
        }

        if (options.singleOnly) {
            // Khusus download per baris: hanya buat 1 sheet Nota Pesanan resmi untuk transaksi/supplier tersebut
            const isOps = po.kategori && String(po.kategori).toLowerCase().includes('operasional');
            const classification = isOps ? 'OPS' : 'BB';
            const grpList = isOps
                ? (opsSupplierGroups.length > 0 ? opsSupplierGroups : bbSupplierGroups)
                : (bbSupplierGroups.length > 0 ? bbSupplierGroups : opsSupplierGroups);
            const targetGrp = grpList[0] || {
                supplier: po.supplier || { namaUsaha: po.vendor || 'Supplier' },
                items: po.items || []
            };
            const ROMAN_M = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
            const poRoman = ROMAN_M[pesananDateObj.getMonth()] || 'I';
            const poYear = pesananDateObj.getFullYear();
            const poNumber = options.poNumber || po.nomor_transaksi || po.nomor_po || `001/PO-${classification}/${poRoman}/${poYear}`;
            buildSupplierSheet({
                classification,
                poNumber,
                supplier: targetGrp.supplier,
                items: targetGrp.items,
            });
        } else {
            // 4. Generate Rekap Sheets (Rekap BB, Rekap OPS, dan Rekap Akhir)
            buildRekapSheet('BB');
            buildRekapSheet('OPS');
            buildRekapAkhirSheet();

            const ROMAN_M = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
            const poRoman = ROMAN_M[pesananDateObj.getMonth()] || 'I';
            const poYear = pesananDateObj.getFullYear();

            // 5. Generate Supplier Sheets untuk Bahan Baku (BB)
            if (bbSupplierGroups.length > 0) {
                bbSupplierGroups.forEach((grp, idx) => {
                    const seqStr = String(idx + 1).padStart(3, '0');
                    const poNumber = `${seqStr}/PO-BB/${poRoman}/${poYear}`;
                    buildSupplierSheet({
                        classification: 'BB',
                        poNumber,
                        supplier: grp.supplier,
                        items: grp.items,
                    });
                });
            } else {
                const poNumber = `001/PO-BB/${poRoman}/${poYear}`;
                buildSupplierSheet({
                    classification: 'BB',
                    poNumber,
                    supplier: {
                        namaUsaha: po.supplier?.nama_usaha || po.vendor || '-',
                        namaPemilik: po.supplier?.namaPemilik || po.supplier?.nama_sesuai_nib || po.supplier?.nama_pemilik || po.supplier?.nama_pemilik_rekening || '-',
                        alamat: po.supplier?.alamat_lengkap || '-',
                    },
                    items: [],
                });
            }

            // 6. Generate Supplier Sheets untuk Operasional (OPS)
            if (opsSupplierGroups.length > 0) {
                opsSupplierGroups.forEach((grp, idx) => {
                    const seqStr = String(idx + 1).padStart(3, '0');
                    const poNumber = `${seqStr}/PO-OPS/${poRoman}/${poYear}`;
                    buildSupplierSheet({
                        classification: 'OPS',
                        poNumber,
                        supplier: grp.supplier,
                        items: grp.items,
                    });
                });
            }
        }

        // 7. Write to Buffer & Trigger Download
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

    } catch (err) {
        console.error('Error exporting multi-sheet PO Excel:', err);
        alert('Terjadi kesalahan saat mengekspor laporan Excel PO: ' + err.message);
    }
}

export async function exportPoPdfDirect(po, options = {}) {
    if (!po) return false;
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Nota PO PDF");
    if (!confirmed) return false;

    const { default: jsPDF } = await import('jspdf');
    const { default: autoTable } = await import('jspdf-autotable');
    const { downscaleLogoForPdf, formatSppgTitleCase } = await import('./keuanganBuktiConfig');

    const activeKop = getActiveKopConfig(options.kopConfig || options.unitSppg || po?.unit_sppg || null);
    const rawUnitNama = options.unitSppg?.nama || options.unitSppg?.nama_sppg || activeKop?.nama_instansi_1 || 'SPPG';
    const unitNama = formatSppgTitleCase(rawUnitNama);
    const unitId = options.unitSppg?.id_sppg || activeKop?.id_sppg || '-';
    const yayasanNama = options.unitSppg?.nama_yayasan || activeKop?.nama_instansi_2 || '-';
    const kota = options.unitSppg?.kecamatan || options.unitSppg?.kabupaten || activeKop?.kecamatan || activeKop?.kabupaten || 'Lokasi Unit SPPG';
    const pejabat = options.pejabatSppg || {};
    const keuNama = pejabat?.pengawas_keuangan || options.unitSppg?.nama_pengawas_keuangan || '( .................................... )';
    const kepalaNama = pejabat?.kepala_sppg || options.unitSppg?.nama_kepala_sppg || '( .................................... )';
    const picMitra = options.unitSppg?.mitra_nama_pimpinan || pejabat?.pic_yayasan || '( .................................... )';

    const DAYS_INDO = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const MONTHS_INDO = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const ROMAN_M = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    function parseLocalDate(val) {
        if (!val) return new Date();
        if (val instanceof Date) return new Date(val.getTime());
        const parts = String(val).substring(0, 10).split('-');
        if (parts.length === 3) {
            return new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10), 12, 0, 0);
        }
        const d = new Date(val);
        return isNaN(d.getTime()) ? new Date() : d;
    }

    function formatIndoFull(dateObj) {
        return `${DAYS_INDO[dateObj.getDay()]}, ${String(dateObj.getDate()).padStart(2, '0')} ${MONTHS_INDO[dateObj.getMonth()]} ${dateObj.getFullYear()}`;
    }

    const rawPesananDate = options.tanggalPesanan || po.tanggal_pesanan || po.tanggal || po.created_at;
    const pesananDateObj = parseLocalDate(rawPesananDate);
    const orderDateObj = new Date(pesananDateObj);
    orderDateObj.setDate(orderDateObj.getDate() - 1);
    const kirimDateObj = new Date(pesananDateObj);
    kirimDateObj.setDate(kirimDateObj.getDate() + 1);
    const orderDateFormatted = formatIndoFull(orderDateObj);
    const kirimDateFormatted = formatIndoFull(kirimDateObj);
    const poRoman = ROMAN_M[pesananDateObj.getMonth()] || 'I';
    const poYear = pesananDateObj.getFullYear();

    const rawItems = Array.isArray(po.items) ? po.items : [];
    const bbItems = rawItems.filter(it => !it.jenis_transaksi || String(it.jenis_transaksi).toLowerCase().includes('bahan'));
    const opsItems = rawItems.filter(it => it.jenis_transaksi && String(it.jenis_transaksi).toLowerCase().includes('operasional'));

    function groupItemsBySupplier(items) {
        const groups = new Map();
        for (const it of items) {
            const sup = it.supplier || po.supplier || {};
            const supId = sup.id || null;
            const namaUsaha = sup.nama_usaha || it.vendor || po.vendor || '-';
            const namaPemilik = sup.namaPemilik || sup.nama_sesuai_nib || sup.nama_pemilik || sup.nama_pemilik_rekening || '-';
            const alamat = sup.alamat_lengkap || sup.alamat || '-';
            const key = supId ? `id_${supId}` : `name_${namaUsaha}`;
            if (!groups.has(key)) {
                groups.set(key, { supplier: { id: supId, namaUsaha, namaPemilik, alamat }, items: [] });
            }
            groups.get(key).items.push(it);
        }
        return Array.from(groups.values());
    }

    function calcItemValues(it) {
        const gross = Number(it.gross_kg) || 0;
        const stok = Number(it.stok_digunakan_kg || 0);
        const qtyBeli = it.qty_beli_po_kg !== undefined && it.qty_beli_po_kg !== null ? Number(it.qty_beli_po_kg) : Math.max(0, gross - stok);
        const rawHarga = Number(it.harga_aktual !== undefined && it.harga_aktual !== null ? it.harga_aktual : (it.harga_master || 0));
        const explicitTotal = it.total_harga !== undefined && it.total_harga !== null ? Number(it.total_harga) : null;
        const subtotal = explicitTotal !== null ? Math.round(explicitTotal) : Math.round(qtyBeli * rawHarga);
        const hargaDisplay = qtyBeli > 0 ? Math.round(subtotal / qtyBeli) : Math.round(rawHarga);
        return { qtyBeli, hargaDisplay, subtotal, satuan: it.satuan || 'Kg' };
    }

    const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4', compress: true });
    const kopLogos = await resolveKopLogosForExport(activeKop, 'Nota PO PDF');
    const logoKiri = kopLogos.kiri?.dataUrl ? await downscaleLogoForPdf(kopLogos.kiri.dataUrl, 120) : null;
    const logoKanan = kopLogos.kanan?.dataUrl ? await downscaleLogoForPdf(kopLogos.kanan.dataUrl, 120) : null;

    let isFirstPage = true;
    function startPageWithKop() {
        if (!isFirstPage) doc.addPage();
        isFirstPage = false;

        if (logoKiri) doc.addImage(logoKiri, 'JPEG', 16, 12, 16, 16, 'kop_kiri', 'FAST');
        if (logoKanan) doc.addImage(logoKanan, 'JPEG', 178, 12, 16, 16, 'kop_kanan', 'FAST');

        doc.setFont('times', 'bold');
        doc.setFontSize(11.5);
        doc.text((activeKop?.nama_instansi_1 || rawUnitNama).toUpperCase(), 105, 17, { align: 'center' });
        if (activeKop?.nama_instansi_2 || yayasanNama !== '-') {
            doc.setFontSize(10);
            doc.text(String(activeKop?.nama_instansi_2 || yayasanNama).toUpperCase(), 105, 22, { align: 'center' });
        }
        doc.setFont('times', 'normal');
        doc.setFontSize(8.5);
        if (activeKop?.alamat_lengkap) doc.text(activeKop.alamat_lengkap, 105, 26.5, { align: 'center' });
        if (activeKop?.email) doc.text(`E-mail: ${activeKop.email}`, 105, 30.5, { align: 'center' });

        doc.setLineWidth(0.6);
        doc.line(16, 33.5, 194, 33.5);
        doc.setLineWidth(0.2);
        doc.line(16, 34.5, 194, 34.5);
    }

    function drawStandard3Sig(startY) {
        let y = startY + 12;
        if (y > 200) {
            doc.addPage();
            y = 24;
        }
        doc.setFont('times', 'normal');
        doc.setFontSize(9.5);
        doc.text(`${kota}, ${orderDateFormatted}`, 58, y, { align: 'center' });
        y += 6;
        doc.text(`Pengawas Keuangan`, 58, y, { align: 'center' });
        doc.text(unitNama, 58, y + 4.5, { align: 'center' });
        doc.text(yayasanNama !== '-' ? `PIC ${yayasanNama}` : 'PIC Yayasan', 152, y, { align: 'center' });

        doc.setFont('times', 'bold');
        doc.text(keuNama, 58, y + 28, { align: 'center' });
        doc.text(picMitra, 152, y + 28, { align: 'center' });

        doc.setFont('times', 'normal');
        doc.text(`Kepala ${unitNama}`, 105, y + 42, { align: 'center' });
        doc.setFont('times', 'bold');
        doc.text(kepalaNama, 105, y + 68, { align: 'center' });
    }

    function renderRekapPage(classification) {
        startPageWithKop();
        const isBB = classification === 'BB';
        const currentItems = isBB ? bbItems : opsItems;
        const docTitle = isBB ? 'REKAP NOTA PESANAN BAHAN BAKU' : 'REKAP NOTA PESANAN BARANG OPERASIONAL';

        doc.setFont('times', 'bold');
        doc.setFontSize(11);
        doc.text(docTitle, 105, 42, { align: 'center' });

        const porsiPk = Number(po.porsi_pk || 0);
        const porsiPb = Number(po.porsi_pb || 0);
        const totalPorsi = Number(po.total_porsi || (porsiPk + porsiPb) || 0);
        const paguNominal = isBB
            ? (Math.round((porsiPk * Number(po.cost_pk || 8000)) + (porsiPb * Number(po.cost_pb || 10000))) || Math.round(Number(po.total_nominal || 0)))
            : 0;

        doc.setFont('times', 'normal');
        doc.setFontSize(8.5);
        const leftMeta = [
            ['Nama SPPG', unitNama],
            ['ID SPPG', unitId],
            ['Nama Yayasan', yayasanNama],
            ['Hari/Tanggal Order', orderDateFormatted],
            ['Hari/Tanggal Kirim', kirimDateFormatted],
        ];
        leftMeta.forEach(([lbl, val], idx) => {
            const y = 49 + idx * 4.5;
            doc.text(lbl, 16, y);
            doc.text(`: ${val}`, 48, y);
        });

        autoTable(doc, {
            startY: 46,
            margin: { left: 128, right: 16 },
            tableWidth: 66,
            body: [
                ['Jumlah Porsi Kecil', porsiPk.toLocaleString('id-ID')],
                ['Jumlah Porsi Besar', porsiPb.toLocaleString('id-ID')],
                ['Total Porsi', totalPorsi.toLocaleString('id-ID')],
                ['Pagu Anggaran', `Rp ${paguNominal.toLocaleString('id-ID')}`],
                ['Catatan', po.catatan_rancang_menu && po.catatan_rancang_menu !== '-' ? po.catatan_rancang_menu : '-'],
            ],
            styles: { font: 'times', fontSize: 7.5, cellPadding: 1.2, lineColor: [0, 0, 0], lineWidth: 0.2 },
            columnStyles: { 0: { cellWidth: 34 }, 1: { halign: 'right', cellWidth: 32 } },
            theme: 'grid',
        });

        let totalBelanja = 0;
        const bodyRows = currentItems.length > 0
            ? currentItems.map((it, idx) => {
                const { qtyBeli, hargaDisplay, subtotal, satuan } = calcItemValues(it);
                totalBelanja += subtotal;
                const supName = it.supplier?.nama_usaha || it.vendor || '-';
                return [
                    idx + 1,
                    it.nama || it.nama_bahan || '-',
                    supName,
                    qtyBeli.toLocaleString('id-ID'),
                    satuan,
                    `Rp ${hargaDisplay.toLocaleString('id-ID')}`,
                    `Rp ${subtotal.toLocaleString('id-ID')}`,
                    it.keterangan || '-',
                ];
            })
            : [['-', 'Tidak ada data transaksi', '-', '0', '-', 'Rp 0', 'Rp 0', '-']];

        autoTable(doc, {
            startY: 74,
            head: [
                [
                    { content: 'No', rowSpan: 2 },
                    { content: 'Uraian Pesanan', rowSpan: 2 },
                    { content: 'Nama Supplier', rowSpan: 2 },
                    { content: 'Kuantitas', colSpan: 2 },
                    { content: 'Harga', rowSpan: 2 },
                    { content: 'Jumlah', rowSpan: 2 },
                    { content: 'Keterangan', rowSpan: 2 },
                ],
                ['Jml', 'Satuan'],
            ],
            body: bodyRows,
            foot: [[{ content: 'Subtotal Belanja', colSpan: 5, styles: { halign: 'right' } }, 'Rp', `Rp ${totalBelanja.toLocaleString('id-ID')}`, '']],
            styles: { font: 'times', fontSize: 8, cellPadding: 1.8, lineColor: [0, 0, 0], lineWidth: 0.2 },
            headStyles: { fillColor: [217, 217, 217], textColor: 0, fontStyle: 'bold', halign: 'center', valign: 'middle' },
            footStyles: { fillColor: [255, 255, 255], textColor: 0, fontStyle: 'bold' },
            columnStyles: {
                0: { halign: 'center', cellWidth: 9 },
                3: { halign: 'right', cellWidth: 14 },
                4: { halign: 'center', cellWidth: 14 },
                5: { halign: 'right', cellWidth: 23 },
                6: { halign: 'right', cellWidth: 25 },
            },
            margin: { left: 16, right: 16 },
            theme: 'grid',
        });

        drawStandard3Sig(doc.lastAutoTable?.finalY || 110);
    }

    function renderSupplierPage({ classification, poNumber, supplier, items }) {
        startPageWithKop();
        const isBB = classification === 'BB';
        const docTitle = isBB ? 'NOTA PESANAN BAHAN BAKU' : 'NOTA PESANAN BARANG OPERASIONAL';

        doc.setFont('times', 'bold');
        doc.setFontSize(11);
        doc.text(docTitle, 105, 42, { align: 'center' });
        doc.setFontSize(9.5);
        doc.text(`No. ${poNumber}`, 105, 47, { align: 'center' });

        doc.setFont('times', 'normal');
        doc.setFontSize(8.5);
        const meta = [
            ['Nama SPPG', unitNama],
            ['ID SPPG', unitId],
            ['Nama Yayasan', yayasanNama],
            ['Kepada Supplier', supplier.namaUsaha || '-'],
            ['Nama Pemilik Supplier', supplier.namaPemilik || '-'],
            ['Alamat Usaha Supplier', supplier.alamat || '-'],
            ['Hari/Tanggal Order', orderDateFormatted],
            ['Hari/Tanggal Kirim', kirimDateFormatted],
        ];
        meta.forEach(([lbl, val], idx) => {
            const y = 54 + idx * 4.5;
            doc.text(lbl, 16, y);
            doc.text(`: ${val}`, 54, y);
        });

        let totalBelanja = 0;
        const bodyRows = items.length > 0
            ? items.map((it, idx) => {
                const { qtyBeli, hargaDisplay, subtotal, satuan } = calcItemValues(it);
                totalBelanja += subtotal;
                return [
                    idx + 1,
                    it.nama || it.nama_bahan || '-',
                    qtyBeli.toLocaleString('id-ID'),
                    satuan,
                    `Rp ${hargaDisplay.toLocaleString('id-ID')}`,
                    `Rp ${subtotal.toLocaleString('id-ID')}`,
                    it.keterangan || '-',
                ];
            })
            : [['-', 'Tidak ada data transaksi', '0', '-', 'Rp 0', 'Rp 0', '-']];

        autoTable(doc, {
            startY: 92,
            head: [
                [
                    { content: 'No', rowSpan: 2 },
                    { content: 'Uraian Pesanan', rowSpan: 2 },
                    { content: 'Kuantitas', colSpan: 2 },
                    { content: 'Harga', rowSpan: 2 },
                    { content: 'Jumlah', rowSpan: 2 },
                    { content: 'Keterangan', rowSpan: 2 },
                ],
                ['Jml', 'Satuan'],
            ],
            body: bodyRows,
            foot: [[{ content: 'Subtotal Belanja', colSpan: 4, styles: { halign: 'right' } }, 'Rp', `Rp ${totalBelanja.toLocaleString('id-ID')}`, '']],
            styles: { font: 'times', fontSize: 8.5, cellPadding: 2, lineColor: [0, 0, 0], lineWidth: 0.2 },
            headStyles: { fillColor: [217, 217, 217], textColor: 0, fontStyle: 'bold', halign: 'center', valign: 'middle' },
            footStyles: { fillColor: [255, 255, 255], textColor: 0, fontStyle: 'bold' },
            columnStyles: {
                0: { halign: 'center', cellWidth: 10 },
                2: { halign: 'right', cellWidth: 16 },
                3: { halign: 'center', cellWidth: 16 },
                4: { halign: 'right', cellWidth: 26 },
                5: { halign: 'right', cellWidth: 28 },
            },
            margin: { left: 16, right: 16 },
            theme: 'grid',
        });

        let sigY = (doc.lastAutoTable?.finalY || 120) + 12;
        if (sigY > 200) {
            doc.addPage();
            sigY = 24;
        }
        doc.setFont('times', 'normal');
        doc.setFontSize(9.5);
        doc.text(`${kota}, ${orderDateFormatted}`, 58, sigY, { align: 'center' });
        sigY += 6;
        doc.text(`Supplier ${supplier.namaUsaha || '-'}`, 58, sigY, { align: 'center' });
        doc.text('Pengawas Keuangan', 152, sigY, { align: 'center' });
        doc.text(unitNama, 152, sigY + 4.5, { align: 'center' });

        doc.setFont('times', 'bold');
        doc.text(supplier.namaPemilik || '-', 58, sigY + 28, { align: 'center' });
        doc.text(keuNama, 152, sigY + 28, { align: 'center' });

        doc.setFont('times', 'normal');
        doc.text(`Kepala ${unitNama}`, 58, sigY + 42, { align: 'center' });
        doc.text(yayasanNama !== '-' ? `PIC ${yayasanNama}` : 'PIC Yayasan', 152, sigY + 42, { align: 'center' });

        doc.setFont('times', 'bold');
        doc.text(kepalaNama, 58, sigY + 68, { align: 'center' });
        doc.text(picMitra, 152, sigY + 68, { align: 'center' });
    }

    function renderRekapAkhirPage() {
        startPageWithKop();
        doc.setFont('times', 'bold');
        doc.setFontSize(11);
        doc.text('REKAPITULASI AKHIR NOTA PESANAN (BB & OPERASIONAL)', 105, 42, { align: 'center' });

        let totalBB = 0;
        const bbRows = bbItems.length > 0
            ? bbItems.map((it, idx) => {
                const { qtyBeli, hargaDisplay, subtotal, satuan } = calcItemValues(it);
                totalBB += subtotal;
                return [idx + 1, it.nama || '-', it.supplier?.nama_usaha || it.vendor || '-', qtyBeli.toLocaleString('id-ID'), satuan, `Rp ${hargaDisplay.toLocaleString('id-ID')}`, `Rp ${subtotal.toLocaleString('id-ID')}`, it.keterangan || '-'];
            })
            : [['-', 'Tidak ada data Bahan Baku', '-', '0', '-', 'Rp 0', 'Rp 0', '-']];

        autoTable(doc, {
            startY: 48,
            head: [[{ content: '1. RINCIAN BELANJA BAHAN BAKU (BB)', colSpan: 8, styles: { halign: 'left' } }], ['No', 'Uraian Pesanan', 'Nama Supplier', 'Jml', 'Satuan', 'Harga', 'Jumlah', 'Keterangan']],
            body: bbRows,
            foot: [[{ content: 'Subtotal Bahan Baku (BB)', colSpan: 5, styles: { halign: 'right' } }, 'Rp', `Rp ${totalBB.toLocaleString('id-ID')}`, '']],
            styles: { font: 'times', fontSize: 7.5, cellPadding: 1.5, lineColor: [0, 0, 0], lineWidth: 0.2 },
            headStyles: { fillColor: [217, 217, 217], textColor: 0, fontStyle: 'bold' },
            footStyles: { fillColor: [255, 255, 255], textColor: 0, fontStyle: 'bold' },
            margin: { left: 16, right: 16 },
            theme: 'grid',
        });

        let totalOPS = 0;
        const opsRows = opsItems.length > 0
            ? opsItems.map((it, idx) => {
                const { qtyBeli, hargaDisplay, subtotal, satuan } = calcItemValues(it);
                totalOPS += subtotal;
                return [idx + 1, it.nama || '-', it.supplier?.nama_usaha || it.vendor || '-', qtyBeli.toLocaleString('id-ID'), satuan, `Rp ${hargaDisplay.toLocaleString('id-ID')}`, `Rp ${subtotal.toLocaleString('id-ID')}`, it.keterangan || '-'];
            })
            : [['-', 'Tidak ada data Operasional', '-', '0', '-', 'Rp 0', 'Rp 0', '-']];

        autoTable(doc, {
            startY: (doc.lastAutoTable?.finalY || 90) + 6,
            head: [[{ content: '2. RINCIAN BELANJA BARANG OPERASIONAL (OPS)', colSpan: 8, styles: { halign: 'left' } }], ['No', 'Uraian Pesanan', 'Nama Supplier', 'Jml', 'Satuan', 'Harga', 'Jumlah', 'Keterangan']],
            body: opsRows,
            foot: [[{ content: 'Subtotal Operasional (OPS)', colSpan: 5, styles: { halign: 'right' } }, 'Rp', `Rp ${totalOPS.toLocaleString('id-ID')}`, '']],
            styles: { font: 'times', fontSize: 7.5, cellPadding: 1.5, lineColor: [0, 0, 0], lineWidth: 0.2 },
            headStyles: { fillColor: [217, 217, 217], textColor: 0, fontStyle: 'bold' },
            footStyles: { fillColor: [255, 255, 255], textColor: 0, fontStyle: 'bold' },
            margin: { left: 16, right: 16 },
            theme: 'grid',
        });

        const totalAll = totalBB + totalOPS;
        const pagu = Math.round(Number(po.total_nominal || totalAll));
        const sisa = pagu - totalAll;
        autoTable(doc, {
            startY: (doc.lastAutoTable?.finalY || 130) + 4,
            body: [
                ['Total Pengeluaran (BB + OPS)', `Rp ${totalAll.toLocaleString('id-ID')}`],
                ['Pagu Anggaran', `Rp ${pagu.toLocaleString('id-ID')}`],
                ['Sisa Anggaran', `Rp ${sisa.toLocaleString('id-ID')}`],
            ],
            styles: { font: 'times', fontSize: 8.5, fontStyle: 'bold', cellPadding: 1.8, lineColor: [0, 0, 0], lineWidth: 0.2 },
            columnStyles: { 0: { halign: 'right', cellWidth: 130 }, 1: { halign: 'right', cellWidth: 48 } },
            margin: { left: 16, right: 16 },
            theme: 'grid',
        });

        drawStandard3Sig(doc.lastAutoTable?.finalY || 160);
    }

    const bbGroups = groupItemsBySupplier(bbItems);
    const opsGroups = groupItemsBySupplier(opsItems);

    if (options.singleOnly) {
        const isOps = po.kategori && String(po.kategori).toLowerCase().includes('operasional');
        const classification = isOps ? 'OPS' : 'BB';
        const grpList = isOps ? (opsGroups.length > 0 ? opsGroups : bbGroups) : (bbGroups.length > 0 ? bbGroups : opsGroups);
        const targetGrp = grpList[0] || { supplier: po.supplier || { namaUsaha: po.vendor || 'Supplier', namaPemilik: '-', alamat: '-' }, items: rawItems };
        const poNumber = options.poNumber || po.nomor_transaksi || po.nomor_po || `001/PO-${classification}/${poRoman}/${poYear}`;
        renderSupplierPage({ classification, poNumber, supplier: targetGrp.supplier, items: targetGrp.items });
    } else {
        renderRekapPage('BB');
        renderRekapPage('OPS');
        renderRekapAkhirPage();
        bbGroups.forEach((grp, idx) => {
            renderSupplierPage({
                classification: 'BB',
                poNumber: `${String(idx + 1).padStart(3, '0')}/PO-BB/${poRoman}/${poYear}`,
                supplier: grp.supplier,
                items: grp.items,
            });
        });
        opsGroups.forEach((grp, idx) => {
            renderSupplierPage({
                classification: 'OPS',
                poNumber: `${String(idx + 1).padStart(3, '0')}/PO-OPS/${poRoman}/${poYear}`,
                supplier: grp.supplier,
                items: grp.items,
            });
        });
    }

    const filename = options.filename || `Nota PO ${unitNama}.pdf`;
    doc.save(filename);
    return true;
}

export async function exportPoWord(po) {
    if (!po) return false;
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Purchase Order (PO Word)");
    if (!confirmed) return false;

    let totalNominal = 0;
    let totalGrossAll = 0;
    let totalStokAll = 0;
    let totalBeliAll = 0;

    const itemsRows = (po.items || []).map((it, idx) => {
        const gross = Number(it.gross_kg) || 0;
        const stok = Number(it.stok_digunakan_kg || 0);
        const qtyBeli = it.qty_beli_po_kg !== undefined && it.qty_beli_po_kg !== null
            ? Number(it.qty_beli_po_kg)
            : Math.max(0, gross - stok);
        const harga = Number(it.harga_aktual !== undefined && it.harga_aktual !== null ? it.harga_aktual : (it.harga_master || 0));
        const subtotal = Number(it.subtotal_aktual !== undefined && it.subtotal_aktual !== null ? it.subtotal_aktual : Math.round(qtyBeli * harga));

        totalGrossAll += gross;
        totalStokAll += stok;
        totalBeliAll += qtyBeli;
        totalNominal += subtotal;

        const supName = it.supplier?.nama_usaha || (it.supplier_id ? `Supplier #${it.supplier_id}` : (po.supplier?.nama_usaha || po.vendor || '-'));
        const trxType = it.jenis_transaksi || po.jenis_transaksi || 'Bahan Baku';

        return `
        <tr>
            <td style="text-align: center; border: 1px solid #94a3b8; padding: 5px;">${idx + 1}</td>
            <td style="border: 1px solid #94a3b8; padding: 5px; font-weight: bold;">${escapeHtml(it.nama || '-')}</td>
            <td style="border: 1px solid #94a3b8; padding: 5px;">${escapeHtml(it.kategori || '-')}</td>
            <td style="border: 1px solid #94a3b8; padding: 5px; font-weight: 600;">${escapeHtml(supName)}</td>
            <td style="text-align: center; border: 1px solid #94a3b8; padding: 5px;">${escapeHtml(trxType)}</td>
            <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px;">${gross.toFixed(2)} kg</td>
            <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px;">${stok.toFixed(2)} kg</td>
            <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px; font-weight: bold;">${qtyBeli.toFixed(2)} kg</td>
            <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px;">${escapeHtml(formatRupiahNum(harga))}</td>
            <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px; font-weight: bold;">${escapeHtml(formatRupiahNum(subtotal))}</td>
        </tr>
        `;
    }).join('');

    const itemSuppliers = (po.items || []).map(i => i.supplier?.nama_usaha).filter(Boolean);
    const uniqueSuppliersList = Array.from(new Set(itemSuppliers));
    const displayVendor = uniqueSuppliersList.length > 0
        ? uniqueSuppliersList.join(', ')
        : (po.supplier ? (po.supplier.nama_usaha + (po.supplier.jenis_supplier ? ' (' + po.supplier.jenis_supplier + ')' : '')) : (po.vendor && po.vendor !== 'Rekanan Pangan SPPG' ? po.vendor : '-'));

    const displayJenisTrx = (po.items || []).map(i => i.jenis_transaksi).filter(Boolean);
    const uniqueTrxList = Array.from(new Set(displayJenisTrx));
    const displayTrx = uniqueTrxList.length > 0 ? uniqueTrxList.join(', ') : (po.jenis_transaksi || '-');

    const template = `
        <html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:w='urn:schemas-microsoft-com:office:word' xmlns='http://www.w3.org/TR/REC-html40'>
        <head>
            <meta charset="utf-8">
            <title>Purchase Order ${escapeHtml(po.id)}</title>
            <style>
                body { font-family: 'Times New Roman', Times, serif; font-size: 11pt; line-height: 1.4; color: #000; }
                .kop-header { text-align: center; border-bottom: 3px double #000; padding-bottom: 12px; margin-bottom: 20px; }
                .kop-title { font-size: 14pt; font-weight: bold; text-transform: uppercase; margin: 0; }
                .kop-sub { font-size: 11pt; font-weight: bold; margin: 3px 0; }
                .kop-desc { font-size: 9pt; margin: 0; }
                table.data { width: 100%; border-collapse: collapse; margin-top: 10px; margin-bottom: 15px; }
                table.data th { background-color: #f1f5f9; border: 1px solid #94a3b8; padding: 6px; font-size: 9.5pt; text-align: center; }
                table.data td { font-size: 9.5pt; }
                .info-table td { padding: 3px 0; font-size: 10.5pt; }
                .ttd-box { margin-top: 35px; width: 100%; }
            </style>
        </head>
        <body>
            ${generateKopHtml(null, { isForWord: true })}
            <div style="text-align: center; margin-top: 10px; margin-bottom: 16px;">
                <p style="font-size: 13pt; font-weight: bold; margin: 0; text-transform: uppercase;">SURAT PESANAN PEMBELIAN BAHAN BAKU / PURCHASE ORDER (PO)</p>
                <p style="font-size: 10pt; color: #475569; margin: 2px 0 0 0;">Program Makan Bergizi Gratis (MBG)</p>
            </div>

            <table class="info-table" style="width: 100%;">
                <tr>
                    <td style="width: 180px; font-weight: bold;">Nomor Purchase Order</td>
                    <td style="width: 10px;">:</td>
                    <td><strong>${escapeHtml(po.id)}</strong></td>
                    <td style="width: 160px; font-weight: bold;">Tanggal Distribusi</td>
                    <td style="width: 10px;">:</td>
                    <td>${escapeHtml(formatTanggalIndoFull(po.tanggal))}</td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Referensi Work Order</td>
                    <td>:</td>
                    <td>${escapeHtml(po.wo_id)}</td>
                    <td style="font-weight: bold;">Vendor / Supplier</td>
                    <td>:</td>
                    <td><strong>${escapeHtml(displayVendor)}</strong></td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Menu MBG</td>
                    <td>:</td>
                    <td>${escapeHtml(po.menu)}</td>
                    <td style="font-weight: bold;">Jenis Transaksi</td>
                    <td>:</td>
                    <td><strong>${escapeHtml(displayTrx)}</strong></td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Sasaran Porsi</td>
                    <td>:</td>
                    <td>${Number(po.total_porsi || 0).toLocaleString('id-ID')} PM (${Number(po.porsi_pk || 0)} PK / ${Number(po.porsi_pb || 0)} PB)</td>
                    <td style="font-weight: bold;">Total Nilai PO</td>
                    <td>:</td>
                    <td><strong style="color: #047857; font-size: 11pt;">${escapeHtml(formatRupiahNum(po.total_nominal || totalNominal))}</strong></td>
                </tr>
                <tr>
                    <td style="font-weight: bold;">Status Pembayaran</td>
                    <td>:</td>
                    <td><strong>${escapeHtml(po.status_bayar || 'Belum Bayar')}</strong></td>
                    <td style="font-weight: bold;"></td>
                    <td></td>
                    <td></td>
                </tr>
            </table>

            <h4 style="margin-top: 20px; margin-bottom: 5px;">Rincian Item Pembelian Bahan Baku</h4>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 25px;">No</th>
                        <th>Nama Bahan Baku</th>
                        <th>Kategori</th>
                        <th>Supplier Rekanan</th>
                        <th>Transaksi</th>
                        <th>Resep Kotor</th>
                        <th>Dari Stok</th>
                        <th>Qty Beli PO</th>
                        <th>Harga Satuan</th>
                        <th>Subtotal PO</th>
                    </tr>
                </thead>
                <tbody>
                    ${itemsRows || '<tr><td colspan="10" style="text-align: center; padding: 8px;">Tidak ada bahan</td></tr>'}
                </tbody>
                <tfoot>
                    <tr style="font-weight: bold; background-color: #f1f5f9;">
                        <td colspan="5" style="text-align: right; border: 1px solid #94a3b8; padding: 5px;">TOTAL:</td>
                        <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px;">${totalGrossAll.toFixed(2)} kg</td>
                        <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px;">${totalStokAll.toFixed(2)} kg</td>
                        <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px;">${totalBeliAll.toFixed(2)} kg</td>
                        <td style="border: 1px solid #94a3b8; padding: 5px;"></td>
                        <td style="text-align: right; border: 1px solid #94a3b8; padding: 5px;">${formatRupiahNum(po.total_nominal || totalNominal)}</td>
                    </tr>
                </tfoot>
            </table>

            <table class="ttd-box" style="width: 100%;">
                <tr>
                    <td style="width: 50%; text-align: center;">
                        <p>Penyedia / Vendor:<br><strong>${escapeHtml(displayVendor !== '-' ? displayVendor : 'Rekanan Bahan Pangan')}</strong></p>
                        <br><br><br>
                        <p>( .................................................... )</p>
                    </td>
                    <td style="width: 50%; text-align: center;">
                        <p>Pemesan & Verifikator:<br><strong>Bagian Keuangan SPPG</strong></p>
                        <br><br><br>
                        <p>( .................................................... )</p>
                    </td>
                </tr>
            </table>
        </body>
        </html>
    `;

    const blob = new Blob(['\ufeff', template], { type: 'application/msword;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

export async function exportPoPdf(po) {
    if (!po) return false;
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Purchase Order (PO PDF)");
    if (!confirmed) return false;

    let totalNominal = 0;
    let totalGrossAll = 0;
    let totalStokAll = 0;
    let totalBeliAll = 0;

    const itemsRows = (po.items || []).map((it, idx) => {
        const gross = Number(it.gross_kg) || 0;
        const stok = Number(it.stok_digunakan_kg || 0);
        const qtyBeli = it.qty_beli_po_kg !== undefined && it.qty_beli_po_kg !== null
            ? Number(it.qty_beli_po_kg)
            : Math.max(0, gross - stok);
        const harga = Number(it.harga_aktual !== undefined && it.harga_aktual !== null ? it.harga_aktual : (it.harga_master || 0));
        const subtotal = Number(it.subtotal_aktual !== undefined && it.subtotal_aktual !== null ? it.subtotal_aktual : Math.round(qtyBeli * harga));

        totalGrossAll += gross;
        totalStokAll += stok;
        totalBeliAll += qtyBeli;
        totalNominal += subtotal;

        const supName = it.supplier?.nama_usaha || (it.supplier_id ? `Supplier #${it.supplier_id}` : (po.supplier?.nama_usaha || po.vendor || '-'));
        const trxType = it.jenis_transaksi || po.jenis_transaksi || 'Bahan Baku';

        return `
        <tr>
            <td style="text-align: center;">${idx + 1}</td>
            <td style="font-weight: 600;">${escapeHtml(it.nama || '-')}</td>
            <td>${escapeHtml(it.kategori || '-')}</td>
            <td style="font-weight: 600; color: #1e40af;">${escapeHtml(supName)}</td>
            <td style="text-align: center;">${escapeHtml(trxType)}</td>
            <td style="text-align: right;">${gross.toFixed(2)} kg</td>
            <td style="text-align: right; color: #1e40af;">${stok.toFixed(2)} kg</td>
            <td style="text-align: right; font-weight: bold; background-color: #ecfdf5;">${qtyBeli.toFixed(2)} kg</td>
            <td style="text-align: right;">${formatRupiahNum(harga)}</td>
            <td style="text-align: right; font-weight: bold;">${formatRupiahNum(subtotal)}</td>
        </tr>
        `;
    }).join('');

    const itemSuppliers = (po.items || []).map(i => i.supplier?.nama_usaha).filter(Boolean);
    const uniqueSuppliersList = Array.from(new Set(itemSuppliers));
    const displayVendor = uniqueSuppliersList.length > 0
        ? uniqueSuppliersList.join(', ')
        : (po.supplier ? (po.supplier.nama_usaha + (po.supplier.jenis_supplier ? ' (' + po.supplier.jenis_supplier + ')' : '')) : (po.vendor && po.vendor !== 'Rekanan Pangan SPPG' ? po.vendor : '-'));

    const displayJenisTrx = (po.items || []).map(i => i.jenis_transaksi).filter(Boolean);
    const uniqueTrxList = Array.from(new Set(displayJenisTrx));
    const displayTrx = uniqueTrxList.length > 0 ? uniqueTrxList.join(', ') : (po.jenis_transaksi || '-');

    const printWindow = window.open('', '_blank', 'width=950,height=750');
    if (!printWindow) {
        alert('Mohon izinkan pop-up pada browser untuk mencetak/mengunduh PDF.');
        return;
    }
    printWindow.opener = null;

    const html = `
        <!DOCTYPE html>
        <html>
        <head>
            <title>Purchase Order - ${escapeHtml(po.id)}</title>
            <style>
                @page { size: A4 landscape; margin: 12mm; }
                body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 9.5pt; color: #1e293b; margin: 0; }
                .kop { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 16px; }
                .kop h2 { margin: 0; font-size: 13pt; color: #0f172a; text-transform: uppercase; }
                .kop p { margin: 2px 0 0; font-size: 8.5pt; color: #475569; }
                .grid-info { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; background: #f8fafc; padding: 10px 14px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 14px; font-size: 9pt; }
                .grid-info div span:first-child { font-weight: bold; color: #64748b; display: inline-block; width: 140px; }
                table { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-top: 10px; }
                th { background-color: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; font-weight: bold; text-align: left; }
                td { border: 1px solid #e2e8f0; padding: 5px 6px; }
                .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-weight: bold; font-size: 8pt; background: #dcfce7; color: #15803d; }
                .ttd { margin-top: 25px; display: flex; justify-content: space-between; page-break-inside: avoid; }
                .ttd-box { text-align: center; width: 220px; font-size: 9pt; }
                .ttd-line { margin-top: 45px; border-bottom: 1px solid #000; }
            </style>
        </head>
        <body>
            ${generateKopHtml(null, { isForWord: false })}
            <div style="text-align: center; margin-top: 8px; margin-bottom: 14px;">
                <h3 style="margin: 0; font-size: 13pt; text-transform: uppercase; color: #0f172a; letter-spacing: 0.5px;">SURAT PESANAN PEMBELIAN BAHAN BAKU / PURCHASE ORDER (PO) RESMI</h3>
                <p style="margin: 2px 0 0 0; font-size: 9pt; color: #64748b;">Program Makan Bergizi Gratis (MBG)</p>
            </div>

            <div class="grid-info">
                <div>
                    <div><span>Nomor PO:</span> <strong style="font-family: monospace;">${escapeHtml(po.id)}</strong></div>
                    <div><span>Ref Work Order:</span> ${escapeHtml(po.wo_id)}</div>
                    <div><span>Nama Menu:</span> <strong>${escapeHtml(po.menu)}</strong></div>
                    <div><span>Tanggal Distribusi:</span> ${escapeHtml(formatTanggalIndoFull(po.tanggal))}</div>
                </div>
                <div>
                    <div><span>Supplier Rekanan:</span> <strong>${escapeHtml(displayVendor)}</strong></div>
                    <div><span>Jenis Transaksi:</span> <strong>${escapeHtml(displayTrx)}</strong></div>
                    <div><span>Sasaran PM:</span> ${Number(po.total_porsi || 0).toLocaleString('id-ID')} Porsi (${Number(po.porsi_pk || 0)} PK / ${Number(po.porsi_pb || 0)} PB)</div>
                    <div><span>Status Bayar:</span> <span class="badge">${escapeHtml(po.status_bayar || 'Belum Bayar')}</span></div>
                    <div><span>Total Pembelian:</span> <strong style="color: #047857; font-size: 10.5pt;">${formatRupiahNum(po.total_nominal || totalNominal)}</strong></div>
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th style="width: 25px; text-align: center;">No</th>
                        <th>Bahan Baku</th>
                        <th>Kategori</th>
                        <th>Supplier Rekanan</th>
                        <th style="text-align: center;">Transaksi</th>
                        <th style="text-align: right;">Resep Kotor</th>
                        <th style="text-align: right;">Dari Stok</th>
                        <th style="text-align: right;">Qty Beli PO</th>
                        <th style="text-align: right;">Harga Satuan</th>
                        <th style="text-align: right;">Subtotal Pembelian</th>
                    </tr>
                </thead>
                <tbody>
                    ${itemsRows}
                </tbody>
                <tfoot>
                    <tr style="background: #f8fafc; font-weight: bold;">
                        <td colspan="5" style="text-align: right;">TOTAL:</td>
                        <td style="text-align: right;">${totalGrossAll.toFixed(2)} kg</td>
                        <td style="text-align: right; color: #1e40af;">${totalStokAll.toFixed(2)} kg</td>
                        <td style="text-align: right; color: #047857;">${totalBeliAll.toFixed(2)} kg</td>
                        <td></td>
                        <td style="text-align: right; color: #047857;">${formatRupiahNum(po.total_nominal || totalNominal)}</td>
                    </tr>
                </tfoot>
            </table>

            <div class="ttd">
                <div class="ttd-box">
                    <p>Penyedia / Rekanan:<br><strong>${escapeHtml(displayVendor !== '-' ? displayVendor : 'Rekanan Pangan SPPG')}</strong></p>
                    <div class="ttd-line"></div>
                </div>
                <div class="ttd-box">
                    <p>Pemesan & Verifikator:<br><strong>Akuntan Keuangan SPPG</strong></p>
                    <div class="ttd-line"></div>
                </div>
            </div>

            <script>
                window.onload = function() {
                    window.print();
                };
            </script>
        </body>
        </html>
    `;

    printWindow.document.open();
    printWindow.document.write(html);
    printWindow.document.close();
}

// -------------------------------------------------------------
// 10. EXPORT REKAP DAFTAR MENU GIZI EXCEL (.XLSX)
// -------------------------------------------------------------
export async function exportDaftarMenuTableExcel(menuList, periodInfo = {}) {
    if (!Array.isArray(menuList) || menuList.length === 0) {
        alert('Tidak ada data menu untuk diunduh.');
        return false;
    }
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Daftar Menu Gizi Excel");
    if (!confirmed) return false;

    const sppgName = periodInfo.sppgName || 'SPPG KOTA TASIKMALAYA';
    const periodLabel = periodInfo.periodLabel || 'Semua Periode';
    const filename = `Rekap_Daftar_Menu_Gizi_${new Date().toISOString().substring(0, 10)}.xlsx`;

    const workbook = new ExcelJS.Workbook();
    workbook.creator = 'SIPEGE SPPG';
    workbook.created = new Date();

    const sheet = workbook.addWorksheet('Rekap Daftar Menu Gizi', {
        views: [{ showGridLines: true }],
    });

    const borderThin = {
        top: { style: 'thin', color: { argb: 'FFCBD5E1' } },
        bottom: { style: 'thin', color: { argb: 'FFCBD5E1' } },
        left: { style: 'thin', color: { argb: 'FFCBD5E1' } },
        right: { style: 'thin', color: { argb: 'FFCBD5E1' } },
    };

    const headerFill = {
        type: 'pattern',
        pattern: 'solid',
        fgColor: { argb: 'FFF1F5F9' },
    };

    sheet.columns = [
        { width: 6  },  // A: No
        { width: 22 },  // B: No. Work Order
        { width: 16 },  // C: Tanggal Distribusi
        { width: 14 },  // D: Siklus Menu
        { width: 22 },  // E: Metode WO
        { width: 30 },  // F: Nama Menu Utama
        { width: 36 },  // G: Komponen Sub Menu
        { width: 28 },  // H: Sub Menu Alergi / Pengganti
        { width: 12 },  // I: Sasaran PK
        { width: 12 },  // J: Sasaran PB
        { width: 14 },  // K: Total Sasaran PM
        { width: 15 },  // L: Porsi Tambahan
        { width: 16 },  // M: Total Produksi
        { width: 18 },  // N: Pagu Anggaran (Rp)
        { width: 20 },  // O: Status Approval
        { width: 20 },  // P: No. PO Resmi
    ];

    // Embed Logos & Kop (cek Pribadi -> Publik)
    let logoBgnId = null;
    let logoYayasanId = null;
    try {
        const kopLogos = await resolveKopLogosForExport(getActiveKopConfig(), "Rekap Daftar Menu Gizi PDF");
        if (kopLogos.kiri?.rawBase64) {
            logoBgnId = workbook.addImage({ base64: kopLogos.kiri.rawBase64, extension: kopLogos.kiri.extension || 'png' });
        }
        if (kopLogos.kanan?.rawBase64) {
            logoYayasanId = workbook.addImage({ base64: kopLogos.kanan.rawBase64, extension: kopLogos.kanan.extension || 'png' });
        }
    } catch (e) {
        console.warn('Gagal memuat logo ke Excel:', e);
    }

    // Helper Kop untuk 16 kolom (A - P)
    function applyDaftarKop(targetSheet, maxCols) {
        const lastCol = 'P';
        const r1 = targetSheet.addRow(['BADAN GIZI NASIONAL']);
        targetSheet.mergeCells(`A${r1.number}:${lastCol}${r1.number}`);
        r1.getCell(1).font = { name: 'Arial', size: 14, bold: true, color: { argb: 'FF1E3A8A' } };
        r1.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        r1.height = 20;

        const r2 = targetSheet.addRow(['SATUAN PELAYANAN PROGRAM GIZI (SPPG)']);
        targetSheet.mergeCells(`A${r2.number}:${lastCol}${r2.number}`);
        r2.getCell(1).font = { name: 'Arial', size: 11, bold: true, color: { argb: 'FF0F172A' } };
        r2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        r2.height = 17;

        const r3 = targetSheet.addRow([sppgName]);
        targetSheet.mergeCells(`A${r3.number}:${lastCol}${r3.number}`);
        r3.getCell(1).font = { name: 'Arial', size: 10, bold: true, color: { argb: 'FF047857' } };
        r3.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        r3.height = 16;

        const r4 = targetSheet.addRow(['Sistem Informasi Pelayanan Gizi (SIPEGE) - Formulir Rekapitulasi Kerja']);
        targetSheet.mergeCells(`A${r4.number}:${lastCol}${r4.number}`);
        r4.getCell(1).font = { name: 'Arial', size: 8, italic: true, color: { argb: 'FF64748B' } };
        r4.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        r4.height = 14;

        if (logoBgnId !== null) {
            targetSheet.addImage(logoBgnId, {
                tl: { nativeCol: 0, nativeColOff: 15 * 9525, nativeRow: 0, nativeRowOff: 5 * 9525 },
                ext: { width: 52, height: 52 }
            });
        }
        if (logoYayasanId !== null) {
            targetSheet.addImage(logoYayasanId, {
                tl: { nativeCol: 15, nativeColOff: 20 * 9525, nativeRow: 0, nativeRowOff: 5 * 9525 },
                ext: { width: 52, height: 52 }
            });
        }
    }

    applyDaftarKop(sheet, 16);
    sheet.addRow([]);

    // Banner Title
    const rBanner1 = sheet.addRow(['DAFTAR REKAPITULASI WORK ORDER & PERENCANAAN MENU GIZI MBG']);
    sheet.mergeCells(`A${rBanner1.number}:P${rBanner1.number}`);
    rBanner1.getCell(1).font = { name: 'Arial', size: 12, bold: true, color: { argb: 'FFFFFFFF' } };
    rBanner1.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF047857' } };
    rBanner1.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rBanner1.height = 24;

    const rBanner2 = sheet.addRow([`Periode: ${periodLabel} • Total Menu Terdata: ${menuList.length} Menu • Dicetak: ${new Date().toLocaleDateString('id-ID', { timeZone: 'Asia/Makassar', day: 'numeric', month: 'long', year: 'numeric' })}`]);
    sheet.mergeCells(`A${rBanner2.number}:P${rBanner2.number}`);
    rBanner2.getCell(1).font = { name: 'Arial', size: 9.5, bold: true, color: { argb: 'FFD1FAE5' } };
    rBanner2.getCell(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF047857' } };
    rBanner2.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
    rBanner2.height = 18;

    sheet.addRow([]);

    // Header Table
    const rCols = sheet.addRow([
        'No',
        'No. Work Order',
        'Tgl Distribusi',
        'Siklus Menu',
        'Metode WO',
        'Nama Menu Utama',
        'Komponen Sub Menu',
        'Sub Menu Alergi',
        'Sasaran PK',
        'Sasaran PB',
        'Total Sasaran',
        'Porsi Tambahan',
        'Total Dapur',
        'Pagu Anggaran (Rp)',
        'Status Approval',
        'No. PO Resmi'
    ]);
    rCols.height = 26;
    rCols.font = { bold: true };
    rCols.eachCell(cell => {
        cell.fill = headerFill;
        cell.border = borderThin;
        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
    });

    let sumPK = 0;
    let sumPB = 0;
    let sumPM = 0;
    let sumPT = 0;
    let sumProd = 0;
    let sumPagu = 0;

    menuList.forEach((m, idx) => {
        const pk = Number(m.porsi_pk || 0);
        const pb = Number(m.porsi_pb || 0);
        const pm = Number(m.total_porsi || (pk + pb));
        
        // Porsi tambahan & total produksi dapur
        const rawPt = m.porsi_tambahan || m.raw?.porsi_tambahan;
        let ptTotal = 0;
        let prodTotal = pm;
        if (rawPt) {
            ptTotal = Number(rawPt.grand_total || rawPt.grandTotal || ((Number(rawPt.total_pk || rawPt.totalPK || 0)) + (Number(rawPt.total_pb || rawPt.totalPB || 0))));
            prodTotal = Number(rawPt.grand_total_produksi || rawPt.grandTotalProduksi || (pm + ptTotal));
        }

        const pagu = Number(m.total_anggaran || ((pk * 8000) + (pb * 10000)));

        sumPK += pk;
        sumPB += pb;
        sumPM += pm;
        sumPT += ptTotal;
        sumProd += prodTotal;
        sumPagu += pagu;

        // Sub menus
        const smStr = Array.isArray(m.sub_menus)
            ? m.sub_menus.map((sm, i) => `${i + 1}. ${typeof sm === 'object' ? (sm.nama || sm.nama_sub_menu) : sm}`).join('\n')
            : (m.sub_menus || '-');

        let smaList = [];
        if (Array.isArray(m.sub_menu_alergi)) {
            smaList = m.sub_menu_alergi;
        } else if (m.sub_menu_alergi && typeof m.sub_menu_alergi === 'object') {
            Object.values(m.sub_menu_alergi).forEach(v => {
                if (Array.isArray(v)) smaList.push(...v);
                else if (v) smaList.push(v);
            });
        }
        const smaStr = smaList.length > 0
            ? smaList.map((sm, i) => {
                if (typeof sm === 'object' && sm !== null) {
                    const j = sm.jenis_alergi?.value || sm.jenis_alergi || sm.nama_alergi || '';
                    const p = sm.menu_pengganti?.nama || sm.menu_pengganti || sm.nama || sm.nama_sub_menu || '';
                    if (j && p) return `${i + 1}. ${j}: ${p}`;
                    return `${i + 1}. ${p || j || 'Item Alergi'}`;
                }
                return `${i + 1}. ${sm}`;
            }).join('\n')
            : '-';

        const row = sheet.addRow([
            idx + 1,
            m.id || m.nomor_wo || '-',
            m.tanggal ? formatDateIndo(m.tanggal) : '-',
            m.siklus || `Hari ke-${idx + 1}`,
            (m.metode_wo === 'manual') ? 'WO Manual (Input Mandiri)' : 'WO Otomatis (TKPI)',
            m.nama || '-',
            smStr,
            smaStr,
            pk,
            pb,
            pm,
            ptTotal,
            prodTotal,
            pagu,
            m.status_wo || 'Draft',
            m.po_no || '-'
        ]);

        row.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(2).font = { bold: true };
        row.getCell(3).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(4).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(5).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(5).font = { italic: true, color: { argb: (m.metode_wo === 'manual') ? 'FFB45309' : 'FF047857' } };
        row.getCell(6).alignment = { vertical: 'middle', wrapText: true };
        row.getCell(6).font = { bold: true };
        row.getCell(7).alignment = { vertical: 'middle', wrapText: true };
        row.getCell(8).alignment = { vertical: 'middle', wrapText: true };

        [9, 10, 11, 12, 13].forEach(c => {
            row.getCell(c).alignment = { horizontal: 'center', vertical: 'middle' };
            row.getCell(c).numFmt = '#,##0';
        });
        row.getCell(11).font = { bold: true };
        row.getCell(13).font = { bold: true, color: { argb: 'FF047857' } };

        row.getCell(14).alignment = { horizontal: 'right', vertical: 'middle' };
        row.getCell(14).numFmt = '"Rp "#,##0';
        row.getCell(14).font = { bold: true };

        row.getCell(15).alignment = { horizontal: 'center', vertical: 'middle' };
        row.getCell(15).font = { bold: true };
        row.getCell(16).alignment = { horizontal: 'center', vertical: 'middle' };

        row.eachCell(cell => { cell.border = borderThin; });

        // Hitung tinggi baris dinamis
        const smCount = (smStr.match(/\n/g) || []).length + 1;
        row.height = Math.max(22, smCount * 14 + 6);
    });

    // Baris Total Rekapitulasi
    const rTot = sheet.addRow([
        'Total Rekapitulasi:', '', '', '', '', '', '', '',
        sumPK, sumPB, sumPM, sumPT, sumProd, sumPagu, '', ''
    ]);
    sheet.mergeCells(`A${rTot.number}:H${rTot.number}`);
    rTot.font = { bold: true };
    rTot.height = 24;
    rTot.getCell(1).alignment = { horizontal: 'right', vertical: 'middle' };
    [9, 10, 11, 12, 13].forEach(c => {
        rTot.getCell(c).alignment = { horizontal: 'center', vertical: 'middle' };
        rTot.getCell(c).numFmt = '#,##0';
    });
    rTot.getCell(14).alignment = { horizontal: 'right', vertical: 'middle' };
    rTot.getCell(14).numFmt = '"Rp "#,##0';
    rTot.eachCell(cell => {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFDBEAFE' } };
        cell.border = borderThin;
    });

    sheet.addRow([]);
    sheet.addRow([]);

    // Lembar TTD
    const rTtd1 = sheet.addRow(['', '', 'Direncanakan Oleh:', '', '', '', 'Diperiksa Oleh:', '', '', '', '', 'Mengetahui & Menyetujui:', '', '', '', '']);
    sheet.mergeCells(`C${rTtd1.number}:D${rTtd1.number}`);
    sheet.mergeCells(`G${rTtd1.number}:I${rTtd1.number}`);
    sheet.mergeCells(`L${rTtd1.number}:N${rTtd1.number}`);
    rTtd1.getCell(3).alignment = { horizontal: 'center' };
    rTtd1.getCell(7).alignment = { horizontal: 'center' };
    rTtd1.getCell(12).alignment = { horizontal: 'center' };

    const rTtd2 = sheet.addRow(['', '', 'Tim Ahli Gizi SPPG', '', '', '', 'Petugas Keuangan / Akuntan', '', '', '', '', 'Kepala SPPG', '', '', '', '']);
    sheet.mergeCells(`C${rTtd2.number}:D${rTtd2.number}`);
    sheet.mergeCells(`G${rTtd2.number}:I${rTtd2.number}`);
    sheet.mergeCells(`L${rTtd2.number}:N${rTtd2.number}`);
    rTtd2.font = { bold: true };
    rTtd2.getCell(3).alignment = { horizontal: 'center' };
    rTtd2.getCell(7).alignment = { horizontal: 'center' };
    rTtd2.getCell(12).alignment = { horizontal: 'center' };

    sheet.addRow([]);
    sheet.addRow([]);
    sheet.addRow([]);

    const rTtd3 = sheet.addRow(['', '', '( ............................................ )', '', '', '', '( ............................................ )', '', '', '', '', '( ............................................ )', '', '', '', '']);
    sheet.mergeCells(`C${rTtd3.number}:D${rTtd3.number}`);
    sheet.mergeCells(`G${rTtd3.number}:I${rTtd3.number}`);
    sheet.mergeCells(`L${rTtd3.number}:N${rTtd3.number}`);
    rTtd3.font = { bold: true };
    rTtd3.getCell(3).alignment = { horizontal: 'center' };
    rTtd3.getCell(7).alignment = { horizontal: 'center' };
    rTtd3.getCell(12).alignment = { horizontal: 'center' };

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

// -------------------------------------------------------------
// 11. EXPORT REKAP DAFTAR MENU GIZI PDF (.PDF)
// -------------------------------------------------------------
export async function exportDaftarMenuTablePdf(menuList, periodInfo = {}) {
    if (!Array.isArray(menuList) || menuList.length === 0) {
        alert('Tidak ada data menu untuk diunduh.');
        return false;
    }
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Rekap Daftar Menu Gizi PDF");
    if (!confirmed) return false;

    const sppgName = periodInfo.sppgName || 'SPPG KOTA TASIKMALAYA';
    const periodLabel = periodInfo.periodLabel || 'Semua Periode';
    const filename = `Rekap_Daftar_Menu_Gizi_${new Date().toISOString().substring(0, 10)}.pdf`;

    const kopLogos = await resolveKopLogosForExport(getActiveKopConfig(), "Rekap Daftar Menu Gizi PDF");

    const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    const pageWidth = doc.internal.pageSize.getWidth();

    // Helper Kop Surat PDF
    function drawKop(topY = 7) {
        try {
            if (kopLogos.kiri?.rawBase64) {
                doc.addImage(kopLogos.kiri.dataUrl, kopLogos.kiri.format || 'PNG', 10, topY, 15, 15);
            }
        } catch (e) {
            console.warn('Gagal memuat logo BGN:', e);
        }
        try {
            if (kopLogos.kanan?.rawBase64) {
                doc.addImage(kopLogos.kanan.dataUrl, kopLogos.kanan.format || 'PNG', pageWidth - 25, topY, 15, 15);
            }
        } catch (e) {
            console.warn('Gagal memuat logo Yayasan:', e);
        }

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(11);
        doc.setTextColor(30, 58, 138);
        doc.text('BADAN GIZI NASIONAL', pageWidth / 2, topY + 4, { align: 'center' });

        doc.setFontSize(9.5);
        doc.setTextColor(15, 23, 42);
        doc.text('SATUAN PELAYANAN PROGRAM GIZI (SPPG)', pageWidth / 2, topY + 8.5, { align: 'center' });

        doc.setFontSize(8.5);
        doc.setTextColor(4, 120, 87);
        doc.text(sppgName, pageWidth / 2, topY + 12.5, { align: 'center' });

        doc.setDrawColor(203, 213, 225);
        doc.setLineWidth(0.4);
        doc.line(10, topY + 16, pageWidth - 10, topY + 16);

        return topY + 19;
    }

    let y = drawKop(7);

    // Banner Title
    doc.setFillColor(4, 120, 87);
    doc.rect(10, y, pageWidth - 20, 8.5, 'F');
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9.5);
    doc.setTextColor(255, 255, 255);
    doc.text('DAFTAR REKAPITULASI WORK ORDER & PERENCANAAN MENU GIZI MBG', pageWidth / 2, y + 4, { align: 'center' });

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7);
    doc.setTextColor(209, 250, 229);
    doc.text(`Periode: ${periodLabel} • Total Menu Terdata: ${menuList.length} Menu • Dicetak: ${new Date().toLocaleDateString('id-ID', { timeZone: 'Asia/Makassar', day: 'numeric', month: 'long', year: 'numeric' })}`, pageWidth / 2, y + 7.2, { align: 'center' });
    doc.setTextColor(0, 0, 0);

    let sumPK = 0;
    let sumPB = 0;
    let sumPM = 0;
    let sumPT = 0;
    let sumProd = 0;
    let sumPagu = 0;

    const bodyRows = menuList.map((m, idx) => {
        const pk = Number(m.porsi_pk || 0);
        const pb = Number(m.porsi_pb || 0);
        const pm = Number(m.total_porsi || (pk + pb));

        const rawPt = m.porsi_tambahan || m.raw?.porsi_tambahan;
        let ptTotal = 0;
        let prodTotal = pm;
        if (rawPt) {
            ptTotal = Number(rawPt.grand_total || rawPt.grandTotal || ((Number(rawPt.total_pk || rawPt.totalPK || 0)) + (Number(rawPt.total_pb || rawPt.totalPB || 0))));
            prodTotal = Number(rawPt.grand_total_produksi || rawPt.grandTotalProduksi || (pm + ptTotal));
        }

        const pagu = Number(m.total_anggaran || ((pk * 8000) + (pb * 10000)));

        sumPK += pk;
        sumPB += pb;
        sumPM += pm;
        sumPT += ptTotal;
        sumProd += prodTotal;
        sumPagu += pagu;

        const smStr = Array.isArray(m.sub_menus)
            ? m.sub_menus.map((sm, i) => `${i + 1}. ${typeof sm === 'object' ? (sm.nama || sm.nama_sub_menu) : sm}`).join('\n')
            : (m.sub_menus || '-');

        let smaList = [];
        if (Array.isArray(m.sub_menu_alergi)) {
            smaList = m.sub_menu_alergi;
        } else if (m.sub_menu_alergi && typeof m.sub_menu_alergi === 'object') {
            Object.values(m.sub_menu_alergi).forEach(v => {
                if (Array.isArray(v)) smaList.push(...v);
                else if (v) smaList.push(v);
            });
        }
        const smaStr = smaList.length > 0
            ? smaList.map((sm, i) => {
                if (typeof sm === 'object' && sm !== null) {
                    const j = sm.jenis_alergi?.value || sm.jenis_alergi || sm.nama_alergi || '';
                    const p = sm.menu_pengganti?.nama || sm.menu_pengganti || sm.nama || sm.nama_sub_menu || '';
                    if (j && p) return `${i + 1}. ${j}: ${p}`;
                    return `${i + 1}. ${p || j || 'Item Alergi'}`;
                }
                return `${i + 1}. ${sm}`;
            }).join('\n')
            : '';

        return [
            String(idx + 1),
            `${m.id || m.nomor_wo || '-'}\n${m.tanggal ? formatDateIndo(m.tanggal) : '-'}`,
            `${m.nama || '-'}\n(${m.siklus || `Hari ke-${idx + 1}`})`,
            (m.metode_wo === 'manual') ? 'WO Manual\n(Non-PO)' : 'WO Otomatis\n(TKPI)',
            smaStr ? `${smStr}\n\nPengganti Alergi:\n${smaStr}` : smStr,
            `PK: ${pk.toLocaleString('id-ID')}\nPB: ${pb.toLocaleString('id-ID')}\nTot: ${pm.toLocaleString('id-ID')}`,
            `Tambahan: ${ptTotal}\nTotal: ${prodTotal.toLocaleString('id-ID')}`,
            formatRupiahNum(pagu),
            `${m.status_wo || 'Draft'}\n${m.po_no && m.po_no !== '-' ? 'PO: ' + m.po_no : ''}`
        ];
    });

    autoTable(doc, {
        startY: y + 11,
        margin: { left: 10, right: 10 },
        head: [['No', 'No. WO & Tanggal', 'Nama Menu & Siklus', 'Metode WO', 'Komponen Hidangan & Varian Alergi', 'Sasaran PM', 'Porsi Produksi', 'Pagu Anggaran', 'Status & PO']],
        body: bodyRows,
        foot: [[
            'Rekap Total:', '', '', '', '',
            `Tot PM: ${sumPM.toLocaleString('id-ID')}`,
            `Tot Dapur: ${sumProd.toLocaleString('id-ID')}`,
            formatRupiahNum(sumPagu),
            ''
        ]],
        theme: 'grid',
        styles: { font: 'helvetica', fontSize: 6.8, cellPadding: 1.2, lineColor: [203, 213, 225], lineWidth: 0.15 },
        headStyles: { fillColor: [241, 245, 249], textColor: [15, 23, 42], fontStyle: 'bold', halign: 'center' },
        footStyles: { fillColor: [219, 234, 254], textColor: [30, 58, 138], fontStyle: 'bold' },
        columnStyles: {
            0: { halign: 'center', cellWidth: 8 },
            1: { halign: 'center', cellWidth: 32, fontStyle: 'bold' },
            2: { cellWidth: 42, fontStyle: 'bold' },
            3: { halign: 'center', cellWidth: 24, fontStyle: 'italic' },
            4: { cellWidth: 70 },
            5: { halign: 'center', cellWidth: 26 },
            6: { halign: 'center', cellWidth: 25, fontStyle: 'bold' },
            7: { halign: 'right', cellWidth: 25, fontStyle: 'bold' },
            8: { halign: 'center', cellWidth: 25, fontStyle: 'bold' }
        }
    });

    let ttdY = doc.lastAutoTable.finalY + 8;
    if (ttdY > 175) {
        doc.addPage('a4', 'landscape');
        ttdY = 25;
    }

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.8);
    doc.text('Direncanakan Oleh:', 55, ttdY, { align: 'center' });
    doc.setFont('helvetica', 'bold');
    doc.text('Tim Ahli Gizi SPPG', 55, ttdY + 3.8, { align: 'center' });
    doc.text('( ............................................ )', 55, ttdY + 18, { align: 'center' });

    doc.setFont('helvetica', 'normal');
    doc.text('Diperiksa Oleh:', 148.5, ttdY, { align: 'center' });
    doc.setFont('helvetica', 'bold');
    doc.text('Petugas Keuangan / Akuntan', 148.5, ttdY + 3.8, { align: 'center' });
    doc.text('( ............................................ )', 148.5, ttdY + 18, { align: 'center' });

    doc.setFont('helvetica', 'normal');
    doc.text('Mengetahui & Menyetujui:', 242, ttdY, { align: 'center' });
    doc.setFont('helvetica', 'bold');
    doc.text('Kepala SPPG', 242, ttdY + 3.8, { align: 'center' });
    doc.text('( ............................................ )', 242, ttdY + 18, { align: 'center' });

    doc.save(filename);
}


