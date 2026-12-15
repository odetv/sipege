<script setup>
import { ref, computed, watch, onMounted, nextTick } from "vue";
import { Head, Link, usePage, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import {
    CalendarCheck,
    Users,
    Search,
    CheckCircle2,
    Clock,
    DollarSign,
    Calendar,
    Download,
    Eye,
    X,
    AlertCircle,
    Info,
    RotateCcw,
    Layers,
    BadgePercent,
    FileSpreadsheet,
    Save,
    Check,
    Filter,
    ChevronDown,
    Building2,
    Sparkles,
    ArrowRight,
    RefreshCw,
    FileText,
    Coins,
    Edit3,
} from "lucide-vue-next";
import { 
    downloadRekapAbsenGajiExcel, 
    downloadBukuTandaTerimaHarianExcel, 
    downloadSlipGajiPdf,
    formatTanggalIndo 
} from "@/Services/exportPetugasHelper";
import DateRangePicker from "@/Components/DateRangePicker.vue";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";

// ─── Props dari Backend ────────────────────────────────────────────────────────
const props = defineProps({
    petugas: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    daftarJabatan: { type: Array, default: () => [] },
    periodes: { type: Array, default: () => [] },
    unitSppg: { type: Object, default: null },
    initialMode: { type: String, default: "bulanan" },
    initialTanggalMulai: { type: String, default: "" },
    initialTanggalSelesai: { type: String, default: "" },
    initialPeriodeId: { type: [String, Number], default: "all" },
    initialPresensiMap: { type: Object, default: () => ({}) },
    initialAbsensiMap: { type: Object, default: () => ({}) }, // fallback backwards compatibility
    initialPresensiDetailsMap: { type: Object, default: () => ({}) },
});

const page = usePage();

// ─── Tanggal Hari Ini (Today) ──────────────────────────────────────────────────
const todayStr = computed(() => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
});

function getDefaultEndDate(mode, startStr) {
    const base = startStr ? new Date(startStr + "T00:00:00") : new Date();
    const daysToAdd = mode === "periodik" ? 13 : 27; // 14 hari atau 28 hari
    const end = new Date(base);
    end.setDate(base.getDate() + daysToAdd);
    const y = end.getFullYear();
    const m = String(end.getMonth() + 1).padStart(2, "0");
    const d = String(end.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

function normalizeModeRekap(mode) {
    if (!mode) return "";
    const m = String(mode).toLowerCase();
    if (m === "hari_ini" || m === "today") return "hari_ini";
    if (m === "periode" || m === "periodik" || m === "period") return "periode";
    if (m === "rentang" || m === "bulanan" || m === "range" || m === "custom") return "rentang";
    return "";
}

// Helper default tanggal & periode:
// Gunakan periode terakhir jika hari ini dalam rentangnya, atau bila sudah di luar periode maka gunakan hari ini
function getInitialDateState() {
    const today = todayStr.value;
    const sorted = [...(props.periodes || [])].sort((a, b) => {
        const noA = Number(a.nomor_periode) || 0;
        const noB = Number(b.nomor_periode) || 0;
        if (noB !== noA) return noB - noA;
        return String(b.tanggal_mulai || "").localeCompare(String(a.tanggal_mulai || ""));
    });
    const latest = sorted[0];

    // Default resolusi: periode terakhir yang memuat hari ini
    let defaultRes = null;
    if (latest && latest.tanggal_mulai && latest.tanggal_selesai) {
        const s = String(latest.tanggal_mulai).substring(0, 10);
        const e = String(latest.tanggal_selesai).substring(0, 10);
        if (today >= s && today <= e) {
            defaultRes = {
                start: s,
                end: e,
                mode: "periode",
                periodeId: String(latest.id),
            };
        }
    }

    if (!defaultRes) {
        defaultRes = {
            start: today,
            end: today,
            mode: "hari_ini",
            periodeId: "all",
        };
    }

    if (props.initialTanggalMulai && props.initialTanggalSelesai) {
        const norm = normalizeModeRekap(props.initialMode);
        return {
            start: props.initialTanggalMulai,
            end: props.initialTanggalSelesai,
            mode: norm || defaultRes.mode,
            periodeId: props.initialPeriodeId !== undefined ? String(props.initialPeriodeId) : defaultRes.periodeId,
        };
    }

    return defaultRes;
}

// ─── Mode Skala & Rentang Tanggal ─────────────────────────────────────────────
// Mode: 'hari_ini' | 'periode' | 'rentang'
const initialDateState = getInitialDateState();
const modeSkala = ref(initialDateState.mode);
const tanggalMulai = ref(initialDateState.start);
const tanggalSelesai = ref(initialDateState.end);
const selectedPeriodeId = ref(initialDateState.periodeId);
const selectedJabatanFilter = ref("all");
const selectedStatusFilter = ref("all");
const searchQuery = ref("");
const isFilterAllTime = ref(false);

function onDateFilterChange(filter) {
    if (!filter) return;
    tanggalMulai.value = filter.start;
    tanggalSelesai.value = filter.end;
    modeSkala.value = filter.mode;
    selectedPeriodeId.value = filter.periodeId;
    isFilterAllTime.value = !!filter.isAllTime;

    router.get(
        route("petugas.rekap-kehadiran"),
        {
            tanggal_mulai: filter.start,
            tanggal_selesai: filter.end,
            mode: filter.mode,
            periode_id: filter.periodeId,
        },
        { preserveState: true, preserveScroll: true }
    );
}

// ─── State DateRangePicker (Dua Bulan Menyatu) ─────────────────────────────────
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
                    (new Date(newRange.end + "T00:00:00") - new Date(newRange.start + "T00:00:00")) /
                        (1000 * 60 * 60 * 24)
                ) + 1;
            if (diffDays === 14) modeSkala.value = "periodik";
            else if (diffDays === 28) modeSkala.value = "bulanan";
            else modeSkala.value = "custom";
        }

        isDatePickerOpen.value = false;
        applyFilterTanggal();
    }
}

// Helper cari periode yang cocok dengan rentang tanggal
function findMatchingPeriode(startStr, endStr) {
    if (!props.periodes || !startStr || !endStr) return null;
    const s = String(startStr).substring(0, 10);
    const e = String(endStr).substring(0, 10);
    return (
        props.periodes.find((p) => {
            const pStart = p.tanggal_mulai ? p.tanggal_mulai.substring(0, 10) : "";
            const pEnd = p.tanggal_selesai ? p.tanggal_selesai.substring(0, 10) : "";
            return pStart === s && pEnd === e;
        }) || null
    );
}

// Inisialisasi awal sinkronisasi jika periode belum terpilih tapi tanggal cocok dengan suatu periode
if (selectedPeriodeId.value === "all") {
    const matched = findMatchingPeriode(tanggalMulai.value, tanggalSelesai.value);
    if (matched) {
        selectedPeriodeId.value = String(matched.id);
    }
}

const selectedPeriode = computed(() => {
    if (!selectedPeriodeId.value || selectedPeriodeId.value === "all") return null;
    return props.periodes?.find((p) => String(p.id) === String(selectedPeriodeId.value)) || null;
});

const is14HariActive = computed(() => dateColumns.value.length === 14);
const is28HariActive = computed(() => dateColumns.value.length === 28);

const labelSiklus = computed(() => {
    if (selectedPeriode.value) {
        return `Siklus: Periode ${selectedPeriode.value.nomor_periode} (${dateColumns.value.length} Hari Kerja)`;
    }
    if (dateColumns.value.length === 14) return "Siklus: Periodik (14 Hari Kerja)";
    if (dateColumns.value.length === 28) return "Siklus: Bulanan (28 Hari Kerja)";
    return `Siklus: Kustom (${dateColumns.value.length} Hari Kerja)`;
});

// ─── Dynamic Date Columns (Daftar Tanggal dalam Rentang) ───────────────────────
const dateColumns = computed(() => {
    if (!tanggalMulai.value || !tanggalSelesai.value) return [];
    const list = [];
    let cur = new Date(tanggalMulai.value + "T00:00:00");
    const end = new Date(tanggalSelesai.value + "T00:00:00");

    let count = 0;
    const dayNames = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];

    while (cur <= end && count < 60) {
        const y = cur.getFullYear();
        const m = String(cur.getMonth() + 1).padStart(2, "0");
        const d = String(cur.getDate()).padStart(2, "0");
        const dateStr = `${y}-${m}-${d}`;
        const dayIdx = cur.getDay();

        list.push({
            dateStr,
            dayNum: d,
            monthNum: m,
            dayName: dayNames[dayIdx],
            isWeekend: dayIdx === 0 || dayIdx === 6,
            isSunday: dayIdx === 0,
            isToday: dateStr === todayStr.value,
            index: count + 1,
            label: `${d}/${m}`,
        });

        cur.setDate(cur.getDate() + 1);
        count++;
    }
    return list;
});

// ─── State Matriks Presensi Harian ─────────────────────────────────────────────
// Format: matrixPresensi[petugasId][dateStr] = '' | 'H' | 'H2' | 'L' | 'I' | 'S' | 'TK'
const matrixPresensi = ref({});
const isDirty = ref(false);
const isSaving = ref(false);

const presensiDetailsMap = ref(JSON.parse(JSON.stringify(props.initialPresensiDetailsMap || {})));

watch(
    () => props.initialPresensiDetailsMap,
    (newMap) => {
        presensiDetailsMap.value = JSON.parse(JSON.stringify(newMap || {}));
    },
    { deep: true }
);

function isGajiCustom(p, dateStr) {
    if (!p || !dateStr) return false;
    const snap = getDailySnapshot(p.id, dateStr);
    if (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null) {
        return Number(snap.gaji_harian_bgn) !== (Number(p.gaji_harian_bgn) || 0);
    }
    return false;
}

// ─── Modal Ubah Gaji Harian Petugas ─────────────────────────────────────────
const showEditGajiModal = ref(false);
const isSubmittingGaji = ref(false);
const editGajiForm = ref({
    petugas_id: null,
    petugas_nama: "",
    petugas_nik: "",
    petugas_jabatan: "",
    petugas_master_gaji: 0,
    tanggal: "",
    tanggal_formatted: "",
    day_name: "",
    status_presensi: "",
    gaji_harian_bgn: 0,
    raw_input: "",
    apply_to_period: false,
});

function openEditGajiHarianModal(petugas, dateStr) {
    if (!petugas || !dateStr) return;
    const currentRate = getDailyGaji(petugas, dateStr);
    const masterRate = Number(petugas.gaji_harian_bgn) || 0;
    const snap = getDailySnapshot(petugas.id, dateStr);
    const st = matrixPresensi.value[petugas.id]?.[dateStr] || snap?.status || "";

    let formattedDate = dateStr;
    let dayName = "";
    try {
        const d = new Date(dateStr + "T00:00:00");
        const days = ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"];
        const months = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];
        dayName = days[d.getDay()];
        formattedDate = `${dayName}, ${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()}`;
    } catch (e) {
        // fallback
    }

    editGajiForm.value = {
        petugas_id: petugas.id,
        petugas_nama: petugas.nama,
        petugas_nik: petugas.nik || "-",
        petugas_jabatan: getDailyJabatan(petugas, dateStr),
        petugas_master_gaji: masterRate,
        tanggal: dateStr,
        tanggal_formatted: formattedDate,
        day_name: dayName,
        status_presensi: st,
        gaji_harian_bgn: currentRate,
        raw_input: currentRate > 0 ? currentRate.toLocaleString("id-ID") : "0",
        apply_to_period: false,
    };

    showEditGajiModal.value = true;
}

function closeEditGajiModal() {
    if (isSubmittingGaji.value) return;
    showEditGajiModal.value = false;
}

function onGajiHarianInput(event) {
    const val = event.target.value.replace(/[^0-9]/g, "");
    const num = parseInt(val, 10) || 0;
    editGajiForm.value.gaji_harian_bgn = num;
    editGajiForm.value.raw_input = num > 0 ? num.toLocaleString("id-ID") : "";
}

function useMasterGajiRate() {
    const masterRate = editGajiForm.value.petugas_master_gaji || 0;
    editGajiForm.value.gaji_harian_bgn = masterRate;
    editGajiForm.value.raw_input = masterRate > 0 ? masterRate.toLocaleString("id-ID") : "0";
}

function submitEditGajiHarian() {
    if (isSubmittingGaji.value) return;
    const form = editGajiForm.value;
    if (!form.petugas_id || !form.tanggal) return;

    isSubmittingGaji.value = true;

    // Update optimis ke presensiDetailsMap
    if (!presensiDetailsMap.value[form.petugas_id]) {
        presensiDetailsMap.value[form.petugas_id] = {};
    }

    if (form.apply_to_period) {
        dateColumns.value.forEach((dt) => {
            if (!presensiDetailsMap.value[form.petugas_id][dt.dateStr]) {
                presensiDetailsMap.value[form.petugas_id][dt.dateStr] = {
                    status: matrixPresensi.value[form.petugas_id]?.[dt.dateStr] || "H",
                    nama: form.petugas_nama,
                    nik: form.petugas_nik,
                    jabatan: form.petugas_jabatan,
                    gaji_harian_bgn: form.gaji_harian_bgn,
                };
            } else {
                presensiDetailsMap.value[form.petugas_id][dt.dateStr].gaji_harian_bgn = form.gaji_harian_bgn;
            }
        });
    } else {
        if (!presensiDetailsMap.value[form.petugas_id][form.tanggal]) {
            presensiDetailsMap.value[form.petugas_id][form.tanggal] = {
                status: form.status_presensi || "H",
                nama: form.petugas_nama,
                nik: form.petugas_nik,
                jabatan: form.petugas_jabatan,
                gaji_harian_bgn: form.gaji_harian_bgn,
            };
        } else {
            presensiDetailsMap.value[form.petugas_id][form.tanggal].gaji_harian_bgn = form.gaji_harian_bgn;
        }
    }

    router.post(
        route("petugas.rekap-kehadiran.update-gaji-harian"),
        {
            petugas_id: form.petugas_id,
            tanggal: form.tanggal,
            gaji_harian_bgn: form.gaji_harian_bgn,
            apply_to_period: form.apply_to_period,
            tanggal_mulai: tanggalMulai.value,
            tanggal_selesai: tanggalSelesai.value,
            status: form.status_presensi || matrixPresensi.value[form.petugas_id]?.[form.tanggal] || "H",
        },
        {
            preserveScroll: true,
            preserveState: false,
            onSuccess: () => {
                isSubmittingGaji.value = false;
                showEditGajiModal.value = false;
                showToast("Nominal gaji harian petugas berhasil diperbarui!");
            },
            onError: (errors) => {
                console.error("Gagal update gaji harian:", errors);
                isSubmittingGaji.value = false;
                showToast("Gagal memperbarui nominal gaji: Silakan coba lagi.");
            },
            onFinish: () => {
                isSubmittingGaji.value = false;
            },
        }
    );
}

function initMatrixPresensi() {
    const map = {};
    const dbMap = (props.initialPresensiMap && Object.keys(props.initialPresensiMap).length > 0)
        ? props.initialPresensiMap
        : (props.initialAbsensiMap || {});

    props.petugas.forEach((p) => {
        map[p.id] = {};
        const pDb = dbMap[p.id] || {};

        dateColumns.value.forEach((dt) => {
            if (pDb[dt.dateStr]) {
                map[p.id][dt.dateStr] = pDb[dt.dateStr];
            } else {
                map[p.id][dt.dateStr] = ""; // Default KOSONG jika belum ada catatan presensi
            }
        });
    });

    matrixPresensi.value = map;
    isDirty.value = false;
}

