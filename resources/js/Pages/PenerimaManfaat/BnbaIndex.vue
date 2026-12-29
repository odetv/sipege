<script setup>
import { ref, computed } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import axios from "axios";
import AppLayout from "@/Layouts/AppLayout.vue";
import Modal from "@/Components/Modal.vue";
import MasterAsOfDateBar from "@/Components/MasterAsOfDateBar.vue";
import {
    Users,
    Search,
    School,
    Baby,
    ArrowRight,
    Link2,
    Unlink,
    FileSpreadsheet,
    FileText,
    CheckCircle2,
    History,
    X,
    Share2,
    Copy,
    Check,
    RefreshCw,
    SlidersHorizontal,
    AlertTriangle,
} from "lucide-vue-next";
import { downloadBnbaExport } from "@/Services/exportBnbaHelper";

const props = defineProps({
    unitSppg: { type: Object, default: null },
    hubLink: { type: Object, default: null },
    kpmList: { type: Array, default: () => [] },
    accessLogs: { type: Array, default: () => [] },
    historyDates: { type: [Object, Array], default: () => ({}) },
    asOfDate: { type: String, default: null },
    filters: { type: Object, default: () => ({}) },
});

const liveHubLink = ref(props.hubLink ? { ...props.hubLink } : null);
const showHubModal = ref(false);
const copiedHub = ref(false);
const hubBusy = ref(false);

const showInvalidModal = ref(false);
const invalidTargetKpm = ref(null);

function openInvalidModal(kpm) {
    invalidTargetKpm.value = kpm;
    showInvalidModal.value = true;
}

const showBulkModal = ref(false);
const bulkBusy = ref(false);
const bulkResultMsg = ref("");
const bulkKpmSearch = ref("");
const selectedBulkUids = ref([]);
const bulkForm = ref({
    action: "create_missing",
    label_mode: "pic",
    label: "",
    permission: "full",
    mask_nik: false,
    require_pin: true,
    expires_at: "",
});

const bulkFilteredKpm = computed(() => {
    const q = bulkKpmSearch.value.trim().toLowerCase();
    if (!q) return props.kpmList;
    return props.kpmList.filter(
        (k) =>
            k.nama_kelompok.toLowerCase().includes(q) ||
            (k.kategori || "").toLowerCase().includes(q) ||
            (k.kode_identitas || "").toLowerCase().includes(q)
    );
});

const bulkNeedsSettings = computed(() =>
    ["create_missing", "create_all", "update_existing"].includes(
        bulkForm.value.action
    )
);

function selectBulkPreset(mode) {
    if (mode === "none") {
        selectedBulkUids.value = [];
        return;
    }
    if (mode === "all") {
        selectedBulkUids.value = props.kpmList.map((k) => k.uid);
        return;
    }
    if (mode === "without_link") {
        selectedBulkUids.value = props.kpmList
            .filter((k) => (k.active_share_links || 0) === 0)
            .map((k) => k.uid);
        return;
    }
    if (mode === "with_link") {
        selectedBulkUids.value = props.kpmList
            .filter((k) => (k.active_share_links || 0) > 0)
            .map((k) => k.uid);
        return;
    }
    if (mode === "pendidikan" || mode === "posyandu") {
        selectedBulkUids.value = props.kpmList
            .filter((k) => k.satuan_type === mode)
            .map((k) => k.uid);
    }
}

function toggleBulkUid(uid) {
    const idx = selectedBulkUids.value.indexOf(uid);
    if (idx !== -1) {
        selectedBulkUids.value.splice(idx, 1);
    } else {
        selectedBulkUids.value.push(uid);
    }
}

function openBulkModal() {
    bulkResultMsg.value = "";
    bulkKpmSearch.value = "";
    const withoutLinks = props.kpmList
        .filter((k) => (k.active_share_links || 0) === 0)
        .map((k) => k.uid);
    if (withoutLinks.length > 0) {
        bulkForm.value.action = "create_missing";
        selectedBulkUids.value = withoutLinks;
    } else {
        bulkForm.value.action = "update_existing";
        selectedBulkUids.value = props.kpmList.map((k) => k.uid);
    }
    showBulkModal.value = true;
}

