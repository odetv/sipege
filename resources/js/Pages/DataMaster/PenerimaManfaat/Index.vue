<script setup>
import { ref, computed } from "vue";
import { Deferred, Head, Link, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import DataMasterSkeleton from "@/Components/Skeletons/DataMasterSkeleton.vue";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import DataMasterExcelModal from "@/Components/DataMasterExcelModal.vue";
import DataMasterExportDropdown from "@/Components/DataMasterExportDropdown.vue";
import { exportDaftarKpmPdf } from "@/Services/exportDataMasterPdfHelper";
import {
    Users,
    Plus,
    AlertCircle,
    ChevronRight,
    Smile,
    BookOpen,
    GraduationCap,
    School,
    UserCheck,
    Briefcase,
    Baby,
    Heart,
    HeartHandshake,
    Download,
    Upload,
    FileSpreadsheet,
} from "lucide-vue-next";

// Partials
import PenerimaManfaatStats from "@/Pages/DataMaster/PenerimaManfaat/Partials/PenerimaManfaatStats.vue";
import PenerimaManfaatClassification from "@/Pages/DataMaster/PenerimaManfaat/Partials/PenerimaManfaatClassification.vue";
import PenerimaManfaatFilterBar from "@/Pages/DataMaster/PenerimaManfaat/Partials/PenerimaManfaatFilterBar.vue";
import PenerimaManfaatTable from "@/Pages/DataMaster/PenerimaManfaat/Partials/PenerimaManfaatTable.vue";
import PenerimaManfaatDetailModal from "@/Pages/DataMaster/PenerimaManfaat/Partials/PenerimaManfaatDetailModal.vue";
import PenerimaManfaatDeleteModal from "@/Pages/DataMaster/PenerimaManfaat/Partials/PenerimaManfaatDeleteModal.vue";
import KpmPksModal from "@/Pages/DataMaster/PenerimaManfaat/Partials/KpmPksModal.vue";
import KpmBnbaSyncModal from "@/Pages/DataMaster/PenerimaManfaat/Partials/KpmBnbaSyncModal.vue";
import MasterHistoryTimelineModal from "@/Components/MasterHistoryTimelineModal.vue";
import MasterAsOfDateBar from "@/Components/MasterAsOfDateBar.vue";

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    kepalaSppg: {
        type: String,
        default: "",
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    asOfDate: {
        type: String,
        default: null,
    },
    historyDates: {
        type: Object,
        default: () => ({}),
    },
    stats: {
        type: Object,
        default: () => ({
            total_kelompok: 0,
            total_laki_laki: 0,
            total_perempuan: 0,
            total_penerima: 0,
            total_porsi_kecil: 0,
            total_porsi_besar: 0,
        }),
    },
});

// Search & Filter state
const searchQuery = ref("");
const selectedKategori = ref("");
const selectedKepemilikan = ref("");
const selectedStatus = ref("");
const pksModalKpmId = ref(null);
const pksModalTarget = computed(
    () => (props.kelompokList || []).find((k) => k.id === pksModalKpmId.value) || null
);
const bnbaSyncModalKpmId = ref(null);
const isSyncingBnba = ref(false);
const bnbaSyncModalTarget = computed(
    () => (props.kelompokList || []).find((k) => k.id === bnbaSyncModalKpmId.value) || null
);
function executeBnbaSync(payload) {
    const target = bnbaSyncModalTarget.value;
    if (!target || isSyncingBnba.value) return;
    isSyncingBnba.value = true;
    router.post(
        route("penerima-manfaat.sync-bnba", target.uid || target.id),
        payload,
        {
            preserveScroll: true,
            onSuccess: () => {
                bnbaSyncModalKpmId.value = null;
            },
            onFinish: () => {
                isSyncingBnba.value = false;
            },
        },
    );
}
const pksModalKpmIndex = computed(() => {
    const idx = (props.kelompokList || []).findIndex((k) => k.id === pksModalKpmId.value);
    return idx >= 0 ? idx + 1 : 1;
});

