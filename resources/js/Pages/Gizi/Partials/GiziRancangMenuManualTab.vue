<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from "vue";
import { Head, router, Link, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import Badge from "@/Components/ui/Badge.vue";
import Button from "@/Components/ui/Button.vue";
import Modal from "@/Components/Modal.vue";
import {
    FileSpreadsheet,
    Calendar,
    ShieldAlert,
    AlertTriangle,
    AlertCircle,
    CheckCircle2,
    Check,
    Clock,
    Users,
    UserCheck,
    UserX,
    Edit3,
    RotateCcw,
    Plus,
    Trash2,
    Save,
    ArrowRight,
    FileText,
    School,
    X,
    ChevronLeft,
    ChevronRight,
    ChevronDown,
    ChefHat,
    Eye,
    Lightbulb,
    Lock,
    ClipboardPaste,
    Package,
    HeartPulse,
    FlaskConical,
    UtensilsCrossed,
    ShieldCheck,
    Layers,
    Info,
    PlusCircle,
    Search,
    ClipboardList,
    Utensils,
} from "lucide-vue-next";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import {
    ALERGI_OPTIONS,
    checkTextMatchesAllergen,
    getSubKategoriByKategori,
    getJenisPorsiBySubKategori,
    sortRincianByKategori,
    getDefaultBatasMakan,
    getRincianBatasMakanList,
} from "@/Services/penerimaManfaatConfig";
import WorkOrderManualEditModal from "@/Pages/WorkOrder/Partials/WorkOrderManualEditModal.vue";
import GiziPasteModal from "@/Components/GiziPasteModal.vue";
import { useToast } from "@/Services/toast";
import {
    handleNutritionPasteEvent,
    quickPasteNutritionFromClipboard,
    applyNutritionValues,
} from "@/Services/giziPasteHelper";



const props = defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    workOrdersList: {
        type: Array,
        default: () => [],
    },
    activeTab: {
        type: String,
        default: "perencanaan",
    },
    editWorkOrder: {
        type: Object,
        default: null,
    },
    activeWorkOrder: {
        type: Object,
        default: null,
    },
    returnTo: {
        type: String,
        default: null,
    },
    returnTanggal: {
        type: String,
        default: null,
    },
    tkpiList: {
        type: Array,
        default: () => [],
    },
    tkpiDatasets: {
        type: Object,
        default: () => ({}),
    },
    resepsList: {
        type: Array,
        default: () => [],
    },
    periodes: {
        type: Array,
        default: () => [],
    },
});


const currentManualPage = usePage();

function getManualQueryParam(name) {
    try {
        const searchStr =
            typeof window !== "undefined"
                ? window.location.search
                : (currentManualPage?.url || "").split("?")[1] || "";
        return new URLSearchParams(searchStr).get(name) || "";
    } catch {
        return "";
    }
}

const isFromLaporanHarian = computed(() => {
    void currentManualPage?.url;
    return (
        props.returnTo === "laporan-harian" ||
        getManualQueryParam("from") === "laporan-harian"
    );
});

const returnTanggalParam = computed(() => {
    void currentManualPage?.url;
    return props.returnTanggal || getManualQueryParam("return_tanggal") || "";
});

function getTargetManualReturnTanggal() {
    const t = String(
        tanggalRencana.value ||
            currentWo.value?.tanggal_distribusi ||
            props.editWorkOrder?.tanggal_distribusi ||
            returnTanggalParam.value ||
            "",
    ).substring(0, 10);
    return t || undefined;
}

function getManualBackDestinationUrl() {
    if (isFromLaporanHarian.value) {
        const tanggal = getTargetManualReturnTanggal();
        return route(
            "laporan.harian-lintas-sektor",
            tanggal ? { tanggal } : {},
        );
    }
    return null;
}

function handleKembaliKeLaporanHarianManual() {
    const dest = getManualBackDestinationUrl();
    if (!dest) return;
    if (isFormDirty.value) {
        pendingNavigation.value = { url: dest, method: "get" };
        showLeaveConfirmModal.value = true;
    } else {
        isNavigationConfirmed.value = true;
        router.visit(dest);
    }
}

const currentTab = ref(props.activeTab || "perencanaan");

// ─── STATE WORK ORDER PICKER (DAFTAR WO METODE MANUAL) ───────────────────────
const currentWo = ref(props.activeWorkOrder || props.editWorkOrder || null);
const hasActiveManualWo = computed(() => !!currentWo.value);

function cleanInitialMenuName(namaMenu, nomorWo) {
    if (!namaMenu) return "";
    const trimmed = String(namaMenu).trim();
    if (nomorWo && trimmed.toLowerCase() === String(nomorWo).trim().toLowerCase()) {
        return "";
    }
    if (/^WO-[A-Z0-9-]+$/i.test(trimmed)) {
        return "";
    }
    return trimmed;
}

function getDisplayMenuTitle(wo) {
    if (!wo) return "Perencanaan Menu";
    const cleaned = cleanInitialMenuName(wo.nama_menu, wo.nomor_wo);
    return cleaned || "Belum Ditentukan (Perlu Dirancang)";
}

function getInitialPeriodDateFilter(periodesList) {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    const today = `${y}-${m}-${d}`;

    let list = Array.isArray(periodesList) && periodesList.length > 0 ? periodesList : [];
    if (list.length === 0) {
        try {
            const pagePeriodes = usePage()?.props?.periodes;
            if (Array.isArray(pagePeriodes) && pagePeriodes.length > 0) {
                list = pagePeriodes;
            }
        } catch {
            // ignore
        }
    }

    const activePeriode = list.find((p) => {
        if (!p || !p.tanggal_mulai || !p.tanggal_selesai) return false;
        const s = String(p.tanggal_mulai).substring(0, 10);
        const e = String(p.tanggal_selesai).substring(0, 10);
        return today >= s && today <= e;
    });

    if (activePeriode) {
        return {
            mode: "periode",
            periodeId: String(activePeriode.id),
            startDate: String(activePeriode.tanggal_mulai).substring(0, 10),
            endDate: String(activePeriode.tanggal_selesai).substring(0, 10),
            isAllTime: false,
        };
    }

    return {
        mode: "hari_ini",
        periodeId: "all",
        startDate: today,
        endDate: today,
        isAllTime: false,
    };
}

const initFilter = getInitialPeriodDateFilter(props.periodes);
const woPickerSearch = ref("");
const woPickerStartDate = ref(initFilter.startDate);
const woPickerEndDate = ref(initFilter.endDate);
const woPickerMode = ref(initFilter.mode);
const woPickerPeriodeId = ref(initFilter.periodeId);
const isWoPickerAllTime = ref(false);

watch(
    () => props.periodes,
    (newList) => {
        if (newList && newList.length > 0) {
            const recheck = getInitialPeriodDateFilter(newList);
            if (recheck.mode === "periode" && woPickerMode.value === "hari_ini") {
                woPickerMode.value = recheck.mode;
                woPickerPeriodeId.value = recheck.periodeId;
                woPickerStartDate.value = recheck.startDate;
                woPickerEndDate.value = recheck.endDate;
            }
        }
    },
    { immediate: true }
);

const manualWorkOrdersList = computed(() => {
    return (props.workOrdersList || []).filter((w) => {
        return w && w.metode_wo === "manual";
    });
});

const filteredManualWorkOrders = computed(() => {
    let list = manualWorkOrdersList.value;
    if (woPickerSearch.value.trim()) {
        const q = woPickerSearch.value.toLowerCase().trim();
        list = list.filter((w) => {
            return (
                (w.nomor_wo && w.nomor_wo.toLowerCase().includes(q)) ||
                (w.nama_menu && w.nama_menu.toLowerCase().includes(q)) ||
                (w.tanggal_distribusi && String(w.tanggal_distribusi).toLowerCase().includes(q))
            );
        });
    }

    if (!isWoPickerAllTime.value) {
        if (woPickerStartDate.value) {
            list = list.filter((w) => String(w.tanggal_distribusi || "").substring(0, 10) >= woPickerStartDate.value);
        }
        if (woPickerEndDate.value) {
            list = list.filter((w) => String(w.tanggal_distribusi || "").substring(0, 10) <= woPickerEndDate.value);
        }
    }

    return list;
});

function selectWorkOrderForManual(wo) {
    if (wo.metode_wo === "sistem") {
        router.visit(route("gizi.rancang-menu-otomatis", { id: wo.uuid || wo.id }));
        return;
    }
    syncActiveWo(wo);
}

function handleGantiWorkOrder() {
    currentWo.value = null;
    updateUrlId(null);
}

// ─── STATE PERENCANAAN PRODUKSI (STEP 1) ────────────────────────────────────
const isEditMode = ref(false);
const editingWoId = ref(null);
const editingWoUuid = ref(null);
const isMetodeWoSelected = ref(true); // Wajib diklik terlebih dahulu oleh user agar dinyatakan terisi
const metodeWo = ref("manual"); // 'sistem' | 'manual'

function pilihMetodeWo(mode) {
    if (isEditMode.value) return;
    metodeWo.value = mode;
    isMetodeWoSelected.value = true;
    activeManualTab.value = "perencanaan";
    clearError("metodeWo");
}

// Tab Khusus Mode Manual: 'perencanaan' | 'formula'
const activeManualTab = ref(
    typeof window !== "undefined" &&
        new URLSearchParams(window.location.search).get("tab") === "formula"
        ? "formula"
        : "perencanaan",
);

// State Kandungan Gizi (AKG) Mode Manual
const akgPk = ref({
    energi: 0,
    protein: 0,
    lemak: 0,
    karbohidrat: 0,
    serat: 0,
});
const akgPb = ref({
    energi: 0,
    protein: 0,
    lemak: 0,
    karbohidrat: 0,
    serat: 0,
});
const akgAlergi = ref({});
const catatanResep = ref("");
const activeTabGiziFormula = ref("normal"); // 'normal' | 'alergi'
const selectedAlergiFormulaTab = ref("");

const isSubmitting = ref(false);

function triggerSubmitSuccess(msg) {
    toast.success(msg);
}

function triggerSubmitError(msg, shouldScroll = false) {
    toast.error(msg);
    if (shouldScroll) {
        scrollToFirstError();
    }
}

// Map seluruh Work Order yang sudah ada per tanggal (termasuk status Draft).
// Aturan mutlak: 1 tanggal HANYA boleh ada 1 Work Order.
const existingWoDatesMap = computed(() => {
    const map = {};
    const currentWoId = editingWoId.value;
    const currentWoUuid = editingWoUuid.value;

    (props.workOrdersList || []).forEach((w) => {
        if (!w || !w.tanggal_distribusi) return;
        const tgl =
            typeof w.tanggal_distribusi === "string"
                ? w.tanggal_distribusi.substring(0, 10)
                : new Date(w.tanggal_distribusi).toISOString().substring(0, 10);

        if (
            (currentWoId && w.id === currentWoId) ||
            (currentWoUuid && w.uuid === currentWoUuid)
        )
            return;

        map[tgl] = {
            id: w.id,
            nomor_wo: w.nomor_wo,
            nama_menu: w.nama_menu || "Menu MBG",
            status: w.status || "Draft",
            tanggal: tgl,
        };
    });
    return map;
});

function isDateTaken(dateStr) {
    if (!dateStr) return false;
    return !!existingWoDatesMap.value[dateStr];
}

function getTakenWoInfo(dateStr) {
    if (!dateStr) return null;
    return existingWoDatesMap.value[dateStr] || null;
}

function getInitialAvailableDate() {
    const today = new Date();
    for (let offset = 0; offset <= 60; offset++) {
        const target = new Date();
        target.setDate(today.getDate() + offset);
        const y = target.getFullYear();
        const m = String(target.getMonth() + 1).padStart(2, "0");
        const d = String(target.getDate()).padStart(2, "0");
        const dateStr = `${y}-${m}-${d}`;
        if (!isDateTaken(dateStr)) {
            return dateStr;
        }
    }
    return today.toISOString().split("T")[0];
}

const tanggalRencana = ref(getInitialAvailableDate());
const currentDateConflict = computed(() =>
    getTakenWoInfo(tanggalRencana.value),
);

const todayStr = computed(() => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
});

const tomorrowStr = computed(() => {
    const tom = new Date();
    tom.setDate(tom.getDate() + 1);
    const y = tom.getFullYear();
    const m = String(tom.getMonth() + 1).padStart(2, "0");
    const d = String(tom.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
});

const isTodayTaken = computed(() => isDateTaken(todayStr.value));
const isTomorrowTaken = computed(() => isDateTaken(tomorrowStr.value));

// Popover Kalender Picker Interaktif dengan Indikator WO
const showDatePickerPopover = ref(false);
const datePickerContainerRef = ref(null);
const pickerCalendarYear = ref(new Date().getFullYear());
const pickerCalendarMonth = ref(new Date().getMonth());

const NAMA_BULAN_PICKER = [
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

const pickerMonthLabel = computed(() => {
    return `${NAMA_BULAN_PICKER[pickerCalendarMonth.value]} ${pickerCalendarYear.value}`;
});

function syncPickerMonthWithSelected() {
    if (tanggalRencana.value) {
        const parts = tanggalRencana.value.split("-").map(Number);
        if (parts[0] && parts[1]) {
            pickerCalendarYear.value = parts[0];
            pickerCalendarMonth.value = parts[1] - 1;
        }
    }
}

function toggleDatePickerPopover() {
    showDatePickerPopover.value = !showDatePickerPopover.value;
    if (showDatePickerPopover.value) {
        syncPickerMonthWithSelected();
    }
}

function prevPickerMonth() {
    if (pickerCalendarMonth.value === 0) {
        pickerCalendarMonth.value = 11;
        pickerCalendarYear.value -= 1;
    } else {
        pickerCalendarMonth.value -= 1;
    }
}

function nextPickerMonth() {
    if (pickerCalendarMonth.value === 11) {
        pickerCalendarMonth.value = 0;
        pickerCalendarYear.value += 1;
    } else {
        pickerCalendarMonth.value += 1;
    }
}

const pickerCalendarDays = computed(() => {
    const year = pickerCalendarYear.value;
    const month = pickerCalendarMonth.value;

    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);

    let startDayOfWeek = firstDay.getDay() - 1;
    if (startDayOfWeek === -1) startDayOfWeek = 6;

    const days = [];
    const today = todayStr.value;

    // Previous month padding
    const prevMonthLastDay = new Date(year, month, 0).getDate();
    for (let i = startDayOfWeek - 1; i >= 0; i--) {
        const dayNum = prevMonthLastDay - i;
        const prevDate = new Date(year, month - 1, dayNum);
        const y = prevDate.getFullYear();
        const m = String(prevDate.getMonth() + 1).padStart(2, "0");
        const d = String(dayNum).padStart(2, "0");
        const dateStr = `${y}-${m}-${d}`;
        const taken = getTakenWoInfo(dateStr);

        days.push({
            dateStr,
            dayNumber: dayNum,
            isCurrentMonth: false,
            isToday: dateStr === today,
            isSelected: dateStr === tanggalRencana.value,
            isTaken: !!taken,
            takenInfo: taken,
        });
    }

    // Current month days
    const totalDays = lastDay.getDate();
    for (let dayNum = 1; dayNum <= totalDays; dayNum++) {
        const y = year;
        const m = String(month + 1).padStart(2, "0");
        const d = String(dayNum).padStart(2, "0");
        const dateStr = `${y}-${m}-${d}`;
        const taken = getTakenWoInfo(dateStr);

        days.push({
            dateStr,
            dayNumber: dayNum,
            isCurrentMonth: true,
            isToday: dateStr === today,
            isSelected: dateStr === tanggalRencana.value,
            isTaken: !!taken,
            takenInfo: taken,
        });
    }

    // Next month padding to complete grid
    const remaining = (7 - (days.length % 7)) % 7;
    for (let i = 1; i <= remaining; i++) {
        const nextDate = new Date(year, month + 1, i);
        const y = nextDate.getFullYear();
        const m = String(nextDate.getMonth() + 1).padStart(2, "0");
        const d = String(i).padStart(2, "0");
        const dateStr = `${y}-${m}-${d}`;
        const taken = getTakenWoInfo(dateStr);

        days.push({
            dateStr,
            dayNumber: i,
            isCurrentMonth: false,
            isToday: dateStr === today,
            isSelected: dateStr === tanggalRencana.value,
            isTaken: !!taken,
            takenInfo: taken,
        });
    }

    return days;
});

function handleSelectPickerDate(day) {
    if (day.isTaken) {
        triggerSubmitError(
            `Tanggal ${formatTanggalIndo(day.dateStr)} sudah memiliki Work Order: "${day.takenInfo.nama_menu}" (${day.takenInfo.nomor_wo} • Status: ${day.takenInfo.status}). 1 tanggal hanya diperbolehkan 1 Work Order.`,
        );
        return;
    }
    tanggalRencana.value = day.dateStr;
    clearError("tanggalRencana");
    showDatePickerPopover.value = false;
}

function onNativeDateChange() {
    clearError("tanggalRencana");
    if (isDateTaken(tanggalRencana.value)) {
        const info = getTakenWoInfo(tanggalRencana.value);
        validationErrors.value.tanggalRencana = `Tanggal ${formatTanggalIndo(tanggalRencana.value)} sudah memiliki Work Order ("${info.nama_menu}"). 1 tanggal hanya boleh 1 Work Order.`;
    }
}

const woNo = computed(() => {
    return (
        "WO-MBG-" +
        (tanggalRencana.value
            ? tanggalRencana.value.replace(/-/g, "")
            : new Date().toISOString().slice(0, 10).replace(/-/g, ""))
    );
});

// Default kosong semua, tapi wajib diisi sebelum lanjut
const namaMenuAktif = ref("");
const activeMenuKey = ref("menu_1");
const menuVariants = ref([
    {
        menu_key: "menu_1",
        label: "Menu 1",
        nama_menu: "",
        sub_menu_keys: ["sub_menu_1", "sub_menu_2", "sub_menu_3", "sub_menu_4", "sub_menu_5"],
        sub_menu_kategori: {
            sub_menu_1: "Karbohidrat",
            sub_menu_2: "Protein Hewani",
            sub_menu_3: "Protein Nabati",
            sub_menu_4: "Serat",
            sub_menu_5: "Buah",
        },
        sub_menus: {
            sub_menu_1: "",
            sub_menu_2: "",
            sub_menu_3: "",
            sub_menu_4: "",
            sub_menu_5: "",
        },
        sub_menu_alergi: {},
        akg_pk: { energi: "", protein: "", lemak: "", karbohidrat: "", serat: "" },
        akg_pb: { energi: "", protein: "", lemak: "", karbohidrat: "", serat: "" },
        akg_alergi: {},
    },
]);

function syncActiveMenuToVariant() {
    const idx = menuVariants.value.findIndex((m) => m.menu_key === activeMenuKey.value);
    if (idx === -1) return;
    menuVariants.value[idx] = {
        ...menuVariants.value[idx],
        nama_menu: namaMenuAktif.value || "",
        sub_menu_keys: [...subMenuKeys.value],
        sub_menu_kategori: { ...subMenuKategori.value },
        sub_menus: { ...subMenuKomponen.value },
        sub_menu_alergi: JSON.parse(JSON.stringify(subMenuAlergi.value || {})),
        akg_pk: { ...akgPk.value },
        akg_pb: { ...akgPb.value },
        akg_alergi: JSON.parse(JSON.stringify(akgAlergi.value || {})),
    };
}

function loadVariantIntoActiveState(variant) {
    if (!variant) return;
    activeMenuKey.value = variant.menu_key || "menu_1";
    namaMenuAktif.value = variant.nama_menu || "";
    const keys =
        Array.isArray(variant.sub_menu_keys) && variant.sub_menu_keys.length > 0
            ? [...variant.sub_menu_keys]
            : ["sub_menu_1", "sub_menu_2", "sub_menu_3", "sub_menu_4", "sub_menu_5"];
    subMenuKeys.value = keys;
    subMenuKategori.value = { ...(variant.sub_menu_kategori || {}) };
    subMenuKomponen.value = { ...(variant.sub_menus || {}) };
    const sa = JSON.parse(JSON.stringify(variant.sub_menu_alergi || {}));
    keys.forEach((k) => {
        if (!Array.isArray(sa[k])) sa[k] = [];
    });
    subMenuAlergi.value = sa;
    akgPk.value = {
        energi: "",
        protein: "",
        lemak: "",
        karbohidrat: "",
        serat: "",
        ...(variant.akg_pk || {}),
    };
    akgPb.value = {
        energi: "",
        protein: "",
        lemak: "",
        karbohidrat: "",
        serat: "",
        ...(variant.akg_pb || {}),
    };
    akgAlergi.value = JSON.parse(JSON.stringify(variant.akg_alergi || {}));
}

function switchActiveMenu(targetKey) {
    if (!targetKey || targetKey === activeMenuKey.value) return;
    syncActiveMenuToVariant();
    const target = menuVariants.value.find((m) => m.menu_key === targetKey);
    if (target) loadVariantIntoActiveState(target);
}

function addMenuVariant() {
    syncActiveMenuToVariant();
    const nextNum = menuVariants.value.length + 1;
    let candidateKey = `menu_${nextNum}`;
    let counter = nextNum;
    while (menuVariants.value.some((m) => m.menu_key === candidateKey)) {
        counter++;
        candidateKey = `menu_${counter}`;
    }
    const newVariant = {
        menu_key: candidateKey,
        label: `Menu ${menuVariants.value.length + 1}`,
        nama_menu: "",
        sub_menu_keys: ["sub_menu_1", "sub_menu_2", "sub_menu_3", "sub_menu_4", "sub_menu_5"],
        sub_menu_kategori: {
            sub_menu_1: "Karbohidrat",
            sub_menu_2: "Protein Hewani",
            sub_menu_3: "Protein Nabati",
            sub_menu_4: "Serat",
            sub_menu_5: "Buah",
        },
        sub_menus: {
            sub_menu_1: "",
            sub_menu_2: "",
            sub_menu_3: "",
            sub_menu_4: "",
            sub_menu_5: "",
        },
        sub_menu_alergi: {},
        akg_pk: { energi: "", protein: "", lemak: "", karbohidrat: "", serat: "" },
        akg_pb: { energi: "", protein: "", lemak: "", karbohidrat: "", serat: "" },
        akg_alergi: {},
    };
    menuVariants.value.push(newVariant);
    loadVariantIntoActiveState(newVariant);
}

function removeMenuVariant(targetKey) {
    if (menuVariants.value.length <= 1 || targetKey === "menu_1") return;
    syncActiveMenuToVariant();
    const idx = menuVariants.value.findIndex((m) => m.menu_key === targetKey);
    if (idx === -1) return;
    menuVariants.value.splice(idx, 1);
    menuVariants.value.forEach((m, i) => {
        m.label = `Menu ${i + 1}`;
    });
    (woKelompokList.value || []).forEach((k) => {
        if ((k.menu_key || "menu_1") === targetKey) k.menu_key = "menu_1";
    });
    if (activeMenuKey.value === targetKey) {
        loadVariantIntoActiveState(menuVariants.value[0]);
    }
}

function getMenuPortionSummary(menuKey) {
    const key = menuKey || "menu_1";
    let pk = 0;
    let pb = 0;
    const matchedIds = new Set();

    (woKelompokList.value || []).forEach((k) => {
        if (k.status_menerima === false) return;
        if (Array.isArray(k.rincian) && k.rincian.length > 0) {
            let kMatched = false;
            k.rincian.forEach((r) => {
                if (r.is_menerima === false) return;
                if ((r.menu_key || k.menu_key || "menu_1") !== key) return;
                kMatched = true;
                const jml =
                    (Number(r.jumlah_laki_laki) || 0) + (Number(r.jumlah_perempuan) || 0) ||
                    Number(r.total) ||
                    0;
                if (r.jenis_porsi === "Porsi Kecil") pk += jml;
                else pb += jml;
            });
            if (kMatched) matchedIds.add(k.id);
        } else if ((k.menu_key || "menu_1") === key) {
            pk += Number(k.total_porsi_kecil) || 0;
            pb += Number(k.total_porsi_besar) || 0;
            matchedIds.add(k.id);
        }
    });
    return { menu_key: key, kelompok_count: matchedIds.size, total_pk: pk, total_pb: pb, total_pm: pk + pb };
}

function syncKelompokMenuKeyFromRincian(k) {
    if (!k || !Array.isArray(k.rincian) || k.rincian.length === 0) return;
    const active = k.rincian.find((r) => r.is_menerima !== false) || k.rincian[0];
    if (active && active.menu_key) k.menu_key = active.menu_key;
}

function assignKelompokByFilterToMenu(filterType, targetMenuKey) {
    const key = targetMenuKey || "menu_1";
    (woKelompokList.value || []).forEach((k) => {
        const kat = (k.kategori || "").toLowerCase();
        const shouldAssign =
            filterType === "all" ||
            (filterType === "sekolah" && kat !== "posyandu") ||
            (filterType === "posyandu" && kat === "posyandu");
        if (shouldAssign) {
            k.menu_key = key;
            if (Array.isArray(k.rincian)) {
                k.rincian.forEach((r) => {
                    r.menu_key = key;
                });
            }
        }
    });
}

function buildMultiMenuPayloadData() {
    syncActiveMenuToVariant();
    const menusArr = menuVariants.value.map((m, idx) => {
        const key = m.menu_key || `menu_${idx + 1}`;
        const smKeys = m.sub_menu_keys || ["sub_menu_1", "sub_menu_2", "sub_menu_3", "sub_menu_4", "sub_menu_5"];
        const smArr = smKeys.map((k) => ((m.sub_menus || {})[k] || "").trim());
        const summary = getMenuPortionSummary(key);
        return {
            menu_key: key,
            label: m.label || `Menu ${idx + 1}`,
            nama_menu: (m.nama_menu || "").trim() || `Menu ${idx + 1}`,
            sub_menus: smArr,
            sub_menu_kategori: m.sub_menu_kategori || {},
            sub_menu_alergi: m.sub_menu_alergi || {},
            total_pk: summary.total_pk,
            total_pb: summary.total_pb,
            total_pm: summary.total_pm,
            kelompok_count: summary.kelompok_count,
            akg_pk: m.akg_pk || akgPk.value,
            akg_pb: m.akg_pb || akgPb.value,
            akg_alergi: m.akg_alergi || filteredAkgAlergiPayload.value,
        };
    });
    const combinedNama =
        menusArr.length > 1
            ? menusArr.map((m, idx) => `${m.label || `Menu ${idx + 1}`}: ${m.nama_menu}`).join(" | ")
            : namaMenuAktif.value.trim();
    return { menus: menusArr, nama_menu: combinedNama };
}
const subMenuKeys = ref([
    "sub_menu_1",
    "sub_menu_2",
    "sub_menu_3",
    "sub_menu_4",
    "sub_menu_5",
]);
const subMenuKomponen = ref({
    sub_menu_1: "",
    sub_menu_2: "",
    sub_menu_3: "",
    sub_menu_4: "",
    sub_menu_5: "",
});

const KATEGORI_SUB_MENU_OPTIONS = [
    "Karbohidrat",
    "Protein Hewani",
    "Protein Nabati",
    "Serat",
    "Buah",
    "Susu",
    "Lainnya",
];

const DEFAULT_KATEGORI_SEQUENCE = [
    "Karbohidrat",
    "Protein Hewani",
    "Protein Nabati",
    "Serat",
    "Buah",
    "Susu",
];

const subMenuKategori = ref({
    sub_menu_1: "Karbohidrat",
    sub_menu_2: "Protein Hewani",
    sub_menu_3: "Protein Nabati",
    sub_menu_4: "Serat",
    sub_menu_5: "Buah",
});

// Opsi Menu Pengganti Alergi per masing-masing Sub Menu (Opsional & Dinamis)
const subMenuAlergi = ref({
    sub_menu_1: [],
    sub_menu_2: [],
    sub_menu_3: [],
    sub_menu_4: [],
    sub_menu_5: [],
});

function getSubMenuDefaultPlaceholder(index, kategori) {
    const kat =
        kategori ||
        subMenuKategori.value[`sub_menu_${index + 1}`] ||
        DEFAULT_KATEGORI_SEQUENCE[index];
    switch (kat) {
        case "Karbohidrat":
            return "Contoh: Nasi Putih / Nasi Kuning / Kentang";
        case "Protein Hewani":
            return "Contoh: Ayam Goreng / Daging Sapi / Ikan";
        case "Protein Nabati":
            return "Contoh: Tempe Goreng / Tahu Bacem";
        case "Serat":
        case "Sayur":
            return "Contoh: Sayur Sop / Sayur Bening Bayam / Capcay";
        case "Buah":
            return "Contoh: Buah Pisang / Jeruk / Semangka";
        case "Susu (Bila ada)":
        case "Susu":
            return "Contoh: Susu UHT / Susu Pasteurisasi";
        default:
            return `Nama Sub Menu ${index + 1}`;
    }
}

function addSubMenu() {
    const nextIdx = subMenuKeys.value.length + 1;
    const newKey = `sub_menu_${nextIdx}`;
    subMenuKeys.value.push(newKey);
    subMenuKomponen.value[newKey] = "";
    subMenuKategori.value[newKey] =
        DEFAULT_KATEGORI_SEQUENCE[nextIdx - 1] || "Lainnya";
    if (!subMenuAlergi.value[newKey]) {
        subMenuAlergi.value[newKey] = [];
    }
}

function removeSubMenu(index) {
    if (subMenuKeys.value.length <= 5) return;

    const values = subMenuKeys.value.map((k) => subMenuKomponen.value[k] || "");
    const categories = subMenuKeys.value.map(
        (k, idx) =>
            subMenuKategori.value[k] ||
            DEFAULT_KATEGORI_SEQUENCE[idx] ||
            "Lainnya",
    );
    const allergies = subMenuKeys.value.map(
        (k) => subMenuAlergi.value[k] || [],
    );

    values.splice(index, 1);
    categories.splice(index, 1);
    allergies.splice(index, 1);

    const newKeys = [];
    const newKomponen = {};
    const newKategori = {};
    const newAlergi = {};

    values.forEach((v, idx) => {
        const k = `sub_menu_${idx + 1}`;
        newKeys.push(k);
        newKomponen[k] = v;
        newKategori[k] = categories[idx] || "Lainnya";
        newAlergi[k] = allergies[idx] || [];
    });

    Object.keys(validationErrors.value).forEach((k) => {
        if (k.startsWith("sub_menu_") || k.startsWith("alergi_sub_menu_")) {
            delete validationErrors.value[k];
        }
    });

    subMenuKeys.value = newKeys;
    subMenuKomponen.value = newKomponen;
    subMenuKategori.value = newKategori;
    subMenuAlergi.value = newAlergi;
}

const toast = useToast();
// State & Method Tempel (Paste) List Sub Menu
const showModalPasteSubMenu = ref(false);
const pasteModalInputText = ref("");

function triggerPasteToast(msg) {
    toast.success(msg);
}

function parsePastedSubMenuText(text) {
    if (!text || typeof text !== "string") return [];

    let rawItems = [];
    if (text.includes("\n") || text.includes("\r")) {
        const lines = text.split(/\r?\n/);
        lines.forEach((line) => {
            if (line.includes("\t")) {
                line.split("\t").forEach((cell) => rawItems.push(cell));
            } else {
                rawItems.push(line);
            }
        });
    } else if (text.includes("\t")) {
        rawItems = text.split("\t");
    } else {
        rawItems = [text];
    }

    return rawItems
        .map((item) => {
            let str = item.trim();
            // Bersihkan format numbering dan bullet
            str = str
                .replace(/^([0-9]+[\.\)\-]\s*|[\-\*\u2022\u2013\u2014]\s*)/, "")
                .trim();
            return str;
        })
        .filter((item) => item.length > 0);
}

function applySubMenuItems(items, startIdx = 0) {
    if (!items || items.length === 0) return 0;

    let appliedCount = 0;
    items.forEach((val, i) => {
        const targetIdx = startIdx + i;
        while (targetIdx >= subMenuKeys.value.length) {
            addSubMenu();
        }
        const key = subMenuKeys.value[targetIdx];
        if (key) {
            subMenuKomponen.value[key] = val;
            clearError(key);
            appliedCount++;
        }
    });

    triggerPasteToast(`Berhasil menempel ${appliedCount} Sub Menu!`);
    return appliedCount;
}

function handlePasteSubMenu(event, startIdx) {
    const clipboardData = event.clipboardData || window.clipboardData;
    if (!clipboardData) return;

    const pastedText = clipboardData.getData("text");
    if (!pastedText) return;

    const parsedItems = parsePastedSubMenuText(pastedText);

    // Jika lebih dari 1 item, intercept paste default browser dan isi berurutan
    if (parsedItems.length > 1) {
        event.preventDefault();
        applySubMenuItems(parsedItems, startIdx);
    }
}

async function handleQuickPasteButtonClick() {
    try {
        if (navigator.clipboard && navigator.clipboard.readText) {
            const clipText = await navigator.clipboard.readText();
            if (clipText && clipText.trim()) {
                const items = parsePastedSubMenuText(clipText);
                if (items.length > 1) {
                    applySubMenuItems(items, 0);
                    return;
                } else if (items.length === 1) {
                    pasteModalInputText.value = clipText;
                    showModalPasteSubMenu.value = true;
                    return;
                }
            }
        }
    } catch {
        // Clipboard read blocked; fallback to manual paste dialog
    }

    pasteModalInputText.value = "";
    showModalPasteSubMenu.value = true;
}

function handleApplyPasteFromModal() {
    if (!pasteModalInputText.value.trim()) {
        showModalPasteSubMenu.value = false;
        return;
    }
    const items = parsePastedSubMenuText(pasteModalInputText.value);
    if (items.length > 0) {
        applySubMenuItems(items, 0);
    }
    pasteModalInputText.value = "";
    showModalPasteSubMenu.value = false;
}

// ─── STATE & METHOD TEMPEL (PASTE) GIZI (AKG) REUSABLE ───────────────────────
const showGiziPasteModal = ref(false);
const giziPasteTargetObj = ref(null);
const giziPasteTargetTitle = ref("");
const giziPasteInitialText = ref("");

function openGiziPasteModal(targetObj, title, initialText = "") {
    giziPasteTargetObj.value = targetObj;
    giziPasteTargetTitle.value = title;
    giziPasteInitialText.value = initialText;
    showGiziPasteModal.value = true;
}

function handleQuickPasteGizi(targetObj, title) {
    quickPasteNutritionFromClipboard(
        targetObj,
        (count) => {
            triggerPasteToast(
                `Berhasil menempel ${count} nilai zat gizi pada ${title}!`,
            );
        },
        (clipText) => {
            openGiziPasteModal(targetObj, title, clipText);
        },
    );
}

function onPasteGiziInput(event, targetObj, key, title) {
    handleNutritionPasteEvent(event, targetObj, key, (count) => {
        triggerPasteToast(
            `Berhasil menempel ${count} nilai zat gizi pada ${title}!`,
        );
    });
}

function handleApplyGiziFromModal(parsedValues) {
    if (giziPasteTargetObj.value) {
        const applied = applyNutritionValues(
            giziPasteTargetObj.value,
            parsedValues,
        );
        triggerPasteToast(
            `Berhasil menerapkan ${applied} nilai zat gizi pada ${giziPasteTargetTitle.value}!`,
        );
    }
    showGiziPasteModal.value = false;
}

// Sumber kelompok sasaran yang aktif & konsisten
const activeKelompoksSource = computed(() => {
    if (
        Array.isArray(woKelompokList.value) &&
        woKelompokList.value.length > 0
    ) {
        return woKelompokList.value;
    }
    return props.kelompokList || [];
});

