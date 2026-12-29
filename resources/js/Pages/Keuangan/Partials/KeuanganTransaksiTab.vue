<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import { router } from "@inertiajs/vue3";
import { useToast } from "@/Services/toast";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import Modal from "@/Components/Modal.vue";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import BuktiTransaksiUploader from "@/Components/Keuangan/BuktiTransaksiUploader.vue";
import { useModalFormGuard } from "@/Composables/useModalFormGuard";
import { getBuktiSlotsForKategori, formatNomorDokumenKeuangan, formatSppgTitleCase, downscaleLogoForPdf, formatKeuanganExportFilename, expandKuitansiRows, KEUANGAN_KATEGORI_LIST, KEUANGAN_OPERASIONAL_SUB_LIST } from "@/Services/keuanganBuktiConfig";
import { SATUAN_LIST, SATUAN_VALUES } from "@/Services/satuanConfig";
import {
    ArrowDownLeft,
    ArrowUpRight,
    CreditCard,
    Plus,
    Search,
    Package,
    Eye,
    Edit3,
    Trash2,
    Building2,
    Sliders,
    X,
    Receipt,
    RotateCcw,
    Download,
    ChevronDown,
    FileSpreadsheet,
    Printer,
    FileText,
    Table,
    ClipboardPaste,
    Layers,
    Check,
    MoreHorizontal,
    Utensils,
    Wallet,
    Users,
    UserCheck,
    Landmark,
    Upload,
    Ban,
} from "lucide-vue-next";
import jsPDF from "jspdf";
import { formatTanggalIndo } from "@/Services/exportPetugasHelper";
import { getActiveKopConfig } from "@/Services/kopDokumenHelper";
import { exportPoExcel, exportPoPdfDirect } from "@/Services/exportDocHelper";
import { confirmLogoWarningIfNeeded, resolveKopLogosForExport } from "@/Services/unitLogoResolver";
import { mergePdfBuffersAndUrls } from "@/Services/fileCompressionHelper";
import TransaksiReceiptModal from "./TransaksiReceiptModal.vue";
import KeuanganVerifikasiPoTab from "./KeuanganVerifikasiPoTab.vue";