// Perhitungan Total Sekolah & Posyandu (Aktif Dilayani & Nonaktif)
const totalSekolahAktifCount = computed(() => {
    if (props.stats && props.stats.total_sekolah_aktif !== undefined) {
        return Number(props.stats.total_sekolah_aktif) || 0;
    }
    const list = Array.isArray(props.kelompokList) ? props.kelompokList : [];
    return list.filter((item) => (item.is_aktif !== false && item.is_aktif !== 0) && item.kategori !== "Posyandu").length;
});

const totalPosyanduAktifCount = computed(() => {
    if (props.stats && props.stats.total_posyandu_aktif !== undefined) {
        return Number(props.stats.total_posyandu_aktif) || 0;
    }
    const list = Array.isArray(props.kelompokList) ? props.kelompokList : [];
    return list.filter((item) => (item.is_aktif !== false && item.is_aktif !== 0) && item.kategori === "Posyandu").length;
});

const totalSekolahNonaktifCount = computed(() => {
    if (props.stats && props.stats.total_sekolah_nonaktif !== undefined) {
        return Number(props.stats.total_sekolah_nonaktif) || 0;
    }
    const list = Array.isArray(props.kelompokList) ? props.kelompokList : [];
    return list.filter((item) => (item.is_aktif === false || item.is_aktif === 0) && item.kategori !== "Posyandu").length;
});

const totalPosyanduNonaktifCount = computed(() => {
    if (props.stats && props.stats.total_posyandu_nonaktif !== undefined) {
        return Number(props.stats.total_posyandu_nonaktif) || 0;
    }
    const list = Array.isArray(props.kelompokList) ? props.kelompokList : [];
    return list.filter((item) => (item.is_aktif === false || item.is_aktif === 0) && item.kategori === "Posyandu").length;
});

// Client-side realtime search & filter
const filteredKelompokList = computed(() => {
    const list = Array.isArray(props.kelompokList) ? props.kelompokList : [];

    const filtered = list.filter((item) => {
        // 1. Filter Kategori
        if (
            selectedKategori.value &&
            item.kategori !== selectedKategori.value
        ) {
            return false;
        }

        // 2. Filter Jenis Kepemilikan
        if (
            selectedKepemilikan.value &&
            item.jenis_kepemilikan !== selectedKepemilikan.value
        ) {
            return false;
        }

        // 3. Filter Status Aktif/Nonaktif
        if (selectedStatus.value) {
            const isActive = item.is_aktif !== false && item.is_aktif !== 0;
            if (selectedStatus.value === "aktif" && !isActive) return false;
            if (selectedStatus.value === "nonaktif" && isActive) return false;
        }

        // 4. Filter Search Query
        if (searchQuery.value && searchQuery.value.trim() !== "") {
            const query = searchQuery.value.toLowerCase().trim();
            const nama = (item.nama_kelompok || "").toLowerCase();
            const kode = (item.kode_identitas || "").toLowerCase();
            const tipe = (item.tipe_identitas || "").toLowerCase();
            const kepala = (item.nama_kepala || "").toLowerCase();
            const telpKepala = (item.telepon_kepala || "").toLowerCase();
            const emailKepala = (item.email_kepala || "").toLowerCase();
            const pic = (item.nama_pic || "").toLowerCase();
            const telpPic = (item.telepon_pic || "").toLowerCase();
            const emailPic = (item.email_pic || "").toLowerCase();
            const alamat = (item.alamat_lengkap || "").toLowerCase();
            const desa = (item.desa_kelurahan || "").toLowerCase();
            const kecamatan = (item.kecamatan || "").toLowerCase();
            const kab = (item.kabupaten || "").toLowerCase();
            const alergi = Array.isArray(item.keterangan_alergi)
                ? item.keterangan_alergi
                      .map((a) =>
                          typeof a === "string"
                              ? a.toLowerCase()
                              : (a.jenis_alergi || "").toLowerCase(),
                      )
                      .join(" ")
                : "";

            const isMatch =
                nama.includes(query) ||
                kode.includes(query) ||
                tipe.includes(query) ||
                kepala.includes(query) ||
                telpKepala.includes(query) ||
                emailKepala.includes(query) ||
                pic.includes(query) ||
                telpPic.includes(query) ||
                emailPic.includes(query) ||
                alamat.includes(query) ||
                desa.includes(query) ||
                kecamatan.includes(query) ||
                kab.includes(query) ||
                alergi.includes(query);

            if (!isMatch) return false;
        }

        return true;
    });

    // Urutan: Yang aktif paling atas, yang nonaktif di paling bawah semuanya
    return filtered.slice().sort((a, b) => {
        const aActive = a.is_aktif !== false && a.is_aktif !== 0 ? 1 : 0;
        const bActive = b.is_aktif !== false && b.is_aktif !== 0 ? 1 : 0;
        if (aActive !== bActive) {
            return bActive - aActive; // 1 (aktif) di atas, 0 (nonaktif) di paling bawah
        }
        return (a.id || 0) - (b.id || 0);
    });
});

