<script setup>
import { ref, computed, watch } from "vue";
import { useToast } from "@/Services/toast";
import Card from "@/Components/ui/Card.vue";
import Modal from "@/Components/Modal.vue";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import {
    formatSppgTitleCase,
    downscaleLogoForPdf,
    formatKeuanganExportFilename,
    KEUANGAN_OPERASIONAL_SUB_LIST,
    KEUANGAN_SIMPLIFIED_KATEGORI,
} from "@/Services/keuanganBuktiConfig";
import { formatTanggalIndo } from "@/Services/exportPetugasHelper";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";
import { mergePdfBuffersAndUrls } from "@/Services/fileCompressionHelper";
import ExcelJS from "exceljs";
import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import {
    ArrowDownLeft,
    ArrowUpRight,
    BookOpen,
    ChevronDown,
    Download,
    Eye,
    FileSpreadsheet,
    FileText,
    Package,
    Receipt,
    RotateCcw,
    Search,
    Check,
    X,
} from "lucide-vue-next";

const props = defineProps({
    bookKey: {
        type: String,
        required: true,
    },
    transaksiList: {
        type: Array,
        default: () => [],
    },
    saldoAwal: {
        type: Object,
        default: null,
    },
    penyesuaianList: {
        type: Array,
        default: () => [],
    },
    periodes: {
        type: Array,
        default: () => [],
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    pejabatSppg: {
        type: Object,
        default: () => ({}),
    },
    kopDokumen: {
        type: Object,
        default: null,
    },
    formatRupiah: {
        type: Function,
        default: (val) => {
            const num = Number(val) || 0;
            return new Intl.NumberFormat("id-ID", {
                style: "currency",
                currency: "IDR",
                minimumFractionDigits: 0,
                maximumFractionDigits: 0,
            }).format(num);
        },
    },
    formatTanggalIndo: {
        type: Function,
        default: (dateStr) => {
            if (!dateStr) return "-";
            try {
                const date = new Date(dateStr);
                return new Intl.DateTimeFormat("id-ID", {
                    day: "numeric",
                    month: "short",
                    year: "numeric",
                }).format(date);
            } catch {
                return dateStr;
            }
        },
    },
});

const toast = useToast();

const BOOK_META = {
    "bahan-baku": {
        title: "Bahan Baku",
        fullTitle: "Buku Bantu Transaksi - Bahan Baku",
        filePrefix: "Buku Bantu Bahan Baku",
        description: "Rekapitulasi transaksi berhasil kategori Bahan Baku.",
    },
    operasional: {
        title: "Operasional",
        fullTitle: "Buku Bantu Transaksi - Operasional",
        filePrefix: "Buku Bantu Operasional",
        description: "Rekapitulasi transaksi berhasil kategori Operasional, Gaji Relawan & Insentif PIC PM.",
    },
    "gaji-pengawas-gizi": {
        title: "Gaji Pengawas Gizi",
        fullTitle: "Buku Bantu Transaksi - Gaji Pengawas Gizi",
        filePrefix: "Buku Bantu Gaji Pengawas Gizi",
        description: "Rekapitulasi transaksi berhasil kategori Gaji Pengawas Gizi.",
    },
    "gaji-pengawas-keuangan": {
        title: "Gaji Pengawas Keuangan",
        fullTitle: "Buku Bantu Transaksi - Gaji Pengawas Keuangan",
        filePrefix: "Buku Bantu Gaji Pengawas Keuangan",
        description: "Rekapitulasi transaksi berhasil kategori Gaji Pengawas Keuangan.",
    },
    "insentif-fasilitas": {
        title: "Insentif Fasilitas",
        fullTitle: "Buku Bantu Transaksi - Insentif Fasilitas",
        filePrefix: "Buku Bantu Insentif Fasilitas",
        description: "Rekapitulasi transaksi berhasil kategori Insentif Fasilitas.",
    },
    "dana-bantuan-pemerintah": {
        title: "Dana Bantuan Pemerintah",
        fullTitle: "Buku Bantu Transaksi - Dana Bantuan Pemerintah",
        filePrefix: "Buku Bantu Dana Bantuan Pemerintah",
        description: "Rekapitulasi transaksi berhasil kategori Dana Bantuan Pemerintah.",
    },
    "petty-cash": {
        title: "Petty Cash",
        fullTitle: "Buku Bantu Transaksi - Petty Cash",
        filePrefix: "Buku Bantu Petty Cash",
        description: "Rekapitulasi transaksi tunai / kas kecil yang telah berhasil.",
    },
    "neraca-besar": {
        title: "Neraca Besar",
        fullTitle: "Buku Bantu Transaksi - Neraca Besar",
        filePrefix: "Buku Bantu Neraca Besar",
        description: "Rekapitulasi seluruh transaksi berhasil lintas kategori.",
    },
};

const activeBook = computed(() => BOOK_META[props.bookKey] || BOOK_META["neraca-besar"]);

const SIMPLIFIED_CATEGORIES = [
    "Operasional",
    "Insentif Fasilitas",
    "Gaji Pengawas Gizi",
    "Gaji Pengawas Keuangan",
    "Gaji Relawan",
    "Insentif PIC PM",
    "Dana Bantuan Pemerintah",
    "Petty Cash",
];

function getTodayDateString() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

function getInitialDateFilterFromUrl() {
    const today = getTodayDateString();
    let initialMode = "hari_ini";
    let initialStart = today;
    let initialEnd = today;
    let initialPeriodeId = "";
    let initialAllTime = false;

    if (typeof window !== "undefined") {
        const params = new URLSearchParams(window.location.search);
        const m = params.get("filter_mode");
        const s = params.get("start_date");
        const e = params.get("end_date");
        const p = params.get("periode_id");
        const a = params.get("all_time");

        if (a === "1" || m === "semua") {
            initialAllTime = true;
            initialMode = "semua";
        } else if (m === "periode" && p) {
            initialMode = "periode";
            initialPeriodeId = p;
        } else if ((m === "rentang" || m === "range" || m === "custom") && s && e) {
            initialMode = "rentang";
            initialStart = s;
            initialEnd = e;
        } else if (m === "hari_ini" || !m) {
            initialMode = "hari_ini";
            initialStart = s || today;
            initialEnd = e || today;
        }
    }

    return {
        mode: initialMode,
        start: initialStart,
        end: initialEnd,
        periodeId: initialPeriodeId,
        allTime: initialAllTime,
    };
}

const initFilter = getInitialDateFilterFromUrl();
const filterDateMode = ref(initFilter.mode);
const filterStartDate = ref(initFilter.start);
const filterEndDate = ref(initFilter.end);
const filterPeriodeId = ref(initFilter.periodeId);
const isFilterAllTime = ref(initFilter.allTime);

function handleDateFilterChange(payload) {
    if (typeof window === "undefined" || !payload) return;
    const url = new URL(window.location.href);
    url.searchParams.set("filter_mode", payload.mode || "hari_ini");
    if (payload.isAllTime) {
        url.searchParams.set("all_time", "1");
        url.searchParams.delete("start_date");
        url.searchParams.delete("end_date");
        url.searchParams.delete("periode_id");
    } else {
        url.searchParams.delete("all_time");
        if (payload.startDate) url.searchParams.set("start_date", payload.startDate);
        if (payload.endDate) url.searchParams.set("end_date", payload.endDate);
        if (payload.mode === "periode" && payload.periodeId) {
            url.searchParams.set("periode_id", payload.periodeId);
        } else {
            url.searchParams.delete("periode_id");
        }
    }
    window.history.replaceState({}, "", url.toString());
}

const searchQuery = ref("");
const metodeFilter = ref("semua");
const showExportDropdown = ref(false);
const isExporting = ref(false);
const showDetailModal = ref(false);
const selectedTrx = ref(null);
const selectedTrxBatchItems = computed(() => {
    const trx = selectedTrx.value;
    if (!trx) return [];
    const bId = trx.batch_uuid ? String(trx.batch_uuid) : "";
    if (!bId) return [trx];
    const items = (filteredTransactions.value || []).filter((r) => String(r.batch_uuid || "") === bId);
    return items.length > 0 ? items : [trx];
});
const selectedTrxTotalNominal = computed(() => {
    if (selectedTrxBatchItems.value.length <= 1) return Number(selectedTrx.value?.nominal || 0);
    return selectedTrxBatchItems.value.reduce((sum, it) => sum + (Number(it.nominal) || 0), 0);
});
const showViewBuktiModal = ref(false);
const viewBuktiTargetTrx = ref(null);

const BUKTI_SLOT_LABEL_MAP = {
    nota_po: "Nota PO",
    nota_lunas: "Nota Lunas",
    kuitansi_pembayaran: "Kuitansi Pembayaran",
    bukti_pembayaran: "Bukti Pembayaran",
    bukti_tanda_terima: "Bukti Tanda Terima",
    bukti_penyesuaian: "Bukti Penyesuaian Kas",
};

function getBuktiSlotLabel(slotKey) {
    return (
        BUKTI_SLOT_LABEL_MAP[slotKey] ||
        String(slotKey || "Dokumen")
            .replace(/_/g, " ")
            .replace(/\b\w/g, (c) => c.toUpperCase())
    );
}

function formatBuktiSize(bytes) {
    const b = Number(bytes || 0);
    if (!b) return "";
    if (b < 1024) return `${b} B`;
    return `${(b / 1024).toFixed(1)} KB`;
}

function openViewBuktiModal(trx) {
    if (!trx || !trx.bukti_dokumen) return;
    viewBuktiTargetTrx.value = trx;
    showViewBuktiModal.value = true;
}

watch(
    () => props.bookKey,
    () => {
        searchQuery.value = "";
        metodeFilter.value = "semua";
        showExportDropdown.value = false;
        showDetailModal.value = false;
        selectedTrx.value = null;
    }
);

function formatJamWita(dtStr) {
    if (!dtStr) return "";
    const str = String(dtStr).trim();
    const match = str.match(/(\d{2}):(\d{2})(?::\d{2})?/);
    if (!match) return "";
    return `${match[1]}:${match[2]} WITA`;
}

function isOperasionalTrx(trx) {
    const kat = String(trx.kategori || "");
    const ket = String(trx.keterangan || "");
    const tipe = String(trx.snapshot_supplier?.tipe || "");
    return (
        ["Operasional", "Biaya Operasional", "Gaji Relawan", "Insentif PIC PM"].includes(kat) ||
        ket.includes("[REF:GAJI-PETUGAS:") ||
        ket.includes("[REF:INSENTIF-KPM:") ||
        tipe === "gaji_petugas" ||
        tipe === "insentif_kpm"
    );
}

function isPettyCashMethod(metode) {
    const m = String(metode || "").toLowerCase();
    return m.includes("kecil") || m.includes("petty");
}

function matchesBookFilter(trx) {
    if (!trx || trx.status !== "Berhasil") return false;
    const kat = String(trx.kategori || "");
    switch (props.bookKey) {
        case "bahan-baku":
            return kat === "Bahan Baku" || kat === "Bahan Baku Pangan";
        case "operasional":
            return isOperasionalTrx(trx);
        case "gaji-pengawas-gizi":
            return kat === "Gaji Pengawas Gizi";
        case "gaji-pengawas-keuangan":
            return kat === "Gaji Pengawas Keuangan";
        case "insentif-fasilitas":
            return ["Insentif Fasilitas", "Fasilitas", "Fasilitas & Sarpras"].includes(kat);
        case "dana-bantuan-pemerintah":
            return kat === "Dana Bantuan Pemerintah";
        case "petty-cash":
            return kat === "Petty Cash" || isPettyCashMethod(trx.metode_bayar);
        case "neraca-besar":
        default:
            return true;
    }
}

const isLedgerBook = computed(
    () => props.bookKey === "neraca-besar" || props.bookKey === "petty-cash"
);

// Mutasi internal antar Kas Bank & Petty Cash (Kategori/Jenis Petty Cash dengan Metode Kas Bank):
// Arus Keluar dari Kas Bank = Masuk ke Petty Cash; Arus Masuk ke Kas Bank = Keluar dari Petty Cash; net Total Saldo = 0
function isInternalPettyTransfer(item, isPenyesuaian = false) {
    if (!item) return false;
    const cat = isPenyesuaian ? item.jenis : item.kategori;
    if (cat !== "Petty Cash") return false;
    const rawMethod = String(item.metode_bayar || "").trim();
    if (!rawMethod) return false;
    return !isPettyCashMethod(rawMethod);
}

function getPettyCashSignedDelta(item, isPenyesuaian = false) {
    const val = Number(isPenyesuaian ? item?.jumlah : item?.nominal) || 0;
    if (isInternalPettyTransfer(item, isPenyesuaian)) {
        const isOutFromBank = isPenyesuaian ? item?.arah === "keluar" : item?.arus !== "Masuk";
        return isOutFromBank ? val : -val;
    }
    const isMasuk = isPenyesuaian ? item?.arah === "masuk" : item?.arus === "Masuk";
    return isMasuk ? val : -val;
}

const openingBalance = computed(() => {
    if (!isLedgerBook.value) return 0;

    let bal = props.bookKey === "neraca-besar" ? Number(props.saldoAwal?.nominal || 0) : 0;

    for (const p of props.penyesuaianList || []) {
        if (props.bookKey === "petty-cash") {
            if (p?.jenis !== "Petty Cash" && !isPettyCashMethod(p?.metode_bayar)) continue;
            bal += getPettyCashSignedDelta(p, true);
        } else {
            if (isInternalPettyTransfer(p, true)) continue;
            const jml = Number(p?.jumlah || 0);
            bal += p?.arah === "masuk" ? jml : -jml;
        }
    }

    if (!isFilterAllTime.value && filterStartDate.value) {
        for (const trx of props.transaksiList || []) {
            if (!matchesBookFilter(trx)) continue;
            const tglBayar = String(trx.tanggal || "").substring(0, 10);
            if (tglBayar && tglBayar < filterStartDate.value) {
                if (props.bookKey === "petty-cash") {
                    bal += getPettyCashSignedDelta(trx, false);
                } else {
                    if (isInternalPettyTransfer(trx, false)) continue;
                    const nom = Number(trx.nominal || 0);
                    bal += trx.arus === "Masuk" ? nom : -nom;
                }
            }
        }
    }

    return bal;
});

const openingPettyCashBalance = computed(() => {
    if (props.bookKey !== "neraca-besar") return 0;
    let bal = 0;
    for (const p of props.penyesuaianList || []) {
        if (p?.jenis !== "Petty Cash" && !isPettyCashMethod(p?.metode_bayar)) continue;
        bal += getPettyCashSignedDelta(p, true);
    }
    if (!isFilterAllTime.value && filterStartDate.value) {
        for (const trx of props.transaksiList || []) {
            if (trx?.status !== "Berhasil") continue;
            if (trx?.kategori !== "Petty Cash" && !isPettyCashMethod(trx.metode_bayar)) continue;
            const tglBayar = String(trx.tanggal || "").substring(0, 10);
            if (tglBayar && tglBayar < filterStartDate.value) {
                bal += getPettyCashSignedDelta(trx, false);
            }
        }
    }
    return bal;
});

const neracaPettyCashSaldo = computed(() => {
    if (props.bookKey !== "neraca-besar") return 0;
    let bal = 0;
    for (const p of props.penyesuaianList || []) {
        if (p?.jenis !== "Petty Cash" && !isPettyCashMethod(p?.metode_bayar)) continue;
        bal += getPettyCashSignedDelta(p, true);
    }
    for (const trx of props.transaksiList || []) {
        if (trx?.status !== "Berhasil") continue;
        if (trx?.kategori !== "Petty Cash" && !isPettyCashMethod(trx.metode_bayar)) continue;
        bal += getPettyCashSignedDelta(trx, false);
    }
    return bal;
});

const neracaKasBankSaldo = computed(() => {
    if (props.bookKey !== "neraca-besar") return 0;
    return saldoAkhir.value - neracaPettyCashSaldo.value;
});

function annotateBookBatchRows(rows) {
    const counts = new Map();
    rows.forEach((item) => {
        const bId = item.batch_uuid ? String(item.batch_uuid) : "";
        if (!bId) return;
        counts.set(bId, (counts.get(bId) || 0) + 1);
    });

    let displayNo = 0;
    const result = [];
    for (let i = 0; i < rows.length; i++) {
        const item = rows[i];
        const bId = item.batch_uuid ? String(item.batch_uuid) : "";
        const isMulti = item.jenis_input === "multi" || (Boolean(bId) && (counts.get(bId) || 0) > 1);
        if (!bId) {
            displayNo += 1;
            result.push({ ...item, _jenisLabel: isMulti ? "Multi" : "Tunggal", _batchSpan: 1, _isBatchFirst: true, _displayNo: displayNo });
            continue;
        }
        const prevSame = i > 0 && String(rows[i - 1].batch_uuid || "") === bId;
        if (prevSame) {
            result.push({ ...item, _jenisLabel: isMulti ? "Multi" : "Tunggal", _batchSpan: 1, _isBatchFirst: false, _displayNo: displayNo });
        } else {
            let span = 1;
            while (i + span < rows.length && String(rows[i + span].batch_uuid || "") === bId) {
                span++;
            }
            displayNo += 1;
            result.push({ ...item, _jenisLabel: isMulti ? "Multi" : "Tunggal", _batchSpan: span, _isBatchFirst: true, _displayNo: displayNo });
        }
    }
    return result;
}

const filteredTransactions = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const list = (props.transaksiList || [])
        .filter((trx) => {
            if (!matchesBookFilter(trx)) return false;

            if (props.bookKey !== "petty-cash" && metodeFilter.value !== "semua" && formatMetodeBayar(trx) !== metodeFilter.value) {
                return false;
            }

            if (!isFilterAllTime.value) {
                const tglBayar = String(trx.tanggal || "").substring(0, 10);
                const start = filterStartDate.value;
                const end = filterEndDate.value;
                if (tglBayar) {
                    if (start && tglBayar < start) return false;
                    if (end && tglBayar > end) return false;
                }
            }

            if (q) {
                const no = String(trx.nomor_transaksi || "").toLowerCase();
                const nama = String(trx.nama_transaksi || "").toLowerCase();
                const vendor = String(trx.vendor || "").toLowerCase();
                const kat = String(trx.kategori || "").toLowerCase();
                const jenis = String(trx.jenis_transaksi || "").toLowerCase();
                const ket = String(trx.keterangan || "").toLowerCase();
                const wo = String(trx.work_order?.nomor_wo || "").toLowerCase();
                const penerimaText = Array.isArray(trx.snapshot_supplier?.penerima_list)
                    ? trx.snapshot_supplier.penerima_list.map((p) => `${p.nama || ""} ${p.jabatan || ""}`).join(" ").toLowerCase()
                    : "";
                if (
                    !no.includes(q) &&
                    !nama.includes(q) &&
                    !vendor.includes(q) &&
                    !kat.includes(q) &&
                    !jenis.includes(q) &&
                    !ket.includes(q) &&
                    !wo.includes(q) &&
                    !penerimaText.includes(q)
                ) {
                    return false;
                }
            }

            return true;
        })
        .slice()
        .sort((a, b) => {
            const ta = String(a.tanggal || "");
            const tb = String(b.tanggal || "");
            if (isLedgerBook.value) {
                if (ta !== tb) return ta.localeCompare(tb);
                return Number(a.id || 0) - Number(b.id || 0);
            }
            if (ta !== tb) return tb.localeCompare(ta);
            return Number(b.id || 0) - Number(a.id || 0);
        });

    if (!isLedgerBook.value) return annotateBookBatchRows(list);

    let runningSaldo = openingBalance.value;
    let runningPettyCash = openingPettyCashBalance.value;
    let runningKasBank = runningSaldo - runningPettyCash;
    const ledgerRows = list.map((trx) => {
        const nominal = Number(trx.nominal) || 0;
        const internalTransfer = isInternalPettyTransfer(trx, false);
        let masuk = 0;
        let keluar = 0;
        if (internalTransfer) {
            if (props.bookKey === "petty-cash") {
                masuk = trx.arus !== "Masuk" ? nominal : 0;
                keluar = trx.arus === "Masuk" ? nominal : 0;
            } else if (props.bookKey === "neraca-besar") {
                const isOutFromBank = trx.arus !== "Masuk";
                runningKasBank += isOutFromBank ? -nominal : nominal;
                runningPettyCash += isOutFromBank ? nominal : -nominal;
            }
        } else {
            masuk = trx.arus === "Masuk" ? nominal : 0;
            keluar = trx.arus !== "Masuk" ? nominal : 0;
            if (props.bookKey === "neraca-besar") {
                const delta = masuk - keluar;
                if (isPettyCashMethod(trx.metode_bayar) || trx.kategori === "Petty Cash") {
                    runningPettyCash += delta;
                } else {
                    runningKasBank += delta;
                }
            }
        }
        runningSaldo += masuk - keluar;
        const displayMasuk = internalTransfer && props.bookKey === "neraca-besar"
            ? (trx.arus === "Masuk" ? nominal : 0)
            : masuk;
        const displayKeluar = internalTransfer && props.bookKey === "neraca-besar"
            ? (trx.arus !== "Masuk" ? nominal : 0)
            : keluar;
        return {
            ...trx,
            _masuk: masuk,
            _keluar: keluar,
            _displayMasuk: displayMasuk,
            _displayKeluar: displayKeluar,
            _isInternalTransfer: internalTransfer && props.bookKey === "neraca-besar",
            _saldo: runningSaldo,
            _saldoKasBank: runningKasBank,
            _saldoPettyCash: runningPettyCash,
        };
    });
    return annotateBookBatchRows(ledgerRows);
});

