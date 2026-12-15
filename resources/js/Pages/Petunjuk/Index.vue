<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from "vue";
import { Head, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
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
} from "lucide-vue-next";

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
const user = computed(() => page.props.auth?.user || {});
const unitSppg = computed(() => page.props.unitSppg || null);

const selectedType = ref(props.activeType || "all");
const searchQuery = ref("");
const selectedCategory = ref("all");
const viewMode = ref("grid"); // 'grid' | 'list'
const activeDoc = ref(null);
const isPreviewModalOpen = ref(false);
const isFullscreen = ref(false);

watch(
    () => props.activeType,
    (newVal) => {
        if (newVal) selectedType.value = newVal;
    },
);

const typeTabs = computed(() => [
    {
        id: "all",
        label: "Semua Petunjuk",
        count: props.documents.length,
        icon: BookOpen,
    },
    {
        id: "sop",
        label: "SOP",
        count: props.summary.total_sop ?? props.documents.filter((d) => d.type === "sop").length,
        icon: FileCheck2,
    },
    {
        id: "juknis",
        label: "Juknis",
        count: props.summary.total_juknis ?? props.documents.filter((d) => d.type === "juknis").length,
        icon: FileText,
    },
    {
        id: "pedoman",
        label: "Pedoman",
        count: props.summary.total_pedoman ?? props.documents.filter((d) => d.type === "pedoman").length,
        icon: BookMarked,
    },
]);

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
    return "bg-slate-700 text-white";
}

function getTypeIconBoxStyle(type) {
    if (type === "sop") return "bg-indigo-50 text-indigo-600 border-indigo-100";
    if (type === "juknis") return "bg-cyan-50 text-cyan-600 border-cyan-100";
    if (type === "pedoman") return "bg-teal-50 text-teal-600 border-teal-100";
    return "bg-rose-50 text-rose-600 border-rose-100";
}

function getTypeIconComponent(type) {
    if (type === "sop") return FileCheck2;
    if (type === "pedoman") return BookMarked;
    return FileText;
}

const filteredDocuments = computed(() => {
    return props.documents.filter((doc) => {
        const matchesType =
            selectedType.value === "all" || doc.type === selectedType.value;

        const matchesCategory =
            selectedCategory.value === "all" ||
            doc.category === selectedCategory.value;

        const q = searchQuery.value.toLowerCase().trim();
        const matchesQuery =
            !q ||
            doc.title.toLowerCase().includes(q) ||
            doc.code.toLowerCase().includes(q) ||
            (doc.short_title && doc.short_title.toLowerCase().includes(q)) ||
            (doc.description && doc.description.toLowerCase().includes(q)) ||
            (doc.category && doc.category.toLowerCase().includes(q)) ||
            String(doc.number).includes(q);

        return matchesType && matchesCategory && matchesQuery;
    });
});

function openPreview(doc) {
    activeDoc.value = doc;
    isPreviewModalOpen.value = true;
    document.body.style.overflow = "hidden";
}

function closePreview() {
    isPreviewModalOpen.value = false;
    activeDoc.value = null;
    isFullscreen.value = false;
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

onMounted(() => {
    window.addEventListener("keydown", handleKeydown);
    if (props.selectedId) {
        const found = props.documents.find((d) => d.id === props.selectedId);
        if (found) openPreview(found);
    }
});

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
        default:
            return "Petunjuk & Pedoman SPPG";
    }
});
</script>