// Perhitungan Statistik 10 Kategori / Klasifikasi & Subtotal Sekolah/Posyandu (Utamakan KPM Aktif Dilayani)
const categoryStats = computed(() => {
    const list = Array.isArray(props.kelompokList) ? props.kelompokList : [];

    const categories = {
        tk_ra: { label: "TK / RA", total: 0, pk: 0, pb: 0, color: "emerald", icon: Smile },
        sd_mi_1_3: { label: "SD / MI 1-3", fullLabel: "SD / MI (Kelas 1-3)", total: 0, pk: 0, pb: 0, color: "blue", icon: BookOpen },
        sd_mi_4_6: { label: "SD / MI 4-6", fullLabel: "SD / MI (Kelas 4-6)", total: 0, pk: 0, pb: 0, color: "indigo", icon: GraduationCap },
        smp_mts: { label: "SMP / MTs", total: 0, pk: 0, pb: 0, color: "sky", icon: School },
        sma_smk_ma: { label: "SMA / SMK / MA", total: 0, pk: 0, pb: 0, color: "violet", icon: GraduationCap },
        guru: { label: "Guru", total: 0, pk: 0, pb: 0, color: "amber", icon: UserCheck },
        tendik: { label: "Tenaga Kependidikan", total: 0, pk: 0, pb: 0, color: "slate", icon: Briefcase },
        balita: { label: "Balita", total: 0, pk: 0, pb: 0, color: "rose", icon: Baby },
        bumil: { label: "Bumil", fullLabel: "Ibu Hamil", total: 0, pk: 0, pb: 0, color: "pink", icon: Heart },
        busui: { label: "Busui", fullLabel: "Ibu Menyusui", total: 0, pk: 0, pb: 0, color: "purple", icon: HeartHandshake },
    };

    let totalSekolahPM = 0;
    let totalSekolahPK = 0;
    let totalSekolahPB = 0;
    let totalPosyanduPM = 0;
    let totalPosyanduPK = 0;
    let totalPosyanduPB = 0;

    let totalActivePM = 0;
    let totalActivePK = 0;
    let totalActivePB = 0;
    let totalActiveL = 0;
    let totalActiveP = 0;

    let totalNonactivePM = 0;
    let totalNonactivePK = 0;
    let totalNonactivePB = 0;
    let totalNonactiveL = 0;
    let totalNonactiveP = 0;

    for (const kpm of list) {
        const isActive = kpm.is_aktif !== false && kpm.is_aktif !== 0;
        const isPos = kpm.kategori === "Posyandu";
        const pmTot = Number(kpm.total_penerima) || 0;
        const pkTot = Number(kpm.total_porsi_kecil) || 0;
        const pbTot = Number(kpm.total_porsi_besar) || 0;
        const lTot = Number(kpm.total_laki_laki) || 0;
        const pTot = Number(kpm.total_perempuan) || 0;

        if (isActive) {
            totalActivePM += pmTot;
            totalActivePK += pkTot;
            totalActivePB += pbTot;
            totalActiveL += lTot;
            totalActiveP += pTot;

            if (isPos) {
                totalPosyanduPM += pmTot;
                totalPosyanduPK += pkTot;
                totalPosyanduPB += pbTot;
            } else {
                totalSekolahPM += pmTot;
                totalSekolahPK += pkTot;
                totalSekolahPB += pbTot;
            }

            const rincianList = Array.isArray(kpm.rincian) ? kpm.rincian : [];
            for (const r of rincianList) {
                const tot = Number(r.total) || (Number(r.jumlah_laki_laki) || 0) + (Number(r.jumlah_perempuan) || 0);
                const porsi = r.jenis_porsi;
                const sub = r.sub_kategori || "";
                const kat = kpm.kategori || "";

                let targetKey = null;

                if (["TK", "RA", "PAUD"].includes(kat) && sub === "Pelajar") {
                    targetKey = "tk_ra";
                } else if (["Kelas 1", "Kelas 2", "Kelas 3"].includes(sub) && ["SD", "MI"].includes(kat)) {
                    targetKey = "sd_mi_1_3";
                } else if (["Kelas 4", "Kelas 5", "Kelas 6"].includes(sub) && ["SD", "MI"].includes(kat)) {
                    targetKey = "sd_mi_4_6";
                } else if (["Kelas 7", "Kelas 8", "Kelas 9"].includes(sub) || (["SMP", "MTs"].includes(kat) && sub.startsWith("Kelas"))) {
                    targetKey = "smp_mts";
                } else if (["Kelas 10", "Kelas 11", "Kelas 12"].includes(sub) || (["SMA", "SMK", "MA", "MAK"].includes(kat) && sub.startsWith("Kelas"))) {
                    targetKey = "sma_smk_ma";
                } else if (sub.includes("Guru")) {
                    targetKey = "guru";
                } else if (sub.includes("Tenaga Kependidikan") || sub.includes("Satpam") || (sub.includes("Pendukung") && !sub.includes("Guru"))) {
                    targetKey = "tendik";
                } else if (sub === "Balita") {
                    targetKey = "balita";
                } else if (sub === "Ibu Hamil") {
                    targetKey = "bumil";
                } else if (sub === "Ibu Menyusui") {
                    targetKey = "busui";
                }

                if (targetKey && categories[targetKey]) {
                    categories[targetKey].total += tot;
                    if (porsi === "Porsi Kecil") {
                        categories[targetKey].pk += tot;
                    } else {
                        categories[targetKey].pb += tot;
                    }
                }
            }
        } else {
            totalNonactivePM += pmTot;
            totalNonactivePK += pkTot;
            totalNonactivePB += pbTot;
            totalNonactiveL += lTot;
            totalNonactiveP += pTot;
        }
    }

    return {
        categories,
        sekolahPM: { total: totalSekolahPM, pk: totalSekolahPK, pb: totalSekolahPB },
        posyanduPM: { total: totalPosyanduPM, pk: totalPosyanduPK, pb: totalPosyanduPB },
        activePM: totalActivePM,
        activePK: totalActivePK,
        activePB: totalActivePB,
        activeL: totalActiveL,
        activeP: totalActiveP,
        nonactivePM: totalNonactivePM,
        nonactivePK: totalNonactivePK,
        nonactivePB: totalNonactivePB,
        nonactiveL: totalNonactiveL,
        nonactiveP: totalNonactiveP,
    };
});