const saldoAkhir = computed(() => openingBalance.value + totalMasuk.value - totalKeluar.value);

const totalMasuk = computed(() =>
    isLedgerBook.value
        ? filteredTransactions.value.reduce((sum, t) => sum + (Number(t._masuk) || 0), 0)
        : filteredTransactions.value
              .filter((t) => t.arus === "Masuk")
              .reduce((sum, t) => sum + (Number(t.nominal) || 0), 0)
);

const totalKeluar = computed(() =>
    isLedgerBook.value
        ? filteredTransactions.value.reduce((sum, t) => sum + (Number(t._keluar) || 0), 0)
        : filteredTransactions.value
              .filter((t) => t.arus !== "Masuk")
              .reduce((sum, t) => sum + (Number(t.nominal) || 0), 0)
);

const totalNominal = computed(() =>
    filteredTransactions.value.reduce((sum, t) => sum + (Number(t.nominal) || 0), 0)
);

function getCategoryBadgeClass(kategori) {
    const map = {
        "Bahan Baku": "bg-emerald-50 text-emerald-800",
        Operasional: "bg-indigo-50 text-indigo-800",
        "Insentif Fasilitas": "bg-sky-50 text-sky-800",
        "Gaji Pengawas Gizi": "bg-teal-50 text-teal-800",
        "Gaji Pengawas Keuangan": "bg-amber-50 text-amber-800",
        "Dana Bantuan Pemerintah": "bg-purple-50 text-purple-800",
    };
    return map[kategori] || "bg-blue-50 text-blue-800";
}

function getCategoryBadgesForTrx(trx) {
    if (!trx) return [];
    const kat = String(trx.kategori || "Operasional");
    const ket = String(trx.keterangan || "");
    const tipe = String(trx.snapshot_supplier?.tipe || "");
    const pList = Array.isArray(trx.snapshot_supplier?.penerima_list) ? trx.snapshot_supplier.penerima_list : [];

    if (kat === "Petty Cash") {
        return [
            { label: "Operasional", cls: "bg-indigo-50 text-indigo-800" },
            { label: "Petty Cash", cls: "bg-teal-50 text-teal-800" },
        ];
    }

    const isGajiRelawan = kat === "Gaji Relawan" || ket.includes("[REF:GAJI-PETUGAS:") || tipe === "gaji_petugas";
    const isInsentifPic = kat === "Insentif PIC PM" || ket.includes("[REF:INSENTIF-KPM:") || tipe === "insentif_kpm";

    if (isGajiRelawan) {
        return [
            { label: "Operasional", cls: "bg-indigo-50 text-indigo-800" },
            { label: "Gaji Relawan", cls: "bg-cyan-50 text-cyan-800" },
        ];
    }

    if (isInsentifPic) {
        const badges = [{ label: "Operasional", cls: "bg-indigo-50 text-indigo-800" }];
        if (pList.length > 0) {
            const hasSekolah = pList.some((p) => p.satuan_pm !== "PM" && !String(p.jabatan || "").toLowerCase().includes("posyandu"));
            const hasPosyandu = pList.some((p) => p.satuan_pm === "PM" || String(p.jabatan || "").toLowerCase().includes("posyandu"));
            if (hasSekolah) badges.push({ label: "Insentif Satuan Pendidikan", cls: "bg-rose-50 text-rose-800" });
            if (hasPosyandu) badges.push({ label: "Insentif Satuan Posyandu", cls: "bg-purple-50 text-purple-800" });
            if (!hasSekolah && !hasPosyandu) badges.push({ label: "Insentif PIC PM", cls: "bg-rose-50 text-rose-800" });
        } else {
            badges.push({ label: "Insentif Satuan Pendidikan", cls: "bg-rose-50 text-rose-800" });
            badges.push({ label: "Insentif Satuan Posyandu", cls: "bg-purple-50 text-purple-800" });
        }
        return badges;
    }

    if (kat === "Operasional") {
        const badges = [{ label: "Operasional", cls: "bg-indigo-50 text-indigo-800" }];
        const subJenis =
            trx.jenis_transaksi ||
            trx.snapshot_supplier?.jenis_transaksi ||
            (KEUANGAN_OPERASIONAL_SUB_LIST.includes(trx.nama_transaksi) ? trx.nama_transaksi : "");
        if (subJenis) {
            badges.push({ label: subJenis, cls: "bg-slate-100 text-slate-700" });
        }
        return badges;
    }

    return [{ label: kat, cls: getCategoryBadgeClass(kat) }];
}

