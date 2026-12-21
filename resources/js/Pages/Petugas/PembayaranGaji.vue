<script setup>
import { ref, computed, watch } from "vue";
import { Head, router, Link } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import DateRangePicker from "@/Components/DateRangePicker.vue";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import { formatTanggalIndo } from "@/Services/exportPetugasHelper";
import axios from "axios";
import {
    CreditCard,
    DollarSign,
    Users,
    Calendar,
    CalendarCheck,
    CalendarRange,
    CalendarDays,
    CheckCircle2,
    AlertCircle,
    Download,
    Eye,
    RefreshCw,
    Search,
    Copy,
    Check,
    X,
    Filter,
    ArrowUpDown,
    Building2,
    Clock,
    FileSpreadsheet,
    HelpCircle,
    Info,
    ShieldAlert,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Trash2,
    ArrowRight,
    Receipt,
    Send,
} from "lucide-vue-next";
import KwitansiGajiModal from "./Partials/KwitansiGajiModal.vue";
import Modal from "@/Components/Modal.vue";

const props = defineProps({
    petugas: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    daftarJabatan: { type: Array, default: () => [] },
    periodes: { type: Array, default: () => [] },
    unitSppg: { type: Object, default: null },
    initialMode: { type: String, default: "presensi" },
    initialTanggalMulai: { type: String, default: "" },
    initialTanggalSelesai: { type: String, default: "" },
    initialPeriodeId: { type: [String, Number], default: "all" },
    initialPresensiMap: { type: Object, default: () => ({}) },
    initialPresensiDetailsMap: { type: Object, default: () => ({}) },
    mandaysMap: { type: Object, default: () => ({}) },
    initialSelectedDates: { type: Array, default: () => [] },
    transaksiPengajuan: { type: Object, default: null },
    statusPengajuan: { type: String, default: null },
});

// ─── Formatters ───────────────────────────────────────────────────────────────
function formatRupiah(val) {
    if (val === null || val === undefined || isNaN(val)) return "Rp 0";
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(val);
}

function formatRibuan(num) {
    if (num === null || num === undefined || isNaN(num) || num === "")
        return "0";
    return new Intl.NumberFormat("id-ID").format(num);
}

function formatDateIndo(dateStr) {
    if (!dateStr) return "-";
    try {
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString("id-ID", {
            day: "numeric",
            month: "short",
            year: "numeric",
        });
    } catch {
        return dateStr;
    }
}

// ─── Format Tanggal Hari Ini ──────────────────────────────────────────────────
const todayStr = computed(() => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
});

function normalizeModeGaji(m) {
    if (!m) return "";
    const val = String(m).toLowerCase();
    if (val === "custom_dates" || val === "loncat") return "custom_dates";
    if (val === "hari_ini" || val === "today") return "hari_ini";
    if (val === "periode" || val === "periodik" || val === "period")
        return "periode";
    if (
        val === "rentang" ||
        val === "bulanan" ||
        val === "range" ||
        val === "custom"
    )
        return "rentang";
    return "";
}

// ─── Pilihan Tab Bank Payroll ─────────────────────────────────────────────────
const activeBankTab = ref("BNI");

const bankTabs = [
    {
        id: "BNI",
        code: "BNI",
        name: "BNI",
        fullName: "Bank Negara Indonesia (Persero) Tbk",
        serviceName: "BNI Direct (Inhouse)",
        status: "active",
        statusLabel: "Aktif",
        activeClass:
            "bg-emerald-50 border-emerald-500 text-emerald-950 shadow-xs ring-1 ring-emerald-500/20",
        logoBg: "bg-gradient-to-br from-teal-600 to-emerald-700 text-white",
        themeColor: "emerald",
        description:
            "Generator batch transfer resmi BNI Direct CSV (Sheet Inhouse) & template Excel .XLS 3 kolom.",
    },
    {
        id: "BRI",
        code: "BRI",
        name: "BRI",
        fullName: "Bank Rakyat Indonesia (Persero) Tbk",
        serviceName: "CMS BRI (Mass Transfer)",
        status: "soon",
        statusLabel: "Segera Hadir",
        activeClass:
            "bg-blue-50 border-blue-500 text-blue-950 shadow-xs ring-1 ring-blue-500/20",
        logoBg: "bg-gradient-to-br from-blue-700 to-blue-900 text-white",
        themeColor: "blue",
        description:
            "Format ekspor Cash Management System (CMS) BRI untuk payroll massal BritAma & Simpedes.",
    },
    {
        id: "Mandiri",
        code: "MDR",
        name: "Mandiri",
        fullName: "Bank Mandiri (Persero) Tbk",
        serviceName: "MCM 2.0 (Payroll)",
        status: "soon",
        statusLabel: "Segera Hadir",
        activeClass:
            "bg-amber-50 border-amber-500 text-amber-950 shadow-xs ring-1 ring-amber-500/20",
        logoBg: "bg-gradient-to-br from-slate-900 to-blue-950 text-amber-400 border border-amber-400/30",
        themeColor: "amber",
        description:
            "Template file upload payroll Mandiri Cash Management (MCM 2.0) batch payroll transfer.",
    },
    {
        id: "BCA",
        code: "BCA",
        name: "BCA",
        fullName: "Bank Central Asia Tbk",
        serviceName: "KlikBCA Bisnis (Payroll)",
        status: "soon",
        statusLabel: "Segera Hadir",
        activeClass:
            "bg-sky-50 border-sky-500 text-sky-950 shadow-xs ring-1 ring-sky-500/20",
        logoBg: "bg-gradient-to-br from-sky-700 to-blue-800 text-white",
        themeColor: "sky",
        description:
            "Format file payroll batch text/CSV untuk nasabah korporasi KlikBCA Bisnis.",
    },
    {
        id: "Lainnya",
        code: "ALL",
        name: "Bank Lainnya",
        fullName: "Multi-Bank & Transfer Antar Bank",
        serviceName: "BI-FAST / SKN / Online",
        status: "soon",
        statusLabel: "Segera Hadir",
        activeClass:
            "bg-purple-50 border-purple-500 text-purple-950 shadow-xs ring-1 ring-purple-500/20",
        logoBg: "bg-gradient-to-br from-purple-700 to-indigo-800 text-white",
        themeColor: "purple",
        description:
            "Format standar transfer antar bank (BI-FAST / SKN / RTGS) ke berbagai bank daerah & swasta.",
    },
];

const currentBankInfo = computed(() => {
    return bankTabs.find((b) => b.id === activeBankTab.value) || bankTabs[0];
});

// ─── State Filter & Mode Perhitungan ──────────────────────────────────────────
const modeSkala = ref(normalizeModeGaji(props.initialMode) || "hari_ini");
const selectedPeriodeId = ref(
    props.initialPeriodeId !== undefined
        ? String(props.initialPeriodeId)
        : "all",
);
const tanggalMulai = ref(props.initialTanggalMulai || todayStr.value);
const tanggalSelesai = ref(props.initialTanggalSelesai || todayStr.value);
const modePerhitungan = ref("presensi");
const isFilterAllTime = ref(false);

// Mode Pemilihan Tanggal: 'range' (Deret Rentang / Periode) vs 'custom_dates' (Pilih Tanggal Bebas)
const dateSelectionType = ref(
    props.initialMode === "custom_dates" ||
        (props.initialSelectedDates && props.initialSelectedDates.length > 0)
        ? "custom_dates"
        : "range",
);

function getDatesInRange(startStr, endStr) {
    if (!startStr || !endStr) return [];
    const list = [];
    const cur = new Date(startStr + "T00:00:00");
    const end = new Date(endStr + "T00:00:00");
    if (isNaN(cur.getTime()) || isNaN(end.getTime())) return [];
    let count = 0;
    while (cur <= end && count < 120) {
        const y = cur.getFullYear();
        const m = String(cur.getMonth() + 1).padStart(2, "0");
        const d = String(cur.getDate()).padStart(2, "0");
        list.push(`${y}-${m}-${d}`);
        cur.setDate(cur.getDate() + 1);
        count++;
    }
    return list;
}

const selectedDates = ref(
    props.initialSelectedDates && props.initialSelectedDates.length > 0
        ? [...props.initialSelectedDates]
        : tanggalMulai.value === tanggalSelesai.value
          ? [tanggalMulai.value]
          : getDatesInRange(tanggalMulai.value, tanggalSelesai.value),
);

const rentangHariCount = computed(() => {
    if (dateSelectionType.value === "custom_dates") {
        return selectedDates.value.length;
    }
    if (!tanggalMulai.value || !tanggalSelesai.value) return 0;
    const start = new Date(tanggalMulai.value + "T00:00:00");
    const end = new Date(tanggalSelesai.value + "T00:00:00");
    const diffTime = end.getTime() - start.getTime();
    if (diffTime < 0) return 0;
    return Math.round(diffTime / (1000 * 60 * 60 * 24)) + 1;
});

// Helper cari periode yang cocok dengan rentang tanggal
function findMatchingPeriode(startStr, endStr) {
    if (!props.periodes || !startStr || !endStr) return null;
    const s = String(startStr).substring(0, 10);
    const e = String(endStr).substring(0, 10);
    return (
        props.periodes.find((p) => {
            const pStart = p.tanggal_mulai
                ? p.tanggal_mulai.substring(0, 10)
                : "";
            const pEnd = p.tanggal_selesai
                ? p.tanggal_selesai.substring(0, 10)
                : "";
            return pStart === s && pEnd === e;
        }) || null
    );
}

// Inisialisasi awal sinkronisasi jika periode belum terpilih tapi tanggal cocok dengan suatu periode
if (selectedPeriodeId.value === "all") {
    const matched = findMatchingPeriode(
        tanggalMulai.value,
        tanggalSelesai.value,
    );
    if (matched) {
        selectedPeriodeId.value = String(matched.id);
    }
}

const selectedPeriode = computed(() => {
    if (!selectedPeriodeId.value || selectedPeriodeId.value === "all")
        return null;
    return (
        props.periodes?.find(
            (p) => String(p.id) === String(selectedPeriodeId.value),
        ) || null
    );
});

const is14HariActive = computed(
    () => dateSelectionType.value === "range" && rentangHariCount.value === 14,
);
const is28HariActive = computed(
    () => dateSelectionType.value === "range" && rentangHariCount.value === 28,
);

const labelSiklus = computed(() => {
    if (dateSelectionType.value === "custom_dates") {
        return `Pilihan Bebas: ${selectedDates.value.length} Tanggal`;
    }
    if (selectedPeriode.value) {
        return `Siklus: Periode ${selectedPeriode.value.nomor_periode} (${rentangHariCount.value} Hari Kerja)`;
    }
    if (rentangHariCount.value === 14)
        return "Siklus: Periodik (14 Hari Kerja)";
    if (rentangHariCount.value === 28) return "Siklus: Bulanan (28 Hari Kerja)";
    return `Siklus: Kustom (${rentangHariCount.value} Hari Kerja)`;
});

// State DateRangePicker (Dua Bulan Menyatu)
const isDatePickerOpen = ref(false);
const datePickerRange = ref({
    start: tanggalMulai.value,
    end: tanggalSelesai.value,
});

watch([tanggalMulai, tanggalSelesai], () => {
    datePickerRange.value = {
        start: tanggalMulai.value,
        end: tanggalSelesai.value,
    };
});

function onApplyDateRange(newRange) {
    if (newRange && newRange.start && newRange.end) {
        tanggalMulai.value = newRange.start;
        tanggalSelesai.value = newRange.end;

        const matched = findMatchingPeriode(newRange.start, newRange.end);
        if (matched) {
            selectedPeriodeId.value = String(matched.id);
            modeSkala.value = "periodik";
        } else {
            selectedPeriodeId.value = "all";
            const diffDays =
                Math.round(
                    (new Date(newRange.end + "T00:00:00") -
                        new Date(newRange.start + "T00:00:00")) /
                        (1000 * 60 * 60 * 24),
                ) + 1;
            if (diffDays === 14) modeSkala.value = "periodik";
            else if (diffDays === 28) modeSkala.value = "bulanan";
            else modeSkala.value = "custom";
        }

        if (!isRemarkCustom.value) {
            remark.value = computeDefaultRemark(newRange.start, newRange.end);
        }

        isDatePickerOpen.value = false;
        applyFilterTanggal();
    }
}

function setModeSkala(newMode) {
    modeSkala.value = newMode;
    const newEnd = getDefaultEndDate(newMode, tanggalMulai.value);
    tanggalSelesai.value = newEnd;

    const matched = findMatchingPeriode(tanggalMulai.value, newEnd);
    if (matched) {
        selectedPeriodeId.value = String(matched.id);
    } else {
        selectedPeriodeId.value = "all";
    }

    if (!isRemarkCustom.value) {
        remark.value = computeDefaultRemark(tanggalMulai.value, newEnd);
    }

    applyFilterTanggal();
}

function onPeriodeSelectChange() {
    if (selectedPeriodeId.value === "all") {
        applyFilterTanggal();
        return;
    }
    const p = props.periodes?.find(
        (it) => String(it.id) === String(selectedPeriodeId.value),
    );
    if (p && p.tanggal_mulai && p.tanggal_selesai) {
        const newStart = p.tanggal_mulai.substring(0, 10);
        const newEnd = p.tanggal_selesai.substring(0, 10);
        tanggalMulai.value = newStart;
        tanggalSelesai.value = newEnd;
        modeSkala.value = "periodik";

        if (!isRemarkCustom.value) {
            remark.value = computeDefaultRemark(newStart, newEnd);
        }

        applyFilterTanggal();
    }
}