// Pengelompokan Kategori untuk Visual Wrapper Card yang Terstruktur
const categoryGroups = computed(() => {
    const raw = categoryStats.value.categories;
    return [
        {
            key: "tk_ra",
            title: "TK / RA",
            badge: "PAUD",
            spanClass: "col-span-1 md:col-span-1 lg:col-span-1",
            gridClass: "grid-cols-1",
            total: raw.tk_ra.total,
            pk: raw.tk_ra.pk,
            pb: raw.tk_ra.pb,
            cards: [
                { ...raw.tk_ra, displayTitle: "Pelajar TK / RA" },
            ],
        },
        {
            key: "sd_mi",
            title: "SD / MI",
            badge: "Sekolah Dasar",
            spanClass: "col-span-1 md:col-span-2 lg:col-span-2",
            gridClass: "grid-cols-1 sm:grid-cols-2",
            total: raw.sd_mi_1_3.total + raw.sd_mi_4_6.total,
            pk: raw.sd_mi_1_3.pk + raw.sd_mi_4_6.pk,
            pb: raw.sd_mi_1_3.pb + raw.sd_mi_4_6.pb,
            cards: [
                { ...raw.sd_mi_1_3, displayTitle: "Kelas 1 - 3" },
                { ...raw.sd_mi_4_6, displayTitle: "Kelas 4 - 6" },
            ],
        },
        {
            key: "smp_mts",
            title: "SMP / MTs",
            badge: "Menengah Pertama",
            spanClass: "col-span-1 md:col-span-1 lg:col-span-1",
            gridClass: "grid-cols-1",
            total: raw.smp_mts.total,
            pk: raw.smp_mts.pk,
            pb: raw.smp_mts.pb,
            cards: [
                { ...raw.smp_mts, displayTitle: "Kelas 7 - 9" },
            ],
        },
        {
            key: "sma_smk_ma",
            title: "SMA / SMK / MA",
            badge: "Menengah Atas",
            spanClass: "col-span-1 md:col-span-1 lg:col-span-1",
            gridClass: "grid-cols-1",
            total: raw.sma_smk_ma.total,
            pk: raw.sma_smk_ma.pk,
            pb: raw.sma_smk_ma.pb,
            cards: [
                { ...raw.sma_smk_ma, displayTitle: "Kelas 10 - 12" },
            ],
        },
        {
            key: "ptk",
            title: "Pendidik & Tenaga Kependidikan",
            badge: "Tenaga Sekolah",
            spanClass: "col-span-1 md:col-span-2 lg:col-span-2",
            gridClass: "grid-cols-1 sm:grid-cols-2",
            total: raw.guru.total + raw.tendik.total,
            pk: raw.guru.pk + raw.tendik.pk,
            pb: raw.guru.pb + raw.tendik.pb,
            cards: [
                { ...raw.guru, displayTitle: "Guru" },
                { ...raw.tendik, displayTitle: "Tenaga Kependidikan" },
            ],
        },
        {
            key: "posyandu",
            title: "Sasaran Posyandu",
            badge: "Ibu & Anak",
            spanClass: "col-span-1 md:col-span-2 lg:col-span-3",
            gridClass: "grid-cols-1 sm:grid-cols-3",
            total: raw.balita.total + raw.bumil.total + raw.busui.total,
            pk: raw.balita.pk + raw.bumil.pk + raw.busui.pk,
            pb: raw.balita.pb + raw.bumil.pb + raw.busui.pb,
            cards: [
                { ...raw.balita, displayTitle: "Balita" },
                { ...raw.bumil, displayTitle: "Ibu Hamil" },
                { ...raw.busui, displayTitle: "Ibu Menyusui" },
            ],
        },
    ];
});