function extractCleanAlergi(val) {
    if (!val) return "";
    if (typeof val === "string") return val.trim();
    if (typeof val === "number") return String(val).trim();
    if (Array.isArray(val)) {
        return val.map(extractCleanAlergi).filter(Boolean).join(", ");
    }
    if (typeof val === "object") {
        const candidate =
            val.jenis_alergi ||
            val.alergen ||
            val.nama ||
            val.label ||
            val.nama_alergi ||
            val.name;
        if (typeof candidate === "string") return candidate.trim();
        if (candidate && typeof candidate === "object") {
            return extractCleanAlergi(candidate);
        }
        return "";
    }
    return String(val).trim();
}

// Opsi Alergi khusus yang benar-benar ada/tercatat pada data Penerima Manfaat (PM)
const availableAlergiOptions = computed(() => {
    const set = new Set();
    activeKelompoksSource.value.forEach((k) => {
        if (Array.isArray(k.keterangan_alergi)) {
            k.keterangan_alergi.forEach((item) => {
                const j = extractCleanAlergi(item);
                const pk = Number(item?.porsi_kecil) || 0;
                const pb = Number(item?.porsi_besar) || 0;
                const total = typeof item === "string" ? 1 : pk + pb;
                if (j && total > 0) {
                    set.add(j);
                }
            });
        }
    });
    return Array.from(set);
});

// Master opsi alergen untuk dropdown variasi alergi sub menu (prioritaskan alergi yang terdata di PM, lalu semua master ALERGI_OPTIONS)
const masterAlergenOptions = computed(() => {
    const list = [];
    const seen = new Set();

    // 1. Prioritaskan alergi yang terdata pada PM kelompok aktif (jika ada)
    if (
        availableAlergiOptions.value &&
        availableAlergiOptions.value.length > 0
    ) {
        availableAlergiOptions.value.forEach((j) => {
            if (j && !seen.has(j)) {
                seen.add(j);
                list.push({
                    value: j,
                    label: `⚠️ ${j} (Terdata di PM)`,
                    isFromPm: true,
                });
            }
        });
    }

    // 2. Tambahkan seluruh master baku dari ALERGI_OPTIONS
    if (Array.isArray(ALERGI_OPTIONS)) {
        ALERGI_OPTIONS.forEach((opt) => {
            if (opt && opt.value && !seen.has(opt.value)) {
                seen.add(opt.value);
                list.push({
                    value: opt.value,
                    label: opt.label,
                    isFromPm: false,
                });
            }
        });
    }

    return list;
});

// Rekapitulasi porsi & jumlah PM terdampak per jenis alergi
const pmAlergiStats = computed(() => {
    const map = {};
    activeKelompoksSource.value.forEach((k) => {
        if (Array.isArray(k.keterangan_alergi)) {
            k.keterangan_alergi.forEach((item) => {
                const cleanJenis = extractCleanAlergi(item);
                if (!cleanJenis) return;
                const pk = Number(item?.porsi_kecil) || 0;
                const pb = Number(item?.porsi_besar) || 0;
                const totalPorsi = typeof item === "string" ? 1 : pk + pb;

                if (!map[cleanJenis]) {
                    map[cleanJenis] = {
                        jenis: cleanJenis,
                        total_pm: 0,
                        pk: 0,
                        pb: 0,
                        kelompokNames: [],
                    };
                }
                map[cleanJenis].total_pm += totalPorsi;
                map[cleanJenis].pk += pk;
                map[cleanJenis].pb += pb;
                if (
                    k.nama_kelompok &&
                    !map[cleanJenis].kelompokNames.includes(k.nama_kelompok)
                ) {
                    map[cleanJenis].kelompokNames.push(k.nama_kelompok);
                }
            });
        }
    });
    return map;
});

function checkTextContainsAllergen(text, allergenName) {
    return checkTextMatchesAllergen(text, allergenName);
}

function detectAllergensInText(text) {
    if (!text || !text.trim()) return [];
    const detected = [];
    const stats = pmAlergiStats.value;
    for (const [jenis, data] of Object.entries(stats)) {
        if (checkTextContainsAllergen(text, jenis)) {
            detected.push(data);
        }
    }
    return detected;
}

const detectedAllergensMenuUtama = computed(() => {
    return detectAllergensInText(namaMenuAktif.value);
});

const detectedAllergensPerSubMenu = computed(() => {
    const res = {};
    const handledAllergensInSub = new Set();
    subMenuKeys.value.forEach((k) => {
        const detected = detectAllergensInText(subMenuKomponen.value[k]);
        res[k] = [...detected];
        detected.forEach((al) => {
            const clean = extractCleanAlergi(al?.jenis);
            if (clean) handledAllergensInSub.add(clean.toLowerCase());
        });
    });

    // Jika ada alergen di namaMenuAktif yang belum muncul di sub menu manapun, sematkan ke sub_menu_2 (Protein Hewani)
    if (detectedAllergensMenuUtama.value && detectedAllergensMenuUtama.value.length > 0) {
        let targetKey = "sub_menu_2";
        const foundIdx = subMenuKeys.value.findIndex((k) => {
            const kat = (subMenuKategori.value[k] || "").toLowerCase();
            return kat.includes("hewan") || kat.includes("protein");
        });
        if (foundIdx !== -1) {
            targetKey = subMenuKeys.value[foundIdx];
        } else if (subMenuKeys.value.length > 0) {
            targetKey = subMenuKeys.value[0];
        }

        if (res[targetKey]) {
            detectedAllergensMenuUtama.value.forEach((al) => {
                const clean = extractCleanAlergi(al?.jenis);
                if (clean && !handledAllergensInSub.has(clean.toLowerCase())) {
                    const alreadyInList = res[targetKey].some((x) => extractCleanAlergi(x.jenis)?.toLowerCase() === clean.toLowerCase());
                    if (!alreadyInList) {
                        res[targetKey].push(al);
                    }
                }
            });
        }
    }

    return res;
});

function addPenggantiAlergiWithPreset(subKey, jenisAlergiDefault = "") {
    if (!subMenuAlergi.value[subKey]) {
        subMenuAlergi.value[subKey] = [];
    }
    const cleanTarget = extractCleanAlergi(jenisAlergiDefault)?.toLowerCase() || jenisAlergiDefault.toLowerCase();
    const exists = subMenuAlergi.value[subKey].some((p) => {
        const pClean = extractCleanAlergi(p.jenis_alergi)?.toLowerCase() || p.jenis_alergi?.toLowerCase();
        return pClean === cleanTarget || p.jenis_alergi === jenisAlergiDefault;
    });
    if (!exists) {
        subMenuAlergi.value[subKey].push({
            jenis_alergi: jenisAlergiDefault,
            menu_pengganti: "",
        });
    }
}

function formatAllergenDisplay(allergen) {
    if (!allergen) return "Alergi";
    const str = String(allergen).trim();
    if (str.toLowerCase().startsWith("alergi")) {
        return str;
    }
    return `Alergi ${str}`;
}

const realTimeAllergyAlerts = computed(() => {
    const alerts = [];
    const handledAllergens = new Set();

    subMenuKeys.value.forEach((k, idx) => {
        const smVal =
            typeof subMenuKomponen.value[k] === "string"
                ? subMenuKomponen.value[k].trim()
                : "";
        if (smVal) {
            const detected = detectAllergensInText(smVal);
            detected.forEach((al) => {
                const alJenis = extractCleanAlergi(al?.jenis);
                if (alJenis) handledAllergens.add(alJenis.toLowerCase());
                const existing = (subMenuAlergi.value[k] || []).find((p) => {
                    const pJenis = extractCleanAlergi(p?.jenis_alergi);
                    if (!pJenis || !alJenis) return false;
                    return (
                        pJenis === alJenis ||
                        alJenis.toLowerCase().includes(pJenis.toLowerCase()) ||
                        pJenis.toLowerCase().includes(alJenis.toLowerCase())
                    );
                });
                alerts.push({
                    subKey: k,
                    subLabel: `Sub Menu ${idx + 1}`,
                    menuName: smVal,
                    allergen: al.jenis,
                    totalPm: al.total_pm,
                    pk: al.pk,
                    pb: al.pb,
                    hasReplacement: !!(
                        existing &&
                        typeof existing.menu_pengganti === "string" &&
                        existing.menu_pengganti.trim()
                    ),
                    replacementName: existing?.menu_pengganti || "",
                });
            });
        }
    });

    // Periksa alergen dari Nama Menu Utama (namaMenuAktif) jika belum ditangani di sub-menu
    if (detectedAllergensMenuUtama.value && detectedAllergensMenuUtama.value.length > 0) {
        detectedAllergensMenuUtama.value.forEach((al) => {
            const alJenis = extractCleanAlergi(al?.jenis);
            if (alJenis && !handledAllergens.has(alJenis.toLowerCase())) {
                // Tentukan sub-menu target yang paling relevan (misal Protein Hewani -> sub_menu_2)
                let targetKey = "sub_menu_2";
                let targetIdx = 1;
                const foundIdx = subMenuKeys.value.findIndex((k) => {
                    const kat = (subMenuKategori.value[k] || "").toLowerCase();
                    return kat.includes("hewan") || kat.includes("protein");
                });
                if (foundIdx !== -1) {
                    targetKey = subMenuKeys.value[foundIdx];
                    targetIdx = foundIdx;
                } else if (subMenuKeys.value.length > 0) {
                    targetKey = subMenuKeys.value[0];
                    targetIdx = 0;
                }

                // Cek apakah di sub-menu target (atau sub-menu manapun) sudah disetel pengganti untuk alergen ini
                let existing = (subMenuAlergi.value[targetKey] || []).find((p) => {
                    const pJenis = extractCleanAlergi(p?.jenis_alergi);
                    if (!pJenis) return false;
                    return (
                        pJenis === alJenis ||
                        alJenis.toLowerCase().includes(pJenis.toLowerCase()) ||
                        pJenis.toLowerCase().includes(alJenis.toLowerCase())
                    );
                });
                if (!existing) {
                    for (const k of subMenuKeys.value) {
                        const match = (subMenuAlergi.value[k] || []).find((p) => {
                            const pJenis = extractCleanAlergi(p?.jenis_alergi);
                            if (!pJenis) return false;
                            return (
                                pJenis === alJenis ||
                                alJenis.toLowerCase().includes(pJenis.toLowerCase()) ||
                                pJenis.toLowerCase().includes(alJenis.toLowerCase())
                            );
                        });
                        if (match) {
                            existing = match;
                            break;
                        }
                    }
                }

                alerts.push({
                    subKey: targetKey,
                    subLabel: `Sub Menu ${targetIdx + 1} (${subMenuKategori.value[targetKey] || "Menu"})`,
                    menuName: namaMenuAktif.value.trim() || `Sub Menu ${targetIdx + 1}`,
                    allergen: al.jenis,
                    totalPm: al.total_pm,
                    pk: al.pk,
                    pb: al.pb,
                    hasReplacement: !!(
                        existing &&
                        typeof existing.menu_pengganti === "string" &&
                        existing.menu_pengganti.trim()
                    ),
                    replacementName: existing?.menu_pengganti || "",
                });
            }
        });
    }

    return alerts;
});

function addPenggantiAlergi(subKey) {
    if (!subMenuAlergi.value[subKey]) {
        subMenuAlergi.value[subKey] = [];
    }
    subMenuAlergi.value[subKey].push({
        jenis_alergi: "",
        menu_pengganti: "",
    });
}

function removePenggantiAlergi(subKey, index) {
    if (subMenuAlergi.value[subKey]) {
        subMenuAlergi.value[subKey].splice(index, 1);
        clearError(`alergi_${subKey}_${index}_jenis`);
        clearError(`alergi_${subKey}_${index}_menu`);
    }
}

// ─── WAKTU KEGIATAN OPERASIONAL SPPG ────────────────────────────────────────
const DEFAULT_JADWAL_OPERASIONAL = {
    persiapan: {
        nama: "Proses Persiapan",
        mulai: "19:00",
        selesai: "03:00",
        deskripsi:
            "Pukul 19.00 s.d 03.00 • Persiapan bahan baku, sortasi & bumbu",
    },
    pengolahan_sesi_1: {
        nama: "Proses Pengolahan Sesi 1",
        mulai: "02:00",
        selesai: "05:00",
        deskripsi:
            "Pukul 02.00 s.d 05.00 • Pengolahan & pemasakan menu sesi 1",
    },
    pengolahan_sesi_2: {
        nama: "Proses Pengolahan Sesi 2",
        mulai: "07:00",
        selesai: "10:00",
        deskripsi:
            "Pukul 07.00 s.d 10.00 • Pengolahan & pemasakan menu sesi 2",
    },
    pemorsian_sesi_1: {
        nama: "Proses Pemorsian Sesi 1",
        mulai: "04:00",
        selesai: "09:00",
        deskripsi:
            "Pukul 04.00 s.d 09.00 • Pengepakan & pemorsian ke ompreng sesi 1",
    },
    pemorsian_sesi_2: {
        nama: "Proses Pemorsian Sesi 2",
        mulai: "11:00",
        selesai: "12:00",
        deskripsi:
            "Pukul 11.00 s.d 12.00 • Pengepakan & pemorsian ke ompreng sesi 2",
    },
    distribusi_sesi_1: {
        nama: "Proses Pendistribusian Sesi 1",
        mulai: "07:00",
        selesai: "09:00",
        deskripsi:
            "Pukul 07.00 s.d 09.00 • Pengantaran & pendistribusian sesi 1",
    },
    distribusi_sesi_2: {
        nama: "Proses Pendistribusian Sesi 2",
        mulai: "11:00",
        selesai: "12:00",
        deskripsi:
            "Pukul 11.00 s.d 12.00 • Pengantaran & pendistribusian sesi 2",
    },
    pengambilan_ompreng: {
        nama: "Proses Pengambilan Alat Makan Ompreng",
        mulai: "10:00",
        selesai: "14:00",
        deskripsi:
            "Pukul 10.00 s.d 14.00 • Pengambilan wadah/alat makan ompreng",
    },
    pencucian_ompreng: {
        nama: "Proses Pencucian Alat Makan Ompreng",
        mulai: "12:00",
        selesai: "20:00",
        deskripsi:
            "Pukul 12.00 s.d 20.00 • Pencucian & sanitasi alat makan ompreng",
    },
};

// Jumlah Sesi Operasional per Kategori (Default 1 Sesi untuk semua kategori)
const sesiCount = ref({
    pengolahan: 1,
    pemorsian: 1,
    distribusi: 1,
    pengambilan_ompreng: 1,
    pencucian_ompreng: 1,
});

function tambahSesi(category) {
    if (sesiCount.value[category] !== undefined) {
        sesiCount.value[category]++;
        const newKey = `${category}_sesi_${sesiCount.value[category]}`;
        if (!jadwalOperasional.value[newKey]) {
            jadwalOperasional.value[newKey] = { mulai: "", selesai: "" };
        }
    }
}

function hapusSesiTerakhir(category) {
    hapusSesi(category, sesiCount.value[category]);
}

function hapusSesi(category, sesiNum) {
    const current = sesiCount.value[category] || 1;
    if (current <= 1) return; // minimal 1 sesi

    clearError(`jadwal_${category}_sesi_${current}`);
    clearError(`jadwal_${category}_sesi_${current}_mulai`);
    clearError(`jadwal_${category}_sesi_${current}_selesai`);

    for (let i = sesiNum; i < current; i++) {
        const currKey = `${category}_sesi_${i}`;
        const nextKey = `${category}_sesi_${i + 1}`;
        jadwalOperasional.value[currKey] = {
            mulai: jadwalOperasional.value[nextKey]?.mulai || "",
            selesai: jadwalOperasional.value[nextKey]?.selesai || "",
        };
    }
    delete jadwalOperasional.value[`${category}_sesi_${current}`];
    sesiCount.value[category]--;
}

function loadSesiCountFromSource(source) {
    if (!source || typeof source !== "object") {
        return {
            pengolahan: 1,
            pemorsian: 1,
            distribusi: 1,
            pengambilan_ompreng: 1,
            pencucian_ompreng: 1,
        };
    }

    if (source._sesi_count && typeof source._sesi_count === "object") {
        return {
            pengolahan: Math.max(1, Number(source._sesi_count.pengolahan) || 1),
            pemorsian: Math.max(1, Number(source._sesi_count.pemorsian) || 1),
            distribusi: Math.max(1, Number(source._sesi_count.distribusi) || 1),
            pengambilan_ompreng: Math.max(1, Number(source._sesi_count.pengambilan_ompreng) || 1),
            pencucian_ompreng: Math.max(1, Number(source._sesi_count.pencucian_ompreng) || 1),
        };
    }

    const counts = {
        pengolahan: 1,
        pemorsian: 1,
        distribusi: 1,
        pengambilan_ompreng: 1,
        pencucian_ompreng: 1,
    };

    const keys = Object.keys(source);
    ["pengolahan", "pemorsian", "distribusi", "pengambilan_ompreng", "pencucian_ompreng"].forEach((cat) => {
        let maxNum = 1;
        keys.forEach((k) => {
            const match = k.match(new RegExp(`^${cat}_sesi_(\\d+)$`));
            if (match) {
                const num = parseInt(match[1], 10);
                if (num > maxNum && source[k] && source[k].aktif !== false) {
                    maxNum = num;
                }
            }
        });
        if (maxNum === 1 && source._opsi_sesi && source._opsi_sesi[cat]) {
            maxNum = 2;
        } else if (maxNum === 1 && (cat === "pengolahan" || cat === "pemorsian" || cat === "distribusi")) {
            if (source[`${cat}_sesi_2`] && (source[`${cat}_sesi_2`].mulai || source[`${cat}_sesi_2`].selesai) && source[`${cat}_sesi_2`].aktif !== false) {
                maxNum = 2;
            }
        }
        counts[cat] = maxNum;
    });

    return counts;
}

const EMPTY_JADWAL_OPERASIONAL = {
    persiapan: { mulai: "", selesai: "" },
    pengolahan_sesi_1: { mulai: "", selesai: "" },
    pemorsian_sesi_1: { mulai: "", selesai: "" },
    distribusi_sesi_1: { mulai: "", selesai: "" },
    pengambilan_ompreng: { mulai: "", selesai: "" },
    pencucian_ompreng: { mulai: "", selesai: "" },
};

// Default kosong seluruhnya
const jadwalOperasional = ref(
    JSON.parse(JSON.stringify(EMPTY_JADWAL_OPERASIONAL)),
);

// Daftar tahapan yang aktif secara dinamis sesuai pilihan sesi
const activeJadwalList = computed(() => {
    const list = {};
    let no = 1;

    // 1. Persiapan
    list.persiapan = {
        key: "persiapan",
        category: "persiapan",
        no: no++,
        nama: "Proses Persiapan",
        defaultMulai: "19:00",
        defaultSelesai: "03:00",
        deskripsi: "Pukul 19.00 s.d 03.00 • Persiapan bahan baku, sortasi & bumbu",
        isSesi: false,
        sesiNum: 1,
        totalSesi: 1,
    };

    // 2. Pengolahan
    const countPengolahan = Math.max(1, Number(sesiCount.value.pengolahan) || 1);
    for (let i = 1; i <= countPengolahan; i++) {
        const key = `pengolahan_sesi_${i}`;
        const nama = countPengolahan === 1
            ? "Proses Pengolahan"
            : `Proses Pengolahan Sesi ${i}`;
        const defMulai = i === 1 ? "02:00" : (i === 2 ? "07:00" : "");
        const defSelesai = i === 1 ? "05:00" : (i === 2 ? "10:00" : "");
        list[key] = {
            key,
            category: "pengolahan",
            no: no++,
            nama,
            defaultMulai: defMulai,
            defaultSelesai: defSelesai,
            deskripsi: countPengolahan === 1
                ? "Pukul 02.00 s.d 05.00 • Pengolahan & pemasakan seluruh menu"
                : `Pengolahan & pemasakan menu sesi ${i}`,
            isSesi: true,
            sesiKey: "pengolahan",
            sesiNum: i,
            totalSesi: countPengolahan,
        };
    }

    // 3. Pemorsian
    const countPemorsian = Math.max(1, Number(sesiCount.value.pemorsian) || 1);
    for (let i = 1; i <= countPemorsian; i++) {
        const key = `pemorsian_sesi_${i}`;
        const nama = countPemorsian === 1
            ? "Proses Pemorsian"
            : `Proses Pemorsian Sesi ${i}`;
        const defMulai = i === 1 ? "04:00" : (i === 2 ? "11:00" : "");
        const defSelesai = i === 1 ? "09:00" : (i === 2 ? "12:00" : "");
        list[key] = {
            key,
            category: "pemorsian",
            no: no++,
            nama,
            defaultMulai: defMulai,
            defaultSelesai: defSelesai,
            deskripsi: countPemorsian === 1
                ? "Pukul 04.00 s.d 09.00 • Pengepakan & pemorsian ke ompreng"
                : `Pengepakan & pemorsian ke ompreng sesi ${i}`,
            isSesi: true,
            sesiKey: "pemorsian",
            sesiNum: i,
            totalSesi: countPemorsian,
        };
    }

    // 4. Pendistribusian
    const countDistribusi = Math.max(1, Number(sesiCount.value.distribusi) || 1);
    for (let i = 1; i <= countDistribusi; i++) {
        const key = `distribusi_sesi_${i}`;
        const nama = countDistribusi === 1
            ? "Proses Pendistribusian"
            : `Proses Pendistribusian Sesi ${i}`;
        const defMulai = i === 1 ? "07:00" : (i === 2 ? "11:00" : "");
        const defSelesai = i === 1 ? "09:00" : (i === 2 ? "12:00" : "");
        list[key] = {
            key,
            category: "distribusi",
            no: no++,
            nama,
            defaultMulai: defMulai,
            defaultSelesai: defSelesai,
            deskripsi: countDistribusi === 1
                ? "Pukul 07.00 s.d 09.00 • Pengantaran makanan ke kelompok sasaran"
                : `Pengantaran & pendistribusian makanan sesi ${i}`,
            isSesi: true,
            sesiKey: "distribusi",
            sesiNum: i,
            totalSesi: countDistribusi,
        };
    }

    // 5. Pengambilan Ompreng
    const countPengambilan = Math.max(1, Number(sesiCount.value.pengambilan_ompreng) || 1);
    for (let i = 1; i <= countPengambilan; i++) {
        const key = countPengambilan === 1 ? "pengambilan_ompreng" : `pengambilan_ompreng_sesi_${i}`;
        const nama = countPengambilan === 1
            ? "Proses Pengambilan Alat Makan Ompreng"
            : `Proses Pengambilan Alat Makan Ompreng Sesi ${i}`;
        const defMulai = i === 1 ? "10:00" : "";
        const defSelesai = i === 1 ? "14:00" : "";
        list[key] = {
            key,
            category: "pengambilan_ompreng",
            no: no++,
            nama,
            defaultMulai: defMulai,
            defaultSelesai: defSelesai,
            deskripsi: countPengambilan === 1
                ? "Pukul 10.00 s.d 14.00 • Pengambilan wadah/alat makan ompreng"
                : `Pengambilan wadah/alat makan ompreng sesi ${i}`,
            isSesi: countPengambilan > 1,
            sesiKey: "pengambilan_ompreng",
            sesiNum: i,
            totalSesi: countPengambilan,
        };
    }

    // 6. Pencucian Ompreng
    const countPencucian = Math.max(1, Number(sesiCount.value.pencucian_ompreng) || 1);
    for (let i = 1; i <= countPencucian; i++) {
        const key = countPencucian === 1 ? "pencucian_ompreng" : `pencucian_ompreng_sesi_${i}`;
        const nama = countPencucian === 1
            ? "Proses Pencucian Alat Makan Ompreng"
            : `Proses Pencucian Alat Makan Ompreng Sesi ${i}`;
        const defMulai = i === 1 ? "12:00" : "";
        const defSelesai = i === 1 ? "20:00" : "";
        list[key] = {
            key,
            category: "pencucian_ompreng",
            no: no++,
            nama,
            defaultMulai: defMulai,
            defaultSelesai: defSelesai,
            deskripsi: countPencucian === 1
                ? "Pukul 12.00 s.d 20.00 • Pencucian & sanitasi alat makan ompreng"
                : `Pencucian & sanitasi alat makan ompreng sesi ${i}`,
            isSesi: countPencucian > 1,
            sesiKey: "pencucian_ompreng",
            sesiNum: i,
            totalSesi: countPencucian,
        };
    }

    return list;
});

// Alias jadwalOperasionalList tetap disediakan agar kompatibel
const jadwalOperasionalList = activeJadwalList;

const totalJadwalTarget = computed(() => {
    return Object.keys(activeJadwalList.value).length;
});

const totalJadwalTerisi = computed(() => {
    let count = 0;
    Object.keys(activeJadwalList.value).forEach((k) => {
        const item = jadwalOperasional.value?.[k];
        if (item?.mulai && item?.selesai) {
            count++;
        }
    });
    return count;
});

function resetJadwalOperasionalToEmpty() {
    const empty = {};
    Object.keys(activeJadwalList.value).forEach((k) => {
        empty[k] = { mulai: "", selesai: "" };
    });
    jadwalOperasional.value = empty;
}

function resetJadwalOperasionalToDefault() {
    sesiCount.value = {
        pengolahan: 2,
        pemorsian: 2,
        distribusi: 2,
        pengambilan_ompreng: 1,
        pencucian_ompreng: 1,
    };

    jadwalOperasional.value = {
        persiapan: { mulai: "19:00", selesai: "03:00" },
        pengolahan_sesi_1: { mulai: "02:00", selesai: "05:00" },
        pengolahan_sesi_2: { mulai: "07:00", selesai: "10:00" },
        pemorsian_sesi_1: { mulai: "04:00", selesai: "09:00" },
        pemorsian_sesi_2: { mulai: "11:00", selesai: "12:00" },
        distribusi_sesi_1: { mulai: "07:00", selesai: "09:00" },
        distribusi_sesi_2: { mulai: "11:00", selesai: "12:00" },
        pengambilan_ompreng: { mulai: "10:00", selesai: "14:00" },
        pencucian_ompreng: { mulai: "12:00", selesai: "20:00" },
    };

    clearError("jadwal_operasional");
    nextTick(() => {
        Object.keys(activeJadwalList.value).forEach((k) => {
            clearError("jadwal_" + k);
            clearError("jadwal_" + k + "_mulai");
            clearError("jadwal_" + k + "_selesai");
        });
    });
}

const payloadJadwalOperasional = computed(() => {
    const res = {};
    const stageOrder = [];
    Object.keys(activeJadwalList.value).forEach((k) => {
        const item = activeJadwalList.value[k];
        res[k] = {
            nama: item.nama,
            mulai: jadwalOperasional.value[k]?.mulai || "",
            selesai: jadwalOperasional.value[k]?.selesai || "",
            aktif: true,
            sesi_num: item.sesiNum || 1,
            category: item.category || k,
        };
        stageOrder.push(k);
    });
    res._stage_order = stageOrder;
    res._sesi_count = { ...sesiCount.value };
    res._opsi_sesi = {
        pengolahan: (sesiCount.value.pengolahan || 1) > 1,
        pemorsian: (sesiCount.value.pemorsian || 1) > 1,
        distribusi: (sesiCount.value.distribusi || 1) > 1,
    };
    return res;
});

// ─── DATA KELOMPOK PENERIMA MANFAAT (PM) ───────────────────────────────────
function normalizeAlergiItems(data, pkAlergi = 0, pbAlergi = 0) {
    if (Array.isArray(data) && data.length > 0) {
        return data.map((item) => {
            if (typeof item === "string") {
                return {
                    jenis_alergi: item,
                    porsi_kecil: Number(pkAlergi) || 0,
                    porsi_besar: Number(pbAlergi) || 0,
                };
            }
            return {
                jenis_alergi: item.jenis_alergi || "Lainnya",
                porsi_kecil: Number(item.porsi_kecil) || 0,
                porsi_besar: Number(item.porsi_besar) || 0,
            };
        });
    }
    if (Number(pkAlergi) > 0 || Number(pbAlergi) > 0) {
        return [
            {
                jenis_alergi: "Alergi Khusus",
                porsi_kecil: Number(pkAlergi) || 0,
                porsi_besar: Number(pbAlergi) || 0,
            },
        ];
    }
    return [];
}

function normalizeKelompokForWo(k) {
    const subCats = getSubKategoriByKategori(k.kategori);
    let rincianArr = [];
    if (Array.isArray(k.rincian) && k.rincian.length > 0) {
        rincianArr = k.rincian.map((r) => {
            const isMenerima =
                r.is_menerima !== undefined ? Boolean(r.is_menerima) : true;
            const jmlL = Number(r.jumlah_laki_laki) || 0;
            const jmlP = Number(r.jumlah_perempuan) || 0;
            return {
                id: r.id,
                sub_kategori: r.sub_kategori,
                jenis_porsi:
                    r.jenis_porsi ||
                    getJenisPorsiBySubKategori(r.sub_kategori, k.kategori),
                is_menerima: isMenerima,
                waktu_batas_makan:
                    r.waktu_batas_makan ||
                    getDefaultBatasMakan(k.nama_kelompok, r.sub_kategori),
                jumlah_laki_laki: jmlL,
                jumlah_perempuan: jmlP,
                total: isMenerima ? jmlL + jmlP : 0,
                menu_key: r.menu_key || k.menu_key || "menu_1",
            };
        });
    } else {
        rincianArr = subCats.map((sub) => {
            const jp = getJenisPorsiBySubKategori(sub, k.kategori);
            return {
                id: null,
                sub_kategori: sub,
                jenis_porsi: jp,
                is_menerima: true,
                waktu_batas_makan: getDefaultBatasMakan(k.nama_kelompok, sub),
                jumlah_laki_laki: 0,
                jumlah_perempuan: 0,
                total: 0,
            };
        });
    }

    const hasRincianData = rincianArr.some(
        (r) =>
            (Number(r.jumlah_laki_laki) || 0) +
                (Number(r.jumlah_perempuan) || 0) >
            0,
    );

    let pk = 0;
    let pb = 0;

    if (hasRincianData) {
        pk = rincianArr
            .filter(
                (r) =>
                    r.is_menerima !== false &&
                    r.jenis_porsi === "Porsi Kecil",
            )
            .reduce(
                (sum, r) =>
                    sum +
                    ((Number(r.jumlah_laki_laki) || 0) +
                        (Number(r.jumlah_perempuan) || 0)),
                0,
            );
        pb = rincianArr
            .filter(
                (r) =>
                    r.is_menerima !== false &&
                    r.jenis_porsi === "Porsi Besar",
            )
            .reduce(
                (sum, r) =>
                    sum +
                    ((Number(r.jumlah_laki_laki) || 0) +
                        (Number(r.jumlah_perempuan) || 0)),
                0,
            );
    } else {
        pk = Number(k.total_porsi_kecil) || Number(k.porsi_kecil) || 0;
        pb = Number(k.total_porsi_besar) || Number(k.porsi_besar) || 0;
    }

    const normAlergi = normalizeAlergiItems(
        k.keterangan_alergi,
        k.alergi_porsi_kecil,
        k.alergi_porsi_besar,
    );
    const sumAlergiPk = normAlergi.reduce(
        (s, a) => s + (Number(a.porsi_kecil) || 0),
        0,
    );
    const sumAlergiPb = normAlergi.reduce(
        (s, a) => s + (Number(a.porsi_besar) || 0),
        0,
    );

    return {
        id: k.id,
        nama_kelompok: k.nama_kelompok,
        kategori: k.kategori,
        desa_kelurahan: k.desa_kelurahan,
        kecamatan: k.kecamatan,
        status_menerima:
            k.status_menerima !== undefined
                ? k.status_menerima
                : k.is_menerima !== undefined
                  ? k.is_menerima
                  : true,
        rincian: sortRincianByKategori(rincianArr, k.kategori).map((r) => ({
            ...r,
            menu_key: r.menu_key || k.menu_key || "menu_1",
        })),
        total_porsi_kecil: pk,
        total_porsi_besar: pb,
        total_penerima: pk + pb,
        alergi_porsi_kecil:
            sumAlergiPk > 0 ? sumAlergiPk : Number(k.alergi_porsi_kecil) || 0,
        alergi_porsi_besar:
            sumAlergiPb > 0 ? sumAlergiPb : Number(k.alergi_porsi_besar) || 0,
        keterangan_alergi: normAlergi,
        menu_key: k.menu_key || "menu_1",
    };
}

const woKelompokList = ref(props.kelompokList.map(normalizeKelompokForWo));

function handleResetWoKelompokList() {
    woKelompokList.value = props.kelompokList.map(normalizeKelompokForWo);
}

// Preset Penerimaan Cepat: Semua / Hanya Sekolah / Hanya Posyandu
const countSekolahKelompok = computed(() => {
    return (woKelompokList.value || []).filter(
        (k) => (k.kategori || "").toLowerCase() !== "posyandu",
    ).length;
});

const countPosyanduKelompok = computed(() => {
    return (woKelompokList.value || []).filter(
        (k) => (k.kategori || "").toLowerCase() === "posyandu",
    ).length;
});

const activeReceivingPreset = computed(() => {
    if (!woKelompokList.value || woKelompokList.value.length === 0) return "all";

    const sekolah = woKelompokList.value.filter(
        (k) => (k.kategori || "").toLowerCase() !== "posyandu",
    );
    const posyandu = woKelompokList.value.filter(
        (k) => (k.kategori || "").toLowerCase() === "posyandu",
    );

    const isAllSekolahMenerima =
        sekolah.length > 0 && sekolah.every((k) => k.status_menerima !== false);
    const isNoSekolahMenerima =
        sekolah.length > 0 && sekolah.every((k) => k.status_menerima === false);

    const isAllPosyanduMenerima =
        posyandu.length > 0 && posyandu.every((k) => k.status_menerima !== false);
    const isNoPosyanduMenerima =
        posyandu.length > 0 && posyandu.every((k) => k.status_menerima === false);

    if (posyandu.length === 0 && isAllSekolahMenerima) return "all";
    if (sekolah.length === 0 && isAllPosyanduMenerima) return "all";

    if (isAllSekolahMenerima && isAllPosyanduMenerima) return "all";
    if (isAllSekolahMenerima && isNoPosyanduMenerima) return "sekolah";
    if (isNoSekolahMenerima && isAllPosyanduMenerima) return "posyandu";

    return "custom";
});

function handleSetReceivingPreset(mode) {
    if (!woKelompokList.value) return;

    if (mode === "all") {
        woKelompokList.value.forEach((k) => {
            k.status_menerima = true;
        });
    } else if (mode === "sekolah") {
        woKelompokList.value.forEach((k) => {
            const isPos = (k.kategori || "").toLowerCase() === "posyandu";
            k.status_menerima = !isPos;
        });
    } else if (mode === "posyandu") {
        woKelompokList.value.forEach((k) => {
            const isPos = (k.kategori || "").toLowerCase() === "posyandu";
            k.status_menerima = isPos;
        });
    }
}

function handleToggleStatusMenerima(k, status) {
    if (status !== undefined) {
        k.status_menerima = status;
    } else {
        k.status_menerima = !k.status_menerima;
    }
}

// State & Method Modal Edit Detail PM per Sub-Sub Kategori
const showModalEditPm = ref(false);
const editingKelompok = ref(null);
const editFormRincian = ref([]);
const editFormKeteranganAlergi = ref([]);
const modalPmError = ref("");

