<script setup>
import { ref, computed, nextTick } from "vue";
import { Deferred, Head, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import DataMasterSkeleton from "@/Components/Skeletons/DataMasterSkeleton.vue";
import DataMasterExcelModal from "@/Components/DataMasterExcelModal.vue";
import DataMasterExportDropdown from "@/Components/DataMasterExportDropdown.vue";
import { exportKategoriKpmPdf } from "@/Services/exportDataMasterPdfHelper";
import {
    Tag,
    Plus,
    RotateCcw,
    Search,
    Edit3,
    Trash2,
    X,
    AlertCircle,
    CheckCircle2,
    Loader2,
    Utensils,
    Wallet,
    Layers,
    Download,
    Upload,
} from "lucide-vue-next";
import { usePermissions } from "@/Services/permissions";
import { useToast } from "@/Services/toast";

const props = defineProps({
    kategoriList: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    unitSppg: { type: Object, default: null },
});

const { can } = usePermissions();
const toast = useToast();

const canCreate = computed(() => can("data_master", "create"));
const canUpdate = computed(() => can("data_master", "update"));
const canDelete = computed(() => can("data_master", "delete"));
const canExport = computed(() => can("data_master", "export"));
const canImport = computed(() => can("data_master", "import"));

const isImportExcelOpen = ref(false);
const isExportingPdf = ref(false);
async function handleExportKategoriPdf() {
    if (isExportingPdf.value) return;
    isExportingPdf.value = true;
    try {
        await exportKategoriKpmPdf(props.kategoriList, props.unitSppg);
    } finally {
        isExportingPdf.value = false;
    }
}

const searchQuery = ref("");
const porsiFilter = ref("semua"); // 'semua' | 'Porsi Kecil' | 'Porsi Besar' | 'Khusus'
const paguFilter = ref("semua"); // 'semua' | '8000' | '10000'
const statusFilter = ref("semua"); // 'semua' | 'Aktif' | 'Nonaktif'

const isModalOpen = ref(false);
const isEditing = ref(false);
const editingId = ref(null);
const namaInputRef = ref(null);

const isResetModalOpen = ref(false);
const isResetting = ref(false);

const isDeleteModalOpen = ref(false);
const deletingItem = ref(null);
const isDeleting = ref(false);

const togglingStatusId = ref(null);
const actionError = ref("");

const form = useForm({
    nama: "",
    pagu_per_porsi: 10000,
    jenis_porsi: "Porsi Besar",
    keterangan: "",
    status: "Aktif",
});

function formatRupiah(val) {
    const n = Number(val) || 0;
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(n);
}

const porsiCounts = computed(() => {
    const list = props.kategoriList || [];
    return {
        semua: list.length,
        kecil: list.filter((k) => (k.jenis_porsi || "Porsi Besar") === "Porsi Kecil").length,
        besar: list.filter((k) => (k.jenis_porsi || "Porsi Besar") === "Porsi Besar").length,
        khusus: list.filter((k) => (k.jenis_porsi || "Porsi Besar") === "Khusus").length,
    };
});

const hasActiveFilter = computed(
    () =>
        searchQuery.value.trim() !== "" ||
        porsiFilter.value !== "semua" ||
        paguFilter.value !== "semua" ||
        statusFilter.value !== "semua",
);

const filteredKategori = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return (props.kategoriList || []).filter((k) => {
        if (porsiFilter.value !== "semua" && (k.jenis_porsi || "Porsi Besar") !== porsiFilter.value) {
            return false;
        }
        if (paguFilter.value !== "semua" && Number(k.pagu_per_porsi) !== Number(paguFilter.value)) {
            return false;
        }
        if (statusFilter.value !== "semua" && (k.status || "Aktif") !== statusFilter.value) {
            return false;
        }
        if (!q) return true;
        return (
            String(k.nama || "").toLowerCase().includes(q) ||
            String(k.pagu_per_porsi || "").includes(q) ||
            String(k.keterangan || "").toLowerCase().includes(q)
        );
    });
});

function resetFilters() {
    searchQuery.value = "";
    porsiFilter.value = "semua";
    paguFilter.value = "semua";
    statusFilter.value = "semua";
}

function togglePaguCard(targetPagu) {
    if (paguFilter.value === targetPagu) {
        paguFilter.value = "semua";
        return;
    }
    paguFilter.value = targetPagu;
    porsiFilter.value = "semua";
}

