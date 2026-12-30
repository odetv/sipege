<script setup>
import { ref, computed, watch } from "vue";
import { Deferred, Head, router } from "@inertiajs/vue3";
import {
    Database,
    PieChart,
    ClipboardList,
    Sparkles,
    PenTool,
    CalendarDays,
} from "lucide-vue-next";
import AppLayout from "@/Layouts/AppLayout.vue";
import GiziSkeleton from "@/Components/Skeletons/GiziSkeleton.vue";

// Partials
import GiziDatabasePanganTab from "@/Pages/Gizi/Partials/GiziDatabasePanganTab.vue";
import GiziAnalisaPmTab from "@/Pages/Gizi/Partials/GiziAnalisaPmTab.vue";
import GiziDaftarMenuTab from "@/Pages/Gizi/Partials/GiziDaftarMenuTab.vue";
import GiziRancangMenuTab from "@/Pages/Gizi/Partials/GiziRancangMenuTab.vue";
import GiziRancangMenuManualTab from "@/Pages/Gizi/Partials/GiziRancangMenuManualTab.vue";
import GiziKalenderMenuTab from "@/Pages/Gizi/Partials/GiziKalenderMenuTab.vue";
import GiziResepTab from "@/Pages/Gizi/Partials/GiziResepTab.vue";

const props = defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    pejabatSppg: {
        type: Object,
        default: () => ({}),
    },
    resepsList: {
        type: Array,
        default: () => [],
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    tkpiList: {
        type: Array,
        default: () => [],
    },
    tkpiDatasets: {
        type: Object,
        default: () => ({
            fta: [],
            csv: [],
            tkpi2020: [],
            fatsecret: [],
        }),
    },
    activeTab: {
        type: String,
        default: "database-pangan",
    },
    initialStep: {
        type: String,
        default: null,
    },
    returnTo: {
        type: String,
        default: null,
    },
    returnTanggal: {
        type: String,
        default: null,
    },
    workOrdersList: {
        type: Array,
        default: () => [],
    },
    activeWorkOrder: {
        type: Object,
        default: null,
    },
    defaultSource: {
        type: String,
        default: "tkpi2020",
    },
    periodes: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        default: () => ({
            total_kelompok: 0,
            total_penerima: 0,
            total_porsi_kecil: 0,
            total_porsi_besar: 0,
            kategori_breakdown: {},
        }),
    },
    nutrisurveyFiles: {
        type: Array,
        default: () => [],
    },
    selectedFtaFile: {
        type: String,
        default: "indo.fta",
    },
});

// Sumber Dataset TKPI Aktif (Default: 'tkpi2020' Modifikasi atau dari Work Order yang diedit)
const initialSource = (props.activeWorkOrder && props.activeWorkOrder.database_pangan)
    ? props.activeWorkOrder.database_pangan
    : (props.defaultSource || (typeof window !== "undefined" ? localStorage.getItem("sipege_tkpi_source") || "tkpi2020" : "tkpi2020"));

const selectedTkpiSource = ref(initialSource);
const activeFtaFile = ref(props.selectedFtaFile || "indo.fta");

watch(
    () => props.activeWorkOrder,
    (wo) => {
        if (wo && wo.database_pangan) {
            selectedTkpiSource.value = wo.database_pangan;
            if (typeof window !== "undefined") {
                localStorage.setItem("sipege_tkpi_source", wo.database_pangan);
            }
        }
    },
    { immediate: true }
);

function handleTkpiSourceChange(newSource) {
    selectedTkpiSource.value = newSource;
    if (typeof window !== "undefined") {
        localStorage.setItem("sipege_tkpi_source", newSource);
    }
}

function handleFtaFileChange(newFta, ftaData) {
    activeFtaFile.value = newFta;
    if (ftaData && Array.isArray(ftaData) && props.tkpiDatasets) {
        props.tkpiDatasets.fta = ftaData;
    }
}

