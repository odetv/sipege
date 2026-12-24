<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from "vue";
import { Head, router } from "@inertiajs/vue3";
import {
    ShieldCheck,
    ShieldAlert,
    Shield,
    Clock,
    Calendar,
    Users,
    MapPin,
    Navigation,
    Send,
    CheckCircle2,
    AlertTriangle,
    AlertCircle,
    LogOut,
    LogIn,
    Check,
    Sun,
    Flame,
    Cloud,
    Wind,
    CloudRain,
    Snowflake,
    CloudLightning,
    Building2,
    CheckCheck,
    FileText,
    X,
    Info,
    HelpCircle,
    ArrowLeftRight,
    BookOpen,
    Truck,
    ChevronDown,
    ChevronUp,
    Camera,
    RefreshCw,
} from "lucide-vue-next";
import KeamananLivePhotoBox from "./Partials/KeamananLivePhotoBox.vue";
import { registerPopstateGuard } from "@/Services/formNavigationGuard";

const props = defineProps({
    unitSppg: {
        type: Object,
        default: () => ({}),
    },
    bgnLogoUrl: {
        type: String,
        default: "/images/logo/BGN_LOGO_MAIN.png",
    },
    token: {
        type: String,
        required: true,
    },
    todayDate: {
        type: String,
        default: () => new Date().toISOString().split("T")[0],
    },
    defaultIntervalJam: {
        type: String,
        default: "08.00 - 09.00 WITA",
    },
    serverTimeWita: {
        type: String,
        default: "",
    },
    petugasKeamanan: {
        type: Array,
        default: () => [],
    },
    petugasSppgAktif: {
        type: Array,
        default: () => [],
    },
    mutasiAktif: {
        type: Object,
        default: null,
    },
    activeIzinsSedangKeluar: {
        type: Array,
        default: () => [],
    },
    klarifikasiCycles: {
        type: Array,
        default: () => [],
    },
    klarifikasiData: {
        type: Object,
        default: () => ({
            pengecekan: [],
            serah_terima: [],
            keluar_jaga: [],
            sedang_diluar: [],
            kembali_jaga: [],
        }),
    },
    missedDetection: {
        type: Object,
        default: () => ({
            officers: [],
            unassigned: [],
        }),
    },
});

// Petugas Keamanan Aktif yang Dipilih di Awal Halaman (tersimpan di localStorage agar cukup dipilih sekali)
function getSavedPetugasStorageKey() {
    return `sipege_keamanan_active_petugas_${props.token || props.unitSppg?.id || "default"}`;
}

function loadSavedPetugasId() {
    try {
        if (typeof window === "undefined" || !window.localStorage) return null;
        const raw = window.localStorage.getItem(getSavedPetugasStorageKey());
        const parsed = raw ? Number(raw) : null;
        if (!parsed) return null;
        const exists = (props.petugasKeamanan || []).some(
            (p) => Number(p.id) === parsed,
        );
        if (!exists) {
            window.localStorage.removeItem(getSavedPetugasStorageKey());
            return null;
        }
        return parsed;
    } catch {
        return null;
    }
}

function persistSavedPetugasId(petId) {
    try {
        if (typeof window === "undefined" || !window.localStorage) return;
        if (petId) {
            window.localStorage.setItem(
                getSavedPetugasStorageKey(),
                String(petId),
            );
        } else {
            window.localStorage.removeItem(getSavedPetugasStorageKey());
        }
    } catch {
        // Ignore storage restriction
    }
}

const selectedPetugasId = ref(loadSavedPetugasId());
const showSelectPetugasModal = ref(false);
const selectedPetugas = computed(() => {
    if (!selectedPetugasId.value) return null;
    return (
        (props.petugasKeamanan || []).find(
            (p) => Number(p.id) === Number(selectedPetugasId.value),
        ) || null
    );
});

function syncSelectedPetugasToForms(petId = selectedPetugasId.value) {
    const idVal = petId ? Number(petId) : null;
    formPengecekan.value.petugas_id = idVal;
    formSerahTerima.value.petugas_id = idVal;
    formKeluarJaga.value.petugas_id = idVal;
    formSedangDiluar.value.petugas_id = idVal;
    formKembaliJaga.value.petugas_id = idVal;
    formKlarifikasi.value.petugas_id = idVal;
}

function openSelectPetugasModal() {
    showSelectPetugasModal.value = true;
}

function selectActivePetugas(petId) {
    const nextId = petId ? Number(petId) : null;
    if (Number(selectedPetugasId.value) !== nextId) {
        confirmedExtraReportForSession.value = null;
        waitingNextSessionInterval.value = null;
        showSessionAlreadyReportedModal.value = false;
        showMandatoryHourlyWarningModal.value = false;
        showPreviousReports.value = false;
        isMissedDetectionExpanded.value = false;
    }
    selectedPetugasId.value = nextId;
    persistSavedPetugasId(nextId);
    syncSelectedPetugasToForms(nextId);
    showSelectPetugasModal.value = false;
    if (activeMode.value === "pengecekan") {
        evaluateActiveSessionReminder();
    }
}

// Mode Form: 'menu' (Pilihan Awal) | 'pengecekan' | 'serah_terima' | 'keluar_jaga' | 'sedang_diluar' | 'kembali_jaga'
const activeMode = ref("menu");

// Jam Realtime Berjalan (Digital Clock WITA UTC+8)
const currentLiveDate = ref(new Date());
let liveTimer = null;

onMounted(() => {
    liveTimer = setInterval(() => {
        currentLiveDate.value = new Date();
    }, 1000);
    removePopstateGuardListener = registerPopstateGuard(handlePopState);
    window.addEventListener("beforeunload", handleBeforeUnload);
    window.addEventListener("keydown", handleLeaveKeydown, true);
    window.addEventListener("focus", handleWindowLocationRecheck);
    document.addEventListener("visibilitychange", handleWindowLocationRecheck);
    removeInertiaBeforeListener = router.on("before", handleInertiaBeforeVisit);
    if (selectedPetugasId.value) {
        syncSelectedPetugasToForms(selectedPetugasId.value);
    }
    restoreFormDraftIfAny();
    initPermissionsFlow();
});

onUnmounted(() => {
    if (liveTimer) clearInterval(liveTimer);
    stopRealtimeLocationTracking();
    if (typeof removePopstateGuardListener === "function") {
        removePopstateGuardListener();
        removePopstateGuardListener = null;
    }
    window.removeEventListener("beforeunload", handleBeforeUnload);
    window.removeEventListener("keydown", handleLeaveKeydown, true);
    window.removeEventListener("focus", handleWindowLocationRecheck);
    document.removeEventListener("visibilitychange", handleWindowLocationRecheck);
    if (typeof removeInertiaBeforeListener === "function") {
        removeInertiaBeforeListener();
        removeInertiaBeforeListener = null;
    }
    if (draftSaveTimer) {
        clearTimeout(draftSaveTimer);
        draftSaveTimer = null;
    }
    if (typeof document !== "undefined") {
        document.documentElement.style.overscrollBehaviorY = "";
        document.body.style.overscrollBehaviorY = "";
    }
});

// String Jam Realtime Berjalan (WITA, misal: 19:20:46 WITA)
const liveTimeWita = computed(() => {
    const d = currentLiveDate.value;
    try {
        const timePart = new Intl.DateTimeFormat("id-ID", {
            timeZone: "Asia/Makassar",
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit",
            hour12: false,
        })
            .format(d)
            .replace(/\./g, ":");
        return `${timePart} WITA`;
    } catch {
        const hh = String(d.getHours()).padStart(2, "0");
        const mm = String(d.getMinutes()).padStart(2, "0");
        const ss = String(d.getSeconds()).padStart(2, "0");
        return `${hh}:${mm}:${ss} WITA`;
    }
});
const liveTimeWitaString = liveTimeWita;

// String Hari & Tanggal Realtime (WITA, misal: Senin, 16 November 2026)
const liveDateWita = computed(() => {
    const d = currentLiveDate.value;
    try {
        return new Intl.DateTimeFormat("id-ID", {
            timeZone: "Asia/Makassar",
            weekday: "long",
            day: "numeric",
            month: "long",
            year: "numeric",
        }).format(d);
    } catch {
        return formattedTanggalHariIni.value;
    }
});

// Rentang Jam Otomatis Berjalan (Misal: 08.00 - 09.00 WITA)
const currentActiveInterval = computed(() => {
    const d = currentLiveDate.value;
    let hour = d.getHours();
    try {
        const hourStr = new Intl.DateTimeFormat("en-US", {
            timeZone: "Asia/Makassar",
            hour: "numeric",
            hour12: false,
        }).format(d);
        hour = parseInt(hourStr, 10) % 24;
    } catch {
        hour = d.getHours();
    }
    const h1 = String(hour).padStart(2, "0");
    const h2 = String((hour + 1) % 24).padStart(2, "0");
    return `${h1}.00 - ${h2}.00 WITA`;
});

// Opsi Cuaca
const CUACA_OPTIONS = [
    { label: "Cerah", icon: Sun, color: "text-amber-500" },
    { label: "Panas", icon: Flame, color: "text-orange-500" },
    { label: "Berawan", icon: Cloud, color: "text-sky-500" },
    { label: "Berangin", icon: Wind, color: "text-teal-500" },
    { label: "Mendung", icon: Cloud, color: "text-slate-500" },
    { label: "Dingin", icon: Snowflake, color: "text-cyan-500" },
    { label: "Hujan", icon: CloudRain, color: "text-blue-500" },
    { label: "Badai", icon: CloudLightning, color: "text-purple-600" },
];

// 7 Item Pengecekan Umum
const DEFAULT_PENGECEKAN_UMUM = [
    {
        key: "lalu_lintas",
        label: "Lalu Lintas Jalan SPPG",
        type: "aman_tidak",
        status: null,
        uraian: "",
    },
    {
        key: "konflik_sekitar",
        label: "Konflik Sekitar SPPG",
        type: "aman_tidak",
        status: null,
        uraian: "",
    },
    {
        key: "konflik_dalam",
        label: "Konflik Dalam SPPG",
        type: "aman_tidak",
        status: null,
        uraian: "",
    },
    {
        key: "kunjungan_tamu",
        label: "Kunjungan Tamu",
        type: "ada_tidak",
        status: null,
        uraian: "",
    },
    {
        key: "kedatangan_supplier",
        label: "Kedatangan Supplier / Pemasok",
        type: "ada_tidak",
        status: null,
        uraian: "",
    },
    {
        key: "relawan",
        label: "Kendala Petugas/Relawan",
        type: "ada_tidak",
        status: null,
        uraian: "",
        petugas_id: null,
        petugas_nama: "",
        petugas_jabatan: "",
        catatan: "",
    },
];

// 21 Item Pengecekan Lingkungan Kerja
const LINGKUNGAN_KERJA_NAMES = [
    "Pos Keamanan",
    "Area Parkir",
    "Loker",
    "WC",
    "Listrik",
    "Air",
    "Gas",
    "IPAL",
    "Ruang Kantor",
    "Ruang Rapat",
    "Area Masuk Penerimaan Barang",
    "Area Keluar Distribusi",
    "Gudang Basah",
    "Gudang Kering",
    "Gudang Ompreng",
    "Gudang Alat",
    "Ruang Persiapan",
    "Ruang Pengolahan",
    "Ruang Pemorsian",
    "Ruang Cuci Ompreng",
    "Mess",
];

function createDefaultLingkunganKerja() {
    return LINGKUNGAN_KERJA_NAMES.map((nama) => ({
        key: nama.toLowerCase().replace(/[^a-z0-9]/g, "_"),
        label: nama,
        status: null,
        uraian: "",
    }));
}

// State Form Laporan Pengecekan - SEMUA KOSONG DIAWAL
const formPengecekan = ref({
    petugas_id: null,
    cuaca: null,
    pengecekan_umum: JSON.parse(JSON.stringify(DEFAULT_PENGECEKAN_UMUM)),
    lingkungan_kerja: createDefaultLingkunganKerja(),
    catatan_tambahan: "",
    lokasi_nama: "",
    latitude: null,
    longitude: null,
    foto: null,
});

// State Error Validasi (Tanpa alert, langsung scroll & outline merah)
const errorsPengecekan = ref({});

function clearErrorPengecekan(key) {
    if (errorsPengecekan.value[key]) {
        const next = { ...errorsPengecekan.value };
        delete next[key];
        errorsPengecekan.value = next;
    }
}

// Watchers untuk menghapus error seketika saat user mengisi/memilih
watch(
    () => formPengecekan.value.petugas_id,
    () => clearErrorPengecekan("petugas_id"),
);
watch(
    () => formPengecekan.value.cuaca,
    () => clearErrorPengecekan("cuaca"),
);
watch(
    () => formPengecekan.value.catatan_tambahan,
    () => clearErrorPengecekan("catatan_tambahan"),
);
watch(
    () => formPengecekan.value.lokasi_nama,
    () => clearErrorPengecekan("lokasi_nama"),
);
watch(
    () => formPengecekan.value.latitude,
    () => clearErrorPengecekan("lokasi"),
);
watch(
    () => formPengecekan.value.foto,
    () => clearErrorPengecekan("foto"),
);

// State Form Laporan Keluar Jaga - SEMUA KOSONG DIAWAL
const formKeluarJaga = ref({
    petugas_id: null,
    lokasi_tujuan: "",
    keperluan: "",
    latitude: null,
    longitude: null,
    lat_awal: null,
    lng_awal: null,
    lat_tujuan: null,
    lng_tujuan: null,
    lat_kembali: null,
    lng_kembali: null,
    foto: null,
});
const formKembaliIzinFotos = ref({});
const errorsKembaliIzinFoto = ref({});

const errorsKeluarJaga = ref({});

function clearErrorKeluarJaga(key) {
    if (errorsKeluarJaga.value[key]) {
        const next = { ...errorsKeluarJaga.value };
        delete next[key];
        errorsKeluarJaga.value = next;
    }
}

watch(
    () => formKeluarJaga.value.petugas_id,
    () => clearErrorKeluarJaga("petugas_id"),
);
watch(
    () => formKeluarJaga.value.lokasi_tujuan,
    () => clearErrorKeluarJaga("lokasi_tujuan"),
);
watch(
    () => formKeluarJaga.value.keperluan,
    () => clearErrorKeluarJaga("keperluan"),
);
watch(
    () => formKeluarJaga.value.latitude,
    () => clearErrorKeluarJaga("lokasi"),
);
watch(
    () => formKeluarJaga.value.lat_awal,
    () => clearErrorKeluarJaga("lat_awal"),
);
watch(
    () => formKeluarJaga.value.lat_tujuan,
    () => clearErrorKeluarJaga("lat_tujuan"),
);
watch(
    () => formKeluarJaga.value.lat_kembali,
    () => clearErrorKeluarJaga("lat_kembali"),
);
watch(
    () => formKeluarJaga.value.foto,
    () => clearErrorKeluarJaga("foto"),
);

// State Form Laporan Sedang Diluar - SEMUA KOSONG DIAWAL
const formSedangDiluar = ref({
    petugas_id: null,
    lokasi_nama: "",
    latitude: null,
    longitude: null,
    foto: null,
});

const errorsSedangDiluar = ref({
    petugas_id: "",
    lokasi_nama: "",
    lokasi: "",
    foto: "",
});

function clearErrorSedangDiluar(field) {
    if (errorsSedangDiluar.value[field]) {
        errorsSedangDiluar.value[field] = "";
    }
}

watch(
    () => formSedangDiluar.value.petugas_id,
    () => clearErrorSedangDiluar("petugas_id"),
);
watch(
    () => formSedangDiluar.value.lokasi_nama,
    () => clearErrorSedangDiluar("lokasi_nama"),
);
watch(
    () => formSedangDiluar.value.latitude,
    () => clearErrorSedangDiluar("lokasi"),
);
watch(
    () => formSedangDiluar.value.foto,
    () => clearErrorSedangDiluar("foto"),
);

// Smooth Scroll ke Element Pertama yang Bermasalah
function scrollToElement(id) {
    nextTick(() => {
        const el = document.getElementById(id);
        if (el) {
            el.scrollIntoView({ behavior: "smooth", block: "center" });
            const input = el.querySelector(
                'input:not([type="radio"]):not([type="checkbox"]), textarea',
            );
            if (input) {
                input.focus();
            }
        }
    });
}

// Modal State
const showPetunjukModal = ref(false);
const showConfirmSetAmanModal = ref(false);
const showLocationPermissionModal = ref(false);
const showLocationErrorModal = ref(false);
const locationErrorMessage = ref("");
const showConfirmKirimPengecekanModal = ref(false);
const showConfirmKirimKeluarModal = ref(false);
const showConfirmSedangDiluarModal = ref(false);
const showConfirmKembaliJagaModal = ref(false);
const showConfirmKembaliModal = ref(false);
const pendingKembaliIzin = ref(null);

// Fitur Bantuan: Set Semua Aman (Dengan Modal Konfirmasi)
function openConfirmSetSemuaAman() {
    showConfirmSetAmanModal.value = true;
}

function executeSetSemuaAman() {
    formPengecekan.value.pengecekan_umum.forEach((it, idx) => {
        if (!it.status) {
            it.status = it.type === "ada_tidak" ? "Tidak Ada" : "Aman";
            clearErrorPengecekan("umum_" + idx);
        }
    });
    formPengecekan.value.lingkungan_kerja.forEach((it, idx) => {
        if (!it.status) {
            it.status = "Aman";
            clearErrorPengecekan("lingkungan_" + idx);
        }
    });
    showConfirmSetAmanModal.value = false;
}

// State Form Laporan Serah Terima - SEMUA AWALNYA KOSONG
const formSerahTerima = ref({
    petugas_id: null,
    jenis: null,
    catatan: "",
    lokasi_nama: "",
    latitude: null,
    longitude: null,
    foto: null,
});

const errorsSerahTerima = ref({});

function clearErrorSerahTerima(key) {
    if (errorsSerahTerima.value[key]) {
        const next = { ...errorsSerahTerima.value };
        delete next[key];
        errorsSerahTerima.value = next;
    }
}

watch(
    () => formSerahTerima.value.petugas_id,
    () => clearErrorSerahTerima("petugas_id"),
);
watch(
    () => formSerahTerima.value.jenis,
    () => clearErrorSerahTerima("jenis"),
);
watch(
    () => formSerahTerima.value.catatan,
    () => clearErrorSerahTerima("catatan"),
);
watch(
    () => formSerahTerima.value.lokasi_nama,
    () => clearErrorSerahTerima("lokasi_nama"),
);
watch(
    () => formSerahTerima.value.latitude,
    () => clearErrorSerahTerima("lokasi"),
);
watch(
    () => formSerahTerima.value.foto,
    () => clearErrorSerahTerima("foto"),
);

// State Form Laporan Kembali Jaga - 3 Item (Petugas, Tempat Posisi Terakhir, Titik Lokasi Terakhir)
const formKembaliJaga = ref({
    petugas_id: null,
    lokasi_nama: "",
    latitude: null,
    longitude: null,
    foto: null,
});

const errorsKembaliJaga = ref({});

function clearErrorKembaliJaga(key) {
    if (errorsKembaliJaga.value[key]) {
        const next = { ...errorsKembaliJaga.value };
        delete next[key];
        errorsKembaliJaga.value = next;
    }
}

watch(
    () => formKembaliJaga.value.petugas_id,
    () => clearErrorKembaliJaga("petugas_id"),
);
watch(
    () => formKembaliJaga.value.lokasi_nama,
    () => clearErrorKembaliJaga("lokasi_nama"),
);
watch(
    () => formKembaliJaga.value.latitude,
    () => clearErrorKembaliJaga("lokasi"),
);
watch(
    () => formKembaliJaga.value.foto,
    () => clearErrorKembaliJaga("foto"),
);

function resetKembaliJaga() {
    formKembaliJaga.value = {
        petugas_id: selectedPetugasId.value || null,
        lokasi_nama: "",
        latitude: liveLocation.value.latitude,
        longitude: liveLocation.value.longitude,
        foto: null,
    };
    errorsKembaliJaga.value = {};
}

// State Form Klarifikasi Laporan Terlewat (Untuk Seluruh Jenis Laporan)
const KLARIFIKASI_ALASAN_OPTIONS = [
    "Lupa Melapor",
    "Sedang Penanganan / Tugas Lapangan",
    "Pendampingan Tamu / Supplier",
    "Kendala HP / Sinyal",
    "Lainnya",
];

const KLARIFIKASI_TYPE_META = [
    { key: "pengecekan", label: "Pengecekan Per Jam", short: "Per Jam" },
    { key: "serah_terima", label: "Serah Terima Jaga", short: "Serah Terima" },
    { key: "keluar_jaga", label: "Izin Keluar Jaga", short: "Izin Keluar" },
    { key: "sedang_diluar", label: "Sedang di Luar Pos", short: "Di Luar Pos" },
    { key: "kembali_jaga", label: "Kembali Jaga ke Pos", short: "Kembali Jaga" },
];

const formKlarifikasi = ref({
    jenis_laporan: "pengecekan",
    selected_item_id: "",
    cycle_key: "hari_ini",
    cycle_date: "",
    jam: "",
    session_date: "",
    jenis_serah_terima: "",
    izin_id: null,
    petugas_id: null,
    klarifikasi_alasan: "",
    kondisi: null,
    lokasi_tujuan: "",
    keperluan: "",
    uraian_kejadian: "",
    lokasi_nama: "",
    latitude: null,
    longitude: null,
    foto: null,
});

const errorsKlarifikasi = ref({});
const showConfirmKlarifikasiModal = ref(false);

function clearErrorKlarifikasi(key) {
    if (errorsKlarifikasi.value[key]) {
        const next = { ...errorsKlarifikasi.value };
        delete next[key];
        errorsKlarifikasi.value = next;
    }
}

watch(
    () => formKlarifikasi.value.selected_item_id,
    () => clearErrorKlarifikasi("item"),
);
watch(
    () => formKlarifikasi.value.jam,
    () => clearErrorKlarifikasi("jam"),
);
watch(
    () => formKlarifikasi.value.petugas_id,
    () => clearErrorKlarifikasi("petugas_id"),
);
watch(
    () => formKlarifikasi.value.klarifikasi_alasan,
    () => clearErrorKlarifikasi("klarifikasi_alasan"),
);
watch(
    () => formKlarifikasi.value.kondisi,
    () => clearErrorKlarifikasi("kondisi"),
);
watch(
    () => formKlarifikasi.value.uraian_kejadian,
    () => clearErrorKlarifikasi("uraian_kejadian"),
);
watch(
    () => formKlarifikasi.value.lokasi_tujuan,
    () => clearErrorKlarifikasi("lokasi_tujuan"),
);
watch(
    () => formKlarifikasi.value.foto,
    () => clearErrorKlarifikasi("foto"),
);

function slotBelongsToOfficer(slot, pid) {
    if (!slot || !pid) return false;
    if (Number(slot.petugas_id) === pid) return true;
    if (Array.isArray(slot.petugas_ids) && slot.petugas_ids.length > 0) {
        return slot.petugas_ids.map((x) => Number(x)).includes(pid);
    }
    return false;
}

function missedItemsFor(typeKey) {
    const pid = Number(selectedPetugasId.value || 0);
    if (!pid) return [];
    const data = props.klarifikasiData || {};
    const list = Array.isArray(data[typeKey]) ? data[typeKey] : [];
    if (typeKey === "pengecekan") {
        return list.filter((it) => slotBelongsToOfficer(it, pid));
    }
    if (typeKey === "serah_terima") {
        return list.filter((it) => Number(it.petugas_id) === pid || !it.petugas_id);
    }
    return list.filter((it) => Number(it.petugas_id) === pid);
}

function missedCountFor(typeKey) {
    return missedItemsFor(typeKey).length;
}

const availableKlarifikasiTypes = computed(() => {
    return KLARIFIKASI_TYPE_META.filter((t) => missedCountFor(t.key) > 0);
});

const totalMissedAll = computed(() => {
    return KLARIFIKASI_TYPE_META.reduce((acc, t) => acc + missedCountFor(t.key), 0);
});

const activeKlarifikasiTypeMeta = computed(() => {
    return (
        KLARIFIKASI_TYPE_META.find((t) => t.key === formKlarifikasi.value.jenis_laporan) ||
        KLARIFIKASI_TYPE_META[0]
    );
});

const includeUnassignedPengecekan = ref(false);

const cyclesWithMissedPengecekan = computed(() => {
    const pid = Number(selectedPetugasId.value || 0);
    if (!pid) return [];
    return (props.klarifikasiCycles || [])
        .map((c) => ({
            ...c,
            missed_slots: (c.missed_slots || []).filter(
                (s) =>
                    slotBelongsToOfficer(s, pid) ||
                    (includeUnassignedPengecekan.value &&
                        !s.petugas_id &&
                        (!Array.isArray(s.petugas_ids) || s.petugas_ids.length === 0)),
            ),
        }))
        .filter((c) => c.missed_slots.length > 0);
});

const activeKlarifikasiCycleObj = computed(() => {
    const list = cyclesWithMissedPengecekan.value;
    return (
        list.find((c) => c.key === formKlarifikasi.value.cycle_key) ||
        list[0] ||
        null
    );
});

const selectedKlarifikasiSlotObj = computed(() => {
    const slots = activeKlarifikasiCycleObj.value?.missed_slots || [];
    return (
        slots.find(
            (s) =>
                s.jam === formKlarifikasi.value.jam &&
                s.session_date === formKlarifikasi.value.session_date,
        ) || null
    );
});

const activeNonJamMissedItems = computed(() => {
    return missedItemsFor(formKlarifikasi.value.jenis_laporan);
});

const selectedNonJamMissedItem = computed(() => {
    return (
        activeNonJamMissedItems.value.find(
            (it) => it.id === formKlarifikasi.value.selected_item_id,
        ) || null
    );
});

const selectedPetugasKlarifikasiNama = computed(() => {
    if (selectedNonJamMissedItem.value?.petugas_nama && ["keluar_jaga", "sedang_diluar", "kembali_jaga"].includes(formKlarifikasi.value.jenis_laporan)) {
        return selectedNonJamMissedItem.value.petugas_nama;
    }
    if (!formKlarifikasi.value.petugas_id) return "-";
    const pet = props.petugasKeamanan.find(
        (p) => p.id === formKlarifikasi.value.petugas_id,
    );
    return pet ? `${pet.nama} - ${pet.jabatan || "Petugas Keamanan"}` : "-";
});

function selectKlarifikasiType(typeKey) {
    formKlarifikasi.value.jenis_laporan = typeKey;
    formKlarifikasi.value.selected_item_id = "";
    formKlarifikasi.value.jam = "";
    formKlarifikasi.value.session_date = "";
    formKlarifikasi.value.cycle_date = "";
    formKlarifikasi.value.jenis_serah_terima = "";
    formKlarifikasi.value.izin_id = null;
    formKlarifikasi.value.lokasi_tujuan = "";
    formKlarifikasi.value.keperluan = "";
    errorsKlarifikasi.value = {};

    if (typeKey === "pengecekan") {
        const firstCycle = cyclesWithMissedPengecekan.value[0];
        if (firstCycle) {
            formKlarifikasi.value.cycle_key = firstCycle.key;
        }
    } else {
        const firstItem = missedItemsFor(typeKey)[0];
        if (firstItem) {
            selectNonJamMissedItem(firstItem);
        }
    }
}

function selectKlarifikasiCycle(key) {
    formKlarifikasi.value.cycle_key = key;
    formKlarifikasi.value.jam = "";
    formKlarifikasi.value.session_date = "";
    clearErrorKlarifikasi("jam");
}

function selectKlarifikasiSlot(slot) {
    formKlarifikasi.value.jam = slot.jam;
    formKlarifikasi.value.session_date = slot.session_date;
    formKlarifikasi.value.petugas_id =
        slot.petugas_id || selectedPetugasId.value || formKlarifikasi.value.petugas_id || null;
    clearErrorKlarifikasi("jam");
}

function selectNonJamMissedItem(item) {
    formKlarifikasi.value.selected_item_id = item.id;
    formKlarifikasi.value.cycle_date = item.cycle_date || "";
    formKlarifikasi.value.jenis_serah_terima = item.jenis || "";
    formKlarifikasi.value.izin_id = item.izin_id || null;
    if (item.petugas_id) {
        formKlarifikasi.value.petugas_id = item.petugas_id;
    } else {
        formKlarifikasi.value.petugas_id = selectedPetugasId.value || null;
    }
    if (item.lokasi_tujuan && !formKlarifikasi.value.lokasi_tujuan) {
        formKlarifikasi.value.lokasi_tujuan = item.lokasi_tujuan;
    }
    clearErrorKlarifikasi("item");
}

const detectedMissedOfficers = computed(() => {
    const pid = Number(selectedPetugasId.value || 0);
    if (!pid) return [];
    return (props.missedDetection?.officers || []).filter(
        (o) => Number(o.petugas_id) === pid,
    );
});
const detectedUnassignedMissed = computed(() => {
    if (!selectedPetugasId.value) return [];
    // Jika petugas sudah punya daftar deteksi terlewat spesifik miliknya, tampilkan hanya item tim yang belum terwakili
    const raw = props.missedDetection?.unassigned || [];
    if (detectedMissedOfficers.value.length === 0) return raw;
    return raw.filter((u) => !detectedMissedOfficers.value[0]?.items?.some((it) => it.jenis_laporan === u.jenis_laporan));
});
const isMissedDetectionExpanded = ref(false);
const hasMissedDetection = computed(() => {
    if (!selectedPetugasId.value) return false;
    return detectedMissedOfficers.value.length > 0 || detectedUnassignedMissed.value.length > 0;
});
const totalMissedDetectedForOfficer = computed(() => {
    const officerMissed = detectedMissedOfficers.value.reduce((acc, o) => acc + (o.missed_count || 0), 0);
    return Math.max(officerMissed, totalMissedAll.value);
});

function formatKlarifikasiCountdown(deadlineIso) {
    if (!deadlineIso) return "";
    const targetMs = new Date(deadlineIso).getTime();
    if (!Number.isFinite(targetMs)) return "";
    const diffSec = Math.max(0, Math.floor((targetMs - currentLiveDate.value.getTime()) / 1000));
    if (diffSec <= 0) return "Batas Waktu Berakhir";
    const days = Math.floor(diffSec / 86400);
    const hours = Math.floor((diffSec % 86400) / 3600);
    const mins = Math.floor((diffSec % 3600) / 60);
    const secs = diffSec % 60;
    const pad = (n) => String(n).padStart(2, "0");
    if (days > 0) {
        return `${days}h ${pad(hours)}:${pad(mins)}:${pad(secs)}`;
    }
    return `${pad(hours)}:${pad(mins)}:${pad(secs)}`;
}

function isKlarifikasiDeadlineUrgent(deadlineIso) {
    if (!deadlineIso) return false;
    const targetMs = new Date(deadlineIso).getTime();
    if (!Number.isFinite(targetMs)) return false;
    const diffSec = Math.floor((targetMs - currentLiveDate.value.getTime()) / 1000);
    return diffSec <= 3 * 3600;
}

function earliestDeadlineInfoFor(typeKey = null) {
    const list = typeKey
        ? missedItemsFor(typeKey)
        : KLARIFIKASI_TYPE_META.flatMap((t) => missedItemsFor(t.key));
    let best = null;
    let bestMs = Infinity;
    for (const item of list) {
        if (!item?.klarifikasi_deadline_at) continue;
        const ms = new Date(item.klarifikasi_deadline_at).getTime();
        if (Number.isFinite(ms) && ms < bestMs) {
            bestMs = ms;
            best = {
                at: item.klarifikasi_deadline_at,
                label: item.klarifikasi_deadline_label || "",
            };
        }
    }
    return best;
}

const activeKlarifikasiDeadlineInfo = computed(() => {
    const jenis = formKlarifikasi.value.jenis_laporan;
    if (jenis === "pengecekan") {
        if (selectedKlarifikasiSlotObj.value?.klarifikasi_deadline_at) {
            return {
                at: selectedKlarifikasiSlotObj.value.klarifikasi_deadline_at,
                label: selectedKlarifikasiSlotObj.value.klarifikasi_deadline_label || "",
            };
        }
        if (activeKlarifikasiCycleObj.value?.klarifikasi_deadline_at) {
            return {
                at: activeKlarifikasiCycleObj.value.klarifikasi_deadline_at,
                label: activeKlarifikasiCycleObj.value.klarifikasi_deadline_label || "",
            };
        }
        return earliestDeadlineInfoFor("pengecekan");
    }
    if (selectedNonJamMissedItem.value?.klarifikasi_deadline_at) {
        return {
            at: selectedNonJamMissedItem.value.klarifikasi_deadline_at,
            label: selectedNonJamMissedItem.value.klarifikasi_deadline_label || "",
        };
    }
    return earliestDeadlineInfoFor(jenis);
});

function openKlarifikasiFromDetection(item, officerPetugasId = null) {
    if (!arePermissionsReady.value) {
        ensureLiveLocationReady();
        return;
    }
    if (!selectedPetugasId.value || !item?.jenis_laporan) return;
    resetKlarifikasi();
    const isUnassignedSlot =
        item.jenis_laporan === "pengecekan" &&
        item.payload_slot &&
        !item.payload_slot.petugas_id &&
        (!Array.isArray(item.payload_slot.petugas_ids) ||
            item.payload_slot.petugas_ids.length === 0);
    includeUnassignedPengecekan.value = Boolean(isUnassignedSlot);
    selectKlarifikasiType(item.jenis_laporan);

    if (item.jenis_laporan === "pengecekan") {
        if (item.payload_slot) {
            formKlarifikasi.value.cycle_key = item.payload_slot.cycle_key || "hari_ini";
            selectKlarifikasiSlot(item.payload_slot);
        } else if (item.payload_cycle_key) {
            formKlarifikasi.value.cycle_key = item.payload_cycle_key;
        }
        formKlarifikasi.value.petugas_id = officerPetugasId || selectedPetugasId.value;
    } else if (item.payload_item) {
        selectNonJamMissedItem(item.payload_item);
        if (!formKlarifikasi.value.petugas_id) {
            formKlarifikasi.value.petugas_id = officerPetugasId || selectedPetugasId.value;
        }
    }

    enterFormMode("klarifikasi");
}

function openDirectFormFromDetection(pItem, officerPetugasId = null) {
    if (!arePermissionsReady.value) {
        ensureLiveLocationReady();
        return;
    }
    if (!selectedPetugasId.value || !pItem?.jenis_laporan) return;
    const mode = pItem.jenis_laporan;
    const targetPetugasId = officerPetugasId || selectedPetugasId.value;
    if (mode === "pengecekan") {
        formPengecekan.value.petugas_id = targetPetugasId;
        openPengecekanTab();
        return;
    }
    if (mode === "serah_terima") {
        formSerahTerima.value.petugas_id = targetPetugasId;
        if (pItem.preset_jenis) formSerahTerima.value.jenis = pItem.preset_jenis;
        enterFormMode("serah_terima");
        return;
    }
    if (mode === "sedang_diluar") {
        if (!canOpenSedangDiluar.value) return;
        formSedangDiluar.value.petugas_id = targetPetugasId;
        enterFormMode("sedang_diluar");
        return;
    }
    if (mode === "kembali_jaga") {
        if (!canOpenKembaliJaga.value) return;
        formKembaliJaga.value.petugas_id = targetPetugasId;
        enterFormMode("kembali_jaga");
        return;
    }
    enterFormMode(mode);
}

function openKlarifikasiMode(preferredType = null) {
    if (!arePermissionsReady.value) {
        ensureLiveLocationReady();
        return;
    }
    if (!selectedPetugasId.value) return;
    const avail = availableKlarifikasiTypes.value;
    if (avail.length === 0) return;

    const targetType =
        preferredType && missedCountFor(preferredType) > 0
            ? preferredType
            : avail[0].key;

    resetKlarifikasi();
    selectKlarifikasiType(targetType);
    enterFormMode("klarifikasi");
}

