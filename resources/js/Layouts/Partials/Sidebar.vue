<script setup>
import { computed, ref, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import {
    LayoutDashboard,
    Users,
    UserCheck,
    UtensilsCrossed,
    Wallet,
    Tag,
    Edit3,
    X,
    ChevronDown,
    Database,
    DatabaseBackup,
    BarChart3,
    Utensils,
    CalendarDays,
    FileSpreadsheet,
    ClipboardList,
    ClipboardPlus,
    Receipt,
    Coins,
    CreditCard,
    BookOpen,
    Landmark,
    Banknote,
    Package,
    Sliders,
    SlidersHorizontal,
    Settings,
    Building,
    FileCheck2,
    ShieldCheck,
    FileSignature,
    CalendarRange,
    Boxes,
    FileText,
    FolderKanban,
    Calendar,
    CalendarCheck,
    PieChart,
    Store,
    Truck,
    BookCheck,
    BookMarked,
    Layers,
    Image,
    Map,
    Network,
    Signpost,
    FileImage,
    Trash2,
    KeyRound,
    Server,
    Sparkles,
    Scale,
    Calculator,
    PackageCheck,
} from "lucide-vue-next";

const props = defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    isCollapsed: {
        type: Boolean,
        default: false,
    },
    isMobileOpen: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["update:isMobileOpen", "update:isCollapsed"]);

const page = usePage();

const isPetugasActive = computed(() => {
    try {
        return route().current("petugas.*");
    } catch {
        return false;
    }
});

const isPenerimaManfaatActive = computed(() => {
    try {
        return (
            route().current("penerima-manfaat.*") ||
            route().current("pengaturan.kategori-kpm.*")
        );
    } catch {
        return false;
    }
});

const isWorkOrderActive = computed(() => {
    try {
        return route().current("work-order.*");
    } catch {
        return false;
    }
});

const isBuatWoActive = computed(() => {
    try {
        return (
            route().current("work-order.buat*") ||
            route().current("work-order.edit-manual*") ||
            route().current("work-order.perencanaan*") ||
            (route().current("work-order.index") &&
                !route().current("work-order.daftar*"))
        );
    } catch {
        return false;
    }
});

const isDaftarWoActive = computed(() => {
    try {
        return route().current("work-order.daftar*");
    } catch {
        return false;
    }
});

const isGiziActive = computed(() => {
    try {
        return route().current("gizi.*");
    } catch {
        return false;
    }
});

const isRancangMenuActive = computed(() => {
    try {
        const tab = page.props.activeTab;
        return (
            route().current("gizi.rancang-menu*") ||
            route().current("gizi.buat-menu") ||
            (route().current("gizi.*") &&
                [
                    "rancang-menu",
                    "rancang-menu-otomatis",
                    "rancang-menu-manual",
                    "buat-menu",
                ].includes(tab))
        );
    } catch {
        return false;
    }
});

const isRancangMenuOpen = ref(isRancangMenuActive.value);

function toggleRancangMenu() {
    isRancangMenuOpen.value = !isRancangMenuOpen.value;
}

const isKasBankActive = computed(() => {
    try {
        return route().current("kas-bank.*");
    } catch {
        return false;
    }
});

const isPembelanjaanActive = computed(() => {
    try {
        const tab = page.props.activeTab;
        return (
            route().current("keuangan.bp-bahan-baku") ||
            route().current("keuangan.bp-operasional") ||
            route().current("keuangan.bp-fasilitas") ||
            route().current("keuangan.pembelanjaan.*") ||
            (route().current("keuangan.*") &&
                [
                    "bp-bahan-baku",
                    "bp_bahan_baku",
                    "bahan-baku",
                    "bp-operasional",
                    "bp_operasional",
                    "operasional",
                    "bp-fasilitas",
                    "bp_fasilitas",
                    "insentif-fasilitas",
                    "fasilitas",
                ].includes(tab))
        );
    } catch {
        return false;
    }
});

const isPembelanjaanOpen = ref(isPembelanjaanActive.value);

function togglePembelanjaan() {
    isPembelanjaanOpen.value = !isPembelanjaanOpen.value;
}

const isKeuanganActive = computed(() => {
    try {
        return route().current("keuangan.*");
    } catch {
        return false;
    }
});

const isSpjActive = computed(() => {
    try {
        const tab = page.props.activeTab;
        return (
            route().current("keuangan.transaksi") ||
            route().current("keuangan.bku") ||
            route().current("keuangan.bp-bank") ||
            route().current("keuangan.bp-petty-cash") ||
            route().current("keuangan.bp-bahan-baku") ||
            route().current("keuangan.bp-operasional") ||
            route().current("keuangan.bp-fasilitas") ||
            route().current("keuangan.lpa") ||
            route().current("keuangan.sptj") ||
            route().current("keuangan.bapsd") ||
            (route().current("keuangan.*") &&
                [
                    "transaksi",
                    "bku",
                    "bp-bank",
                    "bp_bank",
                    "bp-petty-cash",
                    "bp_petty_cash",
                    "bp-bahan-baku",
                    "bp_bahan_baku",
                    "bp-operasional",
                    "bp_operasional",
                    "bp-fasilitas",
                    "bp_fasilitas",
                    "lpa",
                    "sptj",
                    "bapsd",
                ].includes(tab))
        );
    } catch {
        return false;
    }
});

const isLaporanActive = computed(() => {
    try {
        const tab = page.props.activeTab;
        return (
            route().current("keuangan.laporan-harian") ||
            route().current("keuangan.laporan-periodik") ||
            (route().current("keuangan.*") &&
                [
                    "laporan-harian",
                    "laporan_harian",
                    "laporan-periodik",
                    "laporan_periodik",
                ].includes(tab))
        );
    } catch {
        return false;
    }
});

const isLabelActive = computed(() => {
    try {
        return route().current("label.*");
    } catch {
        return false;
    }
});

const isResiduActive = computed(() => {
    try {
        return route().current("residu.*");
    } catch {
        return false;
    }
});

const isPenerimaanActive = computed(() => {
    try {
        return route().current("penerimaan.*");
    } catch {
        return false;
    }
});

const isKeamananActive = computed(() => {
    try {
        return route().current("keamanan.*");
    } catch {
        return false;
    }
});

const isPetunjukActive = computed(() => {
    try {
        return route().current("petunjuk.*") || route().current("sop.*");
    } catch {
        return false;
    }
});

const isAsetDigitalActive = computed(() => {
    try {
        return route().current("aset-digital.*");
    } catch {
        return false;
    }
});

const isPeriodeActive = computed(() => {
    try {
        return route().current("periode.*");
    } catch {
        return false;
    }
});