// State & Konfigurasi Visibilitas Kolom Tabel (Default Tampilkan Semua Kolom)
const COLUMN_DEFINITIONS = [
    { key: "no", label: "No", default: true },
    { key: "kelompok", label: "Kelompok", default: true },
    { key: "kontak", label: "Kontak", default: true },
    { key: "alamat", label: "Alamat", default: true },
    { key: "gender", label: "Gender (L/P)", default: true },
    { key: "porsi", label: "Porsi (PK/PB)", default: true },
    { key: "total", label: "Total Porsi", default: true },
    { key: "batas_makan", label: "Waktu Batas Makan", default: true },
    { key: "waktu", label: "Waktu Daftar & Perbaharui", default: true },
    { key: "aksi", label: "Aksi", default: true },
];

const visibleColumns = ref({
    no: true,
    kelompok: true,
    kontak: true,
    alamat: true,
    gender: true,
    porsi: true,
    total: true,
    batas_makan: true,
    waktu: true,
    aksi: true,
});

const visibleColumnCount = computed(() => {
    return Object.values(visibleColumns.value).filter(Boolean).length;
});

function toggleAllColumns(val) {
    COLUMN_DEFINITIONS.forEach((col) => {
        visibleColumns.value[col.key] = val;
    });
}

function resetColumns() {
    COLUMN_DEFINITIONS.forEach((col) => {
        visibleColumns.value[col.key] = col.default;
    });
}