function resetKlarifikasi() {
    submitSuccess.value = false;
    includeUnassignedPengecekan.value = false;
    errorsKlarifikasi.value = {};
    formKlarifikasi.value.selected_item_id = "";
    formKlarifikasi.value.jam = "";
    formKlarifikasi.value.session_date = "";
    formKlarifikasi.value.cycle_date = "";
    formKlarifikasi.value.jenis_serah_terima = "";
    formKlarifikasi.value.izin_id = null;
    formKlarifikasi.value.petugas_id = selectedPetugasId.value || null;
    formKlarifikasi.value.klarifikasi_alasan = "";
    formKlarifikasi.value.kondisi = null;
    formKlarifikasi.value.lokasi_tujuan = "";
    formKlarifikasi.value.keperluan = "";
    formKlarifikasi.value.uraian_kejadian = "";
    formKlarifikasi.value.lokasi_nama = "";
    formKlarifikasi.value.latitude = liveLocation.value.latitude;
    formKlarifikasi.value.longitude = liveLocation.value.longitude;
    formKlarifikasi.value.foto = null;
}

function validateKlarifikasi() {
    const errs = {};
    let firstErrorElementId = null;
    const jenis = formKlarifikasi.value.jenis_laporan;

    if (jenis === "pengecekan") {
        if (!formKlarifikasi.value.jam || !formKlarifikasi.value.session_date) {
            errs.jam = "Pilih jam yang terlewat yang ingin diklarifikasi terlebih dahulu!";
            if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-slot";
        }
        if (!formKlarifikasi.value.petugas_id) {
            errs.petugas_id = "Nama Petugas Keamanan wajib dipilih!";
            if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-petugas";
        }
        if (!formKlarifikasi.value.kondisi) {
            errs.kondisi = "Kondisi lingkungan pada jam tersebut (Aman / Tidak Aman) wajib dipilih!";
            if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-kondisi";
        }
    } else {
        if (!formKlarifikasi.value.selected_item_id) {
            errs.item = "Pilih laporan yang terlewat terlebih dahulu!";
            if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-item";
        }
        if (jenis === "serah_terima" && !formKlarifikasi.value.petugas_id) {
            errs.petugas_id = "Nama Petugas Keamanan wajib dipilih!";
            if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-petugas";
        }
        if (jenis === "keluar_jaga" && !formKlarifikasi.value.lokasi_tujuan?.trim()) {
            errs.lokasi_tujuan = "Tujuan keluar pos wajib diisi!";
            if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-tujuan";
        }
    }

    if (!formKlarifikasi.value.klarifikasi_alasan?.trim()) {
        errs.klarifikasi_alasan = "Alasan keterlambatan wajib dipilih!";
        if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-alasan";
    }

    if (!formKlarifikasi.value.uraian_kejadian?.trim() || formKlarifikasi.value.uraian_kejadian.trim().length < 5) {
        errs.uraian_kejadian = "Penjelasan klarifikasi wajib diisi minimal 5 karakter!";
        if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-uraian";
    }

    if (!formKlarifikasi.value.foto) {
        errs.foto = "Foto bukti klarifikasi wajib diisi (kamera langsung atau galeri, maks. 100 KB)!";
        if (!firstErrorElementId) firstErrorElementId = "field-klarifikasi-foto";
    }

    errorsKlarifikasi.value = errs;
    if (firstErrorElementId) {
        scrollToElement(firstErrorElementId);
        return false;
    }
    return true;
}

function handleKirimKlarifikasiClick() {
    if (validateKlarifikasi()) {
        showConfirmKlarifikasiModal.value = true;
    }
}

function executeSubmitKlarifikasi() {
    showConfirmKlarifikasiModal.value = false;
    isSubmitting.value = true;
    syncLiveLocationToForms();

    const jenis = formKlarifikasi.value.jenis_laporan;
    const cycleObj = activeKlarifikasiCycleObj.value;
    const currentLat = liveLocation.value.latitude ?? formKlarifikasi.value.latitude;
    const currentLng = liveLocation.value.longitude ?? formKlarifikasi.value.longitude;

    let payload = {
        jenis_laporan: jenis,
        klarifikasi_alasan: formKlarifikasi.value.klarifikasi_alasan.trim(),
        uraian_kejadian: formKlarifikasi.value.uraian_kejadian.trim(),
        lokasi_nama: formKlarifikasi.value.lokasi_nama
            ? formKlarifikasi.value.lokasi_nama.trim()
            : null,
        latitude: currentLat,
        longitude: currentLng,
        foto: formKlarifikasi.value.foto || null,
    };

    if (jenis === "pengecekan") {
        payload = {
            ...payload,
            petugas_id: formKlarifikasi.value.petugas_id,
            cycle_date: cycleObj?.cycle_date || props.todayDate,
            session_date: formKlarifikasi.value.session_date,
            jam: formKlarifikasi.value.jam,
            kondisi: formKlarifikasi.value.kondisi,
        };
    } else if (jenis === "serah_terima") {
        payload = {
            ...payload,
            petugas_id: formKlarifikasi.value.petugas_id,
            cycle_date: formKlarifikasi.value.cycle_date || props.todayDate,
            jenis_serah_terima: formKlarifikasi.value.jenis_serah_terima,
        };
    } else {
        payload = {
            ...payload,
            izin_id: formKlarifikasi.value.izin_id,
            lokasi_tujuan: formKlarifikasi.value.lokasi_tujuan?.trim() || null,
            keperluan: formKlarifikasi.value.keperluan?.trim() || null,
        };
    }

    router.post(
        route("keamanan.public-store-klarifikasi", { token: props.token }),
        payload,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                submitSuccess.value = true;
                successText.value = `Klarifikasi ${activeKlarifikasiTypeMeta.value.label} berhasil dicatat dengan label Klarifikasi Terlambat!`;
            },
            onError: (err) => {
                isSubmitting.value = false;
                locationErrorMessage.value =
                    Object.values(err)[0] ||
                    "Terjadi kesalahan saat mengirim klarifikasi laporan terlewat.";
                showLocationErrorModal.value = true;
            },
        },
    );
}

// =========================================================================
// REALTIME AUTOMATIC GPS & KAMERA PERMISSION GATE (TANPA TOMBOL MANUAL)
// =========================================================================
const isLocating = ref(false);
const isCheckingCamera = ref(false);
const showPrePermissionIntroModal = ref(false);
const hasAcceptedPrePermissionIntro = ref(false);
const locationBlockedByBrowser = ref(false);
const cameraBlockedByBrowser = ref(false);

const liveLocation = ref({
    latitude: null,
    longitude: null,
    accuracy: null,
    updatedAt: null,
    status: "initializing", // 'initializing' | 'active' | 'denied' | 'error'
    errorCode: null,
    errorMessage: "",
});

const cameraPermission = ref({
    status: "initializing", // 'initializing' | 'active' | 'denied' | 'unavailable' | 'error'
    errorMessage: "",
});

const isPermissionModalBusy = computed(() => isLocating.value || isCheckingCamera.value);
const arePermissionsReady = computed(() => {
    const locReady =
        liveLocation.value.status === "active" &&
        liveLocation.value.latitude !== null &&
        liveLocation.value.longitude !== null;
    const camReady =
        cameraPermission.value.status === "active" ||
        cameraPermission.value.status === "unavailable";
    return locReady && camReady;
});
const canSelectReportActions = computed(
    () => arePermissionsReady.value && Boolean(selectedPetugasId.value),
);
watch(
    arePermissionsReady,
    (ready) => {
        if (
            ready &&
            !selectedPetugasId.value &&
            !showPrePermissionIntroModal.value &&
            !showLocationPermissionModal.value
        ) {
            showSelectPetugasModal.value = true;
        }
    },
    { immediate: true },
);
const isAnyPermissionBlockedByBrowser = computed(
    () =>
        (locationBlockedByBrowser.value && liveLocation.value.status !== "active") ||
        (cameraBlockedByBrowser.value && cameraPermission.value.status === "denied"),
);

let geoWatchId = null;
let geoHeartbeatTimer = null;
let geoRetryTimer = null;
let geoPermissionStatus = null;
let camPermissionStatus = null;
let autoRepromptedOnDenied = false;
let hasTriggeredInitialCameraProbe = false;

const geoOptions = {
    enableHighAccuracy: true,
    timeout: 15000,
    maximumAge: 0,
};

function syncPermissionGateVisibility() {
    const locNeedsAction =
        liveLocation.value.status === "denied" ||
        (liveLocation.value.status === "error" && liveLocation.value.latitude === null);
    const camNeedsAction = cameraPermission.value.status === "denied";
    showLocationPermissionModal.value = locNeedsAction || camNeedsAction;
}

function syncLiveLocationToForms(lat = liveLocation.value.latitude, lng = liveLocation.value.longitude) {
    if (lat === null || lat === undefined || lng === null || lng === undefined) return;
    formPengecekan.value.latitude = lat;
    formPengecekan.value.longitude = lng;
    formKeluarJaga.value.latitude = lat;
    formKeluarJaga.value.longitude = lng;
    formKeluarJaga.value.lat_awal = lat;
    formKeluarJaga.value.lng_awal = lng;
    formKeluarJaga.value.lat_tujuan = lat;
    formKeluarJaga.value.lng_tujuan = lng;
    formSedangDiluar.value.latitude = lat;
    formSedangDiluar.value.longitude = lng;
    formSerahTerima.value.latitude = lat;
    formSerahTerima.value.longitude = lng;
    formKembaliJaga.value.latitude = lat;
    formKembaliJaga.value.longitude = lng;
    formKlarifikasi.value.latitude = lat;
    formKlarifikasi.value.longitude = lng;
}

function ensureInitialCameraProbe() {
    if (hasTriggeredInitialCameraProbe) return;
    hasTriggeredInitialCameraProbe = true;
    probeCameraPermission({ forceGetUserMedia: false });
}

async function probeCameraPermission({ forceGetUserMedia = false } = {}) {
    if (typeof navigator === "undefined" || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        cameraPermission.value = {
            status: "unavailable",
            errorMessage: "Browser tidak mendukung akses kamera langsung.",
        };
        syncPermissionGateVisibility();
        return;
    }

    isCheckingCamera.value = true;
    try {
        if (!forceGetUserMedia && navigator.permissions?.query) {
            try {
                const st = await navigator.permissions.query({ name: "camera" });
                if (st.state === "granted") {
                    cameraPermission.value = { status: "active", errorMessage: "" };
                    cameraBlockedByBrowser.value = false;
                    syncPermissionGateVisibility();
                    return;
                }
                if (st.state === "denied") {
                    cameraPermission.value = {
                        status: "denied",
                        errorMessage: "Izin akses kamera diblokir di browser. Aktifkan izin Kamera agar foto dokumentasi dapat diambil.",
                    };
                    cameraBlockedByBrowser.value = true;
                    syncPermissionGateVisibility();
                    return;
                }
            } catch {
                // Safari/browser lain mungkin tidak mendukung query({ name: 'camera' })
            }
        }

        const stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: "user" } },
            audio: false,
        });
        stream.getTracks().forEach((t) => t.stop());
        cameraPermission.value = { status: "active", errorMessage: "" };
        cameraBlockedByBrowser.value = false;
    } catch (err) {
        const name = String(err?.name || "");
        if (name === "NotFoundError" || name === "DevicesNotFoundError") {
            cameraPermission.value = {
                status: "unavailable",
                errorMessage: "Perangkat kamera tidak terdeteksi.",
            };
            cameraBlockedByBrowser.value = false;
        } else if (
            name === "NotAllowedError" ||
            name === "PermissionDeniedError" ||
            name === "SecurityError" ||
            name === "AbortError"
        ) {
            let blockedPersistently = false;
            if (navigator.permissions?.query) {
                try {
                    const st = await navigator.permissions.query({ name: "camera" });
                    blockedPersistently = st.state === "denied";
                } catch {
                    blockedPersistently = true;
                }
            } else {
                blockedPersistently = true;
            }
            cameraBlockedByBrowser.value = blockedPersistently;
            cameraPermission.value = {
                status: "denied",
                errorMessage: blockedPersistently
                    ? "Izin kamera ditolak/diblokir oleh browser. Aktifkan izin Kamera di pengaturan situs browser lalu coba lagi."
                    : "Izin kamera belum diberikan. Izinkan akses kamera saat diminta browser.",
            };
        } else {
            cameraPermission.value = {
                status: "error",
                errorMessage: err?.message || "Gagal memeriksa akses kamera.",
            };
        }
    } finally {
        isCheckingCamera.value = false;
        syncPermissionGateVisibility();
    }
}

function handleGeoSuccess(pos) {
    const lat = Number(pos.coords.latitude.toFixed(7));
    const lng = Number(pos.coords.longitude.toFixed(7));
    const acc = pos.coords.accuracy ? Math.round(pos.coords.accuracy) : null;

    liveLocation.value = {
        latitude: lat,
        longitude: lng,
        accuracy: acc,
        updatedAt: Date.now(),
        status: "active",
        errorCode: null,
        errorMessage: "",
    };
    isLocating.value = false;
    autoRepromptedOnDenied = false;
    locationBlockedByBrowser.value = false;
    if (geoRetryTimer) {
        clearTimeout(geoRetryTimer);
        geoRetryTimer = null;
    }
    syncLiveLocationToForms(lat, lng);
    syncPermissionGateVisibility();
    ensureInitialCameraProbe();
}

function handleGeoError(err) {
    isLocating.value = false;
    const code = err?.code || 0;
    liveLocation.value.errorCode = code;

    if (code === 1) {
        liveLocation.value.status = "denied";
        liveLocation.value.errorMessage =
            "Izin akses lokasi ditolak pada browser. Lapor Keamanan mewajibkan akses lokasi aktif terus-menerus.";

        if (navigator.permissions?.query) {
            navigator.permissions
                .query({ name: "geolocation" })
                .then((st) => {
                    locationBlockedByBrowser.value = st.state === "denied";
                    if (st.state === "prompt" && !autoRepromptedOnDenied) {
                        autoRepromptedOnDenied = true;
                        setTimeout(() => {
                            navigator.geolocation.getCurrentPosition(
                                handleGeoSuccess,
                                () => {
                                    syncPermissionGateVisibility();
                                },
                                geoOptions,
                            );
                        }, 400);
                    }
                    syncPermissionGateVisibility();
                    ensureInitialCameraProbe();
                })
                .catch(() => {
                    locationBlockedByBrowser.value = true;
                    syncPermissionGateVisibility();
                    ensureInitialCameraProbe();
                });
        } else {
            locationBlockedByBrowser.value = true;
            syncPermissionGateVisibility();
            ensureInitialCameraProbe();
        }
        return;
    }

    if (liveLocation.value.latitude === null || liveLocation.value.longitude === null) {
        liveLocation.value.status = "error";
        liveLocation.value.errorMessage =
            code === 2
                ? "Sinyal GPS perangkat tidak tersedia. Pastikan GPS / Layanan Lokasi HP Anda sudah menyala."
                : "Waktu pencarian sinyal GPS habis. Pastikan GPS / Layanan Lokasi HP aktif dan coba lagi.";

        if (!geoRetryTimer) {
            geoRetryTimer = setTimeout(() => {
                geoRetryTimer = null;
                fetchSingleGeoPosition();
            }, 3500);
        }
    }
    syncPermissionGateVisibility();
    ensureInitialCameraProbe();
}

function fetchSingleGeoPosition() {
    if (typeof navigator === "undefined" || !navigator.geolocation) return;
    isLocating.value = true;
    navigator.geolocation.getCurrentPosition(handleGeoSuccess, handleGeoError, geoOptions);
}

function restartGeoWatcher() {
    if (typeof navigator === "undefined" || !navigator.geolocation) return;
    if (geoWatchId !== null) {
        navigator.geolocation.clearWatch(geoWatchId);
        geoWatchId = null;
    }
    geoWatchId = navigator.geolocation.watchPosition(
        handleGeoSuccess,
        handleGeoError,
        geoOptions,
    );
}

function startRealtimeLocationTracking() {
    if (typeof navigator === "undefined" || !navigator.geolocation) {
        liveLocation.value.status = "error";
        liveLocation.value.errorMessage =
            "Browser atau perangkat HP Anda tidak mendukung deteksi GPS lokasi.";
        syncPermissionGateVisibility();
        ensureInitialCameraProbe();
        return;
    }

    if (navigator.permissions?.query) {
        navigator.permissions
            .query({ name: "geolocation" })
            .then((status) => {
                geoPermissionStatus = status;
                if (status.state === "denied") {
                    liveLocation.value.status = "denied";
                    locationBlockedByBrowser.value = true;
                    liveLocation.value.errorMessage =
                        "Izin akses lokasi sedang diblokir di pengaturan situs browser HP Anda.";
                    syncPermissionGateVisibility();
                }
                status.onchange = () => {
                    if (status.state === "granted" || status.state === "prompt") {
                        autoRepromptedOnDenied = false;
                        locationBlockedByBrowser.value = false;
                        fetchSingleGeoPosition();
                        restartGeoWatcher();
                    } else if (status.state === "denied") {
                        liveLocation.value.status = "denied";
                        locationBlockedByBrowser.value = true;
                        syncPermissionGateVisibility();
                    }
                };
            })
            .catch(() => {});

        navigator.permissions
            .query({ name: "camera" })
            .then((status) => {
                camPermissionStatus = status;
                if (status.state === "granted") {
                    cameraPermission.value = { status: "active", errorMessage: "" };
                    cameraBlockedByBrowser.value = false;
                } else if (status.state === "denied") {
                    cameraPermission.value = {
                        status: "denied",
                        errorMessage: "Izin kamera sedang diblokir di pengaturan situs browser HP Anda.",
                    };
                    cameraBlockedByBrowser.value = true;
                    syncPermissionGateVisibility();
                }
                status.onchange = () => {
                    if (status.state === "granted") {
                        cameraPermission.value = { status: "active", errorMessage: "" };
                        cameraBlockedByBrowser.value = false;
                        syncPermissionGateVisibility();
                    } else if (status.state === "prompt") {
                        cameraBlockedByBrowser.value = false;
                        probeCameraPermission({ forceGetUserMedia: false });
                    } else if (status.state === "denied") {
                        cameraPermission.value = {
                            status: "denied",
                            errorMessage: "Izin kamera ditolak pada browser.",
                        };
                        cameraBlockedByBrowser.value = true;
                        syncPermissionGateVisibility();
                    }
                };
            })
            .catch(() => {});
    }

    fetchSingleGeoPosition();
    restartGeoWatcher();

    if (geoHeartbeatTimer) clearInterval(geoHeartbeatTimer);
    geoHeartbeatTimer = setInterval(() => {
        const lastUpdate = liveLocation.value.updatedAt || 0;
        const staleMs = Date.now() - lastUpdate;
        if (liveLocation.value.status === "active" && staleMs >= 12000) {
            fetchSingleGeoPosition();
        } else if (liveLocation.value.status === "denied" && navigator.permissions?.query) {
            navigator.permissions
                .query({ name: "geolocation" })
                .then((st) => {
                    if (st.state === "granted" || st.state === "prompt") {
                        locationBlockedByBrowser.value = false;
                        fetchSingleGeoPosition();
                        restartGeoWatcher();
                    }
                })
                .catch(() => {});
        }
        if (cameraPermission.value.status === "denied" && navigator.permissions?.query) {
            navigator.permissions
                .query({ name: "camera" })
                .then((st) => {
                    if (st.state === "granted") {
                        cameraPermission.value = { status: "active", errorMessage: "" };
                        cameraBlockedByBrowser.value = false;
                        syncPermissionGateVisibility();
                    } else if (st.state === "prompt") {
                        cameraBlockedByBrowser.value = false;
                        probeCameraPermission({ forceGetUserMedia: false });
                    }
                })
                .catch(() => {});
        }
    }, 10000);
}

function stopRealtimeLocationTracking() {
    if (typeof navigator !== "undefined" && navigator.geolocation && geoWatchId !== null) {
        navigator.geolocation.clearWatch(geoWatchId);
        geoWatchId = null;
    }
    if (geoHeartbeatTimer) {
        clearInterval(geoHeartbeatTimer);
        geoHeartbeatTimer = null;
    }
    if (geoRetryTimer) {
        clearTimeout(geoRetryTimer);
        geoRetryTimer = null;
    }
    if (geoPermissionStatus) {
        geoPermissionStatus.onchange = null;
        geoPermissionStatus = null;
    }
    if (camPermissionStatus) {
        camPermissionStatus.onchange = null;
        camPermissionStatus = null;
    }
}

function handleWindowLocationRecheck() {
    if (showPrePermissionIntroModal.value) return;
    if (typeof document !== "undefined" && document.visibilityState === "hidden") {
        return;
    }
    if (
        liveLocation.value.status !== "active" ||
        liveLocation.value.latitude === null ||
        Date.now() - (liveLocation.value.updatedAt || 0) > 10000
    ) {
        fetchSingleGeoPosition();
        restartGeoWatcher();
    }
    if (cameraPermission.value.status === "denied" || cameraPermission.value.status === "error") {
        probeCameraPermission({ forceGetUserMedia: false });
    }
}

function retryMandatoryLocationPermission() {
    if (typeof navigator === "undefined" || !navigator.geolocation) {
        liveLocation.value.status = "error";
        liveLocation.value.errorMessage =
            "Perangkat Anda tidak mendukung fitur GPS.";
        syncPermissionGateVisibility();
        return;
    }

    const needLocation = liveLocation.value.status !== "active" || liveLocation.value.latitude === null;
    const needCamera = cameraPermission.value.status === "denied" || cameraPermission.value.status === "error" || cameraPermission.value.status === "initializing";

    if (needLocation) {
        isLocating.value = true;
        autoRepromptedOnDenied = false;
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                handleGeoSuccess(pos);
                restartGeoWatcher();
                if (needCamera) {
                    probeCameraPermission({ forceGetUserMedia: true });
                }
            },
            (err) => {
                isLocating.value = false;
                liveLocation.value.errorCode = err?.code || 0;
                if (err?.code === 1) {
                    liveLocation.value.status = "denied";
                    locationBlockedByBrowser.value = true;
                    liveLocation.value.errorMessage =
                        "Browser memblokir dialog izin lokasi karena sebelumnya ditolak.";
                } else {
                    liveLocation.value.status = "error";
                    liveLocation.value.errorMessage =
                        err?.message ||
                        "GPS belum merespons. Pastikan Layanan Lokasi (GPS) HP aktif lalu coba lagi.";
                }
                syncPermissionGateVisibility();
                if (needCamera) {
                    probeCameraPermission({ forceGetUserMedia: true });
                }
            },
            geoOptions,
        );
    } else if (needCamera) {
        probeCameraPermission({ forceGetUserMedia: true });
    } else {
        syncPermissionGateVisibility();
    }
}

function ensureLiveLocationReady() {
    syncLiveLocationToForms();
    const locOk = liveLocation.value.latitude !== null && liveLocation.value.longitude !== null;
    const camOk = cameraPermission.value.status !== "denied";
    if (locOk && camOk) {
        return true;
    }
    retryMandatoryLocationPermission();
    showLocationPermissionModal.value = true;
    return false;
}

function handleRefreshPermissions() {
    retryMandatoryLocationPermission();
    setTimeout(() => {
        if (showLocationPermissionModal.value && typeof window !== "undefined") {
            isAllowingUnload = true;
            window.location.reload();
        }
    }, 600);
}

async function initPermissionsFlow() {
    let geoState = "prompt";
    let camState = "prompt";

    if (typeof navigator !== "undefined" && navigator.permissions?.query) {
        try {
            const gs = await navigator.permissions.query({ name: "geolocation" });
            geoState = gs.state;
        } catch {
            geoState = "prompt";
        }
        try {
            const cs = await navigator.permissions.query({ name: "camera" });
            camState = cs.state;
        } catch {
            camState = geoState === "granted" ? "unknown_granted_geo" : "prompt";
        }
    }

    if (geoState === "denied" || camState === "denied") {
        hasAcceptedPrePermissionIntro.value = true;
        startRealtimeLocationTracking();
        return;
    }

    if (geoState === "granted" && (camState === "granted" || camState === "unknown_granted_geo")) {
        hasAcceptedPrePermissionIntro.value = true;
        startRealtimeLocationTracking();
        return;
    }

    showPrePermissionIntroModal.value = true;
}

function handleAcceptPrePermissionIntro() {
    showPrePermissionIntroModal.value = false;
    hasAcceptedPrePermissionIntro.value = true;
    startRealtimeLocationTracking();
}

// Hitung Jarak Geodesik (Haversine) dari Titik Koordinat Pengguna ke SPPG
function getDistanceFromSppg(lat, lng) {
    if (!lat || !lng) return null;
    const sppgLat = props.unitSppg?.latitude
        ? Number(props.unitSppg.latitude)
        : null;
    const sppgLng = props.unitSppg?.longitude
        ? Number(props.unitSppg.longitude)
        : null;
    if (
        sppgLat === null ||
        sppgLng === null ||
        isNaN(sppgLat) ||
        isNaN(sppgLng)
    )
        return null;

    const latNum = Number(lat);
    const lngNum = Number(lng);
    if (isNaN(latNum) || isNaN(lngNum)) return null;

    const R = 6371000; // Radius bumi dalam meter
    const toRad = (deg) => (deg * Math.PI) / 180;
    const dLat = toRad(latNum - sppgLat);
    const dLng = toRad(lngNum - sppgLng);
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(toRad(sppgLat)) *
            Math.cos(toRad(latNum)) *
            Math.sin(dLng / 2) *
            Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    const distanceMeter = Math.round(R * c);

    if (distanceMeter >= 1000) {
        const km = (distanceMeter / 1000).toFixed(2).replace(".", ",");
        return `${km} km`;
    }
    return `${distanceMeter} m`;
}

// Status pengiriman
const isSubmitting = ref(false);
const submitSuccess = ref(false);
const successText = ref("");

// Helper Parser Multi-Jabatan (Sinkron dengan Rekap Bonus)
function parseJabatanList(str) {
    if (!str || str === "-") return [];
    if (Array.isArray(str)) return str;
    const normalized = String(str)
        .replace(/\(a\.k\.a\.?\s*([^)]+)\)/gi, ", $1")
        .replace(/\ba\.k\.a\.?\s+/gi, ", ")
        .replace(/\((Koordinator[^)]*)\)/gi, ", $1")
        .replace(/\bKoordinator\s*[12]\b/gi, "Koordinator");
    const parts = normalized.split(/[,&/]/);
    return parts
        .map((s) => s.trim().replace(/^[\s()]+|[\s()]+$/g, ""))
        .filter(Boolean);
}

function formatPetugasJabatan(str) {
    const list = parseJabatanList(str);
    return list.length ? list.join(", ") : "Petugas SPPG";
}

function formatWaktuWita(val) {
    if (!val) return "-";
    const clean = String(val).replace(/\s*WITA/gi, "").trim();
    return clean ? `${clean} WITA` : "-";
}

function getJabatanBadgeClass(jabatan) {
    if (!jabatan) return "bg-slate-100 text-slate-700 border-slate-200";
    const j = jabatan.toLowerCase();
    if (j.includes("kepala sppg")) return "bg-emerald-50 text-emerald-700 border-emerald-200 font-semibold";
    if (j.includes("pengawas gizi") || j.includes("pengawas keuangan") || j.includes("plog") || j.includes("plok")) return "bg-teal-50 text-teal-700 border-teal-200 font-semibold";
    if (j.includes("lapangan")) return "bg-blue-50 text-blue-700 border-blue-200";
    if (j === "koordinator" || j.startsWith("koordinator ")) return "bg-sky-100 text-sky-800 border-sky-300 font-semibold";
    if (j.includes("chef") || j.includes("koki")) return "bg-amber-50 text-amber-700 border-amber-200";
    if (j.includes("pengolahan") || j.includes("masak")) return "bg-orange-50 text-orange-700 border-orange-200";
    if (j.includes("persiapan") || j.includes("potong")) return "bg-yellow-50 text-yellow-800 border-yellow-200";
    if (j.includes("pemorsian") || j.includes("packing") || j.includes("pengemasan")) return "bg-indigo-50 text-indigo-700 border-indigo-200";
    if (j.includes("pengemudi") || j.includes("distribusi") || j.includes("driver") || j.includes("kurir")) return "bg-cyan-50 text-cyan-800 border-cyan-200";
    if (j.includes("cuci")) return "bg-teal-50 text-teal-700 border-teal-200";
    if (j.includes("admin") || j.includes("administrasi")) return "bg-indigo-50 text-indigo-700 border-indigo-200";
    if (j.includes("kebersihan") || j.includes("cleaning")) return "bg-purple-50 text-purple-700 border-purple-200";
    if (j.includes("keamanan") || j.includes("security")) return "bg-rose-50 text-rose-700 border-rose-200";
    return "bg-slate-50 text-slate-700 border-slate-200";
}

// Handler Khusus Kendala Petugas/Relawan
function onRelawanPetugasChange(it, idx) {
    const found = props.petugasSppgAktif.find((p) => p.id === it.petugas_id);
    if (found) {
        it.petugas_nama = found.nama;
        it.petugas_jabatan = formatPetugasJabatan(found.jabatan);
        syncRelawanUraian(it);
    }
    clearErrorPengecekan("relawan_petugas");
}

function syncRelawanUraian(it) {
    if (!it.petugas_nama) {
        it.uraian = it.catatan?.trim() || "";
        return;
    }
    const identitas = `${it.petugas_nama} - ${it.petugas_jabatan || "Petugas SPPG"}`;
    if (it.catatan?.trim()) {
        it.uraian = `${identitas}: ${it.catatan.trim()}`;
    } else {
        it.uraian = identitas;
    }
}

// Validasi Form Pengecekan Tanpa Alert (Arahkan Scroll & Tandai Merah)
function validatePengecekan() {
    const errs = {};
    let firstErrorElementId = null;

    if (!formPengecekan.value.petugas_id) {
        errs.petugas_id = "Nama Petugas Jaga wajib dipilih!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-pengecekan-petugas";
    }

    if (!formPengecekan.value.cuaca) {
        errs.cuaca = "Kondisi cuaca saat pengecekan wajib dipilih!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-pengecekan-cuaca";
    }

    formPengecekan.value.pengecekan_umum.forEach((item, idx) => {
        if (!item.status) {
            errs["umum_" + idx] = `Status ${item.label} wajib dipilih!`;
            if (!firstErrorElementId)
                firstErrorElementId = "field-pengecekan-umum-" + idx;
        } else if (item.key === "relawan" && item.status === "Ada") {
            if (!item.petugas_id) {
                errs.relawan_petugas =
                    "Nama Petugas SPPG yang terkendala wajib dipilih!";
                if (!firstErrorElementId)
                    firstErrorElementId = "field-relawan-petugas";
            }
            if (!item.catatan?.trim()) {
                errs["umum_uraian_" + idx] =
                    "Kendala / catatan untuk petugas tersebut wajib diisi!";
                if (!firstErrorElementId)
                    firstErrorElementId = "field-pengecekan-umum-uraian-" + idx;
            }
        } else if (
            (item.status === "Tidak Aman" || item.status === "Ada") &&
            !item.uraian?.trim()
        ) {
            errs["umum_uraian_" + idx] =
                `Uraian untuk ${item.label} wajib diisi karena berstatus ${item.status}!`;
            if (!firstErrorElementId)
                firstErrorElementId = "field-pengecekan-umum-uraian-" + idx;
        }
    });

    formPengecekan.value.lingkungan_kerja.forEach((item, idx) => {
        if (!item.status) {
            errs["lingkungan_" + idx] =
                `Status area "${item.label}" belum dipilih!`;
            if (!firstErrorElementId)
                firstErrorElementId = "field-pengecekan-lingkungan-" + idx;
        } else if (item.status === "Tidak Aman" && !item.uraian?.trim()) {
            errs["lingkungan_uraian_" + idx] =
                `Uraian masalah di area "${item.label}" wajib diisi!`;
            if (!firstErrorElementId)
                firstErrorElementId =
                    "field-pengecekan-lingkungan-uraian-" + idx;
        }
    });

    if (!formPengecekan.value.catatan_tambahan?.trim()) {
        errs.catatan_tambahan = "Catatan Tambahan wajib diisi!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-pengecekan-catatan-tambahan";
    }

    if (!formPengecekan.value.lokasi_nama?.trim()) {
        errs.lokasi_nama = "Tempat Posisi Pengecekan Terakhir wajib diisi!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-pengecekan-tempat";
    }

    if (!formPengecekan.value.foto) {
        errs.foto =
            "Dokumentasi foto langsung dari kamera wajib diambil (maks. 100 KB)!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-pengecekan-foto";
    }

    errorsPengecekan.value = errs;

    if (firstErrorElementId) {
        scrollToElement(firstErrorElementId);
        return false;
    }
    if (!ensureLiveLocationReady()) {
        return false;
    }
    return true;
}

// Buka Modal Konfirmasi Sebelum Kirim Laporan Pengecekan
function handleKirimPengecekanClick() {
    if (validatePengecekan()) {
        showConfirmKirimPengecekanModal.value = true;
    }
}

// Eksekusi Submit Laporan Pengecekan
function executeSubmitPengecekan() {
    if (!ensureLiveLocationReady()) {
        showConfirmKirimPengecekanModal.value = false;
        return;
    }
    showConfirmKirimPengecekanModal.value = false;
    isSubmitting.value = true;

    const payload = {
        petugas_id: formPengecekan.value.petugas_id,
        lokasi_nama: formPengecekan.value.lokasi_nama
            ? formPengecekan.value.lokasi_nama.trim()
            : null,
        latitude: liveLocation.value.latitude ?? formPengecekan.value.latitude,
        longitude: liveLocation.value.longitude ?? formPengecekan.value.longitude,
        foto: formPengecekan.value.foto,
        data_pengecekan: {
            cuaca: formPengecekan.value.cuaca,
            pengecekan_umum: formPengecekan.value.pengecekan_umum,
            lingkungan_kerja: formPengecekan.value.lingkungan_kerja,
            catatan_tambahan: formPengecekan.value.catatan_tambahan,
            tempat_posisi: formPengecekan.value.lokasi_nama
                ? formPengecekan.value.lokasi_nama.trim()
                : null,
        },
    };

    router.post(
        route("keamanan.public-store-jam", { token: props.token }),
        payload,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                submitSuccess.value = true;
                confirmedExtraReportForSession.value = null;
                waitingNextSessionInterval.value = null;
                successText.value = `Laporan Pengecekan untuk rentang ${currentActiveInterval.value} telah berhasil disimpan dan otomatis masuk ke Buku Mutasi Keamanan SPPG!`;
            },
            onError: (err) => {
                isSubmitting.value = false;
                locationErrorMessage.value =
                    Object.values(err)[0] || "Terjadi kesalahan saat mengirim.";
                showLocationErrorModal.value = true;
            },
        },
    );
}

function clearFormPengecekanFields() {
    submitSuccess.value = false;
    errorsPengecekan.value = {};
    formPengecekan.value.petugas_id = selectedPetugasId.value || null;
    formPengecekan.value.cuaca = null;
    formPengecekan.value.pengecekan_umum = JSON.parse(
        JSON.stringify(DEFAULT_PENGECEKAN_UMUM),
    );
    formPengecekan.value.lingkungan_kerja = createDefaultLingkunganKerja();
    formPengecekan.value.catatan_tambahan = "";
    formPengecekan.value.lokasi_nama = "";
    formPengecekan.value.latitude = liveLocation.value.latitude;
    formPengecekan.value.longitude = liveLocation.value.longitude;
    formPengecekan.value.foto = null;
}

// Reset Laporan Pengecekan untuk input jam berikutnya
function resetPengecekan() {
    clearFormPengecekanFields();
    evaluateActiveSessionReminder();
}

function resetKeluarJaga() {
    submitSuccess.value = false;
    errorsKeluarJaga.value = {};
    formKeluarJaga.value.petugas_id = selectedPetugasId.value || null;
    formKeluarJaga.value.lokasi_tujuan = "";
    formKeluarJaga.value.keperluan = "";
    formKeluarJaga.value.foto = null;
    syncLiveLocationToForms();
}