const activeTkpiList = computed(() => {
    const src = selectedTkpiSource.value === "xlsx" ? "tkpi2020" : selectedTkpiSource.value;
    if (props.tkpiDatasets && props.tkpiDatasets[src] && props.tkpiDatasets[src].length > 0) {
        return props.tkpiDatasets[src];
    }
    return props.tkpiDatasets?.tkpi2020 || props.tkpiList || [];
});

// Sub-Menu Utama Gizi SPPG
// 'database-pangan' | 'analisa-pm' | 'daftar-menu' | 'rancang-menu' | 'buat-menu' | 'kalender-menu'
const activeSubMenu = ref(props.activeTab || "database-pangan");

watch(
    () => props.activeTab,
    (val) => {
        if (val) activeSubMenu.value = val;
    },
);

function selectSubMenu(tabId) {
    activeSubMenu.value = tabId;
}

const pageTitle = computed(() => {
    switch (activeSubMenu.value) {
        case "database-pangan":
        case "tkpi":
            return "Database Pangan - SIPEGE";
        case "analisa-pm":
            return "Analisa PM - SIPEGE";
        case "daftar-menu":
            return "Daftar Menu - SIPEGE";
        case "rancang-menu":
        case "rancang-menu-otomatis":
        case "buat-menu":
            return "Rancang Menu Otomatis - SIPEGE";
        case "rancang-menu-manual":
            return "Rancang Menu Manual - SIPEGE";
        case "kalender-menu":
            return "Kalender Menu - SIPEGE";
        case "resep":
        case "resep-makanan":
            return "Resep Makanan - SIPEGE";
        default:
            return "Gizi - SIPEGE";
    }
});

const tabHeaderMeta = computed(() => {
    switch (activeSubMenu.value) {
        case "database-pangan":
        case "tkpi":
            return {
                title: "Database Pangan",
                subtitle: "Master acuan nilai gizi bahan pangan TKPI dan NutriSurvey untuk formulasi menu SPPG.",
                icon: Database,
            };
        case "analisa-pm":
            return {
                title: "Analisa Penerima Manfaat (PM)",
                subtitle: "Pemetaan sasaran penerima manfaat, standar porsi, dan kebutuhan kalori per kelompok.",
                icon: PieChart,
            };
        case "daftar-menu":
            return {
                title: "Daftar Menu",
                subtitle: "Daftar Work Order menu harian, ringkasan paket gizi, dan status produksi SPPG.",
                icon: ClipboardList,
            };
        case "rancang-menu":
        case "rancang-menu-otomatis":
        case "buat-menu":
            return {
                title: "Rancang Menu Otomatis",
                subtitle: "Perencanaan produksi, formulasi gizi terukur, dan kalkulasi kebutuhan bahan baku otomatis.",
                icon: Sparkles,
            };
        case "rancang-menu-manual":
            return {
                title: "Rancang Menu Manual",
                subtitle: "Penyusunan menu produksi, rincian sub menu, dan formulasi makanan secara manual per Work Order.",
                icon: PenTool,
            };
        case "kalender-menu":
            return {
                title: "Kalender Menu",
                subtitle: "Jadwal rotasi siklus menu harian, distribusi, dan status produksi SPPG.",
                icon: CalendarDays,
            };
        default:
            return null;
    }
});
</script>