<template>
    <AppLayout
        title="Petunjuk & Pedoman SPPG"
        subtitle="Pusat dokumen resmi SOP, Petunjuk Teknis (Juknis), dan Pedoman Operasional SPPG"
        :user="user"
        :unit-sppg="unitSppg"
    >
        <Head :title="pageTitle" />

        <div class="space-y-5">
            <!-- ─── 1. HERO HEADER BANNER (GAYA ASET DIGITAL) ───────────────────── -->
            <div
                class="p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4 relative overflow-hidden"
            >
                <div class="space-y-2 max-w-2xl">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-primary/10 text-primary text-[11px] font-bold border border-primary/20">
                            <BookOpen class="w-3.5 h-3.5" />
                            <span>Dokumen Acuan Resmi BGN &amp; SPPG</span>
                        </span>
                        <span
                            v-if="unitSppg?.id"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200"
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
                        <span class="text-xs px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-bold border border-indigo-200">
                            {{ documents.length }} Berkas
                        </span>
                        <span class="inline-flex items-center gap-1 text-[11px] px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold border border-emerald-200">
                            <Globe class="w-3 h-3" />
                            <span>Publik</span>
                        </span>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-500 leading-relaxed">
                        Kumpulan dokumen resmi Standar Operasional Prosedur (SOP), Petunjuk Teknis (Juknis), dan Pedoman Penyelenggaraan Makan Bergizi Gratis (MBG) yang bersifat <strong>Publik</strong> (hanya lihat dan unduh).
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
                            'px-2 py-0.5 text-[11px] font-extrabold rounded-full',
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
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div
                    @click="setTypeTab('all')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between',
                        selectedType === 'all'
                            ? 'bg-blue-50/70 border-blue-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Semua Petunjuk</span>
                        <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100">
                            <BookOpen class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-slate-900">{{ summary.total_petunjuk || documents.length }}</div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Total dokumen publik</p>
                    </div>
                </div>

                <div
                    @click="setTypeTab('sop')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between',
                        selectedType === 'sop'
                            ? 'bg-indigo-50/70 border-indigo-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">SOP</span>
                        <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center border border-indigo-100">
                            <FileCheck2 class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-indigo-700">{{ summary.total_sop || 0 }}</div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Standar operasional prosedur</p>
                    </div>
                </div>

                <div
                    @click="setTypeTab('juknis')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between',
                        selectedType === 'juknis'
                            ? 'bg-cyan-50/70 border-cyan-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Juknis</span>
                        <div class="w-8 h-8 rounded-xl bg-cyan-50 text-cyan-600 flex items-center justify-center border border-cyan-100">
                            <FileText class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-cyan-700">{{ summary.total_juknis || 0 }}</div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Petunjuk teknis tata kelola</p>
                    </div>
                </div>

                <div
                    @click="setTypeTab('pedoman')"
                    :class="[
                        'p-4 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between',
                        selectedType === 'pedoman'
                            ? 'bg-teal-50/70 border-teal-200 shadow-xs'
                            : 'bg-white border-slate-200/70 hover:border-slate-300 shadow-2xs',
                    ]"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pedoman</span>
                        <div class="w-8 h-8 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center border border-teal-100">
                            <BookMarked class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-2xl font-black text-teal-700">{{ summary.total_pedoman || 0 }}</div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Buku panduan SPPG</p>
                    </div>
                </div>
            </div>

            <!-- ─── 4. SEARCH & FILTER TOOLBAR ──────────────────────────────────── -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full lg:w-auto">
                    <div class="relative w-full sm:w-72">
                        <Search class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400" />
                        <input
                            type="text"
                            v-model="searchQuery"
                            placeholder="Cari SOP, Juknis, atau Pedoman..."
                            class="w-full pl-9 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <Filter class="w-4 h-4 text-slate-400 shrink-0" />
                        <select
                            v-model="selectedCategory"
                            class="bg-slate-50 border border-slate-200 text-slate-700 text-xs sm:text-sm rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary font-semibold"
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

                <div class="flex items-center justify-between sm:justify-end gap-3 text-xs text-slate-500 font-medium">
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
                    class="group bg-white rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-md hover:border-slate-300 transition-all overflow-hidden flex flex-col"
                >
                    <!-- Thumbnail Visual Area -->
                    <div
                        class="relative aspect-[4/3] bg-slate-100/80 border-b border-slate-100 flex items-center justify-center p-4 overflow-hidden cursor-pointer"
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
                            class="absolute top-2.5 left-2.5 z-10 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-extrabold border shadow-2xs backdrop-blur-xs bg-emerald-50/95 text-emerald-700 border-emerald-200"
                            title="Dokumen Publik Resmi (hanya dapat dilihat dan diunduh)"
                        >
                            <Globe class="w-3 h-3" />
                            <span>Publik</span>
                        </span>

                        <span class="absolute top-2.5 right-2.5 px-2 py-0.5 rounded-md bg-white/90 backdrop-blur-xs text-slate-700 text-[10px] font-extrabold border border-slate-200/80 shadow-2xs">
                            PDF
                        </span>
                    </div>

                    <!-- Card Info & Actions -->
                    <div class="p-4 space-y-3 flex-1 flex flex-col justify-between">
                        <div class="space-y-1.5">
                            <span
                                :class="[
                                    'text-[10.5px] font-semibold px-2 py-0.5 rounded-full border inline-flex items-center gap-1 max-w-full truncate',
                                    getCategoryStyle(doc.category).bg,
                                ]"
                            >
                                <span :class="['w-1.5 h-1.5 rounded-full shrink-0', getCategoryStyle(doc.category).dot]"></span>
                                <span class="truncate">{{ doc.category }}</span>
                            </span>

                            <h3
                                class="text-xs sm:text-sm font-bold text-slate-900 line-clamp-2 leading-snug group-hover:text-primary transition-colors cursor-pointer"
                                :title="doc.title"
                                @click="openPreview(doc)"
                            >
                                {{ doc.title }}
                            </h3>
                            <p v-if="doc.description" class="text-[11px] text-slate-500 line-clamp-2 leading-relaxed">
                                {{ doc.description }}
                            </p>
                            <p class="text-[10.5px] text-slate-400 truncate font-mono" :title="doc.filename">
                                {{ doc.filename }}
                            </p>
                        </div>

                        <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold text-slate-500 font-mono">
                                {{ doc.size_formatted }}
                            </span>

                            <div class="flex items-center gap-1">
                                <button
                                    type="button"
                                    @click="openPreview(doc)"
                                    class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition cursor-pointer"
                                    title="Pratinjau Dokumen"
                                >
                                    <Maximize2 class="w-3.5 h-3.5" />
                                </button>
                                <a
                                    :href="doc.stream_url"
                                    target="_blank"
                                    class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition"
                                    title="Buka di Tab Baru"
                                >
                                    <ExternalLink class="w-3.5 h-3.5" />
                                </a>
                                <a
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
                                            'text-[11px] font-semibold px-2.5 py-0.5 rounded-full border inline-flex items-center gap-1 whitespace-nowrap',
                                            getCategoryStyle(doc.category).bg,
                                        ]"
                                    >
                                        <span :class="['w-1.5 h-1.5 rounded-full shrink-0', getCategoryStyle(doc.category).dot]"></span>
                                        <span>{{ doc.category }}</span>
                                    </span>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10.5px] font-bold border bg-emerald-50 text-emerald-700 border-emerald-200"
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
                                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 border border-slate-200 transition"
                                            title="Buka di Tab Baru"
                                        >
                                            <ExternalLink class="w-3.5 h-3.5" />
                                        </a>
                                        <a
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

        <!-- ─── MODAL PRATINJAU PDF BESAR (FULLSCREEN VIEWER) ─────────────── -->
        <Teleport to="body">
            <div
                v-if="isPreviewModalOpen && activeDoc"
                class="fixed inset-0 z-[99999] flex items-center justify-center bg-slate-950/80 backdrop-blur-sm p-1 sm:p-3 md:p-4 animate-in fade-in duration-150"
            >
                <div
                    :class="[
                        'bg-white shadow-2xl flex flex-col overflow-hidden border border-slate-200 transition-all duration-150',
                        isFullscreen
                            ? 'fixed inset-0 rounded-none w-screen h-screen'
                            : 'w-[98vw] max-w-[1700px] h-[96vh] rounded-2xl',
                    ]"
                >
                    <div
                        class="px-4 sm:px-6 py-3 bg-slate-900 text-white flex items-center justify-between gap-3 shrink-0"
                    >
                        <div class="flex items-center gap-3 min-w-0 flex-1">
                            <span
                                :class="[
                                    'px-2.5 py-1 text-xs font-black rounded-lg tracking-wide shrink-0 shadow-xs whitespace-nowrap',
                                    getTypeBadgeStyle(activeDoc.type),
                                ]"
                            >
                                {{ activeDoc.code }}
                            </span>
                            <div class="min-w-0">
                                <h3 class="font-extrabold text-sm sm:text-base text-white truncate leading-tight">
                                    {{ activeDoc.title }}
                                </h3>
                                <p class="text-[11px] text-slate-400 truncate mt-0.5 flex items-center gap-1.5">
                                    <span>{{ activeDoc.category }} &bull; {{ activeDoc.size_formatted }} &bull;</span>
                                    <span class="inline-flex items-center gap-1 text-emerald-300 font-semibold">
                                        <Globe class="w-3 h-3" />
                                        <span>Publik</span>
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <div
                                class="hidden sm:flex items-center bg-slate-800 rounded-xl p-0.5 border border-slate-700 mr-2"
                            >
                                <button
                                    type="button"
                                    @click="navigateDoc(-1)"
                                    class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700 transition-colors cursor-pointer"
                                    title="Dokumen Sebelumnya (Panah Kiri ←)"
                                >
                                    <ChevronLeft class="w-4 h-4" />
                                </button>
                                <span class="px-2 text-xs font-bold text-slate-400">
                                    {{ filteredDocuments.findIndex((d) => d.id === activeDoc.id) + 1 }} / {{ filteredDocuments.length }}
                                </span>
                                <button
                                    type="button"
                                    @click="navigateDoc(1)"
                                    class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700 transition-colors cursor-pointer"
                                    title="Dokumen Selanjutnya (Panah Kanan →)"
                                >
                                    <ChevronRight class="w-4 h-4" />
                                </button>
                            </div>

                            <a
                                :href="activeDoc.stream_url"
                                target="_blank"
                                class="p-2 rounded-xl bg-slate-800 text-slate-300 hover:text-white hover:bg-slate-700 transition-colors"
                                title="Buka di Tab Baru"
                            >
                                <ExternalLink class="w-4 h-4" />
                            </a>

                            <a
                                :href="activeDoc.download_url"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-primary text-white text-xs font-bold rounded-xl shadow-xs hover:bg-primary/90 transition-all"
                                title="Unduh Dokumen PDF"
                            >
                                <Download class="w-3.5 h-3.5" />
                                <span class="hidden sm:inline">Unduh PDF</span>
                            </a>

                            <button
                                type="button"
                                @click="toggleFullscreen"
                                class="p-2 rounded-xl bg-slate-800 text-slate-300 hover:text-white hover:bg-slate-700 transition-colors cursor-pointer"
                                :title="isFullscreen ? 'Kecilkan' : 'Layar Penuh'"
                            >
                                <Minimize2 v-if="isFullscreen" class="w-4 h-4" />
                                <Maximize2 v-else class="w-4 h-4" />
                            </button>

                            <button
                                type="button"
                                @click="closePreview"
                                class="p-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white transition-colors cursor-pointer"
                                title="Tutup (Esc)"
                            >
                                <X class="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <div class="flex-1 w-full h-full bg-slate-200 relative overflow-hidden">
                        <iframe
                            :key="activeDoc.id"
                            :src="activeDoc.stream_url"
                            class="w-full h-full border-0 absolute inset-0"
                            title="Pratinjau Dokumen Petunjuk"
                        ></iframe>
                    </div>

                    <div
                        class="px-4 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 shrink-0"
                    >
                        <div class="flex items-center gap-2">
                            <Info class="w-3.5 h-3.5 text-slate-400" />
                            <span class="hidden sm:inline">
                                Navigasi cepat: gunakan tombol panah <kbd class="px-1 py-0.5 bg-slate-200 text-slate-700 rounded text-[10px] font-mono">←</kbd> dan <kbd class="px-1 py-0.5 bg-slate-200 text-slate-700 rounded text-[10px] font-mono">→</kbd> pada keyboard.
                            </span>
                            <span class="sm:hidden">{{ activeDoc.code }}: {{ activeDoc.short_title }}</span>
                        </div>
                        <span class="text-slate-400 font-mono text-[11px]">{{ activeDoc.filename }}</span>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
