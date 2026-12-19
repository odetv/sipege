<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import { Deferred, Head, router } from "@inertiajs/vue3";
import { useMediaSkeletonTracker } from "@/Services/mediaSkeletonState";
import {
    ShieldCheck,
    ShieldAlert,
    Shield,
    Clock,
    Calendar,
    Users,
    MapPin,
    Navigation,
    RefreshCw,
    Maximize,
    Minimize,
    ExternalLink,
    AlertTriangle,
    Check,
    LogOut,
    LogIn,
    FileText,
    Smartphone,
    Sun,
    Flame,
    Cloud,
    Wind,
    Snowflake,
    CloudRain,
    CloudLightning,
    PhoneCall,
    Radio,
    ArrowLeftRight,
    ChevronDown,
    ChevronUp,
    ChevronLeft,
    ChevronRight,
    History,
    ListChecks,
    Sparkles,
    Truck,
    Camera,
    X,
} from "lucide-vue-next";
import MiniGoogleMap from "./Partials/MiniGoogleMap.vue";
import KeamananChecklistModal from "./Partials/KeamananChecklistModal.vue";

const {
    markMediaLoaded,
    markMediaError,
    syncCachedMediaEl,
    isMediaPending,
} = useMediaSkeletonTracker();

const props = defineProps({
    unitSppg: {
        type: Object,
        default: null,
    },
    token: {
        type: String,
        required: true,
    },
    todayDate: {
        type: String,
        default: () => new Date().toISOString().split("T")[0],
    },
    maxDate: {
        type: String,
        default: () => new Date().toISOString().split("T")[0],
    },
    isHistoricalDate: {
        type: Boolean,
        default: false,
    },
    hariPertama: {
        type: String,
        default: "",
    },
    hariKedua: {
        type: String,
        default: "",
    },
    labelRentangOperasional: {
        type: String,
        default: "",
    },
    serverTimeWita: {
        type: String,
        default: "00:00:00",
    },
    currentActiveSession: {
        type: String,
        default: "",
    },
    sesiList: {
        type: Array,
        default: () => [],
    },
    petugasMonitoringList: {
        type: Array,
        default: () => [],
    },
    summary: {
        type: Object,
        default: () => ({
            total_terlapor: 0,
            total_insiden: 0,
            count_sedang_keluar: 0,
            status_keseluruhan: "Aman",
            current_active_session: "",
            active_session_report_count: 0,
        }),
    },
});

function formatJamLabel(val) {
    const n = Number(val ?? 0);
    if (!Number.isFinite(n)) return "0";
    return Number.isInteger(n) ? String(n) : n.toFixed(1).replace(".", ",");
}

// Sesi Aktif Saat Ini (kosong jika sedang melihat tanggal sebelumnya / arsip)
const activeSession = computed(() => {
    if (props.isHistoricalDate) return "";
    return (
        props.currentActiveSession ||
        props.summary?.current_active_session ||
        ""
    );
});

function isSesiActive(sesi) {
    if (props.isHistoricalDate || !sesi) return false;
    return Boolean(sesi.is_active || (activeSession.value && sesi.jam === activeSession.value));
}

// State Expand/Collapse Sesi (Default Tertutup Semua / Collapsed)
const expandedSessions = ref({});

function toggleSession(jam) {
    expandedSessions.value[jam] = !expandedSessions.value[jam];
}

function expandAll() {
    props.sesiList.forEach((s) => {
        expandedSessions.value[s.jam] = true;
    });
}

function collapseAll() {
    expandedSessions.value = {};
}

function expandActive() {
    if (activeSession.value) {
        expandedSessions.value[activeSession.value] = true;
    }
}

function getSessionPhotos(sesi) {
    return (sesi?.reports || []).filter((r) => Boolean(r?.foto_url));
}

// Hitung Jarak Geodesik (Haversine) dari Titik Koordinat ke SPPG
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

// Realtime Clock Running
const liveTime = ref(props.serverTimeWita);
const liveDate = ref("");
let clockTimer = null;
let autoRefreshTimer = null;
const isRefreshing = ref(false);
const refreshCountdown = ref(15);
let countdownTimer = null;

function updateClock() {
    try {
        const now = new Date();
        liveTime.value = now
            .toLocaleTimeString("id-ID", {
                timeZone: "Asia/Makassar",
                hour12: false,
                hour: "2-digit",
                minute: "2-digit",
                second: "2-digit",
            })
            .replace(/\./g, ":");
        liveDate.value = now.toLocaleDateString("id-ID", {
            timeZone: "Asia/Makassar",
            weekday: "long",
            year: "numeric",
            month: "long",
            day: "numeric",
        });
    } catch {
        // fallback
    }
}

function refreshData() {
    isRefreshing.value = true;
    router.reload({
        only: [
            "petugasMonitoringList",
            "summary",
            "serverTimeWita",
            "sesiList",
            "currentActiveSession",
        ],
        preserveScroll: true,
        onFinish: () => {
            isRefreshing.value = false;
            refreshCountdown.value = 15;
        },
    });
}

function selectTanggalCycle(newDateStr) {
    if (!newDateStr) return;
    const clamped = props.maxDate && newDateStr > props.maxDate ? props.maxDate : newDateStr;
    if (props.maxDate && clamped === props.maxDate) {
        goToTodayCycle();
        return;
    }
    router.get(
        route("keamanan.public-monitoring", { token: props.token }),
        { tanggal: clamped },
        { preserveScroll: false },
    );
}

function shiftTanggalCycle(deltaDays) {
    const baseStr = props.hariPertama || props.todayDate;
    if (!baseStr) return;
    try {
        const [y, m, d] = baseStr.split("-").map(Number);
        const dt = new Date(Date.UTC(y, m - 1, d + deltaDays));
        const nextStr = dt.toISOString().slice(0, 10);
        if (props.maxDate && nextStr > props.maxDate) return;
        selectTanggalCycle(nextStr);
    } catch {
        // ignore invalid date
    }
}

function goToTodayCycle() {
    router.get(
        route("keamanan.public-monitoring", { token: props.token }),
        {},
        { preserveScroll: false },
    );
}

// Fullscreen Toggle (Cocok untuk Smart TV / Layar Monitor Pos)
const isFullscreen = ref(false);
function toggleFullscreen() {
    if (!document.fullscreenElement) {
        document.documentElement
            .requestFullscreen()
            .then(() => {
                isFullscreen.value = true;
            })
            .catch(() => {});
    } else {
        if (document.exitFullscreen) {
            document
                .exitFullscreen()
                .then(() => {
                    isFullscreen.value = false;
                })
                .catch(() => {});
        }
    }
}

// Modal Checklist Detail
const showChecklistModal = ref(false);
const activeChecklistDetail = ref(null);
const activeFotoLightbox = ref({
    show: false,
    url: "",
    title: "",
});

function openFotoLightbox(url, title = "Dokumentasi Foto Langsung") {
    if (!url) return;
    activeFotoLightbox.value = { show: true, url, title };
}
function openChecklist(detail) {
    activeChecklistDetail.value = detail;
    showChecklistModal.value = true;
}

// Cuaca Helpers
function getCuacaBadge(cuaca) {
    switch (cuaca) {
        case "Cerah":
            return {
                label: "Cerah",
                icon: Sun,
                color: "text-amber-700 bg-amber-50 border-amber-200",
            };
        case "Panas":
            return {
                label: "Panas",
                icon: Flame,
                color: "text-orange-700 bg-orange-50 border-orange-200",
            };
        case "Berawan":
            return {
                label: "Berawan",
                icon: Cloud,
                color: "text-slate-700 bg-slate-100 border-slate-200",
            };
        case "Berangin":
            return {
                label: "Berangin",
                icon: Wind,
                color: "text-teal-700 bg-teal-50 border-teal-200",
            };
        case "Mendung":
            return {
                label: "Mendung",
                icon: Cloud,
                color: "text-slate-700 bg-slate-100 border-slate-300",
            };
        case "Dingin":
            return {
                label: "Dingin",
                icon: Snowflake,
                color: "text-sky-700 bg-sky-50 border-sky-200",
            };
        case "Hujan":
            return {
                label: "Hujan",
                icon: CloudRain,
                color: "text-blue-700 bg-blue-50 border-blue-200",
            };
        case "Badai":
            return {
                label: "Badai",
                icon: CloudLightning,
                color: "text-purple-700 bg-purple-50 border-purple-200",
            };
        default:
            return {
                label: cuaca || "Cerah",
                icon: Sun,
                color: "text-amber-700 bg-amber-50 border-amber-200",
            };
    }
}

// Insights Pengecekan
function extractChecklistSummary(dp) {
    if (!dp) return null;
    const unsafeAreas = (dp.lingkungan_kerja || [])
        .filter((a) => a.status === "Tidak Aman")
        .map((a) => a.label);

    const highlights = [];
    const routineActivities = [];
    (dp.pengecekan_umum || []).forEach((u) => {
        const isRoutine =
            u.key === "kunjungan_tamu" ||
            u.key === "kedatangan_supplier" ||
            (u.label &&
                (u.label.toLowerCase().includes("tamu") ||
                    u.label.toLowerCase().includes("supplier")));

        if (u.status === "Ada") {
            if (isRoutine) {
                // Kedatangan Supplier & Tamu adalah aktivitas rutin (BUKAN kendala)
                routineActivities.push({
                    key: u.key,
                    label: u.label,
                    status: u.status,
                    uraian: u.uraian,
                });
            } else {
                highlights.push({
                    key: u.key,
                    label: u.label,
                    status: u.status,
                    uraian: u.uraian,
                });
            }
        } else if (u.status === "Tidak Aman") {
            highlights.push({
                key: u.key,
                label: u.label,
                status: u.status,
                uraian: u.uraian,
            });
        }
    });

    return {
        allAreasSafe: unsafeAreas.length === 0 && highlights.length === 0,
        unsafeAreas,
        highlights,
        routineActivities,
        catatanTambahan: dp.catatan_tambahan || "",
    };
}

