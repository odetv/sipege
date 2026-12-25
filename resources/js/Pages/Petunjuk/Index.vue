<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from "vue";
import { Deferred, Head, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import OperationalSkeleton from "@/Components/Skeletons/OperationalSkeleton.vue";
import {
    BookOpen,
    FileCheck2,
    FileText,
    BookMarked,
    Search,
    Filter,
    Eye,
    Download,
    ExternalLink,
    X,
    ChevronRight,
    ChevronLeft,
    Building2,
    Globe,
    LayoutGrid,
    List,
    Maximize2,
    Minimize2,
    Info,
    Laptop,
    ShieldCheck,
    CheckCircle2,
    AlertTriangle,
    ArrowRight,
    ListChecks,
    Check,
    RotateCcw,
    Compass,
    ChevronDown,
} from "lucide-vue-next";
import { generateSystemGuidePdf } from "@/Services/systemGuidePdfHelper";
import { usePermissions } from "@/Services/permissions";

const props = defineProps({
    documents: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Object,
        default: () => ({}),
    },
    summary: {
        type: Object,
        default: () => ({}),
    },
    activeType: {
        type: String,
        default: "all", // 'all' | 'sop' | 'juknis' | 'pedoman'
    },
    selectedId: {
        type: String,
        default: null,
    },
});

const page = usePage();
const { can } = usePermissions();
const user = computed(() => page.props.auth?.user || {});
const unitSppg = computed(() => page.props.unitSppg || null);

const allowedGuideTypes = computed(() => {
    const out = [];
    if (can("petunjuk", "menu_sop")) out.push("sop");
    if (can("petunjuk", "menu_juknis")) out.push("juknis");
    if (can("petunjuk", "menu_pedoman")) out.push("pedoman");
    if (can("petunjuk", "menu_buku_saku")) out.push("buku-saku");
    if (can("petunjuk", "menu_sistem")) out.push("sistem");
    return out;
});

const selectedType = ref(
    props.activeType && props.activeType !== "all"
        ? props.activeType
        : allowedGuideTypes.value.length === 5
          ? "all"
          : (allowedGuideTypes.value[0] || "all"),
);
const searchQuery = ref("");
const selectedCategory = ref("all");
const viewMode = ref("grid"); // 'grid' | 'list'
const activeDoc = ref(null);
const isPreviewModalOpen = ref(false);
const isFullscreen = ref(true);

watch(
    () => props.activeType,
    (newVal) => {
        if (newVal) selectedType.value = newVal;
    },
);

const typeTabs = computed(() => {
    const list = [];
    if (allowedGuideTypes.value.length > 1) {
        list.push({
            id: "all",
            label: "Semua Petunjuk",
            count: props.documents.filter((d) => allowedGuideTypes.value.includes(d.type)).length,
            icon: BookOpen,
        });
    }
    if (can("petunjuk", "menu_sop")) {
        list.push({
            id: "sop",
            label: "SOP",
            count: props.summary.total_sop ?? props.documents.filter((d) => d.type === "sop").length,
            icon: FileCheck2,
        });
    }
    if (can("petunjuk", "menu_juknis")) {
        list.push({
            id: "juknis",
            label: "Juknis",
            count: props.summary.total_juknis ?? props.documents.filter((d) => d.type === "juknis").length,
            icon: FileText,
        });
    }
    if (can("petunjuk", "menu_pedoman")) {
        list.push({
            id: "pedoman",
            label: "Pedoman",
            count: props.summary.total_pedoman ?? props.documents.filter((d) => d.type === "pedoman").length,
            icon: BookMarked,
        });
    }
    if (can("petunjuk", "menu_buku_saku")) {
        list.push({
            id: "buku-saku",
            label: "Buku Saku",
            count: props.summary.total_buku_saku ?? props.documents.filter((d) => d.type === "buku-saku").length,
            icon: BookOpen,
        });
    }
    if (can("petunjuk", "menu_sistem")) {
        list.push({
            id: "sistem",
            label: "Sistem",
            count: props.summary.total_sistem ?? props.documents.filter((d) => d.type === "sistem").length,
            icon: Laptop,
        });
    }
    return list;
});

function setTypeTab(typeId) {
    selectedType.value = typeId;
    selectedCategory.value = "all";
    try {
        const targetRoute =
            typeId === "sop"
                ? route("petunjuk.sop")
                : typeId === "juknis"
                  ? route("petunjuk.juknis")
                  : typeId === "pedoman"
                    ? route("petunjuk.pedoman")
                    : typeId === "buku-saku"
                      ? route("petunjuk.buku-saku")
                      : typeId === "sistem"
                        ? route("petunjuk.sistem")
                        : route("petunjuk.index");
        window.history.replaceState({}, "", targetRoute);
    } catch {
        // Fallback aman bila route helper tidak tersedia
    }
}

const availableCategories = computed(() => {
    const docs =
        selectedType.value === "all"
            ? props.documents
            : props.documents.filter((d) => d.type === selectedType.value);

    const map = { all: docs.length };
    docs.forEach((d) => {
        const cat = d.category || "Umum";
        map[cat] = (map[cat] || 0) + 1;
    });
    return map;
});

const categoryColors = {
    "Perencanaan & Pengadaan": {
        bg: "bg-indigo-50 text-indigo-700 border-indigo-200",
        dot: "bg-indigo-500",
    },
    "Penerimaan & Penyimpanan Bahan": {
        bg: "bg-amber-50 text-amber-700 border-amber-200",
        dot: "bg-amber-500",
    },
    "Persiapan & Pengolahan Makanan": {
        bg: "bg-emerald-50 text-emerald-700 border-emerald-200",
        dot: "bg-emerald-500",
    },
    "Pemorsian & Distribusi": {
        bg: "bg-blue-50 text-blue-700 border-blue-200",
        dot: "bg-blue-500",
    },
    "Pengendalian Mutu & Keamanan Pangan": {
        bg: "bg-rose-50 text-rose-700 border-rose-200",
        dot: "bg-rose-500",
    },
    "Sanitasi, Higiene & Pemeliharaan": {
        bg: "bg-purple-50 text-purple-700 border-purple-200",
        dot: "bg-purple-500",
    },
    "Petunjuk Teknis (Juknis)": {
        bg: "bg-cyan-50 text-cyan-700 border-cyan-200",
        dot: "bg-cyan-500",
    },
    "Pedoman Operasional": {
        bg: "bg-teal-50 text-teal-700 border-teal-200",
        dot: "bg-teal-500",
    },
    "Buku Saku": {
        bg: "bg-orange-50 text-orange-700 border-orange-200",
        dot: "bg-orange-500",
    },
    "Panduan Awal & Dashboard": {
        bg: "bg-violet-50 text-violet-700 border-violet-200",
        dot: "bg-violet-500",
    },
    "Panduan Data Master": {
        bg: "bg-blue-50 text-blue-700 border-blue-200",
        dot: "bg-blue-500",
    },
    "Panduan Operasional & Gizi": {
        bg: "bg-emerald-50 text-emerald-700 border-emerald-200",
        dot: "bg-emerald-500",
    },
    "Panduan Keuangan & Pengadaan": {
        bg: "bg-amber-50 text-amber-800 border-amber-200",
        dot: "bg-amber-500",
    },
    "Panduan Pelaporan": {
        bg: "bg-rose-50 text-rose-700 border-rose-200",
        dot: "bg-rose-500",
    },
    "Panduan Arsip & Lainnya": {
        bg: "bg-indigo-50 text-indigo-700 border-indigo-200",
        dot: "bg-indigo-500",
    },
};

function getCategoryStyle(catName) {
    return (
        categoryColors[catName] || {
            bg: "bg-slate-50 text-slate-700 border-slate-200",
            dot: "bg-slate-500",
        }
    );
}