// Validasi Form Keluar Jaga Tanpa Alert (Arahkan Scroll & Tandai Merah)
function validateKeluarJaga() {
    const errs = {};
    let firstErrorElementId = null;

    if (!formKeluarJaga.value.petugas_id) {
        errs.petugas_id = "Nama Petugas Jaga wajib dipilih!";
        if (!firstErrorElementId) firstErrorElementId = "field-keluar-petugas";
    }
    if (
        !formKeluarJaga.value.lokasi_tujuan ||
        !formKeluarJaga.value.lokasi_tujuan.trim()
    ) {
        errs.lokasi_tujuan = "Tempat Tujuan Ijin wajib diisi!";
        if (!firstErrorElementId) firstErrorElementId = "field-keluar-tujuan";
    }
    if (
        !formKeluarJaga.value.keperluan ||
        !formKeluarJaga.value.keperluan.trim()
    ) {
        errs.keperluan = "Keperluan Ijin Keluar wajib diisi!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-keluar-keperluan";
    }
    if (!formKeluarJaga.value.foto) {
        errs.foto =
            "Dokumentasi foto langsung dari kamera wajib diambil (maks. 100 KB)!";
        if (!firstErrorElementId) firstErrorElementId = "field-keluar-foto";
    }

    errorsKeluarJaga.value = errs;

    if (firstErrorElementId) {
        scrollToElement(firstErrorElementId);
        return false;
    }
    if (!ensureLiveLocationReady()) {
        return false;
    }
    return true;
}

// Buka Modal Konfirmasi Sebelum Kirim Laporan Keluar Jaga
function handleKirimKeluarJagaClick() {
    if (validateKeluarJaga()) {
        showConfirmKirimKeluarModal.value = true;
    }
}

// Eksekusi Submit Laporan Keluar Jaga
function executeSubmitKeluarJaga() {
    if (!ensureLiveLocationReady()) {
        showConfirmKirimKeluarModal.value = false;
        return;
    }
    showConfirmKirimKeluarModal.value = false;
    isSubmitting.value = true;

    const currentLat = liveLocation.value.latitude ?? formKeluarJaga.value.latitude;
    const currentLng = liveLocation.value.longitude ?? formKeluarJaga.value.longitude;
    formKeluarJaga.value.latitude = currentLat;
    formKeluarJaga.value.longitude = currentLng;
    formKeluarJaga.value.lat_awal = currentLat;
    formKeluarJaga.value.lat_tujuan = currentLat;
    formKeluarJaga.value.lng_awal = currentLng;
    formKeluarJaga.value.lng_tujuan = currentLng;
    formKeluarJaga.value.lat_kembali = null;
    formKeluarJaga.value.lng_kembali = null;

    router.post(
        route("keamanan.public-store-izin", { token: props.token }),
        {
            petugas_id: formKeluarJaga.value.petugas_id,
            lokasi_tujuan: formKeluarJaga.value.lokasi_tujuan,
            keperluan: formKeluarJaga.value.keperluan,
            latitude: currentLat,
            longitude: currentLng,
            lat_awal: currentLat,
            lng_awal: currentLng,
            lat_tujuan: currentLat,
            lng_tujuan: currentLng,
            foto: formKeluarJaga.value.foto,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                submitSuccess.value = true;
                successText.value = `Laporan Keluar Jaga atas nama petugas berhasil dikirim ke Buku Mutasi!`;
                errorsKeluarJaga.value = {};
                formKeluarJaga.value.petugas_id = null;
                formKeluarJaga.value.lokasi_tujuan = "";
                formKeluarJaga.value.keperluan = "";
                formKeluarJaga.value.foto = null;
                syncLiveLocationToForms();
                activeMode.value = "pengecekan";
            },
            onError: (err) => {
                isSubmitting.value = false;
                locationErrorMessage.value =
                    Object.values(err)[0] ||
                    "Terjadi kesalahan saat menyimpan.";
                showLocationErrorModal.value = true;
            },
        },
    );
}

// Validasi Form Sedang Diluar (1. Nama Petugas, 2. Titik Lokasi Pengecekan Terakhir)
function validateSedangDiluar() {
    const errs = {};
    let firstErrorElementId = null;

    if (!formSedangDiluar.value.petugas_id) {
        errs.petugas_id = "Nama Petugas Keamanan wajib dipilih!";
        if (!firstErrorElementId) firstErrorElementId = "field-sedang-petugas";
    }
    if (
        !formSedangDiluar.value.lokasi_nama ||
        !formSedangDiluar.value.lokasi_nama.trim()
    ) {
        errs.lokasi_nama = "Tempat Posisi Pengecekan Terakhir wajib diisi!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-sedang-lokasi-nama";
    }
    if (!formSedangDiluar.value.foto) {
        errs.foto =
            "Dokumentasi foto langsung dari kamera wajib diambil (maks. 100 KB)!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-sedang-foto";
    }

    errorsSedangDiluar.value = errs;

    if (firstErrorElementId) {
        scrollToElement(firstErrorElementId);
        return false;
    }
    if (!ensureLiveLocationReady()) {
        return false;
    }
    return true;
}

// Buka Modal Konfirmasi Sebelum Kirim Laporan Sedang Diluar
function handleKirimSedangDiluarClick() {
    if (validateSedangDiluar()) {
        showConfirmSedangDiluarModal.value = true;
    }
}

// Eksekusi Submit Laporan Sedang Diluar
function executeSubmitSedangDiluar() {
    if (!ensureLiveLocationReady()) {
        showConfirmSedangDiluarModal.value = false;
        return;
    }
    showConfirmSedangDiluarModal.value = false;
    isSubmitting.value = true;
    syncLiveLocationToForms();

    router.post(
        route("keamanan.public-store-sedang-diluar", { token: props.token }),
        {
            ...formSedangDiluar.value,
            latitude: liveLocation.value.latitude ?? formSedangDiluar.value.latitude,
            longitude: liveLocation.value.longitude ?? formSedangDiluar.value.longitude,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                submitSuccess.value = true;
                const pet = props.petugasKeamanan.find(
                    (p) => p.id === formSedangDiluar.value.petugas_id,
                );
                successText.value = `Laporan Sedang Diluar atas nama ${pet ? pet.nama : "petugas"} berhasil dikirim ke Buku Mutasi!`;
                resetSedangDiluar();
                window.scrollTo({ top: 0, behavior: "smooth" });
            },
            onError: (err) => {
                isSubmitting.value = false;
                locationErrorMessage.value =
                    Object.values(err)[0] ||
                    "Terjadi kesalahan saat menyimpan laporan sedang diluar.";
                showLocationErrorModal.value = true;
            },
        },
    );
}

function resetSedangDiluar() {
    formSedangDiluar.value = {
        petugas_id: selectedPetugasId.value || null,
        lokasi_nama: "",
        latitude: liveLocation.value.latitude,
        longitude: liveLocation.value.longitude,
        foto: null,
    };
    errorsSedangDiluar.value = {
        petugas_id: "",
        lokasi_nama: "",
        lokasi: "",
        foto: "",
    };
}

// Validasi Form Kembali Jaga (1. Petugas, 2. Tempat Posisi, 3. Titik Lokasi)
function validateKembaliJaga() {
    const errs = {};
    let firstErrorElementId = null;

    if (!formKembaliJaga.value.petugas_id) {
        errs.petugas_id = "Nama Petugas Jaga wajib dipilih!";
        if (!firstErrorElementId) firstErrorElementId = "field-kembali-petugas";
    }
    if (
        !formKembaliJaga.value.lokasi_nama ||
        !formKembaliJaga.value.lokasi_nama.trim()
    ) {
        errs.lokasi_nama = "Tempat Posisi Pengecekan Terakhir wajib diisi!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-kembali-lokasi-nama";
    }
    if (!formKembaliJaga.value.foto) {
        errs.foto =
            "Dokumentasi foto langsung dari kamera wajib diambil (maks. 100 KB)!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-kembali-foto";
    }

    errorsKembaliJaga.value = errs;

    if (firstErrorElementId) {
        scrollToElement(firstErrorElementId);
        return false;
    }
    if (!ensureLiveLocationReady()) {
        return false;
    }
    return true;
}

// Buka Modal Konfirmasi Sebelum Kirim Laporan Kembali Jaga
function handleKirimKembaliJagaClick() {
    if (validateKembaliJaga()) {
        showConfirmKembaliJagaModal.value = true;
    }
}

// Eksekusi Submit Laporan Kembali Jaga
function executeSubmitKembaliJaga() {
    if (!ensureLiveLocationReady()) {
        showConfirmKembaliJagaModal.value = false;
        return;
    }
    showConfirmKembaliJagaModal.value = false;
    isSubmitting.value = true;
    syncLiveLocationToForms();

    router.post(
        route("keamanan.public-store-kembali-jaga", { token: props.token }),
        {
            ...formKembaliJaga.value,
            latitude: liveLocation.value.latitude ?? formKembaliJaga.value.latitude,
            longitude: liveLocation.value.longitude ?? formKembaliJaga.value.longitude,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                submitSuccess.value = true;
                const pet = props.petugasKeamanan.find(
                    (p) => p.id === formKembaliJaga.value.petugas_id,
                );
                successText.value = `Laporan Kembali Jaga atas nama ${pet ? pet.nama : "petugas"} berhasil dikirim ke Buku Mutasi!`;
                resetKembaliJaga();
                window.scrollTo({ top: 0, behavior: "smooth" });
            },
            onError: (err) => {
                isSubmitting.value = false;
                locationErrorMessage.value =
                    Object.values(err)[0] ||
                    "Terjadi kesalahan saat menyimpan laporan Kembali Jaga.";
                showLocationErrorModal.value = true;
            },
        },
    );
}

// Konfirmasi Petugas Kembali ke Penjagaan
function handleKembaliClick(iz) {
    if (!formKembaliIzinFotos.value?.[iz.id]) {
        errorsKembaliIzinFoto.value = {
            ...errorsKembaliIzinFoto.value,
            [iz.id]: "Dokumentasi foto langsung dari kamera saat kembali wajib diambil (maks. 100 KB)!",
        };
        scrollToElement(`field-kembali-izin-foto-${iz.id}`);
        return;
    }
    if (!ensureLiveLocationReady()) {
        return;
    }
    pendingKembaliIzin.value = iz;
    showConfirmKembaliModal.value = true;
}

function executeSubmitKembali() {
    if (!pendingKembaliIzin.value) return;
    if (!ensureLiveLocationReady()) {
        showConfirmKembaliModal.value = false;
        return;
    }
    const iz = pendingKembaliIzin.value;
    const fotoFile = formKembaliIzinFotos.value?.[iz.id] || null;
    showConfirmKembaliModal.value = false;
    isSubmitting.value = true;

    router.post(
        route("keamanan.public-kembali-izin", {
            token: props.token,
            id: iz.id,
        }),
        {
            _method: "put",
            lokasi_kembali: "Pos Penjagaan SPPG",
            lat_kembali: liveLocation.value.latitude ?? formKeluarJaga.value.lat_kembali,
            lng_kembali: liveLocation.value.longitude ?? formKeluarJaga.value.lng_kembali,
            laporan_kegiatan: "Telah tiba kembali di pos penjagaan.",
            foto: fotoFile,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                submitSuccess.value = true;
                successText.value = `Petugas ${iz.petugas_nama} telah dikonfirmasi kembali ke pos penjagaan!`;
                formKeluarJaga.value.lat_kembali = null;
                formKeluarJaga.value.lng_kembali = null;
                if (formKembaliIzinFotos.value?.[iz.id]) {
                    const next = { ...formKembaliIzinFotos.value };
                    delete next[iz.id];
                    formKembaliIzinFotos.value = next;
                }
                activeMode.value = "pengecekan";
            },
            onError: (err) => {
                isSubmitting.value = false;
                locationErrorMessage.value =
                    Object.values(err)[0] ||
                    "Terjadi kesalahan saat menyimpan konfirmasi.";
                showLocationErrorModal.value = true;
            },
        },
    );
}

// Modal Konfirmasi Serah Terima
const showConfirmSerahTerimaModal = ref(false);

const selectedPetugasSerahTerimaNama = computed(() => {
    if (!formSerahTerima.value.petugas_id) return "-";
    const pet = props.petugasKeamanan.find(
        (p) => p.id === formSerahTerima.value.petugas_id,
    );
    return pet ? `${pet.nama} - ${pet.jabatan || "Petugas Keamanan"}` : "-";
});

function validateSerahTerima() {
    const errs = {};
    let firstErrorElementId = null;

    if (!formSerahTerima.value.petugas_id) {
        errs.petugas_id = "Nama Petugas Keamanan wajib dipilih!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-serah-terima-petugas";
    }

    if (!formSerahTerima.value.jenis) {
        errs.jenis =
            "Status Serah Terima (Masuk Jaga atau Lepas Jaga) wajib dipilih!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-serah-terima-jenis";
    }

    if (!formSerahTerima.value.catatan?.trim()) {
        errs.catatan = "Catatan Serah Terima wajib diisi!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-serah-terima-catatan";
    }

    if (!formSerahTerima.value.lokasi_nama?.trim()) {
        errs.lokasi_nama = "Tempat Posisi Serah Terima wajib diisi!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-serah-terima-tempat";
    }

    if (!formSerahTerima.value.foto) {
        errs.foto =
            "Dokumentasi foto langsung dari kamera saat serah terima wajib diambil (maks. 100 KB)!";
        if (!firstErrorElementId)
            firstErrorElementId = "field-serah-terima-foto";
    }

    errorsSerahTerima.value = errs;

    if (firstErrorElementId) {
        scrollToElement(firstErrorElementId);
        return false;
    }
    if (!ensureLiveLocationReady()) {
        return false;
    }
    return true;
}

function handleKirimSerahTerimaClick() {
    if (validateSerahTerima()) {
        showConfirmSerahTerimaModal.value = true;
    }
}

function executeSubmitSerahTerima() {
    if (!ensureLiveLocationReady()) {
        showConfirmSerahTerimaModal.value = false;
        return;
    }
    showConfirmSerahTerimaModal.value = false;
    isSubmitting.value = true;

    const payload = {
        petugas_id: formSerahTerima.value.petugas_id,
        jenis: formSerahTerima.value.jenis,
        catatan: formSerahTerima.value.catatan
            ? formSerahTerima.value.catatan.trim()
            : null,
        lokasi_nama: formSerahTerima.value.lokasi_nama
            ? formSerahTerima.value.lokasi_nama.trim()
            : null,
        latitude: liveLocation.value.latitude ?? formSerahTerima.value.latitude,
        longitude: liveLocation.value.longitude ?? formSerahTerima.value.longitude,
        foto: formSerahTerima.value.foto,
    };

    router.post(
        route("keamanan.public-store-serah-terima", { token: props.token }),
        payload,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                submitSuccess.value = true;
                const pet = props.petugasKeamanan.find(
                    (p) => p.id === payload.petugas_id,
                );
                successText.value = `Laporan Serah Terima (${payload.jenis}) atas nama ${pet?.nama || "Petugas Keamanan"} berhasil disimpan dan tersinkron ke monitoring!`;
                nextTick(() => {
                    if (activeSessionHourlyReports.value.length === 0) {
                        mandatoryContextJenis.value = payload.jenis;
                        showMandatoryHourlyWarningModal.value = true;
                    }
                });
            },
            onError: (err) => {
                isSubmitting.value = false;
                locationErrorMessage.value =
                    Object.values(err)[0] ||
                    "Terjadi kesalahan saat menyimpan laporan serah terima.";
                showLocationErrorModal.value = true;
            },
        },
    );
}

function resetSerahTerima() {
    submitSuccess.value = false;
    errorsSerahTerima.value = {};
    formSerahTerima.value.petugas_id = selectedPetugasId.value || null;
    formSerahTerima.value.jenis = null;
    formSerahTerima.value.catatan = "";
    formSerahTerima.value.lokasi_nama = "";
    formSerahTerima.value.latitude = liveLocation.value.latitude;
    formSerahTerima.value.longitude = liveLocation.value.longitude;
    formSerahTerima.value.foto = null;
}

// Helper Ringkasan Data untuk Modal Konfirmasi
const selectedPetugasPengecekanNama = computed(() => {
    return (
        props.petugasKeamanan.find(
            (p) => p.id === formPengecekan.value.petugas_id,
        )?.nama || "-"
    );
});

const countTemuanUmum = computed(() => {
    return formPengecekan.value.pengecekan_umum.filter((it) => {
        // Kedatangan Supplier & Kunjungan Tamu adalah aktivitas rutin (bukan kendala)
        if (it.key === "kunjungan_tamu" || it.key === "kedatangan_supplier") {
            return false;
        }
        return it.status === "Tidak Aman" || it.status === "Ada";
    }).length;
});

const countTemuanLingkungan = computed(() => {
    return formPengecekan.value.lingkungan_kerja.filter(
        (it) => it.status === "Tidak Aman",
    ).length;
});

const selectedPetugasKeluarNama = computed(() => {
    return (
        props.petugasKeamanan.find(
            (p) => p.id === formKeluarJaga.value.petugas_id,
        )?.nama || "-"
    );
});

const selectedPetugasSedangDiluarNama = computed(() => {
    return (
        props.petugasKeamanan.find(
            (p) => p.id === formSedangDiluar.value.petugas_id,
        )?.nama || "-"
    );
});

// List laporan jam yang sudah terisi hari ini sesuai petugas aktif yang dipilih
const filledJamMap = computed(() => {
    const map = {};
    const pid = Number(selectedPetugasId.value || 0);
    if (!pid) return map;
    if (props.mutasiAktif?.details) {
        props.mutasiAktif.details.forEach((d) => {
            if (Number(d.petugas_id) !== pid) return;
            if (d.jam) {
                const k = d.jam.trim();
                if (!map[k]) map[k] = [];
                map[k].push(d);
            }
        });
    }
    return map;
});

const showPreviousReports = ref(false);

// =========================================================================
// LOGIKA PENGINGAT SESI AKTIF (SUDAH DILAPORKAN VS BARU SERAH TERIMA SAJA)
// =========================================================================
const currentActiveHour = computed(() => {
    const d = currentLiveDate.value;
    try {
        const hourStr = new Intl.DateTimeFormat("en-US", {
            timeZone: "Asia/Makassar",
            hour: "numeric",
            hour12: false,
        }).format(d);
        return parseInt(hourStr, 10) % 24;
    } catch {
        return d.getHours();
    }
});

const nextActiveInterval = computed(() => {
    const h1 = String((currentActiveHour.value + 1) % 24).padStart(2, "0");
    const h2 = String((currentActiveHour.value + 2) % 24).padStart(2, "0");
    return `${h1}.00 - ${h2}.00 WITA`;
});

const countdownToNextHourText = computed(() => {
    const d = currentLiveDate.value;
    let min = d.getMinutes();
    let sec = d.getSeconds();
    try {
        const parts = new Intl.DateTimeFormat("en-GB", {
            timeZone: "Asia/Makassar",
            minute: "2-digit",
            second: "2-digit",
        }).formatToParts(d);
        const mPart = parts.find((p) => p.type === "minute")?.value;
        const sPart = parts.find((p) => p.type === "second")?.value;
        if (mPart !== undefined) min = Number(mPart);
        if (sPart !== undefined) sec = Number(sPart);
    } catch {
        // Fallback local time
    }
    const remSec = Math.max(0, 3600 - (min * 60 + sec));
    const mm = String(Math.floor(remSec / 60)).padStart(2, "0");
    const ss = String(remSec % 60).padStart(2, "0");
    return `${mm}:${ss}`;
});

function parseHourFromStr(str) {
    if (!str) return null;
    const m = String(str).trim().match(/^(\d{1,2})[\.:]/);
    return m ? parseInt(m[1], 10) % 24 : null;
}

const activeSessionHourlyReports = computed(() => {
    const pid = Number(selectedPetugasId.value || 0);
    if (!pid) return [];
    const details = props.mutasiAktif?.details || [];
    return details.filter((d) => {
        if (Number(d.petugas_id) !== pid) return false;
        const hasData = Boolean(d.waktu_cek || d.data_pengecekan || d.is_klarifikasi);
        if (!hasData) return false;
        const matchesInterval =
            d.jam && d.jam.trim() === currentActiveInterval.value;
        const matchesJamHour =
            parseHourFromStr(d.jam) === currentActiveHour.value;
        if (d.is_klarifikasi) {
            return matchesInterval || matchesJamHour;
        }
        const matchesWaktuHour =
            parseHourFromStr(d.waktu_cek) === currentActiveHour.value;
        return matchesInterval || matchesJamHour || matchesWaktuHour;
    });
});

// Gabungan riwayat di Modal 9: laporan sesi ini + pemenuhan klarifikasi yang dikirim pada jam berjalan
const modalSessionHourlyReports = computed(() => {
    const pid = Number(selectedPetugasId.value || 0);
    if (!pid) return [];
    const details = props.mutasiAktif?.details || [];
    return details.filter((d) => {
        if (Number(d.petugas_id) !== pid) return false;
        const hasData = Boolean(d.waktu_cek || d.data_pengecekan || d.is_klarifikasi);
        if (!hasData) return false;
        const matchesInterval =
            d.jam && d.jam.trim() === currentActiveInterval.value;
        const matchesJamHour =
            parseHourFromStr(d.jam) === currentActiveHour.value;
        const matchesWaktuHour =
            parseHourFromStr(d.waktu_cek) === currentActiveHour.value;
        return matchesInterval || matchesJamHour || matchesWaktuHour;
    });
});

const modalSessionRegularCount = computed(
    () => modalSessionHourlyReports.value.filter((d) => !d.is_klarifikasi).length,
);
const modalSessionKlarifikasiCount = computed(
    () => modalSessionHourlyReports.value.filter((d) => Boolean(d.is_klarifikasi)).length,
);

const activeSessionSerahTerimas = computed(() => {
    const pid = Number(selectedPetugasId.value || 0);
    if (!pid) return [];
    const list =
        props.mutasiAktif?.serah_terimas ||
        props.mutasiAktif?.serahTerimas ||
        [];
    return list.filter(
        (st) =>
            Number(st.petugas_id) === pid &&
            parseHourFromStr(st.waktu) === currentActiveHour.value,
    );
});

const latestActiveSerahTerima = computed(() => {
    const list = activeSessionSerahTerimas.value;
    return list.length > 0 ? list[list.length - 1] : null;
});

const showSessionAlreadyReportedModal = ref(false);
const showMandatoryHourlyWarningModal = ref(false);
const mandatoryContextJenis = ref("");
const waitingNextSessionInterval = ref(null);
const confirmedExtraReportForSession = ref(null);

const isWaitingForNextSession = computed(() => {
    return (
        waitingNextSessionInterval.value !== null &&
        waitingNextSessionInterval.value === currentActiveInterval.value
    );
});

function evaluateActiveSessionReminder(isInitialOrHourTick = false) {
    if (submitSuccess.value && !isInitialOrHourTick) {
        return;
    }

    if (activeSessionHourlyReports.value.length > 0) {
        showMandatoryHourlyWarningModal.value = false;
        if (
            confirmedExtraReportForSession.value !== currentActiveInterval.value &&
            !isWaitingForNextSession.value
        ) {
            showSessionAlreadyReportedModal.value = true;
        }
        return;
    }

    // Jika pada sesi jam aktif ini baru ada Serah Terima (Masuk Jaga / Lepas Jaga)
    // dan BELUM ada laporan per jam, wajib tampilkan peringatan wajib isi laporan per jam
    if (activeSessionSerahTerimas.value.length > 0) {
        mandatoryContextJenis.value =
            latestActiveSerahTerima.value?.jenis || "Masuk Jaga / Lepas Jaga";
        showSessionAlreadyReportedModal.value = false;
        showMandatoryHourlyWarningModal.value = true;
    }
}

watch(currentActiveInterval, () => {
    waitingNextSessionInterval.value = null;
    confirmedExtraReportForSession.value = null;
    showSessionAlreadyReportedModal.value = false;
    showMandatoryHourlyWarningModal.value = false;
    evaluateActiveSessionReminder(true);
});

function handleChooseReportAgain() {
    confirmedExtraReportForSession.value = currentActiveInterval.value;
    waitingNextSessionInterval.value = null;
    showSessionAlreadyReportedModal.value = false;
    enterFormMode("pengecekan");
}

function handleChooseWaitNextHour() {
    waitingNextSessionInterval.value = currentActiveInterval.value;
    showSessionAlreadyReportedModal.value = false;
    enterFormMode("pengecekan");
}

function handleProceedMandatoryHourlyReport() {
    showMandatoryHourlyWarningModal.value = false;
    waitingNextSessionInterval.value = null;
    enterFormMode("pengecekan");
}

function openPengecekanTab() {
    if (!arePermissionsReady.value) {
        ensureLiveLocationReady();
        return;
    }
    if (!selectedPetugasId.value) return;
    syncSelectedPetugasToForms();
    enterFormMode("pengecekan");
    evaluateActiveSessionReminder();
}

function openMenuReportMode(mode) {
    if (!arePermissionsReady.value) {
        ensureLiveLocationReady();
        return;
    }
    if (!selectedPetugasId.value) return;
    if (mode === "keluar_jaga" && !canOpenKeluarJaga.value) return;
    if (mode === "sedang_diluar" && !canOpenSedangDiluar.value) return;
    if (mode === "kembali_jaga" && !canOpenKembaliJaga.value) return;
    syncSelectedPetugasToForms();
    enterFormMode(mode);
}

const showConfirmLeaveFormModal = ref(false);
const confirmLeaveIntent = ref("menu"); // 'menu' | 'reload' | 'visit'
let pendingVisitUrl = "";
let hasFormHistoryGuard = false;
let isBypassingPopGuard = false;
let isAllowingUnload = false;
let removeInertiaBeforeListener = null;
let removePopstateGuardListener = null;
let draftSaveTimer = null;

const isActiveFormDirty = computed(() => {
    if (submitSuccess.value || activeMode.value === "menu") {
        return false;
    }

    switch (activeMode.value) {
        case "pengecekan": {
            const f = formPengecekan.value;
            const hasUmumInput = f.pengecekan_umum.some(
                (it) =>
                    Boolean(it.status) ||
                    Boolean(it.uraian && String(it.uraian).trim() !== "") ||
                    Boolean(it.petugas_id) ||
                    Boolean(it.catatan && String(it.catatan).trim() !== ""),
            );
            const hasLingkunganInput = f.lingkungan_kerja.some(
                (it) =>
                    Boolean(it.status) ||
                    Boolean(it.uraian && String(it.uraian).trim() !== ""),
            );
            return Boolean(
                (f.petugas_id && Number(f.petugas_id) !== Number(selectedPetugasId.value)) ||
                    f.cuaca ||
                    hasUmumInput ||
                    hasLingkunganInput ||
                    (f.catatan_tambahan && String(f.catatan_tambahan).trim() !== "") ||
                    (f.lokasi_nama && String(f.lokasi_nama).trim() !== "") ||
                    f.foto,
            );
        }
        case "serah_terima": {
            const f = formSerahTerima.value;
            return Boolean(
                (f.petugas_id && Number(f.petugas_id) !== Number(selectedPetugasId.value)) ||
                    f.jenis ||
                    (f.catatan && String(f.catatan).trim() !== "") ||
                    (f.lokasi_nama && String(f.lokasi_nama).trim() !== "") ||
                    f.foto,
            );
        }
        case "keluar_jaga": {
            const f = formKeluarJaga.value;
            return Boolean(
                (f.petugas_id && Number(f.petugas_id) !== Number(selectedPetugasId.value)) ||
                    (f.lokasi_tujuan && String(f.lokasi_tujuan).trim() !== "") ||
                    (f.keperluan && String(f.keperluan).trim() !== "") ||
                    f.foto,
            );
        }
        case "sedang_diluar": {
            const f = formSedangDiluar.value;
            return Boolean(
                (f.petugas_id && Number(f.petugas_id) !== Number(selectedPetugasId.value)) ||
                    (f.lokasi_nama && String(f.lokasi_nama).trim() !== "") ||
                    f.foto,
            );
        }
        case "kembali_jaga": {
            const f = formKembaliJaga.value;
            const hasIzinInput = Object.values(
                formKembaliIzinFotos.value || {},
            ).some(Boolean);
            return Boolean(
                (f.petugas_id && Number(f.petugas_id) !== Number(selectedPetugasId.value)) ||
                    (f.lokasi_nama && String(f.lokasi_nama).trim() !== "") ||
                    f.foto ||
                    hasIzinInput,
            );
        }
        case "klarifikasi": {
            const f = formKlarifikasi.value;
            return Boolean(
                f.selected_item_id ||
                    f.jam ||
                    (f.petugas_id && Number(f.petugas_id) !== Number(selectedPetugasId.value)) ||
                    (f.klarifikasi_alasan && String(f.klarifikasi_alasan).trim() !== "") ||
                    f.kondisi ||
                    (f.lokasi_tujuan && String(f.lokasi_tujuan).trim() !== "") ||
                    (f.keperluan && String(f.keperluan).trim() !== "") ||
                    (f.uraian_kejadian && String(f.uraian_kejadian).trim() !== "") ||
                    (f.lokasi_nama && String(f.lokasi_nama).trim() !== "") ||
                    f.foto,
            );
        }
        default:
            return false;
    }
});

function getDraftStorageKey() {
    return `sipege_keamanan_draft_${props.token || "default"}`;
}

function clearFormDraftStorage() {
    try {
        if (typeof window !== "undefined" && window.sessionStorage) {
            window.sessionStorage.removeItem(getDraftStorageKey());
        }
    } catch {
        // Ignore storage restriction
    }
}

function saveFormDraftNow() {
    if (typeof window === "undefined" || !window.sessionStorage) return;
    if (!isActiveFormDirty.value) {
        clearFormDraftStorage();
        return;
    }
    try {
        const mode = activeMode.value;
        let data = null;
        if (mode === "pengecekan") {
            const { foto, ...rest } = formPengecekan.value;
            data = rest;
        } else if (mode === "serah_terima") {
            const { foto, ...rest } = formSerahTerima.value;
            data = rest;
        } else if (mode === "keluar_jaga") {
            const { foto, ...rest } = formKeluarJaga.value;
            data = rest;
        } else if (mode === "sedang_diluar") {
            const { foto, ...rest } = formSedangDiluar.value;
            data = rest;
        } else if (mode === "kembali_jaga") {
            const { foto, ...rest } = formKembaliJaga.value;
            data = rest;
        } else if (mode === "klarifikasi") {
            const { foto, ...rest } = formKlarifikasi.value;
            data = rest;
        }
        if (data) {
            window.sessionStorage.setItem(
                getDraftStorageKey(),
                JSON.stringify({ mode, data, savedAt: Date.now() }),
            );
        }
    } catch {
        // Ignore quota error
    }
}

function scheduleFormDraftSave() {
    if (draftSaveTimer) clearTimeout(draftSaveTimer);
    draftSaveTimer = setTimeout(() => {
        draftSaveTimer = null;
        saveFormDraftNow();
    }, 250);
}

function restoreFormDraftIfAny() {
    if (typeof window === "undefined" || !window.sessionStorage) return;
    try {
        const raw = window.sessionStorage.getItem(getDraftStorageKey());
        if (!raw) return;
        const parsed = JSON.parse(raw);
        if (!parsed?.mode || !parsed?.data) return;
        // Kedaluwarsa draf otomatis setelah 6 jam
        if (parsed.savedAt && Date.now() - parsed.savedAt > 6 * 60 * 60 * 1000) {
            clearFormDraftStorage();
            return;
        }

        const mode = parsed.mode;
        const data = parsed.data;
        if (mode === "pengecekan") {
            Object.assign(formPengecekan.value, { ...data, foto: null });
        } else if (mode === "serah_terima") {
            Object.assign(formSerahTerima.value, { ...data, foto: null });
        } else if (mode === "keluar_jaga") {
            Object.assign(formKeluarJaga.value, { ...data, foto: null });
        } else if (mode === "sedang_diluar") {
            Object.assign(formSedangDiluar.value, { ...data, foto: null });
        } else if (mode === "kembali_jaga") {
            Object.assign(formKembaliJaga.value, { ...data, foto: null });
        } else if (mode === "klarifikasi") {
            Object.assign(formKlarifikasi.value, { ...data, foto: null });
        } else {
            return;
        }

        if (data?.petugas_id) {
            const restoredId = Number(data.petugas_id);
            if (
                (props.petugasKeamanan || []).some(
                    (p) => Number(p.id) === restoredId,
                )
            ) {
                selectedPetugasId.value = restoredId;
                persistSavedPetugasId(restoredId);
            }
        }
        enterFormMode(mode);
        syncLiveLocationToForms();
    } catch {
        clearFormDraftStorage();
    }
}

function buildGuardUrlForMode(mode) {
    if (typeof window === "undefined") return "";
    const url = new URL(window.location.href);
    url.hash = `#form-${mode || "laporan"}`;
    return url.href;
}

function ensureFormHistoryGuard(modeOverride = null) {
    if (typeof window === "undefined" || hasFormHistoryGuard) {
        return;
    }
    const targetMode = modeOverride || activeMode.value;
    if (!targetMode || targetMode === "menu") return;
    window.history.pushState(
        { ...(window.history.state || {}), keamananFormGuard: true, keamananMode: targetMode },
        "",
        buildGuardUrlForMode(targetMode),
    );
    hasFormHistoryGuard = true;
}

function enterFormMode(mode) {
    activeMode.value = mode;
    submitSuccess.value = false;
    ensureFormHistoryGuard(mode);
}

watch(isActiveFormDirty, (dirty) => {
    if (typeof document !== "undefined") {
        const overscroll = dirty ? "none" : "";
        document.documentElement.style.overscrollBehaviorY = overscroll;
        document.body.style.overscrollBehaviorY = overscroll;
    }
});

watch(activeMode, (newVal, oldVal) => {
    if (newVal !== "menu" && oldVal === "menu") {
        ensureFormHistoryGuard(newVal);
    }
});

watch(submitSuccess, (val) => {
    if (val) {
        clearFormDraftStorage();
    }
});

watch(
    [formPengecekan, formSerahTerima, formKeluarJaga, formSedangDiluar, formKembaliJaga, formKlarifikasi],
    () => {
        if (activeMode.value !== "menu" && !submitSuccess.value) {
            scheduleFormDraftSave();
        }
    },
    { deep: true },
);

function clearActiveFormData() {
    clearFormDraftStorage();
    if (activeMode.value === "pengecekan") {
        clearFormPengecekanFields();
    } else if (activeMode.value === "serah_terima") {
        resetSerahTerima();
    } else if (activeMode.value === "keluar_jaga") {
        resetKeluarJaga();
    } else if (activeMode.value === "sedang_diluar") {
        submitSuccess.value = false;
        resetSedangDiluar();
    } else if (activeMode.value === "kembali_jaga") {
        submitSuccess.value = false;
        resetKembaliJaga();
        formKeluarJaga.value.lat_kembali = null;
        formKeluarJaga.value.lng_kembali = null;
        formKembaliIzinFotos.value = {};
        errorsKembaliIzinFoto.value = {};
    } else if (activeMode.value === "klarifikasi") {
        resetKlarifikasi();
    }
}

function confirmLeaveToMenu() {
    showConfirmLeaveFormModal.value = false;
    const intent = confirmLeaveIntent.value;
    confirmLeaveIntent.value = "menu";

    clearFormDraftStorage();

    if (intent === "reload") {
        isAllowingUnload = true;
        window.location.reload();
        return;
    }

    if (intent === "visit" && pendingVisitUrl) {
        const targetUrl = pendingVisitUrl;
        pendingVisitUrl = "";
        isAllowingUnload = true;
        router.visit(targetUrl);
        return;
    }

    clearActiveFormData();
    submitSuccess.value = false;
    activeMode.value = "menu";

    if (hasFormHistoryGuard && typeof window !== "undefined") {
        isBypassingPopGuard = true;
        hasFormHistoryGuard = false;
        window.history.back();
    } else if (
        typeof window !== "undefined" &&
        window.location.hash.startsWith("#form-")
    ) {
        const cleanUrl = new URL(window.location.href);
        cleanUrl.hash = "";
        window.history.replaceState(window.history.state, "", cleanUrl.href);
    }
}