function getCategoryTextForExport(trx) {
    return getCategoryBadgesForTrx(trx)
        .map((b) => b.label)
        .join(" / ");
}

function formatMetodeBayar(trx) {
    if (!trx) return "Kas Bank";
    const raw = String(trx.metode_bayar || "").trim();
    if (raw) {
        const m = raw.toLowerCase();
        if (m.includes("petty") || m.includes("kecil")) return "Petty Cash";
        return "Kas Bank";
    }
    if (trx.kategori === "Petty Cash") return "Petty Cash";
    return "Kas Bank";
}

function openDetail(trx) {
    selectedTrx.value = trx;
    showDetailModal.value = true;
}

function getPeriodSubtitle() {
    if (isFilterAllTime.value) return "Semua Periode / Semua Waktu";
    const s = filterStartDate.value ? formatTanggalIndo(filterStartDate.value) : "-";
    const e = filterEndDate.value ? formatTanggalIndo(filterEndDate.value) : s;
    return s === e ? `Tanggal: ${s}` : `Rentang: ${s} s/d ${e}`;
}

function getExportWitaTimestamp() {
    const now = new Date();
    const dd = String(now.getDate()).padStart(2, "0");
    const mm = String(now.getMonth() + 1).padStart(2, "0");
    const yyyy = now.getFullYear();
    const hh = String(now.getHours()).padStart(2, "0");
    const min = String(now.getMinutes()).padStart(2, "0");
    return `${dd}-${mm}-${yyyy} ${hh}:${min} WITA`;
}

function triggerBlobDownload(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function handleExportExcel() {
    if (filteredTransactions.value.length === 0) {
        toast.warning("Tidak ada transaksi berhasil pada filter saat ini untuk diekspor.");
        return;
    }
    const okLogo = await confirmLogoWarningIfNeeded();
    if (!okLogo) return;

    isExporting.value = true;
    try {
        const kopConfig = getActiveKopConfig(props.kopDokumen);
        const kopLogos = await resolveKopLogosForExport(kopConfig, activeBook.value.fullTitle);

        const workbook = new ExcelJS.Workbook();
        const sheet = workbook.addWorksheet(activeBook.value.title.substring(0, 31));

        const ledger = isLedgerBook.value;
        const isNeraca = props.bookKey === "neraca-besar";
        const showMetode = props.bookKey !== "petty-cash";

        const colWidths = [];
        colWidths.push(
            { width: 6 },   // No
            { width: 15 },  // Tanggal Pesan
            { width: 16 },  // Tanggal Kedatangan
            { width: 15 },  // Tanggal Bayar
            { width: 22 },  // No. Transaksi
            { width: 38 },  // Nama Barang/Bahan & Keterangan
            { width: 12 },  // Volume
            { width: 24 },  // Kategori
            { width: 10 },  // Arus
        );
        if (showMetode) colWidths.push({ width: 13 }); // Metode
        colWidths.push({ width: 11 }); // Jenis (Tunggal / Multi)
        colWidths.push(
            { width: 20 },  // Supplier / Penerima
            { width: 11 },  // Sumber
        );
        if (ledger) {
            colWidths.push({ width: 16 }, { width: 16 }, { width: 18 }); // Masuk, Keluar, Saldo
            if (isNeraca) {
                colWidths.push({ width: 18 }, { width: 18 }); // Saldo Kas Bank, Saldo Petty Cash
            }
        } else {
            colWidths.push({ width: 18 }); // Nominal
        }

        const totalCols = colWidths.length;
        const colLetter = (n) => {
            let s = "";
            while (n > 0) {
                const m = (n - 1) % 26;
                s = String.fromCharCode(65 + m) + s;
                n = Math.floor((n - 1) / 26);
            }
            return s;
        };
        const kopEndCol = colLetter(totalCols - 1);
        const sheetEndCol = colLetter(totalCols);

        sheet.columns = colWidths;

        // Kop Surat Resmi
        if (kopLogos.kiri?.rawBase64 && !kopLogos.kiri?.isBlank) {
            const leftId = workbook.addImage({
                base64: kopLogos.kiri.rawBase64,
                extension: kopLogos.kiri.extension || "png",
            });
            sheet.addImage(leftId, { tl: { col: 0.25, row: 0.25 }, ext: { width: 58, height: 58 } });
        }
        if (kopLogos.kanan?.rawBase64 && !kopLogos.kanan?.isBlank) {
            const rightId = workbook.addImage({
                base64: kopLogos.kanan.rawBase64,
                extension: kopLogos.kanan.extension || "png",
            });
            sheet.addImage(rightId, { tl: { col: totalCols - 1.25, row: 0.25 }, ext: { width: 58, height: 58 } });
        }

        const sppgTitle = formatSppgTitleCase(
            kopConfig.nama_unit || props.unitSppg?.nama || "SPPG"
        );
        const instansi1 = String(
            kopConfig.nama_instansi_1 || props.unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)"
        ).toUpperCase();
        const instansi2 = String(
            kopConfig.nama_instansi_2 || props.unitSppg?.nama_yayasan || ""
        ).toUpperCase();
        const alamatLine = String(
            kopConfig.alamat_lengkap || props.unitSppg?.alamat_lengkap || ""
        ).trim();
        const contactParts = [
            kopConfig.telepon || props.unitSppg?.telepon ? `Telp: ${kopConfig.telepon || props.unitSppg?.telepon}` : "",
            kopConfig.email || props.unitSppg?.email ? `Email: ${kopConfig.email || props.unitSppg?.email}` : "",
        ].filter(Boolean);
        const contactLine = contactParts.join(" | ");

        sheet.mergeCells(`B1:${kopEndCol}1`);
        sheet.getCell("B1").value = instansi1;
        sheet.getCell("B1").font = { name: "Arial", size: 12, bold: true };
        sheet.getCell("B1").alignment = { horizontal: "center", vertical: "middle" };

        if (instansi2) {
            sheet.mergeCells(`B2:${kopEndCol}2`);
            sheet.getCell("B2").value = instansi2;
            sheet.getCell("B2").font = { name: "Arial", size: 11, bold: true };
            sheet.getCell("B2").alignment = { horizontal: "center", vertical: "middle" };
        }

        if (alamatLine) {
            sheet.mergeCells(`B3:${kopEndCol}3`);
            sheet.getCell("B3").value = alamatLine;
            sheet.getCell("B3").font = { name: "Arial", size: 9 };
            sheet.getCell("B3").alignment = { horizontal: "center", vertical: "middle" };
        }

        if (contactLine) {
            sheet.mergeCells(`B4:${kopEndCol}4`);
            sheet.getCell("B4").value = contactLine;
            sheet.getCell("B4").font = { name: "Arial", size: 8.5, italic: true };
            sheet.getCell("B4").alignment = { horizontal: "center", vertical: "middle" };
        }

        for (let c = 1; c <= totalCols; c++) {
            sheet.getCell(5, c).border = { bottom: { style: "double", color: { argb: "FF1E293B" } } };
        }

        sheet.mergeCells(`A6:${sheetEndCol}6`);
        sheet.getCell("A6").value = activeBook.value.fullTitle.toUpperCase();
        sheet.getCell("A6").font = { name: "Arial", size: 12, bold: true };
        sheet.getCell("A6").alignment = { horizontal: "center", vertical: "middle" };

        sheet.mergeCells(`A7:${sheetEndCol}7`);
        sheet.getCell("A7").value = getPeriodSubtitle();
        sheet.getCell("A7").font = { name: "Arial", size: 10, italic: true };
        sheet.getCell("A7").alignment = { horizontal: "center", vertical: "middle" };

        let headerRowIdx = 9;
        if (ledger) {
            sheet.mergeCells(`A8:${sheetEndCol}8`);
            const summaryText = isNeraca
                ? `Saldo Awal: ${props.formatRupiah(openingBalance.value)}   |   Kas Bank: ${props.formatRupiah(neracaKasBankSaldo.value)}   |   Petty Cash: ${props.formatRupiah(neracaPettyCashSaldo.value)}   |   Masuk: ${props.formatRupiah(totalMasuk.value)}   |   Keluar: ${props.formatRupiah(totalKeluar.value)}   |   Saldo Akhir: ${props.formatRupiah(saldoAkhir.value)}`
                : `Saldo Awal Petty Cash: ${props.formatRupiah(openingBalance.value)}   |   Total Masuk: ${props.formatRupiah(totalMasuk.value)}   |   Total Keluar: ${props.formatRupiah(totalKeluar.value)}   |   Saldo Akhir: ${props.formatRupiah(saldoAkhir.value)}`;
            sheet.getCell("A8").value = summaryText;
            sheet.getCell("A8").font = { name: "Arial", size: 9, bold: true, color: { argb: "FF0F172A" } };
            sheet.getCell("A8").alignment = { horizontal: "center", vertical: "middle" };
            sheet.getCell("A8").fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FFF8FAFC" } };
            sheet.getRow(8).height = 22;
            headerRowIdx = 10;
        }

        const headers = [
            "No",
            "Tanggal Pesan",
            "Tanggal Kedatangan",
            "Tanggal Bayar",
            "No. Transaksi",
            "Nama Barang/Bahan & Keterangan",
            "Volume",
            "Kategori",
            "Arus",
        ];
        if (showMetode) headers.push("Metode");
        headers.push("Jenis", "Supplier / Penerima", "Sumber");
        if (ledger) {
            headers.push("Masuk (Rp)", "Keluar (Rp)", "Saldo (Rp)");
            if (isNeraca) headers.push("Saldo Kas Bank (Rp)", "Saldo Petty Cash (Rp)");
        } else {
            headers.push("Nominal (Rp)");
        }

        const jenisColIdx = showMetode ? 10 : 9;
        const numericStartIdx = showMetode ? 13 : 12;
        const headerRow = sheet.getRow(headerRowIdx);
        headers.forEach((h, i) => {
            const cell = headerRow.getCell(i + 1);
            cell.value = h;
            cell.font = { name: "Arial", size: 9.5, bold: true, color: { argb: "FFFFFFFF" } };
            cell.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF1E293B" } };
            const isCenter = i === 0 || i === 6 || i === 8 || (showMetode && i === 9) || i === jenisColIdx || i === numericStartIdx - 1;
            cell.alignment = { horizontal: i >= numericStartIdx ? "right" : (isCenter ? "center" : "left"), vertical: "middle", wrapText: true };
            cell.border = {
                top: { style: "thin" },
                left: { style: "thin" },
                bottom: { style: "thin" },
                right: { style: "thin" },
            };
        });
        headerRow.height = 26;

        filteredTransactions.value.forEach((trx, idx) => {
            const r = sheet.getRow(headerRowIdx + 1 + idx);
            const isSimp = KEUANGAN_SIMPLIFIED_KATEGORI.includes(trx.kategori) || SIMPLIFIED_CATEGORIES.includes(trx.kategori);
            const ketClean = trx.keterangan && trx.keterangan !== "-"
                ? String(trx.keterangan).replace(/\s*\[REF:[^\]]+\]/g, "").trim()
                : "";
            const woLine = trx.work_order?.nomor_wo ? `[${trx.work_order.nomor_wo}]` : "";
            const mutasiLine = trx._isInternalTransfer ? "[Mutasi Kas Antar Rekening]" : "";
            const extraLines = [woLine, mutasiLine, ketClean].filter(Boolean).join(" ");
            const namaFull = extraLines ? `${trx.nama_transaksi}\n${extraLines}` : (trx.nama_transaksi || "-");
            const volText = !isSimp && trx.satuan && trx.satuan !== "-" && (trx.volume || trx.qty)
                ? `${trx.volume || trx.qty} ${trx.satuan}`
                : "-";
            const vendorText = !isSimp ? (trx.vendor || "-") : (trx.vendor && trx.vendor !== "-" ? trx.vendor : "-");

            const baseVals = [
                trx._displayNo || (idx + 1),
                trx.tanggal_pesanan ? formatTanggalIndo(trx.tanggal_pesanan) : (trx.tanggal ? formatTanggalIndo(trx.tanggal) : "-"),
                !isSimp && trx.tanggal_kedatangan ? formatTanggalIndo(trx.tanggal_kedatangan) : "-",
                trx.tanggal ? formatTanggalIndo(trx.tanggal) : "-",
                trx.nomor_transaksi || "-",
                namaFull,
                volText,
                getCategoryTextForExport(trx),
                trx.arus === "Masuk" ? "Masuk" : "Keluar",
            ];
            if (showMetode) baseVals.push(formatMetodeBayar(trx));
            baseVals.push(trx._jenisLabel || "Tunggal", vendorText, trx.source_type === "manual" ? "Manual" : "PO Menu");

            const vals = ledger
                ? [
                      ...baseVals,
                      Number(trx._displayMasuk ?? trx._masuk ?? 0),
                      Number(trx._displayKeluar ?? trx._keluar ?? 0),
                      Number(trx._saldo || 0),
                      ...(isNeraca ? [Number(trx._saldoKasBank || 0), Number(trx._saldoPettyCash || 0)] : []),
                  ]
                : [...baseVals, Number(trx.nominal || 0)];

            vals.forEach((v, colIdx) => {
                const c = r.getCell(colIdx + 1);
                c.value = v;
                c.font = { name: "Arial", size: 9 };
                const isCenter = colIdx === 0 || colIdx === 6 || colIdx === 8 || (showMetode && colIdx === 9) || colIdx === jenisColIdx || colIdx === numericStartIdx - 1;
                c.alignment = {
                    horizontal: colIdx >= numericStartIdx ? "right" : (isCenter ? "center" : "left"),
                    vertical: colIdx === jenisColIdx ? "middle" : "top",
                    wrapText: true,
                };
                if (colIdx >= numericStartIdx) {
                    c.numFmt = "#,##0";
                    c.font = { name: "Arial", size: 9, bold: true };
                }
                c.border = {
                    top: { style: "thin", color: { argb: "FFE2E8F0" } },
                    left: { style: "thin", color: { argb: "FFE2E8F0" } },
                    bottom: { style: "thin", color: { argb: "FFE2E8F0" } },
                    right: { style: "thin", color: { argb: "FFE2E8F0" } },
                };
            });
        });

        // Merge seluruh kolom sesi (No, Tanggal, No. Transaksi, Kategori, Arus, Metode, Jenis, Supplier, Sumber) untuk transaksi Multi
        const mergeColIndices = [0, 1, 2, 3, 4, 7, 8];
        if (showMetode) mergeColIndices.push(9);
        mergeColIndices.push(jenisColIdx, numericStartIdx - 2, numericStartIdx - 1);
        filteredTransactions.value.forEach((trx, idx) => {
            if (trx._isBatchFirst && trx._batchSpan > 1) {
                const startRow = headerRowIdx + 1 + idx;
                const endRow = startRow + trx._batchSpan - 1;
                mergeColIndices.forEach((colIdx0) => {
                    const colL = colLetter(colIdx0 + 1);
                    sheet.mergeCells(`${colL}${startRow}:${colL}${endRow}`);
                });
            }
        });

        const summaryStart = headerRowIdx + 1 + filteredTransactions.value.length;
        const totalRow = sheet.getRow(summaryStart);
        const mergeEndCol = colLetter(numericStartIdx);
        sheet.mergeCells(`A${summaryStart}:${mergeEndCol}${summaryStart}`);
        if (ledger) {
            totalRow.getCell(1).value = `TOTAL (${filteredTransactions.value.length} Transaksi Berhasil)`;
            totalRow.getCell(1).font = { name: "Arial", size: 9.5, bold: true };
            totalRow.getCell(1).alignment = { horizontal: "right", vertical: "middle" };
            const summaryNums = isNeraca
                ? [totalMasuk.value, totalKeluar.value, saldoAkhir.value, neracaKasBankSaldo.value, neracaPettyCashSaldo.value]
                : [totalMasuk.value, totalKeluar.value, saldoAkhir.value];
            summaryNums.forEach((val, offset) => {
                const cell = totalRow.getCell(numericStartIdx + 1 + offset);
                cell.value = val;
                cell.numFmt = "#,##0";
                cell.font = { name: "Arial", size: 10, bold: true };
                cell.alignment = { horizontal: "right", vertical: "middle" };
            });
        } else {
            totalRow.getCell(1).value = `TOTAL (${filteredTransactions.value.length} Transaksi Berhasil)  |  Masuk: ${props.formatRupiah(totalMasuk.value)}  |  Keluar: ${props.formatRupiah(totalKeluar.value)}`;
            totalRow.getCell(1).font = { name: "Arial", size: 9.5, bold: true };
            totalRow.getCell(1).alignment = { horizontal: "right", vertical: "middle" };
            totalRow.getCell(numericStartIdx + 1).value = totalNominal.value;
            totalRow.getCell(numericStartIdx + 1).numFmt = "#,##0";
            totalRow.getCell(numericStartIdx + 1).font = { name: "Arial", size: 10, bold: true };
            totalRow.getCell(numericStartIdx + 1).alignment = { horizontal: "right", vertical: "middle" };
        }
        for (let c = 1; c <= totalCols; c++) {
            totalRow.getCell(c).fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FFF1F5F9" } };
            totalRow.getCell(c).border = {
                top: { style: "medium" },
                left: { style: "thin" },
                bottom: { style: "medium" },
                right: { style: "thin" },
            };
        }
        totalRow.height = 24;

        // Tanda Tangan
        const ttdStart = summaryStart + 2;
        sheet.mergeCells(`B${ttdStart}:D${ttdStart}`);
        sheet.getCell(`B${ttdStart}`).value = "Mengetahui,\nKepala SPPG";
        sheet.getCell(`B${ttdStart}`).font = { name: "Arial", size: 9.5 };
        sheet.getCell(`B${ttdStart}`).alignment = { horizontal: "center", vertical: "top", wrapText: true };

        sheet.mergeCells(`H${ttdStart}:J${ttdStart}`);
        sheet.getCell(`H${ttdStart}`).value = "Dibuat Oleh,\nPengawas Keuangan";
        sheet.getCell(`H${ttdStart}`).font = { name: "Arial", size: 9.5 };
        sheet.getCell(`H${ttdStart}`).alignment = { horizontal: "center", vertical: "top", wrapText: true };

        const nameRowIdx = ttdStart + 4;
        sheet.mergeCells(`B${nameRowIdx}:D${nameRowIdx}`);
        sheet.getCell(`B${nameRowIdx}`).value = props.pejabatSppg?.kepala_sppg || "........................................";
        sheet.getCell(`B${nameRowIdx}`).font = { name: "Arial", size: 9.5, bold: true, underline: true };
        sheet.getCell(`B${nameRowIdx}`).alignment = { horizontal: "center" };

        sheet.mergeCells(`H${nameRowIdx}:J${nameRowIdx}`);
        sheet.getCell(`H${nameRowIdx}`).value = props.pejabatSppg?.pengawas_keuangan || "........................................";
        sheet.getCell(`H${nameRowIdx}`).font = { name: "Arial", size: 9.5, bold: true, underline: true };
        sheet.getCell(`H${nameRowIdx}`).alignment = { horizontal: "center" };

        const buffer = await workbook.xlsx.writeBuffer();
        const filename = formatKeuanganExportFilename(
            activeBook.value.filePrefix,
            props.unitSppg,
            isFilterAllTime.value ? getTodayDateString() : filterStartDate.value,
            isFilterAllTime.value ? getTodayDateString() : filterEndDate.value,
            "xlsx"
        );
        triggerBlobDownload(
            new Blob([buffer], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" }),
            filename
        );
        toast.success(`Berhasil mengekspor ${filename}`);
    } catch (err) {
        console.error(err);
        toast.error("Gagal mengekspor Excel.");
    } finally {
        isExporting.value = false;
    }
}