function getTypeBadgeStyle(type) {
    if (type === "sop") return "bg-indigo-600 text-white";
    if (type === "juknis") return "bg-cyan-600 text-white";
    if (type === "pedoman") return "bg-teal-600 text-white";
    if (type === "buku-saku") return "bg-orange-600 text-white";
    if (type === "sistem") return "bg-violet-600 text-white";
    return "bg-slate-700 text-white";
}

function getTypeIconBoxStyle(type) {
    if (type === "sop") return "bg-indigo-50 text-indigo-600 border-indigo-100";
    if (type === "juknis") return "bg-cyan-50 text-cyan-600 border-cyan-100";
    if (type === "pedoman") return "bg-teal-50 text-teal-600 border-teal-100";
    if (type === "buku-saku") return "bg-orange-50 text-orange-600 border-orange-100";
    if (type === "sistem") return "bg-violet-50 text-violet-600 border-violet-100";
    return "bg-rose-50 text-rose-600 border-rose-100";
}

function getTypeIconComponent(type) {
    if (type === "sop") return FileCheck2;
    if (type === "pedoman") return BookMarked;
    if (type === "buku-saku") return BookOpen;
    if (type === "sistem") return Laptop;
    return FileText;
}

const filteredDocuments = computed(() => {
    return props.documents.filter((doc) => {
        if (!allowedGuideTypes.value.includes(doc.type)) {
            return false;
        }
        const matchesType =
            selectedType.value === "all" || doc.type === selectedType.value;

        const matchesCategory =
            selectedCategory.value === "all" ||
            doc.category === selectedCategory.value;

        const q = searchQuery.value.toLowerCase().trim();
        const stepsText = Array.isArray(doc.steps)
            ? doc.steps
                  .map((s) => {
                      const subs = Array.isArray(s.sub_steps) ? s.sub_steps.join(" ") : "";
                      const flds = Array.isArray(s.fields) ? s.fields.join(" ") : "";
                      return `${s.title || ""} ${s.detail || ""} ${subs} ${flds}`;
                  })
                  .join(" ")
                  .toLowerCase()
            : "";
        const matchesQuery =
            !q ||
            doc.title.toLowerCase().includes(q) ||
            doc.code.toLowerCase().includes(q) ||
            (doc.short_title && doc.short_title.toLowerCase().includes(q)) ||
            (doc.description && doc.description.toLowerCase().includes(q)) ||
            (doc.overview && doc.overview.toLowerCase().includes(q)) ||
            (doc.category && doc.category.toLowerCase().includes(q)) ||
            stepsText.includes(q) ||
            String(doc.number).includes(q);

        return matchesType && matchesCategory && matchesQuery;
    });
});

function openPreview(doc) {
    activeDoc.value = doc;
    isPdfFrameLoading.value = doc?.type !== "sistem";
    isFullscreen.value = true;
    isPreviewModalOpen.value = true;
    document.body.style.overflow = "hidden";
}

function closePreview() {
    isPreviewModalOpen.value = false;
    activeDoc.value = null;
    isPdfFrameLoading.value = false;
    isFullscreen.value = true;
    document.body.style.overflow = "";
}

function toggleFullscreen() {
    isFullscreen.value = !isFullscreen.value;
}

function navigateDoc(direction) {
    if (!activeDoc.value) return;
    const currentList = filteredDocuments.value;
    const currentIndex = currentList.findIndex((d) => d.id === activeDoc.value.id);
    if (currentIndex === -1) return;

    let targetIndex = currentIndex + direction;
    if (targetIndex < 0) targetIndex = currentList.length - 1;
    if (targetIndex >= currentList.length) targetIndex = 0;

    activeDoc.value = currentList[targetIndex];
}

function handleKeydown(e) {
    if (!isPreviewModalOpen.value) return;
    if (e.key === "Escape") {
        closePreview();
    } else if (e.key === "ArrowLeft") {
        navigateDoc(-1);
    } else if (e.key === "ArrowRight") {
        navigateDoc(1);
    }
}

const isPdfFrameLoading = ref(false);

onMounted(() => {
    window.addEventListener("keydown", handleKeydown);
    if (props.selectedId && props.documents.length > 0) {
        const found = props.documents.find((d) => d.id === props.selectedId);
        if (found) openPreview(found);
    }
});

watch(
    () => props.documents,
    (docs) => {
        if (props.selectedId && !activeDoc.value && Array.isArray(docs) && docs.length > 0) {
            const found = docs.find((d) => d.id === props.selectedId);
            if (found) openPreview(found);
        }
    },
);

onUnmounted(() => {
    window.removeEventListener("keydown", handleKeydown);
    document.body.style.overflow = "";
});

const pageTitle = computed(() => {
    switch (selectedType.value) {
        case "sop":
            return "SOP - Petunjuk & Pedoman SPPG";
        case "juknis":
            return "Juknis - Petunjuk & Pedoman SPPG";
        case "pedoman":
            return "Pedoman - Petunjuk & Pedoman SPPG";
        case "buku-saku":
            return "Buku Saku - Petunjuk & Pedoman SPPG";
        case "sistem":
            return "Sistem - Panduan Penggunaan SIPEGE";
        default:
            return "Petunjuk & Pedoman SPPG";
    }
});

function openRelatedFeature(doc, routeName = null) {
    const target = routeName || doc?.target_route;
    if (!target) return;
    closePreview();
    try {
        router.visit(route(target));
    } catch {
        // Abaikan bila rute belum tersedia untuk peran tertentu
    }
}

// State Interaktif Panduan Sistem (Checklist Progress & Step Aktif)
const GUIDE_PROGRESS_STORAGE_KEY = "sipege_system_guide_progress_v1";
const checkedStepsByDoc = ref({});
const activeStepIdx = ref(0);
const collapsedStepsMap = ref({});

function loadGuideProgress() {
    if (typeof window === "undefined") return;
    try {
        const raw = localStorage.getItem(GUIDE_PROGRESS_STORAGE_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed && typeof parsed === "object") {
                checkedStepsByDoc.value = parsed;
            }
        }
    } catch {
        // Abaikan error storage
    }
}

function saveGuideProgress() {
    if (typeof window === "undefined") return;
    try {
        localStorage.setItem(GUIDE_PROGRESS_STORAGE_KEY, JSON.stringify(checkedStepsByDoc.value));
    } catch {
        // Abaikan error storage
    }
}

function isStepChecked(docId, idx) {
    return Boolean(checkedStepsByDoc.value?.[docId]?.[idx]);
}

function toggleStepChecked(docId, idx) {
    const current = { ...(checkedStepsByDoc.value[docId] || {}) };
    if (current[idx]) {
        delete current[idx];
    } else {
        current[idx] = true;
    }
    checkedStepsByDoc.value = {
        ...checkedStepsByDoc.value,
        [docId]: current,
    };
    saveGuideProgress();
}

function resetDocProgress(docId) {
    const copy = { ...checkedStepsByDoc.value };
    delete copy[docId];
    checkedStepsByDoc.value = copy;
    saveGuideProgress();
}

const completedStepsCount = computed(() => {
    if (!activeDoc.value || activeDoc.value.type !== "sistem") return 0;
    const map = checkedStepsByDoc.value[activeDoc.value.id] || {};
    return Object.values(map).filter(Boolean).length;
});

const totalActiveSteps = computed(() => {
    if (!activeDoc.value || !Array.isArray(activeDoc.value.steps)) return 0;
    return activeDoc.value.steps.length;
});

const progressPercent = computed(() => {
    if (totalActiveSteps.value === 0) return 0;
    return Math.round((completedStepsCount.value / totalActiveSteps.value) * 100);
});