function handleOpenModalEditPm(kelompok) {
    editingKelompok.value = kelompok;
    modalPmError.value = "";
    editFormRincian.value = JSON.parse(JSON.stringify(kelompok.rincian || [])).map((r) => ({
        ...r,
        is_menerima: r.is_menerima !== undefined ? Boolean(r.is_menerima) : true,
        waktu_batas_makan: r.waktu_batas_makan || getDefaultBatasMakan(kelompok.nama_kelompok, r.sub_kategori),
    }));
    editFormKeteranganAlergi.value = JSON.parse(
        JSON.stringify(kelompok.keterangan_alergi || []),
    );
    showModalEditPm.value = true;
}

const modalTotalPk = computed(() => {
    return editFormRincian.value
        .filter((r) => r.jenis_porsi === "Porsi Kecil" && r.is_menerima !== false)
        .reduce(
            (sum, r) =>
                sum +
                ((Number(r.jumlah_laki_laki) || 0) +
                    (Number(r.jumlah_perempuan) || 0)),
            0,
        );
});

const modalTotalPb = computed(() => {
    return editFormRincian.value
        .filter((r) => r.jenis_porsi === "Porsi Besar" && r.is_menerima !== false)
        .reduce(
            (sum, r) =>
                sum +
                ((Number(r.jumlah_laki_laki) || 0) +
                    (Number(r.jumlah_perempuan) || 0)),
            0,
        );
});

const modalTotalPm = computed(() => {
    return modalTotalPk.value + modalTotalPb.value;
});

const modalTotalAlergiPk = computed(() => {
    return editFormKeteranganAlergi.value.reduce(
        (sum, item) => sum + (Math.max(0, Number(item.porsi_kecil)) || 0),
        0,
    );
});

const modalTotalAlergiPb = computed(() => {
    return editFormKeteranganAlergi.value.reduce(
        (sum, item) => sum + (Math.max(0, Number(item.porsi_besar)) || 0),
        0,
    );
});

const modalGrandTotalAlergi = computed(() => {
    return modalTotalAlergiPk.value + modalTotalAlergiPb.value;
});

function handleSimpanEditDetailPm() {
    if (!editingKelompok.value) return;

    if (
        modalTotalPm.value === 0 &&
        editingKelompok.value.status_menerima !== false
    ) {
        // Jika seluruh sub-kategori dimatikan (Tidak Menerima), otomatis kelompok ditandai Tidak Menerima
        editingKelompok.value.status_menerima = false;
    }

    modalPmError.value = "";

    editingKelompok.value.rincian = editFormRincian.value.map((r) => {
        const isMenerima = r.is_menerima !== false;
        const jmlL = Math.max(0, Number(r.jumlah_laki_laki) || 0);
        const jmlP = Math.max(0, Number(r.jumlah_perempuan) || 0);
        return {
            ...r,
            is_menerima: isMenerima,
            jumlah_laki_laki: jmlL,
            jumlah_perempuan: jmlP,
            total: isMenerima ? (jmlL + jmlP) : 0,
            waktu_batas_makan: r.waktu_batas_makan || getDefaultBatasMakan(editingKelompok.value?.nama_kelompok, r.sub_kategori),
        };
    });

    editingKelompok.value.keterangan_alergi =
        editFormKeteranganAlergi.value.map((a) => ({
            jenis_alergi: a.jenis_alergi || "Lainnya",
            porsi_kecil: Math.max(0, Number(a.porsi_kecil) || 0),
            porsi_besar: Math.max(0, Number(a.porsi_besar) || 0),
        }));

    editingKelompok.value.total_porsi_kecil = modalTotalPk.value;
    editingKelompok.value.total_porsi_besar = modalTotalPb.value;
    editingKelompok.value.total_penerima = modalTotalPm.value;
    editingKelompok.value.alergi_porsi_kecil = modalTotalAlergiPk.value;
    editingKelompok.value.alergi_porsi_besar = modalTotalAlergiPb.value;

    showModalEditPm.value = false;
    editingKelompok.value = null;
}

// Rekapitulasi MBG
const kelompokMenerimaAktif = computed(() => {
    return woKelompokList.value.filter((k) => k.status_menerima !== false);
});

const totalPK = computed(() => {
    return kelompokMenerimaAktif.value.reduce(
        (acc, k) => acc + (Number(k.total_porsi_kecil) || 0),
        0,
    );
});

const totalPB = computed(() => {
    return kelompokMenerimaAktif.value.reduce(
        (acc, k) => acc + (Number(k.total_porsi_besar) || 0),
        0,
    );
});

const totalPM = computed(() => {
    return totalPK.value + totalPB.value;
});

const grandTotalSemuaPM = computed(() => {
    return woKelompokList.value.reduce(
        (acc, k) =>
            acc +
            (Number(k.total_porsi_kecil) || 0) +
            (Number(k.total_porsi_besar) || 0),
        0,
    );
});

const persentasePmMenerima = computed(() => {
    if (grandTotalSemuaPM.value === 0) return 0;
    const pct = (totalPM.value / grandTotalSemuaPM.value) * 100;
    return Number.isInteger(pct) ? pct : parseFloat(pct.toFixed(1));
});

const totalPKAlergi = computed(() => {
    return kelompokMenerimaAktif.value.reduce(
        (acc, k) => acc + (Number(k.alergi_porsi_kecil) || 0),
        0,
    );
});

const totalPBAlergi = computed(() => {
    return kelompokMenerimaAktif.value.reduce(
        (acc, k) => acc + (Number(k.alergi_porsi_besar) || 0),
        0,
    );
});

// ─── PORSI TAMBAHAN PRODUKSI (UJI ORGANOLEPTIK, SAMPEL, BUFFER) ────────────
const porsiTambahan = ref({
    organoleptik: { pk: 0, pb: "" },
    sampel: { pk: 2, pb: 0 },
    buffer: { pk: 0, pb: "" },
});
const organoleptikIsManuallyEdited = ref(false);
const bufferIsManuallyEdited = ref(false);

// Auto-sync organoleptik & buffer produksi default saat jumlah KPM aktif berubah (jika belum diedit manual)
watch(
    () => kelompokMenerimaAktif.value.length,
    (count) => {
        if (!organoleptikIsManuallyEdited.value && !isEditMode.value) {
            porsiTambahan.value.organoleptik.pb = count > 0 ? count * 1 : 0;
            porsiTambahan.value.organoleptik.pk = 0;
            if (porsiTambahan.value.sampel.pk === "" && porsiTambahan.value.sampel.pb === "") {
                porsiTambahan.value.sampel = { pk: 2, pb: 0 };
            }
        }
        if (!bufferIsManuallyEdited.value && !isEditMode.value) {
            porsiTambahan.value.buffer.pb = count > 0 ? count * 1 : 0;
            porsiTambahan.value.buffer.pk = 0;
        }
    },
    { immediate: true },
);

function onOrganoleptikChange() {
    organoleptikIsManuallyEdited.value = true;
    clearPorsiTambahanFieldError("porsi_organoleptik_pk");
    clearPorsiTambahanFieldError("porsi_organoleptik_pb");
}

function clearPorsiTambahanFieldError(key) {
    if (validationErrors.value[key]) {
        delete validationErrors.value[key];
    }
    const hasRemainingPtError = [
        "porsi_organoleptik_pk",
        "porsi_organoleptik_pb",
        "porsi_sampel_pk",
        "porsi_sampel_pb",
        "porsi_buffer_pk",
        "porsi_buffer_pb",
    ].some((k) => !!validationErrors.value[k]);
    if (!hasRemainingPtError && validationErrors.value.porsiTambahan) {
        delete validationErrors.value.porsiTambahan;
    }
}

const isPtFieldEmpty = (val) =>
    val === "" || val === null || val === undefined || isNaN(Number(val));

const porsiTambahanFieldErrors = computed(() => {
    return {
        organoleptik_pk: isPtFieldEmpty(porsiTambahan.value.organoleptik.pk),
        organoleptik_pb: isPtFieldEmpty(porsiTambahan.value.organoleptik.pb),
        sampel_pk: isPtFieldEmpty(porsiTambahan.value.sampel.pk),
        sampel_pb: isPtFieldEmpty(porsiTambahan.value.sampel.pb),
        buffer_pk: isPtFieldEmpty(porsiTambahan.value.buffer.pk),
        buffer_pb: isPtFieldEmpty(porsiTambahan.value.buffer.pb),
    };
});

const hasEmptyPorsiTambahan = computed(() => {
    return Object.values(porsiTambahanFieldErrors.value).some(Boolean);
});

const totalOrganoleptik = computed(() => {
    return (
        (Number(porsiTambahan.value.organoleptik.pk) || 0) +
        (Number(porsiTambahan.value.organoleptik.pb) || 0)
    );
});

const totalSampel = computed(() => {
    return (
        (Number(porsiTambahan.value.sampel.pk) || 0) +
        (Number(porsiTambahan.value.sampel.pb) || 0)
    );
});

const totalBuffer = computed(() => {
    return (
        (Number(porsiTambahan.value.buffer.pk) || 0) +
        (Number(porsiTambahan.value.buffer.pb) || 0)
    );
});

const totalPorsiTambahanPK = computed(() => {
    return (
        (Number(porsiTambahan.value.organoleptik.pk) || 0) +
        (Number(porsiTambahan.value.sampel.pk) || 0) +
        (Number(porsiTambahan.value.buffer.pk) || 0)
    );
});

const totalPorsiTambahanPB = computed(() => {
    return (
        (Number(porsiTambahan.value.organoleptik.pb) || 0) +
        (Number(porsiTambahan.value.sampel.pb) || 0) +
        (Number(porsiTambahan.value.buffer.pb) || 0)
    );
});

const totalPorsiTambahan = computed(() => {
    return totalPorsiTambahanPK.value + totalPorsiTambahanPB.value;
});

const grandTotalProduksiPK = computed(() => {
    return totalPK.value + totalPorsiTambahanPK.value;
});

const grandTotalProduksiPB = computed(() => {
    return totalPB.value + totalPorsiTambahanPB.value;
});

const grandTotalProduksiSemua = computed(() => {
    return totalPM.value + totalPorsiTambahan.value;
});

function applyContohPorsiTambahan() {
    organoleptikIsManuallyEdited.value = true;
    bufferIsManuallyEdited.value = true;
    porsiTambahan.value = {
        organoleptik: { pk: 0, pb: kelompokMenerimaAktif.value.length * 1 },
        sampel: { pk: 2, pb: 0 },
        buffer: { pk: 0, pb: kelompokMenerimaAktif.value.length * 1 },
    };
    [
        "porsiTambahan",
        "porsi_organoleptik_pk",
        "porsi_organoleptik_pb",
        "porsi_sampel_pk",
        "porsi_sampel_pb",
        "porsi_buffer_pk",
        "porsi_buffer_pb",
    ].forEach((k) => delete validationErrors.value[k]);
    triggerPasteToast("Contoh Porsi Tambahan berhasil diterapkan!");
}

function resetPorsiTambahan() {
    organoleptikIsManuallyEdited.value = false;
    bufferIsManuallyEdited.value = false;
    porsiTambahan.value = {
        organoleptik: { pk: 0, pb: kelompokMenerimaAktif.value.length * 1 },
        sampel: { pk: 2, pb: 0 },
        buffer: { pk: 0, pb: kelompokMenerimaAktif.value.length * 1 },
    };
    [
        "porsiTambahan",
        "porsi_organoleptik_pk",
        "porsi_organoleptik_pb",
        "porsi_sampel_pk",
        "porsi_sampel_pb",
        "porsi_buffer_pk",
        "porsi_buffer_pb",
    ].forEach((k) => delete validationErrors.value[k]);
    triggerPasteToast("Porsi Tambahan dikosongkan ke default.");
}

const porsiTambahanPayload = computed(() => ({
    organoleptik: {
        pk: Math.max(0, Number(porsiTambahan.value.organoleptik.pk) || 0),
        pb: Math.max(0, Number(porsiTambahan.value.organoleptik.pb) || 0),
        total: totalOrganoleptik.value,
    },
    sampel: {
        pk: Math.max(0, Number(porsiTambahan.value.sampel.pk) || 0),
        pb: Math.max(0, Number(porsiTambahan.value.sampel.pb) || 0),
        total: totalSampel.value,
    },
    buffer: {
        pk: Math.max(0, Number(porsiTambahan.value.buffer.pk) || 0),
        pb: Math.max(0, Number(porsiTambahan.value.buffer.pb) || 0),
        total: totalBuffer.value,
    },
    total_pk: totalPorsiTambahanPK.value,
    total_pb: totalPorsiTambahanPB.value,
    total: totalPorsiTambahan.value,
}));

// ─── HELPER TANGGAL & TEMPLATE CONTOH ─────────────────────────────────────
function formatTanggalIndo(dateStr) {
    if (!dateStr) return "-";
    try {
        const d = new Date(dateStr + "T00:00:00");
        return d.toLocaleDateString("id-ID", {
            weekday: "long",
            year: "numeric",
            month: "long",
            day: "numeric",
        });
    } catch (e) {
        return dateStr;
    }
}

function setTanggalHariIni() {
    if (isTodayTaken.value) {
        const info = getTakenWoInfo(todayStr.value);
        triggerSubmitError(
            `Tanggal hari ini (${formatTanggalIndo(todayStr.value)}) sudah memiliki Work Order: "${info.nama_menu}" (${info.nomor_wo} • Status: ${info.status}). 1 tanggal hanya diperbolehkan 1 Work Order.`,
        );
        return;
    }
    tanggalRencana.value = todayStr.value;
    clearError("tanggalRencana");
}

function setTanggalBesok() {
    if (isTomorrowTaken.value) {
        const info = getTakenWoInfo(tomorrowStr.value);
        triggerSubmitError(
            `Tanggal besok (${formatTanggalIndo(tomorrowStr.value)}) sudah memiliki Work Order: "${info.nama_menu}" (${info.nomor_wo} • Status: ${info.status}). 1 tanggal hanya diperbolehkan 1 Work Order.`,
        );
        return;
    }
    tanggalRencana.value = tomorrowStr.value;
    clearError("tanggalRencana");
}

// Isi otomatis template contoh menu MBG (Sesuai Screenshot)
function handleGunakanContoh() {
    namaMenuAktif.value = "Ayam Guling Khas Bali";
    subMenuKeys.value = [
        "sub_menu_1",
        "sub_menu_2",
        "sub_menu_3",
        "sub_menu_4",
        "sub_menu_5",
    ];
    subMenuKomponen.value = {
        sub_menu_1: "Nasi Putih",
        sub_menu_2: "Ayam Guling",
        sub_menu_3: "Tempe Goreng",
        sub_menu_4: "Sayur Bening Bayam",
        sub_menu_5: "Buah Jeruk",
    };

    // 2 Contoh Varian Diet Alergi untuk Sub Menu Hewani & Nabati
    subMenuAlergi.value = {
        sub_menu_1: [],
        sub_menu_2: [
            {
                jenis_alergi: "Alergi Ayam",
                menu_pengganti: "Ikan Bakar Bumbu Bali",
            },
        ],
        sub_menu_3: [
            {
                jenis_alergi: "Alergi Kedelai",
                menu_pengganti: "Telur Rebus Balado",
            },
        ],
        sub_menu_4: [],
        sub_menu_5: [],
    };

    if (woKelompokList.value && woKelompokList.value.length > 0) {
        woKelompokList.value[0].keterangan_alergi = [
            { jenis_alergi: "Alergi Ayam", porsi_kecil: 8, porsi_besar: 10 },
            { jenis_alergi: "Alergi Kedelai", porsi_kecil: 5, porsi_besar: 6 },
        ];
        woKelompokList.value[0].alergi_porsi_kecil = 13;
        woKelompokList.value[0].alergi_porsi_besar = 16;
    }

    clearError("namaMenuAktif");
    subMenuKeys.value.forEach((k) => clearError(k));
}

// ─── VALIDASI & SCROLL KE ERROR ───────────────────────────────────────────
const validationErrors = ref({});

function clearError(field) {
    if (validationErrors.value[field]) {
        delete validationErrors.value[field];
    }
}

function scrollToFirstError() {
    nextTick(() => {
        // Cek apakah ada error pada bagian Porsi Tambahan
        const ptErrorKeys = [
            "porsi_organoleptik_pk",
            "porsi_organoleptik_pb",
            "porsi_sampel_pk",
            "porsi_sampel_pb",
            "porsi_buffer_pk",
            "porsi_buffer_pb",
            "porsiTambahan",
        ];
        const hasPtError = ptErrorKeys.some((k) => !!validationErrors.value[k]);

        // Cek apakah ada error di field-field atas (sebelum porsi tambahan)
        const upperErrorKeys = Object.keys(validationErrors.value).filter(
            (k) => !ptErrorKeys.includes(k),
        );

        // Jika hanya error di porsi tambahan (atau tidak ada error di field atas)
        if (hasPtError && upperErrorKeys.length === 0) {
            const ptContainer = document.getElementById("card-porsi-tambahan");
            const firstPtInput = ptContainer?.querySelector(
                "input.border-rose-400, input.border-rose-500, input[data-error-target]",
            );
            const targetEl = firstPtInput || ptContainer;
            if (targetEl) {
                targetEl.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
                if (firstPtInput && typeof firstPtInput.focus === "function") {
                    firstPtInput.focus();
                }
                return;
            }
        }

        if (validationErrors.value.metodeWo) {
            const metodeEl = document.getElementById("container-pilihan-metode-wo");
            if (metodeEl) {
                metodeEl.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
                return;
            }
        }

        // Jika ada error di field atas, cari input/kontrol form error pertama
        const firstErrorEl = document.querySelector(
            "input.border-rose-400, input.border-rose-500, select.border-rose-400, select.border-rose-500, textarea.border-rose-400, textarea.border-rose-500, [data-error-target], #error-kelompok-target",
        );
        if (firstErrorEl) {
            firstErrorEl.scrollIntoView({
                behavior: "smooth",
                block: "center",
            });
            if (
                typeof firstErrorEl.focus === "function" &&
                (firstErrorEl.tagName === "INPUT" ||
                    firstErrorEl.tagName === "SELECT" ||
                    firstErrorEl.tagName === "TEXTAREA")
            ) {
                firstErrorEl.focus();
            } else {
                const innerInput = firstErrorEl.querySelector(
                    "input, select, textarea",
                );
                if (innerInput && typeof innerInput.focus === "function") {
                    innerInput.focus();
                }
            }
        } else if (hasPtError) {
            const ptContainer = document.getElementById("card-porsi-tambahan");
            if (ptContainer) {
                ptContainer.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }
        }
    });
}

function validateStep1() {
    const errs = {};
    if (!isMetodeWoSelected.value) {
        errs.metodeWo =
            "Opsi tab mode (Otomatis atau Manual) wajib diklik terlebih dahulu untuk menentukan alur kerja Work Order.";
    }
    if (!tanggalRencana.value) {
        errs.tanggalRencana = "Tanggal rencana masak & distribusi wajib diisi.";
    } else {
        const duplicateDateWo = getTakenWoInfo(tanggalRencana.value);
        if (duplicateDateWo) {
            errs.tanggalRencana = `Tanggal ${formatTanggalIndo(tanggalRencana.value)} sudah memiliki Work Order: "${duplicateDateWo.nama_menu}" (${duplicateDateWo.nomor_wo} • Status: ${duplicateDateWo.status}). Hanya diperbolehkan 1 Work Order per tanggal (termasuk status Draft).`;
            triggerSubmitError(errs.tanggalRencana);
        }
    }
    if (!namaMenuAktif.value || !namaMenuAktif.value.trim()) {
        errs.namaMenuAktif = "Nama menu wajib diisi.";
    }

    // Validasi setiap Sub Menu yang aktif
    subMenuKeys.value.forEach((subKey, idx) => {
        const val = subMenuKomponen.value[subKey];
        if (!val || !val.trim()) {
            errs[subKey] = `Sub Menu ${idx + 1} wajib diisi.`;
        }
    });

    // Validasi menu pengganti alergi
    subMenuKeys.value.forEach((subKey, idx) => {
        const list = subMenuAlergi.value[subKey];
        if (Array.isArray(list) && list.length > 0) {
            list.forEach((item, itemIdx) => {
                const subLabel = `Sub Menu ${idx + 1}`;
                const jAlergi = extractCleanAlergi(item?.jenis_alergi);
                const mPengganti =
                    typeof item?.menu_pengganti === "string"
                        ? item.menu_pengganti.trim()
                        : "";
                if (!jAlergi) {
                    errs[`alergi_${subKey}_${itemIdx}_jenis`] =
                        `Pilih jenis alergi untuk ${subLabel}.`;
                }
                if (!mPengganti) {
                    errs[`alergi_${subKey}_${itemIdx}_menu`] =
                        `Menu pengganti ${subLabel} wajib diisi.`;
                }
            });
        }
    });

    if (kelompokMenerimaAktif.value.length === 0) {
        errs.kelompok =
            "Minimal 1 kelompok sasaran penerima manfaat harus berstatus Menerima.";
    } else {
        const zeroReceiving = woKelompokList.value.find(
            (k) =>
                k.status_menerima !== false &&
                (Number(k.total_porsi_kecil) || 0) +
                    (Number(k.total_porsi_besar) || 0) <=
                    0,
        );
        if (zeroReceiving) {
            errs.kelompok = `Kelompok "${zeroReceiving.nama_kelompok}" berstatus Menerima tetapi memiliki 0 porsi. Wajib minimal 1 porsi atau tandai 'Tidak Menerima'.`;
        }
    }

    // Validasi Waktu Kegiatan Operasional (Wajib diisi seluruhnya untuk tahapan yang aktif)
    let emptyJadwalFound = false;
    Object.keys(activeJadwalList.value).forEach((kKey) => {
        const item = jadwalOperasional.value?.[kKey];
        const isMulaiEmpty = !item || !item.mulai || !String(item.mulai).trim();
        const isSelesaiEmpty =
            !item || !item.selesai || !String(item.selesai).trim();
        if (isMulaiEmpty) {
            errs["jadwal_" + kKey + "_mulai"] = "Jam mulai wajib diisi.";
            emptyJadwalFound = true;
        }
        if (isSelesaiEmpty) {
            errs["jadwal_" + kKey + "_selesai"] = "Jam selesai wajib diisi.";
            emptyJadwalFound = true;
        }
        if (isMulaiEmpty || isSelesaiEmpty) {
            errs["jadwal_" + kKey] =
                `Waktu ${activeJadwalList.value[kKey].nama} belum lengkap. Jam mulai & jam selesai wajib diisi.`;
        }
    });
    // Validasi Porsi Tambahan (Wajib diisi seluruhnya, tidak boleh kosong, minimal 0)
    let porsiTambahanEmptyFound = false;
    const ptFields = [
        {
            key: "porsi_organoleptik_pk",
            val: porsiTambahan.value.organoleptik.pk,
            label: "PK Uji Organoleptik",
        },
        {
            key: "porsi_organoleptik_pb",
            val: porsiTambahan.value.organoleptik.pb,
            label: "PB Uji Organoleptik",
        },
        {
            key: "porsi_sampel_pk",
            val: porsiTambahan.value.sampel.pk,
            label: "PK Sampel Makanan",
        },
        {
            key: "porsi_sampel_pb",
            val: porsiTambahan.value.sampel.pb,
            label: "PB Sampel Makanan",
        },
        {
            key: "porsi_buffer_pk",
            val: porsiTambahan.value.buffer.pk,
            label: "PK Buffer Produksi",
        },
        {
            key: "porsi_buffer_pb",
            val: porsiTambahan.value.buffer.pb,
            label: "PB Buffer Produksi",
        },
    ];

    ptFields.forEach((f) => {
        if (
            f.val === "" ||
            f.val === null ||
            f.val === undefined ||
            isNaN(Number(f.val)) ||
            Number(f.val) < 0
        ) {
            errs[f.key] =
                `${f.label} wajib diisi (isi angka 0 jika tidak ada alokasi).`;
            porsiTambahanEmptyFound = true;
        }
    });

    if (porsiTambahanEmptyFound) {
        errs.porsiTambahan =
            "Porsi Tambahan (Uji Organoleptik, Sampel, dan Buffer Produksi) wajib diisi seluruhnya. Tidak boleh ada yang kosong (isi angka 0 bila tidak ada porsi).";
        triggerSubmitError(errs.porsiTambahan, false);
    }

    validationErrors.value = errs;
    const isValid = Object.keys(errs).length === 0;
    if (!isValid) {
        scrollToFirstError();
    }
    return isValid;
}

// ─── SIMPAN / DRAFT PERENCANAAN PRODUKSI ──────────────────────────────────
function handleSavePerencanaan(lanjutKeRancangMenu = false) {
    if (!validateStep1()) {
        return;
    }

    const wasFromLaporanHarian = isFromLaporanHarian.value;
    isSubmitting.value = true;

    const cleanSubMenus = subMenuKeys.value.map((k) =>
        (subMenuKomponen.value[k] || "").trim(),
    );

    const payload = {
        id: isEditMode.value ? editingWoId.value : null,
        uuid: isEditMode.value ? editingWoUuid.value : null,
        nomor_wo: woNo.value,
        tanggal_distribusi: tanggalRencana.value,
        siklus_ke: 1,
        metode_wo: metodeWo.value,
        database_pangan: "tkpi2020",
        ...buildMultiMenuPayloadData(),
        sub_menus: cleanSubMenus,
        sub_menu_1: cleanSubMenus[0] || null,
        sub_menu_2: cleanSubMenus[1] || null,
        sub_menu_3: cleanSubMenus[2] || null,
        sub_menu_4: cleanSubMenus[3] || null,
        sub_menu_5: cleanSubMenus[4] || null,
        sub_menu_alergi: subMenuAlergi.value,
        total_pm: totalPM.value,
        total_pk: totalPK.value,
        total_pb: totalPB.value,
        total_alergi: totalPKAlergi.value + totalPBAlergi.value,
        total_kelompok: kelompokMenerimaAktif.value.length,
        jadwal_operasional: payloadJadwalOperasional.value,
        lanjut_ke_rancang_menu:
            metodeWo.value === "manual" ? false : lanjutKeRancangMenu,
        step: lanjutKeRancangMenu ? "work_order" : null,
        tetap_di_halaman: isFromLaporanHarian.value ? false : true,
        tab_tujuan: activeManualTab.value,
        ...(isFromLaporanHarian.value
            ? {
                  return_to: "laporan-harian",
                  return_tanggal: getTargetManualReturnTanggal(),
              }
            : {}),
        akg_pk: akgPk.value,
        akg_pb: akgPb.value,
        akg_alergi: filteredAkgAlergiPayload.value,
        catatan: {
            ...(catatanResep.value ? { catatan_resep: catatanResep.value } : {}),
            jadwal_operasional: payloadJadwalOperasional.value,
            sub_menu_kategori: subMenuKategori.value,
        },
        porsi_tambahan: porsiTambahanPayload.value,
        kelompoks: woKelompokList.value.map((k) => ({
            kelompok_id: k.id,
            menu_key: k.menu_key || "menu_1",
            nama_kelompok: k.nama_kelompok,
            kategori: k.kategori,
            desa_kelurahan: k.desa_kelurahan,
            kecamatan: k.kecamatan,
            is_menerima: k.status_menerima !== false,
            total_penerima: k.total_penerima,
            total_porsi_kecil: k.total_porsi_kecil,
            total_porsi_besar: k.total_porsi_besar,
            porsi_kecil: k.total_porsi_kecil,
            porsi_besar: k.total_porsi_besar,
            rincian: k.rincian || [],
            detail_alergi: k.keterangan_alergi || [],
            keterangan_alergi: k.keterangan_alergi || [],
        })),
        status: isEditMode.value
            ? (props.editWorkOrder?.status === "Draft" && metodeWo.value === "manual" ? "Siap Produksi" : (props.editWorkOrder?.status || (metodeWo.value === "manual" ? "Siap Produksi" : "Draft")))
            : (metodeWo.value === "manual" ? "Siap Produksi" : "Draft"),
    };

    router.post(route("work-order.store"), payload, {
        preserveScroll: true,
        onSuccess: (page) => {
            isSubmitting.value = false;
            isNavigationConfirmed.value = true;
            nextTick(() => {
                initialFormSnapshot.value = takeFormSnapshot();
            });
            if (!page?.props?.flash?.success) {
                triggerSubmitSuccess(
                    metodeWo.value === "manual"
                        ? "Perencanaan Produksi WO Manual berhasil disimpan!"
                        : "Perencanaan Produksi Work Order berhasil disimpan!",
                );
            }
            if (wasFromLaporanHarian) {
                return;
            }
            if (metodeWo.value === "manual") {
                router.visit(route("gizi.rancang-menu-manual"));
            } else if (!lanjutKeRancangMenu) {
                currentTab.value = "daftar";
            }
        },
        onError: (err) => {
            isSubmitting.value = false;
            const msg = Object.values(err)[0] || "Gagal menyimpan Work Order.";
            triggerSubmitError(msg);
        },
    });
}

// ─── HANDLER TAB FORMULA MAKANAN (MODE MANUAL) ───────────────────────────
const configuredAllergiesList = computed(() => {
    const list = [];
    if (!subMenuAlergi.value || typeof subMenuAlergi.value !== "object")
        return list;

    Object.entries(subMenuAlergi.value).forEach(([subKey, items]) => {
        if (!Array.isArray(items)) return;
        const sIdx = subMenuKeys.value.indexOf(subKey);
        const subMenuName =
            subMenuKomponen.value[subKey] ||
            `Sub Menu ${sIdx >= 0 ? sIdx + 1 : ""}`;

        items.forEach((item, itemIdx) => {
            const jenis =
                typeof item?.jenis_alergi === "string"
                    ? item.jenis_alergi
                    : item?.jenis_alergi?.value ||
                      item?.jenis_alergi?.label ||
                      "";
            const pengganti =
                typeof item?.menu_pengganti === "string"
                    ? item.menu_pengganti
                    : item?.menu_pengganti?.nama || "";
            if (jenis) {
                list.push({
                    subKey,
                    subLabel: `Sub Menu ${sIdx >= 0 ? sIdx + 1 : itemIdx + 1}`,
                    subMenuName,
                    jenis,
                    pengganti: pengganti || "-",
                    uniqueKey: `${subKey}_${jenis}_${itemIdx}`,
                });
            }
        });
    });
    return list;
});

watch(
    configuredAllergiesList,
    (newList) => {
        const activeJenisSet = new Set(newList.map((it) => it.jenis));
        // Bersihkan key akgAlergi yang sudah tidak dikonfigurasi / dihapus oleh user
        Object.keys(akgAlergi.value).forEach((k) => {
            if (!activeJenisSet.has(k)) {
                delete akgAlergi.value[k];
            }
        });

        if (newList.length > 0 && (!selectedAlergiFormulaTab.value || !activeJenisSet.has(selectedAlergiFormulaTab.value))) {
            selectedAlergiFormulaTab.value = newList[0].jenis;
        } else if (newList.length === 0) {
            selectedAlergiFormulaTab.value = "";
        }
        newList.forEach((item) => {
            const j = item.jenis;
            if (!akgAlergi.value[j]) {
                akgAlergi.value[j] = {
                    pk: {
                        energi: 0,
                        protein: 0,
                        lemak: 0,
                        karbohidrat: 0,
                        serat: 0,
                    },
                    pb: {
                        energi: 0,
                        protein: 0,
                        lemak: 0,
                        karbohidrat: 0,
                        serat: 0,
                    },
                };
            }
        });
    },
    { immediate: true, deep: true },
);

const filteredAkgAlergiPayload = computed(() => {
    const activeJenis = new Set(configuredAllergiesList.value.map((it) => it.jenis));
    const result = {};
    activeJenis.forEach((j) => {
        if (akgAlergi.value[j]) {
            result[j] = akgAlergi.value[j];
        }
    });
    return result;
});

function handleSwitchToFormulaTab() {
    if (!validateStep1()) {
        activeManualTab.value = "perencanaan";
        return;
    }
    activeManualTab.value = "formula";
    window.scrollTo({ top: 0, behavior: "smooth" });
}

function handleSavePerencanaanManualAndOpenFormula() {
    if (!validateStep1()) {
        activeManualTab.value = "perencanaan";
        return;
    }

    isSubmitting.value = true;

    const cleanSubMenus = subMenuKeys.value.map((k) =>
        (subMenuKomponen.value[k] || "").trim(),
    );

    const payload = {
        id: isEditMode.value ? editingWoId.value : null,
        uuid: isEditMode.value ? editingWoUuid.value : null,
        nomor_wo: woNo.value,
        tanggal_distribusi: tanggalRencana.value,
        siklus_ke: 1,
        metode_wo: "manual",
        database_pangan: "tkpi2020",
        ...buildMultiMenuPayloadData(),
        sub_menus: cleanSubMenus,
        sub_menu_1: cleanSubMenus[0] || null,
        sub_menu_2: cleanSubMenus[1] || null,
        sub_menu_3: cleanSubMenus[2] || null,
        sub_menu_4: cleanSubMenus[3] || null,
        sub_menu_5: cleanSubMenus[4] || null,
        sub_menu_kategori: subMenuKategori.value,
        sub_menu_alergi: subMenuAlergi.value,
        total_pm: totalPM.value,
        total_pk: totalPK.value,
        total_pb: totalPB.value,
        total_alergi: totalPKAlergi.value + totalPBAlergi.value,
        total_kelompok: kelompokMenerimaAktif.value.length,
        jadwal_operasional: payloadJadwalOperasional.value,
        lanjut_ke_rancang_menu: false,
        tetap_di_halaman: true,
        tab_tujuan: "formula",
        ...(isFromLaporanHarian.value
            ? {
                  return_to: "laporan-harian",
                  return_tanggal: getTargetManualReturnTanggal(),
              }
            : {}),
        akg_pk: akgPk.value,
        akg_pb: akgPb.value,
        akg_alergi: filteredAkgAlergiPayload.value,
        catatan: {
            ...(catatanResep.value ? { catatan_resep: catatanResep.value } : {}),
            jadwal_operasional: payloadJadwalOperasional.value,
            sub_menu_kategori: subMenuKategori.value,
        },
        porsi_tambahan: porsiTambahanPayload.value,
        kelompoks: woKelompokList.value.map((k) => ({
            kelompok_id: k.id,
            menu_key: k.menu_key || "menu_1",
            nama_kelompok: k.nama_kelompok,
            kategori: k.kategori,
            desa_kelurahan: k.desa_kelurahan,
            kecamatan: k.kecamatan,
            is_menerima: k.status_menerima !== false,
            total_penerima: k.total_penerima,
            total_porsi_kecil: k.total_porsi_kecil,
            total_porsi_besar: k.total_porsi_besar,
            porsi_kecil: k.total_porsi_kecil,
            porsi_besar: k.total_porsi_besar,
            rincian: k.rincian || [],
            detail_alergi: k.keterangan_alergi || [],
            keterangan_alergi: k.keterangan_alergi || [],
        })),
        status: isEditMode.value
            ? (props.editWorkOrder?.status === "Draft" ? "Siap Produksi" : (props.editWorkOrder?.status || "Siap Produksi"))
            : "Siap Produksi",
    };

    router.post(route("work-order.store"), payload, {
        preserveScroll: true,
        onSuccess: () => {
            isSubmitting.value = false;
            isNavigationConfirmed.value = true;
            nextTick(() => {
                initialFormSnapshot.value = takeFormSnapshot();
            });
            activeManualTab.value = "formula";
            window.scrollTo({ top: 0, behavior: "smooth" });
            triggerPasteToast("Perencanaan Produksi berhasil disimpan & beralih ke Formula Makanan.");
        },
        onError: (err) => {
            isSubmitting.value = false;
            const msg = Object.values(err)[0] || "Gagal menyimpan Perencanaan Produksi.";
            triggerSubmitError(msg);
        },
    });
}