// Detail Modal state
const isDetailOpen = ref(false);
const activeKelompok = ref(null);

// Delete state
const isDeleteOpen = ref(false);
const deletingKelompok = ref(null);
const isDeleting = ref(false);

// History modal & asOfDate navigation
const historyModalTarget = ref(null);
function openHistory(item) {
    historyModalTarget.value = item;
}
function handleAsOfDateChange(tgl) {
    router.get(
        route("penerima-manfaat.index"),
        tgl ? { tanggal: tgl } : {},
        { preserveState: true, preserveScroll: true }
    );
}

function resetFilters() {
    searchQuery.value = "";
    selectedKategori.value = "";
    selectedKepemilikan.value = "";
    selectedStatus.value = "";
}

function handleToggleStatus(item) {
    router.patch(
        route(
            "penerima-manfaat.toggle-status",
            item.uid || item.id,
        ),
        {},
        {
            preserveScroll: true,
        },
    );
}

function openDetail(item) {
    activeKelompok.value = item;
    isDetailOpen.value = true;
}

function closeDetail() {
    isDetailOpen.value = false;
    activeKelompok.value = null;
}

function confirmDelete(item) {
    deletingKelompok.value = item;
    isDeleteOpen.value = true;
}

function closeDeleteModal() {
    isDeleteOpen.value = false;
    deletingKelompok.value = null;
}

function executeDelete() {
    if (!deletingKelompok.value) return;
    isDeleting.value = true;
    router.delete(
        route(
            "penerima-manfaat.destroy",
            deletingKelompok.value.uid || deletingKelompok.value.id,
        ),
        {
            onFinish: () => {
                isDeleting.value = false;
                closeDeleteModal();
            },
        },
    );
}
const isImportKpmOpen = ref(false);
const isExportingPdf = ref(false);
async function handleExportDaftarKpmPdf() {
    if (isExportingPdf.value) return;
    isExportingPdf.value = true;
    try {
        await exportDaftarKpmPdf(props.kelompokList, props.unitSppg, props.asOfDate);
    } finally {
        isExportingPdf.value = false;
    }
}
</script>