const props = defineProps({
    transaksiList: {
        type: Array,
        default: () => [],
    },
    verifikasiPoList: {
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
    workOrdersList: {
        type: Array,
        default: () => [],
    },
    suppliers: {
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

// Format jam WITA dari timestamp created_at (mis. "2026-12-24 20:15:30" -> "20:15 WITA")
function formatJamWita(dtStr) {
    if (!dtStr) return "";
    const str = String(dtStr).trim();
    const match = str.match(/(\d{2}):(\d{2})(?::\d{2})?/);
    if (!match) return "";
    return `${match[1]}:${match[2]} WITA`;
}

// Format today's date YYYY-MM-DD
const getTodayStr = () => {
    const today = new Date();
    const year = today.getFullYear();
    const month = String(today.getMonth() + 1).padStart(2, "0");
    const day = String(today.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
};

// Helper default tanggal & filter dari URL jika tersedia (menyesuaikan URL seperti halaman lainnya)
function getInitialFilterState() {
    const today = getTodayStr();
    if (typeof window === "undefined") {
        return {
            mode: "hari_ini",
            start: today,
            end: today,
            periodeId: "",
            isAllTime: false,
            status: "semua",
            kategori: "semua",
            search: "",
        };
    }

    const params = new URLSearchParams(window.location.search);
    const urlMode = params.get("mode");
    const urlPeriodeId = params.get("periode_id");
    const urlTanggalMulai = params.get("tanggal_mulai");
    const urlTanggalSelesai = params.get("tanggal_selesai");
    const urlIsAllTime = params.get("is_all_time") === "1" || params.get("is_all_time") === "true";
    const urlStatus = params.get("status");
    const urlKategori = params.get("kategori");
    const urlSearch = params.get("search") || params.get("cari");

    let resolvedMode = "hari_ini";
    let resolvedStart = today;
    let resolvedEnd = today;
    let resolvedPeriodeId = "";
    let resolvedIsAllTime = false;

    if (urlIsAllTime || urlMode === "semua" || urlMode === "all") {
        resolvedIsAllTime = true;
        resolvedMode = "semua";
    } else if (urlMode || urlTanggalMulai || urlTanggalSelesai || urlPeriodeId) {
        const m = (urlMode || "").toLowerCase();
        if (m === "periode" || m === "periodik" || urlPeriodeId) {
            resolvedMode = "periode";
            resolvedPeriodeId = urlPeriodeId || "";
            resolvedStart = urlTanggalMulai || "";
            resolvedEnd = urlTanggalSelesai || resolvedStart || "";

            if ((!resolvedStart || !resolvedEnd) && resolvedPeriodeId && props.periodes) {
                const foundP = props.periodes.find((p) => String(p.id) === String(resolvedPeriodeId));
                if (foundP && foundP.tanggal_mulai && foundP.tanggal_selesai) {
                    resolvedStart = String(foundP.tanggal_mulai).substring(0, 10);
                    resolvedEnd = String(foundP.tanggal_selesai).substring(0, 10);
                }
            }
        } else if (m === "rentang" || m === "range" || m === "custom") {
            resolvedMode = "rentang";
            resolvedStart = urlTanggalMulai || today;
            resolvedEnd = urlTanggalSelesai || resolvedStart || today;
        } else {
            resolvedMode = "hari_ini";
            resolvedStart = urlTanggalMulai || today;
            resolvedEnd = urlTanggalSelesai || resolvedStart || today;
        }
    }

    return {
        mode: resolvedMode,
        start: resolvedStart,
        end: resolvedEnd,
        periodeId: resolvedPeriodeId,
        isAllTime: resolvedIsAllTime,
        status: urlStatus || "semua",
        kategori: urlKategori || "semua",
        search: urlSearch || "",
    };
}

const initialFilters = getInitialFilterState();

// Filter Waktu (PeriodDateFilterBar - default hari ini atau sesuai URL)
const filterStartDate = ref(initialFilters.start);
const filterEndDate = ref(initialFilters.end);
const filterDateMode = ref(initialFilters.mode);
const filterPeriodeId = ref(initialFilters.periodeId);
const isFilterAllTime = ref(initialFilters.isAllTime);

// Filter Lainnya
const searchQuery = ref(initialFilters.search);
const statusFilter = ref(initialFilters.status);
const kategoriFilter = ref(initialFilters.kategori);
const metodeFilter = ref("semua");

// Flag untuk mencegah overwrite URL pada inisialisasi awal jika URL tidak memiliki query string
let isInitialMount = true;

// Helper sinkronisasi query parameter ke URL agar konsisten dengan halaman lain
function syncFilterToUrl() {
    if (typeof window === "undefined") return;
    if (isInitialMount && !window.location.search) return;

    const params = new URLSearchParams();

    if (isFilterAllTime.value) {
        params.set("mode", "semua");
        params.set("is_all_time", "1");
    } else {
        const normMode =
            filterDateMode.value === "today" || filterDateMode.value === "hari_ini"
                ? "hari_ini"
                : filterDateMode.value;

        if (normMode) {
            params.set("mode", normMode);
        }

        if (normMode === "periode" && filterPeriodeId.value && filterPeriodeId.value !== "all") {
            params.set("periode_id", String(filterPeriodeId.value));
        }

        if (filterStartDate.value) {
            params.set("tanggal_mulai", filterStartDate.value);
        }

        if (filterEndDate.value) {
            params.set("tanggal_selesai", filterEndDate.value);
        }
    }

    if (statusFilter.value && statusFilter.value !== "semua") {
        params.set("status", statusFilter.value);
    }

    if (kategoriFilter.value && kategoriFilter.value !== "semua") {
        params.set("kategori", kategoriFilter.value);
    }

    if (searchQuery.value && searchQuery.value.trim() !== "") {
        params.set("search", searchQuery.value.trim());
    }

    const currentQuery = window.location.search.replace(/^\?/, "");
    const newQuery = params.toString();

    if (currentQuery === newQuery) return;

    const newUrl = `${window.location.pathname}${newQuery ? `?${newQuery}` : ""}`;
    window.history.replaceState({}, "", newUrl);
}

// Handler perubahan filter waktu dari PeriodDateFilterBar
function handleDateFilterChange(filterPayload) {
    if (!filterPayload) return;
    isInitialMount = false;
    filterStartDate.value = filterPayload.start || filterPayload.startDate || "";
    filterEndDate.value = filterPayload.end || filterPayload.endDate || "";
    filterDateMode.value = filterPayload.mode || "hari_ini";
    filterPeriodeId.value =
        filterPayload.periodeId !== undefined && filterPayload.periodeId !== null
            ? String(filterPayload.periodeId)
            : "";
    isFilterAllTime.value = Boolean(filterPayload.isAllTime);

    syncFilterToUrl();
}

// State Modal Tambah/Edit Transaksi (Gaji Relawan & Insentif Satdik/Posyandu diajukan otomatis dari menunya masing-masing)
const AUTO_SUBMITTED_OPERASIONAL_OPTIONS = [
    "Gaji Relawan",
    "Insentif Satuan Pendidikan",
    "Insentif Satuan Posyandu",
];
const JENIS_TRANSAKSI_OPERASIONAL = KEUANGAN_OPERASIONAL_SUB_LIST.filter(
    (item) => !AUTO_SUBMITTED_OPERASIONAL_OPTIONS.includes(item)
);

function isAutoSubmittedPayroll(trx) {
    if (!trx) return false;
    const kat = String(trx.kategori || "");
    const ket = String(trx.keterangan || "");
    const tipe = String(trx.snapshot_supplier?.tipe || "");
    return (
        kat === "Gaji Relawan" ||
        kat === "Insentif PIC PM" ||
        ket.includes("[REF:GAJI-PETUGAS:") ||
        ket.includes("[REF:INSENTIF-KPM:") ||
        tipe === "gaji_petugas" ||
        tipe === "insentif_kpm"
    );
}

const showManualModal = ref(false);
const isEditing = ref(false);
const editingId = ref(null);
const isSubmitting = ref(false);

const CUSTOM_SATUAN_VALUE = "__lainnya__";
function isManualSatuan(sat) {
    if (!sat || sat === "-" || sat === CUSTOM_SATUAN_VALUE) return false;
    return !SATUAN_VALUES.includes(sat);
}

const manualForm = ref({
    perlu_npo: "",
    tanggal_pesanan: "",
    tanggal_kedatangan: "",
    tanggal: "", // Tanggal Bayar
    work_order_id: "", // Sandingkan Work Order (awalnya kosong)
    kategori: "",
    jenis_transaksi: "", // Khusus Operasional
    arus: "", // 'Masuk' atau 'Keluar' (wajib diisi disemua kategori)
    nama_transaksi: "", // Nama Barang/Bahan / Uraian Transaksi
    volume: "",
    satuan: "",
    satuan_manual: "",
    nominal: "",
    status: "",
    supplier_id: "",
    vendor: "",
    keterangan: "",
    metode_bayar: "",
});

const effectiveManualSatuan = computed(() => {
    if (manualForm.value.satuan === CUSTOM_SATUAN_VALUE) {
        return String(manualForm.value.satuan_manual || "").trim();
    }
    return manualForm.value.satuan;
});


function onJenisOperasionalChange() {
    // Tetap kosongkan / jangan otomatis isi nama_transaksi agar diisi secara manual oleh pengguna
}

const TRANSAKSI_CATEGORIES = KEUANGAN_KATEGORI_LIST;

const SIMPLIFIED_CATEGORIES = [
    "Insentif Fasilitas",
    "Gaji Pengawas Gizi",
    "Gaji Pengawas Keuangan",
    "Gaji Relawan",
    "Insentif PIC PM",
    "Dana Bantuan Pemerintah",
    "Petty Cash",
];

// Kategori yang disederhanakan (tanpa supplier/volume/satuan/WO/NPO wajib)
const isSimplifiedCategory = computed(() => {
    return (
        SIMPLIFIED_CATEGORIES.includes(manualForm.value.kategori) ||
        (manualForm.value.kategori === "Operasional" && manualForm.value.jenis_transaksi === "Petty Cash")
    );
});

watch(
    () => manualForm.value.jenis_transaksi,
    (newJenis) => {
        if (manualForm.value.kategori !== "Operasional") return;
        if (newJenis === "Petty Cash") {
            manualForm.value.perlu_npo = false;
            manualForm.value.tanggal_pesanan = manualForm.value.tanggal;
            manualForm.value.work_order_id = "manual";
            manualForm.value.volume = 1;
            manualForm.value.satuan = "-";
            manualForm.value.supplier_id = "";
            manualForm.value.vendor = "-";
        } else {
            if (manualForm.value.satuan === "-") manualForm.value.satuan = "";
            if (manualForm.value.vendor === "-") manualForm.value.vendor = "";
            if (manualForm.value.volume === 1 && !isEditing.value) manualForm.value.volume = "";
        }
    }
);

// Penyesuaian otomatis ketika kategori berubah
watch(
    () => manualForm.value.kategori,
    (newKat) => {
        if (newKat !== "Operasional") {
            manualForm.value.jenis_transaksi = "";
        }
        if (newKat === "Dana Bantuan Pemerintah" && !isEditing.value) {
            manualForm.value.arus = "Masuk";
        }
        if (SIMPLIFIED_CATEGORIES.includes(newKat)) {
            manualForm.value.perlu_npo = false;
            manualForm.value.tanggal_pesanan = manualForm.value.tanggal;
            manualForm.value.tanggal_kedatangan = manualForm.value.tanggal;
            manualForm.value.work_order_id = "manual";
            manualForm.value.volume = 1;
            manualForm.value.satuan = "-";
            manualForm.value.supplier_id = "";
            manualForm.value.vendor = "-";
        } else {
            if (manualForm.value.satuan === "-") {
                manualForm.value.satuan = "";
            }
            if (manualForm.value.vendor === "-") {
                manualForm.value.vendor = "";
            }
            if (manualForm.value.volume === 1 && !isEditing.value) {
                manualForm.value.volume = "";
            }
        }
    }
);

watch(
    () => manualForm.value.tanggal,
    (val) => {
        if (isSimplifiedCategory.value) {
            manualForm.value.tanggal_pesanan = val;
            manualForm.value.tanggal_kedatangan = val;
        }
    }
);

const selectedWoPeriodeId = ref("");
const buktiTransaksi = ref({});

function findPeriodeIdForDate(dateStr) {
    if (!dateStr) {
        return "";
    }
    if (!Array.isArray(props.periodes) || props.periodes.length === 0) {
        return "luar_periode";
    }
    const found = props.periodes.find(
        (p) => p.tanggal_mulai && p.tanggal_selesai && dateStr >= p.tanggal_mulai && dateStr <= p.tanggal_selesai,
    );
    if (found) return String(found.id);
    return "luar_periode";
}

function filterWorkOrdersByPeriode(periodeId) {
    const allWos = props.workOrdersList || [];
    if (!periodeId) {
        return allWos.slice(0, 30);
    }
    if (periodeId === "luar_periode") {
        return allWos.filter((wo) => !wo.periode_id);
    }
    return allWos.filter((wo) => String(wo.periode_id || "") === String(periodeId));
}

function splitWorkOrdersByDate(wos, tglPesanan, tglBayar) {
    if (!tglPesanan && !tglBayar) {
        return { matching: [], other: wos };
    }
    const matching = wos.filter((wo) => {
        const woDate = String(wo.tanggal_distribusi || "").substring(0, 10);
        return woDate && (woDate === tglPesanan || woDate === tglBayar);
    });
    const matchIds = new Set(matching.map((w) => w.id));
    const other = wos.filter((wo) => !matchIds.has(wo.id));
    return { matching, other };
}

const filteredWorkOrdersByPeriode = computed(() => filterWorkOrdersByPeriode(selectedWoPeriodeId.value));

const splitTunggalWorkOrders = computed(() =>
    splitWorkOrdersByDate(filteredWorkOrdersByPeriode.value, manualForm.value.tanggal_pesanan, manualForm.value.tanggal)
);
const matchingWorkOrders = computed(() => splitTunggalWorkOrders.value.matching);
const otherWorkOrders = computed(() => splitTunggalWorkOrders.value.other);

// ─── STATE & METHOD TRANSAKSI MULTI (BATCH / TABEL / EXCEL PASTE) ─────────────
const showAddDropdown = ref(false);
const showMultiModal = ref(false);
const isSubmittingMulti = ref(false);
const showPasteBox = ref(false);
const pasteTextRaw = ref("");
const multiHargaMode = ref("detail"); // 'detail' (Harga Satuan -> Total) | 'ringkas' (Total -> Perkiraan Satuan)

// Nilai bawaan sesi untuk transaksi multi (1 nota / 1 sesi pembelian)
const multiBatchDefaults = ref({
    tanggal: "",
    tanggal_pesanan: "",
    tanggal_kedatangan: "",
    kategori: "",
    arus: "",
    metode_bayar: "",
    supplier_id: "",
    perlu_npo: "",
    work_order_id: "",
});

const selectedMultiWoPeriodeId = ref("");
const filteredMultiWorkOrdersByPeriode = computed(() => filterWorkOrdersByPeriode(selectedMultiWoPeriodeId.value));
const splitMultiWorkOrders = computed(() =>
    splitWorkOrdersByDate(filteredMultiWorkOrdersByPeriode.value, multiBatchDefaults.value.tanggal_pesanan, multiBatchDefaults.value.tanggal)
);
const matchingMultiWorkOrders = computed(() => splitMultiWorkOrders.value.matching);
const otherMultiWorkOrders = computed(() => splitMultiWorkOrders.value.other);

// Watcher untuk mengarahkan pilihan dropdown Periode & WO saat tanggal pesan ditentukan (Tunggal)
watch(
    [() => manualForm.value.tanggal_pesanan, () => manualForm.value.tanggal],
    ([newPesanan, newBayar]) => {
        if (!showManualModal.value) return;

        if (newPesanan) {
            selectedWoPeriodeId.value = findPeriodeIdForDate(newPesanan);
        } else if (!isEditing.value) {
            selectedWoPeriodeId.value = "";
        }

        const matched = filteredWorkOrdersByPeriode.value.find((wo) => {
            const woDate = String(wo.tanggal_distribusi || "").substring(0, 10);
            return woDate && (woDate === newPesanan || woDate === newBayar);
        });

        if (matched) {
            manualForm.value.work_order_id = matched.id;
        } else if (newPesanan) {
            const currentStillMatches = manualForm.value.work_order_id && manualForm.value.work_order_id !== "manual" &&
                filteredWorkOrdersByPeriode.value.some(
                    (wo) => wo.id === manualForm.value.work_order_id &&
                    String(wo.tanggal_distribusi || "").substring(0, 10) === (newPesanan || newBayar)
                );
            if (!currentStillMatches) {
                manualForm.value.work_order_id = "manual";
            }
        } else if (!isEditing.value) {
            manualForm.value.work_order_id = "";
        }
    }
);

// Watcher untuk mengarahkan pilihan dropdown Periode & WO saat tanggal pesan ditentukan (Multi)
watch(
    [() => multiBatchDefaults.value.tanggal_pesanan, () => multiBatchDefaults.value.tanggal],
    ([newPesanan, newBayar]) => {
        if (!showMultiModal.value) return;

        if (newPesanan) {
            selectedMultiWoPeriodeId.value = findPeriodeIdForDate(newPesanan);
        } else {
            selectedMultiWoPeriodeId.value = "";
        }

        const matched = filteredMultiWorkOrdersByPeriode.value.find((wo) => {
            const woDate = String(wo.tanggal_distribusi || "").substring(0, 10);
            return woDate && (woDate === newPesanan || woDate === newBayar);
        });

        if (matched) {
            multiBatchDefaults.value.work_order_id = matched.id;
        } else if (newPesanan) {
            const currentStillMatches = multiBatchDefaults.value.work_order_id && multiBatchDefaults.value.work_order_id !== "manual" &&
                filteredMultiWorkOrdersByPeriode.value.some(
                    (wo) => wo.id === multiBatchDefaults.value.work_order_id &&
                    String(wo.tanggal_distribusi || "").substring(0, 10) === (newPesanan || newBayar)
                );
            if (!currentStillMatches) {
                multiBatchDefaults.value.work_order_id = "manual";
            }
        } else {
            multiBatchDefaults.value.work_order_id = "";
        }
    }
);

// ─── COMPUTED VALIDASI TANGGAL & NILAI BAWAAN MULTI ──────────────────────────

const isTunggalDateOrderInvalid = computed(() => {
    if (isSimplifiedCategory.value || !manualForm.value.tanggal_pesanan) return false;
    if (manualForm.value.tanggal_kedatangan && manualForm.value.tanggal_kedatangan < manualForm.value.tanggal_pesanan) return true;
    if (manualForm.value.tanggal && manualForm.value.tanggal < manualForm.value.tanggal_pesanan) return true;
    return false;
});

const isMultiDateOrderInvalid = computed(() => {
    const def = multiBatchDefaults.value;
    if (!def.kategori || SIMPLIFIED_CATEGORIES.includes(def.kategori)) return false;
    if (!def.tanggal_pesanan) return false;
    if (def.tanggal_kedatangan && def.tanggal_kedatangan < def.tanggal_pesanan) return true;
    if (def.tanggal && def.tanggal < def.tanggal_pesanan) return true;
    return false;
});

const isMultiDefaultsComplete = computed(() => {
    const def = multiBatchDefaults.value;
    if (!def.tanggal || !def.kategori || !def.arus || !def.metode_bayar) return false;
    if (SIMPLIFIED_CATEGORIES.includes(def.kategori)) return true;
    if (!def.tanggal_pesanan || !def.tanggal_kedatangan || !def.supplier_id || !["ya", "tidak"].includes(def.perlu_npo) || !def.work_order_id) return false;
    if (isMultiDateOrderInvalid.value) return false;
    return true;
});

// Daftar baris input multi
const multiRows = ref([]);

function onMultiDefaultCategoryChange() {
    const kat = multiBatchDefaults.value.kategori;
    if (kat === "Dana Bantuan Pemerintah") {
        multiBatchDefaults.value.arus = "Masuk";
    }
    if (kat !== "Operasional") {
        multiRows.value.forEach((row) => {
            row.jenis_transaksi = "";
        });
    }
    if (SIMPLIFIED_CATEGORIES.includes(kat)) {
        multiBatchDefaults.value.supplier_id = "";
        multiBatchDefaults.value.perlu_npo = "tidak";
        multiBatchDefaults.value.work_order_id = "manual";
        multiRows.value.forEach((row) => {
            row.volume = 1;
            row.satuan = "-";
        });
    } else {
        if (multiBatchDefaults.value.work_order_id === "manual" && !kat) {
            multiBatchDefaults.value.work_order_id = "";
        }
        multiRows.value.forEach((row) => {
            if (row.satuan === "-") row.satuan = "";
            if (row.volume === 1) row.volume = "";
        });
    }
}

function createNewMultiRow(overrides = {}) {
    const kat = multiBatchDefaults.value.kategori || "";
    const isSimp = SIMPLIFIED_CATEGORIES.includes(kat);
    const rawOverrideSat = overrides.satuan || "";
    const isCustSat = !isSimp && isManualSatuan(rawOverrideSat);

    return {
        id: "mrow_" + Date.now() + "_" + Math.random().toString(36).substring(2, 7),
        jenis_transaksi: overrides.jenis_transaksi || "",
        nama_transaksi: overrides.nama_transaksi || "",
        volume: isSimp ? 1 : (overrides.volume !== undefined ? overrides.volume : ""),
        satuan: isSimp ? "-" : (isCustSat ? CUSTOM_SATUAN_VALUE : rawOverrideSat),
        satuan_manual: isCustSat ? rawOverrideSat : "",
        harga_satuan: overrides.harga_satuan !== undefined && overrides.harga_satuan !== null
            ? overrides.harga_satuan
            : (multiHargaMode.value === "detail" && !isSimp && overrides.nominal ? overrides.nominal : ""),
        nominal: overrides.nominal !== undefined && overrides.nominal !== null ? overrides.nominal : "",
        keterangan: overrides.keterangan || "",
    };
}


function openAddMultiModal() {
    multiBatchDefaults.value = {
        tanggal: "",
        tanggal_pesanan: "",
        tanggal_kedatangan: "",
        kategori: "",
        arus: "",
        metode_bayar: "",
        supplier_id: "",
        perlu_npo: "",
        work_order_id: "",
    };
    selectedMultiWoPeriodeId.value = "";
    multiHargaMode.value = "detail";
    multiRows.value = [];
    showPasteBox.value = false;
    pasteTextRaw.value = "";
    showMultiModal.value = true;
}

function addMultiRow() {
    if (!isMultiDefaultsComplete.value) {
        toast.warning("Lengkapi semua Nilai Bawaan terlebih dahulu sebelum menambah baris.");
        return;
    }
    multiRows.value.push(createNewMultiRow());
}

function removeMultiRow(idx) {
    multiRows.value.splice(idx, 1);
}

const toast = useToast();
const showConfirmApproveModal = ref(false);
const trxToApprove = ref(null);

function resetMultiRows() {
    multiRows.value = [];
}

function getMultiRowTotal(row) {
    const isSimp = SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.value.kategori);
    if (isSimp || multiHargaMode.value === "ringkas") {
        return Number(row?.nominal) || 0;
    }
    const vol = parseFloat(String(row?.volume || "").replace(",", ".")) || 0;
    const hSat = Number(row?.harga_satuan) || 0;
    return Math.round(vol * hSat);
}

function getMultiRowUnitPrice(row) {
    const vol = parseFloat(String(row?.volume || "").replace(",", ".")) || 0;
    const tot = Number(row?.nominal) || 0;
    if (vol <= 0 || tot <= 0) return 0;
    return Math.round(tot / vol);
}

function switchMultiHargaMode(nextMode) {
    if (multiHargaMode.value === nextMode) return;
    multiRows.value.forEach((row) => {
        const vol = parseFloat(String(row.volume || "").replace(",", ".")) || 0;
        if (nextMode === "detail") {
            const tot = Number(row.nominal) || 0;
            row.harga_satuan = vol > 0 && tot > 0 ? Math.round(tot / vol) : "";
        } else {
            if (row.harga_satuan !== "" && vol > 0) {
                row.nominal = Math.round(vol * Number(row.harga_satuan));
            }
        }
    });
    multiHargaMode.value = nextMode;
}

function onMultiRowHargaSatuanInput(row, event) {
    const raw = event.target.value;
    const digitsOnly = raw.replace(/\D/g, "");
    if (!digitsOnly) {
        row.harga_satuan = "";
        event.target.value = "";
        return;
    }
    const num = parseInt(digitsOnly, 10);
    row.harga_satuan = num;
    event.target.value = "Rp " + num.toLocaleString("id-ID");
}

const totalNominalMulti = computed(() => {
    return multiRows.value.reduce((sum, r) => sum + getMultiRowTotal(r), 0);
});

function isPettyCashMethodVal(metode) {
    const m = String(metode || "").toLowerCase();
    return m.includes("kecil") || m.includes("petty");
}

function isInternalPettyTransferItem(item, isAdjustment = false) {
    if (isAdjustment) {
        return item?.jenis === "Petty Cash" && !isPettyCashMethodVal(item?.metode_bayar);
    }
    const isPettyKat = item?.kategori === "Petty Cash" || (item?.kategori === "Operasional" && item?.jenis_transaksi === "Petty Cash");
    return isPettyKat && !isPettyCashMethodVal(item?.metode_bayar);
}

const currentSaldos = computed(() => {
    let kasBank = Number(props.saldoAwal?.nominal || 0);
    let pettyCash = 0;

    for (const p of props.penyesuaianList || []) {
        const jml = Number(p?.jumlah || 0);
        if (isInternalPettyTransferItem(p, true)) {
            const isOutFromBank = p?.arah !== "masuk";
            kasBank += isOutFromBank ? -jml : jml;
            pettyCash += isOutFromBank ? jml : -jml;
        } else if (p?.jenis === "Petty Cash" || isPettyCashMethodVal(p?.metode_bayar)) {
            pettyCash += p?.arah === "masuk" ? jml : -jml;
        } else {
            kasBank += p?.arah === "masuk" ? jml : -jml;
        }
    }

    for (const trx of props.transaksiList || []) {
        if (trx?.status !== "Berhasil") continue;
        const nom = Number(trx?.nominal || 0);
        if (isInternalPettyTransferItem(trx, false)) {
            const isOutFromBank = trx?.arus !== "Masuk";
            kasBank += isOutFromBank ? -nom : nom;
            pettyCash += isOutFromBank ? nom : -nom;
        } else if (trx?.kategori === "Petty Cash" || isPettyCashMethodVal(trx?.metode_bayar)) {
            pettyCash += trx?.arus === "Masuk" ? nom : -nom;
        } else {
            kasBank += trx?.arus === "Masuk" ? nom : -nom;
        }
    }

    return { kasBank, pettyCash };
});

function computeBalancePreview(kategori, jenisTransaksi, arus, metodeBayar, nominal) {
    const nom = Math.max(0, Number(nominal) || 0);
    const kasBankAwal = currentSaldos.value.kasBank;
    const pettyCashAwal = currentSaldos.value.pettyCash;
    const totalPemasukan = arus === "Masuk" ? nom : 0;
    const totalPengeluaran = arus === "Keluar" ? nom : 0;

    let kasBankEstimasi = kasBankAwal;
    let pettyCashEstimasi = pettyCashAwal;

    if (nom > 0 && arus && metodeBayar) {
        const isPettyKat = kategori === "Petty Cash" || (kategori === "Operasional" && jenisTransaksi === "Petty Cash");
        if (isPettyKat && !isPettyCashMethodVal(metodeBayar)) {
            const isOutFromBank = arus !== "Masuk";
            kasBankEstimasi += isOutFromBank ? -nom : nom;
            pettyCashEstimasi += isOutFromBank ? nom : -nom;
        } else if (isPettyCashMethodVal(metodeBayar)) {
            const delta = arus === "Masuk" ? nom : -nom;
            pettyCashEstimasi += delta;
        } else {
            const delta = arus === "Masuk" ? nom : -nom;
            kasBankEstimasi += delta;
        }
    }

    return {
        totalPemasukan,
        totalPengeluaran,
        kasBankAwal,
        kasBankEstimasi,
        pettyCashAwal,
        pettyCashEstimasi,
    };
}

const tunggalBalancePreview = computed(() => {
    const nom = !isSimplifiedCategory.value && hargaInputMode.value === "detail"
        ? computedTotalFromDetail.value
        : (Number(manualForm.value.nominal) || 0);
    return computeBalancePreview(
        manualForm.value.kategori,
        manualForm.value.jenis_transaksi,
        manualForm.value.arus,
        manualForm.value.metode_bayar,
        nom
    );
});

const multiBalancePreview = computed(() => {
    const def = multiBatchDefaults.value;
    const hasPettyJenis = def.kategori === "Operasional" && multiRows.value.some((r) => r.jenis_transaksi === "Petty Cash");
    if (hasPettyJenis && !isPettyCashMethodVal(def.metode_bayar)) {
        const pettySum = multiRows.value
            .filter((r) => r.jenis_transaksi === "Petty Cash")
            .reduce((s, r) => s + getMultiRowTotal(r), 0);
        const nonPettySum = Math.max(0, totalNominalMulti.value - pettySum);
        const base = computeBalancePreview(def.kategori, "", def.arus, def.metode_bayar, nonPettySum);
        const isOutFromBank = def.arus !== "Masuk";
        return {
            totalPemasukan: def.arus === "Masuk" ? totalNominalMulti.value : 0,
            totalPengeluaran: def.arus === "Keluar" ? totalNominalMulti.value : 0,
            kasBankAwal: base.kasBankAwal,
            kasBankEstimasi: base.kasBankEstimasi + (def.arus && def.metode_bayar ? (isOutFromBank ? -pettySum : pettySum) : 0),
            pettyCashAwal: base.pettyCashAwal,
            pettyCashEstimasi: base.pettyCashEstimasi + (def.arus && def.metode_bayar ? (isOutFromBank ? pettySum : -pettySum) : 0),
        };
    }
    return computeBalancePreview(
        def.kategori,
        "",
        def.arus,
        def.metode_bayar,
        totalNominalMulti.value
    );
});

const isTunggalSaldoMinus = computed(
    () => tunggalBalancePreview.value.kasBankEstimasi < 0 || tunggalBalancePreview.value.pettyCashEstimasi < 0
);
const isMultiSaldoMinus = computed(
    () => multiBalancePreview.value.kasBankEstimasi < 0 || multiBalancePreview.value.pettyCashEstimasi < 0
);

const filledMultiRowsCount = computed(() => {
    return multiRows.value.filter((r) => r.nama_transaksi && r.nama_transaksi.trim()).length;
});

function formatNominalRupiah(val) {
    if (val === "" || val === null || val === undefined) return "";
    const clean = String(val).replace(/\D/g, "");
    if (!clean) return "";
    const num = parseInt(clean, 10);
    return "Rp " + num.toLocaleString("id-ID");
}

function onMultiRowNominalInput(row, event) {
    const raw = event.target.value;
    const digitsOnly = raw.replace(/\D/g, "");
    if (!digitsOnly) {
        row.nominal = "";
        event.target.value = "";
        return;
    }
    const num = parseInt(digitsOnly, 10);
    row.nominal = num;
    event.target.value = "Rp " + num.toLocaleString("id-ID");
}

// Parser data salinan dari Excel / Spreadsheet
function parsePastedMultiText(text) {
    if (!text || typeof text !== "string") return [];

    const lines = text.trim().split(/\r?\n/);
    const parsed = [];
    const supplierList = props.suppliers || [];

    const cleanNumber = (val) => {
        if (!val) return "";
        const numStr = String(val).replace(/Rp|\.|\s/gi, "").replace(",", ".");
        const parsedNum = parseFloat(numStr);
        return !isNaN(parsedNum) ? Math.round(parsedNum) : "";
    };

    const cleanFloat = (val) => {
        if (!val) return "";
        const numStr = String(val).replace(",", ".").replace(/[^\d.]/g, "");
        const parsedNum = parseFloat(numStr);
        return !isNaN(parsedNum) ? parsedNum : "";
    };

    for (let rawLine of lines) {
        const line = rawLine.trim();
        if (!line) continue;

        let cells = [];
        if (line.includes("\t")) {
            cells = line.split("\t").map((c) => c.trim());
        } else if (line.includes("|")) {
            cells = line.split("|").map((c) => c.trim());
        } else if (line.includes(";")) {
            cells = line.split(";").map((c) => c.trim());
        } else {
            cells = [line];
        }

        if (cells.length === 0 || (cells.length === 1 && !cells[0])) continue;

        const firstLower = cells[0].toLowerCase();
        if (
            firstLower.includes("nama") ||
            firstLower.includes("uraian") ||
            firstLower.includes("barang") ||
            firstLower.includes("tanggal") ||
            firstLower === "no"
        ) {
            continue;
        }

        let nama = "";
        let vol = "";
        let satuan = multiBatchDefaults.value.satuan || "Kg";
        let nominal = "";
        let supplierId = multiBatchDefaults.value.supplier_id || "";
        let vendor = "";
        let ket = "";
        let tgl = multiBatchDefaults.value.tanggal || getTodayStr();
        let kategori = multiBatchDefaults.value.kategori || "Bahan Baku";

        if (cells.length === 1) {
            nama = cells[0];
        } else if (cells.length === 2) {
            nama = cells[0];
            nominal = cleanNumber(cells[1]);
        } else if (cells.length === 3) {
            nama = cells[0];
            vol = cleanFloat(cells[1]);
            nominal = cleanNumber(cells[2]);
        } else if (cells.length === 4) {
            nama = cells[0];
            vol = cleanFloat(cells[1]);
            satuan = cells[2] || satuan;
            nominal = cleanNumber(cells[3]);
        } else if (cells.length === 5) {
            nama = cells[0];
            vol = cleanFloat(cells[1]);
            satuan = cells[2] || satuan;
            nominal = cleanNumber(cells[3]);
            const supMatch = supplierList.find((s) => s.nama_usaha.toLowerCase().includes(cells[4].toLowerCase()));
            if (supMatch) {
                supplierId = supMatch.id;
                vendor = supMatch.nama_usaha;
            } else {
                ket = cells[4];
            }
        } else if (cells.length === 6) {
            nama = cells[0];
            vol = cleanFloat(cells[1]);
            satuan = cells[2] || satuan;
            nominal = cleanNumber(cells[3]);
            const supMatch = supplierList.find((s) => s.nama_usaha.toLowerCase().includes(cells[4].toLowerCase()));
            if (supMatch) {
                supplierId = supMatch.id;
                vendor = supMatch.nama_usaha;
            } else {
                vendor = cells[4];
            }
            ket = cells[5];
        } else if (cells.length >= 7) {
            if (cells[0].match(/^\d{4}-\d{2}-\d{2}$/)) {
                tgl = cells[0];
            } else if (cells[0].match(/^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{4}$/)) {
                const parts = cells[0].split(/[\/\-]/);
                tgl = `${parts[2]}-${parts[1].padStart(2, "0")}-${parts[0].padStart(2, "0")}`;
            }

            if (TRANSAKSI_CATEGORIES.includes(cells[1])) {
                kategori = cells[1];
            }

            nama = cells[2];
            vol = cleanFloat(cells[3]);
            satuan = cells[4] || satuan;
            nominal = cleanNumber(cells[5]);

            if (cells[6]) {
                const supMatch = supplierList.find((s) => s.nama_usaha.toLowerCase().includes(cells[6].toLowerCase()));
                if (supMatch) {
                    supplierId = supMatch.id;
                    vendor = supMatch.nama_usaha;
                } else {
                    vendor = cells[6];
                }
            }
            if (cells[7]) {
                ket = cells[7];
            }
        }

        parsed.push({
            tanggal: tgl,
            tanggal_pesanan: tgl,
            kategori: kategori,
            nama_transaksi: nama,
            volume: vol,
            satuan: satuan,
            nominal: nominal,
            supplier_id: supplierId,
            vendor: vendor,
            keterangan: ket,
        });
    }

    return parsed;
}

function handleApplyPasteBox() {
    if (!pasteTextRaw.value.trim()) {
        showPasteBox.value = false;
        return;
    }

    const items = parsePastedMultiText(pasteTextRaw.value);
    if (items.length === 0) {
        toast.warning("Tidak ada baris data valid yang terdeteksi dari teks yang ditempel.");
        return;
    }

    const isOnlyEmptyRows = multiRows.value.every((r) => !r.nama_transaksi && !r.nominal);
    if (isOnlyEmptyRows) {
        multiRows.value = [];
    }

    items.forEach((item) => {
        multiRows.value.push(createNewMultiRow(item));
    });

    pasteTextRaw.value = "";
    showPasteBox.value = false;
}

function handleTablePasteEvent(event, targetRowIdx = null) {
    const clipboardData = event.clipboardData || window.clipboardData;
    if (!clipboardData) return;
    const pastedText = clipboardData.getData("text");
    if (!pastedText) return;

    if (pastedText.includes("\n") || pastedText.includes("\t")) {
        event.preventDefault();
        const items = parsePastedMultiText(pastedText);
        if (items.length === 0) return;

        const startIdx = targetRowIdx !== null ? targetRowIdx : multiRows.value.length;

        items.forEach((item, offset) => {
            const currentIdx = startIdx + offset;
            if (currentIdx < multiRows.value.length) {
                const existing = multiRows.value[currentIdx];
                existing.nama_transaksi = item.nama_transaksi || existing.nama_transaksi;
                if (item.volume !== "") existing.volume = item.volume;
                if (item.satuan) existing.satuan = item.satuan;
                if (item.nominal !== "") existing.nominal = item.nominal;
                if (item.supplier_id) existing.supplier_id = item.supplier_id;
                if (item.keterangan) existing.keterangan = item.keterangan;
            } else {
                multiRows.value.push(createNewMultiRow(item));
            }
        });
    }
}

function submitMultiTransactions() {
    const def = multiBatchDefaults.value;
    const isSimp = SIMPLIFIED_CATEGORIES.includes(def.kategori);

    if (!def.tanggal) {
        toast.error("Nilai Bawaan: Tanggal bayar wajib diisi.");
        return;
    }
    if (!isSimp && !def.tanggal_pesanan) {
        toast.error("Nilai Bawaan: Tanggal pesan wajib diisi.");
        return;
    }
    if (!isSimp && !def.tanggal_kedatangan) {
        toast.error("Nilai Bawaan: Tanggal kedatangan wajib diisi.");
        return;
    }
    if (!isSimp && def.tanggal_kedatangan < def.tanggal_pesanan) {
        toast.error("Nilai Bawaan: Tanggal kedatangan tidak boleh sebelum tanggal pesan.");
        return;
    }
    if (!isSimp && def.tanggal < def.tanggal_pesanan) {
        toast.error("Nilai Bawaan: Tanggal bayar tidak boleh sebelum tanggal pesan.");
        return;
    }
    if (!def.kategori) {
        toast.error("Nilai Bawaan: Kategori transaksi wajib dipilih.");
        return;
    }
    if (!def.arus || !["Masuk", "Keluar"].includes(def.arus)) {
        toast.error("Nilai Bawaan: Arus kas wajib dipilih (Masuk atau Keluar).");
        return;
    }
    if (!def.metode_bayar) {
        toast.error("Nilai Bawaan: Metode pembayaran wajib dipilih.");
        return;
    }
    if (!isSimp && !def.supplier_id) {
        toast.error("Nilai Bawaan: Supplier / Penerima wajib dipilih.");
        return;
    }
    if (!isSimp && !["ya", "tidak"].includes(def.perlu_npo)) {
        toast.error("Nilai Bawaan: Status PO wajib dipilih (Ya atau Tidak).");
        return;
    }
    if (!isSimp && !def.work_order_id) {
        toast.error("Nilai Bawaan: Sandingkan Work Order wajib dipilih.");
        return;
    }

    if (isMultiSaldoMinus.value) {
        toast.error("Estimasi sisa saldo Kas Bank atau Petty Cash tidak boleh minus.");
        return;
    }

    if (multiRows.value.length === 0) {
        toast.error("Harap tambahkan dan isi setidaknya satu baris transaksi.");
        return;
    }

    for (let i = 0; i < multiRows.value.length; i++) {
        const row = multiRows.value[i];
        const rowNum = i + 1;

        if (def.kategori === "Operasional" && !row.jenis_transaksi) {
            toast.error(`Baris #${rowNum}: Jenis operasional wajib dipilih.`);
            return;
        }
        if (!row.nama_transaksi || !row.nama_transaksi.trim()) {
            toast.error(`Baris #${rowNum}: ${isSimp ? "Uraian transaksi" : "Nama barang/bahan"} wajib diisi.`);
            return;
        }
        if (!isSimp) {
            const cleanVol = String(row.volume || "").replace(",", ".");
            const volNum = parseFloat(cleanVol);
            if (row.volume === "" || row.volume === null || row.volume === undefined || isNaN(volNum) || volNum <= 0) {
                toast.error(`Baris #${rowNum}: Volume (jumlah) wajib diisi angka lebih dari 0.`);
                return;
            }
            if (!row.satuan) {
                toast.error(`Baris #${rowNum}: Satuan wajib dipilih.`);
                return;
            }
            if (row.satuan === CUSTOM_SATUAN_VALUE && (!row.satuan_manual || !row.satuan_manual.trim())) {
                toast.error(`Baris #${rowNum}: Nama satuan manual wajib diisi.`);
                return;
            }
        }
        if (!isSimp && multiHargaMode.value === "detail") {
            if (row.harga_satuan === "" || row.harga_satuan === null || row.harga_satuan === undefined || Number(row.harga_satuan) < 0) {
                toast.error(`Baris #${rowNum}: Harga satuan wajib diisi.`);
                return;
            }
        } else {
            if (row.nominal === "" || row.nominal === null || row.nominal === undefined || Number(row.nominal) < 0) {
                toast.error(`Baris #${rowNum}: Nominal transaksi wajib diisi.`);
                return;
            }
        }
        if (!row.keterangan || !row.keterangan.trim()) {
            toast.error(`Baris #${rowNum}: Keterangan wajib diisi.`);
            return;
        }
    }

    let supName = "-";
    if (!isSimp && def.supplier_id) {
        const foundSup = (props.suppliers || []).find((s) => String(s.id) === String(def.supplier_id));
        if (foundSup) {
            supName = foundSup.nama_usaha;
        }
    }

    const payloadItems = multiRows.value.map((r) => {
        const usePo = !isSimp && def.perlu_npo === "ya";
        return {
            tanggal: def.tanggal,
            tanggal_pesanan: isSimp ? def.tanggal : def.tanggal_pesanan,
            tanggal_kedatangan: isSimp ? def.tanggal : def.tanggal_kedatangan,
            kategori: def.kategori,
            jenis_transaksi: def.kategori === "Operasional" ? r.jenis_transaksi : null,
            arus: def.arus,
            status: "Tertunda",
            perlu_npo: usePo,
            work_order_id: isSimp ? null : (def.work_order_id === "manual" ? null : (def.work_order_id || null)),
            nama_transaksi: r.nama_transaksi.trim(),
            volume: isSimp ? 1 : parseFloat(String(r.volume || "").replace(",", ".")),
            satuan: isSimp ? "-" : (r.satuan === CUSTOM_SATUAN_VALUE ? r.satuan_manual.trim() : r.satuan),
            supplier_id: isSimp ? null : (def.supplier_id || null),
            vendor: isSimp ? "-" : (supName || "-"),
            nominal: getMultiRowTotal(r),
            keterangan: r.keterangan.trim(),
            metode_bayar: def.metode_bayar,
        };
    });

    isSubmittingMulti.value = true;

    router.post(
        "/keuangan/transaksi/batch",
        { items: payloadItems },
        {
            preserveScroll: true,
            onSuccess: () => {
                isSubmittingMulti.value = false;
                showMultiModal.value = false;
                multiRows.value = [];
            },
            onError: () => {
                isSubmittingMulti.value = false;
                toast.error("Terjadi kesalahan saat menyimpan transaksi multi. Silakan periksa kembali data Anda.");
            },
        }
    );
}

// Mode input harga: 'ringkas' (input harga total -> hitung satuan) | 'detail' (input harga satuan -> hitung total)
const hargaInputMode = ref("detail");
const hargaSatuanInput = ref("");

const formattedHargaSatuan = computed({
    get() {
        if (hargaSatuanInput.value === "" || hargaSatuanInput.value === null || hargaSatuanInput.value === undefined) {
            return "";
        }
        const num = Math.round(Number(hargaSatuanInput.value) || 0);
        return num > 0 ? num.toLocaleString("id-ID") : (num === 0 ? "0" : "");
    },
    set(val) {
        if (!val) {
            hargaSatuanInput.value = "";
            return;
        }
        const clean = String(val).replace(/\D/g, "");
        hargaSatuanInput.value = clean ? parseInt(clean, 10) : "";
    },
});

const computedTotalFromDetail = computed(() => {
    const vol = Number(manualForm.value.volume) || 0;
    const hSat = Number(hargaSatuanInput.value) || 0;
    return Math.round(vol * hSat);
});

const computedHargaSatuanFromTotal = computed(() => {
    const vol = Number(manualForm.value.volume) || 0;
    const tot = Number(manualForm.value.nominal) || 0;
    if (vol <= 0 || tot <= 0) return 0;
    return tot / vol;
});

watch(
    [hargaInputMode, hargaSatuanInput, () => manualForm.value.volume],
    ([mode]) => {
        if (!showManualModal.value || isSimplifiedCategory.value) return;
        if (mode === "detail") {
            const vol = Number(manualForm.value.volume) || 0;
            const hSat = Number(hargaSatuanInput.value) || 0;
            manualForm.value.nominal = vol > 0 && hSat > 0 ? Math.round(vol * hSat) : "";
        }
    },
);

function switchHargaInputMode(nextMode) {
    if (hargaInputMode.value === nextMode) return;
    const vol = Number(manualForm.value.volume) || 0;
    if (nextMode === "detail") {
        const tot = Number(manualForm.value.nominal) || 0;
        hargaSatuanInput.value = vol > 0 && tot > 0 ? Math.round(tot / vol) : "";
    } else {
        if (hargaSatuanInput.value !== "" && vol > 0) {
            manualForm.value.nominal = Math.round(vol * Number(hargaSatuanInput.value));
        }
    }
    hargaInputMode.value = nextMode;
}

// Formatter dua arah untuk field input nominal (dengan format Rp dan titik ribuan)
const formattedNominal = computed({
    get() {
        if (manualForm.value.nominal === "" || manualForm.value.nominal === null || manualForm.value.nominal === undefined) {
            return "";
        }
        const num = Math.round(Number(manualForm.value.nominal) || 0);
        return num > 0 ? num.toLocaleString("id-ID") : (num === 0 ? "0" : "");
    },
    set(val) {
        if (!val) {
            manualForm.value.nominal = "";
            return;
        }
        const clean = String(val).replace(/\D/g, "");
        manualForm.value.nominal = clean ? parseInt(clean, 10) : "";
    },
});

function onSupplierSelectChange() {
    if (!manualForm.value.supplier_id) {
        manualForm.value.vendor = "";
        return;
    }
    const found = (props.suppliers || []).find((s) => String(s.id) === String(manualForm.value.supplier_id));
    if (found) {
        manualForm.value.vendor = found.nama_usaha;
    }
}

// State Modal Aksi Baris Transaksi (Ringkas)
const showRowActionModal = ref(false);
const actionTargetTrx = ref(null);

function openRowActionModal(trx) {
    actionTargetTrx.value = trx;
    showRowActionModal.value = true;
}

function closeRowActionModal() {
    showRowActionModal.value = false;
}

// State Modal Detail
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

// State Modal Konfirmasi Hapus (Tunggal & Massal)
const showDeleteModal = ref(false);
const itemToDelete = ref(null);
const selectedManualIds = ref([]);
const showBulkDeleteModal = ref(false);
const isBulkDeleting = ref(false);

// State Dropdown & Modal Download (Nota PO & Kuitansi)
const showDownloadDropdown = ref(false);
const showReceiptModal = ref(false);
const selectedReceiptTrx = ref(null);
const isDownloadingNotaPo = ref(false);

// State Dropdown Aksi Download per Baris Tabel
const activeRowDropdownId = ref(null);

function toggleRowDropdown(id) {
    if (activeRowDropdownId.value === id) {
        activeRowDropdownId.value = null;
    } else {
        activeRowDropdownId.value = id;
    }
}

function openReceiptModal(trx = null) {
    selectedReceiptTrx.value = trx;
    showReceiptModal.value = true;
}

function angkaKeTerbilang(nilai) {
    const angka = Math.floor(Math.abs(Number(nilai) || 0));
    if (angka === 0) return "Nol";
    const satuan = [
        "",
        "Satu",
        "Dua",
        "Tiga",
        "Empat",
        "Lima",
        "Enam",
        "Tujuh",
        "Delapan",
        "Sembilan",
        "Sepuluh",
        "Sebelas",
    ];
    if (angka < 12) return satuan[angka];
    if (angka < 20) return angkaKeTerbilang(angka - 10) + " Belas";
    if (angka < 100) {
        const sisa = angka % 10;
        return (
            angkaKeTerbilang(Math.floor(angka / 10)) +
            " Puluh" +
            (sisa !== 0 ? " " + satuan[sisa] : "")
        );
    }
    if (angka < 200) {
        const sisa = angka - 100;
        return "Seratus" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 1000) {
        const sisa = angka % 100;
        return (
            angkaKeTerbilang(Math.floor(angka / 100)) +
            " Ratus" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    if (angka < 2000) {
        const sisa = angka - 1000;
        return "Seribu" + (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "");
    }
    if (angka < 1000000) {
        const sisa = angka % 1000;
        return (
            angkaKeTerbilang(Math.floor(angka / 1000)) +
            " Ribu" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    if (angka < 1000000000) {
        const sisa = angka % 1000000;
        return (
            angkaKeTerbilang(Math.floor(angka / 1000000)) +
            " Juta" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    if (angka < 1000000000000) {
        const sisa = angka % 1000000000;
        return (
            angkaKeTerbilang(Math.floor(angka / 1000000000)) +
            " Miliar" +
            (sisa !== 0 ? " " + angkaKeTerbilang(sisa) : "")
        );
    }
    return (
        angkaKeTerbilang(Math.floor(angka / 1000000000000)) +
        " Triliun" +
        (angka % 1000000000000 !== 0 ? " " + angkaKeTerbilang(angka % 1000000000000) : "")
    );
}

// Download Kuitansi PDF khusus untuk 1 baris transaksi ini saja (Langsung Unduh)
async function handleDownloadKuitansiSingleDirect(trx) {
    if (!trx) return;
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri", "kop_kanan"], "Kuitansi Transaksi PDF");
    if (!confirmed) return;
    try {
        const doc = new jsPDF({
            orientation: "portrait",
            unit: "mm",
            format: "a4",
            compress: true,
        });

        const batchId = trx?.batch_uuid ? String(trx.batch_uuid) : "";
        const batchRows = batchId
            ? (filteredTransactions.value || []).filter((r) => String(r.batch_uuid || "") === batchId)
            : [];
        const baseKuitansiInput = batchRows.length > 1
            ? [{
                  ...batchRows[0],
                  _multiItems: batchRows,
                  nominal: batchRows.reduce((s, r) => s + (Number(r.nominal) || 0), 0),
              }]
            : [trx];
        const kuitansiRows = expandKuitansiRows(baseKuitansiInput);
        const kopConfig = getActiveKopConfig(props.unitSppg);
        const kopLogos = await resolveKopLogosForExport(kopConfig);
        const logoKiriSmall = kopLogos.kiri?.dataUrl ? await downscaleLogoForPdf(kopLogos.kiri.dataUrl, 120) : null;
        const logoKananSmall = kopLogos.kanan?.dataUrl ? await downscaleLogoForPdf(kopLogos.kanan.dataUrl, 120) : null;
        const rawSppgName = kopConfig?.nama_instansi_1 || props.unitSppg?.nama_sppg || props.unitSppg?.nama || "Satuan Pelayanan Pemenuhan Gizi (SPPG)";
        const titleSppgName = formatSppgTitleCase(rawSppgName);
        const supObjKwt = resolveSupplierForTrx(trx);
        const ownerName = supObjKwt?.nama_sesuai_nib || supObjKwt?.nama_pemilik_rekening || supObjKwt?.nama_pemilik;
        const fallbackKatPenerima = (() => {
            const kat = String(trx.kategori || "");
            if (kat === "Gaji Pengawas Gizi") return props.pejabatSppg?.pengawas_gizi || props.unitSppg?.nama_pengawas_gizi || "Pengawas Gizi SPPG";
            if (kat === "Gaji Pengawas Keuangan") return props.pejabatSppg?.pengawas_keuangan || props.unitSppg?.nama_pengawas_keuangan || "Pengawas Keuangan SPPG";
            if (kat === "Gaji Relawan") return "Relawan SPPG";
            if (kat === "Insentif PIC PM") return "PIC Penerima Manfaat";
            if (kat === "Insentif Fasilitas") return props.unitSppg?.nama_mitra || props.unitSppg?.nama_yayasan || "Pengelola Fasilitas / Mitra";
            if (kat === "Dana Bantuan Pemerintah") return "Badan Gizi Nasional (BGN)";
            return "Penerima";
        })();

        kuitansiRows.forEach((row, idx) => {
            if (idx > 0) doc.addPage();
            const noKwt = formatNomorDokumenKeuangan(row, "KUI", idx);

            // 1. Kop Dokumen Resmi (cek Pribadi -> Publik)
            try {
                if (logoKiriSmall) {
                    doc.addImage(logoKiriSmall, "JPEG", 18, 14, 18, 18, "kop_kiri", "FAST");
                }
            } catch (e) {}

            try {
                if (logoKananSmall) {
                    doc.addImage(logoKananSmall, "JPEG", 174, 14, 18, 18, "kop_kanan", "FAST");
                }
            } catch (e) {}

            doc.setFont("times", "bold");
            doc.setFontSize(11.5);
            doc.setTextColor(0, 0, 0);
            doc.text(
                (kopConfig?.nama_instansi_1 || props.unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)").toUpperCase(),
                105,
                18.5,
                { align: "center" }
            );

            const instansi2Pdf = (kopConfig?.nama_instansi_2 || props.unitSppg?.nama_yayasan || "").toUpperCase();
            if (instansi2Pdf) {
                doc.setFontSize(10.5);
                doc.text(instansi2Pdf, 105, 23.5, { align: "center" });
            }

            doc.setFont("times", "normal");
            doc.setFontSize(8.5);
            doc.setTextColor(30, 41, 59);
            const alamatPdf = kopConfig?.alamat_lengkap || props.unitSppg?.alamat_lengkap || "";
            if (alamatPdf) {
                doc.text(alamatPdf, 105, 28, { align: "center" });
            }

            const emailStr = (kopConfig?.email || props.unitSppg?.email) ? `E-mail: ${kopConfig?.email || props.unitSppg?.email}` : "";
            if (emailStr) {
                doc.text(emailStr, 105, 32, { align: "center" });
            }

            // Garis Ganda Pembatas Kop
            doc.setDrawColor(0, 0, 0);
            doc.setLineWidth(0.6);
            doc.line(18, 36, 192, 36);
            doc.setLineWidth(0.2);
            doc.line(18, 37, 192, 37);

            // 2. Judul K U I T A N S I & Nomor
            doc.setFont("times", "bold");
            doc.setFontSize(15);
            doc.setTextColor(0, 0, 0);
            doc.text("K U I T A N S I", 105, 47, { align: "center" });

            doc.setLineWidth(0.4);
            doc.line(82, 48.5, 128, 48.5);

            doc.setFont("times", "normal");
            doc.setFontSize(10.5);
            doc.setTextColor(30, 41, 59);
            doc.text(noKwt, 105, 54, { align: "center" });

            // 3. Rincian Badan Kuitansi
            let curY = 66;
            doc.setFont("times", "normal");
            doc.setFontSize(11);
            doc.setTextColor(0, 0, 0);

            // Baris 1: Sudah Terima dari
            doc.text("Sudah Terima dari", 20, curY);
            doc.text(":", 58, curY);
            doc.text(`Pengawas Keuangan ${titleSppgName}`, 62, curY);

            curY += 5.5;
            doc.setFont("times", "normal");
            doc.text("ID SPPG : ", 62, curY);
            const idW = doc.getTextWidth("ID SPPG : ");
            doc.setFont("times", "bold");
            doc.text(props.unitSppg?.id_sppg || "-", 62 + idW, curY);

            // Baris 2: Uang Sejumlah
            curY += 10.5;
            doc.setFont("times", "normal");
            doc.text("Uang Sejumlah", 20, curY);
            doc.text(":", 58, curY);

            doc.setFont("times", "italic");
            doc.setFontSize(10.5);
            const terbilangText = `${angkaKeTerbilang(row.nominal || 0)} Rupiah`;
            const terbilangLines = doc.splitTextToSize(terbilangText, 122);
            const boxH = Math.max(9, terbilangLines.length * 4.8 + 4.5);

            doc.setFillColor(248, 250, 252);
            doc.setDrawColor(203, 213, 225);
            doc.setLineWidth(0.25);
            doc.roundedRect(62, curY - 5, 128, boxH, 1.5, 1.5, "FD");

            doc.setTextColor(15, 23, 42);
            doc.text(terbilangLines, 65, curY);

            // Nominal Rp
            curY += boxH + 4.5;
            doc.setFont("times", "bold");
            doc.setFontSize(13);
            doc.setTextColor(0, 0, 0);
            const fmtNom = new Intl.NumberFormat("id-ID").format(row.nominal || 0);
            doc.text(`Rp. ${fmtNom},-`, 62, curY);

            // Baris 3: Untuk Pembayaran
            curY += 10.5;
            doc.setFont("times", "normal");
            doc.setFontSize(11);
            doc.text("Untuk Pembayaran", 20, curY);
            doc.text(":", 58, curY);

            const uraianParts = [];
            if (Array.isArray(row._multiItems) && row._multiItems.length > 1) {
                const itemDescriptions = row._multiItems.map((it) => {
                    const nm = String(it.nama_transaksi || "-").trim();
                    const volText = (it.volume || it.qty) ? `${it.volume || it.qty} ${it.satuan && it.satuan !== "-" ? it.satuan : "Kg"}` : "";
                    const nomText = props.formatRupiah(Number(it.nominal) || 0);
                    const ketClean = it.keterangan && it.keterangan !== "-" ? String(it.keterangan).replace(/\s*\[REF:[^\]]+\]/g, "").trim() : "";
                    const detail = [volText, nomText, ketClean].filter(Boolean).join(" - ");
                    return detail ? `${nm} (${detail})` : nm;
                });
                uraianParts.push(`Pembelian ${itemDescriptions.join(", ")}`);
            } else {
                if (row.nama_transaksi) {
                    const nm = String(row.nama_transaksi).trim();
                    const isAlreadyPaymentTitle = /^(pembayaran|gaji|insentif|dana|honor)/i.test(nm);
                    uraianParts.push(isAlreadyPaymentTitle ? nm : `Pembelian ${nm}`);
                }
                if (!row._recipient_item && (row.volume || row.qty)) {
                    uraianParts.push(`(${row.volume || row.qty} ${row.satuan && row.satuan !== '-' ? row.satuan : 'Kg'})`);
                }
            }
            if (row.kategori) uraianParts.push(`- Kategori ${row.kategori}`);
            const rec = row._recipient_item || (Array.isArray(row.snapshot_supplier?.penerima_list) && row.snapshot_supplier.penerima_list.length === 1 ? row.snapshot_supplier.penerima_list[0] : null);
            if (rec && rec.nama) {
                const satPm = rec.satuan_pm || (String(rec.jabatan || "").toLowerCase().includes("posyandu") ? "PM" : "Siswa");
                const pmPerHari = Number(rec.jumlah_pm) || 0;
                const hariKerja = Number(rec.hari_kerja) || 0;
                const totalPmAkum = Number(rec.total_pm_akumulasi) || (pmPerHari * hariKerja);
                const detailParts = [
                    rec.jabatan && rec.jabatan !== "-" ? rec.jabatan : null,
                    pmPerHari > 0 ? `${pmPerHari.toLocaleString("id-ID")} ${satPm}/hari` : null,
                    hariKerja > 0 ? `${hariKerja} hari kerja` : null,
                    totalPmAkum > 0 ? `Total ${totalPmAkum.toLocaleString("id-ID")} ${satPm}` : null,
                ].filter(Boolean);
                uraianParts.push(`Penerima: ${rec.nama}${detailParts.length ? ` (${detailParts.join(", ")})` : ""}`);
                if (Array.isArray(rec.rincian_harian) && rec.rincian_harian.length > 0) {
                    const harianText = rec.rincian_harian
                        .map((h) => {
                            try {
                                const d = new Date(h.tanggal);
                                const lbl = isNaN(d.getTime()) ? h.tanggal : d.toLocaleDateString("id-ID", { day: "2-digit", month: "short" });
                                return `${lbl}: ${Number(h.jumlah || 0).toLocaleString("id-ID")} ${satPm}`;
                            } catch {
                                return `${h.tanggal}: ${h.jumlah} ${satPm}`;
                            }
                        })
                        .join(", ");
                    uraianParts.push(`| Rincian Harian: ${harianText}`);
                }
            } else if (row.vendor && row.vendor !== "-") {
                const label = row.supplier_id ? "Supplier" : "Penerima";
                uraianParts.push(`${label}: ${row.vendor}`);
            }
            if (!row._recipient_item && !(Array.isArray(row._multiItems) && row._multiItems.length > 1) && row.keterangan && row.keterangan !== "-") {
                const cleanKet = String(row.keterangan).replace(/\s*\[REF:[^\]]+\]/g, "").trim();
                if (cleanKet) uraianParts.push(`- ${cleanKet}`);
            }
            const ketText = uraianParts.join(" ");
            const ketLines = doc.splitTextToSize(ketText, 128);
            doc.text(ketLines, 62, curY);

            // 4. Tanda Tangan 2 Kolom
            const sigY = curY + ketLines.length * 5.2 + 16;
            const tglBayar = row.tanggal ? formatTanggalIndo(row.tanggal) : formatTanggalIndo(new Date());

            doc.setFont("times", "normal");
            doc.setFontSize(11);
            const lokasiUnit = props.unitSppg?.kabupaten || props.unitSppg?.desa || "Lokasi Unit SPPG";
            doc.text(`${lokasiUnit}, ${tglBayar}`, 152, sigY, { align: "center" });

            doc.text("Pengawas Keuangan", 58, sigY + 6, { align: "center" });
            doc.text(titleSppgName, 58, sigY + 11.5, { align: "center" });

            doc.setFont("times", "bold");
            const pengawasNama = props.pejabatSppg?.pengawas_keuangan || props.unitSppg?.nama_pengawas_keuangan || "Pengawas Keuangan";
            const namaKiri = `( ${pengawasNama} )`;
            doc.text(namaKiri, 58, sigY + 42, { align: "center" });
            const namaKiriW = doc.getTextWidth(namaKiri);
            doc.setLineWidth(0.3);
            doc.line(58 - namaKiriW / 2, sigY + 43, 58 + namaKiriW / 2, sigY + 43);

            const namaDagang = row._recipient_item
                ? (row._recipient_item.jabatan && row._recipient_item.jabatan !== "-" ? row._recipient_item.jabatan : "")
                : (supObjKwt?.nama_usaha || (row.supplier_id && row.vendor && row.vendor !== "-" ? row.vendor : ""));
            const penerimaNama = row._recipient_item
                ? (row._recipient_item.nama && row._recipient_item.nama !== "-" ? row._recipient_item.nama : "Penerima")
                : (ownerName || (row.vendor && row.vendor !== "-" ? row.vendor : "") || fallbackKatPenerima);

            doc.setFont("times", "normal");
            doc.text("Yang Menerima,", 152, sigY + 6, { align: "center" });
            if (namaDagang) {
                doc.text(namaDagang, 152, sigY + 11.5, { align: "center" });
            }

            doc.setFont("times", "bold");
            const namaKanan = `( ${penerimaNama} )`;
            doc.text(namaKanan, 152, sigY + 42, { align: "center" });
            const namaKananW = doc.getTextWidth(namaKanan);
            doc.setLineWidth(0.3);
            doc.line(152 - namaKananW / 2, sigY + 43, 152 + namaKananW / 2, sigY + 43);
        });

        const firstRowSup = supObjKwt?.nama_usaha || (trx.supplier_id && trx.vendor && trx.vendor !== "-" ? trx.vendor : "");
        const kuitansiLabel = kuitansiRows.length > 1
            ? (trx.kategori || "Transaksi")
            : (firstRowSup || (kuitansiRows[0]?._recipient_item?.nama) || trx.kategori || "Transaksi");
        const filename = formatKeuanganExportFilename("Kuitansi", props.unitSppg, trx.tanggal || getTodayStr(), trx.tanggal || getTodayStr(), "pdf", kuitansiLabel);
        doc.save(filename);
    } catch (e) {
        toast.error("Gagal mengunduh PDF kuitansi: " + (e?.message || "kesalahan sistem"));
    }
}

const notaPoRowDropdown = ref({
    open: false,
    trx: null,
    top: 0,
    left: 0,
});

function closeNotaPoRowDropdown() {
    notaPoRowDropdown.value = { open: false, trx: null, top: 0, left: 0 };
}

function toggleNotaPoRowDropdown(trx, event) {
    if (notaPoRowDropdown.value.open && notaPoRowDropdown.value.trx?.id === trx?.id) {
        closeNotaPoRowDropdown();
        return;
    }
    const rect = event?.currentTarget?.getBoundingClientRect?.();
    if (!rect) return;
    const menuWidth = 176;
    const menuHeight = 86;
    const left = Math.max(8, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 8));
    const openUp = rect.bottom + 6 + menuHeight > window.innerHeight;
    const top = openUp ? Math.max(8, rect.top - menuHeight - 6) : rect.bottom + 6;
    notaPoRowDropdown.value = { open: true, trx, top, left };
}

function resolveSupplierForTrx(trx) {
    const suppliers = props.suppliers || [];
    if (trx?.supplier_id) {
        const byId = suppliers.find((s) => String(s.id) === String(trx.supplier_id));
        if (byId) return byId;
    }
    const vendorName = (trx?.vendor || trx?.supplier?.nama_usaha || "").trim().toLowerCase();
    if (vendorName && vendorName !== "-") {
        const byName = suppliers.find((s) => (s.nama_usaha || "").trim().toLowerCase() === vendorName);
        if (byName) return byName;
    }
    return trx?.supplier || {};
}

function buildSingleNotaPoPayload(trx) {
    const batchId = trx?.batch_uuid ? String(trx.batch_uuid) : "";
    const batchRows = batchId
        ? (filteredTransactions.value || []).filter((r) => String(r.batch_uuid || "") === batchId)
        : [];
    const targetRows = batchRows.length > 0 ? batchRows : [trx];
    const headTrx = targetRows[0] || trx;

    const supObj = resolveSupplierForTrx(headTrx);
    const basePesananDate = headTrx.tanggal_pesanan || headTrx.tanggal || getTodayStr();
    const poNumberFormatted = formatNomorDokumenKeuangan(headTrx, "PO", 0);

    const supplierInfo = {
        id: headTrx.supplier_id || supObj.id || null,
        nama_usaha: supObj.nama_usaha || headTrx.vendor || "Supplier",
        namaPemilik: supObj.nama_sesuai_nib || supObj.nama_pemilik_rekening || supObj.nama_pemilik || "-",
        alamat: supObj.alamat_lengkap || supObj.alamat || "-",
    };
    const vendorName = supObj.nama_usaha || headTrx.vendor || "Supplier";

    const items = targetRows.map((row) => {
        const vol = Number(row.volume) || Number(row.qty) || 1;
        const nom = Number(row.nominal) || 0;
        return {
            nama: row.nama_transaksi,
            nama_bahan: row.nama_transaksi,
            qty_beli_po_kg: vol,
            gross_kg: vol,
            stok_digunakan_kg: 0,
            satuan: row.satuan && row.satuan !== "-" ? row.satuan : "Kg",
            harga_aktual: vol > 0 ? nom / vol : nom,
            harga_master: vol > 0 ? nom / vol : nom,
            total_harga: nom,
            jenis_transaksi: (row.kategori || "").toLowerCase().includes("operasional") ? "Operasional" : "Bahan Baku",
            kategori: row.kategori || "Bahan Baku",
            supplier: supplierInfo,
            vendor: vendorName,
            keterangan: row.keterangan && row.keterangan !== "-" ? row.keterangan : "-",
        };
    });

    const totalNominal = items.reduce((sum, it) => sum + (Number(it.total_harga) || 0), 0);

    const poData = {
        nomor_transaksi: poNumberFormatted,
        tanggal: headTrx.tanggal || getTodayStr(),
        tanggal_pesanan: basePesananDate,
        created_at: basePesananDate,
        kategori: headTrx.kategori || "Bahan Baku",
        total_nominal: totalNominal,
        porsi_pk: 0,
        porsi_pb: 0,
        total_porsi: 0,
        items,
        supplier: supplierInfo,
        vendor: vendorName,
    };

    return { poData, basePesananDate, poNumberFormatted };
}

async function handleDownloadNotaPoSingle(trx) {
    if (!trx) return;
    closeNotaPoRowDropdown();
    try {
        isDownloadingNotaPo.value = true;
        const { poData, basePesananDate, poNumberFormatted } = buildSingleNotaPoPayload(trx);
        const poLabel = (poData.vendor && poData.vendor !== 'Supplier' && poData.vendor !== '-') ? poData.vendor : (trx.kategori || 'Transaksi');
        const filename = formatKeuanganExportFilename("Nota PO", props.unitSppg, basePesananDate, basePesananDate, "xlsx", poLabel);

        await exportPoExcel(poData, {
            tanggalPesanan: basePesananDate,
            filename: filename,
            singleOnly: true,
            poNumber: poNumberFormatted,
            unitSppg: props.unitSppg,
            pejabatSppg: props.pejabatSppg,
            kopConfig: getActiveKopConfig(props.kopDokumen || props.unitSppg),
        });
    } catch (err) {
        toast.error("Gagal mengunduh file Nota PO: " + (err?.message || "kesalahan sistem"));
    } finally {
        isDownloadingNotaPo.value = false;
    }
}

async function handleDownloadNotaPoPdfSingle(trx) {
    if (!trx) return;
    closeNotaPoRowDropdown();
    try {
        isDownloadingNotaPo.value = true;
        const { poData, basePesananDate, poNumberFormatted } = buildSingleNotaPoPayload(trx);
        const poLabel = (poData.vendor && poData.vendor !== 'Supplier' && poData.vendor !== '-') ? poData.vendor : (trx.kategori || 'Transaksi');
        const filename = formatKeuanganExportFilename("Nota PO", props.unitSppg, basePesananDate, basePesananDate, "pdf", poLabel);

        await exportPoPdfDirect(poData, {
            tanggalPesanan: basePesananDate,
            filename: filename,
            singleOnly: true,
            poNumber: poNumberFormatted,
            unitSppg: props.unitSppg,
            pejabatSppg: props.pejabatSppg,
            kopConfig: getActiveKopConfig(props.kopDokumen || props.unitSppg),
        });
    } catch (err) {
        toast.error("Gagal mengunduh PDF Nota PO: " + (err?.message || "kesalahan sistem"));
    } finally {
        isDownloadingNotaPo.value = false;
    }
}

async function handleDownloadNotaPoAll() {
    const list = filteredTransactions.value.filter(t => t.perlu_npo !== false);
    if (list.length === 0) {
        toast.warning("Tidak ada data transaksi dengan status Perlu NPO pada filter yang dipilih.");
        return;
    }

    try {
        isDownloadingNotaPo.value = true;
        const items = list.map((trx) => {
            const supObj = resolveSupplierForTrx(trx);
            const vol = Number(trx.volume) || Number(trx.qty) || 1;
            const nom = Number(trx.nominal) || 0;
            return {
                nama: trx.nama_transaksi,
                nama_bahan: trx.nama_transaksi,
                qty_beli_po_kg: vol,
                gross_kg: vol,
                stok_digunakan_kg: 0,
                satuan: trx.satuan && trx.satuan !== '-' ? trx.satuan : 'Kg',
                harga_aktual: vol > 0 ? nom / vol : nom,
                harga_master: vol > 0 ? nom / vol : nom,
                total_harga: nom,
                jenis_transaksi: (trx.kategori || '').toLowerCase().includes('operasional') ? 'Operasional' : 'Bahan Baku',
                kategori: trx.kategori || 'Bahan Baku',
                supplier: {
                    id: trx.supplier_id || supObj.id || null,
                    nama_usaha: supObj.nama_usaha || trx.vendor || 'Supplier',
                    namaPemilik: supObj.nama_sesuai_nib || supObj.nama_pemilik_rekening || supObj.nama_pemilik || '-',
                    alamat: supObj.alamat_lengkap || supObj.alamat || '-'
                },
                vendor: supObj.nama_usaha || trx.vendor || 'Supplier',
                keterangan: trx.keterangan && trx.keterangan !== '-' ? trx.keterangan : '-'
            };
        });

        const totalNom = items.reduce((sum, it) => sum + (Number(it.total_harga) || 0), 0);
        const basePesananDate = filterStartDate.value || getTodayStr();
        const poData = {
            tanggal: filterEndDate.value || filterStartDate.value || getTodayStr(),
            tanggal_pesanan: basePesananDate,
            created_at: basePesananDate,
            total_nominal: totalNom,
            porsi_pk: 0,
            porsi_pb: 0,
            total_porsi: 0,
            items: items
        };

        const filenameAll = formatKeuanganExportFilename("Rekap Nota PO", props.unitSppg, filterStartDate.value || getTodayStr(), filterEndDate.value || filterStartDate.value || getTodayStr(), "xlsx");
        await exportPoExcel(poData, {
            tanggalPesanan: basePesananDate,
            filename: filenameAll,
            unitSppg: props.unitSppg,
            pejabatSppg: props.pejabatSppg,
            kopConfig: getActiveKopConfig(props.kopDokumen || props.unitSppg),
        });
    } catch (err) {
        toast.error("Gagal mengunduh file Nota PO: " + (err?.message || "kesalahan sistem"));
    } finally {
        isDownloadingNotaPo.value = false;
    }
}

async function handleDownloadNotaPoPdfAll() {
    const list = filteredTransactions.value.filter(t => t.perlu_npo !== false);
    if (list.length === 0) {
        toast.warning("Tidak ada data transaksi dengan status Perlu NPO pada filter yang dipilih.");
        return;
    }

    try {
        isDownloadingNotaPo.value = true;
        const items = list.map((trx) => {
            const supObj = resolveSupplierForTrx(trx);
            const vol = Number(trx.volume) || Number(trx.qty) || 1;
            const nom = Number(trx.nominal) || 0;
            return {
                nama: trx.nama_transaksi,
                qty_beli_po_kg: vol,
                satuan: trx.satuan && trx.satuan !== '-' ? trx.satuan : 'Kg',
                harga_aktual: vol > 0 ? nom / vol : nom,
                total_harga: nom,
                jenis_transaksi: (trx.kategori || '').toLowerCase().includes('operasional') ? 'Operasional' : 'Bahan Baku',
                kategori: trx.kategori || 'Bahan Baku',
                supplier: {
                    id: trx.supplier_id || supObj.id || null,
                    nama_usaha: supObj.nama_usaha || trx.vendor || 'Supplier',
                    namaPemilik: supObj.nama_sesuai_nib || supObj.nama_pemilik_rekening || supObj.nama_pemilik || '-',
                    alamat: supObj.alamat_lengkap || supObj.alamat || '-',
                },
                vendor: supObj.nama_usaha || trx.vendor || 'Supplier',
                keterangan: trx.keterangan && trx.keterangan !== '-' ? trx.keterangan : '-',
            };
        });

        const basePesananDate = filterStartDate.value || getTodayStr();
        const filename = formatKeuanganExportFilename("Rekap Nota PO", props.unitSppg, filterStartDate.value || getTodayStr(), filterEndDate.value || filterStartDate.value || getTodayStr(), "pdf");
        await exportPoPdfDirect(
            {
                nomor_transaksi: formatNomorDokumenKeuangan(list[0], "PO", 0),
                tanggal: filterEndDate.value || basePesananDate,
                items,
            },
            {
                filename,
                poNumber: formatNomorDokumenKeuangan(list[0], "PO", 0),
                tanggalLabel: formatTanggalIndo(basePesananDate),
                unitSppg: props.unitSppg,
                pejabatSppg: props.pejabatSppg,
                kopConfig: getActiveKopConfig(props.kopDokumen || props.unitSppg),
            },
        );
    } catch (err) {
        toast.error("Gagal mengunduh PDF Nota PO: " + (err?.message || "kesalahan sistem"));
    } finally {
        isDownloadingNotaPo.value = false;
    }
}

// Filter data berdasarkan rentang waktu (Tertunda tetap tampil sejak tanggal pesanan hingga tanggal bayar)
const dateFilteredList = computed(() => {
    return (props.transaksiList || []).filter((trx) => {
        if (!isFilterAllTime.value) {
            const tglBayar = String(trx.tanggal || "").substring(0, 10);
            const tglPesanan = String(trx.tanggal_pesanan || tglBayar).substring(0, 10);
            const start = filterStartDate.value;
            const end = filterEndDate.value;

            if (trx.status === "Tertunda") {
                const rangeStart = tglPesanan && tglBayar ? (tglPesanan <= tglBayar ? tglPesanan : tglBayar) : (tglPesanan || tglBayar);
                const rangeEnd = tglPesanan && tglBayar ? (tglBayar >= tglPesanan ? tglBayar : tglPesanan) : (tglBayar || tglPesanan);
                if (rangeStart && rangeEnd) {
                    if (start && rangeEnd < start) return false;
                    if (end && rangeStart > end) return false;
                }
            } else if (tglBayar) {
                if (start && tglBayar < start) return false;
                if (end && tglBayar > end) return false;
            }
        }
        return true;
    });
});

const OPERASIONAL_GROUP_KEYS = ["Operasional", "Gaji Relawan", "Insentif PIC PM", "Petty Cash"];
const OPERASIONAL_SUB_FILTER_KEYS = [
    "Operasional",
    "Gaji Relawan",
    "Insentif Satuan Pendidikan",
    "Insentif Satuan Posyandu",
    "Petty Cash",
];

function isPosyanduRecipient(p) {
    return p?.satuan_pm === "PM" || String(p?.jabatan || "").toLowerCase().includes("posyandu");
}

function getInsentifSplitForTrx(trx) {
    const pList = Array.isArray(trx?.snapshot_supplier?.penerima_list) ? trx.snapshot_supplier.penerima_list : [];
    if (pList.length > 0) {
        let satdikNominal = 0;
        let posyanduNominal = 0;
        let hasSatdik = false;
        let hasPosyandu = false;
        pList.forEach((p) => {
            const nom = Number(p?.nominal) || 0;
            if (isPosyanduRecipient(p)) {
                posyanduNominal += nom;
                hasPosyandu = true;
            } else {
                satdikNominal += nom;
                hasSatdik = true;
            }
        });
        return { satdikNominal, posyanduNominal, hasSatdik, hasPosyandu };
    }
    const isPos = String(trx?.nama_transaksi || "").toLowerCase().includes("posyandu");
    const nom = Number(trx?.nominal) || 0;
    return {
        satdikNominal: isPos ? 0 : nom,
        posyanduNominal: isPos ? nom : 0,
        hasSatdik: !isPos,
        hasPosyandu: isPos,
    };
}

// Perhitungan Card Banner (Kategori Transaksi) mencakup Total, Masuk, Keluar & rincian sub-bagian
function calculateCategoryStats(meta) {
    const targetKeys = Array.isArray(meta.subCategories) && meta.subCategories.length > 0
        ? meta.subCategories
        : [meta.key];
    const items = dateFilteredList.value.filter(
        (t) => targetKeys.some((k) => (t.kategori || "").toLowerCase() === k.toLowerCase()) && t.status === "Berhasil"
    );
    const masukItems = items.filter((it) => it.arus === "Masuk");
    const keluarItems = items.filter((it) => it.arus !== "Masuk");

    let breakdown = [];
    if (meta.key === "Operasional") {
        let opsUmumNom = 0;
        let opsUmumCnt = 0;
        let gajiRelawanNom = 0;
        let gajiRelawanCnt = 0;
        let satdikNom = 0;
        let satdikCnt = 0;
        let posyanduNom = 0;
        let posyanduCnt = 0;
        let pettyCashNom = 0;
        let pettyCashCnt = 0;

        items.forEach((it) => {
            const kat = String(it.kategori || "");
            const nom = Number(it.nominal) || 0;
            if (kat === "Petty Cash" || it.jenis_transaksi === "Petty Cash") {
                pettyCashNom += nom;
                pettyCashCnt++;
            } else if (kat === "Gaji Relawan") {
                gajiRelawanNom += nom;
                gajiRelawanCnt++;
            } else if (kat === "Insentif PIC PM") {
                const sp = getInsentifSplitForTrx(it);
                if (sp.hasSatdik) {
                    satdikNom += sp.satdikNominal;
                    satdikCnt++;
                }
                if (sp.hasPosyandu) {
                    posyanduNom += sp.posyanduNominal;
                    posyanduCnt++;
                }
            } else if (it.nama_transaksi === "Insentif Satuan Pendidikan") {
                satdikNom += nom;
                satdikCnt++;
            } else if (it.nama_transaksi === "Insentif Satuan Posyandu") {
                posyanduNom += nom;
                posyanduCnt++;
            } else {
                opsUmumNom += nom;
                opsUmumCnt++;
            }
        });

        breakdown = [
            { key: "Operasional", label: "Operasional Umum", nominal: opsUmumNom, count: opsUmumCnt },
            { key: "Gaji Relawan", label: "Gaji Relawan", nominal: gajiRelawanNom, count: gajiRelawanCnt },
            { key: "Insentif Satuan Pendidikan", label: "Insentif Satuan Pendidikan", nominal: satdikNom, count: satdikCnt },
            { key: "Insentif Satuan Posyandu", label: "Insentif Satuan Posyandu", nominal: posyanduNom, count: posyanduCnt },
            { key: "Petty Cash", label: "Petty Cash", nominal: pettyCashNom, count: pettyCashCnt },
        ];
    }

    return {
        nominal: items.reduce((sum, it) => sum + (Number(it.nominal) || 0), 0),
        count: items.length,
        masuk: masukItems.reduce((sum, it) => sum + (Number(it.nominal) || 0), 0),
        masukCount: masukItems.length,
        keluar: keluarItems.reduce((sum, it) => sum + (Number(it.nominal) || 0), 0),
        keluarCount: keluarItems.length,
        breakdown,
    };
}

const CATEGORY_CARD_META = [
    {
        key: "Bahan Baku",
        desc: "Pengadaan bahan pangan mentah, sembako & bumbu dapur",
        icon: Package,
        activeBg: "bg-emerald-700 text-white border-emerald-800 shadow-sm ring-2 ring-emerald-600/40",
        idleBg: "bg-white hover:bg-emerald-50 border-slate-200 hover:border-emerald-300 text-slate-800",
        activeSub: "text-emerald-100",
        idleLabel: "text-emerald-700",
        idleIconBg: "bg-emerald-100/80 text-emerald-700 group-hover:bg-emerald-200/80",
        idleNominal: "text-emerald-700",
        badgeClass: "bg-emerald-50 text-emerald-800 border-emerald-200",
    },
    {
        key: "Operasional",
        filterKey: "__OPERASIONAL_ALL__",
        subCategories: ["Operasional", "Gaji Relawan", "Insentif PIC PM", "Petty Cash"],
        subLabels: {
            Operasional: "Operasional Umum",
            "Gaji Relawan": "Gaji Relawan",
            "Insentif PIC PM": "Insentif PIC PM",
            "Petty Cash": "Petty Cash",
        },
        desc: "Gas LPG, utilitas, gaji relawan & insentif PIC PM",
        icon: Sliders,
        activeBg: "bg-blue-700 text-white border-blue-800 shadow-sm ring-2 ring-blue-600/40",
        idleBg: "bg-white hover:bg-blue-50 border-slate-200 hover:border-blue-300 text-slate-800",
        activeSub: "text-blue-100",
        idleLabel: "text-indigo-700",
        idleIconBg: "bg-indigo-100/80 text-indigo-700 group-hover:bg-indigo-200/80",
        idleNominal: "text-indigo-700",
        badgeClass: "bg-indigo-50 text-indigo-800 border-indigo-200",
    },
    {
        key: "Insentif Fasilitas",
        desc: "Sewa sarpras, fasilitas unit SPPG & pemeliharaan alat",
        icon: Building2,
        activeBg: "bg-sky-700 text-white border-sky-800 shadow-sm ring-2 ring-sky-600/40",
        idleBg: "bg-white hover:bg-sky-50 border-slate-200 hover:border-sky-300 text-slate-800",
        activeSub: "text-sky-100",
        idleLabel: "text-sky-700",
        idleIconBg: "bg-sky-100/80 text-sky-700 group-hover:bg-sky-200/80",
        idleNominal: "text-sky-700",
        badgeClass: "bg-sky-50 text-sky-800 border-sky-200",
    },
    {
        key: "Gaji Pengawas Gizi",
        desc: "Pembayaran gaji pengawas gizi unit SPPG",
        icon: Utensils,
        activeBg: "bg-teal-700 text-white border-teal-800 shadow-sm ring-2 ring-teal-600/40",
        idleBg: "bg-white hover:bg-teal-50 border-slate-200 hover:border-teal-300 text-slate-800",
        activeSub: "text-teal-100",
        idleLabel: "text-teal-700",
        idleIconBg: "bg-teal-100/80 text-teal-700 group-hover:bg-teal-200/80",
        idleNominal: "text-teal-700",
        badgeClass: "bg-teal-50 text-teal-800 border-teal-200",
    },
    {
        key: "Gaji Pengawas Keuangan",
        desc: "Pembayaran gaji pengawas keuangan unit SPPG",
        icon: Wallet,
        activeBg: "bg-amber-700 text-white border-amber-800 shadow-sm ring-2 ring-amber-600/40",
        idleBg: "bg-white hover:bg-amber-50 border-slate-200 hover:border-amber-300 text-slate-800",
        activeSub: "text-amber-100",
        idleLabel: "text-amber-700",
        idleIconBg: "bg-amber-100/80 text-amber-700 group-hover:bg-amber-200/80",
        idleNominal: "text-amber-700",
        badgeClass: "bg-amber-50 text-amber-800 border-amber-200",
    },
    {
        key: "Dana Bantuan Pemerintah",
        desc: "Penerimaan / pembiayaan bantuan pemerintah unit SPPG",
        icon: Landmark,
        activeBg: "bg-slate-800 text-white border-slate-900 shadow-sm ring-2 ring-slate-600/40",
        idleBg: "bg-white hover:bg-slate-50 border-slate-200 hover:border-slate-300 text-slate-800",
        activeSub: "text-purple-100",
        idleLabel: "text-purple-700",
        idleIconBg: "bg-purple-100/80 text-purple-700 group-hover:bg-purple-200/80",
        idleNominal: "text-purple-700",
        badgeClass: "bg-purple-50 text-purple-800 border-purple-200",
    },
];

const EXTRA_CATEGORY_BADGES = {
    "Gaji Relawan": "bg-cyan-50 text-cyan-800 border-cyan-200",
    "Insentif PIC PM": "bg-rose-50 text-rose-800 border-rose-200",
    "Petty Cash": "bg-teal-50 text-teal-800 border-teal-200",
};

const categoryCards = computed(() =>
    CATEGORY_CARD_META.map((meta) => ({
        ...meta,
        stats: calculateCategoryStats(meta),
    })),
);

function getCategoryBadgeClass(kategori) {
    return (
        EXTRA_CATEGORY_BADGES[kategori] ||
        CATEGORY_CARD_META.find((c) => c.key === kategori)?.badgeClass ||
        "bg-blue-50 text-blue-800 border-blue-200"
    );
}

function getCategoryBadgesForTrx(trx) {
    if (!trx) return [];
    const kat = String(trx.kategori || "Operasional");
    const ket = String(trx.keterangan || "");
    const tipe = String(trx.snapshot_supplier?.tipe || "");
    const pList = Array.isArray(trx.snapshot_supplier?.penerima_list) ? trx.snapshot_supplier.penerima_list : [];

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

    if (kat === "Petty Cash") {
        return [
            { label: "Operasional", cls: "bg-indigo-50 text-indigo-800" },
            { label: "Petty Cash", cls: "bg-teal-50 text-teal-800" },
        ];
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

    return [
        {
            label: kat,
            cls: getCategoryBadgeClass(kat).replace(/\bborder[^\s]*/g, ""),
        },
    ];
}

// Toggle filter kategori via Banner Card
function toggleCategoryFilter(cat) {
    if (kategoriFilter.value === cat) {
        kategoriFilter.value = "semua";
    } else {
        kategoriFilter.value = cat;
    }
}

function isCardFilterActive(card) {
    if (card.filterKey) {
        return (
            kategoriFilter.value === card.filterKey ||
            OPERASIONAL_SUB_FILTER_KEYS.includes(kategoriFilter.value) ||
            (Array.isArray(card.subCategories) && card.subCategories.includes(kategoriFilter.value))
        );
    }
    return kategoriFilter.value === card.key;
}

// Data tabel yang telah disaring (Tanggal + Status + Kategori + Search)
const filteredTransactions = computed(() => {
    return dateFilteredList.value.filter((trx) => {
        // Status Filter: Hanya ada Ditolak atau Disetujui (atau Semua)
        if (statusFilter.value !== "semua") {
            if (trx.status !== statusFilter.value) return false;
        }

        // Kategori Filter
        if (kategoriFilter.value !== "semua") {
            if (kategoriFilter.value === "__OPERASIONAL_ALL__") {
                if (!OPERASIONAL_GROUP_KEYS.includes(trx.kategori)) return false;
            } else if (kategoriFilter.value === "Insentif Satuan Pendidikan") {
                const isSatdikManual = trx.kategori === "Operasional" && trx.nama_transaksi === "Insentif Satuan Pendidikan";
                const isSatdikPic = trx.kategori === "Insentif PIC PM" && getInsentifSplitForTrx(trx).hasSatdik;
                if (!isSatdikManual && !isSatdikPic) return false;
            } else if (kategoriFilter.value === "Insentif Satuan Posyandu") {
                const isPosManual = trx.kategori === "Operasional" && trx.nama_transaksi === "Insentif Satuan Posyandu";
                const isPosPic = trx.kategori === "Insentif PIC PM" && getInsentifSplitForTrx(trx).hasPosyandu;
                if (!isPosManual && !isPosPic) return false;
            } else if (trx.kategori !== kategoriFilter.value) {
                return false;
            }
        }

        // Metode Pembayaran Filter
        if (metodeFilter.value !== "semua" && formatMetodeBayar(trx) !== metodeFilter.value) {
            return false;
        }

        // Search Query
        if (searchQuery.value && searchQuery.value.trim() !== "") {
            const q = searchQuery.value.toLowerCase().trim();
            const noRef = String(trx.nomor_transaksi || "").toLowerCase();
            const nama = String(trx.nama_transaksi || "").toLowerCase();
            const vendor = String(trx.vendor || "").toLowerCase();
            const ket = String(trx.keterangan || "").toLowerCase();
            const kat = String(trx.kategori || "").toLowerCase();

            if (
                !noRef.includes(q) &&
                !nama.includes(q) &&
                !vendor.includes(q) &&
                !ket.includes(q) &&
                !kat.includes(q)
            ) {
                return false;
            }
        }

        return true;
    });
});

// Total nominal data tabel saat ini
const totalNominalTabel = computed(() => {
    return filteredTransactions.value.reduce(
        (sum, it) => sum + (Number(it.nominal) || 0),
        0
    );
});

function annotateBatchRows(rows) {
    const list = Array.isArray(rows) ? rows : [];
    const grouped = [];
    const batchBuckets = new Map();

    list.forEach((trx) => {
        const bId = trx.batch_uuid ? String(trx.batch_uuid) : "";
        if (!bId) {
            grouped.push({ ...trx, _batchKey: "" });
            return;
        }
        if (!batchBuckets.has(bId)) {
            const bucket = [];
            batchBuckets.set(bId, bucket);
            grouped.push({ _isPlaceholder: true, bucket });
        }
        batchBuckets.get(bId).push({ ...trx, _batchKey: bId });
    });

    const ordered = [];
    grouped.forEach((entry) => {
        if (entry._isPlaceholder) {
            entry.bucket.forEach((item) => ordered.push(item));
        } else {
            ordered.push(entry);
        }
    });

    const batchCounts = new Map();
    ordered.forEach((item) => {
        if (item._batchKey) {
            batchCounts.set(item._batchKey, (batchCounts.get(item._batchKey) || 0) + 1);
        }
    });

    let displayNo = 0;
    const seenBatches = new Set();
    return ordered.map((item) => {
        const bKey = item._batchKey;
        const count = bKey ? (batchCounts.get(bKey) || 1) : 1;
        const isMulti = item.jenis_input === "multi" || (Boolean(bKey) && count > 1);
        const isFirst = !bKey || !seenBatches.has(bKey);
        if (bKey) seenBatches.add(bKey);
        if (isFirst) displayNo += 1;
        return {
            ...item,
            _jenisLabel: isMulti ? "Multi" : "Tunggal",
            _batchSpan: bKey ? count : 1,
            _isBatchFirst: isFirst,
            _displayNo: displayNo,
        };
    });
}

const pendingTransactions = computed(() =>
    annotateBatchRows(filteredTransactions.value.filter((t) => t.status === "Tertunda" || t.status === "Dibatalkan")),
);

const successTransactions = computed(() =>
    annotateBatchRows(filteredTransactions.value.filter((t) => t.status === "Berhasil")),
);

const visibleTableSections = computed(() => {
    const sections = [];
    if (
        (statusFilter.value === "semua" ||
            statusFilter.value === "Tertunda" ||
            statusFilter.value === "Dibatalkan") &&
        pendingTransactions.value.length > 0
    ) {
        const onlyTertunda = pendingTransactions.value.filter((it) => it.status === "Tertunda");
        sections.push({
            key: "pending",
            title: statusFilter.value === "Dibatalkan" ? "Transaksi Dibatalkan" : "Transaksi Tertunda",
            description: "Transaksi yang baru dicatat berstatus Tertunda hingga bukti transaksi diunggah melalui kolom Aksi.",
            rows: pendingTransactions.value,
            transactionCount: pendingTransactions.value.filter((r) => r._isBatchFirst).length,
            totalLabel: statusFilter.value === "Dibatalkan" ? "Total Dibatalkan" : "Total Tertunda",
            totalNominal: (statusFilter.value === "Dibatalkan" ? pendingTransactions.value : onlyTertunda)
                .reduce((s, it) => s + (Number(it.nominal) || 0), 0),
            badgeClass: "bg-amber-100 text-amber-800",
            headerBg: "bg-amber-50/40",
            emptyTitle: "Tidak ada transaksi tertunda",
            emptyDesc: "Semua transaksi yang baru ditambahkan akan masuk ke sini sampai bukti transaksi dilengkapi.",
            showAddButtons: true,
        });
    }
    if (statusFilter.value === "semua" || statusFilter.value === "Berhasil") {
        sections.push({
            key: "success",
            title: "Riwayat Transaksi Berhasil",
            description: "Transaksi dari Rancang Menu Otomatis dan pencatatan yang bukti transaksinya telah dilengkapi.",
            rows: successTransactions.value,
            transactionCount: successTransactions.value.filter((r) => r._isBatchFirst).length,
            totalLabel: "Total Berhasil",
            totalNominal: successTransactions.value.reduce((s, it) => s + (Number(it.nominal) || 0), 0),
            badgeClass: "bg-emerald-100 text-emerald-800",
            headerBg: "bg-slate-50/50",
            emptyTitle: "Belum ada transaksi berhasil",
            emptyDesc: "Lengkapi bukti transaksi pada tabel Transaksi Tertunda untuk memindahkannya ke sini.",
            showAddButtons: statusFilter.value === "Berhasil",
        });
    }
    return sections;
});

function getSectionSelectableIds(section) {
    return (section?.rows || []).map((t) => getDeletableManualId(t)).filter(Boolean);
}

function getSectionSelectedRows(section) {
    const idSet = new Set(getSectionSelectableIds(section));
    return (section?.rows || []).filter((t) => {
        const id = getDeletableManualId(t);
        return id && idSet.has(id) && selectedManualIds.value.includes(id);
    });
}

function getSectionSelectedNominal(section) {
    return getSectionSelectedRows(section).reduce((s, it) => s + (Number(it.nominal) || 0), 0);
}

function isSectionAllSelected(section) {
    const ids = getSectionSelectableIds(section);
    return ids.length > 0 && ids.every((id) => selectedManualIds.value.includes(id));
}

function isSectionPartiallySelected(section) {
    const ids = getSectionSelectableIds(section);
    const count = ids.filter((id) => selectedManualIds.value.includes(id)).length;
    return count > 0 && count < ids.length;
}

function toggleSelectSectionAll(section) {
    const ids = getSectionSelectableIds(section);
    if (ids.length === 0) return;
    if (isSectionAllSelected(section)) {
        const removeSet = new Set(ids);
        selectedManualIds.value = selectedManualIds.value.filter((id) => !removeSet.has(id));
    } else {
        const merged = new Set([...selectedManualIds.value, ...ids]);
        selectedManualIds.value = Array.from(merged);
    }
}

function clearSectionSelection(section) {
    const removeSet = new Set(getSectionSelectableIds(section));
    selectedManualIds.value = selectedManualIds.value.filter((id) => !removeSet.has(id));
}

// ─── Seleksi / Centang Hapus Sekaligus (Hanya Transaksi Manual) ──────────────
function isPoWoSource(trx) {
    if (!trx) return false;
    if (trx.source_type !== "manual") return true;
    if (trx.is_po_wo) return true;
    return Boolean(trx.work_order_id) && String(trx.nomor_transaksi || "").startsWith("PO-");
}

function getDeletableManualId(trx) {
    if (!trx || trx.source_type !== "manual") return null;
    const rawId = trx.manual_id || trx.db_id;
    return rawId ? Number(rawId) : null;
}

const selectableFilteredTransactions = computed(() => {
    return filteredTransactions.value.filter((trx) => Boolean(getDeletableManualId(trx)));
});

const selectedTransactions = computed(() => {
    const idSet = new Set(selectedManualIds.value);
    return selectableFilteredTransactions.value.filter((trx) => idSet.has(getDeletableManualId(trx)));
});

const selectedTotalNominal = computed(() => {
    return selectedTransactions.value.reduce((sum, trx) => sum + (Number(trx.nominal) || 0), 0);
});

const isAllSelected = computed(() => {
    if (selectableFilteredTransactions.value.length === 0) return false;
    const idSet = new Set(selectedManualIds.value);
    return selectableFilteredTransactions.value.every((trx) => idSet.has(getDeletableManualId(trx)));
});

const isPartiallySelected = computed(() => {
    if (isAllSelected.value || selectableFilteredTransactions.value.length === 0) return false;
    const idSet = new Set(selectedManualIds.value);
    return selectableFilteredTransactions.value.some((trx) => idSet.has(getDeletableManualId(trx)));
});

watch(
    selectableFilteredTransactions,
    (list) => {
        const validIds = new Set(list.map((trx) => getDeletableManualId(trx)));
        const filtered = selectedManualIds.value.filter((id) => validIds.has(id));
        if (filtered.length !== selectedManualIds.value.length) {
            selectedManualIds.value = filtered;
        }
    },
    { flush: "post" },
);

function toggleSelectAll() {
    if (isAllSelected.value) {
        selectedManualIds.value = [];
    } else {
        selectedManualIds.value = selectableFilteredTransactions.value
            .map((trx) => getDeletableManualId(trx))
            .filter(Boolean);
    }
}

function getBatchDeletableIds(trx) {
    if (trx?._batchSpan > 1 && trx?._batchKey) {
        return filteredTransactions.value
            .filter((r) => String(r.batch_uuid || "") === trx._batchKey)
            .map((r) => getDeletableManualId(r))
            .filter(Boolean);
    }
    const id = getDeletableManualId(trx);
    return id ? [id] : [];
}

function isRowOrBatchSelected(trx) {
    const ids = getBatchDeletableIds(trx);
    if (ids.length === 0) return false;
    return ids.every((id) => selectedManualIds.value.includes(id));
}

function toggleSelectRow(trx) {
    const ids = getBatchDeletableIds(trx);
    if (ids.length === 0) return;
    const allSelected = ids.every((id) => selectedManualIds.value.includes(id));
    if (allSelected) {
        selectedManualIds.value = selectedManualIds.value.filter((x) => !ids.includes(x));
    } else {
        selectedManualIds.value = Array.from(new Set([...selectedManualIds.value, ...ids]));
    }
}

function clearSelection() {
    selectedManualIds.value = [];
}

// Buka Modal Tambah Transaksi
function openAddManualModal() {
    isEditing.value = false;
    editingId.value = null;
    manualForm.value = {
        perlu_npo: "",
        tanggal_pesanan: "",
        tanggal_kedatangan: "",
        tanggal: "",
        work_order_id: "",
        kategori: "",
        jenis_transaksi: "",
        arus: "",
        nama_transaksi: "",
        volume: "",
        satuan: "",
        satuan_manual: "",
        nominal: "",
        status: "Tertunda",
        supplier_id: "",
        vendor: "",
        keterangan: "",
        metode_bayar: "",
    };
    selectedWoPeriodeId.value = "";
    hargaInputMode.value = "detail";
    hargaSatuanInput.value = "";
    buktiTransaksi.value = {};
    showManualModal.value = true;
}

// Buka Modal Edit Transaksi
function openEditManualModal(trx) {
    if (trx.source_type !== "manual") return;
    if (isAutoSubmittedPayroll(trx)) {
        toast.warning("Transaksi pengajuan otomatis dari Pembayaran Gaji / Insentif tidak dapat diedit secara manual.");
        return;
    }
    isEditing.value = true;
    editingId.value = trx.manual_id || trx.db_id;

    // Cek apakah supplier_id cocok dengan salah satu suppliers yang ada
    let supId = trx.supplier_id || "";
    let vendorVal = trx.vendor !== "-" ? trx.vendor : "";
    if (!supId && vendorVal) {
        const found = (props.suppliers || []).find((s) => s.nama_usaha.toLowerCase() === vendorVal.toLowerCase());
        if (found) {
            supId = found.id;
        } else {
            supId = "manual";
        }
    }

    let jenisOperasional = "";
    if (trx.kategori === "Petty Cash") {
        jenisOperasional = "Petty Cash";
    } else if (trx.kategori === "Operasional") {
        if (trx.nama_transaksi && JENIS_TRANSAKSI_OPERASIONAL.includes(trx.nama_transaksi)) {
            jenisOperasional = trx.nama_transaksi;
        } else if (trx.nama_transaksi) {
            jenisOperasional = "Lainnya";
        }
    }

    const rawEditSat = trx.satuan && trx.satuan !== "-" ? trx.satuan : "Kg";
    const isEditCustSat = isManualSatuan(rawEditSat);

    manualForm.value = {
        perlu_npo: trx.perlu_npo !== undefined ? Boolean(trx.perlu_npo) : true,
        tanggal_pesanan: trx.tanggal_pesanan || trx.tanggal || getTodayStr(),
        tanggal_kedatangan: trx.tanggal_kedatangan || trx.tanggal || getTodayStr(),
        tanggal: trx.tanggal || getTodayStr(),
        work_order_id: trx.work_order_id || (trx.work_order?.id || "manual"),
        kategori: trx.kategori === "Petty Cash" ? "Operasional" : (trx.kategori || "Bahan Baku"),
        jenis_transaksi: jenisOperasional,
        arus: trx.arus || (trx.kategori === "Dana Bantuan Pemerintah" ? "Masuk" : "Keluar"),
        nama_transaksi: trx.nama_transaksi || "",
        volume: trx.volume !== undefined && trx.volume !== null ? trx.volume : (trx.qty || ""),
        satuan: isEditCustSat ? CUSTOM_SATUAN_VALUE : rawEditSat,
        satuan_manual: isEditCustSat ? rawEditSat : "",
        nominal: trx.nominal || "",
        status: trx.status || "Tertunda",
        supplier_id: supId,
        vendor: vendorVal,
        keterangan: trx.keterangan !== "-" ? trx.keterangan : "",
        metode_bayar: (() => {
            const m = String(trx.metode_bayar || "").toLowerCase();
            if (m.includes("kecil") || m.includes("petty")) return "Petty Cash";
            return "Kas Bank";
        })(),
    };

    const existingWo = (props.workOrdersList || []).find((w) => String(w.id) === String(manualForm.value.work_order_id));
    selectedWoPeriodeId.value = existingWo?.periode_id
        ? String(existingWo.periode_id)
        : findPeriodeIdForDate(manualForm.value.tanggal_pesanan || manualForm.value.tanggal);

    hargaInputMode.value = "detail";
    const initVol = Number(manualForm.value.volume) || 0;
    const initNom = Number(manualForm.value.nominal) || 0;
    hargaSatuanInput.value = initVol > 0 && initNom > 0 ? Math.round(initNom / initVol) : "";

    const buktiState = {};
    if (trx.bukti_dokumen && typeof trx.bukti_dokumen === "object") {
        Object.entries(trx.bukti_dokumen).forEach(([k, v]) => {
            if (v && v.uuid) {
                buktiState[k] = { file: null, existing: v, remove: false, previewUrl: "" };
            }
        });
    }
    buktiTransaksi.value = buktiState;
    showManualModal.value = true;
}

// Submit Simpan / Update Transaksi
function submitManualTransaction() {
    if (!manualForm.value.kategori) {
        toast.error("Kategori transaksi wajib dipilih.");
        return;
    }
    if (manualForm.value.kategori === "Operasional" && !manualForm.value.jenis_transaksi) {
        toast.error("Jenis transaksi operasional wajib dipilih.");
        return;
    }
    if (!manualForm.value.arus) {
        toast.error("Arus transaksi (Masuk / Keluar) wajib dipilih.");
        return;
    }
    if (!manualForm.value.metode_bayar) {
        toast.error("Metode pembayaran wajib dipilih.");
        return;
    }
    if (!isSimplifiedCategory.value && manualForm.value.perlu_npo !== true && manualForm.value.perlu_npo !== false) {
        toast.error("Pilihan Perlu NPO (Ya / Tidak) wajib dipilih.");
        return;
    }
    if (!manualForm.value.status) {
        toast.error("Status transaksi wajib dipilih.");
        return;
    }
    if (!manualForm.value.tanggal) {
        toast.error("Tanggal bayar wajib diisi.");
        return;
    }

    if (!isSimplifiedCategory.value) {
        if (!manualForm.value.tanggal_pesanan) {
            toast.error("Tanggal pesan wajib diisi.");
            return;
        }
        if (!manualForm.value.tanggal_kedatangan) {
            toast.error("Tanggal kedatangan wajib diisi.");
            return;
        }
        if (manualForm.value.tanggal_kedatangan < manualForm.value.tanggal_pesanan) {
            toast.error("Tanggal kedatangan tidak boleh sebelum tanggal pesan.");
            return;
        }
        if (manualForm.value.tanggal < manualForm.value.tanggal_pesanan) {
            toast.error("Tanggal bayar tidak boleh sebelum tanggal pesan.");
            return;
        }
        if (!manualForm.value.work_order_id) {
            toast.error("Sandingkan Work Order wajib dipilih.");
            return;
        }
        if (!manualForm.value.nama_transaksi || !manualForm.value.nama_transaksi.trim()) {
            toast.error("Nama barang/bahan wajib diisi.");
            return;
        }
        if (manualForm.value.volume === "" || manualForm.value.volume === null || manualForm.value.volume === undefined) {
            toast.error("Volume (jumlah) wajib diisi.");
            return;
        }
        if (!manualForm.value.satuan) {
            toast.error("Satuan wajib dipilih.");
            return;
        }
        if (manualForm.value.satuan === CUSTOM_SATUAN_VALUE && (!manualForm.value.satuan_manual || !manualForm.value.satuan_manual.trim())) {
            toast.error("Nama satuan manual wajib diisi.");
            return;
        }
        if (!manualForm.value.supplier_id) {
            toast.error("Supplier wajib dipilih dari daftar supplier yang tersedia.");
            return;
        }
        if (hargaInputMode.value === "detail") {
            if (hargaSatuanInput.value === "" || hargaSatuanInput.value === null || Number(hargaSatuanInput.value) < 0) {
                toast.error("Harga per satuan wajib diisi.");
                return;
            }
            manualForm.value.nominal = computedTotalFromDetail.value;
        }
        if (manualForm.value.nominal === "" || manualForm.value.nominal === null || manualForm.value.nominal === undefined) {
            toast.error("Harga barang/bahan wajib diisi.");
            return;
        }
    } else {
        if (!manualForm.value.nama_transaksi || !manualForm.value.nama_transaksi.trim()) {
            toast.error("Uraian transaksi wajib diisi.");
            return;
        }
        if (manualForm.value.nominal === "" || manualForm.value.nominal === null || manualForm.value.nominal === undefined) {
            toast.error("Nominal wajib diisi.");
            return;
        }

        // Kunci nilai khusus Insentif Fasilitas & Dana Bantuan Pemerintah
        manualForm.value.perlu_npo = false;
        manualForm.value.tanggal_pesanan = manualForm.value.tanggal;
        manualForm.value.tanggal_kedatangan = manualForm.value.tanggal;
        manualForm.value.work_order_id = "manual";
        manualForm.value.volume = 1;
        manualForm.value.satuan = "-";
        manualForm.value.supplier_id = "";
        manualForm.value.vendor = "-";
    }

    if (!manualForm.value.keterangan || !manualForm.value.keterangan.trim()) {
        toast.error("Keterangan wajib diisi.");
        return;
    }

    // Sinkronkan nama vendor dari supplier yang dipilih jika ada
    if (manualForm.value.supplier_id) {
        const found = (props.suppliers || []).find((s) => String(s.id) === String(manualForm.value.supplier_id));
        if (found) {
            manualForm.value.vendor = found.nama_usaha;
        }
    }

    if (isTunggalSaldoMinus.value) {
        toast.error("Estimasi sisa saldo Kas Bank atau Petty Cash tidak boleh minus.");
        return;
    }

    if (!isEditing.value) {
        manualForm.value.status = "Tertunda";
    }

    isSubmitting.value = true;

    const payload = {
        ...manualForm.value,
        supplier_id: manualForm.value.supplier_id || null,
        volume: manualForm.value.volume,
        satuan: isSimplifiedCategory.value ? "-" : effectiveManualSatuan.value,
    };

    if (isEditing.value && editingId.value) {
        router.put(
            `/keuangan/transaksi/${editingId.value}`,
            payload,
            {
                preserveScroll: true,
                onSuccess: () => {
                    isSubmitting.value = false;
                    showManualModal.value = false;
                },
                onError: () => {
                    isSubmitting.value = false;
                },
            }
        );
    } else {
        router.post("/keuangan/transaksi", payload, {
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                showManualModal.value = false;
            },
            onError: () => {
                isSubmitting.value = false;
            },
        });
    }
}

// Konfirmasi Hapus Transaksi
function confirmDelete(trx) {
    itemToDelete.value = trx;
    showDeleteModal.value = true;
}

function executeDelete() {
    if (!itemToDelete.value) return;
    const targetId = itemToDelete.value.manual_id || itemToDelete.value.db_id;
    isSubmitting.value = true;

    router.delete(`/keuangan/transaksi/${targetId}`, {
        preserveScroll: true,
        onSuccess: () => {
            isSubmitting.value = false;
            showDeleteModal.value = false;
            selectedManualIds.value = selectedManualIds.value.filter((id) => id !== Number(targetId));
            itemToDelete.value = null;
        },
        onError: () => {
            isSubmitting.value = false;
        },
    });
}

function openBulkDeleteModal() {
    if (selectedTransactions.value.length === 0) return;
    showBulkDeleteModal.value = true;
}

function closeBulkDeleteModal() {
    if (isBulkDeleting.value) return;
    showBulkDeleteModal.value = false;
}

function executeBulkDelete() {
    const ids = selectedTransactions.value
        .map((trx) => getDeletableManualId(trx))
        .filter(Boolean);
    if (ids.length === 0 || isBulkDeleting.value) return;

    isBulkDeleting.value = true;
    router.post(
        "/keuangan/transaksi/bulk-destroy",
        { ids },
        {
            preserveScroll: true,
            onSuccess: () => {
                isBulkDeleting.value = false;
                showBulkDeleteModal.value = false;
                selectedManualIds.value = [];
            },
            onError: () => {
                isBulkDeleting.value = false;
            },
        },
    );
}

// ─── Modal Input Bukti Transaksi (Tertunda -> Berhasil) & Batalkan ─────────
const isUpdatingStatus = ref(false);
const showBuktiModal = ref(false);
const buktiTargetTrx = ref(null);
const buktiModalFiles = ref({});
const isUploadingBukti = ref(false);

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

const isDownloadingRowBukti = ref(false);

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

    isDownloadingRowBukti.value = true;
    try {
        const urls = docs.map(([, docObj]) => docObj.url || docObj.download_url || docObj.path).filter(Boolean);
        const mergedBytes = await mergePdfBuffersAndUrls(null, urls);
        const safeNo = String(trx.nomor_transaksi || "TRX").replace(/[^a-zA-Z0-9_-]/g, "_");
        const blobUrl = URL.createObjectURL(new Blob([mergedBytes], { type: "application/pdf" }));
        const a = document.createElement("a");
        a.href = blobUrl;
        a.download = `Bukti_${safeNo}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => URL.revokeObjectURL(blobUrl), 1000);
        toast.success(`Berhasil mengunduh gabungan bukti ${trx.nomor_transaksi || ""}`);
    } catch (err) {
        console.error(err);
        toast.error(err?.message || "Gagal mengunduh berkas bukti transaksi.");
    } finally {
        isDownloadingRowBukti.value = false;
    }
}

function openViewBuktiModal(trx) {
    if (!trx || !trx.bukti_dokumen) return;
    viewBuktiTargetTrx.value = trx;
    showViewBuktiModal.value = true;
}

function openBuktiModal(trx) {
    if (!trx || trx.source_type !== "manual") return;
    buktiTargetTrx.value = trx;
    const state = {};
    if (trx.bukti_dokumen && typeof trx.bukti_dokumen === "object") {
        Object.entries(trx.bukti_dokumen).forEach(([k, v]) => {
            if (v && v.uuid) {
                state[k] = { file: null, existing: v, remove: false, previewUrl: "" };
            }
        });
    }
    buktiModalFiles.value = state;
    showBuktiModal.value = true;
}

const showConfirmBuktiModal = ref(false);

const {
    showDiscardModal,
    attemptClose: attemptCloseFormModal,
    cancelDiscard: cancelDiscardFormModal,
    confirmDiscard: confirmDiscardFormModal,
} = useModalFormGuard({
    isActive: () => showManualModal.value || showMultiModal.value || showBuktiModal.value,
    isDirty: () => {
        if (showManualModal.value) {
            const f = manualForm.value;
            return Boolean(
                String(f.nama_transaksi || "").trim() ||
                f.nominal ||
                f.volume ||
                String(f.keterangan || "").trim() ||
                hargaSatuanInput.value
            );
        }
        if (showMultiModal.value) {
            return (multiRows.value || []).some((r) =>
                Boolean(
                    String(r.nama_transaksi || "").trim() ||
                    r.nominal ||
                    r.volume ||
                    String(r.keterangan || "").trim()
                )
            );
        }
        if (showBuktiModal.value) {
            return Object.values(buktiModalFiles.value || {}).some((s) => Boolean(s?.file || s?.remove));
        }
        return false;
    },
    onConfirmClose: () => {
        showConfirmBuktiModal.value = false;
        showManualModal.value = false;
        showMultiModal.value = false;
        showBuktiModal.value = false;
    },
});

const isBuktiModalComplete = computed(() => {
    const trx = buktiTargetTrx.value;
    if (!trx) return false;
    const requiredSlots = getBuktiSlotsForKategori(trx.kategori || "Bahan Baku", {
        perluNpo: Boolean(trx.perlu_npo),
    }).filter((s) => !s.optional);
    return requiredSlots.every((slot) => {
        const st = buktiModalFiles.value?.[slot.key];
        return Boolean(st?.file || (st?.existing && !st?.remove));
    });
});

function submitBuktiModal() {
    const trx = buktiTargetTrx.value;
    if (!trx) return;
    const targetId = trx.manual_id || trx.db_id || trx.id;
    if (!targetId) return;

    const requiredSlots = getBuktiSlotsForKategori(trx.kategori || "Bahan Baku", {
        perluNpo: Boolean(trx.perlu_npo),
    }).filter((s) => !s.optional);
    for (const slot of requiredSlots) {
        const st = buktiModalFiles.value?.[slot.key];
        const hasFile = Boolean(st?.file || (st?.existing && !st?.remove));
        if (!hasFile) {
            toast.error(`Bukti "${slot.label}" wajib diunggah (PDF maks. 100 KB).`);
            return;
        }
    }

    showConfirmBuktiModal.value = true;
}

function executeSubmitBuktiModal() {
    const trx = buktiTargetTrx.value;
    if (!trx) return;
    const targetId = trx.manual_id || trx.db_id || trx.id;
    if (!targetId) return;

    const formData = new FormData();
    Object.entries(buktiModalFiles.value || {}).forEach(([slotKey, slotVal]) => {
        if (slotVal?.file) {
            formData.append(`bukti_files[${slotKey}]`, slotVal.file);
        } else if (slotVal?.remove) {
            formData.append("bukti_remove[]", slotKey);
        }
    });

    isUploadingBukti.value = true;
    router.post(`/keuangan/transaksi/${targetId}/upload-bukti`, formData, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            isUploadingBukti.value = false;
            showConfirmBuktiModal.value = false;
            showBuktiModal.value = false;
            buktiTargetTrx.value = null;
        },
        onError: () => {
            isUploadingBukti.value = false;
        },
    });
}

function updateTrxStatus(trx, nextStatus) {
    if (!trx || trx.source_type !== "manual") return;
    const targetId = trx.manual_id || trx.db_id || trx.id;
    if (!targetId) return;

    isUpdatingStatus.value = true;
    router.patch(
        `/keuangan/transaksi/${targetId}/status`,
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => {
                isUpdatingStatus.value = false;
                trx.status = nextStatus;
                if (selectedTrx.value && (selectedTrx.value.manual_id === targetId || selectedTrx.value.db_id === targetId)) {
                    selectedTrx.value.status = nextStatus;
                }
            },
            onError: () => {
                isUpdatingStatus.value = false;
                toast.error("Gagal memperbarui status transaksi.");
            },
        },
    );
}

function quickApproveTrx(trx) {
    openBuktiModal(trx);
}

function executeQuickApproveTrx() {
    showConfirmApproveModal.value = false;
    if (trxToApprove.value) {
        openBuktiModal(trxToApprove.value);
    }
}

// Buka Modal Detail Transaksi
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

// Reset semua filter
function resetFilters() {
    isInitialMount = false;
    searchQuery.value = "";
    statusFilter.value = "semua";
    kategoriFilter.value = "semua";
    metodeFilter.value = "semua";
    filterStartDate.value = getTodayStr();
    filterEndDate.value = getTodayStr();
    filterDateMode.value = "hari_ini";
    filterPeriodeId.value = "";
    isFilterAllTime.value = false;
    syncFilterToUrl();
}

// Watchers untuk sinkronisasi filter status & kategori ke URL
watch(statusFilter, () => {
    isInitialMount = false;
    syncFilterToUrl();
});

watch(kategoriFilter, () => {
    isInitialMount = false;
    syncFilterToUrl();
});

let searchDebounceTimer = null;
watch(searchQuery, () => {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        isInitialMount = false;
        syncFilterToUrl();
    }, 250);
});

// Sinkronisasi jika periode list dimuat belakangan
watch(
    () => props.periodes,
    (newPeriodes) => {
        if (!newPeriodes || newPeriodes.length === 0) return;
        if (filterDateMode.value === "periode" && filterPeriodeId.value && (!filterStartDate.value || !filterEndDate.value)) {
            const foundP = newPeriodes.find((p) => String(p.id) === String(filterPeriodeId.value));
            if (foundP && foundP.tanggal_mulai && foundP.tanggal_selesai) {
                filterStartDate.value = String(foundP.tanggal_mulai).substring(0, 10);
                filterEndDate.value = String(foundP.tanggal_selesai).substring(0, 10);
                syncFilterToUrl();
            }
        }
    },
    { immediate: true }
);

// Listener browser back / forward button (popstate)
function handlePopState() {
    const state = getInitialFilterState();
    filterStartDate.value = state.start;
    filterEndDate.value = state.end;
    filterDateMode.value = state.mode;
    filterPeriodeId.value = state.periodeId;
    isFilterAllTime.value = state.isAllTime;
    statusFilter.value = state.status;
    kategoriFilter.value = state.kategori;
    searchQuery.value = state.search;
}

onMounted(() => {
    window.addEventListener("popstate", handlePopState);
});

onUnmounted(() => {
    window.removeEventListener("popstate", handlePopState);
});
</script>

<template>
    <div class="space-y-4">
        <!-- CATEGORY CARDS: 5 Card Standar (Grid Responsif) + Card Operasional Gabungan (Full Width) -->
        <div class="space-y-3">
            <!-- 5 Card Kategori Standar (Sama Tinggi, Tanpa White Space Berlebih) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3">
                <button
                    v-for="card in categoryCards.filter((c) => !c.subCategories)"
                    :key="card.key"
                    type="button"
                    @click="toggleCategoryFilter(card.filterKey || card.key)"
                    :aria-pressed="isCardFilterActive(card)"
                    class="relative p-3.5 rounded-2xl border transition-colors cursor-pointer overflow-hidden group text-left shadow-2xs flex flex-col justify-between"
                    :class="isCardFilterActive(card) ? card.activeBg : card.idleBg"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span
                                    class="text-[10px] font-extrabold uppercase tracking-wider"
                                    :class="isCardFilterActive(card) ? card.activeSub : card.idleLabel"
                                >
                                    Kategori
                                </span>
                                <span
                                    v-if="isCardFilterActive(card)"
                                    class="px-1.5 py-0.2 rounded text-[9.5px] font-black bg-white/20 text-white"
                                >
                                    Aktif
                                </span>
                            </div>
                            <h4
                                class="text-sm font-black mt-0.5 truncate"
                                :class="isCardFilterActive(card) ? 'text-white' : 'text-slate-900'"
                                :title="card.key"
                            >
                                {{ card.key }}
                            </h4>
                        </div>
                        <div
                            class="p-2 rounded-xl transition-colors shrink-0"
                            :class="isCardFilterActive(card) ? 'bg-white/20 text-white' : card.idleIconBg"
                        >
                            <component :is="card.icon" class="h-4 w-4" />
                        </div>
                    </div>

                    <div class="mt-2.5 pt-2 border-t" :class="isCardFilterActive(card) ? 'border-white/20' : 'border-slate-100'">
                        <div class="flex items-baseline justify-between gap-1.5">
                            <span
                                class="text-base sm:text-lg font-black tracking-tight"
                                :class="isCardFilterActive(card) ? 'text-white' : card.idleNominal"
                            >
                                {{ formatRupiah(card.stats.nominal) }}
                            </span>
                            <span
                                class="text-[10.5px] font-bold shrink-0"
                                :class="isCardFilterActive(card) ? card.activeSub : 'text-slate-500'"
                            >
                                {{ card.stats.count }} Trx
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-1.5 mt-2 pt-1.5 border-t" :class="isCardFilterActive(card) ? 'border-white/15' : 'border-slate-100'">
                            <div
                                class="py-1 px-1.5 rounded-lg flex items-center justify-between gap-1 text-[10px]"
                                :class="isCardFilterActive(card)
                                    ? 'bg-white/15 text-white'
                                    : 'bg-emerald-50 text-emerald-800 border border-emerald-100/80'"
                            >
                                <span class="inline-flex items-center gap-0.5 font-extrabold" :class="isCardFilterActive(card) ? 'text-emerald-100' : 'text-emerald-700'">
                                    <ArrowDownLeft class="w-2.5 h-2.5 text-emerald-500" />
                                    Masuk
                                </span>
                                <span class="font-black truncate" :title="formatRupiah(card.stats.masuk)">
                                    {{ formatRupiah(card.stats.masuk) }}
                                </span>
                            </div>
                            <div
                                class="py-1 px-1.5 rounded-lg flex items-center justify-between gap-1 text-[10px]"
                                :class="isCardFilterActive(card)
                                    ? 'bg-white/15 text-white'
                                    : 'bg-rose-50 text-rose-800 border border-rose-100/80'"
                            >
                                <span class="inline-flex items-center gap-0.5 font-extrabold" :class="isCardFilterActive(card) ? 'text-rose-100' : 'text-rose-700'">
                                    <ArrowUpRight class="w-2.5 h-2.5 text-rose-500" />
                                    Keluar
                                </span>
                                <span class="font-black truncate" :title="formatRupiah(card.stats.keluar)">
                                    {{ formatRupiah(card.stats.keluar) }}
                                </span>
                            </div>
                        </div>

                        <p
                            class="text-[10.5px] leading-snug mt-1.5 font-medium truncate"
                            :class="isCardFilterActive(card) ? card.activeSub : 'text-slate-600'"
                            :title="card.desc"
                        >
                            {{ card.desc }}
                        </p>
                    </div>
                </button>
            </div>

            <!-- Card Operasional Gabungan (Operasional Umum + Gaji Relawan + Insentif PIC PM) -->
            <button
                v-for="card in categoryCards.filter((c) => Array.isArray(c.subCategories))"
                :key="card.key"
                type="button"
                @click="toggleCategoryFilter(card.filterKey || card.key)"
                :aria-pressed="isCardFilterActive(card)"
                class="w-full relative p-3.5 sm:p-4 rounded-2xl border transition-colors cursor-pointer overflow-hidden group text-left shadow-2xs"
                :class="isCardFilterActive(card) ? card.activeBg : card.idleBg"
            >
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <!-- Kiri: Judul & Total Gabungan -->
                    <div class="flex items-center gap-3 min-w-0">
                        <div
                            class="p-2.5 rounded-xl transition-colors shrink-0"
                            :class="isCardFilterActive(card) ? 'bg-white/20 text-white' : card.idleIconBg"
                        >
                            <component :is="card.icon" class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span
                                    class="text-[10px] font-extrabold uppercase tracking-wider"
                                    :class="isCardFilterActive(card) ? card.activeSub : card.idleLabel"
                                >
                                    Kategori Transaksi (Gabungan)
                                </span>
                                <span
                                    v-if="isCardFilterActive(card)"
                                    class="px-1.5 py-0.2 rounded text-[9.5px] font-black bg-white/20 text-white"
                                >
                                    Filter Aktif
                                </span>
                            </div>
                            <div class="flex items-baseline gap-2.5 flex-wrap mt-0.5">
                                <h4
                                    class="text-sm sm:text-base font-black"
                                    :class="isCardFilterActive(card) ? 'text-white' : 'text-slate-900'"
                                >
                                    {{ card.key }}
                                </h4>
                                <span
                                    class="text-lg sm:text-xl font-black tracking-tight"
                                    :class="isCardFilterActive(card) ? 'text-white' : card.idleNominal"
                                >
                                    {{ formatRupiah(card.stats.nominal) }}
                                </span>
                                <span
                                    class="text-[11px] font-bold"
                                    :class="isCardFilterActive(card) ? card.activeSub : 'text-slate-500'"
                                >
                                    ({{ card.stats.count }} Transaksi)
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Kanan: Arus Masuk & Keluar Gabungan -->
                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <div
                            class="py-1 px-2.5 rounded-lg inline-flex items-center gap-1.5 text-[11px]"
                            :class="isCardFilterActive(card)
                                ? 'bg-white/15 text-white'
                                : 'bg-emerald-50 text-emerald-800 border border-emerald-100/80'"
                        >
                            <span class="inline-flex items-center gap-0.5 font-extrabold" :class="isCardFilterActive(card) ? 'text-emerald-100' : 'text-emerald-700'">
                                <ArrowDownLeft class="w-3 h-3 text-emerald-500" />
                                Masuk:
                            </span>
                            <span class="font-black">{{ formatRupiah(card.stats.masuk) }}</span>
                        </div>
                        <div
                            class="py-1 px-2.5 rounded-lg inline-flex items-center gap-1.5 text-[11px]"
                            :class="isCardFilterActive(card)
                                ? 'bg-white/15 text-white'
                                : 'bg-rose-50 text-rose-800 border border-rose-100/80'"
                        >
                            <span class="inline-flex items-center gap-0.5 font-extrabold" :class="isCardFilterActive(card) ? 'text-rose-100' : 'text-rose-700'">
                                <ArrowUpRight class="w-3 h-3 text-rose-500" />
                                Keluar:
                            </span>
                            <span class="font-black">{{ formatRupiah(card.stats.keluar) }}</span>
                        </div>
                    </div>
                </div>

                <!-- Rincian 5 Sub-Bagian Sejajar (Operasional Umum, Gaji Relawan, Insentif Satdik, Insentif Posyandu, Petty Cash) -->
                <div
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-2 mt-3 pt-2.5 border-t"
                    :class="isCardFilterActive(card) ? 'border-white/15' : 'border-slate-100'"
                >
                    <div
                        v-for="sub in card.stats.breakdown"
                        :key="sub.key"
                        @click.stop="toggleCategoryFilter(sub.key)"
                        class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-xs transition-colors cursor-pointer"
                        :class="
                            kategoriFilter === sub.key
                                ? 'bg-white text-indigo-800 font-black shadow-2xs ring-1 ring-indigo-300'
                                : (isCardFilterActive(card)
                                    ? 'bg-white/10 hover:bg-white/20 text-white'
                                    : 'bg-slate-50 hover:bg-indigo-50/80 text-slate-700')
                        "
                        :title="`Filter khusus ${sub.label}`"
                    >
                        <span class="font-bold truncate">{{ sub.label }}</span>
                        <span class="font-black tabular-nums whitespace-nowrap">
                            {{ formatRupiah(sub.nominal) }}
                            <span class="opacity-75 font-semibold text-[11px]">({{ sub.count }})</span>
                        </span>
                    </div>
                </div>
            </button>
        </div>

        <!-- FILTER RENTANG WAKTU (DEFAULT HARI INI ATAU SESUAI URL) -->
        <PeriodDateFilterBar
            v-model:startDate="filterStartDate"
            v-model:endDate="filterEndDate"
            v-model:mode="filterDateMode"
            v-model:periodeId="filterPeriodeId"
            v-model:isAllTime="isFilterAllTime"
            :periodes="periodes"
            @change="handleDateFilterChange"
        />

        <!-- TOOLBAR: SEARCH, FILTER STATUS (TEKS SAJA TANPA ICON), FILTER KATEGORI (TEKS SAJA), TOMBOL TAMBAH TRANSAKSI -->
        <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
            <!-- Sisi Kiri: Filter Status & Kategori -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Filter Status Transaksi: Cukup teks saja tanpa icon (Tinggi diselaraskan 40px: p-1 + h-8) -->
                <div class="inline-flex flex-wrap sm:flex-nowrap items-center gap-1 rounded-xl bg-slate-100 p-1 border border-slate-200/80 shadow-2xs max-w-full">
                    <button
                        v-for="st in [
                            { value: 'semua', label: 'Semua Status', active: 'bg-white text-slate-900 shadow-xs' },
                            { value: 'Tertunda', label: 'Tertunda', active: 'bg-amber-500 text-white shadow-xs' },
                            { value: 'Berhasil', label: 'Berhasil', active: 'bg-emerald-600 text-white shadow-xs' },
                            { value: 'Dibatalkan', label: 'Dibatalkan', active: 'bg-slate-700 text-white shadow-xs' },
                            { value: 'Ditolak', label: 'Ditolak', active: 'bg-rose-600 text-white shadow-xs' },
                        ]"
                        :key="'st-' + st.value"
                        type="button"
                        @click="statusFilter = st.value"
                        class="h-8 px-3 rounded-lg text-xs font-bold transition-all cursor-pointer inline-flex items-center justify-center select-none whitespace-nowrap"
                        :class="statusFilter === st.value ? st.active : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'"
                    >
                        {{ st.label }}
                    </button>
                </div>

                <!-- Dropdown Filter Kategori: Tinggi disamakan dengan pembungkus status (h-10), padding kanan diperluas agar panah tidak menutupi teks -->
                <div class="relative inline-block">
                    <select
                        v-model="kategoriFilter"
                        class="h-10 pl-3.5 pr-9 text-xs font-bold rounded-xl border border-slate-300 bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-primary/20 cursor-pointer shadow-2xs appearance-none min-w-[190px]"
                    >
                        <option value="semua">Semua Kategori</option>
                        <option v-for="cat in TRANSAKSI_CATEGORIES" :key="'flt-' + cat" :value="cat">{{ cat }}</option>
                    </select>
                    <ChevronDown class="h-3.5 w-3.5 text-slate-500 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                </div>

                <!-- Dropdown Filter Metode Pembayaran -->
                <div class="relative inline-block">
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
                    v-if="statusFilter !== 'semua' || kategoriFilter !== 'semua' || metodeFilter !== 'semua' || searchQuery"
                    type="button"
                    @click="resetFilters"
                    class="h-10 px-3 text-xs font-bold text-slate-500 hover:text-slate-800 rounded-xl hover:bg-slate-100 transition-colors flex items-center gap-1 cursor-pointer"
                    title="Reset Filter"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                    <span>Reset</span>
                </button>
            </div>

            <!-- Sisi Kanan: Search & Download & Tambah Transaksi (Tinggi disamakan h-10) -->
            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                <div class="relative w-full sm:w-64">
                    <Search class="h-3.5 w-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari transaksi, PO, supplier..."
                        class="h-10 w-full pl-8 pr-3 text-xs rounded-xl border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 shadow-2xs"
                    />
                </div>

                <!-- Tombol Dropdown Export (Seragam) -->
                <div class="relative inline-block text-left shrink-0">
                    <button
                        type="button"
                        @click="showDownloadDropdown = !showDownloadDropdown"
                        class="h-10 px-3.5 text-xs font-semibold rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 shadow-2xs flex items-center gap-1.5 cursor-pointer transition-colors"
                        title="Export Nota PO (Excel/PDF) atau Kuitansi (PDF)"
                    >
                        <Download class="h-3.5 w-3.5 text-emerald-600" />
                        <span>Export</span>
                        <ChevronDown class="h-3.5 w-3.5 text-slate-400" />
                    </button>

                    <!-- Popover Dropdown Menu -->
                    <div
                        v-if="showDownloadDropdown"
                        class="absolute right-0 mt-1.5 w-60 rounded-2xl bg-white shadow-xl border border-slate-200 py-1.5 z-50 animate-in fade-in slide-in-from-top-2 duration-150"
                        @mouseleave="showDownloadDropdown = false"
                    >
                        <div class="px-3 py-1.5 border-b border-slate-100 text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">
                            Export Sesuai Filter
                        </div>
                        <button
                            type="button"
                            @click="handleDownloadNotaPoAll(); showDownloadDropdown = false;"
                            :disabled="isDownloadingNotaPo"
                            class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 flex items-center gap-2.5 transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <div class="p-1.5 rounded-lg bg-emerald-100 text-emerald-700">
                                <FileSpreadsheet class="h-4 w-4" />
                            </div>
                            <div>
                                <span class="block text-slate-900 font-extrabold">Export Excel (Nota PO)</span>
                                <span class="block text-[10.5px] text-slate-500 font-normal">Format Excel (.xlsx) Resmi</span>
                            </div>
                        </button>
                        <button
                            type="button"
                            @click="handleDownloadNotaPoPdfAll(); showDownloadDropdown = false;"
                            :disabled="isDownloadingNotaPo"
                            class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-rose-50 hover:text-rose-800 flex items-center gap-2.5 transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <div class="p-1.5 rounded-lg bg-rose-100 text-rose-700">
                                <FileText class="h-4 w-4" />
                            </div>
                            <div>
                                <span class="block text-slate-900 font-extrabold">Export PDF (Nota PO)</span>
                                <span class="block text-[10.5px] text-slate-500 font-normal">Dokumen PDF (.pdf) Resmi</span>
                            </div>
                        </button>
                        <button
                            type="button"
                            @click="openReceiptModal(null); showDownloadDropdown = false;"
                            class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-sky-50 hover:text-sky-800 flex items-center gap-2.5 transition-colors cursor-pointer"
                        >
                            <div class="p-1.5 rounded-lg bg-sky-100 text-sky-700">
                                <Receipt class="h-4 w-4" />
                            </div>
                            <div>
                                <span class="block text-slate-900 font-extrabold">Export PDF (Kuitansi)</span>
                                <span class="block text-[10.5px] text-slate-500 font-normal">Format PDF Resmi Tanda Terima</span>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Tombol Dropdown Tambah Transaksi (Tunggal vs Multi) -->
                <div class="relative inline-block text-left shrink-0">
                    <button
                        type="button"
                        @click="showAddDropdown = !showAddDropdown"
                        class="h-10 px-4 text-xs font-bold rounded-xl bg-primary hover:bg-primary/90 text-white shadow-xs flex items-center gap-2 cursor-pointer shrink-0 transition-colors"
                        title="Pilih Metode Tambah Transaksi (Tunggal atau Multi)"
                    >
                        <Plus class="h-4 w-4" />
                        <span>Tambah Transaksi</span>
                        <ChevronDown class="h-3.5 w-3.5 opacity-80" />
                    </button>

                    <div
                        v-if="showAddDropdown"
                        class="fixed inset-0 z-40 cursor-default"
                        aria-hidden="true"
                        @click="showAddDropdown = false"
                    ></div>

                    <div
                        v-if="showAddDropdown"
                        class="absolute right-0 mt-1.5 w-72 rounded-2xl bg-white shadow-lg border border-slate-200 py-1.5 z-50"
                    >
                        <div class="px-3.5 py-1.5 border-b border-slate-100 text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">
                            Pilihan Metode Input
                        </div>
                        
                        <!-- 1. Transaksi Tunggal -->
                        <button
                            type="button"
                            @click="openAddManualModal(); showAddDropdown = false;"
                            class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-blue-50 hover:text-blue-800 flex items-center gap-3 transition-colors cursor-pointer"
                        >
                            <div class="p-2 rounded-xl bg-blue-100 text-blue-700 shrink-0">
                                <FileText class="h-4 w-4" />
                            </div>
                            <div>
                                <span class="block text-slate-900 font-extrabold">Transaksi Tunggal</span>
                                <span class="block text-[10.5px] text-slate-500 font-normal leading-snug">1 sesi pembelian / 1 nota dengan 1 barang</span>
                            </div>
                        </button>

                        <!-- 2. Transaksi Multi (Tabel & Excel Paste) -->
                        <button
                            type="button"
                            @click="openAddMultiModal(); showAddDropdown = false;"
                            class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 flex items-center gap-3 transition-colors cursor-pointer border-t border-slate-100"
                        >
                            <div class="p-2 rounded-xl bg-emerald-100 text-emerald-700 shrink-0">
                                <Table class="h-4 w-4" />
                            </div>
                            <div>
                                <span class="block text-slate-900 font-extrabold">Transaksi Multi</span>
                                <span class="block text-[10.5px] text-slate-500 font-normal leading-snug">1 sesi pembelian / 1 nota lebih dari 1 barang (1x upload bukti)</span>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- PENGAJUAN PO PENGAWAS GIZI -->
        <KeuanganVerifikasiPoTab
            :po-only="true"
            :external-status-filter="statusFilter === 'Ditolak' ? 'ditolak' : 'semua'"
            :external-start-date="filterStartDate"
            :external-end-date="filterEndDate"
            :external-is-all-time="isFilterAllTime"
            :external-search-query="searchQuery"
            :verifikasi-po-list="props.verifikasiPoList"
            :suppliers="props.suppliers"
            :periodes="props.periodes"
            :format-rupiah="props.formatRupiah"
            :format-tanggal-indo="props.formatTanggalIndo"
        />

        <!-- TABEL TRANSAKSI TERPISAH (TERTUNDA/DIBATALKAN & BERHASIL) -->
        <Card
            v-for="section in visibleTableSections"
            :key="section.key"
            className="bg-white border-slate-200/80 shadow-xs overflow-hidden"
        >
            <CardHeader :className="`p-4 sm:p-5 border-b border-slate-100 ${section.headerBg} flex flex-col sm:flex-row sm:items-center justify-between gap-3`">
                <div>
                    <CardTitle className="text-base font-extrabold text-slate-900 flex items-center gap-2 flex-wrap">
                        <CreditCard class="h-5 w-5 text-primary shrink-0" />
                        <span>{{ section.title }}</span>
                        <span :class="`text-xs px-2 py-0.5 rounded-md font-bold whitespace-nowrap shrink-0 ${section.badgeClass}`">
                            {{ section.transactionCount }} Data
                        </span>
                    </CardTitle>
                    <CardDescription className="text-xs text-slate-600">
                        {{ section.description }}
                    </CardDescription>
                </div>
                <div class="flex flex-wrap items-center gap-3 sm:gap-4 justify-between sm:justify-end">
                    <div class="text-left sm:text-right w-full sm:w-auto">
                        <span class="text-[11px] uppercase font-bold text-slate-600 block">{{ section.totalLabel }}</span>
                        <span class="text-base sm:text-lg font-black text-slate-900">{{ formatRupiah(section.totalNominal) }}</span>
                    </div>
                </div>
            </CardHeader>

            <!-- Bar Aksi Seleksi Hapus Sekaligus (Per Tabel Independen) -->
            <div
                v-if="getSectionSelectedRows(section).length > 0"
                class="px-4 sm:px-5 py-2.5 bg-rose-50/90 border-b border-rose-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 animate-in fade-in"
            >
                <div class="flex items-center gap-2 flex-wrap text-xs">
                    <span class="px-2.5 py-0.5 rounded-full bg-rose-600 text-white font-extrabold">
                        {{ getSectionSelectedRows(section).length }} Dipilih
                    </span>
                    <span class="font-semibold text-rose-900">
                        Total nominal terpilih: <strong class="font-black">{{ formatRupiah(getSectionSelectedNominal(section)) }}</strong>
                    </span>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="clearSectionSelection(section)"
                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 text-xs font-bold transition-colors cursor-pointer"
                    >
                        Batal Pilih
                    </button>
                    <button
                        type="button"
                        @click="openBulkDeleteModal"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                        <span>Hapus Sekaligus ({{ getSectionSelectedRows(section).length }})</span>
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse min-w-[1050px]">
                    <thead class="bg-slate-50 text-slate-700 font-extrabold uppercase text-[10.5px] border-b border-slate-200">
                        <tr>
                            <th class="p-3.5 text-center w-11">
                                <input
                                    type="checkbox"
                                    :checked="isSectionAllSelected(section)"
                                    :indeterminate.prop="isSectionPartiallySelected(section)"
                                    :disabled="getSectionSelectableIds(section).length === 0"
                                    @change="toggleSelectSectionAll(section)"
                                    class="h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                                    title="Pilih Semua Transaksi Manual di Tabel Ini"
                                />
                            </th>
                            <th class="p-3.5 text-center w-12">No</th>
                            <th class="p-3.5 whitespace-nowrap">Tanggal</th>
                            <th class="p-3.5 whitespace-nowrap">No. Transaksi</th>
                            <th class="p-3.5">Nama Barang/Bahan</th>
                            <th class="p-3.5 text-center">Volume</th>
                            <th class="p-3.5 text-center">Kategori</th>
                            <th class="p-3.5 text-center">Arus</th>
                            <th class="p-3.5 text-center">PO</th>
                            <th class="p-3.5 text-center whitespace-nowrap">Metode</th>
                            <th class="p-3.5 text-center whitespace-nowrap">Jenis</th>
                            <th class="p-3.5 text-right whitespace-nowrap">Nominal (Rp)</th>
                            <th class="p-3.5">Supplier</th>
                            <th class="p-3.5 text-center">Sumber</th>
                            <th class="p-3.5 text-center">Status</th>
                            <th class="p-3.5 text-left">Bukti</th>
                            <th class="p-3.5 text-left min-w-[120px]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <tr
                            v-for="(trx, idx) in section.rows"
                            :key="trx.id || idx"
                            :class="[
                                'transition-colors',
                                getDeletableManualId(trx) && selectedManualIds.includes(getDeletableManualId(trx))
                                    ? 'bg-rose-50/50 hover:bg-rose-50/70'
                                    : 'hover:bg-slate-50/70',
                            ]"
                        >
                            <!-- 0. Checkbox Seleksi (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center align-middle">
                                <input
                                    v-if="getBatchDeletableIds(trx).length > 0"
                                    type="checkbox"
                                    :checked="isRowOrBatchSelected(trx)"
                                    @change="toggleSelectRow(trx)"
                                    class="h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary cursor-pointer"
                                    :aria-label="`Pilih transaksi ${trx.nama_transaksi || trx.nomor_transaksi}`"
                                />
                                <input
                                    v-else
                                    type="checkbox"
                                    disabled
                                    class="h-4 w-4 rounded border-slate-200 bg-slate-100 opacity-40 cursor-not-allowed"
                                    title="Transaksi sumber PO otomatis tidak dapat dihapus langsung"
                                />
                            </td>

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
                            <td class="p-3.5 font-semibold text-slate-900 min-w-[240px] max-w-sm">
                                <div>{{ trx.nama_transaksi }}</div>
                                <div v-if="trx.work_order" class="inline-flex items-center gap-1 mt-1 text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/80 px-1.5 py-0.5 rounded-md">
                                    <Package class="w-3 h-3 text-indigo-500" />
                                    <span>{{ trx.work_order.nomor_wo }}</span>
                                </div>
                                <div v-if="trx.keterangan && trx.keterangan !== '-'" class="text-[10.5px] font-normal text-slate-500 whitespace-normal break-words leading-relaxed mt-0.5">
                                    {{ String(trx.keterangan).replace(/\s*\[REF:[^\]]+\]/g, '').trim() }}
                                </div>
                            </td>

                            <!-- 4b. Volume & Satuan -->
                            <td class="p-3.5 text-center whitespace-nowrap font-bold text-slate-700">
                                <span v-if="!SIMPLIFIED_CATEGORIES.includes(trx.kategori) && (trx.volume || trx.qty)" class="inline-flex items-center justify-center gap-1 flex-wrap">
                                    <span>{{ trx.volume || trx.qty }} {{ trx.satuan && trx.satuan !== '-' ? trx.satuan : 'Kg' }}</span>
                                    <span
                                        v-if="isManualSatuan(trx.satuan)"
                                        class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-amber-100 text-amber-800 border border-amber-200"
                                    >
                                        Manual
                                    </span>
                                </span>
                                <span v-else class="text-slate-300">-</span>
                            </td>

                            <!-- 5. Kategori (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <div class="flex flex-col items-center gap-1">
                                    <span
                                        v-for="(b, bIdx) in getCategoryBadgesForTrx(trx)"
                                        :key="bIdx"
                                        :class="[
                                            'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                            b.cls
                                        ]"
                                    >
                                        {{ b.label }}
                                    </span>
                                </div>
                            </td>

                            <!-- 5b. Arus Transaksi (Masuk / Keluar, merge per sesi Multi) -->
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

                            <!-- 6. PO (Nota PO, merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                        trx.perlu_npo
                                            ? 'bg-teal-50 text-teal-800'
                                            : 'bg-slate-100 text-slate-500'
                                    ]"
                                >
                                    {{ trx.perlu_npo ? 'Ya' : 'Tidak' }}
                                </span>
                            </td>

                            <!-- 6b. Metode Pembayaran (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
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

                            <!-- 6c. Jenis Input (Tunggal / Multi, merge per sesi batch_uuid) -->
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

                            <!-- 7. Nominal -->
                            <td class="p-3.5 text-right font-black text-slate-900 whitespace-nowrap">
                                {{ formatRupiah(trx.nominal) }}
                            </td>

                            <!-- 8. Supplier (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-slate-600 max-w-[140px] truncate align-middle" :title="trx.vendor">
                                <span v-if="!SIMPLIFIED_CATEGORIES.includes(trx.kategori)">
                                    {{ trx.vendor || '-' }}
                                </span>
                                <span v-else class="text-slate-300">-</span>
                            </td>

                            <!-- 9. Sumber (Work Order vs Manual, merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                        isPoWoSource(trx)
                                            ? 'bg-cyan-50 text-cyan-800'
                                            : 'bg-amber-50 text-amber-800'
                                    ]"
                                >
                                    {{ isPoWoSource(trx) ? 'Work Order' : 'Manual' }}
                                </span>
                            </td>

                            <!-- 10. Status: Tertunda, Berhasil, Dibatalkan (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-center whitespace-nowrap align-middle">
                                <span
                                    :class="[
                                        'px-2.5 py-0.5 text-[11px] font-bold rounded-full inline-block',
                                        trx.status === 'Berhasil'
                                            ? 'bg-emerald-50 text-emerald-800'
                                            : (trx.status === 'Tertunda'
                                                ? 'bg-amber-50 text-amber-800'
                                                : 'bg-slate-100 text-slate-700')
                                    ]"
                                >
                                    {{ trx.status }}
                                </span>
                            </td>

                            <!-- 10b. Kolom Bukti Terpisah (merge per sesi batch_uuid untuk Multi) -->
                            <td
                                v-if="trx._isBatchFirst"
                                :rowspan="trx._batchSpan"
                                class="p-3.5 text-left whitespace-nowrap align-middle border-l border-slate-100/80"
                            >
                                <button
                                    v-if="trx.source_type === 'manual' && trx.status === 'Tertunda'"
                                    type="button"
                                    @click="openBuktiModal(trx)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold shadow-2xs transition-colors cursor-pointer"
                                    title="Input Bukti Transaksi untuk menyelesaikan"
                                >
                                    <Upload class="h-3 w-3 shrink-0" />
                                    <span>Bukti</span>
                                </button>
                                <button
                                    v-else-if="trx.bukti_dokumen && Object.keys(trx.bukti_dokumen).length > 0"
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

                            <!-- 11. Aksi Rapi (merge per sesi Multi) -->
                            <td v-if="trx._isBatchFirst" :rowspan="trx._batchSpan" class="p-3.5 text-left whitespace-nowrap align-middle">
                                <div v-if="trx.status === 'Berhasil'" class="flex flex-col items-stretch gap-1.5 w-[104px]">
                                    <button
                                        v-if="trx.bukti_dokumen && Object.keys(trx.bukti_dokumen).length > 0"
                                        type="button"
                                        @click="handleDownloadRowBukti(trx)"
                                        :disabled="isDownloadingRowBukti"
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
                                    <button
                                        type="button"
                                        @click="openRowActionModal(trx)"
                                        class="w-full inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition-colors cursor-pointer"
                                        title="Menu Aksi Lainnya"
                                    >
                                        <MoreHorizontal class="h-3.5 w-3.5 shrink-0" />
                                        <span>Lainnya</span>
                                    </button>
                                </div>
                                <div v-else class="flex flex-col items-stretch gap-1.5 w-[104px]">
                                    <button
                                        v-if="trx.perlu_npo"
                                        type="button"
                                        @click.stop="toggleNotaPoRowDropdown(trx, $event)"
                                        class="w-full inline-flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 text-[11px] font-bold transition-colors cursor-pointer"
                                        title="Download Nota PO (Excel / PDF)"
                                    >
                                        <span class="inline-flex items-center gap-1">
                                            <FileSpreadsheet class="h-3 w-3 shrink-0" />
                                            <span>Nota PO</span>
                                        </span>
                                        <ChevronDown class="h-3 w-3 shrink-0 opacity-75" />
                                    </button>

                                    <button
                                        type="button"
                                        @click="handleDownloadKuitansiSingleDirect(trx)"
                                        class="w-full inline-flex items-center justify-start gap-1.5 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold transition-colors cursor-pointer"
                                        title="Download Kuitansi (PDF)"
                                    >
                                        <Receipt class="h-3 w-3 shrink-0" />
                                        <span>Kuitansi</span>
                                    </button>

                                    <button
                                        type="button"
                                        @click="openRowActionModal(trx)"
                                        class="w-full inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition-colors cursor-pointer"
                                        title="Menu Aksi Lainnya"
                                    >
                                        <MoreHorizontal class="h-3.5 w-3.5 shrink-0" />
                                        <span>Lainnya</span>
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <!-- Empty State -->
                        <tr v-if="section.rows.length === 0">
                            <td colspan="17" class="py-10 text-center text-slate-400">
                                <Receipt class="h-9 w-9 mx-auto text-slate-300 mb-2" />
                                <p class="text-sm font-bold text-slate-600">{{ section.emptyTitle }}</p>
                                <p class="text-xs text-slate-400 mt-0.5">
                                    {{ section.emptyDesc }}
                                </p>
                                <div v-if="section.showAddButtons" class="mt-4 flex flex-wrap items-center justify-center gap-2">
                                    <button
                                        type="button"
                                        @click="resetFilters"
                                        class="h-10 px-4 text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl transition-colors cursor-pointer flex items-center justify-center"
                                    >
                                        Reset Filter
                                    </button>
                                    <button
                                        type="button"
                                        @click="openAddManualModal"
                                        class="h-10 px-3.5 text-xs font-bold bg-primary hover:bg-primary/90 text-white rounded-xl transition-colors cursor-pointer shadow-xs flex items-center justify-center gap-1.5"
                                    >
                                        <FileText class="h-4 w-4" />
                                        <span>Transaksi Tunggal</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="openAddMultiModal"
                                        class="h-10 px-3.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl transition-colors cursor-pointer shadow-xs flex items-center justify-center gap-1.5"
                                    >
                                        <Table class="h-4 w-4" />
                                        <span>Transaksi Multi</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <!-- MODAL TAMBAH TRANSAKSI MULTI (INPUT TABEL & COPY-PASTE EXCEL) -->
        <Modal :show="showMultiModal" @close="attemptCloseFormModal" :closeable="false" max-width="full">
            <div class="p-4 sm:p-6 space-y-4 max-h-[90vh] flex flex-col">
                <!-- Header Modal Multi -->
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 shrink-0">
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 rounded-2xl bg-emerald-100 text-emerald-700">
                            <Table class="h-5 w-5" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-base font-extrabold text-slate-900">
                                    Tambah Transaksi Multi (1 Nota &gt; 1 Barang)
                                </h3>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Input lebih dari 1 barang dalam 1 sesi pembelian/nota sekaligus (via tabel atau copy-paste Excel). Cukup 1 kali upload bukti transaksi untuk seluruh barang dalam sesi ini.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup modal transaksi multi"
                        @click="attemptCloseFormModal"
                        class="p-2 text-slate-600 hover:text-slate-900 rounded-lg hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <!-- Bar Nilai Bawaan Sesi (Berlaku untuk Semua Baris dalam 1 Nota/Sesi) -->
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/90 text-xs shrink-0 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-black uppercase text-slate-500 tracking-wider">
                            Nilai Bawaan (Berlaku untuk Semua Baris dalam 1 Nota / Sesi)
                        </span>
                    </div>
                    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
                        <!-- Tanggal Pesan -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">
                                Tanggal Pesan {{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '(Opsional)' : '*' }}
                            </label>
                            <input
                                v-model="multiBatchDefaults.tanggal_pesanan"
                                type="date"
                                :disabled="SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)"
                                class="h-9 w-full px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400"
                            />
                        </div>

                        <!-- Tanggal Kedatangan -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">
                                Tanggal Kedatangan {{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '(Opsional)' : '*' }}
                            </label>
                            <input
                                v-model="multiBatchDefaults.tanggal_kedatangan"
                                type="date"
                                :min="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? (multiBatchDefaults.tanggal_pesanan || undefined) : undefined"
                                :disabled="SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) || !multiBatchDefaults.tanggal_pesanan"
                                class="h-9 w-full px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                            />
                        </div>

                        <!-- Tanggal Bayar -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">Tanggal Bayar *</label>
                            <input
                                v-model="multiBatchDefaults.tanggal"
                                type="date"
                                :min="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? (multiBatchDefaults.tanggal_pesanan || undefined) : undefined"
                                :disabled="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) && !multiBatchDefaults.tanggal_pesanan"
                                class="h-9 w-full px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                            />
                        </div>

                        <!-- Kategori -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">Kategori *</label>
                            <select
                                v-model="multiBatchDefaults.kategori"
                                @change="onMultiDefaultCategoryChange"
                                class="h-9 w-full px-3 text-xs font-bold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                :class="!multiBatchDefaults.kategori ? 'text-slate-400 font-semibold' : 'text-slate-900'"
                            >
                                <option value="">Pilih Kategori</option>
                                <option v-for="cat in TRANSAKSI_CATEGORIES" :key="'def-' + cat" :value="cat" class="text-slate-900">{{ cat }}</option>
                            </select>
                        </div>

                        <!-- Arus Kas -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">Arus Kas *</label>
                            <select
                                v-model="multiBatchDefaults.arus"
                                class="h-9 w-full px-3 text-xs font-extrabold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                :class="!multiBatchDefaults.arus ? 'text-slate-400 font-semibold' : (multiBatchDefaults.arus === 'Masuk' ? 'text-emerald-700' : 'text-rose-700')"
                            >
                                <option value="">Pilih Arus</option>
                                <option value="Keluar" class="text-rose-700 font-bold">Keluar</option>
                                <option value="Masuk" class="text-emerald-700 font-bold">Masuk</option>
                            </select>
                        </div>

                        <!-- Metode Pembayaran -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">Metode Pembayaran *</label>
                            <select
                                v-model="multiBatchDefaults.metode_bayar"
                                class="h-9 w-full px-3 text-xs font-bold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                :class="!multiBatchDefaults.metode_bayar ? 'text-slate-400 font-semibold' : 'text-slate-900'"
                            >
                                <option value="">Pilih Metode</option>
                                <option value="Kas Bank" class="text-slate-900">Kas Bank</option>
                                <option value="Petty Cash" class="text-slate-900">Petty Cash</option>
                            </select>
                        </div>

                        <!-- Supplier -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">
                                Supplier {{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '(Opsional)' : '*' }}
                            </label>
                            <select
                                v-model="multiBatchDefaults.supplier_id"
                                :disabled="SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)"
                                class="h-9 w-full px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400"
                                :class="!multiBatchDefaults.supplier_id ? 'text-slate-400' : 'text-slate-900'"
                            >
                                <option value="">{{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '-' : 'Pilih Supplier' }}</option>
                                <option v-for="sup in suppliers" :key="sup.id" :value="sup.id" class="text-slate-900">
                                    {{ sup.nama_usaha }}
                                </option>
                            </select>
                        </div>

                        <!-- PO (Perlu Nota PO) -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">
                                PO {{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '(Opsional)' : '*' }}
                            </label>
                            <select
                                v-model="multiBatchDefaults.perlu_npo"
                                :disabled="SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)"
                                class="h-9 w-full px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400"
                                :class="!multiBatchDefaults.perlu_npo ? 'text-slate-400' : 'text-slate-900'"
                            >
                                <option value="">{{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '-' : 'Pilih PO' }}</option>
                                <option value="ya" class="text-slate-900">Ya</option>
                                <option value="tidak" class="text-slate-900">Tidak</option>
                            </select>
                        </div>

                        <!-- Periode Work Order -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">
                                Periode Work Order {{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '(Opsional)' : '*' }}
                            </label>
                            <select
                                v-model="selectedMultiWoPeriodeId"
                                :disabled="SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)"
                                class="h-9 w-full px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400"
                                :class="!selectedMultiWoPeriodeId ? 'text-slate-400' : 'text-slate-900'"
                            >
                                <option value="">{{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '-' : 'Pilih Periode Work Order' }}</option>
                                <option
                                    v-for="p in props.periodes || []"
                                    :key="'multi-wo-per-' + p.id"
                                    :value="String(p.id)"
                                    class="text-slate-900"
                                >
                                    {{ p.label }}
                                </option>
                                <option value="luar_periode" class="text-slate-900">Di Luar Periode</option>
                            </select>
                        </div>

                        <!-- Sandingkan Work Order -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-600">
                                Sandingkan Work Order {{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '(Opsional)' : '*' }}
                            </label>
                            <select
                                v-model="multiBatchDefaults.work_order_id"
                                :disabled="SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)"
                                class="h-9 w-full px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400"
                                :class="!multiBatchDefaults.work_order_id ? 'text-slate-400' : 'text-slate-900'"
                            >
                                <option value="">{{ SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? '-' : 'Pilih Work Order' }}</option>

                                <optgroup v-if="matchingMultiWorkOrders.length > 0" label="Sesuai Tanggal Pesanan / Pembayaran">
                                    <option
                                        v-for="wo in matchingMultiWorkOrders"
                                        :key="'m-match-' + wo.id"
                                        :value="wo.id"
                                        class="text-slate-900"
                                    >
                                        {{ wo.nomor_wo ? wo.nomor_wo + ' - ' : '' }}{{ wo.nama_menu }} ({{ formatTanggalIndo(wo.tanggal_distribusi) }})
                                    </option>
                                </optgroup>

                                <optgroup label="Tanpa Kaitan Work Order">
                                    <option value="manual" class="text-slate-900">Manual</option>
                                </optgroup>

                                <optgroup v-if="otherMultiWorkOrders.length > 0" label="Work Order Periode Terpilih">
                                    <option
                                        v-for="wo in otherMultiWorkOrders"
                                        :key="'m-other-' + wo.id"
                                        :value="wo.id"
                                        class="text-slate-900"
                                    >
                                        {{ wo.nomor_wo ? wo.nomor_wo + ' - ' : '' }}{{ wo.nama_menu }} ({{ formatTanggalIndo(wo.tanggal_distribusi) }})
                                    </option>
                                </optgroup>
                            </select>
                        </div>
                    </div>
                    <p v-if="isMultiDateOrderInvalid" class="text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1.5">
                        Tanggal Kedatangan dan Tanggal Bayar tidak boleh sebelum Tanggal Pesan.
                    </p>
                </div>

                <!-- Toolbar Tabel & Kotak Paste Box -->
                <div class="space-y-3 shrink-0">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <!-- Tombol Tambah Baris -->
                            <button
                                type="button"
                                @click="addMultiRow"
                                :disabled="!isMultiDefaultsComplete"
                                class="h-9 px-3.5 text-xs font-bold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-2xs flex items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <Plus class="h-4 w-4 shrink-0" />
                                <span>Tambah Baris</span>
                            </button>

                            <!-- Tombol Toggle Paste Box -->
                            <button
                                type="button"
                                @click="showPasteBox = !showPasteBox"
                                :disabled="!isMultiDefaultsComplete"
                                class="h-9 px-3.5 text-xs font-bold rounded-xl border border-emerald-300 bg-emerald-50/80 hover:bg-emerald-100 text-emerald-800 shadow-2xs flex items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <ClipboardPaste class="h-4 w-4 shrink-0" />
                                <span>{{ showPasteBox ? 'Tutup Kotak Paste' : 'Tempel / Paste' }}</span>
                            </button>

                            <button
                                v-if="multiRows.length > 0"
                                type="button"
                                aria-label="Kosongkan semua baris"
                                @click="resetMultiRows"
                                class="h-9 px-3.5 text-xs font-bold rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 flex items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap"
                                title="Kosongkan Semua Baris"
                            >
                                <RotateCcw class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                <span>Kosongkan Baris</span>
                            </button>
                        </div>

                        <!-- Mode Harga & Ringkasan Baris + Total Nominal -->
                        <div class="flex flex-wrap items-center gap-2.5">
                            <div
                                v-if="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)"
                                class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200"
                            >
                                <button
                                    type="button"
                                    @click="switchMultiHargaMode('ringkas')"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition-colors cursor-pointer whitespace-nowrap"
                                    :class="multiHargaMode === 'ringkas' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                >
                                    Ringkas (Total)
                                </button>
                                <button
                                    type="button"
                                    @click="switchMultiHargaMode('detail')"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition-colors cursor-pointer whitespace-nowrap"
                                    :class="multiHargaMode === 'detail' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                >
                                    Detail (Per Satuan)
                                </button>
                            </div>

                            <div class="flex items-center gap-3 bg-white px-3.5 py-2 rounded-xl border border-slate-200 text-xs shadow-2xs whitespace-nowrap">
                            <span class="text-slate-500 font-medium">
                                Terisi: <strong class="text-slate-900">{{ filledMultiRowsCount }}</strong> dari {{ multiRows.length }} Baris
                            </span>
                            <span class="text-slate-300">|</span>
                            <span class="text-slate-500 font-medium">
                                Total Nominal: <strong class="text-emerald-700 font-black text-sm">{{ formatRupiah(totalNominalMulti) }}</strong>
                            </span>
                            </div>
                        </div>
                    </div>

                    <!-- Kotak Tempel Cepat dari Excel (Collapsible) -->
                    <div
                        v-if="showPasteBox"
                        class="p-4 rounded-2xl bg-emerald-50/90 border border-emerald-200 text-xs space-y-2.5 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <h4 class="font-bold text-emerald-900 flex items-center gap-1.5">
                                    <ClipboardPaste class="h-4 w-4 text-emerald-700" />
                                    <span>Tempel Data Langsung dari Excel / Google Sheets</span>
                                </h4>
                                <p class="text-[11px] text-emerald-700 mt-0.5">
                                    Salin baris tabel dari spreadsheet Anda, lalu tempel (Ctrl+V) pada kotak di bawah. Kolom yang didukung otomatis:
                                    <span class="font-semibold underline">Nama Barang | Volume | Satuan | Harga/Nominal | Supplier</span> (atau cukup <span class="font-semibold underline">Nama Barang | Nominal</span>).
                                </p>
                            </div>
                            <button
                                type="button"
                                aria-label="Tutup kotak tempel Excel"
                                @click="showPasteBox = false"
                                class="p-1.5 text-emerald-700 hover:text-emerald-900 rounded-md hover:bg-emerald-100 cursor-pointer"
                            >
                                <X class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>

                        <textarea
                            v-model="pasteTextRaw"
                            rows="4"
                            placeholder="Tempel (Ctrl+V) baris teks atau tabel Excel di sini..."
                            class="w-full p-2.5 text-xs font-mono rounded-xl border border-emerald-300 bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 text-slate-800"
                        ></textarea>

                        <div class="flex items-center justify-between">
                            <span class="text-[11px] text-slate-500 italic">
                                * Tips: Anda juga bisa langsung menekan Ctrl+V di baris tabel mana saja di bawah.
                            </span>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="showPasteBox = false"
                                    class="h-8 px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-bold transition-colors cursor-pointer"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    @click="handleApplyPasteBox"
                                    class="h-8 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold transition-colors cursor-pointer shadow-xs flex items-center gap-1.5"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Terapkan ke Tabel</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TABEL INPUT MULTI TRANSAKSI -->
                <div class="overflow-x-auto border border-slate-200/90 rounded-2xl bg-white flex-1 min-h-[260px] max-h-[52vh] shadow-inner overflow-y-auto">
                    <table class="w-full text-left text-xs border-collapse min-w-[1120px]">
                        <thead class="bg-slate-100 text-slate-700 font-extrabold uppercase text-[10px] tracking-wider border-b border-slate-200 sticky top-0 z-10 shadow-2xs">
                            <tr>
                                <th class="p-3 text-center w-12 bg-slate-100">#</th>
                                <th v-if="multiBatchDefaults.kategori === 'Operasional'" class="p-3 w-48 bg-slate-100">Jenis Operasional *</th>
                                <th class="p-3 min-w-[230px] bg-slate-100">Nama Barang / Uraian *</th>
                                <th class="p-3 w-28 bg-slate-100">Volume *</th>
                                <th class="p-3 w-36 bg-slate-100">Satuan *</th>
                                <th class="p-3 w-40 bg-slate-100">
                                    {{ !SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) && multiHargaMode === 'detail' ? 'Harga Satuan (Rp) *' : 'Nominal (Rp) *' }}
                                </th>
                                <th v-if="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)" class="p-3 w-36 bg-slate-100 text-right">
                                    {{ multiHargaMode === 'detail' ? 'Total (Rp)' : 'Harga / Satuan' }}
                                </th>
                                <th class="p-3 min-w-[180px] bg-slate-100">Keterangan *</th>
                                <th class="p-3 text-center w-16 bg-slate-100">Hapus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-800">
                            <tr v-if="multiRows.length === 0">
                                <td :colspan="(multiBatchDefaults.kategori === 'Operasional' ? 8 : 7) + (!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? 1 : 0)" class="py-12 px-6 text-center text-slate-400">
                                    <p class="text-sm font-bold text-slate-500">Belum ada baris barang.</p>
                                    <p v-if="!isMultiDefaultsComplete" class="text-xs text-amber-700 font-semibold mt-1">
                                        Lengkapi seluruh <strong>Nilai Bawaan</strong> di atas terlebih dahulu agar tombol <strong>+ Tambah Baris</strong> aktif.
                                    </p>
                                    <p v-else class="text-xs text-slate-400 mt-1">
                                        Klik <strong>+ Tambah Baris</strong> atau <strong>Tempel / Paste</strong> untuk menambahkan barang dalam nota ini.
                                    </p>
                                </td>
                            </tr>
                            <tr
                                v-for="(row, idx) in multiRows"
                                :key="row.id || idx"
                                class="hover:bg-slate-50/80 transition-colors group"
                                @paste="handleTablePasteEvent($event, idx)"
                            >
                                <!-- 1. Nomor Baris -->
                                <td class="p-2.5 text-center font-bold text-slate-400 bg-slate-50/40">
                                    {{ idx + 1 }}
                                </td>

                                <!-- 1a. Jenis Operasional (Khusus Kategori Operasional) -->
                                <td v-if="multiBatchDefaults.kategori === 'Operasional'" class="p-2.5">
                                    <select
                                        v-model="row.jenis_transaksi"
                                        required
                                        class="h-9 w-full px-2.5 text-xs font-semibold rounded-lg border border-amber-300 bg-amber-50/50 focus:outline-none focus:ring-1 focus:ring-amber-500"
                                        :class="!row.jenis_transaksi ? 'text-slate-400' : 'text-slate-900'"
                                    >
                                        <option value="">Pilih Jenis</option>
                                        <option v-for="item in JENIS_TRANSAKSI_OPERASIONAL" :key="item" :value="item" class="text-slate-900">
                                            {{ item }}
                                        </option>
                                    </select>
                                </td>

                                <!-- 5. Nama Barang / Uraian Transaksi -->
                                <td class="p-2.5">
                                    <input
                                        v-model="row.nama_transaksi"
                                        type="text"
                                        required
                                        :placeholder="SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) ? 'Uraian transaksi...' : (multiBatchDefaults.kategori === 'Operasional' ? 'Nama barang / bahan / uraian...' : 'Nama barang / bahan...')"
                                        class="h-9 w-full px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 placeholder:text-slate-300"
                                    />
                                </td>

                                <!-- 6. Volume -->
                                <td class="p-2.5">
                                    <input
                                        v-if="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)"
                                        v-model.number="row.volume"
                                        type="number"
                                        step="0.1"
                                        min="0"
                                        placeholder="0"
                                        class="h-9 w-full px-2.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 text-center placeholder:text-slate-300"
                                    />
                                    <span v-else class="text-xs text-slate-400 font-bold block text-center">
                                        1
                                    </span>
                                </td>

                                <!-- 7. Satuan -->
                                <td class="p-2.5">
                                    <div v-if="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)" class="space-y-1.5">
                                        <select
                                            v-model="row.satuan"
                                            class="h-9 w-full px-2.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                            :class="!row.satuan ? 'text-slate-400' : 'text-slate-900'"
                                        >
                                            <option value="">Pilih Satuan</option>
                                            <option v-for="s in SATUAN_LIST" :key="s.value" :value="s.value" class="text-slate-900">
                                                {{ s.short || s.value }}
                                            </option>
                                            <option :value="CUSTOM_SATUAN_VALUE" class="text-amber-700 font-bold">
                                                Lainnya (Manual)
                                            </option>
                                        </select>
                                        <div v-if="row.satuan === CUSTOM_SATUAN_VALUE" class="flex items-center gap-1">
                                            <input
                                                v-model="row.satuan_manual"
                                                type="text"
                                                required
                                                placeholder="Nama satuan..."
                                                class="h-8 w-full px-2 text-xs font-semibold rounded-lg border border-amber-300 bg-amber-50/50 focus:outline-none focus:ring-1 focus:ring-amber-500 placeholder:text-slate-400"
                                            />
                                            <span class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-amber-100 text-amber-800 border border-amber-200 shrink-0">
                                                Manual
                                            </span>
                                        </div>
                                    </div>
                                    <span v-else class="text-xs text-slate-400 font-bold block text-center">
                                        -
                                    </span>
                                </td>

                                <!-- 8. Harga Satuan / Nominal -->
                                <td class="p-2.5">
                                    <input
                                        v-if="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori) && multiHargaMode === 'detail'"
                                        :value="formatNominalRupiah(row.harga_satuan)"
                                        @input="onMultiRowHargaSatuanInput(row, $event)"
                                        type="text"
                                        required
                                        placeholder="Rp 0"
                                        class="h-9 w-full px-3 text-xs font-bold text-slate-900 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 text-right font-mono placeholder:text-slate-300"
                                    />
                                    <input
                                        v-else
                                        :value="formatNominalRupiah(row.nominal)"
                                        @input="onMultiRowNominalInput(row, $event)"
                                        type="text"
                                        required
                                        placeholder="Rp 0"
                                        class="h-9 w-full px-3 text-xs font-bold text-slate-900 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 text-right font-mono placeholder:text-slate-300"
                                    />
                                </td>

                                <!-- 8a. Total (Rp) / Perkiraan Harga Satuan -->
                                <td v-if="!SIMPLIFIED_CATEGORIES.includes(multiBatchDefaults.kategori)" class="p-2.5 text-right whitespace-nowrap">
                                    <span v-if="multiHargaMode === 'detail'" class="font-extrabold text-emerald-700 text-xs">
                                        {{ formatRupiah(getMultiRowTotal(row)) }}
                                    </span>
                                    <span v-else class="text-[11px] font-semibold text-slate-600">
                                        {{ formatRupiah(getMultiRowUnitPrice(row)) }} / {{ row.satuan === CUSTOM_SATUAN_VALUE ? (row.satuan_manual || 'Satuan') : (row.satuan || 'Satuan') }}
                                    </span>
                                </td>

                                <!-- 9. Keterangan -->
                                <td class="p-2.5">
                                    <textarea
                                        v-model="row.keterangan"
                                        rows="1"
                                        placeholder="Keterangan..."
                                        class="h-9 py-2 px-3 text-xs rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 placeholder:text-slate-300 resize-y min-h-[36px] w-full"
                                    ></textarea>
                                </td>

                                <td class="p-2.5 text-center">
                                    <button
                                        type="button"
                                        aria-label="Hapus baris transaksi"
                                        @click="removeMultiRow(idx)"
                                        class="p-2 rounded-lg text-rose-600 hover:bg-rose-100 hover:text-rose-800 transition-colors cursor-pointer"
                                        title="Hapus Baris Ini"
                                    >
                                        <Trash2 class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Ringkasan Pemasukan/Pengeluaran & Estimasi Saldo (Multi) -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 shrink-0">
                    <div class="p-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200/80">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700 block">Total Pemasukan</span>
                        <span class="text-sm font-black text-emerald-800 block mt-0.5">{{ formatRupiah(multiBalancePreview.totalPemasukan) }}</span>
                    </div>
                    <div class="p-2.5 rounded-xl bg-rose-50/70 border border-rose-200/80">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-rose-700 block">Total Pengeluaran</span>
                        <span class="text-sm font-black text-rose-800 block mt-0.5">{{ formatRupiah(multiBalancePreview.totalPengeluaran) }}</span>
                    </div>
                    <div class="p-2.5 rounded-xl bg-blue-50/70 border border-blue-200/80">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-blue-700 block">Saldo Kas Bank</span>
                        <div class="text-[11px] text-slate-500 mt-0.5">Awal: <strong class="text-slate-800">{{ formatRupiah(multiBalancePreview.kasBankAwal) }}</strong></div>
                        <div class="text-xs font-extrabold mt-0.5" :class="multiBalancePreview.kasBankEstimasi < 0 ? 'text-rose-700' : 'text-blue-900'">
                            Estimasi Sisa: {{ formatRupiah(multiBalancePreview.kasBankEstimasi) }}
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-teal-50/70 border border-teal-200/80">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-teal-700 block">Saldo Petty Cash</span>
                        <div class="text-[11px] text-slate-500 mt-0.5">Awal: <strong class="text-slate-800">{{ formatRupiah(multiBalancePreview.pettyCashAwal) }}</strong></div>
                        <div class="text-xs font-extrabold mt-0.5" :class="multiBalancePreview.pettyCashEstimasi < 0 ? 'text-rose-700' : 'text-teal-900'">
                            Estimasi Sisa: {{ formatRupiah(multiBalancePreview.pettyCashEstimasi) }}
                        </div>
                    </div>
                </div>

                <!-- Peringatan Saldo Minus (Multi) -->
                <div
                    v-if="isMultiSaldoMinus"
                    class="px-3.5 py-2 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold shrink-0"
                >
                    Estimasi sisa saldo Kas Bank atau Petty Cash minus (kurang dari Rp 0). Transaksi tidak dapat disimpan.
                </div>

                <!-- Footer Modal Multi -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-3 border-t border-slate-100 shrink-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            @click="addMultiRow"
                            :disabled="!isMultiDefaultsComplete"
                            class="h-9 px-3.5 text-xs font-bold rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 transition-colors cursor-pointer flex items-center gap-1.5 shadow-2xs whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <Plus class="h-4 w-4 text-emerald-600 shrink-0" />
                            <span>Tambah 1 Baris Lagi</span>
                        </button>
                        <span class="text-xs text-slate-400">
                            Semua kolom bertanda * pada Nilai Bawaan dan tiap baris wajib diisi.
                        </span>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center gap-2.5 sm:justify-end w-full sm:w-auto">
                        <button
                            type="button"
                            @click="attemptCloseFormModal"
                            class="w-full sm:w-auto h-9 px-5 text-xs font-bold rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 transition-colors cursor-pointer whitespace-nowrap"
                        >
                            Batal
                        </button>

                        <button
                            type="button"
                            @click="submitMultiTransactions"
                            :disabled="isSubmittingMulti || multiRows.length === 0 || isMultiSaldoMinus"
                            class="w-full sm:w-auto h-9 px-5 text-xs font-bold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition-colors cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap"
                        >
                            <span v-if="isSubmittingMulti">Menyimpan...</span>
                            <span v-else>Simpan {{ multiRows.length }} Transaksi ({{ formatRupiah(totalNominalMulti) }})</span>
                        </button>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- MODAL TAMBAH / EDIT TRANSAKSI -->
        <Modal :show="showManualModal" @close="attemptCloseFormModal" :closeable="false" max-width="5xl">
            <div class="p-5 sm:p-6 space-y-4 max-h-[90vh] overflow-y-auto">
                <!-- Header Modal -->
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-primary/10 text-primary">
                            <Plus v-if="!isEditing" class="h-5 w-5" />
                            <Edit3 v-else class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900">
                                {{ isEditing ? 'Edit Transaksi' : 'Tambah Transaksi' }}
                            </h3>
                            <p class="text-xs text-slate-500">
                                Masukkan rincian transaksi pengeluaran atau pembiayaan unit SPPG.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup modal transaksi"
                        @click="attemptCloseFormModal"
                        class="p-2 text-slate-600 hover:text-slate-900 rounded-lg hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                <form @submit.prevent="submitManualTransaction" class="space-y-4 text-xs">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-6 items-start">
                        <!-- SISI KIRI: Kategori, Metode, Tanggal & Work Order -->
                        <div class="space-y-4">
                            <!-- 1. Kategori & Arus Transaksi -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <!-- Kategori Transaksi -->
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                        Kategori Transaksi *
                                    </label>
                                    <select
                                        v-model="manualForm.kategori"
                                        required
                                        class="w-full h-9 px-3 text-xs font-bold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                        :class="!manualForm.kategori ? 'text-slate-400 font-semibold' : 'text-slate-900'"
                                    >
                                        <option value="">Pilih Kategori</option>
                                        <option v-for="cat in TRANSAKSI_CATEGORIES" :key="'man-' + cat" :value="cat" class="text-slate-900">{{ cat }}</option>
                                    </select>
                                </div>

                                <!-- Arus Transaksi -->
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                        Arus Kas *
                                    </label>
                                    <select
                                        v-model="manualForm.arus"
                                        required
                                        class="w-full h-9 px-3 text-xs font-extrabold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                        :class="!manualForm.arus ? 'text-slate-400 font-semibold' : (manualForm.arus === 'Masuk' ? 'text-emerald-700' : 'text-rose-700')"
                                    >
                                        <option value="">Pilih Arus</option>
                                        <option value="Keluar" class="text-rose-700 font-bold">Keluar</option>
                                        <option value="Masuk" class="text-emerald-700 font-bold">Masuk</option>
                                    </select>
                                </div>
                            </div>

                            <!-- 2. Metode Pembayaran & Perlu NPO -->
                            <div class="grid gap-3" :class="!isSimplifiedCategory ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1'">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                        Metode Pembayaran *
                                    </label>
                                    <select
                                        v-model="manualForm.metode_bayar"
                                        required
                                        class="w-full h-9 px-3 text-xs font-bold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                        :class="!manualForm.metode_bayar ? 'text-slate-400 font-semibold' : 'text-slate-900'"
                                    >
                                        <option value="">Pilih Metode</option>
                                        <option value="Kas Bank" class="text-slate-900">Kas Bank</option>
                                        <option value="Petty Cash" class="text-slate-900">Petty Cash</option>
                                    </select>
                                </div>

                                <div v-if="!isSimplifiedCategory">
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                        Perlu NPO (Nota PO)? *
                                    </label>
                                    <select
                                        v-model="manualForm.perlu_npo"
                                        required
                                        class="w-full h-9 px-3 text-xs font-bold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                        :class="manualForm.perlu_npo === '' ? 'text-slate-400 font-semibold' : 'text-slate-900'"
                                    >
                                        <option value="">Pilih PO</option>
                                        <option :value="true" class="text-slate-900">Ya</option>
                                        <option :value="false" class="text-slate-900">Tidak</option>
                                    </select>
                                </div>
                            </div>

                            <p v-if="manualForm.kategori === 'Petty Cash' || (manualForm.kategori === 'Operasional' && manualForm.jenis_transaksi === 'Petty Cash')" class="text-[11px] text-teal-800 bg-teal-50 border border-teal-200 rounded-lg px-2.5 py-1.5">
                                <strong>Info Petty Cash:</strong> Untuk mengisi saldo Petty Cash dari Kas Bank, pilih <strong>Arus Keluar</strong> &amp; Metode <strong>Kas Bank</strong>. Transaksi akan masuk ke Buku Bantu Petty Cash &amp; menambah saldo setelah bukti diunggah (status <strong>Berhasil</strong>).
                            </p>

                            <!-- 1b. Jenis Transaksi Khusus Operasional -->
                            <div v-if="manualForm.kategori === 'Operasional'" class="p-3.5 rounded-xl bg-amber-50/80 border border-amber-200">
                                <label class="block text-[11px] font-bold text-amber-950 mb-1">
                                    Jenis Operasional *
                                </label>
                                <select
                                    v-model="manualForm.jenis_transaksi"
                                    @change="onJenisOperasionalChange"
                                    required
                                    class="w-full h-9 px-3 text-xs font-bold rounded-lg border border-amber-300 bg-white focus:outline-none focus:ring-1 focus:ring-amber-500"
                                    :class="!manualForm.jenis_transaksi ? 'text-slate-400 font-semibold' : 'text-slate-900'"
                                >
                                    <option value="">Pilih Jenis</option>
                                    <option v-for="item in JENIS_TRANSAKSI_OPERASIONAL" :key="item" :value="item" class="text-slate-900">
                                        {{ item }}
                                    </option>
                                </select>
                                <p class="text-[11px] text-amber-900 mt-1.5 leading-relaxed">
                                    <span class="font-bold">Info:</span> Gaji Relawan, Insentif Satuan Pendidikan, dan Insentif Posyandu diajukan otomatis melalui menu <span class="font-bold">Pembayaran Gaji</span> / <span class="font-bold">Pembayaran Insentif</span> (bukan ditambah manual di sini).
                                </p>
                            </div>

                            <!-- 3. Tanggal: Tanggal Pesan, Tanggal Kedatangan & Tanggal Bayar -->
                            <div v-if="!isSimplifiedCategory" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                        Tanggal Pesan *
                                    </label>
                                    <input
                                        v-model="manualForm.tanggal_pesanan"
                                        type="date"
                                        required
                                        class="w-full h-9 px-2.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                        Tanggal Kedatangan *
                                    </label>
                                    <input
                                        v-model="manualForm.tanggal_kedatangan"
                                        type="date"
                                        :min="manualForm.tanggal_pesanan || undefined"
                                        :disabled="!manualForm.tanggal_pesanan"
                                        required
                                        class="w-full h-9 px-2.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                                    />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                        Tanggal Bayar *
                                    </label>
                                    <input
                                        v-model="manualForm.tanggal"
                                        type="date"
                                        :min="manualForm.tanggal_pesanan || undefined"
                                        :disabled="!manualForm.tanggal_pesanan"
                                        required
                                        class="w-full h-9 px-2.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                                    />
                                </div>
                            </div>

                            <!-- Tanggal Bayar (Khusus Kategori Sederhana) -->
                            <div v-else>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                    Tanggal Bayar *
                                </label>
                                <input
                                    v-model="manualForm.tanggal"
                                    type="date"
                                    required
                                    class="w-full h-9 px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                />
                            </div>

                            <!-- 4. Sandingkan Work Order -->
                            <div v-if="!isSimplifiedCategory" class="space-y-1.5">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                            Periode Work Order
                                        </label>
                                        <select
                                            v-model="selectedWoPeriodeId"
                                            class="w-full h-9 px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                            :class="!selectedWoPeriodeId ? 'text-slate-400' : 'text-slate-900'"
                                        >
                                            <option value="">Pilih Periode Work Order</option>
                                            <option
                                                v-for="p in props.periodes || []"
                                                :key="'wo-per-' + p.id"
                                                :value="String(p.id)"
                                                class="text-slate-900"
                                            >
                                                {{ p.label }}
                                            </option>
                                            <option value="luar_periode" class="text-slate-900">Di Luar Periode</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                            Sandingkan Work Order *
                                        </label>
                                        <select
                                            v-model="manualForm.work_order_id"
                                            required
                                            class="w-full h-9 px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                            :class="!manualForm.work_order_id ? 'text-slate-400' : 'text-slate-900'"
                                        >
                                            <option value="">Pilih Work Order</option>

                                            <optgroup v-if="matchingWorkOrders.length > 0" label="Sesuai Tanggal Pesanan / Pembayaran">
                                                <option
                                                    v-for="wo in matchingWorkOrders"
                                                    :key="wo.id"
                                                    :value="wo.id"
                                                    class="text-slate-900"
                                                >
                                                    {{ wo.nomor_wo ? wo.nomor_wo + ' - ' : '' }}{{ wo.nama_menu }} ({{ formatTanggalIndo(wo.tanggal_distribusi) }})
                                                </option>
                                            </optgroup>

                                            <optgroup label="Tanpa Kaitan Work Order">
                                                <option value="manual" class="text-slate-900">Manual</option>
                                            </optgroup>

                                            <optgroup v-if="otherWorkOrders.length > 0" label="Work Order Periode Terpilih">
                                                <option
                                                    v-for="wo in otherWorkOrders"
                                                    :key="wo.id"
                                                    :value="wo.id"
                                                    class="text-slate-900"
                                                >
                                                    {{ wo.nomor_wo ? wo.nomor_wo + ' - ' : '' }}{{ wo.nama_menu }} ({{ formatTanggalIndo(wo.tanggal_distribusi) }})
                                                </option>
                                            </optgroup>
                                        </select>
                                    </div>
                                </div>
                                <p v-if="matchingWorkOrders.length > 0" class="text-xs text-emerald-700 font-medium">
                                    Ditemukan {{ matchingWorkOrders.length }} Work Order bertepatan dengan tanggal yang dipilih.
                                </p>
                                <p v-else class="text-[11px] text-slate-500">
                                    Menampilkan {{ filteredWorkOrdersByPeriode.length }} Work Order pada periode terpilih.
                                </p>
                            </div>
                            <p v-if="isTunggalDateOrderInvalid" class="text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1.5">
                                Tanggal Kedatangan dan Tanggal Bayar tidak boleh sebelum Tanggal Pesan.
                            </p>
                        </div>

                        <!-- SISI KANAN: Rincian Barang, Volume, Supplier, Harga & Keterangan -->
                        <div class="space-y-4">

                    <!-- 5. Nama Barang/Bahan ATAU Uraian Transaksi -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">
                            {{ manualForm.kategori === 'Operasional' ? 'Nama Barang / Bahan (Operasional)' : (isSimplifiedCategory ? 'Uraian Transaksi' : 'Nama Barang/Bahan') }} *
                        </label>
                        <input
                            v-model="manualForm.nama_transaksi"
                            type="text"
                            required
                            :placeholder="manualForm.kategori === 'Operasional' ? 'Tuliskan nama atau rincian operasional...' : (isSimplifiedCategory ? 'Contoh: Pembayaran insentif sarana prasarana unit SPPG, Penyaluran dana bantuan operasional...' : 'Contoh: Daging Ayam, Beras, Gas LPG 12kg, Sayur Bayam...')"
                            class="w-full h-9 px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 placeholder:text-slate-300"
                        />
                    </div>

                    <!-- 6. Volume dan Satuan -->
                    <div v-if="!isSimplifiedCategory" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                Volume <span class="text-slate-400 font-normal">(Jumlah)</span> *
                            </label>
                            <input
                                v-model.number="manualForm.volume"
                                type="number"
                                step="0.1"
                                min="0.1"
                                required
                                placeholder="Contoh: 10 atau 2.5"
                                class="w-full h-9 px-3 text-xs font-bold text-slate-900 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 placeholder:text-slate-300"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">
                                Satuan *
                            </label>
                            <select
                                v-model="manualForm.satuan"
                                required
                                class="w-full h-9 px-3 text-xs font-bold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                :class="!manualForm.satuan ? 'text-slate-400 font-semibold' : 'text-slate-900'"
                            >
                                <option value="">Pilih Satuan</option>
                                <option v-for="s in SATUAN_LIST" :key="s.value" :value="s.value" class="text-slate-900">
                                    {{ s.short || s.value }}
                                </option>
                                <option :value="CUSTOM_SATUAN_VALUE" class="text-amber-700 font-bold">
                                    Lainnya (Manual)
                                </option>
                            </select>
                            <div v-if="manualForm.satuan === CUSTOM_SATUAN_VALUE" class="mt-2 flex items-center gap-1.5">
                                <input
                                    v-model="manualForm.satuan_manual"
                                    type="text"
                                    required
                                    placeholder="Ketik nama satuan (misal: dus, ikat, sak)..."
                                    class="w-full h-9 px-3 text-xs font-semibold rounded-lg border border-amber-300 bg-amber-50/50 focus:outline-none focus:ring-1 focus:ring-amber-500 placeholder:text-slate-400"
                                />
                                <span class="px-2 py-1 text-[10px] font-bold rounded-lg bg-amber-100 text-amber-800 border border-amber-200 shrink-0">
                                    Manual
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- 7. Supplier -->
                    <div v-if="!isSimplifiedCategory">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">
                            Supplier *
                        </label>
                        <select
                            v-model="manualForm.supplier_id"
                            @change="onSupplierSelectChange"
                            required
                            class="w-full h-9 px-3 text-xs font-semibold rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            :class="!manualForm.supplier_id ? 'text-slate-400' : 'text-slate-900'"
                        >
                            <option value="">Pilih Supplier</option>
                            <option v-for="s in (props.suppliers || [])" :key="s.id" :value="s.id" class="text-slate-900">
                                {{ s.nama_usaha }} {{ s.jenis_supplier ? `(${s.jenis_supplier})` : '' }}
                            </option>
                        </select>
                        <p v-if="!props.suppliers || props.suppliers.length === 0" class="text-[11px] text-amber-600 font-medium mt-1">
                            Belum ada data supplier terdaftar. Silakan tambahkan supplier terlebih dahulu di menu Supplier.
                        </p>
                    </div>

                    <!-- 8. Harga Barang/Bahan (Pilih Mode Detail per Satuan atau Ringkas Total) ATAU Nominal -->
                    <div class="space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label class="block font-bold text-slate-700">
                                {{ isSimplifiedCategory ? 'Nominal' : 'Harga Barang/Bahan' }} <span class="text-rose-500">*</span>
                            </label>
                            <div
                                v-if="!isSimplifiedCategory"
                                class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200"
                            >
                                <button
                                    type="button"
                                    @click="switchHargaInputMode('ringkas')"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition-colors cursor-pointer"
                                    :class="hargaInputMode === 'ringkas' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                >
                                    Ringkas (Total)
                                </button>
                                <button
                                    type="button"
                                    @click="switchHargaInputMode('detail')"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition-colors cursor-pointer"
                                    :class="hargaInputMode === 'detail' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                >
                                    Detail (Per Satuan)
                                </button>
                            </div>
                        </div>

                        <!-- Mode Detail: Input Harga per Satuan -> Tampilkan Total -->
                        <div v-if="!isSimplifiedCategory && hargaInputMode === 'detail'" class="space-y-2">
                            <div class="relative flex items-center">
                                <span class="absolute left-3 font-extrabold text-slate-500 pointer-events-none select-none text-xs">Rp</span>
                                <input
                                    v-model="formattedHargaSatuan"
                                    type="text"
                                    inputmode="numeric"
                                    required
                                    placeholder="Harga per satuan..."
                                    @keypress="(e) => !/[0-9]/.test(e.key) && e.preventDefault()"
                                    class="w-full h-9 pl-9 pr-24 text-xs font-bold text-slate-900 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 placeholder:text-slate-300"
                                />
                                <span class="absolute right-3 text-[11px] font-bold text-slate-500 pointer-events-none">
                                    / {{ effectiveManualSatuan || 'Satuan' }}
                                </span>
                            </div>
                            <div class="px-3 py-2 rounded-xl bg-emerald-50/80 border border-emerald-200 flex items-center justify-between text-[11.5px]">
                                <span class="font-semibold text-emerald-900">
                                    Total ({{ manualForm.volume || 0 }} {{ effectiveManualSatuan || 'Satuan' }} &times; {{ formatRupiah(Number(hargaSatuanInput) || 0) }})
                                </span>
                                <span class="font-black text-emerald-700">{{ formatRupiah(computedTotalFromDetail) }}</span>
                            </div>
                        </div>

                        <!-- Mode Ringkas (atau Kategori Disederhanakan): Input Harga Total -> Hitung Harga per Satuan -->
                        <div v-else class="space-y-2">
                            <div class="relative flex items-center">
                                <span class="absolute left-3 font-extrabold text-slate-500 pointer-events-none select-none text-xs">Rp</span>
                                <input
                                    v-model="formattedNominal"
                                    type="text"
                                    inputmode="numeric"
                                    required
                                    placeholder="0"
                                    @keypress="(e) => !/[0-9]/.test(e.key) && e.preventDefault()"
                                    class="w-full h-9 pl-9 pr-3 text-xs font-bold text-slate-900 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 placeholder:text-slate-300"
                                />
                            </div>
                            <div
                                v-if="!isSimplifiedCategory && Number(manualForm.volume) > 0 && Number(manualForm.nominal) > 0"
                                class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-[11px] text-slate-600"
                            >
                                <span>Perkiraan harga per {{ effectiveManualSatuan || 'Satuan' }}:</span>
                                <span class="font-extrabold text-slate-900">
                                    {{ formatRupiah(Math.round(computedHargaSatuanFromTotal)) }} / {{ effectiveManualSatuan || 'Satuan' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- 8. Keterangan -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Keterangan *</label>
                        <textarea
                            v-model="manualForm.keterangan"
                            rows="3"
                            required
                            placeholder="Keterangan transaksi..."
                            class="w-full py-2 px-3 text-xs rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 placeholder:text-slate-300"
                        ></textarea>
                    </div>
                        </div>
                    </div>

                    <!-- Ringkasan Pemasukan/Pengeluaran & Estimasi Saldo (Tunggal) -->
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
                        <div class="p-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200/80">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700 block">Total Pemasukan</span>
                            <span class="text-sm font-black text-emerald-800 block mt-0.5">{{ formatRupiah(tunggalBalancePreview.totalPemasukan) }}</span>
                        </div>
                        <div class="p-2.5 rounded-xl bg-rose-50/70 border border-rose-200/80">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-rose-700 block">Total Pengeluaran</span>
                            <span class="text-sm font-black text-rose-800 block mt-0.5">{{ formatRupiah(tunggalBalancePreview.totalPengeluaran) }}</span>
                        </div>
                        <div class="p-2.5 rounded-xl bg-blue-50/70 border border-blue-200/80">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-blue-700 block">Saldo Kas Bank</span>
                            <div class="text-[11px] text-slate-500 mt-0.5">Awal: <strong class="text-slate-800">{{ formatRupiah(tunggalBalancePreview.kasBankAwal) }}</strong></div>
                            <div class="text-xs font-extrabold mt-0.5" :class="tunggalBalancePreview.kasBankEstimasi < 0 ? 'text-rose-700' : 'text-blue-900'">
                                Estimasi Sisa: {{ formatRupiah(tunggalBalancePreview.kasBankEstimasi) }}
                            </div>
                        </div>
                        <div class="p-2.5 rounded-xl bg-teal-50/70 border border-teal-200/80">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-teal-700 block">Saldo Petty Cash</span>
                            <div class="text-[11px] text-slate-500 mt-0.5">Awal: <strong class="text-slate-800">{{ formatRupiah(tunggalBalancePreview.pettyCashAwal) }}</strong></div>
                            <div class="text-xs font-extrabold mt-0.5" :class="tunggalBalancePreview.pettyCashEstimasi < 0 ? 'text-rose-700' : 'text-teal-900'">
                                Estimasi Sisa: {{ formatRupiah(tunggalBalancePreview.pettyCashEstimasi) }}
                            </div>
                        </div>
                    </div>

                    <!-- Peringatan Saldo Minus (Tunggal) -->
                    <div
                        v-if="isTunggalSaldoMinus"
                        class="px-3.5 py-2 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold"
                    >
                        Estimasi sisa saldo Kas Bank atau Petty Cash minus (kurang dari Rp 0). Transaksi tidak dapat disimpan.
                    </div>

                    <!-- Footer Modal -->
                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="attemptCloseFormModal"
                            class="w-full sm:w-auto px-4 py-2 text-xs font-bold rounded-xl text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting || isTunggalSaldoMinus"
                            class="w-full sm:w-auto px-5 py-2 text-xs font-black rounded-xl bg-primary hover:bg-primary/90 text-white shadow-xs cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {{ isSubmitting ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Tambah Transaksi') }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- MODAL AKSI BARIS TRANSAKSI -->
        <Modal :show="showRowActionModal" @close="closeRowActionModal" max-width="sm">
            <div v-if="actionTargetTrx" class="p-5 space-y-4 text-xs">
                <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                    <div class="min-w-0">
                        <h3 class="text-sm font-extrabold text-slate-900">Aksi Transaksi</h3>
                        <p class="text-[11px] font-mono text-slate-500 mt-0.5 truncate">
                            {{ actionTargetTrx.nomor_transaksi || "-" }} • {{ formatRupiah(actionTargetTrx.nominal) }}
                        </p>
                        <p class="text-xs font-bold text-slate-800 mt-1 line-clamp-2">
                            {{ actionTargetTrx.nama_transaksi }}
                        </p>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup menu aksi transaksi"
                        @click="closeRowActionModal"
                        class="p-2 text-slate-600 hover:text-slate-900 rounded-lg hover:bg-slate-100 cursor-pointer shrink-0"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                <div class="space-y-2">
                    <button
                        v-if="actionTargetTrx.source_type === 'manual' && actionTargetTrx.status === 'Tertunda'"
                        type="button"
                        @click="closeRowActionModal(); openBuktiModal(actionTargetTrx);"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 flex items-center gap-3 text-left transition-colors cursor-pointer"
                    >
                        <div class="h-8 w-8 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                            <Upload class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Input Bukti Transaksi</div>
                            <div class="text-[10.5px] text-emerald-700/80">Unggah PDF maks. 100 KB — otomatis ubah status menjadi Berhasil</div>
                        </div>
                    </button>

                    <button
                        v-if="actionTargetTrx.status === 'Berhasil' && actionTargetTrx.bukti_dokumen && Object.keys(actionTargetTrx.bukti_dokumen).length > 0"
                        type="button"
                        @click="closeRowActionModal(); openViewBuktiModal(actionTargetTrx);"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 flex items-center gap-3 text-left transition-colors cursor-pointer"
                    >
                        <div class="h-8 w-8 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                            <Download class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Lihat &amp; Unduh Bukti</div>
                            <div class="text-[10.5px] text-emerald-700/80">Lihat dan unduh berkas bukti PDF terlampir</div>
                        </div>
                    </button>

                    <button
                        v-if="actionTargetTrx.source_type === 'manual' && actionTargetTrx.status === 'Tertunda'"
                        type="button"
                        @click="closeRowActionModal(); updateTrxStatus(actionTargetTrx, 'Dibatalkan');"
                        :disabled="isUpdatingStatus"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-800 flex items-center gap-3 text-left transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <div class="h-8 w-8 rounded-lg bg-slate-600 text-white flex items-center justify-center shrink-0">
                            <Ban class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Batalkan Transaksi</div>
                            <div class="text-[10.5px] text-slate-500">Ubah status Tertunda menjadi Dibatalkan</div>
                        </div>
                    </button>

                    <button
                        v-if="actionTargetTrx.source_type === 'manual' && actionTargetTrx.status === 'Dibatalkan'"
                        type="button"
                        @click="closeRowActionModal(); updateTrxStatus(actionTargetTrx, 'Tertunda');"
                        :disabled="isUpdatingStatus"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-800 flex items-center gap-3 text-left transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <div class="h-8 w-8 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0">
                            <RotateCcw class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Kembalikan ke Tertunda</div>
                            <div class="text-[10.5px] text-amber-700/80">Aktifkan kembali transaksi yang dibatalkan</div>
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="closeRowActionModal(); openDetail(actionTargetTrx);"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-blue-50/70 hover:bg-blue-100/80 border border-blue-200 text-blue-900 flex items-center gap-3 text-left transition-colors cursor-pointer"
                    >
                        <div class="h-8 w-8 rounded-lg bg-blue-600 text-white flex items-center justify-center shrink-0">
                            <Eye class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Lihat Detail</div>
                            <div class="text-[10.5px] text-blue-700/80">Tampilkan rincian lengkap &amp; status transaksi</div>
                        </div>
                    </button>

                    <button
                        v-if="actionTargetTrx.status !== 'Berhasil'"
                        type="button"
                        @click="closeRowActionModal(); handleDownloadKuitansiSingleDirect(actionTargetTrx);"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 hover:bg-emerald-50 border border-slate-200 hover:border-emerald-200 text-slate-800 flex items-center gap-3 text-left transition-colors cursor-pointer"
                    >
                        <div class="h-8 w-8 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                            <Receipt class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Download Kuitansi (PDF)</div>
                            <div class="text-[10.5px] text-slate-500">Unduh tanda terima resmi SPPG</div>
                        </div>
                    </button>

                    <button
                        v-if="actionTargetTrx.status !== 'Berhasil' && actionTargetTrx.perlu_npo"
                        type="button"
                        @click="closeRowActionModal(); handleDownloadNotaPoSingle(actionTargetTrx);"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 hover:bg-blue-50 border border-slate-200 hover:border-blue-200 text-slate-800 flex items-center gap-3 text-left transition-colors cursor-pointer"
                    >
                        <div class="h-8 w-8 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center shrink-0">
                            <FileSpreadsheet class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Download Nota PO (Excel)</div>
                            <div class="text-[10.5px] text-slate-500">Format pesanan resmi ke supplier</div>
                        </div>
                    </button>

                    <button
                        v-if="actionTargetTrx.status !== 'Berhasil' && actionTargetTrx.source_type === 'manual' && !isAutoSubmittedPayroll(actionTargetTrx)"
                        type="button"
                        @click="closeRowActionModal(); openEditManualModal(actionTargetTrx);"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-amber-50/70 hover:bg-amber-100 border border-amber-200 text-amber-900 flex items-center gap-3 text-left transition-colors cursor-pointer"
                    >
                        <div class="h-8 w-8 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0">
                            <Edit3 class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Edit Transaksi</div>
                            <div class="text-[10.5px] text-amber-700/80">Ubah nominal, supplier, atau uraian transaksi</div>
                        </div>
                    </button>
                    <div
                        v-else-if="actionTargetTrx.status !== 'Berhasil' && actionTargetTrx.source_type === 'manual' && isAutoSubmittedPayroll(actionTargetTrx)"
                        class="px-3.5 py-2 rounded-xl bg-slate-50 text-[11px] text-slate-500 font-medium"
                    >
                        Pengajuan otomatis Gaji Relawan / Insentif PIC PM tidak dapat diedit secara manual.
                    </div>

                    <button
                        v-if="actionTargetTrx.source_type === 'manual'"
                        type="button"
                        @click="closeRowActionModal(); confirmDelete(actionTargetTrx);"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-rose-50/80 hover:bg-rose-100 border border-rose-200 text-rose-800 flex items-center gap-3 text-left transition-colors cursor-pointer"
                    >
                        <div class="h-8 w-8 rounded-lg bg-rose-600 text-white flex items-center justify-center shrink-0">
                            <Trash2 class="h-4 w-4" />
                        </div>
                        <div>
                            <div class="font-extrabold text-xs">Hapus Transaksi</div>
                            <div class="text-[10.5px] text-rose-700/80">Hapus transaksi manual ini secara permanen</div>
                        </div>
                    </button>
                </div>
            </div>
        </Modal>

        <!-- MODAL DETAIL TRANSAKSI -->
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
                    <div v-if="selectedTrxBatchItems.length <= 1" class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">
                            {{ SIMPLIFIED_CATEGORIES.includes(selectedTrx.kategori) ? 'Uraian Transaksi:' : 'Nama Barang/Bahan:' }}
                        </span>
                        <span class="font-bold text-slate-900">{{ selectedTrx.nama_transaksi }}</span>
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
                        <span class="text-slate-500 font-semibold">Volume & Satuan:</span>
                        <span class="font-bold text-slate-800 inline-flex items-center gap-1.5">
                            <span>{{ selectedTrx.volume || selectedTrx.qty }} {{ selectedTrx.satuan && selectedTrx.satuan !== '-' ? selectedTrx.satuan : 'Kg' }}</span>
                            <span
                                v-if="isManualSatuan(selectedTrx.satuan)"
                                class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-amber-100 text-amber-800 border border-amber-200"
                            >
                                Manual
                            </span>
                        </span>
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
                        <span class="font-bold text-slate-800">{{ selectedTrx.kategori }}</span>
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
                        <span
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10.5px] font-bold border',
                                selectedTrx.status === 'Disetujui'
                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                    : (selectedTrx.status === 'Ditunda'
                                        ? 'bg-amber-50 text-amber-800 border-amber-200'
                                        : (selectedTrx.status === 'Ditolak'
                                            ? 'bg-rose-50 text-rose-800 border-rose-200'
                                            : 'bg-slate-100 text-slate-700 border-slate-300'))
                            ]"
                        >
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
                            {{ isPoWoSource(selectedTrx) ? 'Work Order' : 'Manual' }}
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
                                        <span v-if="!SIMPLIFIED_CATEGORIES.includes(it.kategori) && (it.volume || it.qty)" class="inline-flex items-center gap-1">
                                            <span>{{ it.volume || it.qty }} {{ it.satuan && it.satuan !== '-' ? it.satuan : 'Kg' }}</span>
                                            <span
                                                v-if="isManualSatuan(it.satuan)"
                                                class="px-1 py-0.5 text-[9.5px] font-bold rounded bg-amber-100 text-amber-800 border border-amber-200"
                                            >
                                                Manual
                                            </span>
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

                <!-- Rincian Penerima (Nama, Jabatan/Instansi, Hari Kerja, Nominal) -->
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

                <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    <div v-if="selectedTrx.status !== 'Berhasil'" class="flex items-center gap-2">
                        <button
                            v-if="selectedTrx.status === 'Ditunda'"
                            type="button"
                            @click="quickApproveTrx(selectedTrx)"
                            :disabled="isUpdatingStatus"
                            class="px-3 py-1.5 text-xs font-bold rounded-xl bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white flex items-center gap-1.5 cursor-pointer shadow-2xs transition-colors disabled:opacity-50"
                            title="Setujui transaksi ini agar sah terhitung ke realisasi keuangan"
                        >
                            <Check class="h-3.5 w-3.5" />
                            <span>Setujui Transaksi</span>
                        </button>
                        <button
                            type="button"
                            @click="handleDownloadKuitansiSingleDirect(selectedTrx)"
                            class="px-3 py-1.5 text-xs font-bold rounded-xl bg-emerald-50 text-emerald-800 hover:bg-emerald-100 border border-emerald-200 flex items-center gap-1.5 cursor-pointer shadow-2xs transition-colors"
                            title="Download Kuitansi Transaksi Ini (.pdf)"
                        >
                            <Receipt class="h-3.5 w-3.5 text-emerald-600" />
                            <span>Kuitansi (PDF)</span>
                        </button>
                        <button
                            v-if="selectedTrx.perlu_npo"
                            type="button"
                            @click="handleDownloadNotaPoSingle(selectedTrx)"
                            class="px-3 py-1.5 text-xs font-bold rounded-xl bg-blue-50 text-blue-800 hover:bg-blue-100 border border-blue-200 flex items-center gap-1.5 cursor-pointer shadow-2xs transition-colors"
                            title="Download Laporan Nota PO Format Excel (.xlsx)"
                        >
                            <FileSpreadsheet class="h-3.5 w-3.5 text-blue-600" />
                            <span>Nota PO (Excel)</span>
                        </button>
                    </div>
                    <div v-else></div>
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

        <!-- MODAL KONFIRMASI HAPUS -->
        <Modal :show="showDeleteModal" @close="showDeleteModal = false" max-width="sm">
            <div class="p-5 space-y-4 text-xs text-center">
                <div class="h-12 w-12 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center mx-auto">
                    <Trash2 class="h-6 w-6" />
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Hapus Transaksi?</h3>
                    <p class="text-slate-500 mt-1">
                        Apakah Anda yakin ingin menghapus transaksi
                        <span class="font-bold text-slate-800">"{{ itemToDelete?.nama_transaksi }}"</span>?
                    </p>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-center gap-2 pt-2">
                    <button
                        type="button"
                        @click="showDeleteModal = false"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeDelete"
                        :disabled="isSubmitting"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white rounded-xl cursor-pointer disabled:opacity-50"
                    >
                        {{ isSubmitting ? 'Menghapus...' : 'Ya, Hapus' }}
                    </button>
                </div>
            </div>
        </Modal>

        <!-- MODAL KONFIRMASI HAPUS SEKALIGUS -->
        <Modal :show="showBulkDeleteModal" @close="closeBulkDeleteModal" max-width="md">
            <div class="p-5 sm:p-6 space-y-4 text-xs">
                <div class="flex items-start gap-3">
                    <div class="h-11 w-11 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                        <Trash2 class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-base font-extrabold text-slate-900">
                            Hapus {{ selectedTransactions.length }} Transaksi Terpilih?
                        </h3>
                        <p class="text-slate-500 mt-0.5 leading-relaxed">
                            Seluruh transaksi di bawah ini akan dihapus permanen dari riwayat transaksi keuangan.
                        </p>
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 flex items-center justify-between gap-2">
                    <span class="font-bold text-rose-900">Total Nominal ({{ selectedTransactions.length }} Data)</span>
                    <span class="font-black text-sm text-rose-700">{{ formatRupiah(selectedTotalNominal) }}</span>
                </div>

                <div class="max-h-48 overflow-y-auto rounded-xl border border-slate-200 divide-y divide-slate-100 bg-slate-50/60">
                    <div
                        v-for="trx in selectedTransactions"
                        :key="`bulk-del-${getDeletableManualId(trx)}`"
                        class="px-3 py-2 flex items-center justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <p class="font-bold text-slate-800 truncate">{{ trx.nama_transaksi }}</p>
                            <p class="text-[10.5px] text-slate-500 font-mono">
                                {{ trx.nomor_transaksi || "-" }} • {{ trx.status }}
                            </p>
                        </div>
                        <span class="font-extrabold text-slate-900 whitespace-nowrap shrink-0">
                            {{ formatRupiah(trx.nominal) }}
                        </span>
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="closeBulkDeleteModal"
                        :disabled="isBulkDeleting"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeBulkDelete"
                        :disabled="isBulkDeleting || selectedTransactions.length === 0"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white rounded-xl cursor-pointer disabled:opacity-50"
                    >
                        {{ isBulkDeleting ? "Menghapus..." : `Ya, Hapus ${selectedTransactions.length} Transaksi` }}
                    </button>
                </div>
            </div>
        </Modal>

        <!-- MODAL KONFIRMASI SETUJUI TRANSAKSI -->
        <Modal :show="showConfirmApproveModal" @close="showConfirmApproveModal = false" max-width="sm">
            <div v-if="trxToApprove" class="p-5 space-y-4 text-xs text-center">
                <div class="h-12 w-12 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center mx-auto">
                    <Check class="h-6 w-6" aria-hidden="true" />
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Setujui Transaksi?</h3>
                    <p class="text-slate-600 mt-1 leading-relaxed">
                        Setujui transaksi <span class="font-bold text-slate-900">"{{ trxToApprove.nama_transaksi }}"</span>
                        ({{ formatRupiah(trxToApprove.nominal) }}) agar sah terhitung ke realisasi keuangan?
                    </p>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-center gap-2 pt-2">
                    <button
                        type="button"
                        @click="showConfirmApproveModal = false"
                        class="w-full sm:w-auto h-10 px-4 text-xs font-semibold text-slate-700 hover:bg-slate-100 rounded-xl cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeQuickApproveTrx"
                        :disabled="isUpdatingStatus"
                        class="w-full sm:w-auto h-10 px-4 text-xs font-semibold bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl cursor-pointer disabled:opacity-50"
                    >
                        {{ isUpdatingStatus ? 'Menyetujui...' : 'Ya, Setujui' }}
                    </button>
                </div>
            </div>
        </Modal>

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

        <!-- MODAL INPUT BUKTI TRANSAKSI (TERTUNDA -> BERHASIL) -->
        <Modal :show="showBuktiModal" @close="attemptCloseFormModal" :closeable="false" max-width="2xl">
            <div v-if="buktiTargetTrx" class="p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                    <div>
                        <h3 class="text-sm font-black text-slate-900">
                            Input Bukti Transaksi — {{ buktiTargetTrx.nama_transaksi }}
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            No: <span class="font-mono font-bold text-slate-700">{{ buktiTargetTrx.nomor_transaksi }}</span>
                            • Kategori: <span class="font-bold text-slate-700">{{ buktiTargetTrx.kategori }}</span>
                            • {{ formatRupiah(buktiTargetTrx.nominal) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="attemptCloseFormModal"
                        class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <BuktiTransaksiUploader
                    v-model="buktiModalFiles"
                    :kategori="buktiTargetTrx.kategori || 'Bahan Baku'"
                    :perlu-npo="Boolean(buktiTargetTrx.perlu_npo)"
                    :disabled="isUploadingBukti"
                />

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        @click="attemptCloseFormModal"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold rounded-xl text-slate-600 hover:bg-slate-100 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="submitBuktiModal"
                        :disabled="isUploadingBukti || !isBuktiModalComplete"
                        class="w-full sm:w-auto px-5 py-2 text-xs font-black rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {{ isUploadingBukti ? 'Menyimpan Bukti...' : 'Simpan Bukti' }}
                    </button>
                </div>
            </div>
        </Modal>

        <!-- MODAL KONFIRMASI SIMPAN BUKTI -->
        <Modal :show="showConfirmBuktiModal" @close="showConfirmBuktiModal = false" max-width="md">
            <div v-if="buktiTargetTrx" class="p-5 sm:p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-black text-slate-900">Konfirmasi Simpan Bukti</h3>
                        <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                            Apakah Anda yakin ingin menyimpan bukti transaksi ini dan menyelesaikan transaksi
                            <span class="font-bold text-slate-800">{{ buktiTargetTrx.nama_transaksi }}</span>
                            ({{ formatRupiah(buktiTargetTrx.nominal) }}) menjadi <span class="font-bold text-emerald-700">Berhasil</span>?
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="showConfirmBuktiModal = false"
                        class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 cursor-pointer shrink-0"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showConfirmBuktiModal = false"
                        :disabled="isUploadingBukti"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold rounded-xl text-slate-600 hover:bg-slate-100 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeSubmitBuktiModal"
                        :disabled="isUploadingBukti"
                        class="w-full sm:w-auto px-5 py-2 text-xs font-black rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs cursor-pointer disabled:opacity-50"
                    >
                        {{ isUploadingBukti ? 'Menyimpan...' : 'Ya, Simpan Bukti' }}
                    </button>
                </div>
            </div>
        </Modal>

        <!-- MODAL PERINGATAN DATA BELUM DISIMPAN -->
        <Modal :show="showDiscardModal" @close="cancelDiscardFormModal" max-width="sm">
            <div class="p-5 sm:p-6 space-y-4">
                <div>
                    <h3 class="text-sm font-black text-slate-900">Perubahan Belum Disimpan</h3>
                    <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                        Data yang sudah Anda isi akan hilang jika keluar sekarang. Yakin ingin membatalkan dan menutup form?
                    </p>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        @click="cancelDiscardFormModal"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold rounded-xl text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                        Lanjut Mengisi
                    </button>
                    <button
                        type="button"
                        @click="confirmDiscardFormModal"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-black rounded-xl bg-rose-600 hover:bg-rose-700 text-white cursor-pointer"
                    >
                        Ya, Keluar
                    </button>
                </div>
            </div>
        </Modal>

        <!-- MODAL KUITANSI RESMI TRANSAKSI (PDF & CETAK) -->
        <TransaksiReceiptModal
            :show="showReceiptModal"
            :item="selectedReceiptTrx"
            :all-rows="filteredTransactions"
            :unit-sppg="props.unitSppg"
            :pejabat-sppg="props.pejabatSppg"
            :suppliers="props.suppliers"
            @close="showReceiptModal = false"
        />

        <!-- DROPDOWN PER-BARIS NOTA PO (EXCEL / PDF) -->
        <Teleport to="body">
            <div v-if="notaPoRowDropdown.open" class="fixed inset-0 z-50" @click="closeNotaPoRowDropdown">
                <div
                    class="fixed w-44 rounded-xl bg-white border border-slate-200 shadow-lg py-1.5 z-50"
                    :style="{ top: `${notaPoRowDropdown.top}px`, left: `${notaPoRowDropdown.left}px` }"
                    @click.stop
                >
                    <button
                        type="button"
                        @click="handleDownloadNotaPoSingle(notaPoRowDropdown.trx)"
                        class="w-full px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700 flex items-center gap-2 transition-colors cursor-pointer"
                    >
                        <FileSpreadsheet class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                        <span>Export Excel (.xlsx)</span>
                    </button>
                    <button
                        type="button"
                        @click="handleDownloadNotaPoPdfSingle(notaPoRowDropdown.trx)"
                        class="w-full px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700 flex items-center gap-2 transition-colors cursor-pointer"
                    >
                        <FileText class="h-3.5 w-3.5 text-rose-600 shrink-0" />
                        <span>Export PDF (.pdf)</span>
                    </button>
                </div>
            </div>
        </Teleport>
    </div>
</template>
