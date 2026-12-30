<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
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
    ChevronDown,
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
import {
    checkAndDownloadSipgn,
    getSipgnOptionsForKpm,
} from "@/Services/exportSipgnHelper";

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
const copiedShareUid = ref(null);
async function copyKpmShareUrl(kpm) {
    if (!kpm?.share_url) return;
    try {
        await navigator.clipboard.writeText(kpm.share_url);
        copiedShareUid.value = kpm.uid;
        setTimeout(() => {
            if (copiedShareUid.value === kpm.uid) copiedShareUid.value = null;
        }, 2000);
    } catch {
        // ignore clipboard failure
    }
}

const exportingKey = ref(null);
const openSipgnMenuUid = ref(null);
const sipgnMenuAnchor = ref({ kpm: null, top: null, bottom: null, left: 0, width: 390 });

function closeSipgnDropdown() {
    openSipgnMenuUid.value = null;
}

function toggleSipgnMenu(kpm, event) {
    if (openSipgnMenuUid.value === kpm.uid) {
        openSipgnMenuUid.value = null;
        return;
    }
    const rect = event?.currentTarget?.getBoundingClientRect?.();
    const width = Math.min(400, window.innerWidth - 24);
    const left = rect
        ? Math.max(12, Math.min(rect.left, window.innerWidth - width - 12))
        : 12;
    const spaceBelow = rect ? window.innerHeight - rect.bottom - 12 : 200;
    const openAbove = rect ? spaceBelow < 200 && rect.top > 200 : true;

    sipgnMenuAnchor.value = {
        kpm,
        width,
        left,
        top: !openAbove && rect ? rect.bottom + 6 : null,
        bottom: openAbove && rect ? window.innerHeight - rect.top + 6 : null,
    };
    openSipgnMenuUid.value = kpm.uid;
}

onMounted(() => {
    window.addEventListener("click", closeSipgnDropdown);
});

onBeforeUnmount(() => {
    window.removeEventListener("click", closeSipgnDropdown);
});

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

const sipgnIssueModal = ref({
    open: false,
    kpm: null,
    templateKey: "",
    message: "",
    issues: [],
    suggestedTemplate: null,
    suggestedScope: null,
    suggestedLabel: null,
});

