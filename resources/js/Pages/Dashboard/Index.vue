<script setup>
import { ref, computed, nextTick, onMounted, watch } from "vue";
import { Deferred, Head, Link, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import DashboardSkeleton from "@/Components/Skeletons/DashboardSkeleton.vue";
import {
    AlertCircle,
    ChevronDown,
    Clock,
    LayoutGrid,
    RefreshCw,
    Search,
    Users,
    Wrench,
    X,
} from "lucide-vue-next";
import SuperadminSppgMap from "@/Components/Admin/SuperadminSppgMap.vue";

import DashboardHeroBanner from "@/Pages/Dashboard/Partials/DashboardHeroBanner.vue";
import DashboardKeuanganSummaryBar from "@/Pages/Dashboard/Partials/DashboardKeuanganSummaryBar.vue";
import DashboardNavTabs from "@/Pages/Dashboard/Partials/DashboardNavTabs.vue";
import DashboardUnitTab from "@/Pages/Dashboard/Partials/DashboardUnitTab.vue";
import DashboardYayasanTab from "@/Pages/Dashboard/Partials/DashboardYayasanTab.vue";
import DashboardMitraTab from "@/Pages/Dashboard/Partials/DashboardMitraTab.vue";
import DashboardProfileTab from "@/Pages/Dashboard/Partials/DashboardProfileTab.vue";
import DashboardPengawasTab from "@/Pages/Dashboard/Partials/DashboardPengawasTab.vue";
import DashboardMapTab from "@/Pages/Dashboard/Partials/DashboardMapTab.vue";
import DashboardSuccessModal from "@/Pages/Dashboard/Partials/DashboardSuccessModal.vue";
import { usePermissions } from "@/Services/permissions";

import { formatNamaLengkap } from "@/Services/wilayah";

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    workOrders: {
        type: Array,
        default: () => [],
    },
    pengawasGizi: {
        type: Object,
        default: null,
    },
    pengawasKeuangan: {
        type: Object,
        default: null,
    },
    keuanganSummary: {
        type: Object,
        default: () => ({}),
    },
    platformStats: {
        type: Object,
        default: null,
    },
    systemMaintenance: {
        type: Object,
        default: () => ({
            is_maintenance: false,
            mode: "active",
            message: "",
            started_at: null,
            updated_by: null,
        }),
    },
    totalPenyaluranMbg: {
        type: Number,
        default: 0,
    },
});

const page = usePage();
const { can, firstAllowedTab } = usePermissions();
const isSuperAdmin = computed(() => Boolean(page.props.auth?.isSuperAdmin));
const dashboardTabConfigs = [
    { action: "tab_overview", tab: "overview" },
    { action: "tab_yayasan", tab: "yayasan" },
    { action: "tab_mitra", tab: "mitra" },
    { action: "tab_profile", tab: "profile" },
    { action: "tab_pengawas_gizi", tab: "pengawas_gizi" },
    { action: "tab_pengawas_keuangan", tab: "pengawas_keuangan" },
    { action: "tab_maps", tab: "maps" },
];

function resolveInitialDashboardTab() {
    if (typeof window !== "undefined") {
        const requestedTab = new URLSearchParams(window.location.search).get("tab");
        if (requestedTab) {
            const matched = dashboardTabConfigs.find((t) => t.tab === requestedTab);
            if (matched && can("dashboard", matched.action)) {
                return matched.tab;
            }
        }
    }
    return firstAllowedTab("dashboard", dashboardTabConfigs, "overview");
}

const activeTab = ref(resolveInitialDashboardTab());
const mapTabRef = ref(null);

watch(
    () => page.url,
    () => {
        if (typeof window === "undefined") return;
        const requestedTab = new URLSearchParams(window.location.search).get("tab");
        if (requestedTab) {
            const matched = dashboardTabConfigs.find((t) => t.tab === requestedTab);
            if (matched && can("dashboard", matched.action) && activeTab.value !== matched.tab) {
                activeTab.value = matched.tab;
            }
        }
    },
);