async function submitBulkShareLinks() {
    if (bulkBusy.value || selectedBulkUids.value.length === 0) return;
    bulkBusy.value = true;
    bulkResultMsg.value = "";
    try {
        const { data } = await axios.post(
            route("penerima-manfaat.bnba.bulk-share-links"),
            {
                ...bulkForm.value,
                kpm_uids: selectedBulkUids.value,
                mask_nik:
                    bulkForm.value.permission === "view"
                        ? bulkForm.value.mask_nik
                        : false,
            }
        );
        bulkResultMsg.value = data.message || "Berhasil diproses.";
        router.reload({ only: ["kpmList", "accessLogs"] });
    } finally {
        bulkBusy.value = false;
    }
}
const exportingKey = ref(null);

async function exportKpm(kpm, format) {
    const key = `${kpm.uid}:${format}`;
    if (exportingKey.value) return;
    exportingKey.value = key;
    try {
        const url = route(
            "penerima-manfaat.bnba.export-data",
            props.asOfDate
                ? { penerima_manfaat: kpm.uid, tanggal: props.asOfDate }
                : kpm.uid
        );
        await downloadBnbaExport(url, format);
    } finally {
        exportingKey.value = null;
    }
}

const kpmWithActiveLinksCount = computed(
    () => props.kpmList.filter((k) => k.active_share_links > 0).length
);

async function copyHubUrl() {
    if (!liveHubLink.value?.url) return;
    await navigator.clipboard?.writeText(liveHubLink.value.url);
    copiedHub.value = true;
    setTimeout(() => (copiedHub.value = false), 1500);
}

async function toggleHubActive() {
    hubBusy.value = true;
    try {
        const { data } = await axios.post(
            route("penerima-manfaat.bnba.hub-link.toggle")
        );
        if (data.hubLink) liveHubLink.value = data.hubLink;
    } finally {
        hubBusy.value = false;
    }
}

async function regenerateHubToken() {
    hubBusy.value = true;
    try {
        const { data } = await axios.post(
            route("penerima-manfaat.bnba.hub-link.regenerate")
        );
        if (data.hubLink) liveHubLink.value = data.hubLink;
    } finally {
        hubBusy.value = false;
    }
}

function onAsOfDateChange(tanggal) {
    router.get(
        route("penerima-manfaat.bnba.index"),
        tanggal ? { tanggal } : {},
        { preserveState: true, preserveScroll: true }
    );
}

function resetAsOfDate() {
    router.get(
        route("penerima-manfaat.bnba.index"),
        {},
        { preserveState: true, preserveScroll: true }
    );
}

const showLogsModal = ref(false);
const logSearch = ref("");

const filteredLogs = computed(() => {
    const q = logSearch.value.trim().toLowerCase();
    if (!q) return props.accessLogs;
    return props.accessLogs.filter(
        (l) =>
            (l.kpm_nama || "").toLowerCase().includes(q) ||
            (l.visitor_name || "").toLowerCase().includes(q) ||
            (l.detail || "").toLowerCase().includes(q) ||
            (l.link_label || "").toLowerCase().includes(q)
    );
});

const search = ref(props.filters?.search || "");
const satuanFilter = ref(props.filters?.satuan || "all");

const filteredKpm = computed(() => {
    const q = search.value.trim().toLowerCase();
    return props.kpmList.filter((k) => {
        if (satuanFilter.value !== "all" && k.satuan_type !== satuanFilter.value) {
            return false;
        }
        if (!q) return true;
        return (
            k.nama_kelompok.toLowerCase().includes(q) ||
            (k.kategori || "").toLowerCase().includes(q) ||
            (k.kode_identitas || "").toLowerCase().includes(q) ||
            (k.wilayah || "").toLowerCase().includes(q)
        );
    });
});

const stats = computed(() => {
    const totalKpm = props.kpmList.length;
    const totalTarget = props.kpmList.reduce(
        (s, k) => s + Number(k.total_penerima || 0),
        0
    );
    const totalBnba = props.kpmList.reduce(
        (s, k) => s + Number(k.total_bnba || 0),
        0
    );
    const kpmWithBnba = props.kpmList.filter((k) => k.total_bnba > 0).length;
    return { totalKpm, totalTarget, totalBnba, kpmWithBnba };
});
</script>