// Watcher agar data dari props backend tersinkronisasi otomatis saat reload/redirect
watch(
    () => [props.initialPresensiMap, props.initialAbsensiMap, props.petugas],
    () => {
        initMatrixPresensi();
    },
    { deep: true }
);

// Set status satu sel
function setCellStatus(petugasId, dateStr, newStatus) {
    const p = props.petugas.find((x) => x.id === petugasId);
    if (p && p.status === "Nonaktif") return;
    if (!matrixPresensi.value[petugasId]) {
        matrixPresensi.value[petugasId] = {};
    }
    matrixPresensi.value[petugasId][dateStr] = newStatus;
    isDirty.value = true;
}

// Cycle status: "" -> H -> H2 (Hadir Setengah Hari) -> L (Libur) -> I (Izin) -> S (Sakit) -> TK (Tanpa Keterangan) -> ""
function cycleStatus(petugasId, dateStr, isAktif = true) {
    if (!isAktif) return;
    const p = props.petugas.find((x) => x.id === petugasId);
    if (p && p.status === "Nonaktif") return;
    const current = matrixPresensi.value[petugasId]?.[dateStr] || "";
    let next = "H";
    if (!current || current === "") next = "H";
    else if (current === "H") next = "H2";
    else if (current === "H2") next = "L";
    else if (current === "L") next = "I";
    else if (current === "I") next = "S";
    else if (current === "S") next = "TK";
    else if (current === "TK") next = ""; // Kosongkan kembali
    else next = "";

    setCellStatus(petugasId, dateStr, next);
}

// Quick Actions
function setSemuaHadirPenuh() {
    props.petugas.forEach((p) => {
        if (p.status === "Aktif") {
            if (!matrixPresensi.value[p.id]) matrixPresensi.value[p.id] = {};
            dateColumns.value.forEach((dt) => {
                matrixPresensi.value[p.id][dt.dateStr] = "H";
            });
        }
    });
    isDirty.value = true;
    showToast(`Seluruh personil aktif diset Hadir Penuh (H) untuk ${dateColumns.value.length} hari kerja`);
}

function kosongkanSemua() {
    props.petugas.filter((p) => p.status === "Aktif").forEach((p) => {
        if (!matrixPresensi.value[p.id]) matrixPresensi.value[p.id] = {};
        dateColumns.value.forEach((dt) => {
            matrixPresensi.value[p.id][dt.dateStr] = "";
        });
    });
    isDirty.value = true;
    showToast("Seluruh catatan presensi dikosongkan");
}

// Siklus seluruh jenis presensi: H (Hadir) -> H2 (Setengah Hari ½) -> L (Libur) -> I (Izin) -> S (Sakit) -> TK (Tanpa Keterangan) -> "" (Kosong)
const STATUS_CYCLE_META = [
    { code: "H", label: "Hadir Penuh (H)" },
    { code: "H2", label: "Hadir Setengah Hari (½)" },
    { code: "L", label: "Libur Operasional (L)" },
    { code: "I", label: "Izin (I)" },
    { code: "S", label: "Sakit (S)" },
    { code: "TK", label: "Tanpa Keterangan (TK)" },
    { code: "", label: "Kosong" },
];

function toggleKolomStatus(dateStr) {
    const activePetugas = props.petugas.filter((p) => p.status === "Aktif");
    if (activePetugas.length === 0) return;

    // Ambil status personil aktif pertama sebagai acuan
    const firstStatus = matrixPresensi.value[activePetugas[0].id]?.[dateStr] || "";
    // Cek apakah seluruh personil aktif memiliki status yang seragam di tanggal ini
    const isAllSame = activePetugas.every(
        (p) => (matrixPresensi.value[p.id]?.[dateStr] || "") === firstStatus
    );

    // Tentukan status berikutnya dalam siklus
    let nextSt = "H";
    if (isAllSame) {
        if (firstStatus === "") nextSt = "H";
        else if (firstStatus === "H") nextSt = "H2";
        else if (firstStatus === "H2") nextSt = "L";
        else if (firstStatus === "L") nextSt = "I";
        else if (firstStatus === "I") nextSt = "S";
        else if (firstStatus === "S") nextSt = "TK";
        else if (firstStatus === "TK") nextSt = ""; // Kembali kosong
        else nextSt = "H";
    } else {
        // Jika status masih berbeda-beda, samakan semua ke "H" terlebih dahulu
        nextSt = "H";
    }

    activePetugas.forEach((p) => {
        if (!matrixPresensi.value[p.id]) matrixPresensi.value[p.id] = {};
        matrixPresensi.value[p.id][dateStr] = nextSt;
    });

    isDirty.value = true;
    const meta = STATUS_CYCLE_META.find((s) => s.code === nextSt);
    const labelDesc = meta ? meta.label : "Kosong";
    showToast(
        nextSt !== ""
            ? `Seluruh personil aktif pada ${formatTanggalIndo(dateStr)} diset: ${labelDesc}`
            : `Kolom tanggal ${formatTanggalIndo(dateStr)} dikosongkan`
    );
}

function resetPresensi() {
    initMatrixPresensi();
    showToast("Data presensi dikembalikan ke data tersimpan di database");
}

// ─── Filter & Navigasi Rentang Tanggal ─────────────────────────────────────────
function applyFilterTanggal() {
    router.get(
        route("petugas.rekap-kehadiran"),
        {
            mode: modeSkala.value,
            tanggal_mulai: tanggalMulai.value,
            tanggal_selesai: tanggalSelesai.value,
            periode_id: selectedPeriodeId.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
        }
    );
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

    applyFilterTanggal();
}

function onPeriodeSelectChange() {
    if (selectedPeriodeId.value === "all") {
        applyFilterTanggal();
        return;
    }
    const p = props.periodes?.find((it) => String(it.id) === String(selectedPeriodeId.value));
    if (p && p.tanggal_mulai && p.tanggal_selesai) {
        tanggalMulai.value = p.tanggal_mulai.substring(0, 10);
        tanggalSelesai.value = p.tanggal_selesai.substring(0, 10);
        modeSkala.value = "periodik";
        applyFilterTanggal();
    }
}

onMounted(() => {
    initMatrixPresensi();
});

// ─── Simpan Presensi ke Database ──────────────────────────────────────────────
function handleSimpanPresensi() {
    if (isSaving.value) return;
    isSaving.value = true;

    try {
        const payload = JSON.stringify(matrixPresensi.value);

        router.post(
            route("petugas.rekap-kehadiran.simpan"),
            {
                json_data: payload,
                mode: modeSkala.value,
                tanggal_mulai: tanggalMulai.value,
                tanggal_selesai: tanggalSelesai.value,
                periode_id: selectedPeriodeId.value,
            },
            {
                preserveScroll: true,
                preserveState: false,
                onSuccess: () => {
                    isDirty.value = false;
                    isSaving.value = false;
                    showToast("Data presensi petugas berhasil disimpan ke database!");
                },
                onError: (errors) => {
                    console.error("Gagal simpan presensi:", errors);
                    isSaving.value = false;
                    showToast("Gagal menyimpan presensi: Silakan periksa kembali data.");
                },
                onFinish: () => {
                    isSaving.value = false;
                },
            }
        );
    } catch (e) {
        console.error("Error simpan presensi:", e);
        showToast("Terjadi kesalahan saat menyimpan data presensi.");
        isSaving.value = false;
    }
}

// ─── Toast Notification ────────────────────────────────────────────────────────
const toastMessage = ref("");
const isToastVisible = ref(false);
let toastTimer = null;

function showToast(msg) {
    toastMessage.value = msg;
    isToastVisible.value = true;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        isToastVisible.value = false;
    }, 3500);
}

// ─── Formatters & Badges ───────────────────────────────────────────────────────
function formatRupiah(val) {
    if (val === null || val === undefined || isNaN(val)) return "Rp 0";
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(val);
}

function formatRibuan(num) {
    if (num === null || num === undefined || isNaN(num) || num === "") return "0";
    return new Intl.NumberFormat("id-ID").format(num);
}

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

function getStatusBadgeStyle(status) {
    if (status === "H") return "bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-2xs";
    if (status === "H2") return "bg-teal-500 hover:bg-teal-600 text-white font-black shadow-2xs ring-1 ring-teal-400";
    if (status === "L") return "bg-slate-500 hover:bg-slate-600 text-white font-bold shadow-2xs";
    if (status === "I") return "bg-amber-500 hover:bg-amber-600 text-white font-bold shadow-2xs";
    if (status === "S") return "bg-blue-600 hover:bg-blue-700 text-white font-bold shadow-2xs";
    if (status === "TK") return "bg-rose-600 hover:bg-rose-700 text-white font-bold shadow-2xs";
    return "bg-slate-50 hover:bg-slate-100 text-slate-300 hover:text-slate-600 border border-dashed border-slate-200 hover:border-slate-300";
}

function getStatusLabel(status) {
    if (status === "H2") return "½";
    if (!status || status === "") return "·";
    return status;
}

function getStatusTitle(status) {
    if (status === "H") return "Hadir Penuh (1 Hari - Gaji Penuh)";
    if (status === "H2") return "Hadir Setengah Hari (½ Hari - Gaji 50%)";
    if (status === "L") return "Libur Operasional";
    if (status === "I") return "Izin";
    if (status === "S") return "Sakit";
    if (status === "TK") return "Tanpa Keterangan (TK)";
    return "Belum ada catatan presensi (Klik untuk tentukan)";
}

// ─── Filtered Data ────────────────────────────────────────────────────────────
const filteredPetugas = computed(() => {
    return props.petugas.filter((p) => {
        if (searchQuery.value.trim()) {
            const q = searchQuery.value.toLowerCase().trim();
            const matchNama = (p.nama || "").toLowerCase().includes(q);
            const matchNik = (p.nik || "").toLowerCase().includes(q);
            const matchJabatan = parseJabatanList(p.jabatan).some((j) => j.toLowerCase().includes(q)) || (p.jabatan || "").toLowerCase().includes(q);
            if (!matchNama && !matchNik && !matchJabatan) return false;
        }

        if (selectedJabatanFilter.value !== "all") {
            if (!matchJabatan(p.jabatan, selectedJabatanFilter.value)) {
                return false;
            }
        }

        if (selectedStatusFilter.value !== "all" && p.status !== selectedStatusFilter.value) {
            return false;
        }

        return true;
    }).slice().sort((a, b) => {
        const aNon = a.status === 'Nonaktif' ? 1 : 0;
        const bNon = b.status === 'Nonaktif' ? 1 : 0;
        if (aNon !== bNon) return aNon - bNon;
        return (a.urutan ?? 0) - (b.urutan ?? 0) || (a.id ?? 0) - (b.id ?? 0);
    });
});

// ─── Perhitungan Rekap Presensi Personil & KPI ─────────────────────────────────
const computedPetugasStats = computed(() => {
    const stats = {};
    const totalDays = dateColumns.value.length || 1;

    props.petugas.forEach((p) => {
        const pAtt = matrixPresensi.value[p.id] || {};
        let h = 0, h2 = 0, l = 0, i = 0, s = 0, tk = 0, kosong = 0;
        let totalHonor = 0;
        const dailyRates = [];
        const defaultRate = parseInt(p.gaji_harian_bgn) || 0;

        dateColumns.value.forEach((dt) => {
            const st = pAtt[dt.dateStr] || "";
            const snap = presensiDetailsMap.value?.[p.id]?.[dt.dateStr];
            const dailyGaji = (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null)
                ? Number(snap.gaji_harian_bgn)
                : defaultRate;

            if (st === "H") {
                h++;
                totalHonor += dailyGaji * 1.0;
                dailyRates.push(dailyGaji);
            } else if (st === "H2") {
                h2++;
                totalHonor += dailyGaji * 0.5;
                dailyRates.push(dailyGaji);
            } else if (st === "L") l++;
            else if (st === "I") i++;
            else if (st === "S") s++;
            else if (st === "TK") tk++;
            else kosong++;
        });

        let minGaji = null;
        let maxGaji = null;
        let isGajiVarying = false;
        if (dailyRates.length > 0) {
            minGaji = Math.min(...dailyRates);
            maxGaji = Math.max(...dailyRates);
            isGajiVarying = minGaji !== maxGaji;
        }

        // Hadir Penuh dihitung 1 manday, Hadir Setengah Hari dihitung 0.5 manday (gaji harian dipotong setengah)
        const mandays = h + (h2 * 0.5);
        const rate = Math.round((mandays / totalDays) * 100);

        stats[p.id] = {
            hadir: h,
            setengahHari: h2,
            libur: l,
            izin: i,
            sakit: s,
            tanpaKeterangan: tk,
            kosong,
            mandays,
            rate,
            totalHonor: Math.round(totalHonor),
            honorPerHari: defaultRate,
            isGajiVarying,
            minGaji,
            maxGaji,
        };
    });

    return stats;
});

const kpiStats = computed(() => {
    let totalHadirPenuh = 0;
    let totalSetengahHari = 0;
    let totalLibur = 0;
    let totalIzin = 0;
    let totalSakit = 0;
    let totalTK = 0;
    let totalMandays = 0;
    let totalHonorTerhitung = 0;
    let totalTargetMandays = 0;

    const totalDays = dateColumns.value.length || 0;

    props.petugas.forEach((p) => {
        if (p.status === "Aktif") {
            const st = computedPetugasStats.value[p.id] || {
                hadir: 0,
                setengahHari: 0,
                libur: 0,
                izin: 0,
                sakit: 0,
                tanpaKeterangan: 0,
                mandays: 0,
                totalHonor: 0,
            };
            totalHadirPenuh += st.hadir;
            totalSetengahHari += st.setengahHari;
            totalLibur += st.libur;
            totalIzin += st.izin;
            totalSakit += st.sakit;
            totalTK += st.tanpaKeterangan;
            totalMandays += st.mandays;
            totalHonorTerhitung += st.totalHonor;
            totalTargetMandays += totalDays;
        }
    });

    const persentaseKehadiran = totalTargetMandays > 0
        ? Math.round((totalMandays / totalTargetMandays) * 100)
        : 0;

    return {
        totalHadirPenuh,
        totalSetengahHari,
        totalLibur,
        totalIzin,
        totalSakit,
        totalTK,
        totalMandays,
        totalHonorTerhitung,
        persentaseKehadiran,
        totalTargetMandays,
    };
});

// Total hadir per tanggal (menghitung hadir penuh + 0.5 hadir setengah)
const hadirPerTanggal = computed(() => {
    const map = {};
    dateColumns.value.forEach((dt) => {
        let count = 0;
        props.petugas.forEach((p) => {
            if (p.status === "Aktif") {
                const st = matrixPresensi.value[p.id]?.[dt.dateStr] || "";
                if (st === "H") count += 1;
                else if (st === "H2") count += 0.5;
            }
        });
        map[dt.dateStr] = count;
    });
    return map;
});

// ─── Modal Download Excel Dinamis (Buku TTD Harian / Rekap Matriks) ───────────
const isExportModalOpen = ref(false);
const isExportMenuOpen = ref(false);
const isExporting = ref(false);
const exportDocType = ref("ttd_harian"); // 'ttd_harian' (Buku TTD Harian per Sheet DD-MM-YYYY) vs 'rekap_matriks' (Matriks Periode)

function openExportModal(docType = null) {
    isExportMenuOpen.value = false;
    if (docType) {
        exportDocType.value = docType;
    }
    isExportModalOpen.value = true;
}

function closeExportModal() {
    isExportModalOpen.value = false;
}