function isStepCollapsed(idx) {
    return Boolean(collapsedStepsMap.value[idx]);
}

function toggleStepCollapse(idx) {
    collapsedStepsMap.value = {
        ...collapsedStepsMap.value,
        [idx]: !collapsedStepsMap.value[idx],
    };
}

function jumpToStep(idx) {
    activeStepIdx.value = idx;
    if (collapsedStepsMap.value[idx]) {
        collapsedStepsMap.value = {
            ...collapsedStepsMap.value,
            [idx]: false,
        };
    }
    if (typeof document !== "undefined") {
        const el = document.getElementById(`guide-step-${idx}`);
        if (el) {
            el.scrollIntoView({ behavior: "smooth", block: "nearest" });
        }
    }
}

watch(
    () => activeDoc.value?.id,
    () => {
        activeStepIdx.value = 0;
        collapsedStepsMap.value = {};
    },
);

loadGuideProgress();

const isDownloadingPdf = ref(false);
async function downloadSystemGuidePdf(doc) {
    if (!doc || doc.type !== "sistem" || isDownloadingPdf.value) return;
    isDownloadingPdf.value = true;
    try {
        await generateSystemGuidePdf(doc);
    } catch {
        window.open(doc.stream_url, "_blank", "noopener,noreferrer");
    } finally {
        isDownloadingPdf.value = false;
    }
}
</script>