async function exportKpmSipgn(kpm, templateKey, scope = "") {
    openSipgnMenuUid.value = null;
    const key = `${kpm.uid}:sipgn:${templateKey}:${scope}`;
    if (exportingKey.value) return;
    exportingKey.value = key;
    try {
        const baseParams = props.asOfDate
            ? {
                  penerima_manfaat: kpm.uid,
                  template: templateKey,
                  scope,
                  tanggal: props.asOfDate,
              }
            : {
                  penerima_manfaat: kpm.uid,
                  template: templateKey,
                  scope,
              };
        const checkUrl = route("penerima-manfaat.bnba.export-sipgn", {
            ...baseParams,
            check: 1,
        });
        const downloadUrl = route("penerima-manfaat.bnba.export-sipgn", baseParams);
        const res = await checkAndDownloadSipgn(checkUrl, downloadUrl);
        if (!res?.ok) {
            sipgnIssueModal.value = {
                open: true,
                kpm,
                templateKey,
                message: res?.message || "Data belum memenuhi syarat template SIPGN.",
                issues: res?.issues || [],
                suggestedTemplate: res?.suggested_template || null,
                suggestedScope: res?.suggested_scope || null,
                suggestedLabel: res?.suggested_label || null,
            };
        }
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
const statusFilter = ref("all");

function getKpmStatusKey(k) {
    const target = Number(k.total_penerima || 0);
    const bnba = Number(k.total_bnba || 0);
    const invalid = Number(k.invalid_count || 0);
    if (bnba === 0) return "empty";
    if (target > 0 && bnba === target) {
        return invalid === 0 ? "complete_valid" : "complete_invalid";
    }
    if (target > 0 && bnba > target) return "over";
    return "partial";
}

function getKpmCardSpanClass(idx, total) {
    const classes = [];
    // md: 2 per baris (6 + 6 = 12)
    const mdRem = total % 2;
    if (mdRem === 1 && idx === total - 1) {
        classes.push("md:col-span-12");
    } else {
        classes.push("md:col-span-6");
    }

    // lg: 3 per baris (4 + 4 + 4 = 12)
    const lgRem = total % 3;
    if (lgRem > 0 && idx >= total - lgRem) {
        classes.push(lgRem === 1 ? "lg:col-span-12" : "lg:col-span-6");
    } else {
        classes.push("lg:col-span-4");
    }

    // xl: 4 per baris (3 + 3 + 3 + 3 = 12)
    const xlRem = total % 4;
    if (xlRem > 0 && idx >= total - xlRem) {
        classes.push(
            xlRem === 1
                ? "xl:col-span-12"
                : xlRem === 2
                  ? "xl:col-span-6"
                  : "xl:col-span-4"
        );
    } else {
        classes.push("xl:col-span-3");
    }

    return classes;
}

const filteredKpm = computed(() => {
    const q = search.value.trim().toLowerCase();
    return props.kpmList.filter((k) => {
        if (satuanFilter.value !== "all" && k.satuan_type !== satuanFilter.value) {
            return false;
        }
        if (statusFilter.value === "has_invalid") {
            if (Number(k.invalid_count || 0) === 0) return false;
        } else if (statusFilter.value !== "all") {
            if (getKpmStatusKey(k) !== statusFilter.value) return false;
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
    const kpmWithBnba = props.kpmList.filter((k) => Number(k.total_bnba || 0) > 0).length;
    const kpmCompleteValid = props.kpmList.filter(
        (k) =>
            Number(k.total_penerima || 0) > 0 &&
            Number(k.total_bnba || 0) === Number(k.total_penerima || 0) &&
            Number(k.invalid_count || 0) === 0
    ).length;
    const kpmCompleteInvalid = props.kpmList.filter(
        (k) =>
            Number(k.total_penerima || 0) > 0 &&
            Number(k.total_bnba || 0) === Number(k.total_penerima || 0) &&
            Number(k.invalid_count || 0) > 0
    ).length;
    const kpmComplete = kpmCompleteValid + kpmCompleteInvalid;
    const kpmOver = props.kpmList.filter(
        (k) => Number(k.total_penerima || 0) > 0 && Number(k.total_bnba || 0) > Number(k.total_penerima || 0)
    ).length;
    const kpmPartial = props.kpmList.filter(
        (k) => Number(k.total_bnba || 0) > 0 && Number(k.total_bnba || 0) < Number(k.total_penerima || 0)
    ).length;
    const kpmEmpty = props.kpmList.filter((k) => Number(k.total_bnba || 0) === 0).length;
    const kpmPendidikan = props.kpmList.filter((k) => k.satuan_type !== "posyandu").length;
    const kpmPosyandu = props.kpmList.filter((k) => k.satuan_type === "posyandu").length;
    const totalInvalidCells = props.kpmList.reduce(
        (s, k) => s + Number(k.invalid_count || 0),
        0
    );
    const kpmWithInvalid = props.kpmList.filter((k) => Number(k.invalid_count || 0) > 0).length;
    const diffPm = totalTarget - totalBnba;
    const percent =
        totalTarget > 0
            ? Math.min(100, Math.round((totalBnba / totalTarget) * 100))
            : 0;

    return {
        totalKpm,
        totalTarget,
        totalBnba,
        kpmWithBnba,
        kpmComplete,
        kpmCompleteValid,
        kpmCompleteInvalid,
        kpmOver,
        kpmPartial,
        kpmEmpty,
        kpmPendidikan,
        kpmPosyandu,
        totalInvalidCells,
        kpmWithInvalid,
        diffPm,
        percent,
    };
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
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-medium text-slate-500">
                            Total KPM Terdaftar
                        </span>
                        <span class="text-[11px] font-medium text-slate-400">
                            {{ stats.kpmPendidikan }} Pendidikan • {{ stats.kpmPosyandu }} Posyandu
                        </span>
                    </div>
                    <div class="text-2xl font-bold text-slate-900 tabular-nums">
                        {{ stats.totalKpm }}
                    </div>
                    <div class="flex flex-wrap gap-1.5 text-[11px] font-semibold tabular-nums">
                        <button
                            type="button"
                            @click="statusFilter = statusFilter === 'complete_valid' ? 'all' : 'complete_valid'"
                            class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-emerald-700 cursor-pointer transition"
                            :class="statusFilter === 'complete_valid' ? 'ring-2 ring-emerald-400' : 'hover:bg-emerald-100'"
                            title="Klik untuk filter KPM Lengkap & Valid"
                        >
                            Lengkap &amp; Valid: {{ stats.kpmCompleteValid }}
                        </button>
                        <button
                            type="button"
                            @click="statusFilter = statusFilter === 'complete_invalid' ? 'all' : 'complete_invalid'"
                            class="rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-rose-700 cursor-pointer transition"
                            :class="statusFilter === 'complete_invalid' ? 'ring-2 ring-rose-400' : 'hover:bg-rose-100'"
                            title="Klik untuk filter KPM Lengkap Bermasalah"
                        >
                            Lengkap Bermasalah: {{ stats.kpmCompleteInvalid }}
                        </button>
                        <button
                            type="button"
                            @click="statusFilter = statusFilter === 'partial' ? 'all' : 'partial'"
                            class="rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-amber-700 cursor-pointer transition"
                            :class="statusFilter === 'partial' ? 'ring-2 ring-amber-400' : 'hover:bg-amber-100'"
                            title="Klik untuk filter KPM Sebagian"
                        >
                            Sebagian: {{ stats.kpmPartial }}
                        </button>
                        <button
                            v-if="stats.kpmOver > 0"
                            type="button"
                            @click="statusFilter = statusFilter === 'over' ? 'all' : 'over'"
                            class="rounded-md border border-orange-200 bg-orange-50 px-2 py-0.5 text-orange-700 cursor-pointer transition"
                            :class="statusFilter === 'over' ? 'ring-2 ring-orange-400' : 'hover:bg-orange-100'"
                            title="Klik untuk filter KPM Kelebihan"
                        >
                            Kelebihan: {{ stats.kpmOver }}
                        </button>
                        <button
                            type="button"
                            @click="statusFilter = statusFilter === 'empty' ? 'all' : 'empty'"
                            class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-slate-600 cursor-pointer transition"
                            :class="statusFilter === 'empty' ? 'ring-2 ring-slate-400' : 'hover:bg-slate-100'"
                            title="Klik untuk filter KPM Kosong"
                        >
                            Kosong: {{ stats.kpmEmpty }}
                        </button>
                    </div>
                </div>

                <div
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-medium text-slate-500">
                            Total Baris BNBA Terisi
                        </span>
                        <span class="text-[11px] font-medium text-slate-400 tabular-nums">
                            Dari target {{ stats.totalTarget.toLocaleString("id-ID") }} PM
                        </span>
                    </div>
                    <div class="text-2xl font-bold text-primary tabular-nums">
                        {{ stats.totalBnba.toLocaleString("id-ID") }}
                    </div>
                    <div class="flex flex-wrap gap-1.5 text-[11px] font-semibold tabular-nums">
                        <span
                            v-if="stats.diffPm > 0"
                            class="rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-amber-700"
                        >
                            Kurang: {{ stats.diffPm.toLocaleString("id-ID") }} PM
                        </span>
                        <span
                            v-else-if="stats.diffPm < 0"
                            class="rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-rose-700"
                        >
                            Lebih: {{ Math.abs(stats.diffPm).toLocaleString("id-ID") }} PM
                        </span>
                        <span
                            v-else-if="stats.totalTarget > 0"
                            class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-emerald-700"
                        >
                            Pas sesuai target
                        </span>

                        <span
                            v-if="stats.totalInvalidCells > 0"
                            class="rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-rose-700"
                        >
                            {{ stats.totalInvalidCells }} sel tidak valid ({{ stats.kpmWithInvalid }} KPM)
                        </span>
                        <span
                            v-else-if="stats.totalBnba > 0"
                            class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-emerald-700"
                        >
                            Semua data valid
                        </span>
                    </div>
                </div>

                <div
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-medium text-slate-500">
                            Kelengkapan Keseluruhan
                        </span>
                        <span class="text-[11px] font-medium text-slate-400 tabular-nums">
                            {{ stats.kpmWithBnba }}/{{ stats.totalKpm }} KPM terisi
                        </span>
                    </div>
                    <div class="text-2xl font-bold text-emerald-600 tabular-nums">
                        {{ stats.percent }}%
                    </div>
                    <div class="space-y-1">
                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                            <div
                                class="h-full rounded-full bg-emerald-500 transition-all"
                                :style="{ width: `${stats.percent}%` }"
                            ></div>
                        </div>
                        <div class="text-[11px] text-slate-500 tabular-nums">
                            {{ stats.totalBnba.toLocaleString("id-ID") }} / {{ stats.totalTarget.toLocaleString("id-ID") }} PM tersinkron dengan sheet KPM
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-2xs"
            >
                <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto">
                    <div class="relative w-full sm:w-64">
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

                    <select
                        v-model="statusFilter"
                        class="h-9 w-full sm:w-auto rounded-lg border border-slate-200 bg-slate-50 py-0 pl-3 pr-8 text-xs font-semibold leading-normal text-slate-700 focus:border-primary focus:bg-white focus:outline-none cursor-pointer"
                    >
                        <option value="all">Semua Status ({{ kpmList.length }})</option>
                        <option value="complete_valid">
                            Lengkap &amp; Valid ({{ stats.kpmCompleteValid }})
                        </option>
                        <option value="complete_invalid">
                            Lengkap Bermasalah ({{ stats.kpmCompleteInvalid }})
                        </option>
                        <option value="partial">
                            Sebagian ({{ stats.kpmPartial }})
                        </option>
                        <option v-if="stats.kpmOver > 0" value="over">
                            Kelebihan ({{ stats.kpmOver }})
                        </option>
                        <option value="empty">
                            Kosong ({{ stats.kpmEmpty }})
                        </option>
                        <option value="has_invalid">
                            Ada Sel Tidak Valid ({{ stats.kpmWithInvalid }})
                        </option>
                    </select>
                </div>

                <div class="flex flex-wrap items-center gap-1.5">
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
                class="grid grid-cols-1 gap-3.5 md:grid-cols-12"
            >
                <Link
                    v-for="(kpm, idx) in filteredKpm"
                    :key="kpm.uid"
                    :href="
                        asOfDate
                            ? route('penerima-manfaat.bnba.show', {
                                  penerima_manfaat: kpm.uid,
                                  tanggal: asOfDate,
                              })
                            : route('penerima-manfaat.bnba.show', kpm.uid)
                    "
                    :class="[
                        'group flex min-w-0 flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition hover:border-primary/60 hover:shadow-md',
                        ...getKpmCardSpanClass(idx, filteredKpm.length),
                    ]"
                >
                    <div class="space-y-3">
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 flex-wrap">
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
                                        :title="
                                            kpm.total_penerima > 0 && kpm.total_bnba === kpm.total_penerima
                                                ? 'Jumlah BNBA sudah pas sesuai target KPM'
                                                : kpm.total_penerima > 0 && kpm.total_bnba > kpm.total_penerima
                                                  ? `Kelebihan ${kpm.total_bnba - kpm.total_penerima} data dari target KPM`
                                                  : kpm.total_penerima > 0
                                                    ? `Belum lengkap — kurang ${kpm.total_penerima - kpm.total_bnba} data dari target KPM`
                                                    : ''
                                        "
                                        :class="
                                            kpm.total_penerima > 0 &&
                                            kpm.total_bnba === kpm.total_penerima
                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                : kpm.total_penerima > 0 &&
                                                    kpm.total_bnba > kpm.total_penerima
                                                  ? 'border-rose-200 bg-rose-50 text-rose-700'
                                                  : kpm.total_penerima > 0
                                                    ? 'border-amber-200 bg-amber-50 text-amber-700'
                                                    : 'border-slate-200 bg-slate-50 text-slate-600'
                                        "
                                    >
                                        <CheckCircle2
                                            v-if="
                                                kpm.total_penerima > 0 &&
                                                kpm.total_bnba === kpm.total_penerima
                                            "
                                            class="h-3 w-3"
                                        />
                                        <AlertTriangle
                                            v-else-if="kpm.total_penerima > 0"
                                            class="h-3 w-3"
                                        />
                                        {{ kpm.total_bnba }} / {{ kpm.total_penerima }}
                                    </span>
                                </div>
                            </div>

                            <h2
                                class="text-sm font-bold leading-snug break-words text-slate-900 group-hover:text-primary"
                            >
                                {{ kpm.nama_kelompok }}
                            </h2>
                            <p
                                v-if="kpm.wilayah || kpm.kode_identitas"
                                class="text-[11px] leading-snug break-words text-slate-500"
                            >
                                {{
                                    [kpm.kode_identitas, kpm.wilayah]
                                        .filter(Boolean)
                                        .join(" • ")
                                }}
                            </p>
                        </div>

                        <!-- Progress Bar -->
                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                            <div
                                class="h-full rounded-full transition-all"
                                :class="
                                    kpm.total_penerima > 0 &&
                                    kpm.total_bnba === kpm.total_penerima
                                        ? 'bg-emerald-500'
                                        : kpm.total_penerima > 0 &&
                                            kpm.total_bnba > kpm.total_penerima
                                          ? 'bg-rose-500'
                                          : kpm.total_bnba > 0
                                            ? 'bg-amber-500'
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
                                class="rounded-md border px-2 py-0.5 text-[11px] font-medium tabular-nums"
                                :class="
                                    sheet.target > 0 && sheet.count === sheet.target
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                        : sheet.count > sheet.target
                                          ? 'border-rose-200 bg-rose-50 text-rose-700'
                                          : sheet.count > 0
                                            ? 'border-amber-200 bg-amber-50 text-amber-700'
                                            : 'border-slate-200 bg-slate-50 text-slate-600'
                                "
                            >
                                {{ sheet.name }}: <strong>{{ sheet.count }}/{{ sheet.target }}</strong>
                            </span>
                        </div>
                    </div>

                    <div
                        class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs"
                    >
                        <button
                            v-if="kpm.active_share_links > 0 && kpm.share_url"
                            type="button"
                            @click.prevent.stop="copyKpmShareUrl(kpm)"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg border transition-colors cursor-pointer"
                            :class="
                                copiedShareUid === kpm.uid
                                    ? 'border-emerald-400 bg-emerald-100 text-emerald-700'
                                    : 'border-emerald-200 bg-emerald-50 text-emerald-600 hover:bg-emerald-100'
                            "
                            :title="
                                copiedShareUid === kpm.uid
                                    ? 'Link berhasil disalin!'
                                    : `Klik untuk salin link publik (${kpm.active_share_links} link aktif)`
                            "
                        >
                            <Check v-if="copiedShareUid === kpm.uid" class="h-3.5 w-3.5" />
                            <Link2 v-else class="h-3.5 w-3.5" />
                        </button>
                        <span
                            v-else
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-400"
                            title="Belum ada link publik"
                        >
                            <Unlink class="h-3.5 w-3.5" />
                        </span>

                        <div class="flex flex-wrap items-center justify-end gap-1.5 min-w-0">
                            <button
                                type="button"
                                @click.prevent.stop="toggleSipgnMenu(kpm, $event)"
                                :disabled="Boolean(exportingKey)"
                                title="Export Template Excel SIPGN"
                                class="inline-flex h-7 items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50 px-2 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100 disabled:opacity-50 cursor-pointer"
                            >
                                <FileSpreadsheet class="h-3 w-3" />
                                {{
                                    exportingKey &&
                                    exportingKey.startsWith(
                                        `${kpm.uid}:sipgn:`
                                    )
                                        ? "..."
                                        : "SIPGN"
                                }}
                                <ChevronDown class="h-3 w-3" />
                            </button>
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

                        <div class="flex flex-wrap items-center justify-end gap-1.5 min-w-0">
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

        <!-- Modal Peringatan Kesesuaian Template SIPGN -->
        <Modal
            :show="sipgnIssueModal.open"
            max-width="2xl"
            @close="sipgnIssueModal.open = false"
        >
            <div class="p-5 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                            <AlertTriangle class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">
                                Template SIPGN Belum Sesuai / Data Belum Lengkap
                            </h3>
                            <p class="mt-0.5 text-xs text-slate-600">
                                {{ sipgnIssueModal.kpm?.nama_kelompok }} — {{ sipgnIssueModal.message }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="sipgnIssueModal.open = false"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 cursor-pointer"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div
                    v-if="sipgnIssueModal.issues.length > 0"
                    class="max-h-64 overflow-y-auto rounded-xl border border-rose-200 bg-rose-50/50 divide-y divide-rose-100"
                >
                    <div
                        v-for="(iss, idx) in sipgnIssueModal.issues"
                        :key="'siss-' + idx"
                        class="px-3 py-2 text-xs flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="font-semibold text-slate-800">
                            <span class="rounded bg-white px-1.5 py-0.5 text-[10px] font-bold text-slate-700 border border-slate-200 mr-1.5">
                                {{ iss.sheet }} • Baris {{ iss.row_no }}
                            </span>
                            {{ iss.nama }}
                        </div>
                        <div class="text-[11px] font-medium text-rose-700">
                            {{ (iss.problems || []).join(" • ") }}
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        @click="sipgnIssueModal.open = false"
                        class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        Tutup
                    </button>
                    <Link
                        v-if="sipgnIssueModal.kpm"
                        :href="route('penerima-manfaat.bnba.show', sipgnIssueModal.kpm.uid)"
                        class="inline-flex h-9 items-center rounded-xl border border-slate-200 bg-slate-50 px-4 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                    >
                        Lengkapi di BNBA
                    </Link>
                    <button
                        v-if="sipgnIssueModal.suggestedTemplate"
                        type="button"
                        @click="
                            const targetKpm = sipgnIssueModal.kpm;
                            const tpl = sipgnIssueModal.suggestedTemplate;
                            const scp = sipgnIssueModal.suggestedScope;
                            sipgnIssueModal.open = false;
                            exportKpmSipgn(targetKpm, tpl, scp);
                        "
                        class="h-9 rounded-xl bg-indigo-600 px-4 text-xs font-semibold text-white shadow-2xs hover:bg-indigo-700 cursor-pointer"
                    >
                        {{ sipgnIssueModal.suggestedLabel }}
                    </button>
                </div>
            </div>
        </Modal>
        <!-- Floating Dropdown Export SIPGN (Teleport agar tidak terpotong card/sidebar) -->
        <Teleport to="body">
            <div
                v-if="openSipgnMenuUid && sipgnMenuAnchor.kpm"
                @click.stop
                class="fixed z-50 rounded-xl border border-slate-200 bg-white p-1.5 shadow-2xl"
                :style="{
                    ...(sipgnMenuAnchor.top !== null ? { top: `${sipgnMenuAnchor.top}px` } : {}),
                    ...(sipgnMenuAnchor.bottom !== null ? { bottom: `${sipgnMenuAnchor.bottom}px` } : {}),
                    left: `${sipgnMenuAnchor.left}px`,
                    width: `${sipgnMenuAnchor.width}px`,
                }"
            >
                <div class="px-2 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    Export Template SIPGN — {{ sipgnMenuAnchor.kpm.nama_kelompok }}
                </div>
                <button
                    v-for="opt in getSipgnOptionsForKpm(sipgnMenuAnchor.kpm)"
                    :key="'tp-' + opt.id"
                    type="button"
                    @click.prevent.stop="
                        exportKpmSipgn(
                            sipgnMenuAnchor.kpm,
                            opt.templateKey,
                            opt.scope
                        )
                    "
                    class="flex w-full items-center justify-between gap-2.5 rounded-lg px-2.5 py-2 text-left text-xs font-medium text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 cursor-pointer"
                >
                    <span class="truncate">{{ opt.label }}</span>
                    <span
                        v-if="sipgnMenuAnchor.kpm.sipgn_status?.[opt.id]"
                        class="shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-bold tabular-nums"
                        :class="
                            sipgnMenuAnchor.kpm.sipgn_status[opt.id].status === 'ready'
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                : sipgnMenuAnchor.kpm.sipgn_status[opt.id].status === 'invalid'
                                  ? 'border-rose-200 bg-rose-50 text-rose-700'
                                  : 'border-slate-200 bg-slate-50 text-slate-500'
                        "
                    >
                        {{
                            sipgnMenuAnchor.kpm.sipgn_status[opt.id].status === 'ready'
                                ? `Siap (${sipgnMenuAnchor.kpm.sipgn_status[opt.id].total})`
                                : sipgnMenuAnchor.kpm.sipgn_status[opt.id].status === 'invalid'
                                  ? `${sipgnMenuAnchor.kpm.sipgn_status[opt.id].issues} Masalah`
                                  : 'Kosong'
                        }}
                    </span>
                </button>
            </div>
        </Teleport>
    </AppLayout>
</template>