async function downloadHariIniDirect() {
    isExportMenuOpen.value = false;
    isExporting.value = true;
    try {
        let activePeriode = null;
        if (selectedPeriodeId.value !== "all") {
            activePeriode = props.periodes?.find((p) => String(p.id) === String(selectedPeriodeId.value)) || null;
        }

        const now = new Date();
        const d = String(now.getDate()).padStart(2, "0");
        const exportDateList = [{
            dateStr: todayStr.value,
            dayNum: d,
            label: "1",
        }];

        const ok = await downloadRekapAbsenGajiExcel({
            petugas: props.petugas,
            presensiMap: matrixPresensi.value,
            kehadiranMap: matrixPresensi.value,
            presensiDetailsMap: presensiDetailsMap.value,
            dateList: exportDateList,
            startDate: todayStr.value,
            endDate: todayStr.value,
            unitSppg: props.unitSppg,
            periode: activePeriode,
            modeHariKerja: 1,
            user: page.props.auth?.user,
        });
        if (ok === false) return;

        showToast(`File Excel Presensi Hari Ini (${formatTanggalIndo(todayStr.value)}) berhasil didownload!`);
    } catch (e) {
        console.error("Gagal export excel hari ini:", e);
        showToast("Gagal mengunduh file Excel: " + (e?.message || e));
    } finally {
        isExporting.value = false;
    }
}

async function downloadTandaTerimaHarianDirect() {
    isExportMenuOpen.value = false;
    isExporting.value = true;
    try {
        let activePeriode = null;
        if (selectedPeriodeId.value !== "all") {
            activePeriode = props.periodes?.find((p) => String(p.id) === String(selectedPeriodeId.value)) || null;
        }

        const now = new Date();
        const d = String(now.getDate()).padStart(2, "0");
        const exportDateList = [{
            dateStr: todayStr.value,
            dayNum: d,
            label: "1",
        }];

        const ok = await downloadBukuTandaTerimaHarianExcel({
            petugas: props.petugas,
            presensiMap: matrixPresensi.value,
            kehadiranMap: matrixPresensi.value,
            presensiDetailsMap: presensiDetailsMap.value,
            dateList: exportDateList,
            startDate: todayStr.value,
            endDate: todayStr.value,
            unitSppg: props.unitSppg,
            periode: activePeriode,
            user: page.props.auth?.user,
        });
        if (ok === false) return;

        showToast(`Buku Tanda Terima Honor Harian (${formatTanggalIndo(todayStr.value)}) berhasil didownload!`);
    } catch (e) {
        console.error("Gagal export format TTD harian:", e);
        showToast("Gagal mengunduh file Excel: " + (e?.message || e));
    } finally {
        isExporting.value = false;
    }
}

async function handleExecuteExport() {
    isExporting.value = true;
    try {
        let activePeriode = null;
        if (selectedPeriodeId.value !== "all") {
            activePeriode = props.periodes?.find((p) => String(p.id) === String(selectedPeriodeId.value)) || null;
        }

        // List tanggal diambil langsung dari filter tanggal yang aktif di tabel (dateColumns)
        const exportDateList = dateColumns.value.map((dt) => ({
            dateStr: dt.dateStr,
            dayNum: dt.dayNum,
            label: String(dt.index),
        }));

        const days = exportDateList.length;
        const startStr = tanggalMulai.value;
        const endStr = tanggalSelesai.value;

        if (exportDocType.value === "ttd_harian") {
            const ok = await downloadBukuTandaTerimaHarianExcel({
                petugas: props.petugas,
                presensiMap: matrixPresensi.value,
                kehadiranMap: matrixPresensi.value,
                presensiDetailsMap: presensiDetailsMap.value,
                dateList: exportDateList,
                startDate: startStr,
                endDate: endStr,
                unitSppg: props.unitSppg,
                periode: activePeriode,
                user: page.props.auth?.user,
            });
            if (ok === false) return;
            const labelHasil = days === 1 
                ? `Hari Ini (${formatTanggalIndo(startStr)})` 
                : `${days} Hari (Pisah Sheet DD-MM-YYYY)`;
            showToast(`Buku Tanda Terima Honor Harian (${labelHasil}) berhasil didownload!`);
        } else if (exportDocType.value === "slip_gaji_pdf") {
            const ok = await downloadSlipGajiPdf({
                petugas: filteredPetugas.value,
                presensiMap: matrixPresensi.value,
                presensiDetailsMap: presensiDetailsMap.value,
                dateList: exportDateList,
                startDate: startStr,
                endDate: endStr,
                unitSppg: props.unitSppg,
                periode: activePeriode,
                user: page.props.auth?.user,
            });
            if (ok === false) return;
            const labelHasil = days === 1 ? `Hari Ini (${formatTanggalIndo(startStr)})` : `${days} Hari`;
            showToast(`Slip Gaji PDF (${labelHasil}) berhasil didownload!`);
        } else {
            const ok = await downloadRekapAbsenGajiExcel({
                petugas: props.petugas,
                presensiMap: matrixPresensi.value,
                kehadiranMap: matrixPresensi.value,
                presensiDetailsMap: presensiDetailsMap.value,
                dateList: exportDateList,
                startDate: startStr,
                endDate: endStr,
                unitSppg: props.unitSppg,
                periode: activePeriode,
                modeHariKerja: days,
                user: page.props.auth?.user,
            });
            if (ok === false) return;
            const labelHasil = days === 1 ? `Hari Ini (${formatTanggalIndo(startStr)})` : `${days} Hari`;
            showToast(`File Excel Rekap Presensi & Gaji (${labelHasil}) berhasil didownload!`);
        }

        closeExportModal();
    } catch (e) {
        console.error("Gagal export:", e);
        showToast("Gagal mengunduh file: " + (e?.message || e));
    } finally {
        isExporting.value = false;
    }
}

async function downloadSlipGajiDirect() {
    isExportMenuOpen.value = false;
    isExporting.value = true;
    try {
        let activePeriode = null;
        if (selectedPeriodeId.value !== "all") {
            activePeriode = props.periodes?.find((p) => String(p.id) === String(selectedPeriodeId.value)) || null;
        }

        const exportDateList = dateColumns.value.map((dt) => ({
            dateStr: dt.dateStr,
            dayNum: dt.dayNum,
            label: String(dt.index),
        }));

        const days = exportDateList.length;
        const startStr = tanggalMulai.value;
        const endStr = tanggalSelesai.value;

        const ok = await downloadSlipGajiPdf({
            petugas: filteredPetugas.value,
            presensiMap: matrixPresensi.value,
            presensiDetailsMap: presensiDetailsMap.value,
            dateList: exportDateList,
            startDate: startStr,
            endDate: endStr,
            unitSppg: props.unitSppg,
            periode: activePeriode,
            user: page.props.auth?.user,
        });
        if (ok === false) return;

        const labelHasil = days === 1 ? `Hari Ini (${formatTanggalIndo(startStr)})` : `${days} Hari`;
        showToast(`Slip Gaji PDF (${labelHasil}) berhasil didownload!`);
    } catch (e) {
        console.error("Gagal export Slip Gaji PDF:", e);
        showToast("Gagal mengunduh Slip Gaji PDF: " + (e?.message || e));
    } finally {
        isExporting.value = false;
    }
}

async function downloadSlipSinglePetugas(p) {
    if (!p) return;
    try {
        let activePeriode = null;
        if (selectedPeriodeId.value !== "all") {
            activePeriode = props.periodes?.find((pr) => String(pr.id) === String(selectedPeriodeId.value)) || null;
        }
        const exportDateList = dateColumns.value.map((dt) => ({
            dateStr: dt.dateStr,
            dayNum: dt.dayNum,
            label: String(dt.index),
        }));
        const ok = await downloadSlipGajiPdf({
            petugas: [p],
            presensiMap: matrixPresensi.value,
            presensiDetailsMap: presensiDetailsMap.value,
            dateList: exportDateList,
            startDate: tanggalMulai.value,
            endDate: tanggalSelesai.value,
            unitSppg: props.unitSppg,
            periode: activePeriode,
            user: page.props.auth?.user,
        });
        if (ok === false) return;
        showToast(`Slip Gaji PDF untuk ${p.nama} berhasil didownload!`);
    } catch (e) {
        showToast("Gagal mengunduh Slip Gaji PDF: " + (e?.message || e));
    }
}

// ─── Modal Detail Slip Presensi Petugas ────────────────────────────────────────
const isDetailModalOpen = ref(false);
const detailPetugas = ref(null);

function openDetailModal(p) {
    detailPetugas.value = p;
    isDetailModalOpen.value = true;
}

function closeDetailModal() {
    isDetailModalOpen.value = false;
    detailPetugas.value = null;
}

// ─── State Expand Rincian Harian Petugas ─────────────────────────────────────
const expandedPetugasIds = ref(new Set());

function toggleExpandPetugas(id) {
    if (expandedPetugasIds.value.has(id)) {
        expandedPetugasIds.value.delete(id);
    } else {
        expandedPetugasIds.value.add(id);
    }
}

function isPetugasExpanded(id) {
    return expandedPetugasIds.value.has(id);
}

function toggleAllExpand() {
    if (expandedPetugasIds.value.size === props.petugas.length) {
        expandedPetugasIds.value.clear();
    } else {
        props.petugas.forEach((p) => expandedPetugasIds.value.add(p.id));
    }
}

function getDailySnapshot(petugasId, dateStr) {
    return presensiDetailsMap.value?.[petugasId]?.[dateStr] || null;
}

function getDailyGaji(p, dateStr) {
    const snap = getDailySnapshot(p.id, dateStr);
    if (snap && snap.gaji_harian_bgn !== undefined && snap.gaji_harian_bgn !== null) {
        return Number(snap.gaji_harian_bgn);
    }
    return Number(p.gaji_harian_bgn) || 0;
}

function getDailyBonus(p, dateStr) {
    const snap = getDailySnapshot(p.id, dateStr);
    if (snap && snap.bonus_harian_mitra !== undefined && snap.bonus_harian_mitra !== null) {
        return Number(snap.bonus_harian_mitra);
    }
    return Number(p.bonus_harian_mitra) || 0;
}

function getDailyJabatan(p, dateStr) {
    const snap = getDailySnapshot(p.id, dateStr);
    return snap?.jabatan || p.jabatan || "-";
}

function getDailyHonor(p, dateStr) {
    const st = matrixPresensi.value[p.id]?.[dateStr] || "";
    const g = getDailyGaji(p, dateStr);
    if (st === "H") return g * 1.0;
    if (st === "H2") return g * 0.5;
    return 0;
}

// ─── Tampilan Tab: Matriks vs Log Rincian Harian ─────────────────────────────
const activeViewTab = ref("matriks"); // 'matriks' | 'harian'
const selectedLogDateFilter = ref("all");

const filteredDailyLogs = computed(() => {
    const list = [];
    const dates = selectedLogDateFilter.value === "all"
        ? dateColumns.value
        : dateColumns.value.filter((d) => d.dateStr === selectedLogDateFilter.value);

    dates.forEach((dt) => {
        filteredPetugas.value.forEach((p) => {
            const st = matrixPresensi.value[p.id]?.[dt.dateStr] || "";
            const snap = getDailySnapshot(p.id, dt.dateStr);
            const gaji = getDailyGaji(p, dt.dateStr);
            const bonus = getDailyBonus(p, dt.dateStr);
            const jabatan = getDailyJabatan(p, dt.dateStr);
            const honor = getDailyHonor(p, dt.dateStr);
            const statusPetugas = snap?.status_petugas || p.status || "Aktif";

            list.push({
                petugasId: p.id,
                petugasRaw: p,
                dateStr: dt.dateStr,
                dayName: dt.dayName,
                nama: snap?.nama || p.nama,
                nik: snap?.nik || p.nik,
                jabatan,
                status: st,
                gajiHarian: gaji,
                bonusHarian: bonus,
                hakDiterima: honor,
                statusPetugas,
            });
        });
    });

    return list;
});
</script>