async function handleDownloadRowBukti(trx) {
    const docs = Object.entries(trx?.bukti_dokumen || {}).filter(([, d]) => d && (d.download_url || d.url || d.path));
    if (docs.length === 0) {
        toast.warning("Tidak ada file bukti transaksi terlampir.");
        return;
    }

    if (docs.length === 1) {
        const [slotKey, docObj] = docs[0];
        const a = document.createElement("a");
        a.href = docObj.download_url || docObj.url || docObj.path;
        a.download = docObj.name || `Bukti_${trx.nomor_transaksi || "TRX"}_${slotKey}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        return;
    }

    isExporting.value = true;
    try {
        const urls = docs.map(([, docObj]) => docObj.url || docObj.download_url || docObj.path).filter(Boolean);
        const mergedBytes = await mergePdfBuffersAndUrls(null, urls);
        const safeNo = String(trx.nomor_transaksi || "TRX").replace(/[^a-zA-Z0-9_-]/g, "_");
        triggerBlobDownload(
            new Blob([mergedBytes], { type: "application/pdf" }),
            `Bukti_${safeNo}.pdf`
        );
        toast.success(`Berhasil mengunduh gabungan bukti ${trx.nomor_transaksi || ""}`);
    } catch (err) {
        console.error(err);
        toast.error(err?.message || "Gagal mengunduh berkas bukti transaksi.");
    } finally {
        isExporting.value = false;
    }
}

async function handleExportPdf(includeBukti = false) {
    if (filteredTransactions.value.length === 0) {
        toast.warning("Tidak ada transaksi berhasil pada filter saat ini untuk diekspor.");
        return;
    }
    const okLogo = await confirmLogoWarningIfNeeded();
    if (!okLogo) return;

    isExporting.value = true;
    try {
        const kopConfig = getActiveKopConfig(props.kopDokumen);
        const kopLogos = await resolveKopLogosForExport(kopConfig, activeBook.value.fullTitle);
        const leftDataUrl = kopLogos.kiri?.dataUrl && !kopLogos.kiri?.isBlank
            ? await downscaleLogoForPdf(kopLogos.kiri.dataUrl, 110)
            : null;
        const rightDataUrl = kopLogos.kanan?.dataUrl && !kopLogos.kanan?.isBlank
            ? await downscaleLogoForPdf(kopLogos.kanan.dataUrl, 110)
            : null;

        const doc = new jsPDF({ orientation: "landscape", unit: "mm", format: "a4", compress: true });
        const pageWidth = doc.internal.pageSize.getWidth();
        const pageHeight = doc.internal.pageSize.getHeight();
        const marginX = 14;

        // Kop Surat Resmi
        if (leftDataUrl) {
            doc.addImage(leftDataUrl, "PNG", marginX, 9, 17, 17);
        }
        if (rightDataUrl) {
            doc.addImage(rightDataUrl, "PNG", pageWidth - marginX - 17, 9, 17, 17);
        }

        const sppgTitle = formatSppgTitleCase(
            kopConfig.nama_unit || props.unitSppg?.nama || "SPPG"
        );
        const instansi1 = String(
            kopConfig.nama_instansi_1 || props.unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)"
        ).toUpperCase();
        const instansi2 = String(
            kopConfig.nama_instansi_2 || props.unitSppg?.nama_yayasan || ""
        ).toUpperCase();
        const alamatLine = String(
            kopConfig.alamat_lengkap || props.unitSppg?.alamat_lengkap || ""
        ).trim();
        const contactParts = [
            kopConfig.telepon || props.unitSppg?.telepon ? `Telp: ${kopConfig.telepon || props.unitSppg?.telepon}` : "",
            kopConfig.email || props.unitSppg?.email ? `Email: ${kopConfig.email || props.unitSppg?.email}` : "",
        ].filter(Boolean);
        const contactLine = contactParts.join(" | ");

        doc.setFont("helvetica", "bold");
        doc.setFontSize(11.5);
        doc.text(instansi1, pageWidth / 2, 13, { align: "center" });
        let currY = 17.5;
        if (instansi2) {
            doc.setFontSize(10.5);
            doc.text(instansi2, pageWidth / 2, currY, { align: "center" });
            currY += 4.5;
        }
        if (alamatLine) {
            doc.setFont("helvetica", "normal");
            doc.setFontSize(8.5);
            doc.text(alamatLine, pageWidth / 2, currY, { align: "center" });
            currY += 4;
        }
        if (contactLine) {
            doc.setFont("helvetica", "italic");
            doc.setFontSize(8);
            doc.text(contactLine, pageWidth / 2, currY, { align: "center" });
        }

        const kopBottomY = Math.max(29, currY + 3);
        doc.setDrawColor(30, 41, 59);
        doc.setLineWidth(0.6);
        doc.line(marginX, kopBottomY, pageWidth - marginX, kopBottomY);
        doc.setLineWidth(0.2);
        doc.line(marginX, kopBottomY + 1, pageWidth - marginX, kopBottomY + 1);

        // Judul Dokumen
        doc.setFont("helvetica", "bold");
        doc.setFontSize(12);
        doc.text(activeBook.value.fullTitle.toUpperCase(), pageWidth / 2, kopBottomY + 7.5, { align: "center" });

        doc.setFont("helvetica", "normal");
        doc.setFontSize(9);
        doc.text(getPeriodSubtitle(), pageWidth / 2, kopBottomY + 12.5, { align: "center" });

        const ledger = isLedgerBook.value;
        const isNeraca = props.bookKey === "neraca-besar";
        const showMetode = props.bookKey !== "petty-cash";

        let tableStartY = kopBottomY + 16;
        if (ledger) {
            const summaryLine = isNeraca
                ? `Saldo Awal: ${props.formatRupiah(openingBalance.value)}  |  Kas Bank: ${props.formatRupiah(neracaKasBankSaldo.value)}  |  Petty Cash: ${props.formatRupiah(neracaPettyCashSaldo.value)}  |  Masuk: ${props.formatRupiah(totalMasuk.value)}  |  Keluar: ${props.formatRupiah(totalKeluar.value)}  |  Saldo Akhir: ${props.formatRupiah(saldoAkhir.value)}`
                : `Saldo Awal Petty Cash: ${props.formatRupiah(openingBalance.value)}  |  Masuk: ${props.formatRupiah(totalMasuk.value)}  |  Keluar: ${props.formatRupiah(totalKeluar.value)}  |  Saldo Akhir: ${props.formatRupiah(saldoAkhir.value)}`;
            doc.setFillColor(248, 250, 252);
            doc.setDrawColor(226, 232, 240);
            doc.roundedRect(marginX, kopBottomY + 15, pageWidth - marginX * 2, 7.5, 1.5, 1.5, "FD");
            doc.setFont("helvetica", "bold");
            doc.setFontSize(7.8);
            doc.setTextColor(15, 23, 42);
            doc.text(summaryLine, pageWidth / 2, kopBottomY + 19.8, { align: "center" });
            tableStartY = kopBottomY + 25;
        }

        const rows = filteredTransactions.value.map((trx, idx) => {
            const isSimp = KEUANGAN_SIMPLIFIED_KATEGORI.includes(trx.kategori) || SIMPLIFIED_CATEGORIES.includes(trx.kategori);
            const ketClean = trx.keterangan && trx.keterangan !== "-"
                ? String(trx.keterangan).replace(/\s*\[REF:[^\]]+\]/g, "").trim()
                : "";
            const woLine = trx.work_order?.nomor_wo ? `[${trx.work_order.nomor_wo}]` : "";
            const extraLines = [woLine, ketClean].filter(Boolean).join(" ");
            const namaFull = extraLines ? `${trx.nama_transaksi}\n${extraLines}` : (trx.nama_transaksi || "-");
            const volText = !isSimp && trx.satuan && trx.satuan !== "-" && (trx.volume || trx.qty)
                ? `${trx.volume || trx.qty} ${trx.satuan}`
                : "-";
            const vendorText = trx.vendor && trx.vendor !== "-" ? trx.vendor : "-";

            const spanCell = (content, extraStyles = {}) =>
                trx._batchSpan > 1
                    ? { content, rowSpan: trx._batchSpan, styles: { valign: "middle", ...extraStyles } }
                    : content;

            const baseRow = [];
            if (trx._isBatchFirst) {
                baseRow.push(
                    spanCell(trx._displayNo || (idx + 1), { halign: "center" }),
                    spanCell(trx.tanggal_pesanan ? formatTanggalIndo(trx.tanggal_pesanan) : (trx.tanggal ? formatTanggalIndo(trx.tanggal) : "-")),
                    spanCell(!isSimp && trx.tanggal_kedatangan ? formatTanggalIndo(trx.tanggal_kedatangan) : "-"),
                    spanCell(trx.tanggal ? formatTanggalIndo(trx.tanggal) : "-"),
                    spanCell(trx.nomor_transaksi || "-"),
                );
            }
            baseRow.push(namaFull, volText);
            if (trx._isBatchFirst) {
                baseRow.push(
                    spanCell(getCategoryTextForExport(trx)),
                    spanCell(trx.arus === "Masuk" ? "Masuk" : "Keluar", { halign: "center" }),
                );
                if (showMetode) baseRow.push(spanCell(formatMetodeBayar(trx), { halign: "center" }));
                baseRow.push(
                    spanCell(trx._jenisLabel || (trx._batchSpan > 1 ? "Multi" : "Tunggal"), { halign: "center", fontStyle: "bold" }),
                    spanCell(vendorText),
                );
            }

            if (ledger) {
                const dm = trx._displayMasuk ?? trx._masuk ?? 0;
                const dk = trx._displayKeluar ?? trx._keluar ?? 0;
                const saldoCell = isNeraca
                    ? `${props.formatRupiah(trx._saldo || 0)}\nBank: ${props.formatRupiah(trx._saldoKasBank || 0)}\nPetty: ${props.formatRupiah(trx._saldoPettyCash || 0)}`
                    : props.formatRupiah(trx._saldo || 0);
                return [
                    ...baseRow,
                    dm > 0 ? props.formatRupiah(dm) + (trx._isInternalTransfer ? "\n(Mutasi Kas)" : "") : "-",
                    dk > 0 ? props.formatRupiah(dk) + (trx._isInternalTransfer ? "\n(Mutasi Kas)" : "") : "-",
                    saldoCell,
                ];
            }
            return [...baseRow, props.formatRupiah(trx.nominal)];
        });

        const pdfHead = [
            "No",
            "Tanggal Pesan",
            "Tanggal Kedatangan",
            "Tanggal Bayar",
            "No. Transaksi",
            "Nama Barang/Bahan & Keterangan",
            "Volume",
            "Kategori",
            "Arus",
        ];
        if (showMetode) pdfHead.push("Metode");
        pdfHead.push("Jenis", "Supplier / Penerima");
        if (ledger) {
            pdfHead.push("Masuk (Rp)", "Keluar (Rp)", "Saldo (Rp)");
        } else {
            pdfHead.push("Nominal (Rp)");
        }

        const pdfFootSpan = showMetode ? 12 : 11;
        const pdfColStyles = {
            0: { halign: "center", cellWidth: 7 },
            1: { cellWidth: 16 },
            2: { cellWidth: 16 },
            3: { cellWidth: 16 },
            4: { cellWidth: 21 },
            5: { cellWidth: "auto" },
            6: { halign: "center", cellWidth: 12 },
            7: { cellWidth: 20 },
            8: { halign: "center", cellWidth: 11 },
        };
        if (showMetode) {
            pdfColStyles[9] = { halign: "center", cellWidth: 13 };
            pdfColStyles[10] = { halign: "center", cellWidth: 12 };
            pdfColStyles[11] = { cellWidth: 19 };
            if (ledger) {
                pdfColStyles[12] = { halign: "right", cellWidth: 19 };
                pdfColStyles[13] = { halign: "right", cellWidth: 19 };
                pdfColStyles[14] = { halign: "right", cellWidth: isNeraca ? 26 : 20 };
            } else {
                pdfColStyles[12] = { halign: "right", cellWidth: 22 };
            }
        } else {
            pdfColStyles[9] = { halign: "center", cellWidth: 12 };
            pdfColStyles[10] = { cellWidth: 21 };
            if (ledger) {
                pdfColStyles[11] = { halign: "right", cellWidth: 21 };
                pdfColStyles[12] = { halign: "right", cellWidth: 21 };
                pdfColStyles[13] = { halign: "right", cellWidth: 22 };
            } else {
                pdfColStyles[11] = { halign: "right", cellWidth: 24 };
            }
        }

        const saldoFootText = isNeraca
            ? `${props.formatRupiah(saldoAkhir.value)}\nBank: ${props.formatRupiah(neracaKasBankSaldo.value)}\nPetty: ${props.formatRupiah(neracaPettyCashSaldo.value)}`
            : props.formatRupiah(saldoAkhir.value);

        autoTable(doc, {
            startY: tableStartY,
            margin: { left: marginX, right: marginX, bottom: 18 },
            head: [pdfHead],
            body: rows,
            foot: [
                ledger
                    ? [
                          {
                              content: `TOTAL (${filteredTransactions.value.length} Transaksi)`,
                              colSpan: pdfFootSpan,
                              styles: { halign: "right", fontStyle: "bold" },
                          },
                          {
                              content: props.formatRupiah(totalMasuk.value),
                              styles: { halign: "right", fontStyle: "bold" },
                          },
                          {
                              content: props.formatRupiah(totalKeluar.value),
                              styles: { halign: "right", fontStyle: "bold" },
                          },
                          {
                              content: saldoFootText,
                              styles: { halign: "right", fontStyle: "bold" },
                          },
                      ]
                    : [
                          {
                              content: `TOTAL (${filteredTransactions.value.length} Transaksi)  |  Masuk: ${props.formatRupiah(totalMasuk.value)}  |  Keluar: ${props.formatRupiah(totalKeluar.value)}`,
                              colSpan: pdfFootSpan,
                              styles: { halign: "right", fontStyle: "bold" },
                          },
                          {
                              content: props.formatRupiah(totalNominal.value),
                              styles: { halign: "right", fontStyle: "bold" },
                          },
                      ],
            ],
            styles: {
                font: "helvetica",
                fontSize: ledger ? 6.8 : 7.3,
                cellPadding: ledger ? 1.7 : 2,
                lineColor: [226, 232, 240],
                lineWidth: 0.2,
                textColor: [30, 41, 59],
            },
            headStyles: {
                fillColor: [30, 41, 59],
                textColor: [255, 255, 255],
                fontStyle: "bold",
                halign: "center",
            },
            footStyles: {
                fillColor: [241, 245, 249],
                textColor: [15, 23, 42],
            },
            columnStyles: pdfColStyles,
        });

        let finalY = (doc.lastAutoTable?.finalY || 120) + 10;
        if (finalY + 34 > pageHeight - 14) {
            doc.addPage();
            finalY = 20;
        }

        doc.setFont("helvetica", "normal");
        doc.setFontSize(9);
        const leftSignX = marginX + 38;
        const rightSignX = pageWidth - marginX - 38;
        doc.text("Mengetahui,", leftSignX, finalY, { align: "center" });
        doc.text("Kepala SPPG", leftSignX, finalY + 4.5, { align: "center" });
        doc.text("Dibuat Oleh,", rightSignX, finalY, { align: "center" });
        doc.text("Pengawas Keuangan", rightSignX, finalY + 4.5, { align: "center" });

        doc.setFont("helvetica", "bold");
        doc.text(props.pejabatSppg?.kepala_sppg || "........................................", leftSignX, finalY + 24, { align: "center" });
        doc.text(props.pejabatSppg?.pengawas_keuangan || "........................................", rightSignX, finalY + 24, { align: "center" });

        const totalPages = doc.internal.getNumberOfPages();
        const ts = getExportWitaTimestamp();
        for (let p = 1; p <= totalPages; p++) {
            doc.setPage(p);
            const pw = doc.internal.pageSize.getWidth();
            const ph = doc.internal.pageSize.getHeight();
            doc.setFont("helvetica", "italic");
            doc.setFontSize(7.5);
            doc.setTextColor(100, 116, 139);
            doc.text(`Dicetak melalui SIPEGE — ${sppgTitle} (${ts})`, marginX, ph - 8);
            doc.text(`Halaman ${p} dari ${totalPages}`, pw - marginX, ph - 8, { align: "right" });
        }

        const prefixLabel = includeBukti ? `${activeBook.value.filePrefix} & Bukti` : activeBook.value.filePrefix;
        const filename = formatKeuanganExportFilename(
            prefixLabel,
            props.unitSppg,
            isFilterAllTime.value ? getTodayDateString() : filterStartDate.value,
            isFilterAllTime.value ? getTodayDateString() : filterEndDate.value,
            "pdf"
        );

        if (includeBukti) {
            const buktiUrls = [];
            const seenBatchKeys = new Set();
            const seenUrls = new Set();
            for (const trx of filteredTransactions.value) {
                if (trx?._jenisLabel === "Multi" && trx?.batch_uuid) {
                    if (seenBatchKeys.has(trx.batch_uuid)) continue;
                    seenBatchKeys.add(trx.batch_uuid);
                }
                const docs = Object.entries(trx?.bukti_dokumen || {}).filter(([, d]) => d && (d.url || d.download_url || d.path));
                for (const [, docObj] of docs) {
                    const url = docObj.url || docObj.download_url || docObj.path;
                    if (url && !seenUrls.has(url)) {
                        seenUrls.add(url);
                        buktiUrls.push(url);
                    }
                }
            }
            if (buktiUrls.length > 0) {
                const baseBytes = doc.output("arraybuffer");
                const mergedBytes = await mergePdfBuffersAndUrls(baseBytes, buktiUrls);
                triggerBlobDownload(new Blob([mergedBytes], { type: "application/pdf" }), filename);
            } else {
                doc.save(filename);
            }
        } else {
            doc.save(filename);
        }
        toast.success(`Berhasil mengekspor ${filename}`);
    } catch (err) {
        console.error(err);
        toast.error("Gagal mengekspor PDF.");
    } finally {
        isExporting.value = false;
    }
}
</script>

<template>
    <div class="space-y-4">
        <!-- FILTER RENTANG WAKTU -->
        <PeriodDateFilterBar
            v-model:startDate="filterStartDate"
            v-model:endDate="filterEndDate"
            v-model:mode="filterDateMode"
            v-model:periodeId="filterPeriodeId"
            v-model:isAllTime="isFilterAllTime"
            :periodes="periodes"
            @change="handleDateFilterChange"
        />

        <!-- TOOLBAR: PENCARIAN + FILTER METODE + EXPORT EXCEL & PDF -->
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-full sm:w-72">
                    <Search class="h-3.5 w-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari transaksi, PO, supplier..."
                        class="h-10 w-full pl-8 pr-3 text-xs rounded-xl border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 shadow-2xs"
                    />
                </div>

                <div v-if="props.bookKey !== 'petty-cash'" class="relative inline-block">
                    <select
                        v-model="metodeFilter"
                        class="h-10 pl-3.5 pr-9 text-xs font-bold rounded-xl border border-slate-300 bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-primary/20 cursor-pointer shadow-2xs appearance-none min-w-[155px]"
                    >
                        <option value="semua">Semua Metode</option>
                        <option value="Kas Bank">Kas Bank</option>
                        <option value="Petty Cash">Petty Cash</option>
                    </select>
                    <ChevronDown class="h-3.5 w-3.5 text-slate-500 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                </div>

                <button
                    v-if="searchQuery || (props.bookKey !== 'petty-cash' && metodeFilter !== 'semua')"
                    type="button"
                    @click="searchQuery = ''; metodeFilter = 'semua'"
                    class="h-10 px-3 text-xs font-bold text-slate-500 hover:text-slate-800 rounded-xl hover:bg-slate-100 transition-colors flex items-center gap-1 cursor-pointer"
                    title="Reset Filter"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                    <span>Reset</span>
                </button>
            </div>

            <!-- Tombol Dropdown Export (Excel & PDF) -->
            <div class="relative inline-block text-left shrink-0 self-end sm:self-auto">
                <button
                    type="button"
                    @click="showExportDropdown = !showExportDropdown"
                    :disabled="isExporting"
                    class="h-10 px-3.5 text-xs font-semibold rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 shadow-2xs flex items-center gap-1.5 cursor-pointer transition-colors disabled:opacity-50"
                >
                    <Download class="h-3.5 w-3.5 text-emerald-600" />
                    <span>Export</span>
                    <ChevronDown class="h-3.5 w-3.5 text-slate-400" />
                </button>

                <div
                    v-if="showExportDropdown"
                    class="absolute right-0 mt-1.5 w-52 rounded-2xl bg-white shadow-xl border border-slate-200 py-1.5 z-50 animate-in fade-in slide-in-from-top-2 duration-150"
                    @mouseleave="showExportDropdown = false"
                >
                    <button
                        type="button"
                        @click="handleExportExcel(); showExportDropdown = false;"
                        :disabled="isExporting"
                        class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 flex items-center gap-2.5 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <div class="p-1.5 rounded-lg bg-emerald-100 text-emerald-700">
                            <FileSpreadsheet class="h-4 w-4" />
                        </div>
                        <span>Export Excel</span>
                    </button>
                    <button
                        type="button"
                        @click="handleExportPdf(false); showExportDropdown = false;"
                        :disabled="isExporting"
                        class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-rose-50 hover:text-rose-800 flex items-center gap-2.5 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <div class="p-1.5 rounded-lg bg-rose-100 text-rose-700">
                            <FileText class="h-4 w-4" />
                        </div>
                        <span>Export PDF</span>
                    </button>
                    <button
                        type="button"
                        @click="handleExportPdf(true); showExportDropdown = false;"
                        :disabled="isExporting"
                        class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-sky-50 hover:text-sky-800 flex items-center gap-2.5 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <div class="p-1.5 rounded-lg bg-sky-100 text-sky-700">
                            <Download class="h-4 w-4" />
                        </div>
                        <span>Export PDF &amp; Bukti</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- TABEL TRANSAKSI BERHASIL -->
        <Card class="overflow-hidden border border-slate-200 shadow-xs">
            <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <div class="p-2 rounded-xl bg-emerald-100 text-emerald-700 shrink-0">
                        <BookOpen class="h-4 w-4" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-sm font-extrabold text-slate-900">{{ activeBook.fullTitle }}</h3>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                                {{ filteredTransactions.length }} Transaksi Berhasil
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">{{ activeBook.description }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span v-if="isLedgerBook" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-800 font-bold border border-slate-200">
                        Saldo Awal: {{ formatRupiah(openingBalance) }}
                    </span>
                    <span v-if="props.bookKey === 'neraca-besar'" class="px-2.5 py-1 rounded-lg bg-blue-50 text-blue-800 font-bold border border-blue-200/80">
                        Kas Bank: {{ formatRupiah(neracaKasBankSaldo) }}
                    </span>
                    <span v-if="props.bookKey === 'neraca-besar'" class="px-2.5 py-1 rounded-lg bg-teal-50 text-teal-800 font-bold border border-teal-200/80">
                        Petty Cash: {{ formatRupiah(neracaPettyCashSaldo) }}
                    </span>
                    <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 font-bold">
                        Masuk: {{ formatRupiah(totalMasuk) }}
                    </span>
                    <span class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-800 font-bold">
                        Keluar: {{ formatRupiah(totalKeluar) }}
                    </span>
                    <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-extrabold">
                        {{ isLedgerBook ? `Saldo: ${formatRupiah(saldoAkhir)}` : `Total: ${formatRupiah(totalNominal)}` }}
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse min-w-[1000px]">
                    <thead class="bg-slate-50 text-slate-700 font-extrabold uppercase text-[10.5px] border-b border-slate-200">
                        <tr>
                            <th class="p-3.5 text-center w-12">No</th>
                            <th class="p-3.5 whitespace-nowrap">Tanggal</th>
                            <th class="p-3.5 whitespace-nowrap">No. Transaksi</th>
                            <th class="p-3.5">Nama Barang/Bahan</th>
                            <th class="p-3.5 text-center">Volume</th>
                            <th class="p-3.5 text-center">Kategori</th>
                            <th class="p-3.5 text-center">Arus</th>
                            <th class="p-3.5 text-center">PO</th>
                            <th v-if="props.bookKey !== 'petty-cash'" class="p-3.5 text-center whitespace-nowrap">Metode</th>
                            <th class="p-3.5 text-center whitespace-nowrap">Jenis</th>
                            <th v-if="isLedgerBook" class="p-3.5 text-right whitespace-nowrap text-emerald-700">Masuk (Rp)</th>
                            <th v-if="isLedgerBook" class="p-3.5 text-right whitespace-nowrap text-rose-700">Keluar (Rp)</th>
                            <th v-if="isLedgerBook" class="p-3.5 text-right whitespace-nowrap">Saldo (Rp)</th>
                            <th v-else class="p-3.5 text-right whitespace-nowrap">Nominal (Rp)</th>
                            <th class="p-3.5">Supplier</th>
                            <th class="p-3.5 text-center">Sumber</th>
                            <th class="p-3.5 text-center">Status</th>
                            <th class="p-3.5 text-center">Bukti</th>
                            <th class="p-3.5 text-center w-24">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr
                            v-for="(trx, idx) in filteredTransactions"
                            :key="trx.id || idx"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <!-- 1. No (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center font-bold text-slate-400 align-middle">
                                {{ trx._displayNo || (idx + 1) }}
                            </td>

                            <!-- 2. Tanggal (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 whitespace-nowrap text-xs align-middle">
                                <div class="space-y-1">
                                    <div>
                                        <span class="text-[9.5px] font-extrabold text-slate-400 uppercase tracking-wider block leading-tight">Tanggal Pesan</span>
                                        <span class="font-semibold text-slate-700 text-xs block">
                                            {{ trx.tanggal_pesanan ? formatTanggalIndo(trx.tanggal_pesanan) : (trx.tanggal ? formatTanggalIndo(trx.tanggal) : '-') }}
                                        </span>
                                        <span v-if="formatJamWita(trx.created_at)" class="text-[10px] font-semibold text-slate-400 block leading-tight">
                                            {{ formatJamWita(trx.created_at) }}
                                        </span>
                                    </div>
                                    <div v-if="!SIMPLIFIED_CATEGORIES.includes(trx.kategori) && trx.tanggal_kedatangan" class="pt-0.5 border-t border-slate-100">
                                        <span class="text-[9.5px] font-extrabold text-blue-600 uppercase tracking-wider block leading-tight">Tanggal Kedatangan</span>
                                        <span class="font-semibold text-slate-800 text-xs">
                                            {{ formatTanggalIndo(trx.tanggal_kedatangan) }}
                                        </span>
                                    </div>
                                    <div class="pt-0.5 border-t border-slate-100">
                                        <span class="text-[9.5px] font-extrabold text-emerald-600 uppercase tracking-wider block leading-tight">Tanggal Bayar</span>
                                        <span class="font-bold text-slate-900 text-xs">
                                            {{ trx.tanggal ? formatTanggalIndo(trx.tanggal) : '-' }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            <!-- 3. No. Transaksi (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 font-mono font-bold whitespace-nowrap align-middle">
                                <button
                                    type="button"
                                    @click="openDetail(trx)"
                                    class="text-blue-700 hover:underline cursor-pointer font-mono font-bold"
                                >
                                    {{ trx.nomor_transaksi || '-' }}
                                </button>
                            </td>

                            <!-- 4. Nama Barang/Bahan -->
                            <td class="p-3.5 font-semibold text-slate-900 min-w-[230px] max-w-sm">
                                <div>{{ trx.nama_transaksi }}</div>
                                <div v-if="trx.work_order" class="inline-flex items-center gap-1 mt-1 text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/80 px-1.5 py-0.5 rounded-md">
                                    <Package class="w-3 h-3 text-indigo-500" />
                                    <span>{{ trx.work_order.nomor_wo }}</span>
                                </div>
                                <div v-if="trx.keterangan && trx.keterangan !== '-'" class="text-[10.5px] font-normal text-slate-500 whitespace-normal break-words leading-relaxed mt-0.5">
                                    {{ String(trx.keterangan).replace(/\s*\[REF:[^\]]+\]/g, '').trim() }}
                                </div>
                            </td>

                            <!-- 5. Volume -->
                            <td class="p-3.5 text-center whitespace-nowrap font-bold text-slate-700">
                                <span v-if="!SIMPLIFIED_CATEGORIES.includes(trx.kategori) && trx.satuan && trx.satuan !== '-' && (trx.volume || trx.qty)">
                                    {{ trx.volume || trx.qty }} {{ trx.satuan }}
                                </span>
                                <span v-else class="text-slate-300">-</span>
                            </td>

                            <!-- 6. Kategori (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <div class="flex flex-col items-center gap-1">
                                    <span
                                        v-for="(b, bIdx) in getCategoryBadgesForTrx(trx)"
                                        :key="bIdx"
                                        :class="['px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block', b.cls]"
                                    >
                                        {{ b.label }}
                                    </span>
                                </div>
                            </td>

                            <!-- 7. Arus (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <span
                                    v-if="trx.arus === 'Masuk'"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-800"
                                >
                                    <ArrowDownLeft class="h-3 w-3 text-emerald-600" />
                                    Masuk
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-800"
                                >
                                    <ArrowUpRight class="h-3 w-3 text-rose-600" />
                                    Keluar
                                </span>
                            </td>

                            <!-- 8. PO (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                        trx.perlu_npo ? 'bg-teal-50 text-teal-800' : 'bg-slate-100 text-slate-500'
                                    ]"
                                >
                                    {{ trx.perlu_npo ? 'Ya' : 'Tidak' }}
                                </span>
                            </td>

                            <!-- 8b. Metode Pembayaran (kecuali Buku Bantu Petty Cash, merge per sesi Multi) -->
                            <td v-if="props.bookKey !== 'petty-cash' && trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                        formatMetodeBayar(trx) === 'Petty Cash'
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-blue-50 text-blue-700'
                                    ]"
                                >
                                    {{ formatMetodeBayar(trx) }}
                                </span>
                            </td>

                            <!-- 8c. Jenis Input (Tunggal / Multi, merge per sesi batch_uuid) -->
                            <td
                                v-if="trx._isBatchFirst"
                                :rowspan="trx._batchSpan"
                                class="p-3.5 text-center whitespace-nowrap align-middle border-x border-slate-100/80"
                            >
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                        trx._jenisLabel === 'Multi'
                                            ? 'bg-indigo-50 text-indigo-700 border border-indigo-200/80'
                                            : 'bg-slate-100 text-slate-700'
                                    ]"
                                >
                                    {{ trx._jenisLabel }}
                                </span>
                            </td>

                            <!-- 9. Masuk / Keluar / Saldo (Khusus Neraca Besar & Petty Cash) atau Nominal -->
                            <template v-if="isLedgerBook">
                                <td class="p-3.5 text-right font-bold whitespace-nowrap" :class="trx._displayMasuk > 0 ? (trx._isInternalTransfer ? 'text-teal-700' : 'text-emerald-700') : 'text-slate-300'">
                                    <template v-if="trx._displayMasuk > 0">
                                        <div>{{ formatRupiah(trx._displayMasuk) }}</div>
                                        <div v-if="trx._isInternalTransfer" class="text-[9.5px] font-semibold text-teal-600">Mutasi Kas</div>
                                    </template>
                                    <template v-else>-</template>
                                </td>
                                <td class="p-3.5 text-right font-bold whitespace-nowrap" :class="trx._displayKeluar > 0 ? (trx._isInternalTransfer ? 'text-teal-700' : 'text-rose-700') : 'text-slate-300'">
                                    <template v-if="trx._displayKeluar > 0">
                                        <div>{{ formatRupiah(trx._displayKeluar) }}</div>
                                        <div v-if="trx._isInternalTransfer" class="text-[9.5px] font-semibold text-teal-600">Mutasi Kas</div>
                                    </template>
                                    <template v-else>-</template>
                                </td>
                                <td class="p-3.5 text-right font-black whitespace-nowrap" :class="trx._saldo < 0 ? 'text-rose-700' : 'text-slate-900'">
                                    <div>{{ formatRupiah(trx._saldo) }}</div>
                                    <div v-if="props.bookKey === 'neraca-besar'" class="mt-0.5 space-y-0.5 text-[10px] font-semibold leading-tight">
                                        <div class="text-blue-700">Kas Bank: {{ formatRupiah(trx._saldoKasBank) }}</div>
                                        <div class="text-teal-700">Petty Cash: {{ formatRupiah(trx._saldoPettyCash) }}</div>
                                    </div>
                                </td>
                            </template>
                            <td v-else class="p-3.5 text-right font-black text-slate-900 whitespace-nowrap">
                                {{ formatRupiah(trx.nominal) }}
                            </td>

                            <!-- 10. Supplier (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-slate-600 max-w-[140px] truncate align-middle" :title="trx.vendor">
                                <span v-if="!SIMPLIFIED_CATEGORIES.includes(trx.kategori)">
                                    {{ trx.vendor || '-' }}
                                </span>
                                <span v-else class="text-slate-300">-</span>
                            </td>

                            <!-- 11. Sumber (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                        trx.source_type === 'manual' ? 'bg-amber-50 text-amber-800' : 'bg-cyan-50 text-cyan-800'
                                    ]"
                                >
                                    {{ trx.source_type === 'manual' ? 'Manual' : 'PO Menu' }}
                                </span>
                            </td>

                            <!-- 12. Status (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <span class="px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block bg-emerald-50 text-emerald-800">
                                    Berhasil
                                </span>
                            </td>

                            <!-- 13. Bukti (merge per sesi batch_uuid untuk Multi) -->
                            <td
                                v-if="trx._isBatchFirst"
                                :rowspan="trx._batchSpan"
                                class="p-3.5 text-center whitespace-nowrap align-middle border-l border-slate-100/80"
                            >
                                <button
                                    v-if="trx.bukti_dokumen && Object.keys(trx.bukti_dokumen).length > 0"
                                    type="button"
                                    @click="openViewBuktiModal(trx)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold transition-colors cursor-pointer"
                                    title="Lihat Bukti Terlampir"
                                >
                                    <Check class="h-3 w-3 shrink-0" />
                                    <span>Lengkap</span>
                                </button>
                                <span v-else class="text-slate-300 text-xs">-</span>
                            </td>

                            <!-- 14. Aksi (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <div class="flex flex-col items-stretch gap-1.5 w-[96px] mx-auto">
                                    <button
                                        v-if="trx.bukti_dokumen && Object.keys(trx.bukti_dokumen).length > 0"
                                        type="button"
                                        @click="handleDownloadRowBukti(trx)"
                                        :disabled="isExporting"
                                        class="w-full inline-flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold transition-colors cursor-pointer disabled:opacity-50"
                                        title="Unduh Bukti Transaksi (PDF)"
                                    >
                                        <Download class="h-3.5 w-3.5 shrink-0" />
                                        <span>Bukti</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="openDetail(trx)"
                                        class="w-full inline-flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition-colors cursor-pointer"
                                        title="Lihat Rincian Transaksi"
                                    >
                                        <Eye class="h-3.5 w-3.5 shrink-0" />
                                        <span>Rincian</span>
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="filteredTransactions.length === 0">
                            <td :colspan="isLedgerBook ? (props.bookKey !== 'petty-cash' ? 18 : 17) : 16" class="py-12 text-center text-slate-400">
                                <Receipt class="h-9 w-9 mx-auto text-slate-300 mb-2" />
                                <p class="text-sm font-bold text-slate-600">Belum ada transaksi berhasil pada {{ activeBook.title }}</p>
                                <p class="text-xs text-slate-400 mt-0.5">
                                    Sesuaikan rentang tanggal atau kata kunci pencarian untuk melihat transaksi lainnya.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="isLedgerBook && filteredTransactions.length > 0" class="bg-slate-100/90 border-t-2 border-slate-200 font-extrabold text-xs">
                        <tr>
                            <td :colspan="props.bookKey !== 'petty-cash' ? 10 : 9" class="p-3.5 text-right text-slate-700 uppercase">
                                Total ({{ filteredTransactions.length }} Transaksi)
                            </td>
                            <td class="p-3.5 text-right text-emerald-700 whitespace-nowrap">
                                {{ formatRupiah(totalMasuk) }}
                            </td>
                            <td class="p-3.5 text-right text-rose-700 whitespace-nowrap">
                                {{ formatRupiah(totalKeluar) }}
                            </td>
                            <td class="p-3.5 text-right font-black whitespace-nowrap" :class="saldoAkhir < 0 ? 'text-rose-700' : 'text-slate-900'">
                                <div>{{ formatRupiah(saldoAkhir) }}</div>
                                <div v-if="props.bookKey === 'neraca-besar'" class="mt-0.5 space-y-0.5 text-[10px] font-bold leading-tight">
                                    <div class="text-blue-700">Kas Bank: {{ formatRupiah(neracaKasBankSaldo) }}</div>
                                    <div class="text-teal-700">Petty Cash: {{ formatRupiah(neracaPettyCashSaldo) }}</div>
                                </div>
                            </td>
                            <td colspan="5" class="p-3.5"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </Card>

        <!-- MODAL LIHAT BUKTI TRANSAKSI (FILE SAJA) -->
        <Modal :show="showViewBuktiModal" @close="showViewBuktiModal = false" max-width="2xl">
            <div v-if="viewBuktiTargetTrx" class="p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <div class="p-2 rounded-xl bg-emerald-50 text-emerald-700 shrink-0">
                            <FileText class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-black text-slate-900">
                                Bukti Transaksi — {{ viewBuktiTargetTrx.nama_transaksi }}
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                No: <span class="font-mono font-bold text-slate-700">{{ viewBuktiTargetTrx.nomor_transaksi }}</span>
                                · Kategori: <span class="font-bold text-slate-700">{{ viewBuktiTargetTrx.kategori }}</span>
                                · <span class="font-bold text-slate-900">{{ formatRupiah(viewBuktiTargetTrx.nominal) }}</span>
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showViewBuktiModal = false"
                        class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                            <FileText class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                            <span>Dokumen Bukti Terlampir</span>
                        </div>
                        <span class="text-[10.5px] font-semibold text-emerald-700">
                            {{ Object.keys(viewBuktiTargetTrx.bukti_dokumen || {}).length }} Berkas PDF
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div
                            v-for="(docObj, slotKey, idx) in viewBuktiTargetTrx.bukti_dokumen"
                            :key="slotKey"
                            :class="[
                                'rounded-xl border border-slate-200 bg-white p-3 flex flex-col justify-between gap-2.5',
                                Object.keys(viewBuktiTargetTrx.bukti_dokumen || {}).length % 2 === 1 && idx === Object.keys(viewBuktiTargetTrx.bukti_dokumen || {}).length - 1 ? 'sm:col-span-2' : ''
                            ]"
                        >
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-800">
                                    {{ docObj?.label || getBuktiSlotLabel(slotKey) }}
                                </div>
                                <div class="mt-1 flex items-center gap-1 text-[10.5px] font-semibold text-sky-700 truncate">
                                    <Check class="h-3 w-3 text-emerald-600 shrink-0" />
                                    <span class="truncate">{{ docObj?.name || `${slotKey}.pdf` }}</span>
                                    <span v-if="docObj?.size" class="shrink-0 text-slate-500">({{ formatBuktiSize(docObj.size) }})</span>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 pt-1.5 border-t border-slate-100">
                                <a
                                    :href="docObj?.url || docObj?.path || '#'"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="flex-1 inline-flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 transition-colors"
                                >
                                    <Eye class="h-3.5 w-3.5" />
                                    <span>Lihat PDF</span>
                                </a>
                                <a
                                    v-if="docObj?.download_url || docObj?.url"
                                    :href="docObj?.download_url || docObj?.url"
                                    class="inline-flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 transition-colors"
                                    title="Unduh PDF"
                                >
                                    <Download class="h-3.5 w-3.5" />
                                    <span>Unduh</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showViewBuktiModal = false"
                        class="px-4 py-2 text-xs font-bold rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </Modal>

        <!-- MODAL RINCIAN TRANSAKSI -->
        <Modal :show="showDetailModal" @close="showDetailModal = false" max-width="3xl">
            <div v-if="selectedTrx" class="p-5 sm:p-6 space-y-4 text-xs">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <div class="p-2 rounded-xl bg-primary/10 text-primary">
                            <Receipt class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Rincian Transaksi</h3>
                            <p class="text-[11px] font-mono text-slate-500">{{ selectedTrx.nomor_transaksi }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup rincian transaksi"
                        @click="showDetailModal = false"
                        class="p-2 text-slate-600 hover:text-slate-900 rounded-lg hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                <div class="space-y-3 bg-slate-50 p-4 rounded-xl border border-slate-200/80">
                    <div v-if="selectedTrxBatchItems.length > 1" class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Jenis Transaksi:</span>
                        <span class="px-2.5 py-0.5 rounded-full text-[10.5px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            Multi ({{ selectedTrxBatchItems.length }} Item)
                        </span>
                    </div>
                    <div v-if="selectedTrxBatchItems.length <= 1" class="flex items-center justify-between gap-4">
                        <span class="text-slate-500 font-semibold">
                            {{ SIMPLIFIED_CATEGORIES.includes(selectedTrx.kategori) ? 'Uraian Transaksi:' : 'Nama Barang/Bahan:' }}
                        </span>
                        <span class="font-bold text-slate-900 text-right">{{ selectedTrx.nama_transaksi }}</span>
                    </div>
                    <div v-if="!SIMPLIFIED_CATEGORIES.includes(selectedTrx.kategori)" class="flex items-center justify-between py-1 border-b border-slate-100">
                        <span class="text-slate-500 font-semibold">Sandingan Work Order:</span>
                        <span v-if="selectedTrx.work_order" class="font-bold text-indigo-700">
                            {{ selectedTrx.work_order.nomor_wo }} - {{ selectedTrx.work_order.nama_menu }}
                        </span>
                        <span v-else class="font-semibold text-slate-500">
                            Manual (Tanpa Work Order)
                        </span>
                    </div>
                    <div v-if="selectedTrxBatchItems.length <= 1 && !SIMPLIFIED_CATEGORIES.includes(selectedTrx.kategori) && (selectedTrx.volume || selectedTrx.qty)" class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Volume &amp; Satuan:</span>
                        <span class="font-bold text-slate-800">{{ selectedTrx.volume || selectedTrx.qty }} {{ selectedTrx.satuan && selectedTrx.satuan !== '-' ? selectedTrx.satuan : 'Kg' }}</span>
                    </div>
                    <div v-if="!SIMPLIFIED_CATEGORIES.includes(selectedTrx.kategori) && selectedTrx.tanggal_pesanan" class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Tanggal Pesan:</span>
                        <span class="font-bold text-slate-800">
                            {{ formatTanggalIndo(selectedTrx.tanggal_pesanan) }}
                            <span v-if="formatJamWita(selectedTrx.created_at)" class="text-[10.5px] font-semibold text-slate-500 ml-1">
                                ({{ formatJamWita(selectedTrx.created_at) }})
                            </span>
                        </span>
                    </div>
                    <div v-if="!SIMPLIFIED_CATEGORIES.includes(selectedTrx.kategori) && selectedTrx.tanggal_kedatangan" class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Tanggal Kedatangan:</span>
                        <span class="font-bold text-slate-800">{{ formatTanggalIndo(selectedTrx.tanggal_kedatangan) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Tanggal Bayar:</span>
                        <span class="font-bold text-slate-800">{{ formatTanggalIndo(selectedTrx.tanggal) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Kategori:</span>
                        <span class="font-bold text-slate-800">{{ getCategoryTextForExport(selectedTrx) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Arus Transaksi:</span>
                        <span
                            :class="[
                                'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10.5px] font-extrabold border',
                                selectedTrx.arus === 'Masuk'
                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                    : 'bg-rose-50 text-rose-800 border-rose-200'
                            ]"
                        >
                            <ArrowDownLeft v-if="selectedTrx.arus === 'Masuk'" class="h-3 w-3 text-emerald-600" />
                            <ArrowUpRight v-else class="h-3 w-3 text-rose-600" />
                            {{ selectedTrx.arus === 'Masuk' ? 'Uang Masuk' : 'Uang Keluar' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Status:</span>
                        <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold border bg-emerald-50 text-emerald-800 border-emerald-200">
                            {{ selectedTrx.status }}
                        </span>
                    </div>
                    <div v-if="!SIMPLIFIED_CATEGORIES.includes(selectedTrx.kategori)" class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Perlu NPO (Nota PO):</span>
                        <span class="font-bold" :class="selectedTrx.perlu_npo ? 'text-emerald-700' : 'text-slate-500'">
                            {{ selectedTrx.perlu_npo ? 'Ya' : 'Tidak' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Metode Pembayaran:</span>
                        <span
                            :class="[
                                'px-2.5 py-0.5 rounded-full text-[10.5px] font-bold border',
                                formatMetodeBayar(selectedTrx) === 'Petty Cash'
                                    ? 'bg-teal-50 text-teal-800 border-teal-200'
                                    : 'bg-blue-50 text-blue-800 border-blue-200'
                            ]"
                        >
                            {{ formatMetodeBayar(selectedTrx) }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Sumber:</span>
                        <span class="font-bold text-slate-800">
                            {{ selectedTrx.source_type === 'manual' ? 'Pencatatan Manual' : 'PO Rancang Menu Otomatis' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">{{ selectedTrx.supplier_id ? 'Supplier:' : 'Penerima:' }}</span>
                        <span class="font-bold text-slate-800">{{ selectedTrx.vendor && selectedTrx.vendor !== '-' ? selectedTrx.vendor : '-' }}</span>
                    </div>
                    <div class="flex items-baseline justify-between pt-2 border-t border-slate-200">
                        <span class="text-slate-700 font-extrabold uppercase">Total Nominal:</span>
                        <span class="text-base font-black text-emerald-700">{{ formatRupiah(selectedTrxTotalNominal) }}</span>
                    </div>
                </div>

                <!-- Rincian Daftar Barang / Item (Jika Multi > 1 Item) -->
                <div
                    v-if="selectedTrxBatchItems.length > 1"
                    class="rounded-xl border border-slate-200 overflow-hidden bg-white"
                >
                    <div class="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <span class="text-[11px] font-extrabold text-slate-700 uppercase tracking-wider">
                            Rincian Barang / Item ({{ selectedTrxBatchItems.length }} Baris)
                        </span>
                        <span class="text-[11px] font-extrabold text-emerald-700">
                            Total: {{ formatRupiah(selectedTrxTotalNominal) }}
                        </span>
                    </div>
                    <div class="max-h-64 overflow-y-auto overflow-x-auto">
                        <table class="w-full text-[11px] text-left border-collapse min-w-[540px]">
                            <thead class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200 sticky top-0 z-10">
                                <tr>
                                    <th class="py-2 px-3 w-10 text-center">No</th>
                                    <th class="py-2 px-3">Nama Barang / Uraian</th>
                                    <th class="py-2 px-3 text-center">Volume &amp; Satuan</th>
                                    <th class="py-2 px-3 text-right">Harga Satuan</th>
                                    <th class="py-2 px-3 text-right">Subtotal (Rp)</th>
                                    <th class="py-2 px-3">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="(it, itIdx) in selectedTrxBatchItems" :key="it.id || itIdx" class="hover:bg-slate-50/70">
                                    <td class="py-2 px-3 text-center font-bold text-slate-400">{{ itIdx + 1 }}</td>
                                    <td class="py-2 px-3 font-bold text-slate-900">{{ it.nama_transaksi || '-' }}</td>
                                    <td class="py-2 px-3 text-center whitespace-nowrap font-semibold text-slate-700">
                                        <span v-if="!SIMPLIFIED_CATEGORIES.includes(it.kategori) && (it.volume || it.qty)">
                                            {{ it.volume || it.qty }} {{ it.satuan && it.satuan !== '-' ? it.satuan : 'Kg' }}
                                        </span>
                                        <span v-else class="text-slate-400">-</span>
                                    </td>
                                    <td class="py-2 px-3 text-right whitespace-nowrap font-semibold text-slate-600">
                                        {{ !SIMPLIFIED_CATEGORIES.includes(it.kategori) && Number(it.volume || it.qty) > 0
                                            ? formatRupiah(Math.round((Number(it.nominal) || 0) / Number(it.volume || it.qty)))
                                            : '-' }}
                                    </td>
                                    <td class="py-2 px-3 text-right whitespace-nowrap font-black text-slate-900">
                                        {{ formatRupiah(it.nominal) }}
                                    </td>
                                    <td class="py-2 px-3 text-slate-500">
                                        {{ it.keterangan && it.keterangan !== '-' ? String(it.keterangan).replace(/\s*\[REF:[^\]]+\]/g, '').trim() : '-' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Rincian Penerima (Nama, Jabatan/Instansi, Harian, Hari Kerja, Total) -->
                <div
                    v-if="Array.isArray(selectedTrx.snapshot_supplier?.penerima_list) && selectedTrx.snapshot_supplier.penerima_list.length > 0"
                    class="rounded-xl border border-slate-200 overflow-hidden bg-white"
                >
                    <div class="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <span class="text-[11px] font-extrabold text-slate-700 uppercase tracking-wider">
                            Rincian Penerima ({{ selectedTrx.snapshot_supplier.penerima_list.length }})
                        </span>
                        <span v-if="selectedTrx.snapshot_supplier.periode_label" class="text-[10.5px] font-semibold text-slate-500">
                            {{ selectedTrx.snapshot_supplier.periode_label }}
                        </span>
                    </div>
                    <div class="max-h-64 overflow-y-auto">
                        <table class="w-full text-[11px] text-left border-collapse">
                            <thead class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200 sticky top-0 z-10">
                                <tr>
                                    <th class="py-2.5 px-3 w-10 text-center bg-slate-100">No</th>
                                    <th class="py-2.5 px-3 bg-slate-100">Nama</th>
                                    <th class="py-2.5 px-3 bg-slate-100">Jabatan / Keterangan</th>
                                    <th class="py-2.5 px-3 text-right bg-slate-100 whitespace-nowrap">Harian</th>
                                    <th class="py-2.5 px-3 text-center bg-slate-100 whitespace-nowrap">Hari Kerja</th>
                                    <th class="py-2.5 px-3 text-right bg-slate-100 whitespace-nowrap">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                <tr v-for="(p, pIdx) in selectedTrx.snapshot_supplier.penerima_list" :key="pIdx">
                                    <td class="py-2 px-3 text-center text-slate-400 font-semibold">{{ pIdx + 1 }}</td>
                                    <td class="py-2 px-3 font-bold text-slate-800">{{ p.nama || '-' }}</td>
                                    <td class="py-2 px-3 text-slate-600">
                                        <div>{{ p.jabatan || '-' }}</div>
                                        <div v-if="p.jumlah_pm" class="text-[10px] text-slate-500 mt-0.5">
                                            {{ Number(p.jumlah_pm).toLocaleString('id-ID') }} {{ p.satuan_pm || (String(p.jabatan || '').toLowerCase().includes('posyandu') ? 'PM' : 'Siswa') }}/hari
                                            <span v-if="p.total_pm_akumulasi || p.hari_kerja">
                                                • Total: <b>{{ Number(p.total_pm_akumulasi || (p.jumlah_pm * (p.hari_kerja || 1))).toLocaleString('id-ID') }} {{ p.satuan_pm || (String(p.jabatan || '').toLowerCase().includes('posyandu') ? 'PM' : 'Siswa') }}</b>
                                            </span>
                                        </div>
                                        <div v-if="Array.isArray(p.rincian_harian) && p.rincian_harian.length > 0" class="flex flex-wrap gap-1 mt-1">
                                            <span
                                                v-for="(rh, rhIdx) in p.rincian_harian"
                                                :key="rhIdx"
                                                class="px-1.5 py-0.5 rounded bg-slate-100 text-[9.5px] font-semibold text-slate-700"
                                            >
                                                {{ formatTanggalIndo(rh.tanggal).replace(/ \d{4}$/, '') }}: {{ Number(rh.jumlah || 0).toLocaleString('id-ID') }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="py-2 px-3 text-right font-semibold text-slate-700 whitespace-nowrap">
                                        {{ formatRupiah(p.tarif_harian ?? (p.hari_kerja > 0 ? Math.round(p.nominal / p.hari_kerja) : 0)) }}
                                    </td>
                                    <td class="py-2 px-3 text-center font-semibold text-slate-700 whitespace-nowrap">{{ p.hari_kerja ?? '-' }} Hari</td>
                                    <td class="py-2 px-3 text-right font-bold text-slate-900 whitespace-nowrap">{{ formatRupiah(p.nominal) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div v-if="selectedTrx.keterangan && selectedTrx.keterangan !== '-'" class="p-3 rounded-xl bg-white border border-slate-200">
                    <span class="text-[10px] uppercase font-bold text-slate-400 block mb-0.5">Keterangan:</span>
                    <p class="text-slate-700 font-medium">{{ String(selectedTrx.keterangan).replace(/\s*\[REF:[^\]]+\]/g, '').trim() }}</p>
                </div>

                <!-- Bukti Terlampir -->
                <div v-if="selectedTrx.bukti_dokumen && Object.keys(selectedTrx.bukti_dokumen).length > 0" class="rounded-xl border border-slate-200 p-3.5 bg-white space-y-2">
                    <div class="text-[11px] font-extrabold text-slate-700 uppercase tracking-wider">Bukti Transaksi Terlampir</div>
                    <div class="flex flex-wrap gap-2">
                        <a
                            v-for="(docObj, slotKey) in selectedTrx.bukti_dokumen"
                            :key="slotKey"
                            :href="docObj?.url || docObj?.path || '#'"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-[11px] border border-emerald-200/80 transition-colors"
                        >
                            <FileText class="h-3.5 w-3.5 text-emerald-600" />
                            <span>{{ docObj?.label || getBuktiSlotLabel(slotKey) }}</span>
                        </a>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="showDetailModal = false"
                        class="px-4 py-2 text-xs font-bold rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>