const isPengaturanActive = computed(() => {
    try {
        return (
            route().current("admin.pengaturan.*") ||
            (route().current("pengaturan.*") &&
                !route().current("pengaturan.kategori-kpm.*"))
        );
    } catch {
        return false;
    }
});

const isLaporanSppgActive = computed(() => {
    try {
        return route().current("laporan.*");
    } catch {
        return false;
    }
});

function getInitialMenu() {
    if (isPetugasActive.value) return "petugas";
    if (isPenerimaManfaatActive.value) return "penerima-manfaat";
    if (isGiziActive.value) return "gizi";
    if (isKeuanganActive.value) return "keuangan";
    if (isKasBankActive.value) return "kas-bank";
    if (isLaporanSppgActive.value) return "laporan-sppg";
    if (isPetunjukActive.value) return "petunjuk";
    if (isAsetDigitalActive.value) return "aset-digital";
    if (isPengaturanActive.value) return "pengaturan";
    return null;
}

function getInitialKeuanganSubMenu() {
    if (isSpjActive.value) return "spj";
    if (isLaporanActive.value) return "laporan";
    return null;
}

// Single source of truth: hanya 1 menu accordion yang terbuka dalam satu waktu
const activeExpandedMenu = ref(getInitialMenu());
const activeKeuanganSubMenu = ref(getInitialKeuanganSubMenu());

const isPetugasExpanded = computed(
    () => activeExpandedMenu.value === "petugas",
);
const isPenerimaManfaatExpanded = computed(
    () => activeExpandedMenu.value === "penerima-manfaat",
);
const isGiziExpanded = computed(() => activeExpandedMenu.value === "gizi");
const isKasBankExpanded = computed(
    () => activeExpandedMenu.value === "kas-bank",
);
const isKeuanganExpanded = computed(
    () => activeExpandedMenu.value === "keuangan",
);
const isLaporanSppgExpanded = computed(
    () => activeExpandedMenu.value === "laporan-sppg",
);
const isPetunjukExpanded = computed(
    () => activeExpandedMenu.value === "petunjuk",
);
const isAsetDigitalExpanded = computed(
    () => activeExpandedMenu.value === "aset-digital",
);
const isPengaturanExpanded = computed(
    () => activeExpandedMenu.value === "pengaturan",
);

const isSpjExpanded = computed(() => activeKeuanganSubMenu.value === "spj");
const isLaporanExpanded = computed(
    () => activeKeuanganSubMenu.value === "laporan",
);

watch(
    () => page.url,
    () => {
        if (isPetugasActive.value) {
            activeExpandedMenu.value = "petugas";
        } else if (isPenerimaManfaatActive.value) {
            activeExpandedMenu.value = "penerima-manfaat";
        } else if (isGiziActive.value) {
            activeExpandedMenu.value = "gizi";
        } else if (isKeuanganActive.value) {
            activeExpandedMenu.value = "keuangan";
        } else if (isKasBankActive.value) {
            activeExpandedMenu.value = "kas-bank";
        } else if (isLaporanSppgActive.value) {
            activeExpandedMenu.value = "laporan-sppg";
        } else if (isPetunjukActive.value) {
            activeExpandedMenu.value = "petunjuk";
        } else if (isAsetDigitalActive.value) {
            activeExpandedMenu.value = "aset-digital";
        } else if (isPengaturanActive.value) {
            activeExpandedMenu.value = "pengaturan";
        } else {
            activeExpandedMenu.value = null;
        }

        if (isSpjActive.value) {
            activeKeuanganSubMenu.value = "spj";
        } else if (isLaporanActive.value) {
            activeKeuanganSubMenu.value = "laporan";
        } else {
            activeKeuanganSubMenu.value = null;
        }

        if (isRancangMenuActive.value) {
            isRancangMenuOpen.value = true;
        }
    },
);

function togglePetugasMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "petugas" ? null : "petugas";
}

function togglePenerimaManfaatMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "penerima-manfaat" ? null : "penerima-manfaat";
}

function toggleSpjMenu() {
    activeKeuanganSubMenu.value =
        activeKeuanganSubMenu.value === "spj" ? null : "spj";
}

function toggleLaporanMenu() {
    activeKeuanganSubMenu.value =
        activeKeuanganSubMenu.value === "laporan" ? null : "laporan";
}

function toggleGiziMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "gizi" ? null : "gizi";
}

function toggleKasBankMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "kas-bank" ? null : "kas-bank";
}

function toggleKeuanganMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "keuangan" ? null : "keuangan";
}


function toggleLaporanSppgMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "laporan-sppg" ? null : "laporan-sppg";
}

function togglePetunjukMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "petunjuk" ? null : "petunjuk";
}

function toggleAsetDigitalMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "aset-digital" ? null : "aset-digital";
}

function togglePengaturanMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "pengaturan" ? null : "pengaturan";
}

const currentUser = computed(() => {
    return props.user?.nama || props.user?.name
        ? props.user
        : page.props.auth?.user || {};
});

const isAdmin = computed(() => {
    return (
        currentUser.value?.role === "administrator" ||
        currentUser.value?.role === "superadmin"
    );
});

const isSuperAdmin = computed(() => {
    return (
        Boolean(page.props.auth?.isSuperAdmin) ||
        currentUser.value?.role === "superadmin"
    );
});

const isPenggunaAdminActive = computed(() => {
    try {
        return route().current("admin.pengguna.*");
    } catch {
        return false;
    }
});

function closeMobile() {
    emit("update:isMobileOpen", false);
}
</script>