<template>
    <AppLayout>
        <Head title="Rekap Kehadiran - SIPEGE" />

        <div class="space-y-3.5 sm:space-y-4">
            <!-- ─── Notification Toast ────────────────────────────────────── -->
            <transition
                enter-active-class="transform transition ease-out duration-300"
                enter-from-class="translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-2"
                enter-to-class="translate-y-0 opacity-100 sm:translate-x-0"
                leave-active-class="transition ease-in duration-200"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="isToastVisible"
                    class="fixed bottom-4 left-4 right-4 sm:left-auto sm:right-5 z-[99999] flex items-center gap-3 px-4 py-3 rounded-xl bg-slate-900 text-white shadow-xl border border-slate-700 text-xs"
                >
                    <CheckCircle2 class="h-4 w-4 text-emerald-400 shrink-0" />
                    <span class="font-medium">{{ toastMessage }}</span>
                </div>
            </transition>

            <!-- ─── Header Section (Responsive Mobile & Desktop) ───────────── -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-center gap-2.5 sm:gap-3">
                    <div class="p-2 sm:p-2.5 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-100 shadow-2xs shrink-0">
                        <CalendarCheck class="h-5 w-5 sm:h-6 sm:w-6" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-base sm:text-xl font-bold text-slate-900 tracking-tight leading-tight">
                                Rekap Presensi Petugas
                            </h1>
                            <span
                                v-if="isDirty"
                                class="px-2 py-0.5 rounded-full text-[10px] sm:text-[11px] font-semibold bg-amber-100 text-amber-800 border border-amber-200 animate-pulse"
                            >
                                Belum Disimpan
                            </span>
                            <span
                                v-else
                                class="px-2 py-0.5 rounded-full text-[10px] sm:text-[11px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200"
                            >
                                Tersimpan
                            </span>
                        </div>
                        <p class="text-[11px] sm:text-xs text-slate-500 mt-0.5 truncate">
                            Pencatatan matriks harian (Bulanan 28H / Periodik 14H) & hak honor
                        </p>
                    </div>
                </div>

                <!-- Action Buttons: Icon + Text (Responsive Mobile & Desktop) -->
                <div class="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto justify-end flex-wrap">
                    <!-- Link ke Daftar Petugas -->
                    <Link
                        :href="route('petugas.index')"
                        class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 sm:py-2 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                        title="Daftar Petugas"
                    >
                        <Users class="h-4 w-4 text-slate-500" />
                        <span class="hidden md:inline">Daftar Petugas</span>
                    </Link>

                    <!-- Tombol Download Excel Rekap & Gaji dengan Menu Cepat -->
                    <div class="relative inline-flex items-stretch rounded-lg shadow-xs">
                        <button
                            type="button"
                            @click="openExportModal('ttd_harian')"
                            class="inline-flex items-center gap-1.5 px-2.5 sm:px-3.5 py-1.5 sm:py-2 rounded-l-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors cursor-pointer"
                            title="Download Buku Tanda Terima Honor Harian / Rekap Excel"
                        >
                            <FileSpreadsheet class="h-4 w-4" />
                            <span class="hidden sm:inline">Download</span>
                            <span class="sm:hidden">Excel</span>
                        </button>
                        <button
                            type="button"
                            @click="isExportMenuOpen = !isExportMenuOpen"
                            class="inline-flex items-center px-1.5 sm:px-2 rounded-r-lg bg-emerald-700 hover:bg-emerald-800 text-white border-l border-emerald-500/60 text-xs transition-colors cursor-pointer"
                            title="Opsi Pilihan Download"
                        >
                            <ChevronDown class="h-3.5 w-3.5 transition-transform" :class="{ 'rotate-180': isExportMenuOpen }" />
                        </button>

                        <!-- Backdrop Click Outside untuk Menu Dropdown -->
                        <div
                            v-if="isExportMenuOpen"
                            class="fixed inset-0 z-40"
                            @click="isExportMenuOpen = false"
                        ></div>

                        <!-- Dropdown Menu Cepat -->
                        <div
                            v-if="isExportMenuOpen"
                            class="absolute right-0 top-full mt-1.5 z-50 w-72 max-w-[calc(100vw-2rem)] rounded-xl bg-white border border-slate-200 shadow-xl py-1 text-xs animate-in fade-in zoom-in-95 duration-100 divide-y divide-slate-100 select-none"
                        >
                            <div class="p-1">
                                <!-- Opsi 1: Buku Tanda Terima Harian (Per Sheet DD-MM-YYYY) -->
                                <button
                                    type="button"
                                    @click="openExportModal('ttd_harian')"
                                    class="w-full text-left p-2 rounded-lg bg-teal-50/70 hover:bg-teal-100/80 text-teal-950 font-bold flex items-start gap-2.5 cursor-pointer transition-colors"
                                >
                                    <div class="p-1.5 rounded-md bg-teal-600 text-white mt-0.5 shrink-0 shadow-2xs">
                                        <FileSpreadsheet class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <p class="text-xs font-bold leading-tight text-teal-900">Buku Tanda Terima Harian</p>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-teal-200/80 text-teal-800">BARU</span>
                                        </div>
                                        <p class="text-[10px] text-teal-700 font-normal mt-0.5 leading-snug">Pisah per tgl (Sheet DD-MM-YYYY), total nominal, rekap hadir & TTD fisik</p>
                                    </div>
                                </button>

                                <!-- Opsi 2: Tanda Terima Hari Ini (1 Sheet DD-MM-YYYY) Langsung -->
                                <button
                                    type="button"
                                    @click="downloadTandaTerimaHarianDirect"
                                    class="w-full text-left p-2 rounded-lg hover:bg-slate-100 text-slate-800 font-semibold flex items-start gap-2.5 cursor-pointer transition-colors mt-0.5"
                                >
                                    <div class="p-1.5 rounded-md bg-emerald-100 text-emerald-700 mt-0.5 shrink-0">
                                        <CalendarCheck class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold leading-tight text-slate-900">TTD Hari Ini (1 Sheet)</p>
                                        <p class="text-[10px] text-slate-500 font-normal mt-0.5">Langsung download tgl {{ formatTanggalIndo(todayStr) }}</p>
                                    </div>
                                </button>

                                <!-- Opsi 3: Rekap Presensi & Gaji Matriks Periode -->
                                <button
                                    type="button"
                                    @click="openExportModal('rekap_matriks')"
                                    class="w-full text-left p-2 rounded-lg hover:bg-slate-100 text-slate-800 font-semibold flex items-start gap-2.5 cursor-pointer transition-colors mt-0.5"
                                >
                                    <div class="p-1.5 rounded-md bg-slate-100 text-slate-700 mt-0.5 shrink-0">
                                        <Layers class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold leading-tight text-slate-900">Rekap Presensi & Gaji (Matriks)</p>
                                        <p class="text-[10px] text-slate-500 font-normal mt-0.5">Matriks horizontal periode + ringkasan divisi</p>
                                    </div>
                                </button>

                                <!-- Opsi 4: Slip Gaji (.pdf) Berdasarkan Filter Aktif -->
                                <button
                                    type="button"
                                    @click="downloadSlipGajiDirect"
                                    class="w-full text-left p-2 rounded-lg hover:bg-emerald-50/70 text-slate-800 font-semibold flex items-start gap-2.5 cursor-pointer transition-colors mt-0.5 border-t border-slate-100"
                                >
                                    <div class="p-1.5 rounded-md bg-emerald-100 text-emerald-800 mt-0.5 shrink-0">
                                        <FileText class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <p class="text-xs font-bold leading-tight text-emerald-950">Download Slip Gaji (.pdf)</p>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-emerald-200 text-emerald-900">PDF</span>
                                        </div>
                                        <p class="text-[10px] text-slate-500 font-normal mt-0.5">Slip cetak resmi per personil (rentang filter aktif)</p>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Simpan Presensi -->
                    <button
                        type="button"
                        @click="handleSimpanPresensi"
                        :disabled="isSaving"
                        :class="[
                            'inline-flex items-center gap-1.5 px-3 sm:px-4 py-1.5 sm:py-2 rounded-lg text-xs font-bold shadow-xs transition-all cursor-pointer disabled:opacity-50',
                            isDirty
                                ? 'bg-primary hover:bg-primary-hover text-white ring-2 ring-primary/30'
                                : 'bg-slate-800 hover:bg-slate-900 text-white',
                        ]"
                        title="Simpan perubahan presensi ke database"
                    >
                        <Save class="h-4 w-4" />
                        <span>{{ isSaving ? 'Menyimpan...' : 'Simpan' }}</span>
                    </button>
                </div>
            </div>

            <!-- ─── Control Bar: Reusable PeriodDateFilterBar & Filter Interaktif ───────── -->
            <PeriodDateFilterBar
                v-model:startDate="tanggalMulai"
                v-model:endDate="tanggalSelesai"
                v-model:mode="modeSkala"
                v-model:periodeId="selectedPeriodeId"
                v-model:isAllTime="isFilterAllTime"
                :periodes="periodes"
                @change="onDateFilterChange"
            >
                <template #right>
                    <div class="flex items-center gap-1.5 sm:gap-2">
                        <button
                            type="button"
                            @click="setSemuaHadirPenuh"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-semibold transition-colors cursor-pointer"
                            title="Set seluruh personil aktif menjadi Hadir Penuh (H)"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600" />
                            <span class="hidden sm:inline">Set Semua Hadir</span>
                            <span class="sm:hidden">Semua H</span>
                        </button>
                        <button
                            type="button"
                            @click="kosongkanSemua"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-semibold transition-colors cursor-pointer"
                            title="Kosongkan seluruh presensi di rentang tanggal ini"
                        >
                            <X class="h-3.5 w-3.5 text-rose-500" />
                            <span class="hidden sm:inline">Kosongkan Semua</span>
                            <span class="sm:hidden">Kosong</span>
                        </button>
                        <button
                            type="button"
                            @click="resetPresensi"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium transition-colors cursor-pointer"
                            title="Kembalikan nilai ke data tersimpan di database"
                        >
                            <RotateCcw class="h-3.5 w-3.5 text-slate-500" />
                            <span class="hidden sm:inline">Reset</span>
                        </button>
                    </div>
                </template>
            </PeriodDateFilterBar>

            <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3">

                <!-- Baris 3: Secondary Filters (Search, Jabatan, Status) -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 sm:gap-3 pt-1 border-t border-slate-100">
                    <div class="relative">
                        <Search class="h-4 w-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari personil, NIK, divisi / jabatan..."
                            class="w-full pl-9 pr-3 py-1.5 rounded-lg border border-slate-200 text-xs focus:ring-2 focus:ring-primary/20 focus:border-primary outline-hidden"
                        />
                    </div>
                    <div>
                        <select
                            v-model="selectedJabatanFilter"
                            class="w-full px-3 py-1.5 rounded-lg border border-slate-200 text-xs focus:ring-2 focus:ring-primary/20 focus:border-primary outline-hidden bg-white cursor-pointer"
                        >
                            <option value="all">Semua Divisi / Jabatan</option>
                            <option v-for="j in daftarJabatan" :key="j" :value="j">{{ j }}</option>
                        </select>
                    </div>
                    <div>
                        <select
                            v-model="selectedStatusFilter"
                            class="w-full px-3 py-1.5 rounded-lg border border-slate-200 text-xs focus:ring-2 focus:ring-primary/20 focus:border-primary outline-hidden bg-white cursor-pointer"
                        >
                            <option value="all">Semua Status (Aktif & Nonaktif)</option>
                            <option value="Aktif">Hanya Personil Aktif</option>
                            <option value="Nonaktif">Hanya Nonaktif</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- ─── KPI / Summary Cards (Responsive 2 / 3 / 6 Kolom) ───────── -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3">
                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">Personil</p>
                        <Users class="h-3.5 w-3.5 text-emerald-600" />
                    </div>
                    <p class="text-base sm:text-lg font-bold text-slate-900 mt-1">
                        {{ summary.total_petugas ?? 0 }} <span class="text-xs font-normal text-slate-500">org</span>
                    </p>
                    <p class="text-[10px] text-emerald-600 font-semibold mt-0.5 truncate">
                        {{ summary.total_aktif ?? 0 }} Aktif • {{ summary.total_nonaktif ?? 0 }} Non
                    </p>
                </div>

                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">Rentang Hari</p>
                        <Calendar class="h-3.5 w-3.5 text-blue-600" />
                    </div>
                    <p class="text-base sm:text-lg font-bold text-slate-900 mt-1">
                        {{ dateColumns.length }} <span class="text-xs font-normal text-slate-500">Hari</span>
                    </p>
                    <p class="text-[10px] text-blue-600 font-medium mt-0.5 truncate">
                        {{ modeSkala === 'bulanan' ? 'Bulanan (28 Hari)' : (modeSkala === 'periodik' ? 'Periodik (14 Hari)' : 'Custom Rentang') }}
                    </p>
                </div>

                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">Kehadiran</p>
                        <BadgePercent class="h-3.5 w-3.5 text-teal-600" />
                    </div>
                    <p class="text-base sm:text-lg font-bold text-teal-700 mt-1">
                        {{ kpiStats.persentaseKehadiran }}%
                    </p>
                    <div class="w-full bg-slate-100 rounded-full h-1.5 mt-1.5 overflow-hidden">
                        <div class="bg-teal-500 h-1.5 rounded-full" :style="{ width: `${Math.min(100, kpiStats.persentaseKehadiran)}%` }"></div>
                    </div>
                </div>

                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">Presensi Hadir</p>
                        <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600" />
                    </div>
                    <p class="text-base sm:text-lg font-bold text-emerald-700 mt-1">
                        {{ formatRibuan(kpiStats.totalMandays) }} <span class="text-xs font-normal text-slate-500">mandays</span>
                    </p>
                    <p class="text-[10px] text-slate-500 mt-0.5 truncate">
                        H:{{ kpiStats.totalHadirPenuh }} • ½:{{ kpiStats.totalSetengahHari }}
                    </p>
                </div>

                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">Izin/Sakit/TK/Libur</p>
                        <AlertCircle class="h-3.5 w-3.5 text-amber-600" />
                    </div>
                    <p class="text-base sm:text-lg font-bold text-amber-700 mt-1">
                        {{ kpiStats.totalIzin + kpiStats.totalSakit + kpiStats.totalTK + kpiStats.totalLibur }} <span class="text-xs font-normal text-slate-500">hari</span>
                    </p>
                    <p class="text-[10px] text-slate-500 mt-0.5 truncate">
                        I:{{ kpiStats.totalIzin }} • S:{{ kpiStats.totalSakit }} • TK:{{ kpiStats.totalTK }} • L:{{ kpiStats.totalLibur }}
                    </p>
                </div>

                <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider">Total Hak Honor</p>
                        <DollarSign class="h-3.5 w-3.5 text-emerald-600" />
                    </div>
                    <p class="text-sm sm:text-base font-bold text-emerald-800 mt-1 truncate" :title="formatRupiah(kpiStats.totalHonorTerhitung)">
                        {{ formatRupiah(kpiStats.totalHonorTerhitung) }}
                    </p>
                    <p class="text-[10px] text-emerald-600 font-semibold mt-0.5 truncate">
                        Sesuai catatan riil
                    </p>
                </div>
            </div>

            <!-- ─── Segmented Tab Switcher: Matriks Kalender vs Log Rincian Harian ──── -->
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <div class="inline-flex p-1 rounded-xl bg-slate-200/80 border border-slate-300/80 text-xs font-semibold shadow-inner">
                    <button
                        type="button"
                        @click="activeViewTab = 'matriks'"
                        :class="[
                            'flex items-center gap-2 px-3.5 py-1.5 rounded-lg transition-all cursor-pointer',
                            activeViewTab === 'matriks'
                                ? 'bg-white text-emerald-800 font-bold shadow-xs ring-1 ring-slate-200'
                                : 'text-slate-600 hover:text-slate-900',
                        ]"
                    >
                        <CalendarCheck class="h-4 w-4 text-emerald-600" />
                        <span>Matriks Presensi (Kalender)</span>
                    </button>
                    <button
                        type="button"
                        @click="activeViewTab = 'harian'"
                        :class="[
                            'flex items-center gap-2 px-3.5 py-1.5 rounded-lg transition-all cursor-pointer',
                            activeViewTab === 'harian'
                                ? 'bg-white text-emerald-800 font-bold shadow-xs ring-1 ring-slate-200'
                                : 'text-slate-600 hover:text-slate-900',
                        ]"
                    >
                        <Clock class="h-4 w-4 text-emerald-600" />
                        <span>Log Rincian Harian (Tabel Lengkap)</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[9px] bg-emerald-100 text-emerald-800 font-mono">
                            {{ filteredDailyLogs.length }} Baris
                        </span>
                    </button>
                </div>

                <div v-if="activeViewTab === 'harian'" class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-slate-600">Filter Tanggal:</span>
                    <select
                        v-model="selectedLogDateFilter"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold bg-white focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 shadow-2xs"
                    >
                        <option value="all">Semua Tanggal ({{ dateColumns.length }} Hari)</option>
                        <option v-for="dt in dateColumns" :key="dt.dateStr" :value="dt.dateStr">
                            {{ formatTanggalIndo(dt.dateStr) }} ({{ dt.dayName }}){{ dt.dateStr === todayStr ? ' - Hari Ini' : '' }}
                        </option>
                    </select>
                </div>
            </div>

            <!-- ─── TABEL MATRIKS PENCATATAN PRESENSI ──────────────────────── -->
            <div v-if="activeViewTab === 'matriks'" class="rounded-xl bg-white border border-slate-200 shadow-2xs overflow-hidden">
                <!-- Toolbar Tabel & Keterangan Status Presensi -->
                <div class="px-3.5 sm:px-4 py-2.5 sm:py-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 bg-slate-50/60">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">
                            Matriks Presensi ({{ filteredPetugas.length }} Personil)
                        </span>
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-emerald-100 text-emerald-800">
                            {{ dateColumns.length }} Kolom Tanggal
                        </span>
                        <button
                            type="button"
                            @click="toggleAllExpand"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                            :title="expandedPetugasIds.size === props.petugas.length ? 'Tutup semua rincian harian' : 'Buka rincian harian seluruh personil'"
                        >
                            <ChevronDown
                                class="h-3.5 w-3.5 text-slate-500 transition-transform duration-200"
                                :class="{ 'rotate-180 text-emerald-600': expandedPetugasIds.size > 0 }"
                            />
                            <span>{{ expandedPetugasIds.size === props.petugas.length ? 'Tutup Semua Rincian' : 'Buka Semua Rincian Harian' }}</span>
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 sm:gap-2.5 text-[11px] text-slate-600 font-medium">
                        <span class="text-slate-400 hidden xs:inline">Pilihan:</span>
                        <span class="inline-flex items-center gap-1 font-semibold text-slate-500" title="Belum Ada Catatan Presensi (Default)"><span class="w-2.5 h-2.5 rounded-sm border border-dashed border-slate-400 bg-slate-100 flex items-center justify-center text-[8px] text-slate-400">·</span>Kosong</span>
                        <span class="inline-flex items-center gap-1 font-bold text-emerald-700" title="Hadir Penuh (Gaji 100%)"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>H (Hadir)</span>
                        <span class="inline-flex items-center gap-1 font-bold text-teal-700" title="Hadir Setengah Hari (Gaji 50%)"><span class="w-2 h-2 rounded-full bg-teal-500"></span>½ (Setengah)</span>
                        <span class="inline-flex items-center gap-1 font-bold text-slate-700" title="Libur Operasional"><span class="w-2 h-2 rounded-full bg-slate-500"></span>L (Libur)</span>
                        <span class="inline-flex items-center gap-1 font-bold text-amber-700" title="Izin"><span class="w-2 h-2 rounded-full bg-amber-500"></span>I (Izin)</span>
                        <span class="inline-flex items-center gap-1 font-bold text-blue-700" title="Sakit"><span class="w-2 h-2 rounded-full bg-blue-500"></span>S (Sakit)</span>
                        <span class="inline-flex items-center gap-1 font-bold text-rose-700" title="Tanpa Keterangan"><span class="w-2 h-2 rounded-full bg-rose-500"></span>TK (Tanpa Ket)</span>
                    </div>
                </div>

                <!-- Mobile Swipe Hint -->
                <div class="sm:hidden px-3.5 py-1.5 bg-emerald-50/70 border-b border-emerald-100 flex items-center justify-between text-[11px] text-emerald-800 font-medium">
                    <span>👉 Geser tabel ke kanan untuk melihat kalender tanggal & hak honor</span>
                </div>

                <!-- Kontainer Tabel dengan Horizontal Scroll Presisi -->
                <div class="overflow-x-auto relative">
                    <table class="w-full text-left text-xs border-collapse min-w-[1100px]">
                        <!-- Table Head: Baris 1 Visualisasi Rentang Terpilih -->
                        <thead class="sticky top-0 z-20">
                            <!-- Strip Indikator Rentang Tanggal Terpilih Menyatu di Header -->
                            <tr class="border-b border-emerald-700/60 text-white">
                                <th colspan="3" class="py-1 px-3 bg-slate-800 text-slate-200 text-[10px] font-bold uppercase tracking-wider sticky left-0 z-30 border-r border-slate-700">
                                    Informasi Personil
                                </th>
                                <th
                                    :colspan="dateColumns.length"
                                    class="py-1 px-2 text-center bg-gradient-to-r from-emerald-700 via-teal-700 to-emerald-800 text-[11px] font-black tracking-wider uppercase border-r border-emerald-600 shadow-inner"
                                >
                                    Rentang Kalender Terpilih: {{ formatTanggalIndo(tanggalMulai) }} – {{ formatTanggalIndo(tanggalSelesai) }} ({{ dateColumns.length }} Hari Kerja)
                                </th>
                                <th colspan="10" class="py-1 px-2 text-center bg-slate-800 text-slate-200 text-[10px] font-bold uppercase tracking-wider">
                                    Rekapitulasi Akumulasi & Hak Honor
                                </th>
                            </tr>

                            <!-- Baris 2: Kolom Header Utama -->
                            <tr class="bg-slate-100 text-slate-700 border-b border-slate-200">
                                <!-- Kolom Tetap Kiri: No, Personil & Divisi, Tarif -->
                                <th class="py-2.5 px-2.5 w-9 text-center sticky left-0 bg-slate-100 z-30 border-r border-slate-200 font-bold">
                                    No
                                </th>
                                <th class="py-2.5 px-3 min-w-[170px] sm:min-w-[210px] sticky left-9 bg-slate-100 z-30 border-r border-slate-200 font-bold">
                                    Personil & Divisi
                                </th>
                                <th class="py-2.5 px-3 text-right min-w-[100px] border-r border-slate-200 font-bold">
                                    Tarif Harian
                                </th>

                                <!-- Kolom Matriks Tanggal (Warna Rentang Menyatu & Highlight Hari Ini) -->
                                <th
                                    v-for="dt in dateColumns"
                                    :key="dt.dateStr"
                                    :class="[
                                        'py-2 px-1 text-center min-w-[38px] max-w-[42px] border-r select-none group transition-colors',
                                        dt.dateStr === todayStr
                                            ? 'bg-emerald-600 text-white border-emerald-700 shadow-xs'
                                            : (dt.isWeekend ? 'bg-amber-50/70 border-amber-200/60 text-slate-700' : 'bg-emerald-50/50 border-emerald-200/50 text-slate-700'),
                                    ]"
                                    :title="`${dt.dayName}, ${dt.dateStr}${dt.dateStr === todayStr ? ' (HARI INI)' : ''} (Klik tanggal untuk ganti status: H ➜ ½ ➜ L ➜ I ➜ S ➜ TK ➜ Kosong)`"
                                >
                                    <div class="flex flex-col items-center">
                                        <span
                                            :class="[
                                                'text-[9px] font-bold uppercase tracking-tight',
                                                dt.dateStr === todayStr
                                                    ? 'text-emerald-100 font-black'
                                                    : (dt.isSunday ? 'text-rose-600' : 'text-slate-500'),
                                            ]"
                                        >
                                            {{ dt.dayName }}
                                        </span>
                                        <button
                                            type="button"
                                            @click="toggleKolomStatus(dt.dateStr)"
                                            :class="[
                                                'mt-0.5 px-1 py-0.5 rounded text-[11px] font-black transition-all cursor-pointer hover:scale-105 active:scale-95',
                                                dt.dateStr === todayStr
                                                    ? 'bg-white text-emerald-800 hover:bg-emerald-100 ring-2 ring-emerald-300'
                                                    : 'hover:bg-emerald-200/70 hover:text-emerald-900',
                                            ]"
                                            :title="`Klik tanggal ${dt.dayNum} untuk ganti status seluruh personil: H ➜ ½ ➜ L ➜ I ➜ S ➜ TK ➜ Kosong`"
                                        >
                                            {{ dt.dayNum }}
                                        </button>
                                        <span v-if="dt.dateStr === todayStr" class="text-[7.5px] font-extrabold uppercase tracking-tighter text-emerald-200 leading-none mt-0.5">
                                            Hari Ini
                                        </span>
                                    </div>
                                </th>

                                <!-- Kolom Rekap Kanan -->
                                <th class="py-2.5 px-2 text-center w-8 sm:w-9 bg-emerald-50 text-emerald-800 font-bold border-r border-slate-200" title="Hadir Penuh (H)">
                                    H
                                </th>
                                <th class="py-2.5 px-2 text-center w-8 sm:w-9 bg-teal-50 text-teal-800 font-bold border-r border-slate-200" title="Hadir Setengah Hari (½)">
                                    ½
                                </th>
                                <th class="py-2.5 px-2 text-center w-8 sm:w-9 bg-slate-100 text-slate-700 font-bold border-r border-slate-200" title="Libur Operasional (L)">
                                    L
                                </th>
                                <th class="py-2.5 px-2 text-center w-8 sm:w-9 bg-amber-50 text-amber-800 font-bold border-r border-slate-200" title="Total Izin (I)">
                                    I
                                </th>
                                <th class="py-2.5 px-2 text-center w-8 sm:w-9 bg-blue-50 text-blue-800 font-bold border-r border-slate-200" title="Total Sakit (S)">
                                    S
                                </th>
                                <th class="py-2.5 px-2 text-center w-8 sm:w-9 bg-rose-50 text-rose-800 font-bold border-r border-slate-200" title="Tanpa Keterangan (TK)">
                                    TK
                                </th>
                                <th class="py-2.5 px-2 text-center min-w-[50px] bg-emerald-100/60 text-emerald-900 font-black border-r border-slate-200" title="Total Hari Kerja Terhitung (H + 0.5*½)">
                                    Mandays
                                </th>
                                <th class="py-2.5 px-2 text-center min-w-[55px] border-r border-slate-200 font-bold">
                                    %
                                </th>
                                <th class="py-2.5 px-3 text-right min-w-[120px] font-bold text-slate-800">
                                    Total Hak Honor
                                </th>
                                <th class="py-2.5 px-2 text-center w-10">
                                    Aksi
                                </th>
                            </tr>
                        </thead>

                        <!-- Table Body -->
                        <tbody class="divide-y divide-slate-100">
                            <template v-for="(p, idx) in filteredPetugas" :key="p.id">
                                <tr
                                    :class="[
                                        'transition-colors',
                                        isPetugasExpanded(p.id) ? 'bg-emerald-50/30' : (p.status === 'Nonaktif' ? 'bg-slate-50/70 opacity-60' : 'hover:bg-slate-50/80'),
                                    ]"
                                >
                                    <!-- No (Sticky Left) -->
                                    <td class="py-2.5 px-2 text-center font-medium text-slate-500 sticky left-0 bg-white z-10 border-r border-slate-200 text-xs">
                                        <div class="flex items-center justify-center gap-0.5">
                                            <button
                                                type="button"
                                                @click="toggleExpandPetugas(p.id)"
                                                class="p-0.5 rounded hover:bg-emerald-100 text-slate-400 hover:text-emerald-700 transition-colors cursor-pointer"
                                                :title="isPetugasExpanded(p.id) ? 'Tutup Rincian Harian' : 'Buka Rincian Log Harian Petugas'"
                                            >
                                                <ChevronDown
                                                    class="h-3.5 w-3.5 transition-transform duration-200"
                                                    :class="{ 'rotate-180 text-emerald-600': isPetugasExpanded(p.id) }"
                                                />
                                            </button>
                                            <span>{{ idx + 1 }}</span>
                                        </div>
                                    </td>

                                    <!-- Personil & Divisi (Sticky Left - Tanpa Logo Profile) -->
                                    <td class="py-2.5 px-3 sticky left-9 bg-white z-10 border-r border-slate-200">
                                        <div class="min-w-0">
                                            <div class="flex items-center justify-between gap-1">
                                                <p
                                                    class="font-bold text-slate-900 truncate leading-snug text-xs cursor-pointer hover:text-emerald-700 transition-colors"
                                                    @click="toggleExpandPetugas(p.id)"
                                                    :title="isPetugasExpanded(p.id) ? 'Klik untuk tutup rincian harian' : 'Klik untuk lihat rincian log per hari'"
                                                >
                                                    {{ p.nama }}
                                                </p>
                                                <span
                                                    v-if="isPetugasExpanded(p.id)"
                                                    class="px-1.5 py-0.2 rounded text-[8.5px] font-bold bg-emerald-100 text-emerald-800 shrink-0"
                                                >
                                                    Detail Buka
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1 mt-0.5 flex-wrap">
                                                <span
                                                    v-if="p.status === 'Nonaktif'"
                                                    class="px-1.5 py-0.5 rounded text-[9px] bg-slate-200 text-slate-600 font-semibold"
                                                >
                                                    Nonaktif
                                                </span>
                                                <span
                                                    v-for="jab in parseJabatanList(p.jabatan)"
                                                    :key="jab"
                                                    :class="['px-1.5 py-0.5 rounded text-[9px] border leading-none font-medium', getJabatanBadgeClass(jab)]"
                                                >
                                                    {{ jab }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Tarif Harian (BGN) -->
                                    <td class="py-2 px-3 text-right font-medium text-slate-800 border-r border-slate-200">
                                        <template v-if="computedPetugasStats[p.id]?.isGajiVarying">
                                            <p class="font-semibold text-slate-900 text-xs">
                                                Bervariasi
                                            </p>
                                            <p class="text-[9px] text-emerald-600 font-mono" title="Rentang tarif gaji harian">
                                                {{ formatRibuan(computedPetugasStats[p.id]?.minGaji) }} - {{ formatRibuan(computedPetugasStats[p.id]?.maxGaji) }}
                                            </p>
                                        </template>
                                        <template v-else>
                                            <p class="font-semibold text-slate-900 text-xs">
                                                {{ formatRupiah(computedPetugasStats[p.id]?.honorPerHari ?? p.gaji_harian_bgn) }}
                                            </p>
                                            <p class="text-[9px] text-slate-500">
                                                BGN / Hari
                                            </p>
                                        </template>
                                    </td>

                                    <!-- Sel Matriks Interaktif per Tanggal -->
                                    <td
                                        v-for="dt in dateColumns"
                                        :key="dt.dateStr"
                                        :class="[
                                            'py-1.5 px-0.5 text-center border-r border-slate-100/80',
                                            dt.dateStr === todayStr ? 'bg-emerald-50/40 ring-1 ring-emerald-300/40' : (dt.isWeekend ? 'bg-amber-50/20' : ''),
                                        ]"
                                    >
                                        <!-- Tombol Badge Interaktif (Aktif) atau Display Only (Nonaktif) -->
                                        <button
                                            v-if="p.status === 'Aktif'"
                                            type="button"
                                            @click="cycleStatus(p.id, dt.dateStr, true)"
                                            :class="[
                                                'w-7 h-7 rounded-md text-[11px] font-black transition-transform active:scale-90 flex items-center justify-center mx-auto cursor-pointer select-none',
                                                getStatusBadgeStyle(matrixPresensi[p.id]?.[dt.dateStr] || ''),
                                            ]"
                                            :title="`${p.nama} (${dt.dayName}, ${dt.dateStr}): ${getStatusTitle(matrixPresensi[p.id]?.[dt.dateStr] || '')}${initialPresensiDetailsMap?.[p.id]?.[dt.dateStr]?.gaji_harian_bgn !== undefined ? ' • Gaji BGN: ' + formatRupiah(initialPresensiDetailsMap[p.id][dt.dateStr].gaji_harian_bgn) : ''} (Klik untuk pilih status)`"
                                        >
                                            {{ getStatusLabel(matrixPresensi[p.id]?.[dt.dateStr] || '') }}
                                        </button>
                                        <div
                                            v-else
                                            class="w-7 h-7 rounded-md text-[11px] font-bold flex items-center justify-center mx-auto select-none opacity-50 cursor-not-allowed border border-slate-200 bg-slate-100 text-slate-400"
                                            :class="[matrixPresensi[p.id]?.[dt.dateStr] ? getStatusBadgeStyle(matrixPresensi[p.id][dt.dateStr]) : '']"
                                            :title="`${p.nama} (Petugas Berhenti / Nonaktif - Hanya Tampilan)`"
                                        >
                                            {{ matrixPresensi[p.id]?.[dt.dateStr] ? getStatusLabel(matrixPresensi[p.id][dt.dateStr]) : '·' }}
                                        </div>
                                    </td>

                                    <!-- Rekap Hadir Penuh (H) -->
                                    <td class="py-2 px-2 text-center font-bold text-emerald-800 bg-emerald-50/60 border-r border-slate-200">
                                        {{ computedPetugasStats[p.id]?.hadir ?? 0 }}
                                    </td>

                                    <!-- Rekap Hadir Setengah Hari (½) -->
                                    <td class="py-2 px-2 text-center font-bold text-teal-800 bg-teal-50/60 border-r border-slate-200">
                                        {{ computedPetugasStats[p.id]?.setengahHari ?? 0 }}
                                    </td>

                                    <!-- Rekap Libur (L) -->
                                    <td class="py-2 px-2 text-center font-bold text-slate-700 bg-slate-50 border-r border-slate-200">
                                        {{ computedPetugasStats[p.id]?.libur ?? 0 }}
                                    </td>

                                    <!-- Rekap Izin (I) -->
                                    <td class="py-2 px-2 text-center font-bold text-amber-800 bg-amber-50/60 border-r border-slate-200">
                                        {{ computedPetugasStats[p.id]?.izin ?? 0 }}
                                    </td>

                                    <!-- Rekap Sakit (S) -->
                                    <td class="py-2 px-2 text-center font-bold text-blue-800 bg-blue-50/60 border-r border-slate-200">
                                        {{ computedPetugasStats[p.id]?.sakit ?? 0 }}
                                    </td>

                                    <!-- Rekap Tanpa Keterangan (TK) -->
                                    <td class="py-2 px-2 text-center font-bold text-rose-800 bg-rose-50/60 border-r border-slate-200">
                                        {{ computedPetugasStats[p.id]?.tanpaKeterangan ?? 0 }}
                                    </td>

                                    <!-- Mandays (Hari Kerja Efektif) -->
                                    <td class="py-2 px-2 text-center font-black text-emerald-950 bg-emerald-100/50 border-r border-slate-200">
                                        {{ computedPetugasStats[p.id]?.mandays ?? 0 }}
                                    </td>

                                    <!-- % Hadir -->
                                    <td class="py-2 px-2 text-center border-r border-slate-200">
                                        <span
                                            :class="[
                                                'px-1.5 py-0.5 rounded text-[10px] font-bold',
                                                (computedPetugasStats[p.id]?.rate ?? 0) >= 90
                                                    ? 'bg-emerald-100 text-emerald-800'
                                                    : (computedPetugasStats[p.id]?.rate ?? 0) >= 70
                                                    ? 'bg-amber-100 text-amber-800'
                                                    : 'bg-rose-100 text-rose-800',
                                            ]"
                                        >
                                            {{ computedPetugasStats[p.id]?.rate ?? 0 }}%
                                        </span>
                                    </td>

                                    <!-- Total Hak Honor -->
                                    <td class="py-2 px-3 text-right font-bold text-emerald-900 border-r border-slate-200">
                                        {{ formatRupiah(computedPetugasStats[p.id]?.totalHonor ?? 0) }}
                                    </td>

                                    <!-- Aksi Detail Modal -->
                                    <td class="py-2 px-2 text-center">
                                        <div class="flex items-center justify-center gap-1">
                                            <button
                                                type="button"
                                                @click="toggleExpandPetugas(p.id)"
                                                class="p-1 rounded-md text-slate-500 hover:text-emerald-700 hover:bg-emerald-50 transition-colors cursor-pointer"
                                                :title="isPetugasExpanded(p.id) ? 'Tutup Rincian Harian' : 'Buka Rincian Log Harian'"
                                            >
                                                <ChevronDown class="h-3.5 w-3.5 transition-transform" :class="{ 'rotate-180 text-emerald-600': isPetugasExpanded(p.id) }" />
                                            </button>
                                            <button
                                                type="button"
                                                @click="openDetailModal(p)"
                                                class="p-1 rounded-md text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer"
                                                title="Rincian Slip Honor Presensi Petugas"
                                            >
                                                <Eye class="h-4 w-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <!-- Baris Accordion Rincian Harian Petugas (Muncul saat diklik) -->
                                <tr
                                    v-if="isPetugasExpanded(p.id)"
                                    class="bg-gradient-to-r from-emerald-50/40 via-teal-50/20 to-slate-50 border-b-2 border-emerald-300"
                                >
                                    <td :colspan="10 + dateColumns.length" class="p-3 sm:p-4">
                                        <div class="bg-white rounded-xl border border-emerald-200 shadow-xs overflow-hidden">
                                            <!-- Header Box Accordion -->
                                            <div class="px-4 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-700 text-white flex flex-wrap items-center justify-between gap-2">
                                                <div class="flex items-center gap-2">
                                                    <CalendarCheck class="h-4 w-4 text-emerald-200 shrink-0" />
                                                    <span class="font-bold text-xs">
                                                        Rincian Log Presensi & Hak Honor Harian: {{ p.nama }}
                                                    </span>
                                                    <span class="text-[10px] text-emerald-100 hidden sm:inline">
                                                        ({{ dateColumns.length }} Hari Kerja)
                                                    </span>
                                                </div>
                                                <div class="flex items-center gap-2.5 text-xs flex-wrap">
                                                    <span class="text-[10px] bg-white/20 px-2 py-0.5 rounded text-white font-mono">
                                                        NIK: {{ p.nik }}
                                                    </span>
                                                    <span class="text-[10px] bg-emerald-500/40 px-2 py-0.5 rounded text-white font-semibold">
                                                        Mandays: {{ computedPetugasStats[p.id]?.mandays ?? 0 }} hari
                                                    </span>
                                                    <span class="text-[11px] bg-white text-emerald-950 font-bold px-2 py-0.5 rounded shadow-2xs">
                                                        Total Hak: {{ formatRupiah(computedPetugasStats[p.id]?.totalHonor ?? 0) }}
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- Tabel Rincian Per Hari -->
                                            <div class="overflow-x-auto max-h-72 overflow-y-auto">
                                                <table class="w-full text-xs text-left">
                                                    <thead class="bg-slate-100/90 text-slate-700 font-bold text-[11px] sticky top-0 z-10 border-b border-slate-200">
                                                        <tr>
                                                            <th class="py-2 px-3 w-10 text-center">No</th>
                                                            <th class="py-2 px-3">Tanggal & Hari</th>
                                                            <th class="py-2 px-3 text-center">Status Presensi</th>
                                                            <th class="py-2 px-3">Jabatan (Snapshot)</th>
                                                            <th class="py-2 px-3 text-right">Gaji Harian BGN</th>
                                                            <th class="py-2 px-3 text-right">Bonus Mitra</th>
                                                            <th class="py-2 px-3 text-right font-bold text-emerald-800">Hak Diterima</th>
                                                            <th class="py-2 px-3 text-center">Status Pegawai</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-100 text-[11px]">
                                                        <tr
                                                            v-for="(dt, dIdx) in dateColumns"
                                                            :key="dt.dateStr"
                                                            :class="[
                                                                'hover:bg-slate-50/80 transition-colors',
                                                                dt.dateStr === todayStr ? 'bg-emerald-50/40 font-semibold' : '',
                                                            ]"
                                                        >
                                                            <td class="py-2 px-3 text-center text-slate-400">{{ dIdx + 1 }}</td>
                                                            <td class="py-2 px-3 font-medium">
                                                                <span class="font-bold text-slate-800">{{ formatTanggalIndo(dt.dateStr) }}</span>
                                                                <span class="text-slate-500 ml-1.5">({{ dt.dayName }})</span>
                                                                <span v-if="dt.dateStr === todayStr" class="ml-1.5 px-1.5 py-0.2 rounded text-[9px] bg-emerald-100 text-emerald-800 font-bold">Hari Ini</span>
                                                            </td>
                                                            <td class="py-2 px-3 text-center">
                                                                <span
                                                                    :class="[
                                                                        'px-2 py-0.5 rounded text-[10px] font-bold inline-flex items-center gap-1',
                                                                        getStatusBadgeStyle(matrixPresensi[p.id]?.[dt.dateStr] || ''),
                                                                    ]"
                                                                >
                                                                    {{ getStatusTitle(matrixPresensi[p.id]?.[dt.dateStr] || '') }}
                                                                </span>
                                                            </td>
                                                            <td class="py-2 px-3 text-slate-700">
                                                                <span class="px-1.5 py-0.5 rounded text-[10px] border font-medium" :class="getJabatanBadgeClass(getDailyJabatan(p, dt.dateStr))">
                                                                    {{ getDailyJabatan(p, dt.dateStr) }}
                                                                </span>
                                                            </td>
                                                            <td class="py-2 px-3 text-right">
                                                                <button
                                                                    type="button"
                                                                    @click.stop="openEditGajiHarianModal(p, dt.dateStr)"
                                                                    class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-slate-800 font-mono text-xs font-semibold hover:bg-emerald-50 hover:text-emerald-700 border border-slate-200/60 hover:border-emerald-300 transition-all cursor-pointer shadow-2xs group"
                                                                    :class="{ 'bg-emerald-50/70 border-emerald-300 text-emerald-800 font-bold': isGajiCustom(p, dt.dateStr) }"
                                                                    :title="`Klik untuk ubah nominal gaji harian (${dt.dateStr})${isGajiCustom(p, dt.dateStr) ? ' [Tarif Khusus/Kustom]' : ''}`"
                                                                >
                                                                    <span>{{ formatRupiah(getDailyGaji(p, dt.dateStr)) }}</span>
                                                                    <span
                                                                        v-if="isGajiCustom(p, dt.dateStr)"
                                                                        class="px-1 py-0.2 rounded text-[8px] font-bold uppercase tracking-wider bg-emerald-600 text-white"
                                                                    >
                                                                        Kustom
                                                                    </span>
                                                                    <Edit3 class="w-3 h-3 text-slate-400 group-hover:text-emerald-600 transition-colors" />
                                                                </button>
                                                            </td>
                                                            <td class="py-2 px-3 text-right font-mono text-slate-500">
                                                                {{ formatRupiah(getDailyBonus(p, dt.dateStr)) }}
                                                            </td>
                                                            <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700">
                                                                {{ formatRupiah(getDailyHonor(p, dt.dateStr)) }}
                                                            </td>
                                                            <td class="py-2 px-3 text-center">
                                                                <span
                                                                    :class="[
                                                                        'px-1.5 py-0.5 rounded text-[9px] font-semibold',
                                                                        (getDailySnapshot(p.id, dt.dateStr)?.status_petugas || p.status) === 'Aktif'
                                                                            ? 'bg-emerald-100 text-emerald-800'
                                                                            : 'bg-slate-200 text-slate-600'
                                                                    ]"
                                                                >
                                                                    {{ getDailySnapshot(p.id, dt.dateStr)?.status_petugas || p.status }}
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>

                            <tr v-if="filteredPetugas.length === 0">
                                <td :colspan="10 + dateColumns.length" class="py-10 text-center text-slate-500">
                                    <Users class="h-8 w-8 mx-auto text-slate-300 mb-2" />
                                    <p class="text-xs font-semibold">Tidak ada data petugas yang cocok dengan filter.</p>
                                </td>
                            </tr>
                        </tbody>

                        <!-- Table Footer: Total Row -->
                        <tfoot class="bg-slate-100/90 text-slate-800 border-t-2 border-slate-300 font-bold sticky bottom-0 z-20">
                            <tr>
                                <td colspan="3" class="py-3 px-3 text-right uppercase tracking-wider text-xs border-r border-slate-300">
                                    Total Mandays Hadir:
                                </td>
                                <!-- Total Hadir per Tanggal -->
                                <td
                                    v-for="dt in dateColumns"
                                    :key="'tot-' + dt.dateStr"
                                    :class="[
                                        'py-2.5 px-0.5 text-center text-[11px] font-black border-r border-slate-200',
                                        dt.dateStr === todayStr ? 'bg-emerald-100 text-emerald-900' : 'text-emerald-800',
                                    ]"
                                    :title="`Total Hadir di tanggal ${dt.dateStr}: ${hadirPerTanggal[dt.dateStr]} orang`"
                                >
                                    {{ hadirPerTanggal[dt.dateStr] }}
                                </td>
                                <!-- Grand Totals Kanan -->
                                <td class="py-3 px-2 text-center text-emerald-800 bg-emerald-100/70 border-r border-slate-300 text-xs">
                                    {{ kpiStats.totalHadirPenuh }}
                                </td>
                                <td class="py-3 px-2 text-center text-teal-800 bg-teal-100/70 border-r border-slate-300 text-xs">
                                    {{ kpiStats.totalSetengahHari }}
                                </td>
                                <td class="py-3 px-2 text-center text-slate-700 bg-slate-200/70 border-r border-slate-300 text-xs">
                                    {{ kpiStats.totalLibur }}
                                </td>
                                <td class="py-3 px-2 text-center text-amber-800 bg-amber-100/70 border-r border-slate-300 text-xs">
                                    {{ kpiStats.totalIzin }}
                                </td>
                                <td class="py-3 px-2 text-center text-blue-800 bg-blue-100/70 border-r border-slate-300 text-xs">
                                    {{ kpiStats.totalSakit }}
                                </td>
                                <td class="py-3 px-2 text-center text-rose-800 bg-rose-100/70 border-r border-slate-300 text-xs">
                                    {{ kpiStats.totalTK }}
                                </td>
                                <td class="py-3 px-2 text-center text-emerald-950 bg-emerald-200/70 border-r border-slate-300 text-xs font-black">
                                    {{ kpiStats.totalMandays }}
                                </td>
                                <td class="py-3 px-2 text-center text-xs border-r border-slate-300">
                                    {{ kpiStats.persentaseKehadiran }}%
                                </td>
                                <td class="py-3 px-3 text-right text-emerald-900 text-xs font-black">
                                    {{ formatRupiah(kpiStats.totalHonorTerhitung) }}
                                </td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Footer Summary Bar -->
                <div class="px-4 py-3 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
                    <div class="text-slate-600">
                        Menampilkan <span class="font-bold text-slate-900">{{ filteredPetugas.length }}</span> personil • Rentang <span class="font-bold text-slate-900">{{ dateColumns.length }}</span> Hari Kerja
                    </div>
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            @click="handleSimpanPresensi"
                            :disabled="isSaving"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold transition-colors cursor-pointer shadow-xs disabled:opacity-50"
                        >
                            <Save class="h-3.5 w-3.5" />
                            <span>{{ isSaving ? 'Menyimpan...' : 'Simpan Presensi' }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ─── TABEL LOG RINCIAN HARIAN (TABEL LENGKAP PER HARI) ───────── -->
            <div v-if="activeViewTab === 'harian'" class="rounded-xl bg-white border border-slate-200 shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/70 flex flex-wrap items-center justify-between gap-2.5">
                    <div>
                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-2">
                            <Clock class="h-4 w-4 text-emerald-600" />
                            <span>Log Rincian Harian Presensi & Hak Honor Petugas</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Menampilkan data riil kehadiran dan snapshot honorarium masing-masing personil per hari
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-100 text-emerald-800">
                            {{ filteredDailyLogs.length }} Catatan Log
                        </span>
                        <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200 flex items-center gap-1">
                            <Eye class="h-3.5 w-3.5 text-slate-500" />
                            <span>Hanya Lihat (Read-Only)</span>
                        </span>
                    </div>
                </div>

                <!-- Mobile Swipe Hint -->
                <div class="sm:hidden px-3.5 py-1.5 bg-emerald-50/70 border-b border-emerald-100 flex items-center justify-between text-[11px] text-emerald-800 font-medium">
                    <span>👉 Geser tabel ke kanan untuk melihat rincian snapshot presensi</span>
                </div>

                <div class="overflow-x-auto max-h-[600px] overflow-y-auto">
                    <table class="w-full text-xs text-left border-collapse min-w-[850px]">
                        <thead class="bg-slate-100/95 text-slate-700 font-bold sticky top-0 z-20 border-b border-slate-200 text-[11px]">
                            <tr>
                                <th class="py-2.5 px-3 w-12 text-center">No</th>
                                <th class="py-2.5 px-3 min-w-[130px]">Tanggal & Hari</th>
                                <th class="py-2.5 px-3 min-w-[170px]">Nama Petugas & NIK</th>
                                <th class="py-2.5 px-3 min-w-[140px]">Jabatan (Snapshot)</th>
                                <th class="py-2.5 px-3 text-center min-w-[130px]">Status Presensi</th>
                                <th class="py-2.5 px-3 text-right min-w-[110px]">Gaji Harian BGN</th>
                                <th class="py-2.5 px-3 text-right min-w-[100px]">Bonus Mitra</th>
                                <th class="py-2.5 px-3 text-right min-w-[120px] font-bold text-emerald-800">Hak Diterima</th>
                                <th class="py-2.5 px-3 text-center min-w-[100px]">Status Pegawai</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="(log, idx) in filteredDailyLogs"
                                :key="`${log.petugasId}-${log.dateStr}`"
                                :class="[
                                    'hover:bg-slate-50/80 transition-colors',
                                    log.dateStr === todayStr ? 'bg-emerald-50/30 font-semibold' : '',
                                ]"
                            >
                                <td class="py-2 px-3 text-center text-slate-400">{{ idx + 1 }}</td>
                                <td class="py-2 px-3 font-medium">
                                    <span class="font-bold text-slate-800">{{ formatTanggalIndo(log.dateStr) }}</span>
                                    <span class="text-slate-500 ml-1.5">({{ log.dayName }})</span>
                                    <span v-if="log.dateStr === todayStr" class="ml-1.5 px-1.5 py-0.2 rounded text-[9px] bg-emerald-100 text-emerald-800 font-bold">Hari Ini</span>
                                </td>
                                <td class="py-2 px-3">
                                    <p class="font-bold text-slate-900 leading-snug">{{ log.nama }}</p>
                                    <p class="text-[10px] text-slate-500 font-mono mt-0.5">NIK: {{ log.nik }}</p>
                                </td>
                                <td class="py-2 px-3 text-slate-700">
                                    <span class="px-2 py-0.5 rounded text-[10px] border font-medium" :class="getJabatanBadgeClass(log.jabatan)">
                                        {{ log.jabatan }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span
                                        :class="[
                                            'px-2.5 py-1 rounded-md text-[10px] font-bold inline-flex items-center gap-1 shadow-2xs select-none',
                                            getStatusBadgeStyle(log.status),
                                        ]"
                                    >
                                        {{ getStatusTitle(log.status) }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-right font-mono text-slate-800">
                                    <button
                                        type="button"
                                        @click.stop="openEditGajiHarianModal(log.petugasRaw, log.dateStr)"
                                        class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-slate-800 font-mono text-xs font-semibold hover:bg-emerald-50 hover:text-emerald-700 border border-slate-200/60 hover:border-emerald-300 transition-all cursor-pointer shadow-2xs group"
                                        :class="{ 'bg-emerald-50/70 border-emerald-300 text-emerald-800 font-bold': isGajiCustom(log.petugasRaw, log.dateStr) }"
                                        :title="`Klik untuk ubah nominal gaji harian (${log.dateStr})`"
                                    >
                                        <span>{{ formatRupiah(log.gajiHarian) }}</span>
                                        <span
                                            v-if="isGajiCustom(log.petugasRaw, log.dateStr)"
                                            class="px-1 py-0.2 rounded text-[8px] font-bold uppercase tracking-wider bg-emerald-600 text-white"
                                        >
                                            Kustom
                                        </span>
                                        <Edit3 class="w-3 h-3 text-slate-400 group-hover:text-emerald-600 transition-colors" />
                                    </button>
                                </td>
                                <td class="py-2 px-3 text-right font-mono text-slate-500">
                                    {{ formatRupiah(log.bonusHarian) }}
                                </td>
                                <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700">
                                    {{ formatRupiah(log.hakDiterima) }}
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span
                                        :class="[
                                            'px-1.5 py-0.5 rounded text-[9px] font-semibold',
                                            log.statusPetugas === 'Aktif'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-slate-200 text-slate-600'
                                        ]"
                                    >
                                        {{ log.statusPetugas }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="filteredDailyLogs.length === 0">
                                <td colspan="9" class="py-12 text-center text-slate-400">
                                    <Clock class="h-8 w-8 mx-auto mb-2 text-slate-300" />
                                    <p class="font-medium">Tidak ada log presensi yang cocok dengan filter tanggal ini.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ─── MODAL DOWNLOAD EXCEL (Bulanan / Periodik & Rentang Tanggal) ─── -->
            <Teleport to="body">
                <div
                    v-if="isExportModalOpen"
                    class="fixed inset-0 z-[99999] min-h-screen w-screen overflow-y-auto bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <div class="relative w-full max-w-xl rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden my-auto animate-in fade-in zoom-in-95 duration-200">
                        <!-- Modal Header -->
                        <div class="px-5 py-4 bg-gradient-to-r from-emerald-600 via-teal-600 to-teal-700 text-white flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <div class="p-2 rounded-xl bg-white/10 backdrop-blur-xs">
                                    <FileSpreadsheet class="h-5 w-5 text-emerald-200" />
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold leading-tight">
                                        {{ exportDocType === 'ttd_harian' ? 'Download Buku Tanda Terima Honor Harian' : 'Download Rekapitulasi Presensi & Gaji' }}
                                    </h3>
                                    <p class="text-[11px] text-emerald-100">
                                        {{ exportDocType === 'ttd_harian' ? 'File Excel khusus tanda terima per hari (1 sheet per tanggal DD-MM-YYYY)' : 'Format matriks horizontal periode & ringkasan per divisi' }}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeExportModal"
                                class="p-1 rounded-lg text-emerald-100 hover:text-white hover:bg-white/10 transition-colors cursor-pointer"
                            >
                                <X class="h-4 w-4" />
                            </button>
                        </div>

                        <div class="p-5 space-y-4 max-h-[80vh] overflow-y-auto">
                            <!-- Pilihan Jenis Dokumen Excel -->
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold text-slate-700 uppercase tracking-wider">
                                    Pilih Jenis Dokumen Excel
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <label
                                        :class="[
                                            'flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-all',
                                            exportDocType === 'ttd_harian'
                                                ? 'border-teal-500 bg-teal-50/80 ring-2 ring-teal-500/20'
                                                : 'border-slate-200 hover:bg-slate-50',
                                        ]"
                                    >
                                        <input type="radio" value="ttd_harian" v-model="exportDocType" class="sr-only" />
                                        <div class="p-1.5 rounded-lg mt-0.5 shrink-0" :class="exportDocType === 'ttd_harian' ? 'bg-teal-600 text-white' : 'bg-slate-100 text-slate-600'">
                                            <FileSpreadsheet class="h-4 w-4" />
                                        </div>
                                        <div>
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-xs font-bold text-slate-900">Buku TTD Harian</span>
                                                <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-teal-200 text-teal-800">BARU</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 mt-0.5 leading-snug">
                                                1 Sheet per Tanggal (DD-MM-YYYY), kolom TTD fisik, total nominal & rekapitulasi kehadiran.
                                            </p>
                                        </div>
                                    </label>

                                    <label
                                        :class="[
                                            'flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-all',
                                            exportDocType === 'rekap_matriks'
                                                ? 'border-emerald-500 bg-emerald-50/80 ring-2 ring-emerald-500/20'
                                                : 'border-slate-200 hover:bg-slate-50',
                                        ]"
                                    >
                                        <input type="radio" value="rekap_matriks" v-model="exportDocType" class="sr-only" />
                                        <div class="p-1.5 rounded-lg mt-0.5 shrink-0" :class="exportDocType === 'rekap_matriks' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600'">
                                            <Layers class="h-4 w-4" />
                                        </div>
                                        <div>
                                            <span class="text-xs font-bold text-slate-900">Rekap Matriks Periode</span>
                                            <p class="text-[10px] text-slate-500 mt-0.5 leading-snug">
                                                Matriks horizontal tanggal 1 s.d N & ringkasan divisi (.xlsx).
                                            </p>
                                        </div>
                                    </label>

                                    <!-- Pilihan 3: Slip Gaji PDF -->
                                    <label
                                        :class="[
                                            'flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-all col-span-1 sm:col-span-2',
                                            exportDocType === 'slip_gaji_pdf'
                                                ? 'border-emerald-500 bg-emerald-50/80 ring-2 ring-emerald-500/20'
                                                : 'border-slate-200 hover:bg-slate-50',
                                        ]"
                                    >
                                        <input type="radio" value="slip_gaji_pdf" v-model="exportDocType" class="sr-only" />
                                        <div class="p-1.5 rounded-lg mt-0.5 shrink-0" :class="exportDocType === 'slip_gaji_pdf' ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600'">
                                            <FileText class="h-4 w-4" />
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-xs font-bold text-slate-900">Slip Gaji Petugas SPPG (.pdf)</span>
                                                <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-emerald-200 text-emerald-900">PDF RESMI</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 mt-0.5 leading-snug">
                                                Cetak slip gaji per personil (1 slip per lembar A4 portrait / 1 halaman per orang) memuat rincian mandays, hak honor BGN, iuran BPJS TK, dan kolom tanda tangan 3 pihak.
                                            </p>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- Info Rentang Tanggal Filter Aktif (Sesuai Filter Tabel Halaman) -->
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs">
                                <div class="flex items-center gap-2.5">
                                    <div class="p-2 rounded-lg bg-teal-100 text-teal-700 shrink-0">
                                        <Calendar class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Rentang Tanggal Dokumen (Sesuai Filter)</p>
                                        <p class="font-bold text-slate-800 text-xs mt-0.5">
                                            {{ formatTanggalIndo(tanggalMulai) }}
                                            <span v-if="tanggalMulai !== tanggalSelesai"> s.d. {{ formatTanggalIndo(tanggalSelesai) }}</span>
                                        </p>
                                    </div>
                                </div>
                                <span class="px-2.5 py-1 rounded-full bg-teal-100/70 border border-teal-200 text-teal-800 font-bold text-[11px] shrink-0">
                                    {{ dateColumns.length }} Hari Kerja
                                </span>
                            </div>

                            <!-- Info Preview Dokumen Berdasarkan exportDocType -->
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-2">
                                <div class="flex items-center justify-between text-slate-700 font-semibold border-b border-slate-200/80 pb-2">
                                    <span>Unit SPPG:</span>
                                    <span class="text-slate-900 font-bold">{{ unitSppg?.nama ?? 'SPPG Buleleng Sukasada Tegallinggah' }}</span>
                                </div>

                                <!-- Preview Khusus Slip Gaji PDF -->
                                <div v-if="exportDocType === 'slip_gaji_pdf'" class="space-y-1.5 text-slate-700">
                                    <div class="flex items-center justify-between">
                                        <span class="font-medium">Format Dokumen:</span>
                                        <span class="text-emerald-800 font-bold">PDF Resmi (1 Slip per Lembar A4 Portrait / 1 Halaman per Orang)</span>
                                    </div>
                                    <div class="p-2.5 rounded-lg bg-emerald-50/70 border border-emerald-200 text-[11px] text-emerald-950 space-y-1">
                                        <p class="font-bold flex items-center gap-1.5">
                                            <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                            <span>Rincian Setiap Lembar Slip:</span>
                                        </p>
                                        <ul class="list-disc list-inside space-y-0.5 pl-1 text-slate-700">
                                            <li>Kop resmi SPPG (Logo BGN & Logo Yayasan Pesantren Miftahul Ulum)</li>
                                            <li>Identitas personil (Nama, NIK, Jabatan, Bank/Rekening, Jam Kerja)</li>
                                            <li>Rekapitulasi kehadiran (Hadir H, ½ Hari, Libur, Izin, Sakit, TK & Total Mandays)</li>
                                            <li>Perhitungan honor mandays (Mandays x Gaji Pokok Harian BGN)</li>
                                            <li>Iuran BPJS Ketenagakerjaan (JKK & JKM) & Total Diterima + Terbilang</li>
                                            <li>Tanda tangan 3 pihak: Penerima, Pengawas Keuangan, dan Kepala SPPG</li>
                                        </ul>
                                    </div>
                                </div>

                                <!-- Preview Khusus Buku TTD Harian -->
                                <div v-else-if="exportDocType === 'ttd_harian'" class="space-y-1.5 text-slate-700">
                                    <div class="flex items-center justify-between">
                                        <span class="font-medium">Struktur Lembar Excel:</span>
                                        <span class="text-teal-800 font-bold">1 Sheet per Tanggal (DD-MM-YYYY)</span>
                                    </div>
                                    <div class="p-2.5 rounded-lg bg-teal-50/70 border border-teal-200 text-[11px] text-teal-900 space-y-1">
                                        <p class="font-bold flex items-center gap-1.5">
                                            <CheckCircle2 class="h-3.5 w-3.5 text-teal-600 shrink-0" />
                                            <span>Format Setiap Sheet (Nama Sheet: DD-MM-YYYY):</span>
                                        </p>
                                        <ul class="list-disc list-inside space-y-0.5 pl-1 text-slate-700">
                                            <li>Tabel personil + kolom tanda tangan fisik zig-zag (tinggi 28pt)</li>
                                            <li>Total nominal harian (Gaji Pokok BGN, Iuran BPJS TK, Total Diterima)</li>
                                            <li>Rekapitulasi kehadiran (jumlah Hadir, Hadir ½ Hari, Izin, Sakit, Alpa, Libur)</li>
                                            <li>Pengesahan tanda tangan: Kepala SPPG & Pengawas Keuangan / Gizi</li>
                                        </ul>
                                    </div>
                                </div>

                                <!-- Preview Khusus Rekap Matriks Periode -->
                                <div v-else class="space-y-1.5 text-slate-700">
                                    <div class="flex items-center justify-between">
                                        <span>Sheet 1:</span>
                                        <span class="text-emerald-700 font-bold">Rekap Presensi & Gaji (Matriks & TTD Pengesahan)</span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span>Sheet 2:</span>
                                        <span class="text-slate-800 font-bold">Ringkasan per Divisi (Executive Summary)</span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span>Sheet 3:</span>
                                        <span class="text-emerald-800 font-bold">Rincian Detail Harian (Log Presensi Lengkap)</span>
                                    </div>
                                    <div class="pt-1 text-[11px] text-emerald-800 font-medium flex items-center gap-1.5">
                                        <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                        <span>Dilengkapi lembar pengesahan Kepala SPPG & Pengawas Keuangan/Gizi.</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Modal Actions -->
                        <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2.5">
                            <button
                                type="button"
                                @click="closeExportModal"
                                class="px-4 py-2 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="handleExecuteExport"
                                :disabled="isExporting"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <component :is="exportDocType === 'slip_gaji_pdf' ? FileText : FileSpreadsheet" class="h-4 w-4" />
                                <span>
                                    {{ isExporting ? 'Mengekspor File...' : (exportDocType === 'slip_gaji_pdf' ? 'Download Slip Gaji (.pdf)' : (exportDocType === 'ttd_harian' ? 'Download Buku TTD Harian (.xlsx)' : 'Download Rekap Presensi (.xlsx)')) }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>

            <!-- ─── MODAL DETAIL SLIP PRESENSI PETUGAS ─────────────────────── -->
            <Teleport to="body">
                <div
                    v-if="isDetailModalOpen && detailPetugas"
                    class="fixed inset-0 z-[99999] min-h-screen w-screen overflow-y-auto bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4"
                    style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
                >
                    <div class="relative w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden my-auto animate-in fade-in zoom-in-95 duration-200">
                        <div class="px-5 py-4 bg-gradient-to-r from-emerald-600 to-teal-700 text-white flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <CalendarCheck class="h-5 w-5 text-emerald-200" />
                                <div>
                                    <h3 class="text-sm font-bold">Rincian Presensi & Hak Honorarium</h3>
                                    <p class="text-[11px] text-emerald-100">Slip perhitungan per personil kerja operasional</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeDetailModal"
                                class="p-1 rounded-lg text-emerald-100 hover:text-white hover:bg-white/10 transition-colors cursor-pointer"
                            >
                                <X class="h-4 w-4" />
                            </button>
                        </div>

                        <div class="p-5 space-y-4 max-h-[80vh] overflow-y-auto">
                            <!-- Info Petugas -->
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <h4 class="font-bold text-slate-900 text-base leading-tight">{{ detailPetugas.nama }}</h4>
                                <p class="text-xs text-slate-500 font-mono mt-0.5">NIK: {{ detailPetugas.nik }}</p>
                                <div class="flex items-center gap-1.5 mt-2 flex-wrap">
                                    <span
                                        v-for="jab in parseJabatanList(detailPetugas.jabatan)"
                                        :key="jab"
                                        :class="['px-2 py-0.5 rounded text-[10px] font-semibold border', getJabatanBadgeClass(jab)]"
                                    >
                                        {{ jab }}
                                    </span>
                                    <span class="text-[10px] text-slate-500 font-mono">
                                        Jam Kerja: {{ detailPetugas.jam_kerja }}
                                    </span>
                                </div>
                            </div>

                            <!-- Komponen Honorarium Harian (Murni BGN) -->
                            <div class="p-3.5 rounded-xl border border-slate-200 space-y-2">
                                <p class="text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                                    Komponen Honor Harian (BGN)
                                </p>
                                <div class="flex justify-between text-xs text-slate-600 py-1 border-b border-slate-100">
                                    <span>Gaji Harian BGN:</span>
                                    <span class="font-bold text-slate-900">{{ formatRupiah(detailPetugas.gaji_harian_bgn) }}</span>
                                </div>
                                <div class="flex justify-between text-xs font-bold text-slate-800 pt-1">
                                    <span>Total Honor per Hari (BGN):</span>
                                    <span class="text-emerald-700">
                                        {{ formatRupiah(detailPetugas.gaji_harian_bgn) }}
                                    </span>
                                </div>
                            </div>

                            <!-- Rekapitulasi Presensi Periode Ini -->
                            <div class="p-3.5 rounded-xl border border-slate-200 space-y-2.5">
                                <p class="text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                                    Rekap Presensi (Rentang {{ dateColumns.length }} Hari)
                                </p>
                                <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 text-center">
                                    <div class="p-2 rounded-lg bg-emerald-50 border border-emerald-200">
                                        <p class="text-[10px] text-emerald-700 font-bold uppercase">Hadir (H)</p>
                                        <p class="text-base font-bold text-emerald-900">{{ computedPetugasStats[detailPetugas.id]?.hadir ?? 0 }}</p>
                                    </div>
                                    <div class="p-2 rounded-lg bg-teal-50 border border-teal-200" title="Gaji Harian Dipotong Setengah">
                                        <p class="text-[10px] text-teal-700 font-bold uppercase">½ Hari</p>
                                        <p class="text-base font-bold text-teal-900">{{ computedPetugasStats[detailPetugas.id]?.setengahHari ?? 0 }}</p>
                                    </div>
                                    <div class="p-2 rounded-lg bg-slate-50 border border-slate-200">
                                        <p class="text-[10px] text-slate-700 font-bold uppercase">Libur (L)</p>
                                        <p class="text-base font-bold text-slate-900">{{ computedPetugasStats[detailPetugas.id]?.libur ?? 0 }}</p>
                                    </div>
                                    <div class="p-2 rounded-lg bg-amber-50 border border-amber-200">
                                        <p class="text-[10px] text-amber-700 font-bold uppercase">Izin (I)</p>
                                        <p class="text-base font-bold text-amber-900">{{ computedPetugasStats[detailPetugas.id]?.izin ?? 0 }}</p>
                                    </div>
                                    <div class="p-2 rounded-lg bg-blue-50 border border-blue-200">
                                        <p class="text-[10px] text-blue-700 font-bold uppercase">Sakit (S)</p>
                                        <p class="text-base font-bold text-blue-900">{{ computedPetugasStats[detailPetugas.id]?.sakit ?? 0 }}</p>
                                    </div>
                                    <div class="p-2 rounded-lg bg-rose-50 border border-rose-200">
                                        <p class="text-[10px] text-rose-700 font-bold uppercase">Tanpa Ket (TK)</p>
                                        <p class="text-base font-bold text-rose-900">{{ computedPetugasStats[detailPetugas.id]?.tanpaKeterangan ?? 0 }}</p>
                                    </div>
                                </div>

                                <!-- Total Hari Kerja Terhitung -->
                                <div class="p-2.5 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-between text-xs">
                                    <span class="text-slate-600 font-medium">Hari Kerja Terhitung (Mandays):</span>
                                    <span class="font-bold text-slate-900">
                                        {{ computedPetugasStats[detailPetugas.id]?.hadir ?? 0 }} penuh + {{ computedPetugasStats[detailPetugas.id]?.setengahHari ?? 0 }} (½ hari) =
                                        <strong class="text-emerald-700 text-sm">{{ computedPetugasStats[detailPetugas.id]?.mandays ?? 0 }} mandays</strong>
                                    </span>
                                </div>

                                <!-- Total Penerimaan Bersih -->
                                <div class="p-3.5 rounded-xl bg-emerald-100/70 border border-emerald-300 mt-2 flex items-center justify-between">
                                    <div>
                                        <p class="text-[10px] font-bold text-emerald-800 uppercase tracking-wider">Total Hak Honor Diterima</p>
                                        <p class="text-[11px] text-emerald-700 mt-0.5">
                                            <span v-if="computedPetugasStats[detailPetugas.id]?.isGajiVarying">
                                                Tarif harian bervariasi (Rp {{ formatRibuan(computedPetugasStats[detailPetugas.id]?.minGaji) }} - Rp {{ formatRibuan(computedPetugasStats[detailPetugas.id]?.maxGaji) }})
                                            </span>
                                            <span v-else>
                                                {{ computedPetugasStats[detailPetugas.id]?.mandays ?? 0 }} mandays x {{ formatRibuan(computedPetugasStats[detailPetugas.id]?.honorPerHari ?? 0) }}
                                            </span>
                                        </p>
                                    </div>
                                    <p class="text-xl font-black text-emerald-950">
                                        {{ formatRupiah(computedPetugasStats[detailPetugas.id]?.totalHonor ?? 0) }}
                                    </p>
                                </div>
                            </div>

                            <!-- Tabel Rincian Riwayat Harian di Modal Slip -->
                            <div class="p-3.5 rounded-xl border border-slate-200 space-y-2">
                                <div class="flex items-center justify-between">
                                    <p class="text-[11px] font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                                        <Clock class="h-3.5 w-3.5 text-emerald-600" />
                                        <span>Rincian Log Harian ({{ dateColumns.length }} Hari Kerja)</span>
                                    </p>
                                    <span class="text-[10px] text-slate-500 font-mono">
                                        {{ formatTanggalIndo(tanggalMulai) }} – {{ formatTanggalIndo(tanggalSelesai) }}
                                    </span>
                                </div>

                                <div class="overflow-x-auto max-h-56 overflow-y-auto rounded-lg border border-slate-200">
                                    <table class="w-full text-xs text-left">
                                        <thead class="bg-slate-100 text-slate-700 font-bold text-[10px] sticky top-0 z-10 border-b border-slate-200">
                                            <tr>
                                                <th class="py-1.5 px-2.5 w-8 text-center">No</th>
                                                <th class="py-1.5 px-2.5">Tanggal</th>
                                                <th class="py-1.5 px-2 text-center">Presensi</th>
                                                <th class="py-1.5 px-2.5">Jabatan Snapshot</th>
                                                <th class="py-1.5 px-2.5 text-right">Tarif BGN</th>
                                                <th class="py-1.5 px-2.5 text-right font-bold text-emerald-800">Hak Diterima</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100 text-[10px]">
                                            <tr
                                                v-for="(dt, idx) in dateColumns"
                                                :key="dt.dateStr"
                                                :class="[
                                                    'hover:bg-slate-50 transition-colors',
                                                    dt.dateStr === todayStr ? 'bg-emerald-50/50 font-semibold' : '',
                                                ]"
                                            >
                                                <td class="py-1.5 px-2.5 text-center text-slate-400">{{ idx + 1 }}</td>
                                                <td class="py-1.5 px-2.5">
                                                    <span class="font-medium text-slate-800">{{ formatTanggalIndo(dt.dateStr) }}</span>
                                                    <span class="text-slate-400 ml-1">({{ dt.dayName }})</span>
                                                </td>
                                                <td class="py-1.5 px-2 text-center">
                                                    <span
                                                        :class="[
                                                            'px-1.5 py-0.5 rounded font-bold text-[9px]',
                                                            getStatusBadgeStyle(matrixPresensi[detailPetugas.id]?.[dt.dateStr] || ''),
                                                        ]"
                                                    >
                                                        {{ getStatusLabel(matrixPresensi[detailPetugas.id]?.[dt.dateStr] || '') }}
                                                    </span>
                                                </td>
                                                <td class="py-1.5 px-2.5">
                                                    <div class="flex items-center gap-1 flex-wrap">
                                                        <span
                                                            v-for="jab in parseJabatanList(getDailyJabatan(detailPetugas, dt.dateStr))"
                                                            :key="jab"
                                                            :class="['px-1.5 py-0.5 rounded text-[9.5px] border font-medium leading-none', getJabatanBadgeClass(jab)]"
                                                        >
                                                            {{ jab }}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="py-1.5 px-2.5 text-right font-mono text-slate-600">
                                                    <button
                                                        type="button"
                                                        @click.stop="openEditGajiHarianModal(detailPetugas, dt.dateStr)"
                                                        class="inline-flex items-center gap-1.5 px-1.5 py-0.5 rounded text-slate-700 hover:text-emerald-700 hover:bg-emerald-50 font-mono text-xs font-medium border border-transparent hover:border-emerald-300 transition-colors cursor-pointer group"
                                                        :class="{ 'text-emerald-700 font-bold bg-emerald-50 border-emerald-300': isGajiCustom(detailPetugas, dt.dateStr) }"
                                                        :title="`Klik untuk ubah nominal gaji harian (${dt.dateStr})`"
                                                    >
                                                        <span>{{ formatRupiah(getDailyGaji(detailPetugas, dt.dateStr)) }}</span>
                                                        <span
                                                            v-if="isGajiCustom(detailPetugas, dt.dateStr)"
                                                            class="px-1 py-0.2 rounded text-[7px] font-bold uppercase tracking-wider bg-emerald-600 text-white"
                                                        >
                                                            Kustom
                                                        </span>
                                                        <Edit3 class="w-2.5 h-2.5 text-slate-400 group-hover:text-emerald-600 transition-colors" />
                                                    </button>
                                                </td>
                                                <td class="py-1.5 px-2.5 text-right font-mono font-bold text-emerald-700">
                                                    {{ formatRupiah(getDailyHonor(detailPetugas, dt.dateStr)) }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
                            <button
                                type="button"
                                @click="downloadSlipSinglePetugas(detailPetugas)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-2xs transition-colors cursor-pointer"
                                title="Download Slip Gaji resmi dalam format PDF"
                            >
                                <FileText class="h-3.5 w-3.5" />
                                <span>Download Slip Gaji (.pdf)</span>
                            </button>
                            <button
                                type="button"
                                @click="closeDetailModal"
                                class="px-4 py-2 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>
            <!-- MODAL UBAH GAJI HARIAN PETUGAS -->
            <Teleport to="body">
                <div
                    v-if="showEditGajiModal"
                    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 transition-all duration-300"
                    @click.self="closeEditGajiModal"
                >
                    <div
                        class="bg-white rounded-2xl shadow-2xl border border-slate-200/80 max-w-md w-full overflow-hidden transform transition-all animate-in fade-in zoom-in-95 duration-200"
                    >
                        <!-- Header -->
                        <div class="px-6 py-4 bg-gradient-to-r from-emerald-600 to-teal-600 text-white flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-white/20 backdrop-blur-xs flex items-center justify-center shadow-inner text-white">
                                    <Coins class="w-5 h-5" />
                                </div>
                                <div>
                                    <h3 class="font-bold text-base text-white leading-tight">Ubah Gaji Harian Petugas</h3>
                                    <p class="text-emerald-100 text-xs">Penyesuaian nominal honor harian BGN</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeEditGajiModal"
                                class="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition-colors cursor-pointer"
                            >
                                <X class="w-5 h-5" />
                            </button>
                        </div>

                        <!-- Body -->
                        <div class="p-6 space-y-4">
                            <!-- Petugas & Tanggal Card -->
                            <div class="bg-slate-50 border border-slate-200/70 rounded-xl p-3.5 space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <div class="font-bold text-slate-800 text-sm leading-snug">
                                            {{ editGajiForm.petugas_nama }}
                                        </div>
                                        <div class="text-xs text-slate-500 flex items-center gap-2 mt-0.5 flex-wrap">
                                            <div class="flex items-center gap-1 flex-wrap">
                                                <span
                                                    v-for="jab in parseJabatanList(editGajiForm.petugas_jabatan)"
                                                    :key="jab"
                                                    :class="['px-1.5 py-0.5 rounded text-[9.5px] border font-medium leading-none', getJabatanBadgeClass(jab)]"
                                                >
                                                    {{ jab }}
                                                </span>
                                            </div>
                                            <span v-if="editGajiForm.petugas_nik && editGajiForm.petugas_nik !== '-'">
                                                NIK: {{ editGajiForm.petugas_nik }}
                                            </span>
                                        </div>
                                    </div>
                                    <span
                                        class="px-2 py-0.5 rounded text-[11px] font-bold border"
                                        :class="getStatusBadgeStyle(editGajiForm.status_presensi)"
                                    >
                                        {{ getStatusTitle(editGajiForm.status_presensi) }}
                                    </span>
                                </div>

                                <div class="pt-2 border-t border-slate-200/60 flex items-center justify-between text-xs text-slate-600">
                                    <div class="flex items-center gap-1.5 font-medium">
                                        <Calendar class="w-3.5 h-3.5 text-emerald-600" />
                                        <span>{{ editGajiForm.tanggal_formatted }}</span>
                                    </div>
                                    <div class="text-[11px] text-slate-500">
                                        Tarif Master: <span class="font-semibold text-slate-700">{{ formatRupiah(editGajiForm.petugas_master_gaji) }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Nominal Input -->
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block text-xs font-bold text-slate-700">
                                        Nominal Gaji Harian BGN <span class="text-rose-500">*</span>
                                    </label>
                                    <button
                                        type="button"
                                        @click="useMasterGajiRate"
                                        class="text-[11px] text-emerald-600 hover:text-emerald-700 font-semibold hover:underline inline-flex items-center gap-1 cursor-pointer"
                                        title="Gunakan nominal standar dari profil master petugas"
                                    >
                                        <RotateCcw class="w-3 h-3" />
                                        <span>Gunakan Tarif Master ({{ formatRupiah(editGajiForm.petugas_master_gaji) }})</span>
                                    </button>
                                </div>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400 font-bold text-sm">
                                        Rp
                                    </span>
                                    <input
                                        type="text"
                                        :value="editGajiForm.raw_input"
                                        @input="onGajiHarianInput"
                                        placeholder="0"
                                        class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-300 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 text-slate-800 font-mono text-base font-bold shadow-2xs transition-all"
                                        autofocus
                                    />
                                </div>
                                <p class="text-[11px] text-slate-500 mt-1.5 leading-relaxed">
                                    Nominal ini dihitung utuh jika Hadir Penuh (H), 50% jika Hadir Setengah Hari (½), dan 0 jika Libur / Tidak Masuk.
                                </p>
                            </div>

                            <!-- Checkbox Apply to Period -->
                            <div class="p-3 bg-emerald-50/50 border border-emerald-200/60 rounded-xl">
                                <label class="flex items-start gap-2.5 cursor-pointer select-none">
                                    <input
                                        type="checkbox"
                                        v-model="editGajiForm.apply_to_period"
                                        class="mt-0.5 rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500 h-4 w-4 cursor-pointer"
                                    />
                                    <div class="text-xs">
                                        <span class="font-bold text-emerald-900 block">
                                            Terapkan ke seluruh tanggal dalam periode aktif
                                        </span>
                                        <span class="text-emerald-700 text-[11px] leading-snug block mt-0.5">
                                            Rentang: <span class="font-semibold">{{ tanggalMulai }}</span> s/d <span class="font-semibold">{{ tanggalSelesai }}</span> ({{ dateColumns.length }} hari).
                                        </span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Footer Actions -->
                        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2.5">
                            <button
                                type="button"
                                @click="closeEditGajiModal"
                                :disabled="isSubmittingGaji"
                                class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="submitEditGajiHarian"
                                :disabled="isSubmittingGaji"
                                class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-all inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                            >
                                <RefreshCw v-if="isSubmittingGaji" class="w-3.5 h-3.5 animate-spin" />
                                <Check v-else class="w-3.5 h-3.5" />
                                <span>{{ isSubmittingGaji ? 'Menyimpan...' : 'Simpan Nominal' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>
        </div>
    </AppLayout>
</template>