function handleSavePerencanaanManualComplete() {
    if (!validateStep1()) {
        activeManualTab.value = "perencanaan";
        return;
    }

    const wasFromLaporanHarian = isFromLaporanHarian.value;
    isSubmitting.value = true;

    const cleanSubMenus = subMenuKeys.value.map((k) =>
        (subMenuKomponen.value[k] || "").trim(),
    );

    const payload = {
        id: isEditMode.value ? editingWoId.value : null,
        uuid: isEditMode.value ? editingWoUuid.value : null,
        nomor_wo: woNo.value,
        tanggal_distribusi: tanggalRencana.value,
        siklus_ke: 1,
        metode_wo: "manual",
        database_pangan: "tkpi2020",
        ...buildMultiMenuPayloadData(),
        sub_menus: cleanSubMenus,
        sub_menu_1: cleanSubMenus[0] || null,
        sub_menu_2: cleanSubMenus[1] || null,
        sub_menu_3: cleanSubMenus[2] || null,
        sub_menu_4: cleanSubMenus[3] || null,
        sub_menu_5: cleanSubMenus[4] || null,
        sub_menu_alergi: subMenuAlergi.value,
        total_pm: totalPM.value,
        total_pk: totalPK.value,
        total_pb: totalPB.value,
        total_alergi: totalPKAlergi.value + totalPBAlergi.value,
        total_kelompok: kelompokMenerimaAktif.value.length,
        jadwal_operasional: payloadJadwalOperasional.value,
        lanjut_ke_rancang_menu: false,
        tetap_di_halaman: false,
        tab_tujuan: "perencanaan",
        ...(isFromLaporanHarian.value
            ? {
                  return_to: "laporan-harian",
                  return_tanggal: getTargetManualReturnTanggal(),
              }
            : {}),
        akg_pk: akgPk.value,
        akg_pb: akgPb.value,
        akg_alergi: filteredAkgAlergiPayload.value,
        catatan: {
            ...(catatanResep.value ? { catatan_resep: catatanResep.value } : {}),
            jadwal_operasional: payloadJadwalOperasional.value,
            sub_menu_kategori: subMenuKategori.value,
        },
        porsi_tambahan: porsiTambahanPayload.value,
        kelompoks: woKelompokList.value.map((k) => ({
            kelompok_id: k.id,
            menu_key: k.menu_key || "menu_1",
            nama_kelompok: k.nama_kelompok,
            kategori: k.kategori,
            desa_kelurahan: k.desa_kelurahan,
            kecamatan: k.kecamatan,
            is_menerima: k.status_menerima !== false,
            total_penerima: k.total_penerima,
            total_porsi_kecil: k.total_porsi_kecil,
            total_porsi_besar: k.total_porsi_besar,
            porsi_kecil: k.total_porsi_kecil,
            porsi_besar: k.total_porsi_besar,
            rincian: k.rincian || [],
            detail_alergi: k.keterangan_alergi || [],
            keterangan_alergi: k.keterangan_alergi || [],
        })),
        status: "Siap Produksi",
    };

    router.post(route("work-order.store"), payload, {
        onSuccess: (page) => {
            isSubmitting.value = false;
            isNavigationConfirmed.value = true;
            nextTick(() => {
                initialFormSnapshot.value = takeFormSnapshot();
            });
            if (!page?.props?.flash?.success) {
                triggerSubmitSuccess("Work Order berhasil disimpan!");
            }
            if (wasFromLaporanHarian) {
                return;
            }
            router.visit(route("gizi.rancang-menu-manual"));
        },
        onError: (err) => {
            isSubmitting.value = false;
            const msg = Object.values(err)[0] || "Gagal menyimpan Work Order.";
            triggerSubmitError(msg);
        },
    });
}

// ─── INITIALIZATION / EDIT MODE ───────────────────────────────────────────
function initForm(targetWo = null) {
    if (targetWo) {
        isEditMode.value = true;
        editingWoId.value = targetWo.id;
        editingWoUuid.value = targetWo.uuid || null;
        metodeWo.value = targetWo.metode_wo || "sistem";
        isMetodeWoSelected.value = true; // Mode edit: mode sudah ada dan terkunci
        tanggalRencana.value = targetWo.tanggal_distribusi;
        const cleanedName = cleanInitialMenuName(targetWo.nama_menu, targetWo.nomor_wo);
        namaMenuAktif.value = cleanedName || (targetWo.nama_menu && targetWo.nama_menu !== targetWo.nomor_wo ? targetWo.nama_menu : "");

        const rawMenus =
            Array.isArray(targetWo.menus) && targetWo.menus.length > 0
                ? targetWo.menus
                : targetWo.catatan && typeof targetWo.catatan === "object" && Array.isArray(targetWo.catatan.menus)
                  ? targetWo.catatan.menus
                  : null;
        if (rawMenus && rawMenus.length > 0) {
            menuVariants.value = rawMenus.map((m, idx) => {
                const smArr = Array.isArray(m.sub_menus) ? m.sub_menus : [];
                const maxSm = Math.max(5, smArr.length);
                const smKeys = [];
                const smObj = {};
                for (let i = 0; i < maxSm; i++) {
                    const sk = `sub_menu_${i + 1}`;
                    smKeys.push(sk);
                    smObj[sk] = smArr[i] || "";
                }
                return {
                    menu_key: m.menu_key || `menu_${idx + 1}`,
                    label: m.label || `Menu ${idx + 1}`,
                    nama_menu: m.nama_menu || "",
                    sub_menu_keys: smKeys,
                    sub_menu_kategori: m.sub_menu_kategori || {},
                    sub_menus: smObj,
                    sub_menu_alergi: m.sub_menu_alergi || {},
                    akg_pk: m.akg_pk || { energi: "", protein: "", lemak: "", karbohidrat: "", serat: "" },
                    akg_pb: m.akg_pb || { energi: "", protein: "", lemak: "", karbohidrat: "", serat: "" },
                    akg_alergi: m.akg_alergi || {},
                };
            });
            activeMenuKey.value = menuVariants.value[0].menu_key;
        } else {
            menuVariants.value = [
                {
                    menu_key: "menu_1",
                    label: "Menu 1",
                    nama_menu: namaMenuAktif.value || "",
                    sub_menu_keys: [...subMenuKeys.value],
                    sub_menu_kategori: { ...subMenuKategori.value },
                    sub_menus: { ...subMenuKomponen.value },
                    sub_menu_alergi: {},
                },
            ];
            activeMenuKey.value = "menu_1";
        }

        let rawList = [];
        if (
            Array.isArray(targetWo.sub_menus) &&
            targetWo.sub_menus.length > 0
        ) {
            rawList = targetWo.sub_menus.map((s) =>
                typeof s === "string" ? s : s?.nama || "",
            );
        } else if (typeof targetWo.sub_menus === "string" && targetWo.sub_menus.trim()) {
            try {
                const parsed = JSON.parse(targetWo.sub_menus);
                if (Array.isArray(parsed) && parsed.length > 0) {
                    rawList = parsed.map((s) => (typeof s === "string" ? s : s?.nama || ""));
                }
            } catch (e) {}
        }
        if (rawList.length === 0 || rawList.every((v) => !v)) {
            const fallbackList = [
                targetWo.sub_menu_1 || "",
                targetWo.sub_menu_2 || "",
                targetWo.sub_menu_3 || "",
                targetWo.sub_menu_4 || "",
                targetWo.sub_menu_5 || "",
            ];
            if (fallbackList.some((v) => v)) {
                rawList = fallbackList;
            }
        }
        while (rawList.length < 5) {
            rawList.push("");
        }

        const newKeys = [];
        const newKomponen = {};
        rawList.forEach((val, idx) => {
            const k = `sub_menu_${idx + 1}`;
            newKeys.push(k);
            newKomponen[k] = val;
        });
        subMenuKeys.value = newKeys;
        subMenuKomponen.value = newKomponen;

        let savedKategori = null;
        if (targetWo.catatan && typeof targetWo.catatan === "object") {
            savedKategori = targetWo.catatan.sub_menu_kategori;
        } else if (typeof targetWo.catatan === "string") {
            try {
                const parsed = JSON.parse(targetWo.catatan);
                savedKategori = parsed?.sub_menu_kategori;
            } catch (e) {}
        }
        const newKategori = {};
        newKeys.forEach((k, idx) => {
            newKategori[k] =
                (savedKategori && savedKategori[k]) ||
                DEFAULT_KATEGORI_SEQUENCE[idx] ||
                "Lainnya";
        });
        subMenuKategori.value = newKategori;

        let rawAlergi =
            targetWo.sub_menu_alergi &&
            typeof targetWo.sub_menu_alergi === "object"
                ? targetWo.sub_menu_alergi
                : {};
        if (typeof targetWo.sub_menu_alergi === "string" && targetWo.sub_menu_alergi.trim()) {
            try {
                rawAlergi = JSON.parse(targetWo.sub_menu_alergi);
            } catch (e) {}
        }
        const parsedAlergi = {};
        newKeys.forEach((k) => {
            parsedAlergi[k] = Array.isArray(rawAlergi[k]) ? rawAlergi[k] : [];
        });
        subMenuAlergi.value = parsedAlergi;

        let savedJadwal = null;
        if (
            targetWo.jadwal_operasional &&
            typeof targetWo.jadwal_operasional === "object"
        ) {
            savedJadwal = targetWo.jadwal_operasional;
        } else if (typeof targetWo.jadwal_operasional === "string" && targetWo.jadwal_operasional.trim()) {
            try {
                savedJadwal = JSON.parse(targetWo.jadwal_operasional);
            } catch (e) {}
        } else if (targetWo.catatan && typeof targetWo.catatan === "object") {
            savedJadwal = targetWo.catatan.jadwal_operasional;
        } else if (typeof targetWo.catatan === "string") {
            try {
                const parsed = JSON.parse(targetWo.catatan);
                savedJadwal = parsed?.jadwal_operasional;
            } catch (e) {}
        }
        if (savedJadwal) {
            const rawJ = JSON.parse(JSON.stringify(savedJadwal));
            sesiCount.value = loadSesiCountFromSource(rawJ);
            if (!rawJ.pengolahan_sesi_1 && rawJ.pengolahan) rawJ.pengolahan_sesi_1 = { ...rawJ.pengolahan };
            if (!rawJ.pemorsian_sesi_1 && rawJ.pemorsian) rawJ.pemorsian_sesi_1 = { ...rawJ.pemorsian };
            if (!rawJ.distribusi_sesi_1 && rawJ.distribusi) rawJ.distribusi_sesi_1 = { ...rawJ.distribusi };
            jadwalOperasional.value = {
                ...JSON.parse(JSON.stringify(EMPTY_JADWAL_OPERASIONAL)),
                ...rawJ,
            };
        } else {
            sesiCount.value = {
                pengolahan: 1,
                pemorsian: 1,
                distribusi: 1,
                pengambilan_ompreng: 1,
                pencucian_ompreng: 1,
            };
            resetJadwalOperasionalToEmpty();
        }

        if (
            Array.isArray(targetWo.kelompoks) &&
            targetWo.kelompoks.length > 0
        ) {
            woKelompokList.value = targetWo.kelompoks.map((savedK) => {
                const master =
                    props.kelompokList.find(
                        (k) =>
                            (savedK.kelompok_id && k.id === savedK.kelompok_id) ||
                            (savedK.id && k.id === savedK.id) ||
                            k.nama_kelompok === savedK.nama_kelompok,
                    ) || {};
                const normSaved = {
                    ...master,
                    ...savedK,
                    id: savedK.kelompok_id || savedK.id || master.id,
                    kelompok_id: savedK.kelompok_id || master.id,
                    nama_kelompok: savedK.nama_kelompok || master.nama_kelompok,
                    kategori: savedK.kategori || master.kategori,
                    rincian:
                        Array.isArray(savedK.rincian) && savedK.rincian.length > 0
                            ? savedK.rincian
                            : master.rincian,
                    keterangan_alergi:
                        Array.isArray(savedK.detail_alergi) && savedK.detail_alergi.length > 0
                            ? savedK.detail_alergi
                            : Array.isArray(savedK.keterangan_alergi)
                              ? savedK.keterangan_alergi
                              : master.keterangan_alergi,
                    total_porsi_kecil:
                        savedK.porsi_kecil !== undefined
                            ? Number(savedK.porsi_kecil)
                            : savedK.total_porsi_kecil !== undefined
                              ? Number(savedK.total_porsi_kecil)
                              : master.total_porsi_kecil,
                    total_porsi_besar:
                        savedK.porsi_besar !== undefined
                            ? Number(savedK.porsi_besar)
                            : savedK.total_porsi_besar !== undefined
                              ? Number(savedK.total_porsi_besar)
                              : master.total_porsi_besar,
                    total_penerima:
                        savedK.total_penerima !== undefined
                            ? Number(savedK.total_penerima)
                            : master.total_penerima,
                    status_menerima: savedK.is_menerima !== false,
                    is_menerima: savedK.is_menerima !== false,
                };
                const norm = normalizeKelompokForWo(normSaved);
                norm.status_menerima = savedK.is_menerima !== false;
                return norm;
            });
        } else {
            woKelompokList.value = props.kelompokList.map(
                normalizeKelompokForWo,
            );
        }

        // Load data AKG dan catatan resep untuk WO ini
        akgPk.value = {
            energi: Number(targetWo.akg_pk?.energi) || 0,
            protein: Number(targetWo.akg_pk?.protein) || 0,
            lemak: Number(targetWo.akg_pk?.lemak) || 0,
            karbohidrat: Number(targetWo.akg_pk?.karbohidrat) || 0,
            serat: Number(targetWo.akg_pk?.serat) || 0,
        };
        akgPb.value = {
            energi: Number(targetWo.akg_pb?.energi) || 0,
            protein: Number(targetWo.akg_pb?.protein) || 0,
            lemak: Number(targetWo.akg_pb?.lemak) || 0,
            karbohidrat: Number(targetWo.akg_pb?.karbohidrat) || 0,
            serat: Number(targetWo.akg_pb?.serat) || 0,
        };
        akgAlergi.value =
            targetWo.akg_alergi && typeof targetWo.akg_alergi === "object"
                ? JSON.parse(JSON.stringify(targetWo.akg_alergi))
                : {};
        if (rawMenus && rawMenus.length > 0) {
            loadVariantIntoActiveState(menuVariants.value[0]);
        }
        catatanResep.value =
            typeof targetWo.catatan === "string"
                ? targetWo.catatan
                : targetWo.catatan?.catatan_resep || "";

        if (
            targetWo.porsi_tambahan &&
            typeof targetWo.porsi_tambahan === "object"
        ) {
            const pt = targetWo.porsi_tambahan;
            porsiTambahan.value = {
                organoleptik: {
                    pk:
                        pt.organoleptik?.pk !== undefined &&
                        pt.organoleptik?.pk !== null &&
                        pt.organoleptik?.pk !== ""
                            ? pt.organoleptik.pk
                            : "",
                    pb:
                        pt.organoleptik?.pb !== undefined &&
                        pt.organoleptik?.pb !== null &&
                        pt.organoleptik?.pb !== ""
                            ? pt.organoleptik.pb
                            : "",
                },
                sampel: {
                    pk:
                        pt.sampel?.pk !== undefined &&
                        pt.sampel?.pk !== null &&
                        pt.sampel?.pk !== ""
                            ? pt.sampel.pk
                            : "",
                    pb:
                        pt.sampel?.pb !== undefined &&
                        pt.sampel?.pb !== null &&
                        pt.sampel?.pb !== ""
                            ? pt.sampel.pb
                            : "",
                },
                buffer: {
                    pk:
                        pt.buffer?.pk !== undefined &&
                        pt.buffer?.pk !== null &&
                        pt.buffer?.pk !== ""
                            ? pt.buffer.pk
                            : "",
                    pb:
                        pt.buffer?.pb !== undefined &&
                        pt.buffer?.pb !== null &&
                        pt.buffer?.pb !== ""
                            ? pt.buffer.pb
                            : "",
                },
            };
            organoleptikIsManuallyEdited.value = true;
            bufferIsManuallyEdited.value = true;
        } else {
            organoleptikIsManuallyEdited.value = false;
            bufferIsManuallyEdited.value = false;
            porsiTambahan.value = {
                organoleptik: {
                    pk: "",
                    pb:
                        kelompokMenerimaAktif.value.length > 0
                            ? kelompokMenerimaAktif.value.length * 1
                            : "",
                },
                sampel: { pk: "", pb: "" },
                buffer: {
                    pk: "",
                    pb:
                        kelompokMenerimaAktif.value.length > 0
                            ? kelompokMenerimaAktif.value.length * 1
                            : "",
                },
            };
        }

        // Cek kelengkapan porsi tambahan jika sedang edit WO
        const isValEmpty = (v) =>
            v === "" || v === null || v === undefined || isNaN(Number(v));
        const isPtIncomplete =
            isValEmpty(porsiTambahan.value.organoleptik.pk) ||
            isValEmpty(porsiTambahan.value.organoleptik.pb) ||
            isValEmpty(porsiTambahan.value.sampel.pk) ||
            isValEmpty(porsiTambahan.value.sampel.pb) ||
            isValEmpty(porsiTambahan.value.buffer.pk) ||
            isValEmpty(porsiTambahan.value.buffer.pb);

        if (isPtIncomplete) {
            if (isValEmpty(porsiTambahan.value.organoleptik.pk))
                validationErrors.value.porsi_organoleptik_pk = "Wajib diisi";
            if (isValEmpty(porsiTambahan.value.organoleptik.pb))
                validationErrors.value.porsi_organoleptik_pb = "Wajib diisi";
            if (isValEmpty(porsiTambahan.value.sampel.pk))
                validationErrors.value.porsi_sampel_pk = "Wajib diisi";
            if (isValEmpty(porsiTambahan.value.sampel.pb))
                validationErrors.value.porsi_sampel_pb = "Wajib diisi";
            if (isValEmpty(porsiTambahan.value.buffer.pk))
                validationErrors.value.porsi_buffer_pk = "Wajib diisi";
            if (isValEmpty(porsiTambahan.value.buffer.pb))
                validationErrors.value.porsi_buffer_pb = "Wajib diisi";
            validationErrors.value.porsiTambahan =
                "Porsi Tambahan Produksi pada Work Order ini belum diisi lengkap. Harap lengkapi seluruh field sebelum melanjutkan.";
            activeManualTab.value = "perencanaan";
            nextTick(() => {
                setTimeout(() => {
                    const ptEl = document.getElementById("card-porsi-tambahan");
                    if (ptEl) {
                        ptEl.scrollIntoView({
                            behavior: "smooth",
                            block: "center",
                        });
                        const targetInput =
                            ptEl.querySelector("input.border-rose-400") ||
                            ptEl.querySelector("input[value='']") ||
                            ptEl.querySelector("input");
                        if (
                            targetInput &&
                            typeof targetInput.focus === "function"
                        ) {
                            targetInput.focus();
                        }
                    }
                }, 400);
            });
        } else if (targetWo.metode_wo === "manual") {
            const urlTab =
                typeof window !== "undefined"
                    ? new URLSearchParams(window.location.search).get("tab")
                    : null;
            if (urlTab === "formula") {
                activeManualTab.value = "formula";
            }
        }
    } else {
        isEditMode.value = false;
        editingWoId.value = null;
        editingWoUuid.value = null;
        metodeWo.value = "sistem";
        isMetodeWoSelected.value = false; // Mode baru: wajib diklik oleh user
        activeManualTab.value = "perencanaan";
        tanggalRencana.value = getInitialAvailableDate();
        namaMenuAktif.value = "";
        subMenuKeys.value = [
            "sub_menu_1",
            "sub_menu_2",
            "sub_menu_3",
            "sub_menu_4",
            "sub_menu_5",
        ];
        subMenuKomponen.value = {
            sub_menu_1: "",
            sub_menu_2: "",
            sub_menu_3: "",
            sub_menu_4: "",
            sub_menu_5: "",
        };
        subMenuKategori.value = {
            sub_menu_1: "Karbohidrat",
            sub_menu_2: "Protein Hewani",
            sub_menu_3: "Protein Nabati",
            sub_menu_4: "Serat",
            sub_menu_5: "Buah",
        };
        subMenuAlergi.value = {
            sub_menu_1: [],
            sub_menu_2: [],
            sub_menu_3: [],
            sub_menu_4: [],
            sub_menu_5: [],
        };
        akgPk.value = {
            energi: 0,
            protein: 0,
            lemak: 0,
            karbohidrat: 0,
            serat: 0,
        };
        akgPb.value = {
            energi: 0,
            protein: 0,
            lemak: 0,
            karbohidrat: 0,
            serat: 0,
        };
        akgAlergi.value = {};
        catatanResep.value = "";
        sesiCount.value = {
            pengolahan: 1,
            pemorsian: 1,
            distribusi: 1,
            pengambilan_ompreng: 1,
            pencucian_ompreng: 1,
        };
        resetJadwalOperasionalToEmpty();
        woKelompokList.value = props.kelompokList.map(normalizeKelompokForWo);
        organoleptikIsManuallyEdited.value = false;
        bufferIsManuallyEdited.value = false;
        porsiTambahan.value = {
            organoleptik: {
                pk: "",
                pb:
                    kelompokMenerimaAktif.value.length > 0
                        ? kelompokMenerimaAktif.value.length * 1
                        : "",
            },
            sampel: { pk: "", pb: "" },
            buffer: {
                pk: "",
                pb:
                    kelompokMenerimaAktif.value.length > 0
                        ? kelompokMenerimaAktif.value.length * 1
                        : "",
            },
        };
        validationErrors.value = {};
    }
    nextTick(() => {
        initialFormSnapshot.value = takeFormSnapshot();
    });
}

// ─── TAB DAFTAR WORK ORDER & MODAL MANUAL EDIT DENGAN SINKRONISASI URL UUID ─
const showManualModal = ref(false);
const selectedManualWo = ref(null);

function updateUrlId(id) {
    try {
        const url = new URL(window.location.href);
        if (id) {
            url.searchParams.set("id", id);
        } else {
            url.searchParams.delete("id");
            url.searchParams.delete("uuid");
            url.searchParams.delete("edit_id");
        }
        window.history.replaceState({}, "", url.toString());
    } catch (e) {}
}

function openManualEditor(wo) {
    selectedManualWo.value = wo;
    showManualModal.value = true;
    updateUrlId(wo.uuid || wo.id);
}

function closeManualEditor() {
    showManualModal.value = false;
    selectedManualWo.value = null;
    updateUrlId(null);
}

function handleManualSaved() {
    router.reload({
        only: ["workOrdersList"],
        onSuccess: (page) => {
            if (selectedManualWo.value) {
                const updated = (page.props.workOrdersList || []).find(
                    (w) =>
                        w.id === selectedManualWo.value.id ||
                        w.uuid === selectedManualWo.value.uuid,
                );
                if (updated) {
                    selectedManualWo.value = updated;
                }
            }
        },
    });
}

function openRancangMenuSistem(wo) {
    const targetUuid = wo.uuid || wo.id;
    router.visit(
        route("gizi.rancang-menu", { id: targetUuid, step: "work_order" }),
    );
}

function handleEditPerencanaan(wo) {
    initForm(wo);
    currentTab.value = "perencanaan";
    updateUrlId(wo.uuid || wo.id);
}

const showDeleteWoConfirmModal = ref(false);
const woToDeleteConfirm = ref(null);

function handleDeleteWo(wo) {
    woToDeleteConfirm.value = wo;
    showDeleteWoConfirmModal.value = true;
}

function executeDeleteWoConfirm() {
    if (!woToDeleteConfirm.value) return;
    router.delete(route("work-order.destroy", woToDeleteConfirm.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteWoConfirmModal.value = false;
            woToDeleteConfirm.value = null;
        },
    });
}

function onGlobalWindowClick(e) {
    if (
        showDatePickerPopover.value &&
        datePickerContainerRef.value &&
        !datePickerContainerRef.value.contains(e.target)
    ) {
        showDatePickerPopover.value = false;
    }
}

watch(
    () => props.editWorkOrder,
    (val) => {
        if (val) {
            initForm(val);
            currentTab.value = "perencanaan";
            updateUrlId(val.uuid || val.id);
        }
    },
    { immediate: true },
);

// ─── DIRTY STATE & KONFIRMASI TINGGALKAN HALAMAN (LEAVE CONFIRM) ─────────────
const showLeaveConfirmModal = ref(false);
const pendingNavigation = ref(null);
const isNavigationConfirmed = ref(false);
const initialFormSnapshot = ref(null);

function takeFormSnapshot() {
    return JSON.stringify({
        tanggal: tanggalRencana.value || "",
        metode: metodeWo.value || "sistem",
        namaMenu: (namaMenuAktif.value || "").trim(),
        subMenus: subMenuKeys.value.map((k) =>
            (subMenuKomponen.value[k] || "").trim(),
        ),
        subAlergi: subMenuAlergi.value || {},
        kelompoks: (woKelompokList.value || []).map((k) => ({
            id: k.id,
            menerima: k.status_menerima !== false,
        })),
        jadwal: jadwalOperasional.value || {},
        akgPk: akgPk.value,
        akgPb: akgPb.value,
        akgAlergi: akgAlergi.value,
        catatanResep: catatanResep.value,
        porsiTambahan: porsiTambahan.value,
    });
}

const isFormDirty = computed(() => {
    if (!initialFormSnapshot.value) return false;
    return initialFormSnapshot.value !== takeFormSnapshot();
});

function handleBeforeUnload(e) {
    if (
        isFormDirty.value &&
        !isSubmitting.value &&
        !isNavigationConfirmed.value
    ) {
        e.preventDefault();
        e.returnValue = "";
        return "";
    }
}

function handleKeyDown(e) {
    if (
        isSubmitting.value ||
        isNavigationConfirmed.value ||
        !isFormDirty.value
    ) {
        return;
    }
    const isReloadKey =
        e.key === "F5" ||
        ((e.ctrlKey || e.metaKey) && (e.key === "r" || e.key === "R"));

    if (isReloadKey) {
        e.preventDefault();
        e.stopPropagation();
        pendingNavigation.value = { type: "reload" };
        showLeaveConfirmModal.value = true;
        return;
    }

    const isBackKey = e.altKey && e.key === "ArrowLeft";
    if (isBackKey) {
        e.preventDefault();
        e.stopPropagation();
        pendingNavigation.value = { type: "history_back" };
        showLeaveConfirmModal.value = true;
    }
}

function handlePopState() {
    if (isSubmitting.value || isNavigationConfirmed.value) {
        return;
    }
    if (isFormDirty.value) {
        window.history.pushState(null, "", window.location.href);
        pendingNavigation.value = { type: "history_back" };
        showLeaveConfirmModal.value = true;
    }
}

function handleConfirmLeave() {
    showLeaveConfirmModal.value = false;
    isNavigationConfirmed.value = true;

    if (pendingNavigation.value) {
        const nav = pendingNavigation.value;
        pendingNavigation.value = null;

        if (nav.type === "reload") {
            window.location.reload();
            return;
        }

        if (nav.type === "history_back") {
            router.visit(
                getManualBackDestinationUrl() || route("work-order.daftar"),
            );
            return;
        }

        if (nav.url) {
            router.visit(nav.url, {
                method: nav.method || "get",
                data: nav.data || {},
                replace: nav.replace || false,
                preserveScroll: nav.preserveScroll || false,
                preserveState: nav.preserveState || false,
            });
            return;
        }
    }

    router.visit(getManualBackDestinationUrl() || route("work-order.daftar"));
}

function handleCancelLeave() {
    showLeaveConfirmModal.value = false;
    pendingNavigation.value = null;
}


// ─── SINKRONISASI DENGAN PROPS & URL PARAMETER UUID ─────────────────────────
function syncActiveWo(targetWo) {
    if (targetWo) {
        currentWo.value = targetWo;
        initForm(targetWo);
        metodeWo.value = "manual";
        isMetodeWoSelected.value = true;
        if (targetWo.uuid) {
            updateUrlId(targetWo.uuid);
        }
    } else {
        currentWo.value = null;
        initForm(null);
        updateUrlId(null);
    }
}

watch(
    () => props.activeWorkOrder || props.editWorkOrder,
    (newWo) => {
        if (newWo) {
            syncActiveWo(newWo);
        } else {
            syncActiveWo(null);
        }
    },
    { immediate: true, deep: true }
);

onMounted(() => {
    window.addEventListener("click", onGlobalWindowClick);
    window.addEventListener("beforeunload", handleBeforeUnload);
    window.addEventListener("keydown", handleKeyDown);
    window.addEventListener("popstate", handlePopState, true);

    const urlParams = new URLSearchParams(window.location.search);
    const paramId =
        urlParams.get("id") ||
        urlParams.get("uuid") ||
        urlParams.get("wo_id") ||
        urlParams.get("edit_id");

    let target = props.activeWorkOrder || props.editWorkOrder;
    if (!target && paramId && props.workOrdersList?.length > 0) {
        const cleanParamId = String(paramId).trim().toLowerCase();
        target = props.workOrdersList.find(
            (w) =>
                String(w.id) === cleanParamId ||
                (w.uuid && w.uuid.toLowerCase() === cleanParamId) ||
                (w.nomor_wo && w.nomor_wo.toLowerCase() === cleanParamId)
        );
    }

    if (target) {
        syncActiveWo(target);
    } else {
        currentWo.value = null;
    }
});

onUnmounted(() => {
    window.removeEventListener("click", onGlobalWindowClick);
    window.removeEventListener("beforeunload", handleBeforeUnload);
    window.removeEventListener("keydown", handleKeyDown);
    window.removeEventListener("popstate", handlePopState, true);
});

</script>