// State interaktif Dashboard Platform
const unitSearch = ref("");
const unitStatusFilter = ref("all"); // 'all' | 'Operasional' | 'Belum Operasional' | 'Suspend'
const expandedUnitId = ref(null);
const isRefreshingStats = ref(false);

function refreshPlatformStats() {
    if (isRefreshingStats.value) return;
    isRefreshingStats.value = true;
    router.reload({
        only: ["platformStats", "systemMaintenance"],
        preserveScroll: true,
        onFinish: () => {
            isRefreshingStats.value = false;
        },
    });
}

const showMaintenanceModal = ref(false);
const maintenanceModeDraft = ref(props.systemMaintenance?.is_maintenance ? "maintenance" : "active");
const maintenanceMessageDraft = ref(
    props.systemMaintenance?.message ||
        "Sistem sedang dalam pemeliharaan dan pembaruan oleh Administrator. Silakan coba beberapa saat lagi."
);
const isSavingMaintenance = ref(false);

function openMaintenanceModal() {
    maintenanceModeDraft.value = props.systemMaintenance?.is_maintenance ? "maintenance" : "active";
    maintenanceMessageDraft.value =
        props.systemMaintenance?.message ||
        "Sistem sedang dalam pemeliharaan dan pembaruan oleh Administrator. Silakan coba beberapa saat lagi.";
    showMaintenanceModal.value = true;
}

function submitSystemStatus(modeOverride = null) {
    if (isSavingMaintenance.value) return;
    const targetMode = modeOverride || maintenanceModeDraft.value;
    isSavingMaintenance.value = true;
    router.post(
        route("dashboard.system-status.update"),
        {
            mode: targetMode,
            message: maintenanceMessageDraft.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showMaintenanceModal.value = false;
            },
            onFinish: () => {
                isSavingMaintenance.value = false;
            },
        }
    );
}

function toggleUnitFilter(status) {
    unitStatusFilter.value = unitStatusFilter.value === status ? "all" : status;
}

function toggleExpandUnit(unitId) {
    expandedUnitId.value = expandedUnitId.value === unitId ? null : unitId;
}

function resetUnitFilters() {
    unitSearch.value = "";
    unitStatusFilter.value = "all";
}

const filteredMapUnits = computed(() => {
    const list = props.platformStats?.map_units || props.platformStats?.recent_units || [];
    const q = unitSearch.value.trim().toLowerCase();
    const filter = unitStatusFilter.value;

    return list.filter((u) => {
        if (filter !== "all") {
            const s = String(u.status || "");
            if (filter === "Suspend") {
                if (!s.startsWith("Suspend") && s !== "Nonaktif") return false;
            } else if (s !== filter) {
                return false;
            }
        }

        if (q !== "") {
            const haystack = [
                u.nama,
                u.id_sppg,
                u.kode_sppg,
                u.kabupaten,
                u.provinsi,
                u.user?.nama,
                u.user?.email,
            ]
                .filter(Boolean)
                .join(" ")
                .toLowerCase();
            if (!haystack.includes(q)) return false;
        }

        return true;
    });
});

const unitReadinessSegments = computed(() => {
    const total = Number(props.platformStats?.total_units ?? 0);
    const op = Number(props.platformStats?.operasional_units ?? 0);
    const belum = Number(props.platformStats?.belum_operasional_units ?? 0);
    const susp = Number(props.platformStats?.suspend_units ?? 0);
    const denom = Math.max(1, total);

    return {
        total,
        operasionalPct: Math.round((op / denom) * 100),
        belumPct: Math.round((belum / denom) * 100),
        suspendPct: Math.round((susp / denom) * 100),
        items: [
            { key: "Operasional", label: "Operasional", count: op, barClass: "bg-emerald-700" },
            { key: "Belum Operasional", label: "Belum Operasional", count: belum, barClass: "bg-slate-600" },
            { key: "Suspend", label: "Suspend / Nonaktif", count: susp, barClass: "bg-amber-700" },
        ],
    };
});