function resumeEditingForm() {
    showConfirmLeaveFormModal.value = false;
    confirmLeaveIntent.value = "menu";
    pendingVisitUrl = "";
    if (activeMode.value !== "menu") {
        ensureFormHistoryGuard(activeMode.value);
    }
}

function requestBackToMenu() {
    if (isActiveFormDirty.value) {
        confirmLeaveIntent.value = "menu";
        showConfirmLeaveFormModal.value = true;
        return;
    }
    confirmLeaveIntent.value = "menu";
    confirmLeaveToMenu();
}

function handlePopState() {
    if (isBypassingPopGuard) {
        isBypassingPopGuard = false;
        return true;
    }
    if (activeMode.value !== "menu") {
        hasFormHistoryGuard = false;
        if (isActiveFormDirty.value) {
            ensureFormHistoryGuard(activeMode.value);
            confirmLeaveIntent.value = "menu";
            showConfirmLeaveFormModal.value = true;
        } else {
            showConfirmLeaveFormModal.value = false;
            submitSuccess.value = false;
            activeMode.value = "menu";
        }
        return true;
    }
    return false;
}

function handleLeaveKeydown(e) {
    if (!isActiveFormDirty.value || showConfirmLeaveFormModal.value) {
        return;
    }
    const isReloadShortcut =
        e.key === "F5" ||
        ((e.ctrlKey || e.metaKey) && String(e.key || "").toLowerCase() === "r");
    if (isReloadShortcut) {
        e.preventDefault();
        e.stopPropagation();
        confirmLeaveIntent.value = "reload";
        showConfirmLeaveFormModal.value = true;
    }
}

function handleInertiaBeforeVisit(event) {
    if (!isActiveFormDirty.value || isAllowingUnload) {
        return;
    }
    const method = String(event?.detail?.visit?.method || "get").toLowerCase();
    if (method === "get") {
        event.preventDefault();
        pendingVisitUrl = event?.detail?.visit?.url?.href || "";
        confirmLeaveIntent.value = "visit";
        showConfirmLeaveFormModal.value = true;
        return false;
    }
}

function handleBeforeUnload(e) {
    if (isActiveFormDirty.value && !isAllowingUnload) {
        saveFormDraftNow();
        e.preventDefault();
        e.returnValue = "";
        return "";
    }
}

const activeModeLabel = computed(() => {
    switch (activeMode.value) {
        case "pengecekan":
            return "1. Laporan Pengecekan Per Jam";
        case "serah_terima":
            return "2. Serah Terima Jaga";
        case "keluar_jaga":
            return "3. Izin Keluar Jaga";
        case "sedang_diluar":
            return "4. Sedang di Luar Pos";
        case "kembali_jaga":
            return "5. Kembali Jaga ke Pos";
        case "klarifikasi":
            return `Klarifikasi • ${activeKlarifikasiTypeMeta.value.label}`;
        default:
            return "Menu Pilihan";
    }
});

const izinsSedangKeluar = computed(() => {
    const pid = Number(selectedPetugasId.value || 0);
    if (!pid) return [];
    const source = Array.isArray(props.activeIzinsSedangKeluar)
        ? props.activeIzinsSedangKeluar
        : [];
    return source.filter(
        (i) => i.status === "Sedang Keluar" && Number(i.petugas_id) === pid,
    );
});

// Alur Terorganisir Izin Keluar -> Sedang di Luar -> Kembali Jaga (khusus per petugas terpilih)
const hasActiveIzinKeluar = computed(() => izinsSedangKeluar.value.length > 0);
const hasReportedSedangDiluar = computed(() =>
    izinsSedangKeluar.value.some((i) =>
        Boolean(i.foto_diluar_uuid || i.is_klarifikasi_diluar),
    ),
);
const canOpenKeluarJaga = computed(
    () => canSelectReportActions.value && !hasActiveIzinKeluar.value,
);
const canOpenSedangDiluar = computed(
    () => canSelectReportActions.value && hasActiveIzinKeluar.value,
);
const canOpenKembaliJaga = computed(
    () =>
        canSelectReportActions.value &&
        hasActiveIzinKeluar.value &&
        hasReportedSedangDiluar.value,
);

const formattedTanggalHariIni = computed(() => {
    try {
        const d = new Date(props.todayDate + "T00:00:00");
        return d.toLocaleDateString("id-ID", {
            weekday: "long",
            year: "numeric",
            month: "long",
            day: "numeric",
        });
    } catch {
        return props.todayDate;
    }
});
</script>