function toggleStatusCard() {
    statusFilter.value = statusFilter.value === "Aktif" ? "semua" : "Aktif";
}

function getPaguBadgeClass(pagu) {
    const n = Number(pagu);
    if (n === 8000) {
        return "bg-emerald-50 text-emerald-700";
    }
    if (n === 10000) {
        return "bg-blue-50 text-blue-700";
    }
    return "bg-amber-50 text-amber-800";
}

function resolveRouteName(primary, fallback) {
    return route().has(primary) ? primary : fallback;
}

function openAddModal() {
    actionError.value = "";
    isEditing.value = false;
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.pagu_per_porsi = 10000;
    form.jenis_porsi = "Porsi Besar";
    form.status = "Aktif";
    isModalOpen.value = true;
    nextTick(() => namaInputRef.value?.focus());
}

function openEditModal(item) {
    actionError.value = "";
    isEditing.value = true;
    editingId.value = item.id;
    form.clearErrors();
    form.nama = item.nama;
    form.pagu_per_porsi = item.pagu_per_porsi;
    form.jenis_porsi = item.jenis_porsi || "Porsi Besar";
    form.keterangan = item.keterangan || "";
    form.status = item.status || "Aktif";
    isModalOpen.value = true;
    nextTick(() => namaInputRef.value?.focus());
}

function closeModal() {
    isModalOpen.value = false;
    isEditing.value = false;
    editingId.value = null;
    form.reset();
    form.clearErrors();
}

function submitForm() {
    const updateRouteName = resolveRouteName("penerima-manfaat.kategori-kpm.update", "pengaturan.kategori-kpm.update");
    const storeRouteName = resolveRouteName("penerima-manfaat.kategori-kpm.store", "pengaturan.kategori-kpm.store");

    if (isEditing.value) {
        form.put(route(updateRouteName, editingId.value), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
            onError: (errs) => {
                const msg = Object.values(errs || {})[0];
                if (msg) toast.error(String(msg));
            },
        });
    } else {
        form.post(route(storeRouteName), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
            onError: (errs) => {
                const msg = Object.values(errs || {})[0];
                if (msg) toast.error(String(msg));
            },
        });
    }
}

function toggleItemStatus(item) {
    if (!canUpdate.value || togglingStatusId.value === item.id) return;
    togglingStatusId.value = item.id;
    const nextStatus = item.status === "Aktif" ? "Nonaktif" : "Aktif";
    const updateRouteName = resolveRouteName("penerima-manfaat.kategori-kpm.update", "pengaturan.kategori-kpm.update");

    router.put(
        route(updateRouteName, item.id),
        {
            nama: item.nama,
            pagu_per_porsi: item.pagu_per_porsi,
            jenis_porsi: item.jenis_porsi || "Porsi Besar",
            keterangan: item.keterangan || "",
            status: nextStatus,
        },
        {
            preserveScroll: true,
            onError: () => {
                toast.error("Gagal mengubah status kategori KPM.");
            },
            onFinish: () => {
                togglingStatusId.value = null;
            },
        },
    );
}

function openDeleteModal(item) {
    actionError.value = "";
    deletingItem.value = item;
    isDeleteModalOpen.value = true;
}

function closeDeleteModal() {
    isDeleteModalOpen.value = false;
    deletingItem.value = null;
}

