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
        only: ["platformStats"],
        preserveScroll: true,
        onFinish: () => {
            isRefreshingStats.value = false;
        },
    });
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

const filteredPlatformUnits = computed(() => {
    const list = props.platformStats?.recent_units || [];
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
                u.nama_yayasan,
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
                </header>

                <section
                    aria-label="Filter dan Indikator Platform"
                    class="bg-white border border-slate-200 rounded-xl grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 lg:divide-x divide-slate-200 overflow-hidden"
                >
                    <button
                        type="button"
                        @click="toggleUnitFilter('Operasional')"
                        :aria-pressed="unitStatusFilter === 'Operasional'"
                        class="p-4 sm:p-5 text-left transition-colors cursor-pointer hover:bg-slate-50"
                        :class="unitStatusFilter === 'Operasional' ? 'bg-blue-50/60 ring-1 ring-inset ring-blue-600/30' : ''"
                    >
                        <p class="text-xs font-semibold text-slate-700">Unit Operasional</p>
                        <p class="text-2xl font-bold font-mono tabular-nums text-emerald-800 mt-1.5">
                            {{ platformStats?.operasional_units ?? 0 }}
                            <span class="text-xs font-sans font-semibold text-slate-600">/ {{ platformStats?.total_units ?? 0 }} unit</span>
                        </p>
                        <p class="text-xs text-slate-600 mt-1">
                            {{ unitStatusFilter === 'Operasional' ? 'Filter aktif (klik untuk reset)' : 'Klik untuk saring unit aktif' }}
                        </p>
                    </button>

                    <button
                        type="button"
                        @click="toggleUnitFilter('Belum Operasional')"
                        :aria-pressed="unitStatusFilter === 'Belum Operasional'"
                        class="p-4 sm:p-5 text-left transition-colors cursor-pointer hover:bg-slate-50"
                        :class="unitStatusFilter === 'Belum Operasional' ? 'bg-blue-50/60 ring-1 ring-inset ring-blue-600/30' : ''"
                    >
                        <p class="text-xs font-semibold text-slate-700">Belum Operasional</p>
                        <p class="text-2xl font-bold font-mono tabular-nums text-slate-900 mt-1.5">
                            {{ platformStats?.belum_operasional_units ?? 0 }}
                            <span
                                v-if="(platformStats?.suspend_units ?? 0) > 0"
                                class="text-xs font-sans font-semibold text-amber-800"
                            >
                                (+{{ platformStats.suspend_units }} suspend)
                            </span>
                        </p>
                        <p class="text-xs text-slate-600 mt-1">
                            {{ unitStatusFilter === 'Belum Operasional' ? 'Filter aktif (klik untuk reset)' : 'Klik untuk saring unit menunggu' }}
                        </p>
                    </button>

                    <div class="p-4 sm:p-5">
                        <p class="text-xs font-semibold text-slate-700">Verifikasi Pembayaran</p>
                        <p
                            class="text-2xl font-bold font-mono tabular-nums mt-1.5"
                            :class="(platformStats?.pending_subscriptions ?? 0) > 0 ? 'text-amber-800' : 'text-slate-900'"
                        >
                            {{ platformStats?.pending_subscriptions ?? 0 }}
                        </p>
                        <p class="text-xs text-slate-600 mt-1">
                            {{ (platformStats?.pending_subscriptions ?? 0) > 0 ? 'Lihat daftar di panel kanan' : 'Tidak ada antrean tertunda' }}
                        </p>
                    </div>

                    <div class="p-4 sm:p-5">
                        <p class="text-xs font-semibold text-slate-700">Aktivitas &amp; Penyimpanan</p>
                        <p class="text-2xl font-bold font-mono tabular-nums text-slate-900 mt-1.5">
                            {{ platformStats?.total_work_orders ?? 0 }}
                            <span class="text-xs font-sans font-semibold text-slate-600">WO</span>
                        </p>
                        <p class="text-xs text-slate-600 mt-1">
                            {{ platformStats?.total_petugas ?? 0 }} petugas · {{ platformStats?.total_kpm ?? 0 }} KPM · {{ platformStats?.storage_human ?? '0 B' }}
                        </p>
                    </div>
                </section>

                <!-- Baris Utama: Peta Sebaran (8 Kolom, Tinggi Penuh) + Ringkasan Antrean & Paket (4 Kolom) -->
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
                                    class="px-2 py-0.5 rounded-md text-xs font-bold font-mono bg-amber-100 text-amber-900 border border-amber-200"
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

                        <section class="bg-white border border-slate-200 rounded-xl p-5 space-y-4 flex-1">
                            <div>
                                <h2 class="text-sm font-bold text-slate-900">
                                    Kesiapan Unit &amp; Sebaran Paket
                                </h2>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Proporsi status operasional dan langganan pengguna aktif.
                                </p>
                            </div>

                            <div class="space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-semibold text-slate-700">Unit Siap Operasional</span>
                                    <span class="font-mono font-bold text-slate-900">{{ unitReadinessSegments.operasionalPct }}%</span>
                                </div>
                                <div class="h-2.5 w-full rounded-md bg-slate-100 overflow-hidden flex border border-slate-200">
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
                                <div class="grid grid-cols-3 gap-2 pt-1 text-[11px]">
                                    <div v-for="seg in unitReadinessSegments.items" :key="seg.key">
                                        <span class="text-slate-600 block truncate">{{ seg.label }}</span>
                                        <span class="font-mono font-bold text-slate-900">{{ seg.count }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="pt-3 border-t border-slate-200 space-y-2">
                                <p class="text-xs font-semibold text-slate-700">
                                    Distribusi Paket Pengguna ({{ paketDistribution.total }} akun)
                                </p>
                                <div class="space-y-1.5">
                                    <div v-for="pk in paketDistribution.rows" :key="pk.key" class="space-y-1">
                                        <div class="flex items-center justify-between text-[11px]">
                                            <span class="font-medium text-slate-800">{{ pk.label }}</span>
                                            <span class="font-mono text-slate-700">{{ pk.count }} ({{ pk.pct }}%)</span>
                                        </div>
                                        <div class="h-1.5 w-full rounded bg-slate-100 overflow-hidden">
                                            <div
                                                class="h-full bg-blue-600 transition-all duration-300"
                                                :style="{ width: pk.pct + '%' }"
                                            ></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </aside>
                </div>

                <!-- Baris Bawah: Direktori Unit SPPG (Lebar Penuh, Tanpa Whitespace Kosong) -->
                <section class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                        <div class="px-5 py-4 border-b border-slate-200 space-y-3">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-sm sm:text-base font-bold text-slate-900">
                                        Direktori Unit SPPG
                                    </h2>
                                    <p class="text-xs text-slate-600 mt-0.5">
                                        Klik baris unit untuk memeriksa ringkasan personel, work order, dan status pemilik.
                                    </p>
                                </div>
                                <div class="relative w-full sm:w-64">
                                    <Search class="w-4 h-4 text-slate-600 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                                    <input
                                        v-model="unitSearch"
                                        type="text"
                                        aria-label="Cari unit SPPG"
                                        placeholder="Cari nama, ID, atau pemilik..."
                                        class="w-full min-h-[40px] pl-9 pr-8 py-1.5 rounded-lg border border-slate-300 text-xs text-slate-900 placeholder:text-slate-600 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                                    />
                                    <button
                                        v-if="unitSearch"
                                        type="button"
                                        @click="unitSearch = ''"
                                        aria-label="Bersihkan pencarian unit"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded text-slate-600 hover:text-slate-900 cursor-pointer"
                                    >
                                        <X class="w-3.5 h-3.5" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Saring status unit">
                                <button
                                    v-for="tabOpt in [
                                        { key: 'all', label: 'Semua', count: platformStats?.total_units ?? 0 },
                                        { key: 'Operasional', label: 'Operasional', count: platformStats?.operasional_units ?? 0 },
                                        { key: 'Belum Operasional', label: 'Belum Operasional', count: platformStats?.belum_operasional_units ?? 0 },
                                        { key: 'Suspend', label: 'Suspend', count: platformStats?.suspend_units ?? 0 },
                                    ]"
                                    :key="tabOpt.key"
                                    type="button"
                                    @click="unitStatusFilter = tabOpt.key"
                                    :aria-pressed="unitStatusFilter === tabOpt.key"
                                    class="inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer"
                                    :class="
                                        unitStatusFilter === tabOpt.key
                                            ? 'bg-blue-600 text-white border-blue-600'
                                            : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                    "
                                >
                                    <span>{{ tabOpt.label }}</span>
                                    <span
                                        class="font-mono text-[11px] px-1.5 py-0.5 rounded"
                                        :class="unitStatusFilter === tabOpt.key ? 'bg-blue-700 text-white' : 'bg-slate-100 text-slate-700'"
                                    >
                                        {{ tabOpt.count }}
                                    </span>
                                </button>
                            </div>
                        </div>

                        <div v-if="platformStats === null" class="p-6 text-sm text-slate-700">
                            Memuat direktori unit SPPG...
                        </div>

                        <div
                            v-else-if="!platformStats.recent_units || platformStats.recent_units.length === 0"
                            class="p-8 text-center"
                        >
                            <AlertCircle class="w-6 h-6 text-slate-600 mx-auto mb-2" aria-hidden="true" />
                            <p class="text-sm font-semibold text-slate-900">
                                Belum ada unit SPPG terdaftar
                            </p>
                            <p class="text-xs text-slate-600 mt-1">
                                Unit akan muncul di sini setelah pemilik SPPG menyelesaikan pendaftaran unit.
                            </p>
                        </div>

                        <div
                            v-else-if="filteredPlatformUnits.length === 0"
                            class="p-8 text-center"
                        >
                            <p class="text-sm font-semibold text-slate-900">
                                Tidak ada unit yang cocok dengan pencarian
                            </p>
                            <p class="text-xs text-slate-600 mt-1">
                                Ubah kata kunci atau kembalikan filter ke semua status.
                            </p>
                            <button
                                type="button"
                                @click="resetUnitFilters"
                                class="mt-3 inline-flex items-center justify-center min-h-[40px] px-4 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-800 cursor-pointer"
                            >
                                Reset Filter
                            </button>
                        </div>

                        <div v-else class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="border-b border-slate-200 bg-slate-50 text-slate-700">
                                        <th scope="col" class="py-2.5 px-4 font-semibold">Nama Unit &amp; ID</th>
                                        <th scope="col" class="py-2.5 px-4 font-semibold">Wilayah</th>
                                        <th scope="col" class="py-2.5 px-4 font-semibold">Pemilik</th>
                                        <th scope="col" class="py-2.5 px-4 font-semibold text-right">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <template v-for="u in filteredPlatformUnits" :key="u.id">
                                        <tr
                                            class="hover:bg-slate-50 transition-colors cursor-pointer"
                                            :class="expandedUnitId === u.id ? 'bg-slate-50' : ''"
                                            @click="toggleExpandUnit(u.id)"
                                        >
                                            <td class="py-3 px-4 align-top">
                                                <div class="flex items-start gap-2">
                                                    <button
                                                        type="button"
                                                        :aria-expanded="expandedUnitId === u.id"
                                                        :aria-label="`Tampilkan ringkasan ${u.nama}`"
                                                        @click.stop="toggleExpandUnit(u.id)"
                                                        class="mt-0.5 p-1 -ml-1 rounded text-slate-600 hover:bg-slate-200/70 cursor-pointer shrink-0"
                                                    >
                                                        <ChevronDown
                                                            class="w-3.5 h-3.5 transition-transform duration-150"
                                                            :class="expandedUnitId === u.id ? 'rotate-180 text-blue-700' : ''"
                                                            aria-hidden="true"
                                                        />
                                                    </button>
                                                    <div class="min-w-0">
                                                        <p class="font-semibold text-slate-900">{{ u.nama }}</p>
                                                        <p class="font-mono text-[11px] text-slate-600 mt-0.5">{{ u.id_sppg }}</p>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-3 px-4 text-slate-700 align-top">
                                                {{ [u.kabupaten, u.provinsi].filter(Boolean).join(", ") || "-" }}
                                            </td>
                                            <td class="py-3 px-4 text-slate-700 align-top">
                                                {{ u.user?.nama || "-" }}
                                            </td>
                                            <td class="py-3 px-4 text-right align-top whitespace-nowrap">
                                                <span
                                                    class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border"
                                                    :class="
                                                        u.status === 'Operasional'
                                                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                            : u.status?.startsWith('Suspend')
                                                              ? 'bg-amber-50 text-amber-800 border-amber-200'
                                                              : 'bg-slate-100 text-slate-800 border-slate-200'
                                                    "
                                                >
                                                    {{ u.status || "Belum Operasional" }}
                                                </span>
                                            </td>
                                        </tr>
                                        <tr v-if="expandedUnitId === u.id" class="bg-slate-50/90">
                                            <td colspan="4" class="px-4 sm:px-5 py-3.5 border-t border-slate-200">
                                                <div class="sticky left-4 sm:static max-w-[calc(100vw-4rem)] sm:max-w-none flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                                    <div class="grid grid-cols-1 xs:grid-cols-2 sm:grid-cols-4 gap-x-5 gap-y-2 text-[11px] flex-1 min-w-0">
                                                        <div>
                                                            <span class="text-slate-600 block">Kode SPPG</span>
                                                            <span class="font-mono font-semibold text-slate-900">{{ u.kode_sppg || "-" }}</span>
                                                        </div>
                                                        <div>
                                                            <span class="text-slate-600 block">Yayasan / Mitra</span>
                                                            <span class="font-semibold text-slate-900">{{ u.nama_yayasan || "-" }}</span>
                                                        </div>
                                                        <div>
                                                            <span class="text-slate-600 block">Akun · Petugas · KPM</span>
                                                            <span class="font-mono font-semibold text-slate-900">
                                                                {{ u.users_count ?? 0 }} · {{ u.petugas_count ?? 0 }} · {{ u.kpm_count ?? 0 }}
                                                            </span>
                                                        </div>
                                                        <div>
                                                            <span class="text-slate-600 block">Work Order · Paket Pemilik</span>
                                                            <span class="font-semibold text-slate-900 capitalize">
                                                                {{ u.work_orders_count ?? 0 }} WO · {{ u.user?.paket_langganan || "-" }}
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <Link
                                                        :href="route('admin.sppg.index', { search: u.id_sppg })"
                                                        class="inline-flex items-center justify-center min-h-[38px] px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 text-xs font-semibold text-blue-700 shrink-0"
                                                    >
                                                        Buka Detail Unit
                                                    </Link>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </section>
            </div>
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
