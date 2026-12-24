<script setup>
import { ref, watch } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import {
    Building2,
    Search,
    Users,
    MapPin,
    HardDrive,
    Edit3,
    RefreshCw,
    Trash2,
    UserCheck,
    KeyRound,
    AlertTriangle,
    X,
    ClipboardList,
    Mail,
    Copy,
    Check,
    ShieldCheck,
    RotateCcw,
} from "lucide-vue-next";

const props = defineProps({
    units: {
        type: Object,
        default: () => ({ data: [], links: [], from: 0, to: 0, total: 0 }),
    },
    stats: {
        type: Object,
        default: () => ({}),
    },
    statusOptions: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: "", status: "all" }),
    },
});

const search = ref(props.filters?.search || "");
const statusFilter = ref(props.filters?.status || "all");

const deleteTarget = ref(null);
const deleteConfirmCode = ref("");
const deleting = ref(false);
const actionLoadingId = ref(null);
const copiedUnitId = ref(null);

let searchDebounceTimer = null;
watch(search, (newVal) => {
    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        if ((newVal || "") !== (props.filters?.search || "")) {
            applyFilter();
        }
    }, 380);
});

function applyFilter() {
    router.get(
        route("admin.sppg.index"),
        {
            search: search.value.trim() || undefined,
            status: statusFilter.value !== "all" ? statusFilter.value : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function resetFilter() {
    clearTimeout(searchDebounceTimer);
    search.value = "";
    statusFilter.value = "all";
    applyFilter();
}

function copyUnitCode(idSppg) {
    if (!idSppg || typeof navigator === "undefined" || !navigator.clipboard) return;
    navigator.clipboard.writeText(String(idSppg)).then(() => {
        copiedUnitId.value = idSppg;
        setTimeout(() => {
            if (copiedUnitId.value === idSppg) copiedUnitId.value = null;
        }, 1600);
    });
}

function syncKepalaSppg(unit) {
    actionLoadingId.value = `sync-${unit.id}`;
    router.post(
        route("admin.sppg.sync-kepala-sppg", unit.uuid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                actionLoadingId.value = null;
            },
        }
    );
}

function regenerateTokens(unit) {
    actionLoadingId.value = `token-${unit.id}`;
    router.post(
        route("admin.sppg.regenerate-tokens", unit.uuid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                actionLoadingId.value = null;
            },
        }
    );
}

function openDeleteModal(unit) {
    deleteTarget.value = unit;
    deleteConfirmCode.value = "";
}

function submitDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(route("admin.sppg.destroy", deleteTarget.value.uuid), {
        data: { confirm_id_sppg: deleteConfirmCode.value },
        preserveScroll: true,
        onSuccess: () => {
            deleteTarget.value = null;
            deleteConfirmCode.value = "";
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
}

function statusBadgeClass(status) {
    const s = String(status || "").toLowerCase();
    if (s === "operasional") return "bg-emerald-50 text-emerald-700 border-emerald-200/90";
    if (s.includes("belum")) return "bg-slate-100 text-slate-700 border-slate-200";
    if (s.includes("suspend")) return "bg-amber-50 text-amber-800 border-amber-200/90";
    return "bg-rose-50 text-rose-700 border-rose-200/90";
}

function statusDotClass(status) {
    const s = String(status || "").toLowerCase();
    if (s === "operasional") return "bg-emerald-500";
    if (s.includes("belum")) return "bg-slate-400";
    if (s.includes("suspend")) return "bg-amber-500";
    return "bg-rose-500";
}

function formatPaketLabel(paket) {
    const map = {
        free: "Free Trial",
        basic: "Basic",
        standart: "Standart",
        pro: "Pro",
    };
    return map[String(paket || "free").toLowerCase()] || String(paket || "Free");
}

function formatPembayaranLabel(status) {
    const map = {
        lunas: "Lunas",
        menunggu_pembayaran: "Menunggu Verifikasi",
        belum_bayar: "Belum Bayar",
    };
    return map[String(status || "").toLowerCase()] || "Belum Bayar";
}

function pembayaranBadgeClass(status) {
    const s = String(status || "").toLowerCase();
    if (s === "lunas") return "bg-emerald-50 text-emerald-700 border-emerald-200";
    if (s === "menunggu_pembayaran") return "bg-amber-50 text-amber-800 border-amber-200";
    return "bg-rose-50 text-rose-700 border-rose-200";
}
</script>

<template>
    <Head title="Kelola SPPG - SIPEGE" />

    <AppLayout
        title="Kelola SPPG"
        subtitle="Pusat kendali Superadmin untuk memantau dan mengelola seluruh Unit SPPG di platform SIPEGE"
    >
        <div class="space-y-5 pb-16">
            <!-- Header Bar (Seragam dengan Pengguna & Paket Langganan) -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-4 sm:p-5 rounded-xl border border-slate-200 shadow-2xs">
                <div class="flex items-start sm:items-center gap-3.5">
                    <div class="h-11 w-11 rounded-xl bg-sky-50 border border-sky-200 text-sky-600 flex items-center justify-center shrink-0">
                        <Building2 class="w-5 h-5" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">
                                Kelola SPPG
                            </h1>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                <ShieldCheck class="w-3 h-3" />
                                Superadmin
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Pantau operasional seluruh Unit SPPG, pemilik unit, statistik petugas &amp; KPM, kuota penyimpanan, serta rotasi token darurat.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="applyFilter"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                    >
                        <RefreshCw class="w-3.5 h-3.5 text-slate-500" />
                        <span>Segarkan</span>
                    </button>
                </div>
            </div>

            <!-- 5 Summary Statistic Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-2.5 sm:gap-3.5">
                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-sky-50 text-sky-600 shrink-0">
                        <Building2 class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Unit SPPG</p>
                        <p class="text-lg sm:text-xl font-extrabold text-slate-900 leading-tight tabular-nums">{{ stats.total_units ?? 0 }}</p>
                        <p class="text-[10.5px] text-emerald-700 font-semibold truncate">{{ stats.operasional ?? 0 }} operasional</p>
                    </div>
                </div>

                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-indigo-50 text-indigo-600 shrink-0">
                        <Users class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Petugas</p>
                        <p class="text-lg sm:text-xl font-extrabold text-indigo-700 leading-tight tabular-nums">{{ stats.total_petugas ?? 0 }}</p>
                        <p class="text-[10.5px] text-slate-500 truncate">{{ stats.total_users ?? 0 }} akun pengguna</p>
                    </div>
                </div>

                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-amber-50 text-amber-600 shrink-0">
                        <MapPin class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Titik KPM</p>
                        <p class="text-lg sm:text-xl font-extrabold text-amber-700 leading-tight tabular-nums">{{ stats.total_kpm ?? 0 }}</p>
                        <p class="text-[10.5px] text-slate-500 truncate">kelompok penerima</p>
                    </div>
                </div>

                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-emerald-50 text-emerald-600 shrink-0">
                        <ClipboardList class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Work Order</p>
                        <p class="text-lg sm:text-xl font-extrabold text-emerald-700 leading-tight tabular-nums">{{ stats.total_work_orders ?? 0 }}</p>
                        <p class="text-[10.5px] text-slate-500 truncate">lintas semua unit</p>
                    </div>
                </div>

                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3 col-span-2 lg:col-span-1">
                    <div class="p-2.5 rounded-lg bg-rose-50 text-rose-600 shrink-0">
                        <HardDrive class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Penyimpanan</p>
                        <p class="text-base sm:text-lg font-extrabold text-slate-900 leading-tight tabular-nums">{{ stats.total_storage_human ?? '0 B' }}</p>
                        <p class="text-[10.5px] text-slate-500 truncate">berkas &amp; cadangan</p>
                    </div>
                </div>
            </div>

            <!-- Filter & Search Bar -->
            <div class="bg-white rounded-xl border border-slate-200 p-3.5 sm:p-4 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="relative flex-1 max-w-xl">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari nama SPPG, ID/kode, yayasan, daerah, atau email pemilik..."
                        @keyup.enter="applyFilter"
                        class="w-full pl-10 pr-9 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                    />
                    <button
                        v-if="search"
                        type="button"
                        @click="search = ''; applyFilter()"
                        aria-label="Hapus kata kunci pencarian"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <select
                        v-model="statusFilter"
                        @change="applyFilter"
                        class="px-3 py-2 rounded-xl border border-slate-200 text-xs bg-white text-slate-700 font-semibold focus:outline-none focus:ring-2 focus:ring-primary/20"
                    >
                        <option value="all">Semua Status Unit</option>
                        <option value="Operasional">Operasional</option>
                        <option value="Belum Operasional">Belum Operasional</option>
                        <option value="Suspend">Semua Status Suspend</option>
                        <option value="Suspend Ringan">Suspend Ringan</option>
                        <option value="Suspend Sedang">Suspend Sedang</option>
                        <option value="Suspend Berat">Suspend Berat</option>
                        <option value="Suspend Permanen">Suspend Permanen</option>
                    </select>

                    <button
                        type="button"
                        @click="applyFilter"
                        class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition-colors cursor-pointer"
                    >
                        Cari
                    </button>

                    <button
                        v-if="filters.search || filters.status !== 'all'"
                        type="button"
                        @click="resetFilter"
                        class="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                    >
                        <RotateCcw class="w-3.5 h-3.5" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- Table Container -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/90 text-[10.5px] font-bold uppercase tracking-wider text-slate-500">
                                <th class="px-4 py-3.5 min-w-[240px]">Unit SPPG</th>
                                <th class="px-4 py-3.5 min-w-[210px]">Pemilik / Admin Unit</th>
                                <th class="px-4 py-3.5 min-w-[165px]">Wilayah</th>
                                <th class="px-4 py-3.5 min-w-[205px]">Data &amp; Kuota</th>
                                <th class="px-4 py-3.5 min-w-[130px]">Status</th>
                                <th class="px-4 py-3.5 text-right min-w-[270px]">Aksi Superadmin</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <tr v-if="!units.data || units.data.length === 0">
                                <td colspan="6" class="px-6 py-14 text-center">
                                    <div class="max-w-xs mx-auto space-y-1.5">
                                        <Building2 class="w-8 h-8 text-slate-300 mx-auto" />
                                        <p class="font-bold text-slate-700 text-sm">Unit SPPG tidak ditemukan</p>
                                        <p class="text-xs text-slate-500">Tidak ada Unit SPPG yang cocok dengan pencarian atau filter status saat ini.</p>
                                    </div>
                                </td>
                            </tr>

                            <tr
                                v-for="u in units.data"
                                :key="u.id"
                                class="hover:bg-slate-50/80 transition-colors"
                            >
                                <!-- Unit Info -->
                                <td class="px-4 py-3.5 align-top">
                                    <Link
                                        :href="route('admin.sppg.show', u.uuid)"
                                        class="font-bold text-slate-900 hover:text-blue-700 text-sm leading-snug inline-block transition-colors"
                                    >
                                        {{ u.nama }}
                                    </Link>
                                    <div class="flex items-center gap-1.5 mt-1.5 flex-wrap text-[11px]">
                                        <button
                                            type="button"
                                            @click="copyUnitCode(u.id_sppg)"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200/80 font-mono text-slate-700 font-semibold transition-colors cursor-pointer"
                                            title="Salin ID SPPG"
                                        >
                                            <span>{{ u.id_sppg }}</span>
                                            <Check v-if="copiedUnitId === u.id_sppg" class="w-3 h-3 text-emerald-600" />
                                            <Copy v-else class="w-3 h-3 text-slate-400" />
                                        </button>
                                        <span v-if="u.kode_sppg" class="px-1.5 py-0.5 rounded bg-slate-50 border border-slate-200/70 font-mono text-[10.5px] text-slate-600">
                                            {{ u.kode_sppg }}
                                        </span>
                                    </div>
                                    <div v-if="u.nama_yayasan || u.email" class="mt-1.5 space-y-0.5 text-[11px] text-slate-500">
                                        <div v-if="u.nama_yayasan" class="truncate max-w-[260px]" :title="u.nama_yayasan">
                                            Mitra: <span class="text-slate-700 font-medium">{{ u.nama_yayasan }}</span>
                                        </div>
                                        <div v-if="u.email" class="flex items-center gap-1 text-slate-500">
                                            <Mail class="w-3 h-3 shrink-0" />
                                            <span class="truncate max-w-[240px]">{{ u.email }}</span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Pemilik -->
                                <td class="px-4 py-3.5 align-top">
                                    <template v-if="u.user">
                                        <div class="font-bold text-slate-800 leading-snug">{{ u.user.nama }}</div>
                                        <div class="text-[11px] text-slate-500 mt-0.5 break-all">{{ u.user.email }}</div>
                                        <div class="flex items-center gap-1.5 mt-2 flex-wrap">
                                            <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200/70 text-[10px] font-bold">
                                                {{ formatPaketLabel(u.user.paket_langganan) }}
                                            </span>
                                            <span
                                                class="px-2 py-0.5 rounded-md text-[10px] font-bold border"
                                                :class="pembayaranBadgeClass(u.user.status_pembayaran)"
                                            >
                                                {{ formatPembayaranLabel(u.user.status_pembayaran) }}
                                            </span>
                                        </div>
                                    </template>
                                    <span v-else class="text-slate-400 italic">Belum ada pemilik</span>
                                </td>

                                <!-- Wilayah -->
                                <td class="px-4 py-3.5 align-top">
                                    <div class="font-semibold text-slate-800">{{ u.kabupaten || "-" }}, {{ u.provinsi || "-" }}</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        Kec. {{ u.kecamatan || "-" }}
                                    </div>
                                    <div class="text-[11px] text-slate-500">
                                        Desa {{ u.desa_kelurahan || "-" }}
                                    </div>
                                </td>

                                <!-- Kuota & Data -->
                                <td class="px-4 py-3.5 align-top">
                                    <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                        <div class="px-2 py-1 rounded-lg bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-1">
                                            <span class="text-slate-500">Akun</span>
                                            <strong class="text-slate-900 tabular-nums">{{ u.users_count ?? 0 }}</strong>
                                        </div>
                                        <div class="px-2 py-1 rounded-lg bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-1">
                                            <span class="text-slate-500">Petugas</span>
                                            <strong class="text-slate-900 tabular-nums">{{ u.petugas_count ?? 0 }}</strong>
                                        </div>
                                        <div class="px-2 py-1 rounded-lg bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-1">
                                            <span class="text-slate-500">KPM</span>
                                            <strong class="text-slate-900 tabular-nums">{{ u.kpm_count ?? 0 }}</strong>
                                        </div>
                                        <div class="px-2 py-1 rounded-lg bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-1">
                                            <span class="text-slate-500">WO</span>
                                            <strong class="text-slate-900 tabular-nums">{{ u.work_orders_count ?? 0 }}</strong>
                                        </div>
                                        <div class="px-2 py-1 rounded-lg bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-1">
                                            <span class="text-slate-500">Supplier</span>
                                            <strong class="text-slate-900 tabular-nums">{{ u.suppliers_count ?? 0 }}</strong>
                                        </div>
                                        <div class="px-2 py-1 rounded-lg bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-1">
                                            <span class="text-slate-500">Disk</span>
                                            <strong class="text-slate-900 tabular-nums truncate">{{ u.storage_human || "0 B" }}</strong>
                                        </div>
                                    </div>
                                </td>

                                <!-- Status -->
                                <td class="px-4 py-3.5 align-top">
                                    <span
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold border whitespace-nowrap"
                                        :class="statusBadgeClass(u.status)"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="statusDotClass(u.status)"></span>
                                        <span>{{ u.status || "Operasional" }}</span>
                                    </span>
                                </td>

                                <!-- Actions -->
                                <td class="px-4 py-3.5 align-top">
                                    <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                        <Link
                                            :href="route('admin.sppg.show', u.uuid)"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-800 font-semibold transition-colors"
                                            title="Kelola unit, Kepala SPPG, Pengawas Gizi/Keuangan &amp; Peta"
                                        >
                                            <Edit3 class="w-3.5 h-3.5 text-blue-700" />
                                            <span>Kelola</span>
                                        </Link>
                                        <button
                                            type="button"
                                            @click="syncKepalaSppg(u)"
                                            :disabled="actionLoadingId === `sync-${u.id}`"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-700 font-semibold transition-colors cursor-pointer disabled:opacity-50"
                                            title="Sinkronkan baris Petugas Kepala SPPG dari pemilik"
                                        >
                                            <UserCheck class="w-3.5 h-3.5" />
                                            <span>Sync KSPPG</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="regenerateTokens(u)"
                                            :disabled="actionLoadingId === `token-${u.id}`"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800 font-semibold transition-colors cursor-pointer disabled:opacity-50"
                                            title="Rotasi token link publik unit"
                                        >
                                            <KeyRound class="w-3.5 h-3.5" />
                                            <span>Token</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="openDeleteModal(u)"
                                            class="inline-flex items-center justify-center p-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 transition-colors cursor-pointer"
                                            title="Hapus Unit SPPG"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="units.links && units.links.length > 3" class="px-4 py-3 border-t border-slate-100 bg-slate-50/50 flex items-center justify-between gap-2 flex-wrap">
                    <span class="text-xs text-slate-600 font-medium">
                        Menampilkan {{ units.from || 0 }}–{{ units.to || 0 }} dari {{ units.total || 0 }} Unit SPPG
                    </span>
                    <div class="flex items-center gap-1 flex-wrap">
                        <button
                            v-for="(link, idx) in units.links"
                            :key="idx"
                            type="button"
                            :disabled="!link.url"
                            @click="link.url && router.visit(link.url, { preserveState: true, preserveScroll: true })"
                            v-html="link.label"
                            class="px-2.5 py-1 rounded-lg text-xs border transition-colors"
                            :class="[
                                link.active ? 'bg-slate-900 text-white border-slate-900 font-bold' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                                !link.url ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer',
                            ]"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <Teleport to="body">
            <div
                v-if="deleteTarget"
                role="dialog"
                aria-modal="true"
                class="fixed inset-0 z-[99990] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-[2px]"
                @click.self="deleteTarget = null"
            >
                <div class="w-full max-w-md bg-white rounded-2xl border border-rose-200 p-6 shadow-2xl space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="p-2.5 rounded-xl bg-rose-100 text-rose-700 shrink-0">
                            <AlertTriangle class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Hapus Unit SPPG Permanen?</h3>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                Unit <strong>{{ deleteTarget.nama }}</strong> beserta seluruh relasi data operasionalnya akan dihapus. Ketik ID SPPG <strong class="font-mono text-rose-700">{{ deleteTarget.id_sppg }}</strong> untuk konfirmasi.
                            </p>
                        </div>
                    </div>
                    <input
                        v-model="deleteConfirmCode"
                        type="text"
                        placeholder="Ketik ID SPPG di sini..."
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono uppercase"
                    />
                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                        <button type="button" @click="deleteTarget = null" class="w-full sm:w-auto px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 cursor-pointer">
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="submitDelete"
                            :disabled="deleting || deleteConfirmCode.toUpperCase() !== String(deleteTarget.id_sppg).toUpperCase()"
                            class="w-full sm:w-auto px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-40"
                        >
                            {{ deleting ? "Menghapus..." : "Hapus Permanen" }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