const formattedToday = computed(() => {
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

function formatIndoDate(dateStr) {
    if (!dateStr) return formattedToday.value;
    try {
        const d = new Date(
            dateStr.includes("T") ? dateStr : dateStr + "T00:00:00",
        );
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString("id-ID", {
            weekday: "long",
            year: "numeric",
            month: "long",
            day: "numeric",
        });
    } catch {
        return dateStr;
    }
}

const formattedHariPertama = computed(() => {
    return formatIndoDate(props.hariPertama || props.todayDate);
});

const formattedHariKedua = computed(() => {
    if (!props.hariKedua) return "";
    return formatIndoDate(props.hariKedua);
});

const activeSessionItem = computed(() => {
    return (
        props.sesiList.find(
            (s) => s.is_active || s.jam === activeSession.value,
        ) || null
    );
});

function formatWaktuWita(val) {
    if (!val) return "-";
    const clean = String(val).replace(/\s*WITA/gi, "").trim();
    return clean ? `${clean} WITA` : "-";
}

function formatRelativeTime(str) {
    if (!str) return "Baru saja";
    return String(str)
        .replace(/hours?\s+ago/gi, "jam yang lalu")
        .replace(/minutes?\s+ago/gi, "menit yang lalu")
        .replace(/seconds?\s+ago/gi, "detik yang lalu")
        .replace(/days?\s+ago/gi, "hari yang lalu")
        .replace(/weeks?\s+ago/gi, "minggu yang lalu")
        .replace(/months?\s+ago/gi, "bulan yang lalu")
        .replace(/years?\s+ago/gi, "tahun yang lalu")
        .replace(/an?\s+hour\s+ago/gi, "1 jam yang lalu")
        .replace(/an?\s+minute\s+ago/gi, "1 menit yang lalu")
        .replace(/a\s+moment\s+ago/gi, "baru saja")
        .replace(/just now/gi, "baru saja");
}

onMounted(() => {
    updateClock();
    clockTimer = setInterval(updateClock, 1000);

    // Auto-refresh setiap 15 detik hanya saat melihat siklus Live hari ini
    if (!props.isHistoricalDate) {
        autoRefreshTimer = setInterval(refreshData, 15000);

        countdownTimer = setInterval(() => {
            if (refreshCountdown.value > 1) {
                refreshCountdown.value--;
            } else {
                refreshCountdown.value = 15;
            }
        }, 1000);
    }
});

onBeforeUnmount(() => {
    if (clockTimer) clearInterval(clockTimer);
    if (autoRefreshTimer) clearInterval(autoRefreshTimer);
    if (countdownTimer) clearInterval(countdownTimer);
});
</script>

<template>
    <div
        class="min-h-screen overflow-x-hidden bg-slate-100/70 text-slate-800 font-sans pb-16 antialiased selection:bg-emerald-100 selection:text-emerald-900"
    >
        <Head
            :title="
                'Monitoring Petugas Keamanan - ' +
                (unitSppg?.nama || 'SPPG')
            "
        />

        <!-- COMMAND CENTER HEADER (Tema Biru Langit Elegan Berkontras Tinggi Seperti Lapor Keamanan) -->
        <header
            class="bg-gradient-to-r from-sky-900 via-sky-800 to-blue-900 text-white shadow-md border-b-4 border-sky-500 sticky top-0 z-30"
        >
            <div class="w-full px-3 sm:px-6 lg:px-8 py-3 sm:py-4">
                <div
                    class="flex flex-col md:flex-row md:items-center justify-between gap-2.5 sm:gap-3"
                >
                    <!-- Title & SPPG -->
                    <div class="flex items-center gap-2.5 sm:gap-3.5 min-w-0">
                        <div
                            class="relative h-9 w-9 sm:h-12 sm:w-12 rounded-xl sm:rounded-2xl bg-white/15 border border-white/25 text-white flex items-center justify-center shrink-0 shadow-xs overflow-hidden"
                            title="Live Streaming Monitoring Aktif"
                        >
                            <!-- Animated Streaming Radar / Pulse Ripple Effect -->
                            <span
                                class="absolute inset-0 rounded-xl sm:rounded-2xl bg-emerald-400/20 animate-ping opacity-60"
                            ></span>
                            <span
                                class="absolute inset-1 rounded-lg sm:rounded-xl bg-emerald-400/10 animate-pulse"
                            ></span>

                            <!-- Streaming Broadcast Icon -->
                            <Radio
                                class="h-4.5 w-4.5 sm:h-6 sm:w-6 text-emerald-300 relative z-10 animate-pulse shrink-0 drop-shadow-[0_0_8px_rgba(52,211,153,0.7)]"
                            />
                        </div>
                        <div class="min-w-0 flex-1">
                            <h1
                                class="text-sm sm:text-base md:text-lg font-black tracking-tight leading-snug text-white"
                            >
                                Monitoring Petugas Keamanan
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

                    <!-- Live Clock & Control Actions (Glassmorphism Elegan pada Background Biru) -->
                    <div
                        class="w-full md:w-auto flex items-stretch gap-1.5 sm:gap-2.5 pt-2.5 md:pt-0 border-t border-white/15 md:border-none"
                    >
                        <!-- Digital Clock & Hari / Tanggal (Simetris & Rapi, tanggal tidak terpotong di HP) -->
                        <div
                            class="flex-1 md:flex-initial min-h-[44px] px-2.5 sm:px-3.5 py-1.5 rounded-xl bg-white/15 backdrop-blur-md border border-white/20 shadow-xs flex items-center gap-2 sm:gap-2.5 transition-colors min-w-0"
                        >
                            <div
                                class="h-7 w-7 sm:h-8 sm:w-8 rounded-lg bg-emerald-500/20 border border-emerald-400/30 flex items-center justify-center shrink-0"
                            >
                                <Clock
                                    class="h-3.5 w-3.5 sm:h-4 sm:w-4 text-emerald-300"
                                />
                            </div>
                            <div
                                class="flex flex-col justify-center leading-none min-w-0 flex-1"
                            >
                                <div class="flex items-center gap-1 sm:gap-1.5">
                                    <span
                                        class="text-xs sm:text-sm font-black font-mono tracking-wider text-white whitespace-nowrap"
                                    >
                                        {{ liveTime }}
                                    </span>
                                    <span
                                        class="text-[8.5px] sm:text-[9px] font-mono font-black text-emerald-300 bg-emerald-500/20 border border-emerald-400/30 px-1 sm:px-1.5 py-0.5 rounded uppercase leading-none shrink-0"
                                    >
                                        WITA
                                    </span>
                                </div>
                                <span
                                    class="text-[9.5px] sm:text-[10px] font-medium text-sky-200 leading-tight mt-0.5 whitespace-normal sm:whitespace-nowrap"
                                >
                                    {{ liveDate || formattedToday }}
                                </span>
                            </div>
                        </div>

                        <!-- Tombol Segarkan / Sinkron -->
                        <button
                            type="button"
                            @click="refreshData"
                            :disabled="isRefreshing"
                            class="min-h-[44px] px-2.5 sm:px-3.5 rounded-xl text-xs font-bold bg-white/15 hover:bg-white/25 active:bg-white/30 text-white border border-white/20 shadow-xs transition-all cursor-pointer flex items-center justify-center gap-1.5 shrink-0"
                            title="Segarkan data monitoring sekarang"
                        >
                            <RefreshCw
                                class="h-3.5 w-3.5 text-sky-300 shrink-0"
                                :class="isRefreshing ? 'animate-spin' : ''"
                            />
                            <span
                                class="text-[11px] sm:text-xs font-bold leading-none whitespace-nowrap text-white"
                                >{{
                                    isRefreshing
                                        ? "Sinkron..."
                                        : isHistoricalDate
                                          ? "Segarkan"
                                          : `Sync (${refreshCountdown}s)`
                                }}</span
                            >
                        </button>

                        <!-- Fullscreen Toggle -->
                        <button
                            type="button"
                            @click="toggleFullscreen"
                            class="min-h-[44px] w-10 sm:w-11 rounded-xl bg-white/15 hover:bg-white/25 active:bg-white/30 text-white border border-white/20 shadow-xs transition-all cursor-pointer flex items-center justify-center shrink-0"
                            title="Layar Penuh (Cocok untuk Smart TV / Display Monitor Pos)"
                        >
                            <Minimize
                                v-if="isFullscreen"
                                class="h-4 w-4 text-sky-300"
                            />
                            <Maximize v-else class="h-4 w-4 text-white" />
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <!-- CONTAINER BODY (Full Width Monitor View) -->
        <Deferred :data="['sesiList', 'petugasMonitoringList', 'summary']">
            <template #fallback>
                <main class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6 space-y-4 sm:space-y-6 animate-pulse">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2.5 sm:gap-4">
                        <div v-for="i in 3" :key="i" class="bg-white rounded-2xl border border-slate-200 p-4 space-y-2">
                            <div class="h-3 w-32 rounded bg-slate-200/80"></div>
                            <div class="h-7 w-28 rounded bg-slate-200/90"></div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div v-for="i in 2" :key="i" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                            <div class="flex items-center gap-3">
                                <div class="w-12 h-12 rounded-xl bg-slate-200"></div>
                                <div class="space-y-1.5 flex-1">
                                    <div class="h-4 w-44 rounded bg-slate-200"></div>
                                    <div class="h-3 w-32 rounded bg-slate-100"></div>
                                </div>
                            </div>
                            <div class="h-44 rounded-xl bg-slate-100"></div>
                        </div>
                    </div>
                    <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-2.5">
                        <div v-for="r in 6" :key="r" class="h-14 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                    </div>
                </main>
            </template>

        <main
            class="w-full px-3 sm:px-6 lg:px-8 py-3.5 sm:py-6 space-y-4 sm:space-y-6"
        >
            <!-- BAR NAVIGASI TANGGAL SIKLUS (LIHAT HARI INI ATAU TANGGAL YANG SUDAH LEWAT) -->
            <div
                class="bg-white rounded-2xl border p-3 sm:p-4 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3"
                :class="isHistoricalDate ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200'"
            >
                <div class="flex items-center gap-2.5 min-w-0">
                    <div
                        class="h-9 w-9 rounded-xl flex items-center justify-center shrink-0 border"
                        :class="
                            isHistoricalDate
                                ? 'bg-amber-100 text-amber-800 border-amber-300'
                                : 'bg-sky-50 text-sky-700 border-sky-200'
                        "
                    >
                        <History v-if="isHistoricalDate" class="h-4.5 w-4.5" />
                        <Calendar v-else class="h-4.5 w-4.5" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-xs sm:text-sm font-black text-slate-900">
                                {{ isHistoricalDate ? "Arsip Tanggal Lampau" : "Monitoring Siklus Hari Ini" }}
                            </span>
                            <span
                                v-if="isHistoricalDate"
                                class="px-2 py-0.5 rounded-full text-[9.5px] font-black uppercase tracking-wider bg-amber-100 text-amber-900 border border-amber-300"
                            >
                                Riwayat
                            </span>
                            <span
                                v-else
                                class="px-2 py-0.5 rounded-full text-[9.5px] font-black uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-200"
                            >
                                Live
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-600 leading-snug">
                            {{ formattedHariPertama }} s/d {{ formattedHariKedua || formattedHariPertama }} (06.00 - 06.00 WITA)
                        </p>
                    </div>
                </div>

                <div class="w-full sm:w-auto flex items-center gap-1.5 flex-wrap sm:flex-nowrap shrink-0">
                    <button
                        type="button"
                        @click="shiftTanggalCycle(-1)"
                        class="h-9 px-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold flex items-center gap-1 cursor-pointer transition-colors shrink-0"
                        title="Lihat 1 hari sebelumnya"
                    >
                        <ChevronLeft class="h-4 w-4 shrink-0" />
                        <span class="hidden sm:inline">Kemarin</span>
                    </button>

                    <input
                        type="date"
                        :value="hariPertama || todayDate"
                        :max="maxDate"
                        @change="selectTanggalCycle($event.target.value)"
                        aria-label="Pilih tanggal monitoring keamanan"
                        class="h-9 flex-1 sm:flex-initial min-w-0 px-2.5 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-800 focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500 cursor-pointer"
                    />

                    <button
                        type="button"
                        @click="shiftTanggalCycle(1)"
                        :disabled="!isHistoricalDate"
                        class="h-9 px-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold flex items-center gap-1 cursor-pointer transition-colors disabled:opacity-40 disabled:cursor-not-allowed shrink-0"
                        title="Lihat 1 hari berikutnya"
                    >
                        <span class="hidden sm:inline">Besoknya</span>
                        <ChevronRight class="h-4 w-4 shrink-0" />
                    </button>

                    <button
                        v-if="isHistoricalDate"
                        type="button"
                        @click="goToTodayCycle"
                        class="h-9 w-full sm:w-auto justify-center px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black shadow-2xs cursor-pointer flex items-center gap-1 whitespace-nowrap"
                    >
                        <span>Hari Ini (Live)</span>
                    </button>
                </div>
            </div>

            <!-- TOP 3 STATUS KPI BAR (KONDISI, 24 JAM PATROLI, & SESI AKTIF SAAT INI) -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-2.5 sm:gap-4">
                <!-- 1. Status Kondisi SPPG -->
                <div
                    class="bg-white rounded-2xl border p-3.5 sm:p-4 shadow-xs transition-colors flex flex-col justify-between"
                    :class="
                        summary.status_keseluruhan === 'Tidak Aman'
                            ? 'border-rose-300 bg-rose-50/40'
                            : 'border-slate-200 hover:border-emerald-300'
                    "
                >
                    <div
                        class="flex items-center justify-between text-xs text-slate-500 mb-1"
                    >
                        <span
                            class="font-bold uppercase tracking-wider text-[10px]"
                            >Kondisi Lingkungan SPPG</span
                        >
                        <ShieldAlert
                            v-if="summary.status_keseluruhan === 'Tidak Aman'"
                            class="h-4 w-4 text-rose-600"
                        />
                        <ShieldCheck v-else class="h-4 w-4 text-emerald-600" />
                    </div>
                    <div
                        class="flex-1 flex flex-col items-center justify-center text-center py-2 sm:py-2.5"
                    >
                        <div
                            class="text-2xl sm:text-3xl font-black tracking-tight flex items-center justify-center gap-1.5"
                            :class="
                                summary.status_keseluruhan === 'Tidak Aman'
                                    ? 'text-rose-600'
                                    : 'text-emerald-700'
                            "
                        >
                            <span
                                v-if="
                                    summary.status_keseluruhan !== 'Tidak Aman'
                                "
                                class="text-emerald-600 text-3xl sm:text-4xl leading-none font-black"
                                >✓</span
                            >
                            <span v-else class="text-rose-600 leading-none"
                                >⚠️</span
                            >
                            <span>{{
                                summary.status_keseluruhan === "Tidak Aman"
                                    ? `${summary.total_insiden} Kendala`
                                    : "Aman"
                            }}</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Patroli Siklus 24 Jam Terlapor (06.00 - 06.00 WITA) -->
                <div
                    class="bg-white rounded-2xl border border-slate-200 hover:border-blue-300 p-3.5 sm:p-4 shadow-xs transition-colors flex flex-col justify-between"
                >
                    <div>
                        <div
                            class="flex items-center justify-between text-xs text-slate-500 mb-1"
                        >
                            <span
                                class="font-bold uppercase tracking-wider text-[10px] text-slate-700 flex items-center gap-1.5"
                            >
                                <Clock class="h-3.5 w-3.5 text-blue-600" />
                                <span>Pengecekan Terisi (06.00 - 06.00 WITA)</span>
                            </span>
                            <span
                                class="text-[9.5px] font-bold px-1.5 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200"
                            >
                                24 Jam
                            </span>
                        </div>

                        <!-- 2 Waktu Tanggal Pelaporan Sesuai Laporan Pengecekan Tiap Jam -->
                        <div class="flex items-center gap-1.5 flex-wrap text-[10px] sm:text-[10.5px] text-slate-500 font-medium mt-1 mb-2">
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200">
                                <Calendar class="h-3 w-3 text-slate-500" />
                                <span>{{ formattedHariPertama }}</span>
                            </span>
                            <span class="text-slate-400 font-bold text-xs">s/d</span>
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 font-semibold">
                                <span>{{ formattedHariKedua || formattedHariPertama }}</span>
                            </span>
                        </div>
                    </div>

                    <div>
                        <div class="text-base sm:text-xl font-black text-slate-900">
                            {{
                                summary.total_interval_terisi ??
                                summary.total_terlapor
                            }}
                            <span class="text-xs text-slate-500 font-normal"
                                >/ 24 Sesi Jam</span
                            >
                            <span
                                v-if="
                                    summary.total_terlapor >
                                    (summary.total_interval_terisi ??
                                        summary.total_terlapor)
                                "
                                class="text-[11px] font-bold text-blue-600 block mt-0.5"
                            >
                                ({{ summary.total_terlapor }} Total Laporan Masuk)
                            </span>
                        </div>
                        <div
                            class="w-full bg-slate-100 rounded-full h-1.5 mt-2 overflow-hidden"
                        >
                            <div
                                class="bg-blue-600 h-1.5 rounded-full transition-all duration-500"
                                :style="{
                                    width:
                                        Math.min(
                                            100,
                                            Math.round(
                                                ((summary.total_interval_terisi ??
                                                    summary.total_terlapor) /
                                                    24) *
                                                    100,
                                            ),
                                        ) + '%',
                                }"
                            ></div>
                        </div>

                        <!-- Rincian Jam Terisi, Belum Berjalan, Terlewat & Target Per Petugas -->
                        <div class="mt-2.5 flex flex-wrap items-center gap-1.5 text-[10px] font-bold">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200">
                                <span>Belum: {{ formatJamLabel(summary.total_interval_sisa_belum ?? 0) }} Jam</span>
                            </span>
                            <span
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border"
                                :class="
                                    (summary.total_interval_terlewat ?? 0) > 0
                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                        : 'bg-slate-50 text-slate-500 border-slate-200'
                                "
                            >
                                <span>Terlewat: {{ formatJamLabel(summary.total_interval_terlewat ?? 0) }} Jam</span>
                            </span>
                            <span
                                v-if="(summary.total_interval_diklarifikasi ?? 0) > 0"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-orange-50 text-orange-800 border border-orange-200"
                            >
                                <span>{{ summary.total_interval_diklarifikasi }} Diklarifikasi</span>
                            </span>
                            <span
                                v-if="summary.target_jam_per_petugas"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-50 text-blue-800 border border-blue-200"
                            >
                                <span>Target: {{ formatJamLabel(summary.target_jam_per_petugas) }} Jam/Org (24 ÷ {{ summary.jumlah_petugas_keamanan || 1 }})</span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- 3. Sesi Jam Aktif Saat Ini / Status Siklus Arsip -->
                <div
                    class="bg-white rounded-2xl border border-slate-200 hover:border-emerald-300 p-3.5 sm:p-4 shadow-xs transition-colors flex flex-col justify-between"
                >
                    <template v-if="isHistoricalDate">
                        <div>
                            <div
                                class="flex items-center justify-between text-xs text-slate-500 mb-1"
                            >
                                <span
                                    class="font-bold uppercase tracking-wider text-[10px] text-amber-800 flex items-center gap-1.5"
                                >
                                    <History class="h-3.5 w-3.5 text-amber-600" />
                                    <span>Status Siklus Arsip</span>
                                </span>
                                <span
                                    class="text-[9.5px] font-bold px-1.5 py-0.5 rounded-md bg-amber-100 text-amber-800 border border-amber-300"
                                >
                                    Selesai
                                </span>
                            </div>
                            <div
                                class="text-base sm:text-xl font-black text-slate-900 tracking-tight"
                            >
                                Siklus 24 Jam Telah Selesai
                            </div>
                            <div
                                class="text-[10px] sm:text-[10.5px] font-semibold text-slate-600 mt-1"
                            >
                                🗓️ {{ formattedHariPertama }}
                            </div>
                        </div>
                        <div class="mt-2 text-[10.5px] sm:text-[11px] font-bold text-slate-600">
                            Menampilkan riwayat laporan tanggal lampau (06.00 - 06.00 WITA).
                        </div>
                    </template>
                    <template v-else>
                        <div>
                            <div
                                class="flex items-center justify-between text-xs text-slate-500 mb-1"
                            >
                                <span
                                    class="font-bold uppercase tracking-wider text-[10px] text-emerald-800 flex items-center gap-1.5"
                                >
                                    <span class="relative flex h-2 w-2">
                                        <span
                                            class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"
                                        ></span>
                                        <span
                                            class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"
                                        ></span>
                                    </span>
                                    <span>Sesi Jam Aktif Saat Ini</span>
                                </span>
                                <span
                                    class="text-[9.5px] font-bold px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 border border-emerald-300"
                                >
                                    WITA
                                </span>
                            </div>
                            <div
                                class="text-base sm:text-xl font-black text-emerald-950 font-mono tracking-tight"
                            >
                                {{ activeSession || "Memuat Sesi..." }}
                            </div>
                            <div
                                v-if="activeSessionItem"
                                class="text-[10px] sm:text-[10.5px] font-semibold text-slate-600 flex items-center gap-1.5 mt-1"
                            >
                                <span
                                    v-if="activeSessionItem.is_next_day"
                                    class="px-1 py-0.2 rounded bg-indigo-100 text-indigo-700 text-[9px] font-black uppercase tracking-wider"
                                >
                                    Hari Berikutnya
                                </span>
                                <span>🗓️ {{ activeSessionItem.hari_tanggal }}</span>
                            </div>
                        </div>

                        <div
                            class="flex items-center justify-between gap-1 mt-2 text-[10.5px] sm:text-[11px]"
                        >
                            <span
                                v-if="
                                    (summary.active_session_report_count || 0) > 0
                                "
                                class="font-black text-emerald-700 flex items-center gap-1"
                            >
                                <Check class="h-3 w-3" />
                                <span
                                    >{{
                                        summary.active_session_report_count
                                    }}
                                    Laporan Masuk di Sesi Ini</span
                                >
                            </span>
                            <span v-else class="text-slate-500 font-medium">
                                Belum Ada Laporan di Sesi Ini
                            </span>
                        </div>
                    </template>
                </div>
            </div>

            <!-- SECTION PETUGAS KEAMANAN (MASING-MASING PETUGAS LAPORAN TERAKHIR) -->
            <div class="space-y-3">
                <div class="flex items-center justify-between flex-wrap gap-1">
                    <h2
                        class="text-xs sm:text-sm font-black text-slate-800 uppercase tracking-wider flex items-center gap-2"
                    >
                        <Shield class="h-4 w-4 text-emerald-600" />
                        <span>Data Terkini Petugas Keamanan</span>
                    </h2>
                    <span class="text-[10.5px] text-slate-500">
                        Otomatis tersinkron dari formulir pengecekan petugas
                    </span>
                </div>

                <!-- GRID KARTU MASING-MASING PETUGAS -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5 sm:gap-5">
                    <div
                        v-for="pet in petugasMonitoringList"
                        :key="pet.id"
                        class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200 shadow-xs hover:shadow-md transition-shadow overflow-hidden flex flex-col justify-between"
                    >
                        <!-- CARD HEADER: IDENTITAS & STATUS KEBERADAAN -->
                        <div
                            class="p-3.5 sm:p-5 bg-slate-50/70 border-b border-slate-100"
                        >
                            <div
                                class="flex flex-col sm:flex-row sm:items-start justify-between gap-2.5 sm:gap-3"
                            >
                                <div
                                    class="flex items-center gap-2.5 sm:gap-3 min-w-0"
                                >
                                    <div
                                        class="h-10 w-10 sm:h-12 sm:w-12 rounded-xl sm:rounded-2xl bg-blue-50 text-blue-600 border border-blue-200 flex items-center justify-center font-black text-sm sm:text-base shrink-0 shadow-2xs"
                                    >
                                        {{ pet.nama.charAt(0) }}
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <h3
                                            class="text-sm sm:text-base font-black text-slate-900 truncate"
                                        >
                                            {{ pet.nama }}
                                        </h3>
                                        <p
                                            class="text-[11px] sm:text-xs text-slate-500 truncate"
                                        >
                                            {{ pet.jabatan }}
                                            <span
                                                v-if="pet.no_telp"
                                                class="text-slate-400 ml-1"
                                                >• {{ pet.no_telp }}</span
                                            >
                                        </p>
                                    </div>
                                </div>

                                <!-- Badge Keberadaan Terkini Sesuai Input Formulir Petugas -->
                                <div class="w-full sm:w-auto flex items-center justify-between sm:block sm:text-right pt-2 sm:pt-0 border-t border-slate-200/60 sm:border-none shrink-0 gap-2">
                                    <!-- 1. Dinas Luar / Sedang Keluar -->
                                    <span
                                        v-if="
                                            pet.status_kode ===
                                                'sedang_keluar' ||
                                            pet.status_keberadaan ===
                                                'Sedang Keluar'
                                        "
                                        class="inline-flex items-center gap-1 sm:gap-1.5 px-2.5 sm:px-3 py-1 rounded-full text-[10px] sm:text-[10.5px] font-black bg-amber-50 text-amber-700 border border-amber-200 animate-pulse"
                                        :title="
                                            'Sedang dinas luar ke: ' +
                                            (pet.posisi_terkini ||
                                                pet.izin_aktif?.lokasi_tujuan ||
                                                '-')
                                        "
                                    >
                                        <LogOut class="h-3 w-3" />
                                        <span class="truncate max-w-[170px]"
                                            >Dinas Luar:
                                            {{
                                                pet.posisi_terkini ||
                                                pet.izin_aktif?.lokasi_tujuan ||
                                                "Keluar"
                                            }}</span
                                        >
                                    </span>

                                    <!-- 2. Lepas Jaga -->
                                    <span
                                        v-else-if="
                                            pet.status_kode === 'lepas_jaga'
                                        "
                                        class="inline-flex items-center gap-1 sm:gap-1.5 px-2.5 sm:px-3 py-1 rounded-full text-[10px] sm:text-[10.5px] font-bold bg-slate-100 text-slate-700 border border-slate-300"
                                        title="Petugas telah melakukan serah terima Lepas Jaga"
                                    >
                                        <ArrowLeftRight
                                            class="h-3 w-3 text-slate-500"
                                        />
                                        <span>Lepas Jaga</span>
                                    </span>

                                    <!-- 3. Belum Ada Laporan Hari Ini -->
                                    <span
                                        v-else-if="
                                            pet.status_kode ===
                                                'belum_ada_laporan' ||
                                            (!pet.posisi_terkini &&
                                                pet.total_laporan_hari_ini ===
                                                    0 &&
                                                !pet.serah_terima_terkini)
                                        "
                                        class="inline-flex items-center gap-1 sm:gap-1.5 px-2.5 sm:px-3 py-1 rounded-full text-[10px] sm:text-[10.5px] font-medium bg-slate-100 text-slate-500 border border-slate-200"
                                        title="Belum ada laporan formulir yang dikirim oleh petugas ini hari ini"
                                    >
                                        <Clock class="h-3 w-3 text-slate-400" />
                                        <span>Belum Ada Laporan</span>
                                    </span>

                                    <!-- 4. Ada Laporan / Sedang di Lokasi yang Diinput di Formulir -->
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 sm:gap-1.5 px-2.5 sm:px-3 py-1 rounded-full text-[10px] sm:text-[10.5px] font-black bg-emerald-50 text-emerald-700 border border-emerald-200"
                                        :title="
                                            'Posisi terakhir dari input formulir: ' +
                                            (pet.posisi_terkini ||
                                                pet.status_label ||
                                                'Pos Penjagaan')
                                        "
                                    >
                                        <Check class="h-3 w-3" />
                                        <span class="truncate max-w-[190px]">
                                            {{
                                                (
                                                    pet.posisi_terkini ||
                                                    pet.status_label ||
                                                    ""
                                                )
                                                    .toLowerCase()
                                                    .startsWith("di ")
                                                    ? pet.posisi_terkini ||
                                                      pet.status_label
                                                    : "Di " +
                                                      (pet.posisi_terkini ||
                                                          pet.status_label ||
                                                          "Pos Penjagaan")
                                            }}
                                        </span>
                                    </span>

                                    <span
                                        class="text-[9.5px] sm:text-[10px] text-slate-400 block sm:mt-1 font-mono"
                                    >
                                        {{ pet.total_laporan_hari_ini }} laporan
                                        hari ini
                                    </span>
                                </div>
                            </div>

                            <!-- Status Serah Terima Terkini (Masuk Jaga / Lepas Jaga) -->
                            <div
                                v-if="pet.serah_terima_terkini"
                                class="mt-2.5 p-2 sm:p-2.5 rounded-xl border text-xs flex items-center justify-between gap-2 flex-wrap transition-all"
                                :class="
                                    pet.serah_terima_terkini.jenis ===
                                    'Masuk Jaga'
                                        ? 'bg-emerald-50/80 border-emerald-300 text-emerald-950'
                                        : 'bg-slate-100 border-slate-300 text-slate-800'
                                "
                            >
                                <div
                                    class="flex items-center gap-1.5 min-w-0 flex-wrap"
                                >
                                    <span
                                        class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider shrink-0 flex items-center gap-1 shadow-2xs"
                                        :class="
                                            pet.serah_terima_terkini.jenis ===
                                            'Masuk Jaga'
                                                ? 'bg-emerald-600 text-white'
                                                : 'bg-slate-700 text-white'
                                        "
                                    >
                                        <ArrowLeftRight
                                            class="h-2.5 w-2.5 shrink-0"
                                        />
                                        <span>{{
                                            pet.serah_terima_terkini.jenis
                                        }}</span>
                                    </span>
                                    <span
                                        class="text-[11px] font-bold text-slate-800"
                                    >
                                        Pukul
                                        {{ formatWaktuWita(pet.serah_terima_terkini.waktu) }}
                                    </span>
                                    <span
                                        class="text-[10.5px] text-slate-500 font-medium truncate max-w-[150px]"
                                    >
                                        •
                                        {{
                                            pet.serah_terima_terkini.lokasi_nama
                                        }}
                                    </span>
                                </div>
                                <span
                                    v-if="pet.serah_terima_terkini.catatan"
                                    class="text-[10.5px] text-slate-600 italic truncate max-w-[200px]"
                                    :title="pet.serah_terima_terkini.catatan"
                                >
                                    💬 "{{ pet.serah_terima_terkini.catatan }}"
                                </span>
                            </div>

                            <!-- Alert Izin Keluar Sedang Berlangsung -->
                            <div
                                v-if="
                                    pet.izin_aktif &&
                                    pet.izin_aktif.status === 'Sedang Keluar'
                                "
                                class="mt-3 p-2.5 sm:p-3 rounded-xl sm:rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs space-y-1.5"
                            >
                                <div
                                    class="flex items-center justify-between font-bold text-amber-800 flex-wrap gap-1"
                                >
                                    <div class="flex items-center gap-1.5">
                                        <LogOut
                                            class="h-3.5 w-3.5 text-amber-600"
                                        />
                                        <span
                                            >Sedang Keluar ke:
                                            {{
                                                pet.izin_aktif.lokasi_tujuan
                                            }}</span
                                        >
                                    </div>
                                    <span
                                        class="text-[10px] font-mono bg-amber-100 text-amber-800 px-2 py-0.5 rounded font-bold"
                                    >
                                        Durasi:
                                        {{
                                            pet.izin_aktif
                                                .durasi_berjalan_text || "-"
                                        }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-amber-800/90 italic">
                                    "{{ pet.izin_aktif.keperluan }}" (Keluar
                                    pukul {{ formatWaktuWita(pet.izin_aktif.waktu_keluar) }})
                                </p>
                            </div>
                        </div>

                        <!-- CARD BODY: REKAP JAM KERJA, LAPORAN TERAKHIR & PETA GOOGLE -->
                        <div class="p-3.5 sm:p-5 flex flex-col gap-3 sm:gap-4 flex-1">
                            <!-- REKAP JAM KERJA PETUGAS PER SIKLUS 24 JAM -->
                            <div
                                v-if="pet.kerja_summary"
                                class="p-3 sm:p-3.5 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-2.5"
                            >
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <div class="flex items-center gap-1.5">
                                        <Clock class="h-3.5 w-3.5 text-blue-600 shrink-0" />
                                        <span class="text-[11px] font-black text-slate-800 uppercase tracking-wide">
                                            Jam Kerja Siklus Ini (24 ÷ {{ pet.kerja_summary.jumlah_petugas }} Petugas)
                                        </span>
                                    </div>
                                    <span
                                        class="text-xs font-black font-mono px-2 py-0.5 rounded-lg border"
                                        :class="
                                            pet.kerja_summary.jam_belum <= 0
                                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                : pet.kerja_summary.jam_terlewat > 0
                                                  ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                  : 'bg-blue-50 text-blue-700 border-blue-200'
                                        "
                                    >
                                        {{ formatJamLabel(pet.kerja_summary.jam_sudah) }} / {{ formatJamLabel(pet.kerja_summary.target_jam) }} Jam ({{ pet.kerja_summary.persen }}%)
                                    </span>
                                </div>

                                <div class="w-full bg-slate-200/80 rounded-full h-1.5 overflow-hidden">
                                    <div
                                        class="h-1.5 rounded-full transition-all duration-500"
                                        :class="
                                            pet.kerja_summary.jam_belum <= 0
                                                ? 'bg-emerald-500'
                                                : pet.kerja_summary.jam_terlewat > 0
                                                  ? 'bg-amber-500'
                                                  : 'bg-blue-600'
                                        "
                                        :style="{ width: Math.min(100, pet.kerja_summary.persen || 0) + '%' }"
                                    ></div>
                                </div>

                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                    <div class="rounded-xl bg-white border border-emerald-200/80 px-2.5 py-2 text-center">
                                        <span class="block text-[9.5px] font-bold uppercase tracking-wider text-slate-500">Sudah Kerja</span>
                                        <span class="block text-xs sm:text-sm font-black text-emerald-700 mt-0.5">
                                            {{ formatJamLabel(pet.kerja_summary.jam_sudah) }} Jam
                                        </span>
                                    </div>
                                    <div class="rounded-xl bg-white border border-blue-200/80 px-2.5 py-2 text-center">
                                        <span class="block text-[9.5px] font-bold uppercase tracking-wider text-slate-500">Harus Dipenuhi</span>
                                        <span class="block text-xs sm:text-sm font-black text-blue-700 mt-0.5">
                                            {{ formatJamLabel(pet.kerja_summary.target_jam) }} Jam
                                        </span>
                                    </div>
                                    <div
                                        class="rounded-xl bg-white border px-2.5 py-2 text-center"
                                        :class="
                                            pet.kerja_summary.jam_belum > 0
                                                ? 'border-amber-200'
                                                : 'border-slate-200'
                                        "
                                    >
                                        <span class="block text-[9.5px] font-bold uppercase tracking-wider text-slate-500">Lagi Belum</span>
                                        <span
                                            class="block text-xs sm:text-sm font-black mt-0.5"
                                            :class="
                                                pet.kerja_summary.jam_belum > 0
                                                    ? 'text-amber-700'
                                                    : 'text-emerald-700'
                                            "
                                        >
                                            {{ formatJamLabel(pet.kerja_summary.jam_belum) }} Jam
                                        </span>
                                    </div>
                                    <div
                                        class="rounded-xl bg-white border px-2.5 py-2 text-center"
                                        :class="
                                            pet.kerja_summary.jam_terlewat > 0
                                                ? 'border-rose-200 bg-rose-50/40'
                                                : 'border-slate-200'
                                        "
                                    >
                                        <span class="block text-[9.5px] font-bold uppercase tracking-wider text-slate-500">Terlewat</span>
                                        <span
                                            class="block text-xs sm:text-sm font-black mt-0.5"
                                            :class="
                                                pet.kerja_summary.jam_terlewat > 0
                                                    ? 'text-rose-700'
                                                    : 'text-slate-600'
                                            "
                                        >
                                            {{ formatJamLabel(pet.kerja_summary.jam_terlewat) }} Jam
                                        </span>
                                    </div>
                                </div>

                                <p
                                    v-if="pet.kerja_summary.jam_belum <= 0"
                                    class="text-[10.5px] font-bold text-emerald-700"
                                >
                                    ✓ Target jam kerja ({{ formatJamLabel(pet.kerja_summary.target_jam) }} jam) pada siklus ini sudah terpenuhi.
                                </p>
                                <p
                                    v-else-if="pet.kerja_summary.jam_terlewat > 0"
                                    class="text-[10.5px] font-semibold text-rose-700"
                                >
                                    ⚠ Tersisa {{ pet.kerja_summary.sisa_sesi_siklus }} sesi jam lagi di siklus ini, sehingga {{ formatJamLabel(pet.kerja_summary.jam_terlewat) }} jam target sudah terlewat<span v-if="(pet.kerja_summary.jam_diklarifikasi || 0) > 0" class="text-orange-700 font-bold"> ({{ pet.kerja_summary.jam_diklarifikasi }} jam sudah diklarifikasi)</span>.
                                </p>
                            </div>

                            <!-- JIKA PETUGAS SUDAH MEMILIKI LAPORAN -->
                            <template v-if="pet.laporan_terakhir">
                                <!-- Info Bar Laporan Terakhir -->
                                <div
                                    class="p-3.5 bg-slate-50/80 rounded-2xl border border-slate-200 space-y-2"
                                >
                                    <div
                                        class="flex items-center justify-between gap-2 flex-wrap"
                                    >
                                        <div
                                            class="flex items-center gap-2 flex-wrap"
                                        >
                                            <span
                                                class="text-xs font-black text-slate-800 font-mono bg-white px-2.5 py-1 rounded-lg border border-slate-200 shadow-2xs shrink-0"
                                            >
                                                {{ pet.laporan_terakhir.jam }}
                                            </span>
                                            <span
                                                class="text-[11px] text-slate-600 font-semibold"
                                            >
                                                {{
                                                    pet.laporan_terakhir
                                                        .hari_tanggal ||
                                                    formatIndoDate(
                                                        pet.laporan_terakhir
                                                            .tanggal,
                                                    )
                                                }}
                                                <span
                                                    class="text-slate-400 font-normal"
                                                    >Pukul</span
                                                >
                                                {{
                                                    formatWaktuWita(
                                                        pet.laporan_terakhir
                                                            .waktu_cek,
                                                    )
                                                }}
                                            </span>
                                        </div>

                                        <!-- Badge Cuaca & Kondisi -->
                                        <div class="flex items-center gap-1.5">
                                            <span
                                                v-if="
                                                    pet.laporan_terakhir
                                                        .data_pengecekan?.cuaca
                                                "
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10.5px] font-bold border"
                                                :class="
                                                    getCuacaBadge(
                                                        pet.laporan_terakhir
                                                            .data_pengecekan
                                                            .cuaca,
                                                    ).color
                                                "
                                            >
                                                <component
                                                    :is="
                                                        getCuacaBadge(
                                                            pet.laporan_terakhir
                                                                .data_pengecekan
                                                                .cuaca,
                                                        ).icon
                                                    "
                                                    class="h-3 w-3 shrink-0"
                                                />
                                                <span>{{
                                                    pet.laporan_terakhir
                                                        .data_pengecekan.cuaca
                                                }}</span>
                                            </span>

                                            <span
                                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-[10.5px] font-black border"
                                                :class="
                                                    pet.laporan_terakhir
                                                        .kondisi ===
                                                    'Tidak Aman'
                                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                        : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                "
                                            >
                                                <AlertTriangle
                                                    v-if="
                                                        pet.laporan_terakhir
                                                            .kondisi ===
                                                        'Tidak Aman'
                                                    "
                                                    class="h-3 w-3"
                                                />
                                                <Check v-else class="h-3 w-3" />
                                                <span>{{
                                                    pet.laporan_terakhir.kondisi
                                                }}</span>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Ringkasan Temuan Form -->
                                    <div
                                        v-if="
                                            pet.laporan_terakhir.data_pengecekan
                                        "
                                        class="text-xs space-y-1.5 pt-1.5 border-t border-slate-200"
                                    >
                                        <!-- 21 Area Status -->
                                        <div
                                            class="flex items-center justify-between flex-wrap gap-1.5 text-[11px]"
                                        >
                                            <span class="text-slate-500"
                                                >Pengecekan Semua Area:</span
                                            >
                                            <span
                                                v-if="
                                                    extractChecklistSummary(
                                                        pet.laporan_terakhir
                                                            .data_pengecekan,
                                                    )?.allAreasSafe
                                                "
                                                class="text-emerald-700 font-bold"
                                            >
                                                ✓ Seluruh Area Kerja Aman
                                            </span>
                                            <span
                                                v-else
                                                class="text-rose-700 font-bold"
                                            >
                                                ⚠️
                                                {{
                                                    extractChecklistSummary(
                                                        pet.laporan_terakhir
                                                            .data_pengecekan,
                                                    )?.unsafeAreas.length
                                                }}
                                                Area Bermasalah ({{
                                                    extractChecklistSummary(
                                                        pet.laporan_terakhir
                                                            .data_pengecekan,
                                                    )?.unsafeAreas.join(", ")
                                                }})
                                            </span>
                                        </div>

                                        <!-- Aktivitas Rutin (Kedatangan Supplier / Kunjungan Tamu - BUKAN Kendala) -->
                                        <div
                                            v-if="
                                                extractChecklistSummary(
                                                    pet.laporan_terakhir
                                                        .data_pengecekan,
                                                )?.routineActivities?.length > 0
                                            "
                                            class="flex flex-wrap gap-1 pt-1"
                                        >
                                            <span
                                                v-for="(
                                                    r, rIdx
                                                ) in extractChecklistSummary(
                                                    pet.laporan_terakhir
                                                        .data_pengecekan,
                                                )?.routineActivities"
                                                :key="'pet-rout-' + rIdx"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-50 text-sky-800 border border-sky-200"
                                            >
                                                <Truck
                                                    v-if="r.key === 'kedatangan_supplier' || r.label?.toLowerCase().includes('supplier')"
                                                    class="h-3 w-3 text-sky-600"
                                                />
                                                <Users
                                                    v-else
                                                    class="h-3 w-3 text-sky-600"
                                                />
                                                <span>{{ r.label }}: {{ r.uraian || 'Tercatat' }}</span>
                                            </span>
                                        </div>

                                        <!-- Pengecekan Umum Kendala / Perhatian Khusus -->
                                        <div
                                            v-if="
                                                extractChecklistSummary(
                                                    pet.laporan_terakhir
                                                        .data_pengecekan,
                                                )?.highlights.length > 0
                                            "
                                            class="flex flex-wrap gap-1 pt-1"
                                        >
                                            <span
                                                v-for="(
                                                    h, hIdx
                                                ) in extractChecklistSummary(
                                                    pet.laporan_terakhir
                                                        .data_pengecekan,
                                                )?.highlights"
                                                :key="hIdx"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-300"
                                            >
                                                <AlertTriangle class="h-3 w-3" />
                                                <span>
                                                    {{ h.label }}: {{ h.status }}
                                                    {{ h.uraian ? "(" + h.uraian + ")" : "" }}
                                                </span>
                                            </span>
                                        </div>

                                        <!-- Catatan Tambahan -->
                                        <div
                                            v-if="
                                                extractChecklistSummary(
                                                    pet.laporan_terakhir
                                                        .data_pengecekan,
                                                )?.catatanTambahan
                                            "
                                            class="text-[11px] text-slate-700 bg-white p-2.5 rounded-xl border border-slate-200 shadow-2xs"
                                        >
                                            <span
                                                class="font-bold text-slate-900"
                                                >Keterangan:</span
                                            >
                                            <span class="ml-1 text-slate-600">{{
                                                extractChecklistSummary(
                                                    pet.laporan_terakhir
                                                        .data_pengecekan,
                                                )?.catatanTambahan
                                            }}</span>
                                        </div>

                                        <!-- Tombol Lihat Rincian Checklist -->
                                        <div
                                            class="pt-1 flex items-center justify-between"
                                        >
                                            <span
                                                class="text-[10px] text-slate-400 font-medium"
                                            >
                                                {{
                                                    formatRelativeTime(
                                                        pet.laporan_terakhir
                                                            .relative_time,
                                                    )
                                                }}
                                            </span>

                                            <button
                                                type="button"
                                                @click="
                                                    openChecklist(
                                                        pet.laporan_terakhir,
                                                    )
                                                "
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 active:bg-indigo-200 text-indigo-700 border border-indigo-200 text-[10.5px] font-bold cursor-pointer transition-colors shadow-2xs"
                                            >
                                                <FileText class="h-3 w-3" />
                                                <span>Checklist Lengkap</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div v-else>
                                        <p class="text-xs text-slate-600">
                                            <span
                                                class="font-bold text-slate-900"
                                                >Keterangan:</span
                                            >
                                            <span class="ml-1">{{
                                                pet.laporan_terakhir
                                                    .uraian_kejadian || "-"
                                            }}</span>
                                        </p>
                                    </div>
                                </div>

                                <!-- TAMPILAN PETA GOOGLE STYLE TITIK TERAKHIR PETUGAS -->
                                <div class="space-y-1.5">
                                    <div
                                        class="flex items-center justify-between text-xs text-slate-500"
                                    >
                                        <span
                                            class="font-bold uppercase tracking-wider text-[10px] flex items-center gap-1.5"
                                        >
                                            <MapPin
                                                class="h-3.5 w-3.5 text-rose-500"
                                            />
                                            <span
                                                >Titik Lokasi Terkunci
                                                Terakhir</span
                                            >
                                        </span>
                                        <span
                                            v-if="
                                                pet.laporan_terakhir.latitude &&
                                                pet.laporan_terakhir.longitude
                                            "
                                            class="text-[10px] font-mono font-bold text-emerald-600"
                                        >
                                            GPS Akurat ✓
                                        </span>
                                    </div>

                                    <div
                                        v-if="
                                            pet.laporan_terakhir.latitude &&
                                            pet.laporan_terakhir.longitude
                                        "
                                    >
                                        <MiniGoogleMap
                                            :latitude="
                                                pet.laporan_terakhir.latitude
                                            "
                                            :longitude="
                                                pet.laporan_terakhir.longitude
                                            "
                                            :label="
                                                'Titik Lokasi: ' +
                                                (pet.posisi_terkini ||
                                                    pet.laporan_terakhir
                                                        .lokasi_nama ||
                                                    pet.nama)
                                            "
                                            legend-label="Lokasi Petugas"
                                            :sppg-latitude="unitSppg?.latitude"
                                            :sppg-longitude="
                                                unitSppg?.longitude
                                            "
                                            :sppg-label="
                                                unitSppg?.nama || 'Pos SPPG'
                                            "
                                            height="220px"
                                        />
                                        <div
                                            v-if="
                                                getDistanceFromSppg(
                                                    pet.laporan_terakhir
                                                        .latitude,
                                                    pet.laporan_terakhir
                                                        .longitude,
                                                )
                                            "
                                            class="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 text-emerald-800 text-xs font-semibold rounded-xl border border-emerald-200 shadow-2xs"
                                        >
                                            <Navigation
                                                class="w-3.5 h-3.5 text-emerald-600 shrink-0"
                                            />
                                            <span>
                                                Jarak lokasi Petugas ke SPPG:
                                                <strong
                                                    class="font-black text-emerald-950"
                                                    >{{
                                                        getDistanceFromSppg(
                                                            pet.laporan_terakhir
                                                                .latitude,
                                                            pet.laporan_terakhir
                                                                .longitude,
                                                        )
                                                    }}</strong
                                                >
                                            </span>
                                        </div>
                                    </div>
                                    <div
                                        v-else
                                        class="p-4 bg-slate-50 rounded-2xl border border-slate-200 text-center text-xs text-slate-400 italic"
                                    >
                                        Belum ada koordinat GPS tercatat untuk
                                        petugas ini.
                                    </div>
                                </div>
                            </template>

                            <!-- JIKA BELUM ADA LAPORAN -->
                            <template v-else>
                                <div
                                    class="flex-1 min-h-[150px] sm:min-h-[200px] flex flex-col items-center justify-center p-5 sm:p-8 bg-slate-50/50 rounded-2xl border border-dashed border-slate-200 text-center space-y-2"
                                >
                                    <Clock
                                        class="h-8 w-8 text-slate-400 mx-auto"
                                    />
                                    <h4
                                        class="text-sm font-bold text-slate-700"
                                    >
                                        Belum Ada Laporan Terkirim
                                    </h4>
                                    <p
                                        class="text-xs text-slate-500 max-w-sm mx-auto leading-relaxed"
                                    >
                                        Petugas ini belum mengirimkan laporan
                                        pengecekan jam melalui formulir
                                        mandiri smartphone {{ isHistoricalDate ? 'pada siklus tanggal ini.' : 'pada siklus ini.' }}
                                    </p>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 24 SESI PATROLI HARIAN (EXPAND & COLLAPSE) -->
            <div class="space-y-3 pt-3">
                <div
                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
                >
                    <div>
                        <h2
                            class="text-xs sm:text-sm font-black text-slate-800 uppercase tracking-wider flex items-center gap-2"
                        >
                            <ListChecks class="h-4 w-4 text-blue-600" />
                            <span>Laporan Pengecekan Tiap Jam</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Siklus patroli 24 jam (06.00 WITA s/d 06.00 WITA hari berikutnya). Klik tiap sesi untuk melihat rincian laporan.
                        </p>
                        <span
                            v-if="props.labelRentangOperasional"
                            class="inline-block mt-1 text-[10px] sm:text-[10.5px] font-semibold text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200"
                        >
                            🗓️ Siklus: {{ props.labelRentangOperasional }}
                        </span>
                    </div>

                    <!-- Tombol Kontrol Cepat: Buka Sesi Aktif, Buka Semua, Tutup Semua -->
                    <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
                        <button
                            v-if="!isHistoricalDate && activeSession"
                            type="button"
                            @click="expandActive"
                            class="px-2.5 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 shadow-2xs transition-colors flex items-center gap-1.5 cursor-pointer"
                            title="Buka rincian sesi jam yang sedang aktif saat ini"
                        >
                            <span class="relative flex h-2 w-2">
                                <span
                                    class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"
                                ></span>
                                <span
                                    class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"
                                ></span>
                            </span>
                            <span>Buka Sesi Aktif</span>
                        </button>
                        <button
                            type="button"
                            @click="expandAll"
                            class="px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 shadow-2xs transition-colors cursor-pointer"
                        >
                            Buka Semua
                        </button>
                        <button
                            type="button"
                            @click="collapseAll"
                            class="px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 shadow-2xs transition-colors cursor-pointer"
                        >
                            Tutup Semua
                        </button>
                    </div>
                </div>

                <!-- DAFTAR 24 SESI -->
                <div class="space-y-2.5">
                    <div
                        v-for="sesi in props.sesiList"
                        :key="sesi.jam"
                        class="bg-white rounded-2xl border transition-all duration-200 overflow-hidden shadow-2xs"
                        :class="[
                            isSesiActive(sesi)
                                ? 'border-emerald-400 ring-2 ring-emerald-400/20 shadow-xs'
                                : sesi.is_klarifikasi_only
                                  ? 'border-orange-300 bg-orange-50/20 hover:border-orange-400'
                                  : sesi.report_count > 0
                                    ? 'border-slate-200 hover:border-slate-300'
                                    : 'border-slate-200/70 opacity-90',
                        ]"
                    >
                        <!-- HEADER BAR SESI (RESPONSIVE ANTI-NUMPUK DI HP) -->
                        <div
                            @click="toggleSession(sesi.jam)"
                            class="p-3 sm:p-4 grid grid-cols-[minmax(0,1fr)_auto] sm:flex sm:items-center sm:justify-between gap-x-2 gap-y-2.5 sm:gap-3 cursor-pointer select-none transition-colors"
                            :class="[
                                isSesiActive(sesi)
                                    ? 'bg-emerald-50/50 hover:bg-emerald-50/80'
                                    : expandedSessions[sesi.jam]
                                      ? 'bg-slate-50/80'
                                      : 'hover:bg-slate-50/60',
                            ]"
                        >
                            <!-- Kiri: Jam Sesi, Tanggal & Nama Petugas -->
                            <div
                                class="flex items-start sm:items-center gap-2.5 sm:gap-3 min-w-0 sm:flex-1 sm:order-1"
                            >
                                <div
                                    class="h-8 w-8 sm:h-9 sm:w-9 rounded-xl flex items-center justify-center font-bold text-xs shrink-0 mt-0.5 sm:mt-0"
                                    :class="
                                        isSesiActive(sesi)
                                            ? 'bg-emerald-600 text-white shadow-2xs'
                                            : sesi.report_count > 0
                                              ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                              : 'bg-slate-100 text-slate-400'
                                    "
                                >
                                    <Clock class="h-4 w-4" />
                                </div>

                                <div class="min-w-0 flex-1 space-y-1 sm:space-y-0.5">
                                    <div
                                        class="flex items-center gap-1.5 sm:gap-2 flex-wrap"
                                    >
                                        <span
                                            class="font-mono font-black text-[13px] sm:text-sm text-slate-900 tracking-tight sm:tracking-wide whitespace-nowrap"
                                        >
                                            {{ sesi.jam }}
                                        </span>

                                        <!-- Badge Sesi Aktif Saat Ini (hanya tampil pada tanggal hari ini) -->
                                        <span
                                            v-if="isSesiActive(sesi)"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] sm:text-[10px] font-black uppercase tracking-wider bg-emerald-500 text-white shadow-2xs shrink-0 whitespace-nowrap sm:order-3"
                                        >
                                            <span
                                                class="h-1.5 w-1.5 rounded-full bg-white animate-ping"
                                            ></span>
                                            <span>Sesi Aktif</span>
                                        </span>

                                        <span
                                            class="inline-flex items-center flex-wrap gap-1 text-[10px] sm:text-[11px] font-semibold px-2 py-0.5 rounded-md border leading-tight sm:order-2"
                                            :class="
                                                sesi.is_next_day
                                                    ? 'text-indigo-700 bg-indigo-50 border-indigo-200'
                                                    : 'text-slate-600 bg-slate-100 border-slate-200'
                                            "
                                        >
                                            <span
                                                v-if="sesi.is_next_day"
                                                class="font-black text-[9px] uppercase tracking-wider text-indigo-600 bg-indigo-100/70 px-1 py-0.5 rounded"
                                            >
                                                Hari Berikutnya
                                            </span>
                                            <span>{{
                                                sesi.hari_tanggal ||
                                                formattedToday
                                            }}</span>
                                        </span>
                                    </div>

                                    <!-- Nama Petugas yang Telah Mengisi -->
                                    <p
                                        v-if="sesi.petugas_names?.length > 0"
                                        class="text-[10.5px] sm:text-[11px] text-slate-500 leading-snug break-words"
                                    >
                                        Petugas Melapor:
                                        <strong class="text-slate-700">{{
                                            sesi.petugas_names.join(", ")
                                        }}</strong>
                                    </p>
                                    <p
                                        v-else
                                        class="text-[10.5px] text-slate-400 italic leading-snug"
                                    >
                                        Belum ada petugas melapor
                                    </p>
                                </div>
                            </div>

                            <!-- Kanan Atas (Mobile) / Paling Kanan (Desktop): Status, Jumlah Laporan & Chevron -->
                            <div
                                class="flex items-center gap-1.5 sm:gap-2.5 shrink-0 self-start sm:self-center justify-self-end sm:order-3"
                            >
                                <!-- Badge Kondisi (jika ada laporan) -->
                                <template v-if="sesi.report_count > 0">
                                    <span
                                        v-if="sesi.status === 'Tidak Aman'"
                                        class="hidden sm:inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-black bg-rose-50 text-rose-700 border border-rose-300"
                                    >
                                        <AlertTriangle class="h-3 w-3" />
                                        <span>Ada Kendala</span>
                                    </span>
                                    <span
                                        v-else-if="sesi.is_klarifikasi_only"
                                        class="hidden sm:inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-black bg-orange-50 text-orange-800 border border-orange-300"
                                    >
                                        <Clock class="h-3 w-3" />
                                        <span>Klarifikasi Terlambat</span>
                                    </span>
                                    <span
                                        v-else
                                        class="hidden sm:inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                    >
                                        <Check class="h-3 w-3" />
                                        <span>Aman</span>
                                    </span>
                                </template>

                                <!-- Badge Jumlah Laporan -->
                                <span
                                    v-if="sesi.is_klarifikasi_only"
                                    class="inline-flex items-center gap-1 px-2 sm:px-2.5 py-1 rounded-full text-[10px] sm:text-[11px] font-black bg-orange-100 text-orange-800 border border-orange-300 shadow-2xs whitespace-nowrap"
                                >
                                    <span>{{ sesi.report_count }} Klarifikasi</span>
                                </span>
                                <span
                                    v-else-if="sesi.report_count > 0"
                                    class="inline-flex items-center gap-1 px-2 sm:px-2.5 py-1 rounded-full text-[10px] sm:text-[11px] font-black bg-blue-50 text-blue-800 border border-blue-200 shadow-2xs whitespace-nowrap"
                                >
                                    <span>{{ sesi.report_count }} Laporan</span>
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] sm:text-[10.5px] font-medium bg-slate-100 text-slate-400 whitespace-nowrap"
                                >
                                    <span>0 Laporan</span>
                                </span>

                                <!-- Tombol Chevron Collapse / Expand -->
                                <div
                                    class="h-7 w-7 rounded-lg bg-slate-100 flex items-center justify-center text-slate-500 hover:text-slate-900 transition-colors shrink-0"
                                >
                                    <ChevronUp
                                        v-if="expandedSessions[sesi.jam]"
                                        class="h-4 w-4"
                                    />
                                    <ChevronDown v-else class="h-4 w-4" />
                                </div>
                            </div>

                            <!-- Strip Thumbnail Foto Langsung per Jam (Baris Tersendiri di HP agar tidak menimpa teks tanggal/jam) -->
                            <div
                                v-if="getSessionPhotos(sesi).length > 0"
                                class="col-span-2 pt-2 border-t border-slate-200/70 sm:col-span-1 sm:pt-0 sm:border-none sm:order-2 flex items-center gap-1.5 flex-wrap shrink-0"
                            >
                                <button
                                    v-for="(pr, pIdx) in getSessionPhotos(sesi).slice(0, 3)"
                                    :key="'sesi-foto-' + (pr.id || pIdx)"
                                    type="button"
                                    @click.stop="openFotoLightbox(pr.foto_url, `${sesi.jam} • ${pr.petugas_nama || 'Petugas'}`)"
                                    :title="`Klik untuk lihat foto ${pr.petugas_nama || 'Petugas'}`"
                                    class="relative w-11 h-11 sm:w-10 sm:h-10 rounded-lg overflow-hidden border border-slate-200 bg-slate-100 hover:ring-2 hover:ring-emerald-400 transition-all cursor-pointer shrink-0 shadow-2xs"
                                >
                                    <div
                                        v-if="isMediaPending(pr.foto_url)"
                                        class="absolute inset-0 bg-slate-200 animate-pulse"
                                    ></div>
                                    <img
                                        :ref="(el) => syncCachedMediaEl(el, pr.foto_url)"
                                        :src="pr.foto_url"
                                        :alt="`Foto ${pr.petugas_nama || 'Petugas'}`"
                                        class="w-full h-full object-cover"
                                        @load="markMediaLoaded(pr.foto_url)"
                                        @error="markMediaError(pr.foto_url)"
                                    />
                                </button>
                                <span
                                    v-if="getSessionPhotos(sesi).length > 3"
                                    class="px-1.5 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-700"
                                >
                                    +{{ getSessionPhotos(sesi).length - 3 }}
                                </span>
                                <span class="sm:hidden text-[10px] font-semibold text-slate-500 ml-1">
                                    Ketuk foto untuk memperbesar
                                </span>
                            </div>
                        </div>

                        <!-- BODY SESI (LENGKAP SEMUA LAPORAN DI SESI INI) -->
                        <div
                            v-if="expandedSessions[sesi.jam]"
                            class="p-3.5 sm:p-5 border-t border-slate-100 bg-slate-50/40 space-y-4 animate-in fade-in duration-150"
                        >
                            <!-- JIKA ADA LAPORAN DI SESI INI -->
                            <div
                                v-if="sesi.reports && sesi.reports.length > 0"
                                class="space-y-4"
                            >
                                <div
                                    v-for="(rep, rIdx) in sesi.reports"
                                    :key="rep.id || rIdx"
                                    class="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-5 shadow-xs space-y-3"
                                >
                                    <!-- Baris Atas Laporan: Identitas Petugas, Waktu Tepat & Badge -->
                                    <div
                                        class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2.5 flex-wrap"
                                    >
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="h-6 w-6 rounded-lg bg-blue-100 text-blue-800 font-black text-xs flex items-center justify-center shrink-0"
                                            >
                                                #{{ rIdx + 1 }}
                                            </span>
                                            <div>
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span
                                                        class="font-extrabold text-slate-900 text-xs sm:text-sm"
                                                    >
                                                        {{
                                                            rep.petugas_nama ||
                                                            "Petugas Keamanan"
                                                        }}
                                                    </span>

                                                    <!-- Badge Tipe Laporan (Izin Keluar / Sedang di Luar / Kembali Jaga / Serah Terima) -->
                                                    <span
                                                        v-if="rep.tipe_laporan === 'izin_keluar'"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9.5px] font-black bg-amber-50 text-amber-800 border border-amber-300"
                                                    >
                                                        <LogOut class="h-3 w-3 text-amber-600" />
                                                        <span>Izin Keluar Jaga</span>
                                                    </span>
                                                    <span
                                                        v-else-if="rep.tipe_laporan === 'sedang_diluar'"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9.5px] font-black bg-sky-50 text-sky-800 border border-sky-300"
                                                    >
                                                        <Navigation class="h-3 w-3 text-sky-600" />
                                                        <span>Sedang di Luar Pos</span>
                                                    </span>
                                                    <span
                                                        v-else-if="rep.tipe_laporan === 'kembali_jaga'"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9.5px] font-black bg-emerald-50 text-emerald-800 border border-emerald-300"
                                                    >
                                                        <LogIn class="h-3 w-3 text-emerald-600" />
                                                        <span>Kembali Jaga ke Pos</span>
                                                    </span>
                                                    <span
                                                        v-else-if="rep.tipe_laporan === 'serah_terima'"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9.5px] font-black bg-indigo-50 text-indigo-800 border border-indigo-300"
                                                    >
                                                        <ArrowLeftRight class="h-3 w-3 text-indigo-600" />
                                                        <span>{{ rep.kategori_label || 'Serah Terima Jaga' }}</span>
                                                    </span>
                                                    <span
                                                        v-else-if="rep.tipe_laporan === 'klarifikasi' || rep.is_klarifikasi"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9.5px] font-black bg-orange-100 text-orange-800 border border-orange-300"
                                                    >
                                                        <Clock class="h-3 w-3 text-orange-700" />
                                                        <span>Klarifikasi Terlambat</span>
                                                    </span>
                                                    <span
                                                        v-if="rep.is_klarifikasi && rep.tipe_laporan !== 'klarifikasi'"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9.5px] font-black bg-orange-100 text-orange-800 border border-orange-300"
                                                    >
                                                        <Clock class="h-3 w-3 text-orange-700" />
                                                        <span>Klarifikasi Terlambat</span>
                                                    </span>
                                                </div>
                                                <span
                                                    class="text-[10.5px] text-slate-500 font-mono block mt-0.5"
                                                >
                                                    Waktu Rekam:
                                                    <strong
                                                        class="text-slate-800"
                                                        >{{
                                                            rep.hari_tanggal ||
                                                            formatIndoDate(
                                                                rep.tanggal,
                                                            )
                                                        }}
                                                        Pukul
                                                        {{
                                                            formatWaktuWita(
                                                                rep.waktu_cek,
                                                            )
                                                        }}</strong
                                                    >
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Badge Cuaca & Status Kondisi -->
                                        <div
                                            class="flex items-center gap-1.5 flex-wrap"
                                        >
                                            <span
                                                v-if="
                                                    rep.data_pengecekan?.cuaca
                                                "
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-bold border"
                                                :class="
                                                    getCuacaBadge(
                                                        rep.data_pengecekan
                                                            .cuaca,
                                                    ).color
                                                "
                                            >
                                                <component
                                                    :is="
                                                        getCuacaBadge(
                                                            rep.data_pengecekan
                                                                .cuaca,
                                                        ).icon
                                                    "
                                                    class="h-3 w-3 shrink-0"
                                                />
                                                <span>{{
                                                    rep.data_pengecekan.cuaca
                                                }}</span>
                                            </span>

                                            <span
                                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-[10.5px] font-black border"
                                                :class="
                                                    rep.kondisi === 'Tidak Aman'
                                                        ? 'bg-rose-50 text-rose-700 border-rose-300'
                                                        : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                "
                                            >
                                                <AlertTriangle
                                                    v-if="
                                                        rep.kondisi ===
                                                        'Tidak Aman'
                                                    "
                                                    class="h-3 w-3"
                                                />
                                                <Check v-else class="h-3 w-3" />
                                                <span>{{ rep.kondisi }}</span>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Status 21 Area & Pengecekan Umum -->
                                    <div
                                        v-if="rep.data_pengecekan"
                                        class="space-y-2 text-xs"
                                    >
                                        <div
                                            class="flex items-center justify-between flex-wrap gap-1.5 text-[11px] p-2 rounded-xl bg-slate-50 border border-slate-200"
                                        >
                                            <span
                                                class="text-slate-600 font-medium"
                                                >Pengecekan Area Kerja:</span
                                            >
                                            <span
                                                v-if="
                                                    extractChecklistSummary(
                                                        rep.data_pengecekan,
                                                    )?.allAreasSafe
                                                "
                                                class="text-emerald-700 font-bold"
                                            >
                                                ✓ Seluruh Area Kerja Aman
                                            </span>
                                            <span
                                                v-else
                                                class="text-rose-700 font-bold"
                                            >
                                                ⚠️
                                                {{
                                                    extractChecklistSummary(
                                                        rep.data_pengecekan,
                                                    )?.unsafeAreas.length
                                                }}
                                                Area Bermasalah:
                                                {{
                                                    extractChecklistSummary(
                                                        rep.data_pengecekan,
                                                    )?.unsafeAreas.join(", ")
                                                }}
                                            </span>
                                        </div>

                                        <!-- Aktivitas Rutin (Kedatangan Supplier / Kunjungan Tamu - BUKAN Kendala) -->
                                        <div
                                            v-if="
                                                extractChecklistSummary(
                                                    rep.data_pengecekan,
                                                )?.routineActivities?.length > 0
                                            "
                                            class="flex flex-wrap gap-1"
                                        >
                                            <span
                                                v-for="(
                                                    r, rIdx
                                                ) in extractChecklistSummary(
                                                    rep.data_pengecekan,
                                                )?.routineActivities"
                                                :key="'rep-rout-' + rIdx"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-50 text-sky-800 border border-sky-200"
                                            >
                                                <Truck
                                                    v-if="r.key === 'kedatangan_supplier' || r.label?.toLowerCase().includes('supplier')"
                                                    class="h-3 w-3 text-sky-600"
                                                />
                                                <Users
                                                    v-else
                                                    class="h-3 w-3 text-sky-600"
                                                />
                                                <span>{{ r.label }}: {{ r.uraian || 'Tercatat' }}</span>
                                            </span>
                                        </div>

                                        <!-- Kendala / Perhatian Khusus -->
                                        <div
                                            v-if="
                                                extractChecklistSummary(
                                                    rep.data_pengecekan,
                                                )?.highlights.length > 0
                                            "
                                            class="flex flex-wrap gap-1"
                                        >
                                            <span
                                                v-for="(
                                                    h, hIdx
                                                ) in extractChecklistSummary(
                                                    rep.data_pengecekan,
                                                )?.highlights"
                                                :key="hIdx"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-300"
                                            >
                                                <AlertTriangle class="h-3 w-3" />
                                                <span>
                                                    {{ h.label }}: {{ h.status }}
                                                    {{ h.uraian ? "(" + h.uraian + ")" : "" }}
                                                </span>
                                            </span>
                                        </div>

                                        <!-- Catatan Tambahan Petugas -->
                                        <div
                                            v-if="
                                                extractChecklistSummary(
                                                    rep.data_pengecekan,
                                                )?.catatanTambahan
                                            "
                                            class="text-[11px] text-slate-700 bg-slate-50 p-2.5 rounded-xl border border-slate-200"
                                        >
                                            <span
                                                class="font-bold text-slate-900"
                                                >Keterangan:</span
                                            >
                                            <span class="ml-1 text-slate-600">{{
                                                extractChecklistSummary(
                                                    rep.data_pengecekan,
                                                )?.catatanTambahan
                                            }}</span>
                                        </div>
                                    </div>
                                    <!-- Keterangan & Rincian Laporan Non-Checklist (Izin Keluar / Sedang di Luar / Kembali Jaga / Serah Terima) -->
                                    <div v-else class="space-y-2 text-xs">
                                        <!-- Card Izin Keluar -->
                                        <div
                                            v-if="rep.tipe_laporan === 'izin_keluar'"
                                            class="p-3 bg-amber-50/70 rounded-xl border border-amber-200/90 space-y-1.5 text-xs"
                                        >
                                            <div class="flex items-start justify-between gap-2 flex-wrap">
                                                <div>
                                                    <span class="text-[10px] text-amber-800 font-black uppercase tracking-wider block">Tujuan Izin Keluar</span>
                                                    <span class="font-extrabold text-slate-900 text-sm">{{ rep.lokasi_nama || 'Dinas Luar Pos SPPG' }}</span>
                                                </div>
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-900 border border-amber-300">
                                                    {{ rep.status_izin || 'Sedang Keluar' }}
                                                </span>
                                            </div>
                                            <div v-if="rep.keperluan">
                                                <span class="text-slate-500 font-medium">Keperluan:</span>
                                                <p class="font-bold text-slate-800 italic mt-0.5">"{{ rep.keperluan }}"</p>
                                            </div>
                                            <p v-if="rep.laporan_kegiatan" class="text-[11px] text-slate-600 border-t border-amber-200/60 pt-1.5 mt-1">
                                                <strong>Catatan / Laporan:</strong> {{ rep.laporan_kegiatan }}
                                            </p>
                                        </div>

                                        <!-- Card Sedang Diluar -->
                                        <div
                                            v-else-if="rep.tipe_laporan === 'sedang_diluar'"
                                            class="p-3 bg-sky-50/70 rounded-xl border border-sky-200/90 space-y-1.5 text-xs"
                                        >
                                            <div class="flex items-start justify-between gap-2 flex-wrap">
                                                <div>
                                                    <span class="text-[10px] text-sky-800 font-black uppercase tracking-wider block">Lokasi Pantauan di Luar</span>
                                                    <span class="font-extrabold text-slate-900 text-sm">{{ rep.lokasi_nama || 'Sedang di Luar Pos SPPG' }}</span>
                                                </div>
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-sky-100 text-sky-900 border border-sky-300">
                                                    Sedang di Luar Pos
                                                </span>
                                            </div>
                                            <div>
                                                <span class="text-slate-500 font-medium">Laporan Posisi:</span>
                                                <p class="font-bold text-slate-800 mt-0.5">{{ rep.uraian_kejadian }}</p>
                                            </div>
                                        </div>

                                        <!-- Card Kembali Jaga -->
                                        <div
                                            v-else-if="rep.tipe_laporan === 'kembali_jaga'"
                                            class="p-3 bg-emerald-50/70 rounded-xl border border-emerald-200/90 space-y-1.5 text-xs"
                                        >
                                            <div class="flex items-start justify-between gap-2 flex-wrap">
                                                <div>
                                                    <span class="text-[10px] text-emerald-800 font-black uppercase tracking-wider block">Kembali Jaga di Pos</span>
                                                    <span class="font-extrabold text-slate-900 text-sm">{{ rep.lokasi_nama || 'Pos Penjagaan SPPG' }}</span>
                                                </div>
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-900 border border-emerald-300">
                                                    ✓ Sudah Kembali di Pos
                                                </span>
                                            </div>
                                            <div v-if="rep.durasi_keluar_text" class="text-[11px] text-emerald-900 font-bold">
                                                ⏱️ Total Durasi Dinas Luar: <span class="font-extrabold text-emerald-950">{{ rep.durasi_keluar_text }}</span>
                                            </div>
                                            <p v-if="rep.uraian_kejadian" class="text-[11px] text-slate-700 border-t border-emerald-200/60 pt-1.5 mt-1">
                                                {{ rep.uraian_kejadian }}
                                            </p>
                                        </div>

                                        <!-- Card Serah Terima -->
                                        <div
                                            v-else-if="rep.tipe_laporan === 'serah_terima'"
                                            class="p-3 bg-indigo-50/70 rounded-xl border border-indigo-200/90 space-y-1 text-xs"
                                        >
                                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                                <span class="font-extrabold text-slate-900">{{ rep.kategori_label }}</span>
                                                <span class="text-[11px] font-mono text-indigo-700 font-semibold">{{ rep.lokasi_nama }}</span>
                                            </div>
                                            <p class="text-slate-700">{{ rep.uraian_kejadian }}</p>
                                        </div>

                                        <!-- Card Klarifikasi Terlambat -->
                                        <div
                                            v-else-if="rep.tipe_laporan === 'klarifikasi' || rep.is_klarifikasi"
                                            class="p-3 bg-orange-50/80 rounded-xl border border-orange-200 space-y-1.5 text-xs"
                                        >
                                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                                <span class="font-black text-orange-900">
                                                    Klarifikasi Jam Terlewat • {{ rep.klarifikasi_alasan || 'Terlambat Melapor' }}
                                                </span>
                                                <span
                                                    v-if="rep.waktu_klarifikasi_label"
                                                    class="text-[10.5px] font-mono font-bold text-orange-800 bg-white px-2 py-0.5 rounded-md border border-orange-200"
                                                >
                                                    Dikirim: {{ rep.waktu_klarifikasi_label }}
                                                </span>
                                            </div>
                                            <p class="text-slate-700 leading-relaxed">{{ rep.uraian_kejadian }}</p>
                                        </div>

                                        <!-- Fallback Keterangan Biasa -->
                                        <div v-else class="text-xs text-slate-600">
                                            <span class="font-bold text-slate-900">Keterangan:</span>
                                            <span class="ml-1">{{ rep.uraian_kejadian || "Situasi aman terkendali." }}</span>
                                        </div>
                                    </div>

                                    <!-- Preview Foto Dokumentasi Langsung di Tiap Laporan Jam -->
                                    <div v-if="rep.foto_url" class="pt-1">
                                        <button
                                            type="button"
                                            @click="openFotoLightbox(rep.foto_url, `${rep.kategori_label || 'Dokumentasi'} • ${rep.petugas_nama || 'Petugas'} (${formatWaktuWita(rep.waktu_cek)})`)"
                                            class="group relative block w-full sm:w-64 h-44 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 shadow-2xs hover:ring-2 hover:ring-emerald-400 transition-all cursor-pointer text-left"
                                        >
                                            <div
                                                v-if="isMediaPending(rep.foto_url)"
                                                class="absolute inset-0 bg-slate-200 animate-pulse flex flex-col items-center justify-center gap-1 text-slate-400"
                                            >
                                                <Camera class="h-5 w-5" />
                                                <span class="text-[10px] font-semibold">Memuat foto...</span>
                                            </div>
                                            <img
                                                :ref="(el) => syncCachedMediaEl(el, rep.foto_url)"
                                                :src="rep.foto_url"
                                                :alt="`Foto ${rep.petugas_nama || 'Petugas'}`"
                                                class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105"
                                                @load="markMediaLoaded(rep.foto_url)"
                                                @error="markMediaError(rep.foto_url)"
                                            />
                                            <span class="absolute bottom-2 right-2 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-950/75 text-white text-[10px] font-bold backdrop-blur-xs">
                                                <Camera class="h-3 w-3 text-emerald-400" />
                                                Perbesar Foto
                                            </span>
                                        </button>
                                    </div>

                                    <!-- Lokasi & Peta Google Mini -->
                                    <div
                                        class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                                    >
                                        <div
                                            class="flex items-center gap-1.5 text-xs text-slate-700"
                                        >
                                            <MapPin
                                                class="h-3.5 w-3.5 text-rose-500 shrink-0"
                                            />
                                            <span
                                                >Posisi:
                                                <strong>{{
                                                    rep.lokasi_nama ||
                                                    "Pos Penjagaan SPPG"
                                                }}</strong></span
                                            >
                                            <span
                                                v-if="
                                                    rep.latitude &&
                                                    rep.longitude
                                                "
                                                class="text-[10px] text-slate-400 font-mono"
                                            >
                                                ({{ rep.latitude.toFixed(4) }},
                                                {{ rep.longitude.toFixed(4) }})
                                            </span>
                                        </div>

                                        <!-- Tombol Checklist hanya tampil bila ada data pengecekan checklist -->
                                        <button
                                            v-if="rep.data_pengecekan"
                                            type="button"
                                            @click="openChecklist(rep)"
                                            class="inline-flex items-center justify-center gap-1 px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 active:bg-indigo-200 text-indigo-700 border border-indigo-200 text-[11px] font-bold cursor-pointer transition-colors shadow-2xs self-start sm:self-auto"
                                        >
                                            <FileText class="h-3.5 w-3.5" />
                                            <span>Lihat Checklist</span>
                                        </button>
                                    </div>

                                    <!-- Peta Google Mini Lokasi Pengecekan -->
                                    <div
                                        v-if="rep.latitude && rep.longitude"
                                        class="pt-1"
                                    >
                                        <MiniGoogleMap
                                            :latitude="rep.latitude"
                                            :longitude="rep.longitude"
                                            :label="
                                                'Titik Lokasi Pengecekan: ' +
                                                (rep.lokasi_nama ||
                                                    'Pos Penjagaan')
                                            "
                                            legend-label="Lokasi Petugas"
                                            :sppg-latitude="unitSppg?.latitude"
                                            :sppg-longitude="
                                                unitSppg?.longitude
                                            "
                                            :sppg-label="
                                                unitSppg?.nama || 'Pos SPPG'
                                            "
                                            height="210px"
                                        />
                                        <div
                                            v-if="
                                                getDistanceFromSppg(
                                                    rep.latitude,
                                                    rep.longitude,
                                                )
                                            "
                                            class="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 text-emerald-800 text-xs font-semibold rounded-xl border border-emerald-200 shadow-2xs"
                                        >
                                            <Navigation
                                                class="w-3.5 h-3.5 text-emerald-600 shrink-0"
                                            />
                                            <span>
                                                Jarak lokasi Petugas ke SPPG:
                                                <strong
                                                    class="font-black text-emerald-950"
                                                    >{{
                                                        getDistanceFromSppg(
                                                            rep.latitude,
                                                            rep.longitude,
                                                        )
                                                    }}</strong
                                                >
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- JIKA BELUM ADA LAPORAN DI SESI INI -->
                            <div
                                v-else
                                class="p-6 bg-white rounded-2xl border border-dashed border-slate-200 text-center space-y-1.5"
                            >
                                <Clock class="h-6 w-6 text-slate-300 mx-auto" />
                                <p class="text-xs font-bold text-slate-600">
                                    Belum Ada Laporan di Sesi {{ sesi.jam }}
                                </p>
                                <p
                                    class="text-[11px] text-slate-400 max-w-sm mx-auto"
                                >
                                    Laporan yang dikirimkan oleh petugas jaga
                                    melalui formulir mandiri pada rentang jam
                                    ini akan otomatis tersinkron dan tampil di
                                    sini.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        </Deferred>

        <!-- MODAL DETAIL CHECKLIST 21 AREA -->
        <KeamananChecklistModal
            :show="showChecklistModal"
            :detail="activeChecklistDetail"
            @close="showChecklistModal = false"
        />

        <!-- LIGHTBOX FOTO DOKUMENTASI KEAMANAN -->
        <Teleport to="body">
            <div
                v-if="activeFotoLightbox.show"
                class="fixed inset-0 flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-xs"
                style="z-index: 100010;"
                @click.self="activeFotoLightbox.show = false"
            >
                <div class="w-full max-w-xl bg-slate-900 text-white rounded-2xl border border-white/15 shadow-2xl overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-3 border-b border-white/10">
                        <span class="text-xs font-bold flex items-center gap-2 truncate">
                            <Camera class="h-4 w-4 text-emerald-400 shrink-0" />
                            <span class="truncate">{{ activeFotoLightbox.title }}</span>
                        </span>
                        <button
                            type="button"
                            @click="activeFotoLightbox.show = false"
                            class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-white/10 cursor-pointer"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                    <div class="p-3 bg-black flex items-center justify-center relative min-h-[260px]">
                        <div
                            v-if="isMediaPending(activeFotoLightbox.url)"
                            class="w-full max-w-md h-64 rounded-lg bg-slate-800 animate-pulse flex flex-col items-center justify-center gap-2 text-slate-400"
                        >
                            <Camera class="h-8 w-8 text-slate-500" />
                            <span class="text-xs font-semibold">Memuat foto dokumentasi...</span>
                        </div>
                        <img
                            :ref="(el) => syncCachedMediaEl(el, activeFotoLightbox.url)"
                            :src="activeFotoLightbox.url"
                            :alt="activeFotoLightbox.title"
                            :class="[
                                'max-h-[75vh] w-auto object-contain rounded-lg transition-opacity duration-200',
                                isMediaPending(activeFotoLightbox.url) ? 'opacity-0 absolute' : 'opacity-100',
                            ]"
                            @load="markMediaLoaded(activeFotoLightbox.url)"
                            @error="markMediaError(activeFotoLightbox.url)"
                        />
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