<template>
    <AppLayout
        title="Daftar KPM"
        subtitle="Kelola Data Kelompok Penerima Manfaat (KPM) SPPG"
        :user="user"
        :unit-sppg="unitSppg"
    >
        <Head title="Daftar KPM - SIPEGE" />

        <Deferred :data="['kelompokList', 'stats', 'historyDates']">
            <template #fallback>
                <DataMasterSkeleton variant="penerima-manfaat" />
            </template>

            <div class="space-y-4">
            <!-- Header Card (selaras dengan Daftar BNBA) -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <Users class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-lg font-bold text-slate-900">
                            Daftar KPM (Kelompok Penerima Manfaat)
                        </h1>
                        <p class="text-xs text-slate-500">
                            Kelola data sekolah &amp; posyandu penerima manfaat, rincian porsi, serta SPK masing-masing KPM.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="
                            asOfDate
                                ? route('penerima-manfaat.bnba.index', {
                                      tanggal: asOfDate,
                                  })
                                : route('penerima-manfaat.bnba.index')
                        "
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <FileSpreadsheet class="h-3.5 w-3.5 text-primary" />
                        Lihat Daftar BNBA
                    </Link>
                </div>
            </div>

            <!-- Alert jika Unit SPPG belum dikonfigurasi -->
            <div
                v-if="!unitSppg"
                class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 flex items-start gap-3 shadow-xs"
            >
                <AlertCircle class="h-5 w-5 text-amber-600 shrink-0 mt-0.5" />
                <div class="text-sm">
                    <p class="font-bold">Unit SPPG Belum Dikonfigurasi</p>
                    <p class="mt-0.5 text-amber-800 text-xs">
                        Untuk menambahkan kelompok penerima manfaat, pastikan
                        data Unit SPPG sudah dilengkapi di halaman Dashboard.
                    </p>
                    <Link
                        :href="route('dashboard')"
                        class="inline-flex items-center gap-1 mt-2 text-xs font-semibold text-primary hover:underline"
                    >
                        <span>Ke Pengaturan Unit SPPG</span>
                        <ChevronRight class="h-3.5 w-3.5" />
                    </Link>
                </div>
            </div>

            <!-- Ringkasan Utama Metric Cards -->
            <MasterAsOfDateBar
                :as-of-date="asOfDate"
                :history-dates="historyDates"
                entity-label="Kelompok Penerima Manfaat"
                @change="handleAsOfDateChange"
                @reset="handleAsOfDateChange('')"
            />

            <PenerimaManfaatStats
                :stats="stats"
                :kelompok-list="kelompokList"
                :total-sekolah-count="totalSekolahAktifCount"
                :total-posyandu-count="totalPosyanduAktifCount"
                :total-sekolah-nonaktif-count="totalSekolahNonaktifCount"
                :total-posyandu-nonaktif-count="totalPosyanduNonaktifCount"
                :category-stats="categoryStats"
            />

            <!-- Klasifikasi Penerima Manfaat -->
            <PenerimaManfaatClassification
                :category-groups="categoryGroups"
            />

            <!-- Main Data Card -->
            <Card className="bg-white border-slate-200/80 shadow-xs">
                <!-- Header Card -->
                <CardHeader
                    className="border-b border-slate-100 p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
                >
                    <div>
                        <CardTitle
                            className="text-base sm:text-lg font-bold flex items-center gap-2.5 text-slate-900"
                        >
                            <div
                                class="h-8 w-8 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0"
                            >
                                <Users class="h-4 w-4" />
                            </div>
                            <span>Daftar Kelompok Penerima Manfaat</span>
                        </CardTitle>
                        <CardDescription
                            className="text-xs text-slate-600 mt-1 pl-10.5 capitalize"
                        >
                            Daftar seluruh satuan penerima manfaat SPPG
                        </CardDescription>
                    </div>

                    <div class="shrink-0 w-full sm:w-auto flex items-center gap-2 flex-wrap">
                        <DataMasterExportDropdown
                            v-if="$page.props.auth?.isSuperAdmin || ($page.props.auth?.permissions?.data_master?.actions?.export ?? true)"
                            :excel-url="route('penerima-manfaat.export-excel', asOfDate ? { tanggal: asOfDate } : {})"
                            :is-exporting-pdf="isExportingPdf"
                            class="flex-1 sm:flex-none"
                            @export-pdf="handleExportDaftarKpmPdf"
                        />
                        <button
                            v-if="!asOfDate && ($page.props.auth?.isSuperAdmin || ($page.props.auth?.permissions?.data_master?.actions?.import ?? true))"
                            type="button"
                            @click="isImportKpmOpen = true"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 flex-1 sm:flex-none text-xs font-semibold rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 shadow-2xs transition-colors cursor-pointer"
                        >
                            <Upload class="h-3.5 w-3.5" />
                            <span>Import Excel</span>
                        </button>
                        <Link
                            v-if="!asOfDate"
                            :href="route('penerima-manfaat.create')"
                            class="inline-flex items-center justify-center gap-2 px-3.5 py-2 flex-1 sm:flex-none text-xs font-semibold rounded-lg bg-primary hover:bg-primary/90 text-white shadow-xs transition-colors cursor-pointer"
                        >
                            <Plus class="h-4 w-4" />
                            <span>Tambah Kelompok</span>
                        </Link>
                    </div>
                </CardHeader>

                <CardContent className="p-5 sm:p-6 space-y-6">
                    <!-- Filter dan Search Bar -->
                    <PenerimaManfaatFilterBar
                        v-model:search-query="searchQuery"
                        v-model:selected-kategori="selectedKategori"
                        v-model:selected-kepemilikan="selectedKepemilikan"
                        v-model:selected-status="selectedStatus"
                        :visible-columns="visibleColumns"
                        :column-definitions="COLUMN_DEFINITIONS"
                        :visible-column-count="visibleColumnCount"
                        @reset-filters="resetFilters"
                        @toggle-all-columns="toggleAllColumns"
                        @reset-columns="resetColumns"
                    />

                    <!-- Table Data Kelompok -->
                    <PenerimaManfaatTable
                        :filtered-kelompok-list="filteredKelompokList"
                        :visible-columns="visibleColumns"
                        :visible-column-count="visibleColumnCount"
                        :as-of-date="asOfDate"
                        @open-detail="openDetail"
                        @open-history="openHistory"
                        @open-pks="(item) => (pksModalKpmId = item?.id || null)"
                        @open-bnba-sync="(item) => (bnbaSyncModalKpmId = item?.id || null)"
                        @confirm-delete="confirmDelete"
                        @toggle-status="handleToggleStatus"
                        @reset-filters="resetFilters"
                    />
                </CardContent>
            </Card>
            </div>
        </Deferred>

        <!-- Modal Detail Kelompok -->
        <PenerimaManfaatDetailModal
            :is-open="isDetailOpen"
            :active-kelompok="activeKelompok"
            @close="closeDetail"
        />

        <!-- Modal Konfirmasi Hapus -->
        <PenerimaManfaatDeleteModal
            :is-open="isDeleteOpen"
            :deleting-kelompok="deletingKelompok"
            :is-deleting="isDeleting"
            @close="closeDeleteModal"
            @confirm="executeDelete"
        />

        <KpmPksModal
            :show="Boolean(pksModalTarget)"
            :kpm="pksModalTarget"
            :kpm-index="pksModalKpmIndex"
            :unit-sppg="unitSppg"
            :kepala-sppg="kepalaSppg"
            @close="pksModalKpmId = null"
        />

        <KpmBnbaSyncModal
            :show="Boolean(bnbaSyncModalTarget)"
            :kelompok="bnbaSyncModalTarget"
            :bnba-sync="bnbaSyncModalTarget?.bnba_sync || null"
            :processing="isSyncingBnba"
            @close="bnbaSyncModalKpmId = null"
            @confirm="executeBnbaSync"
        />

        <MasterHistoryTimelineModal
            :show="Boolean(historyModalTarget)"
            entity-type="kpm"
            title="Riwayat Perubahan Penerima Manfaat"
            :subtitle="historyModalTarget?.nama_kelompok || ''"
            :histories="historyModalTarget?.histories || []"
            @close="historyModalTarget = null"
        />

        <DataMasterExcelModal
            :show="isImportKpmOpen"
            title="Import &amp; Sinkronisasi Daftar KPM"
            subtitle="Mendukung 3 sheet terstruktur: Daftar KPM, Rincian Sub Kategori, dan Rincian Alergi (tanpa JSON) dengan dropdown terkunci."
            :template-url="route('penerima-manfaat.template-excel')"
            :import-url="route('penerima-manfaat.import-excel')"
            :supports-history="true"
            :notes="[
                'Sheet 1 (Daftar KPM) berisi identitas satuan, kontak Kepala &amp; PIC, wilayah, GPS, rekening bank, serta dropdown Kategori/Kepemilikan/Provinsi terkunci.',
                'Sheet 2 (Rincian Sub Kategori) menampung data L/P tiap kelas &amp; batas makan dengan dropdown Nama Kelompok langsung dari Sheet 1.',
                'Sheet 3 (Rincian Alergi) mencatat rincian alergi/pantangan per jenis secara rapi tanpa teks mentah/JSON; ringkasan &amp; total dihitung ulang otomatis saat impor.'
            ]"
            @close="isImportKpmOpen = false"
        />
    </AppLayout>
</template>