function confirmDelete() {
    if (!deletingItem.value) return;
    isDeleting.value = true;
    const destroyRouteName = resolveRouteName("penerima-manfaat.kategori-kpm.destroy", "pengaturan.kategori-kpm.destroy");

    router.delete(route(destroyRouteName, deletingItem.value.id), {
        preserveScroll: true,
        onSuccess: () => closeDeleteModal(),
        onError: () => {
            actionError.value = "Gagal menghapus kategori KPM. Coba muat ulang halaman.";
            toast.error(actionError.value);
            closeDeleteModal();
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}

function openResetModal() {
    actionError.value = "";
    isResetModalOpen.value = true;
}

function closeResetModal() {
    isResetModalOpen.value = false;
}

function confirmReset() {
    isResetting.value = true;
    const resetRouteName = resolveRouteName("penerima-manfaat.kategori-kpm.reset", "pengaturan.kategori-kpm.reset");

    router.post(
        route(resetRouteName),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                resetFilters();
                closeResetModal();
            },
            onError: () => {
                actionError.value = "Gagal mereset kategori KPM ke standar default.";
                toast.error(actionError.value);
                closeResetModal();
            },
            onFinish: () => {
                isResetting.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Kategori KPM - SIPEGE" />

    <AppLayout>
        <Deferred :data="['kategoriList', 'summary']">
            <template #fallback>
                <DataMasterSkeleton variant="kategori-kpm" />
            </template>

            <div class="space-y-5 pb-16">
                <!-- Header Halaman -->
                <header class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4 shadow-2xs">
                    <div class="flex items-start sm:items-center gap-3.5 min-w-0">
                        <div class="h-11 w-11 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 flex items-center justify-center shrink-0">
                            <Tag class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <h1 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight leading-snug">
                                Kategori Kelompok Penerima Manfaat (KPM)
                            </h1>
                            <p class="text-xs sm:text-sm text-slate-600 mt-0.5">
                                Kelola kelompok sasaran penerima manfaat beserta pagu anggaran per porsi operasional SPPG.
                            </p>
                        </div>
                    </div>

                    <div v-if="canExport || canImport || canUpdate || canCreate" class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-2 w-full lg:w-auto shrink-0">
                        <DataMasterExportDropdown
                            v-if="canExport"
                            :excel-url="route('penerima-manfaat.kategori-kpm.export-excel')"
                            :is-exporting-pdf="isExportingPdf"
                            @export-pdf="handleExportKategoriPdf"
                        />

                        <button
                            v-if="canImport"
                            type="button"
                            @click="isImportExcelOpen = true"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold shadow-2xs transition-colors cursor-pointer whitespace-nowrap"
                        >
                            <Upload class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            <span>Import Excel</span>
                        </button>

                        <button
                            v-if="canUpdate"
                            type="button"
                            @click="openResetModal"
                            class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 active:bg-slate-100 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                        >
                            <RotateCcw class="h-3.5 w-3.5 text-slate-600 shrink-0" aria-hidden="true" />
                            <span>Reset ke Default</span>
                        </button>

                        <button
                            v-if="canCreate"
                            type="button"
                            @click="openAddModal"
                            class="inline-flex items-center justify-center gap-2 px-3.5 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                        >
                            <Plus class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>Tambah Kategori</span>
                        </button>
                    </div>
                </header>

                <div
                    v-if="actionError"
                    role="alert"
                    class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium flex items-center gap-2"
                >
                    <AlertCircle class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span>{{ actionError }}</span>
                </div>

                <!-- Kartu Ringkasan Interaktif (Klik untuk menyaring tabel) -->
                <section aria-label="Ringkasan dan filter cepat pagu kategori KPM" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <button
                        type="button"
                        @click="resetFilters"
                        :aria-pressed="!hasActiveFilter"
                        :class="[
                            'text-left p-4 rounded-xl border transition-all cursor-pointer shadow-2xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                            !hasActiveFilter
                                ? 'bg-blue-50/70 border-blue-200'
                                : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50/60',
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Total Kategori</span>
                            <Layers class="h-4 w-4 text-blue-600 shrink-0" aria-hidden="true" />
                        </div>
                        <p class="text-xl font-bold text-slate-900 tabular-nums mt-1.5">
                            {{ summary.total_kategori ?? 0 }} <span class="text-xs font-medium text-slate-600">kelompok</span>
                        </p>
                        <p class="text-[11px] text-blue-700 font-medium mt-1">
                            {{ !hasActiveFilter ? "Menampilkan seluruh data" : "Klik untuk tampilkan semua" }}
                        </p>
                    </button>

                    <button
                        type="button"
                        @click="togglePaguCard('8000')"
                        :aria-pressed="paguFilter === '8000'"
                        :class="[
                            'text-left p-4 rounded-xl border transition-all cursor-pointer shadow-2xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                            paguFilter === '8000'
                                ? 'bg-emerald-50/80 border-emerald-300'
                                : 'bg-white border-slate-200 hover:border-emerald-200 hover:bg-emerald-50/40',
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-800">Porsi Rp 8.000</span>
                            <Utensils class="h-4 w-4 text-emerald-600 shrink-0" aria-hidden="true" />
                        </div>
                        <p class="text-xl font-bold text-slate-900 tabular-nums mt-1.5">
                            {{ summary.total_pagu_8000 ?? 0 }} <span class="text-xs font-medium text-slate-600">kategori</span>
                        </p>
                        <p class="text-[11px] text-emerald-700 font-medium mt-1">
                            {{ paguFilter === '8000' ? "Filter aktif (klik ulang batal)" : "PAUD, Balita & SD Kelas 1–3" }}
                        </p>
                    </button>

                    <button
                        type="button"
                        @click="togglePaguCard('10000')"
                        :aria-pressed="paguFilter === '10000'"
                        :class="[
                            'text-left p-4 rounded-xl border transition-all cursor-pointer shadow-2xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                            paguFilter === '10000'
                                ? 'bg-blue-50/80 border-blue-300'
                                : 'bg-white border-slate-200 hover:border-blue-200 hover:bg-blue-50/40',
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-blue-800">Porsi Rp 10.000</span>
                            <Wallet class="h-4 w-4 text-blue-600 shrink-0" aria-hidden="true" />
                        </div>
                        <p class="text-xl font-bold text-slate-900 tabular-nums mt-1.5">
                            {{ summary.total_pagu_10000 ?? 0 }} <span class="text-xs font-medium text-slate-600">kategori</span>
                        </p>
                        <p class="text-[11px] text-blue-700 font-medium mt-1">
                            {{ paguFilter === '10000' ? "Filter aktif (klik ulang batal)" : "SD Atas, SMP, SMA & Khusus" }}
                        </p>
                    </button>

                    <button
                        type="button"
                        @click="toggleStatusCard"
                        :aria-pressed="statusFilter === 'Aktif'"
                        :class="[
                            'text-left p-4 rounded-xl border transition-all cursor-pointer shadow-2xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                            statusFilter === 'Aktif'
                                ? 'bg-amber-50/80 border-amber-300'
                                : 'bg-white border-slate-200 hover:border-amber-200 hover:bg-amber-50/40',
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-amber-900">Rata-rata Pagu</span>
                            <CheckCircle2 class="h-4 w-4 text-amber-700 shrink-0" aria-hidden="true" />
                        </div>
                        <p class="text-xl font-bold text-slate-900 font-mono tabular-nums mt-1.5 truncate">
                            {{ formatRupiah(summary.rata_rata_pagu ?? 0) }}
                        </p>
                        <p class="text-[11px] text-amber-800 font-medium mt-1">
                            {{ statusFilter === 'Aktif' ? `Menyaring ${summary.total_aktif ?? 0} aktif` : `${summary.total_aktif ?? 0} kategori aktif` }}
                        </p>
                    </button>
                </section>

                <!-- Kontainer Terpadu: Toolbar Interaktif + Tabel -->
                <section class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs">
                    <div class="px-4 py-3.5 bg-slate-50/60 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <!-- Segmented Filter Tipe Porsi -->
                        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 lg:pb-0 text-xs font-semibold">
                            <button
                                type="button"
                                @click="porsiFilter = 'semua'"
                                :class="[
                                    'min-h-[38px] px-3 py-1.5 rounded-lg transition-colors cursor-pointer inline-flex items-center gap-1.5 shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                                    porsiFilter === 'semua'
                                        ? 'bg-blue-600 text-white shadow-2xs'
                                        : 'bg-white text-slate-700 hover:bg-slate-100',
                                ]"
                            >
                                <span>Semua</span>
                                <span
                                    class="text-[10.5px] px-1.5 py-0.5 rounded font-bold tabular-nums"
                                    :class="porsiFilter === 'semua' ? 'bg-blue-700 text-white' : 'bg-slate-100 text-slate-700'"
                                >
                                    {{ porsiCounts.semua }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="porsiFilter = 'Porsi Kecil'"
                                :class="[
                                    'min-h-[38px] px-3 py-1.5 rounded-lg transition-colors cursor-pointer inline-flex items-center gap-1.5 shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                                    porsiFilter === 'Porsi Kecil'
                                        ? 'bg-emerald-700 text-white shadow-2xs'
                                        : 'bg-white text-slate-700 hover:bg-slate-100',
                                ]"
                            >
                                <span>Porsi Kecil</span>
                                <span
                                    class="text-[10.5px] px-1.5 py-0.5 rounded font-bold tabular-nums"
                                    :class="porsiFilter === 'Porsi Kecil' ? 'bg-emerald-800 text-white' : 'bg-slate-100 text-slate-700'"
                                >
                                    {{ porsiCounts.kecil }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="porsiFilter = 'Porsi Besar'"
                                :class="[
                                    'min-h-[38px] px-3 py-1.5 rounded-lg transition-colors cursor-pointer inline-flex items-center gap-1.5 shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                                    porsiFilter === 'Porsi Besar'
                                        ? 'bg-blue-600 text-white shadow-2xs'
                                        : 'bg-white text-slate-700 hover:bg-slate-100',
                                ]"
                            >
                                <span>Porsi Besar</span>
                                <span
                                    class="text-[10.5px] px-1.5 py-0.5 rounded font-bold tabular-nums"
                                    :class="porsiFilter === 'Porsi Besar' ? 'bg-blue-700 text-white' : 'bg-slate-100 text-slate-700'"
                                >
                                    {{ porsiCounts.besar }}
                                </span>
                            </button>

                            <button
                                v-if="porsiCounts.khusus > 0"
                                type="button"
                                @click="porsiFilter = 'Khusus'"
                                :class="[
                                    'min-h-[38px] px-3 py-1.5 rounded-lg transition-colors cursor-pointer inline-flex items-center gap-1.5 shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                                    porsiFilter === 'Khusus'
                                        ? 'bg-amber-800 text-white shadow-2xs'
                                        : 'bg-white text-slate-700 hover:bg-slate-100',
                                ]"
                            >
                                <span>Khusus</span>
                                <span
                                    class="text-[10.5px] px-1.5 py-0.5 rounded font-bold tabular-nums"
                                    :class="porsiFilter === 'Khusus' ? 'bg-amber-900 text-white' : 'bg-slate-100 text-slate-700'"
                                >
                                    {{ porsiCounts.khusus }}
                                </span>
                            </button>
                        </div>

                        <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                            <div class="relative w-full sm:w-72">
                                <label for="search_kategori_kpm" class="sr-only">
                                    Cari kategori KPM atau nominal pagu
                                </label>
                                <Search class="h-4 w-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                                <input
                                    id="search_kategori_kpm"
                                    v-model="searchQuery"
                                    type="text"
                                    placeholder="Cari kategori atau nominal pagu..."
                                    class="min-h-[40px] w-full pl-9 pr-10 py-2 rounded-xl border border-slate-200 bg-white text-xs sm:text-sm text-slate-900 placeholder:text-slate-500 shadow-2xs focus:outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-500/20"
                                />
                                <button
                                    v-if="searchQuery"
                                    type="button"
                                    @click="searchQuery = ''"
                                    aria-label="Bersihkan pencarian"
                                    class="absolute right-1 top-1/2 -translate-y-1/2 h-8 w-8 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 inline-flex items-center justify-center cursor-pointer"
                                >
                                    <X class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>

                            <button
                                v-if="hasActiveFilter"
                                type="button"
                                @click="resetFilters"
                                class="min-h-[40px] px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer shrink-0 shadow-2xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                            >
                                Reset Filter
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs sm:text-[13px]">
                            <thead>
                                <tr class="bg-slate-50 text-slate-700 border-b border-slate-200 font-bold">
                                    <th class="py-3 px-3 text-center w-12">No</th>
                                    <th class="py-3 px-3 min-w-[200px]">Nama Kategori KPM</th>
                                    <th class="py-3 px-3 text-right min-w-[140px]">Pagu per Porsi</th>
                                    <th class="py-3 px-3 min-w-[120px]">Tipe Porsi</th>
                                    <th class="py-3 px-3 min-w-[240px]">Deskripsi / Sasaran</th>
                                    <th class="py-3 px-3 text-center w-28">Status</th>
                                    <th v-if="canUpdate || canDelete" class="py-3 px-3 text-center w-28">Aksi</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-slate-200">
                                <tr
                                    v-for="(k, idx) in filteredKategori"
                                    :key="k.id"
                                    class="hover:bg-blue-50/35 transition-colors"
                                >
                                    <td class="py-2.5 px-3 text-center font-medium text-slate-600 tabular-nums">
                                        {{ idx + 1 }}
                                    </td>

                                    <td class="py-2.5 px-3 font-semibold text-slate-900">
                                        {{ k.nama }}
                                    </td>

                                    <td class="py-2.5 px-3 text-right">
                                        <span :class="['inline-flex items-center px-2.5 py-1 rounded-md text-xs font-mono font-bold tabular-nums', getPaguBadgeClass(k.pagu_per_porsi)]">
                                            {{ formatRupiah(k.pagu_per_porsi) }}
                                        </span>
                                    </td>

                                    <td class="py-2.5 px-3">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 text-slate-700">
                                            {{ k.jenis_porsi || "Porsi Besar" }}
                                        </span>
                                    </td>

                                    <td class="py-2.5 px-3 text-slate-600 text-xs">
                                        {{ k.keterangan || "-" }}
                                    </td>

                                    <td class="py-2.5 px-3 text-center">
                                        <button
                                            v-if="canUpdate"
                                            type="button"
                                            @click="toggleItemStatus(k)"
                                            :disabled="togglingStatusId === k.id"
                                            :aria-label="`Ubah status ${k.nama} (saat ini ${k.status})`"
                                            :class="[
                                                'min-h-[34px] inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-bold transition-colors cursor-pointer disabled:opacity-60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600',
                                                k.status === 'Aktif'
                                                    ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                            ]"
                                        >
                                            <Loader2 v-if="togglingStatusId === k.id" class="h-3 w-3 animate-spin" aria-hidden="true" />
                                            <span>{{ k.status }}</span>
                                        </button>
                                        <span
                                            v-else
                                            :class="[
                                                'inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-bold',
                                                k.status === 'Aktif'
                                                    ? 'bg-emerald-50 text-emerald-700'
                                                    : 'bg-slate-100 text-slate-700',
                                            ]"
                                        >
                                            {{ k.status }}
                                        </span>
                                    </td>

                                    <td v-if="canUpdate || canDelete" class="py-2 px-3 text-center">
                                        <div class="inline-flex items-center justify-center gap-1">
                                            <button
                                                v-if="canUpdate"
                                                type="button"
                                                @click="openEditModal(k)"
                                                :aria-label="`Ubah kategori ${k.nama}`"
                                                class="min-h-[40px] min-w-[40px] rounded-lg hover:bg-blue-50 text-slate-600 hover:text-blue-700 inline-flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                                            >
                                                <Edit3 class="h-4 w-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                v-if="canDelete"
                                                type="button"
                                                @click="openDeleteModal(k)"
                                                :aria-label="`Hapus kategori ${k.nama}`"
                                                class="min-h-[40px] min-w-[40px] rounded-lg hover:bg-rose-50 text-slate-600 hover:text-rose-700 inline-flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                                            >
                                                <Trash2 class="h-4 w-4" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="filteredKategori.length === 0">
                                    <td :colspan="canUpdate || canDelete ? 7 : 6" class="py-10 px-4 text-center">
                                        <p class="text-sm font-semibold text-slate-900">
                                            Tidak ada kategori KPM yang sesuai
                                        </p>
                                        <p class="text-xs text-slate-600 mt-1">
                                            Coba ubah kata kunci pencarian atau pilih filter lain.
                                        </p>
                                        <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
                                            <button
                                                v-if="hasActiveFilter"
                                                type="button"
                                                @click="resetFilters"
                                                class="min-h-[40px] px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold shadow-2xs cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                                            >
                                                Tampilkan Semua Kategori
                                            </button>
                                            <button
                                                v-else-if="canCreate"
                                                type="button"
                                                @click="openAddModal"
                                                class="min-h-[40px] px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                                            >
                                                Tambah Kategori Pertama
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <footer class="px-4 py-3 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-slate-700">
                        <p>
                            Standar Nasional BGN: <strong class="text-emerald-800">Rp 8.000</strong> (PAUD/TK, Balita, SD Kelas 1–3) dan <strong class="text-blue-800">Rp 10.000</strong> (SD Atas, SMP, SMA/SMK, Santri, Guru, Tendik, Bumil, Menyusui).
                        </p>
                        <p class="font-semibold text-slate-800 shrink-0 tabular-nums">
                            {{ filteredKategori.length }} dari {{ kategoriList.length }} kategori
                        </p>
                    </footer>
                </section>
            </div>
        </Deferred>

        <!-- Modal Tambah / Edit Kategori -->
        <Teleport to="body">
            <div
                v-if="isModalOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="kpm-form-title"
                tabindex="-1"
                @keydown.esc="closeModal"
                @click.self="closeModal"
                class="fixed inset-0 z-[99999] w-screen overflow-y-auto bg-slate-950/60 flex items-center justify-center p-4"
            >
                <div class="kpm-modal-panel relative w-full max-w-md rounded-2xl bg-white shadow-lg border border-slate-200 overflow-hidden my-auto">
                    <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="h-10 w-10 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 flex items-center justify-center shrink-0">
                                <Tag class="h-5 w-5" aria-hidden="true" />
                            </div>
                            <div>
                                <h3 id="kpm-form-title" class="text-base font-bold text-slate-900">
                                    {{ isEditing ? "Ubah Kategori KPM" : "Tambah Kategori KPM" }}
                                </h3>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Atur kelompok sasaran, pagu per porsi, dan status aktif.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeModal"
                            aria-label="Tutup dialog kategori"
                            class="min-h-[40px] min-w-[40px] rounded-lg hover:bg-slate-200/70 text-slate-600 hover:text-slate-900 inline-flex items-center justify-center transition-colors cursor-pointer shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <form @submit.prevent="submitForm" class="p-5 space-y-4">
                        <div>
                            <label for="kpm_nama" class="block text-xs font-semibold text-slate-800 mb-1.5">
                                Nama Kategori KPM <span class="text-rose-700">*</span>
                            </label>
                            <input
                                ref="namaInputRef"
                                id="kpm_nama"
                                v-model="form.nama"
                                type="text"
                                required
                                placeholder="Contoh: PAUD/TK/RA, SD/MI Kelas 1–3, SMP/MTs"
                                class="min-h-[42px] w-full px-3 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm text-slate-900 font-medium focus:outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-500/20"
                            />
                            <p v-if="form.errors.nama" class="text-xs text-rose-700 font-medium mt-1">
                                {{ form.errors.nama }}
                            </p>
                        </div>

                        <div>
                            <label for="kpm_pagu" class="block text-xs font-semibold text-slate-800 mb-1.5">
                                Pagu Anggaran per Porsi (Rp) <span class="text-rose-700">*</span>
                            </label>
                            <div class="relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-600 pointer-events-none">Rp</span>
                                <input
                                    id="kpm_pagu"
                                    v-model.number="form.pagu_per_porsi"
                                    type="number"
                                    min="0"
                                    step="100"
                                    required
                                    placeholder="10000"
                                    class="min-h-[42px] w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm text-slate-900 font-mono font-semibold focus:outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-500/20"
                                />
                            </div>
                            <div class="flex flex-wrap items-center gap-2 mt-2">
                                <button
                                    type="button"
                                    @click="form.pagu_per_porsi = 8000; form.jenis_porsi = 'Porsi Kecil'"
                                    class="min-h-[34px] px-3 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                                >
                                    Rp 8.000 (Porsi Kecil)
                                </button>
                                <button
                                    type="button"
                                    @click="form.pagu_per_porsi = 10000; form.jenis_porsi = 'Porsi Besar'"
                                    class="min-h-[34px] px-3 py-1 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                                >
                                    Rp 10.000 (Porsi Besar)
                                </button>
                            </div>
                            <p v-if="form.errors.pagu_per_porsi" class="text-xs text-rose-700 font-medium mt-1">
                                {{ form.errors.pagu_per_porsi }}
                            </p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="kpm_jenis_porsi" class="block text-xs font-semibold text-slate-800 mb-1.5">
                                    Tipe Porsi
                                </label>
                                <select
                                    id="kpm_jenis_porsi"
                                    v-model="form.jenis_porsi"
                                    class="min-h-[42px] w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-900 cursor-pointer focus:outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-500/20"
                                >
                                    <option value="Porsi Kecil">Porsi Kecil</option>
                                    <option value="Porsi Besar">Porsi Besar</option>
                                    <option value="Khusus">Khusus</option>
                                </select>
                            </div>

                            <div>
                                <label for="kpm_status" class="block text-xs font-semibold text-slate-800 mb-1.5">
                                    Status
                                </label>
                                <select
                                    id="kpm_status"
                                    v-model="form.status"
                                    class="min-h-[42px] w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm text-slate-900 cursor-pointer focus:outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-500/20"
                                >
                                    <option value="Aktif">Aktif</option>
                                    <option value="Nonaktif">Nonaktif</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label for="kpm_keterangan" class="block text-xs font-semibold text-slate-800 mb-1.5">
                                Keterangan / Sasaran
                            </label>
                            <textarea
                                id="kpm_keterangan"
                                v-model="form.keterangan"
                                rows="2"
                                placeholder="Rincian jenjang penerima manfaat atau catatan..."
                                class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs sm:text-sm text-slate-900 focus:outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-500/20"
                            ></textarea>
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2 pt-3 border-t border-slate-200">
                            <button
                                type="button"
                                @click="closeModal"
                                class="min-h-[40px] px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="min-h-[40px] px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                            >
                                {{ form.processing ? "Menyimpan..." : (isEditing ? "Simpan Perubahan" : "Simpan Kategori") }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Modal Reset ke Default -->
        <Teleport to="body">
            <div
                v-if="isResetModalOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="kpm-reset-title"
                tabindex="-1"
                @keydown.esc="closeResetModal"
                @click.self="closeResetModal"
                class="fixed inset-0 z-[99999] w-screen overflow-y-auto bg-slate-950/60 flex items-center justify-center p-4"
            >
                <div class="kpm-modal-panel relative w-full max-w-md rounded-2xl bg-white shadow-lg border border-slate-200 overflow-hidden my-auto">
                    <div class="p-5 flex items-start gap-3.5">
                        <div class="h-10 w-10 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 flex items-center justify-center shrink-0">
                            <RotateCcw class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div>
                            <h3 id="kpm-reset-title" class="text-base font-bold text-slate-900">
                                Reset Kategori KPM ke Standar BGN?
                            </h3>
                            <p class="text-xs sm:text-sm text-slate-600 mt-1 leading-relaxed">
                                Daftar kategori akan dikembalikan ke 11 standar resmi BGN (PAUD s.d. Balita dengan pagu Rp 8.000 dan Rp 10.000).
                            </p>
                        </div>
                    </div>

                    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeResetModal"
                            class="min-h-[40px] px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="confirmReset"
                            :disabled="isResetting"
                            class="min-h-[40px] px-5 py-2 rounded-xl bg-amber-800 hover:bg-amber-900 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                        >
                            {{ isResetting ? "Mereset..." : "Reset ke Default" }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Hapus Kategori -->
        <Teleport to="body">
            <div
                v-if="isDeleteModalOpen && deletingItem"
                role="dialog"
                aria-modal="true"
                aria-labelledby="kpm-delete-title"
                tabindex="-1"
                @keydown.esc="closeDeleteModal"
                @click.self="closeDeleteModal"
                class="fixed inset-0 z-[99999] w-screen overflow-y-auto bg-slate-950/60 flex items-center justify-center p-4"
            >
                <div class="kpm-modal-panel relative w-full max-w-md rounded-2xl bg-white shadow-lg border border-slate-200 overflow-hidden my-auto">
                    <div class="p-5 flex items-start gap-3.5">
                        <div class="h-10 w-10 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 flex items-center justify-center shrink-0">
                            <Trash2 class="h-5 w-5" aria-hidden="true" />
                        </div>
                        <div>
                            <h3 id="kpm-delete-title" class="text-base font-bold text-slate-900">
                                Hapus Kategori KPM?
                            </h3>
                            <p class="text-xs sm:text-sm text-slate-600 mt-1 leading-relaxed">
                                Kategori <strong>{{ deletingItem.nama }}</strong> dengan pagu {{ formatRupiah(deletingItem.pagu_per_porsi) }} akan dihapus dari unit SPPG ini.
                            </p>
                        </div>
                    </div>

                    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeDeleteModal"
                            class="min-h-[40px] px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="confirmDelete"
                            :disabled="isDeleting"
                            class="min-h-[40px] px-5 py-2 rounded-xl bg-rose-700 hover:bg-rose-800 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                        >
                            {{ isDeleting ? "Menghapus..." : "Hapus Kategori" }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
        <DataMasterExcelModal
            :show="isImportExcelOpen"
            title="Import Kategori KPM dari Excel"
            subtitle="Unggah berkas Excel (.xlsx / .xls) Kategori KPM sesuai template resmi SIPEGE."
            :template-url="route('penerima-manfaat.kategori-kpm.template-excel')"
            :import-url="route('penerima-manfaat.kategori-kpm.import-excel')"
            :notes="[
                'Baris judul dan kolom No dikunci; Tipe Porsi (Porsi Kecil / Porsi Besar / Khusus) dan Status menggunakan dropdown terkunci.',
                'Nama Kategori KPM menjadi kunci pencocokan saat mode Perbarui (Upsert).',
                'Pagu per Porsi diisi angka bulat tanpa titik atau simbol Rp.',
            ]"
            @close="isImportExcelOpen = false"
        />
    </AppLayout>
</template>

<style scoped>
@media (prefers-reduced-motion: reduce) {
    .kpm-modal-panel {
        transition: none !important;
        animation: none !important;
    }
}
</style>