<template>
    <Head title="Daftar BNBA" />

    <AppLayout title="Daftar BNBA">
        <div class="w-full space-y-4">
            <!-- Header -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <FileSpreadsheet class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-lg font-bold text-slate-900">
                            Daftar BNBA (By Name By Address)
                        </h1>
                        <p class="text-xs text-slate-500">
                            Pilih KPM untuk membuka spreadsheet BNBA per sub-kategori &amp; mengatur link akses publik.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="liveHubLink"
                        type="button"
                        @click="showHubModal = true"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-semibold text-white shadow-2xs hover:bg-primary/90 cursor-pointer"
                    >
                        <Share2 class="h-3.5 w-3.5" />
                        Link Induk ({{ kpmWithActiveLinksCount }} KPM)
                    </button>

                    <button
                        type="button"
                        @click="openBulkModal"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-primary/30 bg-primary/5 px-3.5 py-2 text-xs font-semibold text-primary hover:bg-primary/10 cursor-pointer"
                    >
                        <SlidersHorizontal class="h-3.5 w-3.5" />
                        Kelola Link Massal
                    </button>

                    <button
                        type="button"
                        @click="showLogsModal = true"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        <History class="h-3.5 w-3.5 text-primary" />
                        Riwayat Akses URL ({{ accessLogs.length }})
                    </button>

                    <Link
                        :href="route('penerima-manfaat.daftar-kpm')"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                    >
                        <Users class="h-3.5 w-3.5" />
                        Lihat Daftar KPM
                    </Link>
                </div>
            </div>

            <!-- Tinjau Riwayat Perubahan (Sinkron dengan Daftar KPM) -->
            <MasterAsOfDateBar
                :as-of-date="asOfDate || ''"
                entity-label="Daftar BNBA &amp; KPM"
                :history-dates="historyDates"
                @change="onAsOfDateChange"
                @reset="resetAsOfDate"
            />

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs"
                >
                    <div class="text-xs font-medium text-slate-500">
                        Total KPM Terdaftar
                    </div>
                    <div class="mt-1 text-2xl font-bold text-slate-900 tabular-nums">
                        {{ stats.totalKpm }}
                    </div>
                    <div class="mt-0.5 text-xs text-slate-500">
                        {{ stats.kpmWithBnba }} KPM sudah memiliki data BNBA
                    </div>
                </div>

                <div
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs"
                >
                    <div class="text-xs font-medium text-slate-500">
                        Total Baris BNBA Terisi
                    </div>
                    <div class="mt-1 text-2xl font-bold text-primary tabular-nums">
                        {{ stats.totalBnba.toLocaleString("id-ID") }}
                    </div>
                    <div class="mt-0.5 text-xs text-slate-500">
                        Dari target {{ stats.totalTarget.toLocaleString("id-ID") }} penerima
                    </div>
                </div>

                <div
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs"
                >
                    <div class="text-xs font-medium text-slate-500">
                        Kelengkapan Keseluruhan
                    </div>
                    <div class="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">
                        {{
                            stats.totalTarget > 0
                                ? Math.min(
                                      100,
                                      Math.round(
                                          (stats.totalBnba / stats.totalTarget) * 100
                                      )
                                  )
                                : 0
                        }}%
                    </div>
                    <div class="mt-0.5 text-xs text-slate-500">
                        Sinkron realtime dengan sheet masing-masing KPM
                    </div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-2xs"
            >
                <div class="relative w-full sm:w-72">
                    <Search
                        class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari nama KPM, NPSN, wilayah..."
                        class="h-9 w-full rounded-lg border border-slate-200 bg-slate-50 pl-9 pr-3 text-xs text-slate-800 focus:border-primary focus:bg-white focus:outline-none"
                    />
                </div>

                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        @click="satuanFilter = 'all'"
                        class="rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer"
                        :class="
                            satuanFilter === 'all'
                                ? 'bg-primary text-white'
                                : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                        "
                    >
                        Semua ({{ kpmList.length }})
                    </button>
                    <button
                        type="button"
                        @click="satuanFilter = 'pendidikan'"
                        class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer"
                        :class="
                            satuanFilter === 'pendidikan'
                                ? 'bg-primary text-white'
                                : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                        "
                    >
                        <School class="h-3.5 w-3.5" />
                        Satuan Pendidikan
                    </button>
                    <button
                        type="button"
                        @click="satuanFilter = 'posyandu'"
                        class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer"
                        :class="
                            satuanFilter === 'posyandu'
                                ? 'bg-primary text-white'
                                : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                        "
                    >
                        <Baby class="h-3.5 w-3.5" />
                        Satuan Posyandu
                    </button>
                </div>
            </div>

            <!-- KPM Cards Grid -->
            <div
                v-if="filteredKpm.length === 0"
                class="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center"
            >
                <FileSpreadsheet class="mx-auto h-10 w-10 text-slate-300" />
                <p class="mt-2 text-sm font-semibold text-slate-700">
                    Tidak ada KPM yang sesuai
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Pastikan Anda sudah menambahkan KPM di menu Daftar KPM atau ubah kata kunci pencarian.
                </p>
            </div>

            <div
                v-else
                class="grid grid-cols-1 gap-3.5 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                <Link
                    v-for="kpm in filteredKpm"
                    :key="kpm.uid"
                    :href="
                        asOfDate
                            ? route('penerima-manfaat.bnba.show', {
                                  penerima_manfaat: kpm.uid,
                                  tanggal: asOfDate,
                              })
                            : route('penerima-manfaat.bnba.show', kpm.uid)
                    "
                    class="group flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition hover:border-primary/60 hover:shadow-md"
                >
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                        :class="
                                            kpm.satuan_type === 'posyandu'
                                                ? 'bg-pink-50 text-pink-700 border border-pink-200'
                                                : 'bg-blue-50 text-blue-700 border border-blue-200'
                                        "
                                    >
                                        <Baby
                                            v-if="kpm.satuan_type === 'posyandu'"
                                            class="h-3 w-3"
                                        />
                                        <School v-else class="h-3 w-3" />
                                        {{ kpm.kategori }}
                                    </span>
                                    <span
                                        v-if="!kpm.is_aktif"
                                        class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-500"
                                    >
                                        Nonaktif
                                    </span>
                                </div>
                                <h2
                                    class="mt-1.5 truncate text-sm font-bold text-slate-900 group-hover:text-primary"
                                >
                                    {{ kpm.nama_kelompok }}
                                </h2>
                                <p
                                    v-if="kpm.wilayah || kpm.kode_identitas"
                                    class="truncate text-[11px] text-slate-500"
                                >
                                    {{
                                        [kpm.kode_identitas, kpm.wilayah]
                                            .filter(Boolean)
                                            .join(" • ")
                                    }}
                                </p>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    v-if="kpm.invalid_count > 0"
                                    type="button"
                                    @click.prevent.stop="openInvalidModal(kpm)"
                                    :title="`${kpm.invalid_count} data tidak valid — klik untuk melihat rincian & perbaiki`"
                                    class="inline-flex items-center gap-1 rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-xs font-bold tabular-nums text-rose-700 hover:bg-rose-100 cursor-pointer"
                                >
                                    <AlertTriangle class="h-3 w-3 shrink-0 text-rose-600" />
                                    <span>{{ kpm.invalid_count }}</span>
                                </button>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-bold tabular-nums"
                                    :class="
                                        kpm.total_bnba > 0
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                            : 'border-slate-200 bg-slate-50 text-slate-600'
                                    "
                                >
                                    <CheckCircle2
                                        v-if="
                                            kpm.total_penerima > 0 &&
                                            kpm.total_bnba >= kpm.total_penerima
                                        "
                                        class="h-3 w-3"
                                    />
                                    {{ kpm.total_bnba }} / {{ kpm.total_penerima }}
                                </span>
                            </div>
                        </div>

                        <!-- Progress Bar -->
                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                            <div
                                class="h-full rounded-full transition-all"
                                :class="
                                    kpm.total_bnba > 0
                                        ? 'bg-primary'
                                        : 'bg-slate-200'
                                "
                                :style="{
                                    width:
                                        (kpm.total_penerima > 0
                                            ? Math.min(
                                                  100,
                                                  Math.round(
                                                      (kpm.total_bnba /
                                                          kpm.total_penerima) *
                                                          100
                                                  )
                                              )
                                            : kpm.total_bnba > 0
                                              ? 100
                                              : 0) + '%',
                                }"
                            ></div>
                        </div>

                        <!-- Sheet Summary Badges -->
                        <div class="flex flex-wrap gap-1.5">
                            <span
                                v-for="sheet in kpm.sheets"
                                :key="sheet.name"
                                class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-600 tabular-nums"
                            >
                                {{ sheet.name }}: <strong>{{ sheet.count }}</strong>
                            </span>
                        </div>
                    </div>

                    <div
                        class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs"
                    >
                        <span
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg border"
                            :class="
                                kpm.active_share_links > 0
                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-600'
                                    : 'border-slate-200 bg-slate-50 text-slate-400'
                            "
                            :title="
                                kpm.active_share_links > 0
                                    ? `${kpm.active_share_links} link publik aktif`
                                    : 'Belum ada link publik'
                            "
                        >
                            <Link2 v-if="kpm.active_share_links > 0" class="h-3.5 w-3.5" />
                            <Unlink v-else class="h-3.5 w-3.5" />
                        </span>

                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click.prevent.stop="exportKpm(kpm, 'excel')"
                                :disabled="Boolean(exportingKey)"
                                title="Export Excel BNBA (Profil, Sheet, Rekap)"
                                class="inline-flex h-7 items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50 px-2 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100 disabled:opacity-50 cursor-pointer"
                            >
                                <FileSpreadsheet class="h-3 w-3" />
                                {{
                                    exportingKey === `${kpm.uid}:excel`
                                        ? "..."
                                        : "Excel"
                                }}
                            </button>
                            <button
                                type="button"
                                @click.prevent.stop="exportKpm(kpm, 'pdf')"
                                :disabled="Boolean(exportingKey)"
                                title="Export PDF Rekap BNBA (A4 Landscape)"
                                class="inline-flex h-7 items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2 text-[11px] font-semibold text-rose-700 hover:bg-rose-100 disabled:opacity-50 cursor-pointer"
                            >
                                <FileText class="h-3 w-3" />
                                {{
                                    exportingKey === `${kpm.uid}:pdf`
                                        ? "..."
                                        : "PDF"
                                }}
                            </button>
                            <span
                                class="inline-flex items-center gap-1 pl-1 font-semibold text-primary group-hover:translate-x-0.5 transition-transform"
                            >
                                Buka
                                <ArrowRight class="h-3.5 w-3.5" />
                            </span>
                        </div>
                    </div>
                </Link>
            </div>
        </div>

        <!-- Modal Riwayat Akses URL Gabungan (Default Tersembunyi) -->
        <Modal
            :show="showLogsModal"
            max-width="3xl"
            @close="showLogsModal = false"
        >
            <div class="max-h-[85vh] overflow-y-auto p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <History class="h-4 w-4" />
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">
                                Riwayat Akses URL BNBA (50 Terbaru)
                            </h2>
                            <p class="text-xs text-slate-500">
                                Log aktivitas buka, edit, dan hapus dari seluruh link publik KPM
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showLogsModal = false"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="relative">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="logSearch"
                        type="text"
                        placeholder="Cari nama KPM, pengunjung, atau detail perubahan..."
                        class="h-9 w-full rounded-lg border border-slate-200 bg-slate-50 pl-9 pr-3 text-xs text-slate-800 focus:border-primary focus:bg-white focus:outline-none"
                    />
                </div>

                <div
                    v-if="filteredLogs.length === 0"
                    class="rounded-xl border border-dashed border-slate-200 p-8 text-center text-xs text-slate-400"
                >
                    Belum ada riwayat akses URL publik.
                </div>

                <div v-else class="space-y-2 max-h-[55vh] overflow-y-auto pr-1">
                    <div
                        v-for="log in filteredLogs"
                        :key="log.id"
                        class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs space-y-1"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold uppercase"
                                    :class="{
                                        'bg-blue-50 text-blue-700':
                                            log.action === 'open',
                                        'bg-emerald-50 text-emerald-700':
                                            log.action === 'edit',
                                        'bg-rose-50 text-rose-700':
                                            log.action === 'delete',
                                    }"
                                >
                                    {{
                                        log.action === "edit"
                                            ? "Edit"
                                            : log.action === "delete"
                                              ? "Hapus"
                                              : "Buka"
                                    }}
                                </span>
                                <span class="font-bold text-slate-900">
                                    {{ log.visitor_name }}
                                </span>
                                <span class="text-slate-400">•</span>
                                <Link
                                    v-if="log.kpm_uid"
                                    :href="route('penerima-manfaat.bnba.show', log.kpm_uid)"
                                    class="font-semibold text-primary hover:underline"
                                >
                                    {{ log.kpm_nama }}
                                </Link>
                                <span v-else class="font-semibold text-slate-700">
                                    {{ log.kpm_nama }}
                                </span>
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600">
                                    {{ log.link_label }}
                                </span>
                            </div>

                            <div class="text-[11px] text-slate-400 tabular-nums">
                                {{ log.accessed_at }}
                                <span v-if="log.ip_address">
                                    • {{ log.ip_address }}
                                </span>
                                <span v-if="log.device">
                                    • {{ log.device }}
                                </span>
                            </div>
                        </div>

                        <div class="text-[11px] text-slate-600">
                            {{ log.detail }}
                        </div>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Modal Link Induk (Portal Linktree KPM) -->
        <Modal
            :show="showHubModal"
            max-width="lg"
            @close="showHubModal = false"
        >
            <div v-if="liveHubLink" class="p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <Share2 class="h-4 w-4" />
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">
                                Link Induk BNBA (Portal KPM)
                            </h2>
                            <p class="text-xs text-slate-500">
                                Satu link untuk semua PIC — hanya menampilkan KPM yang sudah dibuatkan link aktif
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showHubModal = false"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span
                                class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="
                                    liveHubLink.is_active
                                        ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                        : 'bg-slate-200 text-slate-600'
                                "
                            >
                                {{ liveHubLink.is_active ? "Portal Aktif" : "Portal Nonaktif" }}
                            </span>
                            <span class="text-xs text-slate-600">
                                Menampilkan <strong>{{ kpmWithActiveLinksCount }}</strong> KPM dengan link aktif
                            </span>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                :disabled="hubBusy"
                                @click="toggleHubActive"
                                class="h-8 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold hover:bg-slate-100 cursor-pointer"
                                :class="liveHubLink.is_active ? 'text-amber-700' : 'text-emerald-700'"
                            >
                                {{ liveHubLink.is_active ? "Matikan" : "Aktifkan" }}
                            </button>
                            <button
                                type="button"
                                :disabled="hubBusy"
                                @click="regenerateHubToken"
                                title="Buat ulang token Link Induk"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 cursor-pointer"
                            >
                                <RefreshCw class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <input
                            type="text"
                            readonly
                            :value="liveHubLink.url"
                            class="h-9 flex-1 rounded-lg border border-slate-200 bg-white px-3 font-mono text-xs text-slate-700"
                        />
                        <button
                            type="button"
                            @click="copyHubUrl"
                            class="inline-flex h-9 items-center gap-1 rounded-lg bg-primary px-3.5 text-xs font-semibold text-white hover:bg-primary/90 cursor-pointer"
                        >
                            <Check v-if="copiedHub" class="h-3.5 w-3.5" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            {{ copiedHub ? "Tersalin" : "Salin" }}
                        </button>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- Modal Kelola Link Massal -->
        <Modal
            :show="showBulkModal"
            max-width="3xl"
            @close="showBulkModal = false"
        >
            <form @submit.prevent="submitBulkShareLinks" class="p-5 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div
                            class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        >
                            <SlidersHorizontal class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">
                                Buat &amp; Atur Link BNBA Massal
                            </h3>
                            <p class="text-xs text-slate-500">
                                Buat link untuk banyak KPM sekaligus atau perbarui izin, masa berlaku, dan PIN secara serentak.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showBulkModal = false"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div
                    v-if="bulkResultMsg"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800"
                >
                    {{ bulkResultMsg }}
                </div>

                <!-- Pilihan Aksi & Pengaturan -->
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-3">
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                            Aksi Massal
                        </label>
                        <select
                            v-model="bulkForm.action"
                            class="h-9 w-full rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs font-semibold text-slate-800 focus:border-primary focus:outline-none"
                        >
                            <option value="create_missing">
                                Buat Link Baru (Hanya KPM yang Belum Punya Link)
                            </option>
                            <option value="create_all">
                                Buat Link Baru (Untuk Semua KPM Terpilih)
                            </option>
                            <option value="update_existing">
                                Perbarui Pengaturan Link yang Sudah Ada
                            </option>
                            <option value="activate">
                                Aktifkan Semua Link KPM Terpilih
                            </option>
                            <option value="deactivate">
                                Matikan Semua Link KPM Terpilih
                            </option>
                            <option value="delete">
                                Hapus Semua Link KPM Terpilih
                            </option>
                        </select>
                    </div>

                    <div
                        v-if="bulkNeedsSettings"
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                    >
                        <div>
                            <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                Tujuan Link
                            </label>
                            <select
                                v-model="bulkForm.label_mode"
                                class="h-9 w-full rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="pic">Otomatis (PIC Nama KPM)</option>
                                <option value="custom">Isi Label Sendiri</option>
                            </select>
                            <input
                                v-if="bulkForm.label_mode === 'custom'"
                                v-model="bulkForm.label"
                                type="text"
                                required
                                placeholder="Misal: Pengisian BNBA Tahap 1"
                                class="mt-2 h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs focus:border-primary focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                Izin Akses
                            </label>
                            <select
                                v-model="bulkForm.permission"
                                class="h-9 w-full rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="view">Lihat Saja</option>
                                <option value="edit_only">Edit Saja</option>
                                <option value="edit_delete">Edit &amp; Hapus</option>
                                <option value="full">Penuh (Tambah, Edit, Hapus)</option>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-[11px] font-semibold text-slate-600">
                                Berlaku Sampai (Opsional)
                            </label>
                            <input
                                v-model="bulkForm.expires_at"
                                type="date"
                                class="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs focus:border-primary focus:outline-none"
                            />
                        </div>

                        <div class="flex flex-col justify-end gap-1.5 pb-1">
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                <input
                                    v-model="bulkForm.require_pin"
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                />
                                Wajibkan PIN (NPSN / Kode TPK)
                            </label>
                            <label
                                v-if="bulkForm.permission === 'view'"
                                class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer"
                            >
                                <input
                                    v-model="bulkForm.mask_nik"
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                />
                                Sembunyikan NIK (Samarkan)
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Pilihan KPM Target -->
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-800">
                            Pilih KPM Target ({{ selectedBulkUids.length }} / {{ kpmList.length }} dipilih)
                        </span>
                        <div class="flex flex-wrap gap-1">
                            <button
                                type="button"
                                @click="selectBulkPreset('all')"
                                class="rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                            >
                                Semua
                            </button>
                            <button
                                type="button"
                                @click="selectBulkPreset('without_link')"
                                class="rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                            >
                                Belum Punya Link
                            </button>
                            <button
                                type="button"
                                @click="selectBulkPreset('with_link')"
                                class="rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                            >
                                Sudah Punya Link
                            </button>
                            <button
                                type="button"
                                @click="selectBulkPreset('pendidikan')"
                                class="rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                            >
                                Pendidikan
                            </button>
                            <button
                                type="button"
                                @click="selectBulkPreset('posyandu')"
                                class="rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                            >
                                Posyandu
                            </button>
                            <button
                                type="button"
                                @click="selectBulkPreset('none')"
                                class="rounded-md border border-rose-200 bg-rose-50 px-2 py-1 text-[11px] font-semibold text-rose-600 hover:bg-rose-100 cursor-pointer"
                            >
                                Kosongkan
                            </button>
                        </div>
                    </div>

                    <div class="relative">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                        <input
                            v-model="bulkKpmSearch"
                            type="text"
                            placeholder="Filter nama KPM atau kode..."
                            class="h-8 w-full rounded-lg border border-slate-200 bg-white pl-8 pr-3 text-xs focus:border-primary focus:outline-none"
                        />
                    </div>

                    <div class="max-h-56 overflow-y-auto rounded-xl border border-slate-200 divide-y divide-slate-100">
                        <label
                            v-for="k in bulkFilteredKpm"
                            :key="'bulk-' + k.uid"
                            class="flex items-center justify-between gap-3 px-3 py-2 text-xs hover:bg-slate-50 cursor-pointer"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <input
                                    type="checkbox"
                                    :checked="selectedBulkUids.includes(k.uid)"
                                    @change="toggleBulkUid(k.uid)"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-primary"
                                />
                                <div class="min-w-0">
                                    <div class="truncate font-semibold text-slate-800">
                                        {{ k.nama_kelompok }}
                                    </div>
                                    <div class="truncate text-[11px] text-slate-500">
                                        {{ k.kategori }}
                                        <span v-if="k.kode_identitas">• {{ k.kode_identitas }}</span>
                                    </div>
                                </div>
                            </div>
                            <span
                                class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                :class="
                                    k.active_share_links > 0
                                        ? 'bg-emerald-50 text-emerald-700'
                                        : 'bg-slate-100 text-slate-500'
                                "
                            >
                                {{
                                    k.active_share_links > 0
                                        ? `${k.active_share_links} link aktif`
                                        : "Belum ada link"
                                }}
                            </span>
                        </label>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        @click="showBulkModal = false"
                        class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                    >
                        Tutup
                    </button>
                    <button
                        type="submit"
                        :disabled="bulkBusy || selectedBulkUids.length === 0"
                        class="h-9 rounded-xl px-4 text-xs font-semibold text-white shadow-2xs disabled:opacity-50 cursor-pointer"
                        :class="
                            bulkForm.action === 'delete'
                                ? 'bg-rose-600 hover:bg-rose-700'
                                : 'bg-primary hover:bg-primary/90'
                        "
                    >
                        {{
                            bulkBusy
                                ? "Memproses..."
                                : `Terapkan ke ${selectedBulkUids.length} KPM`
                        }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Modal Rincian Data Tidak Valid per KPM -->
        <Modal
            :show="showInvalidModal"
            max-width="2xl"
            @close="showInvalidModal = false"
        >
            <div v-if="invalidTargetKpm" class="p-5 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                            <AlertTriangle class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">
                                Data Tidak Valid — {{ invalidTargetKpm.nama_kelompok }}
                            </h3>
                            <p class="text-xs text-slate-500">
                                Ditemukan <strong>{{ invalidTargetKpm.invalid_count }}</strong> sel bermasalah. Klik salah satu baris untuk langsung menuju sel terkait.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showInvalidModal = false"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="max-h-96 overflow-y-auto divide-y divide-slate-100 rounded-xl border border-slate-200">
                    <Link
                        v-for="(issue, idx) in invalidTargetKpm.invalid_items || []"
                        :key="`inv-${idx}-${issue.sheet}-${issue.row_idx}-${issue.col_key}`"
                        :href="
                            route('penerima-manfaat.bnba.show', {
                                penerima_manfaat: invalidTargetKpm.uid,
                                sheet: issue.sheet,
                                row: issue.row_idx,
                                col: issue.col_key,
                                ...(asOfDate ? { tanggal: asOfDate } : {}),
                            })
                        "
                        class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-xs hover:bg-rose-50/60 transition group"
                    >
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">
                                    {{ issue.sheet }}
                                </span>
                                <span class="font-mono text-[11px] font-semibold text-slate-500">
                                    Baris #{{ issue.row_number }}
                                </span>
                                <span class="font-bold text-slate-800 truncate">
                                    {{ issue.nama }}
                                </span>
                            </div>
                            <div class="text-[11px] text-rose-700">
                                <strong>{{ issue.col_label }}:</strong> {{ issue.message }}
                                <span v-if="issue.value" class="ml-1 font-mono text-slate-500">
                                    ("{{ issue.value }}")
                                </span>
                            </div>
                        </div>

                        <span class="shrink-0 inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-rose-700 group-hover:bg-rose-600 group-hover:text-white transition">
                            Perbaiki
                            <ArrowRight class="h-3 w-3" />
                        </span>
                    </Link>
                </div>

                <div
                    v-if="(invalidTargetKpm.invalid_count || 0) > (invalidTargetKpm.invalid_items?.length || 0)"
                    class="text-[11px] text-slate-500 text-center"
                >
                    Menampilkan {{ invalidTargetKpm.invalid_items?.length }} dari {{ invalidTargetKpm.invalid_count }} temuan pertama.
                </div>
            </div>
        </Modal>
    </AppLayout>
</template>