const paketDistribution = computed(() => {
    const counts = props.platformStats?.paket_counts || {};
    const rows = [
        { key: "pro", label: "Pro", count: Number(counts.pro ?? 0) },
        { key: "standart", label: "Standart", count: Number(counts.standart ?? 0) },
        { key: "basic", label: "Basic", count: Number(counts.basic ?? 0) },
        { key: "free", label: "Free Trial", count: Number(counts.free ?? 0) },
    ];
    const total = rows.reduce((sum, r) => sum + r.count, 0);
    return {
        total,
        rows: rows.map((r) => ({
            ...r,
            pct: total > 0 ? Math.round((r.count / total) * 100) : 0,
        })),
    };
});

function formatRupiahCompact(val) {
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(Number(val) || 0);
}

// Modal Selamat Inisialisasi Berhasil jika datang dari flash
const showSuccessModal = ref(false);
const successMessage = ref("Data telah berhasil diinisialisasi dan siap digunakan.");

function checkSuccessFlash() {
    const flash = page.props.flash || {};
    if (flash.initialization_success || (flash.success && flash.success.toLowerCase().includes("inisialisasi"))) {
        if (flash.success) {
            successMessage.value = flash.success;
        }
        showSuccessModal.value = true;
    }
}

onMounted(() => {
    checkSuccessFlash();
});

watch(() => page.props.flash, () => {
    checkSuccessFlash();
}, { deep: true });

// Computed Display
const fullName = computed(() => {
    if (props.user.nama_lengkap) return props.user.nama_lengkap;
    return formatNamaLengkap(
        props.user.nama,
        props.user.gelar_depan,
        props.user.gelar_belakang,
    );
});

const userInitials = computed(() => {
    const name = props.user.nama || props.user.name;
    if (!name) return "U";
    const words = name.trim().split(" ");
    if (words.length >= 2) {
        return (words[0].charAt(0) + words[1].charAt(0)).toUpperCase();
    }
    return name.substring(0, 2).toUpperCase();
});

const statusVariant = computed(() => {
    const status = props.unitSppg?.status;
    if (status === "Operasional") return "success";
    if (status === "Belum Operasional") return "secondary";
    if (status?.startsWith("Suspend Ringan")) return "warning";
    return "destructive";
});

const domisiliFullAddress = computed(() => {
    const pos = props.user.kode_pos_domisili;
    const wilayah = [
        props.user.desa_kelurahan_domisili
            ? `Desa/Kelurahan ${props.user.desa_kelurahan_domisili}`
            : "",
        props.user.kecamatan_domisili
            ? `Kecamatan ${props.user.kecamatan_domisili}`
            : "",
        props.user.kabupaten_domisili
            ? `Kabupaten/Kota ${props.user.kabupaten_domisili}`
            : "",
        props.user.provinsi_domisili
            ? `Provinsi ${props.user.provinsi_domisili}${pos ? ` (${pos})` : ""}`
            : pos
              ? `(${pos})`
              : "",
    ]
        .filter(Boolean)
        .join(", ");

    if (props.user.alamat_lengkap_domisili) {
        return `${props.user.alamat_lengkap_domisili}, ${wilayah}`;
    }
    return wilayah;
});

const unitFullAddress = computed(() => {
    if (!props.unitSppg) return "";
    const wilayah = [
        props.unitSppg.desa_kelurahan
            ? `Desa/Kelurahan ${props.unitSppg.desa_kelurahan}`
            : "",
        props.unitSppg.kecamatan ? `Kecamatan ${props.unitSppg.kecamatan}` : "",
        props.unitSppg.kabupaten
            ? `Kabupaten/Kota ${props.unitSppg.kabupaten}`
            : "",
        props.unitSppg.provinsi
            ? `Provinsi ${props.unitSppg.provinsi}${props.unitSppg.kode_pos ? ` (${props.unitSppg.kode_pos})` : ""}`
            : props.unitSppg.kode_pos
              ? `(${props.unitSppg.kode_pos})`
              : "",
    ]
        .filter(Boolean)
        .join(", ");

    if (props.unitSppg.alamat_lengkap) {
        return `${props.unitSppg.alamat_lengkap}, ${wilayah}`;
    }
    return wilayah;
});