<template>
    <AppLayout
        title="Petunjuk & Pedoman SPPG"
        subtitle="Pusat dokumen resmi SOP, Petunjuk Teknis (Juknis), dan Pedoman Operasional SPPG"
        :user="user"
        :unit-sppg="unitSppg"
    >
        <Head :title="pageTitle" />

        <Deferred :data="['documents', 'categories', 'summary']">
            <template #fallback>
                <OperationalSkeleton variant="petunjuk" />
            </template>

            <div class="space-y-5">
            <!-- ─── 1. HERO HEADER BANNER (GAYA ASET DIGITAL) ───────────────────── -->
            <div
                class="p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4 relative overflow-hidden"
            >
                <div class="space-y-2 max-w-2xl">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-primary/10 text-primary text-[11px] font-bold border border-primary/20">
                            <BookOpen class="w-3.5 h-3.5" />
                            <span>Dokumen Acuan Resmi BGN &amp; SPPG</span>
                        </span>
                        <span
                            v-if="unitSppg?.id"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200"
                        >
                            <Building2 class="w-3.5 h-3.5 text-indigo-600" />
                            <span>{{ unitSppg.nama }}</span>
                            <span v-if="unitSppg.id_sppg" class="font-mono text-indigo-700">({{ unitSppg.id_sppg }})</span>
                        </span>
                    </div>
                    <div class="flex items-center gap-2 sm:gap-3 flex-wrap">
                        <h1 class="text-xl sm:text-2xl font-black tracking-tight text-slate-900">
                            Petunjuk &amp; Pedoman SPPG
                        </h1>
                        <span class="text-xs px-2.5 py-0.5 rounded-md bg-indigo-50 text-indigo-700 font-bold border border-indigo-200">
                            {{ documents.length }} Berkas
                        </span>
                        <span class="inline-flex items-center gap-1 text-[11px] px-2.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-bold border border-emerald-200">
                            <Globe class="w-3 h-3" />
                            <span>Publik</span>
                        </span>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                        Kumpulan dokumen resmi Standar Operasional Prosedur (SOP), Petunjuk Teknis (Juknis), Pedoman Penyelenggaraan Makan Bergizi Gratis (MBG), serta <strong>Panduan Sistem SIPEGE</strong> yang bersifat <strong>Publik</strong> (lihat dan unduh).
                    </p>
                </div>

                <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
                    <div class="flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/80">
                        <button
                            type="button"
                            @click="viewMode = 'grid'"
                            :class="[
                                'p-2 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer',
                                viewMode === 'grid'
                                    ? 'bg-white text-primary shadow-xs font-bold'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                            title="Tampilan Grid Galeri"
                        >
                            <LayoutGrid class="w-4 h-4" />
                            <span class="hidden sm:inline">Grid</span>
                        </button>

                        <button
                            type="button"
                            @click="viewMode = 'list'"
                            :class="[
                                'p-2 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer',
                                viewMode === 'list'
                                    ? 'bg-white text-primary shadow-xs font-bold'
                                    : 'text-slate-600 hover:text-slate-900',
                            ]"
                            title="Tampilan Daftar Tabel"
                        >
                            <List class="w-4 h-4" />
                            <span class="hidden sm:inline">List</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ─── 2. KATEGORI TABS (SEMUA / SOP / JUKNIS / PEDOMAN) ──────────── -->
            <div class="flex items-center gap-2 overflow-x-auto pb-1 scrollbar-none">
                <button
                    v-for="tab in typeTabs"
                    :key="tab.id"
                    type="button"
                    @click="setTypeTab(tab.id)"
                    :class="[
                        'px-4 py-2.5 rounded-xl font-bold text-xs sm:text-sm whitespace-nowrap transition-all duration-150 flex items-center gap-2 cursor-pointer border shadow-2xs',
                        selectedType === tab.id
                            ? 'bg-primary text-white border-primary shadow-sm shadow-primary/25'
                            : 'bg-white text-slate-600 border-slate-200/80 hover:bg-slate-50 hover:text-slate-900',
                    ]"
                >
                    <component :is="tab.icon" class="w-4 h-4 shrink-0" />
                    <span>{{ tab.label }}</span>
                    <span
                        :class="[
                            'px-2 py-0.5 text-[11px] font-extrabold rounded-md',
                            selectedType === tab.id
                                ? 'bg-white/20 text-white'
                                : 'bg-slate-100 text-slate-600 border border-slate-200',
                        ]"
                    >
                        {{ tab.count }}
                    </span>
                </button>
            </div>

            <!-- ─── 3. METRIC CARDS (KLIK UNTUK FILTER CEPAT) ───────────────────── -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 sm:gap-4">
                <button
                    type="button"
                    @click="setTypeTab('all')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        selectedType === 'all'
                            ? 'bg-blue-50/70 border-blue-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Semua Petunjuk</span>
                        <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100">
                            <BookOpen class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-slate-900">{{ summary.total_petunjuk || documents.length }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Total dokumen publik</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="setTypeTab('sop')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        selectedType === 'sop'
                            ? 'bg-indigo-50/70 border-indigo-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">SOP</span>
                        <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center border border-indigo-100">
                            <FileCheck2 class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-indigo-700">{{ summary.total_sop || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Standar operasional prosedur</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="setTypeTab('juknis')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        selectedType === 'juknis'
                            ? 'bg-cyan-50/70 border-cyan-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Juknis</span>
                        <div class="w-8 h-8 rounded-xl bg-cyan-50 text-cyan-600 flex items-center justify-center border border-cyan-100">
                            <FileText class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-cyan-700">{{ summary.total_juknis || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Petunjuk teknis tata kelola</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="setTypeTab('pedoman')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        selectedType === 'pedoman'
                            ? 'bg-teal-50/70 border-teal-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Pedoman</span>
                        <div class="w-8 h-8 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center border border-teal-100">
                            <BookMarked class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-teal-700">{{ summary.total_pedoman || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Buku panduan SPPG</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="setTypeTab('buku-saku')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        selectedType === 'buku-saku'
                            ? 'bg-orange-50/70 border-orange-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Buku Saku</span>
                        <div class="w-8 h-8 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center border border-orange-100">
                            <BookOpen class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-orange-700">{{ summary.total_buku_saku || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Panduan ringkas lapangan</p>
                    </div>
                </button>

                <button
                    type="button"
                    @click="setTypeTab('sistem')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between text-left w-full',
                        selectedType === 'sistem'
                            ? 'bg-violet-50/70 border-violet-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between w-full">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Sistem</span>
                        <div class="w-8 h-8 rounded-xl bg-violet-50 text-violet-600 flex items-center justify-center border border-violet-100">
                            <Laptop class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-violet-700">{{ summary.total_sistem || 0 }}</div>
                        <p class="text-[11px] text-slate-600 mt-0.5">Tutorial &amp; tata cara fitur SIPEGE</p>
                    </div>
                </button>
            </div>

            <!-- ─── 4. SEARCH & FILTER TOOLBAR ──────────────────────────────────── -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full lg:w-auto">
                    <div class="relative w-full sm:w-72">
                        <Search class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-500" />
                        <input
                            type="text"
                            v-model="searchQuery"
                            aria-label="Cari SOP, Juknis, Pedoman, atau Sistem"
                            placeholder="Cari SOP, Juknis, Pedoman, atau Sistem..."
                            class="w-full pl-9 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            aria-label="Bersihkan pencarian"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700 cursor-pointer"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto min-w-0">
                        <Filter class="w-4 h-4 text-slate-500 shrink-0" />
                        <select
                            v-model="selectedCategory"
                            aria-label="Filter klaster dokumen"
                            class="w-full sm:w-auto min-w-0 max-w-full bg-slate-50 border border-slate-200 text-slate-700 text-xs sm:text-sm rounded-xl px-3 py-2 focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary font-semibold truncate"
                        >
                            <option value="all">
                                Semua Klaster ({{ availableCategories.all || 0 }})
                            </option>
                            <option
                                v-for="(count, catName) in availableCategories"
                                :key="catName"
                                v-show="catName !== 'all'"
                                :value="catName"
                            >
                                {{ catName }} ({{ count }})
                            </option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-between sm:justify-end gap-3 text-xs text-slate-600 font-medium">
                    <span>
                        Menampilkan <strong class="text-slate-800">{{ filteredDocuments.length }}</strong> dari {{ documents.length }} berkas
                    </span>
                </div>
            </div>

            <!-- ─── 5. DAFTAR DOKUMEN: GRID GALLERY VIEW ────────────────────────── -->
            <div v-if="filteredDocuments.length > 0 && viewMode === 'grid'" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                <div
                    v-for="doc in filteredDocuments"
                    :key="doc.id"
                    class="group bg-white rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-slate-300 transition-all overflow-hidden flex flex-col min-w-0"
                >
                    <!-- Thumbnail Visual Area -->
                    <button
                        type="button"
                        aria-label="Pratinjau dokumen"
                        class="relative aspect-[4/3] w-full bg-slate-100/80 border-b border-slate-100 flex items-center justify-center p-4 overflow-hidden cursor-pointer"
                        style="background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 16px 16px;"
                        @click="openPreview(doc)"
                    >
                        <div class="flex flex-col items-center justify-center space-y-2">
                            <div
                                :class="[
                                    'w-14 h-14 rounded-2xl flex items-center justify-center border shadow-2xs transition-transform duration-300 group-hover:scale-105',
                                    getTypeIconBoxStyle(doc.type),
                                ]"
                            >
                                <component :is="getTypeIconComponent(doc.type)" class="w-7 h-7" />
                            </div>
                            <span
                                :class="[
                                    'px-2.5 py-0.5 rounded-md text-[10px] font-black tracking-wider shadow-2xs',
                                    getTypeBadgeStyle(doc.type),
                                ]"
                            >
                                {{ doc.code }}
                            </span>
                        </div>

                        <div class="absolute inset-0 bg-slate-900/20 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                            <span class="px-3 py-1.5 rounded-lg bg-white/95 text-slate-900 text-xs font-bold shadow-sm flex items-center gap-1">
                                <Eye class="w-3.5 h-3.5" />
                                <span>Pratinjau</span>
                            </span>
                        </div>

                        <!-- Flag Publik Read-Only -->
                        <span
                            class="absolute top-2.5 left-2.5 z-10 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-extrabold border shadow-2xs bg-emerald-50 text-emerald-700 border-emerald-200"
                            title="Dokumen Publik Resmi (hanya dapat dilihat dan diunduh)"
                        >
                            <Globe class="w-3 h-3" />
                            <span>Publik</span>
                        </span>

                        <span class="absolute top-2.5 right-2.5 px-2 py-0.5 rounded-md bg-white text-slate-700 text-[10px] font-extrabold border border-slate-200/80 shadow-2xs">
                            {{ doc.type === 'sistem' ? 'PANDUAN' : 'PDF' }}
                        </span>
                    </button>

                    <!-- Card Info & Actions -->
                    <div class="p-4 space-y-3 flex-1 flex flex-col justify-between min-w-0">
                        <div class="space-y-1.5 min-w-0">
                            <span
                                :class="[
                                    'text-[10.5px] font-semibold px-2 py-0.5 rounded-md border inline-flex items-center gap-1 max-w-full truncate',
                                    getCategoryStyle(doc.category).bg,
                                ]"
                            >
                                <span :class="['w-1.5 h-1.5 rounded-xs shrink-0', getCategoryStyle(doc.category).dot]"></span>
                                <span class="truncate">{{ doc.category }}</span>
                            </span>

                            <button
                                type="button"
                                class="text-left block w-full text-xs sm:text-sm font-bold text-slate-900 line-clamp-2 leading-snug group-hover:text-primary transition-colors cursor-pointer"
                                :title="doc.title"
                                @click="openPreview(doc)"
                            >
                                {{ doc.title }}
                            </button>
                            <p v-if="doc.description" class="text-[11px] text-slate-600 line-clamp-2 leading-relaxed">
                                {{ doc.description }}
                            </p>
                            <p class="text-[10.5px] text-slate-600 truncate font-mono" :title="doc.filename">
                                {{ doc.filename }}
                            </p>
                        </div>

                        <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold text-slate-600 font-mono">
                                {{ doc.size_formatted }}
                            </span>

                            <div class="flex items-center gap-1">
                                <button
                                    type="button"
                                    @click="openPreview(doc)"
                                    aria-label="Pratinjau dokumen"
                                    class="p-1.5 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition cursor-pointer"
                                    title="Pratinjau Dokumen"
                                >
                                    <Maximize2 class="w-3.5 h-3.5" />
                                </button>
                                <a
                                    :href="doc.stream_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition"
                                    title="Buka di Tab Baru"
                                >
                                    <ExternalLink class="w-3.5 h-3.5" />
                                </a>
                                <button
                                    v-if="doc.type === 'sistem'"
                                    type="button"
                                    @click="downloadSystemGuidePdf(doc)"
                                    :disabled="isDownloadingPdf"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-primary hover:bg-primary/90 text-white text-[11px] font-bold shadow-2xs transition cursor-pointer disabled:opacity-50"
                                    title="Unduh Panduan Sistem PDF"
                                >
                                    <Download class="w-3 h-3" />
                                    <span>Unduh</span>
                                </button>
                                <a
                                    v-else
                                    :href="doc.download_url"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-primary hover:bg-primary/90 text-white text-[11px] font-bold shadow-2xs transition"
                                    title="Unduh Dokumen PDF"
                                >
                                    <Download class="w-3 h-3" />
                                    <span>Unduh</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ─── 6. DAFTAR DOKUMEN: LIST / TABLE VIEW ────────────────────────── -->
            <div v-else-if="filteredDocuments.length > 0 && viewMode === 'list'" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs sm:text-sm">
                        <thead class="bg-slate-50 border-b border-slate-200/80 text-slate-500 font-bold uppercase tracking-wider text-[10.5px]">
                            <tr>
                                <th class="py-3.5 px-4 text-center w-28 whitespace-nowrap">Kode</th>
                                <th class="py-3.5 px-4 min-w-[260px]">Nama Dokumen</th>
                                <th class="py-3.5 px-4 whitespace-nowrap">Klaster / Kategori</th>
                                <th class="py-3.5 px-4 whitespace-nowrap">Status</th>
                                <th class="py-3.5 px-4 whitespace-nowrap">Ukuran</th>
                                <th class="py-3.5 px-4 text-right whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="doc in filteredDocuments"
                                :key="doc.id"
                                class="hover:bg-slate-50/80 transition-colors cursor-pointer"
                                @click="openPreview(doc)"
                            >
                                <td class="py-3 px-4 text-center whitespace-nowrap">
                                    <span
                                        :class="[
                                            'font-extrabold px-2.5 py-1 rounded-lg text-xs whitespace-nowrap inline-block tracking-wider',
                                            getTypeBadgeStyle(doc.type),
                                        ]"
                                    >
                                        {{ doc.code }}
                                    </span>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-bold text-slate-900">{{ doc.title }}</div>
                                    <div v-if="doc.description" class="text-[11px] text-slate-500 line-clamp-1 max-w-xl">{{ doc.description }}</div>
                                    <div class="text-[10.5px] font-mono text-slate-400">{{ doc.filename }}</div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        :class="[
                                            'text-[11px] font-semibold px-2.5 py-0.5 rounded-md border inline-flex items-center gap-1 whitespace-nowrap',
                                            getCategoryStyle(doc.category).bg,
                                        ]"
                                    >
                                        <span :class="['w-1.5 h-1.5 rounded-xs shrink-0', getCategoryStyle(doc.category).dot]"></span>
                                        <span>{{ doc.category }}</span>
                                    </span>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border bg-emerald-50 text-emerald-700 border-emerald-200"
                                        title="Dokumen Publik Resmi (hanya dapat dilihat dan diunduh)"
                                    >
                                        <Globe class="w-3 h-3" />
                                        <span>Publik</span>
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-xs font-mono font-semibold text-slate-600 whitespace-nowrap">
                                    {{ doc.size_formatted }}
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap" @click.stop>
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="openPreview(doc)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                                        >
                                            <Eye class="w-3.5 h-3.5" />
                                            <span>Pratinjau</span>
                                        </button>
                                        <a
                                            :href="doc.stream_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 border border-slate-200 transition"
                                            title="Buka di Tab Baru"
                                        >
                                            <ExternalLink class="w-3.5 h-3.5" />
                                        </a>
                                        <button
                                            v-if="doc.type === 'sistem'"
                                            type="button"
                                            @click="downloadSystemGuidePdf(doc)"
                                            :disabled="isDownloadingPdf"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-bold shadow-2xs transition cursor-pointer disabled:opacity-50"
                                        >
                                            <Download class="w-3.5 h-3.5" />
                                            <span>Unduh</span>
                                        </button>
                                        <a
                                            v-else
                                            :href="doc.download_url"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-bold shadow-2xs transition"
                                        >
                                            <Download class="w-3.5 h-3.5" />
                                            <span>Unduh</span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ─── 7. EMPTY STATE ─────────────────────────────────────────────── -->
            <div v-else class="bg-white rounded-2xl border border-slate-200/80 p-10 text-center max-w-lg mx-auto shadow-2xs space-y-3">
                <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto text-slate-400">
                    <FileText class="w-6 h-6" />
                </div>
                <div class="space-y-1">
                    <h3 class="text-sm sm:text-base font-extrabold text-slate-900">Tidak ada dokumen ditemukan</h3>
                    <p class="text-xs text-slate-500 leading-relaxed">
                        {{ searchQuery || selectedCategory !== 'all' || selectedType !== 'all' ? 'Tidak ada dokumen yang sesuai dengan filter atau pencarian Anda.' : 'Belum ada dokumen petunjuk publik yang tersedia.' }}
                    </p>
                </div>
                <div class="flex items-center justify-center gap-2 pt-1">
                    <button
                        v-if="searchQuery || selectedCategory !== 'all' || selectedType !== 'all'"
                        type="button"
                        @click="
                            searchQuery = '';
                            selectedCategory = 'all';
                            setTypeTab('all');
                        "
                        class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                    >
                        Reset Filter
                    </button>
                </div>
            </div>
        </div>
        </Deferred>

        <!-- ─── MODAL PRATINJAU FULL-SCREEN CLEAN (PDF & PANDUAN SISTEM) ─── -->
        <Teleport to="body">
            <div
                v-if="isPreviewModalOpen && activeDoc"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                @keydown.esc="closePreview"
                :class="[
                    'fixed inset-0 z-[99999] flex overflow-hidden bg-slate-950/85 animate-in fade-in duration-150',
                    isFullscreen ? 'p-0 items-stretch justify-stretch' : 'p-2 sm:p-4 items-center justify-center',
                ]"
            >
                <div
                    :class="[
                        'bg-white flex flex-col overflow-hidden transition-all duration-150 min-w-0 min-h-0',
                        isFullscreen
                            ? 'w-full h-full max-w-none rounded-none border-0 shadow-none pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)]'
                            : 'w-full max-w-[1440px] h-full max-h-[94dvh] rounded-2xl border border-slate-200 shadow-lg',
                    ]"
                >
                    <!-- Header Modal Bersih & Responsif di HP -->
                    <div
                        class="px-3.5 py-2.5 sm:px-6 sm:py-3 bg-slate-900 text-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 sm:gap-3 shrink-0 border-b border-slate-800"
                    >
                        <!-- Baris Atas (Mobile: Badge + Judul + Tombol Tutup; Desktop: Info Kiri) -->
                        <div class="flex items-start sm:items-center justify-between gap-2.5 min-w-0 flex-1">
                            <div class="flex items-start sm:items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                                <span
                                    :class="[
                                        'px-2 py-0.5 sm:px-2.5 sm:py-1 text-[11px] sm:text-xs font-black rounded-lg tracking-wide shrink-0 shadow-xs whitespace-nowrap mt-0.5 sm:mt-0',
                                        getTypeBadgeStyle(activeDoc.type),
                                    ]"
                                >
                                    {{ activeDoc.code }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <h3 class="font-extrabold text-xs sm:text-base text-white line-clamp-2 sm:truncate leading-snug">
                                        {{ activeDoc.title }}
                                    </h3>
                                    <p class="text-[10.5px] sm:text-[11px] text-slate-400 truncate mt-0.5 flex items-center gap-1.5">
                                        <span class="truncate">{{ activeDoc.category }}</span>
                                        <span>&bull;</span>
                                        <span class="shrink-0">{{ activeDoc.size_formatted }}</span>
                                        <span class="hidden sm:inline">&bull;</span>
                                        <span class="hidden sm:inline-flex items-center gap-1 text-emerald-300 font-semibold shrink-0">
                                            <Globe class="w-3 h-3" />
                                            <span>Publik</span>
                                        </span>
                                    </p>
                                </div>
                            </div>

                            <!-- Tombol Tutup khusus Mobile kanan atas agar tidak terpotong -->
                            <button
                                type="button"
                                @click="closePreview"
                                aria-label="Tutup pratinjau"
                                class="sm:hidden p-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white transition-colors cursor-pointer shrink-0"
                                title="Tutup"
                            >
                                <X class="w-4 h-4" />
                            </button>
                        </div>

                        <!-- Baris Aksi (Mobile: compact strip rapi kiri-kanan; Desktop: sejajar kanan) -->
                        <div class="flex items-center justify-between sm:justify-end gap-1.5 sm:gap-2 shrink-0 flex-wrap">
                            <div
                                class="flex items-center bg-slate-800 rounded-xl p-0.5 border border-slate-700"
                            >
                                <button
                                    type="button"
                                    @click="navigateDoc(-1)"
                                    aria-label="Dokumen sebelumnya"
                                    class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700 transition-colors cursor-pointer"
                                    title="Dokumen Sebelumnya (Panah Kiri)"
                                >
                                    <ChevronLeft class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                </button>
                                <span class="px-2 text-[11px] sm:text-xs font-bold text-slate-300 whitespace-nowrap">
                                    {{ filteredDocuments.findIndex((d) => d.id === activeDoc.id) + 1 }} / {{ filteredDocuments.length }}
                                </span>
                                <button
                                    type="button"
                                    @click="navigateDoc(1)"
                                    aria-label="Dokumen selanjutnya"
                                    class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700 transition-colors cursor-pointer"
                                    title="Dokumen Selanjutnya (Panah Kanan)"
                                >
                                    <ChevronRight class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                </button>
                            </div>

                            <div class="flex items-center gap-1.5 sm:gap-2">
                                <button
                                    v-if="activeDoc.type === 'sistem' && activeDoc.target_route"
                                    type="button"
                                    @click="openRelatedFeature(activeDoc)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-violet-600 hover:bg-violet-700 text-white text-[11px] sm:text-xs font-bold rounded-xl shadow-xs transition-all cursor-pointer"
                                    :title="activeDoc.target_label || 'Buka Fitur Terkait'"
                                >
                                    <span class="truncate max-w-[110px] sm:max-w-none">{{ activeDoc.target_label || 'Buka Fitur' }}</span>
                                    <ArrowRight class="w-3.5 h-3.5 shrink-0" />
                                </button>

                                <a
                                    v-if="can('petunjuk', 'export')"
                                    :href="activeDoc.stream_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="p-1.5 sm:p-2 rounded-xl bg-slate-800 text-slate-300 hover:text-white hover:bg-slate-700 transition-colors"
                                    title="Buka Versi Cetak / Tab Baru"
                                >
                                    <ExternalLink class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                </a>

                                <button
                                    v-if="activeDoc.type === 'sistem' && can('petunjuk', 'export')"
                                    type="button"
                                    @click="downloadSystemGuidePdf(activeDoc)"
                                    :disabled="isDownloadingPdf"
                                    class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 bg-primary text-white text-[11px] sm:text-xs font-bold rounded-xl shadow-xs hover:bg-primary/90 transition-all cursor-pointer disabled:opacity-50"
                                    title="Unduh Panduan Sistem (PDF)"
                                >
                                    <Download class="w-3.5 h-3.5 shrink-0" />
                                    <span>{{ isDownloadingPdf ? 'Menyiapkan...' : 'Unduh PDF' }}</span>
                                </button>
                                <a
                                    v-else-if="can('petunjuk', 'export')"
                                    :href="activeDoc.download_url"
                                    class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 bg-primary text-white text-[11px] sm:text-xs font-bold rounded-xl shadow-xs hover:bg-primary/90 transition-all"
                                    title="Unduh Dokumen PDF"
                                >
                                    <Download class="w-3.5 h-3.5 shrink-0" />
                                    <span>Unduh PDF</span>
                                </a>

                                <button
                                    type="button"
                                    @click="toggleFullscreen"
                                    aria-label="Ubah mode layar penuh"
                                    class="hidden sm:inline-flex p-2 rounded-xl bg-slate-800 text-slate-300 hover:text-white hover:bg-slate-700 transition-colors cursor-pointer"
                                    :title="isFullscreen ? 'Mode Jendela' : 'Layar Penuh'"
                                >
                                    <Minimize2 v-if="isFullscreen" class="w-4 h-4" />
                                    <Maximize2 v-else class="w-4 h-4" />
                                </button>

                                <button
                                    type="button"
                                    @click="closePreview"
                                    aria-label="Tutup jendela pratinjau"
                                    class="hidden sm:inline-flex p-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white transition-colors cursor-pointer"
                                    title="Tutup (Esc)"
                                >
                                    <X class="w-4 h-4" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Area Konten: Full 1 Layar 2-Kolom Clean Panduan Sistem vs Full-Height PDF Iframe -->
                    <div
                        v-if="activeDoc.type === 'sistem'"
                        class="flex-1 min-h-0 w-full bg-slate-50 flex flex-col lg:flex-row overflow-hidden"
                    >
                        <!-- Sidebar Kiri Panduan Sistem (Desktop >= lg): Outline Langkah, Progres, Prasyarat & Pintasan -->
                        <aside class="hidden lg:flex lg:w-80 xl:w-96 shrink-0 flex-col border-r border-slate-200 bg-white overflow-y-auto overscroll-contain p-5 space-y-5">
                            <!-- Progres Checklist -->
                            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                                        Checklist Praktik
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md bg-violet-100 text-violet-800 font-black text-[11px]">
                                        {{ completedStepsCount }}/{{ totalActiveSteps }} ({{ progressPercent }}%)
                                    </span>
                                </div>
                                <div class="h-2 w-full rounded-full bg-slate-200/80 overflow-hidden">
                                    <div
                                        class="h-full rounded-full bg-violet-600 transition-all duration-300"
                                        :style="{ width: `${progressPercent}%` }"
                                    ></div>
                                </div>
                                <button
                                    v-if="completedStepsCount > 0"
                                    type="button"
                                    @click="resetDocProgress(activeDoc.id)"
                                    class="inline-flex items-center gap-1 text-[11px] font-bold text-slate-500 hover:text-rose-600 cursor-pointer"
                                >
                                    <RotateCcw class="w-3 h-3" />
                                    <span>Reset Checklist</span>
                                </button>
                            </div>

                            <!-- Daftar Isi Langkah Interaktif -->
                            <div class="space-y-2">
                                <h4 class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 px-1">
                                    Daftar Langkah ({{ totalActiveSteps }})
                                </h4>
                                <div class="space-y-1">
                                    <button
                                        v-for="(step, sIdx) in activeDoc.steps || []"
                                        :key="sIdx"
                                        type="button"
                                        @click="jumpToStep(sIdx)"
                                        :class="[
                                            'w-full text-left px-3 py-2 rounded-xl border text-xs transition flex items-start gap-2.5 cursor-pointer',
                                            activeStepIdx === sIdx
                                                ? 'bg-violet-50 border-violet-300 text-violet-950 font-bold shadow-2xs'
                                                : isStepChecked(activeDoc.id, sIdx)
                                                  ? 'bg-emerald-50/50 border-emerald-200/80 text-emerald-900 font-semibold'
                                                  : 'bg-white border-transparent hover:bg-slate-50 hover:border-slate-200 text-slate-700 font-medium',
                                        ]"
                                    >
                                        <span
                                            :class="[
                                                'w-5 h-5 rounded-md text-[10px] font-black flex items-center justify-center shrink-0 mt-0.5',
                                                isStepChecked(activeDoc.id, sIdx)
                                                    ? 'bg-emerald-600 text-white'
                                                    : activeStepIdx === sIdx
                                                      ? 'bg-violet-600 text-white'
                                                      : 'bg-slate-100 text-slate-600',
                                            ]"
                                        >
                                            <Check v-if="isStepChecked(activeDoc.id, sIdx)" class="w-3 h-3" />
                                            <span v-else>{{ sIdx + 1 }}</span>
                                        </span>
                                        <span class="leading-snug break-words flex-1">{{ step.title }}</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Prasyarat -->
                            <div
                                v-if="activeDoc.prerequisites?.length"
                                class="p-3.5 rounded-2xl bg-violet-50/70 border border-violet-200/80 space-y-1.5"
                            >
                                <div class="text-[11px] font-extrabold uppercase tracking-wider text-violet-800 flex items-center gap-1.5">
                                    <ListChecks class="w-3.5 h-3.5 shrink-0" />
                                    <span>Prasyarat Pengisian</span>
                                </div>
                                <ul class="list-disc list-inside space-y-1 text-xs text-violet-950/90 leading-relaxed">
                                    <li v-for="(pre, idx) in activeDoc.prerequisites" :key="idx">
                                        {{ pre }}
                                    </li>
                                </ul>
                            </div>

                            <!-- Pintasan Langsung Sub-Menu -->
                            <div
                                v-if="activeDoc.quick_links?.length"
                                class="space-y-2 pt-1 border-t border-slate-100"
                            >
                                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 px-1 block">
                                    Pintasan Menu Terkait
                                </span>
                                <div class="flex flex-col gap-1.5">
                                    <button
                                        v-for="(ql, qIdx) in activeDoc.quick_links"
                                        :key="qIdx"
                                        type="button"
                                        @click="openRelatedFeature(activeDoc, ql.route)"
                                        class="w-full flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 hover:bg-violet-50 text-slate-700 hover:text-violet-800 border border-slate-200 hover:border-violet-300 text-xs font-bold transition cursor-pointer"
                                    >
                                        <span class="truncate">{{ ql.label }}</span>
                                        <ArrowRight class="w-3.5 h-3.5 shrink-0" />
                                    </button>
                                </div>
                            </div>
                        </aside>

                        <!-- Panel Kanan Utama (Full Width Reader Clean) -->
                        <div class="flex-1 min-w-0 overflow-y-auto overscroll-contain p-3.5 sm:p-6 lg:p-8">
                            <div class="w-full space-y-4 sm:space-y-5">
                                <!-- Kartu Ringkasan Utama -->
                                <div class="bg-white rounded-2xl border border-slate-200/90 p-4 sm:p-6 shadow-2xs space-y-3.5">
                                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                        <span
                                            :class="[
                                                'text-[11px] font-bold px-2.5 py-0.5 rounded-md border inline-flex items-center gap-1.5 max-w-full',
                                                getCategoryStyle(activeDoc.category).bg,
                                            ]"
                                        >
                                            <span :class="['w-1.5 h-1.5 rounded-xs shrink-0', getCategoryStyle(activeDoc.category).dot]"></span>
                                            <span class="break-words">{{ activeDoc.category }}</span>
                                        </span>
                                        <span
                                            v-if="activeDoc.menu_path"
                                            class="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-0.5 rounded-md bg-violet-50 text-violet-800 border border-violet-200 max-w-full"
                                        >
                                            <Compass class="w-3 h-3 text-violet-600 shrink-0" />
                                            <span class="break-words">{{ activeDoc.menu_path }}</span>
                                        </span>
                                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 max-w-full">
                                            <ShieldCheck class="w-3 h-3 text-violet-600 shrink-0" />
                                            <span class="break-words">{{ activeDoc.role_access }}</span>
                                        </span>
                                    </div>

                                    <h2 class="text-base sm:text-xl font-black text-slate-900 leading-snug break-words">
                                        {{ activeDoc.title }}
                                    </h2>

                                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed break-words">
                                        {{ activeDoc.overview }}
                                    </p>

                                    <!-- Prasyarat & Pintasan Khusus HP (< lg) -->
                                    <div
                                        v-if="activeDoc.prerequisites?.length"
                                        class="lg:hidden p-3 rounded-xl bg-violet-50/70 border border-violet-200/80 space-y-1"
                                    >
                                        <div class="text-[10.5px] font-extrabold uppercase tracking-wider text-violet-800 flex items-center gap-1.5">
                                            <ListChecks class="w-3.5 h-3.5 shrink-0" />
                                            <span>Prasyarat Sebelum Pengisian</span>
                                        </div>
                                        <ul class="list-disc list-inside space-y-1 text-xs text-violet-950/90 leading-relaxed">
                                            <li v-for="(pre, idx) in activeDoc.prerequisites" :key="idx">
                                                {{ pre }}
                                            </li>
                                        </ul>
                                    </div>

                                    <div
                                        v-if="activeDoc.quick_links?.length > 1"
                                        class="lg:hidden flex flex-wrap items-center gap-1.5 pt-1"
                                    >
                                        <button
                                            v-for="(ql, qIdx) in activeDoc.quick_links"
                                            :key="qIdx"
                                            type="button"
                                            @click="openRelatedFeature(activeDoc, ql.route)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-violet-100 text-slate-700 hover:text-violet-800 border border-slate-200 text-[11px] font-bold transition cursor-pointer"
                                        >
                                            <span>{{ ql.label }}</span>
                                            <ArrowRight class="w-3 h-3 shrink-0" />
                                        </button>
                                    </div>

                                    <!-- Progres & Lompat Langkah Interaktif khusus Mobile (di dalam scroll area agar header atas lega) -->
                                    <div
                                        v-if="totalActiveSteps > 0"
                                        class="lg:hidden pt-3 border-t border-slate-100 space-y-2"
                                    >
                                        <div class="flex items-center justify-between gap-2 text-[11px]">
                                            <div class="flex items-center gap-1.5 font-bold text-slate-700 min-w-0">
                                                <span>Progres Praktik:</span>
                                                <span class="px-2 py-0.5 rounded-md bg-violet-100 text-violet-800 font-extrabold">
                                                    {{ completedStepsCount }}/{{ totalActiveSteps }} ({{ progressPercent }}%)
                                                </span>
                                            </div>
                                            <button
                                                v-if="completedStepsCount > 0"
                                                type="button"
                                                @click="resetDocProgress(activeDoc.id)"
                                                class="inline-flex items-center gap-1 font-bold text-slate-500 hover:text-rose-600 cursor-pointer shrink-0"
                                            >
                                                <RotateCcw class="w-3 h-3" />
                                                <span>Reset</span>
                                            </button>
                                        </div>

                                        <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                            <div
                                                class="h-full rounded-full bg-violet-600 transition-all duration-300"
                                                :style="{ width: `${progressPercent}%` }"
                                            ></div>
                                        </div>

                                        <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 scrollbar-none">
                                            <button
                                                v-for="(step, sIdx) in activeDoc.steps || []"
                                                :key="sIdx"
                                                type="button"
                                                @click="jumpToStep(sIdx)"
                                                :class="[
                                                    'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold border transition cursor-pointer shrink-0 whitespace-nowrap',
                                                    isStepChecked(activeDoc.id, sIdx)
                                                        ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                        : activeStepIdx === sIdx
                                                          ? 'bg-violet-600 text-white border-violet-600 shadow-2xs'
                                                          : 'bg-slate-50 text-slate-600 border-slate-200',
                                                ]"
                                            >
                                                <Check v-if="isStepChecked(activeDoc.id, sIdx)" class="w-3 h-3 text-emerald-600 shrink-0" />
                                                <span v-else>{{ sIdx + 1 }}.</span>
                                                <span class="max-w-[150px] truncate">{{ step.title }}</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Langkah-Langkah Rinci Step-by-Step -->
                                <div class="space-y-3">
                                    <h3 class="text-xs sm:text-sm font-black uppercase tracking-wider text-slate-700 flex items-center gap-2 px-1">
                                        <BookOpen class="w-4 h-4 text-violet-600 shrink-0" />
                                        <span>Panduan Langkah Demi Langkah ({{ activeDoc.steps?.length || 0 }} Tahap)</span>
                                    </h3>

                                    <div class="space-y-3">
                                        <div
                                            v-for="(step, idx) in activeDoc.steps || []"
                                            :key="idx"
                                            :id="`guide-step-${idx}`"
                                            :class="[
                                                'rounded-2xl border p-3.5 sm:p-5 shadow-2xs transition-all min-w-0',
                                                isStepChecked(activeDoc.id, idx)
                                                    ? 'bg-emerald-50/40 border-emerald-200'
                                                    : activeStepIdx === idx
                                                      ? 'bg-white border-violet-300 ring-1 ring-violet-200'
                                                      : 'bg-white border-slate-200/90',
                                            ]"
                                        >
                                            <div class="flex items-start gap-3 sm:gap-4 min-w-0">
                                                <!-- Nomor / Checklist Interaktif -->
                                                <button
                                                    type="button"
                                                    @click.stop="toggleStepChecked(activeDoc.id, idx)"
                                                    :class="[
                                                        'h-7 w-7 sm:h-8 sm:w-8 rounded-xl text-xs sm:text-sm font-black flex items-center justify-center shrink-0 shadow-2xs transition cursor-pointer border',
                                                        isStepChecked(activeDoc.id, idx)
                                                            ? 'bg-emerald-600 text-white border-emerald-600'
                                                            : 'bg-violet-600 hover:bg-violet-700 text-white border-violet-600',
                                                    ]"
                                                    :title="isStepChecked(activeDoc.id, idx) ? 'Tandai belum selesai' : 'Tandai selesai'"
                                                >
                                                    <Check v-if="isStepChecked(activeDoc.id, idx)" class="w-4 h-4" />
                                                    <span v-else>{{ idx + 1 }}</span>
                                                </button>

                                                <div class="space-y-2.5 min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                                        <h4
                                                            :class="[
                                                                'text-xs sm:text-sm font-extrabold leading-snug cursor-pointer break-words min-w-0 flex-1',
                                                                isStepChecked(activeDoc.id, idx) ? 'text-emerald-950' : 'text-slate-900',
                                                            ]"
                                                            @click="toggleStepCollapse(idx)"
                                                        >
                                                            {{ step.title }}
                                                        </h4>

                                                        <div class="flex items-center gap-1.5 shrink-0">
                                                            <button
                                                                type="button"
                                                                @click.stop="toggleStepChecked(activeDoc.id, idx)"
                                                                :class="[
                                                                    'px-2 py-0.5 rounded-md text-[10px] font-bold border cursor-pointer transition whitespace-nowrap',
                                                                    isStepChecked(activeDoc.id, idx)
                                                                        ? 'bg-emerald-100 text-emerald-800 border-emerald-300'
                                                                        : 'bg-slate-100 hover:bg-violet-50 text-slate-600 hover:text-violet-700 border-slate-200',
                                                                ]"
                                                            >
                                                                {{ isStepChecked(activeDoc.id, idx) ? 'Selesai' : 'Tandai Selesai' }}
                                                            </button>
                                                            <button
                                                                type="button"
                                                                @click.stop="toggleStepCollapse(idx)"
                                                                aria-label="Tampilkan atau sembunyikan detail langkah"
                                                                class="p-1 rounded-md text-slate-500 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                                                                :title="isStepCollapsed(idx) ? 'Tampilkan detail' : 'Sembunyikan detail'"
                                                            >
                                                                <ChevronDown
                                                                    :class="[
                                                                        'w-4 h-4 transition-transform',
                                                                        isStepCollapsed(idx) ? '-rotate-90' : '',
                                                                    ]"
                                                                />
                                                            </button>
                                                        </div>
                                                    </div>

                                                    <div v-show="!isStepCollapsed(idx)" class="space-y-2.5">
                                                        <p class="text-xs sm:text-[13px] text-slate-600 leading-relaxed break-words">
                                                            {{ step.detail }}
                                                        </p>

                                                        <!-- Sub-Langkah Rinci Terarah (a, b, c...) -->
                                                        <ol
                                                            v-if="step.sub_steps?.length"
                                                            class="space-y-1.5 rounded-xl bg-slate-50/90 border border-slate-200/80 p-3 sm:p-3.5"
                                                        >
                                                            <li
                                                                v-for="(sub, subIdx) in step.sub_steps"
                                                                :key="subIdx"
                                                                class="flex items-start gap-2.5 text-xs sm:text-[12.5px] text-slate-700 leading-relaxed"
                                                            >
                                                                <span class="w-5 h-5 rounded-md bg-white border border-slate-200 text-violet-700 font-extrabold text-[10.5px] flex items-center justify-center shrink-0 mt-0.5 uppercase">
                                                                    {{ String.fromCharCode(97 + (subIdx % 26)) }}
                                                                </span>
                                                                <span class="break-words min-w-0 flex-1">{{ sub }}</span>
                                                            </li>
                                                        </ol>

                                                        <!-- Kolom & Komponen UI Terkait -->
                                                        <div
                                                            v-if="step.fields?.length"
                                                            class="flex flex-wrap items-center gap-1.5 pt-0.5"
                                                        >
                                                            <span
                                                                v-for="(fld, fIdx) in step.fields"
                                                                :key="fIdx"
                                                                class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200/80 text-[10.5px] font-semibold max-w-full break-words whitespace-normal"
                                                            >
                                                                {{ fld }}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Ketentuan Penting & Output -->
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div
                                        v-if="activeDoc.rules?.length"
                                        class="rounded-2xl bg-amber-50/90 border border-amber-200 p-4 sm:p-5 space-y-2 min-w-0"
                                    >
                                        <div class="text-xs font-black text-amber-900 flex items-center gap-1.5">
                                            <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0" />
                                            <span>Ketentuan Penting &amp; Validasi</span>
                                        </div>
                                        <ul class="list-disc list-inside space-y-1.5 text-xs text-amber-950/90 leading-relaxed break-words">
                                            <li v-for="(rule, rIdx) in activeDoc.rules" :key="rIdx">
                                                {{ rule }}
                                            </li>
                                        </ul>
                                    </div>

                                    <div
                                        v-if="activeDoc.outputs"
                                        class="rounded-2xl bg-emerald-50/90 border border-emerald-200 p-4 sm:p-5 space-y-2 min-w-0"
                                    >
                                        <div class="text-xs font-black text-emerald-900 flex items-center gap-1.5">
                                            <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
                                            <span>Hasil / Output Fitur</span>
                                        </div>
                                        <p class="text-xs text-emerald-950/90 leading-relaxed break-words">
                                            {{ activeDoc.outputs }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-else class="flex-1 min-h-0 w-full bg-slate-200 relative overflow-hidden">
                        <div
                            v-if="isPdfFrameLoading"
                            class="absolute inset-0 bg-slate-100 flex flex-col items-center justify-center gap-3 z-10 pointer-events-none"
                        >
                            <FileText class="w-10 h-10 text-slate-400" />
                            <span class="text-xs font-semibold text-slate-600">Memuat pratinjau dokumen PDF...</span>
                        </div>
                        <iframe
                            :key="activeDoc.id"
                            :src="activeDoc.stream_url"
                            class="w-full h-full border-0 absolute inset-0"
                            title="Pratinjau Dokumen Petunjuk"
                            @load="isPdfFrameLoading = false"
                        ></iframe>
                    </div>

                    <div
                        class="px-3 sm:px-4 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-2 text-xs text-slate-600 shrink-0"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <Info class="w-3.5 h-3.5 text-slate-500 shrink-0" />
                            <span class="hidden sm:inline">
                                Navigasi cepat: gunakan tombol panah <kbd class="px-1 py-0.5 bg-slate-200 text-slate-700 rounded text-[10px] font-mono">Kiri</kbd> dan <kbd class="px-1 py-0.5 bg-slate-200 text-slate-700 rounded text-[10px] font-mono">Kanan</kbd> pada keyboard.
                            </span>
                            <span class="sm:hidden truncate font-semibold text-slate-700">{{ activeDoc.code }}: {{ activeDoc.short_title }}</span>
                        </div>
                        <span class="hidden sm:inline text-slate-600 font-mono text-[11px] truncate">{{ activeDoc.filename }}</span>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