<template>
    <div class="space-y-6">
        <div v-if="!hasActiveManualWo" class="space-y-6">
            <div class="bg-white p-6 rounded-3xl border border-slate-200 shadow-2xs space-y-5">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="flex items-center gap-3">
                        <div class="h-10 w-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0 border border-blue-100">
                            <ClipboardList class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm sm:text-base font-black text-slate-900">
                                Pilih Work Order untuk Rancang Menu (Metode Manual)
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Pilih salah satu perencanaan Work Order metode Manual di bawah ini untuk menyusun menu produksi, rincian sub menu, porsi tambahan, dan formulasi makanan.
                            </p>
                        </div>
                    </div>

                    <a
                        href="/work-order"
                        class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-all flex items-center gap-1.5 shadow-xs cursor-pointer"
                    >
                        <Plus class="h-4 w-4" />
                        <span>Buat Work Order Baru (Manual)</span>
                    </a>
                </div>

                <!-- Filter Waktu: Reusable PeriodDateFilterBar -->
                <PeriodDateFilterBar
                    v-model:startDate="woPickerStartDate"
                    v-model:endDate="woPickerEndDate"
                    v-model:mode="woPickerMode"
                    v-model:periodeId="woPickerPeriodeId"
                    v-model:isAllTime="isWoPickerAllTime"
                    :periodes="periodes"
                />

                <!-- Search Bar & Status Summary -->
                <div class="flex items-center justify-between flex-wrap gap-3 pt-4 border-t border-slate-100">
                    <div class="relative flex-1 min-w-[260px] max-w-md">
                        <Search class="h-4 w-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="woPickerSearch"
                            type="text"
                            placeholder="Cari nomor WO, nama menu, atau tanggal..."
                            class="w-full pl-9 pr-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"
                        />
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="px-3 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-800 border border-blue-200">
                            {{ filteredManualWorkOrders.length }} Work Order Manual Tersedia
                        </span>
                    </div>
                </div>

                <!-- Empty State -->
                <div
                    v-if="filteredManualWorkOrders.length === 0"
                    class="py-14 text-center border-2 border-dashed border-slate-200 rounded-3xl p-6 space-y-3"
                >
                    <div class="h-12 w-12 rounded-2xl bg-slate-100 text-slate-400 mx-auto flex items-center justify-center">
                        <FileSpreadsheet class="h-6 w-6" />
                    </div>
                    <div>
                        <h4 class="text-sm font-bold text-slate-800">
                            {{ woPickerSearch ? 'Tidak Ada Work Order yang Sesuai' : 'Belum Ada Work Order Metode Manual' }}
                        </h4>
                        <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">
                            {{ woPickerSearch
                                ? 'Coba ubah kata kunci pencarian Anda untuk menemukan Work Order yang dimaksud.'
                                : 'Anda harus membuat perencanaan Work Order dengan metode Manual terlebih dahulu di menu Work Order sebelum dapat menyusun formulasi gizi mandiri.'
                            }}
                        </p>
                    </div>
                    <div class="pt-2">
                        <a
                            href="/work-order"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 shadow-xs cursor-pointer transition-colors"
                        >
                            <Plus class="h-4 w-4" />
                            <span>Buat Perencanaan Work Order Sekarang</span>
                        </a>
                    </div>
                </div>

                <!-- Grid Work Orders (Manual) -->
                <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 pt-2">
                    <div
                        v-for="wo in filteredManualWorkOrders"
                        :key="wo.id"
                        class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-blue-500 hover:shadow-md transition-all flex flex-col justify-between space-y-4 group"
                    >
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-black text-slate-900 group-hover:text-blue-600 transition-colors">
                                    {{ wo.nomor_wo }}
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-blue-100 text-blue-900 border border-blue-300">
                                        ✏️ Manual
                                    </span>
                                    <span
                                        :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-black',
                                            wo.status === 'Draft'
                                                ? 'bg-slate-100 text-slate-700'
                                                : wo.status?.toLowerCase().includes('ditolak')
                                                ? 'bg-rose-100 text-rose-800'
                                                : 'bg-emerald-100 text-emerald-800',
                                        ]"
                                    >
                                        {{ wo.status || 'Draft' }}
                                    </span>
                                </div>
                            </div>

                            <h4 class="text-sm font-black text-slate-900 leading-snug line-clamp-2">
                                {{ getDisplayMenuTitle(wo) }}
                            </h4>

                            <div class="grid grid-cols-2 gap-2 text-[11px] text-slate-600 pt-2 border-t border-slate-100">
                                <div>
                                    <span class="text-slate-400 block text-[10.5px]">📅 Distribusi:</span>
                                    <strong class="text-slate-800 font-bold block">{{ formatTanggalIndo(wo.tanggal_distribusi) }}</strong>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10.5px]">🎯 Kuota PM:</span>
                                    <strong class="text-slate-800 font-bold block">{{ wo.total_pm || 0 }} Porsi</strong>
                                </div>
                            </div>

                            <!-- Preview Sub Menu tags jika ada -->
                            <div v-if="Array.isArray(wo.sub_menus) && wo.sub_menus.filter(Boolean).length > 0" class="flex flex-wrap gap-1 pt-1">
                                <span
                                    v-for="(sm, smIdx) in wo.sub_menus.filter(Boolean).slice(0, 4)"
                                    :key="smIdx"
                                    class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold"
                                >
                                    {{ sm }}
                                </span>
                                <span
                                    v-if="wo.sub_menus.filter(Boolean).length > 4"
                                    class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 text-[10px] font-bold"
                                >
                                    +{{ wo.sub_menus.filter(Boolean).length - 4 }}
                                </span>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-slate-100">
                            <button
                                type="button"
                                @click="selectWorkOrderForManual(wo)"
                                class="w-full py-2.5 px-3.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-all flex items-center justify-center gap-2 cursor-pointer shadow-xs"
                            >
                                <Utensils class="h-4 w-4" />
                                <span>Pilih & Rancang Menu Manual</span>
                                <ArrowRight class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- 2. JIKA WORK ORDER SUDAH DIPILIH: TAMPILKAN HEADER & FORM PERENCANAAN     -->
        <!-- ========================================================================= -->
        <div v-else class="space-y-6">
            <!-- Top Bar Work Order Terpilih & Tombol Ganti Work Order -->
            <div
                class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-2xs flex items-center justify-between flex-wrap gap-4"
            >
                <div class="flex items-center gap-3.5">
                    <div
                        class="h-11 w-11 rounded-2xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-xs"
                    >
                        <Utensils class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-mono text-xs sm:text-sm font-black text-slate-900">
                                {{ currentWo?.nomor_wo }}
                            </span>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-blue-100 text-blue-900 border border-blue-300">
                                ✏️ MODE MANUAL
                            </span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-[10px] font-black',
                                    currentWo?.status === 'Draft'
                                        ? 'bg-slate-100 text-slate-700'
                                        : currentWo?.status?.toLowerCase().includes('ditolak')
                                        ? 'bg-rose-100 text-rose-800'
                                        : 'bg-emerald-100 text-emerald-800',
                                ]"
                            >
                                {{ currentWo?.status || 'Draft' }}
                            </span>
                        </div>
                        <h4 class="text-xs sm:text-sm font-black text-slate-900 mt-1">
                            {{ namaMenuAktif || getDisplayMenuTitle(currentWo) }}
                            <span v-if="currentWo?.tanggal_distribusi || tanggalRencana" class="font-normal text-slate-500 text-xs ml-1.5">• Distribusi: {{ formatTanggalIndo(currentWo?.tanggal_distribusi || tanggalRencana) }}</span>
                        </h4>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <button
                        v-if="isFromLaporanHarian"
                        type="button"
                        @click="handleKembaliKeLaporanHarianManual"
                        class="px-3.5 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer shadow-2xs"
                        title="Kembali ke halaman Laporan Harian"
                    >
                        <ChevronLeft class="h-3.5 w-3.5" />
                        <span>Kembali ke Laporan Harian</span>
                    </button>

                    <button
                        type="button"
                        @click="handleGantiWorkOrder"
                        class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer shadow-2xs"
                        title="Pilih Work Order lain untuk dirancang"
                    >
                        <RotateCcw class="h-3.5 w-3.5 text-slate-500" />
                        <span>Ganti Work Order</span>
                    </button>
                </div>
            </div>

            <!-- Tab Navigasi Mode Manual: Perencanaan Produksi & Formula Makanan -->
            <div
                v-if="metodeWo === 'manual'"
                class="flex flex-wrap sm:flex-nowrap items-center gap-2 p-1.5 bg-slate-100/90 rounded-2xl border border-slate-200/80 w-full sm:w-fit max-w-full overflow-x-auto"
            >
                <button
                    type="button"
                    @click="activeManualTab = 'perencanaan'"
                    :class="[
                        'px-4 py-2 rounded-xl text-xs font-black transition-all flex items-center gap-2 cursor-pointer shadow-2xs',
                        activeManualTab === 'perencanaan'
                            ? 'bg-blue-600 text-white shadow-xs'
                            : 'bg-white text-slate-700 hover:text-slate-900 hover:bg-slate-50 border border-slate-200/70',
                    ]"
                >
                    <FileText class="h-4 w-4 shrink-0" />
                    <span>Perencanaan Produksi</span>
                </button>
                <button
                    type="button"
                    @click="handleSwitchToFormulaTab"
                    :class="[
                        'px-4 py-2 rounded-xl text-xs font-black transition-all flex items-center gap-2 cursor-pointer shadow-2xs',
                        activeManualTab === 'formula'
                            ? 'bg-blue-600 text-white shadow-xs'
                            : 'bg-white text-slate-700 hover:text-slate-900 hover:bg-slate-50 border border-slate-200/70',
                    ]"
                >
                    <Package class="h-4 w-4 shrink-0" />
                    <span>Formula Makanan</span>
                </button>
            </div>

            <!-- FORM PERENCANAAN PRODUKSI -->
            <div
                v-show="
                    metodeWo === 'sistem' || activeManualTab === 'perencanaan'
                "
                class="space-y-6"
            >
                <Card
                    className="bg-white border-slate-200 shadow-xs overflow-hidden"
                >
                    <CardHeader
                        className="p-4 sm:p-5 border-b border-slate-100 bg-white"
                    >
                        <div
                            class="flex flex-col md:flex-row md:items-center md:justify-between gap-4"
                        >
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <CardTitle
                                        class="text-base sm:text-lg font-black text-slate-900 flex items-center gap-2"
                                    >
                                        <FileSpreadsheet
                                            class="h-5 w-5 text-primary"
                                        />
                                        <span
                                            >Menyusun Perencanaan Produksi</span
                                        >
                                    </CardTitle>
                                </div>
                                <CardDescription
                                    class="text-xs sm:text-sm mt-0.5"
                                >
                                    Penetapan nama menu, rincian sub menu, dan jadwal operasional untuk Work Order.
                                </CardDescription>
                            </div>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <button
                                    v-for="(mv, mIdx) in menuVariants"
                                    :key="mv.menu_key"
                                    type="button"
                                    @click="switchActiveMenu(mv.menu_key)"
                                    :class="[
                                        'inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-[11px] font-black border transition-all cursor-pointer',
                                        activeMenuKey === mv.menu_key
                                            ? 'bg-primary text-white border-primary shadow-2xs'
                                            : 'bg-white text-slate-600 border-slate-200 hover:border-primary/40 hover:text-primary',
                                    ]"
                                >
                                    <span>{{ mv.label || `Menu ${mIdx + 1}` }}</span>
                                    <span
                                        v-if="menuVariants.length > 1"
                                        class="text-[9.5px] opacity-80 font-bold"
                                    >
                                        ({{ getMenuPortionSummary(mv.menu_key).kelompok_count }} KPM)
                                    </span>
                                    <span
                                        v-if="menuVariants.length > 1 && mv.menu_key !== 'menu_1'"
                                        @click.stop="removeMenuVariant(mv.menu_key)"
                                        class="ml-0.5 hover:text-rose-200 font-bold"
                                        title="Hapus varian menu ini"
                                    >
                                        ×
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    @click="addMenuVariant"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-black transition-all cursor-pointer"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Tambah Menu</span>
                                </button>
                            </div>
                        </div>

                        <!-- Switcher Menu di Formula Makanan (jika > 1 menu) -->
                        <div
                            v-if="menuVariants.length > 1"
                            class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between flex-wrap gap-2"
                        >
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <button
                                    v-for="(mv, mIdx) in menuVariants"
                                    :key="mv.menu_key"
                                    type="button"
                                    @click="switchActiveMenu(mv.menu_key)"
                                    :class="[
                                        'px-3 py-1.5 rounded-xl text-xs font-black border transition-all cursor-pointer flex items-center gap-2',
                                        activeMenuKey === mv.menu_key
                                            ? 'bg-primary text-white border-primary shadow-xs'
                                            : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-primary/40',
                                    ]"
                                >
                                    <span>{{ mv.label || `Menu ${mIdx + 1}` }}: {{ (activeMenuKey === mv.menu_key ? namaMenuAktif : mv.nama_menu) || 'Belum dinamai' }}</span>
                                    <span
                                        class="px-1.5 py-0.5 rounded-md text-[10px] font-bold"
                                        :class="activeMenuKey === mv.menu_key ? 'bg-white/20 text-white' : 'bg-white text-slate-600 border border-slate-200'"
                                    >
                                        {{ getMenuPortionSummary(mv.menu_key).total_pm }} PM
                                    </span>
                                </button>
                            </div>
                            <span class="text-[11px] font-semibold text-slate-500">
                                Input kandungan gizi terpisah untuk masing-masing menu.
                            </span>
                        </div>
                    </CardHeader>
                    <CardContent className="p-5 sm:p-6 space-y-6">
                        <!-- Form Identitas Perencanaan Produksi (1 Baris Bagi 3) -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                            <!-- Kolom 1: No. Perencanaan Produksi -->
                            <div class="space-y-1.5">
                                <div
                                    class="flex items-center justify-between gap-1 min-h-[22px]"
                                >
                                    <label
                                        class="text-xs font-bold text-slate-700 block truncate"
                                    >
                                        No. Perencanaan Produksi
                                    </label>
                                </div>
                                <input
                                    type="text"
                                    :value="woNo"
                                    readonly
                                    disabled
                                    class="w-full h-11 text-xs font-black text-slate-800 rounded-xl border border-slate-200 bg-slate-100/80 px-3.5 flex items-center cursor-not-allowed select-all shadow-2xs"
                                    title="Nomor Perencanaan Produksi otomatis mengacu pada tanggal distribusi kalender menu"
                                />
                            </div>

                            <!-- Kolom 2: Tanggal Distribusi Menu -->
                            <div
                                class="space-y-1.5"
                                ref="datePickerContainerRef"
                            >
                                <div
                                    class="flex items-center justify-between gap-1 min-h-[22px]"
                                >
                                    <label
                                        class="text-xs font-bold text-slate-700 block truncate"
                                    >
                                        Tanggal Distribusi Menu
                                        <span class="text-rose-500">*</span>
                                    </label>
                                    <div
                                        class="flex items-center gap-1.5 shrink-0 text-[10.5px] font-bold"
                                    >
                                        <button
                                            type="button"
                                            @click="setTanggalHariIni"
                                            :class="
                                                isTodayTaken
                                                    ? 'text-slate-400 cursor-not-allowed line-through'
                                                    : 'text-primary hover:underline cursor-pointer'
                                            "
                                            :title="
                                                isTodayTaken
                                                    ? `Hari ini sudah ada WO: ${getTakenWoInfo(todayStr.value)?.nama_menu}`
                                                    : 'Pilih Tanggal Hari Ini'
                                            "
                                        >
                                            Hari Ini
                                        </button>
                                        <span class="text-slate-300">•</span>
                                        <button
                                            type="button"
                                            @click="setTanggalBesok"
                                            :class="
                                                isTomorrowTaken
                                                    ? 'text-slate-400 cursor-not-allowed line-through'
                                                    : 'text-primary hover:underline cursor-pointer'
                                            "
                                            :title="
                                                isTomorrowTaken
                                                    ? `Besok sudah ada WO: ${getTakenWoInfo(tomorrowStr.value)?.nama_menu}`
                                                    : 'Pilih Tanggal Besok'
                                            "
                                        >
                                            Besok
                                        </button>
                                    </div>
                                </div>

                                <div class="relative">
                                    <button
                                        type="button"
                                        @click="toggleDatePickerPopover"
                                        class="w-full h-11 flex items-center justify-between gap-2 text-xs font-semibold rounded-xl border px-3.5 bg-white cursor-pointer transition-colors shadow-2xs hover:border-blue-400 text-left"
                                        :class="[
                                            validationErrors.tanggalRencana ||
                                            currentDateConflict
                                                ? 'border-rose-400 ring-2 ring-rose-200 bg-rose-50/30 text-rose-950'
                                                : 'border-slate-300 text-slate-800',
                                        ]"
                                        title="Klik untuk membuka kalender pemilihan tanggal"
                                    >
                                        <div
                                            class="flex items-center gap-2 truncate"
                                        >
                                            <Calendar
                                                class="h-4 w-4 shrink-0"
                                                :class="
                                                    currentDateConflict
                                                        ? 'text-rose-600'
                                                        : 'text-blue-700'
                                                "
                                                aria-hidden="true"
                                            />
                                            <span
                                                class="font-bold truncate"
                                            >
                                                {{
                                                    formatTanggalIndo(
                                                        tanggalRencana,
                                                    )
                                                }}
                                            </span>
                                            <span
                                                class="text-xs text-slate-600 font-mono hidden sm:inline"
                                            >
                                                ({{ tanggalRencana }})
                                            </span>
                                        </div>
                                        <div
                                            class="flex items-center gap-1.5 shrink-0"
                                        >
                                            <span
                                                v-if="currentDateConflict"
                                                class="text-xs font-bold px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 border border-rose-300"
                                            >
                                                Sudah Ada WO
                                            </span>
                                            <span
                                                v-else
                                                class="text-xs font-semibold px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-300"
                                            >
                                                Tersedia
                                            </span>
                                            <ChevronDown
                                                class="h-3.5 w-3.5 text-slate-600 transition-transform duration-200"
                                                :class="
                                                    showDatePickerPopover
                                                        ? 'rotate-180 text-blue-700'
                                                        : ''
                                                "
                                                aria-hidden="true"
                                            />
                                        </div>
                                    </button>

                                    <input
                                        type="date"
                                        v-model="tanggalRencana"
                                        @change="onNativeDateChange"
                                        class="sr-only"
                                        aria-label="Pilih tanggal distribusi"
                                    />

                                    <div
                                        v-if="showDatePickerPopover"
                                        class="absolute z-50 top-full left-0 mt-2 w-[calc(100vw-2.5rem)] max-w-[350px] sm:w-[350px] bg-white rounded-2xl shadow-lg border border-slate-200 p-4 space-y-3"
                                    >
                                        <div
                                            class="flex items-center justify-between pb-2 border-b border-slate-100"
                                        >
                                            <button
                                                type="button"
                                                aria-label="Bulan sebelumnya"
                                                @click.stop="prevPickerMonth"
                                                class="p-2 rounded-lg hover:bg-slate-100 text-slate-700 transition-colors cursor-pointer"
                                                title="Bulan Sebelumnya"
                                            >
                                                <ChevronLeft class="h-4 w-4" aria-hidden="true" />
                                            </button>
                                            <div
                                                class="text-xs font-bold text-slate-800"
                                            >
                                                {{ pickerMonthLabel }}
                                            </div>
                                            <button
                                                type="button"
                                                aria-label="Bulan berikutnya"
                                                @click.stop="nextPickerMonth"
                                                class="p-2 rounded-lg hover:bg-slate-100 text-slate-700 transition-colors cursor-pointer"
                                                title="Bulan Berikutnya"
                                            >
                                                <ChevronRight class="h-4 w-4" aria-hidden="true" />
                                            </button>
                                        </div>

                                        <!-- Nama Hari (Sen - Min) -->
                                        <div
                                            class="grid grid-cols-7 gap-1 text-center text-[10.5px] font-bold text-slate-500 uppercase"
                                        >
                                            <span class="py-1">Sen</span>
                                            <span class="py-1">Sel</span>
                                            <span class="py-1">Rab</span>
                                            <span class="py-1">Kam</span>
                                            <span class="py-1">Jum</span>
                                            <span class="py-1 text-amber-600"
                                                >Sab</span
                                            >
                                            <span class="py-1 text-rose-600"
                                                >Min</span
                                            >
                                        </div>

                                        <!-- Grid Tanggal -->
                                        <div
                                            class="grid grid-cols-7 gap-1 text-center"
                                        >
                                            <button
                                                v-for="(
                                                    day, dIdx
                                                ) in pickerCalendarDays"
                                                :key="
                                                    'picker-day-' +
                                                    dIdx +
                                                    '-' +
                                                    day.dateStr
                                                "
                                                type="button"
                                                @click.stop="
                                                    handleSelectPickerDate(day)
                                                "
                                                :disabled="day.isTaken"
                                                :title="
                                                    day.isTaken
                                                        ? `SUDAH ADA WO: ${day.takenInfo.nama_menu} (${day.takenInfo.nomor_wo} - Status: ${day.takenInfo.status})`
                                                        : `Pilih tanggal ${day.dateStr}`
                                                "
                                                class="h-9 relative rounded-xl text-xs font-bold transition flex flex-col items-center justify-center select-none"
                                                :class="[
                                                    day.isTaken
                                                        ? 'bg-rose-50/90 border border-rose-300 text-rose-600 cursor-not-allowed opacity-80'
                                                        : day.isSelected
                                                          ? 'bg-primary text-white font-extrabold shadow-md ring-2 ring-primary/40'
                                                          : day.isToday
                                                            ? 'border border-primary text-primary hover:bg-primary/10 cursor-pointer'
                                                            : day.isCurrentMonth
                                                              ? 'text-slate-800 hover:bg-slate-100 cursor-pointer'
                                                              : 'text-slate-300 hover:bg-slate-50 cursor-pointer',
                                                ]"
                                            >
                                                <span
                                                    :class="
                                                        day.isTaken
                                                            ? 'line-through text-rose-500 text-[11px]'
                                                            : ''
                                                    "
                                                >
                                                    {{ day.dayNumber }}
                                                </span>

                                                <!-- Indikator Tag Jika Sudah Ada WO -->
                                                <span
                                                    v-if="day.isTaken"
                                                    class="text-[7.5px] font-black text-rose-700 leading-none tracking-tighter"
                                                >
                                                    WO ADA
                                                </span>
                                                <!-- Dot jika hari ini dan belum dipilih -->
                                                <span
                                                    v-else-if="
                                                        day.isToday &&
                                                        !day.isSelected
                                                    "
                                                    class="h-1 w-1 rounded-full bg-primary mt-0.5"
                                                ></span>
                                            </button>
                                        </div>

                                        <!-- Legenda & Keterangan Popover -->
                                        <div
                                            class="pt-2.5 border-t border-slate-100 space-y-2"
                                        >
                                            <div
                                                class="flex items-center justify-between text-[10px] text-slate-500 font-semibold px-0.5"
                                            >
                                                <div
                                                    class="flex items-center gap-1.5"
                                                >
                                                    <span
                                                        class="h-2.5 w-2.5 rounded bg-rose-100 border border-rose-300 ring-1 ring-rose-200"
                                                    ></span>
                                                    <span
                                                        >Sudah Ada WO
                                                        (Terkunci)</span
                                                    >
                                                </div>
                                                <div
                                                    class="flex items-center gap-1.5"
                                                >
                                                    <span
                                                        class="h-2.5 w-2.5 rounded bg-primary"
                                                    ></span>
                                                    <span>Terpilih</span>
                                                </div>
                                                <div
                                                    class="flex items-center gap-1.5"
                                                >
                                                    <span
                                                        class="h-2.5 w-2.5 rounded bg-white border border-slate-300"
                                                    ></span>
                                                    <span>Tersedia</span>
                                                </div>
                                            </div>
                                            <p
                                                class="text-[9.5px] text-slate-400 leading-tight"
                                            >
                                                * 1 tanggal hanya diperbolehkan
                                                1 Work Order (termasuk status
                                                Draft).
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Pesan Peringatan Jika Tanggal Sudah Dipakai (Conflict Alert) -->
                                <div
                                    v-if="currentDateConflict"
                                    class="p-2.5 bg-rose-50 border border-rose-300 rounded-xl text-xs text-rose-800 space-y-1 mt-1.5 shadow-2xs"
                                >
                                    <div
                                        class="font-extrabold flex items-center gap-1.5 text-rose-900"
                                    >
                                        <AlertTriangle
                                            class="h-4 w-4 text-rose-600 shrink-0"
                                        />
                                        <span
                                            >Tanggal Ini Sudah Memiliki Work
                                            Order!</span
                                        >
                                    </div>
                                    <p
                                        class="text-[11px] leading-relaxed text-rose-700"
                                    >
                                        Tanggal
                                        <strong>{{
                                            formatTanggalIndo(tanggalRencana)
                                        }}</strong>
                                        sudah digunakan untuk menu
                                        <strong
                                            >"{{
                                                currentDateConflict.nama_menu
                                            }}"</strong
                                        >
                                        (Nomor:
                                        {{ currentDateConflict.nomor_wo }} •
                                        Status:
                                        <span class="uppercase font-bold">{{
                                            currentDateConflict.status
                                        }}</span
                                        >).
                                        <strong
                                            >Hanya boleh 1 Work Order per
                                            tanggal (termasuk status
                                            Draft).</strong
                                        >
                                        Silakan pilih tanggal lain yang masih
                                        tersedia.
                                    </p>
                                </div>

                                <!-- Error Message jika ada validation error lain -->
                                <p
                                    v-if="
                                        validationErrors.tanggalRencana &&
                                        !currentDateConflict
                                    "
                                    class="text-[11px] text-rose-600 font-semibold mt-1 flex items-center gap-1"
                                >
                                    <AlertCircle class="h-3.5 w-3.5 shrink-0" />
                                    <span>{{
                                        validationErrors.tanggalRencana
                                    }}</span>
                                </p>
                            </div>

                            <!-- Kolom 3: Nama Menu Produksi MBG (Multi-Menu Selector) -->
                            <div class="space-y-1.5">
                                <div
                                    class="flex items-center justify-between gap-1 min-h-[22px]"
                                >
                                    <label
                                        class="text-xs font-bold text-slate-700 truncate"
                                    >
                                        Nama Menu Produksi
                                        <span v-if="menuVariants.length > 1" class="text-primary">({{ menuVariants.find(m => m.menu_key === activeMenuKey)?.label || 'Menu 1' }})</span>
                                        <span class="text-rose-500">*</span>
                                    </label>
                                    <button
                                        type="button"
                                        @click="handleGunakanContoh"
                                        class="text-[10.5px] font-bold text-primary hover:underline flex items-center gap-1 cursor-pointer shrink-0 truncate max-w-[150px]"
                                        title="Gunakan Contoh"
                                    >
                                        <FileText
                                            class="h-3 w-3 shrink-0 text-amber-600"
                                        />
                                        <span class="truncate"
                                            >Gunakan Contoh</span
                                        >
                                    </button>
                                </div>
                                <input
                                    type="text"
                                    v-model="namaMenuAktif"
                                    @input="clearError('namaMenuAktif')"
                                    required
                                    placeholder="Contoh: Mujair Nyat-Nyat Kintamani"
                                    :class="[
                                        'w-full h-11 text-xs font-bold text-slate-900 rounded-xl border px-3.5 bg-white shadow-2xs transition-all',
                                        validationErrors.namaMenuAktif
                                            ? 'border-rose-400 ring-1 ring-rose-300 bg-rose-50/20'
                                            : 'border-slate-300 focus:ring-primary focus:border-primary',
                                    ]"
                                />
                                <p
                                    v-if="validationErrors.namaMenuAktif"
                                    class="text-[11px] text-rose-600 font-semibold mt-1 flex items-center gap-1"
                                >
                                    <AlertCircle class="h-3.5 w-3.5 shrink-0" />
                                    <span>{{
                                        validationErrors.namaMenuAktif
                                    }}</span>
                                </p>
                                <!-- Real-time Warning Alergi pada Nama Menu Utama -->
                                <div
                                    v-if="detectedAllergensMenuUtama.length > 0"
                                    class="flex flex-wrap items-center gap-1.5 pt-1"
                                >
                                    <span
                                        class="text-[10.5px] font-extrabold text-slate-700 flex items-center gap-1"
                                    >
                                        <AlertTriangle
                                            class="h-3.5 w-3.5 text-amber-600 shrink-0"
                                        />
                                        <span>Alergen PM Terdeteksi:</span>
                                    </span>
                                    <span
                                        v-for="al in detectedAllergensMenuUtama"
                                        :key="al.jenis"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100/90 text-slate-800 border border-amber-300 text-[10.5px] font-bold shadow-2xs"
                                    >
                                        ⚠️ {{ al.jenis }} ({{ al.total_pm }} PM)
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Rincian Sub Menu Komponen Gizi (Sub Menu 1 s.d. Sub Menu 5) -->
                        <div
                            class="p-4 rounded-2xl bg-white border border-slate-200 space-y-3"
                        >
                            <div
                                class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-1 sm:pb-0"
                            >
                                <div class="flex items-center gap-2">
                                    <div
                                        class="h-6 w-6 rounded-lg bg-primary/10 text-primary flex items-center justify-center font-bold text-xs shrink-0"
                                    >
                                        ✦
                                    </div>
                                    <div>
                                        <h4
                                            class="text-xs font-black text-slate-900"
                                        >
                                            Rincian Sub Menu
                                        </h4>
                                        <p class="text-[10.5px] text-slate-500">
                                            Input rincian untuk masing-masing
                                            Sub Menu (minimal 5 Sub Menu).
                                        </p>
                                    </div>
                                </div>
                                <div
                                    class="flex items-center gap-2 w-full sm:w-auto"
                                >
                                    <button
                                        type="button"
                                        @click="handleQuickPasteButtonClick"
                                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3 py-2 sm:py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all cursor-pointer shadow-2xs border border-slate-200 hover:border-slate-300 whitespace-nowrap shrink-0"
                                        title="Tempel list dari Excel, Word, Notepad, atau teks lainnya"
                                    >
                                        <ClipboardPaste
                                            class="h-3.5 w-3.5 text-primary shrink-0"
                                        />
                                        <span>Tempel List</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="addSubMenu"
                                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3 py-2 sm:py-1.5 rounded-xl bg-primary/10 hover:bg-primary/20 text-primary text-xs font-black transition-all cursor-pointer shadow-2xs border border-primary/20 whitespace-nowrap shrink-0"
                                        title="Tambah Sub Menu Baru"
                                    >
                                        <Plus class="h-3.5 w-3.5 shrink-0" />
                                        <span>Tambah Sub Menu</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Banner Real-time Deteksi Alergi PM -->
                            <div
                                v-if="realTimeAllergyAlerts.length > 0"
                                class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 text-slate-800 space-y-2.5 text-xs shadow-2xs transition-all duration-300"
                            >
                                <div
                                    class="flex items-center justify-between flex-wrap gap-2"
                                >
                                    <div
                                        class="flex items-center gap-1.5 font-black text-slate-800 text-xs"
                                    >
                                        <ShieldAlert
                                            class="h-4 w-4 text-amber-600 shrink-0"
                                        />
                                        <span
                                            >Peringatan: Terdeteksi
                                            {{ realTimeAllergyAlerts.length }}
                                            Sub Menu Mengandung Bahan Alergi
                                            PM</span
                                        >
                                    </div>
                                    <span
                                        class="text-xs font-semibold text-slate-800 bg-amber-100 px-2 py-0.5 rounded-md border border-amber-200 shrink-0"
                                    >
                                        Deteksi Alergi Langsung
                                    </span>
                                </div>
                                <div class="space-y-2">
                                    <div
                                        v-for="(
                                            al, alIdx
                                        ) in realTimeAllergyAlerts"
                                        :key="alIdx"
                                        class="p-2.5 sm:px-3 sm:py-2 rounded-xl border bg-white shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
                                        :class="
                                            al.hasReplacement
                                                ? 'border-emerald-300 bg-emerald-50/30'
                                                : 'border-rose-300 bg-rose-50/30'
                                        "
                                    >
                                        <div
                                            class="flex flex-wrap items-center gap-1.5 sm:gap-2 text-xs min-w-0"
                                        >
                                            <span
                                                class="font-bold text-slate-900 bg-slate-100 px-2 py-0.5 rounded-md text-xs shrink-0"
                                            >
                                                {{ al.subLabel }}
                                            </span>
                                            <span
                                                class="font-bold text-slate-800 text-xs truncate max-w-[150px] sm:max-w-none"
                                            >
                                                "{{ al.menuName }}"
                                            </span>
                                            <span
                                                class="text-slate-600 font-bold shrink-0"
                                                aria-hidden="true"
                                                >/</span
                                            >
                                            <span
                                                class="font-extrabold text-rose-700 bg-rose-100/70 border border-rose-200 px-2 py-0.5 rounded-md text-[10.5px] shrink-0"
                                            >
                                                {{
                                                    formatAllergenDisplay(
                                                        al.allergen,
                                                    )
                                                }}
                                                ({{ al.totalPm }} PM)
                                            </span>
                                        </div>

                                        <!-- Bagian Kanan/Bawah: Menu Pengganti -->
                                        <div
                                            class="flex items-center justify-end shrink-0 pt-1.5 sm:pt-0 border-t sm:border-t-0 border-slate-100"
                                        >
                                            <span
                                                v-if="al.hasReplacement"
                                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1 text-emerald-800 font-extrabold text-[10.5px] bg-emerald-100/80 px-2.5 py-1 rounded-lg border border-emerald-300 shadow-2xs"
                                            >
                                                <Check
                                                    class="h-3 w-3 text-emerald-600 shrink-0"
                                                />
                                                <span
                                                    >Pengganti:
                                                    <strong>{{
                                                        al.replacementName
                                                    }}</strong></span
                                                >
                                            </span>
                                            <button
                                                v-else
                                                type="button"
                                                @click="
                                                    addPenggantiAlergiWithPreset(
                                                        al.subKey,
                                                        al.allergen,
                                                    )
                                                "
                                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1 text-rose-700 hover:text-white font-extrabold text-[11px] bg-white hover:bg-rose-600 px-3 py-1.5 rounded-lg border border-rose-300 hover:border-rose-600 shadow-2xs cursor-pointer transition-colors"
                                                title="Tambahkan menu pengganti sekarang"
                                            >
                                                <Plus
                                                    class="h-3.5 w-3.5 shrink-0"
                                                />
                                                <span
                                                    >Tambah Menu Pengganti</span
                                                >
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-3 items-start">
                                <div
                                    v-for="(subKey, sIdx) in subMenuKeys"
                                    :key="subKey"
                                    class="space-y-2 bg-white p-2.5 rounded-xl border shadow-2xs flex flex-col h-fit transition-all flex-1 min-w-[200px] basis-[200px]"
                                    :class="
                                        validationErrors[subKey]
                                            ? 'border-rose-400 bg-rose-50/20'
                                            : 'border-slate-200'
                                    "
                                >
                                    <div class="space-y-1">
                                        <div
                                            class="flex items-center justify-between"
                                        >
                                            <label
                                                class="text-[11px] font-black text-slate-800 flex items-center gap-1.5"
                                            >
                                                <span
                                                    class="h-2 w-2 rounded-full"
                                                    :class="
                                                        sIdx < 5
                                                            ? 'bg-slate-700'
                                                            : 'bg-primary'
                                                    "
                                                ></span>
                                                <span
                                                    >Sub Menu {{ sIdx + 1 }}
                                                    <strong
                                                        class="text-rose-500"
                                                        >*</strong
                                                    ></span
                                                >
                                            </label>

                                            <!-- Tombol Hapus jika lebih dari 5 sub menu -->
                                            <button
                                                v-if="subMenuKeys.length > 5"
                                                type="button"
                                                @click="removeSubMenu(sIdx)"
                                                class="p-1 rounded-md text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                                :title="`Hapus Sub Menu ${sIdx + 1}`"
                                            >
                                                <Trash2 class="h-3.5 w-3.5" />
                                            </button>
                                        </div>

                                        <!-- Dropdown Kategori Sub Menu -->
                                        <div>
                                            <select
                                                v-model="subMenuKategori[subKey]"
                                                class="w-full text-[11px] font-bold px-2 py-1.5 rounded-lg border border-slate-200 bg-slate-50/80 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-primary focus:border-primary text-slate-700 transition cursor-pointer"
                                            >
                                                <option
                                                    v-for="kat in KATEGORI_SUB_MENU_OPTIONS"
                                                    :key="kat"
                                                    :value="kat"
                                                >
                                                    {{ kat }}
                                                </option>
                                            </select>
                                        </div>

                                        <input
                                            type="text"
                                            v-model="subMenuKomponen[subKey]"
                                            @input="clearError(subKey)"
                                            @paste="
                                                handlePasteSubMenu($event, sIdx)
                                            "
                                            :placeholder="
                                                getSubMenuDefaultPlaceholder(
                                                    sIdx,
                                                    subMenuKategori[subKey],
                                                )
                                            "
                                            :class="[
                                                'w-full text-xs font-semibold rounded-lg border p-2',
                                                validationErrors[subKey]
                                                    ? 'border-rose-400 ring-1 ring-rose-300 bg-rose-50/20'
                                                    : 'border-slate-200 focus:ring-primary focus:border-primary bg-white',
                                            ]"
                                        />
                                        <p
                                            v-if="validationErrors[subKey]"
                                            class="text-[10px] text-rose-600 font-semibold mt-1 flex items-center gap-0.5"
                                        >
                                            <AlertCircle
                                                class="h-3 w-3 shrink-0"
                                            />
                                            <span>{{
                                                validationErrors[subKey]
                                            }}</span>
                                        </p>

                                        <!-- Warning Realtime Alergi Sub Menu -->
                                        <div
                                            v-if="
                                                detectedAllergensPerSubMenu[
                                                    subKey
                                                ] &&
                                                detectedAllergensPerSubMenu[
                                                    subKey
                                                ].length > 0
                                            "
                                            class="p-1.5 rounded-lg bg-white border border-slate-200 text-slate-800 space-y-1 text-[10px]"
                                        >
                                            <div
                                                class="flex items-center gap-1 font-extrabold text-slate-800"
                                            >
                                                <AlertTriangle
                                                    class="h-3 w-3 text-amber-600 shrink-0"
                                                />
                                                <span
                                                    >Alergi PM Terdeteksi:</span
                                                >
                                            </div>
                                            <div
                                                v-for="al in detectedAllergensPerSubMenu[
                                                    subKey
                                                ]"
                                                :key="al.jenis"
                                                class="flex items-center justify-between gap-1 text-[9.5px] leading-tight text-slate-800"
                                            >
                                                <span
                                                    >⚠️
                                                    <strong
                                                        >{{
                                                            al.total_pm
                                                        }}
                                                        PM</strong
                                                    >
                                                    alergi
                                                    <strong>{{
                                                        al.jenis
                                                    }}</strong></span
                                                >
                                                <button
                                                    type="button"
                                                    @click="
                                                        addPenggantiAlergiWithPreset(
                                                            subKey,
                                                            al.jenis,
                                                        )
                                                    "
                                                    class="text-slate-700 font-bold hover:underline cursor-pointer shrink-0"
                                                    title="Tambah opsi pengganti untuk alergi ini"
                                                >
                                                    + Tambah
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Opsi Menu Pengganti Alergi -->
                                    <div
                                        class="pt-2 border-t border-slate-100 space-y-1.5"
                                    >
                                        <div
                                            class="flex items-center justify-between"
                                        >
                                            <span
                                                class="text-[10px] font-bold text-slate-500 flex items-center gap-1"
                                            >
                                                <span>🛡️ Alergi:</span>
                                                <span
                                                    v-if="
                                                        subMenuAlergi[subKey] &&
                                                        subMenuAlergi[subKey]
                                                            .length > 0
                                                    "
                                                    class="text-rose-600 font-extrabold"
                                                    >({{
                                                        subMenuAlergi[subKey]
                                                            .length
                                                    }})</span
                                                >
                                            </span>
                                            <button
                                                type="button"
                                                @click="
                                                    addPenggantiAlergi(subKey)
                                                "
                                                class="text-[10px] font-bold text-slate-600 hover:text-slate-900 hover:underline flex items-center gap-0.5 cursor-pointer"
                                                title="Tambah menu pengganti jika ada PM alergi"
                                            >
                                                <Plus class="h-3 w-3" />
                                                <span>Pengganti</span>
                                            </button>
                                        </div>

                                        <div
                                            v-for="(
                                                alItem, alIdx
                                            ) in subMenuAlergi[subKey]"
                                            :key="alIdx"
                                            class="p-1.5 rounded-lg border space-y-1 transition-all"
                                            :class="
                                                validationErrors[
                                                    'alergi_' +
                                                        subKey +
                                                        '_' +
                                                        alIdx +
                                                        '_jenis'
                                                ] ||
                                                validationErrors[
                                                    'alergi_' +
                                                        subKey +
                                                        '_' +
                                                        alIdx +
                                                        '_menu'
                                                ]
                                                    ? 'bg-rose-50 border-rose-400 ring-1 ring-rose-300'
                                                    : 'bg-white border-slate-200'
                                            "
                                        >
                                            <div
                                                class="flex items-center gap-1"
                                            >
                                                <select
                                                    v-model="
                                                        alItem.jenis_alergi
                                                    "
                                                    @change="
                                                        clearError(
                                                            'alergi_' +
                                                                subKey +
                                                                '_' +
                                                                alIdx +
                                                                '_jenis',
                                                        )
                                                    "
                                                    :class="[
                                                        'w-full text-[10.5px] font-bold rounded py-0.5 px-1.5 focus:ring-1 bg-white',
                                                        validationErrors[
                                                            'alergi_' +
                                                                subKey +
                                                                '_' +
                                                                alIdx +
                                                                '_jenis'
                                                        ]
                                                            ? 'border border-rose-400 text-rose-900 focus:ring-rose-400'
                                                            : 'border border-slate-200 text-slate-900 focus:ring-primary focus:border-primary',
                                                    ]"
                                                >
                                                    <option value="" disabled>
                                                        -- Pilih Jenis Alergi
                                                        (Wajib) --
                                                    </option>
                                                    <option
                                                        v-for="opt in masterAlergenOptions"
                                                        :key="opt.value"
                                                        :value="opt.value"
                                                    >
                                                        {{ opt.label }}
                                                    </option>
                                                </select>
                                                <button
                                                    type="button"
                                                    aria-label="Hapus opsi alergi"
                                                    @click="
                                                        removePenggantiAlergi(
                                                            subKey,
                                                            alIdx,
                                                        )
                                                    "
                                                    class="h-6 w-6 shrink-0 rounded bg-white hover:bg-rose-100 text-rose-700 border border-rose-200 flex items-center justify-center cursor-pointer"
                                                    title="Hapus opsi ini"
                                                >
                                                    <Trash2
                                                        class="h-3 w-3"
                                                        aria-hidden="true"
                                                    />
                                                </button>
                                            </div>
                                            <p
                                                v-if="
                                                    validationErrors[
                                                        'alergi_' +
                                                            subKey +
                                                            '_' +
                                                            alIdx +
                                                            '_jenis'
                                                    ]
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold flex items-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span>{{
                                                    validationErrors[
                                                        "alergi_" +
                                                            subKey +
                                                            "_" +
                                                            alIdx +
                                                            "_jenis"
                                                    ]
                                                }}</span>
                                            </p>

                                            <input
                                                type="text"
                                                v-model="alItem.menu_pengganti"
                                                @input="
                                                    clearError(
                                                        'alergi_' +
                                                            subKey +
                                                            '_' +
                                                            alIdx +
                                                            '_menu',
                                                    )
                                                "
                                                placeholder="Menu pengganti (wajib)..."
                                                :class="[
                                                    'w-full text-[10.5px] font-medium text-slate-800 bg-white rounded py-0.5 px-1.5 focus:ring-1 placeholder:text-slate-400',
                                                    validationErrors[
                                                        'alergi_' +
                                                            subKey +
                                                            '_' +
                                                            alIdx +
                                                            '_menu'
                                                    ]
                                                        ? 'border border-rose-400 focus:ring-rose-400'
                                                        : 'border border-slate-200 focus:ring-primary focus:border-primary',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    validationErrors[
                                                        'alergi_' +
                                                            subKey +
                                                            '_' +
                                                            alIdx +
                                                            '_menu'
                                                    ]
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold flex items-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span>{{
                                                    validationErrors[
                                                        "alergi_" +
                                                            subKey +
                                                            "_" +
                                                            alIdx +
                                                            "_menu"
                                                    ]
                                                }}</span>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Waktu Kegiatan Operasional SPPG -->
                        <div
                            id="section-jadwal-operasional"
                            class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200 space-y-4"
                        >
                            <div
                                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-slate-100"
                            >
                                <div class="flex items-center gap-2.5">
                                    <div
                                        class="h-8 w-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-xs shrink-0 shadow-2xs"
                                    >
                                        <Clock class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <h4
                                                class="text-xs sm:text-sm font-black text-slate-900"
                                            >
                                                Waktu Kegiatan Operasional
                                            </h4>
                                        </div>
                                        <p
                                            class="text-[11px] text-slate-500 mt-0.5"
                                        >
                                            Tentukan jam pelaksanaan tahapan operasional. Seluruh tahapan aktif wajib diisi sebelum lanjut.
                                        </p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <!-- Status Badge Real-time -->
                                    <span
                                        v-if="totalJadwalTerisi === totalJadwalTarget"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-black bg-emerald-100 text-emerald-800 border border-emerald-300 shadow-2xs"
                                    >
                                        <CheckCircle2
                                            class="h-3.5 w-3.5 text-emerald-600"
                                        />
                                        <span>Terisi Lengkap ({{ totalJadwalTarget }}/{{ totalJadwalTarget }})</span>
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-black bg-amber-50 text-amber-800 border border-amber-300 shadow-2xs"
                                    >
                                        <AlertTriangle
                                            class="h-3.5 w-3.5 text-amber-600"
                                        />
                                        <span
                                            >{{ totalJadwalTerisi }}/{{ totalJadwalTarget }}
                                            Terisi</span
                                        >
                                    </span>

                                    <button
                                        type="button"
                                        @click="resetJadwalOperasionalToDefault"
                                        class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 transition-colors shadow-2xs cursor-pointer shrink-0"
                                        title="Isi seluruh jam kegiatan dengan jadwal standar operasional secara otomatis"
                                    >
                                        <Clock
                                            class="h-3.5 w-3.5 text-amber-700"
                                            aria-hidden="true"
                                        />
                                        <span>Gunakan Jam Default</span>
                                    </button>
                                </div>
                            </div>

                            <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 shadow-2xs space-y-2.5 text-xs">
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <Layers class="h-4 w-4 text-blue-700 shrink-0" aria-hidden="true" />
                                        <span class="font-bold text-slate-900">Pengaturan Jumlah Sesi:</span>
                                        <span class="text-xs text-slate-600 hidden md:inline">Tambah atau kurangi sesi sesuai kebutuhan SPPG (1 sesi, 2 sesi, 3 sesi, dst).</span>
                                    </div>
                                    <span class="text-xs text-blue-800 font-semibold bg-blue-100 px-2 py-0.5 rounded-md shrink-0">
                                        Total {{ totalJadwalTarget }} Tahapan Operasional
                                    </span>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 sm:gap-2.5">
                                    <!-- Pengolahan -->
                                    <div class="inline-flex items-center gap-1.5 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200/90 shadow-2xs">
                                        <span class="font-bold text-slate-800">Pengolahan:</span>
                                        <div class="flex items-center gap-1 bg-slate-100/80 p-0.5 rounded-md">
                                            <button
                                                type="button"
                                                @click="hapusSesiTerakhir('pengolahan')"
                                                :disabled="sesiCount.pengolahan <= 1"
                                                class="h-5 w-5 rounded bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-600 disabled:opacity-30 disabled:cursor-not-allowed flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Kurangi 1 Sesi Pengolahan"
                                            >
                                                -
                                            </button>
                                            <span class="text-xs font-black text-indigo-900 px-1 min-w-[3.2rem] text-center select-none">
                                                {{ sesiCount.pengolahan }} Sesi
                                            </span>
                                            <button
                                                type="button"
                                                @click="tambahSesi('pengolahan')"
                                                class="h-5 w-5 rounded bg-white hover:bg-emerald-50 text-slate-600 hover:text-emerald-600 flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Tambah Sesi Pengolahan"
                                            >
                                                +
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Pemorsian -->
                                    <div class="inline-flex items-center gap-1.5 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200/90 shadow-2xs">
                                        <span class="font-bold text-slate-800">Pemorsian:</span>
                                        <div class="flex items-center gap-1 bg-slate-100/80 p-0.5 rounded-md">
                                            <button
                                                type="button"
                                                @click="hapusSesiTerakhir('pemorsian')"
                                                :disabled="sesiCount.pemorsian <= 1"
                                                class="h-5 w-5 rounded bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-600 disabled:opacity-30 disabled:cursor-not-allowed flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Kurangi 1 Sesi Pemorsian"
                                            >
                                                -
                                            </button>
                                            <span class="text-xs font-black text-indigo-900 px-1 min-w-[3.2rem] text-center select-none">
                                                {{ sesiCount.pemorsian }} Sesi
                                            </span>
                                            <button
                                                type="button"
                                                @click="tambahSesi('pemorsian')"
                                                class="h-5 w-5 rounded bg-white hover:bg-emerald-50 text-slate-600 hover:text-emerald-600 flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Tambah Sesi Pemorsian"
                                            >
                                                +
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Distribusi -->
                                    <div class="inline-flex items-center gap-1.5 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200/90 shadow-2xs">
                                        <span class="font-bold text-slate-800">Distribusi:</span>
                                        <div class="flex items-center gap-1 bg-slate-100/80 p-0.5 rounded-md">
                                            <button
                                                type="button"
                                                @click="hapusSesiTerakhir('distribusi')"
                                                :disabled="sesiCount.distribusi <= 1"
                                                class="h-5 w-5 rounded bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-600 disabled:opacity-30 disabled:cursor-not-allowed flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Kurangi 1 Sesi Pendistribusian"
                                            >
                                                -
                                            </button>
                                            <span class="text-xs font-black text-indigo-900 px-1 min-w-[3.2rem] text-center select-none">
                                                {{ sesiCount.distribusi }} Sesi
                                            </span>
                                            <button
                                                type="button"
                                                @click="tambahSesi('distribusi')"
                                                class="h-5 w-5 rounded bg-white hover:bg-emerald-50 text-slate-600 hover:text-emerald-600 flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Tambah Sesi Pendistribusian"
                                            >
                                                +
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Pengambilan Ompreng -->
                                    <div class="inline-flex items-center gap-1.5 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200/90 shadow-2xs">
                                        <span class="font-bold text-slate-800">Pengambilan:</span>
                                        <div class="flex items-center gap-1 bg-slate-100/80 p-0.5 rounded-md">
                                            <button
                                                type="button"
                                                @click="hapusSesiTerakhir('pengambilan_ompreng')"
                                                :disabled="sesiCount.pengambilan_ompreng <= 1"
                                                class="h-5 w-5 rounded bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-600 disabled:opacity-30 disabled:cursor-not-allowed flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Kurangi 1 Sesi Pengambilan"
                                            >
                                                -
                                            </button>
                                            <span class="text-xs font-black text-indigo-900 px-1 min-w-[3.2rem] text-center select-none">
                                                {{ sesiCount.pengambilan_ompreng }} Sesi
                                            </span>
                                            <button
                                                type="button"
                                                @click="tambahSesi('pengambilan_ompreng')"
                                                class="h-5 w-5 rounded bg-white hover:bg-emerald-50 text-slate-600 hover:text-emerald-600 flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Tambah Sesi Pengambilan"
                                            >
                                                +
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Pencucian Ompreng -->
                                    <div class="inline-flex items-center gap-1.5 bg-white px-2.5 py-1.5 rounded-lg border border-slate-200/90 shadow-2xs">
                                        <span class="font-bold text-slate-800">Pencucian:</span>
                                        <div class="flex items-center gap-1 bg-slate-100/80 p-0.5 rounded-md">
                                            <button
                                                type="button"
                                                @click="hapusSesiTerakhir('pencucian_ompreng')"
                                                :disabled="sesiCount.pencucian_ompreng <= 1"
                                                class="h-5 w-5 rounded bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-600 disabled:opacity-30 disabled:cursor-not-allowed flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Kurangi 1 Sesi Pencucian"
                                            >
                                                -
                                            </button>
                                            <span class="text-xs font-black text-indigo-900 px-1 min-w-[3.2rem] text-center select-none">
                                                {{ sesiCount.pencucian_ompreng }} Sesi
                                            </span>
                                            <button
                                                type="button"
                                                @click="tambahSesi('pencucian_ompreng')"
                                                class="h-5 w-5 rounded bg-white hover:bg-emerald-50 text-slate-600 hover:text-emerald-600 flex items-center justify-center font-black text-xs shadow-2xs transition-colors cursor-pointer"
                                                title="Tambah Sesi Pencucian"
                                            >
                                                +
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Grid Kegiatan Operasional -->
                            <div
                                class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5"
                            >
                                <div
                                    v-for="(
                                        kegiatan, kKey
                                    ) in jadwalOperasionalList"
                                    :key="kKey"
                                    class="p-3.5 rounded-xl border transition-all duration-200"
                                    :class="[
                                        validationErrors['jadwal_' + kKey] ||
                                        validationErrors[
                                            'jadwal_' + kKey + '_mulai'
                                        ] ||
                                        validationErrors[
                                            'jadwal_' + kKey + '_selesai'
                                        ]
                                            ? 'border-rose-400 bg-rose-50/20 ring-1 ring-rose-300'
                                            : jadwalOperasional[kKey]?.mulai &&
                                                jadwalOperasional[kKey]?.selesai
                                              ? 'border-emerald-200/80 bg-white hover:bg-slate-50/60'
                                              : 'border-slate-200/90 bg-slate-50/60 hover:bg-slate-50/90',
                                    ]"
                                >
                                    <div
                                        class="flex items-center justify-between mb-1.5"
                                    >
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <span
                                                class="h-5 w-5 rounded-lg text-[10.5px] font-black flex items-center justify-center shrink-0"
                                                :class="[
                                                    jadwalOperasional[kKey]
                                                        ?.mulai &&
                                                    jadwalOperasional[kKey]
                                                        ?.selesai
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : 'bg-indigo-100/90 text-indigo-700',
                                                ]"
                                            >
                                                {{ kegiatan.no }}
                                            </span>
                                            <span
                                                class="text-xs font-black text-slate-800 truncate"
                                                :title="kegiatan.nama"
                                            >
                                                {{ kegiatan.nama }}
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-1 shrink-0">
                                            <button
                                                v-if="kegiatan.isSesi && kegiatan.totalSesi > 1 && kegiatan.sesiNum > 1"
                                                type="button"
                                                @click="hapusSesi(kegiatan.sesiKey, kegiatan.sesiNum)"
                                                class="text-slate-400 hover:text-rose-600 hover:bg-rose-50 p-1 rounded-md transition-colors cursor-pointer"
                                                title="Hapus sesi ini"
                                            >
                                                <Trash2 class="h-3.5 w-3.5" />
                                            </button>
                                            <span
                                                v-if="
                                                    jadwalOperasional[kKey]
                                                        ?.mulai &&
                                                    jadwalOperasional[kKey]?.selesai
                                                "
                                                class="text-[10px] font-bold font-mono text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200/60 flex items-center gap-1"
                                            >
                                                <Check
                                                    class="h-2.5 w-2.5 text-emerald-600"
                                                />
                                                {{ jadwalOperasional[kKey].mulai }}
                                                s.d
                                            {{
                                                jadwalOperasional[kKey].selesai
                                            }}
                                        </span>
                                        <span
                                            v-else-if="
                                                validationErrors[
                                                    'jadwal_' + kKey
                                                ] ||
                                                validationErrors[
                                                    'jadwal_' + kKey + '_mulai'
                                                ] ||
                                                validationErrors[
                                                    'jadwal_' +
                                                        kKey +
                                                        '_selesai'
                                                ]
                                            "
                                            class="text-[10px] font-bold font-mono text-rose-700 bg-rose-50 px-2 py-0.5 rounded-md border border-rose-200/70 flex items-center gap-1"
                                        >
                                            <AlertCircle
                                                class="h-2.5 w-2.5 text-rose-600"
                                            />
                                            Wajib Diisi
                                        </span>
                                        <span
                                            v-else
                                            class="text-[10px] font-bold font-mono text-slate-400 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200"
                                        >
                                            --:-- s.d --:--
                                        </span>
                                    </div>
                                </div>

                                <p
                                        class="text-[10px] text-slate-500 leading-tight mb-2.5"
                                    >
                                        {{ kegiatan.deskripsi }}
                                    </p>

                                    <div class="flex items-start gap-2">
                                        <!-- Jam Mulai -->
                                        <div class="flex-1">
                                            <div
                                                class="flex items-center justify-between mb-1"
                                            >
                                                <label
                                                    class="block text-[9.5px] font-bold text-slate-600 uppercase tracking-wider"
                                                >
                                                    Jam Mulai
                                                    <span class="text-rose-500"
                                                        >*</span
                                                    >
                                                </label>
                                                <span
                                                    v-if="
                                                        validationErrors[
                                                            'jadwal_' +
                                                                kKey +
                                                                '_mulai'
                                                        ] ||
                                                        (!jadwalOperasional[
                                                            kKey
                                                        ]?.mulai &&
                                                            validationErrors.jadwal_operasional)
                                                    "
                                                    class="text-[9px] font-bold text-rose-600 bg-rose-50 px-1 py-0.2 rounded border border-rose-200"
                                                >
                                                    Wajib
                                                </span>
                                            </div>
                                            <input
                                                :id="
                                                    'input-jadwal-' +
                                                    kKey +
                                                    '-mulai'
                                                "
                                                type="time"
                                                v-model="
                                                    jadwalOperasional[kKey]
                                                        .mulai
                                                "
                                                @input="
                                                    clearError(
                                                        'jadwal_' +
                                                            kKey +
                                                            '_mulai',
                                                    );
                                                    clearError(
                                                        'jadwal_' + kKey,
                                                    );
                                                    clearError(
                                                        'jadwal_operasional',
                                                    );
                                                "
                                                required
                                                :class="[
                                                    'w-full text-xs font-bold rounded-lg border p-2 transition-colors shadow-2xs',
                                                    validationErrors[
                                                        'jadwal_' +
                                                            kKey +
                                                            '_mulai'
                                                    ] ||
                                                    (!jadwalOperasional[kKey]
                                                        ?.mulai &&
                                                        validationErrors.jadwal_operasional)
                                                        ? 'border-rose-400 bg-rose-50/40 text-rose-950 ring-2 ring-rose-200 focus:border-rose-500 focus:ring-rose-400'
                                                        : 'border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    validationErrors[
                                                        'jadwal_' +
                                                            kKey +
                                                            '_mulai'
                                                    ] ||
                                                    (!jadwalOperasional[kKey]
                                                        ?.mulai &&
                                                        validationErrors.jadwal_operasional)
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold mt-1 flex items-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span
                                                    >Jam mulai wajib diisi</span
                                                >
                                            </p>
                                        </div>

                                        <span
                                            class="text-xs font-bold text-slate-400 mt-6 shrink-0"
                                        >
                                            s.d
                                        </span>

                                        <!-- Jam Selesai -->
                                        <div class="flex-1">
                                            <div
                                                class="flex items-center justify-between mb-1"
                                            >
                                                <label
                                                    class="block text-[9.5px] font-bold text-slate-600 uppercase tracking-wider"
                                                >
                                                    Jam Selesai
                                                    <span class="text-rose-500"
                                                        >*</span
                                                    >
                                                </label>
                                                <span
                                                    v-if="
                                                        validationErrors[
                                                            'jadwal_' +
                                                                kKey +
                                                                '_selesai'
                                                        ] ||
                                                        (!jadwalOperasional[
                                                            kKey
                                                        ]?.selesai &&
                                                            validationErrors.jadwal_operasional)
                                                    "
                                                    class="text-[9px] font-bold text-rose-600 bg-rose-50 px-1 py-0.2 rounded border border-rose-200"
                                                >
                                                    Wajib
                                                </span>
                                            </div>
                                            <input
                                                :id="
                                                    'input-jadwal-' +
                                                    kKey +
                                                    '-selesai'
                                                "
                                                type="time"
                                                v-model="
                                                    jadwalOperasional[kKey]
                                                        .selesai
                                                "
                                                @input="
                                                    clearError(
                                                        'jadwal_' +
                                                            kKey +
                                                            '_selesai',
                                                    );
                                                    clearError(
                                                        'jadwal_' + kKey,
                                                    );
                                                    clearError(
                                                        'jadwal_operasional',
                                                    );
                                                "
                                                required
                                                :class="[
                                                    'w-full text-xs font-bold rounded-lg border p-2 transition-colors shadow-2xs',
                                                    validationErrors[
                                                        'jadwal_' +
                                                            kKey +
                                                            '_selesai'
                                                    ] ||
                                                    (!jadwalOperasional[kKey]
                                                        ?.selesai &&
                                                        validationErrors.jadwal_operasional)
                                                        ? 'border-rose-400 bg-rose-50/40 text-rose-950 ring-2 ring-rose-200 focus:border-rose-500 focus:ring-rose-400'
                                                        : 'border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    validationErrors[
                                                        'jadwal_' +
                                                            kKey +
                                                            '_selesai'
                                                    ] ||
                                                    (!jadwalOperasional[kKey]
                                                        ?.selesai &&
                                                        validationErrors.jadwal_operasional)
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold mt-1 flex items-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span
                                                    >Jam selesai wajib
                                                    diisi</span
                                                >
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Alert Error Global Jadwal jika ada -->
                            <div
                                v-if="validationErrors.jadwal_operasional"
                                class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-800 font-semibold flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
                            >
                                <div class="flex items-center gap-2">
                                    <AlertCircle
                                        class="h-4 w-4 shrink-0 text-rose-600"
                                    />
                                    <span>{{
                                        validationErrors.jadwal_operasional
                                    }}</span>
                                </div>
                                <button
                                    type="button"
                                    @click="resetJadwalOperasionalToDefault"
                                    class="inline-flex items-center gap-1.5 px-3 py-1 bg-white hover:bg-rose-100 text-xs font-extrabold text-indigo-700 border border-indigo-200 rounded-lg shrink-0 cursor-pointer shadow-2xs"
                                >
                                    <Clock class="h-3 w-3 text-amber-600" />
                                    <span
                                        >Klik untuk Isi Jam Default
                                        Otomatis</span
                                    >
                                </button>
                            </div>
                        </div>

                        <!-- Ringkasan Kuota PM Fix Berdasarkan Tanggal Work Order -->
                        <div class="space-y-3 pt-4 border-t border-slate-200">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h4
                                        class="text-sm font-black text-slate-900 flex items-center gap-2"
                                    >
                                        <Users class="h-4 w-4 text-primary" />
                                        <span
                                            >Data Penerima Manfaat (PM) per
                                            Tanggal Distribusi</span
                                        >
                                    </h4>
                                </div>
                            </div>

                            <div
                                class="grid grid-cols-2 sm:grid-cols-4 gap-3.5"
                            >
                                <div
                                    class="p-4 rounded-2xl bg-blue-50 border border-blue-200 space-y-1 shadow-2xs"
                                >
                                    <p
                                        class="text-xs font-semibold text-blue-800"
                                    >
                                        Total PM
                                    </p>
                                    <h3
                                        class="text-2xl font-bold text-blue-950 tabular-nums"
                                    >
                                        {{ totalPM.toLocaleString("id-ID") }}
                                        <span
                                            class="text-xs font-semibold text-blue-800"
                                            >Porsi</span
                                        >
                                    </h3>
                                    <p
                                        class="text-xs text-blue-700 font-medium"
                                    >
                                        {{ persentasePmMenerima }}% Kuota
                                        Distribusi Harian
                                    </p>
                                </div>

                                <div
                                    class="p-4 rounded-2xl bg-amber-50 border border-amber-200 space-y-1 shadow-2xs"
                                >
                                    <p
                                        class="text-xs font-semibold text-slate-700"
                                    >
                                        Porsi Kecil (PK)
                                    </p>
                                    <h3
                                        class="text-2xl font-bold text-amber-950 tabular-nums"
                                    >
                                        {{ totalPK.toLocaleString("id-ID") }}
                                        <span
                                            class="text-xs font-semibold text-slate-700"
                                            >Porsi</span
                                        >
                                    </h3>
                                    <p
                                        class="text-xs text-amber-800 font-medium"
                                    >
                                        TK/RA, PAUD, SD/MI 1-3 & Balita
                                    </p>
                                </div>

                                <div
                                    class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-1 shadow-2xs"
                                >
                                    <p
                                        class="text-xs font-semibold text-slate-700"
                                    >
                                        Porsi Besar (PB)
                                    </p>
                                    <h3
                                        class="text-2xl font-bold text-slate-900 tabular-nums"
                                    >
                                        {{ totalPB.toLocaleString("id-ID") }}
                                        <span
                                            class="text-xs font-semibold text-slate-700"
                                            >Porsi</span
                                        >
                                    </h3>
                                    <p
                                        class="text-xs text-slate-600 font-medium"
                                    >
                                        SD/MI 4-6, SMP/MTs, SMA/SMK/MA, Guru,
                                        Tendik, Bumil & Busui
                                    </p>
                                </div>

                                <div
                                    class="p-4 rounded-2xl bg-rose-50 border border-rose-200 space-y-1 shadow-2xs"
                                >
                                    <p
                                        class="text-xs font-semibold text-rose-800"
                                    >
                                        Varian Alergi Khusus
                                    </p>
                                    <h3
                                        class="text-2xl font-bold text-rose-950 tabular-nums"
                                    >
                                        {{
                                            (
                                                totalPKAlergi + totalPBAlergi
                                            ).toLocaleString("id-ID")
                                        }}
                                        <span
                                            class="text-xs font-semibold text-rose-800"
                                            >PM</span
                                        >
                                    </h3>
                                    <p
                                        class="text-[10.5px] text-rose-700 font-medium"
                                    >
                                        {{ totalPKAlergi }} PK •
                                        {{ totalPBAlergi }} PB Membutuhkan
                                        Substitusi
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Tabel Rincian Kelompok Penerima Manfaat Terjadwal -->
                        <div class="space-y-3 pt-2">
                            <div
                                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                            >
                                <div>
                                    <div
                                        class="flex items-center gap-2 flex-wrap"
                                    >
                                        <h5
                                            class="text-xs font-bold text-slate-800 uppercase tracking-wider"
                                        >
                                            Daftar Kelompok Penerima Manfaat ({{
                                                woKelompokList.length
                                            }}
                                            Kelompok)
                                        </h5>
                                        <Badge
                                            variant="outline"
                                            class="text-[11px] font-extrabold bg-emerald-50 text-emerald-800 border-emerald-300"
                                        >
                                            <UserCheck class="h-3 w-3 mr-1" />
                                            {{ kelompokMenerimaAktif.length }}
                                            Menerima
                                        </Badge>
                                        <Badge
                                            v-if="
                                                woKelompokList.length >
                                                kelompokMenerimaAktif.length
                                            "
                                            variant="outline"
                                            class="text-[11px] font-extrabold bg-rose-50 text-rose-800 border-rose-300"
                                        >
                                            <UserX class="h-3 w-3 mr-1" />
                                            {{
                                                woKelompokList.length -
                                                kelompokMenerimaAktif.length
                                            }}
                                            Tidak Menerima
                                        </Badge>
                                    </div>
                                    <p
                                        class="text-[11px] text-slate-500 mt-0.5"
                                    >
                                        Kelompok yang dinyatakan
                                        <strong>"Tidak Menerima"</strong>
                                        kuotanya otomatis dinolkan dari
                                        perhitungan Work Order ini.
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <!-- Quick Preset Buttons (Semua / Hanya Sekolah / Hanya Posyandu) -->
                                    <div class="inline-flex flex-wrap p-1 bg-slate-100/90 rounded-xl border border-slate-200/90 text-xs shadow-2xs max-w-full">
                                        <!-- 1. Semua Menerima -->
                                        <button
                                            type="button"
                                            @click="handleSetReceivingPreset('all')"
                                            :class="[
                                                activeReceivingPreset === 'all'
                                                    ? 'bg-white text-emerald-700 font-bold shadow-xs border border-emerald-200/80 ring-1 ring-emerald-500/20'
                                                    : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/60',
                                                'px-3 py-1 rounded-lg flex items-center gap-1.5 transition-all cursor-pointer text-xs'
                                            ]"
                                            title="Aktifkan seluruh kelompok penerima manfaat (Sekolah & Posyandu)"
                                        >
                                            <Users class="h-3.5 w-3.5" :class="activeReceivingPreset === 'all' ? 'text-emerald-600' : 'text-slate-400'" />
                                            <span>Semua Menerima</span>
                                            <span
                                                class="ml-0.5 px-1.5 py-0.2 rounded-full text-[10px] font-bold"
                                                :class="activeReceivingPreset === 'all' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200/70 text-slate-600'"
                                            >
                                                {{ woKelompokList.length }}
                                            </span>
                                        </button>

                                        <!-- 2. Hanya Sekolah -->
                                        <button
                                            type="button"
                                            @click="handleSetReceivingPreset('sekolah')"
                                            :class="[
                                                activeReceivingPreset === 'sekolah'
                                                    ? 'bg-white text-blue-700 font-bold shadow-xs border border-blue-200/80 ring-1 ring-blue-500/20'
                                                    : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/60',
                                                'px-3 py-1 rounded-lg flex items-center gap-1.5 transition-all cursor-pointer text-xs'
                                            ]"
                                            title="Hanya kelompok kategori Sekolah (TK, RA, PAUD, SD, MI, SMP, MTs, SMA, SMK, MA) yang menerima"
                                        >
                                            <School class="h-3.5 w-3.5" :class="activeReceivingPreset === 'sekolah' ? 'text-blue-600' : 'text-slate-400'" />
                                            <span>Hanya Sekolah</span>
                                            <span
                                                class="ml-0.5 px-1.5 py-0.2 rounded-full text-[10px] font-bold"
                                                :class="activeReceivingPreset === 'sekolah' ? 'bg-blue-100 text-blue-800' : 'bg-slate-200/70 text-slate-600'"
                                            >
                                                {{ countSekolahKelompok }}
                                            </span>
                                        </button>

                                        <!-- 3. Hanya Posyandu -->
                                        <button
                                            type="button"
                                            @click="handleSetReceivingPreset('posyandu')"
                                            :class="[
                                                activeReceivingPreset === 'posyandu'
                                                    ? 'bg-white text-pink-700 font-bold shadow-xs border border-pink-200/80 ring-1 ring-pink-500/20'
                                                    : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/60',
                                                'px-3 py-1 rounded-lg flex items-center gap-1.5 transition-all cursor-pointer text-xs'
                                            ]"
                                            title="Hanya kelompok kategori Posyandu (Balita, Bumil, Busui) yang menerima"
                                        >
                                            <HeartPulse class="h-3.5 w-3.5" :class="activeReceivingPreset === 'posyandu' ? 'text-pink-600' : 'text-slate-400'" />
                                            <span>Hanya Posyandu</span>
                                            <span
                                                class="ml-0.5 px-1.5 py-0.2 rounded-full text-[10px] font-bold"
                                                :class="activeReceivingPreset === 'posyandu' ? 'bg-pink-100 text-pink-800' : 'bg-slate-200/70 text-slate-600'"
                                            >
                                                {{ countPosyanduKelompok }}
                                            </span>
                                        </button>
                                    </div>

                                    <!-- Tombol Reset / Kembalikan -->
                                    <Button
                                        type="button"
                                        @click="handleResetWoKelompokList"
                                        className="bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-3 h-8.5 flex items-center gap-1.5 cursor-pointer shadow-2xs border border-slate-200 rounded-xl"
                                        title="Kembalikan semua kelompok default dari database"
                                    >
                                        <RotateCcw class="h-3.5 w-3.5 text-slate-500" />
                                        <span>Kembalikan</span>
                                    </Button>
                                </div>
                            </div>
                            <div
                                v-if="menuVariants.length > 1"
                                class="mb-3 p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between flex-wrap gap-2"
                            >
                                <div class="text-[11px] font-bold text-slate-700">
                                    Pembagian Menu per KPM ({{ menuVariants.length }} Menu):
                                    <span
                                        v-for="mv in menuVariants"
                                        :key="mv.menu_key"
                                        class="inline-flex items-center gap-1 ml-2 px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-extrabold text-slate-700"
                                    >
                                        {{ mv.label }}: {{ getMenuPortionSummary(mv.menu_key).total_pm }} PM ({{ getMenuPortionSummary(mv.menu_key).kelompok_count }} KPM)
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <button
                                        type="button"
                                        @click="assignKelompokByFilterToMenu('sekolah', 'menu_1')"
                                        class="px-2 py-1 rounded-lg bg-white hover:bg-slate-100 border border-slate-200 text-[10.5px] font-bold text-slate-700 cursor-pointer"
                                    >
                                        Sekolah → Menu 1
                                    </button>
                                    <button
                                        type="button"
                                        @click="assignKelompokByFilterToMenu('posyandu', menuVariants[1]?.menu_key || 'menu_1')"
                                        class="px-2 py-1 rounded-lg bg-white hover:bg-slate-100 border border-slate-200 text-[10.5px] font-bold text-slate-700 cursor-pointer"
                                    >
                                        Posyandu → {{ menuVariants[1]?.label || 'Menu 2' }}
                                    </button>
                                </div>
                            </div>
                            <div
                                class="border border-slate-200/90 rounded-2xl overflow-hidden shadow-2xs bg-white"
                            >
                                <div class="overflow-x-auto">
                                    <table
                                        class="w-full min-w-[650px] text-left text-xs border-collapse"
                                    >
                                        <thead>
                                            <tr
                                                class="bg-white border-b border-slate-200 text-[11px] font-bold text-slate-700 uppercase tracking-wider select-none"
                                            >
                                                <th
                                                    class="py-3.5 px-3 text-center w-10"
                                                >
                                                    No
                                                </th>
                                                <th
                                                    class="py-3.5 px-3 text-center"
                                                >
                                                    Status
                                                </th>
                                                <th class="py-3.5 px-3">
                                                    Nama Kelompok Penerima
                                                    Manfaat
                                                </th>
                                                <th class="py-3.5 px-3">
                                                    Kategori
                                                </th>
                                                <th
                                                    class="py-3.5 px-3 text-center"
                                                >
                                                    Porsi Kecil (PK)
                                                </th>
                                                <th
                                                    class="py-3.5 px-3 text-center"
                                                >
                                                    Porsi Besar (PB)
                                                </th>
                                                <th
                                                    class="py-3.5 px-3 text-center"
                                                >
                                                    Total PM
                                                </th>
                                                <th class="py-3.5 px-3" :class="menuVariants.length > 1 ? 'min-w-[300px]' : 'min-w-[200px]'">
                                                    {{ menuVariants.length > 1 ? 'Waktu Batas Makan & Menu' : 'Waktu Batas Makan' }}
                                                </th>
                                                <th class="py-3.5 px-3">
                                                    Status Alergi
                                                </th>
                                                <th
                                                    class="py-3.5 px-3 text-center w-28"
                                                >
                                                    Aksi
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody
                                            class="divide-y divide-slate-100 text-slate-800"
                                        >
                                            <tr
                                                v-for="(
                                                    k, idx
                                                ) in woKelompokList"
                                                :key="k.id"
                                                :class="[
                                                    'transition-colors',
                                                    k.status_menerima === false
                                                        ? 'bg-white text-slate-400 opacity-60 select-none'
                                                        : 'hover:bg-white',
                                                ]"
                                            >
                                                <!-- Kolom Nomor -->
                                                <td
                                                    class="p-3 text-center font-bold text-xs align-middle"
                                                    :class="
                                                        k.status_menerima ===
                                                        false
                                                            ? 'text-slate-300'
                                                            : 'text-slate-500'
                                                    "
                                                >
                                                    {{ idx + 1 }}
                                                </td>

                                                <!-- Status Badge -->
                                                <td
                                                    class="p-3 text-center align-middle"
                                                >
                                                    <span
                                                        v-if="
                                                            k.status_menerima !==
                                                            false
                                                        "
                                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10.5px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300"
                                                    >
                                                        <UserCheck
                                                            class="h-3 w-3 mr-1"
                                                        />
                                                        Menerima
                                                    </span>
                                                    <span
                                                        v-else
                                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed opacity-80 select-none"
                                                    >
                                                        <UserX
                                                            class="h-3 w-3 mr-1 text-slate-400"
                                                        />
                                                        Tidak Menerima
                                                    </span>
                                                </td>

                                                <!-- Nama Kelompok -->
                                                <td
                                                    class="p-3 font-bold align-middle"
                                                    :class="
                                                        k.status_menerima ===
                                                        false
                                                            ? 'text-slate-400 line-through opacity-70'
                                                            : 'text-slate-900'
                                                    "
                                                >
                                                    {{ k.nama_kelompok }}
                                                    <span
                                                        class="block text-[10px] text-slate-400 font-normal no-underline"
                                                    >
                                                        {{ k.desa_kelurahan }},
                                                        {{ k.kecamatan }}
                                                    </span>
                                                </td>

                                                <!-- Kategori -->
                                                <td class="p-3 align-middle">
                                                    <Badge
                                                        variant="outline"
                                                        :class="[
                                                            'font-bold text-[11px]',
                                                            k.status_menerima ===
                                                            false
                                                                ? 'bg-slate-100 text-slate-400 border-slate-200 opacity-60'
                                                                : 'bg-slate-50 text-slate-700',
                                                        ]"
                                                    >
                                                        {{ k.kategori }}
                                                    </Badge>
                                                </td>

                                                <!-- Porsi Kecil -->
                                                <td
                                                    class="p-3 text-center align-middle font-bold"
                                                    :class="
                                                        k.status_menerima ===
                                                        false
                                                            ? 'text-slate-300 line-through font-normal'
                                                            : 'text-slate-800 bg-white'
                                                    "
                                                >
                                                    {{ k.total_porsi_kecil }}
                                                </td>

                                                <!-- Porsi Besar -->
                                                <td
                                                    class="p-3 text-center align-middle font-bold"
                                                    :class="
                                                        k.status_menerima ===
                                                        false
                                                            ? 'text-slate-300 line-through font-normal'
                                                            : 'text-indigo-900 bg-indigo-50/20'
                                                    "
                                                >
                                                    {{ k.total_porsi_besar }}
                                                </td>

                                                <!-- Total PM -->
                                                <td
                                                    class="p-3 text-center font-black text-sm align-middle"
                                                    :class="
                                                        k.status_menerima ===
                                                        false
                                                            ? 'text-slate-300 line-through font-normal'
                                                            : 'text-slate-900'
                                                    "
                                                >
                                                    {{ k.total_penerima }}
                                                </td>

                                                <!-- Waktu Batas Makan & Menu (Rincian per Sub Kategori) -->
                                                <td class="p-3 align-middle">
                                                    <div
                                                        v-if="(Array.isArray(k.rincian) && k.rincian.length > 0 ? k.rincian : getRincianBatasMakanList(k)).length > 0"
                                                        class="space-y-1.5 py-0.5"
                                                    >
                                                        <div
                                                            v-for="(r, rIdx) in (Array.isArray(k.rincian) && k.rincian.length > 0 ? k.rincian : getRincianBatasMakanList(k))"
                                                            :key="rIdx"
                                                            class="flex items-center justify-between gap-2 text-[11px]"
                                                            :class="
                                                                k.status_menerima === false || r.is_menerima === false
                                                                    ? 'text-slate-400 opacity-60'
                                                                    : 'text-slate-700'
                                                            "
                                                        >
                                                            <span
                                                                class="font-medium"
                                                                :class="[
                                                                    menuVariants.length > 1 ? 'whitespace-nowrap' : 'truncate max-w-[140px]',
                                                                    k.status_menerima === false || r.is_menerima === false ? 'line-through' : ''
                                                                ]"
                                                            >
                                                                {{ r.sub_kategori }}:
                                                            </span>
                                                            <div class="flex items-center gap-1.5 shrink-0">
                                                                <span
                                                                    class="inline-flex items-center px-1.5 py-0.5 rounded font-mono font-black text-[10px] border shadow-2xs shrink-0"
                                                                    :class="
                                                                        k.status_menerima === false || r.is_menerima === false
                                                                            ? 'bg-slate-100 text-slate-400 border-slate-200'
                                                                            : r.waktu_batas_makan === '14:00'
                                                                              ? 'bg-amber-50 text-amber-900 border-amber-300'
                                                                              : 'bg-emerald-50 text-emerald-800 border-emerald-300'
                                                                    "
                                                                >
                                                                    <Clock class="h-2.5 w-2.5 mr-1 inline shrink-0" />
                                                                    {{ r.waktu_batas_makan || '11:00' }}
                                                                </span>
                                                                <select
                                                                    v-if="menuVariants.length > 1"
                                                                    v-model="r.menu_key"
                                                                    @change="syncKelompokMenuKeyFromRincian(k)"
                                                                    :disabled="k.status_menerima === false || r.is_menerima === false"
                                                                    class="h-8 py-0 min-w-[100px] rounded-lg border border-slate-300 bg-white pl-2.5 pr-8 text-[11px] font-bold text-slate-800 whitespace-nowrap focus:ring-primary focus:border-primary cursor-pointer"
                                                                >
                                                                    <option
                                                                        v-for="mv in menuVariants"
                                                                        :key="mv.menu_key"
                                                                        :value="mv.menu_key"
                                                                    >
                                                                        {{ mv.label }}
                                                                    </option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div v-else class="flex items-center justify-between gap-2">
                                                        <span class="text-[11px] text-slate-400 italic">-</span>
                                                        <select
                                                            v-if="menuVariants.length > 1"
                                                            v-model="k.menu_key"
                                                            class="h-8 py-0 min-w-[100px] rounded-lg border border-slate-300 bg-white pl-2.5 pr-8 text-[11px] font-bold text-slate-800 whitespace-nowrap focus:ring-primary focus:border-primary cursor-pointer"
                                                        >
                                                            <option
                                                                v-for="mv in menuVariants"
                                                                :key="mv.menu_key"
                                                                :value="mv.menu_key"
                                                            >
                                                                {{ mv.label }}
                                                            </option>
                                                        </select>
                                                    </div>
                                                </td>

                                                <!-- Alergi (Detail Breakdown per Jenis) -->
                                                <td class="p-3 align-middle">
                                                    <div
                                                        v-if="
                                                            k.keterangan_alergi &&
                                                            k.keterangan_alergi
                                                                .length > 0
                                                        "
                                                        class="space-y-1"
                                                    >
                                                        <div
                                                            v-for="(
                                                                al, alIdx
                                                            ) in k.keterangan_alergi"
                                                            :key="alIdx"
                                                            class="text-[11px] font-bold"
                                                            :class="
                                                                k.status_menerima ===
                                                                false
                                                                    ? 'text-slate-300 line-through font-normal'
                                                                    : 'text-rose-700'
                                                            "
                                                        >
                                                            ⚠️
                                                            {{
                                                                al.jenis_alergi
                                                            }}:
                                                            <span
                                                                class="font-black text-rose-900 ml-0.5"
                                                                :class="
                                                                    k.status_menerima ===
                                                                    false
                                                                        ? 'text-slate-300 line-through'
                                                                        : ''
                                                                "
                                                            >
                                                                {{
                                                                    (Number(
                                                                        al.porsi_kecil,
                                                                    ) || 0) +
                                                                    (Number(
                                                                        al.porsi_besar,
                                                                    ) || 0)
                                                                }}
                                                            </span>
                                                            <span
                                                                class="text-[10px] text-slate-500 font-normal ml-1"
                                                            >
                                                                (PK:
                                                                {{
                                                                    al.porsi_kecil ||
                                                                    0
                                                                }}, PB:
                                                                {{
                                                                    al.porsi_besar ||
                                                                    0
                                                                }})
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div
                                                        v-else-if="
                                                            (k.alergi_porsi_kecil ||
                                                                0) +
                                                                (k.alergi_porsi_besar ||
                                                                    0) >
                                                            0
                                                        "
                                                        class="text-[11px] font-bold"
                                                        :class="
                                                            k.status_menerima ===
                                                            false
                                                                ? 'text-slate-300 line-through font-normal'
                                                                : 'text-rose-700'
                                                        "
                                                    >
                                                        ⚠️
                                                        {{
                                                            (k.alergi_porsi_kecil ||
                                                                0) +
                                                            (k.alergi_porsi_besar ||
                                                                0)
                                                        }}
                                                        Alergi
                                                        <span
                                                            class="block text-[10px] text-slate-500 font-normal"
                                                        >
                                                            PK:
                                                            {{
                                                                k.alergi_porsi_kecil ||
                                                                0
                                                            }}
                                                            • PB:
                                                            {{
                                                                k.alergi_porsi_besar ||
                                                                0
                                                            }}
                                                        </span>
                                                    </div>
                                                    <div
                                                        v-else
                                                        class="text-[11px] font-medium"
                                                        :class="
                                                            k.status_menerima ===
                                                            false
                                                                ? 'text-slate-300 line-through'
                                                                : 'text-emerald-700'
                                                        "
                                                    >
                                                        ✓ Normal
                                                    </div>
                                                </td>

                                                <!-- Aksi -->
                                                <td
                                                    class="py-3 px-3 text-center align-middle"
                                                >
                                                    <div
                                                        class="flex items-center justify-center gap-1.5"
                                                    >
                                                        <button
                                                            type="button"
                                                            aria-label="Edit detail PM kelompok"
                                                            :disabled="
                                                                k.status_menerima ===
                                                                false
                                                            "
                                                            @click="
                                                                handleOpenModalEditPm(
                                                                    k,
                                                                )
                                                            "
                                                            :class="[
                                                                k.status_menerima ===
                                                                false
                                                                    ? 'opacity-40 cursor-not-allowed bg-slate-100 text-slate-400 border-slate-200 pointer-events-none'
                                                                    : 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200 cursor-pointer shadow-2xs',
                                                                'h-9 w-9 rounded-lg border flex items-center justify-center transition-colors',
                                                            ]"
                                                            :title="
                                                                k.status_menerima ===
                                                                false
                                                                    ? 'Kelompok Tidak Menerima (Non-Aktif)'
                                                                    : 'Edit Detail PM per Sub-Sub Kategori'
                                                            "
                                                        >
                                                            <Edit3
                                                                class="h-4 w-4"
                                                                aria-hidden="true"
                                                            />
                                                        </button>

                                                        <button
                                                            v-if="
                                                                k.status_menerima !==
                                                                false
                                                            "
                                                            type="button"
                                                            aria-label="Tandai kelompok tidak menerima menu"
                                                            @click="
                                                                handleToggleStatusMenerima(
                                                                    k,
                                                                    false,
                                                                )
                                                            "
                                                            class="h-9 w-9 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 flex items-center justify-center shadow-2xs transition-colors cursor-pointer"
                                                            title="Tandai TIDAK MENERIMA Menu Hari Ini"
                                                        >
                                                            <UserX
                                                                class="h-4 w-4"
                                                                aria-hidden="true"
                                                            />
                                                        </button>
                                                        <button
                                                            v-else
                                                            type="button"
                                                            aria-label="Aktifkan kembali penerimaan"
                                                            @click="
                                                                handleToggleStatusMenerima(
                                                                    k,
                                                                    true,
                                                                )
                                                            "
                                                            class="h-9 w-9 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 flex items-center justify-center shadow-2xs transition-colors cursor-pointer"
                                                            title="Aktifkan Kembali Penerimaan"
                                                        >
                                                            <RotateCcw
                                                                class="h-4 w-4"
                                                                aria-hidden="true"
                                                            />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div
                                v-if="validationErrors.kelompok"
                                class="p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-800 font-bold flex items-center gap-2 mt-3"
                            >
                                <AlertCircle
                                    class="h-4 w-4 shrink-0 text-rose-600"
                                />
                                <span>{{ validationErrors.kelompok }}</span>
                            </div>
                        </div>

                        <!-- Card Porsi Tambahan Produksi (PK & PB) -->
                        <div
                            id="card-porsi-tambahan"
                            class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200/90 shadow-2xs space-y-4"
                        >
                            <div
                                class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100"
                            >
                                <div class="space-y-0.5">
                                    <h4
                                        class="text-sm font-black text-slate-900 flex items-center gap-2"
                                    >
                                        <UtensilsCrossed
                                            class="h-4 w-4 text-primary"
                                        />
                                        <span
                                            >Porsi Tambahan Produksi (PK &
                                            PB)</span
                                        >
                                    </h4>
                                    <p class="text-xs text-slate-500">
                                        Porsi tambahan untuk Uji Organoleptik,
                                        Sampel Makanan, dan Buffer Produksi.
                                        <span class="text-amber-700 font-bold">
                                            (Tidak dihitung dalam pagu anggaran
                                            sasaran, namun otomatis
                                            diperhitungkan dalam kebutuhan
                                            belanja &amp; bahan baku).
                                        </span>
                                    </p>
                                </div>
                                <div
                                    class="flex items-center gap-2 shrink-0 flex-wrap"
                                >
                                    <button
                                        type="button"
                                        @click="applyContohPorsiTambahan"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-black bg-primary/10 hover:bg-primary/20 text-primary border border-primary/20 transition-colors shadow-2xs cursor-pointer"
                                        title="Terapkan contoh isian standar (Organoleptik PB = KPM aktif * 1, Sampel PK 2 PB 2, Buffer PK 10 PB 10)"
                                    >
                                        <Layers class="h-3.5 w-3.5" />
                                        <span>Gunakan Contoh</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="resetPorsiTambahan"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 transition-colors cursor-pointer"
                                        title="Reset ke default awal"
                                    >
                                        <RotateCcw class="h-3.5 w-3.5" />
                                        <span>Reset</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Banner Peringatan Wajib Diisi jika ada field yang masih kosong -->
                            <div
                                v-if="
                                    hasEmptyPorsiTambahan ||
                                    validationErrors.porsiTambahan
                                "
                                class="p-3 bg-rose-50 border border-rose-300 rounded-xl text-xs text-rose-900 font-bold flex items-start gap-2.5 shadow-2xs animate-in fade-in"
                            >
                                <AlertCircle
                                    class="h-4 w-4 text-rose-600 shrink-0 mt-0.5"
                                />
                                <div class="space-y-0.5">
                                    <p class="font-black text-rose-950">
                                        Peringatan: Seluruh Kolom Porsi Tambahan
                                        Wajib Diisi!
                                    </p>
                                    <p
                                        class="text-[11px] text-rose-700 font-medium"
                                    >
                                        Terdapat kolom Porsi Kecil (PK) atau
                                        Porsi Besar (PB) yang masih kosong
                                        (bertanda merah). Silakan isi angka
                                        (ketik <strong>0</strong> jika tidak ada
                                        alokasi porsi), atau klik tombol
                                        <strong>"Gunakan Contoh"</strong> /
                                        <strong>"Reset"</strong> di atas.
                                    </p>
                                </div>
                            </div>

                            <!-- Grid 3 Kategori Porsi Tambahan -->
                            <div
                                class="grid grid-cols-1 md:grid-cols-3 gap-3.5"
                            >
                                <!-- 1. Uji Organoleptik -->
                                <div
                                    class="p-3.5 rounded-xl border transition-all space-y-3"
                                    :class="[
                                        porsiTambahanFieldErrors.organoleptik_pk ||
                                        porsiTambahanFieldErrors.organoleptik_pb
                                            ? 'border-rose-300 bg-rose-50/30'
                                            : 'border-slate-200 bg-slate-50/40 hover:bg-slate-50/70',
                                    ]"
                                >
                                    <div
                                        class="flex items-start justify-between gap-2"
                                    >
                                        <div class="flex items-center gap-2">
                                            <div
                                                class="h-7 w-7 rounded-lg bg-emerald-100 text-emerald-800 flex items-center justify-center shrink-0 font-black text-xs"
                                            >
                                                <FlaskConical class="h-4 w-4" />
                                            </div>
                                            <div>
                                                <h5
                                                    class="text-xs font-black text-slate-900"
                                                >
                                                    Uji Organoleptik
                                                </h5>
                                                <p
                                                    class="text-[10px] text-slate-500"
                                                >
                                                    Uji sensori &amp; rasa menu
                                                </p>
                                            </div>
                                        </div>
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0"
                                        >
                                            {{ totalOrganoleptik }} Porsi
                                        </span>
                                    </div>

                                    <div
                                        class="p-2 rounded-lg bg-emerald-50/50 border border-emerald-100 text-[10.5px] text-emerald-900 flex items-start gap-1.5"
                                    >
                                        <Info
                                            class="h-3.5 w-3.5 text-emerald-700 shrink-0 mt-0.5"
                                        />
                                        <span>
                                            Default:
                                            <strong
                                                >PB =
                                                {{
                                                    kelompokMenerimaAktif.length
                                                }}
                                                porsi</strong
                                            >
                                            (1 per KPM aktif). Dapat diubah
                                            manual.
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <div
                                                class="flex items-center justify-between mb-1"
                                            >
                                                <label
                                                    class="block text-[10px] font-bold text-slate-600"
                                                >
                                                    Porsi Kecil (PK)
                                                    <span
                                                        class="text-rose-500 font-black"
                                                        >*</span
                                                    >
                                                </label>
                                                <span
                                                    v-if="
                                                        porsiTambahanFieldErrors.organoleptik_pk
                                                    "
                                                    class="text-[9px] font-black text-rose-600 bg-rose-50 px-1 py-0.2 rounded border border-rose-200"
                                                >
                                                    Wajib diisi
                                                </span>
                                            </div>
                                            <input
                                                type="number"
                                                min="0"
                                                v-model.number="
                                                    porsiTambahan.organoleptik
                                                        .pk
                                                "
                                                @input="
                                                    organoleptikIsManuallyEdited = true;
                                                    clearPorsiTambahanFieldError(
                                                        'porsi_organoleptik_pk',
                                                    );
                                                "
                                                placeholder="0"
                                                :class="[
                                                    'w-full text-xs font-extrabold rounded-lg p-2 text-center transition-all shadow-2xs',
                                                    porsiTambahanFieldErrors.organoleptik_pk
                                                        ? 'border-2 border-rose-400 bg-rose-50/50 text-rose-900 focus:ring-2 focus:ring-rose-400 focus:border-rose-500 placeholder-rose-300'
                                                        : 'border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    porsiTambahanFieldErrors.organoleptik_pk
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold mt-1 text-center flex items-center justify-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span
                                                    >Wajib diisi (min. 0)</span
                                                >
                                            </p>
                                        </div>
                                        <div>
                                            <div
                                                class="flex items-center justify-between mb-1"
                                            >
                                                <label
                                                    class="block text-[10px] font-bold text-slate-600"
                                                >
                                                    Porsi Besar (PB)
                                                    <span
                                                        class="text-rose-500 font-black"
                                                        >*</span
                                                    >
                                                </label>
                                                <span
                                                    v-if="
                                                        porsiTambahanFieldErrors.organoleptik_pb
                                                    "
                                                    class="text-[9px] font-black text-rose-600 bg-rose-50 px-1 py-0.2 rounded border border-rose-200"
                                                >
                                                    Wajib diisi
                                                </span>
                                            </div>
                                            <input
                                                type="number"
                                                min="0"
                                                v-model.number="
                                                    porsiTambahan.organoleptik
                                                        .pb
                                                "
                                                @input="
                                                    organoleptikIsManuallyEdited = true;
                                                    clearPorsiTambahanFieldError(
                                                        'porsi_organoleptik_pb',
                                                    );
                                                "
                                                placeholder="0"
                                                :class="[
                                                    'w-full text-xs font-extrabold rounded-lg p-2 text-center transition-all shadow-2xs',
                                                    porsiTambahanFieldErrors.organoleptik_pb
                                                        ? 'border-2 border-rose-400 bg-rose-50/50 text-rose-900 focus:ring-2 focus:ring-rose-400 focus:border-rose-500 placeholder-rose-300'
                                                        : 'border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    porsiTambahanFieldErrors.organoleptik_pb
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold mt-1 text-center flex items-center justify-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span
                                                    >Wajib diisi (min. 0)</span
                                                >
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <!-- 2. Sampel Makanan -->
                                <div
                                    class="p-3.5 rounded-xl border transition-all space-y-3"
                                    :class="[
                                        porsiTambahanFieldErrors.sampel_pk ||
                                        porsiTambahanFieldErrors.sampel_pb
                                            ? 'border-rose-300 bg-rose-50/30'
                                            : 'border-slate-200 bg-slate-50/40 hover:bg-slate-50/70',
                                    ]"
                                >
                                    <div
                                        class="flex items-start justify-between gap-2"
                                    >
                                        <div class="flex items-center gap-2">
                                            <div
                                                class="h-7 w-7 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center shrink-0 font-black text-xs"
                                            >
                                                <ShieldCheck class="h-4 w-4" />
                                            </div>
                                            <div>
                                                <h5
                                                    class="text-xs font-black text-slate-900"
                                                >
                                                    Sampel Makanan
                                                </h5>
                                                <p
                                                    class="text-[10px] text-slate-500"
                                                >
                                                    Arsip uji lab &amp; keamanan
                                                    pangan
                                                </p>
                                            </div>
                                        </div>
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-800 border border-amber-200 shrink-0"
                                        >
                                            {{ totalSampel }} Porsi
                                        </span>
                                    </div>

                                    <div
                                        class="p-2 rounded-lg bg-amber-50/50 border border-amber-100 text-[10.5px] text-amber-900 flex items-start gap-1.5"
                                    >
                                        <Info
                                            class="h-3.5 w-3.5 text-amber-700 shrink-0 mt-0.5"
                                        />
                                        <span>
                                            Default: <strong>2 porsi</strong> (PK: 2, PB: 0) untuk
                                            arsip dingin & uji lab.
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <div
                                                class="flex items-center justify-between mb-1"
                                            >
                                                <label
                                                    class="block text-[10px] font-bold text-slate-600"
                                                >
                                                    Porsi Kecil (PK)
                                                    <span
                                                        class="text-rose-500 font-black"
                                                        >*</span
                                                    >
                                                </label>
                                                <span
                                                    v-if="
                                                        porsiTambahanFieldErrors.sampel_pk
                                                    "
                                                    class="text-[9px] font-black text-rose-600 bg-rose-50 px-1 py-0.2 rounded border border-rose-200"
                                                >
                                                    Wajib diisi
                                                </span>
                                            </div>
                                            <input
                                                type="number"
                                                min="0"
                                                v-model.number="
                                                    porsiTambahan.sampel.pk
                                                "
                                                @input="
                                                    clearPorsiTambahanFieldError(
                                                        'porsi_sampel_pk',
                                                    )
                                                "
                                                placeholder="0"
                                                :class="[
                                                    'w-full text-xs font-extrabold rounded-lg p-2 text-center transition-all shadow-2xs',
                                                    porsiTambahanFieldErrors.sampel_pk
                                                        ? 'border-2 border-rose-400 bg-rose-50/50 text-rose-900 focus:ring-2 focus:ring-rose-400 focus:border-rose-500 placeholder-rose-300'
                                                        : 'border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    porsiTambahanFieldErrors.sampel_pk
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold mt-1 text-center flex items-center justify-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span
                                                    >Wajib diisi (min. 0)</span
                                                >
                                            </p>
                                        </div>
                                        <div>
                                            <div
                                                class="flex items-center justify-between mb-1"
                                            >
                                                <label
                                                    class="block text-[10px] font-bold text-slate-600"
                                                >
                                                    Porsi Besar (PB)
                                                    <span
                                                        class="text-rose-500 font-black"
                                                        >*</span
                                                    >
                                                </label>
                                                <span
                                                    v-if="
                                                        porsiTambahanFieldErrors.sampel_pb
                                                    "
                                                    class="text-[9px] font-black text-rose-600 bg-rose-50 px-1 py-0.2 rounded border border-rose-200"
                                                >
                                                    Wajib diisi
                                                </span>
                                            </div>
                                            <input
                                                type="number"
                                                min="0"
                                                v-model.number="
                                                    porsiTambahan.sampel.pb
                                                "
                                                @input="
                                                    clearPorsiTambahanFieldError(
                                                        'porsi_sampel_pb',
                                                    )
                                                "
                                                placeholder="0"
                                                :class="[
                                                    'w-full text-xs font-extrabold rounded-lg p-2 text-center transition-all shadow-2xs',
                                                    porsiTambahanFieldErrors.sampel_pb
                                                        ? 'border-2 border-rose-400 bg-rose-50/50 text-rose-900 focus:ring-2 focus:ring-rose-400 focus:border-rose-500 placeholder-rose-300'
                                                        : 'border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    porsiTambahanFieldErrors.sampel_pb
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold mt-1 text-center flex items-center justify-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span
                                                    >Wajib diisi (min. 0)</span
                                                >
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <!-- 3. Buffer Produksi -->
                                <div
                                    class="p-3.5 rounded-xl border transition-all space-y-3"
                                    :class="[
                                        porsiTambahanFieldErrors.buffer_pk ||
                                        porsiTambahanFieldErrors.buffer_pb
                                            ? 'border-rose-300 bg-rose-50/30'
                                            : 'border-slate-200 bg-slate-50/40 hover:bg-slate-50/70',
                                    ]"
                                >
                                    <div
                                        class="flex items-start justify-between gap-2"
                                    >
                                        <div class="flex items-center gap-2">
                                            <div
                                                class="h-7 w-7 rounded-lg bg-indigo-100 text-indigo-800 flex items-center justify-center shrink-0 font-black text-xs"
                                            >
                                                <Layers class="h-4 w-4" />
                                            </div>
                                            <div>
                                                <h5
                                                    class="text-xs font-black text-slate-900"
                                                >
                                                    Buffer Produksi
                                                </h5>
                                                <p
                                                    class="text-[10px] text-slate-500"
                                                >
                                                    Cadangan tumpah / penyusutan
                                                </p>
                                            </div>
                                        </div>
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200 shrink-0"
                                        >
                                            {{ totalBuffer }} Porsi
                                        </span>
                                    </div>

                                    <div
                                        class="p-2 rounded-lg bg-indigo-50/50 border border-indigo-100 text-[10.5px] text-indigo-900 flex items-start gap-1.5"
                                    >
                                        <Info
                                            class="h-3.5 w-3.5 text-indigo-700 shrink-0 mt-0.5"
                                        />
                                        <span>
                                            Default:
                                            <strong
                                                >PB =
                                                {{
                                                    kelompokMenerimaAktif.length
                                                }}
                                                porsi</strong
                                            >
                                            (1 per KPM aktif). Dapat diubah
                                            manual.
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <div
                                                class="flex items-center justify-between mb-1"
                                            >
                                                <label
                                                    class="block text-[10px] font-bold text-slate-600"
                                                >
                                                    Porsi Kecil (PK)
                                                    <span
                                                        class="text-rose-500 font-black"
                                                        >*</span
                                                    >
                                                </label>
                                                <span
                                                    v-if="
                                                        porsiTambahanFieldErrors.buffer_pk
                                                    "
                                                    class="text-[9px] font-black text-rose-600 bg-rose-50 px-1 py-0.2 rounded border border-rose-200"
                                                >
                                                    Wajib diisi
                                                </span>
                                            </div>
                                            <input
                                                type="number"
                                                min="0"
                                                v-model.number="
                                                    porsiTambahan.buffer.pk
                                                "
                                                @input="
                                                    bufferIsManuallyEdited = true;
                                                    clearPorsiTambahanFieldError(
                                                        'porsi_buffer_pk',
                                                    );
                                                "
                                                placeholder="0"
                                                :class="[
                                                    'w-full text-xs font-extrabold rounded-lg p-2 text-center transition-all shadow-2xs',
                                                    porsiTambahanFieldErrors.buffer_pk
                                                        ? 'border-2 border-rose-400 bg-rose-50/50 text-rose-900 focus:ring-2 focus:ring-rose-400 focus:border-rose-500 placeholder-rose-300'
                                                        : 'border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    porsiTambahanFieldErrors.buffer_pk
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold mt-1 text-center flex items-center justify-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span
                                                    >Wajib diisi (min. 0)</span
                                                >
                                            </p>
                                        </div>
                                        <div>
                                            <div
                                                class="flex items-center justify-between mb-1"
                                            >
                                                <label
                                                    class="block text-[10px] font-bold text-slate-600"
                                                >
                                                    Porsi Besar (PB)
                                                    <span
                                                        class="text-rose-500 font-black"
                                                        >*</span
                                                    >
                                                </label>
                                                <span
                                                    v-if="
                                                        porsiTambahanFieldErrors.buffer_pb
                                                    "
                                                    class="text-[9px] font-black text-rose-600 bg-rose-50 px-1 py-0.2 rounded border border-rose-200"
                                                >
                                                    Wajib diisi
                                                </span>
                                            </div>
                                            <input
                                                type="number"
                                                min="0"
                                                v-model.number="
                                                    porsiTambahan.buffer.pb
                                                "
                                                @input="
                                                    bufferIsManuallyEdited = true;
                                                    clearPorsiTambahanFieldError(
                                                        'porsi_buffer_pb',
                                                    );
                                                "
                                                placeholder="0"
                                                :class="[
                                                    'w-full text-xs font-extrabold rounded-lg p-2 text-center transition-all shadow-2xs',
                                                    porsiTambahanFieldErrors.buffer_pb
                                                        ? 'border-2 border-rose-400 bg-rose-50/50 text-rose-900 focus:ring-2 focus:ring-rose-400 focus:border-rose-500 placeholder-rose-300'
                                                        : 'border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary',
                                                ]"
                                            />
                                            <p
                                                v-if="
                                                    porsiTambahanFieldErrors.buffer_pb
                                                "
                                                class="text-[9.5px] text-rose-600 font-bold mt-1 text-center flex items-center justify-center gap-0.5"
                                            >
                                                <AlertCircle
                                                    class="h-2.5 w-2.5 shrink-0"
                                                />
                                                <span
                                                    >Wajib diisi (min. 0)</span
                                                >
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Rekapitulasi Baris Total Porsi Tambahan vs Sasaran PM -->
                            <div
                                class="p-3 sm:p-4 rounded-xl bg-slate-900 text-white flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs"
                            >
                                <div class="space-y-0.5">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="font-extrabold text-amber-300"
                                        >
                                            ⚡ Total Porsi Tambahan:
                                        </span>
                                        <span
                                            class="font-mono font-black text-amber-200"
                                        >
                                            {{ totalPorsiTambahan }} Porsi
                                        </span>
                                        <span
                                            class="text-[10px] text-slate-300"
                                        >
                                            (PK: {{ totalPorsiTambahanPK }}, PB:
                                            {{ totalPorsiTambahanPB }})
                                        </span>
                                    </div>
                                    <p class="text-[10px] text-slate-400">
                                        Sasaran PM Reguler (Pagu Anggaran):
                                        <strong class="text-slate-200"
                                            >{{ totalPM }} Porsi</strong
                                        >
                                        (PK: {{ totalPK }}, PB: {{ totalPB }})
                                    </p>
                                </div>

                                <div
                                    class="flex items-center gap-3 sm:border-l sm:border-slate-800 sm:pl-4"
                                >
                                    <div>
                                        <p
                                            class="text-[9.5px] uppercase tracking-wider text-slate-400 font-bold"
                                        >
                                            Total Fisik Dimasak (Bahan Baku)
                                        </p>
                                        <div
                                            class="text-base sm:text-lg font-black text-emerald-400"
                                        >
                                            {{ grandTotalProduksiSemua }} Porsi
                                            <span
                                                class="text-xs font-normal text-slate-300"
                                            >
                                                (PK: {{ grandTotalProduksiPK }},
                                                PB: {{ grandTotalProduksiPB }})
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom Action Button -->
                        <div
                            class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3.5"
                        >
                            <div class="text-xs text-slate-500">
                                <span
                                    v-if="metodeWo === 'manual'"
                                    class="text-amber-800 font-semibold"
                                >
                                    ✍️ Mode Manual: Klik
                                    <strong>Simpan Draft</strong>
                                    untuk simpan saja, atau
                                    <strong>Lanjut ke Formula Makanan</strong>
                                    untuk melengkapi data gizi.
                                </span>
                                <span v-else>
                                    Pastikan tanggal, nama menu, dan status
                                    penerima sasaran sudah sesuai sebelum
                                    melanjutkan.
                                </span>
                            </div>
                            <div
                                class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 w-full sm:w-auto"
                            >
                                <Button
                                    type="button"
                                    @click="handleSavePerencanaan(false)"
                                    :disabled="isSubmitting"
                                    className="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-bold px-4 h-11 rounded-xl cursor-pointer w-full sm:w-auto flex items-center justify-center gap-1.5 shadow-2xs"
                                >
                                    <FileText class="h-4 w-4" />
                                    <span>Simpan Draft</span>
                                </Button>

                                <Button
                                    v-if="metodeWo === 'sistem'"
                                    type="button"
                                    @click="handleSavePerencanaan(true)"
                                    :disabled="isSubmitting"
                                    className="bg-primary hover:bg-primary/90 text-white text-xs font-black px-6 h-11 flex items-center justify-center gap-2 rounded-xl shadow-xs cursor-pointer w-full sm:w-auto text-center"
                                >
                                    <span>Simpan & Lanjut ke Rancang Menu</span>
                                    <ArrowRight class="h-4 w-4 shrink-0" />
                                </Button>

                                <Button
                                    v-else
                                    type="button"
                                    @click="
                                        handleSavePerencanaanManualAndOpenFormula
                                    "
                                    :disabled="isSubmitting"
                                    className="bg-blue-600 hover:bg-blue-700 text-white text-xs font-black px-6 h-11 flex items-center justify-center gap-2 rounded-xl shadow-xs cursor-pointer w-full sm:w-auto text-center"
                                >
                                    <Package class="h-4 w-4 shrink-0" />
                                    <span>Lanjut ke Formula Makanan</span>
                                    <ArrowRight class="h-4 w-4 shrink-0" />
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Modal Edit Detail Penerima Manfaat per Sub-Sub Kategori (Persis Rancang Menu) -->
                <Modal
                    :show="showModalEditPm"
                    @close="showModalEditPm = false"
                    maxWidth="3xl"
                >
                    <div class="p-5 sm:p-6 space-y-5">
                        <!-- Modal Header -->
                        <div
                            class="flex items-start justify-between border-b border-slate-100 pb-3"
                        >
                            <div class="flex items-center gap-3">
                                <div
                                    class="h-10 w-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center shrink-0"
                                >
                                    <School class="h-5 w-5" />
                                </div>
                                <div>
                                    <h3
                                        class="text-base font-black text-slate-900"
                                    >
                                        Edit Rincian PM:
                                        {{ editingKelompok?.nama_kelompok }}
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        Kategori:
                                        <strong class="text-slate-800">{{
                                            editingKelompok?.kategori
                                        }}</strong>
                                        • Wilayah:
                                        {{ editingKelompok?.desa_kelurahan }},
                                        {{ editingKelompok?.kecamatan }}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                aria-label="Tutup modal edit rincian PM"
                                @click="showModalEditPm = false"
                                class="text-slate-600 hover:text-slate-900 p-2 rounded-lg hover:bg-slate-100 transition-colors cursor-pointer"
                            >
                                <X class="h-5 w-5" aria-hidden="true" />
                            </button>
                        </div>

                        <!-- Modal Body: Tabel Sub-Sub Kategori -->
                        <div class="space-y-4">
                            <div
                                v-if="modalPmError"
                                class="p-3 bg-rose-50 border border-rose-300 rounded-xl text-xs text-rose-800 font-bold flex items-center gap-2"
                            >
                                <AlertCircle
                                    class="h-4 w-4 shrink-0 text-rose-600"
                                />
                                <span>{{ modalPmError }}</span>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h4
                                    class="text-xs font-bold text-slate-700 uppercase tracking-wider min-w-0"
                                >
                                    Rincian Kuota Porsi / Penerima per Jenjang:
                                </h4>
                                <div class="inline-flex flex-wrap items-center gap-1.5 bg-slate-50 p-1 rounded-lg border border-slate-200 shadow-2xs max-w-full">
                                    <button
                                        type="button"
                                        @click="editFormRincian.forEach((r) => (r.is_menerima = true))"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 hover:bg-emerald-50 rounded-md cursor-pointer transition-colors whitespace-nowrap"
                                        title="Aktifkan seluruh sub-kategori / jenjang"
                                    >
                                        <Check class="w-3.5 h-3.5 stroke-[2.5]" />
                                        <span>Semua Menerima</span>
                                    </button>
                                    <span class="text-slate-300">•</span>
                                    <button
                                        type="button"
                                        @click="editFormRincian.forEach((r) => (r.is_menerima = false))"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-slate-500 hover:text-slate-700 hover:bg-slate-100 rounded-md cursor-pointer transition-colors whitespace-nowrap"
                                        title="Nonaktifkan seluruh sub-kategori / jenjang"
                                    >
                                        <X class="w-3.5 h-3.5 stroke-[2.5]" />
                                        <span>Semua Off</span>
                                    </button>
                                </div>
                            </div>

                            <div
                                class="rounded-xl border border-slate-200 overflow-x-auto max-h-60 overflow-y-auto"
                            >
                                <table
                                    class="w-full min-w-[560px] text-left text-xs border-collapse"
                                >
                                    <thead
                                        class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 uppercase text-[10px] sticky top-0 z-10 shadow-2xs"
                                    >
                                        <tr>
                                            <th class="p-3">
                                                Sub-Kategori / Jenjang
                                            </th>
                                            <th class="p-3 text-center w-20">
                                                Status
                                            </th>
                                            <th class="p-3">
                                                Peruntukan Porsi
                                            </th>
                                            <th class="p-3 text-center min-w-[110px]">
                                                Batas Makan
                                            </th>
                                            <th
                                                class="p-3 text-center min-w-[100px]"
                                            >
                                                Laki-laki (L)
                                            </th>
                                            <th
                                                class="p-3 text-center min-w-[100px]"
                                            >
                                                Perempuan (P)
                                            </th>
                                            <th class="p-3 text-right">
                                                Subtotal
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody
                                        class="divide-y divide-slate-100 text-slate-800"
                                    >
                                        <tr
                                            v-for="(r, rIdx) in editFormRincian"
                                            :key="r.sub_kategori || rIdx"
                                            :class="[
                                                'transition-colors',
                                                r.is_menerima !== false
                                                    ? 'hover:bg-slate-50/60'
                                                    : 'bg-slate-50/80 opacity-60'
                                            ]"
                                        >
                                            <td
                                                class="p-3 font-bold text-slate-900"
                                            >
                                                <span :class="[r.is_menerima !== false ? 'text-slate-900 font-bold' : 'text-slate-400 line-through']">
                                                    {{ r.sub_kategori }}
                                                </span>
                                            </td>
                                            <td class="p-2 text-center whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    @click="r.is_menerima = !r.is_menerima"
                                                    :class="[
                                                        'inline-flex items-center justify-center w-7 h-7 rounded-lg border transition-all cursor-pointer shadow-2xs select-none hover:scale-105 active:scale-95',
                                                        r.is_menerima !== false
                                                            ? 'bg-emerald-50 text-emerald-600 border-emerald-300 hover:bg-emerald-100 hover:border-emerald-400'
                                                            : 'bg-rose-50 text-rose-500 border-rose-300 hover:bg-rose-100 hover:border-rose-400'
                                                    ]"
                                                    :title="r.is_menerima !== false ? 'Status: Menerima (Klik untuk nonaktifkan)' : 'Status: Tidak Menerima (Klik untuk aktifkan)'"
                                                >
                                                    <Check v-if="r.is_menerima !== false" class="w-4 h-4 stroke-[2.5]" />
                                                    <X v-else class="w-4 h-4 stroke-[2.5]" />
                                                </button>
                                            </td>
                                            <td class="p-3">
                                                <Badge
                                                    variant="outline"
                                                    :class="[
                                                        'font-extrabold text-[10px]',
                                                        r.jenis_porsi ===
                                                        'Porsi Kecil'
                                                            ? 'bg-amber-50 text-slate-700 border-amber-300'
                                                            : 'bg-indigo-50 text-indigo-800 border-indigo-300',
                                                    ]"
                                                >
                                                    {{ r.jenis_porsi }}
                                                </Badge>
                                            </td>
                                            <td class="p-2 text-center whitespace-nowrap">
                                                <input
                                                    type="time"
                                                    :disabled="r.is_menerima === false"
                                                    v-model="r.waktu_batas_makan"
                                                    :class="[
                                                        'w-24 text-center text-xs font-semibold rounded-lg p-1.5 focus:ring-primary focus:border-primary',
                                                        r.is_menerima !== false
                                                            ? 'border-slate-300 bg-white text-slate-900'
                                                            : 'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed'
                                                    ]"
                                                />
                                            </td>
                                            <td class="p-2 text-center">
                                                <input
                                                    type="number"
                                                    min="0"
                                                    :disabled="r.is_menerima === false"
                                                    v-model.number="
                                                        r.jumlah_laki_laki
                                                    "
                                                    :class="[
                                                        'w-20 text-center text-xs font-bold rounded-lg p-1.5 focus:ring-primary focus:border-primary',
                                                        r.is_menerima !== false
                                                            ? 'border-slate-300 bg-white text-slate-900'
                                                            : 'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed'
                                                    ]"
                                                />
                                            </td>
                                            <td class="p-2 text-center">
                                                <input
                                                    type="number"
                                                    min="0"
                                                    :disabled="r.is_menerima === false"
                                                    v-model.number="
                                                        r.jumlah_perempuan
                                                    "
                                                    :class="[
                                                        'w-20 text-center text-xs font-bold rounded-lg p-1.5 focus:ring-primary focus:border-primary',
                                                        r.is_menerima !== false
                                                            ? 'border-slate-300 bg-white text-slate-900'
                                                            : 'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed'
                                                    ]"
                                                />
                                            </td>
                                            <td
                                                class="p-3 text-right font-black"
                                                :class="r.is_menerima !== false ? 'text-slate-900' : 'text-slate-400'"
                                            >
                                                <span v-if="r.is_menerima !== false">
                                                    {{
                                                        (Number(
                                                            r.jumlah_laki_laki,
                                                        ) || 0) +
                                                        (Number(
                                                            r.jumlah_perempuan,
                                                        ) || 0)
                                                    }}
                                                </span>
                                                <span v-else class="italic font-semibold text-slate-400">
                                                    0 <span class="text-[10px] font-normal text-slate-400">(Off)</span>
                                                </span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Input Khusus Kuota Porsi Alergi -->
                            <div
                                class="p-4 rounded-xl bg-rose-50/60 border border-rose-200/80 space-y-3"
                            >
                                <div>
                                    <h5
                                        class="text-xs font-bold text-rose-900 flex items-center gap-1.5"
                                    >
                                        <AlertCircle
                                            class="h-4 w-4 text-rose-600"
                                        />
                                        <span
                                            >Penyesuaian Porsi Khusus Alergi
                                            (Membutuhkan Menu Substitusi)</span
                                        >
                                    </h5>
                                    <p class="text-[11px] text-rose-700 mt-0.5">
                                        Daftar jenis alergen bersumber dari
                                        master data
                                        <strong>Penerima Manfaat</strong>. Anda
                                        dapat menyesuaikan jumlah kuota porsi
                                        (PK / PB) untuk Work Order ini jika ada
                                        perubahan kehadiran.
                                    </p>
                                </div>

                                <!-- Tabel Daftar Alergi Terdaftar -->
                                <div
                                    v-if="editFormKeteranganAlergi.length > 0"
                                    class="rounded-lg border border-rose-200 bg-white overflow-x-auto"
                                >
                                    <table
                                        class="w-full min-w-[500px] text-left text-xs border-collapse"
                                    >
                                        <thead
                                            class="bg-rose-100/60 text-rose-900 font-bold border-b border-rose-200 uppercase text-[10px]"
                                        >
                                            <tr>
                                                <th class="p-3">
                                                    Jenis Alergen (Master PM)
                                                </th>
                                                <th
                                                    class="p-3 text-center min-w-[110px]"
                                                >
                                                    Porsi Kecil (PK)
                                                </th>
                                                <th
                                                    class="p-3 text-center min-w-[110px]"
                                                >
                                                    Porsi Besar (PB)
                                                </th>
                                                <th class="p-3 text-right">
                                                    Subtotal Alergi
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody
                                            class="divide-y divide-rose-100 text-slate-800"
                                        >
                                            <tr
                                                v-for="(
                                                    alItem, alIdx
                                                ) in editFormKeteranganAlergi"
                                                :key="alIdx"
                                                class="hover:bg-white"
                                            >
                                                <td
                                                    class="p-3 font-bold text-slate-900 align-middle"
                                                >
                                                    <div
                                                        class="flex items-center gap-2"
                                                    >
                                                        <span
                                                            class="h-2 w-2 rounded-full bg-rose-500 shrink-0"
                                                        ></span>
                                                        <span
                                                            class="text-xs font-black text-rose-950"
                                                            >{{
                                                                alItem.jenis_alergi
                                                            }}</span
                                                        >
                                                    </div>
                                                </td>
                                                <td
                                                    class="p-2 text-center align-middle"
                                                >
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        :max="modalTotalPk"
                                                        v-model.number="
                                                            alItem.porsi_kecil
                                                        "
                                                        class="w-20 text-center text-xs font-bold rounded-lg border-rose-300 bg-white p-1.5 focus:ring-rose-400 focus:border-rose-400"
                                                    />
                                                </td>
                                                <td
                                                    class="p-2 text-center align-middle"
                                                >
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        :max="modalTotalPb"
                                                        v-model.number="
                                                            alItem.porsi_besar
                                                        "
                                                        class="w-20 text-center text-xs font-bold rounded-lg border-rose-300 bg-white p-1.5 focus:ring-rose-400 focus:border-rose-400"
                                                    />
                                                </td>
                                                <td
                                                    class="p-3 text-right font-black text-rose-900 text-xs align-middle"
                                                >
                                                    {{
                                                        (Number(
                                                            alItem.porsi_kecil,
                                                        ) || 0) +
                                                        (Number(
                                                            alItem.porsi_besar,
                                                        ) || 0)
                                                    }}
                                                    PM
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <div
                                    v-else
                                    class="p-4 text-center text-slate-500 text-xs bg-white rounded-xl border border-dashed border-rose-200 space-y-1"
                                >
                                    <p class="font-bold text-slate-700">
                                        Tidak ada riwayat alergi yang terdaftar
                                        untuk kelompok sasaran ini.
                                    </p>
                                    <p class="text-[11px] text-slate-500">
                                        Penambahan atau pengelolaan jenis
                                        alergen dilakukan melalui master data
                                        <strong class="text-slate-800"
                                            >Penerima Manfaat</strong
                                        >.
                                    </p>
                                </div>
                            </div>

                            <!-- Live Summary Bar -->
                            <div
                                class="p-3.5 rounded-xl bg-slate-900 text-white flex flex-wrap items-center justify-between gap-3 text-xs"
                            >
                                <div>
                                    <span class="text-slate-400"
                                        >Hasil Rekapitulasi:
                                    </span>
                                    <strong class="text-white ml-1"
                                        >Total {{ modalTotalPm }} PM</strong
                                    >
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-amber-300 font-bold"
                                        >PK: {{ modalTotalPk }} Porsi</span
                                    >
                                    <span class="text-indigo-300 font-bold"
                                        >PB: {{ modalTotalPb }} Porsi</span
                                    >
                                    <span class="text-rose-300 font-bold"
                                        >Alergi:
                                        {{ modalGrandTotalAlergi }} Porsi (PK:
                                        {{ modalTotalAlergiPk }}, PB:
                                        {{ modalTotalAlergiPb }})</span
                                    >
                                </div>
                            </div>
                        </div>

                        <!-- Modal Footer -->
                        <div
                            class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 sm:gap-3 pt-3 border-t border-slate-100"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                @click="showModalEditPm = false"
                                className="w-full sm:w-auto text-xs font-bold cursor-pointer"
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                @click="handleSimpanEditDetailPm"
                                className="w-full sm:w-auto bg-primary hover:bg-primary/90 text-white text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer shadow-xs"
                            >
                                <Check class="h-4 w-4" />
                                <span>Simpan Perubahan</span>
                            </Button>
                        </div>
                    </div>
                </Modal>
            </div>

        <!-- ========================================================================= -->
        <!-- TAB 2: FORMULA MAKANAN (MODE MANUAL)                                      -->
        <!-- ========================================================================= -->
                    <!-- ========================================================================= -->
            <!-- TAB 2: FORMULA MAKANAN (HANYA MUNCUL DI MODE MANUAL TAB FORMULA)          -->
            <!-- ========================================================================= -->
            <div
                v-if="metodeWo === 'manual' && activeManualTab === 'formula'"
                class="space-y-6"
            >
                <Card
                    className="bg-white border-slate-200 shadow-xs overflow-hidden"
                >
                    <CardHeader
                        className="p-4 sm:p-5 border-b border-slate-100 bg-white"
                    >
                        <div
                            class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
                        >
                            <div>
                                <CardTitle
                                    class="text-base sm:text-lg font-black text-slate-900 flex items-center gap-2"
                                >
                                    <Package class="h-5 w-5 text-blue-600" />
                                    <span
                                        >Formula Makanan & Kandungan Gizi
                                        (AKG)<span v-if="menuVariants.length > 1" class="text-primary ml-1.5">— {{ menuVariants.find(m => m.menu_key === activeMenuKey)?.label || 'Menu 1' }}</span></span
                                    >
                                </CardTitle>
                                <CardDescription
                                    class="text-xs sm:text-sm mt-0.5 text-slate-500"
                                >
                                    Input total kandungan gizi per porsi untuk
                                    porsi standar (PK & PB) serta varian menu
                                    pengganti alergi <strong>{{ woNo }}</strong
                                    >.
                                </CardDescription>
                            </div>

                            <!-- Sub-tab Selector: Gizi Normal vs Alergi -->
                            <div
                                class="flex items-center gap-1.5 bg-slate-100 p-1 rounded-xl text-xs font-bold self-start sm:self-auto"
                            >
                                <button
                                    type="button"
                                    @click="activeTabGiziFormula = 'normal'"
                                    :class="[
                                        'px-4 py-1.5 rounded-lg transition-all cursor-pointer text-center',
                                        activeTabGiziFormula === 'normal'
                                            ? 'bg-white text-blue-700 shadow-2xs font-black'
                                            : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    <span>Normal</span>
                                </button>
                                <button
                                    v-if="configuredAllergiesList.length > 0"
                                    type="button"
                                    @click="activeTabGiziFormula = 'alergi'"
                                    :class="[
                                        'px-4 py-1.5 rounded-lg transition-all cursor-pointer text-center',
                                        activeTabGiziFormula === 'alergi'
                                            ? 'bg-amber-600 text-white shadow-2xs font-black'
                                            : 'text-amber-800 hover:text-amber-950',
                                    ]"
                                >
                                    <span>Alergi</span>
                                </button>
                            </div>
                        </div>

                        <!-- Switcher Menu di Formula Makanan (jika > 1 menu) -->
                        <div
                            v-if="menuVariants.length > 1"
                            class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between flex-wrap gap-2"
                        >
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <button
                                    v-for="(mv, mIdx) in menuVariants"
                                    :key="mv.menu_key"
                                    type="button"
                                    @click="switchActiveMenu(mv.menu_key)"
                                    :class="[
                                        'px-3 py-1.5 rounded-xl text-xs font-black border transition-all cursor-pointer flex items-center gap-2',
                                        activeMenuKey === mv.menu_key
                                            ? 'bg-primary text-white border-primary shadow-xs'
                                            : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-primary/40',
                                    ]"
                                >
                                    <span>{{ mv.label || `Menu ${mIdx + 1}` }}: {{ (activeMenuKey === mv.menu_key ? namaMenuAktif : mv.nama_menu) || 'Belum dinamai' }}</span>
                                    <span
                                        class="px-1.5 py-0.5 rounded-md text-[10px] font-bold"
                                        :class="activeMenuKey === mv.menu_key ? 'bg-white/20 text-white' : 'bg-white text-slate-600 border border-slate-200'"
                                    >
                                        {{ getMenuPortionSummary(mv.menu_key).total_pm }} PM
                                    </span>
                                </button>
                            </div>
                            <span class="text-[11px] font-semibold text-slate-500">
                                Input kandungan gizi terpisah untuk masing-masing menu.
                            </span>
                        </div>
                    </CardHeader>

                    <CardContent className="p-4 sm:p-6 space-y-6">
                        <!-- 1. TAB GIZI PORSI NORMAL -->
                        <div
                            v-if="activeTabGiziFormula === 'normal'"
                            class="grid grid-cols-1 md:grid-cols-2 gap-4"
                        >
                            <!-- Porsi Kecil (PK) Normal -->
                            <div
                                class="p-4 sm:p-5 bg-blue-50/70 rounded-2xl border border-blue-200/90 space-y-3.5 shadow-2xs"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <div class="min-w-0">
                                        <h4
                                            class="text-sm font-bold text-blue-950 flex items-center gap-1.5"
                                        >
                                            <Utensils
                                                class="h-4 w-4 text-blue-700"
                                                aria-hidden="true"
                                            />
                                            <span
                                                >Porsi Kecil (PK) - Normal</span
                                            >
                                        </h4>
                                        <span
                                            class="text-[11px] text-slate-500 font-medium block mt-0.5"
                                        >
                                            Sasaran: PAUD, TK, SD Kelas 1-3
                                            (Standar: 500 - 600 kkal)
                                        </span>
                                    </div>
                                    <div
                                        class="flex items-center gap-2 shrink-0"
                                    >
                                        <button
                                            type="button"
                                            @click="
                                                handleQuickPasteGizi(
                                                    akgPk,
                                                    'Porsi Kecil (PK) Normal',
                                                )
                                            "
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white hover:bg-blue-100/80 text-blue-700 text-[11px] font-extrabold border border-blue-200/90 transition-all cursor-pointer shadow-2xs"
                                            title="Tempel data gizi dari Excel atau teks"
                                        >
                                            <ClipboardPaste
                                                class="h-3.5 w-3.5 shrink-0"
                                            />
                                            <span>Tempel Gizi</span>
                                        </button>
                                        <span
                                            class="text-xs font-black text-blue-800 bg-blue-100 px-2.5 py-1 rounded-full border border-blue-300 shadow-2xs shrink-0"
                                        >
                                            {{ totalPK }} Porsi PK
                                        </span>
                                    </div>
                                </div>

                                <div class="space-y-2 pt-1">
                                    <!-- Energi -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-blue-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-blue-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🔥</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Energi</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 500 - 600
                                                    kkal</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="akgPk.energi"
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPk,
                                                        'energi',
                                                        'Porsi Kecil (PK) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-10 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >kkal</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Protein -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-blue-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-blue-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🥩</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Protein</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 15 - 20 g</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="akgPk.protein"
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPk,
                                                        'protein',
                                                        'Porsi Kecil (PK) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-8 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >g</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Lemak -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-blue-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-blue-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🥑</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Lemak</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 15 - 20 g</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="akgPk.lemak"
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPk,
                                                        'lemak',
                                                        'Porsi Kecil (PK) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-8 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >g</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Karbohidrat -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-blue-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-blue-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🍚</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Karbohidrat</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 65 - 85 g</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="
                                                    akgPk.karbohidrat
                                                "
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPk,
                                                        'karbohidrat',
                                                        'Porsi Kecil (PK) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-8 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >g</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Serat -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-blue-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-blue-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🥦</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Serat</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 5 - 8 g</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="akgPk.serat"
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPk,
                                                        'serat',
                                                        'Porsi Kecil (PK) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-8 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >g</span
                                            >
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Porsi Besar (PB) Normal -->
                            <div
                                class="p-4 sm:p-5 bg-emerald-50/70 rounded-2xl border border-emerald-200/90 space-y-3.5 shadow-2xs"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <div class="min-w-0">
                                        <h4
                                            class="text-sm font-bold text-emerald-950 flex items-center gap-1.5"
                                        >
                                            <Utensils
                                                class="h-4 w-4 text-emerald-700"
                                                aria-hidden="true"
                                            />
                                            <span
                                                >Porsi Besar (PB) - Normal</span
                                            >
                                        </h4>
                                        <span
                                            class="text-[11px] text-slate-500 font-medium block mt-0.5"
                                        >
                                            Sasaran: SD Kelas 4-6, SMP, SMA,
                                            Bumil/Busui (Standar: 700 - 800
                                            kkal)
                                        </span>
                                    </div>
                                    <div
                                        class="flex items-center gap-2 shrink-0"
                                    >
                                        <button
                                            type="button"
                                            @click="
                                                handleQuickPasteGizi(
                                                    akgPb,
                                                    'Porsi Besar (PB) Normal',
                                                )
                                            "
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white hover:bg-emerald-100/80 text-emerald-700 text-[11px] font-extrabold border border-emerald-200/90 transition-all cursor-pointer shadow-2xs"
                                            title="Tempel data gizi dari Excel atau teks"
                                        >
                                            <ClipboardPaste
                                                class="h-3.5 w-3.5 shrink-0"
                                            />
                                            <span>Tempel Gizi</span>
                                        </button>
                                        <span
                                            class="text-xs font-black text-emerald-800 bg-emerald-100 px-2.5 py-1 rounded-full border border-emerald-300 shadow-2xs shrink-0"
                                        >
                                            {{ totalPB }} Porsi PB
                                        </span>
                                    </div>
                                </div>

                                <div class="space-y-2 pt-1">
                                    <!-- Energi -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-emerald-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-emerald-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🔥</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Energi</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 700 - 800
                                                    kkal</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="akgPb.energi"
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPb,
                                                        'energi',
                                                        'Porsi Besar (PB) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-10 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-emerald-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >kkal</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Protein -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-emerald-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-emerald-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🥩</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Protein</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 20 - 25 g</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="akgPb.protein"
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPb,
                                                        'protein',
                                                        'Porsi Besar (PB) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-8 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-emerald-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >g</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Lemak -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-emerald-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-emerald-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🥑</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Lemak</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 20 - 25 g</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="akgPb.lemak"
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPb,
                                                        'lemak',
                                                        'Porsi Besar (PB) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-8 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-emerald-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >g</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Karbohidrat -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-emerald-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-emerald-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🍚</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Karbohidrat</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 90 - 110 g</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="
                                                    akgPb.karbohidrat
                                                "
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPb,
                                                        'karbohidrat',
                                                        'Porsi Besar (PB) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-8 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-emerald-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >g</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Serat -->
                                    <div
                                        class="p-2.5 bg-white rounded-xl border border-emerald-200/90 shadow-2xs flex items-center justify-between gap-3 hover:border-emerald-300 transition-all"
                                    >
                                        <div
                                            class="flex items-center gap-2.5 min-w-0"
                                        >
                                            <span class="text-base shrink-0"
                                                >🥦</span
                                            >
                                            <div class="min-w-0">
                                                <span
                                                    class="text-xs font-bold text-slate-800 block truncate"
                                                    >Serat</span
                                                >
                                                <span
                                                    class="text-[10px] text-slate-400 block truncate"
                                                    >Standar: 7 - 10 g</span
                                                >
                                            </div>
                                        </div>
                                        <div class="relative w-32 shrink-0">
                                            <input
                                                v-model.number="akgPb.serat"
                                                @paste="
                                                    onPasteGiziInput(
                                                        $event,
                                                        akgPb,
                                                        'serat',
                                                        'Porsi Besar (PB) Normal',
                                                    )
                                                "
                                                type="number"
                                                step="0.1"
                                                placeholder="0"
                                                class="w-full pl-3 pr-8 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:bg-white focus:ring-2 focus:ring-emerald-500 outline-none"
                                            />
                                            <span
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none"
                                                >g</span
                                            >
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 2. TAB GIZI VARIAN ALERGI -->
                        <div
                            v-else-if="activeTabGiziFormula === 'alergi'"
                            class="space-y-4"
                        >
                            <!-- Navigasi Jenis Alergi -->
                            <div
                                class="flex items-center gap-2 overflow-x-auto pb-1"
                            >
                                <button
                                    v-for="al in configuredAllergiesList"
                                    :key="al.uniqueKey"
                                    type="button"
                                    @click="selectedAlergiFormulaTab = al.jenis"
                                    :class="[
                                        'px-3.5 py-2 rounded-xl text-xs font-extrabold transition-all cursor-pointer flex items-center gap-2 whitespace-nowrap shrink-0 border',
                                        selectedAlergiFormulaTab === al.jenis
                                            ? 'bg-amber-600 text-white border-amber-600 shadow-2xs'
                                            : 'bg-white text-slate-700 hover:bg-slate-50 border-slate-200',
                                    ]"
                                >
                                    <ShieldAlert class="h-3.5 w-3.5" />
                                    <span>Alergi: {{ al.jenis }}</span>
                                    <span
                                        class="text-[10px] opacity-80 font-normal"
                                        >({{ al.pengganti }})</span
                                    >
                                </button>
                            </div>

                            <!-- Input Gizi untuk Alergi yang Dipilih -->
                            <div
                                v-if="
                                    selectedAlergiFormulaTab &&
                                    akgAlergi[selectedAlergiFormulaTab]
                                "
                                class="grid grid-cols-1 md:grid-cols-2 gap-4"
                            >
                                <!-- PK Alergi -->
                                <div
                                    class="p-4 sm:p-5 bg-white rounded-2xl border border-amber-200 shadow-2xs space-y-3.5"
                                >
                                    <div
                                        class="flex items-center justify-between pb-2 border-b border-amber-100 gap-2"
                                    >
                                        <div>
                                            <h5
                                                class="text-xs font-bold text-amber-950 flex items-center gap-1.5"
                                            >
                                                <ShieldAlert
                                                    class="h-3.5 w-3.5 text-amber-700"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    >Porsi Kecil (PK) Alergi:
                                                    {{
                                                        selectedAlergiFormulaTab
                                                    }}</span
                                                >
                                            </h5>
                                            <span
                                                class="text-[10.5px] text-slate-500 mt-0.5 block"
                                                >Menu Pengganti Khusus PM
                                                Alergi</span
                                            >
                                        </div>
                                        <button
                                            type="button"
                                            @click="
                                                handleQuickPasteGizi(
                                                    akgAlergi[
                                                        selectedAlergiFormulaTab
                                                    ].pk,
                                                    `PK Alergi (${selectedAlergiFormulaTab})`,
                                                )
                                            "
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100/90 text-amber-900 text-[11px] font-extrabold border border-amber-300 transition-all cursor-pointer shadow-2xs shrink-0"
                                            title="Tempel data gizi dari Excel atau teks"
                                        >
                                            <ClipboardPaste
                                                class="h-3.5 w-3.5 shrink-0"
                                            />
                                            <span>Tempel Gizi</span>
                                        </button>
                                    </div>

                                    <div class="space-y-2">
                                        <div
                                            v-for="nutrisi in [
                                                'energi',
                                                'protein',
                                                'lemak',
                                                'karbohidrat',
                                                'serat',
                                            ]"
                                            :key="nutrisi"
                                            class="p-2 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between gap-2"
                                        >
                                            <span
                                                class="text-xs font-bold text-slate-700 capitalize"
                                                >{{ nutrisi }}</span
                                            >
                                            <div class="relative w-28 shrink-0">
                                                <input
                                                    v-model.number="
                                                        akgAlergi[
                                                            selectedAlergiFormulaTab
                                                        ].pk[nutrisi]
                                                    "
                                                    @paste="
                                                        onPasteGiziInput(
                                                            $event,
                                                            akgAlergi[
                                                                selectedAlergiFormulaTab
                                                            ].pk,
                                                            nutrisi,
                                                            `PK Alergi (${selectedAlergiFormulaTab})`,
                                                        )
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    placeholder="0"
                                                    class="w-full pl-2 pr-7 py-1 bg-white border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                                <span
                                                    class="absolute right-2 top-1/2 -translate-y-1/2 text-[9px] font-bold text-slate-400 pointer-events-none"
                                                    >{{
                                                        nutrisi === "energi"
                                                            ? "kkal"
                                                            : "g"
                                                    }}</span
                                                >
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- PB Alergi -->
                                <div
                                    class="p-4 sm:p-5 bg-white rounded-2xl border border-amber-200 shadow-2xs space-y-3.5"
                                >
                                    <div
                                        class="flex items-center justify-between pb-2 border-b border-amber-100 gap-2"
                                    >
                                        <div>
                                            <h5
                                                class="text-xs font-bold text-amber-950 flex items-center gap-1.5"
                                            >
                                                <ShieldAlert
                                                    class="h-3.5 w-3.5 text-amber-700"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    >Porsi Besar (PB) Alergi:
                                                    {{
                                                        selectedAlergiFormulaTab
                                                    }}</span
                                                >
                                            </h5>
                                            <span
                                                class="text-[10.5px] text-slate-500 mt-0.5 block"
                                                >Menu Pengganti Khusus PM
                                                Alergi</span
                                            >
                                        </div>
                                        <button
                                            type="button"
                                            @click="
                                                handleQuickPasteGizi(
                                                    akgAlergi[
                                                        selectedAlergiFormulaTab
                                                    ].pb,
                                                    `PB Alergi (${selectedAlergiFormulaTab})`,
                                                )
                                            "
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100/90 text-amber-900 text-[11px] font-extrabold border border-amber-300 transition-all cursor-pointer shadow-2xs shrink-0"
                                            title="Tempel data gizi dari Excel atau teks"
                                        >
                                            <ClipboardPaste
                                                class="h-3.5 w-3.5 shrink-0"
                                            />
                                            <span>Tempel Gizi</span>
                                        </button>
                                    </div>

                                    <div class="space-y-2">
                                        <div
                                            v-for="nutrisi in [
                                                'energi',
                                                'protein',
                                                'lemak',
                                                'karbohidrat',
                                                'serat',
                                            ]"
                                            :key="nutrisi"
                                            class="p-2 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between gap-2"
                                        >
                                            <span
                                                class="text-xs font-bold text-slate-700 capitalize"
                                                >{{ nutrisi }}</span
                                            >
                                            <div class="relative w-28 shrink-0">
                                                <input
                                                    v-model.number="
                                                        akgAlergi[
                                                            selectedAlergiFormulaTab
                                                        ].pb[nutrisi]
                                                    "
                                                    @paste="
                                                        onPasteGiziInput(
                                                            $event,
                                                            akgAlergi[
                                                                selectedAlergiFormulaTab
                                                            ].pb,
                                                            nutrisi,
                                                            `PB Alergi (${selectedAlergiFormulaTab})`,
                                                        )
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    placeholder="0"
                                                    class="w-full pl-2 pr-7 py-1 bg-white border border-slate-300 rounded-lg text-xs font-black text-right text-slate-900 focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                                <span
                                                    class="absolute right-2 top-1/2 -translate-y-1/2 text-[9px] font-bold text-slate-400 pointer-events-none"
                                                    >{{
                                                        nutrisi === "energi"
                                                            ? "kkal"
                                                            : "g"
                                                    }}</span
                                                >
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Footer Aksi Formula Makanan -->
                        <div
                            class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 pt-3 border-t border-slate-100"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                @click="activeManualTab = 'perencanaan'"
                                className="border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-bold px-5 h-11 flex items-center justify-center gap-2 rounded-xl cursor-pointer w-full sm:w-auto text-center"
                            >
                                <ChevronLeft class="h-4 w-4" />
                                <span>Kembali ke Perencanaan Produksi</span>
                            </Button>

                            <Button
                                type="button"
                                @click="handleSavePerencanaanManualComplete"
                                :disabled="isSubmitting"
                                className="bg-primary hover:bg-primary/90 text-white text-xs font-black px-6 h-11 flex items-center justify-center gap-2 rounded-xl shadow-xs cursor-pointer w-full sm:w-auto text-center"
                            >
                                <Save class="h-4 w-4" />
                                <span>Simpan Work Order</span>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- MODAL TEMPEL LIST SUB MENU & GIZI PASTE MODAL                             -->
        <!-- ========================================================================= -->
                <!-- ========================================================================= -->
        <!-- MODAL TEMPEL (PASTE) LIST SUB MENU                                       -->
        <!-- ========================================================================= -->
        <Modal
            :show="showModalPasteSubMenu"
            @close="showModalPasteSubMenu = false"
            max-width="md"
        >
            <div class="p-5 sm:p-6 space-y-4">
                <div class="flex items-start gap-3.5">
                    <div
                        class="h-11 w-11 rounded-2xl bg-primary/10 text-primary flex items-center justify-center shrink-0 border border-primary/20 shadow-2xs"
                    >
                        <ClipboardPaste class="h-6 w-6 stroke-[2.2]" />
                    </div>
                    <div class="space-y-1">
                        <h3
                            class="text-base font-black text-slate-900 leading-snug"
                        >
                            Tempel List Sub Menu
                        </h3>
                        <p class="text-xs font-semibold text-slate-500">
                            Salin list dari Excel, Word, Notepad, atau WA dan
                            tempel di sini.
                        </p>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">
                        Teks Daftar Menu (1 baris per sub menu):
                    </label>
                    <textarea
                        v-model="pasteModalInputText"
                        rows="6"
                        placeholder="Contoh:&#10;1. Nasi Putih&#10;2. Ayam Goreng Lengkuas&#10;3. Tempe Bacem&#10;4. Sayur Sop Bening&#10;5. Buah Pisang Ambon&#10;6. Susu UHT"
                        class="w-full text-xs font-medium rounded-xl border border-slate-300 p-3 text-slate-800 focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all resize-none shadow-2xs font-mono"
                    ></textarea>

                    <div
                        class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 text-[11px] text-slate-600 space-y-1"
                    >
                        <p
                            class="font-bold text-slate-800 flex items-center gap-1.5"
                        >
                            <Lightbulb
                                class="h-3.5 w-3.5 text-amber-500 shrink-0"
                            />
                            <span
                                >Cara Kerja:</span
                            >
                        </p>
                        <ul
                            class="list-disc list-inside space-y-0.5 text-slate-600 pl-1 text-[10.5px]"
                        >
                            <li>
                                Mendukung salin dari sel Excel (vertikal &
                                horizontal).
                            </li>
                            <li>
                                Nomor otomatis (1., 2.), strip (-), dan simbol
                                bullet (•) akan dibersihkan.
                            </li>
                            <li>
                                Sub menu tambahan otomatis bertambah jika list
                                lebih dari 5 item.
                            </li>
                            <li>
                                Anda juga bisa langsung
                                <span class="font-bold text-slate-800"
                                    >Ctrl + V</span
                                >
                                di input Sub Menu mana pun!
                            </li>
                        </ul>
                    </div>
                </div>

                <div
                    class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 pt-3 border-t border-slate-100"
                >
                    <button
                        type="button"
                        @click="showModalPasteSubMenu = false"
                        class="w-full sm:w-auto px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="handleApplyPasteFromModal"
                        :disabled="!pasteModalInputText.trim()"
                        class="w-full sm:w-auto px-4 py-2.5 rounded-xl text-xs font-black bg-primary text-white hover:bg-primary-hover disabled:opacity-50 disabled:cursor-not-allowed shadow-2xs transition-all cursor-pointer flex items-center justify-center gap-1.5"
                    >
                        <Check class="h-3.5 w-3.5" />
                        <span>Terapkan ke Sub Menu</span>
                    </button>
                </div>
            </div>
        </Modal>


                <!-- ========================================================================= -->
        <!-- MODAL TEMPEL (PASTE) NILAI GIZI (AKG) REUSABLE                            -->
        <!-- ========================================================================= -->
        <GiziPasteModal
            :show="showGiziPasteModal"
            :target-title="giziPasteTargetTitle"
            :initial-text="giziPasteInitialText"
            @close="showGiziPasteModal = false"
            @apply="handleApplyGiziFromModal"
        />

    </div>
</template>