function onToggleCollapse() {
    nextTick(() => {
        setTimeout(() => {
            if (mapTabRef.value?.refreshMap) mapTabRef.value.refreshMap();
        }, 310);
    });
}

function switchTab(tab) {
    activeTab.value = tab;
    nextTick(() => {
        setTimeout(() => {
            window.dispatchEvent(new Event("resize"));
            if (tab === "maps" && mapTabRef.value?.refreshMap) {
                mapTabRef.value.refreshMap();
            }
        }, 150);
    });
}
</script>

<template>
    <Head title="Dashboard - SIPEGE" />

    <AppLayout
        :user="user"
        :unit-sppg="unitSppg"
        @toggle-collapse="onToggleCollapse"
    >
        <template v-if="isSuperAdmin">
            <div class="space-y-6 pb-12">
                <header class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <LayoutGrid class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <h1 class="text-lg font-bold text-slate-900">
                                Dashboard
                            </h1>
                            <p class="text-xs text-slate-600">
                                Ringkasan kesiapan unit SPPG, peta sebaran unit &amp; Kepala SPPG, serta antrean verifikasi langganan.
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <button
                            type="button"
                            @click="openMaintenanceModal"
                            :class="[
                                'inline-flex items-center justify-center gap-2 min-h-[38px] px-3.5 py-2 rounded-lg border text-xs font-semibold shadow-2xs transition-colors cursor-pointer shrink-0',
                                systemMaintenance?.is_maintenance
                                    ? 'border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800'
                                    : 'border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100/70 text-emerald-800',
                            ]"
                        >
                            <Wrench v-if="systemMaintenance?.is_maintenance" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                            <span v-else class="h-2 w-2 rounded-full bg-emerald-600 shrink-0"></span>
                            <span>{{ systemMaintenance?.is_maintenance ? "Status SIPEGE: Perbaikan" : "Status SIPEGE: Aktif" }}</span>
                        </button>

                        <button
                            type="button"
                            @click="refreshPlatformStats"
                            :disabled="isRefreshingStats"
                            class="inline-flex items-center justify-center gap-2 min-h-[38px] px-3.5 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer disabled:opacity-50 shrink-0"
                        >
                            <RefreshCw
                                class="w-3.5 h-3.5 text-slate-600"
                                :class="isRefreshingStats ? 'animate-spin' : ''"
                                aria-hidden="true"
                            />
                            <span>{{ isRefreshingStats ? "Memperbarui..." : "Segarkan Ringkasan" }}</span>
                        </button>
                    </div>
                </header>

                <!-- Banner Peringatan saat SIPEGE dalam mode Perbaikan -->
                <div
                    v-if="systemMaintenance?.is_maintenance"
                    class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 flex flex-wrap items-center justify-between gap-3"
                >
                    <div class="flex items-start gap-2.5 min-w-0">
                        <Wrench class="w-4 h-4 text-amber-700 shrink-0 mt-0.5" aria-hidden="true" />
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-amber-900">
                                SIPEGE sedang dalam mode Perbaikan
                            </p>
                            <p class="text-xs text-amber-800 mt-0.5">
                                {{ systemMaintenance.message }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="submitSystemStatus('active')"
                        :disabled="isSavingMaintenance"
                        class="inline-flex items-center justify-center min-h-[34px] px-3 py-1.5 rounded-lg bg-amber-700 hover:bg-amber-800 text-white text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50 shrink-0"
                    >
                        Aktifkan Kembali
                    </button>
                </div>

                <!-- Kesiapan Unit & Sebaran Paket (Ringkas) -->
                <section
                    aria-label="Kesiapan Unit dan Sebaran Paket"
                    class="bg-white border border-slate-200 rounded-xl overflow-hidden"
                >
                    <div class="px-4 py-2.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-xs font-bold uppercase tracking-wide text-slate-700">
                            Kesiapan Unit &amp; Sebaran Paket
                        </h2>
                        <span class="text-[11px] text-slate-500 tabular-nums">
                            {{ platformStats?.total_work_orders ?? 0 }} WO · {{ platformStats?.total_petugas ?? 0 }} petugas · {{ platformStats?.total_kpm ?? 0 }} KPM · {{ platformStats?.storage_human ?? '0 B' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 divide-y lg:divide-y-0 lg:divide-x divide-slate-200">
                        <div class="px-4 py-3 space-y-2">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-slate-700">Unit Siap Operasional</span>
                                <span class="font-bold text-slate-900 tabular-nums">{{ unitReadinessSegments.operasionalPct }}%</span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-slate-100 overflow-hidden flex">
                                <div
                                    v-if="unitReadinessSegments.operasionalPct > 0"
                                    class="bg-emerald-700 h-full transition-all duration-300"
                                    :style="{ width: unitReadinessSegments.operasionalPct + '%' }"
                                ></div>
                                <div
                                    v-if="unitReadinessSegments.belumPct > 0"
                                    class="bg-slate-400 h-full transition-all duration-300"
                                    :style="{ width: unitReadinessSegments.belumPct + '%' }"
                                ></div>
                                <div
                                    v-if="unitReadinessSegments.suspendPct > 0"
                                    class="bg-amber-700 h-full transition-all duration-300"
                                    :style="{ width: unitReadinessSegments.suspendPct + '%' }"
                                ></div>
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <button
                                    v-for="seg in unitReadinessSegments.items"
                                    :key="seg.key"
                                    type="button"
                                    @click="
                                        seg.key === 'operasional'
                                            ? toggleUnitFilter('Operasional')
                                            : seg.key === 'belum'
                                              ? toggleUnitFilter('Belum Operasional')
                                              : toggleUnitFilter('Suspend')
                                    "
                                    class="flex items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 border transition cursor-pointer text-left"
                                    :class="
                                        (seg.key === 'operasional' && unitStatusFilter === 'Operasional') ||
                                        (seg.key === 'belum' && unitStatusFilter === 'Belum Operasional') ||
                                        (seg.key === 'suspend' && unitStatusFilter === 'Suspend')
                                            ? 'border-blue-600 bg-blue-50/50'
                                            : 'border-slate-200/80 bg-slate-50/50 hover:border-slate-300'
                                    "
                                >
                                    <span class="text-[11px] text-slate-600 truncate">{{ seg.label }}</span>
                                    <span class="text-xs font-bold text-slate-900 tabular-nums shrink-0">{{ seg.count }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="px-4 py-3 space-y-2 flex flex-col justify-center">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-slate-700">Distribusi Paket Pengguna</span>
                                <span class="text-[11px] text-slate-500 tabular-nums">{{ paketDistribution.total }} akun</span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div v-for="pk in paketDistribution.rows" :key="pk.key" class="space-y-1">
                                    <div class="flex items-center justify-between text-[11px]">
                                        <span class="font-medium text-slate-800 truncate">{{ pk.label }}</span>
                                        <span class="text-slate-700 tabular-nums shrink-0">{{ pk.count }}</span>
                                    </div>
                                    <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                        <div
                                            class="h-full bg-blue-600 transition-all duration-300"
                                            :style="{ width: pk.pct + '%' }"
                                        ></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Baris Utama: Peta Sebaran (8 Kolom, Tinggi Penuh) + Antrean & Aktivitas Online (4 Kolom) -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
                    <div class="lg:col-span-8 flex min-w-0">
                        <SuperadminSppgMap :units="filteredMapUnits" class="w-full" />
                    </div>

                    <aside class="lg:col-span-4 flex flex-col gap-5 min-w-0">
                        <section class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="text-sm font-bold text-slate-900">
                                        Antrean Verifikasi Pembayaran
                                    </h2>
                                    <p class="text-xs text-slate-600 mt-0.5">
                                        Pengajuan paket yang perlu ditinjau.
                                    </p>
                                </div>
                                <span
                                    v-if="(platformStats?.pending_subscriptions ?? 0) > 0"
                                    class="px-2 py-0.5 rounded-md text-xs font-bold tabular-nums bg-amber-100 text-amber-900 border border-amber-200"
                                >
                                    {{ platformStats.pending_subscriptions }}
                                </span>
                            </div>

                            <div
                                v-if="!platformStats?.pending_users || platformStats.pending_users.length === 0"
                                class="p-5 text-center text-xs text-slate-600"
                            >
                                <Clock class="w-5 h-5 text-slate-500 mx-auto mb-1.5" aria-hidden="true" />
                                <p class="font-semibold text-slate-800">Tidak ada antrean tertunda</p>
                                <p class="mt-0.5">Seluruh pengajuan langganan sudah ditinjau.</p>
                            </div>

                            <div v-else class="divide-y divide-slate-200">
                                <div
                                    v-for="pu in platformStats.pending_users"
                                    :key="pu.id"
                                    class="px-5 py-3.5 flex items-start justify-between gap-3"
                                >
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-slate-900 truncate">{{ pu.nama }}</p>
                                        <p class="text-[11px] text-slate-600 truncate">{{ pu.email }}</p>
                                        <p class="text-[11px] text-slate-700 font-medium mt-1 capitalize">
                                            {{ pu.paket_langganan || "basic" }} · {{ formatRupiahCompact(pu.nominal_langganan) }}
                                        </p>
                                        <p v-if="pu.submitted_at" class="text-[10.5px] text-slate-600 mt-0.5">
                                            Diajukan: {{ pu.submitted_at }}
                                        </p>
                                    </div>
                                    <Link
                                        :href="route('admin.pengguna.index', { status_pembayaran: 'menunggu_pembayaran', search: pu.email })"
                                        class="inline-flex items-center justify-center min-h-[36px] px-3 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shrink-0 transition-colors"
                                    >
                                        Tinjau
                                    </Link>
                                </div>
                            </div>
                        </section>

                        <!-- Aktivitas Pengguna (Dipindahkan ke Panel Kanan) -->
                        <section class="bg-white border border-slate-200 rounded-xl overflow-hidden flex-1 flex flex-col">
                            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="text-sm font-bold text-slate-900">
                                        Aktivitas Pengguna
                                    </h2>
                                    <p class="text-xs text-slate-600 mt-0.5">
                                        Aktif 5 menit terakhir &amp; riwayat 24 jam terakhir.
                                    </p>
                                </div>
                                <div class="inline-flex items-center gap-1.5 text-slate-700 shrink-0" title="Jumlah pengguna sedang online">
                                    <Users class="w-4 h-4 text-emerald-600" aria-hidden="true" />
                                    <span class="text-sm font-bold text-slate-900 tabular-nums">{{ (platformStats?.online_users || []).length }}</span>
                                </div>
                            </div>

                            <div class="divide-y divide-slate-200 flex-1 max-h-[260px] overflow-y-auto">
                                <div>
                                    <div class="sticky top-0 z-10 px-5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                        <h3 class="text-[11px] font-bold uppercase tracking-wide text-slate-700">
                                            Sedang Online
                                        </h3>
                                        <span class="text-[11px] font-medium text-slate-500">
                                            {{ (platformStats?.online_users || []).length }} pengguna
                                        </span>
                                    </div>
                                    <div v-if="!(platformStats?.online_users || []).length" class="p-4 text-center text-xs text-slate-500">
                                        Belum ada pengguna terdeteksi online.
                                    </div>
                                    <div v-else class="divide-y divide-slate-100">
                                        <div
                                            v-for="ou in platformStats.online_users"
                                            :key="'online-' + ou.id"
                                            class="px-5 py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50/70"
                                        >
                                            <div class="flex items-center gap-2 min-w-0">
                                                <span class="h-2 w-2 rounded-full bg-emerald-600 shrink-0" title="Online"></span>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-semibold text-slate-900 truncate">
                                                        {{ ou.nama }}
                                                        <span v-if="ou.id === user?.id" class="ml-1 text-[10px] font-medium text-blue-600">(Anda)</span>
                                                    </p>
                                                    <p class="text-[11px] text-slate-500 truncate">
                                                        <span class="capitalize">{{ ou.role === 'administrator' ? 'Kepala SPPG' : ou.role }}</span>
                                                        <span v-if="ou.unit_nama"> · {{ ou.unit_nama }}</span>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <span class="block text-[11px] font-medium text-emerald-700">{{ ou.last_seen_human || 'Baru saja' }}</span>
                                                <span v-if="ou.last_seen_at" class="block text-[10px] text-slate-400">{{ ou.last_seen_at }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <div class="sticky top-0 z-10 px-5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                        <h3 class="text-[11px] font-bold uppercase tracking-wide text-slate-700">
                                            Terakhir Online
                                        </h3>
                                        <span class="text-[11px] font-medium text-slate-500">
                                            {{ (platformStats?.recent_online_users || []).length }} riwayat
                                        </span>
                                    </div>
                                    <div v-if="!(platformStats?.recent_online_users || []).length" class="p-4 text-center text-xs text-slate-500">
                                        Belum ada riwayat pengguna dalam 24 jam terakhir.
                                    </div>
                                    <div v-else class="divide-y divide-slate-100">
                                        <div
                                            v-for="ru in platformStats.recent_online_users"
                                            :key="'recent-' + ru.id"
                                            class="px-5 py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50/70"
                                        >
                                            <div class="flex items-center gap-2 min-w-0">
                                                <span class="h-2 w-2 rounded-full bg-slate-300 shrink-0" title="Offline"></span>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-semibold text-slate-900 truncate">{{ ru.nama }}</p>
                                                    <p class="text-[11px] text-slate-500 truncate">
                                                        <span class="capitalize">{{ ru.role === 'administrator' ? 'Kepala SPPG' : ru.role }}</span>
                                                        <span v-if="ru.unit_nama"> · {{ ru.unit_nama }}</span>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <span class="block text-[11px] font-medium text-slate-700">{{ ru.last_seen_human }}</span>
                                                <span v-if="ru.last_seen_at" class="block text-[10px] text-slate-400">{{ ru.last_seen_at }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </aside>
                </div>
            </div>

            <!-- Modal Atur Status SIPEGE (Aktif / Perbaikan) -->
            <Teleport to="body">
                <div
                    v-if="showMaintenanceModal"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 backdrop-blur-xs p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="modal-system-status-title"
                    @click.self="showMaintenanceModal = false"
                    @keydown.esc="showMaintenanceModal = false"
                >
                <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-lg overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-2">
                        <h3 id="modal-system-status-title" class="text-sm font-bold text-slate-900">
                            Atur Status Operasional SIPEGE
                        </h3>
                        <button
                            type="button"
                            @click="showMaintenanceModal = false"
                            aria-label="Tutup modal"
                            class="p-1 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 cursor-pointer"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="p-5 space-y-4">
                        <div class="grid grid-cols-2 gap-2.5">
                            <button
                                type="button"
                                @click="maintenanceModeDraft = 'active'"
                                :class="[
                                    'rounded-xl border p-3 text-left transition cursor-pointer',
                                    maintenanceModeDraft === 'active'
                                        ? 'border-emerald-600 bg-emerald-50/60 ring-2 ring-emerald-600/15'
                                        : 'border-slate-200 bg-white hover:border-slate-300',
                                ]"
                            >
                                <div class="flex items-center gap-2">
                                    <span class="h-2.5 w-2.5 rounded-full bg-emerald-600"></span>
                                    <span class="text-xs font-bold text-slate-900">Aktif</span>
                                </div>
                                <p class="mt-1 text-[11px] text-slate-600">
                                    SIPEGE berjalan normal untuk seluruh pengguna.
                                </p>
                            </button>

                            <button
                                type="button"
                                @click="maintenanceModeDraft = 'maintenance'"
                                :class="[
                                    'rounded-xl border p-3 text-left transition cursor-pointer',
                                    maintenanceModeDraft === 'maintenance'
                                        ? 'border-amber-600 bg-amber-50/60 ring-2 ring-amber-600/15'
                                        : 'border-slate-200 bg-white hover:border-slate-300',
                                ]"
                            >
                                <div class="flex items-center gap-2">
                                    <Wrench class="w-3.5 h-3.5 text-amber-600" aria-hidden="true" />
                                    <span class="text-xs font-bold text-slate-900">Perbaikan</span>
                                </div>
                                <p class="mt-1 text-[11px] text-slate-600">
                                    Pengguna selain Superadmin diarahkan ke halaman perbaikan.
                                </p>
                            </button>
                        </div>

                        <div v-if="maintenanceModeDraft === 'maintenance'" class="space-y-1.5">
                            <label for="maintenance-msg-input" class="block text-xs font-semibold text-slate-700">
                                Pesan Pemeliharaan untuk Pengguna
                            </label>
                            <textarea
                                id="maintenance-msg-input"
                                v-model="maintenanceMessageDraft"
                                rows="3"
                                maxlength="500"
                                placeholder="Contoh: Sistem sedang dalam pemeliharaan rutin..."
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                            ></textarea>
                        </div>
                    </div>

                    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="showMaintenanceModal = false"
                            class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-xs font-semibold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="submitSystemStatus()"
                            :disabled="isSavingMaintenance"
                            class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer disabled:opacity-50"
                        >
                            {{ isSavingMaintenance ? "Menyimpan..." : "Simpan Status" }}
                        </button>
                    </div>
                </div>
                </div>
            </Teleport>
        </template>

        <template v-else>
        <DashboardHeroBanner
            :user="user"
            :unit-sppg="unitSppg"
            :full-name="fullName"
            :status-variant="statusVariant"
            :pengawas-gizi="pengawasGizi"
            :pengawas-keuangan="pengawasKeuangan"
            :kelompok-list="kelompokList"
            :total-penyaluran-mbg="totalPenyaluranMbg"
        />

        <Deferred :data="['kelompokList', 'pengawasGizi', 'pengawasKeuangan', 'keuanganSummary']">
            <template #fallback>
                <DashboardSkeleton :active-tab="activeTab" hide-header />
            </template>

            <div class="space-y-6">
        <DashboardKeuanganSummaryBar
            :summary="keuanganSummary"
        />

        <DashboardNavTabs
            v-model:activeTab="activeTab"
            :is-perseorangan="unitSppg?.jenis_legalitas === 'Perseorangan'"
            @tab-change="switchTab"
        />

        <DashboardUnitTab
            v-show="activeTab === 'overview' && can('dashboard', 'tab_overview')"
            :unit-sppg="unitSppg"
        />

        <DashboardYayasanTab
            v-show="activeTab === 'yayasan' && can('dashboard', 'tab_yayasan') && unitSppg?.jenis_legalitas !== 'Perseorangan'"
            :unit-sppg="unitSppg"
        />

        <DashboardMitraTab
            v-show="activeTab === 'mitra' && can('dashboard', 'tab_mitra')"
            :unit-sppg="unitSppg"
        />

        <DashboardProfileTab
            v-show="activeTab === 'profile' && can('dashboard', 'tab_profile')"
            :user="user"
            :full-name="fullName"
            :user-initials="userInitials"
            :domisili-full-address="domisiliFullAddress"
        />

        <DashboardPengawasTab
            v-show="activeTab === 'pengawas_gizi' && can('dashboard', 'tab_pengawas_gizi')"
            title="Pengawas Gizi"
            role="Pengawas Gizi"
            type="gizi"
            :petugas="pengawasGizi"
            :unit-sppg="unitSppg"
        />

        <DashboardPengawasTab
            v-show="activeTab === 'pengawas_keuangan' && can('dashboard', 'tab_pengawas_keuangan')"
            title="Pengawas Keuangan"
            role="Pengawas Keuangan"
            type="keuangan"
            :petugas="pengawasKeuangan"
            :unit-sppg="unitSppg"
        />

        <DashboardMapTab
            v-show="activeTab === 'maps' && can('dashboard', 'tab_maps')"
            ref="mapTabRef"
            :user="user"
            :unit-sppg="unitSppg"
            :kelompok-list="kelompokList"
            :full-name="fullName"
            :domisili-full-address="domisiliFullAddress"
            :unit-full-address="unitFullAddress"
        />
            </div>
        </Deferred>

        <DashboardSuccessModal
            :show="showSuccessModal"
            :user="user"
            :unit-sppg="unitSppg"
            :message="successMessage"
            @close="showSuccessModal = false"
        />
        </template>
    </AppLayout>
</template>