<template>
    <!-- ================= SHADCN SIDEBAR (EXPAND / COLLAPSE) ================= -->
    <aside
        :class="[
            'fixed inset-y-0 left-0 z-[9999] h-screen h-[100dvh] max-h-[100dvh] bg-white border-r border-slate-200/90 flex flex-col justify-between transition-all duration-300 ease-in-out select-none',
            // Tampilan Mobile: Selalu w-64, slide in/out dengan transform
            'w-64',
            isMobileOpen ? 'translate-x-0' : '-translate-x-full',
            // Tampilan Desktop: Static, lebar mengikuti isCollapsed
            'lg:static lg:h-screen lg:h-[100dvh] lg:shrink-0 lg:translate-x-0 lg:z-auto',
            isCollapsed ? 'lg:w-20' : 'lg:w-64',
        ]"
    >
        <!-- ATAS: Logo & Menu Utama -->
        <div class="flex flex-col flex-1 min-h-0">
            <!-- Logo & Header Sidebar -->
            <div
                :class="[
                    'h-16 border-b border-slate-100 flex items-center shrink-0 transition-all duration-200 justify-between px-4',
                    isCollapsed
                        ? 'lg:justify-center lg:px-2'
                        : 'lg:justify-between lg:px-4',
                ]"
            >
                <Link
                    :href="route('dashboard')"
                    :class="[
                        'flex items-center group overflow-hidden gap-3',
                        isCollapsed
                            ? 'lg:justify-center lg:w-full lg:gap-0'
                            : '',
                    ]"
                    :title="isCollapsed ? 'SIPEGE' : ''"
                >
                    <img
                        src="/images/logo/BGN_LOGO_MAIN.png"
                        alt="Logo BGN"
                        class="h-9 w-9 object-contain drop-shadow-sm transition-transform group-hover:scale-105 shrink-0"
                    />
                    <div
                        :class="[
                            'transition-opacity duration-200 whitespace-nowrap overflow-hidden',
                            isCollapsed ? 'block lg:hidden' : 'block',
                        ]"
                    >
                        <span
                            class="font-extrabold text-lg tracking-tight text-slate-900 leading-none block"
                            >SIPEGE</span
                        >
                        <span
                            class="text-[11px] text-slate-500 font-medium leading-none"
                            >Sistem Pengelolaan SPPG</span
                        >
                    </div>
                </Link>

                <!-- Mobile Close Button -->
                <button
                    type="button"
                    @click="closeMobile"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 lg:hidden cursor-pointer shrink-0"
                    aria-label="Tutup Menu"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- MENU UTAMA -->
            <div
                :class="[
                    'overflow-y-auto flex-1',
                    isCollapsed
                        ? 'px-3 py-4 space-y-1 lg:px-2 lg:py-3 lg:space-y-1.5'
                        : 'px-3 py-4 space-y-1',
                ]"
            >
                <p
                    :class="[
                        'px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2 transition-opacity',
                        isCollapsed ? 'block lg:hidden' : 'block',
                    ]"
                >
                    Utama
                </p>

                <!-- 1. Dashboard -->
                <Link
                    :href="route('dashboard')"
                    :title="isCollapsed ? 'Dashboard' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        route().current('dashboard')
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <LayoutDashboard class="h-4 w-4 shrink-0" />
                    <span
                        :class="[
                            'flex-1 truncate',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Dashboard</span
                    >
                    <div
                        v-if="route().current('dashboard')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary animate-pulse shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 2. Menu Petugas (Accordion with Submenu: Daftar Petugas & Rekap Kehadiran) -->
                <div class="space-y-0.5">
                    <!-- Parent Petugas Button -->
                    <button
                        type="button"
                        @click="togglePetugasMenu"
                        :title="isCollapsed ? 'Petugas' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isPetugasActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <UserCheck class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 truncate',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Petugas</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                isCollapsed ? 'hidden' : 'block',
                                isPetugasExpanded ? 'rotate-180 text-primary' : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Items: Daftar Petugas & Rekap Kehadiran -->
                    <div
                        v-if="!isCollapsed && isPetugasExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- Sub-menu 1: Daftar Petugas -->
                        <Link
                            :href="route('petugas.index')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                (route().current('petugas.index') || route().current('petugas.*')) &&
                                !route().current('petugas.rekap-kehadiran') &&
                                !route().current('petugas.kehadiran') &&
                                !route().current('petugas.rekap-bonus') &&
                                !route().current('petugas.rekap-bpjs-tk') &&
                                !route().current('petugas.rekap-asuransi*') &&
                                !route().current('petugas.pembayaran-gaji')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Users class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Daftar Petugas</span>
                        </Link>

                        <!-- Sub-menu 2: Rekap Kehadiran -->
                        <Link
                            :href="route('petugas.rekap-kehadiran')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petugas.rekap-kehadiran') ||
                                route().current('petugas.kehadiran')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <CalendarCheck class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Rekap Kehadiran</span>
                        </Link>

                        <!-- Sub-menu 3: Rekap Bonus -->
                        <Link
                            :href="route('petugas.rekap-bonus')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petugas.rekap-bonus')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Coins class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Rekap Bonus</span>
                        </Link>

                        <!-- Sub-menu 4: Rekap Asuransi -->
                        <Link
                            :href="route('petugas.rekap-asuransi')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petugas.rekap-asuransi*') ||
                                route().current('petugas.rekap-bpjs-tk*')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <ShieldCheck class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Rekap Asuransi</span>
                        </Link>

                        <!-- Sub-menu 5: Pembayaran Gaji (BNI Direct) -->
                        <Link
                            :href="route('petugas.pembayaran-gaji')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petugas.pembayaran-gaji')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <CreditCard class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Pembayaran Gaji</span>
                        </Link>
                    </div>
                </div>


                <!-- 3. Menu Penerima Manfaat (Accordion with 3 Sub-menus: Daftar KPM, Rekap Distribusi, Pembayaran Insentif) -->
                <div class="space-y-0.5">
                    <!-- Parent Penerima Manfaat Button -->
                    <button
                        type="button"
                        @click="togglePenerimaManfaatMenu"
                        :title="isCollapsed ? 'Penerima Manfaat' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isPenerimaManfaatActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <Users class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 truncate',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Penerima Manfaat</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                isCollapsed ? 'hidden' : 'block',
                                isPenerimaManfaatExpanded ? 'rotate-180 text-primary' : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Items: Daftar KPM, Kategori KPM, Rekap Distribusi, Pembayaran Insentif -->
                    <div
                        v-if="!isCollapsed && isPenerimaManfaatExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- Sub-menu 1: Daftar KPM -->
                        <Link
                            :href="route('penerima-manfaat.daftar-kpm')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                (route().current('penerima-manfaat.daftar-kpm') ||
                                route().current('penerima-manfaat.daftar-pm') ||
                                ((route().current('penerima-manfaat.index') || route().current('penerima-manfaat.*')) &&
                                !route().current('penerima-manfaat.rekap-distribusi') &&
                                !route().current('penerima-manfaat.pembayaran-insentif*') &&
                                !route().current('penerima-manfaat.kategori-kpm*') &&
                                !route().current('pengaturan.kategori-kpm.*')))
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Users class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Daftar KPM</span>
                        </Link>

                        <!-- Sub-menu 2: Kategori KPM -->
                        <Link
                            :href="route().has('penerima-manfaat.kategori-kpm.index') ? route('penerima-manfaat.kategori-kpm.index') : route('pengaturan.kategori-kpm.index')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                (route().current('penerima-manfaat.kategori-kpm.*') ||
                                route().current('pengaturan.kategori-kpm.*'))
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Tag class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Kategori KPM</span>
                        </Link>

                        <!-- Sub-menu 3: Rekap Distribusi -->
                        <Link
                            :href="route('penerima-manfaat.rekap-distribusi')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('penerima-manfaat.rekap-distribusi')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Truck class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Rekap Distribusi</span>
                        </Link>

                        <!-- Sub-menu 4: Pembayaran Insentif -->
                        <Link
                            :href="route('penerima-manfaat.pembayaran-insentif')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('penerima-manfaat.pembayaran-insentif*')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Coins class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Pembayaran Insentif</span>
                        </Link>
                    </div>
                </div>

                <!-- 4. Menu Supplier (Rekanan SPPG) -->
                <Link
                    :href="route('supplier.index')"
                    :title="isCollapsed ? 'Supplier' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        route().current('supplier.*')
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <Store class="h-4 w-4 shrink-0" />
                    <span
                        :class="[
                            'flex-1 truncate',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Supplier</span
                    >
                    <div
                        v-if="route().current('supplier.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary animate-pulse shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- SECTION: OPERASIONAL -->
                <div :class="isCollapsed ? 'pt-4 lg:py-1' : 'pt-4'">
                    <div
                        v-if="isCollapsed"
                        class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                    ></div>
                    <p
                        :class="[
                            'px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2 transition-opacity',
                            isCollapsed ? 'block lg:hidden' : 'block',
                        ]"
                    >
                        Operasional
                    </p>
                </div>

                <!-- 4b. Menu Penerimaan (Bahan Baku & Operasional) -->
                <Link
                    :href="route('penerimaan.index')"
                    :title="isCollapsed ? 'Penerimaan' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        isPenerimaanActive
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <PackageCheck class="h-4 w-4 shrink-0" />
                    <span
                        :class="[
                            'flex-1 truncate',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Penerimaan</span
                    >
                    <div
                        v-if="isPenerimaanActive"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary animate-pulse shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 5. Menu Gizi (Accordion with Submenu) -->
                <div class="space-y-0.5">
                    <!-- Parent Gizi Button -->
                    <button
                        type="button"
                        @click="toggleGiziMenu"
                        :title="isCollapsed ? 'Gizi' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            route().current('gizi.*')
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <UtensilsCrossed class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 truncate',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Gizi</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                isCollapsed ? 'hidden' : 'block',
                                isGiziExpanded ? 'rotate-180 text-primary' : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Items: TKPI, Analisa PM, Daftar Menu, Buat Menu (Perencanaan, Formula Gizi) -->
                    <div
                        v-if="!isCollapsed && isGiziExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- Sub-menu 1: Database Pangan -->
                        <Link
                            :href="route('gizi.database-pangan')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('gizi.database-pangan') ||
                                route().current('gizi.tkpi') ||
                                (route().current('gizi.index') &&
                                    (page.props.activeTab ===
                                        'database-pangan' ||
                                        page.props.activeTab === 'tkpi' ||
                                        !page.props.activeTab))
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Database class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Database Pangan</span>
                        </Link>

                        <!-- Sub-menu 2: Analisa PM -->
                        <Link
                            :href="route('gizi.analisa-pm')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('gizi.analisa-pm') ||
                                (route().current('gizi.index') &&
                                    page.props.activeTab === 'analisa-pm')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <BarChart3 class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Analisa PM</span>
                        </Link>

                        <!-- Sub-menu 3: Daftar Menu -->
                        <Link
                            :href="route('gizi.daftar-menu')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('gizi.daftar-menu') ||
                                (route().current('gizi.index') &&
                                    page.props.activeTab === 'daftar-menu')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <FileSpreadsheet class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Daftar Menu</span>
                        </Link>

                        <!-- Sub-menu 4: Rancang Menu (Collapsible Parent) -->
                        <div class="space-y-0.5">
                            <button
                                type="button"
                                @click="toggleRancangMenu"
                                :class="[
                                    'w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                    isRancangMenuActive
                                        ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                ]"
                            >
                                <div class="flex items-center gap-2 min-w-0">
                                    <UtensilsCrossed class="h-3.5 w-3.5 shrink-0" />
                                    <span class="truncate">Rancang Menu</span>
                                </div>
                                <ChevronDown
                                    :class="[
                                        'h-3 w-3 shrink-0 transition-transform duration-200 text-slate-400',
                                        isRancangMenuOpen
                                            ? 'rotate-180 text-primary'
                                            : '',
                                    ]"
                                />
                            </button>

                            <!-- Anak dari Rancang Menu: Otomatis & Manual -->
                            <div
                                v-if="isRancangMenuOpen"
                                class="pl-2 space-y-0.5 border-l-2 border-slate-200/80 ml-3.5 my-0.5 animate-in fade-in duration-150"
                            >
                                <!-- Anak 1: Rancang Menu Otomatis -->
                                <Link
                                    :href="route('gizi.rancang-menu-otomatis')"
                                    :class="[
                                        'flex items-center gap-2 px-2 py-1.5 rounded-md text-[11.5px] font-semibold transition-colors cursor-pointer',
                                        route().current('gizi.rancang-menu-otomatis') ||
                                        route().current('gizi.rancang-menu') ||
                                        route().current('gizi.buat-menu') ||
                                        (route().current('gizi.index') &&
                                            (page.props.activeTab === 'rancang-menu-otomatis' ||
                                                page.props.activeTab === 'rancang-menu' ||
                                                page.props.activeTab === 'buat-menu'))
                                            ? 'bg-primary/10 text-primary font-bold'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <Sparkles class="h-3 w-3 shrink-0 text-amber-500" />
                                    <span class="truncate">Otomatis</span>
                                </Link>

                                <!-- Anak 2: Rancang Menu Manual -->
                                <Link
                                    :href="route('gizi.rancang-menu-manual')"
                                    :class="[
                                        'flex items-center gap-2 px-2 py-1.5 rounded-md text-[11.5px] font-semibold transition-colors cursor-pointer',
                                        route().current('gizi.rancang-menu-manual') ||
                                        (route().current('gizi.index') &&
                                            page.props.activeTab === 'rancang-menu-manual')
                                            ? 'bg-primary/10 text-primary font-bold'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <Utensils class="h-3 w-3 shrink-0 text-blue-600" />
                                    <span class="truncate">Manual</span>
                                </Link>
                            </div>
                        </div>

                        <!-- Sub-menu 6: Kalender Menu -->
                        <Link
                            :href="route('gizi.kalender-menu')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('gizi.kalender-menu') ||
                                (route().current('gizi.index') &&
                                    page.props.activeTab === 'kalender-menu')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <CalendarDays class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Kalender Menu</span>
                        </Link>

                        <!-- Sub-menu 6: Resep Makanan -->
                        <Link
                            :href="route('gizi.resep-makanan')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('gizi.resep-makanan') ||
                                route().current('gizi.resep') ||
                                (route().current('gizi.index') &&
                                    (page.props.activeTab === 'resep' ||
                                        page.props.activeTab === 'resep-makanan'))
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <BookOpen class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Resep Makanan</span>
                        </Link>
                    </div>
                </div>

                <!-- 4. Menu Keuangan (Accordion with Submenu) -->
                <div class="space-y-0.5">
                    <!-- Parent Keuangan Button -->
                    <button
                        type="button"
                        @click="toggleKeuanganMenu"
                        :title="isCollapsed ? 'Keuangan' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            route().current('keuangan.*')
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <Wallet class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 truncate',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Keuangan</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                isCollapsed ? 'hidden' : 'block',
                                isKeuanganExpanded
                                    ? 'rotate-180 text-primary'
                                    : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Items under Keuangan -->
                    <div
                        v-if="!isCollapsed && isKeuanganExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- 1. Persetujuan (Paling Atas) -->
                        <Link
                            :href="route('keuangan.persetujuan')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('keuangan.persetujuan') ||
                                route().current('keuangan.verifikasi') ||
                                route().current('keuangan.verifikasi-po') ||
                                route().current('keuangan.verifikasi_po') ||
                                (route().current('keuangan.*') &&
                                    (page.props.activeTab === 'persetujuan' ||
                                        page.props.activeTab === 'verifikasi' ||
                                        page.props.activeTab === 'verifikasi-po' ||
                                        page.props.activeTab === 'verifikasi_po'))
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <ShieldCheck class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Persetujuan</span>
                        </Link>

                        <!-- 2. Penyesuaian -->
                        <Link
                            :href="route('keuangan.penyesuaian')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('keuangan.penyesuaian') ||
                                (route().current('keuangan.*') &&
                                    page.props.activeTab === 'penyesuaian')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <SlidersHorizontal class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Penyesuaian</span>
                        </Link>

                        <!-- 3. RAB (Rencana Anggaran Biaya) -->
                        <Link
                            :href="route('keuangan.rab')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('keuangan.rab') ||
                                (route().current('keuangan.*') &&
                                    page.props.activeTab === 'rab')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Calculator class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">RAB</span>
                        </Link>

                        <!-- 3. Pembelanjaan (Collapsible Parent) -->
                        <div class="space-y-0.5">
                            <button
                                type="button"
                                @click="togglePembelanjaan"
                                :class="[
                                    'w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                    isPembelanjaanActive
                                        ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                ]"
                            >
                                <div class="flex items-center gap-2 min-w-0">
                                    <Package class="h-3.5 w-3.5 shrink-0" />
                                    <span class="truncate">Pembelanjaan</span>
                                </div>
                                <ChevronDown
                                    :class="[
                                        'h-3 w-3 shrink-0 transition-transform duration-200 text-slate-400',
                                        isPembelanjaanOpen
                                            ? 'rotate-180 text-primary'
                                            : '',
                                    ]"
                                />
                            </button>

                            <!-- Anak dari Pembelanjaan: Bahan Baku, Operasional, Insentif Fasilitas -->
                            <div
                                v-if="isPembelanjaanOpen"
                                class="pl-2 space-y-0.5 border-l-2 border-slate-200/80 ml-3.5 my-0.5 animate-in fade-in duration-150"
                            >
                                <!-- Anak 1: Bahan Baku -->
                                <Link
                                    :href="route('keuangan.bp-bahan-baku')"
                                    :class="[
                                        'flex items-center gap-2 px-2 py-1.5 rounded-md text-[11.5px] font-semibold transition-colors cursor-pointer',
                                        route().current('keuangan.bp-bahan-baku') ||
                                        route().current('keuangan.pembelanjaan.bahan-baku') ||
                                        (route().current('keuangan.*') &&
                                            (page.props.activeTab === 'bp-bahan-baku' ||
                                                page.props.activeTab === 'bp_bahan_baku' ||
                                                page.props.activeTab === 'bahan-baku'))
                                            ? 'bg-primary/10 text-primary font-bold'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <Package class="h-3 w-3 shrink-0 text-emerald-600" />
                                    <span class="truncate">Bahan Baku</span>
                                </Link>

                                <!-- Anak 2: Operasional -->
                                <Link
                                    :href="route('keuangan.bp-operasional')"
                                    :class="[
                                        'flex items-center gap-2 px-2 py-1.5 rounded-md text-[11.5px] font-semibold transition-colors cursor-pointer',
                                        route().current('keuangan.bp-operasional') ||
                                        route().current('keuangan.pembelanjaan.operasional') ||
                                        (route().current('keuangan.*') &&
                                            (page.props.activeTab === 'bp-operasional' ||
                                                page.props.activeTab === 'bp_operasional' ||
                                                page.props.activeTab === 'operasional'))
                                            ? 'bg-primary/10 text-primary font-bold'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <Sliders class="h-3 w-3 shrink-0 text-amber-600" />
                                    <span class="truncate">Operasional</span>
                                </Link>

                                <!-- Anak 3: Insentif Fasilitas -->
                                <Link
                                    :href="route('keuangan.bp-fasilitas')"
                                    :class="[
                                        'flex items-center gap-2 px-2 py-1.5 rounded-md text-[11.5px] font-semibold transition-colors cursor-pointer',
                                        route().current('keuangan.bp-fasilitas') ||
                                        route().current('keuangan.pembelanjaan.insentif-fasilitas') ||
                                        (route().current('keuangan.*') &&
                                            (page.props.activeTab === 'bp-fasilitas' ||
                                                page.props.activeTab === 'bp_fasilitas' ||
                                                page.props.activeTab === 'insentif-fasilitas' ||
                                                page.props.activeTab === 'fasilitas'))
                                            ? 'bg-primary/10 text-primary font-bold'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <Building class="h-3 w-3 shrink-0 text-sky-600" />
                                    <span class="truncate">Insentif Fasilitas</span>
                                </Link>
                            </div>
                        </div>

                        <!-- 4. Transaksi -->
                        <Link
                            :href="route('keuangan.transaksi')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('keuangan.transaksi') ||
                                (route().current('keuangan.*') &&
                                    (page.props.activeTab === 'transaksi' ||
                                        !page.props.activeTab))
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <CreditCard class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Transaksi</span>
                        </Link>

                        <!-- 5. LPDH (Segera Hadir) -->
                        <Link
                            :href="route('keuangan.lpdh')"
                            :class="[
                                'flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('keuangan.lpdh') ||
                                (route().current('keuangan.*') && page.props.activeTab === 'lpdh')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <FileText class="h-3.5 w-3.5 shrink-0" />
                                <span class="truncate">LPDH</span>
                            </div>
                            <span class="px-1.5 py-0.2 rounded text-[8.5px] font-bold bg-amber-100 text-amber-800 shrink-0">
                                Segera
                            </span>
                        </Link>

                        <!-- 6. Neraca (Segera Hadir) -->
                        <Link
                            :href="route('keuangan.neraca')"
                            :class="[
                                'flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('keuangan.neraca') ||
                                (route().current('keuangan.*') && page.props.activeTab === 'neraca')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <Scale class="h-3.5 w-3.5 shrink-0" />
                                <span class="truncate">Neraca</span>
                            </div>
                            <span class="px-1.5 py-0.2 rounded text-[8.5px] font-bold bg-amber-100 text-amber-800 shrink-0">
                                Segera
                            </span>
                        </Link>
                    </div>
                </div>

                <!-- 5. Menu Kas & Bank (Accordion with Submenu) -->
                <div class="space-y-0.5">
                    <!-- Parent Kas & Bank Button -->
                    <button
                        type="button"
                        @click="toggleKasBankMenu"
                        :title="isCollapsed ? 'Kas & Bank' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isKasBankActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <Landmark class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 truncate',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Kas & Bank</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                isCollapsed ? 'hidden' : 'block',
                                isKasBankExpanded
                                    ? 'rotate-180 text-primary'
                                    : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Items under Kas & Bank -->
                    <div
                        v-if="!isCollapsed && isKasBankExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- 1. Rekening Bank -->
                        <Link
                            :href="route('kas-bank.rekening-bank')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('kas-bank.rekening*') || route().current('kas-bank.index')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <CreditCard class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Rekening Bank</span>
                        </Link>

                        <!-- 2. Saldo Awal -->
                        <Link
                            :href="route('kas-bank.saldo-awal')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('kas-bank.saldo-awal*')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Wallet class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Saldo Awal</span>
                        </Link>

                        <!-- 3. Saldo Harian (Segera Hadir) -->
                        <Link
                            :href="route('kas-bank.saldo-harian')"
                            :class="[
                                'flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('kas-bank.saldo-harian*')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <CalendarDays class="h-3.5 w-3.5 shrink-0" />
                                <span class="truncate">Saldo Harian</span>
                            </div>
                            <span class="px-1.5 py-0.2 rounded text-[8.5px] font-bold bg-amber-100 text-amber-800 shrink-0">
                                Segera
                            </span>
                        </Link>

                        <!-- 4. Kas Kecil (Segera Hadir) -->
                        <Link
                            :href="route('kas-bank.kas-kecil')"
                            :class="[
                                'flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('kas-bank.kas-kecil*')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <Banknote class="h-3.5 w-3.5 shrink-0" />
                                <span class="truncate">Kas Kecil</span>
                            </div>
                            <span class="px-1.5 py-0.2 rounded text-[8.5px] font-bold bg-amber-100 text-amber-800 shrink-0">
                                Segera
                            </span>
                        </Link>
                    </div>
                </div>

                <!-- 6. Menu Laporan (Accordion with Submenu) -->
                <div class="space-y-0.5">
                    <!-- Parent Laporan Button -->
                    <button
                        type="button"
                        @click="toggleLaporanSppgMenu"
                        :title="isCollapsed ? 'Laporan' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isLaporanSppgActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <FileText class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 truncate',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Laporan</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                isCollapsed ? 'hidden' : 'block',
                                isLaporanSppgExpanded
                                    ? 'rotate-180 text-primary'
                                    : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Items: Laporan Harian Lintas Sektor -->
                    <div
                        v-if="!isCollapsed && isLaporanSppgExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- Sub-menu 1: Laporan Harian -->
                        <Link
                            :href="route('laporan.laporan-harian')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan.laporan-harian') ||
                                route().current('laporan.harian') ||
                                route().current('laporan.harian-lintas-sektor') ||
                                route().current('laporan.index')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <ClipboardList class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Laporan Harian</span>
                        </Link>

                        <!-- Sub-menu 2: Laporan Mingguan -->
                        <Link
                            :href="route('laporan.laporan-mingguan')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan.laporan-mingguan*') ||
                                route().current('laporan.mingguan*')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <CalendarRange class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Laporan Mingguan</span>
                        </Link>
                    </div>
                </div>

                <!-- 7. Menu Label (Direct Menu Item) -->
                <Link
                    :href="route('label.index')"
                    :title="isCollapsed ? 'Label' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        route().current('label.*')
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <Tag class="h-4 w-4 shrink-0" />
                    <span
                        :class="[
                            'flex-1 truncate',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Label</span
                    >
                    <div
                        v-if="route().current('label.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary animate-pulse shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 8. Menu Residu (Pencatatan Limbah Harian) -->
                <Link
                    :href="route('residu.index')"
                    :title="isCollapsed ? 'Residu' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        route().current('residu.*')
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <Trash2 class="h-4 w-4 shrink-0" />
                    <span
                        :class="[
                            'flex-1 truncate',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Residu</span
                    >
                    <div
                        v-if="route().current('residu.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary animate-pulse shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 9. Menu Keamanan (Laporan Mutasi Keamanan) -->
                <Link
                    :href="route('keamanan.index')"
                    :title="isCollapsed ? 'Keamanan' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        route().current('keamanan.*')
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <ShieldCheck class="h-4 w-4 shrink-0" />
                    <span
                        :class="[
                            'flex-1 truncate',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Keamanan</span
                    >
                    <div
                        v-if="route().current('keamanan.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary animate-pulse shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- Menu Periode (Operasional) -->
                <Link
                    :href="route('periode.index')"
                    :title="isCollapsed ? 'Periode' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        isPeriodeActive
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <CalendarRange class="h-4 w-4 shrink-0" :class="isPeriodeActive ? 'text-primary' : ''" />
                    <span
                        :class="[
                            'flex-1 truncate',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Periode</span
                    >
                    <div
                        v-if="isPeriodeActive"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary animate-pulse shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- SECTION: LAINNYA -->
                <div :class="isCollapsed ? 'pt-4 lg:py-1' : 'pt-4'">
                    <div
                        v-if="isCollapsed"
                        class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                    ></div>
                    <p
                        :class="[
                            'px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2 transition-opacity',
                            isCollapsed ? 'block lg:hidden' : 'block',
                        ]"
                    >
                        Lainnya
                    </p>
                </div>


                <!-- 7. Menu Petunjuk (Accordion with Submenu: SOP, Juknis, Pedoman) -->
                <div class="space-y-0.5">
                    <!-- Parent Petunjuk Button -->
                    <button
                        type="button"
                        @click="togglePetunjukMenu"
                        :title="isCollapsed ? 'Petunjuk' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isPetunjukActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <BookOpen class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 truncate',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Petunjuk</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                isCollapsed ? 'hidden' : 'block',
                                isPetunjukExpanded
                                    ? 'rotate-180 text-primary'
                                    : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Items: SOP, Juknis, Pedoman -->
                    <div
                        v-if="!isCollapsed && isPetunjukExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- Sub-menu 1: SOP -->
                        <Link
                            :href="route('petunjuk.sop')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petunjuk.sop') ||
                                route().current('sop.*') ||
                                (route().current('petunjuk.index') &&
                                    page.props.activeType === 'sop')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <FileCheck2 class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">SOP</span>
                        </Link>

                        <!-- Sub-menu 2: Juknis -->
                        <Link
                            :href="route('petunjuk.juknis')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petunjuk.juknis') ||
                                (route().current('petunjuk.index') &&
                                    page.props.activeType === 'juknis')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <FileText class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Juknis</span>
                        </Link>

                        <!-- Sub-menu 3: Pedoman -->
                        <Link
                            :href="route('petunjuk.pedoman')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petunjuk.pedoman') ||
                                (route().current('petunjuk.index') &&
                                    page.props.activeType === 'pedoman')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <BookMarked class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Pedoman</span>
                        </Link>
                    </div>
                </div>

                <!-- 8. Menu Aset Digital (Accordion with Submenu: Logo, Denah, Plang Ruangan, Poster, Kop Dokumen) -->
                <div class="space-y-0.5">
                    <!-- Parent Aset Digital Button -->
                    <button
                        type="button"
                        @click="toggleAsetDigitalMenu"
                        :title="isCollapsed ? 'Aset Digital' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isAsetDigitalActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <Layers class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 truncate',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Aset Digital</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                isCollapsed ? 'hidden' : 'block',
                                isAsetDigitalExpanded
                                    ? 'rotate-180 text-primary'
                                    : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Items: Logo, Denah, Plang Ruangan, Poster, Kop Dokumen -->
                    <div
                        v-if="!isCollapsed && isAsetDigitalExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- Sub-menu 1: Logo -->
                        <Link
                            :href="route('aset-digital.logo')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('aset-digital.logo') ||
                                (route().current('aset-digital.index') &&
                                    page.props.activeTab === 'logo')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Image class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Logo</span>
                        </Link>

                        <!-- Sub-menu 2: Denah -->
                        <Link
                            :href="route('aset-digital.denah')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('aset-digital.denah') ||
                                (route().current('aset-digital.index') &&
                                    page.props.activeTab === 'denah')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Map class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Denah</span>
                        </Link>

                        <!-- Sub-menu 3: Struktur -->
                        <Link
                            :href="route('aset-digital.struktur')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('aset-digital.struktur') ||
                                (route().current('aset-digital.index') &&
                                    page.props.activeTab === 'struktur')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Network class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Struktur</span>
                        </Link>

                        <!-- Sub-menu 4: Plang Ruangan -->
                        <Link
                            :href="route('aset-digital.plang-ruangan')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('aset-digital.plang-ruangan') ||
                                (route().current('aset-digital.index') &&
                                    page.props.activeTab === 'plang-ruangan')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Signpost class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Plang Ruangan</span>
                        </Link>

                        <!-- Sub-menu 4: Poster -->
                        <Link
                            :href="route('aset-digital.poster')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('aset-digital.poster') ||
                                (route().current('aset-digital.index') &&
                                    page.props.activeTab === 'poster')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <FileImage class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">Poster</span>
                        </Link>
                    </div>
                </div>

                <!-- SECTION: ADMIN PANEL (Hanya Role Administrator & Superadmin) -->
                <template v-if="isAdmin">
                    <div :class="isCollapsed ? 'pt-4 lg:py-1' : 'pt-4'">
                        <div
                            v-if="isCollapsed"
                            class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                        ></div>
                        <p
                            :class="[
                                'px-3 text-[10px] font-bold uppercase tracking-wider text-indigo-600 mb-2 transition-opacity flex items-center justify-between',
                                isCollapsed ? 'block lg:hidden' : 'block',
                            ]"
                        >
                            <span>Admin Panel</span>
                            <span class="text-[9px] bg-indigo-50 text-indigo-700 border border-indigo-200 px-1.5 py-0.5 rounded font-mono font-semibold">ADMIN</span>
                        </p>
                    </div>

                    <div :class="['space-y-1', isCollapsed ? 'lg:space-y-1.5' : '']">
                        <!-- Menu 1: Pengguna -->
                        <Link
                            :href="route('admin.pengguna.index')"
                            :title="isCollapsed ? 'Pengguna' : ''"
                            :class="[
                                'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                                isPenggunaAdminActive
                                    ? 'bg-indigo-50 text-indigo-700 border border-indigo-200 shadow-xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                isCollapsed
                                    ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                    : 'px-3.5 py-2.5 gap-3',
                            ]"
                        >
                            <Users class="h-4 w-4 shrink-0" :class="isPenggunaAdminActive ? 'text-indigo-600' : ''" />
                            <span
                                :class="[
                                    'flex-1 truncate',
                                    isCollapsed ? 'inline lg:hidden' : 'inline',
                                ]"
                            >
                                Pengguna
                            </span>
                            <div
                                v-if="isPenggunaAdminActive"
                                :class="[
                                    'h-2 w-2 rounded-full bg-indigo-600 animate-pulse shrink-0',
                                    isCollapsed
                                        ? 'inline-block lg:hidden'
                                        : 'inline-block',
                                ]"
                            ></div>
                        </Link>

                        <!-- Menu 2: Pengaturan (Accordion with Submenu: Backup & Restore, Layanan) -->
                        <div class="space-y-0.5">
                            <!-- Parent Pengaturan Button -->
                            <button
                                type="button"
                                @click="togglePengaturanMenu"
                                :title="isCollapsed ? 'Pengaturan' : ''"
                                :class="[
                                    'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                                    isPengaturanActive
                                        ? 'bg-indigo-50 text-indigo-700 border border-indigo-200 shadow-xs'
                                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    isCollapsed
                                        ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                        : 'px-3.5 py-2.5 gap-3',
                                ]"
                            >
                                <Settings class="h-4 w-4 shrink-0" :class="isPengaturanActive ? 'text-indigo-600' : ''" />
                                <span
                                    :class="[
                                        'flex-1 truncate',
                                        isCollapsed ? 'inline lg:hidden' : 'inline',
                                    ]"
                                    >Pengaturan</span
                                >
                                <ChevronDown
                                    :class="[
                                        'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-400',
                                        isCollapsed ? 'hidden' : 'block',
                                        isPengaturanExpanded
                                            ? 'rotate-180 text-indigo-600'
                                            : '',
                                    ]"
                                />
                            </button>

                            <!-- Sub-menu Items: Backup & Restore, Layanan -->
                            <div
                                v-if="!isCollapsed && isPengaturanExpanded"
                                class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                            >
                                <!-- Sub-menu 1: Backup & Restore -->
                                <Link
                                    :href="route('admin.pengaturan.backup-restore.index')"
                                    :class="[
                                        'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                        route().current('admin.pengaturan.backup-restore.*') || route().current('pengaturan.backup-restore.*')
                                            ? 'bg-indigo-50 text-indigo-700 font-bold shadow-2xs'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <DatabaseBackup class="h-3.5 w-3.5 shrink-0" />
                                    <span class="truncate">Backup & Restore</span>
                                </Link>

                                <!-- Sub-menu 2: Layanan (Platform Config - Superadmin only) -->
                                <Link
                                    v-if="isSuperAdmin"
                                    :href="route('admin.pengaturan.layanan.index')"
                                    :class="[
                                        'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                        route().current('admin.pengaturan.layanan.*') || route().current('pengaturan.layanan.*')
                                            ? 'bg-indigo-50 text-indigo-700 font-bold shadow-2xs'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <Server class="h-3.5 w-3.5 shrink-0" />
                                    <span class="truncate">Layanan</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- BAWAH: Pusat Work Order Ikonik (Pinned Bottom) -->
        <div
            :class="[
                'border-t border-slate-100 bg-gradient-to-t from-blue-50/45 via-white to-white shrink-0 transition-all duration-200 pb-[max(0.75rem,env(safe-area-inset-bottom))]',
                isCollapsed ? 'p-2.5 sm:p-3 lg:px-2 lg:py-3' : 'p-2.5 sm:p-3',
            ]"
        >
            <!-- Mode Expanded (Desktop & Mobile): 1 Baris Rasio 80:20 -->
            <div
                :class="[
                    'rounded-2xl p-1.5 bg-gradient-to-br from-blue-50/95 via-indigo-50/60 to-slate-50 border transition-all flex items-stretch gap-1.5',
                    isWorkOrderActive
                        ? 'border-blue-300/90 shadow-sm shadow-blue-500/10'
                        : 'border-blue-200/75 shadow-xs',
                    isCollapsed ? 'lg:hidden' : '',
                ]"
            >
                <!-- Kiri (~80%): Tombol Utama Dominan Buat Work Order -->
                <Link
                    :href="route('work-order.buat')"
                    :class="[
                        'flex-1 min-w-0 relative overflow-hidden group flex items-center gap-2 px-2.5 py-2 rounded-xl text-white transition-all duration-200 cursor-pointer',
                        'bg-gradient-to-r from-blue-600 via-indigo-600 to-blue-700 hover:from-blue-500 hover:via-indigo-500 hover:to-blue-600',
                        'shadow-md shadow-blue-600/25 hover:shadow-lg hover:shadow-indigo-600/35 hover:-translate-y-0.5 active:translate-y-0',
                        isBuatWoActive
                            ? 'ring-2 ring-blue-500/45 ring-offset-2 ring-offset-blue-50'
                            : '',
                    ]"
                >
                    <span
                        class="pointer-events-none absolute inset-0 -translate-x-full bg-gradient-to-r from-transparent via-white/20 to-transparent group-hover:translate-x-full transition-transform duration-700 ease-out"
                    ></span>

                    <div
                        class="relative h-8 w-8 rounded-lg bg-white/15 border border-white/25 flex items-center justify-center shrink-0 shadow-inner group-hover:scale-105 transition-transform duration-200"
                    >
                        <ClipboardPlus class="h-4 w-4 text-white drop-shadow-xs" />
                    </div>

                    <div class="relative min-w-0 flex-1 flex items-center justify-between gap-1.5">
                        <span class="block text-[12.5px] font-extrabold tracking-tight text-white leading-tight truncate">
                            Buat Work Order
                        </span>
                        <span
                            v-if="isBuatWoActive"
                            class="h-2 w-2 rounded-full bg-emerald-300 animate-pulse shrink-0 shadow-[0_0_8px_rgba(110,231,183,0.95)]"
                        ></span>
                    </div>
                </Link>

                <!-- Kanan (~20%): Tombol Daftar Work Order -->
                <Link
                    :href="route('work-order.daftar')"
                    title="Daftar Work Order"
                    aria-label="Daftar Work Order"
                    :class="[
                        'w-[20%] min-w-[42px] shrink-0 flex items-center justify-center rounded-xl border transition-all cursor-pointer group',
                        isDaftarWoActive
                            ? 'bg-blue-600/10 text-blue-700 border-blue-300 shadow-2xs ring-1 ring-blue-400/30'
                            : 'bg-white hover:bg-blue-50 text-blue-600 hover:text-blue-700 border-blue-200/80 shadow-2xs',
                    ]"
                >
                    <FileSpreadsheet class="h-[18px] w-[18px] transition-transform duration-200 group-hover:scale-105" />
                </Link>
            </div>

            <!-- Mode Collapsed (Khusus Desktop lg:w-20) -->
            <div
                :class="[
                    'flex-col items-center gap-2',
                    isCollapsed ? 'hidden lg:flex' : 'hidden',
                ]"
            >
                <Link
                    :href="route('work-order.daftar')"
                    title="Daftar Work Order"
                    aria-label="Daftar Work Order"
                    :class="[
                        'flex items-center justify-center h-9 w-11 rounded-xl border transition-all cursor-pointer',
                        isDaftarWoActive
                            ? 'bg-blue-50 text-blue-700 border-blue-200 shadow-2xs'
                            : 'bg-slate-50/90 text-slate-500 border-slate-200/75 hover:bg-blue-50 hover:text-blue-700 hover:border-blue-200',
                    ]"
                >
                    <FileSpreadsheet class="h-4 w-4" />
                </Link>

                <Link
                    :href="route('work-order.buat')"
                    title="Buat Work Order (Buat WO)"
                    aria-label="Buat Work Order"
                    :class="[
                        'relative group flex items-center justify-center h-11 w-11 rounded-xl bg-gradient-to-br from-blue-600 via-indigo-600 to-blue-700 text-white shadow-md shadow-blue-600/25 hover:shadow-lg hover:shadow-indigo-600/35 hover:scale-105 transition-all cursor-pointer',
                        isBuatWoActive
                            ? 'ring-2 ring-blue-500/40 ring-offset-1 ring-offset-white'
                            : '',
                    ]"
                >
                    <ClipboardPlus class="h-5 w-5" />
                    <span
                        v-if="isBuatWoActive"
                        class="absolute -top-0.5 -right-0.5 h-2.5 w-2.5 rounded-full bg-emerald-400 border-2 border-white animate-pulse"
                    ></span>
                </Link>
            </div>
        </div>
    </aside>
</template>
