<script setup>
import { computed, ref, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { getResolvedLogoUrl } from "@/Services/unitLogoResolver";

const sidebarPage = usePage();
const webLogoSrc = computed(() => {
    const entry = sidebarPage.props?.resolvedLogos?.web_logo;
    return (entry?.is_filled && entry?.url) ? entry.url : getResolvedLogoUrl("web_logo");
});
const missingRequiredLogoSlots = computed(() => {
    const map = sidebarPage.props?.resolvedLogos || {};
    return Object.values(map).filter(
        (entry) => entry && entry.required_for_export !== false && !entry.is_filled,
    );
});
const missingRequiredLogoCount = computed(() => missingRequiredLogoSlots.value.length);
const missingRequiredLogoTooltip = computed(() => {
    if (missingRequiredLogoCount.value === 0) return "";
    const names = missingRequiredLogoSlots.value.map((s) => s.short_label || s.label).join(", ");
    return `${missingRequiredLogoCount.value} logo wajib belum diisi (${names})`;
});
const setupMandatoryWarning = computed(() => sidebarPage.props?.setupMandatoryWarning || null);
const isPetugasIncomplete = computed(() => Boolean(setupMandatoryWarning.value?.missing_petugas));
const petugasWarningTooltip = computed(() => {
    if (!isPetugasIncomplete.value) return "";
    const roles = Array.isArray(setupMandatoryWarning.value?.missing_petugas_roles)
        ? setupMandatoryWarning.value.missing_petugas_roles.filter(Boolean)
        : [];
    return roles.length > 0
        ? `Petugas wajib belum lengkap: ${roles.join(", ")}`
        : "Data Petugas wajib diisi";
});
const kpmSpkWarning = computed(() => sidebarPage.props?.kpmSpkWarning || null);
const isKpmEmpty = computed(() => Boolean(kpmSpkWarning.value?.is_empty));
const kpmMissingSpkCount = computed(() => Number(kpmSpkWarning.value?.missing_spk_count || 0));
const kpmBnbaDiffCount = computed(() => Number(kpmSpkWarning.value?.bnba_diff_count || 0));
const hasKpmWarning = computed(
    () => isKpmEmpty.value || kpmMissingSpkCount.value > 0 || kpmBnbaDiffCount.value > 0,
);
const kpmWarningTooltip = computed(() => {
    if (!hasKpmWarning.value) return "";
    if (isKpmEmpty.value) return "Daftar KPM masih kosong, tambahkan minimal 1 KPM";
    const parts = [];
    if (kpmMissingSpkCount.value > 0) {
        parts.push(`${kpmMissingSpkCount.value} KPM belum mengunggah file PDF SPK`);
    }
    if (kpmBnbaDiffCount.value > 0) {
        parts.push(`${kpmBnbaDiffCount.value} KPM rinciannya berselisih dengan data BNBA`);
    }
    return parts.join(" • ");
});
const bnbaWarning = computed(() => sidebarPage.props?.bnbaWarning || null);
const bnbaWarningCount = computed(() => Number(bnbaWarning.value?.warning_kpm_count || 0));
const hasBnbaWarning = computed(() => Boolean(bnbaWarning.value?.has_warning) && bnbaWarningCount.value > 0);
const bnbaWarningTooltip = computed(() => {
    if (!hasBnbaWarning.value) return "";
    const empty = Number(bnbaWarning.value?.empty_count || 0);
    const inc = Number(bnbaWarning.value?.incomplete_count || 0);
    const parts = [];
    if (empty > 0) parts.push(`${empty} belum diisi`);
    if (inc > 0) parts.push(`${inc} belum lengkap`);
    return `${bnbaWarningCount.value} KPM data BNBA perlu dilengkapi (${parts.join(", ")})`;
});
const isPeriodeEmpty = computed(() => Boolean(setupMandatoryWarning.value?.missing_periode));
const periodeAlert = computed(() => sidebarPage.props?.periodeAlert || null);
const hasPeriodeAlert = computed(() => Boolean(periodeAlert.value?.should_show));
const hasPeriodeWarning = computed(() => isPeriodeEmpty.value || hasPeriodeAlert.value);
const periodeAlertBadgeText = computed(() => {
    if (!hasPeriodeAlert.value) return "";
    if (periodeAlert.value?.is_expired) return "Berakhir";
    if (periodeAlert.value?.is_last_day) return "H-0";
    return "H-1";
});
const periodeWarningTooltip = computed(() => {
    if (isPeriodeEmpty.value) return "Data Periode masih kosong, tambahkan minimal 1 periode";
    if (hasPeriodeAlert.value) {
        const p = periodeAlert.value;
        if (p.is_expired) {
            return `Periode ${p.nomor_periode} telah berakhir (${p.tanggal_selesai_indo}), Periode ${p.next_nomor_periode} belum dibuat`;
        }
        return `Periode ${p.nomor_periode} segera berakhir (${p.tanggal_selesai_indo}), Periode ${p.next_nomor_periode} belum dibuat`;
    }
    return "";
});
const isRekeningBankMissing = computed(() =>
    Boolean(sidebarPage.props?.kasBankStatus?.missing_rekening),
);
const isSaldoAwalMissing = computed(() => Boolean(setupMandatoryWarning.value?.missing_saldo_awal));
const isProposalMissing = computed(() => Boolean(setupMandatoryWarning.value?.missing_proposal));
const proposalWarningTooltip = computed(() =>
    isProposalMissing.value ? "Dokumen Proposal SPPG wajib diisi" : "",
);
const hasKasBankWarning = computed(() => isRekeningBankMissing.value || isSaldoAwalMissing.value);
const rekeningBankWarningTooltip = computed(() => {
    const parts = [];
    if (isRekeningBankMissing.value) parts.push("Rekening Bank (VA) wajib diisi");
    if (isSaldoAwalMissing.value) parts.push("Saldo Awal wajib diisi");
    return parts.join(" • ");
});
const supplierWarning = computed(() => sidebarPage.props?.supplierWarning || null);
const hasSupplierWarning = computed(() => Boolean(supplierWarning.value?.has_warning));
const isSupplierEmpty = computed(() => Boolean(supplierWarning.value?.is_empty));
const supplierIncompleteCount = computed(() =>
    Number(supplierWarning.value?.incomplete_count || 0),
);
const supplierWarningTooltip = computed(() => {
    if (!hasSupplierWarning.value) return "";
    if (isSupplierEmpty.value) {
        return "Data Supplier masih kosong, tambahkan minimal 1 supplier";
    }
    return `${supplierIncompleteCount.value} data supplier belum melengkapi kolom wajib (NIB, NPWP, atau rekening)`;
});
const dataMasterWarningCount = computed(
    () =>
        (isPetugasIncomplete.value ? 1 : 0) +
        (hasKpmWarning.value ? 1 : 0) +
        (hasBnbaWarning.value ? 1 : 0) +
        (hasSupplierWarning.value ? 1 : 0) +
        (hasPeriodeWarning.value ? 1 : 0) +
        (hasKasBankWarning.value ? 1 : 0) +
        (isProposalMissing.value ? 1 : 0),
);
const dataMasterWarningTooltip = computed(() =>
    [
        petugasWarningTooltip.value,
        kpmWarningTooltip.value,
        bnbaWarningTooltip.value,
        supplierWarningTooltip.value,
        periodeWarningTooltip.value,
        rekeningBankWarningTooltip.value,
        proposalWarningTooltip.value,
    ]
        .filter(Boolean)
        .join(" • "),
);
const laporanHarianIncompleteCount = computed(() =>
    Number(sidebarPage.props?.laporanHarianWarning?.incomplete_count || 0),
);
const laporanHarianWarningTooltip = computed(() => {
    const info = sidebarPage.props?.laporanHarianWarning;
    if (!info || !info.incomplete_count) return "";
    const pLabel = info.periode_nomor ? `Periode ${info.periode_nomor}` : "periode aktif";
    return `${info.incomplete_count} tanggal pada ${pLabel} belum melengkapi dokumentasi foto (${info.empty_count || 0} belum isi, ${info.partial_count || 0} belum lengkap)`;
});
const persuratanWarning = computed(() => sidebarPage.props?.persuratanWarning || null);
const persuratanOpenCount = computed(() => Number(persuratanWarning.value?.open_count || 0));
const persuratanOverdueCount = computed(() => Number(persuratanWarning.value?.overdue_count || 0));
const persuratanWarningTooltip = computed(() => {
    if (!persuratanOpenCount.value) return "";
    return `${persuratanOpenCount.value} surat/disposisi menunggu tindak lanjut (${persuratanOverdueCount.value} melewati batas waktu)`;
});
const keuanganPendingCount = computed(() => Number(sidebarPage.props?.keuanganPendingCount || 0));
const giziManualIncompleteCount = computed(() =>
    Number(sidebarPage.props?.giziManualDokumenWarning?.incomplete_count || 0),
);
const giziManualWarningTooltip = computed(() => {
    if (!giziManualIncompleteCount.value) return "";
    return `${giziManualIncompleteCount.value} menu manual belum melengkapi 4 dokumen wajib (PO Bahan Pangan, Food Cost, Kandungan Gizi, Catatan Kerja)`;
});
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
    Building2,
    Scale,
    Calculator,
    PackageCheck,
    AlertTriangle,
    RefreshCw,
    Mail,
    Megaphone,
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

const isLaporanPetugasActive = computed(() => {
    try {
        return (
            route().current("petugas.rekap-kehadiran") ||
            route().current("petugas.kehadiran") ||
            route().current("petugas.rekap-bonus") ||
            route().current("petugas.pembayaran-gaji*")
        );
    } catch {
        return false;
    }
});

const isPetugasActive = computed(() => {
    try {
        return route().current("petugas.*") && !isLaporanPetugasActive.value;
    } catch {
        return false;
    }
});

const isKategoriKpmActive = computed(() => {
    try {
        return (
            route().current("penerima-manfaat.kategori-kpm.*") ||
            route().current("pengaturan.kategori-kpm.*")
        );
    } catch {
        return false;
    }
});

const isLaporanPmActive = computed(() => {
    try {
        return (
            route().current("penerima-manfaat.rekap-distribusi") ||
            route().current("penerima-manfaat.pembayaran-insentif*")
        );
    } catch {
        return false;
    }
});

const isDaftarBnbaActive = computed(() => {
    try {
        return route().current("penerima-manfaat.bnba.*");
    } catch {
        return false;
    }
});

const isDaftarKpmActive = computed(() => {
    try {
        return (
            route().current("penerima-manfaat.*") &&
            !isKategoriKpmActive.value &&
            !isLaporanPmActive.value &&
            !isDaftarBnbaActive.value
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

const isKeuanganActive = computed(() => {
    try {
        return route().current("keuangan.*");
    } catch {
        return false;
    }
});

const isBukuBantuActive = computed(() => {
    try {
        const tab = String(page.props.activeTab || "");
        return (
            route().current("keuangan.buku-bantu.*") ||
            (route().current("keuangan.*") && tab.startsWith("buku-bantu-"))
        );
    } catch {
        return false;
    }
});

const isSpjActive = computed(() => {
    try {
        const tab = page.props.activeTab;
        return (
            route().current("keuangan.transaksi") ||
    route().current("keuangan.pencatatan-transaksi") ||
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

const isSupplierActive = computed(() => {
    try {
        return route().current("supplier.*");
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

const isDataMasterActive = computed(
    () =>
        isPetugasActive.value ||
        isKategoriKpmActive.value ||
        isDaftarKpmActive.value ||
        isDaftarBnbaActive.value ||
        isSupplierActive.value ||
        isPeriodeActive.value ||
        isKasBankActive.value ||
        isProposalActive.value,
);

const isPaketLanggananActive = computed(() => {
    try {
        return route().current("admin.pengaturan.paket-langganan.*");
    } catch {
        return false;
    }
});

const isHakAksesActive = computed(() => {
    try {
        return route().current("admin.pengaturan.hak-akses.*");
    } catch {
        return false;
    }
});

const isLayananActive = computed(() => {
    try {
        return (
            route().current("admin.pengaturan.layanan.*") ||
            route().current("pengaturan.layanan.*")
        );
    } catch {
        return false;
    }
});

const isPlatformBackupActive = computed(() => {
    try {
        return (
            route().current("admin.pengaturan.cadangkan-pulihkan.*") ||
            route().current("pengaturan.cadangkan-pulihkan.*")
        );
    } catch {
        return false;
    }
});

const isProposalActive = computed(() => {
    try {
        return route().current("proposal.*");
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

const isLaporanGiziActive = computed(() => {
    try {
        return route().current("laporan-gizi.*");
    } catch {
        return false;
    }
});

const isLaporanKeuanganActive = computed(() => {
    try {
        return route().current("laporan-keuangan.*") || route().current("laporan-penggunaan-dana.*");
    } catch {
        return false;
    }
});

function getInitialMenu() {
    if (isDataMasterActive.value) return "data-master";
    if (isGiziActive.value) return "gizi";
    if (isKeuanganActive.value) return "keuangan";
    if (isLaporanSppgActive.value) return "laporan-umum";
    if (isLaporanPetugasActive.value) return "laporan-petugas";
    if (isLaporanPmActive.value) return "laporan-pm";
    if (isLaporanGiziActive.value) return "laporan-gizi";
    if (isLaporanKeuanganActive.value) return "laporan-keuangan";
    return null;
}

function getInitialKeuanganSubMenu() {
    if (isBukuBantuActive.value) return "buku-bantu";
    if (isSpjActive.value) return "spj";
    if (isLaporanActive.value) return "laporan";
    return null;
}

// Single source of truth: hanya 1 menu accordion yang terbuka dalam satu waktu
const activeExpandedMenu = ref(getInitialMenu());
const activeKeuanganSubMenu = ref(getInitialKeuanganSubMenu());

const isDataMasterExpanded = computed(
    () => activeExpandedMenu.value === "data-master",
);
const isPenerimaManfaatActive = computed(
    () =>
        isKategoriKpmActive.value ||
        isDaftarKpmActive.value ||
        isDaftarBnbaActive.value,
);
const isPenerimaManfaatManuallyOpen = ref(null);
const isPenerimaManfaatExpanded = computed(() =>
    isPenerimaManfaatManuallyOpen.value !== null
        ? isPenerimaManfaatManuallyOpen.value
        : isPenerimaManfaatActive.value,
);
const canPenerimaManfaatMenu = computed(
    () =>
        canModule("data_master", "menu_kategori_kpm") ||
        canModule("data_master", "menu_daftar_kpm") ||
        canModule("data_master", "menu_daftar_bnba"),
);
const penerimaManfaatWarningCount = computed(
    () => (hasKpmWarning.value ? 1 : 0) + (hasBnbaWarning.value ? 1 : 0),
);
const penerimaManfaatWarningTooltip = computed(() =>
    [kpmWarningTooltip.value, bnbaWarningTooltip.value]
        .filter(Boolean)
        .join(" • "),
);
const isGiziExpanded = computed(() => activeExpandedMenu.value === "gizi");
const isKeuanganExpanded = computed(
    () => activeExpandedMenu.value === "keuangan",
);
const isLaporanSppgExpanded = computed(
    () => activeExpandedMenu.value === "laporan-umum",
);
const isLaporanPetugasExpanded = computed(
    () => activeExpandedMenu.value === "laporan-petugas",
);
const isLaporanPmExpanded = computed(
    () => activeExpandedMenu.value === "laporan-pm",
);
const isLaporanGiziExpanded = computed(
    () => activeExpandedMenu.value === "laporan-gizi",
);
const isLaporanKeuanganExpanded = computed(
    () => activeExpandedMenu.value === "laporan-keuangan",
);

const isSpjExpanded = computed(() => activeKeuanganSubMenu.value === "spj");
const isBukuBantuExpanded = computed(
    () => activeKeuanganSubMenu.value === "buku-bantu",
);
const isLaporanExpanded = computed(
    () => activeKeuanganSubMenu.value === "laporan",
);

watch(
    () => page.url,
    () => {
        if (isDataMasterActive.value) {
            activeExpandedMenu.value = "data-master";
        } else if (isGiziActive.value) {
            activeExpandedMenu.value = "gizi";
        } else if (isKeuanganActive.value) {
            activeExpandedMenu.value = "keuangan";
        } else if (isProposalActive.value) {
            activeExpandedMenu.value = "proposal";
        } else if (isLaporanSppgActive.value) {
            activeExpandedMenu.value = "laporan-umum";
        } else if (isLaporanPetugasActive.value) {
            activeExpandedMenu.value = "laporan-petugas";
        } else if (isLaporanPmActive.value) {
            activeExpandedMenu.value = "laporan-pm";
        } else if (isLaporanGiziActive.value) {
            activeExpandedMenu.value = "laporan-gizi";
        } else if (isLaporanKeuanganActive.value) {
            activeExpandedMenu.value = "laporan-keuangan";
        } else {
            activeExpandedMenu.value = null;
        }

        if (isBukuBantuActive.value) {
            activeKeuanganSubMenu.value = "buku-bantu";
        } else if (isSpjActive.value) {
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

function toggleDataMasterMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "data-master" ? null : "data-master";
}

function toggleSpjMenu() {
    activeKeuanganSubMenu.value =
        activeKeuanganSubMenu.value === "spj" ? null : "spj";
}

function toggleBukuBantuMenu() {
    activeKeuanganSubMenu.value =
        activeKeuanganSubMenu.value === "buku-bantu" ? null : "buku-bantu";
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
        activeExpandedMenu.value === "laporan-umum" ? null : "laporan-umum";
}

function toggleLaporanPetugasMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "laporan-petugas" ? null : "laporan-petugas";
}

function toggleLaporanPmMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "laporan-pm" ? null : "laporan-pm";
}

function toggleLaporanGiziMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "laporan-gizi" ? null : "laporan-gizi";
}

function toggleLaporanKeuanganMenu() {
    if (props.isCollapsed) {
        emit("update:isCollapsed", false);
    }
    activeExpandedMenu.value =
        activeExpandedMenu.value === "laporan-keuangan" ? null : "laporan-keuangan";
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

const permissions = computed(() => page.props.auth?.permissions || {});

function canModule(moduleKey, actionKey = null) {
    if (isSuperAdmin.value) return true;
    const mod = permissions.value?.[moduleKey];
    if (!mod || !mod.access) return false;
    if (!actionKey) return true;
    return Boolean(mod.actions?.[actionKey]);
}

const isPenggunaAdminActive = computed(() => {
    try {
        return route().current("admin.pengguna.*");
    } catch {
        return false;
    }
});

const isSppgAdminActive = computed(() => {
    try {
        return route().current("admin.sppg.*");
    } catch {
        return false;
    }
});

const isBeritaAdminActive = computed(() => {
    try {
        return route().current("admin.berita-informasi.*");
    } catch {
        return false;
    }
});

function closeMobile() {
    emit("update:isMobileOpen", false);
}
</script>

<template>
    <!-- Sidebar Navigasi Utama (Expand / Collapse) -->
    <aside
        :class="[
            'fixed inset-y-0 left-0 z-[9999] h-screen h-[100dvh] max-h-[100dvh] bg-white border-r border-slate-200/90 flex flex-col justify-between transition-all duration-300 ease-in-out select-none print:hidden',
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
                    v-if="canModule('dashboard')"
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
                        :src="webLogoSrc"
                        alt="Logo BGN"
                        width="36"
                        height="36"
                        class="h-9 w-9 object-contain shrink-0"
                        onerror="this.src = '/images/logo/BGN_LOGO_MAIN.png'"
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
                    class="h-10 w-10 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 lg:hidden cursor-pointer shrink-0 flex items-center justify-center"
                    aria-label="Tutup Menu"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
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
                        'px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-2 transition-opacity',
                        isCollapsed ? 'block lg:hidden' : 'block',
                    ]"
                >
                    Utama
                </p>

                <!-- 1. Dashboard -->
                <Link
                    v-if="canModule('dashboard')"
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
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Dashboard</span
                    >
                    <div
                        v-if="route().current('dashboard')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 2. Menu Data Master (Accordion: Petugas, Penerima Manfaat, Supplier, Periode) -->
                <div v-if="!isSuperAdmin && canModule('data_master')" class="space-y-0.5">
                    <button
                        type="button"
                        @click="toggleDataMasterMenu"
                        :title="dataMasterWarningTooltip || (isCollapsed ? 'Data Master' : '')"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isDataMasterActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <div class="relative shrink-0">
                            <Database class="h-4 w-4 shrink-0" />
                            <span
                                v-if="dataMasterWarningCount > 0"
                                :class="[
                                    'absolute -top-1 -right-1 h-2 w-2 rounded-full bg-rose-600 ring-2 ring-white',
                                    isCollapsed ? 'hidden lg:inline-block' : 'hidden',
                                ]"
                            ></span>
                        </div>
                        <span
                            :class="[
                                'flex-1 whitespace-normal leading-snug break-words',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Data Master</span
                        >
                        <span
                            v-if="dataMasterWarningCount > 0 && !isDataMasterExpanded"
                            :title="dataMasterWarningTooltip"
                            :class="[
                                'inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0',
                                isCollapsed ? 'inline-flex lg:hidden' : 'inline-flex',
                            ]"
                        >
                            <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                            <span>{{ dataMasterWarningCount }}</span>
                        </span>
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-600',
                                isCollapsed ? 'hidden' : 'block',
                                isDataMasterExpanded ? 'rotate-180 text-primary' : '',
                            ]"
                        />
                    </button>

                    <!-- Sub-menu Data Master: Petugas, Kategori KPM, Daftar KPM, Supplier, Periode, Kas & Bank -->
                    <div
                        v-if="!isCollapsed && isDataMasterExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <!-- 1. Petugas -->
                        <Link
                            v-if="canModule('data_master', 'menu_petugas')"
                            :href="route('petugas.index')"
                            :title="petugasWarningTooltip || 'Petugas'"
                            :class="[
                                'flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                isPetugasActive
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <UserCheck class="h-3.5 w-3.5 shrink-0" />
                                <span class="whitespace-normal leading-snug break-words">Petugas</span>
                            </div>
                            <span
                                v-if="isPetugasIncomplete"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                                :title="petugasWarningTooltip"
                            >
                                <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                <span>Wajib</span>
                            </span>
                        </Link>

                        <!-- 2. Sub-menu Penerima Manfaat (Kategori KPM, Daftar KPM, Daftar BNBA) -->
                        <div v-if="canPenerimaManfaatMenu" class="space-y-1">
                            <button
                                type="button"
                                @click="isPenerimaManfaatManuallyOpen = !isPenerimaManfaatExpanded"
                                :title="penerimaManfaatWarningTooltip || 'Penerima Manfaat'"
                                :class="[
                                    'w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                    isPenerimaManfaatActive
                                        ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                ]"
                            >
                                <div class="flex items-center gap-2 min-w-0">
                                    <Users class="h-3.5 w-3.5 shrink-0" />
                                    <span class="whitespace-normal leading-snug break-words text-left">Penerima Manfaat</span>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span
                                        v-if="penerimaManfaatWarningCount > 0 && !isPenerimaManfaatExpanded"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200"
                                        :title="penerimaManfaatWarningTooltip"
                                    >
                                        <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                        <span>{{ penerimaManfaatWarningCount }}</span>
                                    </span>
                                    <ChevronDown
                                        :class="[
                                            'h-3 w-3 transition-transform duration-200 text-slate-500',
                                            isPenerimaManfaatExpanded ? 'rotate-180 text-primary' : '',
                                        ]"
                                    />
                                </div>
                            </button>

                            <div
                                v-if="isPenerimaManfaatExpanded"
                                class="pl-2.5 pr-0.5 py-0.5 space-y-1 border-l-2 border-slate-100 ml-3"
                            >
                                <!-- 2a. Kategori KPM -->
                                <Link
                                    v-if="canModule('data_master', 'menu_kategori_kpm')"
                                    :href="route().has('penerima-manfaat.kategori-kpm.index') ? route('penerima-manfaat.kategori-kpm.index') : route('pengaturan.kategori-kpm.index')"
                                    :class="[
                                        'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                        isKategoriKpmActive
                                            ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <Tag class="h-3.5 w-3.5 shrink-0" />
                                    <span class="whitespace-normal leading-snug break-words">Kategori KPM</span>
                                </Link>

                                <!-- 2b. Daftar KPM -->
                                <Link
                                    v-if="canModule('data_master', 'menu_daftar_kpm')"
                                    :href="route('penerima-manfaat.daftar-kpm')"
                                    :title="kpmWarningTooltip || 'Daftar KPM'"
                                    :class="[
                                        'flex flex-wrap items-center justify-between gap-x-1.5 gap-y-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                        isDaftarKpmActive
                                            ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <div class="flex items-center gap-2 shrink-0">
                                        <Users class="h-3.5 w-3.5 shrink-0" />
                                        <span class="whitespace-nowrap">Daftar KPM</span>
                                    </div>
                                    <span
                                        v-if="isKpmEmpty"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                                        :title="kpmWarningTooltip"
                                    >
                                        <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                        <span>Kosong</span>
                                    </span>
                                    <div
                                        v-else-if="kpmMissingSpkCount > 0 || kpmBnbaDiffCount > 0"
                                        class="flex items-center gap-1 shrink-0"
                                    >
                                        <span
                                            v-if="kpmMissingSpkCount > 0"
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                                            :title="`${kpmMissingSpkCount} KPM belum mengunggah file PDF SPK`"
                                        >
                                            <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                            <span>SPK</span>
                                        </span>
                                        <span
                                            v-if="kpmBnbaDiffCount > 0"
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200 shrink-0"
                                            :title="`${kpmBnbaDiffCount} KPM rinciannya berselisih dengan data BNBA`"
                                        >
                                            <RefreshCw class="w-2.5 h-2.5 text-amber-600 shrink-0" />
                                            <span>{{ kpmBnbaDiffCount }}</span>
                                        </span>
                                    </div>
                                </Link>

                                <!-- 2c. Daftar BNBA -->
                                <Link
                                    v-if="canModule('data_master', 'menu_daftar_bnba')"
                                    :href="route('penerima-manfaat.bnba.index')"
                                    :title="bnbaWarningTooltip || 'Daftar BNBA'"
                                    :class="[
                                        'flex flex-wrap items-center justify-between gap-x-1.5 gap-y-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                        isDaftarBnbaActive
                                            ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <div class="flex items-center gap-2 shrink-0">
                                        <FileSpreadsheet class="h-3.5 w-3.5 shrink-0" />
                                        <span class="whitespace-nowrap">Daftar BNBA</span>
                                    </div>
                                    <span
                                        v-if="bnbaWarningCount > 0"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200 shrink-0"
                                        :title="bnbaWarningTooltip"
                                    >
                                        <AlertTriangle class="w-2.5 h-2.5 text-amber-600 shrink-0" />
                                        <span>{{ bnbaWarningCount }}</span>
                                    </span>
                                </Link>
                            </div>
                        </div>

                        <!-- 4. Supplier -->
                        <Link
                            v-if="canModule('data_master', 'menu_supplier')"
                            :href="route('supplier.index')"
                            :title="supplierWarningTooltip || 'Supplier'"
                            :class="[
                                'flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                isSupplierActive
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <Store class="h-3.5 w-3.5 shrink-0" />
                                <span class="whitespace-normal leading-snug break-words">Supplier</span>
                            </div>
                            <span
                                v-if="isSupplierEmpty"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                                :title="supplierWarningTooltip"
                            >
                                <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                <span>Kosong</span>
                            </span>
                            <span
                                v-else-if="supplierIncompleteCount > 0"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200 shrink-0"
                                :title="supplierWarningTooltip"
                            >
                                <AlertTriangle class="w-2.5 h-2.5 text-amber-600 shrink-0" />
                                <span>{{ supplierIncompleteCount }}</span>
                            </span>
                        </Link>

                        <!-- 5. Periode -->
                        <Link
                            v-if="canModule('data_master', 'menu_periode')"
                            :href="route('periode.index')"
                            :title="periodeWarningTooltip || 'Periode'"
                            :class="[
                                'flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                isPeriodeActive
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <CalendarRange class="h-3.5 w-3.5 shrink-0" />
                                <span class="whitespace-normal leading-snug break-words">Periode</span>
                            </div>
                            <span
                                v-if="isPeriodeEmpty"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                                :title="periodeWarningTooltip"
                            >
                                <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                <span>Kosong</span>
                            </span>
                            <span
                                v-else-if="hasPeriodeAlert"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold border shrink-0"
                                :class="
                                    periodeAlert?.is_expired
                                        ? 'bg-rose-100 text-rose-700 border-rose-200'
                                        : 'bg-amber-100 text-amber-800 border-amber-200'
                                "
                                :title="periodeWarningTooltip"
                            >
                                <AlertTriangle
                                    class="w-2.5 h-2.5 shrink-0"
                                    :class="periodeAlert?.is_expired ? 'text-rose-600' : 'text-amber-600'"
                                />
                                <span>{{ periodeAlertBadgeText }}</span>
                            </span>
                        </Link>

                        <!-- 6. Kas & Bank -->
                        <Link
                            v-if="canModule('data_master', 'menu_kas_bank')"
                            :href="route('kas-bank.index')"
                            :title="rekeningBankWarningTooltip || 'Kas & Bank'"
                            :class="[
                                'flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                isKasBankActive
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <Landmark class="h-3.5 w-3.5 shrink-0" />
                                <span class="whitespace-normal leading-snug break-words">Kas &amp; Bank</span>
                            </div>
                            <span
                                v-if="hasKasBankWarning"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                                :title="rekeningBankWarningTooltip"
                            >
                                <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                <span>Wajib</span>
                            </span>
                        </Link>

                        <!-- 7. Proposal -->
                        <Link
                            v-if="canModule('data_master', 'menu_proposal')"
                            :href="route('proposal.index')"
                            :title="proposalWarningTooltip || 'Proposal'"
                            :class="[
                                'flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                isProposalActive
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <BookOpen class="h-3.5 w-3.5 shrink-0" />
                                <span class="whitespace-normal leading-snug break-words">Proposal</span>
                            </div>
                            <span
                                v-if="isProposalMissing"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                                :title="proposalWarningTooltip"
                            >
                                <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                <span>Wajib</span>
                            </span>
                        </Link>
                    </div>
                </div>

                <!-- SECTION: OPERASIONAL -->
                <div
                    v-if="!isSuperAdmin && (canModule('penerimaan') || canModule('gizi') || canModule('keuangan') || canModule('label') || canModule('keamanan'))"
                    :class="isCollapsed ? 'pt-4 lg:py-1' : 'pt-4'"
                >
                    <div
                        v-if="isCollapsed"
                        class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                    ></div>
                    <p
                        :class="[
                            'px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-2 transition-opacity',
                            isCollapsed ? 'block lg:hidden' : 'block',
                        ]"
                    >
                        Operasional
                    </p>
                </div>

                <!-- 4b. Menu Penerimaan (Bahan Baku & Operasional) -->
                <Link
                    v-if="!isSuperAdmin && canModule('penerimaan')"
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
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Penerimaan</span
                    >
                    <div
                        v-if="isPenerimaanActive"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 5. Menu Gizi (Accordion with Submenu) -->
                <div v-if="!isSuperAdmin && canModule('gizi')" class="space-y-0.5">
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
                        <div class="relative shrink-0">
                            <UtensilsCrossed class="h-4 w-4 shrink-0" />
                            <span
                                v-if="giziManualIncompleteCount > 0"
                                :class="[
                                    'absolute -top-1 -right-1 h-2 w-2 rounded-full bg-rose-600 ring-2 ring-white',
                                    isCollapsed ? 'hidden lg:inline-block' : 'hidden',
                                ]"
                            ></span>
                        </div>
                        <span
                            :class="[
                                'flex-1 whitespace-normal leading-snug break-words',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Gizi</span
                        >
                        <span
                            v-if="giziManualIncompleteCount > 0 && !isGiziExpanded"
                            :title="giziManualWarningTooltip"
                            :class="[
                                'inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0',
                                isCollapsed ? 'inline-flex lg:hidden' : 'inline-flex',
                            ]"
                        >
                            <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                            <span>{{ giziManualIncompleteCount }}</span>
                        </span>
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-600',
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
                            v-if="canModule('gizi', 'menu_database_pangan')"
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
                            <span class="whitespace-normal leading-snug break-words">Database Pangan</span>
                        </Link>

                        <!-- Sub-menu 2: Analisa PM -->
                        <Link
                            v-if="canModule('gizi', 'menu_analisa_pm')"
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
                            <span class="whitespace-normal leading-snug break-words">Analisa PM</span>
                        </Link>

                        <!-- Sub-menu 3: Rancang Menu (Collapsible Parent) -->
                        <div v-if="canModule('gizi', 'menu_rancang_otomatis') || canModule('gizi', 'menu_rancang_manual')" class="space-y-0.5">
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
                                    <span class="whitespace-normal leading-snug break-words">Rancang Menu</span>
                                </div>
                                <ChevronDown
                                    :class="[
                                        'h-3 w-3 shrink-0 transition-transform duration-200 text-slate-600',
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
                                    v-if="canModule('gizi', 'menu_rancang_otomatis')"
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
                                    <SlidersHorizontal class="h-3 w-3 shrink-0 text-blue-600" aria-hidden="true" />
                                    <span class="whitespace-normal leading-snug break-words">Otomatis</span>
                                </Link>

                                <!-- Anak 2: Rancang Menu Manual -->
                                <Link
                                    v-if="canModule('gizi', 'menu_rancang_manual')"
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
                                    <span class="whitespace-normal leading-snug break-words">Manual</span>
                                </Link>
                            </div>
                        </div>

                        <!-- Sub-menu 4: Daftar Menu -->
                        <Link
                            v-if="canModule('gizi', 'menu_daftar_menu')"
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
                            <span class="flex-1 whitespace-normal leading-snug break-words">Daftar Menu</span>
                            <span
                                v-if="giziManualIncompleteCount > 0"
                                :title="giziManualWarningTooltip"
                                class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0 tabular-nums"
                            >
                                {{ giziManualIncompleteCount }}
                            </span>
                        </Link>

                        <!-- Sub-menu 6: Kalender Menu -->
                        <Link
                            v-if="canModule('gizi', 'menu_kalender_menu')"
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
                            <span class="whitespace-normal leading-snug break-words">Kalender Menu</span>
                        </Link>

                        <!-- Sub-menu 6: Resep Makanan -->
                        <Link
                            v-if="canModule('gizi', 'menu_resep')"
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
                            <span class="whitespace-normal leading-snug break-words">Resep Makanan</span>
                        </Link>
                    </div>
                </div>

                <!-- 4. Menu Keuangan (Accordion with Submenu) -->
                <div v-if="!isSuperAdmin && canModule('keuangan')" class="space-y-0.5">
                    <!-- Parent Keuangan Button -->
                    <button
                        type="button"
                        @click="toggleKeuanganMenu"
                        :title="
                            keuanganPendingCount > 0
                                ? `Keuangan (${keuanganPendingCount} transaksi tertunda)`
                                : (isCollapsed ? 'Keuangan' : '')
                        "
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
                        <div class="relative shrink-0">
                            <Wallet class="h-4 w-4 shrink-0" />
                            <span
                                v-if="keuanganPendingCount > 0"
                                :class="[
                                    'absolute -top-1 -right-1 h-2 w-2 rounded-full bg-amber-500 ring-2 ring-white',
                                    isCollapsed ? 'hidden lg:inline-block' : 'hidden',
                                ]"
                            ></span>
                        </div>
                        <span
                            :class="[
                                'flex-1 whitespace-normal leading-snug break-words',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Keuangan</span
                        >
                        <span
                            v-if="keuanganPendingCount > 0"
                            :title="`${keuanganPendingCount} transaksi tertunda`"
                            :class="[
                                'inline-flex items-center justify-center min-w-[18px] h-[18px] px-1.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 shrink-0 tabular-nums',
                                isCollapsed ? 'inline-flex lg:hidden' : 'inline-flex',
                            ]"
                        >
                            {{ keuanganPendingCount }}
                        </span>
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-600',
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
                        <!-- 1. Penyesuaian Kas -->
                        <Link
                            v-if="canModule('keuangan', 'menu_penyesuaian')"
                            :href="route('keuangan.penyesuaian-kas')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('keuangan.penyesuaian-kas') ||
                                route().current('keuangan.penyesuaian') ||
                                (route().current('keuangan.*') &&
                                    (page.props.activeTab === 'penyesuaian-kas' ||
                                        page.props.activeTab === 'penyesuaian'))
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <SlidersHorizontal class="h-3.5 w-3.5 shrink-0" />
                            <span class="whitespace-normal leading-snug break-words">Penyesuaian Kas</span>
                        </Link>

                        <!-- 3. Pencatatan Transaksi -->
                        <Link
                            v-if="canModule('keuangan', 'menu_transaksi')"
                            :href="route('keuangan.pencatatan-transaksi')"
                            :title="
                                keuanganPendingCount > 0
                                    ? `${keuanganPendingCount} transaksi tertunda`
                                    : 'Pencatatan Transaksi'
                            "
                            :class="[
                                'flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('keuangan.pencatatan-transaksi') ||
                                route().current('keuangan.transaksi') ||
                                (route().current('keuangan.*') &&
                                    (page.props.activeTab === 'pencatatan-transaksi' ||
                                        page.props.activeTab === 'transaksi' ||
                                        !page.props.activeTab))
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <CreditCard class="h-3.5 w-3.5 shrink-0" />
                                <span class="whitespace-normal leading-snug break-words">Pencatatan Transaksi</span>
                            </div>
                            <span
                                v-if="keuanganPendingCount > 0"
                                class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 shrink-0 tabular-nums"
                            >
                                {{ keuanganPendingCount }}
                            </span>
                        </Link>

                        <!-- 4. Buku Bantu Transaksi (Nested Accordion) -->
                        <div v-if="canModule('keuangan', 'menu_transaksi')" class="space-y-0.5">
                            <button
                                type="button"
                                @click="toggleBukuBantuMenu"
                                :class="[
                                    'w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer text-left',
                                    isBukuBantuActive
                                        ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                ]"
                            >
                                <div class="flex items-start gap-2 min-w-0">
                                    <BookOpen class="h-3.5 w-3.5 shrink-0 mt-0.5" />
                                    <span class="whitespace-normal leading-snug">Buku Bantu Transaksi</span>
                                </div>
                                <ChevronDown
                                    :class="[
                                        'h-3 w-3 shrink-0 transition-transform duration-200 text-slate-500',
                                        isBukuBantuExpanded ? 'rotate-180 text-primary' : '',
                                    ]"
                                />
                            </button>

                            <div
                                v-if="isBukuBantuExpanded"
                                class="pl-2.5 pr-0.5 py-1 space-y-0.5 border-l-2 border-slate-100 ml-3.5 my-0.5 animate-in fade-in slide-in-from-top-1 duration-150"
                            >
                                <Link
                                    v-for="bb in [
                                        { route: 'keuangan.buku-bantu.bahan-baku', tab: 'buku-bantu-bahan-baku', label: 'Bahan Baku' },
                                        { route: 'keuangan.buku-bantu.operasional', tab: 'buku-bantu-operasional', label: 'Operasional' },
                                        { route: 'keuangan.buku-bantu.gaji-pengawas-gizi', tab: 'buku-bantu-gaji-pengawas-gizi', label: 'Gaji Pengawas Gizi' },
                                        { route: 'keuangan.buku-bantu.gaji-pengawas-keuangan', tab: 'buku-bantu-gaji-pengawas-keuangan', label: 'Gaji Pengawas Keuangan' },
                                        { route: 'keuangan.buku-bantu.insentif-fasilitas', tab: 'buku-bantu-insentif-fasilitas', label: 'Insentif Fasilitas' },
                                        { route: 'keuangan.buku-bantu.dana-bantuan-pemerintah', tab: 'buku-bantu-dana-bantuan-pemerintah', label: 'Dana Bantuan Pemerintah' },
                                        { route: 'keuangan.buku-bantu.petty-cash', tab: 'buku-bantu-petty-cash', label: 'Petty Cash' },
                                        { route: 'keuangan.buku-bantu.neraca-besar', tab: 'buku-bantu-neraca-besar', label: 'Neraca Besar' },
                                    ]"
                                    :key="bb.route"
                                    :href="route(bb.route)"
                                    :class="[
                                        'flex items-start gap-2 px-2.5 py-1.5 rounded-lg text-[11.5px] font-semibold transition-colors cursor-pointer',
                                        route().current(bb.route) ||
                                        (route().current('keuangan.*') && page.props.activeTab === bb.tab)
                                            ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                    ]"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full shrink-0 mt-1.5" :class="route().current(bb.route) || (route().current('keuangan.*') && page.props.activeTab === bb.tab) ? 'bg-primary' : 'bg-slate-300'"></span>
                                    <span class="whitespace-normal leading-snug">{{ bb.label }}</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 7. Menu Label Kemasan (Direct Menu Item) -->
                <Link
                    v-if="!isSuperAdmin && canModule('label')"
                    :href="route('label.index')"
                    :title="isCollapsed ? 'Label Kemasan' : ''"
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
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Label Kemasan</span
                    >
                    <div
                        v-if="route().current('label.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 8. Menu Keamanan (Laporan Mutasi Keamanan) -->
                <Link
                    v-if="!isSuperAdmin && canModule('keamanan')"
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
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Keamanan</span
                    >
                    <div
                        v-if="route().current('keamanan.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- SECTION: LAPORAN -->
                <div
                    v-if="!isSuperAdmin && (canModule('laporan') || canModule('laporan_petugas') || canModule('laporan_pm') || canModule('laporan_gizi') || canModule('laporan_penggunaan_dana') || canModule('residu'))"
                    :class="isCollapsed ? 'pt-4 lg:py-1' : 'pt-4'"
                >
                    <div
                        v-if="isCollapsed"
                        class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                    ></div>
                    <p
                        :class="[
                            'px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-2 transition-opacity',
                            isCollapsed ? 'block lg:hidden' : 'block',
                        ]"
                    >
                        Laporan
                    </p>
                </div>

                <!-- 1. Laporan Umum (Accordion: Harian, Mingguan) -->
                <div v-if="!isSuperAdmin && canModule('laporan')" class="space-y-0.5">
                    <button
                        type="button"
                        @click="toggleLaporanSppgMenu"
                        :title="laporanHarianWarningTooltip || (isCollapsed ? 'Laporan Umum' : '')"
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
                        <div class="relative shrink-0">
                            <FileText class="h-4 w-4 shrink-0" />
                            <span
                                v-if="laporanHarianIncompleteCount > 0"
                                :class="[
                                    'absolute -top-1 -right-1 h-2 w-2 rounded-full bg-rose-600 ring-2 ring-white',
                                    isCollapsed ? 'hidden lg:inline-block' : 'hidden',
                                ]"
                            ></span>
                        </div>
                        <span
                            :class="[
                                'flex-1 whitespace-normal leading-snug break-words',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Laporan Umum</span
                        >
                        <span
                            v-if="laporanHarianIncompleteCount > 0 && !isLaporanSppgExpanded"
                            :title="laporanHarianWarningTooltip"
                            :class="[
                                'inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0',
                                isCollapsed ? 'inline-flex lg:hidden' : 'inline-flex',
                            ]"
                        >
                            <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                            <span>{{ laporanHarianIncompleteCount }}</span>
                        </span>
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-600',
                                isCollapsed ? 'hidden' : 'block',
                                isLaporanSppgExpanded
                                    ? 'rotate-180 text-primary'
                                    : '',
                            ]"
                        />
                    </button>

                    <div
                        v-if="!isCollapsed && isLaporanSppgExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <Link
                            v-if="canModule('laporan', 'menu_harian')"
                            :href="route('laporan.laporan-harian')"
                            :title="laporanHarianWarningTooltip || 'Harian'"
                            :class="[
                                'flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan.laporan-harian') ||
                                route().current('laporan.harian') ||
                                route().current('laporan.harian-lintas-sektor') ||
                                route().current('laporan.index')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <ClipboardList class="h-3.5 w-3.5 shrink-0" />
                                <span class="whitespace-normal leading-snug break-words">Harian</span>
                            </div>
                            <span
                                v-if="laporanHarianIncompleteCount > 0"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0"
                                :title="laporanHarianWarningTooltip"
                            >
                                <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                                <span>{{ laporanHarianIncompleteCount }}</span>
                            </span>
                        </Link>

                        <Link
                            v-if="canModule('laporan', 'menu_mingguan')"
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
                            <span class="whitespace-normal leading-snug break-words">Mingguan</span>
                        </Link>
                    </div>
                </div>

                <!-- 2. Laporan Petugas (Accordion: Rekap Kehadiran, Rekap Bonus, Pembayaran Gaji) -->
                <div v-if="!isSuperAdmin && canModule('laporan_petugas')" class="space-y-0.5">
                    <button
                        type="button"
                        @click="toggleLaporanPetugasMenu"
                        :title="isCollapsed ? 'Laporan Petugas' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isLaporanPetugasActive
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
                                'flex-1 whitespace-normal leading-snug break-words',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Laporan Petugas</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-600',
                                isCollapsed ? 'hidden' : 'block',
                                isLaporanPetugasExpanded ? 'rotate-180 text-primary' : '',
                            ]"
                        />
                    </button>

                    <div
                        v-if="!isCollapsed && isLaporanPetugasExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <Link
                            v-if="canModule('laporan_petugas', 'menu_rekap_kehadiran')"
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
                            <span class="whitespace-normal leading-snug break-words">Rekap Kehadiran</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_petugas', 'menu_rekap_bonus')"
                            :href="route('petugas.rekap-bonus')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petugas.rekap-bonus')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Coins class="h-3.5 w-3.5 shrink-0" />
                            <span class="whitespace-normal leading-snug break-words">Rekap Bonus</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_petugas', 'menu_pembayaran_gaji')"
                            :href="route('petugas.pembayaran-gaji')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('petugas.pembayaran-gaji*')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <CreditCard class="h-3.5 w-3.5 shrink-0" />
                            <span class="whitespace-normal leading-snug break-words">Pembayaran Gaji</span>
                        </Link>
                    </div>
                </div>

                <!-- 3. Laporan Penyaluran (Accordion: Rekap Distribusi, Pembayaran Insentif PIC PM) -->
                <div v-if="!isSuperAdmin && canModule('laporan_pm')" class="space-y-0.5">
                    <button
                        type="button"
                        @click="toggleLaporanPmMenu"
                        :title="isCollapsed ? 'Laporan Penyaluran' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isLaporanPmActive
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
                                'flex-1 whitespace-normal leading-snug break-words',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Laporan Penyaluran</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-600',
                                isCollapsed ? 'hidden' : 'block',
                                isLaporanPmExpanded ? 'rotate-180 text-primary' : '',
                            ]"
                        />
                    </button>

                    <div
                        v-if="!isCollapsed && isLaporanPmExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <Link
                            v-if="canModule('laporan_pm', 'menu_rekap_distribusi')"
                            :href="route('penerima-manfaat.rekap-distribusi')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('penerima-manfaat.rekap-distribusi')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Truck class="h-3.5 w-3.5 shrink-0" />
                            <span class="whitespace-normal leading-snug break-words">Rekap Distribusi</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_pm', 'menu_pembayaran_insentif')"
                            :href="route('penerima-manfaat.pembayaran-insentif')"
                            :class="[
                                'flex items-start gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('penerima-manfaat.pembayaran-insentif*')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Coins class="h-3.5 w-3.5 shrink-0 mt-0.5" />
                            <span class="whitespace-normal leading-snug">Pembayaran Insentif PIC PM</span>
                        </Link>
                    </div>
                </div>

                <!-- 4. Laporan Gizi (Accordion) -->
                <div v-if="!isSuperAdmin && canModule('laporan_gizi')" class="space-y-0.5">
                    <button
                        type="button"
                        @click="toggleLaporanGiziMenu"
                        :title="isCollapsed ? 'Laporan Gizi' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isLaporanGiziActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <Utensils class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 whitespace-normal leading-snug break-words',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Laporan Gizi</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-600',
                                isCollapsed ? 'hidden' : 'block',
                                isLaporanGiziExpanded ? 'rotate-180 text-primary' : '',
                            ]"
                        />
                    </button>

                    <div
                        v-if="!isCollapsed && isLaporanGiziExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <Link
                            v-if="canModule('laporan_gizi', 'menu_pemeriksaan_bahan')"
                            :href="route('laporan-gizi.pemeriksaan-bahan-pangan')"
                            :class="[
                                'flex items-start gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan-gizi.pemeriksaan-bahan-pangan')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <ClipboardList class="h-3.5 w-3.5 shrink-0 mt-0.5" />
                            <span class="whitespace-normal leading-snug">Cheklist Pemeriksaan Bahan Pangan</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_gizi', 'menu_sample_makanan')"
                            :href="route('laporan-gizi.sample-makanan')"
                            :class="[
                                'flex items-start gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan-gizi.sample-makanan')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <ClipboardList class="h-3.5 w-3.5 shrink-0 mt-0.5" />
                            <span class="whitespace-normal leading-snug">Checklist Sample Makanan</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_gizi', 'menu_uji_organoleptik')"
                            :href="route('laporan-gizi.uji-organoleptik')"
                            :class="[
                                'flex items-start gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan-gizi.uji-organoleptik')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <ClipboardList class="h-3.5 w-3.5 shrink-0 mt-0.5" />
                            <span class="whitespace-normal leading-snug">Checklist Uji Organoleptik</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_gizi', 'menu_rekap_porsi')"
                            :href="route('laporan-gizi.rekapitulasi-porsi')"
                            :class="[
                                'flex items-start gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan-gizi.rekapitulasi-porsi')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Calculator class="h-3.5 w-3.5 shrink-0 mt-0.5" />
                            <span class="whitespace-normal leading-snug">Rekapitulasi Perhitungan Porsi SPPG</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_gizi', 'menu_bast_distribusi')"
                            :href="route('laporan-gizi.bast-distribusi')"
                            :class="[
                                'flex items-start gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan-gizi.bast-distribusi')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <FileText class="h-3.5 w-3.5 shrink-0 mt-0.5" />
                            <span class="whitespace-normal leading-snug">BAST Distribusi</span>
                        </Link>
                    </div>
                </div>

                <!-- 5. Laporan Keuangan (Accordion: Laporan Harian, Laporan 2 Mingguan, Laporan Bulanan) -->
                <div v-if="!isSuperAdmin && canModule('laporan_penggunaan_dana')" class="space-y-0.5">
                    <button
                        type="button"
                        @click="toggleLaporanKeuanganMenu"
                        :title="isCollapsed ? 'Laporan Keuangan' : ''"
                        :class="[
                            'w-full flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer text-left',
                            isLaporanKeuanganActive
                                ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            isCollapsed
                                ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                : 'px-3.5 py-2.5 gap-3',
                        ]"
                    >
                        <FileSpreadsheet class="h-4 w-4 shrink-0" />
                        <span
                            :class="[
                                'flex-1 whitespace-normal leading-snug break-words',
                                isCollapsed ? 'inline lg:hidden' : 'inline',
                            ]"
                            >Laporan Keuangan</span
                        >
                        <ChevronDown
                            :class="[
                                'h-3.5 w-3.5 shrink-0 transition-transform duration-200 text-slate-600',
                                isCollapsed ? 'hidden' : 'block',
                                isLaporanKeuanganExpanded ? 'rotate-180 text-primary' : '',
                            ]"
                        />
                    </button>

                    <div
                        v-if="!isCollapsed && isLaporanKeuanganExpanded"
                        class="pl-3 pr-1 py-1 space-y-1 border-l-2 border-slate-100 ml-5 my-1 animate-in fade-in slide-in-from-top-1 duration-150"
                    >
                        <Link
                            v-if="canModule('laporan_penggunaan_dana', 'menu_harian')"
                            :href="route('laporan-keuangan.harian')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan-keuangan.harian')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Calendar class="h-3.5 w-3.5 shrink-0" />
                            <span class="whitespace-normal leading-snug break-words">Laporan Harian</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_penggunaan_dana', 'menu_2_mingguan')"
                            :href="route('laporan-keuangan.2-mingguan')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan-keuangan.2-mingguan')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <CalendarRange class="h-3.5 w-3.5 shrink-0" />
                            <span class="whitespace-normal leading-snug break-words">Laporan 2 Mingguan</span>
                        </Link>

                        <Link
                            v-if="canModule('laporan_penggunaan_dana', 'menu_bulanan')"
                            :href="route('laporan-keuangan.bulanan')"
                            :class="[
                                'flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer',
                                route().current('laporan-keuangan.bulanan')
                                    ? 'bg-primary/10 text-primary font-bold shadow-2xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            ]"
                        >
                            <Calendar class="h-3.5 w-3.5 shrink-0" />
                            <span class="whitespace-normal leading-snug break-words">Laporan Bulanan</span>
                        </Link>
                    </div>
                </div>

                <!-- 6. Laporan Residu -->
                <Link
                    v-if="!isSuperAdmin && canModule('residu')"
                    :href="route('residu.index')"
                    :title="isCollapsed ? 'Laporan Residu' : ''"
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
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Laporan Residu</span
                    >
                    <div
                        v-if="route().current('residu.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- SECTION: ARSIP -->
                <div
                    v-if="!isSuperAdmin && (canModule('aset_digital') || canModule('persuratan'))"
                    :class="isCollapsed ? 'pt-4 lg:py-1' : 'pt-4'"
                >
                    <div
                        v-if="isCollapsed"
                        class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                    ></div>
                    <p
                        :class="[
                            'px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-2 transition-opacity',
                            isCollapsed ? 'block lg:hidden' : 'block',
                        ]"
                    >
                        Arsip
                    </p>
                </div>

                <!-- 1. Aset Digital -->
                <Link
                    v-if="!isSuperAdmin && canModule('aset_digital')"
                    :href="route('aset-digital.index')"
                    :title="missingRequiredLogoTooltip || (isCollapsed ? 'Aset Digital' : '')"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        isAsetDigitalActive
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <div class="relative shrink-0">
                        <Layers class="h-4 w-4 shrink-0" :class="isAsetDigitalActive ? 'text-primary' : ''" />
                        <span
                            v-if="missingRequiredLogoCount > 0"
                            :class="[
                                'absolute -top-1 -right-1 h-2 w-2 rounded-full bg-rose-600 ring-2 ring-white',
                                isCollapsed ? 'hidden lg:inline-block' : 'hidden',
                            ]"
                        ></span>
                    </div>
                    <span
                        :class="[
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Aset Digital</span
                    >
                    <span
                        v-if="missingRequiredLogoCount > 0"
                        :title="missingRequiredLogoTooltip"
                        :class="[
                            'inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0',
                            isCollapsed ? 'inline-flex lg:hidden' : 'inline-flex',
                        ]"
                    >
                        <AlertTriangle class="w-2.5 h-2.5 text-rose-600 shrink-0" />
                        <span>{{ missingRequiredLogoCount }}</span>
                    </span>
                    <div
                        v-else-if="isAsetDigitalActive"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 2. Surat -->
                <Link
                    v-if="!isSuperAdmin && canModule('persuratan')"
                    :href="route('persuratan.index')"
                    :title="
                        isCollapsed
                            ? persuratanWarningTooltip || 'Surat'
                            : persuratanWarningTooltip
                    "
                    :class="[
                        'relative flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        route().current('persuratan.*')
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <Mail class="h-4 w-4 shrink-0" />
                    <span
                        :class="[
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Surat</span
                    >
                    <span
                        v-if="persuratanOpenCount > 0"
                        :class="[
                            'inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full text-[10px] font-bold tabular-nums shrink-0',
                            persuratanOverdueCount > 0
                                ? 'bg-rose-500 text-white'
                                : 'bg-amber-500 text-white',
                            isCollapsed ? 'inline-flex lg:hidden' : 'inline-flex',
                        ]"
                        >{{ persuratanOpenCount > 99 ? '99+' : persuratanOpenCount }}</span
                    >
                    <span
                        v-if="persuratanOpenCount > 0"
                        :class="[
                            'hidden lg:block absolute top-1.5 right-1.5 h-2 w-2 rounded-full ring-2 ring-white',
                            persuratanOverdueCount > 0 ? 'bg-rose-500' : 'bg-amber-500',
                            isCollapsed ? 'lg:block' : 'lg:hidden',
                        ]"
                    ></span>
                    <div
                        v-else-if="route().current('persuratan.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- SECTION: LAINNYA -->
                <div
                    v-if="!isSuperAdmin && (canModule('petunjuk') || canModule('cadangkan_pulihkan'))"
                    :class="isCollapsed ? 'pt-4 lg:py-1' : 'pt-4'"
                >
                    <div
                        v-if="isCollapsed"
                        class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                    ></div>
                    <p
                        :class="[
                            'px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-2 transition-opacity',
                            isCollapsed ? 'block lg:hidden' : 'block',
                        ]"
                    >
                        Lainnya
                    </p>
                </div>

                <!-- 1. Petunjuk -->
                <Link
                    v-if="!isSuperAdmin && canModule('petunjuk')"
                    :href="route('petunjuk.index')"
                    :title="isCollapsed ? 'Petunjuk' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        isPetunjukActive
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <BookOpen class="h-4 w-4 shrink-0" :class="isPetunjukActive ? 'text-primary' : ''" />
                    <span
                        :class="[
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Petunjuk</span
                    >
                    <div
                        v-if="isPetunjukActive"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <!-- 2. Menu Cadangkan & Pulihkan (Unit Admin & Kepala SPPG) -->
                <Link
                    v-if="!isSuperAdmin && canModule('cadangkan_pulihkan')"
                    :href="route('cadangkan-pulihkan.index')"
                    :title="isCollapsed ? 'Cadangkan & Pulihkan' : ''"
                    :class="[
                        'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                        route().current('cadangkan-pulihkan.*') || route().current('admin.pengaturan.cadangkan-pulihkan.*') || route().current('pengaturan.cadangkan-pulihkan.*')
                            ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        isCollapsed
                            ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                            : 'px-3.5 py-2.5 gap-3',
                    ]"
                >
                    <DatabaseBackup class="h-4 w-4 shrink-0" />
                    <span
                        :class="[
                            'flex-1 whitespace-normal leading-snug break-words',
                            isCollapsed ? 'inline lg:hidden' : 'inline',
                        ]"
                        >Cadangkan &amp; Pulihkan</span
                    >
                    <div
                        v-if="route().current('cadangkan-pulihkan.*') || route().current('admin.pengaturan.cadangkan-pulihkan.*') || route().current('pengaturan.cadangkan-pulihkan.*')"
                        :class="[
                            'h-2 w-2 rounded-full bg-primary shrink-0',
                            isCollapsed
                                ? 'inline-block lg:hidden'
                                : 'inline-block',
                        ]"
                    ></div>
                </Link>

                <template v-if="isSuperAdmin">
                    <div :class="isCollapsed ? 'pt-4 lg:py-1' : 'pt-4'">
                        <div
                            v-if="isCollapsed"
                            class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                        ></div>
                        <p
                            :class="[
                                'px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-2 transition-opacity',
                                isCollapsed ? 'block lg:hidden' : 'block',
                            ]"
                        >
                            Kelola
                        </p>
                    </div>

                    <div :class="['space-y-1', isCollapsed ? 'lg:space-y-1.5' : '']">
                        <Link
                            :href="route('admin.sppg.index')"
                            :title="isCollapsed ? 'Kelola SPPG' : ''"
                            :aria-current="isSppgAdminActive ? 'page' : undefined"
                            :class="[
                                'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                                isSppgAdminActive
                                    ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                isCollapsed
                                    ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                    : 'px-3.5 py-2.5 gap-3',
                            ]"
                        >
                            <Building2 class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span
                                :class="[
                                    'flex-1 whitespace-normal leading-snug break-words',
                                    isCollapsed ? 'inline lg:hidden' : 'inline',
                                ]"
                            >
                                Kelola SPPG
                            </span>
                            <div
                                v-if="isSppgAdminActive"
                                :class="[
                                    'h-2 w-2 rounded-full bg-primary shrink-0',
                                    isCollapsed ? 'inline-block lg:hidden' : 'inline-block',
                                ]"
                            ></div>
                        </Link>

                        <Link
                            :href="route('admin.pengguna.index')"
                            :title="isCollapsed ? 'Kelola Pengguna' : ''"
                            :aria-current="isPenggunaAdminActive ? 'page' : undefined"
                            :class="[
                                'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                                isPenggunaAdminActive
                                    ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                isCollapsed
                                    ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                    : 'px-3.5 py-2.5 gap-3',
                            ]"
                        >
                            <Users class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span
                                :class="[
                                    'flex-1 whitespace-normal leading-snug break-words',
                                    isCollapsed ? 'inline lg:hidden' : 'inline',
                                ]"
                            >
                                Kelola Pengguna
                            </span>
                            <div
                                v-if="isPenggunaAdminActive"
                                :class="[
                                    'h-2 w-2 rounded-full bg-primary shrink-0',
                                    isCollapsed ? 'inline-block lg:hidden' : 'inline-block',
                                ]"
                            ></div>
                        </Link>

                        <Link
                            :href="route('admin.berita-informasi.index')"
                            :title="isCollapsed ? 'Berita & Informasi' : ''"
                            :aria-current="isBeritaAdminActive ? 'page' : undefined"
                            :class="[
                                'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                                isBeritaAdminActive
                                    ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                isCollapsed
                                    ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                    : 'px-3.5 py-2.5 gap-3',
                            ]"
                        >
                            <Megaphone class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span
                                :class="[
                                    'flex-1 whitespace-normal leading-snug break-words',
                                    isCollapsed ? 'inline lg:hidden' : 'inline',
                                ]"
                            >
                                Berita &amp; Informasi
                            </span>
                            <div
                                v-if="isBeritaAdminActive"
                                :class="[
                                    'h-2 w-2 rounded-full bg-primary shrink-0',
                                    isCollapsed ? 'inline-block lg:hidden' : 'inline-block',
                                ]"
                            ></div>
                        </Link>
                    </div>

                    <div :class="['pt-3 mt-3', isCollapsed ? 'pt-2 mt-2' : '']">
                        <div
                            v-if="isCollapsed"
                            class="hidden lg:block mx-auto w-8 border-t border-slate-200/90"
                        ></div>
                        <p
                            :class="[
                                'px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-2 transition-opacity',
                                isCollapsed ? 'block lg:hidden' : 'block',
                            ]"
                        >
                            Pengaturan
                        </p>
                    </div>

                    <div :class="['space-y-1', isCollapsed ? 'lg:space-y-1.5' : '']">
                        <Link
                            :href="route('admin.pengaturan.paket-langganan.index')"
                            :title="isCollapsed ? 'Paket Langganan' : ''"
                            :aria-current="isPaketLanggananActive ? 'page' : undefined"
                            :class="[
                                'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                                isPaketLanggananActive
                                    ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                isCollapsed
                                    ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                    : 'px-3.5 py-2.5 gap-3',
                            ]"
                        >
                            <CreditCard class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span
                                :class="[
                                    'flex-1 whitespace-normal leading-snug break-words',
                                    isCollapsed ? 'inline lg:hidden' : 'inline',
                                ]"
                            >
                                Paket Langganan
                            </span>
                            <div
                                v-if="isPaketLanggananActive"
                                :class="[
                                    'h-2 w-2 rounded-full bg-primary shrink-0',
                                    isCollapsed ? 'inline-block lg:hidden' : 'inline-block',
                                ]"
                            ></div>
                        </Link>

                        <Link
                            :href="route('admin.pengaturan.hak-akses.index')"
                            :title="isCollapsed ? 'Hak Akses' : ''"
                            :aria-current="isHakAksesActive ? 'page' : undefined"
                            :class="[
                                'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                                isHakAksesActive
                                    ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                isCollapsed
                                    ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                    : 'px-3.5 py-2.5 gap-3',
                            ]"
                        >
                            <ShieldCheck class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span
                                :class="[
                                    'flex-1 whitespace-normal leading-snug break-words',
                                    isCollapsed ? 'inline lg:hidden' : 'inline',
                                ]"
                            >
                                Hak Akses
                            </span>
                            <div
                                v-if="isHakAksesActive"
                                :class="[
                                    'h-2 w-2 rounded-full bg-primary shrink-0',
                                    isCollapsed ? 'inline-block lg:hidden' : 'inline-block',
                                ]"
                            ></div>
                        </Link>

                        <Link
                            :href="route('admin.pengaturan.layanan.index')"
                            :title="isCollapsed ? 'Layanan' : ''"
                            :aria-current="isLayananActive ? 'page' : undefined"
                            :class="[
                                'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                                isLayananActive
                                    ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                isCollapsed
                                    ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                    : 'px-3.5 py-2.5 gap-3',
                            ]"
                        >
                            <Server class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span
                                :class="[
                                    'flex-1 whitespace-normal leading-snug break-words',
                                    isCollapsed ? 'inline lg:hidden' : 'inline',
                                ]"
                            >
                                Layanan
                            </span>
                            <div
                                v-if="isLayananActive"
                                :class="[
                                    'h-2 w-2 rounded-full bg-primary shrink-0',
                                    isCollapsed ? 'inline-block lg:hidden' : 'inline-block',
                                ]"
                            ></div>
                        </Link>

                        <Link
                            :href="route('admin.pengaturan.cadangkan-pulihkan.index')"
                            :title="isCollapsed ? 'Cadangkan & Pulihkan' : ''"
                            :aria-current="isPlatformBackupActive ? 'page' : undefined"
                            :class="[
                                'flex items-center rounded-lg text-sm font-semibold transition-colors cursor-pointer',
                                isPlatformBackupActive
                                    ? 'bg-primary/10 text-primary border border-primary/20 shadow-xs'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                                isCollapsed
                                    ? 'px-3.5 py-2.5 gap-3 lg:justify-center lg:p-2.5 lg:h-10 lg:w-full lg:gap-0'
                                    : 'px-3.5 py-2.5 gap-3',
                            ]"
                        >
                            <DatabaseBackup class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span
                                :class="[
                                    'flex-1 whitespace-normal leading-snug break-words',
                                    isCollapsed ? 'inline lg:hidden' : 'inline',
                                ]"
                            >
                                Cadangkan &amp; Pulihkan
                            </span>
                            <div
                                v-if="isPlatformBackupActive"
                                :class="[
                                    'h-2 w-2 rounded-full bg-primary shrink-0',
                                    isCollapsed ? 'inline-block lg:hidden' : 'inline-block',
                                ]"
                            ></div>
                        </Link>
                    </div>
                </template>
            </div>
        </div>

        <!-- BAWAH: Pusat Work Order -->
        <div
            v-if="!isSuperAdmin && canModule('gizi')"
            :class="[
                'border-t border-slate-200 bg-white shrink-0 pb-[max(0.75rem,env(safe-area-inset-bottom))]',
                isCollapsed ? 'p-2.5 sm:p-3 lg:px-2 lg:py-3' : 'p-2.5 sm:p-3',
            ]"
        >
            <div
                :class="[
                    'rounded-xl p-1.5 bg-slate-50 border transition-colors flex items-stretch gap-1.5',
                    isWorkOrderActive
                        ? 'border-blue-300'
                        : 'border-slate-200',
                    isCollapsed ? 'lg:hidden' : '',
                ]"
            >
                <Link
                    :href="route('work-order.buat')"
                    :class="[
                        'flex-1 min-w-0 flex items-center gap-2 px-2.5 py-2.5 rounded-lg text-white transition-colors cursor-pointer',
                        'bg-blue-600 hover:bg-blue-700 active:bg-blue-800',
                        isBuatWoActive
                            ? 'ring-2 ring-blue-600/40 ring-offset-1'
                            : '',
                    ]"
                >
                    <div
                        class="h-8 w-8 rounded-lg bg-white/15 border border-white/25 flex items-center justify-center shrink-0"
                    >
                        <ClipboardPlus class="h-4 w-4 text-white" aria-hidden="true" />
                    </div>

                    <div class="min-w-0 flex-1 flex items-center justify-between gap-1.5">
                        <span class="block text-xs font-bold text-white leading-tight truncate">
                            Buat Work Order
                        </span>
                        <span
                            v-if="isBuatWoActive"
                            class="h-2 w-2 rounded-full bg-emerald-300 shrink-0"
                        ></span>
                    </div>
                </Link>

                <Link
                    :href="route('work-order.daftar')"
                    title="Daftar Work Order"
                    aria-label="Daftar Work Order"
                    :class="[
                        'w-[20%] min-w-[44px] shrink-0 flex items-center justify-center rounded-lg border transition-colors cursor-pointer',
                        isDaftarWoActive
                            ? 'bg-blue-50 text-blue-700 border-blue-300'
                            : 'bg-white hover:bg-slate-100 text-blue-700 border-slate-300',
                    ]"
                >
                    <FileSpreadsheet class="h-4 w-4" aria-hidden="true" />
                </Link>
            </div>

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
                        'flex items-center justify-center h-10 w-11 rounded-lg border transition-colors cursor-pointer',
                        isDaftarWoActive
                            ? 'bg-blue-50 text-blue-700 border-blue-300'
                            : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50 hover:text-blue-700 hover:border-blue-300',
                    ]"
                >
                    <FileSpreadsheet class="h-4 w-4" aria-hidden="true" />
                </Link>

                <Link
                    :href="route('work-order.buat')"
                    title="Buat Work Order"
                    aria-label="Buat Work Order"
                    :class="[
                        'relative flex items-center justify-center h-11 w-11 rounded-lg bg-blue-600 hover:bg-blue-700 text-white transition-colors cursor-pointer',
                        isBuatWoActive
                            ? 'ring-2 ring-blue-600/40 ring-offset-1 ring-offset-white'
                            : '',
                    ]"
                >
                    <ClipboardPlus class="h-5 w-5" aria-hidden="true" />
                    <span
                        v-if="isBuatWoActive"
                        class="absolute -top-0.5 -right-0.5 h-2.5 w-2.5 rounded-full bg-emerald-400 border-2 border-white"
                    ></span>
                </Link>
            </div>
        </div>
    </aside>
</template>