<template>
    <AppLayout
        title="Gizi"
        subtitle="Perhitungan Kebutuhan dan Produksi Makan Bergizi Gratis (MBG)"
        :user="user"
        :unit-sppg="unitSppg"
    >
        <Head :title="pageTitle" />

        <Deferred :data="['kelompokList', 'workOrdersList', 'resepsList', 'stats', 'activeWorkOrder', 'tkpiDatasets', 'periodes', 'pejabatSppg']">
            <template #fallback>
                <GiziSkeleton :active-tab="activeSubMenu" />
            </template>

            <div class="space-y-6">
            <div
                v-if="tabHeaderMeta"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
            >
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <component :is="tabHeaderMeta.icon" class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900">
                            {{ tabHeaderMeta.title }}
                        </h1>
                        <p class="text-xs text-slate-500">
                            {{ tabHeaderMeta.subtitle }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- 1. SUB MENU 1: DATABASE PANGAN -->
            <GiziDatabasePanganTab
                v-if="activeSubMenu === 'database-pangan' || activeSubMenu === 'tkpi'"
                :tkpi-list="activeTkpiList"
                :tkpi-datasets="tkpiDatasets"
                :selected-source="selectedTkpiSource"
                :nutrisurvey-files="nutrisurveyFiles"
                :selected-fta="activeFtaFile"
                @update-source="handleTkpiSourceChange"
                @update-fta="handleFtaFileChange"
            />

            <!-- 2. SUB MENU 2: ANALISA PM -->
            <GiziAnalisaPmTab
                v-if="activeSubMenu === 'analisa-pm'"
                :kelompok-list="kelompokList"
                :stats="stats"
            />

            <!-- 3. SUB MENU 3: DAFTAR MENU -->
            <GiziDaftarMenuTab
                v-if="activeSubMenu === 'daftar-menu'"
                :work-orders-list="workOrdersList"
                :pejabat-sppg="pejabatSppg"
                @open-rancang-menu="selectSubMenu('rancang-menu')"
            />

            <!-- 4. SUB MENU 4: RANCANG MENU OTOMATIS (PERENCANAAN PRODUKSI, FORMULA GIZI, PEMBELIAN BAHAN) -->
            <GiziRancangMenuTab
                v-if="
                    activeSubMenu === 'rancang-menu' ||
                    activeSubMenu === 'rancang-menu-otomatis' ||
                    activeSubMenu === 'buat-menu'
                "
                :user="user"
                :unit-sppg="unitSppg"
                :kelompok-list="kelompokList"
                :tkpi-list="activeTkpiList"
                :tkpi-datasets="tkpiDatasets"
                :selected-source="selectedTkpiSource"
                :nutrisurvey-files="nutrisurveyFiles"
                :selected-fta="activeFtaFile"
                :stats="stats"
                :initial-step="initialStep"
                :return-to="returnTo"
                :return-tanggal="returnTanggal"
                :work-orders-list="workOrdersList"
                :active-work-order="activeWorkOrder"
                :periodes="periodes"
                :reseps-list="resepsList"
                @update-source="handleTkpiSourceChange"
                @update-fta="handleFtaFileChange"
            />

            <!-- 5. SUB MENU 5: RANCANG MENU MANUAL (FORMULASI MENU & GIZI MANDIRI PER WORK ORDER) -->
            <GiziRancangMenuManualTab
                v-if="activeSubMenu === 'rancang-menu-manual'"
                :user="user"
                :unit-sppg="unitSppg"
                :kelompok-list="kelompokList"
                :work-orders-list="workOrdersList"
                :active-work-order="activeWorkOrder"
                :return-to="returnTo"
                :return-tanggal="returnTanggal"
                :tkpi-list="activeTkpiList"
                :tkpi-datasets="tkpiDatasets"
                :periodes="periodes"
                :reseps-list="resepsList"
            />

            <!-- 6. SUB MENU 6: KALENDER MENU -->
            <GiziKalenderMenuTab
                v-if="activeSubMenu === 'kalender-menu'"
                :work-orders-list="workOrdersList"
                :periodes="periodes"
                :unit-sppg="unitSppg"
                :pejabat-sppg="pejabatSppg"
                @open-rancang-menu="selectSubMenu('rancang-menu')"
            />

            <!-- 6. SUB MENU 6: KOLEKSI RESEP MENU & SUB MENU -->
            <GiziResepTab
                v-if="activeSubMenu === 'resep'"
                :reseps-list="resepsList"
                :tkpi-list="activeTkpiList"
                @open-rancang-menu="selectSubMenu('rancang-menu')"
            />
        </div>
        </Deferred>
    </AppLayout>
</template>