function applyFilterTanggal() {
    if (dateSelectionType.value === "custom_dates") {
        applyCustomDatesFilter();
        return;
    }

    router.get(
        route("petugas.pembayaran-gaji"),
        {
            tanggal_mulai: tanggalMulai.value,
            tanggal_selesai: tanggalSelesai.value,
            periode_id: selectedPeriodeId.value,
            filter_mode: modeSkala.value,
            mode: modePerhitungan.value,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function applyCustomDatesFilter() {
    if (selectedDates.value.length === 0) {
        gajiActionError.value = "Pilih minimal 1 tanggal terlebih dahulu.";
        return;
    }
    gajiActionError.value = "";
    const sorted = [...selectedDates.value].sort();
    tanggalMulai.value = sorted[0];
    tanggalSelesai.value = sorted[sorted.length - 1];

    if (!isRemarkCustom.value) {
        remark.value = computeDefaultRemark();
    }

    router.get(
        route("petugas.pembayaran-gaji"),
        {
            filter_mode: "custom_dates",
            selected_dates: sorted.join(","),
            tanggal_mulai: sorted[0],
            tanggal_selesai: sorted[sorted.length - 1],
            periode_id: "all",
            mode: modePerhitungan.value,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function onDateFilterChange(payload) {
    if (!payload) return;
    tanggalMulai.value = payload.start;
    tanggalSelesai.value = payload.end;
    modeSkala.value = payload.mode;
    selectedPeriodeId.value = payload.periodeId;
    isFilterAllTime.value = !!payload.isAllTime;

    if (!isRemarkCustom.value) {
        remark.value = computeDefaultRemark(payload.start, payload.end);
    }

    applyFilterTanggal();
}

// ─── Multi-Date Picker Calendar Logic (Pilih Tanggal Bebas) ──────────────────
const monthNamesIndo = [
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
const dayHeaders = ["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"];
const availableYears = [2024, 2025, 2026, 2027, 2028, 2029, 2030];

function formatDateStr(year, month, day) {
    const m = String(month + 1).padStart(2, "0");
    const d = String(day).padStart(2, "0");
    return `${year}-${m}-${d}`;
}

const initialCalDate =
    props.initialSelectedDates && props.initialSelectedDates.length > 0
        ? new Date(props.initialSelectedDates[0] + "T00:00:00")
        : props.initialTanggalMulai
          ? new Date(props.initialTanggalMulai + "T00:00:00")
          : new Date();

const calMonth1 = ref(
    isNaN(initialCalDate.getTime())
        ? new Date().getMonth()
        : initialCalDate.getMonth(),
);
const calYear1 = ref(
    isNaN(initialCalDate.getTime())
        ? new Date().getFullYear()
        : initialCalDate.getFullYear(),
);

const calMonth2 = computed(() => (calMonth1.value + 1) % 12);
const calYear2 = computed(() =>
    calMonth1.value === 11 ? calYear1.value + 1 : calYear1.value,
);

function prevCalMonth() {
    if (calMonth1.value === 0) {
        calMonth1.value = 11;
        calYear1.value -= 1;
    } else {
        calMonth1.value -= 1;
    }
}

function nextCalMonth() {
    if (calMonth1.value === 11) {
        calMonth1.value = 0;
        calYear1.value += 1;
    } else {
        calMonth1.value += 1;
    }
}

function onMonth1Change(e) {
    calMonth1.value = parseInt(e.target.value);
}

function onYear1Change(e) {
    calYear1.value = parseInt(e.target.value);
}

function onMonth2Change(e) {
    const val = parseInt(e.target.value);
    if (val === 0) {
        calMonth1.value = 11;
        calYear1.value = calYear2.value - 1;
    } else {
        calMonth1.value = val - 1;
    }
}

function onYear2Change(e) {
    const val = parseInt(e.target.value);
    if (calMonth1.value === 11) {
        calYear1.value = val - 1;
    } else {
        calYear1.value = val;
    }
}

function buildMonthDays(monthIdx, yearVal) {
    const firstDay = new Date(yearVal, monthIdx, 1);
    const startDayOffset = (firstDay.getDay() + 6) % 7;
    const daysInMonth = new Date(yearVal, monthIdx + 1, 0).getDate();
    const prevMonthDays = new Date(yearVal, monthIdx, 0).getDate();

    const days = [];

    // Leading days from previous month
    for (let i = startDayOffset - 1; i >= 0; i--) {
        const dNum = prevMonthDays - i;
        const pMonth = monthIdx === 0 ? 11 : monthIdx - 1;
        const pYear = monthIdx === 0 ? yearVal - 1 : yearVal;
        const dateStr = formatDateStr(pYear, pMonth, dNum);
        days.push({
            dayNum: dNum,
            dateStr,
            isCurrentMonth: false,
            dayOfWeek: startDayOffset - 1 - i,
        });
    }

    // Days in current month
    for (let d = 1; d <= daysInMonth; d++) {
        const curDate = new Date(yearVal, monthIdx, d);
        const dayOfWeek = (curDate.getDay() + 6) % 7;
        const dateStr = formatDateStr(yearVal, monthIdx, d);
        days.push({
            dayNum: d,
            dateStr,
            isCurrentMonth: true,
            dayOfWeek,
        });
    }

    // Trailing days from next month
    const targetTotal = days.length > 35 ? 42 : 35;
    const remaining = targetTotal - days.length;
    for (let d = 1; d <= remaining; d++) {
        const nMonth = monthIdx === 11 ? 0 : monthIdx + 1;
        const nYear = monthIdx === 11 ? yearVal + 1 : yearVal;
        const curDate = new Date(nYear, nMonth, d);
        const dayOfWeek = (curDate.getDay() + 6) % 7;
        const dateStr = formatDateStr(nYear, nMonth, d);
        days.push({
            dayNum: d,
            dateStr,
            isCurrentMonth: false,
            dayOfWeek,
        });
    }

    return days;
}

const month1Days = computed(() =>
    buildMonthDays(calMonth1.value, calYear1.value),
);
const month2Days = computed(() =>
    buildMonthDays(calMonth2.value, calYear2.value),
);

// State Modal Popover Multi-Date Picker (Persis DateRangePicker)
const isCustomDatePickerOpen = ref(false);
const tempSelectedDates = ref([...selectedDates.value]);

const customDatesSummaryLabel = computed(() => {
    if (selectedDates.value.length === 0) {
        return "Pilih Tanggal Presensi";
    }
    if (selectedDates.value.length === 1) {
        return formatTanggalIndo(selectedDates.value[0]);
    }
    return `${selectedDates.value.length} Hari Terpilih`;
});

function toggleCustomDatePicker() {
    if (!isCustomDatePickerOpen.value) {
        tempSelectedDates.value = [...selectedDates.value];
        isCustomDatePickerOpen.value = true;
    } else {
        isCustomDatePickerOpen.value = false;
    }
}

function cancelCustomDatePicker() {
    tempSelectedDates.value = [...selectedDates.value];
    isCustomDatePickerOpen.value = false;
}

function applyTempDatesAndClose() {
    if (tempSelectedDates.value.length === 0) return;
    selectedDates.value = [...tempSelectedDates.value].sort();
    isCustomDatePickerOpen.value = false;
    applyCustomDatesFilter();
}

function toggleTempDate(dateStr) {
    const idx = tempSelectedDates.value.indexOf(dateStr);
    if (idx >= 0) {
        tempSelectedDates.value.splice(idx, 1);
    } else {
        tempSelectedDates.value.push(dateStr);
        tempSelectedDates.value.sort();
    }
}

function isTempDateSelected(dateStr) {
    return tempSelectedDates.value.includes(dateStr);
}

function isDateSelected(dateStr) {
    return selectedDates.value.includes(dateStr);
}

function toggleDate(dateStr) {
    toggleTempDate(dateStr);
}

function removeSelectedDate(dateStr) {
    const idx = selectedDates.value.indexOf(dateStr);
    if (idx >= 0) {
        selectedDates.value.splice(idx, 1);
        tempSelectedDates.value = [...selectedDates.value];
        applyCustomDatesFilter();
    }
}

function selectWorkdays(monthIdx, yearVal, includeSaturday = false) {
    const daysInMonth = new Date(yearVal, monthIdx + 1, 0).getDate();
    const toAdd = [];
    for (let d = 1; d <= daysInMonth; d++) {
        const cur = new Date(yearVal, monthIdx, d);
        const dayOfWeek = (cur.getDay() + 6) % 7;
        const isWorkday = includeSaturday ? dayOfWeek < 6 : dayOfWeek < 5;
        if (isWorkday) {
            toAdd.push(formatDateStr(yearVal, monthIdx, d));
        }
    }
    const set = new Set([...tempSelectedDates.value, ...toAdd]);
    tempSelectedDates.value = Array.from(set).sort();
}

function selectAllMonthDays(monthIdx, yearVal) {
    const daysInMonth = new Date(yearVal, monthIdx + 1, 0).getDate();
    const toAdd = [];
    for (let d = 1; d <= daysInMonth; d++) {
        toAdd.push(formatDateStr(yearVal, monthIdx, d));
    }
    const set = new Set([...tempSelectedDates.value, ...toAdd]);
    tempSelectedDates.value = Array.from(set).sort();
}

function selectTodayOnly() {
    tempSelectedDates.value = [todayStr.value];
}

function clearAllSelectedDates() {
    tempSelectedDates.value = [];
}

function applyWorkdaysBar(monthIdx, yearVal, includeSaturday = false) {
    selectWorkdays(monthIdx, yearVal, includeSaturday);
    selectedDates.value = [...tempSelectedDates.value];
    applyCustomDatesFilter();
}

function applyAllMonthDaysBar(monthIdx, yearVal) {
    selectAllMonthDays(monthIdx, yearVal);
    selectedDates.value = [...tempSelectedDates.value];
    applyCustomDatesFilter();
}

function applyTodayOnlyBar() {
    selectTodayOnly();
    selectedDates.value = [...tempSelectedDates.value];
    applyCustomDatesFilter();
}

function clearAllSelectedDatesBar() {
    clearAllSelectedDates();
    selectedDates.value = [];
}

function convertRangeToCustomDates() {
    const list = getDatesInRange(tanggalMulai.value, tanggalSelesai.value);
    selectedDates.value = list.length > 0 ? list : [todayStr.value];
    tempSelectedDates.value = [...selectedDates.value];
    dateSelectionType.value = "custom_dates";
    isCustomDatePickerOpen.value = true;
}

function switchDateSelectionType(type) {
    if (dateSelectionType.value === type) return;
    dateSelectionType.value = type;

    if (type === "range") {
        isCustomDatePickerOpen.value = false;
        if (selectedPeriodeId.value && selectedPeriodeId.value !== "all") {
            modeSkala.value = "periode";
        } else {
            modeSkala.value =
                tanggalMulai.value === tanggalSelesai.value
                    ? "hari_ini"
                    : "rentang";
        }
        applyFilterTanggal();
    } else if (type === "custom_dates") {
        if (selectedDates.value.length === 0) {
            selectedDates.value = getDatesInRange(
                tanggalMulai.value,
                tanggalSelesai.value,
            );
            if (selectedDates.value.length === 0) {
                selectedDates.value = [todayStr.value];
            }
        }
        tempSelectedDates.value = [...selectedDates.value];
        isCustomDatePickerOpen.value = true;
    }
}

watch(
    selectedDates,
    () => {
        if (
            !isRemarkCustom.value &&
            dateSelectionType.value === "custom_dates"
        ) {
            remark.value = computeDefaultRemark();
        }
    },
    { deep: true },
);

// BNI Direct Inhouse Headers
const rekDebet = ref(props.summary?.rek_debet_default || "5268080021123800");

const tglTransaksi = computed(() => {
    return tanggalSelesai.value || new Date().toISOString().slice(0, 10);
});

function formatDDMMYYYY(dStr) {
    if (!dStr) {
        const now = new Date();
        const dd = String(now.getDate()).padStart(2, "0");
        const mm = String(now.getMonth() + 1).padStart(2, "0");
        const yyyy = now.getFullYear();
        return `${dd}-${mm}-${yyyy}`;
    }
    const parts = String(dStr).split("-");
    if (parts.length === 3) {
        return `${parts[2]}-${parts[1]}-${parts[0]}`;
    }
    const now = new Date(dStr);
    if (!isNaN(now.getTime())) {
        const dd = String(now.getDate()).padStart(2, "0");
        const mm = String(now.getMonth() + 1).padStart(2, "0");
        const yyyy = now.getFullYear();
        return `${dd}-${mm}-${yyyy}`;
    }
    return dStr;
}

function computeDefaultRemark(startStr, endStr) {
    if (
        dateSelectionType.value === "custom_dates" &&
        selectedDates.value.length > 0
    ) {
        const sorted = [...selectedDates.value].sort();
        const count = sorted.length;
        if (count === 1) {
            return `Gaji Petugas SPPG ${formatDDMMYYYY(sorted[0])}`;
        }
        const first = formatDDMMYYYY(sorted[0]);
        const last = formatDDMMYYYY(sorted[count - 1]);
        return `Gaji Petugas SPPG (${count} Tgl: ${first} s/d ${last})`;
    }

    const start = startStr || tanggalMulai.value;
    const end = endStr || tanggalSelesai.value || start;

    if (!start && !end) {
        const todayFmt = formatDDMMYYYY(new Date().toISOString().slice(0, 10));
        return `Gaji Petugas SPPG ${todayFmt}`;
    }

    const startFmt = formatDDMMYYYY(start);
    const endFmt = formatDDMMYYYY(end);

    // Jika tanggal tunggal (start sama dengan end)
    if (!end || start === end) {
        return `Gaji Petugas SPPG ${startFmt}`;
    }

    // Jika rentang atau periode
    return `Gaji Petugas SPPG ${startFmt} s/d ${endFmt}`;
}

const isRemarkCustom = ref(false);
const remark = ref(
    computeDefaultRemark(tanggalMulai.value, tanggalSelesai.value),
);

function resetDefaultRemark() {
    isRemarkCustom.value = false;
    remark.value = computeDefaultRemark(
        tanggalMulai.value,
        tanggalSelesai.value,
    );
}

watch([tanggalMulai, tanggalSelesai], ([newStart, newEnd]) => {
    if (!isRemarkCustom.value && newStart && newEnd) {
        remark.value = computeDefaultRemark(newStart, newEnd);
    }
});

// Table Search & Filter
const searchQuery = ref("");
const filterJabatan = ref("all");
const filterRekening = ref("all"); // 'all' | 'siap' | 'invalid_zero' | 'empty' | 'valid'

// Helper Parser Multi-Jabatan (Sinkron dengan Daftar Petugas)
function parseJabatanList(str) {
    if (!str) return [];
    const normalized = str
        .replace(/\(a\.k\.a\.?\s*([^)]+)\)/gi, ", $1")
        .replace(/\ba\.k\.a\.?\s+/gi, ", ")
        .replace(/\((Koordinator[^)]*)\)/gi, ", $1")
        .replace(/\bKoordinator\s*[12]\b/gi, "Koordinator");
    const parts = normalized.split(/[,&/]/);
    return parts
        .map((s) => s.trim().replace(/^[\s()]+|[\s()]+$/g, ""))
        .filter(Boolean);
}

// Helper Filter Multi-Jabatan
function matchJabatan(petugasJabatan, filterVal) {
    if (!filterVal || filterVal === "all") return true;
    const list = parseJabatanList(petugasJabatan);
    return (
        list.some((j) => j.toLowerCase() === filterVal.toLowerCase()) ||
        (petugasJabatan || "").toLowerCase().includes(filterVal.toLowerCase())
    );
}

// Helper Badge Divisi / Jabatan
function getJabatanBadgeClass(jabatan) {
    if (!jabatan) return "bg-slate-100 text-slate-700 border-slate-200";
    const j = jabatan.toLowerCase();
    if (j.includes("kepala sppg")) return "bg-emerald-50 text-emerald-700 border-emerald-200 font-semibold";
    if (j.includes("pengawas gizi") || j.includes("pengawas keuangan") || j.includes("plog") || j.includes("plok")) return "bg-teal-50 text-teal-700 border-teal-200 font-semibold";
    if (j.includes("lapangan")) return "bg-blue-50 text-blue-700 border-blue-200";
    if (j === "koordinator" || j.startsWith("koordinator ")) return "bg-sky-100 text-sky-800 border-sky-300 font-semibold";
    if (j.includes("chef")) return "bg-amber-50 text-amber-700 border-amber-200";
    if (j.includes("pengolahan") || j.includes("masak")) return "bg-orange-50 text-orange-700 border-orange-200";
    if (j.includes("persiapan")) return "bg-yellow-50 text-yellow-800 border-yellow-200";
    if (j.includes("pemorsian")) return "bg-indigo-50 text-indigo-700 border-indigo-200";
    if (j.includes("pengemudi") || j.includes("distribusi")) return "bg-cyan-50 text-cyan-800 border-cyan-200";
    if (j.includes("cuci")) return "bg-teal-50 text-teal-700 border-teal-200";
    if (j.includes("admin")) return "bg-indigo-50 text-indigo-700 border-indigo-200";
    if (j.includes("kebersihan")) return "bg-purple-50 text-purple-700 border-purple-200";
    if (j.includes("keamanan")) return "bg-rose-50 text-rose-700 border-rose-200";
    return "bg-slate-50 text-slate-700 border-slate-200";
}

// ─── Perhitungan Amount Rows Petugas ──────────────────────────────────────────
const rows = ref([]);

function calculateAutoAmount(p, mode) {
    const rateBgn = parseInt(p.gaji_harian_bgn) || 0; // Total Gaji BGN (tanpa menghitung bonus harian mitra)
    if (mode === "presensi") {
        if (
            props.mandaysMap[p.id]?.total_gaji_presensi !== undefined &&
            props.mandaysMap[p.id]?.total_gaji_presensi !== null
        ) {
            return props.mandaysMap[p.id].total_gaji_presensi;
        }
        const mandays = props.mandaysMap[p.id]?.mandays ?? 0;
        return Math.round(mandays * rateBgn);
    } else if (mode === "bgn_20") {
        return rateBgn * 20;
    } else if (
        mode === "penuh_rentang" ||
        mode === "periodik_14" ||
        mode === "bulanan_28"
    ) {
        return rateBgn * rentangHariCount.value;
    }
    return 0;
}

function initRows() {
    rows.value = props.petugas.map((p) => {
        const mandaysInfo = props.mandaysMap[p.id] || {
            mandays: 0,
            hadir: 0,
            setengah: 0,
            libur: 0,
            izin: 0,
            sakit: 0,
            tk: 0,
        };
        const autoAmt = calculateAutoAmount(p, modePerhitungan.value);
        const hasRekening = Boolean(
            p.nomor_rekening && p.nomor_rekening.trim().length >= 5,
        );
        const rateBgn = parseInt(p.gaji_harian_bgn) || 0;
        const bonusMitra = parseInt(p.bonus_harian_mitra) || 0;
        const isValid = p.status === "Aktif" && hasRekening && autoAmt > 0;
        return {
            petugas: p,
            selected: isValid,
            mandaysInfo,
            rateHarian: rateBgn,
            rateHarianBgn: rateBgn,
            bonusHarianMitra: bonusMitra,
            amount: autoAmt,
            isCustom: false,
        };
    });
}

// Inisialisasi awal
initRows();

// Sinkronisasi saat props atau mode berubah
watch(
    () => [props.petugas, props.mandaysMap],
    () => {
        initRows();
    },
    { deep: true },
);

function applyModePerhitungan(newMode) {
    modePerhitungan.value = newMode;
    rows.value.forEach((r) => {
        if (!r.isCustom) {
            r.amount = calculateAutoAmount(r.petugas, newMode);
        }
        const hasRek = Boolean(
            r.petugas.nomor_rekening &&
            r.petugas.nomor_rekening.trim().length >= 5,
        );
        if (r.amount <= 0 || !hasRek || r.petugas.status !== "Aktif") {
            r.selected = false;
        } else if (!r.isCustom) {
            r.selected = true;
        }
    });
}

function resetRowAmount(r) {
    r.amount = calculateAutoAmount(r.petugas, modePerhitungan.value);
    r.isCustom = false;
    const hasRek = Boolean(
        r.petugas.nomor_rekening && r.petugas.nomor_rekening.trim().length >= 5,
    );
    r.selected = r.amount > 0 && hasRek && r.petugas.status === "Aktif";
}

function handleAmountInput(r, valStr) {
    const cleanDigits = String(valStr).replace(/\D/g, "");
    const intVal = cleanDigits === "" ? 0 : parseInt(cleanDigits, 10);
    r.amount = intVal;
    r.isCustom = true;
    const hasRek = Boolean(
        r.petugas.nomor_rekening && r.petugas.nomor_rekening.trim().length >= 5,
    );
    if (intVal <= 0) {
        r.selected = false;
    } else if (hasRek && r.petugas.status === "Aktif") {
        r.selected = true;
    }
}

// ─── Filtered Table Rows ──────────────────────────────────────────────────────
const filteredRows = computed(() => {
    return rows.value.filter((r) => {
        const p = r.petugas;
        // Search text
        if (searchQuery.value.trim()) {
            const q = searchQuery.value.toLowerCase().trim();
            const matchNama = (p.nama || "").toLowerCase().includes(q);
            const matchNik = (p.nik || "").toLowerCase().includes(q);
            const matchRek = (p.nomor_rekening || "").toLowerCase().includes(q);
            const matchJab = parseJabatanList(p.jabatan).some((j) => j.toLowerCase().includes(q)) || (p.jabatan || "").toLowerCase().includes(q);
            if (!matchNama && !matchNik && !matchRek && !matchJab) {
                return false;
            }
        }

        // Filter Jabatan (Mendukung Multi-Jabatan)
        if (filterJabatan.value !== "all") {
            if (!matchJabatan(p.jabatan, filterJabatan.value)) {
                return false;
            }
        }

        // Filter Status Rekening & Validitas Penggajian
        const hasRek = Boolean(
            p.nomor_rekening && p.nomor_rekening.trim().length >= 5,
        );
        if (
            filterRekening.value === "siap" &&
            (!hasRek || r.amount <= 0 || p.status !== "Aktif")
        )
            return false;
        if (filterRekening.value === "invalid_zero" && r.amount > 0)
            return false;
        if (filterRekening.value === "empty" && hasRek) return false;
        if (filterRekening.value === "valid" && !hasRek) return false;

        return true;
    }).slice().sort((a, b) => {
        const aNon = a.petugas?.status === 'Nonaktif' ? 1 : 0;
        const bNon = b.petugas?.status === 'Nonaktif' ? 1 : 0;
        if (aNon !== bNon) return aNon - bNon;
        return ((a.petugas?.urutan ?? 0) - (b.petugas?.urutan ?? 0)) || ((a.petugas?.id ?? 0) - (b.petugas?.id ?? 0));
    });
});

// Selection All Toggle (Hanya centang personil valid: rekening ada & gaji > 0)
const selectableFilteredRows = computed(() => {
    return filteredRows.value.filter((r) => {
        const hasRek = Boolean(
            r.petugas.nomor_rekening &&
            r.petugas.nomor_rekening.trim().length >= 5,
        );
        return r.petugas.status === "Aktif" && hasRek && r.amount > 0;
    });
});

const isAllFilteredSelected = computed(() => {
    const validRows = selectableFilteredRows.value;
    if (validRows.length === 0) return false;
    return validRows.every((r) => r.selected);
});

function toggleSelectAll() {
    const targetState = !isAllFilteredSelected.value;
    filteredRows.value.forEach((r) => {
        const hasRek = Boolean(
            r.petugas.nomor_rekening &&
            r.petugas.nomor_rekening.trim().length >= 5,
        );
        const isValid = r.petugas.status === "Aktif" && hasRek && r.amount > 0;
        if (targetState) {
            r.selected = isValid;
        } else {
            r.selected = false;
        }
    });
}

// ─── KPI Summaries ────────────────────────────────────────────────────────────
const selectedRows = computed(() => rows.value.filter((r) => r.selected));
const totalSelectedCount = computed(() => selectedRows.value.length);
const totalSelectedMandays = computed(() => {
    return selectedRows.value.reduce(
        (acc, r) => acc + (Number(r.mandaysInfo?.mandays) || 0),
        0
    );
});
const totalPayrollAmount = computed(() => {
    return selectedRows.value.reduce((acc, r) => acc + (r.amount || 0), 0);
});
const averagePayroll = computed(() => {
    if (totalSelectedCount.value === 0) return 0;
    return Math.round(totalPayrollAmount.value / totalSelectedCount.value);
});
const readyBniCount = computed(() => {
    return selectedRows.value.filter((r) => {
        const rek = r.petugas.nomor_rekening;
        return rek && rek.trim().length >= 5;
    }).length;
});
const missingRekeningCount = computed(() => {
    return selectedRows.value.filter((r) => {
        const rek = r.petugas.nomor_rekening;
        return !rek || rek.trim().length < 5;
    }).length;
});

// ─── Modal Kuitansi Pembayaran Gaji ──────────────────────────────────────────
const isKwitansiModalOpen = ref(false);
const kwitansiInitialPetugasId = ref(null);

function openKwitansiModal(petugasId = null) {
    kwitansiInitialPetugasId.value = petugasId;
    isKwitansiModalOpen.value = true;
}

const defaultPengawasKeuangan = computed(() => {
    const pengawas = props.petugas?.find((p) =>
        (p.jabatan || "").toLowerCase().includes("pengawas keuangan"),
    );
    return (
        pengawas?.nama ||
        props.unitSppg?.nama_pengawas_keuangan ||
        "I Gusti Ayu Made Padmi Swari"
    );
});

// ─── BNI Direct CSV Generator (Clean & Compliant) ─────────────────────────────
function sanitizeBniText(text, maxLen = 40) {
    if (!text) return "";
    const restricted = [
        ",",
        "`",
        "~",
        "!",
        "@",
        "#",
        "$",
        "%",
        "^",
        "&",
        "*",
        "_",
        "{",
        "}",
        "<",
        ">",
        "[",
        "]",
        "=",
        "\\",
        ";",
        '"',
        "'",
    ];
    let cleaned = String(text);
    restricted.forEach((c) => {
        cleaned = cleaned.split(c).join(" ");
    });
    cleaned = cleaned.replace(/\s+/g, " ").trim();
    return cleaned.slice(0, maxLen);
}

function splitBniRemarks(fullRemark) {
    const cleaned = sanitizeBniText(fullRemark || "", 83);
    if (!cleaned) {
        return { remark1: "", remark2: "" };
    }
    if (cleaned.length <= 33) {
        return { remark1: cleaned, remark2: "" };
    }
    const slice33 = cleaned.slice(0, 33);
    const lastSpace = slice33.lastIndexOf(" ");
    if (lastSpace > 15) {
        const rem1 = cleaned.slice(0, lastSpace).trim();
        const rem2 = cleaned.slice(lastSpace + 1, lastSpace + 1 + 50).trim();
        return { remark1: rem1, remark2: rem2 };
    }
    const rem1 = cleaned.slice(0, 33).trim();
    const rem2 = cleaned.slice(33, 33 + 50).trim();
    return { remark1: rem1, remark2: rem2 };
}

const splitRemarkPreview = computed(() => {
    return splitBniRemarks(remark.value);
});

function getPersonMandays(r) {
    if (r.mandaysInfo && typeof r.mandaysInfo.mandays === "number") {
        return r.mandaysInfo.mandays;
    }
    const rate =
        parseInt(r.rateHarianBgn || r.petugas?.gaji_harian_bgn, 10) || 0;
    const amount = parseInt(r.amount, 10) || 0;
    if (rate > 0 && amount > 0) {
        return Math.round(amount / rate);
    }
    return 1;
}

function getPersonHadirDates(r) {
    if (
        Array.isArray(r.mandaysInfo?.hadir_dates) &&
        r.mandaysInfo.hadir_dates.length > 0
    ) {
        return [...r.mandaysInfo.hadir_dates].sort();
    }
    const pId = r.petugas?.id;
    if (pId && props.initialPresensiMap && props.initialPresensiMap[pId]) {
        const datesMap = props.initialPresensiMap[pId];
        const hadir = Object.keys(datesMap).filter((d) =>
            ["H", "H2"].includes(datesMap[d]),
        );
        if (hadir.length > 0) {
            return hadir.sort();
        }
    }
    if (r.mandaysInfo?.hadir_single_date) {
        return [r.mandaysInfo.hadir_single_date];
    }
    if (tanggalMulai.value && tanggalSelesai.value) {
        if (tanggalMulai.value === tanggalSelesai.value) {
            return [tanggalMulai.value];
        }
        return [tanggalMulai.value, tanggalSelesai.value];
    }
    return [todayStr.value];
}

function getCleanRemarkPrefix() {
    let prefix = "Gaji Petugas SPPG";
    if (remark.value) {
        const cleaned = remark.value
            .split(/\s*(?:\(\s*\d+\s*Tgl[:\s]|\d{2}[-/]\d{2}[-/]\d{4})/i)[0]
            ?.trim();
        if (cleaned) {
            prefix = cleaned;
        }
    }
    return prefix;
}

function computePersonRemark(r) {
    if (modePerhitungan.value !== "presensi") {
        return remark.value;
    }

    const dates = getPersonHadirDates(r);
    const prefix = getCleanRemarkPrefix();

    if (dates.length === 1) {
        return `${prefix} ${formatDDMMYYYY(dates[0])}`;
    }

    if (dates.length > 1) {
        const first = formatDDMMYYYY(dates[0]);
        const last = formatDDMMYYYY(dates[dates.length - 1]);
        if (first === last) {
            return `${prefix} ${first}`;
        }
        return `${prefix} ${first} s/d ${last}`;
    }

    return remark.value || `${prefix} ${formatDDMMYYYY(todayStr.value)}`;
}

const remarkSummaryGroups = computed(() => {
    const items = selectedRows.value.filter((r) => r.amount > 0);
    const counts = new Map();
    items.forEach((r) => {
        const rem = computePersonRemark(r);
        counts.set(rem, (counts.get(rem) || 0) + 1);
    });
    return Array.from(counts.entries()).map(([text, count]) => ({
        text,
        count,
    }));
});

const hasDiverseRemarks = computed(() => {
    return remarkSummaryGroups.value.length > 1;
});

const showDynamicRemarkInfo = computed(() => {
    if (remarkSummaryGroups.value.length === 0) return false;
    if (remarkSummaryGroups.value.length > 1) return true;
    return remarkSummaryGroups.value[0].text !== remark.value;
});

function buildBniDirectCsvContent() {
    const items = selectedRows.value.filter((r) => r.amount > 0);
    const now = new Date();
    const pad = (n) => String(n).padStart(2, "0");

    const YYYY = now.getFullYear();
    const MM = pad(now.getMonth() + 1);
    const DD = pad(now.getDate());
    const HH = pad(now.getHours());
    const mm = pad(now.getMinutes());
    const ss = pad(now.getSeconds());

    const timestampCreation = `${YYYY}/${MM}/${DD}_${HH}:${mm}:${ss}`;
    const timestampFile = `${YYYY}${MM}${DD}_${HH}${mm}${ss}`;

    const cleanRekDebet =
        String(rekDebet.value).replace(/\D/g, "").slice(0, 16) ||
        "5268080021123800";
    const cleanTglTransaksi = tglTransaksi.value
        ? tglTransaksi.value.replace(/-/g, "")
        : `${YYYY}${MM}${DD}`;

    const totalRecords = items.length;
    const totalAmount = items.reduce(
        (sum, r) => sum + (parseInt(r.amount, 10) || 0),
        0,
    );

    // Line 1: Timestamp dan total baris (records + 2 baris header), diikuti 18 koma (total 20 kolom)
    const line1 = `${timestampCreation},${totalRecords + 2}${",".repeat(18)}`;

    // Line 2: 'P', TglTransaksi, RekDebet, TotalRecord, TotalAmount, diikuti 15 koma (total 20 kolom)
    const line2 = `P,${cleanTglTransaksi},${cleanRekDebet},${totalRecords},${totalAmount}${",".repeat(15)}`;

    const csvLines = [line1, line2];

    items.forEach((r) => {
        const rekTujuan = String(r.petugas.nomor_rekening || "")
            .replace(/\D/g, "")
            .slice(0, 16);
        const namaClean = sanitizeBniText(r.petugas.nama || "", 40);
        const amount = parseInt(r.amount, 10) || 0;
        const email = (r.petugas.email || "").trim();
        const hasEmail = email.includes("@") && email.includes(".");

        const personRemark = computePersonRemark(r);
        const { remark1: personRem1, remark2: personRem2 } =
            splitBniRemarks(personRemark);

        // 20 columns:
        // Col 0: Rek. Tujuan(16)
        // Col 1: Nama Penerima(40)
        // Col 2: Amount
        // Col 3: Remark1(33)
        // Col 4: Remark2(50)
        // Col 5..15: Empty
        // Col 16: EMAIL FLAG(1) -> 'N' atau 'Y'
        // Col 17: Email(100)
        // Col 18: Reff Num(16) -> Empty
        // Col 19: FLAG(1) -> 'N'
        const cols = [
            rekTujuan,
            namaClean,
            String(amount),
            personRem1,
            personRem2,
            "",
            "",
            "",
            "",
            "",
            "",
            "",
            "",
            "",
            "",
            "",
            hasEmail ? "Y" : "N",
            hasEmail ? email : "",
            "",
            "N",
        ];
        csvLines.push(cols.join(","));
    });

    return {
        csvString: csvLines.join("\r\n") + "\r\n",
        filename: `Uploadfile_IH_${timestampFile}.csv`,
        totalRecords,
        totalAmount,
    };
}

// ─── Trigger Download CSV ─────────────────────────────────────────────────────
const isDownloading = ref(false);
const downloadSuccess = ref(false);
const gajiActionError = ref("");
const pendingBniExportType = ref(null); // 'csv' | 'xls' | null

function executeDownloadCsv() {
    pendingBniExportType.value = null;
    isDownloading.value = true;
    try {
        const { csvString, filename } = buildBniDirectCsvContent();
        const blob = new Blob([csvString], { type: "text/csv;charset=utf-8;" });
        const url = URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);

        downloadSuccess.value = true;
        setTimeout(() => {
            downloadSuccess.value = false;
        }, 4000);
    } catch (e) {
        gajiActionError.value = "Gagal membuat file CSV: " + (e?.message || "Terjadi kesalahan");
    } finally {
        isDownloading.value = false;
    }
}

function triggerDownloadCsv() {
    gajiActionError.value = "";
    if (totalSelectedCount.value === 0) {
        gajiActionError.value = "Pilih minimal 1 petugas untuk digaji.";
        return;
    }

    if (missingRekeningCount.value > 0) {
        pendingBniExportType.value = "csv";
        return;
    }

    executeDownloadCsv();
}

// ─── Trigger Download Template .XLS & CSV BNI Direct ─────────────────────────
const isBniDropdownOpen = ref(false);
const isDownloadingExcel = ref(false);
const downloadExcelSuccess = ref(false);

async function triggerDownloadExcel() {
    gajiActionError.value = "";
    if (totalSelectedCount.value === 0) {
        gajiActionError.value = "Pilih minimal 1 petugas untuk ekspor ke template .xls.";
        return;
    }

    if (missingRekeningCount.value > 0) {
        pendingBniExportType.value = "xls";
        return;
    }

    await executeDownloadExcel();
}

async function executeDownloadExcel() {
    pendingBniExportType.value = null;
    isDownloadingExcel.value = true;
    try {
        const validItems = selectedRows.value
            .filter((r) => (parseInt(r.amount, 10) || 0) > 0)
            .map((r) => {
                const personRemark = computePersonRemark(r);
                const { remark1: personRem1, remark2: personRem2 } =
                    splitBniRemarks(personRemark);
                return {
                    rek_tujuan: String(r.petugas?.nomor_rekening || "")
                        .replace(/\D/g, "")
                        .slice(0, 16),
                    nama: String(r.petugas?.nama || "").trim(),
                    amount: parseInt(r.amount, 10) || 0,
                    email: String(r.petugas?.email || "").trim(),
                    remark: personRemark,
                    remark1: personRem1,
                    remark2: personRem2,
                };
            });

        if (validItems.length === 0) {
            gajiActionError.value = "Tidak ada petugas terpilih dengan nominal gaji di atas 0.";
            return;
        }

        const response = await axios.post(
            route("petugas.pembayaran-gaji.download-xls"),
            {
                items: validItems,
                rek_debet: rekDebet.value,
                tgl_transaksi: tglTransaksi.value,
                remark: remark.value,
            },
            { responseType: "blob" },
        );

        const blob = new Blob([response.data], {
            type: "application/vnd.ms-excel",
        });
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.setAttribute("download", "BNIDIRECT-EXCEL_TEMPLATE_v1.9.6.xls");
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);

        downloadExcelSuccess.value = true;
        setTimeout(() => {
            downloadExcelSuccess.value = false;
        }, 5000);
    } catch (e) {
        let errorMsg = "Terjadi kesalahan saat memproses file template .xls.";
        if (e.response?.data instanceof Blob) {
            try {
                const text = await e.response.data.text();
                const json = JSON.parse(text);
                if (json.message) errorMsg = json.message;
                else if (json.error) errorMsg = json.error;
                else if (json.errors)
                    errorMsg = Object.values(json.errors).flat().join("\n");
            } catch (_) {}
        } else if (e.response?.data?.message) {
            errorMsg = e.response.data.message;
        } else if (e.response?.data?.error) {
            errorMsg = e.response.data.error;
        } else if (e.message) {
            errorMsg = e.message;
        }
        gajiActionError.value = errorMsg;
    } finally {
        isDownloadingExcel.value = false;
    }
}

// ─── Mapping Jabatan ke Peran Standar BGN (Template Relawan Harian) ────────────
function mapJabatanToPeran(jabatan) {
    if (!jabatan) return "Pengawas Sanitasi";
    const jList = parseJabatanList(jabatan).map((s) => s.toLowerCase());
    const full = String(jabatan).toLowerCase();
    const has = (keyword) => jList.some((s) => s.includes(keyword)) || full.includes(keyword);

    if (has("chef") || has("masak")) return "Juru Masak";
    if (has("koordinator lapangan") || has("aslap")) return "Asisten Lapangan/Aslap";
    if (has("persiapan")) return "Persiapan Bahan Makanan";
    if (has("pengolahan")) return "Pengolahan Bahan Makanan";
    if (has("pemorsian")) return "Pemorsian";
    if (has("pengemudi") || has("distribusi") || has("sopir") || has("driver")) return "Distribusi";
    if (has("cuci") || has("ompreng") || has("pencuci")) return "Pencuci Alat Makan";
    if (has("kebersihan")) return "Petugas Kebersihan";
    if (has("keamanan") || has("satpam") || has("security")) return "Petugas Keamanan";
    if (has("sanitasi") || has("gizi")) return "Pengawas Sanitasi";
    if (has("packing") || has("kemas")) return "Packing";
    if (has("posyandu")) return "Kader Posyandu";
    if (has("satuan pendidikan") || has("sekolah")) return "Penanggung Jawab Satuan Pendidikan";
    return "Pengawas Sanitasi";
}

// ─── Trigger Download Template Daftar Relawan Harian (.XLSX) ─────────────────
const isDownloadingRelawan = ref(false);
const downloadRelawanSuccess = ref(false);

async function triggerDownloadRelawanExcel() {
    gajiActionError.value = "";
    if (totalSelectedCount.value === 0) {
        gajiActionError.value =
            "Pilih minimal 1 petugas untuk diekspor ke Daftar Relawan Harian.";
        return;
    }

    isDownloadingRelawan.value = true;
    try {
        const validItems = selectedRows.value
            .filter(
                (r) =>
                    r.petugas?.status === "Aktif" &&
                    (parseInt(r.amount, 10) || 0) > 0,
            )
            .map((r, idx) => {
                const totalNominal = parseInt(r.amount, 10) || 0;
                const peran = mapJabatanToPeran(r.petugas?.jabatan);
                const hasRekening = Boolean(
                    r.petugas?.nomor_rekening &&
                    r.petugas.nomor_rekening.trim().length >= 5,
                );
                const metodeBayar = hasRekening ? "Transfer" : "Tunai";

                return {
                    no: idx + 1,
                    nama: String(r.petugas?.nama || "").trim(),
                    peran: peran,
                    hari_kerja: 1,
                    besaran_harian: totalNominal,
                    metode_bayar: metodeBayar,
                    tanggal_bayar: tglTransaksi.value,
                    keterangan: "",
                };
            });

        if (validItems.length === 0) {
            gajiActionError.value =
                "Tidak ada petugas aktif terpilih dengan nominal gaji di atas 0.";
            return;
        }

        const response = await axios.post(
            route("petugas.pembayaran-gaji.download-relawan-harian"),
            {
                items: validItems,
                tgl_transaksi: tglTransaksi.value,
                tanggal_mulai: tanggalMulai.value,
                tanggal_selesai: tanggalSelesai.value,
                periode_label: selectedPeriode.value
                    ? `Periode ${selectedPeriode.value.nomor_periode}`
                    : "",
            },
            { responseType: "blob" },
        );

        const blob = new Blob([response.data], {
            type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        });
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        const formatDmy = (val) => {
            if (!val) return "";
            const parts = String(val).split("-");
            return parts.length === 3 && parts[0].length === 4
                ? `${parts[2]}-${parts[1]}-${parts[0]}`
                : val;
        };

        const mulaiDmy = formatDmy(tanggalMulai.value);
        const selesaiDmy = formatDmy(tanggalSelesai.value);
        const dateLabel = (mulaiDmy && selesaiDmy && mulaiDmy !== selesaiDmy)
            ? `${mulaiDmy}_sd_${selesaiDmy}`
            : (mulaiDmy || formatDmy(tglTransaksi.value) || formatDmy(new Date().toISOString().slice(0, 10)));

        link.setAttribute(
            "download",
            `Payroll ERP Gaji Petugas SPPG ${dateLabel}.xlsx`,
        );
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);

        downloadRelawanSuccess.value = true;
        setTimeout(() => {
            downloadRelawanSuccess.value = false;
        }, 5000);
    } catch (e) {
        let errorMsg =
            "Terjadi kesalahan saat memproses file Payroll ERP Gaji Petugas.";
        if (e.response?.data instanceof Blob) {
            try {
                const text = await e.response.data.text();
                const json = JSON.parse(text);
                if (json.message) errorMsg = json.message;
                else if (json.error) errorMsg = json.error;
                else if (json.errors)
                    errorMsg = Object.values(json.errors).flat().join("\n");
            } catch (_) {}
        } else if (e.response?.data?.message) {
            errorMsg = e.response.data.message;
        } else if (e.response?.data?.error) {
            errorMsg = e.response.data.error;
        } else if (e.message) {
            errorMsg = e.message;
        }
        gajiActionError.value = errorMsg;
    } finally {
        isDownloadingRelawan.value = false;
    }
}

// ─── Modal Konfirmasi Ajukan Pembayaran Gaji ke Menu Transaksi ─────────────────
const showAjukanModal = ref(false);
const isSubmittingTrx = ref(false);
const currentStatusPengajuan = ref(props.statusPengajuan);
watch(
    () => props.statusPengajuan,
    (val) => {
        currentStatusPengajuan.value = val;
    }
);
const showResultModal = ref(false);
const resultModalData = ref({
    title: "",
    message: "",
    nomorTransaksi: "",
    isError: false,
});

function handleAjukanPembayaranGaji() {
    if (totalSelectedCount.value === 0 || totalPayrollAmount.value <= 0) {
        resultModalData.value = {
            title: "Tidak Ada Personil",
            message: "Tidak ada personil aktif dengan hak honor untuk diajukan pembayarannya.",
            nomorTransaksi: "",
            isError: true,
        };
        showResultModal.value = true;
        return;
    }
    showAjukanModal.value = true;
}

async function confirmAjukanPembayaranGaji() {
    const tgl = tanggalSelesai.value || tanggalMulai.value || new Date().toISOString().slice(0, 10);
    const label = labelSiklus.value || `${formatTanggalIndo(tanggalMulai.value)} s/d ${formatTanggalIndo(tanggalSelesai.value)}`;

    isSubmittingTrx.value = true;
    try {
        const response = await axios.post(route("petugas.pembayaran-gaji.ajukan-pembayaran"), {
            tanggal_transaksi: tgl,
            tanggal_mulai: tanggalMulai.value,
            tanggal_selesai: tanggalSelesai.value,
            periode_id: selectedPeriodeId.value,
            periode_label: label,
            nominal: totalPayrollAmount.value,
            total_personil: totalSelectedCount.value,
            total_mandays: totalSelectedMandays.value,
            metode_bayar: "Transfer",
        });

        showAjukanModal.value = false;
        currentStatusPengajuan.value = response.data.status === 'already_approved' ? 'Disetujui' : 'Ditunda';
        resultModalData.value = {
            title: response.data.status === 'already_approved' ? 'Pengajuan Sudah Disetujui' : 'Pengajuan Berhasil Dicatat!',
            message: response.data.message || 'Pengajuan pembayaran gaji berhasil diajukan ke Menu Transaksi.',
            nomorTransaksi: response.data.data?.nomor_transaksi || '',
            isError: false,
        };
        showResultModal.value = true;
    } catch (err) {
        const errMsg = err.response?.data?.message || err.response?.data?.error || "Terjadi kesalahan saat mengajukan pembayaran gaji ke Menu Transaksi.";
        resultModalData.value = {
            title: "Gagal Mengajukan Pembayaran",
            message: errMsg,
            nomorTransaksi: "",
            isError: true,
        };
        showResultModal.value = true;
    } finally {
        isSubmittingTrx.value = false;
    }
}

// ─── Preview Modal State ──────────────────────────────────────────────────────
const isPreviewModalOpen = ref(false);
const previewCsvText = ref("");
const previewFilename = ref("");
const isCopied = ref(false);

function openPreviewModal() {
    gajiActionError.value = "";
    if (totalSelectedCount.value === 0) {
        gajiActionError.value = "Pilih minimal 1 petugas untuk dipratinjau.";
        return;
    }
    const { csvString, filename } = buildBniDirectCsvContent();
    previewCsvText.value = csvString;
    previewFilename.value = filename;
    isPreviewModalOpen.value = true;
}

function closePreviewModal() {
    isPreviewModalOpen.value = false;
}

function copyPreviewToClipboard() {
    navigator.clipboard.writeText(previewCsvText.value);
    isCopied.value = true;
    setTimeout(() => {
        isCopied.value = false;
    }, 2000);
}

// Salin nomor rekening individual
const copiedRekRowId = ref(null);
function copyRowRekening(id, text) {
    if (!text) return;
    navigator.clipboard.writeText(text);
    copiedRekRowId.value = id;
    setTimeout(() => {
        copiedRekRowId.value = null;
    }, 2000);
}
</script>

<template>
    <Head title="Pembayaran Gaji - SIPEGE" />

    <AppLayout>
        <div class="space-y-6 pb-16">
            <!-- ─── Page Header & Navigation Breadcrumb ───────────────────── -->
            <div
                class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4"
            >
                <div>
                    <div class="flex items-center gap-3">
                        <div
                            class="p-2.5 rounded-xl bg-emerald-600 text-white shadow-xs shrink-0"
                        >
                            <CreditCard class="h-6 w-6" />
                        </div>
                        <div class="min-w-0">
                            <h1
                                class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight"
                            >
                                Pembayaran Gaji Petugas SPPG
                            </h1>
                            <p class="text-xs text-slate-500 mt-0.5">
                                <template v-if="activeBankTab === 'BNI'">
                                    Generator otomatis batch transfer payroll
                                    BNI Direct (Sheet Inhouse) sesuai kehadiran
                                    & kompensasi personil
                                </template>
                                    <template v-else>
                                        Modul payroll batch transfer untuk
                                        {{ currentBankInfo.fullName }} ({{
                                            currentBankInfo.serviceName
                                        }}) - Segera Hadir
                                    </template>
                                </p>
                            </div>
                        </div>
                    </div>

                <!-- Right Action Buttons -->
                <div
                    v-if="activeBankTab === 'BNI'"
                    class="grid grid-cols-2 sm:flex sm:items-center gap-2 sm:gap-2.5 w-full lg:w-auto"
                >
                    <!-- 1. Preview CSV -->
                    <button
                        type="button"
                        @click="openPreviewModal"
                        class="inline-flex items-center justify-center gap-1.5 px-3 sm:px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold transition-all shadow-2xs cursor-pointer min-w-0 truncate"
                        title="Lihat isi format file CSV BNI Direct"
                    >
                        <Eye class="h-4 w-4 text-slate-500 shrink-0" />
                        <span class="truncate">Preview CSV</span>
                    </button>

                    <!-- 2. Ajukan Pembayaran / Telah Diajukan / Disetujui -->
                    <template v-if="currentStatusPengajuan === 'Disetujui'">
                        <button
                            type="button"
                            disabled
                            class="inline-flex items-center justify-center gap-1.5 px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs font-bold shadow-2xs cursor-default min-w-0"
                            title="Pembayaran gaji untuk periode ini telah Disetujui pada Menu Transaksi"
                        >
                            <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" />
                            <span class="truncate">Disetujui</span>
                        </button>
                    </template>

                    <template v-else-if="currentStatusPengajuan === 'Ditunda'">
                        <button
                            type="button"
                            disabled
                            class="inline-flex items-center justify-center gap-1.5 px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl bg-amber-50 border border-amber-300 text-amber-800 text-xs font-bold shadow-2xs cursor-default min-w-0"
                            title="Pembayaran gaji untuk periode ini telah diajukan ke Menu Transaksi (Status: Ditunda) dan sedang menunggu verifikasi"
                        >
                            <Clock class="h-4 w-4 shrink-0 text-amber-600" />
                            <span class="truncate">Telah Diajukan</span>
                        </button>
                    </template>

                    <template v-else>
                        <button
                            type="button"
                            @click="handleAjukanPembayaranGaji"
                            :disabled="isSubmittingTrx || totalSelectedCount === 0 || totalPayrollAmount === 0"
                            class="inline-flex items-center justify-center gap-1.5 px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl bg-amber-700 hover:bg-amber-800 active:bg-amber-900 text-white text-xs font-bold transition-all shadow-xs disabled:opacity-50 cursor-pointer min-w-0"
                            :title="currentStatusPengajuan === 'Ditolak' ? 'Pengajuan sebelumnya Ditolak di Menu Transaksi. Klik untuk mengajukan ulang.' : 'Ajukan pembayaran gaji petugas ke Menu Transaksi Keuangan dengan status Ditunda'"
                        >
                            <RefreshCw v-if="isSubmittingTrx" class="h-4 w-4 shrink-0 animate-spin" />
                            <Send v-else class="h-4 w-4 shrink-0" />
                            <span class="truncate">{{ isSubmittingTrx ? 'Mengajukan...' : 'Ajukan Pembayaran' }}</span>
                        </button>
                    </template>

                    <!-- 3. 1 Tombol Dropdown Download Format Kuitansi, BNI Direct, & Payroll ERP -->
                    <div class="relative col-span-2 sm:col-span-1 inline-flex">
                        <button
                            type="button"
                            @click="isBniDropdownOpen = !isBniDropdownOpen"
                            :disabled="
                                isDownloading ||
                                isDownloadingExcel ||
                                isDownloadingRelawan ||
                                totalSelectedCount === 0
                            "
                            class="inline-flex items-center justify-center gap-2 px-4 py-2 sm:py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white text-xs font-bold transition-all shadow-xs disabled:opacity-50 cursor-pointer w-full sm:w-auto min-w-0"
                            title="Download format Kuitansi (.pdf), BNI Direct (.csv / .xls), atau Payroll ERP (.xlsx)"
                        >
                            <RefreshCw
                                v-if="
                                    isDownloading ||
                                    isDownloadingExcel ||
                                    isDownloadingRelawan
                                "
                                class="h-4 w-4 shrink-0 animate-spin"
                            />
                            <Download v-else class="h-4 w-4 shrink-0" />
                            <span class="truncate">
                                {{
                                    isDownloading
                                        ? "Menyiapkan .csv..."
                                        : isDownloadingExcel
                                          ? "Menyiapkan .xls..."
                                          : isDownloadingRelawan
                                            ? "Menyiapkan .xlsx..."
                                            : "Download"
                                }}
                            </span>
                            <ChevronDown
                                class="h-3.5 w-3.5 shrink-0 transition-transform"
                                :class="{ 'rotate-180': isBniDropdownOpen }"
                            />
                        </button>

                        <!-- Backdrop Click Outside -->
                        <div
                            v-if="isBniDropdownOpen"
                            class="fixed inset-0 z-40"
                            @click="isBniDropdownOpen = false"
                        ></div>

                        <!-- Dropdown Menu -->
                        <div
                            v-if="isBniDropdownOpen"
                            class="absolute right-0 top-full mt-1.5 z-50 w-80 max-w-[calc(100vw-2rem)] rounded-2xl bg-white border border-slate-200 shadow-xl py-1 text-xs animate-in fade-in zoom-in-95 duration-100 divide-y divide-slate-100 select-none"
                        >
                            <div class="p-1.5 space-y-1">
                                <!-- Opsi 1: Download Kuitansi PDF -->
                                <button
                                    type="button"
                                    @click="
                                        isBniDropdownOpen = false;
                                        openKwitansiModal(null);
                                    "
                                    class="w-full text-left p-2.5 rounded-xl hover:bg-slate-100 text-slate-800 font-bold flex items-start gap-2.5 cursor-pointer transition-colors"
                                >
                                    <div
                                        class="p-2 rounded-lg bg-slate-800 text-white mt-0.5 shrink-0 shadow-2xs"
                                    >
                                        <Receipt class="h-4 w-4 text-emerald-400" />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <span
                                                class="text-xs font-bold text-slate-900"
                                                >Download Kuitansi</span
                                            >
                                            <span
                                                class="px-1.5 py-0.2 rounded text-[9px] font-black bg-slate-200 text-slate-800"
                                                >.PDF</span
                                            >
                                        </div>
                                        <p
                                            class="text-[11px] text-slate-500 font-normal mt-0.5 leading-snug"
                                        >
                                            Kuitansi resmi tanda terima gaji petugas SPPG (1 lembar per halaman atau per orang).
                                        </p>
                                    </div>
                                </button>

                                <!-- Opsi 2: Download Payroll ERP .XLSX -->
                                <button
                                    type="button"
                                    @click="
                                        isBniDropdownOpen = false;
                                        triggerDownloadRelawanExcel();
                                    "
                                    class="w-full text-left p-2.5 rounded-xl hover:bg-emerald-50/80 text-slate-800 font-bold flex items-start gap-2.5 cursor-pointer transition-colors"
                                >
                                    <div
                                        class="p-2 rounded-lg bg-emerald-600 text-white mt-0.5 shrink-0 shadow-2xs"
                                    >
                                        <FileSpreadsheet class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <span
                                                class="text-xs font-bold text-emerald-950"
                                                >Download Payroll ERP</span
                                            >
                                            <span
                                                class="px-1.5 py-0.2 rounded text-[9px] font-black bg-emerald-200 text-emerald-800"
                                                >.XLSX</span
                                            >
                                        </div>
                                        <p
                                            class="text-[11px] text-slate-500 font-normal mt-0.5 leading-snug"
                                        >
                                            Format nominatif resmi SPPG sesuai peran standar BGN siap unggah ke ERP.
                                        </p>
                                    </div>
                                </button>

                                <!-- Opsi 3: Download CSV BNI Direct -->
                                <button
                                    type="button"
                                    @click="
                                        isBniDropdownOpen = false;
                                        triggerDownloadCsv();
                                    "
                                    class="w-full text-left p-2.5 rounded-xl hover:bg-emerald-50/80 text-slate-800 font-bold flex items-start gap-2.5 cursor-pointer transition-colors"
                                >
                                    <div
                                        class="p-2 rounded-lg bg-emerald-600 text-white mt-0.5 shrink-0 shadow-2xs"
                                    >
                                        <Download class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <span
                                                class="text-xs font-bold text-emerald-950"
                                                >Download CSV BNI Direct</span
                                            >
                                            <span
                                                class="px-1.5 py-0.2 rounded text-[9px] font-black bg-emerald-200 text-emerald-800"
                                                >.CSV</span
                                            >
                                        </div>
                                        <p
                                            class="text-[11px] text-slate-500 font-normal mt-0.5 leading-snug"
                                        >
                                            Format batch transfer resmi siap
                                            upload langsung ke portal BNI Direct
                                            Corporate.
                                        </p>
                                    </div>
                                </button>

                                <!-- Opsi 4: Download Template .XLS -->
                                <button
                                    type="button"
                                    @click="
                                        isBniDropdownOpen = false;
                                        triggerDownloadExcel();
                                    "
                                    class="w-full text-left p-2.5 rounded-xl hover:bg-teal-50/80 text-slate-800 font-bold flex items-start gap-2.5 cursor-pointer transition-colors"
                                >
                                    <div
                                        class="p-2 rounded-lg bg-teal-600 text-white mt-0.5 shrink-0 shadow-2xs"
                                    >
                                        <FileSpreadsheet class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <span
                                                class="text-xs font-bold text-teal-950"
                                                >Download Template BNI
                                                .XLS</span
                                            >
                                            <span
                                                class="px-1.5 py-0.2 rounded text-[9px] font-black bg-teal-200 text-teal-800"
                                                >.XLS</span
                                            >
                                        </div>
                                        <p
                                            class="text-[11px] text-slate-500 font-normal mt-0.5 leading-snug"
                                        >
                                            Template Excel resmi BNI Direct
                                            (hanya 3 kolom terisi: Rekening,
                                            Nama, Amount).
                                        </p>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    v-else
                    class="flex items-center gap-2 flex-wrap w-full lg:w-auto"
                >
                    <button
                        type="button"
                        @click="activeBankTab = 'BNI'"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2 sm:py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-xs cursor-pointer w-full sm:w-auto"
                    >
                        <CreditCard class="h-4 w-4 shrink-0" />
                        <span>Gunakan BNI Direct (Layanan Aktif)</span>
                    </button>
                </div>
            </div>

            <!-- ─── TAB PILIHAN BANK PAYROLL ─── -->
            <div
                class="bg-white p-2.5 sm:p-3 rounded-2xl border border-slate-200/90 shadow-2xs"
            >
                <div
                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-slate-100 px-1"
                >
                    <div class="flex items-center gap-2">
                        <div
                            class="p-1.5 rounded-lg bg-slate-100 text-slate-700"
                        >
                            <Building2 class="h-4 w-4" />
                        </div>
                        <div>
                            <h2 class="text-xs font-extrabold text-slate-900">
                                Pilih Portal Bank Payroll
                            </h2>
                            <p class="text-[11px] text-slate-500">
                                Pilih format batch transfer perbankan untuk
                                pencairan gaji petugas
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 text-[11px]">
                        <span
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-800 font-bold border border-emerald-200"
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-sm bg-emerald-600"
                            ></span>
                            Layanan Berfungsi: BNI Direct
                        </span>
                    </div>
                </div>

                <div
                    v-if="gajiActionError"
                    role="alert"
                    class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center justify-between gap-2"
                >
                    <span>{{ gajiActionError }}</span>
                    <button type="button" @click="gajiActionError = ''" aria-label="Tutup pesan galat penggajian" class="cursor-pointer"><X class="h-3.5 w-3.5" /></button>
                </div>

                <div
                    class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 sm:gap-2.5"
                >
                    <button
                        v-for="bank in bankTabs"
                        :key="bank.id"
                        type="button"
                        @click="activeBankTab = bank.id"
                        :class="[
                            'group relative flex items-center gap-2.5 sm:gap-3 p-2.5 sm:p-3 rounded-xl border text-left transition-all cursor-pointer',
                            activeBankTab === bank.id
                                ? bank.activeClass
                                : 'bg-slate-50/50 hover:bg-white border-slate-200/90 hover:border-slate-300 text-slate-700',
                        ]"
                    >
                        <!-- Logo Badge -->
                        <div
                            :class="[
                                'h-9 w-9 sm:h-10 sm:w-10 rounded-xl flex items-center justify-center font-black text-xs shrink-0 tracking-wider shadow-2xs transition-transform group-hover:scale-105',
                                bank.logoBg,
                            ]"
                        >
                            {{ bank.code }}
                        </div>

                        <!-- Info -->
                        <div class="min-w-0 flex-1">
                            <div
                                class="flex items-center justify-between gap-1"
                            >
                                <span class="text-xs font-black truncate">{{
                                    bank.name
                                }}</span>
                                <span
                                    v-if="bank.status === 'active'"
                                    class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded-md text-[9.5px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 shrink-0"
                                >
                                    <span
                                        class="h-1 w-1 rounded-sm bg-emerald-600"
                                    ></span>
                                    <span>Aktif</span>
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center px-1.5 py-0.2 rounded-md text-[9.5px] font-semibold bg-slate-200/80 text-slate-600 shrink-0"
                                >
                                    Segera
                                </span>
                            </div>
                            <p
                                class="text-[10.5px] text-slate-500 truncate mt-0.5 font-medium"
                            >
                                {{ bank.serviceName }}
                            </p>
                        </div>

                        <!-- Active Line Indicator -->
                        <div
                            v-if="activeBankTab === bank.id"
                            class="absolute -bottom-px left-3 right-3 h-0.5 rounded-full bg-current opacity-90"
                        ></div>
                    </button>
                </div>
            </div>

            <!-- ─── KONTEN BANK BNI DIRECT (AKTIF BEROPERASI) ─── -->
            <div v-if="activeBankTab === 'BNI'" class="space-y-6">
                <!-- Download Success Alert -->
                <div
                    v-if="downloadSuccess"
                    class="flex items-center justify-between p-4 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs shadow-2xs animate-in fade-in duration-200"
                >
                    <div class="flex items-center gap-2.5">
                        <CheckCircle2
                            class="h-5 w-5 text-emerald-600 shrink-0"
                        />
                        <div>
                            <p class="font-bold">
                                File CSV BNI Direct Berhasil Dibuat!
                            </p>
                            <p class="text-[11px] text-emerald-700 mt-0.5">
                                File format <b>Uploadfile_IH_...csv</b> telah
                                diunduh dan siap diupload langsung ke portal
                                perbankan BNI Direct.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="downloadSuccess = false"
                        aria-label="Tutup notifikasi sukses CSV"
                        class="p-1 rounded-md text-emerald-600 hover:bg-emerald-100/60"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Excel Download Success Alert -->
                <div
                    v-if="downloadExcelSuccess"
                    class="flex items-center justify-between p-4 rounded-xl bg-teal-50 border border-teal-300 text-teal-900 text-xs shadow-2xs animate-in fade-in duration-200"
                >
                    <div class="flex items-center gap-2.5">
                        <CheckCircle2 class="h-5 w-5 text-teal-600 shrink-0" />
                        <div>
                            <p class="font-bold">
                                File Template .XLS BNI Direct Berhasil Diunduh!
                            </p>
                            <p class="text-[11px] text-teal-700 mt-0.5">
                                File template
                                <b>BNIDIRECT-EXCEL_TEMPLATE_v1.9.6.xls</b> telah
                                diisikan datanya pada 3 kolom (Rek. Tujuan,
                                Nama, Amount) tanpa mengubah format maupun macro
                                template bawaan.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="downloadExcelSuccess = false"
                        aria-label="Tutup notifikasi sukses Excel"
                        class="p-1 rounded-md text-teal-600 hover:bg-teal-100/60"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Relawan Harian Download Success Alert -->
                <div
                    v-if="downloadRelawanSuccess"
                    class="flex items-center justify-between p-4 rounded-xl bg-blue-50 border border-blue-300 text-blue-900 text-xs shadow-2xs animate-in fade-in duration-200"
                >
                    <div class="flex items-center gap-2.5">
                        <CheckCircle2 class="h-5 w-5 text-blue-600 shrink-0" />
                        <div>
                            <p class="font-bold">
                                File Payroll ERP Gaji Petugas SPPG Berhasil
                                Diunduh!
                            </p>
                            <p class="text-[11px] text-blue-700 mt-0.5">
                                File format Payroll ERP telah terisi data nominatif (Peran standar BGN, Hari Kerja, Besaran Harian, &amp; Metode Bayar) serta rekap per peran otomatis.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="downloadRelawanSuccess = false"
                        aria-label="Tutup notifikasi sukses Payroll ERP"
                        class="p-1 rounded-md text-blue-600 hover:bg-blue-100/60"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- ─── TAB SWITCHER MODE TANGGAL: DERET RENTANG vs PILIH TANGGAL BEBAS ─── -->
                <div
                    class="bg-white p-2 sm:p-2.5 rounded-2xl border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5"
                >
                    <div
                        class="flex items-center gap-1.5 p-1 bg-slate-100 rounded-xl border border-slate-200/80"
                    >
                        <button
                            type="button"
                            @click="switchDateSelectionType('range')"
                            :class="[
                                'flex items-center gap-2 px-3 sm:px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer',
                                dateSelectionType === 'range'
                                    ? 'bg-white text-emerald-700 shadow-xs border border-slate-200'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                        >
                            <CalendarRange class="h-3.5 w-3.5" />
                            <span>Deret Tanggal</span>
                        </button>

                        <button
                            type="button"
                            @click="switchDateSelectionType('custom_dates')"
                            :class="[
                                'flex items-center gap-2 px-3 sm:px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer',
                                dateSelectionType === 'custom_dates'
                                    ? 'bg-white text-emerald-700 shadow-xs border border-slate-200'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                        >
                            <CalendarCheck class="h-3.5 w-3.5" />
                            <span>Pilih Tanggal</span>
                            <span
                                v-if="selectedDates.length > 0"
                                class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800"
                            >
                                {{ selectedDates.length }}
                            </span>
                        </button>
                    </div>

                    <!-- Info Ringkasan Mode Aktif -->
                    <div
                        class="flex items-center justify-between sm:justify-end gap-2 text-xs px-2"
                    >
                        <span class="text-slate-500 font-medium"
                            >Mode Aktif:</span
                        >
                        <span
                            v-if="dateSelectionType === 'range'"
                            class="font-bold text-slate-800"
                        >
                            {{ formatTanggalIndo(tanggalMulai) }}
                            <template v-if="tanggalMulai !== tanggalSelesai">
                                s/d {{ formatTanggalIndo(tanggalSelesai) }}
                            </template>
                            <span class="text-slate-600 font-normal ml-1"
                                >({{ rentangHariCount }} hari)</span
                            >
                        </span>
                        <span v-else class="font-bold text-emerald-700">
                            {{ selectedDates.length }} Tanggal Dipilih
                        </span>
                    </div>
                </div>

                <!-- ─── Panel 1: Deret Rentang Tanggal / Periode ─── -->
                <div v-show="dateSelectionType === 'range'" class="space-y-2">
                    <PeriodDateFilterBar
                        v-model:startDate="tanggalMulai"
                        v-model:endDate="tanggalSelesai"
                        v-model:mode="modeSkala"
                        v-model:periodeId="selectedPeriodeId"
                        v-model:isAllTime="isFilterAllTime"
                        :periodes="periodes"
                        :autoInit="false"
                        @change="onDateFilterChange"
                    >
                        <template #extra>
                            <button
                                type="button"
                                @click="convertRangeToCustomDates"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100/70 border border-emerald-200 transition-colors cursor-pointer"
                                title="Ubah rentang ini ke mode pilihan tanggal bebas"
                            >
                                <CalendarCheck
                                    class="h-3.5 w-3.5 text-emerald-600"
                                />
                                <span
                                    >Pilih Tanggal Bebas dari Rentang Ini</span
                                >
                            </button>
                        </template>
                    </PeriodDateFilterBar>
                </div>

                <!-- ─── Panel 2: Multi-Date Filter Bar & Modal Popover (Pilih Tanggal Bebas) ─── -->
                <div
                    v-show="dateSelectionType === 'custom_dates'"
                    class="bg-white p-2 sm:p-2.5 rounded-2xl border border-slate-200/90 shadow-2xs flex flex-wrap items-center justify-between gap-2.5 relative animate-in fade-in duration-200"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Capsule Button untuk Memicu Modal Popover Kalender (Persis DateRangePicker) -->
                        <div class="relative">
                            <button
                                type="button"
                                @click="toggleCustomDatePicker"
                                class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-emerald-300 hover:border-emerald-500 shadow-2xs text-xs font-bold text-slate-800 transition-all cursor-pointer group"
                                title="Klik untuk membuka kalender pilih tanggal"
                            >
                                <CalendarCheck class="h-4 w-4 text-emerald-600 shrink-0" />
                                <span class="text-emerald-700 font-extrabold truncate">
                                    {{ customDatesSummaryLabel }}
                                </span>
                                <ChevronDown
                                    class="h-3.5 w-3.5 text-slate-500 group-hover:text-slate-700 transition-transform shrink-0"
                                    :class="{ 'rotate-180': isCustomDatePickerOpen }"
                                />
                            </button>

                            <!-- Backdrop Click Outside -->
                            <button
                                v-if="isCustomDatePickerOpen"
                                type="button"
                                aria-label="Tutup pemilih tanggal bebas"
                                tabindex="-1"
                                class="fixed inset-0 z-40 bg-black/20 sm:bg-transparent transition-opacity cursor-default"
                                @click="cancelCustomDatePicker"
                            ></button>

                            <!-- Popover / Modal Kalender (PERSIS DateRangePicker: style, ukuran, layout) -->
                            <div
                                v-if="isCustomDatePickerOpen"
                                role="dialog"
                                aria-modal="true"
                                tabindex="-1"
                                @keydown.esc="cancelCustomDatePicker"
                                class="fixed inset-x-2 top-24 sm:absolute sm:inset-x-auto sm:left-0 sm:top-full sm:mt-2 z-50 flex justify-center sm:block"
                            >
                                <div
                                    class="bg-white rounded-2xl border border-slate-200/90 shadow-lg p-3.5 sm:p-5 select-none w-full max-w-[340px] sm:max-w-none sm:w-[650px] md:w-[680px] text-slate-800 animate-in fade-in zoom-in-95 duration-150"
                                >
                                    <!-- ─── TWO MONTHS GRID CONTAINER (Persis DateRangePicker) ──── -->
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 sm:gap-7">
                                        <!-- ─── BULAN 1 (KIRI) ───────────────────────────────────────── -->
                                        <div class="w-full">
                                            <!-- Header Bulan 1: Dropdown Bulan, Tahun & Prev Chevron -->
                                            <div class="flex items-center justify-between gap-1 pb-3 border-b border-slate-100">
                                                <div class="flex items-center gap-1.5">
                                                    <select
                                                        :value="calMonth1"
                                                        @change="onMonth1Change"
                                                        aria-label="Bulan kalender pertama"
                                                        class="pl-2.5 pr-7 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-slate-800 bg-white hover:bg-slate-50 focus:ring-2 focus:ring-slate-900/10 focus:border-slate-900 focus-visible:outline-none cursor-pointer"
                                                    >
                                                        <option v-for="(mName, idx) in monthNamesIndo" :key="idx" :value="idx">
                                                            {{ mName }}
                                                        </option>
                                                    </select>

                                                    <select
                                                        :value="calYear1"
                                                        @change="onYear1Change"
                                                        aria-label="Tahun kalender pertama"
                                                        class="pl-2.5 pr-7 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-slate-800 bg-white hover:bg-slate-50 focus:ring-2 focus:ring-slate-900/10 focus:border-slate-900 focus-visible:outline-none cursor-pointer"
                                                    >
                                                        <option v-for="y in availableYears" :key="y" :value="y">
                                                            {{ y }}
                                                        </option>
                                                    </select>
                                                </div>

                                                <!-- Nav Chevrons -->
                                                <div class="flex items-center gap-1">
                                                    <button
                                                        type="button"
                                                        @click="prevCalMonth"
                                                        aria-label="Bulan sebelumnya"
                                                        class="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer"
                                                        title="Bulan Sebelumnya"
                                                    >
                                                        <ChevronLeft class="h-3.5 w-3.5" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="nextCalMonth"
                                                        aria-label="Bulan berikutnya"
                                                        class="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer sm:hidden"
                                                        title="Bulan Berikutnya"
                                                    >
                                                        <ChevronRight class="h-3.5 w-3.5" />
                                                    </button>
                                                </div>
                                            </div>

                                            <!-- Day Headers: Sen, Sel, Rab, Kam, Jum, Sab, Min -->
                                            <div class="grid grid-cols-7 text-center pt-2.5 pb-1">
                                                <div
                                                    v-for="day in dayHeaders"
                                                    :key="day"
                                                    class="h-7 flex items-center justify-center text-[11px] font-semibold text-slate-500"
                                                >
                                                    {{ day }}
                                                </div>
                                            </div>

                                            <!-- Days Grid Bulan 1 -->
                                            <div class="grid grid-cols-7 text-center text-xs">
                                                <div
                                                    v-for="(item, idx) in month1Days"
                                                    :key="idx"
                                                    class="relative h-9 flex items-center justify-center cursor-pointer group"
                                                    @click="toggleTempDate(item.dateStr)"
                                                >
                                                    <div
                                                        :class="[
                                                            'relative z-10 w-8 h-8 flex items-center justify-center text-xs transition-all select-none',
                                                            isTempDateSelected(item.dateStr)
                                                                ? 'bg-[#0e1f38] text-white font-black rounded-lg shadow-xs scale-105'
                                                                : item.isCurrentMonth
                                                                ? 'text-slate-800 hover:bg-slate-200/80 rounded-lg font-medium'
                                                                : 'text-slate-400/80 font-normal hover:bg-slate-100 rounded-lg',
                                                        ]"
                                                    >
                                                        {{ item.dayNum }}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- ─── BULAN 2 (KANAN - Hanya Tampil di Tablet & Desktop) ──────── -->
                                        <div class="hidden sm:block w-full">
                                            <!-- Header Bulan 2: Dropdown Bulan, Tahun & Next Chevron -->
                                            <div class="flex items-center justify-between gap-1 pb-3 border-b border-slate-100">
                                                <div class="flex items-center gap-1.5">
                                                    <select
                                                        :value="calMonth2"
                                                        @change="onMonth2Change"
                                                        class="pl-2.5 pr-7 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-slate-800 bg-white hover:bg-slate-50 focus:ring-2 focus:ring-slate-900/10 focus:border-slate-900 outline-none cursor-pointer"
                                                    >
                                                        <option v-for="(mName, idx) in monthNamesIndo" :key="idx" :value="idx">
                                                            {{ mName }}
                                                        </option>
                                                    </select>

                                                    <select
                                                        :value="calYear2"
                                                        @change="onYear2Change"
                                                        class="pl-2.5 pr-7 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-slate-800 bg-white hover:bg-slate-50 focus:ring-2 focus:ring-slate-900/10 focus:border-slate-900 outline-none cursor-pointer"
                                                    >
                                                        <option v-for="y in availableYears" :key="y" :value="y">
                                                            {{ y }}
                                                        </option>
                                                    </select>
                                                </div>

                                                <!-- Next Button -->
                                                <button
                                                    type="button"
                                                    @click="nextCalMonth"
                                                    aria-label="Bulan berikutnya"
                                                    class="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer"
                                                    title="Bulan Berikutnya"
                                                >
                                                    <ChevronRight class="h-3.5 w-3.5" />
                                                </button>
                                            </div>

                                            <!-- Day Headers: Sen, Sel, Rab, Kam, Jum, Sab, Min -->
                                            <div class="grid grid-cols-7 text-center pt-2.5 pb-1">
                                                <div
                                                    v-for="day in dayHeaders"
                                                    :key="day"
                                                    class="h-7 flex items-center justify-center text-[11px] font-semibold text-slate-600"
                                                >
                                                    {{ day }}
                                                </div>
                                            </div>

                                            <!-- Days Grid Bulan 2 -->
                                            <div class="grid grid-cols-7 text-center text-xs">
                                                <button
                                                    v-for="(item, idx) in month2Days"
                                                    :key="idx"
                                                    type="button"
                                                    class="relative h-9 flex items-center justify-center cursor-pointer group"
                                                    @click="toggleTempDate(item.dateStr)"
                                                >
                                                    <div
                                                        :class="[
                                                            'relative z-10 w-8 h-8 flex items-center justify-center text-xs transition-all select-none',
                                                            isTempDateSelected(item.dateStr)
                                                                ? 'bg-[#0e1f38] text-white font-black rounded-lg shadow-xs scale-105'
                                                                : item.isCurrentMonth
                                                                ? 'text-slate-800 hover:bg-slate-200/80 rounded-lg font-medium'
                                                                : 'text-slate-500 font-normal hover:bg-slate-100 rounded-lg',
                                                        ]"
                                                    >
                                                        {{ item.dayNum }}
                                                    </div>
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- ─── FOOTER BAR (AKSI - Persis DateRangePicker) ────────────── -->
                                    <div
                                        class="mt-4 pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5"
                                    >
                                        <!-- Status Info -->
                                        <div class="flex items-center justify-between sm:justify-start gap-2 text-xs">
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-slate-600 font-medium">Rentang:</span>
                                                <span
                                                    v-if="tempSelectedDates.length > 0"
                                                    class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold"
                                                >
                                                    {{ tempSelectedDates.length }} Hari Terpilih
                                                </span>
                                                <span v-else class="text-slate-600 italic">Pilih tanggal yang diinginkan</span>
                                            </div>
                                        </div>

                                        <!-- Action Buttons (Icon Saja - Persis DateRangePicker) -->
                                        <div class="flex items-center gap-1.5 w-auto">
                                            <button
                                                type="button"
                                                @click="cancelCustomDatePicker"
                                                aria-label="Batal pilih tanggal"
                                                class="p-2 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-600 hover:text-slate-800 transition-colors cursor-pointer flex items-center justify-center shadow-2xs"
                                                title="Batal"
                                            >
                                                <X class="h-4 w-4" />
                                            </button>
                                            <button
                                                type="button"
                                                @click="applyTempDatesAndClose"
                                                :disabled="tempSelectedDates.length === 0"
                                                aria-label="Terapkan tanggal terpilih"
                                                class="p-2 rounded-xl bg-[#0e1f38] hover:bg-slate-800 text-white shadow-2xs transition-colors cursor-pointer disabled:opacity-50 flex items-center justify-center"
                                                title="Terapkan Tanggal Terpilih"
                                            >
                                                <Check class="h-4 w-4 text-emerald-400" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Preset Cepat di Bar -->
                        <div class="hidden sm:flex items-center gap-1.5 flex-wrap">
                            <button
                                type="button"
                                @click="applyWorkdaysBar(calMonth1, calYear1, false)"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                            >
                                + Sen-Jum ({{ monthNamesIndo[calMonth1] }})
                            </button>
                            <button
                                type="button"
                                @click="applyWorkdaysBar(calMonth1, calYear1, true)"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                            >
                                + Sen-Sab ({{ monthNamesIndo[calMonth1] }})
                            </button>
                            <button
                                type="button"
                                @click="applyAllMonthDaysBar(calMonth1, calYear1)"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                            >
                                + Semua Hari
                            </button>
                            <button
                                type="button"
                                @click="applyTodayOnlyBar"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                            >
                                Hari Ini
                            </button>
                            <button
                                type="button"
                                @click="clearAllSelectedDatesBar"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-[11px] font-semibold text-rose-700 transition-colors cursor-pointer"
                                title="Bersihkan semua tanggal"
                            >
                                <Trash2 class="h-3 w-3" />
                                <span>Hapus Semua</span>
                            </button>
                        </div>
                    </div>

                    <!-- Keterangan Status Ringkas / Info -->
                    <div class="flex items-center gap-2 text-xs text-slate-500">
                        <span class="font-medium">Total:</span>
                        <span class="font-bold text-emerald-700">{{ selectedDates.length }} Tanggal Aktif</span>
                    </div>
                </div>

                <div
                    class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200 shadow-2xs space-y-3.5"
                >
                    <!-- Baris 3: Parameter BNI Inhouse (Rek. Debet & Remark) -->
                    <div
                        class="grid grid-cols-1 md:grid-cols-12 gap-3.5 pt-3 border-t border-slate-100"
                    >
                        <!-- Rekening Debet SPPG (Rekening Sumber) -->
                        <div class="md:col-span-5">
                            <label
                                class="block text-xs font-semibold text-slate-700 mb-1 flex items-center justify-between"
                            >
                                <span>Rekening Debet SPPG</span>
                                <span
                                    class="text-[10px] text-emerald-600 font-bold"
                                    >16 Digit BNI</span
                                >
                            </label>
                            <div class="relative">
                                <Building2
                                    class="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-400"
                                />
                                <input
                                    v-model="rekDebet"
                                    type="text"
                                    maxlength="20"
                                    placeholder="5268080021123800"
                                    class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 text-xs font-mono font-bold text-slate-900 focus:ring-1 focus:ring-primary focus:border-primary bg-white"
                                />
                            </div>
                        </div>

                        <!-- Keterangan Transfer (Remark BNI) -->
                        <div class="md:col-span-7">
                            <label
                                class="block text-xs font-semibold text-slate-700 mb-1 flex items-center justify-between"
                            >
                                <span
                                    class="flex items-center gap-1.5 flex-wrap"
                                >
                                    <span
                                        >Keterangan Transfer (Remark BNI)</span
                                    >
                                    <span
                                        class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-semibold border border-emerald-200"
                                    >
                                        {{
                                            dateSelectionType === "custom_dates"
                                                ? `Pilihan Bebas (${selectedDates.length} Tgl)`
                                                : tanggalMulai ===
                                                    tanggalSelesai
                                                  ? "Gaji Petugas SPPG DD-MM-YYYY"
                                                  : "Gaji Petugas SPPG DD-MM-YYYY s/d DD-MM-YYYY"
                                        }}
                                    </span>
                                </span>
                                <button
                                    v-if="isRemarkCustom"
                                    type="button"
                                    @click="resetDefaultRemark"
                                    class="inline-flex items-center gap-1 text-[11px] text-emerald-700 hover:text-emerald-800 font-bold cursor-pointer"
                                    title="Kembalikan ke format default"
                                >
                                    <RefreshCw class="h-3 w-3" />
                                    <span>Reset Default</span>
                                </button>
                            </label>
                            <div class="relative">
                                <input
                                    v-model="remark"
                                    @input="isRemarkCustom = true"
                                    type="text"
                                    maxlength="83"
                                    :placeholder="
                                        dateSelectionType === 'custom_dates'
                                            ? `Gaji Petugas SPPG (${selectedDates.length} Tgl Pilihan)`
                                            : tanggalMulai === tanggalSelesai
                                              ? 'Gaji Petugas SPPG DD-MM-YYYY'
                                              : 'Gaji Petugas SPPG DD-MM-YYYY s/d DD-MM-YYYY'
                                    "
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-medium text-slate-900 focus:ring-1 focus:ring-primary focus:border-primary bg-white"
                                />
                            </div>
                            <div
                                class="mt-1 flex items-center justify-between text-[10px] text-slate-500"
                            >
                                <span
                                    v-if="splitRemarkPreview.remark2"
                                    class="truncate max-w-[80%]"
                                    :title="`Remark1: ${splitRemarkPreview.remark1} | Remark2: ${splitRemarkPreview.remark2}`"
                                >
                                    <b class="text-slate-700">R1:</b> "{{
                                        splitRemarkPreview.remark1
                                    }}"
                                    <span class="text-slate-300 mx-1">|</span>
                                    <b class="text-slate-700">R2:</b> "{{
                                        splitRemarkPreview.remark2
                                    }}"
                                </span>
                                <span v-else>
                                    <b class="text-slate-700">Remark1:</b> "{{
                                        splitRemarkPreview.remark1
                                    }}"
                                </span>
                                <span class="font-mono text-slate-400 shrink-0"
                                    >{{ remark.length }}/83</span
                                >
                            </div>
                            <div
                                v-if="showDynamicRemarkInfo"
                                class="mt-2 p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-[11px] leading-snug space-y-1.5"
                            >
                                <div class="flex items-start gap-1.5">
                                    <Info class="h-3.5 w-3.5 shrink-0 mt-0.5 text-amber-600" />
                                    <span>
                                        <strong>Info CSV Dinamis:</strong> Keterangan CSV otomatis dibedakan sesuai hari kerja aktual masing-masing petugas:
                                    </span>
                                </div>
                                <div class="pl-5 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="grp in remarkSummaryGroups"
                                        :key="grp.text"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white/80 border border-amber-300 text-[10px] font-mono text-amber-950"
                                    >
                                        <b>{{ grp.count }} org:</b> "{{ grp.text }}"
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ─── KPI Summary Cards (Responsive 2 Kolom di HP) ───────────── -->
                <div
                    class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 sm:gap-3.5"
                >
                    <!-- Card 2: Total Nominal Payroll (Banner Utama di HP, Kolom 2 di Desktop) -->
                    <div
                        class="p-3 sm:p-4 rounded-xl bg-emerald-50/60 border border-emerald-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2.5 sm:gap-3.5 col-span-2 lg:col-span-2 order-1 lg:order-2"
                    >
                        <div
                            class="p-2.5 sm:p-3 rounded-lg bg-emerald-600 text-white shrink-0 shadow-xs"
                        >
                            <DollarSign class="h-5 w-5 sm:h-6 sm:w-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-[10px] sm:text-[11px] font-bold text-emerald-800 uppercase tracking-wider"
                            >
                                Total Gaji BGN (Tanpa Bonus)
                            </p>
                            <p
                                class="text-xl sm:text-2xl font-black text-emerald-950 leading-tight truncate"
                            >
                                {{ formatRupiah(totalPayrollAmount) }}
                            </p>
                            <p class="text-[10px] text-emerald-700 mt-0.5">
                                Total dana payroll BNI dari akumulasi Gaji BGN
                            </p>
                        </div>
                    </div>

                    <!-- Card 1: Penerima Terpilih (Kolom 1 di HP baris 2, Kolom 1 di Desktop) -->
                    <div
                        class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5 col-span-1 order-2 lg:order-1"
                    >
                        <div
                            class="p-2 sm:p-3 rounded-lg bg-emerald-50 text-emerald-600 shrink-0"
                        >
                            <Users class="h-4 w-4 sm:h-5 sm:w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider"
                            >
                                Penerima Terpilih
                            </p>
                            <p
                                class="text-base sm:text-xl font-black text-slate-900 leading-tight"
                            >
                                {{ totalSelectedCount }}
                                <span class="text-xs font-normal text-slate-400"
                                    >/ {{ rows.length }}</span
                                >
                            </p>
                            <p
                                class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 truncate"
                            >
                                Personil payroll
                            </p>
                        </div>
                    </div>

                    <!-- Card 3: Status Rekening BNI (Kolom 2 di HP baris 2, Kolom 3 di Desktop) -->
                    <div
                        class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5 col-span-1 order-3 lg:order-3"
                    >
                        <div
                            class="p-2 sm:p-3 rounded-lg bg-blue-50 text-blue-600 shrink-0"
                        >
                            <CreditCard class="h-4 w-4 sm:h-5 sm:w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider"
                            >
                                Rekening BNI
                            </p>
                            <p
                                class="text-base sm:text-lg font-bold text-slate-900 leading-tight"
                            >
                                <span class="text-emerald-600 font-extrabold">{{
                                    readyBniCount
                                }}</span>
                                Siap
                            </p>
                            <p
                                v-if="missingRekeningCount > 0"
                                class="text-[9.5px] sm:text-[10px] text-rose-600 font-semibold mt-0.5 truncate"
                            >
                                {{ missingRekeningCount }} belum rekening!
                            </p>
                            <p
                                v-else
                                class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 truncate"
                            >
                                Semua terisi lengkap
                            </p>
                        </div>
                    </div>

                    <!-- Card 4: Rata-rata Honor (Banner di HP baris 3, Kolom 4 di Desktop) -->
                    <div
                        class="p-3 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center gap-2 sm:gap-3.5 col-span-2 sm:col-span-2 lg:col-span-1 order-4 lg:order-4"
                    >
                        <div
                            class="p-2 sm:p-3 rounded-lg bg-amber-50 text-amber-600 shrink-0"
                        >
                            <Clock class="h-4 w-4 sm:h-5 sm:w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider"
                            >
                                Rata-Rata Gaji
                            </p>
                            <p
                                class="text-xs sm:text-base font-bold text-slate-900 leading-tight truncate"
                            >
                                {{ formatRupiah(averagePayroll) }}
                            </p>
                            <p
                                class="text-[9.5px] sm:text-[10px] text-slate-500 mt-0.5 truncate"
                            >
                                Per personil
                            </p>
                        </div>
                    </div>
                </div>

                <!-- ─── Table Search & Filter Bar ─────────────────────────────── -->
                <div
                    class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3"
                >
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <!-- Search Input -->
                        <div class="relative w-full">
                            <Search
                                class="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-400"
                            />
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Cari personil, NIK, divisi / jabatan, rekening..."
                                class="w-full pl-9 pr-3 py-1.5 rounded-lg border border-slate-200 text-xs focus:ring-1 focus:ring-primary focus:border-primary"
                            />
                        </div>

                        <!-- Filter Jabatan -->
                        <select
                            v-model="filterJabatan"
                            class="w-full px-3 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-700 focus:ring-1 focus:ring-primary focus:border-primary bg-white cursor-pointer"
                        >
                            <option value="all">Semua Divisi / Jabatan</option>
                            <option
                                v-for="j in daftarJabatan"
                                :key="j"
                                :value="j"
                            >
                                {{ j }}
                            </option>
                        </select>

                        <!-- Filter Status Penggajian & Rekening -->
                        <select
                            v-model="filterRekening"
                            class="w-full px-3 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-700 focus:ring-1 focus:ring-primary focus:border-primary bg-white cursor-pointer"
                        >
                            <option value="all">Semua Status</option>
                            <option value="siap">
                                ● Siap Transfer (Valid & Gaji > 0)
                            </option>
                            <option value="invalid_zero">
                                ✖ Tidak Valid (Gaji Rp 0)
                            </option>
                            <option value="empty">⚠ Rekening Belum Ada</option>
                        </select>
                    </div>

                    <!-- Selection Status Text -->
                    <div
                        class="pt-2 border-t border-slate-100 flex items-center justify-between flex-wrap gap-2 text-xs text-slate-500"
                    >
                        <span class="truncate">
                            Terpilih:
                            <b class="text-emerald-700 font-bold">{{
                                totalSelectedCount
                            }}</b>
                            dari <b>{{ rows.length }}</b> personil
                        </span>
                        <button
                            type="button"
                            @click="toggleSelectAll"
                            class="px-2.5 py-1 rounded-md border border-slate-200 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer"
                        >
                            {{
                                isAllFilteredSelected
                                    ? "Batal Pilih Semua"
                                    : "Pilih Semua"
                            }}
                        </button>
                    </div>
                </div>

                <!-- ─── Interactive Payroll Table ─────────────────────────────── -->
                <div
                    class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden"
                >
                    <!-- Mobile Swipe Hint -->
                    <div
                        class="sm:hidden px-3.5 py-1.5 bg-emerald-50/70 border-b border-emerald-100 flex items-center justify-between text-[11px] text-emerald-800 font-medium"
                    >
                        <span
                            >👉 Geser tabel ke kanan untuk melihat rincian gaji
                            & rekening</span
                        >
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs min-w-[1050px]">
                            <thead
                                class="bg-slate-50/75 border-b border-slate-200 text-slate-500 font-semibold uppercase tracking-wider text-[10px]"
                            >
                                <tr>
                                    <th class="px-3 py-3 w-10 text-center">
                                        <input
                                            type="checkbox"
                                            :checked="isAllFilteredSelected"
                                            @change="toggleSelectAll"
                                            class="rounded text-primary focus:ring-primary border-slate-300"
                                        />
                                    </th>
                                    <th class="px-3.5 py-3 w-12 text-center">
                                        No
                                    </th>
                                    <th class="px-4 py-3 min-w-[200px]">
                                        Personil & Divisi
                                    </th>
                                    <th class="px-4 py-3 min-w-[190px]">
                                        Rek. Tujuan (16)
                                    </th>
                                    <th class="px-4 py-3 min-w-[170px]">
                                        Kehadiran & Mandays
                                    </th>
                                    <th
                                        class="px-4 py-3 min-w-[140px] text-right"
                                    >
                                        Tarif Gaji BGN
                                    </th>
                                    <th
                                        class="px-4 py-3 min-w-[200px] text-right"
                                    >
                                        Total Gaji BGN (Rp)
                                    </th>
                                    <th class="px-3.5 py-3 w-24 text-center">
                                        Status
                                    </th>
                                    <th class="px-3.5 py-3 w-24 text-center">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody
                                class="divide-y divide-slate-100 text-slate-700"
                            >
                                <tr
                                    v-for="(r, idx) in filteredRows"
                                    :key="r.petugas.id"
                                    :class="[
                                        'transition-colors group',
                                        r.petugas.status !== 'Aktif'
                                            ? 'bg-slate-100/75 opacity-60'
                                            : r.selected
                                              ? 'bg-white hover:bg-emerald-50/20'
                                              : 'bg-slate-50/40 opacity-70 hover:opacity-100',
                                    ]"
                                >
                                    <!-- Checkbox -->
                                    <td class="px-3 py-3 text-center">
                                        <input
                                            type="checkbox"
                                            v-model="r.selected"
                                            :disabled="
                                                r.petugas.status !== 'Aktif' ||
                                                !r.petugas.nomor_rekening ||
                                                r.amount <= 0
                                            "
                                            class="rounded text-primary focus:ring-primary border-slate-300 cursor-pointer disabled:cursor-not-allowed disabled:opacity-30"
                                        />
                                    </td>

                                    <!-- No -->
                                    <td
                                        class="px-3.5 py-3 text-center text-slate-400 font-medium text-[11px]"
                                    >
                                        {{ idx + 1 }}
                                    </td>

                                    <!-- Personil & Divisi -->
                                    <td class="px-4 py-3">
                                        <div class="flex items-start gap-2.5">
                                            <div
                                                :class="[
                                                    'h-7 w-7 rounded-full flex items-center justify-center text-xs font-bold shrink-0 mt-0.5',
                                                    r.petugas.jenis_kelamin ===
                                                    'L'
                                                        ? 'bg-blue-50 text-blue-600 border border-blue-200'
                                                        : 'bg-rose-50 text-rose-600 border border-rose-200',
                                                ]"
                                            >
                                                {{
                                                    r.petugas.nama
                                                        ? r.petugas.nama
                                                              .charAt(0)
                                                              .toUpperCase()
                                                        : "P"
                                                }}
                                            </div>
                                            <div class="min-w-0">
                                                <p
                                                    class="font-bold text-slate-900 leading-snug truncate"
                                                    :class="
                                                        r.petugas.status !==
                                                        'Aktif'
                                                            ? 'text-slate-500'
                                                            : ''
                                                    "
                                                >
                                                    {{ r.petugas.nama }}
                                                </p>
                                                <div
                                                    class="flex items-center gap-1 mt-0.5 flex-wrap"
                                                >
                                                    <span
                                                        v-for="jab in parseJabatanList(r.petugas.jabatan)"
                                                        :key="jab"
                                                        :class="[
                                                            'px-1.5 py-0.5 rounded text-[9px] border leading-none font-medium',
                                                            getJabatanBadgeClass(jab),
                                                        ]"
                                                    >
                                                        {{ jab }}
                                                    </span>
                                                    <span
                                                        v-if="r.petugas.status === 'Nonaktif'"
                                                        class="px-1.5 py-0.5 rounded text-[9px] bg-slate-200 text-slate-600 font-semibold"
                                                    >
                                                        Nonaktif
                                                    </span>
                                                    <span
                                                        class="text-[10px] text-slate-400 font-mono"
                                                    >
                                                        {{ r.petugas.nik }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Rek. Tujuan (16) -->
                                    <td class="px-4 py-3">
                                        <div
                                            v-if="r.petugas.nomor_rekening"
                                            class="space-y-1"
                                        >
                                            <div
                                                class="flex items-center gap-1.5"
                                            >
                                                <span
                                                    class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                                >
                                                    {{
                                                        r.petugas.jenis_bank ||
                                                        "BNI"
                                                    }}
                                                </span>
                                                <span
                                                    class="font-mono font-bold text-slate-900 text-xs"
                                                >
                                                    {{
                                                        r.petugas.nomor_rekening
                                                    }}
                                                </span>
                                                <button
                                                    type="button"
                                                    @click="
                                                        copyRowRekening(
                                                            r.petugas.id,
                                                            r.petugas
                                                                .nomor_rekening,
                                                        )
                                                    "
                                                    class="p-1 rounded text-slate-400 hover:text-slate-700 transition-colors"
                                                    title="Salin Rekening"
                                                >
                                                    <Check
                                                        v-if="
                                                            copiedRekRowId ===
                                                            r.petugas.id
                                                        "
                                                        class="h-3 w-3 text-emerald-600"
                                                    />
                                                    <Copy
                                                        v-else
                                                        class="h-3 w-3"
                                                    />
                                                </button>
                                            </div>
                                            <p
                                                v-if="r.petugas.email"
                                                class="text-[10px] text-slate-400 truncate max-w-[180px]"
                                            >
                                                {{ r.petugas.email }}
                                            </p>
                                        </div>
                                        <div
                                            v-else
                                            class="flex items-center gap-1 text-[11px] text-rose-600 font-medium"
                                        >
                                            <AlertCircle
                                                class="h-3.5 w-3.5 shrink-0"
                                            />
                                            <span>Belum ada rekening</span>
                                        </div>
                                    </td>

                                    <!-- Kehadiran & Mandays -->
                                    <td class="px-4 py-3">
                                        <div
                                            v-if="
                                                modePerhitungan === 'presensi'
                                            "
                                            class="space-y-0.5 text-xs"
                                        >
                                            <div
                                                class="flex items-center gap-1.5 flex-wrap"
                                            >
                                                <span
                                                    class="font-bold text-emerald-700 text-sm"
                                                >
                                                    {{ r.mandaysInfo.mandays }}
                                                </span>
                                                <span
                                                    class="text-slate-500 font-medium text-[11px]"
                                                    >mandays</span
                                                >
                                                <span
                                                    v-if="
                                                        dateSelectionType ===
                                                        'custom_dates'
                                                    "
                                                    class="text-[9.5px] text-emerald-700 font-semibold bg-emerald-50 px-1.5 py-0.2 rounded border border-emerald-200"
                                                >
                                                    {{
                                                        selectedDates.length
                                                    }}
                                                    tgl dipilih
                                                </span>
                                            </div>
                                            <div
                                                class="text-[10px] text-slate-400 flex items-center gap-1.5"
                                            >
                                                <span
                                                    >H:
                                                    {{
                                                        r.mandaysInfo.hadir
                                                    }}</span
                                                >
                                                <span>•</span>
                                                <span
                                                    >½:
                                                    {{
                                                        r.mandaysInfo.setengah
                                                    }}</span
                                                >
                                                <span>•</span>
                                                <span
                                                    >S/I:
                                                    {{
                                                        r.mandaysInfo.sakit +
                                                        r.mandaysInfo.izin
                                                    }}</span
                                                >
                                            </div>
                                            <div
                                                class="text-[9.5px] text-slate-500 font-mono mt-0.5 truncate max-w-[210px] flex items-center gap-1"
                                                :title="'Remark CSV: ' + computePersonRemark(r)"
                                            >
                                                <span class="text-slate-400">CSV:</span>
                                                <span class="font-medium text-slate-700 truncate">{{ computePersonRemark(r) }}</span>
                                            </div>
                                        </div>
                                        <div
                                            v-else
                                            class="text-xs text-slate-600"
                                        >
                                            <span
                                                class="font-semibold text-teal-800"
                                            >
                                                Penuh
                                                {{ rentangHariCount }} Hari
                                                Kerja
                                            </span>
                                            <p
                                                v-if="
                                                    dateSelectionType ===
                                                    'custom_dates'
                                                "
                                                class="text-[10px] text-teal-600 font-medium"
                                            >
                                                ({{
                                                    selectedDates.length
                                                }}
                                                tanggal bebas)
                                            </p>
                                        </div>
                                    </td>

                                    <!-- Tarif Gaji BGN -->
                                    <td class="px-4 py-3 text-right">
                                        <span
                                            class="font-mono font-bold text-slate-800 text-xs"
                                        >
                                            {{ formatRupiah(r.rateHarianBgn) }}
                                        </span>
                                        <p
                                            v-if="r.bonusHarianMitra > 0"
                                            class="text-[9.5px] text-slate-400 font-medium"
                                        >
                                            +{{
                                                formatRibuan(r.bonusHarianMitra)
                                            }}
                                            bonus
                                        </p>
                                    </td>

                                    <!-- Amount (Input Editable) -->
                                    <td class="px-4 py-3 text-right">
                                        <div
                                            class="flex items-center justify-end gap-1.5"
                                        >
                                            <div class="relative w-36">
                                                <span
                                                    class="absolute left-2.5 top-1/2 -translate-y-1/2 text-[11px] font-bold text-slate-400"
                                                    >Rp</span
                                                >
                                                <input
                                                    type="text"
                                                    :value="
                                                        formatRibuan(r.amount)
                                                    "
                                                    @input="
                                                        (e) =>
                                                            handleAmountInput(
                                                                r,
                                                                e.target.value,
                                                            )
                                                    "
                                                    :disabled="
                                                        r.petugas.status !==
                                                        'Aktif'
                                                    "
                                                    :class="[
                                                        'w-full pl-8 pr-2 py-1 rounded-lg border text-xs font-mono font-bold text-right focus:ring-1 focus:ring-primary focus:border-primary disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed',
                                                        r.isCustom
                                                            ? 'border-amber-400 bg-amber-50/20 text-amber-900'
                                                            : 'border-slate-300 text-slate-900',
                                                    ]"
                                                />
                                            </div>
                                            <button
                                                v-if="r.isCustom"
                                                type="button"
                                                @click="resetRowAmount(r)"
                                                aria-label="Kembalikan ke nominal otomatis"
                                                class="p-1 rounded text-slate-500 hover:text-amber-700 transition-colors"
                                                title="Kembalikan ke nominal otomatis"
                                            >
                                                <RefreshCw class="h-3 w-3" />
                                            </button>
                                        </div>
                                        <p
                                            v-if="r.isCustom"
                                            class="text-[9.5px] text-amber-600 font-semibold mt-0.5"
                                        >
                                            *Nominal diedit manual
                                        </p>
                                    </td>

                                    <!-- Status -->
                                    <td class="px-3.5 py-3 text-center">
                                        <span
                                            v-if="!r.amount || r.amount <= 0"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 whitespace-nowrap"
                                            title="Total gaji Rp 0 (tidak ada presensi/mandays)"
                                        >
                                            <span
                                                class="h-1.5 w-1.5 rounded-full bg-rose-500"
                                            ></span>
                                            Tidak Valid
                                        </span>
                                        <span
                                            v-else-if="
                                                !r.petugas.nomor_rekening ||
                                                r.petugas.nomor_rekening.trim()
                                                    .length < 5
                                            "
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 whitespace-nowrap"
                                            title="Nomor rekening BNI belum terisi"
                                        >
                                            <span
                                                class="h-1.5 w-1.5 rounded-full bg-amber-500"
                                            ></span>
                                            No Rekening
                                        </span>
                                        <span
                                            v-else-if="
                                                r.petugas.status !== 'Aktif'
                                            "
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200 whitespace-nowrap"
                                        >
                                            <span
                                                class="h-1.5 w-1.5 rounded-full bg-slate-400"
                                            ></span>
                                            Nonaktif
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap"
                                            title="Siap ditransfer via BNI Direct"
                                        >
                                            <span
                                                class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                                            ></span>
                                            Siap
                                        </span>
                                    </td>

                                    <!-- Aksi Kuitansi Per Orangan -->
                                    <td class="px-3.5 py-3 text-center">
                                        <button
                                            type="button"
                                            @click="
                                                openKwitansiModal(r.petugas.id)
                                            "
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-[11px] border border-emerald-200 transition-all cursor-pointer shadow-2xs hover:shadow-xs whitespace-nowrap"
                                            title="Lihat & cetak kuitansi per orangan untuk personil ini"
                                        >
                                            <Receipt
                                                class="h-3.5 w-3.5 text-emerald-600 shrink-0"
                                            />
                                            <span>Kwitansi</span>
                                        </button>
                                    </td>
                                </tr>

                                <tr v-if="filteredRows.length === 0">
                                    <td
                                        colspan="9"
                                        class="px-4 py-12 text-center text-slate-400"
                                    >
                                        <p
                                            class="font-medium text-sm text-slate-600"
                                        >
                                            Tidak ada petugas yang cocok dengan
                                            filter pencarian
                                        </p>
                                        <p class="text-xs text-slate-400 mt-1">
                                            Ubah kata kunci pencarian atau reset
                                            filter.
                                        </p>
                                    </td>
                                </tr>
                            </tbody>

                            <!-- Table Footer Total -->
                            <tfoot
                                class="bg-slate-50 border-t-2 border-slate-300 font-bold text-xs text-slate-800"
                            >
                                <tr>
                                    <td colspan="3" class="px-4 py-3 text-left">
                                        TOTAL PAYROLL TERPILIH ({{
                                            totalSelectedCount
                                        }}
                                        PERSONIL)
                                    </td>
                                    <td
                                        colspan="3"
                                        class="px-4 py-3 text-right text-slate-500 font-normal"
                                    >
                                        Total Akumulasi Siap Debet:
                                    </td>
                                    <td
                                        class="px-4 py-3 text-right font-black text-emerald-800 text-sm font-mono"
                                    >
                                        {{ formatRupiah(totalPayrollAmount) }}
                                    </td>
                                    <td class="px-3.5 py-3 text-center">
                                        <span
                                            class="text-[10.5px] font-bold text-emerald-700"
                                        >
                                            {{ readyBniCount }} Valid
                                        </span>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            <!-- ─── AKHIR KONTEN BANK BNI DIRECT ─── -->

            <!-- ─── KONTEN BANK NON-BNI (DALAM TAHAP PENGEMBANGAN) ─── -->
            <div v-else class="space-y-5 animate-in fade-in duration-200">
                <!-- Hero Under Development Card -->
                <div
                    class="bg-white rounded-2xl border border-slate-200/90 shadow-sm p-6 sm:p-8 text-center relative overflow-hidden"
                >
                    <!-- Subtle background decoration circles -->
                    <div
                        class="absolute -right-16 -top-16 h-56 w-56 rounded-full bg-slate-100/70 blur-3xl pointer-events-none"
                    ></div>
                    <div
                        class="absolute -left-16 -bottom-16 h-56 w-56 rounded-full bg-slate-100/70 blur-3xl pointer-events-none"
                    ></div>

                    <div class="relative max-w-2xl mx-auto space-y-4">
                        <!-- Big Logo Badge -->
                        <div class="mx-auto flex items-center justify-center">
                            <div
                                :class="[
                                    'h-16 w-16 sm:h-20 sm:w-20 rounded-2xl flex items-center justify-center font-black text-xl sm:text-2xl shadow-md tracking-wider transition-transform hover:scale-105',
                                    currentBankInfo.logoBg,
                                ]"
                            >
                                {{ currentBankInfo.code }}
                            </div>
                        </div>

                        <!-- Status & Titles -->
                        <div class="space-y-2">
                            <div
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200"
                            >
                                <Clock class="h-3.5 w-3.5 text-amber-600" />
                                <span
                                    >Fitur Payroll
                                    {{ currentBankInfo.name }} Sedang
                                    Disiapkan</span
                                >
                            </div>
                            <h2
                                class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight"
                            >
                                Batch Transfer {{ currentBankInfo.serviceName }}
                            </h2>
                            <p class="text-xs font-semibold text-slate-600">
                                {{ currentBankInfo.fullName }}
                            </p>
                            <p
                                class="text-xs sm:text-sm text-slate-500 leading-relaxed max-w-xl mx-auto pt-1"
                            >
                                Sistem pembuatan file batch transfer otomatis
                                untuk <b>{{ currentBankInfo.name }}</b> saat ini
                                sedang dalam proses penyesuaian format file
                                perbankan. Saat ini operasional pembayaran gaji
                                personil SPPG aktif berjalan melalui portal
                                <b>BNI Direct</b>.
                            </p>
                        </div>

                        <!-- Quick Switch Back to BNI Button -->
                        <div
                            class="pt-3 flex flex-col sm:flex-row items-center justify-center gap-3"
                        >
                            <button
                                type="button"
                                @click="activeBankTab = 'BNI'"
                                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-xs cursor-pointer w-full sm:w-auto"
                            >
                                <CreditCard class="h-4 w-4" />
                                <span
                                    >Beralih ke Tab BNI Direct (Berfungsi
                                    Penuh)</span
                                >
                                <ArrowRight class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Planned Features / Technical Readiness Cards -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div
                        class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs space-y-2.5"
                    >
                        <div
                            class="p-2.5 rounded-xl bg-blue-50 text-blue-600 w-fit"
                        >
                            <FileSpreadsheet class="h-5 w-5" />
                        </div>
                        <h3 class="text-xs font-bold text-slate-800">
                            Format Template {{ currentBankInfo.code }}
                        </h3>
                        <p class="text-[11.5px] text-slate-500 leading-relaxed">
                            Pembuatan berkas upload payroll otomatis sesuai
                            struktur kolom dan format baku sistem batch transfer
                            {{ currentBankInfo.serviceName }}.
                        </p>
                        <div
                            class="pt-1 flex items-center gap-1.5 text-[10.5px] font-semibold text-amber-700"
                        >
                            <Clock class="h-3 w-3" />
                            <span>Tahap Perancangan Format</span>
                        </div>
                    </div>

                    <div
                        class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs space-y-2.5"
                    >
                        <div
                            class="p-2.5 rounded-xl bg-emerald-50 text-emerald-600 w-fit"
                        >
                            <ShieldAlert class="h-5 w-5" />
                        </div>
                        <h3 class="text-xs font-bold text-slate-800">
                            Validasi Nomor Rekening
                        </h3>
                        <p class="text-[11.5px] text-slate-500 leading-relaxed">
                            Validasi digit rekening, kode cabang, dan nama
                            pemilik rekening agar tidak terjadi penolakan
                            transaksi saat pengiriman massal.
                        </p>
                        <div
                            class="pt-1 flex items-center gap-1.5 text-[10.5px] font-semibold text-amber-700"
                        >
                            <Clock class="h-3 w-3" />
                            <span>Tahap Penyesuaian API / Aturan</span>
                        </div>
                    </div>

                    <div
                        class="bg-white p-5 rounded-2xl border border-slate-200/90 shadow-2xs space-y-2.5"
                    >
                        <div
                            class="p-2.5 rounded-xl bg-purple-50 text-purple-600 w-fit"
                        >
                            <Building2 class="h-5 w-5" />
                        </div>
                        <h3 class="text-xs font-bold text-slate-800">
                            Rekonsiliasi SPJ Otomatis
                        </h3>
                        <p class="text-[11.5px] text-slate-500 leading-relaxed">
                            Sinkronisasi otomatis hasil batch transfer dengan
                            Buku Pembantu Bank (BP Bank) dan BKU pada modul
                            Keuangan SPPG.
                        </p>
                        <div
                            class="pt-1 flex items-center gap-1.5 text-[10.5px] font-semibold text-amber-700"
                        >
                            <Clock class="h-3 w-3" />
                            <span>Tahap Integrasi Buku Pembantu</span>
                        </div>
                    </div>
                </div>

                <!-- Database Notice Box -->
                <div
                    class="p-4 rounded-2xl bg-slate-50 border border-slate-200 text-xs text-slate-600 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3"
                >
                    <div class="flex items-center gap-2.5">
                        <Info class="h-4 w-4 text-slate-500 shrink-0" />
                        <span>
                            Database SPPG saat ini mencatat seluruh personil
                            terdaftar menggunakan rekening BNI. Jika personil
                            memiliki rekening {{ currentBankInfo.name }}, data
                            dapat disesuaikan pada modul Daftar Petugas.
                        </span>
                    </div>
                    <Link
                        :href="route('petugas.index')"
                        class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 hover:text-emerald-800 hover:underline shrink-0"
                    >
                        <span>Ke Daftar Petugas</span>
                        <ArrowRight class="h-3.5 w-3.5" />
                    </Link>
                </div>
            </div>
        </div>

        <!-- ─── Modal Preview CSV BNI Direct ────────────────────────────── -->
        <Teleport to="body">
            <div
                v-if="isPreviewModalOpen"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closePreviewModal"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto animate-in fade-in duration-200"
            >
                <button
                    type="button"
                    aria-label="Tutup modal pratinjau CSV"
                    tabindex="-1"
                    class="fixed inset-0 bg-slate-950/75 transition-opacity cursor-default"
                    @click="closePreviewModal"
                ></button>

                <div
                    class="relative z-10 w-full max-w-4xl bg-white rounded-2xl shadow-lg border border-slate-200 my-8 overflow-hidden animate-in zoom-in-95 duration-200"
                >
                    <!-- Header Modal -->
                    <div
                        class="flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-slate-50"
                    >
                        <div class="flex items-center gap-3">
                            <div
                                class="p-2 rounded-lg bg-emerald-100 text-emerald-800"
                            >
                                <FileSpreadsheet class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-slate-900">
                                    Pratinjau Format File CSV BNI Direct
                                </h3>
                                <p class="text-xs text-slate-600 font-mono">
                                    {{ previewFilename }} |
                                    {{ totalSelectedCount }} Baris Transaksi
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closePreviewModal"
                            aria-label="Tutup pratinjau format file CSV"
                            class="p-1 rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-200/60 cursor-pointer"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <!-- Body Modal: Raw Code View -->
                    <div class="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
                        <div
                            class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start gap-2.5"
                        >
                            <Info
                                class="h-4 w-4 text-amber-700 shrink-0 mt-0.5"
                            />
                            <div class="space-y-1">
                                <p class="font-bold">
                                    Format Resmi Batch Transfer BNI Direct
                                    (Inhouse):
                                </p>
                                <p
                                    class="text-[11px] text-amber-800 leading-relaxed"
                                >
                                    • Baris 1: Timestamp & Jumlah Baris
                                    Keseluruhan<br />
                                    • Baris 2: Kode 'P', Tanggal Transaksi,
                                    Rekening Debet, Total Record, Total
                                    Nominal<br />
                                    • Baris 3 dst: Rekening Tujuan, Nama
                                    Penerima, Nominal Gaji, Remark, dan Flag
                                    Notifikasi.
                                </p>
                            </div>
                        </div>

                        <!-- Monospace Code Box -->
                        <div
                            class="relative rounded-xl bg-slate-950 p-4 text-emerald-400 font-mono text-[11px] overflow-x-auto border border-slate-800 shadow-inner"
                        >
                            <pre
                                class="whitespace-pre leading-relaxed select-all"
                                >{{ previewCsvText }}</pre
                            >
                        </div>
                    </div>

                    <!-- Footer Actions -->
                    <div
                        class="flex flex-col sm:flex-row items-center justify-between gap-3 px-6 py-4 border-t border-slate-200 bg-slate-50"
                    >
                        <span
                            class="text-xs text-slate-500 font-mono w-full sm:w-auto text-center sm:text-left"
                        >
                            Total: <b>{{ totalSelectedCount }} records</b> •
                            <b>{{ formatRupiah(totalPayrollAmount) }}</b>
                        </span>
                        <div
                            class="grid grid-cols-2 sm:flex items-center gap-2 w-full sm:w-auto"
                        >
                            <button
                                type="button"
                                @click="copyPreviewToClipboard"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 sm:px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-xs font-bold text-slate-700 transition-colors cursor-pointer shadow-2xs"
                            >
                                <Check
                                    v-if="isCopied"
                                    class="h-4 w-4 text-emerald-600"
                                />
                                <Copy v-else class="h-4 w-4" />
                                <span>{{
                                    isCopied ? "Tersalin!" : "Salin Teks"
                                }}</span>
                            </button>
                            <button
                                type="button"
                                @click="
                                    () => {
                                        closePreviewModal();
                                        triggerDownloadCsv();
                                    }
                                "
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-3 sm:px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors cursor-pointer shadow-xs"
                            >
                                <Download class="h-4 w-4" />
                                <span>Download CSV</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ─── Modal Kuitansi Pembayaran Gaji Resmi ─── -->
        <KwitansiGajiModal
            :show="isKwitansiModalOpen"
            :selected-rows="selectedRows"
            :all-rows="rows"
            :unit-sppg="unitSppg"
            :periodes="periodes"
            :selected-periode="selectedPeriode"
            :start-date="tanggalMulai"
            :end-date="tanggalSelesai"
            :date-selection-type="dateSelectionType"
            :selected-dates="selectedDates"
            :rentang-hari-count="rentangHariCount"
            :default-pengawas-keuangan="defaultPengawasKeuangan"
            :initial-petugas-id="kwitansiInitialPetugasId"
            @close="isKwitansiModalOpen = false"
        />

        <!-- ─── Modal Konfirmasi Ajukan Pembayaran Gaji ke Menu Transaksi ─── -->
        <Modal :show="showAjukanModal" @close="showAjukanModal = false" max-width="md">
            <div class="p-5 sm:p-6 space-y-4 text-xs">
                <!-- Header -->
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2.5 rounded-xl bg-amber-500/10 text-amber-600">
                            <Send class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Konfirmasi Ajukan Pembayaran Gaji</h3>
                            <p class="text-[11px] text-slate-500">Pencatatan ke Menu Transaksi Keuangan</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showAjukanModal = false"
                        aria-label="Tutup modal ajukan pembayaran gaji"
                        class="p-1.5 text-slate-500 hover:text-slate-700 rounded-lg hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Info Alert -->
                <div class="p-3 rounded-xl bg-amber-50/80 border border-amber-200 text-amber-900 space-y-1">
                    <div class="font-bold flex items-center gap-1.5 text-xs text-amber-800">
                        <AlertCircle class="h-4 w-4 shrink-0 text-amber-600" />
                        <span>Status Awal: DITUNDA</span>
                    </div>
                    <p class="text-[11px] text-amber-700 leading-relaxed">
                        Data pembayaran akan otomatis dicatat sebagai <b>Uang Keluar</b> kategori <b>Operasional</b> dengan status <b>Ditunda</b>. Transaksi baru sah terhitung ke dalam realisasi keuangan setelah disetujui di Menu Transaksi.
                    </p>
                </div>

                <!-- Rincian Parameter Pengajuan -->
                <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Periode Pembayaran:</span>
                        <span class="font-bold text-slate-800">{{ labelSiklus || `${formatTanggalIndo(tanggalMulai)} s/d ${formatTanggalIndo(tanggalSelesai)}` }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Total Personil Terpilih:</span>
                        <span class="font-bold text-slate-800">{{ totalSelectedCount }} Personil</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Total Mandays:</span>
                        <span class="font-bold text-slate-800">{{ totalSelectedMandays }} Hari Kerja</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-semibold">Metode Pembayaran:</span>
                        <span class="font-bold text-slate-800">Transfer Bank</span>
                    </div>
                    <div class="flex items-baseline justify-between pt-2 border-t border-slate-200">
                        <span class="text-slate-700 font-extrabold uppercase">Total Nominal Honor:</span>
                        <span class="text-base font-black text-amber-600">{{ formatRupiah(totalPayrollAmount) }}</span>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="pt-2 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="showAjukanModal = false"
                        :disabled="isSubmittingTrx"
                        class="px-4 py-2 text-xs font-bold rounded-xl text-slate-600 hover:bg-slate-100 cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="confirmAjukanPembayaranGaji"
                        :disabled="isSubmittingTrx"
                        class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-bold rounded-xl bg-amber-500 hover:bg-amber-600 active:bg-amber-700 text-white cursor-pointer shadow-xs transition-colors disabled:opacity-50"
                    >
                        <RefreshCw v-if="isSubmittingTrx" class="h-3.5 w-3.5 animate-spin" />
                        <Send v-else class="h-3.5 w-3.5" />
                        <span>{{ isSubmittingTrx ? 'Memproses Pengajuan...' : 'Ya, Ajukan Pembayaran' }}</span>
                    </button>
                </div>
            </div>
        </Modal>

        <!-- ─── Modal Feedback Hasil Ajukan Transaksi Gaji ─── -->
        <Modal :show="showResultModal" @close="showResultModal = false" max-width="md">
            <div class="p-6 text-center space-y-4">
                <div
                    class="mx-auto flex items-center justify-center h-14 w-14 rounded-full"
                    :class="resultModalData.isError ? 'bg-rose-100 text-rose-600' : 'bg-emerald-100 text-emerald-600'"
                >
                    <AlertCircle v-if="resultModalData.isError" class="h-8 w-8" />
                    <CheckCircle2 v-else class="h-8 w-8" />
                </div>

                <div class="space-y-1.5">
                    <h3 class="text-base font-extrabold text-slate-900">
                        {{ resultModalData.title }}
                    </h3>
                    <div v-if="resultModalData.nomorTransaksi">
                        <span class="text-xs font-mono font-bold text-amber-700 bg-amber-50 px-3 py-1 rounded-full border border-amber-200 inline-block">
                            {{ resultModalData.nomorTransaksi }}
                        </span>
                    </div>
                </div>

                <p class="text-xs text-slate-600 leading-relaxed max-w-sm mx-auto">
                    {{ resultModalData.message }}
                </p>

                <div
                    v-if="!resultModalData.isError"
                    class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-left text-[11px] text-slate-600 space-y-1"
                >
                    <div class="font-bold text-slate-800 flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-sm bg-amber-600"></span>
                        <span>Status Saat Ini: Ditunda</span>
                    </div>
                    <p class="text-slate-600">
                        Data telah masuk ke <b>Menu Keuangan &rarr; Sub Menu Transaksi</b>. Silakan review dan setujui transaksi tersebut agar sah mengurangi saldo kas operasional.
                    </p>
                </div>

                <div class="pt-2 flex flex-col sm:flex-row items-center justify-center gap-2">
                    <button
                        type="button"
                        @click="showResultModal = false"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-bold rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 cursor-pointer transition-colors"
                    >
                        Tutup
                    </button>
                    <button
                        v-if="!resultModalData.isError"
                        type="button"
                        @click="router.visit(route('keuangan.transaksi'))"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-bold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer shadow-xs transition-colors"
                    >
                        <span>Lihat di Menu Transaksi</span>
                        <ArrowRight class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Modal Konfirmasi Ekspor BNI Dengan Rekening Kosong -->
        <Modal :show="Boolean(pendingBniExportType)" @close="pendingBniExportType = null" max-width="md">
            <div class="p-5 sm:p-6 space-y-4">
                <h3 class="text-sm font-extrabold text-slate-900">
                    Sebagian Nomor Rekening BNI Belum Valid
                </h3>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Ada <strong>{{ missingRekeningCount }} petugas terpilih</strong> yang belum memiliki nomor rekening BNI valid. Lanjutkan pembuatan file hanya untuk rekening yang terisi?
                </p>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="pendingBniExportType = null"
                        class="px-3.5 py-2 text-xs font-bold rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="pendingBniExportType === 'csv' ? executeDownloadCsv() : executeDownloadExcel()"
                        class="px-4 py-2 text-xs font-bold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer"
                    >
                        Ya, Lanjutkan Ekspor
                    </button>
                </div>
            </div>
        </Modal>
    </AppLayout>
</template>