<template>
    <div
        class="min-h-screen bg-slate-100 text-slate-800 font-sans pb-16 antialiased"
    >
        <Head
            :title="
                'Formulir Laporan Mutasi Keamanan SPPG - ' +
                (unitSppg?.nama || 'SPPG')
            "
        />

        <!-- Header Keamanan -->
        <header
            class="bg-sky-900 text-white shadow-sm border-b-4 border-sky-600"
        >
            <div class="max-w-2xl mx-auto px-3.5 sm:px-4 py-4 sm:py-6">
                <div class="flex items-center justify-between gap-2.5 sm:gap-3.5">
                    <div
                        class="flex items-center gap-2.5 sm:gap-3.5 min-w-0 flex-1"
                    >
                        <div
                            class="h-10 w-10 sm:h-12 sm:w-12 rounded-2xl bg-white/15 border border-white/25 text-white flex items-center justify-center shrink-0 shadow-xs"
                        >
                            <ShieldCheck
                                class="h-5 w-5 sm:h-6 sm:w-6 text-sky-300 shrink-0"
                            />
                        </div>
                        <div class="min-w-0 flex-1">
                            <h1
                                class="text-sm sm:text-base md:text-lg font-black tracking-tight leading-snug truncate sm:whitespace-normal text-white"
                            >
                                Formulir Laporan Mutasi Keamanan SPPG
                            </h1>
                            <p
                                class="text-[11px] sm:text-xs text-sky-200 truncate mt-0.5"
                            >
                                {{
                                    unitSppg?.nama ||
                                    "Satuan Pelayanan Program Gizi"
                                }}
                            </p>
                        </div>
                    </div>

                    <!-- Tombol Petunjuk Pengisian di Ujung Kanan Atas -->
                    <button
                        type="button"
                        @click="showPetunjukModal = true"
                        class="h-10 w-10 sm:h-10 sm:w-auto p-0 sm:px-3 rounded-2xl bg-white/15 hover:bg-white/25 active:bg-white/30 text-white border border-white/25 shadow-xs transition-all cursor-pointer flex items-center justify-center gap-1.5 shrink-0 text-xs font-bold"
                        title="Petunjuk Pengisian Formulir Keamanan"
                    >
                        <BookOpen class="h-5 w-5 text-amber-300 shrink-0" />
                        <span class="hidden sm:inline text-white"
                            >Petunjuk</span
                        >
                    </button>
                </div>

                <!-- BOX WAKTU REALTIME & HARI/TANGGAL RESMI -->
                <div
                    class="mt-3.5 bg-sky-950/60 rounded-2xl p-3 sm:p-4 border border-white/20"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="inline-block h-2.5 w-2.5 rounded-sm bg-emerald-400"></span>
                            <span
                                class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-emerald-300"
                            >
                                Waktu Realtime Otomatis
                            </span>
                        </div>
                        <span
                            class="text-[10px] sm:text-[10.5px] font-bold px-2 py-0.5 rounded-md bg-emerald-900/60 text-emerald-200 border border-emerald-400/30"
                        >
                            WITA (UTC+8)
                        </span>
                    </div>

                    <div
                        class="mt-2.5 pt-2.5 border-t border-white/15 grid grid-cols-1 sm:grid-cols-2 gap-2.5 sm:gap-4 items-center"
                    >
                        <!-- Waktu Realtime (misal: 19:20:46 WITA) -->
                        <div class="flex items-center gap-3">
                            <div
                                class="h-10 w-10 rounded-xl bg-white/15 border border-white/25 text-emerald-300 flex items-center justify-center shrink-0"
                            >
                                <Clock class="h-5 w-5" />
                            </div>
                            <div>
                                <span
                                    class="text-[10px] text-sky-200 block font-medium leading-none"
                                    >Waktu Realtime:</span
                                >
                                <span
                                    class="text-xl sm:text-2xl font-black font-mono tracking-wider text-white block mt-1"
                                >
                                    {{ liveTimeWita }}
                                </span>
                            </div>
                        </div>

                        <!-- Hari & Tanggal (misal: Senin, 16 November 2026) -->
                        <div
                            class="flex items-center gap-3 sm:border-l sm:border-white/15 sm:pl-4"
                        >
                            <div
                                class="h-10 w-10 rounded-xl bg-white/15 border border-white/25 text-sky-300 flex items-center justify-center shrink-0"
                            >
                                <Calendar class="h-5 w-5" />
                            </div>
                            <div>
                                <span
                                    class="text-[10px] text-sky-200 block font-medium leading-none"
                                    >Hari / Tanggal:</span
                                >
                                <span
                                    class="text-xs sm:text-sm font-bold text-white block mt-1"
                                >
                                    {{ liveDateWita }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Sesi Jam Masuk Saat Ini & Badge Jumlah Laporan Terisi -->
                    <div
                        class="mt-2.5 pt-2.5 border-t border-white/15 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                    >
                        <div class="flex items-center gap-2">
                            <span class="text-[10.5px] text-sky-200 font-medium"
                                >Sesi Jam Masuk:</span
                            >
                            <span
                                class="px-2.5 py-0.5 rounded-lg bg-white/20 text-white font-mono font-black text-xs border border-white/25 shadow-2xs"
                            >
                                {{ currentActiveInterval }}
                            </span>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            <span
                                v-if="liveLocation.status === 'active' && liveLocation.latitude !== null"
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[10px] sm:text-[10.5px] font-bold bg-sky-950/60 text-sky-100 border border-sky-400/30"
                                :title="`Koordinat realtime: ${liveLocation.latitude}, ${liveLocation.longitude}`"
                            >
                                <MapPin class="h-3 w-3 text-emerald-300 shrink-0" />
                                <span>GPS Aktif Realtime{{ getDistanceFromSppg(liveLocation.latitude, liveLocation.longitude) ? ` • ${getDistanceFromSppg(liveLocation.latitude, liveLocation.longitude)} dari SPPG` : "" }}</span>
                            </span>
                            <button
                                v-else
                                type="button"
                                @click="retryMandatoryLocationPermission"
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[10px] sm:text-[10.5px] font-bold bg-amber-900/70 hover:bg-amber-800 text-amber-100 border border-amber-400/40 cursor-pointer"
                            >
                                <Navigation class="h-3 w-3 animate-spin shrink-0" />
                                <span>{{ liveLocation.status === "denied" ? "Izin Lokasi Wajib Diaktifkan" : "Mendeteksi Lokasi GPS..." }}</span>
                            </button>
                            <button
                                v-if="cameraPermission.status === 'denied'"
                                type="button"
                                @click="retryMandatoryLocationPermission"
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[10px] sm:text-[10.5px] font-bold bg-rose-900/70 hover:bg-rose-800 text-rose-100 border border-rose-400/50 cursor-pointer"
                            >
                                <Camera class="h-3 w-3 shrink-0" />
                                <span>Izin Kamera Wajib Diaktifkan</span>
                            </button>
                            <template v-if="selectedPetugasId">
                                <span
                                    v-if="
                                        (filledJamMap[currentActiveInterval]
                                            ?.length || 0) > 0
                                    "
                                    class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[10px] sm:text-[10.5px] font-black bg-emerald-400 text-emerald-950 shadow-xs"
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-sm bg-emerald-950"
                                    ></span>
                                    <span
                                        >{{
                                            filledJamMap[currentActiveInterval]
                                                .length
                                        }}
                                        Laporan Masuk di Sesi Ini</span
                                    >
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[10px] sm:text-[10.5px] font-semibold bg-white/15 text-sky-100 border border-white/20"
                                >
                                    <span>Belum Ada Laporan di Sesi Ini</span>
                                </span>
                            </template>
                            <span
                                v-else
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[10px] sm:text-[10.5px] font-semibold bg-white/15 text-sky-100 border border-white/20"
                            >
                                <span>Pilih Petugas Terlebih Dahulu</span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- BAR KEMBALI KE MENU PILIHAN (TAMPIL HANYA SAAT MEMBUKA FORM) -->
                <div
                    v-if="activeMode !== 'menu'"
                    class="mt-3.5 pt-3 border-t border-white/20 flex items-center justify-between gap-2 flex-wrap"
                >
                    <button
                        type="button"
                        @click="requestBackToMenu"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-bold border border-white/25 cursor-pointer transition-colors"
                    >
                        <span>Kembali ke Menu Pilihan</span>
                    </button>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span
                            v-if="selectedPetugas"
                            class="px-2.5 py-1 rounded-lg bg-sky-950/60 text-white border border-white/25 text-[11px] font-bold"
                        >
                            Petugas: {{ selectedPetugas.nama }}
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-white text-sky-950 text-[11px] font-black shadow-2xs">
                            {{ activeModeLabel }}
                        </span>
                    </div>
                </div>
            </div>
        </header>

        <!-- CONTAINER BODY FORM -->
        <main
            class="max-w-2xl mx-auto px-3 sm:px-4 pt-4 sm:pt-5 space-y-3.5 sm:space-y-4"
        >
            <!-- TAMPILAN SUKSES SETELAH KIRIM -->
            <div
                v-if="submitSuccess"
                class="bg-white rounded-2xl border-2 border-emerald-400 p-5 sm:p-6 shadow-sm text-center space-y-3.5 animate-in fade-in"
            >
                <div
                    class="h-12 w-12 sm:h-14 sm:w-14 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center mx-auto"
                >
                    <CheckCircle2 class="h-7 w-7 sm:h-8 sm:w-8" />
                </div>
                <div>
                    <h2 class="text-sm sm:text-base font-black text-slate-900">
                        Laporan Berhasil Terkirim!
                    </h2>
                    <p
                        class="text-xs text-slate-600 mt-1 max-w-md mx-auto leading-relaxed"
                    >
                        {{ successText }}
                    </p>
                </div>
                <div class="pt-1 flex flex-col sm:flex-row items-center justify-center gap-2">
                    <button
                        type="button"
                        @click="confirmLeaveToMenu"
                        class="w-full sm:w-auto px-5 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs cursor-pointer flex items-center justify-center gap-1.5 transition-colors"
                    >
                        <span>Pilih Jenis Laporan Lain</span>
                    </button>
                    <button
                        v-if="activeMode === 'keluar_jaga' && canOpenSedangDiluar"
                        type="button"
                        @click="
                            () => {
                                submitSuccess = false;
                                openMenuReportMode('sedang_diluar');
                            }
                        "
                        class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-cyan-700 hover:bg-cyan-800 text-white font-bold text-xs shadow-xs cursor-pointer flex items-center justify-center gap-1.5 transition-colors"
                    >
                        <MapPin class="h-4 w-4" />
                        <span>Lanjut Lapor Sedang di Luar</span>
                    </button>
                    <button
                        v-else-if="activeMode === 'sedang_diluar' && canOpenKembaliJaga"
                        type="button"
                        @click="
                            () => {
                                submitSuccess = false;
                                openMenuReportMode('kembali_jaga');
                            }
                        "
                        class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-xs shadow-xs cursor-pointer flex items-center justify-center gap-1.5 transition-colors"
                    >
                        <LogIn class="h-4 w-4" />
                        <span>Lanjut Konfirmasi Kembali Jaga</span>
                    </button>
                    <button
                        v-if="
                            !(activeMode === 'klarifikasi' && totalMissedAll === 0) &&
                            activeMode !== 'keluar_jaga' &&
                            activeMode !== 'kembali_jaga' &&
                            !(activeMode === 'sedang_diluar' && !canOpenSedangDiluar)
                        "
                        type="button"
                        @click="
                            () => {
                                if (activeMode === 'serah_terima')
                                    resetSerahTerima();
                                else if (activeMode === 'sedang_diluar') {
                                    submitSuccess = false;
                                    resetSedangDiluar();
                                } else if (activeMode === 'klarifikasi') {
                                    const nextType = availableKlarifikasiTypes[0]?.key;
                                    if (nextType) {
                                        resetKlarifikasi();
                                        selectKlarifikasiType(nextType);
                                    } else {
                                        confirmLeaveToMenu();
                                    }
                                } else resetPengecekan();
                            }
                        "
                        class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs cursor-pointer flex items-center justify-center gap-1.5 transition-colors"
                    >
                        <Clock class="h-4 w-4" />
                        <span>{{ activeMode === 'klarifikasi' ? 'Klarifikasi Terlewat Lainnya' : (activeMode === 'sedang_diluar' ? 'Update Posisi di Luar Lagi' : 'Input Laporan Baru') }}</span>
                    </button>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- MODE 0: MENU PILIHAN AWAL (MAU LAPOR APA?)                   -->
            <!-- ============================================================ -->
            <div
                v-else-if="activeMode === 'menu'"
                class="space-y-3 sm:space-y-3.5 animate-in fade-in"
            >
                <!-- BAR RINGKAS PETUGAS AKTIF + TOMBOL GANTI VIA MODAL -->
                <div
                    v-if="arePermissionsReady"
                    class="bg-white rounded-2xl border p-3.5 sm:p-4 shadow-xs flex items-center justify-between gap-2.5 flex-wrap"
                    :class="selectedPetugas ? 'border-slate-200' : 'border-amber-300 bg-amber-50/40'"
                >
                    <div class="flex items-center gap-2.5 min-w-0 flex-1">
                        <div
                            class="h-9 w-9 rounded-xl flex items-center justify-center font-black text-sm shrink-0"
                            :class="selectedPetugas ? 'bg-sky-600 text-white' : 'bg-amber-100 text-amber-700'"
                        >
                            {{ selectedPetugas ? selectedPetugas.nama.charAt(0) : '?' }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                Petugas Keamanan Aktif
                            </span>
                            <span class="block text-xs sm:text-sm font-black text-slate-900 truncate">
                                {{ selectedPetugas ? selectedPetugas.nama : "Belum Dipilih" }}
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="openSelectPetugasModal"
                        class="px-3 py-1.5 rounded-xl text-xs font-black transition-colors cursor-pointer shrink-0"
                        :class="
                            selectedPetugas
                                ? 'bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-200'
                                : 'bg-sky-600 hover:bg-sky-700 text-white shadow-2xs'
                        "
                    >
                        {{ selectedPetugas ? "Ganti Petugas" : "Pilih Petugas" }}
                    </button>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
                    <h2 class="text-sm sm:text-base font-black text-slate-900 flex items-center gap-2">
                        <ShieldCheck class="h-5 w-5 text-sky-600 shrink-0" />
                        <span>Mau Lapor Apa Sekarang?</span>
                    </h2>
                </div>

                <!-- Banner Kunci Tombol Selama Izin Lokasi & Kamera Belum Aktif -->
                <div
                    v-if="!arePermissionsReady"
                    class="p-3.5 rounded-2xl bg-sky-50 border border-sky-300 flex items-center justify-between gap-2.5 flex-wrap text-xs text-sky-950 shadow-2xs"
                >
                    <div class="flex items-start gap-2.5 min-w-0 flex-1">
                        <Navigation class="h-4 w-4 text-sky-600 shrink-0 mt-0.5 animate-spin" />
                        <div>
                            <strong class="block font-black">
                                Mengaktifkan Lokasi (GPS) &amp; Kamera...
                            </strong>
                            <span class="text-[11px] text-sky-800">
                                Seluruh tombol laporan dikunci sementara sampai izin Lokasi &amp; Kamera aktif.
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="retryMandatoryLocationPermission"
                        class="px-3 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-black shadow-2xs cursor-pointer shrink-0"
                    >
                        Aktifkan Izin
                    </button>
                </div>

                <!-- Info Jika Izin Sudah Aktif Tapi Petugas Belum Dipilih -->
                <div
                    v-else-if="!selectedPetugasId"
                    class="p-3.5 rounded-2xl bg-amber-50 border border-amber-300 flex items-start gap-2.5 text-xs text-amber-950 shadow-2xs"
                >
                    <Info class="h-4 w-4 text-amber-700 shrink-0 mt-0.5" />
                    <div>
                        <strong class="block font-black">Pilih Nama Petugas di Atas</strong>
                        <span class="text-[11px] text-amber-800">
                            Data laporan, status sesi, serta deteksi terlewat akan menyesuaikan sesuai petugas yang Anda pilih.
                        </span>
                    </div>
                </div>

                <!-- Alert khusus jika sesi baru Serah Terima saja tanpa laporan per jam -->
                <div
                    v-if="activeSessionSerahTerimas.length > 0 && activeSessionHourlyReports.length === 0"
                    class="p-3.5 rounded-2xl bg-amber-50 border-2 border-amber-300 flex items-start gap-2.5 text-xs text-amber-950 shadow-2xs"
                >
                    <AlertTriangle class="h-4 w-4 text-amber-600 shrink-0 mt-0.5" />
                    <div>
                        <strong class="block font-black">
                            Pengingat Wajib Laporan Per Jam ({{ currentActiveInterval }})
                        </strong>
                        <span>
                            Sesi ini baru mencatat <strong>{{ latestActiveSerahTerima?.jenis || "Serah Terima Jaga" }}</strong>. Jangan lupa tetap mengisi <strong>Laporan Pengecekan Per Jam</strong> juga!
                        </span>
                    </div>
                </div>

                <!-- DETEKSI TERLEWAT MELAPORKAN (DEFAULT DISEMBUNYIKAN, BISA DIBUKA/TUTUP) -->
                <div
                    v-if="hasMissedDetection"
                    class="bg-white rounded-2xl border-2 border-orange-300 shadow-xs overflow-hidden"
                >
                    <button
                        type="button"
                        @click="isMissedDetectionExpanded = !isMissedDetectionExpanded"
                        class="w-full text-left px-4 py-3 bg-orange-50 hover:bg-orange-100/80 transition-colors flex items-center justify-between gap-2 cursor-pointer"
                        :class="isMissedDetectionExpanded ? 'border-b border-orange-200' : ''"
                    >
                        <div class="flex items-center gap-2 min-w-0 flex-1">
                            <div class="h-7 w-7 rounded-lg bg-orange-700 text-white flex items-center justify-center shrink-0">
                                <AlertCircle class="h-4 w-4" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-xs sm:text-sm font-black text-orange-950 leading-tight">
                                    Deteksi Terlewat Melaporkan
                                </h3>
                                <p class="text-[10.5px] font-semibold text-orange-800">
                                    {{ isMissedDetectionExpanded ? 'Sembunyikan' : 'Tampilkan' }}
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0 flex-wrap justify-end">
                            <span
                                v-if="earliestDeadlineInfoFor()?.at"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-mono font-black border tabular-nums"
                                :class="
                                    isKlarifikasiDeadlineUrgent(earliestDeadlineInfoFor().at)
                                        ? 'bg-rose-700 text-white border-rose-700'
                                        : 'bg-white text-orange-900 border-orange-300'
                                "
                                :title="earliestDeadlineInfoFor()?.label ? `Batas terdekat: ${earliestDeadlineInfoFor().label}` : ''"
                            >
                                <Clock class="h-2.5 w-2.5 shrink-0" />
                                <span>{{ formatKlarifikasiCountdown(earliestDeadlineInfoFor().at) }}</span>
                            </span>
                            <span
                                v-if="totalMissedDetectedForOfficer > 0"
                                class="px-2 py-0.5 rounded-md text-[10px] font-black bg-orange-700 text-white"
                            >
                                {{ totalMissedDetectedForOfficer }} Terlewat
                            </span>
                            <span
                                v-if="detectedMissedOfficers.some((o) => (o.pending_count || 0) > 0)"
                                class="px-2 py-0.5 rounded-md text-[10px] font-black bg-sky-700 text-white"
                            >
                                {{ detectedMissedOfficers.reduce((s, o) => s + (o.pending_count || 0), 0) }} Belum Lanjut
                            </span>
                            <span class="h-7 w-7 rounded-lg bg-white/80 border border-orange-200 flex items-center justify-center text-orange-700 shrink-0">
                                <ChevronUp v-if="isMissedDetectionExpanded" class="h-4 w-4" />
                                <ChevronDown v-else class="h-4 w-4" />
                            </span>
                        </div>
                    </button>

                    <div v-if="isMissedDetectionExpanded" class="p-3 sm:p-4 space-y-2.5 animate-in fade-in duration-150">
                        <!-- Daftar Per Petugas yang Terdeteksi Terlewat / Belum Melanjutkan -->
                        <div
                            v-for="off in detectedMissedOfficers"
                            :key="'miss-off-' + off.petugas_id"
                            class="rounded-xl border border-orange-200 bg-orange-50/40 p-3 space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <div class="h-7 w-7 rounded-lg bg-orange-600 text-white font-black text-xs flex items-center justify-center shrink-0">
                                        {{ off.nama.charAt(0) }}
                                    </div>
                                    <div class="min-w-0">
                                        <span class="block text-xs font-black text-slate-900 truncate">{{ off.nama }}</span>
                                        <span class="block text-[10px] text-slate-500 truncate">{{ off.jabatan }}</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span
                                        v-if="off.missed_count > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-black bg-orange-100 text-orange-800 border border-orange-300"
                                    >
                                        {{ off.missed_count }} Terlewat
                                    </span>
                                    <span
                                        v-if="(off.pending_count || 0) > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-black bg-sky-100 text-sky-800 border border-sky-300"
                                    >
                                        {{ off.pending_count }} Belum Lanjut
                                    </span>
                                </div>
                            </div>

                            <!-- Item yang Sudah Terlewat (Perlu Klarifikasi) -->
                            <div v-if="(off.items || []).length > 0" class="space-y-1.5 max-h-72 overflow-y-auto pr-0.5">
                                <div
                                    v-for="mItem in off.items"
                                    :key="mItem.id"
                                    class="flex items-center justify-between gap-2 bg-white rounded-lg border border-orange-200/80 px-2.5 py-2"
                                >
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="inline-block text-[9.5px] font-black uppercase tracking-wider text-orange-700">
                                                {{ mItem.jenis_label }}
                                            </span>
                                            <span
                                                v-if="mItem.klarifikasi_deadline_at"
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[9.5px] font-mono font-bold border tabular-nums"
                                                :class="
                                                    isKlarifikasiDeadlineUrgent(mItem.klarifikasi_deadline_at)
                                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                        : 'bg-amber-50 text-amber-800 border-amber-200'
                                                "
                                                :title="mItem.klarifikasi_deadline_label ? `Batas hingga ${mItem.klarifikasi_deadline_label}` : ''"
                                            >
                                                <Clock class="h-2.5 w-2.5 shrink-0" />
                                                <span>Batas {{ formatKlarifikasiCountdown(mItem.klarifikasi_deadline_at) }}</span>
                                            </span>
                                        </div>
                                        <p class="text-[11px] font-bold text-slate-800 leading-snug">
                                            {{ mItem.title }}
                                        </p>
                                        <p v-if="mItem.subtitle" class="text-[10px] text-slate-500 leading-snug">
                                            {{ mItem.subtitle }}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        :disabled="!canSelectReportActions"
                                        @click="openKlarifikasiFromDetection(mItem, off.petugas_id)"
                                        class="px-2.5 py-1 rounded-lg bg-orange-700 hover:bg-orange-800 text-white text-[10.5px] font-black cursor-pointer shrink-0 disabled:opacity-50 disabled:cursor-not-allowed"
                                    >
                                        Klarifikasi
                                    </button>
                                </div>
                            </div>

                            <!-- Item yang Baru Dilakukan Awalnya, Belum Dilanjutkan -->
                            <div v-if="(off.pending_items || []).length > 0" class="space-y-1.5">
                                <div
                                    v-for="pItem in off.pending_items"
                                    :key="pItem.id"
                                    class="flex items-center justify-between gap-2 bg-white rounded-lg border border-sky-200 px-2.5 py-2"
                                >
                                    <div class="min-w-0 flex-1">
                                        <span class="inline-block text-[9.5px] font-black uppercase tracking-wider text-sky-700">
                                            {{ pItem.jenis_label }}
                                        </span>
                                        <p class="text-[11px] font-bold text-slate-800 leading-snug">
                                            {{ pItem.title }}
                                        </p>
                                        <p class="text-[10.5px] text-slate-600 leading-snug">
                                            {{ pItem.subtitle }}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        :disabled="!canSelectReportActions"
                                        @click="openDirectFormFromDetection(pItem, off.petugas_id)"
                                        class="px-2.5 py-1 rounded-lg bg-sky-700 hover:bg-sky-800 text-white text-[10.5px] font-black cursor-pointer shrink-0 disabled:opacity-50 disabled:cursor-not-allowed"
                                    >
                                        {{ pItem.action_label || 'Lanjutkan' }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Item Terlewat yang Belum Teridentifikasi Petugasnya (Misal Belum Ada Masuk Jaga Sama Sekali) -->
                        <div
                            v-if="detectedUnassignedMissed.length > 0"
                            class="rounded-xl border border-amber-200 bg-amber-50/50 p-3 space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-black text-amber-950">
                                    Petugas Piket Belum Tercatat (Belum Masuk Jaga)
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300 shrink-0">
                                    Perlu Cek Tim
                                </span>
                            </div>
                            <div class="space-y-1.5">
                                <div
                                    v-for="uItem in detectedUnassignedMissed"
                                    :key="uItem.id"
                                    class="flex items-center justify-between gap-2 bg-white rounded-lg border border-amber-200 px-2.5 py-2"
                                >
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="inline-block text-[9.5px] font-black uppercase tracking-wider text-amber-700">
                                                {{ uItem.jenis_label }}
                                            </span>
                                            <span
                                                v-if="uItem.klarifikasi_deadline_at"
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[9.5px] font-mono font-bold border tabular-nums"
                                                :class="
                                                    isKlarifikasiDeadlineUrgent(uItem.klarifikasi_deadline_at)
                                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                        : 'bg-amber-50 text-amber-800 border-amber-200'
                                                "
                                            >
                                                <Clock class="h-2.5 w-2.5 shrink-0" />
                                                <span>Batas {{ formatKlarifikasiCountdown(uItem.klarifikasi_deadline_at) }}</span>
                                            </span>
                                        </div>
                                        <p class="text-[11px] font-bold text-slate-800 leading-snug">{{ uItem.title }}</p>
                                        <p class="text-[10px] text-slate-500 leading-snug">{{ uItem.subtitle }}</p>
                                    </div>
                                    <button
                                        type="button"
                                        :disabled="!canSelectReportActions"
                                        @click="openKlarifikasiFromDetection(uItem, null)"
                                        class="px-2.5 py-1 rounded-lg bg-orange-700 hover:bg-orange-800 text-white text-[10.5px] font-black cursor-pointer shrink-0 disabled:opacity-50 disabled:cursor-not-allowed"
                                    >
                                        Klarifikasi
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-2.5 sm:gap-3">
                    <!-- 1. Pengecekan Per Jam -->
                    <button
                        type="button"
                        :disabled="!canSelectReportActions"
                        @click="openPengecekanTab"
                        class="w-full text-left bg-white hover:bg-sky-50/70 active:scale-[0.99] rounded-2xl border-2 p-4 shadow-2xs transition-all cursor-pointer flex items-start justify-between gap-3 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-white disabled:active:scale-100"
                        :class="
                            activeSessionSerahTerimas.length > 0 && activeSessionHourlyReports.length === 0
                                ? 'border-amber-400 ring-2 ring-amber-200/70'
                                : 'border-slate-200 hover:border-sky-300'
                        "
                    >
                        <div class="flex items-start gap-3 min-w-0 flex-1">
                            <div class="h-11 w-11 rounded-2xl bg-sky-100 text-sky-700 flex items-center justify-center shrink-0 border border-sky-200">
                                <Clock class="h-5 w-5" />
                            </div>
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-black text-slate-900">1. Laporan Pengecekan Per Jam</span>
                                    <span
                                        v-if="activeSessionHourlyReports.length > 0"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200"
                                    >
                                        Sudah Dilaporkan ({{ activeSessionHourlyReports.length }})
                                    </span>
                                    <span
                                        v-else-if="activeSessionSerahTerimas.length > 0"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-black bg-rose-100 text-rose-700 border border-rose-200"
                                    >
                                        Wajib Diisi
                                    </span>
                                    <span
                                        v-else
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-100 text-sky-800 border border-sky-200"
                                    >
                                        Sesi {{ currentActiveInterval }}
                                    </span>
                                    <span
                                        v-if="missedCountFor('pengecekan') > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-black bg-orange-100 text-orange-800 border border-orange-300"
                                    >
                                        {{ missedCountFor('pengecekan') }} Terlewat
                                    </span>
                                </div>
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Pengecekan rutin kondisi 21 area kerja SPPG, situasi sekitar, tamu/supplier & foto langsung setiap jam.
                                </p>
                            </div>
                        </div>
                    </button>

                    <!-- 2. Serah Terima Jaga -->
                    <button
                        type="button"
                        :disabled="!canSelectReportActions"
                        @click="openMenuReportMode('serah_terima')"
                        class="w-full text-left bg-white hover:bg-indigo-50/70 active:scale-[0.99] rounded-2xl border border-slate-200 hover:border-indigo-300 p-4 shadow-2xs transition-all cursor-pointer flex items-start justify-between gap-3 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-white disabled:hover:border-slate-200 disabled:active:scale-100"
                    >
                        <div class="flex items-start gap-3 min-w-0 flex-1">
                            <div class="h-11 w-11 rounded-2xl bg-indigo-100 text-indigo-700 flex items-center justify-center shrink-0 border border-indigo-200">
                                <ArrowLeftRight class="h-5 w-5" />
                            </div>
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-black text-slate-900">2. Serah Terima (Masuk Jaga / Lepas Jaga)</span>
                                    <span
                                        v-if="activeSessionSerahTerimas.length > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 border border-indigo-200"
                                    >
                                        Tercatat: {{ latestActiveSerahTerima?.jenis }}
                                    </span>
                                    <span
                                        v-if="missedCountFor('serah_terima') > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-black bg-orange-100 text-orange-800 border border-orange-300"
                                    >
                                        {{ missedCountFor('serah_terima') }} Terlewat
                                    </span>
                                </div>
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Wajib diisi saat petugas mulai bertugas (Masuk Jaga) atau mengakhiri giliran jaga (Lepas Jaga).
                                </p>
                            </div>
                        </div>
                    </button>

                    <!-- 3. Keluar Jaga -->
                    <button
                        type="button"
                        :disabled="!canOpenKeluarJaga"
                        @click="openMenuReportMode('keluar_jaga')"
                        class="w-full text-left bg-white hover:bg-amber-50/70 active:scale-[0.99] rounded-2xl border border-slate-200 hover:border-amber-300 p-4 shadow-2xs transition-all cursor-pointer flex items-start justify-between gap-3 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-white disabled:hover:border-slate-200 disabled:active:scale-100"
                    >
                        <div class="flex items-start gap-3 min-w-0 flex-1">
                            <div class="h-11 w-11 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 border border-amber-200">
                                <LogOut class="h-5 w-5" />
                            </div>
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-black text-slate-900">3. Izin Keluar Jaga</span>
                                    <span
                                        v-if="hasActiveIzinKeluar"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200"
                                    >
                                        Sudah Terlapor • Selesaikan Kembali Jaga Dahulu
                                    </span>
                                    <span
                                        v-if="missedCountFor('keluar_jaga') > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-black bg-orange-100 text-orange-800 border border-orange-300"
                                    >
                                        {{ missedCountFor('keluar_jaga') }} Terlewat
                                    </span>
                                </div>
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Diisi sebelum meninggalkan pos SPPG sementara (dinas luar, pengawalan, atau keperluan mendesak).
                                </p>
                            </div>
                        </div>
                    </button>

                    <!-- 4. Sedang di Luar -->
                    <button
                        type="button"
                        :disabled="!canOpenSedangDiluar"
                        @click="openMenuReportMode('sedang_diluar')"
                        class="w-full text-left bg-white hover:bg-sky-50/70 active:scale-[0.99] rounded-2xl border p-4 shadow-2xs transition-all cursor-pointer flex items-start justify-between gap-3 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-white disabled:hover:border-slate-200 disabled:active:scale-100"
                        :class="
                            hasActiveIzinKeluar && !hasReportedSedangDiluar
                                ? 'border-cyan-400 ring-2 ring-cyan-200/70'
                                : 'border-slate-200 hover:border-sky-300'
                        "
                    >
                        <div class="flex items-start gap-3 min-w-0 flex-1">
                            <div class="h-11 w-11 rounded-2xl bg-cyan-100 text-cyan-700 flex items-center justify-center shrink-0 border border-cyan-200">
                                <MapPin class="h-5 w-5" />
                            </div>
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-black text-slate-900">4. Sedang di Luar Pos</span>
                                    <span
                                        v-if="!hasActiveIzinKeluar && selectedPetugasId"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200"
                                    >
                                        Terkunci (Isi Izin Keluar Dulu)
                                    </span>
                                    <span
                                        v-else-if="hasActiveIzinKeluar && !hasReportedSedangDiluar"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-black bg-cyan-700 text-white"
                                    >
                                        Wajib Diisi &bull; Sedang Keluar
                                    </span>
                                    <span
                                        v-else-if="hasActiveIzinKeluar"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"
                                    >
                                        Sudah Dilaporkan (Bisa Update Posisi)
                                    </span>
                                    <span
                                        v-if="missedCountFor('sedang_diluar') > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-black bg-orange-100 text-orange-800 border border-orange-300"
                                    >
                                        {{ missedCountFor('sedang_diluar') }} Terlewat
                                    </span>
                                </div>
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Update posisi & foto langsung ketika petugas telah tiba di tujuan atau sedang bertugas di luar pos.
                                </p>
                            </div>
                        </div>
                    </button>

                    <!-- 5. Kembali Jaga -->
                    <button
                        type="button"
                        :disabled="!canOpenKembaliJaga"
                        @click="openMenuReportMode('kembali_jaga')"
                        class="w-full text-left bg-white hover:bg-emerald-50/70 active:scale-[0.99] rounded-2xl border p-4 shadow-2xs transition-all cursor-pointer flex items-start justify-between gap-3 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-white disabled:active:scale-100"
                        :class="
                            canOpenKembaliJaga
                                ? 'border-rose-300 ring-2 ring-rose-200/70'
                                : 'border-slate-200 hover:border-emerald-300'
                        "
                    >
                        <div class="flex items-start gap-3 min-w-0 flex-1">
                            <div class="h-11 w-11 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 border border-emerald-200">
                                <LogIn class="h-5 w-5" />
                            </div>
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-black text-slate-900">5. Kembali Jaga ke Pos</span>
                                    <span
                                        v-if="!hasActiveIzinKeluar && selectedPetugasId"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200"
                                    >
                                        Terkunci (Belum Izin Keluar)
                                    </span>
                                    <span
                                        v-else-if="hasActiveIzinKeluar && !hasReportedSedangDiluar"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200"
                                    >
                                        Terkunci (Lapor Sedang di Luar Dulu)
                                    </span>
                                    <span
                                        v-else-if="canOpenKembaliJaga"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-black bg-rose-700 text-white"
                                    >
                                        Siap Konfirmasi Kembali ke Pos
                                    </span>
                                    <span
                                        v-if="missedCountFor('kembali_jaga') > 0"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-black bg-orange-100 text-orange-800 border border-orange-300"
                                    >
                                        {{ missedCountFor('kembali_jaga') }} Terlewat
                                    </span>
                                </div>
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Konfirmasi tiba kembali di Pos Penjagaan SPPG setelah selesai izin keluar jaga.
                                </p>
                            </div>
                        </div>
                    </button>

                    <!-- Menu 6 sengaja tidak ditampilkan langsung di menu utama; klarifikasi hanya diakses melalui masing-masing jenis laporan jika ada yang terlewat. -->
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- KLARIFIKASI LAPORAN TERLEWAT (PER JENIS LAPORAN)             -->
            <!-- ============================================================ -->
            <div
                v-else-if="activeMode === 'klarifikasi'"
                class="space-y-3.5 sm:space-y-4 animate-in fade-in"
            >
                <div class="bg-amber-800 text-white p-4 rounded-2xl shadow-xs space-y-2">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2">
                            <AlertCircle class="h-5 w-5 shrink-0" />
                            <h3 class="text-sm sm:text-base font-black">Klarifikasi {{ activeKlarifikasiTypeMeta.label }} Terlewat</h3>
                        </div>
                        <button
                            type="button"
                            @click="enterFormMode(formKlarifikasi.jenis_laporan)"
                            class="px-2.5 py-1 rounded-lg bg-white/20 hover:bg-white/30 text-white text-[11px] font-bold border border-white/25 cursor-pointer"
                        >
                            Kembali ke Form {{ activeKlarifikasiTypeMeta.short }}
                        </button>
                    </div>
                    <p class="text-[11px] sm:text-xs text-amber-50 leading-relaxed">
                        Khusus mengisi klarifikasi laporan <strong>{{ activeKlarifikasiTypeMeta.label }}</strong> yang terlewat. Data dicatat dengan waktu kirim asli sebagai <strong>Klarifikasi Terlambat</strong>.
                    </p>
                    <div
                        v-if="activeKlarifikasiDeadlineInfo?.at"
                        class="mt-1 px-3 py-2 rounded-xl bg-slate-950/25 border border-white/25 flex items-center justify-between gap-2 flex-wrap"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <Clock class="h-4 w-4 text-amber-200 shrink-0" />
                            <div class="min-w-0">
                                <span class="block text-[10px] uppercase tracking-wider font-bold text-amber-100">
                                    Sisa Waktu Batas Klarifikasi
                                </span>
                                <span v-if="activeKlarifikasiDeadlineInfo.label" class="block text-[10.5px] text-white/90 truncate">
                                    Berakhir {{ activeKlarifikasiDeadlineInfo.label }}
                                </span>
                            </div>
                        </div>
                        <span
                            class="px-2.5 py-1 rounded-lg font-mono font-black text-xs sm:text-sm tracking-wider tabular-nums shadow-2xs shrink-0"
                            :class="
                                isKlarifikasiDeadlineUrgent(activeKlarifikasiDeadlineInfo.at)
                                    ? 'bg-rose-700 text-white'
                                    : 'bg-white text-orange-950'
                            "
                        >
                            {{ formatKlarifikasiCountdown(activeKlarifikasiDeadlineInfo.at) }}
                        </span>
                    </div>
                </div>

                <!-- TAMPILKAN PENGALIHAN JENIS LAIN HANYA JIKA MEMANG ADA >1 JENIS YG TERLEWAT -->
                <div v-if="availableKlarifikasiTypes.length > 1" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs space-y-2.5">
                    <label class="text-xs font-black uppercase tracking-wider text-slate-700 block">
                        Jenis Laporan yang Terlewat Lainnya
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="t in availableKlarifikasiTypes"
                            :key="t.key"
                            type="button"
                            @click="selectKlarifikasiType(t.key)"
                            class="px-3 py-2 rounded-xl border-2 text-xs font-bold transition-all cursor-pointer flex items-center gap-1.5"
                            :class="
                                formKlarifikasi.jenis_laporan === t.key
                                    ? 'border-orange-500 bg-orange-50 text-orange-900 shadow-2xs'
                                    : 'border-slate-200 bg-white text-slate-700 hover:border-orange-300'
                            "
                        >
                            <span>{{ t.label }}</span>
                            <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black bg-orange-100 text-orange-800 border border-orange-200">
                                {{ missedCountFor(t.key) }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- JIKA JENIS = PENGECEKAN PER JAM -->
                <template v-if="formKlarifikasi.jenis_laporan === 'pengecekan' && cyclesWithMissedPengecekan.length > 0">
                    <div v-if="cyclesWithMissedPengecekan.length > 1" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs space-y-2.5">
                        <label class="text-xs font-black uppercase tracking-wider text-slate-700 block">
                            Pilih Siklus Jaga <span class="text-rose-500">*</span>
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <button
                                v-for="cyc in cyclesWithMissedPengecekan"
                                :key="cyc.key"
                                type="button"
                                @click="selectKlarifikasiCycle(cyc.key)"
                                class="text-left p-3 rounded-xl border-2 transition-all cursor-pointer space-y-1"
                                :class="
                                    formKlarifikasi.cycle_key === cyc.key
                                        ? 'border-orange-500 bg-orange-50/70'
                                        : 'border-slate-200 bg-white hover:border-slate-300'
                                "
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-black text-slate-900">{{ cyc.label }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-orange-100 text-orange-800 border border-orange-200">
                                        {{ cyc.missed_slots?.length || 0 }} Terlewat
                                    </span>
                                </div>
                                <span class="block text-[10.5px] text-slate-500 leading-snug">{{ cyc.date_range_label }}</span>
                                <span
                                    v-if="cyc.klarifikasi_deadline_at"
                                    class="inline-flex items-center gap-1 text-[10px] font-mono font-bold tabular-nums"
                                    :class="isKlarifikasiDeadlineUrgent(cyc.klarifikasi_deadline_at) ? 'text-rose-600' : 'text-orange-700'"
                                >
                                    <Clock class="h-3 w-3 shrink-0" />
                                    <span>Sisa {{ formatKlarifikasiCountdown(cyc.klarifikasi_deadline_at) }}</span>
                                </span>
                            </button>
                        </div>
                    </div>

                    <div
                        id="field-klarifikasi-slot"
                        class="bg-white rounded-2xl border p-4 shadow-2xs space-y-2.5"
                        :class="errorsKlarifikasi.jam ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'"
                    >
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <label class="text-xs font-black uppercase tracking-wider text-slate-700">
                                2. Pilih Jam yang Terlewat <span class="text-rose-500">*</span>
                            </label>
                            <span v-if="activeKlarifikasiCycleObj" class="text-[10.5px] font-semibold text-orange-700">
                                {{ activeKlarifikasiCycleObj.label }}
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-64 overflow-y-auto pr-1">
                            <button
                                v-for="slot in activeKlarifikasiCycleObj?.missed_slots || []"
                                :key="`${slot.session_date}-${slot.jam}`"
                                type="button"
                                @click="selectKlarifikasiSlot(slot)"
                                class="text-left p-2.5 rounded-xl border-2 transition-all cursor-pointer flex items-center justify-between gap-2"
                                :class="
                                    formKlarifikasi.jam === slot.jam && formKlarifikasi.session_date === slot.session_date
                                        ? 'border-orange-500 bg-orange-50 ring-1 ring-orange-200'
                                        : 'border-slate-200 bg-slate-50/50 hover:border-orange-300'
                                "
                            >
                                <div class="min-w-0">
                                    <span class="block font-mono font-black text-xs text-slate-900">{{ slot.jam }}</span>
                                    <span class="block text-[10.5px] text-slate-500 truncate">
                                        {{ slot.hari_tanggal }}
                                        <span v-if="slot.is_next_day" class="text-indigo-600 font-bold">(Hari Berikutnya)</span>
                                    </span>
                                    <span v-if="slot.petugas_nama" class="inline-block mt-0.5 text-[10px] font-bold text-orange-700">
                                        Piket: {{ slot.petugas_nama }}
                                    </span>
                                    <span
                                        v-if="slot.klarifikasi_deadline_at"
                                        class="inline-flex items-center gap-1 mt-0.5 ml-1.5 text-[9.5px] font-mono font-bold tabular-nums"
                                        :class="isKlarifikasiDeadlineUrgent(slot.klarifikasi_deadline_at) ? 'text-rose-600' : 'text-slate-500'"
                                    >
                                        <Clock class="h-2.5 w-2.5 shrink-0" />
                                        <span>{{ formatKlarifikasiCountdown(slot.klarifikasi_deadline_at) }}</span>
                                    </span>
                                </div>
                                <CheckCircle2
                                    v-if="formKlarifikasi.jam === slot.jam && formKlarifikasi.session_date === slot.session_date"
                                    class="h-4 w-4 text-orange-600 shrink-0"
                                />
                            </button>
                        </div>

                        <p v-if="errorsKlarifikasi.jam" class="text-xs font-bold text-rose-600 flex items-center gap-1.5">
                            <AlertCircle class="h-4 w-4 shrink-0" />
                            <span>{{ errorsKlarifikasi.jam }}</span>
                        </p>
                    </div>
                </template>

                <!-- JIKA JENIS = SERAH TERIMA / IZIN KELUAR / SEDANG DI LUAR / KEMBALI JAGA -->
                <template v-else-if="activeNonJamMissedItems.length > 0">
                    <div
                        id="field-klarifikasi-item"
                        class="bg-white rounded-2xl border p-4 shadow-2xs space-y-2.5"
                        :class="errorsKlarifikasi.item ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'"
                    >
                        <label class="text-xs font-black uppercase tracking-wider text-slate-700 block">
                            2. Pilih {{ activeKlarifikasiTypeMeta.label }} yang Terlewat <span class="text-rose-500">*</span>
                        </label>
                        <div class="space-y-2">
                            <button
                                v-for="item in activeNonJamMissedItems"
                                :key="item.id"
                                type="button"
                                @click="selectNonJamMissedItem(item)"
                                class="w-full text-left p-3 rounded-xl border-2 transition-all cursor-pointer flex items-start justify-between gap-2.5"
                                :class="
                                    formKlarifikasi.selected_item_id === item.id
                                        ? 'border-orange-500 bg-orange-50/70 ring-1 ring-orange-200'
                                        : 'border-slate-200 bg-slate-50/50 hover:border-orange-300'
                                "
                            >
                                <div class="min-w-0 space-y-0.5">
                                    <span class="block text-xs font-black text-slate-900">{{ item.title }}</span>
                                    <span class="block text-[11px] text-slate-600 leading-snug">{{ item.subtitle }}</span>
                                    <span
                                        v-if="item.klarifikasi_deadline_at"
                                        class="inline-flex items-center gap-1 pt-0.5 text-[10px] font-mono font-bold tabular-nums"
                                        :class="isKlarifikasiDeadlineUrgent(item.klarifikasi_deadline_at) ? 'text-rose-600' : 'text-orange-700'"
                                    >
                                        <Clock class="h-3 w-3 shrink-0" />
                                        <span>Batas klarifikasi: {{ formatKlarifikasiCountdown(item.klarifikasi_deadline_at) }} ({{ item.klarifikasi_deadline_label }})</span>
                                    </span>
                                </div>
                                <CheckCircle2
                                    v-if="formKlarifikasi.selected_item_id === item.id"
                                    class="h-4 w-4 text-orange-600 shrink-0 mt-0.5"
                                />
                            </button>
                        </div>
                        <p v-if="errorsKlarifikasi.item" class="text-xs font-bold text-rose-600 flex items-center gap-1.5">
                            <AlertCircle class="h-4 w-4 shrink-0" />
                            <span>{{ errorsKlarifikasi.item }}</span>
                        </p>
                    </div>
                </template>

                <!-- 3. DETAIL ISIAN KLARIFIKASI -->
                <div v-if="availableKlarifikasiTypes.length > 0 || (formKlarifikasi.jenis_laporan === 'pengecekan' && cyclesWithMissedPengecekan.length > 0)" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs space-y-4">
                    <!-- Petugas (otomatis mengikuti petugas aktif yang dipilih di awal) -->
                    <div
                        v-if="formKlarifikasi.jenis_laporan === 'pengecekan' || (formKlarifikasi.jenis_laporan === 'serah_terima' && !selectedNonJamMissedItem?.petugas_id)"
                        id="field-klarifikasi-petugas"
                        class="space-y-2"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <label class="text-xs font-black uppercase tracking-wider text-slate-700">
                                3. Petugas yang Bertugas
                            </label>
                            <button
                                type="button"
                                @click="requestBackToMenu"
                                class="text-[11px] font-bold text-orange-700 hover:text-orange-900 underline cursor-pointer"
                            >
                                Ganti Petugas
                            </button>
                        </div>
                        <div class="flex items-center justify-between gap-3 p-3 rounded-xl border-2 border-orange-300 bg-orange-50/60">
                            <div class="min-w-0">
                                <span class="block text-xs font-black text-slate-900 truncate">{{ selectedPetugas?.nama || selectedPetugasKlarifikasiNama }}</span>
                                <span class="block text-[10.5px] text-slate-500 truncate">{{ formatPetugasJabatan(selectedPetugas?.jabatan || "Petugas Keamanan") }}</span>
                            </div>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black bg-orange-600 text-white shrink-0">Aktif</span>
                        </div>
                        <p v-if="errorsKlarifikasi.petugas_id" class="text-xs font-bold text-rose-600 flex items-center gap-1.5">
                            <AlertCircle class="h-4 w-4 shrink-0" />
                            <span>{{ errorsKlarifikasi.petugas_id }}</span>
                        </p>
                    </div>

                    <!-- Field Tambahan Khusus Klarifikasi Izin Keluar -->
                    <div v-if="formKlarifikasi.jenis_laporan === 'keluar_jaga'" id="field-klarifikasi-tujuan" class="space-y-3">
                        <div class="space-y-1.5">
                            <label class="text-xs font-black uppercase tracking-wider text-slate-700 block">
                                Tujuan Keluar Pos <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="formKlarifikasi.lokasi_tujuan"
                                type="text"
                                placeholder="Contoh: Pasar Buleleng / Antar Dokumen / Pengawalan"
                                class="w-full rounded-xl border text-xs p-2.5"
                                :class="errorsKlarifikasi.lokasi_tujuan ? 'border-rose-400 bg-rose-50/30' : 'border-slate-300'"
                            />
                            <p v-if="errorsKlarifikasi.lokasi_tujuan" class="text-xs font-bold text-rose-600 flex items-center gap-1.5">
                                <AlertCircle class="h-4 w-4 shrink-0" />
                                <span>{{ errorsKlarifikasi.lokasi_tujuan }}</span>
                            </p>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-black uppercase tracking-wider text-slate-700 block">
                                Keperluan Izin Keluar
                            </label>
                            <input
                                v-model="formKlarifikasi.keperluan"
                                type="text"
                                placeholder="Jelaskan keperluan keluar saat itu..."
                                class="w-full rounded-xl border border-slate-300 text-xs p-2.5"
                            />
                        </div>
                    </div>

                    <!-- Alasan Keterlambatan -->
                    <div id="field-klarifikasi-alasan" class="space-y-2 pt-2 border-t border-slate-100">
                        <label class="text-xs font-black uppercase tracking-wider text-slate-700 block">
                            Alasan Terlewat / Terlambat <span class="text-rose-500">*</span>
                        </label>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="al in KLARIFIKASI_ALASAN_OPTIONS"
                                :key="al"
                                type="button"
                                @click="formKlarifikasi.klarifikasi_alasan = al"
                                class="px-3 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer"
                                :class="
                                    formKlarifikasi.klarifikasi_alasan === al
                                        ? 'bg-orange-600 text-white border-orange-600 shadow-2xs'
                                        : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-orange-300'
                                "
                            >
                                {{ al }}
                            </button>
                        </div>
                        <p v-if="errorsKlarifikasi.klarifikasi_alasan" class="text-xs font-bold text-rose-600 flex items-center gap-1.5">
                            <AlertCircle class="h-4 w-4 shrink-0" />
                            <span>{{ errorsKlarifikasi.klarifikasi_alasan }}</span>
                        </p>
                    </div>

                    <!-- Kondisi Lingkungan (khusus klarifikasi pengecekan per jam) -->
                    <div v-if="formKlarifikasi.jenis_laporan === 'pengecekan'" id="field-klarifikasi-kondisi" class="space-y-2 pt-2 border-t border-slate-100">
                        <label class="text-xs font-black uppercase tracking-wider text-slate-700 block">
                            Kondisi Lingkungan pada Jam Tersebut <span class="text-rose-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="formKlarifikasi.kondisi = 'Aman'"
                                class="p-3 rounded-xl border-2 text-xs font-black flex items-center justify-center gap-1.5 cursor-pointer transition-all"
                                :class="
                                    formKlarifikasi.kondisi === 'Aman'
                                        ? 'border-emerald-500 bg-emerald-50 text-emerald-800'
                                        : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'
                                "
                            >
                                <Check class="h-4 w-4" />
                                <span>Aman Terkendali</span>
                            </button>
                            <button
                                type="button"
                                @click="formKlarifikasi.kondisi = 'Tidak Aman'"
                                class="p-3 rounded-xl border-2 text-xs font-black flex items-center justify-center gap-1.5 cursor-pointer transition-all"
                                :class="
                                    formKlarifikasi.kondisi === 'Tidak Aman'
                                        ? 'border-rose-500 bg-rose-50 text-rose-800'
                                        : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'
                                "
                            >
                                <AlertTriangle class="h-4 w-4" />
                                <span>Ada Kendala / Insiden</span>
                            </button>
                        </div>
                        <p v-if="errorsKlarifikasi.kondisi" class="text-xs font-bold text-rose-600 flex items-center gap-1.5">
                            <AlertCircle class="h-4 w-4 shrink-0" />
                            <span>{{ errorsKlarifikasi.kondisi }}</span>
                        </p>
                    </div>

                    <!-- Penjelasan / Uraian -->
                    <div id="field-klarifikasi-uraian" class="space-y-2 pt-2 border-t border-slate-100">
                        <label class="text-xs font-black uppercase tracking-wider text-slate-700 block">
                            Penjelasan Klarifikasi <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            v-model="formKlarifikasi.uraian_kejadian"
                            rows="3"
                            placeholder="Jelaskan alasan keterlambatan serta kondisi/aktivitas yang terjadi pada saat tersebut..."
                            class="w-full rounded-xl border text-xs sm:text-sm p-3 focus:ring-2 focus:ring-orange-500/20 focus:border-orange-500"
                            :class="errorsKlarifikasi.uraian_kejadian ? 'border-rose-400 bg-rose-50/30' : 'border-slate-300'"
                        ></textarea>
                        <p v-if="errorsKlarifikasi.uraian_kejadian" class="text-xs font-bold text-rose-600 flex items-center gap-1.5">
                            <AlertCircle class="h-4 w-4 shrink-0" />
                            <span>{{ errorsKlarifikasi.uraian_kejadian }}</span>
                        </p>
                    </div>
                </div>

                <!-- 4. POSISI & FOTO BUKTI KLARIFIKASI (WAJIB) -->
                <div
                    v-if="availableKlarifikasiTypes.length > 0 || (formKlarifikasi.jenis_laporan === 'pengecekan' && cyclesWithMissedPengecekan.length > 0)"
                    id="field-klarifikasi-foto"
                    class="bg-white rounded-2xl border p-4 shadow-2xs space-y-3"
                    :class="errorsKlarifikasi.foto ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'"
                >
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <label class="text-xs font-black uppercase tracking-wider text-slate-700">
                            Posisi & Foto Bukti Klarifikasi <span class="text-rose-500">*</span>
                        </label>
                        <span class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0">
                            Wajib Diisi
                        </span>
                    </div>

                    <input
                        v-model="formKlarifikasi.lokasi_nama"
                        type="text"
                        placeholder="Posisi saat mengisi klarifikasi (misal: Pos Penjagaan SPPG / Rumah)"
                        class="w-full rounded-xl border border-slate-300 text-xs p-2.5"
                    />

                    <KeamananLivePhotoBox
                        v-model="formKlarifikasi.foto"
                        label="Foto Bukti Klarifikasi"
                        stamp-category="Klarifikasi Terlambat"
                        :public-token="token"
                        :logo-url="bgnLogoUrl"
                        :sppg-name="unitSppg?.nama || ''"
                        :sppg-address="unitSppg?.alamat_lengkap || ''"
                        :lokasi="formKlarifikasi.lokasi_nama || 'Klarifikasi Mandiri'"
                        :latitude="liveLocation.latitude ?? formKlarifikasi.latitude"
                        :longitude="liveLocation.longitude ?? formKlarifikasi.longitude"
                        :required="true"
                        :allow-gallery="true"
                        :error="errorsKlarifikasi.foto"
                    />
                </div>

                <!-- TOMBOL KIRIM KLARIFIKASI -->
                <div v-if="availableKlarifikasiTypes.length > 0 || (formKlarifikasi.jenis_laporan === 'pengecekan' && cyclesWithMissedPengecekan.length > 0)" class="pt-1">
                    <button
                        type="button"
                        @click="handleKirimKlarifikasiClick"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="w-full py-3.5 px-4 rounded-2xl bg-orange-600 hover:bg-orange-700 active:bg-orange-800 text-white font-black text-sm shadow-md transition-all cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50"
                    >
                        <Send class="h-4 w-4" :class="isSubmitting ? 'animate-spin' : ''" />
                        <span>{{ isSubmitting ? "Mengirim Klarifikasi..." : `Kirim Klarifikasi ${activeKlarifikasiTypeMeta.short}` }}</span>
                    </button>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- MODE 1: LAPORAN PENGECEKAN                                   -->
            <!-- ============================================================ -->
            <div
                v-else-if="activeMode === 'pengecekan'"
                class="space-y-3.5 sm:space-y-4"
            >
                <!-- BANNER KLARIFIKASI (HANYA MUNCUL JIKA ADA PENGECEKAN JAM YANG TERLEWAT) -->
                <div
                    v-if="missedCountFor('pengecekan') > 0"
                    class="p-3.5 rounded-2xl bg-orange-50 border border-orange-300 flex items-center justify-between gap-2.5 flex-wrap shadow-2xs"
                >
                    <div class="flex items-start gap-2.5 min-w-0">
                        <AlertCircle class="h-4 w-4 text-orange-600 shrink-0 mt-0.5" />
                        <div class="text-xs text-orange-950">
                            <strong class="block font-black">Ada {{ missedCountFor('pengecekan') }} Jam Pengecekan yang Terlewat</strong>
                            <span class="text-[11px] text-orange-800 block">Anda bisa mengisi klarifikasinya tanpa mengganggu sesi aktif saat ini.</span>
                            <span
                                v-if="earliestDeadlineInfoFor('pengecekan')?.at"
                                class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-md text-[10px] font-mono font-bold border tabular-nums"
                                :class="isKlarifikasiDeadlineUrgent(earliestDeadlineInfoFor('pengecekan').at) ? 'bg-rose-100 text-rose-800 border-rose-300' : 'bg-white text-orange-900 border-orange-200'"
                            >
                                <Clock class="h-3 w-3 shrink-0" />
                                <span>Batas: {{ formatKlarifikasiCountdown(earliestDeadlineInfoFor('pengecekan').at) }}</span>
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="openKlarifikasiMode('pengecekan')"
                        class="px-3 py-1.5 rounded-xl bg-orange-700 hover:bg-orange-800 text-white text-xs font-black shadow-2xs cursor-pointer shrink-0"
                    >
                        Klarifikasi Sekarang
                    </button>
                </div>

                <!-- MODE STANDBY MENUNGGU SESI JAM BERIKUTNYA -->
                <div
                    v-if="isWaitingForNextSession"
                    class="bg-white rounded-2xl border-2 border-amber-300 p-5 sm:p-6 shadow-sm text-center space-y-4 animate-in fade-in"
                >
                    <div
                        class="h-14 w-14 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center mx-auto border border-amber-200"
                    >
                        <Clock class="h-7 w-7" />
                    </div>
                    <div class="space-y-1.5">
                        <span
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-extrabold border border-emerald-200"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            Sesi {{ currentActiveInterval }} Sudah Terlaporkan
                        </span>
                        <h2 class="text-base sm:text-lg font-black text-slate-900 pt-1">
                            Menunggu Sesi Jam Berikutnya
                        </h2>
                        <p class="text-xs text-slate-600 max-w-md mx-auto leading-relaxed">
                            Anda memilih untuk menunggu giliran laporan berikutnya pada rentang
                            <strong class="text-slate-900">{{ nextActiveInterval }}</strong>.
                            Formulir akan terbuka otomatis ketika pergantian jam tiba.
                        </p>
                    </div>

                    <div
                        class="inline-flex flex-col items-center px-5 py-3 rounded-2xl bg-slate-900 text-white shadow-xs"
                    >
                        <span class="text-[10px] uppercase tracking-wider text-sky-300 font-bold">
                            Sisa Waktu Menuju {{ nextActiveInterval }}
                        </span>
                        <span class="text-2xl font-mono font-black tracking-wider mt-0.5 tabular-nums">
                            {{ countdownToNextHourText }}
                        </span>
                    </div>

                    <div class="pt-1 flex flex-col sm:flex-row items-center justify-center gap-2">
                        <button
                            type="button"
                            @click="handleChooseReportAgain"
                            class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold text-xs shadow-xs cursor-pointer flex items-center justify-center gap-1.5 transition-colors"
                        >
                            <Send class="h-3.5 w-3.5" />
                            <span>Tetap Buat Laporan Tambahan Sekarang</span>
                        </button>
                    </div>
                </div>

                <template v-else>
                <!-- Informasi jika rentang jam ini telah terisi laporan sebelumnya -->
                <div
                    v-if="filledJamMap[currentActiveInterval]?.length > 0"
                    class="p-3.5 bg-blue-50 rounded-2xl border border-blue-200 text-xs text-blue-900 space-y-2 shadow-2xs"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <CheckCircle2
                                class="h-4 w-4 text-blue-600 shrink-0"
                            />
                            <span class="font-bold truncate">
                                {{ filledJamMap[currentActiveInterval].length }}
                                Laporan telah tersimpan di rentang
                                {{ currentActiveInterval }}
                            </span>
                        </div>
                        <button
                            type="button"
                            @click="showPreviousReports = !showPreviousReports"
                            class="text-[11px] font-bold text-blue-700 underline hover:text-blue-900 cursor-pointer shrink-0"
                        >
                            {{
                                showPreviousReports
                                    ? "Tutup Rincian"
                                    : "Lihat Laporan"
                            }}
                        </button>
                    </div>

                    <!-- Daftar laporan sebelumnya di rentang jam ini -->
                    <div
                        v-if="showPreviousReports"
                        class="pt-2 border-t border-blue-200/80 space-y-2 animate-in fade-in"
                    >
                        <div
                            v-for="(rep, rIdx) in filledJamMap[
                                currentActiveInterval
                            ]"
                            :key="rep.id || rIdx"
                            class="p-2.5 rounded-xl bg-white border border-blue-100 text-slate-800 space-y-1 text-xs shadow-2xs"
                        >
                            <div
                                class="flex items-center justify-between gap-2 flex-wrap"
                            >
                                <div class="flex items-center gap-1.5 min-w-0 flex-wrap">
                                    <span class="font-extrabold text-slate-900">
                                        #{{ rIdx + 1 }}.
                                        {{ rep.petugas_nama || "Petugas Keamanan" }}
                                    </span>
                                    <span
                                        v-if="rep.is_klarifikasi"
                                        class="px-1.5 py-0.5 rounded-md text-[10px] font-black bg-orange-100 text-orange-800 border border-orange-200"
                                    >
                                        Pemenuhan Klarifikasi{{ rep.jam ? ` (${rep.jam})` : "" }}
                                    </span>
                                </div>
                                <span
                                    class="text-[10.5px] font-mono font-bold text-slate-500"
                                >
                                    Pukul {{ formatWaktuWita(rep.waktu_cek) }}
                                </span>
                            </div>
                            <div class="flex items-center gap-2 text-[11px]">
                                <span
                                    class="px-1.5 py-0.5 rounded font-extrabold text-[10px]"
                                    :class="
                                        rep.kondisi === 'Tidak Aman'
                                            ? 'bg-rose-100 text-rose-800'
                                            : 'bg-emerald-100 text-emerald-800'
                                    "
                                >
                                    {{ rep.kondisi }}
                                </span>
                                <span class="text-slate-500 truncate"
                                    >•
                                    {{
                                        rep.lokasi_nama || "Pos Penjagaan"
                                    }}</span
                                >
                            </div>
                            <p
                                v-if="rep.data_pengecekan?.catatan_tambahan"
                                class="text-[11px] text-slate-600 italic bg-slate-50 p-1.5 rounded"
                            >
                                "{{ rep.data_pengecekan.catatan_tambahan }}"
                            </p>
                        </div>
                    </div>

                    <p class="text-[11px] text-blue-700/90 leading-tight">
                        ℹ️ Anda dapat mengirimkan laporan pengecekan patroli
                        tambahan lagi di rentang jam ini.
                    </p>
                </div>

                <!-- 1. NAMA PETUGAS JAGA -->
                <div
                    id="field-pengecekan-petugas"
                    class="bg-white rounded-2xl border p-3.5 sm:p-4 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsPengecekan.petugas_id
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between gap-2">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-2 uppercase tracking-wider"
                        >
                            <Users class="h-4 w-4 text-blue-600 shrink-0" />
                            <span>1. Petugas Jaga</span>
                        </label>
                        <button
                            type="button"
                            @click="requestBackToMenu"
                            class="text-[11px] font-bold text-blue-700 hover:text-blue-900 underline cursor-pointer shrink-0"
                        >
                            Ganti Petugas
                        </button>
                    </div>

                    <div class="p-3 rounded-xl border border-blue-200 bg-blue-50/70 flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <span class="text-xs sm:text-sm font-black text-blue-950 block truncate">
                                {{ selectedPetugas?.nama || selectedPetugasPengecekanNama }}
                            </span>
                            <span class="text-[10.5px] text-slate-500 block truncate">
                                {{ formatPetugasJabatan(selectedPetugas?.jabatan || "Keamanan") }}
                            </span>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-md text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0">
                            Terpilih
                        </span>
                    </div>

                    <p
                        v-if="errorsPengecekan.petugas_id"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-1 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsPengecekan.petugas_id }}</span>
                    </p>
                </div>

                <!-- 2. KONDISI LINGKUNGAN SPPG -->
                <div
                    class="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-5 shadow-xs space-y-4"
                >
                    <div
                        class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 border-b border-slate-100 pb-3"
                    >
                        <div>
                            <label
                                class="text-xs font-bold text-slate-900 flex items-center gap-2 uppercase tracking-wider"
                            >
                                <Shield class="h-4 w-4 text-primary shrink-0" />
                                <span>2. Kondisi Lingkungan SPPG</span>
                                <span class="text-rose-500">*</span>
                            </label>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Periksa pengecekan seluruh area lingkungan kerja.
                            </p>
                        </div>

                        <!-- Tombol Set Semua Aman (Full Width di Mobile agar Nyaman Ditekan) -->
                        <button
                            type="button"
                            @click="openConfirmSetSemuaAman"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-300 transition-colors cursor-pointer shadow-2xs shrink-0"
                            title="Terapkan status aman ke semua item yang belum dipilih"
                        >
                            <CheckCheck
                                class="h-3.5 w-3.5 text-emerald-600 shrink-0"
                            />
                            <span>Set Semua Aman</span>
                        </button>
                    </div>

                    <!-- SUB-BAGIAN: PENGECEKAN UMUM -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h3
                                class="text-xs font-black text-slate-800 uppercase tracking-wide flex items-center gap-1.5"
                            >
                                <span
                                    class="w-1.5 h-3.5 bg-blue-600 rounded-full"
                                ></span>
                                <span>Pengecekan Umum</span>
                            </h3>
                            <span
                                class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                            >
                                Wajib Diisi
                            </span>
                        </div>

                        <!-- 2.A: Cuaca (Grid 4 Kolom Rapi di Mobile) -->
                        <div
                            id="field-pengecekan-cuaca"
                            class="p-2.5 sm:p-3 rounded-xl border space-y-2 transition-all"
                            :class="
                                errorsPengecekan.cuaca
                                    ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                    : 'bg-slate-50 border-slate-200/80'
                            "
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-800"
                                    >Cuaca Saat Ini
                                    <span class="text-rose-500">*</span>:</span
                                >
                                <span
                                    v-if="formPengecekan.cuaca"
                                    class="text-[10.5px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded"
                                >
                                    {{ formPengecekan.cuaca }}
                                </span>
                            </div>

                            <div
                                class="grid grid-cols-4 sm:grid-cols-8 gap-1.5"
                            >
                                <button
                                    v-for="c in CUACA_OPTIONS"
                                    :key="c.label"
                                    type="button"
                                    @click="formPengecekan.cuaca = c.label"
                                    :class="[
                                        formPengecekan.cuaca === c.label
                                            ? 'bg-slate-900 text-white font-bold ring-2 ring-primary shadow-xs'
                                            : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-200',
                                        'p-1.5 sm:p-2 rounded-xl text-[10.5px] flex flex-col items-center justify-center gap-1 transition-all cursor-pointer min-h-[50px]',
                                    ]"
                                >
                                    <component
                                        :is="c.icon"
                                        class="h-4 w-4 shrink-0"
                                        :class="
                                            formPengecekan.cuaca === c.label
                                                ? 'text-amber-400'
                                                : c.color
                                        "
                                    />
                                    <span
                                        class="truncate max-w-full text-center leading-tight"
                                        >{{ c.label }}</span
                                    >
                                </button>
                            </div>

                            <p
                                v-if="errorsPengecekan.cuaca"
                                class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-1 animate-in fade-in"
                            >
                                <AlertCircle
                                    class="h-4 w-4 shrink-0 text-rose-600"
                                />
                                <span>{{ errorsPengecekan.cuaca }}</span>
                            </p>
                        </div>

                        <!-- 2.B s/d 2.G: 6 Item Pengecekan Umum Lainnya (Tombol Lebar Penuh di HP) -->
                        <div class="space-y-2">
                            <div
                                v-for="(
                                    it, idx
                                ) in formPengecekan.pengecekan_umum"
                                :key="it.key"
                                :id="'field-pengecekan-umum-' + idx"
                                class="p-2.5 sm:p-3 rounded-xl border transition-all space-y-2"
                                :class="[
                                    errorsPengecekan['umum_' + idx]
                                        ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/60'
                                        : it.status === 'Tidak Aman' || (it.status === 'Ada' && it.key === 'relawan')
                                          ? 'bg-rose-50/70 border-rose-300'
                                          : it.status === 'Ada' && (it.key === 'kunjungan_tamu' || it.key === 'kedatangan_supplier')
                                            ? 'bg-sky-50/70 border-sky-300'
                                            : 'bg-slate-50 border-slate-200/80',
                                ]"
                            >
                                <div
                                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                                >
                                    <span
                                        class="text-xs font-bold text-slate-800 leading-snug"
                                    >
                                        {{ idx + 1 }}. {{ it.label }}
                                        <span class="text-rose-500">*</span>
                                    </span>

                                    <!-- Switch Button Opsi: 2 Kolom Lebar Penuh di HP -->
                                    <div
                                        class="grid grid-cols-2 w-full sm:w-auto p-0.5 bg-white rounded-lg border border-slate-200 shrink-0 shadow-2xs gap-0.5"
                                    >
                                        <template
                                            v-if="it.type === 'aman_tidak'"
                                        >
                                            <button
                                                type="button"
                                                @click="
                                                    () => {
                                                        it.status = 'Aman';
                                                        clearErrorPengecekan(
                                                            'umum_' + idx,
                                                        );
                                                    }
                                                "
                                                :class="[
                                                    it.status === 'Aman'
                                                        ? 'bg-emerald-600 text-white font-bold shadow-xs'
                                                        : 'text-slate-600 hover:text-slate-900',
                                                    'py-1.5 px-2 rounded-md text-[11px] transition-all cursor-pointer flex items-center justify-center gap-1',
                                                ]"
                                            >
                                                <Check
                                                    class="h-3 w-3 shrink-0"
                                                />
                                                <span>Aman</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="
                                                    () => {
                                                        it.status =
                                                            'Tidak Aman';
                                                        clearErrorPengecekan(
                                                            'umum_' + idx,
                                                        );
                                                    }
                                                "
                                                :class="[
                                                    it.status === 'Tidak Aman'
                                                        ? 'bg-rose-600 text-white font-bold shadow-xs'
                                                        : 'text-slate-600 hover:text-slate-900',
                                                    'py-1.5 px-2 rounded-md text-[11px] transition-all cursor-pointer flex items-center justify-center gap-1',
                                                ]"
                                            >
                                                <AlertTriangle
                                                    class="h-3 w-3 shrink-0"
                                                />
                                                <span>Tidak Aman</span>
                                            </button>
                                        </template>

                                        <template v-else>
                                            <button
                                                type="button"
                                                @click="
                                                    () => {
                                                        it.status = 'Tidak Ada';
                                                        if (
                                                            it.key === 'relawan'
                                                        ) {
                                                            it.petugas_id =
                                                                null;
                                                            it.petugas_nama =
                                                                '';
                                                            it.petugas_jabatan =
                                                                '';
                                                            it.catatan = '';
                                                            it.uraian = '';
                                                            clearErrorPengecekan(
                                                                'relawan_petugas',
                                                            );
                                                        }
                                                        clearErrorPengecekan(
                                                            'umum_' + idx,
                                                        );
                                                        clearErrorPengecekan(
                                                            'umum_uraian_' +
                                                                idx,
                                                        );
                                                    }
                                                "
                                                :class="[
                                                    it.status === 'Tidak Ada'
                                                        ? 'bg-emerald-600 text-white font-bold shadow-xs'
                                                        : 'text-slate-600 hover:text-slate-900',
                                                    'py-1.5 px-2 rounded-md text-[11px] transition-all cursor-pointer flex items-center justify-center gap-1',
                                                ]"
                                            >
                                                <Check
                                                    class="h-3 w-3 shrink-0"
                                                />
                                                <span>Tidak Ada</span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="
                                                    () => {
                                                        it.status = 'Ada';
                                                        clearErrorPengecekan(
                                                            'umum_' + idx,
                                                        );
                                                    }
                                                "
                                                :class="[
                                                    it.status === 'Ada'
                                                        ? it.key === 'relawan'
                                                            ? 'bg-rose-600 text-white font-bold shadow-xs'
                                                            : 'bg-sky-600 text-white font-bold shadow-xs'
                                                        : 'text-slate-600 hover:text-slate-900',
                                                    'py-1.5 px-2 rounded-md text-[11px] transition-all cursor-pointer flex items-center justify-center gap-1',
                                                ]"
                                            >
                                                <AlertTriangle
                                                    v-if="it.key === 'relawan'"
                                                    class="h-3 w-3 shrink-0"
                                                />
                                                <Truck
                                                    v-else-if="it.key === 'kedatangan_supplier'"
                                                    class="h-3 w-3 shrink-0"
                                                />
                                                <Users
                                                    v-else
                                                    class="h-3 w-3 shrink-0"
                                                />
                                                <span>Ada</span>
                                            </button>
                                        </template>
                                    </div>
                                </div>

                                <p
                                    v-if="errorsPengecekan['umum_' + idx]"
                                    class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0 text-rose-600"
                                    />
                                    <span>{{
                                        errorsPengecekan["umum_" + idx]
                                    }}</span>
                                </p>

                                <!-- KONDISI 1: INPUT KHUSUS KENDALA PETUGAS/RELAWAN (PILIH ORANG + KETERANGAN KENDALA) -->
                                <div
                                    v-if="
                                        it.key === 'relawan' &&
                                        it.status === 'Ada'
                                    "
                                    class="pt-2 animate-in fade-in space-y-2.5 bg-rose-50/60 p-3 rounded-xl border border-rose-200"
                                >
                                    <!-- A. Pilihan Nama Petugas SPPG yang Aktif -->
                                    <div
                                        id="field-relawan-petugas"
                                        class="space-y-1"
                                    >
                                        <div
                                            class="flex items-center justify-between"
                                        >
                                            <label
                                                class="text-[10.5px] font-bold text-rose-900 flex items-center gap-1.5"
                                            >
                                                <Users
                                                    class="h-3.5 w-3.5 text-rose-600 shrink-0"
                                                />
                                                <span
                                                    >Pilih Petugas / Personil
                                                    SPPG yang
                                                    Bersangkutan:</span
                                                >
                                                <span class="text-rose-500"
                                                    >*</span
                                                >
                                            </label>
                                            <span
                                                class="text-[10px] text-slate-400 font-medium"
                                            >
                                                {{
                                                    props.petugasSppgAktif
                                                        .length
                                                }}
                                                personil aktif
                                            </span>
                                        </div>

                                        <div class="relative">
                                            <select
                                                v-model="it.petugas_id"
                                                @change="
                                                    onRelawanPetugasChange(
                                                        it,
                                                        idx,
                                                    )
                                                "
                                                class="w-full text-xs rounded-xl focus:ring-2 focus:ring-rose-500 bg-white p-2.5 text-slate-900 font-bold transition-all border shadow-2xs"
                                                :class="
                                                    errorsPengecekan.relawan_petugas
                                                        ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                                        : 'border-rose-300'
                                                "
                                            >
                                                <option :value="null" disabled>
                                                    -- Klik untuk Memilih Nama
                                                    Petugas SPPG --
                                                </option>
                                                <option
                                                    v-for="pet in props.petugasSppgAktif"
                                                    :key="pet.id"
                                                    :value="pet.id"
                                                >
                                                    {{ pet.nama }} - {{ formatPetugasJabatan(pet.jabatan) }}
                                                </option>
                                            </select>
                                        </div>

                                        <!-- Badge Divisi/Jabatan Seragam Style Rekap Bonus -->
                                        <div
                                            v-if="it.petugas_id && it.petugas_jabatan"
                                            class="flex items-center gap-1.5 mt-2 flex-wrap"
                                        >
                                            <span class="text-[10px] text-slate-500 font-semibold">Divisi / Jabatan:</span>
                                            <span
                                                v-for="jab in parseJabatanList(it.petugas_jabatan)"
                                                :key="jab"
                                                :class="['px-1.5 py-0.5 rounded text-[9.5px] border leading-none font-medium', getJabatanBadgeClass(jab)]"
                                            >
                                                {{ jab }}
                                            </span>
                                        </div>

                                        <p
                                            v-if="
                                                errorsPengecekan.relawan_petugas
                                            "
                                            class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                                        >
                                            <AlertCircle
                                                class="h-3.5 w-3.5 shrink-0 text-rose-600"
                                            />
                                            <span>{{
                                                errorsPengecekan.relawan_petugas
                                            }}</span>
                                        </p>
                                    </div>

                                    <!-- B. Kendala / Catatan untuk Orang Tersebut -->
                                    <div
                                        :id="
                                            'field-pengecekan-umum-uraian-' +
                                            idx
                                        "
                                        class="space-y-1"
                                    >
                                        <label
                                            class="text-[10.5px] font-bold text-rose-900 flex items-center gap-1.5"
                                        >
                                            <FileText
                                                class="h-3.5 w-3.5 text-rose-600 shrink-0"
                                            />
                                            <span
                                                >Kendala / Catatan untuk
                                                {{
                                                    it.petugas_nama
                                                        ? it.petugas_nama +
                                                          " - " +
                                                          (it.petugas_jabatan ||
                                                              "Petugas SPPG")
                                                        : "Petugas Tersebut"
                                                }}:</span
                                            >
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <textarea
                                            v-model="it.catatan"
                                            @input="
                                                () => {
                                                    syncRelawanUraian(it);
                                                    clearErrorPengecekan(
                                                        'umum_uraian_' + idx,
                                                    );
                                                }
                                            "
                                            rows="2"
                                            :placeholder="
                                                'Tuliskan kendala / catatan untuk ' +
                                                (it.petugas_nama
                                                    ? it.petugas_nama +
                                                      ' - ' +
                                                      (it.petugas_jabatan ||
                                                          'Petugas SPPG')
                                                    : 'petugas yang dipilih') +
                                                ' (misal: sakit, izin mendadak, kendala tugas)...'
                                            "
                                            class="w-full text-xs rounded-xl focus:ring-2 focus:ring-rose-500 bg-white p-2.5 text-slate-800 transition-all border shadow-2xs"
                                            :class="
                                                errorsPengecekan[
                                                    'umum_uraian_' + idx
                                                ]
                                                    ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                                    : 'border-rose-300'
                                            "
                                        ></textarea>
                                        <p
                                            v-if="
                                                errorsPengecekan[
                                                    'umum_uraian_' + idx
                                                ]
                                            "
                                            class="text-xs font-bold text-rose-600 flex items-center gap-1.5 animate-in fade-in"
                                        >
                                            <AlertCircle
                                                class="h-3.5 w-3.5 shrink-0 text-rose-600"
                                            />
                                            <span>{{
                                                errorsPengecekan[
                                                    "umum_uraian_" + idx
                                                ]
                                            }}</span>
                                        </p>
                                    </div>
                                </div>

                                <!-- KONDISI 2: INPUT URAIAN STANDAR UNTUK ITEM LAINNYA (JIKA TIDAK AMAN ATAU ADA) -->
                                <div
                                    v-else-if="
                                        it.status === 'Tidak Aman' ||
                                        it.status === 'Ada'
                                    "
                                    :id="'field-pengecekan-umum-uraian-' + idx"
                                    class="pt-1 animate-in fade-in space-y-1"
                                >
                                    <label
                                        class="text-[10.5px] font-bold flex items-center gap-1"
                                        :class="it.key === 'kedatangan_supplier' || it.key === 'kunjungan_tamu' ? 'text-sky-900' : 'text-rose-800'"
                                    >
                                        <span v-if="it.key === 'kedatangan_supplier'">
                                            Keterangan Kedatangan Supplier (Nama & Barang yang Diantar):
                                        </span>
                                        <span v-else-if="it.key === 'kunjungan_tamu'">
                                            Keterangan Kunjungan Tamu (Nama / Instansi & Keperluan):
                                        </span>
                                        <span v-else>
                                            Uraian {{ it.label }} (Wajib Disertakan):
                                        </span>
                                        <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        v-model="it.uraian"
                                        @input="
                                            clearErrorPengecekan(
                                                'umum_uraian_' + idx,
                                            )
                                        "
                                        rows="2"
                                        :placeholder="
                                            it.key === 'kedatangan_supplier'
                                                ? 'Contoh: Supplier Sayur mengantar bahan baku (tomat, timun, bumbu)...'
                                                : it.key === 'kunjungan_tamu'
                                                  ? 'Contoh: Tamu dari Puskesmas / Dinas melakukan koordinasi gizi...'
                                                  : 'Jelaskan keterangan ' + it.label.toLowerCase() + '...'
                                        "
                                        class="w-full text-xs rounded-xl bg-white p-2.5 text-slate-800 transition-all border"
                                        :class="[
                                            errorsPengecekan['umum_uraian_' + idx]
                                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/30'
                                                : it.key === 'kedatangan_supplier' || it.key === 'kunjungan_tamu'
                                                  ? 'border-sky-300 focus:border-sky-500 focus:ring-2 focus:ring-sky-200'
                                                  : 'border-rose-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-200'
                                        ]"
                                    ></textarea>
                                    <p
                                        v-if="
                                            errorsPengecekan[
                                                'umum_uraian_' + idx
                                            ]
                                        "
                                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 animate-in fade-in"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0 text-rose-600"
                                        />
                                        <span>{{
                                            errorsPengecekan[
                                                "umum_uraian_" + idx
                                            ]
                                        }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- SUB-BAGIAN: PENGECEKAN LINGKUNGAN KERJA (21 AREA) -->
                    <div class="space-y-3 pt-3 border-t border-slate-100">
                        <div class="flex items-center justify-between">
                            <h3
                                class="text-xs font-black text-slate-800 uppercase tracking-wide flex items-center gap-1.5"
                            >
                                <span
                                    class="w-1.5 h-3.5 bg-emerald-600 rounded-full"
                                ></span>
                                <span
                                    >Pengecekan Lingkungan Kerja (21 Area)</span
                                >
                            </h3>
                            <span class="text-[10px] text-slate-400 italic"
                                >Aman / Tidak Aman</span
                            >
                        </div>

                        <div class="space-y-2">
                            <div
                                v-for="(
                                    it, idx
                                ) in formPengecekan.lingkungan_kerja"
                                :key="it.key"
                                :id="'field-pengecekan-lingkungan-' + idx"
                                class="p-2.5 sm:p-3 rounded-xl border transition-all space-y-2"
                                :class="[
                                    errorsPengecekan['lingkungan_' + idx]
                                        ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/60'
                                        : it.status === 'Tidak Aman'
                                          ? 'bg-rose-50/70 border-rose-300'
                                          : 'bg-slate-50 border-slate-200/80',
                                ]"
                            >
                                <div
                                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                                >
                                    <span
                                        class="text-xs font-bold text-slate-800 leading-snug"
                                    >
                                        {{ idx + 1 }}. {{ it.label }}
                                        <span class="text-rose-500">*</span>
                                    </span>

                                    <!-- Switch Aman / Tidak Aman dengan Desain Seragam Pengecekan Umum -->
                                    <div
                                        class="grid grid-cols-2 w-full sm:w-auto p-0.5 bg-white rounded-lg border border-slate-200 shrink-0 shadow-2xs gap-0.5"
                                    >
                                        <button
                                            type="button"
                                            @click="
                                                () => {
                                                    it.status = 'Aman';
                                                    clearErrorPengecekan(
                                                        'lingkungan_' + idx,
                                                    );
                                                }
                                            "
                                            :class="[
                                                it.status === 'Aman'
                                                    ? 'bg-emerald-600 text-white font-bold shadow-xs'
                                                    : 'text-slate-600 hover:text-slate-900',
                                                'py-1.5 px-2 rounded-md text-[11px] transition-all cursor-pointer flex items-center justify-center gap-1',
                                            ]"
                                        >
                                            <Check class="h-3 w-3 shrink-0" />
                                            <span>Aman</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="
                                                () => {
                                                    it.status = 'Tidak Aman';
                                                    clearErrorPengecekan(
                                                        'lingkungan_' + idx,
                                                    );
                                                }
                                            "
                                            :class="[
                                                it.status === 'Tidak Aman'
                                                    ? 'bg-rose-600 text-white font-bold shadow-xs'
                                                    : 'text-slate-600 hover:text-slate-900',
                                                'py-1.5 px-2 rounded-md text-[11px] transition-all cursor-pointer flex items-center justify-center gap-1',
                                            ]"
                                        >
                                            <AlertTriangle
                                                class="h-3 w-3 shrink-0"
                                            />
                                            <span>Tidak Aman</span>
                                        </button>
                                    </div>
                                </div>

                                <p
                                    v-if="errorsPengecekan['lingkungan_' + idx]"
                                    class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0 text-rose-600"
                                    />
                                    <span>{{
                                        errorsPengecekan["lingkungan_" + idx]
                                    }}</span>
                                </p>

                                <!-- Textarea Uraian Bagian yang Tidak Aman -->
                                <div
                                    v-if="it.status === 'Tidak Aman'"
                                    :id="
                                        'field-pengecekan-lingkungan-uraian-' +
                                        idx
                                    "
                                    class="pt-1 animate-in fade-in space-y-1"
                                >
                                    <label
                                        class="text-[10.5px] font-bold text-rose-800 flex items-center gap-1"
                                    >
                                        <span
                                            >Uraian Masalah di
                                            {{ it.label }} (Wajib
                                            Disertakan):</span
                                        >
                                        <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        v-model="it.uraian"
                                        @input="
                                            clearErrorPengecekan(
                                                'lingkungan_uraian_' + idx,
                                            )
                                        "
                                        rows="2"
                                        :placeholder="
                                            'Jelaskan kondisi tidak aman di ' +
                                            it.label.toLowerCase() +
                                            '...'
                                        "
                                        class="w-full text-xs rounded-xl focus:ring-2 focus:ring-rose-500 bg-white p-2 text-slate-800 transition-all"
                                        :class="
                                            errorsPengecekan[
                                                'lingkungan_uraian_' + idx
                                            ]
                                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/30'
                                                : 'border-rose-300'
                                        "
                                    ></textarea>
                                    <p
                                        v-if="
                                            errorsPengecekan[
                                                'lingkungan_uraian_' + idx
                                            ]
                                        "
                                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 animate-in fade-in"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0 text-rose-600"
                                        />
                                        <span>{{
                                            errorsPengecekan[
                                                "lingkungan_uraian_" + idx
                                            ]
                                        }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. CATATAN TAMBAHAN -->
                <div
                    id="field-pengecekan-catatan-tambahan"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsPengecekan.catatan_tambahan
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider"
                        >
                            <FileText
                                class="h-4 w-4 text-emerald-600 shrink-0"
                            />
                            <span>3. Catatan Tambahan</span>
                            <span class="text-rose-500">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Diisi
                        </span>
                    </div>

                    <textarea
                        v-model="formPengecekan.catatan_tambahan"
                        @input="clearErrorPengecekan('catatan_tambahan')"
                        rows="3"
                        placeholder="Tuliskan catatan tambahan mengenai situasi pos atau hal khusus yang perlu dilaporkan..."
                        class="w-full text-xs rounded-xl border focus:ring-2 p-2.5 sm:p-3 font-medium text-slate-800 transition-colors"
                        :class="
                            errorsPengecekan.catatan_tambahan
                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                : 'border-slate-200 bg-slate-50 focus:ring-emerald-500'
                        "
                    ></textarea>

                    <p
                        v-if="errorsPengecekan.catatan_tambahan"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsPengecekan.catatan_tambahan }}</span>
                    </p>
                </div>

                <!-- 4. TEMPAT POSISI PENGECEKAN TERAKHIR -->
                <div
                    id="field-pengecekan-tempat"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsPengecekan.lokasi_nama
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider min-w-0"
                        >
                            <Building2
                                class="h-4 w-4 text-emerald-600 shrink-0"
                            />
                            <span class="truncate"
                                >4. Tempat Posisi Pengecekan Terakhir</span
                            >
                            <span class="text-rose-500 shrink-0">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Diisi
                        </span>
                    </div>

                    <input
                        type="text"
                        v-model="formPengecekan.lokasi_nama"
                        @input="clearErrorPengecekan('lokasi_nama')"
                        placeholder="Contoh: Pos Penjagaan Depan / Pintu Gerbang Utama / Area Dapur / Gudang Logistik / Keliling SPPG..."
                        class="w-full text-xs rounded-xl focus:ring-2 focus:ring-emerald-500 p-2.5 font-medium text-slate-800 transition-all"
                        :class="
                            errorsPengecekan.lokasi_nama
                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                : 'border-slate-200 bg-slate-50'
                        "
                    />

                    <p
                        v-if="errorsPengecekan.lokasi_nama"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsPengecekan.lokasi_nama }}</span>
                    </p>
                </div>

                <!-- DOKUMENTASI FOTO LANGSUNG PENGECEKAN -->
                <div id="field-pengecekan-foto">
                    <KeamananLivePhotoBox
                        v-model="formPengecekan.foto"
                        label="Dokumentasi Foto"
                        stamp-category="Patroli Lingkungan"
                        :public-token="token"
                        :logo-url="bgnLogoUrl"
                        :sppg-name="unitSppg?.nama || ''"
                        :sppg-address="unitSppg?.alamat_lengkap || ''"
                        :lokasi="formPengecekan.lokasi_nama || ''"
                        :latitude="liveLocation.latitude ?? formPengecekan.latitude"
                        :longitude="liveLocation.longitude ?? formPengecekan.longitude"
                        :required="true"
                        :error="errorsPengecekan.foto"
                    />
                </div>

                <!-- TOMBOL KIRIM LAPORAN PENGECEKAN -->
                <div class="pt-1">
                    <button
                        type="button"
                        @click="handleKirimPengecekanClick"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="w-full py-3.5 px-4 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-sm shadow-md transition-all cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50"
                    >
                        <Send
                            class="h-4 w-4 shrink-0"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting
                                ? "Mengirim Laporan..."
                                : "Kirim Laporan Pengecekan"
                        }}</span>
                    </button>
                </div>
                </template>
            </div>

            <!-- ============================================================ -->
            <!-- MODE 2: LAPORAN KELUAR JAGA                                  -->
            <!-- ============================================================ -->
            <div
                v-else-if="activeMode === 'keluar_jaga'"
                class="space-y-3.5 sm:space-y-4"
            >
                <!-- BANNER KLARIFIKASI (HANYA MUNCUL JIKA ADA IZIN KELUAR YANG TERLEWAT) -->
                <div
                    v-if="missedCountFor('keluar_jaga') > 0"
                    class="p-3.5 rounded-2xl bg-orange-50 border border-orange-300 flex items-center justify-between gap-2.5 flex-wrap shadow-2xs"
                >
                    <div class="flex items-start gap-2.5 min-w-0">
                        <AlertCircle class="h-4 w-4 text-orange-600 shrink-0 mt-0.5" />
                        <div class="text-xs text-orange-950">
                            <strong class="block font-black">Ada {{ missedCountFor('keluar_jaga') }} Izin Keluar Jaga Terlewat</strong>
                            <span class="text-[11px] text-orange-800 block">Terdapat catatan di luar/kembali tanpa pengisian Izin Keluar terlebih dahulu.</span>
                            <span
                                v-if="earliestDeadlineInfoFor('keluar_jaga')?.at"
                                class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-md text-[10px] font-mono font-bold border tabular-nums"
                                :class="isKlarifikasiDeadlineUrgent(earliestDeadlineInfoFor('keluar_jaga').at) ? 'bg-rose-100 text-rose-800 border-rose-300' : 'bg-white text-orange-900 border-orange-200'"
                            >
                                <Clock class="h-3 w-3 shrink-0" />
                                <span>Batas: {{ formatKlarifikasiCountdown(earliestDeadlineInfoFor('keluar_jaga').at) }}</span>
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="openKlarifikasiMode('keluar_jaga')"
                        class="px-3 py-1.5 rounded-xl bg-orange-700 hover:bg-orange-800 text-white text-xs font-black shadow-2xs cursor-pointer shrink-0"
                    >
                        Klarifikasi Sekarang
                    </button>
                </div>

                <!-- 1. NAMA PETUGAS JAGA -->
                <div
                    id="field-keluar-petugas"
                    class="bg-white rounded-2xl border p-3.5 sm:p-4 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsKeluarJaga.petugas_id
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between gap-2">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-2 uppercase tracking-wider"
                        >
                            <Users class="h-4 w-4 text-amber-600 shrink-0" />
                            <span>1. Petugas Jaga</span>
                        </label>
                        <button
                            type="button"
                            @click="requestBackToMenu"
                            class="text-[11px] font-bold text-amber-700 hover:text-amber-900 underline cursor-pointer shrink-0"
                        >
                            Ganti Petugas
                        </button>
                    </div>

                    <div class="p-3 rounded-xl border border-amber-200 bg-amber-50/70 flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <span class="text-xs sm:text-sm font-black text-amber-950 block truncate">
                                {{ selectedPetugas?.nama || selectedPetugasKeluarNama }}
                            </span>
                            <span class="text-[10.5px] text-slate-500 block truncate">
                                {{ formatPetugasJabatan(selectedPetugas?.jabatan || "Keamanan") }}
                            </span>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-md text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0">
                            Terpilih
                        </span>
                    </div>

                    <p
                        v-if="errorsKeluarJaga.petugas_id"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-1 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsKeluarJaga.petugas_id }}</span>
                    </p>
                </div>

                <!-- 2. TEMPAT TUJUAN IJIN -->
                <div
                    id="field-keluar-tujuan"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-2 transition-all"
                    :class="
                        errorsKeluarJaga.lokasi_tujuan
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider min-w-0"
                        >
                            <Building2
                                class="h-4 w-4 text-emerald-600 shrink-0"
                            />
                            <span class="truncate">2. Tempat Tujuan Ijin</span>
                            <span class="text-rose-500 shrink-0">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Diisi
                        </span>
                    </div>

                    <input
                        type="text"
                        v-model="formKeluarJaga.lokasi_tujuan"
                        @input="clearErrorKeluarJaga('lokasi_tujuan')"
                        placeholder="Contoh: Toko Elektronik Sukasada / Kantor Desa / Patroli Perimeter..."
                        class="w-full text-xs rounded-xl focus:ring-2 focus:ring-amber-500 p-2.5 font-medium text-slate-800 transition-all"
                        :class="
                            errorsKeluarJaga.lokasi_tujuan
                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                : 'border-slate-200 bg-slate-50'
                        "
                    />

                    <p
                        v-if="errorsKeluarJaga.lokasi_tujuan"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-1 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsKeluarJaga.lokasi_tujuan }}</span>
                    </p>
                </div>

                <!-- 3. KEPERLUAN IJIN KELUAR -->
                <div
                    id="field-keluar-keperluan"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-2 transition-all"
                    :class="
                        errorsKeluarJaga.keperluan
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider min-w-0"
                        >
                            <FileText class="h-4 w-4 text-amber-600 shrink-0" />
                            <span class="truncate"
                                >3. Keperluan Ijin Keluar</span
                            >
                            <span class="text-rose-500 shrink-0">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Diisi
                        </span>
                    </div>

                    <textarea
                        v-model="formKeluarJaga.keperluan"
                        @input="clearErrorKeluarJaga('keperluan')"
                        rows="3"
                        placeholder="Tuliskan alasan / rincian keperluan ijin keluar pos penjagaan..."
                        class="w-full text-xs rounded-xl focus:ring-2 focus:ring-amber-500 p-2.5 font-medium text-slate-800 transition-all"
                        :class="
                            errorsKeluarJaga.keperluan
                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                : 'border-slate-200 bg-slate-50'
                        "
                    ></textarea>

                    <p
                        v-if="errorsKeluarJaga.keperluan"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-1 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsKeluarJaga.keperluan }}</span>
                    </p>
                </div>

                <!-- DOKUMENTASI FOTO LANGSUNG KELUAR JAGA -->
                <div id="field-keluar-foto">
                    <KeamananLivePhotoBox
                        v-model="formKeluarJaga.foto"
                        label="Dokumentasi Foto Langsung Keluar Jaga"
                        stamp-category="Izin Keluar Jaga"
                        :public-token="token"
                        :logo-url="bgnLogoUrl"
                        :sppg-name="unitSppg?.nama || ''"
                        :sppg-address="unitSppg?.alamat_lengkap || ''"
                        :lokasi="formKeluarJaga.lokasi_tujuan || ''"
                        :latitude="liveLocation.latitude ?? formKeluarJaga.latitude"
                        :longitude="liveLocation.longitude ?? formKeluarJaga.longitude"
                        :required="true"
                        :error="errorsKeluarJaga.foto"
                    />
                </div>

                <!-- TOMBOL KIRIM LAPORAN KELUAR JAGA -->
                <div class="pt-1">
                    <button
                        type="button"
                        @click="handleKirimKeluarJagaClick"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="w-full py-3.5 px-4 rounded-2xl bg-amber-600 hover:bg-amber-700 text-white font-black text-sm shadow-md transition-all cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50"
                    >
                        <LogOut
                            class="h-4 w-4 shrink-0"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting
                                ? "Menyimpan..."
                                : "Kirim Laporan Keluar Jaga"
                        }}</span>
                    </button>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- MODE: LAPORAN SEDANG DILUAR                                  -->
            <!-- ============================================================ -->
            <div
                v-else-if="activeMode === 'sedang_diluar'"
                class="space-y-3.5 sm:space-y-4"
            >
                <!-- BANNER KLARIFIKASI (HANYA MUNCUL JIKA ADA SEDANG DI LUAR YANG TERLEWAT) -->
                <div
                    v-if="missedCountFor('sedang_diluar') > 0"
                    class="p-3.5 rounded-2xl bg-orange-50 border border-orange-300 flex items-center justify-between gap-2.5 flex-wrap shadow-2xs"
                >
                    <div class="flex items-start gap-2.5 min-w-0">
                        <AlertCircle class="h-4 w-4 text-orange-600 shrink-0 mt-0.5" />
                        <div class="text-xs text-orange-950">
                            <strong class="block font-black">Ada {{ missedCountFor('sedang_diluar') }} Laporan Sedang di Luar Terlewat</strong>
                            <span class="text-[11px] text-orange-800 block">Izin keluar belum disertai update posisi Sedang di Luar Pos.</span>
                            <span
                                v-if="earliestDeadlineInfoFor('sedang_diluar')?.at"
                                class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-md text-[10px] font-mono font-bold border tabular-nums"
                                :class="isKlarifikasiDeadlineUrgent(earliestDeadlineInfoFor('sedang_diluar').at) ? 'bg-rose-100 text-rose-800 border-rose-300' : 'bg-white text-orange-900 border-orange-200'"
                            >
                                <Clock class="h-3 w-3 shrink-0" />
                                <span>Batas: {{ formatKlarifikasiCountdown(earliestDeadlineInfoFor('sedang_diluar').at) }}</span>
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="openKlarifikasiMode('sedang_diluar')"
                        class="px-3 py-1.5 rounded-xl bg-orange-700 hover:bg-orange-800 text-white text-xs font-black shadow-2xs cursor-pointer shrink-0"
                    >
                        Klarifikasi Sekarang
                    </button>
                </div>

                <!-- 1. NAMA PETUGAS KEAMANAN -->
                <div
                    id="field-sedang-petugas"
                    class="bg-white rounded-2xl border p-3.5 sm:p-4 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsSedangDiluar.petugas_id
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between gap-2">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-2 uppercase tracking-wider"
                        >
                            <Users class="h-4 w-4 text-sky-600 shrink-0" />
                            <span>1. Petugas Keamanan</span>
                        </label>
                        <button
                            type="button"
                            @click="requestBackToMenu"
                            class="text-[11px] font-bold text-sky-700 hover:text-sky-900 underline cursor-pointer shrink-0"
                        >
                            Ganti Petugas
                        </button>
                    </div>

                    <div class="p-3 rounded-xl border border-sky-200 bg-sky-50/70 flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <span class="text-xs sm:text-sm font-black text-sky-950 block truncate">
                                {{ selectedPetugas?.nama || selectedPetugasSedangDiluarNama }}
                            </span>
                            <span class="text-[10.5px] text-slate-500 block truncate">
                                {{ formatPetugasJabatan(selectedPetugas?.jabatan || "Keamanan") }}
                            </span>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-md text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0">
                            Terpilih
                        </span>
                    </div>

                    <p
                        v-if="errorsSedangDiluar.petugas_id"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-1 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsSedangDiluar.petugas_id }}</span>
                    </p>
                </div>

                <!-- 2. TITIK LOKASI PENGECEKAN TERAKHIR -->
                <div
                    id="field-sedang-lokasi-nama"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-3 transition-all"
                    :class="
                        errorsSedangDiluar.lokasi_nama
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between gap-2">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider min-w-0"
                        >
                            <MapPin class="h-4 w-4 text-rose-500 shrink-0" />
                            <span class="truncate"
                                >2. Titik Lokasi Pengecekan Terakhir</span
                            >
                            <span class="text-rose-500 shrink-0">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Diisi
                        </span>
                    </div>

                    <!-- Input Nama Posisi Pengecekan Terakhir -->
                    <div class="space-y-1.5">
                        <label
                            class="text-[11px] font-bold text-slate-600 block"
                        >
                            Nama Tempat / Posisi Pengecekan Terakhir:
                        </label>
                        <input
                            type="text"
                            v-model="formSedangDiluar.lokasi_nama"
                            @input="clearErrorSedangDiluar('lokasi_nama')"
                            placeholder="Contoh: Pos Jaga Utama / Gerbang Depan / Patroli Timur..."
                            class="w-full text-xs rounded-xl focus:ring-2 focus:ring-sky-500 p-2.5 font-medium text-slate-800 transition-all"
                            :class="
                                errorsSedangDiluar.lokasi_nama
                                    ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                    : 'border-slate-200 bg-slate-50'
                            "
                        />
                        <p
                            v-if="errorsSedangDiluar.lokasi_nama"
                            class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                        >
                            <AlertCircle
                                class="h-4 w-4 shrink-0 text-rose-600"
                            />
                            <span>{{ errorsSedangDiluar.lokasi_nama }}</span>
                        </p>
                    </div>
                </div>

                <!-- DOKUMENTASI FOTO LANGSUNG SEDANG DILUAR -->
                <div id="field-sedang-foto">
                    <KeamananLivePhotoBox
                        v-model="formSedangDiluar.foto"
                        label="Dokumentasi Foto Langsung Posisi di Luar"
                        stamp-category="Sedang di Luar Pos"
                        :public-token="token"
                        :logo-url="bgnLogoUrl"
                        :sppg-name="unitSppg?.nama || ''"
                        :sppg-address="unitSppg?.alamat_lengkap || ''"
                        :lokasi="formSedangDiluar.lokasi_nama || ''"
                        :latitude="liveLocation.latitude ?? formSedangDiluar.latitude"
                        :longitude="liveLocation.longitude ?? formSedangDiluar.longitude"
                        :required="true"
                        :error="errorsSedangDiluar.foto"
                    />
                </div>

                <!-- TOMBOL KIRIM LAPORAN SEDANG DILUAR -->
                <div class="pt-1">
                    <button
                        type="button"
                        @click="handleKirimSedangDiluarClick"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="w-full py-3.5 px-4 rounded-2xl bg-sky-600 hover:bg-sky-700 text-white font-black text-sm shadow-md transition-all cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50"
                    >
                        <MapPin
                            class="h-4 w-4 shrink-0"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting
                                ? "Menyimpan..."
                                : "Kirim Laporan Sedang Diluar"
                        }}</span>
                    </button>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB: LAPORAN KEMBALI JAGA                                     -->
            <!-- ============================================================ -->
            <div
                v-else-if="activeMode === 'kembali_jaga'"
                class="space-y-3.5 sm:space-y-4"
            >
                <!-- BANNER KLARIFIKASI (HANYA MUNCUL JIKA ADA KEMBALI JAGA YANG TERLEWAT) -->
                <div
                    v-if="missedCountFor('kembali_jaga') > 0"
                    class="p-3.5 rounded-2xl bg-orange-50 border border-orange-300 flex items-center justify-between gap-2.5 flex-wrap shadow-2xs"
                >
                    <div class="flex items-start gap-2.5 min-w-0">
                        <AlertCircle class="h-4 w-4 text-orange-600 shrink-0 mt-0.5" />
                        <div class="text-xs text-orange-950">
                            <strong class="block font-black">Ada {{ missedCountFor('kembali_jaga') }} Konfirmasi Kembali Jaga Terlewat</strong>
                            <span class="text-[11px] text-orange-800 block">Izin keluar sudah lama/lintas hari tanpa konfirmasi Kembali Jaga.</span>
                            <span
                                v-if="earliestDeadlineInfoFor('kembali_jaga')?.at"
                                class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-md text-[10px] font-mono font-bold border tabular-nums"
                                :class="isKlarifikasiDeadlineUrgent(earliestDeadlineInfoFor('kembali_jaga').at) ? 'bg-rose-100 text-rose-800 border-rose-300' : 'bg-white text-orange-900 border-orange-200'"
                            >
                                <Clock class="h-3 w-3 shrink-0" />
                                <span>Batas: {{ formatKlarifikasiCountdown(earliestDeadlineInfoFor('kembali_jaga').at) }}</span>
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="openKlarifikasiMode('kembali_jaga')"
                        class="px-3 py-1.5 rounded-xl bg-orange-700 hover:bg-orange-800 text-white text-xs font-black shadow-2xs cursor-pointer shrink-0"
                    >
                        Klarifikasi Sekarang
                    </button>
                </div>

                <!-- 1. NAMA PETUGAS JAGA -->
                <div
                    id="field-kembali-petugas"
                    class="bg-white rounded-2xl border p-3.5 sm:p-4 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsKembaliJaga.petugas_id
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between gap-2">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-2 uppercase tracking-wider"
                        >
                            <Users class="h-4 w-4 text-emerald-600 shrink-0" />
                            <span>1. Petugas Jaga</span>
                        </label>
                        <button
                            type="button"
                            @click="requestBackToMenu"
                            class="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 underline cursor-pointer shrink-0"
                        >
                            Ganti Petugas
                        </button>
                    </div>

                    <div class="p-3 rounded-xl border border-emerald-200 bg-emerald-50/70 flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <span class="text-xs sm:text-sm font-black text-emerald-950 block truncate">
                                {{ selectedPetugas?.nama || "-" }}
                            </span>
                            <span class="text-[10.5px] text-slate-500 block truncate">
                                {{ formatPetugasJabatan(selectedPetugas?.jabatan || "Keamanan") }}
                            </span>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-md text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0">
                            Terpilih
                        </span>
                    </div>

                    <p
                        v-if="errorsKembaliJaga.petugas_id"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-1 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsKembaliJaga.petugas_id }}</span>
                    </p>
                </div>

                <!-- 2. TEMPAT POSISI PENGECEKAN TERAKHIR -->
                <div
                    id="field-kembali-lokasi-nama"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-2 transition-all"
                    :class="
                        errorsKembaliJaga.lokasi_nama
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider min-w-0"
                        >
                            <Building2
                                class="h-4 w-4 text-emerald-600 shrink-0"
                            />
                            <span class="truncate"
                                >2. Tempat Posisi Pengecekan Terakhir</span
                            >
                            <span class="text-rose-500 shrink-0">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Diisi
                        </span>
                    </div>

                    <input
                        type="text"
                        v-model="formKembaliJaga.lokasi_nama"
                        @input="clearErrorKembaliJaga('lokasi_nama')"
                        placeholder="Contoh: Pos Penjagaan SPPG / Gerbang Utama / Area Kantor..."
                        class="w-full text-xs rounded-xl focus:ring-2 focus:ring-emerald-500 p-2.5 font-medium text-slate-800 transition-all"
                        :class="
                            errorsKembaliJaga.lokasi_nama
                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                : 'border-slate-200 bg-slate-50'
                        "
                    />

                    <p
                        v-if="errorsKembaliJaga.lokasi_nama"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-1 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsKembaliJaga.lokasi_nama }}</span>
                    </p>
                </div>

                <!-- DOKUMENTASI FOTO LANGSUNG KEMBALI JAGA -->
                <div id="field-kembali-foto">
                    <KeamananLivePhotoBox
                        v-model="formKembaliJaga.foto"
                        label="Dokumentasi Foto Langsung Kembali Jaga"
                        stamp-category="Kembali Jaga"
                        :public-token="token"
                        :logo-url="bgnLogoUrl"
                        :sppg-name="unitSppg?.nama || ''"
                        :sppg-address="unitSppg?.alamat_lengkap || ''"
                        :lokasi="formKembaliJaga.lokasi_nama || ''"
                        :latitude="liveLocation.latitude ?? formKembaliJaga.latitude"
                        :longitude="liveLocation.longitude ?? formKembaliJaga.longitude"
                        :required="true"
                        :error="errorsKembaliJaga.foto"
                    />
                </div>

                <!-- TOMBOL KIRIM LAPORAN KEMBALI JAGA -->
                <div class="pt-1">
                    <button
                        type="button"
                        @click="handleKirimKembaliJagaClick"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="w-full py-3.5 px-4 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-sm shadow-md transition-all cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50"
                    >
                        <LogIn
                            class="h-4 w-4 shrink-0"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting
                                ? "Menyimpan..."
                                : "Kirim Laporan Kembali Jaga"
                        }}</span>
                    </button>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- MODE 3: LAPORAN SERAH TERIMA JAGA                            -->
            <!-- ============================================================ -->
            <div
                v-else-if="activeMode === 'serah_terima'"
                class="space-y-3.5 sm:space-y-4"
            >
                <!-- BANNER KLARIFIKASI (HANYA MUNCUL JIKA ADA SERAH TERIMA YANG TERLEWAT) -->
                <div
                    v-if="missedCountFor('serah_terima') > 0"
                    class="p-3.5 rounded-2xl bg-orange-50 border border-orange-300 flex items-center justify-between gap-2.5 flex-wrap shadow-2xs"
                >
                    <div class="flex items-start gap-2.5 min-w-0">
                        <AlertCircle class="h-4 w-4 text-orange-600 shrink-0 mt-0.5" />
                        <div class="text-xs text-orange-950">
                            <strong class="block font-black">Ada {{ missedCountFor('serah_terima') }} Serah Terima yang Terlewat</strong>
                            <span class="text-[11px] text-orange-800 block">Masuk Jaga atau Lepas Jaga hari ini/kemarin belum tercatat.</span>
                            <span
                                v-if="earliestDeadlineInfoFor('serah_terima')?.at"
                                class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-md text-[10px] font-mono font-bold border tabular-nums"
                                :class="isKlarifikasiDeadlineUrgent(earliestDeadlineInfoFor('serah_terima').at) ? 'bg-rose-100 text-rose-800 border-rose-300' : 'bg-white text-orange-900 border-orange-200'"
                            >
                                <Clock class="h-3 w-3 shrink-0" />
                                <span>Batas: {{ formatKlarifikasiCountdown(earliestDeadlineInfoFor('serah_terima').at) }}</span>
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="openKlarifikasiMode('serah_terima')"
                        class="px-3 py-1.5 rounded-xl bg-orange-700 hover:bg-orange-800 text-white text-xs font-black shadow-2xs cursor-pointer shrink-0"
                    >
                        Klarifikasi Sekarang
                    </button>
                </div>

                <!-- 1. PILIH PETUGAS KEAMANAN -->
                <div
                    id="field-serah-terima-petugas"
                    class="bg-white rounded-2xl border p-3.5 sm:p-4 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsSerahTerima.petugas_id
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between gap-2">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider"
                        >
                            <Users class="h-4 w-4 text-indigo-600 shrink-0" />
                            <span>1. Petugas Keamanan</span>
                        </label>
                        <button
                            type="button"
                            @click="requestBackToMenu"
                            class="text-[11px] font-bold text-indigo-700 hover:text-indigo-900 underline cursor-pointer shrink-0"
                        >
                            Ganti Petugas
                        </button>
                    </div>

                    <div class="p-3 rounded-xl border border-indigo-200 bg-indigo-50/70 flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <span class="text-xs sm:text-sm font-black text-indigo-950 block truncate">
                                {{ selectedPetugas?.nama || selectedPetugasSerahTerimaNama }}
                            </span>
                            <span class="text-[10.5px] text-slate-500 block truncate">
                                {{ formatPetugasJabatan(selectedPetugas?.jabatan || "Keamanan") }}
                            </span>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-md text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0">
                            Terpilih
                        </span>
                    </div>

                    <p
                        v-if="errorsSerahTerima.petugas_id"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsSerahTerima.petugas_id }}</span>
                    </p>
                </div>

                <!-- 2. OPSI SERAH TERIMA: MASUK JAGA / LEPAS JAGA -->
                <div
                    id="field-serah-terima-jenis"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsSerahTerima.jenis
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider"
                        >
                            <ArrowLeftRight
                                class="h-4 w-4 text-indigo-600 shrink-0"
                            />
                            <span>2. Status Serah Terima</span>
                            <span class="text-rose-500">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Dipilih
                        </span>
                    </div>

                    <div
                        class="grid grid-cols-1 sm:grid-cols-2 gap-2 sm:gap-2.5"
                    >
                        <label
                            :class="[
                                formSerahTerima.jenis === 'Masuk Jaga'
                                    ? 'bg-blue-50 border-blue-500 ring-2 ring-blue-500/20 text-blue-950 font-bold'
                                    : 'bg-white border-slate-200 hover:bg-slate-50 text-slate-700',
                                'p-3 rounded-xl border flex items-center gap-3 cursor-pointer transition-all',
                            ]"
                        >
                            <input
                                type="radio"
                                name="jenis_serah_terima"
                                value="Masuk Jaga"
                                v-model="formSerahTerima.jenis"
                                @change="clearErrorSerahTerima('jenis')"
                                class="h-4 w-4 text-blue-600 focus:ring-blue-500 shrink-0"
                            />
                            <div class="min-w-0 flex-1">
                                <span class="text-xs block font-bold truncate"
                                    >Masuk Jaga</span
                                >
                                <span
                                    class="text-[10.5px] text-slate-400 block truncate"
                                    >Mulai Dinas / Tugas</span
                                >
                            </div>
                        </label>

                        <label
                            :class="[
                                formSerahTerima.jenis === 'Lepas Jaga'
                                    ? 'bg-blue-50 border-blue-500 ring-2 ring-blue-500/20 text-blue-950 font-bold'
                                    : 'bg-white border-slate-200 hover:bg-slate-50 text-slate-700',
                                'p-3 rounded-xl border flex items-center gap-3 cursor-pointer transition-all',
                            ]"
                        >
                            <input
                                type="radio"
                                name="jenis_serah_terima"
                                value="Lepas Jaga"
                                v-model="formSerahTerima.jenis"
                                @change="clearErrorSerahTerima('jenis')"
                                class="h-4 w-4 text-blue-600 focus:ring-blue-500 shrink-0"
                            />
                            <div class="min-w-0 flex-1">
                                <span class="text-xs block font-bold truncate"
                                    >Lepas Jaga</span
                                >
                                <span
                                    class="text-[10.5px] text-slate-400 block truncate"
                                    >Selesai Dinas / Tugas</span
                                >
                            </div>
                        </label>
                    </div>

                    <p
                        v-if="errorsSerahTerima.jenis"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsSerahTerima.jenis }}</span>
                    </p>
                </div>

                <!-- 3. CATATAN SERAH TERIMA -->
                <div
                    id="field-serah-terima-catatan"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsSerahTerima.catatan
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider"
                        >
                            <FileText
                                class="h-4 w-4 text-indigo-600 shrink-0"
                            />
                            <span>3. Catatan Serah Terima</span>
                            <span class="text-rose-500">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Diisi
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        Catat barang inventaris yang diserahterimakan (kunci
                        pos/gerbang, handy talky, kelengkapan pos, kondisi
                        lingkungan terkini).
                    </p>
                    <textarea
                        v-model="formSerahTerima.catatan"
                        @input="clearErrorSerahTerima('catatan')"
                        rows="3"
                        placeholder="Contoh: Kunci pos dan gerbang lengkap, HT 2 unit baterai penuh, situasi pos dan lingkungan aman terkendali..."
                        class="w-full text-xs rounded-xl focus:ring-2 focus:ring-indigo-500 p-2.5 sm:p-3 font-medium text-slate-800 transition-all border"
                        :class="
                            errorsSerahTerima.catatan
                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                : 'border-slate-200 bg-slate-50'
                        "
                    ></textarea>

                    <p
                        v-if="errorsSerahTerima.catatan"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsSerahTerima.catatan }}</span>
                    </p>
                </div>

                <!-- 4. TEMPAT POSISI SERAH TERIMA -->
                <div
                    id="field-serah-terima-tempat"
                    class="bg-white rounded-2xl border p-3.5 sm:p-5 shadow-xs space-y-2.5 transition-all"
                    :class="
                        errorsSerahTerima.lokasi_nama
                            ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/20'
                            : 'border-slate-200'
                    "
                >
                    <div class="flex items-center justify-between">
                        <label
                            class="text-xs font-bold text-slate-900 flex items-center gap-1.5 uppercase tracking-wider min-w-0"
                        >
                            <Building2
                                class="h-4 w-4 text-emerald-600 shrink-0"
                            />
                            <span class="truncate"
                                >4. Tempat Posisi Serah Terima</span
                            >
                            <span class="text-rose-500 shrink-0">*</span>
                        </label>
                        <span
                            class="text-[10px] font-bold text-rose-500 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 shrink-0"
                        >
                            Wajib Diisi
                        </span>
                    </div>

                    <input
                        type="text"
                        v-model="formSerahTerima.lokasi_nama"
                        @input="clearErrorSerahTerima('lokasi_nama')"
                        placeholder="Contoh: Pos Penjagaan SPPG / Pintu Gerbang Utama / Area Dapur..."
                        class="w-full text-xs rounded-xl focus:ring-2 focus:ring-emerald-500 p-2.5 font-medium text-slate-800 transition-all border"
                        :class="
                            errorsSerahTerima.lokasi_nama
                                ? 'border-rose-500 ring-2 ring-rose-400 bg-rose-50/50'
                                : 'border-slate-200 bg-slate-50'
                        "
                    />

                    <p
                        v-if="errorsSerahTerima.lokasi_nama"
                        class="text-xs font-bold text-rose-600 flex items-center gap-1.5 pt-0.5 animate-in fade-in"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ errorsSerahTerima.lokasi_nama }}</span>
                    </p>
                </div>

                <!-- DOKUMENTASI FOTO LANGSUNG SERAH TERIMA -->
                <div id="field-serah-terima-foto">
                    <KeamananLivePhotoBox
                        v-model="formSerahTerima.foto"
                        label="Dokumentasi Foto Langsung Serah Terima Jaga"
                        :stamp-category="`Serah Terima (${formSerahTerima.jenis || 'Jaga'})`"
                        :public-token="token"
                        :logo-url="bgnLogoUrl"
                        :sppg-name="unitSppg?.nama || ''"
                        :sppg-address="unitSppg?.alamat_lengkap || ''"
                        :lokasi="formSerahTerima.lokasi_nama || ''"
                        :latitude="liveLocation.latitude ?? formSerahTerima.latitude"
                        :longitude="liveLocation.longitude ?? formSerahTerima.longitude"
                        :required="true"
                        :error="errorsSerahTerima.foto"
                    />
                </div>

                <!-- TOMBOL KIRIM LAPORAN SERAH TERIMA -->
                <div class="pt-2">
                    <button
                        type="button"
                        @click="handleKirimSerahTerimaClick"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="w-full py-3.5 px-4 rounded-2xl bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white font-black text-sm shadow-md hover:shadow-lg transition-all cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50"
                    >
                        <Send
                            class="h-4 w-4"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting
                                ? "Mengirim Laporan..."
                                : "Kirim Laporan Serah Terima"
                        }}</span>
                    </button>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- MODE 4: DAFTAR PETUGAS SEDANG DI LUAR (KONFIRMASI KEPULANGAN) -->
            <!-- ============================================================ -->
            <div
                v-else-if="activeMode === 'izin_kembali_list'"
                class="space-y-3.5 sm:space-y-4"
            >
                <div
                    class="bg-rose-600 text-white p-3.5 sm:p-4 rounded-2xl shadow-xs"
                >
                    <h2 class="text-sm font-black flex items-center gap-2">
                        <LogIn class="h-4 w-4 shrink-0" />
                        <span>Daftar Petugas yang Sedang Keluar</span>
                    </h2>
                    <p class="text-[11px] text-white/80 mt-0.5">
                        Pilih petugas yang sudah tiba kembali di pos untuk
                        merekam koordinat kepulangan.
                    </p>
                </div>

                <div class="space-y-2.5">
                    <div
                        v-for="iz in izinsSedangKeluar"
                        :key="iz.id"
                        class="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 shadow-xs space-y-2.5"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="font-bold text-slate-900 text-sm truncate"
                                >{{ iz.petugas_nama }}</span
                            >
                            <span
                                class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 shrink-0"
                            >
                                Sedang di Luar
                            </span>
                        </div>
                        <div class="text-xs text-slate-600">
                            Tujuan:
                            <strong>{{ iz.lokasi_tujuan }}</strong> (Keluar jam
                            {{ iz.waktu_keluar }})
                        </div>
                        <p class="text-[11px] text-slate-500 italic">
                            {{ iz.keperluan }}
                        </p>

                        <!-- Form Cepat Konfirmasi Kembali -->
                        <div :id="`field-kembali-izin-foto-${iz.id}`">
                            <KeamananLivePhotoBox
                                :model-value="formKembaliIzinFotos[iz.id] || null"
                                @update:model-value="(f) => { formKembaliIzinFotos = { ...formKembaliIzinFotos, [iz.id]: f }; const nextE = { ...errorsKembaliIzinFoto }; delete nextE[iz.id]; errorsKembaliIzinFoto = nextE; }"
                                label="Foto Langsung Tiba Kembali di Pos"
                                stamp-category="Kembali ke Pos Penjagaan"
                                :public-token="token"
                                :logo-url="bgnLogoUrl"
                                :sppg-name="unitSppg?.nama || ''"
                                :sppg-address="unitSppg?.alamat_lengkap || ''"
                                lokasi="Pos Penjagaan SPPG"
                                :latitude="liveLocation.latitude ?? formKeluarJaga.lat_kembali"
                                :longitude="liveLocation.longitude ?? formKeluarJaga.lng_kembali"
                                :required="true"
                                :error="errorsKembaliIzinFoto[iz.id] || ''"
                            />
                        </div>

                        <div class="pt-2 border-t border-slate-100 flex justify-end">
                            <button
                                type="button"
                                @click="handleKembaliClick(iz)"
                                class="w-full sm:w-auto px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs cursor-pointer flex items-center justify-center gap-1.5 text-center"
                            >
                                <LogIn class="h-3.5 w-3.5 shrink-0" />
                                <span>Simpan Kembali</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- ============================================================ -->
        <!-- MODALS KONFIRMASI & PERIZINAN                                -->
        <!-- ============================================================ -->

        <!-- Modal Konfirmasi Set Semua Aman -->
        <div
            v-if="showConfirmSetAmanModal"
            role="dialog"
            aria-modal="true"
            aria-label="Konfirmasi Set Semua Aman"
            tabindex="-1"
            @keydown.esc="showConfirmSetAmanModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-sm w-full p-5 shadow-lg space-y-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="h-11 w-11 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 border border-emerald-200"
                    >
                        <CheckCheck class="h-6 w-6" />
                    </div>
                    <div>
                        <h3
                            class="text-sm font-black text-slate-900 leading-tight"
                        >
                            Konfirmasi Set Semua Aman
                        </h3>
                        <p class="text-[11px] text-slate-600">
                            Pemeriksaan kondisi lingkungan SPPG
                        </p>
                    </div>
                </div>

                <div
                    class="p-3 bg-amber-50 rounded-2xl border border-amber-200 text-xs text-amber-900 leading-relaxed space-y-1.5"
                >
                    <p
                        class="font-bold flex items-center gap-1.5 text-amber-800"
                    >
                        <AlertTriangle
                            class="h-4 w-4 shrink-0 text-amber-600"
                        />
                        <span>Peringatan SOP Keamanan:</span>
                    </p>
                    <p>
                        Apakah Anda yakin ingin mengatur seluruh checklist umum
                        dan 21 area menjadi <strong>"Aman"</strong>?
                    </p>
                    <p class="text-[11px] text-amber-700 italic">
                        Petugas jaga wajib melakukan pemeriksaan fisik secara
                        langsung ke seluruh area sebelum menyatakan situasi
                        kondusif.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        @click="showConfirmSetAmanModal = false"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeSetSemuaAman"
                        class="px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer flex items-center justify-center gap-1.5"
                    >
                        <Check class="h-3.5 w-3.5" />
                        <span>Ya, Set Aman</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Pilihan Petugas Keamanan di Awal -->
        <div
            v-if="showSelectPetugasModal && arePermissionsReady"
            role="dialog"
            aria-modal="true"
            aria-label="Pilih Petugas Keamanan"
            tabindex="-1"
            @keydown.esc="selectedPetugasId && (showSelectPetugasModal = false)"
            class="fixed inset-0 z-[100015] flex items-center justify-center p-3.5 sm:p-4 bg-slate-950/75"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4 max-h-[90vh] overflow-y-auto relative"
            >
                <button
                    v-if="selectedPetugasId"
                    type="button"
                    @click="showSelectPetugasModal = false"
                    class="absolute top-4 right-4 h-8 w-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center cursor-pointer transition-colors"
                    aria-label="Tutup pilihan petugas"
                >
                    <X class="h-4 w-4" />
                </button>
                <div class="text-center space-y-1.5">
                    <div
                        class="h-12 w-12 rounded-2xl mx-auto flex items-center justify-center border shadow-xs bg-sky-50 text-sky-600 border-sky-200"
                    >
                        <Users class="h-6 w-6" />
                    </div>
                    <h3 class="text-base font-black text-slate-900 tracking-tight">
                        Pilih Petugas Keamanan
                    </h3>
                    <p class="text-xs text-slate-500 leading-relaxed">
                        Pilih nama Anda terlebih dahulu agar status sesi, laporan, dan deteksi terlewat sesuai dengan tugas Anda.
                    </p>
                </div>

                <div class="space-y-2">
                    <button
                        v-for="p in petugasKeamanan"
                        :key="'modal-pet-' + p.id"
                        type="button"
                        @click="selectActivePetugas(p.id)"
                        class="w-full text-left p-3.5 rounded-2xl border-2 flex items-center gap-3 cursor-pointer transition-all"
                        :class="
                            Number(selectedPetugasId) === Number(p.id)
                                ? 'bg-sky-50 border-sky-500 ring-2 ring-sky-500/20 text-sky-950'
                                : 'bg-white border-slate-200 hover:bg-sky-50/50 hover:border-sky-300 text-slate-800'
                        "
                    >
                        <div
                            class="h-10 w-10 rounded-xl flex items-center justify-center font-black text-sm shrink-0"
                            :class="
                                Number(selectedPetugasId) === Number(p.id)
                                    ? 'bg-sky-600 text-white'
                                    : 'bg-slate-100 text-slate-700'
                            "
                        >
                            {{ p.nama.charAt(0) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <span class="text-sm font-black block truncate">{{ p.nama }}</span>
                            <span class="text-[11px] text-slate-500 block truncate">
                                {{ formatPetugasJabatan(p.jabatan || "Petugas Keamanan") }}
                            </span>
                        </div>
                        <CheckCircle2
                            v-if="Number(selectedPetugasId) === Number(p.id)"
                            class="h-5 w-5 text-sky-600 shrink-0"
                        />
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Persetujuan Awal Izin -->
        <div
            v-if="showPrePermissionIntroModal"
            role="dialog"
            aria-modal="true"
            aria-label="Persetujuan Izin Lokasi dan Kamera"
            class="fixed inset-0 z-[100025] flex items-center justify-center p-3.5 sm:p-4 bg-slate-950/80"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4 max-h-[92vh] overflow-y-auto"
            >
                <div class="text-center space-y-1.5">
                    <div
                        class="h-12 w-12 rounded-2xl mx-auto flex items-center justify-center border shadow-xs bg-sky-50 text-sky-600 border-sky-200"
                    >
                        <ShieldCheck class="h-6 w-6" />
                    </div>
                    <h3 class="text-base font-black text-slate-900 tracking-tight">
                        Persetujuan Izin Lokasi &amp; Kamera
                    </h3>
                    <p class="text-xs text-slate-600 leading-relaxed">
                        Sebelum mulai melapor, sistem memerlukan izin akses perangkat Anda agar laporan tercatat valid.
                    </p>
                </div>

                <div class="space-y-2">
                    <div class="p-3 rounded-2xl border border-slate-200 bg-slate-50/80 flex items-start gap-2.5 text-xs">
                        <div class="h-8 w-8 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center shrink-0">
                            <MapPin class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <span class="block font-black text-slate-900">1. Izin Lokasi (GPS Realtime)</span>
                            <span class="block text-[11px] text-slate-600 leading-snug">
                                Mencatat koordinat lokasi petugas secara otomatis saat berada di pos atau luar pos.
                            </span>
                        </div>
                    </div>

                    <div class="p-3 rounded-2xl border border-slate-200 bg-slate-50/80 flex items-start gap-2.5 text-xs">
                        <div class="h-8 w-8 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                            <Camera class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <span class="block font-black text-slate-900">2. Izin Kamera</span>
                            <span class="block text-[11px] text-slate-600 leading-snug">
                                Mengambil foto dokumentasi langsung sebagai bukti pelaporan keamanan.
                            </span>
                        </div>
                    </div>
                </div>

                <div class="p-3 rounded-2xl border border-amber-200 bg-amber-50/80 text-[11.5px] text-amber-950 flex items-start gap-2 leading-snug">
                    <Info class="h-4 w-4 text-amber-700 shrink-0 mt-0.5" />
                    <span>
                        Setelah menekan <strong>"Mengerti &amp; Lanjutkan"</strong>, pilih <strong>"Izinkan saat mengunjungi situs"</strong> pada permintaan Lokasi maupun Kamera agar tersimpan permanen dan tidak perlu mengklik lagi saat dibuka berikutnya.
                    </span>
                </div>

                <button
                    type="button"
                    @click="handleAcceptPrePermissionIntro"
                    class="w-full px-4 py-3 rounded-2xl bg-sky-600 hover:bg-sky-700 active:bg-sky-800 text-xs font-black text-white shadow-sm transition-colors cursor-pointer flex items-center justify-center gap-2"
                >
                    <Check class="h-4 w-4" />
                    <span>Mengerti &amp; Lanjutkan</span>
                </button>
            </div>
        </div>

        <!-- Modal Wajib Izin Akses Lokasi & Kamera -->
        <div
            v-if="showLocationPermissionModal"
            role="dialog"
            aria-modal="true"
            aria-label="Izin Lokasi dan Kamera Diperlukan"
            class="fixed inset-0 z-[100020] flex items-center justify-center p-3.5 sm:p-4 bg-slate-950/80"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4 max-h-[92vh] overflow-y-auto"
            >
                <div class="text-center space-y-1.5">
                    <div
                        class="h-12 w-12 rounded-2xl mx-auto flex items-center justify-center border shadow-xs bg-rose-50 text-rose-600 border-rose-200"
                    >
                        <ShieldAlert class="h-6 w-6" />
                    </div>
                    <h3 class="text-base font-black text-slate-900 tracking-tight">
                        Izin Lokasi &amp; Kamera Diperlukan
                    </h3>
                    <p class="text-xs text-slate-600 leading-relaxed">
                        Aktifkan izin <strong>Lokasi (GPS)</strong> dan <strong>Kamera</strong> di browser agar dapat mengisi laporan keamanan.
                    </p>
                </div>

                <!-- Status Ringkas Izin -->
                <div class="grid grid-cols-2 gap-2.5">
                    <div
                        class="p-2.5 rounded-2xl border text-xs flex items-center gap-2"
                        :class="
                            liveLocation.status === 'active'
                                ? 'bg-emerald-50/80 border-emerald-200 text-emerald-900'
                                : 'bg-rose-50/80 border-rose-200 text-rose-900'
                        "
                    >
                        <MapPin
                            class="h-4 w-4 shrink-0"
                            :class="liveLocation.status === 'active' ? 'text-emerald-600' : 'text-rose-600'"
                        />
                        <div class="min-w-0">
                            <span class="block font-black leading-tight">Lokasi (GPS)</span>
                            <span class="block text-[10.5px] font-bold truncate">
                                {{
                                    liveLocation.status === "active"
                                        ? "Aktif"
                                        : liveLocation.status === "denied"
                                          ? "Terblokir"
                                          : "Menunggu..."
                                }}
                            </span>
                        </div>
                    </div>

                    <div
                        class="p-2.5 rounded-2xl border text-xs flex items-center gap-2"
                        :class="
                            cameraPermission.status === 'active'
                                ? 'bg-emerald-50/80 border-emerald-200 text-emerald-900'
                                : cameraPermission.status === 'unavailable'
                                  ? 'bg-slate-50 border-slate-200 text-slate-700'
                                  : 'bg-rose-50/80 border-rose-200 text-rose-900'
                        "
                    >
                        <Camera
                            class="h-4 w-4 shrink-0"
                            :class="
                                cameraPermission.status === 'active'
                                    ? 'text-emerald-600'
                                    : cameraPermission.status === 'unavailable'
                                      ? 'text-slate-500'
                                      : 'text-rose-600'
                            "
                        />
                        <div class="min-w-0">
                            <span class="block font-black leading-tight">Kamera</span>
                            <span class="block text-[10.5px] font-bold truncate">
                                {{
                                    cameraPermission.status === "active"
                                        ? "Aktif"
                                        : cameraPermission.status === "denied"
                                          ? "Terblokir"
                                          : cameraPermission.status === "unavailable"
                                            ? "Tidak Ada"
                                            : "Menunggu..."
                                }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Panduan Singkat & Jelas -->
                <div class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50 text-[11.5px] text-slate-700 space-y-2">
                    <p
                        v-if="isAnyPermissionBlockedByBrowser"
                        class="font-bold text-rose-700 leading-snug"
                    >
                        Izin sedang diblokir oleh browser sehingga popup otomatis tidak muncul lagi.
                    </p>
                    <p class="font-black text-slate-900 flex items-center gap-1.5">
                        <Info class="h-4 w-4 text-sky-600 shrink-0" />
                        <span>Cara Mengaktifkan Izin di Browser:</span>
                    </p>
                    <ul class="space-y-1.5 leading-snug">
                        <li>
                            <strong>Chrome (HP / PC):</strong> Ketuk ikon setelan atau informasi di kiri alamat web, buka <strong>Izin</strong>, lalu pilih <strong>"Izinkan" / "Izinkan saat mengunjungi situs"</strong> untuk <strong>Lokasi</strong> &amp; <strong>Kamera</strong> (atau tekan <strong>Setel Ulang Izin</strong>).
                        </li>
                        <li>
                            <strong>Safari (iPhone):</strong> Ketuk menu pengatur situs di bilah alamat, pilih <strong>Pengaturan Situs Web</strong>, lalu ubah <strong>Lokasi</strong> &amp; <strong>Kamera</strong> ke <strong>Izinkan</strong>.
                        </li>
                    </ul>
                </div>

                <button
                    type="button"
                    @click="handleRefreshPermissions"
                    :disabled="isPermissionModalBusy"
                    class="w-full px-4 py-3 rounded-2xl bg-sky-600 hover:bg-sky-700 active:bg-sky-800 text-xs font-black text-white shadow-sm transition-colors cursor-pointer flex items-center justify-center gap-2 disabled:opacity-60"
                >
                    <RefreshCw class="h-4 w-4" :class="isPermissionModalBusy ? 'animate-spin' : ''" />
                    <span>{{ isPermissionModalBusy ? "Memeriksa Izin..." : "Cek Izin & Muat Ulang" }}</span>
                </button>
            </div>
        </div>

        <!-- Modal Peringatan Lokasi GPS -->
        <div
            v-if="showLocationErrorModal"
            role="dialog"
            aria-modal="true"
            aria-label="Pemberitahuan Izin Lokasi"
            tabindex="-1"
            @keydown.esc="showLocationErrorModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-sm w-full p-5 shadow-lg space-y-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="h-11 w-11 rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0 border border-rose-200"
                    >
                        <AlertTriangle class="h-6 w-6" />
                    </div>
                    <div>
                        <h3
                            class="text-sm font-black text-slate-900 leading-tight"
                        >
                            Pemberitahuan Sistem
                        </h3>
                        <p class="text-[11px] text-slate-600">
                            Izin lokasi perangkat
                        </p>
                    </div>
                </div>

                <div
                    class="p-3 bg-rose-50 rounded-2xl border border-rose-200 text-xs text-rose-900 leading-relaxed"
                >
                    {{ locationErrorMessage }}
                </div>

                <button
                    type="button"
                    @click="showLocationErrorModal = false"
                    class="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-xs font-bold text-white shadow-xs cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>

        <!-- Modal Konfirmasi Kirim Laporan Pengecekan -->
        <div
            v-if="showConfirmKirimPengecekanModal"
            role="dialog"
            aria-modal="true"
            aria-label="Konfirmasi Laporan Pengecekan"
            tabindex="-1"
            @keydown.esc="showConfirmKirimPengecekanModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4 max-h-[90vh] overflow-y-auto"
            >
                <div
                    class="flex items-center gap-3 border-b border-slate-100 pb-3"
                >
                    <div
                        class="h-11 w-11 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 border border-emerald-200"
                    >
                        <ShieldCheck class="h-6 w-6" />
                    </div>
                    <div>
                        <h3
                            class="text-sm font-black text-slate-900 leading-tight"
                        >
                            Konfirmasi Laporan Pengecekan
                        </h3>
                        <p class="text-[11px] text-slate-600">
                            Pastikan seluruh data sudah benar sebelum dikirim
                        </p>
                    </div>
                </div>

                <div
                    class="bg-slate-50 rounded-2xl border border-slate-200 p-3.5 space-y-2.5 text-xs text-slate-700"
                >
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Petugas Jaga:</span
                        >
                        <span class="font-bold text-slate-900">{{
                            selectedPetugasPengecekanNama
                        }}</span>
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Interval Jam Patroli:</span
                        >
                        <span
                            class="font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded"
                            >{{ currentActiveInterval }}</span
                        >
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Kondisi Cuaca:</span
                        >
                        <span class="font-bold text-slate-900">{{
                            formPengecekan.cuaca || "-"
                        }}</span>
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Pengecekan Umum:</span
                        >
                        <span
                            class="font-bold"
                            :class="
                                countTemuanUmum > 0
                                    ? 'text-amber-700'
                                    : 'text-emerald-700'
                            "
                        >
                            {{
                                countTemuanUmum > 0
                                    ? `${countTemuanUmum} Catatan Khusus`
                                    : "Semua Kondusif (Aman)"
                            }}
                        </span>
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Lingkungan Kerja (21 Area):</span
                        >
                        <span
                            class="font-bold"
                            :class="
                                countTemuanLingkungan > 0
                                    ? 'text-rose-700'
                                    : 'text-emerald-700'
                            "
                        >
                            {{
                                countTemuanLingkungan > 0
                                    ? `${countTemuanLingkungan} Area Perlu Perhatian`
                                    : "Seluruh 21 Area Aman"
                            }}
                        </span>
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Tempat Posisi Pengecekan:</span
                        >
                        <span
                            class="font-bold text-slate-900 truncate max-w-[200px] text-right"
                            >{{ formPengecekan.lokasi_nama || "-" }}</span
                        >
                    </div>
                    <div class="pb-1.5 border-b border-slate-200 space-y-1">
                        <span class="text-slate-500 font-medium block"
                            >Catatan Tambahan:</span
                        >
                        <p
                            class="font-semibold text-slate-800 bg-white p-2 rounded-xl border border-slate-200 text-[11.5px] leading-relaxed"
                        >
                            {{ formPengecekan.catatan_tambahan }}
                        </p>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-medium"
                            >Titik GPS Koordinat:</span
                        >
                        <span
                            class="font-mono font-bold text-blue-700 text-[11px]"
                        >
                            {{ liveLocation.latitude ?? formPengecekan.latitude }},
                            {{ liveLocation.longitude ?? formPengecekan.longitude }}
                        </span>
                    </div>
                </div>

                <p class="text-[11px] text-slate-500 text-center">
                    Data akan langsung dicatat secara permanen ke Buku Mutasi
                    Keamanan SPPG.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        @click="showConfirmKirimPengecekanModal = false"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Periksa Kembali
                    </button>
                    <button
                        type="button"
                        @click="executeSubmitPengecekan"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer flex items-center justify-center gap-1.5 disabled:opacity-50"
                    >
                        <Send
                            class="h-3.5 w-3.5"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting ? "Mengirim..." : "Ya, Kirim Laporan"
                        }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Konfirmasi Kirim Laporan Keluar Jaga -->
        <div
            v-if="showConfirmKirimKeluarModal"
            role="dialog"
            aria-modal="true"
            aria-label="Konfirmasi Keluar Penjagaan"
            tabindex="-1"
            @keydown.esc="showConfirmKirimKeluarModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4"
            >
                <div
                    class="flex items-center gap-3 border-b border-slate-100 pb-3"
                >
                    <div
                        class="h-11 w-11 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 border border-amber-200"
                    >
                        <LogOut class="h-6 w-6" />
                    </div>
                    <div>
                        <h3
                            class="text-sm font-black text-slate-900 leading-tight"
                        >
                            Konfirmasi Keluar Penjagaan
                        </h3>
                        <p class="text-[11px] text-slate-600">
                            Izin dinas luar / keluar pos satpam
                        </p>
                    </div>
                </div>

                <div
                    class="bg-slate-50 rounded-2xl border border-slate-200 p-3.5 space-y-2.5 text-xs text-slate-700"
                >
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Petugas Jaga:</span
                        >
                        <span class="font-bold text-slate-900">{{
                            selectedPetugasKeluarNama
                        }}</span>
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Tempat Tujuan Ijin:</span
                        >
                        <span class="font-bold text-amber-900">{{
                            formKeluarJaga.lokasi_tujuan
                        }}</span>
                    </div>
                    <div class="pb-1.5 border-b border-slate-200 space-y-1">
                        <span class="text-slate-500 font-medium block"
                            >Keperluan Ijin Keluar:</span
                        >
                        <p
                            class="font-semibold text-slate-800 bg-white p-2 rounded-xl border border-slate-200 text-[11.5px] leading-relaxed"
                        >
                            {{ formKeluarJaga.keperluan }}
                        </p>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 font-medium"
                            >Titik Lokasi Pengecekan Terakhir (GPS):</span
                        >
                        <span
                            class="font-mono font-bold text-amber-700 text-[11px]"
                        >
                            {{ liveLocation.latitude ?? formKeluarJaga.latitude }},
                            {{ liveLocation.longitude ?? formKeluarJaga.longitude }}
                        </span>
                    </div>
                </div>

                <p class="text-[11px] text-slate-500 text-center">
                    Waktu keluar akan tercatat otomatis realtime WITA pada Buku
                    Mutasi Keamanan.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        @click="showConfirmKirimKeluarModal = false"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Periksa Kembali
                    </button>
                    <button
                        type="button"
                        @click="executeSubmitKeluarJaga"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="px-3.5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer flex items-center justify-center gap-1.5 disabled:opacity-50"
                    >
                        <LogOut
                            class="h-3.5 w-3.5"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting ? "Menyimpan..." : "Ya, Kirim Laporan"
                        }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Konfirmasi Laporan Sedang Diluar -->
        <div
            v-if="showConfirmSedangDiluarModal"
            role="dialog"
            aria-modal="true"
            aria-label="Konfirmasi Laporan Sedang Diluar"
            tabindex="-1"
            @keydown.esc="showConfirmSedangDiluarModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4"
            >
                <div
                    class="flex items-center gap-3 border-b border-slate-100 pb-3"
                >
                    <div
                        class="h-11 w-11 rounded-2xl bg-sky-100 text-sky-700 flex items-center justify-center shrink-0 border border-sky-200"
                    >
                        <MapPin class="h-6 w-6" />
                    </div>
                    <div>
                        <h3
                            class="text-sm font-black text-slate-900 leading-tight"
                        >
                            Konfirmasi Laporan Sedang Diluar
                        </h3>
                        <p class="text-[11px] text-slate-500">
                            Pastikan data titik lokasi pengecekan terakhir sudah
                            sesuai.
                        </p>
                    </div>
                </div>

                <div
                    class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5 text-xs text-slate-700"
                >
                    <div
                        class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Nama Petugas Keamanan:</span
                        >
                        <span class="font-bold text-slate-900">{{
                            selectedPetugasSedangDiluarNama
                        }}</span>
                    </div>
                    <div
                        class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Tempat Posisi Pengecekan:</span
                        >
                        <span
                            class="font-bold text-slate-900 truncate max-w-[200px] text-right"
                            >{{ formSedangDiluar.lokasi_nama || "-" }}</span
                        >
                    </div>
                    <div
                        class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Waktu Realtime WITA:</span
                        >
                        <span class="font-bold font-mono text-sky-800"
                            >{{ currentTimeWita }} WITA</span
                        >
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500 font-medium"
                            >Titik Lokasi Pengecekan Terakhir:</span
                        >
                        <span
                            class="font-mono font-bold text-sky-700 text-[11px]"
                        >
                            {{ liveLocation.latitude ?? formSedangDiluar.latitude }},
                            {{ liveLocation.longitude ?? formSedangDiluar.longitude }}
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        @click="showConfirmSedangDiluarModal = false"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Periksa Kembali
                    </button>
                    <button
                        type="button"
                        @click="executeSubmitSedangDiluar"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="px-3.5 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer flex items-center justify-center gap-1.5 disabled:opacity-50"
                    >
                        <MapPin
                            class="h-3.5 w-3.5"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting ? "Menyimpan..." : "Ya, Kirim Laporan"
                        }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Konfirmasi Kembali Jaga -->
        <div
            v-if="showConfirmKembaliJagaModal"
            role="dialog"
            aria-modal="true"
            aria-label="Konfirmasi Laporan Kembali Jaga"
            tabindex="-1"
            @keydown.esc="showConfirmKembaliJagaModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4"
            >
                <div
                    class="flex items-center gap-3 border-b border-slate-100 pb-3"
                >
                    <div
                        class="h-11 w-11 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 border border-emerald-200"
                    >
                        <LogIn class="h-6 w-6" />
                    </div>
                    <div>
                        <h3
                            class="text-sm font-black text-slate-900 leading-tight"
                        >
                            Konfirmasi Laporan Kembali Jaga
                        </h3>
                        <p class="text-[11px] text-slate-500">
                            Pastikan data kepulangan dan koordinat lokasi sudah
                            sesuai.
                        </p>
                    </div>
                </div>

                <div
                    class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5 text-xs"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500 font-medium"
                            >Nama Petugas Jaga:</span
                        >
                        <span class="font-bold text-slate-900">{{
                            petugasKeamanan.find(
                                (p) => p.id === formKembaliJaga.petugas_id,
                            )?.nama || "-"
                        }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500 font-medium"
                            >Tempat Posisi Pengecekan:</span
                        >
                        <span
                            class="font-bold text-slate-900 truncate max-w-[200px] text-right"
                            >{{ formKembaliJaga.lokasi_nama || "-" }}</span
                        >
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500 font-medium"
                            >Waktu Realtime WITA:</span
                        >
                        <span class="font-bold font-mono text-emerald-800"
                            >{{ currentTimeWita }} WITA</span
                        >
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500 font-medium"
                            >Titik Lokasi Pengecekan Terakhir:</span
                        >
                        <span
                            class="font-mono font-bold text-emerald-700 text-[11px]"
                        >
                            {{ liveLocation.latitude ?? formKembaliJaga.latitude }},
                            {{ liveLocation.longitude ?? formKembaliJaga.longitude }}
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        @click="showConfirmKembaliJagaModal = false"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Periksa Kembali
                    </button>
                    <button
                        type="button"
                        @click="executeSubmitKembaliJaga"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer flex items-center justify-center gap-1.5 disabled:opacity-50"
                    >
                        <LogIn
                            class="h-3.5 w-3.5"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting ? "Menyimpan..." : "Ya, Kirim Kembali"
                        }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Konfirmasi Petugas Kembali ke Pos -->
        <div
            v-if="showConfirmKembaliModal"
            role="dialog"
            aria-modal="true"
            aria-label="Konfirmasi Kembali ke Pos"
            tabindex="-1"
            @keydown.esc="showConfirmKembaliModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-sm w-full p-5 shadow-lg space-y-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="h-11 w-11 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 border border-emerald-200"
                    >
                        <LogIn class="h-6 w-6" />
                    </div>
                    <div>
                        <h3
                            class="text-sm font-black text-slate-900 leading-tight"
                        >
                            Konfirmasi Kembali
                        </h3>
                        <p class="text-[11px] text-slate-600">
                            Tiba kembali di pos penjagaan
                        </p>
                    </div>
                </div>

                <div
                    class="p-3 bg-slate-50 rounded-2xl border border-slate-200 text-xs text-slate-700 space-y-2"
                >
                    <p>
                        Konfirmasikan kepulangan petugas
                        <strong>{{ pendingKembaliIzin?.petugas_nama }}</strong>
                        ke pos penjagaan SPPG?
                    </p>
                    <div
                        class="text-[11px] font-mono text-emerald-800 bg-emerald-50 p-2 rounded-xl border border-emerald-200 flex items-center gap-1.5"
                    >
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-emerald-700" />
                        <span>Titik GPS Kembali: {{ formKeluarJaga.lat_kembali }}, {{ formKeluarJaga.lng_kembali }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        @click="showConfirmKembaliModal = false"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeSubmitKembali"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer flex items-center justify-center gap-1.5 disabled:opacity-50"
                    >
                        <Check
                            class="h-3.5 w-3.5"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>Ya, Simpan Kembali</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Konfirmasi Kirim Laporan Serah Terima -->
        <div
            v-if="showConfirmSerahTerimaModal"
            role="dialog"
            aria-modal="true"
            aria-label="Konfirmasi Serah Terima"
            tabindex="-1"
            @keydown.esc="showConfirmSerahTerimaModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4"
            >
                <div
                    class="flex items-center gap-3 border-b border-slate-100 pb-3"
                >
                    <div
                        class="h-11 w-11 rounded-2xl bg-indigo-100 text-indigo-700 flex items-center justify-center shrink-0 border border-indigo-200"
                    >
                        <ArrowLeftRight class="h-6 w-6" />
                    </div>
                    <div>
                        <h3
                            class="text-sm font-black text-slate-900 leading-tight"
                        >
                            Konfirmasi Laporan Serah Terima
                        </h3>
                        <p class="text-[11px] text-slate-500">
                            Mutasi giliran dinas jaga pos keamanan
                        </p>
                    </div>
                </div>

                <div
                    class="bg-slate-50 rounded-2xl border border-slate-200 p-3.5 space-y-2.5 text-xs text-slate-700"
                >
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Petugas Keamanan:</span
                        >
                        <span class="font-bold text-slate-900">{{
                            selectedPetugasSerahTerimaNama
                        }}</span>
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Status Serah Terima:</span
                        >
                        <span
                            class="px-2 py-0.5 rounded-md font-black text-xs uppercase tracking-wide"
                            :class="
                                formSerahTerima.jenis === 'Masuk Jaga'
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-slate-700 text-white'
                            "
                        >
                            {{ formSerahTerima.jenis }}
                        </span>
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Waktu Realtime:</span
                        >
                        <span class="font-mono font-bold text-indigo-800">{{
                            liveTimeWita
                        }}</span>
                    </div>
                    <div
                        class="flex items-center justify-between pb-1.5 border-b border-slate-200"
                    >
                        <span class="text-slate-500 font-medium"
                            >Posisi / Tempat:</span
                        >
                        <span
                            class="font-bold text-slate-900 truncate max-w-[200px] text-right"
                            >{{ formSerahTerima.lokasi_nama || "-" }}</span
                        >
                    </div>
                    <div
                        v-if="formSerahTerima.catatan"
                        class="pb-1.5 border-b border-slate-200 space-y-1"
                    >
                        <span class="text-slate-500 font-medium block"
                            >Catatan / Inventaris:</span
                        >
                        <p
                            class="font-semibold text-slate-800 bg-white p-2 rounded-xl border border-slate-200 text-[11.5px] leading-relaxed"
                        >
                            {{ formSerahTerima.catatan }}
                        </p>
                    </div>
                    <div
                        v-if="
                            (liveLocation.latitude ?? formSerahTerima.latitude) &&
                            (liveLocation.longitude ?? formSerahTerima.longitude)
                        "
                        class="flex items-center justify-between"
                    >
                        <span class="text-slate-500 font-medium"
                            >Titik GPS Koordinat:</span
                        >
                        <span
                            class="font-mono font-bold text-indigo-700 text-[11px]"
                        >
                            {{ liveLocation.latitude ?? formSerahTerima.latitude }},
                            {{ liveLocation.longitude ?? formSerahTerima.longitude }}
                        </span>
                    </div>
                </div>

                <p class="text-[11px] text-slate-500 text-center">
                    Laporan akan tersimpan dan langsung terlihat di layar
                    monitoring dashboard.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        @click="showConfirmSerahTerimaModal = false"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Periksa Kembali
                    </button>
                    <button
                        type="button"
                        @click="executeSubmitSerahTerima"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="px-3.5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer flex items-center justify-center gap-1.5 disabled:opacity-50"
                    >
                        <Send
                            class="h-3.5 w-3.5"
                            :class="isSubmitting ? 'animate-spin' : ''"
                        />
                        <span>{{
                            isSubmitting ? "Menyimpan..." : "Ya, Kirim Laporan"
                        }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Konfirmasi Klarifikasi Jam Terlewat -->
        <div
            v-if="showConfirmKlarifikasiModal"
            role="dialog"
            aria-modal="true"
            aria-label="Konfirmasi Kirim Klarifikasi"
            tabindex="-1"
            @keydown.esc="showConfirmKlarifikasiModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70"
        >
            <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4">
                <div class="flex items-center gap-3">
                    <div class="h-11 w-11 rounded-2xl bg-orange-100 text-orange-700 flex items-center justify-center shrink-0 border border-orange-200">
                        <AlertCircle class="h-6 w-6" />
                    </div>
                    <div>
                        <h3 class="text-sm sm:text-base font-black text-slate-900">Konfirmasi Kirim Klarifikasi</h3>
                        <p class="text-xs text-slate-500">Pastikan jam terlewat & alasan sudah benar.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-1.5 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Jenis Laporan:</span>
                        <span class="font-bold text-slate-900">{{ activeKlarifikasiTypeMeta.label }}</span>
                    </div>
                    <div v-if="formKlarifikasi.jenis_laporan === 'pengecekan'" class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Jam Target:</span>
                        <span class="font-mono font-black text-orange-700">{{ formKlarifikasi.jam }}</span>
                    </div>
                    <div v-else-if="selectedNonJamMissedItem" class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Item Terlewat:</span>
                        <span class="font-bold text-orange-700 text-right">{{ selectedNonJamMissedItem.title }}</span>
                    </div>
                    <div v-if="formKlarifikasi.jenis_laporan === 'pengecekan'" class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Tanggal Sesi:</span>
                        <span class="font-bold text-slate-800">{{ selectedKlarifikasiSlotObj?.hari_tanggal || formKlarifikasi.session_date }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Waktu Kirim Asli:</span>
                        <span class="font-mono font-bold text-slate-800">{{ liveDateWita }} • {{ liveTimeWita }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Petugas:</span>
                        <span class="font-bold text-slate-900">{{ selectedPetugasKlarifikasiNama }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Alasan:</span>
                        <span class="font-bold text-slate-800">{{ formKlarifikasi.klarifikasi_alasan }}</span>
                    </div>
                    <div v-if="formKlarifikasi.jenis_laporan === 'pengecekan'" class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Kondisi:</span>
                        <span class="font-black" :class="formKlarifikasi.kondisi === 'Tidak Aman' ? 'text-rose-700' : 'text-emerald-700'">
                            {{ formKlarifikasi.kondisi }}
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        @click="showConfirmKlarifikasiModal = false"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                        Periksa Lagi
                    </button>
                    <button
                        type="button"
                        @click="executeSubmitKlarifikasi"
                        :disabled="isSubmitting || !arePermissionsReady"
                        class="px-3.5 py-2.5 rounded-xl bg-orange-600 hover:bg-orange-700 text-xs font-bold text-white shadow-xs cursor-pointer flex items-center justify-center gap-1.5 disabled:opacity-50"
                    >
                        <Send class="h-3.5 w-3.5" />
                        <span>Ya, Kirim Klarifikasi</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Petunjuk Pengisian Formulir Mutasi Keamanan -->
        <div
            v-if="showPetunjukModal"
            role="dialog"
            aria-modal="true"
            aria-label="Petunjuk Pengisian Formulir Mutasi Keamanan"
            tabindex="-1"
            @keydown.esc="showPetunjukModal = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-3.5 sm:p-4 bg-slate-950/70"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 max-w-lg w-full p-5 sm:p-6 shadow-lg space-y-4 max-h-[90vh] flex flex-col"
            >
                <!-- Modal Header -->
                <div
                    class="flex items-center justify-between pb-3 border-b border-slate-100 shrink-0"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="h-10 w-10 sm:h-11 sm:w-11 rounded-2xl bg-sky-100 text-sky-800 flex items-center justify-center shrink-0 border border-sky-200"
                        >
                            <BookOpen class="h-5 w-5 sm:h-6 sm:w-6" />
                        </div>
                        <div>
                            <h3
                                class="text-sm sm:text-base font-black text-slate-900 leading-tight"
                            >
                                Petunjuk Pengisian Formulir
                            </h3>
                            <p class="text-[11px] sm:text-xs text-slate-500">
                                Panduan 5 fitur pelaporan mutasi keamanan SPPG
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showPetunjukModal = false"
                        aria-label="Tutup petunjuk formulir keamanan"
                        class="h-8 w-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 hover:text-slate-900 flex items-center justify-center transition-colors cursor-pointer shrink-0"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Modal Body (List 5 Fitur Pelaporan) -->
                <div class="space-y-3 overflow-y-auto pr-1 flex-1 text-xs">
                    <!-- 1. Pengecekan -->
                    <div
                        class="p-3.5 bg-slate-50 hover:bg-sky-50/50 rounded-2xl border border-slate-200 transition-colors space-y-1.5"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="h-6 w-6 rounded-lg bg-sky-600 text-white font-black text-[11px] flex items-center justify-center shrink-0"
                            >
                                1
                            </span>
                            <div
                                class="flex items-center gap-1.5 min-w-0 flex-1"
                            >
                                <Clock class="h-4 w-4 text-sky-700 shrink-0" />
                                <h4
                                    class="font-black text-slate-900 text-xs truncate"
                                >
                                    Pengecekan (Rutin Setiap Jam)
                                </h4>
                            </div>
                        </div>
                        <p
                            class="text-slate-600 leading-relaxed pl-8 text-[11.5px]"
                        >
                            Dilakukan
                            <strong>secara rutin setiap jamnya</strong> selama
                            masa dinas jaga. Petugas melaporkan kondisi cuaca,
                            pemeriksaan situasi umum, kondisi 21 area lingkungan
                            kerja SPPG, dan merekam titik koordinat GPS terkini.
                        </p>
                    </div>

                    <!-- 2. Serah Terima -->
                    <div
                        class="p-3.5 bg-slate-50 hover:bg-indigo-50/50 rounded-2xl border border-slate-200 transition-colors space-y-1.5"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="h-6 w-6 rounded-lg bg-indigo-600 text-white font-black text-[11px] flex items-center justify-center shrink-0"
                            >
                                2
                            </span>
                            <div
                                class="flex items-center gap-1.5 min-w-0 flex-1"
                            >
                                <ArrowLeftRight
                                    class="h-4 w-4 text-indigo-700 shrink-0"
                                />
                                <h4
                                    class="font-black text-slate-900 text-xs truncate"
                                >
                                    Serah Terima (Mulai & Selesai Jaga)
                                </h4>
                            </div>
                        </div>
                        <p
                            class="text-slate-600 leading-relaxed pl-8 text-[11.5px]"
                        >
                            Diisi saat petugas
                            <strong>akan selesai bertugas (Lepas Jaga)</strong>
                            dan
                            <strong>akan mulai dinas jaga (Masuk Jaga)</strong>
                            sesuai jadwal kerja, guna mendokumentasikan serah
                            terima pos dan situasi operasional antar shift.
                        </p>
                    </div>

                    <!-- 3. Keluar Jaga -->
                    <div
                        class="p-3.5 bg-slate-50 hover:bg-amber-50/50 rounded-2xl border border-slate-200 transition-colors space-y-1.5"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="h-6 w-6 rounded-lg bg-amber-600 text-white font-black text-[11px] flex items-center justify-center shrink-0"
                            >
                                3
                            </span>
                            <div
                                class="flex items-center gap-1.5 min-w-0 flex-1"
                            >
                                <LogOut
                                    class="h-4 w-4 text-amber-700 shrink-0"
                                />
                                <h4
                                    class="font-black text-slate-900 text-xs truncate"
                                >
                                    Keluar Jaga (Izin Keluar Pos)
                                </h4>
                            </div>
                        </div>
                        <p
                            class="text-slate-600 leading-relaxed pl-8 text-[11.5px]"
                        >
                            Diisi untuk
                            <strong
                                >izin keluar sementara dari tugas menjaga
                                SPPG</strong
                            >
                            karena hal-hal tertentu (dinas luar, patroli
                            perimeter, atau keperluan mendesak). Melaporkan
                            tempat tujuan, keperluan, dan titik lokasi koordinat
                            awal.
                        </p>
                    </div>

                    <!-- 4. Sedang Diluar -->
                    <div
                        class="p-3.5 bg-slate-50 hover:bg-teal-50/50 rounded-2xl border border-slate-200 transition-colors space-y-1.5"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="h-6 w-6 rounded-lg bg-teal-600 text-white font-black text-[11px] flex items-center justify-center shrink-0"
                            >
                                4
                            </span>
                            <div
                                class="flex items-center gap-1.5 min-w-0 flex-1"
                            >
                                <MapPin
                                    class="h-4 w-4 text-teal-700 shrink-0"
                                />
                                <h4
                                    class="font-black text-slate-900 text-xs truncate"
                                >
                                    Sedang Diluar (Lapor Tiba di Lokasi Izin)
                                </h4>
                            </div>
                        </div>
                        <p
                            class="text-slate-600 leading-relaxed pl-8 text-[11.5px]"
                        >
                            Diisi saat petugas berada di luar untuk
                            <strong
                                >melaporkan bahwa sudah tiba di lokasi / tempat
                                izin</strong
                            >, mencatat tempat posisi terkini, serta memperbarui
                            titik lokasi koordinat GPS pengecekan terakhir.
                        </p>
                    </div>

                    <!-- 5. Kembali Jaga -->
                    <div
                        class="p-3.5 bg-slate-50 hover:bg-emerald-50/50 rounded-2xl border border-slate-200 transition-colors space-y-1.5"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="h-6 w-6 rounded-lg bg-emerald-600 text-white font-black text-[11px] flex items-center justify-center shrink-0"
                            >
                                5
                            </span>
                            <div
                                class="flex items-center gap-1.5 min-w-0 flex-1"
                            >
                                <LogIn
                                    class="h-4 w-4 text-emerald-700 shrink-0"
                                />
                                <h4
                                    class="font-black text-slate-900 text-xs truncate"
                                >
                                    Kembali Jaga (Masuk Kembali ke SPPG)
                                </h4>
                            </div>
                        </div>
                        <p
                            class="text-slate-600 leading-relaxed pl-8 text-[11.5px]"
                        >
                            Diisi saat petugas
                            <strong
                                >telah kembali dan masuk bertugas kembali di pos
                                SPPG</strong
                            >
                            seusai izin dari luar, untuk mengonfirmasi bahwa
                            sudah kembali siaga di pos penjagaan.
                        </p>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="pt-2 shrink-0">
                    <button
                        type="button"
                        @click="showPetunjukModal = false"
                        class="w-full py-3 px-4 rounded-2xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-md transition-all cursor-pointer flex items-center justify-center gap-2"
                    >
                        <span>Saya Mengerti</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL 9: PERINGATAN SESI JAM AKTIF SUDAH DILAPORKAN -->
        <Teleport to="body">
            <div
                v-if="showSessionAlreadyReportedModal"
                role="dialog"
                aria-modal="true"
                aria-label="Informasi Sesi Sudah Dilaporkan"
                tabindex="-1"
                @keydown.esc="showSessionAlreadyReportedModal = false"
                class="fixed inset-0 z-[10000] flex items-center justify-center p-3.5 sm:p-4 bg-slate-950/75"
            >
                <div
                    class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4"
                >
                    <div class="flex items-start gap-3">
                        <div
                            class="h-11 w-11 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 border border-emerald-200"
                        >
                            <CheckCircle2 class="h-6 w-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-extrabold uppercase tracking-wider"
                            >
                                Sudah Terlaporkan
                            </span>
                            <h3 class="text-sm sm:text-base font-black text-slate-900 mt-1 leading-snug">
                                Sesi {{ currentActiveInterval }} Sudah Dilaporkan
                            </h3>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                Laporan pengecekan per jam untuk sesi
                                <strong class="text-slate-900">{{ currentActiveInterval }}</strong>
                                sudah tercatat
                                <template v-if="modalSessionKlarifikasiCount > 0">
                                    ({{ modalSessionRegularCount }} laporan sesi &amp; {{ modalSessionKlarifikasiCount }} pemenuhan klarifikasi).
                                </template>
                                <template v-else>
                                    ({{ modalSessionHourlyReports.length }} laporan).
                                </template>
                            </p>
                        </div>
                    </div>

                    <div class="max-h-44 overflow-y-auto space-y-1.5 bg-slate-50 p-2.5 rounded-2xl border border-slate-200">
                        <div
                            v-for="(rep, rIdx) in modalSessionHourlyReports"
                            :key="rep.id || rIdx"
                            class="p-2.5 rounded-xl bg-white border flex items-start justify-between gap-2 text-xs"
                            :class="rep.is_klarifikasi ? 'border-orange-200 bg-orange-50/30' : 'border-slate-200/80'"
                        >
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold text-slate-900 truncate">
                                        #{{ rIdx + 1 }}. {{ rep.petugas_nama || "Petugas Keamanan" }}
                                    </span>
                                    <span
                                        v-if="rep.is_klarifikasi"
                                        class="px-1.5 py-0.5 rounded-md text-[9.5px] font-black bg-orange-100 text-orange-800 border border-orange-300 shrink-0"
                                    >
                                        Pemenuhan Klarifikasi
                                    </span>
                                    <span
                                        v-else
                                        class="px-1.5 py-0.5 rounded-md text-[9.5px] font-bold bg-sky-50 text-sky-700 border border-sky-200 shrink-0"
                                    >
                                        Laporan Sesi Ini
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5 flex-wrap text-[10.5px] text-slate-500">
                                    <span class="font-mono">
                                        Dikirim {{ formatWaktuWita(rep.waktu_cek) }}
                                    </span>
                                    <span
                                        v-if="rep.is_klarifikasi && rep.jam"
                                        class="font-semibold text-orange-700"
                                    >
                                        • Untuk Jam {{ rep.jam }}
                                    </span>
                                </div>
                            </div>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-md text-[10px] font-extrabold shrink-0 mt-0.5',
                                    rep.kondisi === 'Tidak Aman'
                                        ? 'bg-rose-100 text-rose-700'
                                        : 'bg-emerald-100 text-emerald-700',
                                ]"
                            >
                                {{ rep.kondisi || "Aman" }}
                            </span>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-500 text-center">
                        Apakah Anda ingin membuat laporan tambahan lagi untuk sesi ini, atau menunggu jam berikutnya ({{ nextActiveInterval }})?
                    </p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                        <button
                            type="button"
                            @click="handleChooseWaitNextHour"
                            class="w-full py-2.5 px-3.5 rounded-xl border border-slate-300 bg-slate-50 hover:bg-slate-100 text-slate-800 text-xs font-bold cursor-pointer flex items-center justify-center gap-1.5 transition-colors"
                        >
                            <Clock class="h-3.5 w-3.5 text-amber-600 shrink-0" />
                            <span>Tunggu Jam Berikutnya</span>
                        </button>
                        <button
                            type="button"
                            @click="handleChooseReportAgain"
                            class="w-full py-2.5 px-3.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold shadow-xs cursor-pointer flex items-center justify-center gap-1.5 transition-colors"
                        >
                            <Send class="h-3.5 w-3.5 shrink-0" />
                            <span>Buat Laporan Lagi</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Peringatan Wajib Isi Laporan Per Jam -->
        <Teleport to="body">
            <div
                v-if="showMandatoryHourlyWarningModal"
                role="dialog"
                aria-modal="true"
                aria-label="Peringatan Wajib Isi Laporan Per Jam"
                class="fixed inset-0 z-[10005] flex items-center justify-center p-3.5 sm:p-4 bg-slate-950/80"
            >
                <div
                    class="bg-white rounded-2xl border-2 border-amber-400 max-w-md w-full p-5 sm:p-6 shadow-lg space-y-4"
                >
                    <div class="flex items-start gap-3">
                        <div
                            class="h-12 w-12 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 border border-amber-300"
                        >
                            <AlertTriangle class="h-6 w-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-md bg-rose-100 text-rose-800 border border-rose-200 text-[10px] font-black uppercase tracking-wider"
                            >
                                Wajib Diisi
                            </span>
                            <h3 class="text-sm sm:text-base font-black text-slate-900 mt-1 leading-snug">
                                Wajib Isi Laporan Per Jam ({{ currentActiveInterval }})
                            </h3>
                        </div>
                    </div>

                    <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-950 space-y-1.5 leading-relaxed">
                        <p>
                            Pada sesi aktif <strong>{{ currentActiveInterval }}</strong>, saat ini baru tercatat laporan
                            <strong>Serah Terima ({{ mandatoryContextJenis || "Masuk Jaga / Lepas Jaga" }})</strong> dan
                            <strong>belum ada Laporan Pengecekan Per Jam</strong>.
                        </p>
                        <p class="font-bold text-rose-700">
                            Laporan Masuk Jaga / Lepas Jaga tidak menggantikan pengecekan rutin; Anda wajib mengisi Laporan Pengecekan Per Jam juga untuk sesi ini.
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="handleProceedMandatoryHourlyReport"
                        class="w-full py-3 px-4 rounded-2xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-black shadow-md transition-colors cursor-pointer flex items-center justify-center gap-2"
                    >
                        <ShieldCheck class="h-4 w-4 shrink-0" />
                        <span>Isi Laporan Per Jam Sekarang</span>
                    </button>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Keluar / Refresh Form -->
        <Teleport to="body">
            <div
                v-if="showConfirmLeaveFormModal"
                role="dialog"
                aria-modal="true"
                aria-label="Konfirmasi Keluar Form"
                tabindex="-1"
                @keydown.esc="resumeEditingForm"
                class="fixed inset-0 z-[10010] flex items-center justify-center p-4 bg-slate-900/75"
                @click.self="resumeEditingForm"
            >
                <div
                    class="w-full max-w-md bg-white rounded-2xl shadow-lg border border-rose-200 p-6"
                >
                    <div class="flex items-start gap-3 mb-4">
                        <div
                            class="h-11 w-11 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0"
                        >
                            <AlertTriangle class="h-6 w-6" />
                        </div>
                        <div class="flex-1">
                            <h3 class="text-base font-black text-slate-900 leading-tight">
                                {{
                                    confirmLeaveIntent === "reload"
                                        ? "Muat Ulang Halaman Laporan?"
                                        : confirmLeaveIntent === "visit"
                                          ? "Tinggalkan Halaman Laporan?"
                                          : "Batalkan Pengisian Laporan?"
                                }}
                            </h3>
                            <p class="text-[11px] font-bold text-rose-700 mt-0.5">
                                {{ activeModeLabel }}
                            </p>
                        </div>
                    </div>

                    <div
                        class="rounded-2xl bg-rose-50 border border-rose-200/80 p-3.5 text-xs text-slate-700 leading-relaxed mb-5"
                    >
                        {{
                            confirmLeaveIntent === "reload"
                                ? "Anda sedang mengisi formulir laporan yang belum dikirim. Jika halaman di-refresh sekarang, semua isian dan foto yang sudah dimasukkan akan terhapus."
                                : confirmLeaveIntent === "visit"
                                  ? "Anda sedang mengisi formulir laporan yang belum dikirim. Jika berpindah halaman sekarang, semua isian dan foto yang sudah dimasukkan akan terhapus."
                                  : "Anda sedang mengisi formulir laporan yang belum dikirim. Jika kembali ke menu pilihan sekarang, semua isian dan foto yang sudah dimasukkan akan terhapus."
                        }}
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row gap-2.5">
                        <button
                            type="button"
                            @click="confirmLeaveToMenu"
                            class="w-full sm:w-1/2 py-3 px-4 rounded-2xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-black shadow-md transition-colors cursor-pointer"
                        >
                            {{
                                confirmLeaveIntent === "reload"
                                    ? "Ya, Muat Ulang"
                                    : confirmLeaveIntent === "visit"
                                      ? "Ya, Tinggalkan"
                                      : "Ya, Kembali ke Menu"
                            }}
                        </button>
                        <button
                            type="button"
                            @click="resumeEditingForm"
                            class="w-full sm:w-1/2 py-3 px-4 rounded-2xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black shadow-md transition-colors cursor-pointer"
                        >
                            Lanjut Mengisi
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
