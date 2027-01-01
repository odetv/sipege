<script setup>
import { ref, computed, watch, onUnmounted } from "vue";
import { Deferred, Head, Link, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { useToast } from "@/Services/toast";
import OperationalSkeleton from "@/Components/Skeletons/OperationalSkeleton.vue";
import Button from "@/Components/ui/Button.vue";
import PeriodDateFilterBar from "@/Components/PeriodDateFilterBar.vue";
import WoDokumentasiPanel from "@/Components/Laporan/WoDokumentasiPanel.vue";
import {
    FileText,
    Download,
    Eye,
    CalendarRange,
    CalendarDays,
    Users,
    School,
    Utensils,
    AlertTriangle,
    RotateCcw,
    Loader2,
    CheckCircle2,
    BookOpen,
    Minimize2,
    PlusCircle,
    X,
} from "lucide-vue-next";
import {
    formatTanggalIndo,
    formatRentangPeriode,
    getCalendarDatesInRange,
    buildSasaranSummary,
    parseWorkOrderForWeekly,
    generateLaporanMingguanPdf,
} from "@/Services/exportLaporanMingguanHelper";
import { confirmLogoWarningIfNeeded } from "@/Services/unitLogoResolver";
import {
    MAX_PHOTO_SIZE_BYTES,
    formatFileSize,
    formatEtaText,
    compressAndReplaceStoredPhoto,
} from "@/Services/imageCompressionHelper";

const props = defineProps({
    unitSppg: {
        type: Object,
        default: () => ({}),
    },
    kopConfig: {
        type: Object,
        default: () => ({}),
    },
    kepalaSppg: {
        type: String,
        default: "",
    },
    startDate: {
        type: String,
        default: "",
    },
    endDate: {
        type: String,
        default: "",
    },
    todayDate: {
        type: String,
        default: "",
    },
    baseHariKe: {
        type: Number,
        default: 1,
    },
    workOrders: {
        type: Array,
        default: () => [],
    },
    calendarWorkOrders: {
        type: Array,
        default: () => [],
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const allPeriodes = computed(() => page?.props?.periodes || []);

// =========================================================================
// FILTER RENTANG TANGGAL (PERIODE / RENTANG KUSTOM)
// =========================================================================
function findMatchingPeriode(startStr, endStr) {
    if (!startStr || !endStr) return null;
    return (
        (allPeriodes.value || []).find((p) => {
            const ps = String(p.tanggal_mulai || "").substring(0, 10);
            const pe = String(p.tanggal_selesai || "").substring(0, 10);
            return ps === startStr && pe === endStr;
        }) || null
    );
}

const initialMatchedPeriode = findMatchingPeriode(
    props.startDate,
    props.endDate,
);
const filterStartDate = ref(props.startDate || "");
const filterEndDate = ref(props.endDate || "");
const filterMode = ref(initialMatchedPeriode ? "periode" : "rentang");
const toast = useToast();
const filterPeriodeId = ref(
    initialMatchedPeriode ? String(initialMatchedPeriode.id) : "",
);
const filterIsAllTime = ref(false);
const isLoadingRange = ref(false);

watch(
    () => [props.startDate, props.endDate],
    ([newStart, newEnd]) => {
        if (newStart) filterStartDate.value = newStart;
        if (newEnd) filterEndDate.value = newEnd;
        if (filterIsAllTime.value) return;
        const matched = findMatchingPeriode(newStart, newEnd);
        if (matched) {
            filterMode.value = "periode";
            filterPeriodeId.value = String(matched.id);
        } else if (newStart && newEnd && newStart === newEnd && newStart === props.todayDate) {
            filterMode.value = "hari_ini";
        } else {
            filterMode.value = "rentang";
        }
    },
);

function navigateToRange(s, e) {
    if (!s || !e) return;
    if (s === props.startDate && e === props.endDate) return;
    isLoadingRange.value = true;
    router.get(
        route("laporan.laporan-mingguan"),
        { start_date: s, end_date: e },
        {
            only: [
                "startDate",
                "endDate",
                "baseHariKe",
                "workOrders",
                "kelompokList",
                "kepalaSppg",
                "pejabatSppg",
            ],
            preserveState: true,
            preserveScroll: true,
            onError: () => {
                toast.error("Gagal memuat data rentang tanggal/periode. Silakan coba lagi.");
            },
            onFinish: () => {
                isLoadingRange.value = false;
            },
        },
    );
}

function onDateFilterChange(filter) {
    if (!filter) return;
    if (filter.isAllTime) {
        const list = props.calendarWorkOrders || [];
        if (list.length > 0) {
            const dates = list
                .map((w) => w.tanggal)
                .filter(Boolean)
                .sort();
            if (dates.length > 0) {
                navigateToRange(dates[0], dates[dates.length - 1]);
            }
        }
        return;
    }

    const s = filter.start || filter.startDate || "";
    const e = filter.end || filter.endDate || s;
    if (s && e) {
        navigateToRange(s, e);
    }
}

// =========================================================================
// IDENTITAS UNIT & RINGKASAN SASARAN (BAB I)
// =========================================================================
const namaSppgDb = computed(() => {
    return (
        props.unitSppg?.nama ||
        props.kopConfig?.nama_unit ||
        "Unit SPPG"
    );
});

const kabupatenSppg = computed(() => {
    return (
        props.unitSppg?.kabupaten || props.kopConfig?.kabupaten || "-"
    );
});

const periodeText = computed(() =>
    formatRentangPeriode(props.startDate, props.endDate),
);

const sasaranSummary = computed(() =>
    buildSasaranSummary(props.kelompokList, props.unitSppg),
);

// =========================================================================
// STATE KUSTOMISASI LAPORAN (HARI KE-, CATATAN WO, KENDALA BAB III, NASKAH)
// =========================================================================
const activeTab = ref("ringkasan"); // 'ringkasan' | 'kendala' | 'naskah' | 'preview'
const mulaiHariKe = ref(Number(props.baseHariKe || 1));

watch(
    () => props.baseHariKe,
    (val) => {
        mulaiHariKe.value = Number(val || 1);
    },
);

// Catatan keterangan (kolom Ket pada tabel Menu MBG) per WO id
const woNotesMap = ref({});

// Daftar WO lokal agar upload/hapus foto bisa langsung update tanpa reload penuh
function cloneWeeklyWorkOrders(list) {
    return (list || []).map((wo) => ({
        ...wo,
        dokumentasi_files: Array.isArray(wo.dokumentasi_files)
            ? wo.dokumentasi_files.map((f) => ({ ...f }))
            : [],
    }));
}

const localWorkOrders = ref(cloneWeeklyWorkOrders(props.workOrders));
watch(
    () => props.workOrders,
    (val) => {
        localWorkOrders.value = cloneWeeklyWorkOrders(val);
    },
);

watch(
    () => localWorkOrders.value,
    (list) => {
        (list || []).forEach((wo) => {
            if (!woNotesMap.value[wo.id]) {
                woNotesMap.value[wo.id] = { ket: "Nihil" };
            }
        });
    },
    { immediate: true },
);

const giziFields = [
    { key: "energi", label: "Energi", unit: "Kkal" },
    { key: "protein", label: "Protein", unit: "gr" },
    { key: "lemak", label: "Lemak", unit: "gr" },
    { key: "karbohidrat", label: "Karbohidrat", unit: "gr" },
    { key: "serat", label: "Serat", unit: "gr" },
];

const parsedWoEntries = computed(() => {
    const startNum = Number(mulaiHariKe.value || 1);
    let operationalCounter = 0;
    const dateToDayNum = new Map();

    return (localWorkOrders.value || []).map((wo) => {
        const parsed = parseWorkOrderForWeekly(wo);
        const tglKey = String(wo.tanggal_distribusi || wo.id || "");
        const hasRealDist = Number(parsed?.totalPorsi || 0) > 0;

        let hariKe = null;
        if (hasRealDist) {
            if (!dateToDayNum.has(tglKey)) {
                dateToDayNum.set(tglKey, startNum + operationalCounter);
                operationalCounter++;
            }
            hariKe = dateToDayNum.get(tglKey);
        }

        return {
            wo,
            parsed,
            hariKe,
        };
    });
});

const porsiRangeSummary = computed(() => {
    return parsedWoEntries.value.reduce(
        (acc, { parsed }) => {
            acc.pmPokok += Number(parsed?.totalPorsi || 0);
            acc.sekolahPorsi += Number(parsed?.totalSekolahPorsi || 0);
            acc.posyanduPorsi += Number(parsed?.totalPosyanduPorsi || 0);
            acc.pkUtama += Number(parsed?.totalPkUtama || 0);
            acc.pbUtama += Number(parsed?.totalPbUtama || 0);
            acc.tambahan += Number(parsed?.porsiTambahan?.total || 0);
            acc.organoleptik += Number(
                parsed?.porsiTambahan?.organoleptik || 0,
            );
            acc.sampel += Number(parsed?.porsiTambahan?.sampel || 0);
            acc.buffer += Number(parsed?.porsiTambahan?.buffer || 0);
            acc.totalAkhir += Number(parsed?.totalPorsiAkhir || 0);
            return acc;
        },
        {
            pmPokok: 0,
            sekolahPorsi: 0,
            posyanduPorsi: 0,
            pkUtama: 0,
            pbUtama: 0,
            tambahan: 0,
            organoleptik: 0,
            sampel: 0,
            buffer: 0,
            totalAkhir: 0,
        },
    );
});

// Kendala & Penanganan (BAB III): seluruh tanggal kalender di rentang terpilih
const kendalaOverrides = ref({});
const confirmNonOpModal = ref(null); // { tanggal, woList }

const woByDateMap = computed(() => {
    const map = new Map();
    (localWorkOrders.value || []).forEach((wo) => {
        const tgl = String(wo.tanggal_distribusi || "").substring(0, 10);
        if (!tgl) return;
        if (!map.has(tgl)) map.set(tgl, []);
        map.get(tgl).push(wo);
    });
    return map;
});

function applyKendalaStatus(tgl, status, isManual = true) {
    const existing = kendalaOverrides.value[tgl] || {};
    const alasan =
        status === "tidak_operasional"
            ? String(existing.alasan || "").trim() || "Libur"
            : existing.alasan || "Libur";
    kendalaOverrides.value = {
        ...kendalaOverrides.value,
        [tgl]: {
            alasan,
            permasalahan: existing.permasalahan ?? "Nihil",
            penanganan: existing.penanganan ?? "Nihil",
            status,
            isManual,
        },
    };
}

function handleKendalaStatusChange(row, event) {
    const nextVal = event?.target?.value;
    if (!nextVal || !row) return;

    if (nextVal === "tidak_operasional" && row.hasWo) {
        if (event?.target) {
            event.target.value = row.status;
        }
        confirmNonOpModal.value = {
            tanggal: row.tanggal,
            woList: row.woList || [],
        };
        return;
    }

    const matchesDefault = nextVal === row.defaultStatus;
    applyKendalaStatus(row.tanggal, nextVal, !matchesDefault);
}

function confirmSwitchToNonOperasional() {
    if (!confirmNonOpModal.value?.tanggal) return;
    applyKendalaStatus(confirmNonOpModal.value.tanggal, "tidak_operasional", true);
    confirmNonOpModal.value = null;
}

function cancelSwitchToNonOperasional() {
    confirmNonOpModal.value = null;
}

const kendalaRows = computed(() => {
    const dates = getCalendarDatesInRange(props.startDate, props.endDate);
    const map = woByDateMap.value;

    const ensureEntry = (tgl, defStatus) => {
        if (!kendalaOverrides.value[tgl]) {
            kendalaOverrides.value[tgl] = {
                status: defStatus,
                isManual: false,
                alasan: "Libur",
                permasalahan: "Nihil",
                penanganan: "Nihil",
            };
        }
        return kendalaOverrides.value[tgl];
    };

    return dates.map((tgl) => {
        const woList = map.get(tgl) || [];
        const hasWo = woList.length > 0;
        const defaultStatus = hasWo ? "operasional" : "tidak_operasional";
        const resolveStatus = () => {
            const entry = kendalaOverrides.value[tgl];
            if (entry?.isManual && entry?.status) {
                return entry.status;
            }
            return defaultStatus;
        };

        return {
            tanggal: tgl,
            hasWo,
            woList,
            defaultStatus,
            get isManualOverride() {
                return Boolean(kendalaOverrides.value[tgl]?.isManual);
            },
            get status() {
                return resolveStatus();
            },
            set status(val) {
                applyKendalaStatus(tgl, val, val !== defaultStatus);
            },
            get alasan() {
                return kendalaOverrides.value[tgl]?.alasan ?? "Libur";
            },
            set alasan(val) {
                const entry = ensureEntry(tgl, defaultStatus);
                entry.alasan = val;
            },
            get isOperasional() {
                return resolveStatus() === "operasional";
            },
            get kegiatan() {
                const st = resolveStatus();
                if (st === "operasional") return "Operasional";
                const reason = String(
                    kendalaOverrides.value[tgl]?.alasan ?? "Libur",
                ).trim();
                return reason
                    ? `Tidak Operasional (${reason})`
                    : "Tidak Operasional";
            },
            get permasalahan() {
                return kendalaOverrides.value[tgl]?.permasalahan ?? "Nihil";
            },
            set permasalahan(val) {
                ensureEntry(tgl, defaultStatus).permasalahan = val;
            },
            get penanganan() {
                return kendalaOverrides.value[tgl]?.penanganan ?? "Nihil";
            },
            set penanganan(val) {
                ensureEntry(tgl, defaultStatus).penanganan = val;
            },
        };
    });
});

// Naskah default sesuai contoh-laporan-mingguan.pdf
const defaultLatarBelakangText = [
    "Masalah gizi buruk masih menjadi tantangan besar di berbagai daerah, terutama di desa terpencil yang memiliki akses terbatas terhadap makanan bergizi. Kondisi ini dapat berdampak negatif pada kesehatan dan perkembangan anak-anak serta produktivitas masyarakat. Oleh karena itu, diperlukan langkah nyata untuk memberikan akses makanan bergizi kepada masyarakat yang membutuhkan, sekaligus meningkatkan kesadaran akan pentingnya pola makan sehat.",
    "Indonesia sebagai negara berkembang menghadapi berbagai tantangan di bidang kesehatan masyarakat, salah satunya adalah prevalensi stunting yang tinggi akibat kekurangan gizi kronis. Data dari Kementerian Kesehatan menunjukkan bahwa anak-anak di bawah usia lima tahun di beberapa wilayah mengalami kekurangan gizi, yang berdampak pada tingkat kecerdasan dan daya saing mereka di masa depan. Program intervensi yang terfokus pada penyediaan makanan bergizi menjadi solusi yang mendesak untuk diterapkan.",
    "Selain itu, kesadaran masyarakat tentang pentingnya pola makan sehat masih rendah. Banyak keluarga, terutama di wilayah pedesaan, belum memahami pentingnya asupan makanan bergizi untuk menunjang kesehatan. Hal ini diperparah oleh keterbatasan ekonomi yang membuat sebagian besar keluarga hanya mampu menyediakan makanan pokok tanpa memikirkan kandungan nutrisinya.",
    "Program ini dirancang untuk memberikan dampak jangka pendek dan jangka panjang. Dalam jangka pendek, diharapkan masyarakat dapat merasakan manfaat langsung dari makanan bergizi yang disediakan. Dalam jangka panjang, program ini bertujuan untuk meningkatkan kualitas hidup masyarakat melalui edukasi berkelanjutan tentang pentingnya pola makan yang sehat.",
].join("\n\n");

const defaultTujuanText = [
    "Memberikan makanan bergizi secara gratis kepada masyarakat yang membutuhkan",
    "Meningkatkan kesadaran masyarakat akan pentingnya pola makan sehat.",
    "Meningkatkan akses makanan gizi seimbang masyarakat di lokasi sasaran.",
].join("\n");

function buildDefaultSasaranIntro() {
    const s = sasaranSummary.value;
    const jmlSekolah = s.sekolahList.length;
    const jmlPosyandu = s.posyanduList.length;
    const totalSekolah = s.totalSekolah;
    const totalPosyandu = s.totalPosyandu;
    const totalAll = s.totalKeseluruhan;

    if (jmlPosyandu > 0) {
        return `Sasaran program ini adalah ${jmlSekolah} sekolah dari ${s.desaSekolahText} di Kecamatan ${s.kecamatanText} dengan total penerima manfaat sejumlah ${totalSekolah} penerima manfaat satuan pendidikan dan ${jmlPosyandu} posyandu dari ${s.desaPosyanduText} dengan total penerima manfaat sejumlah ${totalPosyandu} penerima manfaat posyandu 3B (Bumil, Busui, dan Balita), sehingga total penerima manfaat keseluruhan sebanyak ${totalAll} penerima manfaat. Sekolah dan posyandu yang dilayani tersebut merupakan yang berada di sekitar SPPG dengan radius 6 km dan jarak tempuh maksimum 30 menit. Adapun kelompok penerima manfaat adalah sebagai berikut:`;
    }
    return `Sasaran program ini adalah ${jmlSekolah} sekolah dari ${s.desaSekolahText} di Kecamatan ${s.kecamatanText} dengan total penerima manfaat keseluruhan sebanyak ${totalAll} penerima manfaat. Sekolah yang dilayani tersebut merupakan yang berada di sekitar SPPG dengan radius 6 km dan jarak tempuh maksimum 30 menit. Adapun kelompok penerima manfaat adalah sebagai berikut:`;
}

function buildDefaultPersiapanIntro() {
    return `Persiapan program melibatkan koordinasi lintas sektor antara Yayasan, Dinas Terkait Kabupaten ${kabupatenSppg.value}, Fokompincam, dan Mitra BGN.`;
}

const defaultPersiapanListText = [
    "Sosialisasi program dengan pihak sekolah",
    "Penyusunan menu makanan bergizi berdasarkan kebutuhan gizi anak sekolah",
    "Pengadaan bahan makanan dari supplier lokal",
    "Pengolahan limbah dapur",
    "Monitoring terkait mekanisme kerja terhadap relawan SPPG",
].join("\n");

const defaultPenutupText =
    "Pemberian makan bergizi di sekolah memberikan dampak positif, diantaranya anak anak yang antusias untuk datang ke sekolah dan juga anak-anak yang mampu maupun yang tidak mampu dapat makanan bergizi yang sama setiap harinya. Semoga program ini menjadi langkah yang baik untuk memperbaiki gizi anak di Indonesia.";

const latarBelakangInput = ref(defaultLatarBelakangText);
const tujuanInput = ref(defaultTujuanText);
const sasaranIntroInput = ref(buildDefaultSasaranIntro());
const sasaranIntroDirty = ref(false);
const persiapanIntroInput = ref(buildDefaultPersiapanIntro());
const persiapanIntroDirty = ref(false);
const persiapanListInput = ref(defaultPersiapanListText);
const penutupInput = ref(defaultPenutupText);

watch(
    sasaranSummary,
    () => {
        if (!sasaranIntroDirty.value) {
            sasaranIntroInput.value = buildDefaultSasaranIntro();
        }
    },
    { immediate: true },
);

watch(
    kabupatenSppg,
    () => {
        if (!persiapanIntroDirty.value) {
            persiapanIntroInput.value = buildDefaultPersiapanIntro();
        }
    },
    { immediate: true },
);

function resetNaskahDefault() {
    latarBelakangInput.value = defaultLatarBelakangText;
    tujuanInput.value = defaultTujuanText;
    sasaranIntroDirty.value = false;
    sasaranIntroInput.value = buildDefaultSasaranIntro();
    persiapanIntroDirty.value = false;
    persiapanIntroInput.value = buildDefaultPersiapanIntro();
    persiapanListInput.value = defaultPersiapanListText;
    penutupInput.value = defaultPenutupText;
}

// =========================================================================
// STATUS KELENGKAPAN & KOMPRESI MASSAL DOKUMENTASI FOTO WORK ORDER
// =========================================================================
const isCompressingAllStored = ref(false);
const storedCompressionModal = ref(false);
const batchCompressProgress = ref(null);

const incompletePhotoWos = computed(() => {
    return parsedWoEntries.value.filter(
        ({ wo }) => (wo.dokumentasi_files || []).length < 4,
    );
});

const isAllPhotosFulfilled = computed(() => {
    return (
        parsedWoEntries.value.length > 0 &&
        incompletePhotoWos.value.length === 0
    );
});

const oversizedStoredPhotos = computed(() => {
    const list = [];
    (localWorkOrders.value || []).forEach((wo) => {
        (wo.dokumentasi_files || []).forEach((foto) => {
            if (Number(foto.size_bytes || 0) > MAX_PHOTO_SIZE_BYTES) {
                list.push({ wo, foto });
            }
        });
    });
    return list;
});

async function handleCompressAllStoredPhotos() {
    if (
        isCompressingAllStored.value ||
        oversizedStoredPhotos.value.length === 0
    )
        return;
    isCompressingAllStored.value = true;

    const targets = [...oversizedStoredPhotos.value];
    const total = targets.length;
    const startedAt = Date.now();
    let totalBefore = 0;
    let totalAfter = 0;
    let successCount = 0;

    try {
        for (let idx = 0; idx < total; idx++) {
            const { wo, foto } = targets[idx];
            batchCompressProgress.value = {
                current: idx + 1,
                total,
                fileName: foto.original_name,
                percent: Math.round(((idx + 0.25) / total) * 100),
                etaText: formatEtaText(startedAt, idx / total),
            };
            const res = await compressAndReplaceStoredPhoto(
                wo,
                foto,
                MAX_PHOTO_SIZE_BYTES,
            );
            totalBefore += res.originalSize;
            totalAfter += res.finalSize;
            successCount++;
            batchCompressProgress.value = {
                current: idx + 1,
                total,
                fileName: foto.original_name,
                percent: Math.round(((idx + 1) / total) * 100),
                etaText: formatEtaText(startedAt, (idx + 1) / total),
            };
        }
        storedCompressionModal.value = false;
        toast.success(`${successCount} foto tersimpan berhasil dikompresi (${formatFileSize(totalBefore)} menjadi ${formatFileSize(totalAfter)}) untuk menghemat ruang penyimpanan.`);
    } catch (err) {
        toast.error(
            err?.response?.data?.message ||
            err?.message ||
            "Sebagian foto gagal dikompresi."
        );
    } finally {
        isCompressingAllStored.value = false;
        batchCompressProgress.value = null;
    }
}

// =========================================================================
// GENERATE & PRATINJAU PDF
// =========================================================================
const isGeneratingPdf = ref(false);
const pdfPreviewUrl = ref("");
const pdfFilename = ref("");

function revokePreviewUrl() {
    if (pdfPreviewUrl.value) {
        URL.revokeObjectURL(pdfPreviewUrl.value);
        pdfPreviewUrl.value = "";
    }
}

onUnmounted(() => {
    revokePreviewUrl();
});

async function buildPdfResult({ requireCompletePhotos = true } = {}) {
    if (parsedWoEntries.value.length === 0) {
        throw new Error(
            "Belum ada data Work Order pada rentang tanggal yang dipilih.",
        );
    }
    if (requireCompletePhotos && incompletePhotoWos.value.length > 0) {
        const listTgl = incompletePhotoWos.value
            .map(
                ({ wo }) =>
                    `${formatTanggalIndo(wo.tanggal_distribusi)} (${(wo.dokumentasi_files || []).length}/4)`,
            )
            .join(", ");
        throw new Error(
            `Wajib melengkapi minimal 4 foto dokumentasi pada setiap hari Work Order: ${listTgl}.`,
        );
    }

    const latarBelakangParagraphs = latarBelakangInput.value
        .split(/\n\s*\n/)
        .map((p) => p.trim())
        .filter(Boolean);
    const tujuanList = tujuanInput.value
        .split("\n")
        .map((t) => t.trim())
        .filter(Boolean);
    const persiapanList = persiapanListInput.value
        .split("\n")
        .map((p) => p.trim())
        .filter(Boolean);

    const matchedPeriode =
        (allPeriodes.value || []).find(
            (p) => String(p.id) === String(filterPeriodeId.value),
        ) || findMatchingPeriode(props.startDate, props.endDate);

    return await generateLaporanMingguanPdf({
        startDate: props.startDate,
        endDate: props.endDate,
        periodeNomor: matchedPeriode?.nomor_periode ?? null,
        unitSppg: props.unitSppg,
        kopConfig: props.kopConfig,
        kelompokList: props.kelompokList,
        workOrders: localWorkOrders.value,
        baseHariKe: mulaiHariKe.value,
        latarBelakangParagraphs,
        tujuanList,
        sasaranIntro: sasaranIntroInput.value,
        persiapanIntro: persiapanIntroInput.value,
        persiapanList,
        penutupText: penutupInput.value,
        woNotesMap: woNotesMap.value,
        kendalaRows: kendalaRows.value.map((r) => ({
            tanggal: r.tanggal,
            kegiatan: r.kegiatan,
            permasalahan: r.permasalahan,
            penanganan: r.penanganan,
        })),
        skipLogoConfirm: true,
    });
}

async function handlePreviewPdf() {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri"], "Pratinjau Laporan Mingguan PDF");
    if (!confirmed) return;

    isGeneratingPdf.value = true;
    try {
        revokePreviewUrl();
        const result = await buildPdfResult({ requireCompletePhotos: false });
        if (!result) return;
        pdfPreviewUrl.value = result.blobUrl;
        pdfFilename.value = result.filename;
        activeTab.value = "preview";
    } catch (err) {
        toast.error(err?.message || "Gagal membuat pratinjau PDF.");
    } finally {
        isGeneratingPdf.value = false;
    }
}

async function handleDownloadPdf() {
    const confirmed = await confirmLogoWarningIfNeeded(["kop_kiri"], "Laporan Mingguan PDF");
    if (!confirmed) return;

    isGeneratingPdf.value = true;
    try {
        const result = await buildPdfResult({ requireCompletePhotos: true });
        if (!result) return;
        revokePreviewUrl();
        pdfPreviewUrl.value = result.blobUrl;
        pdfFilename.value = result.filename;
        result.save();
    } catch (err) {
        toast.error(err?.message || "Gagal mengunduh PDF Laporan Mingguan.");
    } finally {
        isGeneratingPdf.value = false;
    }
}
</script>

<template>
    <Head title="Laporan Mingguan - SIPEGE" />

    <AppLayout
        title="Laporan Mingguan"
        subtitle="Generate Laporan Mingguan PDF Program MBG"
    >
        <template #breadcrumbs>
            <div class="flex items-center gap-2 text-sm text-slate-600">
                <span class="font-medium text-slate-500">Laporan</span>
                <span class="text-slate-300">/</span>
                <span class="font-bold text-slate-900">Laporan Mingguan</span>
            </div>
        </template>

        <Deferred :data="['workOrders', 'kelompokList']">
            <template #fallback>
                <OperationalSkeleton variant="laporan-mingguan" />
            </template>

            <OperationalSkeleton
                v-if="isLoadingRange"
                variant="laporan-mingguan"
            />

            <div v-else class="space-y-6">
            <!-- HERO HEADER CARD -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs"
            >
                <div class="flex items-center gap-3 min-w-0">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <CalendarRange class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-lg font-bold text-slate-900">
                                Laporan Mingguan Pelaksanaan MBG
                            </h1>
                            <span
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-slate-700 text-[11px] font-semibold"
                            >
                                <span>Periode {{ periodeText }}</span>
                            </span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Rangkuman mingguan penerima manfaat, rincian menu &amp; gizi per Work Order, dokumentasi kegiatan, serta tabel kendala sesuai rentang tanggal.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <Button
                        type="button"
                        variant="outline"
                        @click="handlePreviewPdf"
                        :disabled="
                            isGeneratingPdf || parsedWoEntries.length === 0
                        "
                        :title="
                            parsedWoEntries.length === 0
                                ? 'Belum ada Work Order pada rentang tanggal ini'
                                : 'Pratinjau PDF'
                        "
                        class="h-10 px-4 rounded-xl font-semibold bg-white hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed text-slate-700 border-slate-200 cursor-pointer gap-2 text-xs sm:text-sm"
                    >
                        <Loader2
                            v-if="isGeneratingPdf"
                            class="h-4 w-4 animate-spin"
                        />
                        <Eye v-else class="h-4 w-4 text-primary" />
                        <span>Pratinjau PDF</span>
                    </Button>

                    <Button
                        type="button"
                        @click="handleDownloadPdf"
                        :disabled="isGeneratingPdf || !isAllPhotosFulfilled"
                        :title="
                            !isAllPhotosFulfilled
                                ? 'Wajib minimal 4 foto dokumentasi pada setiap Work Order'
                                : 'Download PDF'
                        "
                        class="h-10 px-4 rounded-xl font-bold bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-white border-0 shadow-sm cursor-pointer gap-2 text-xs sm:text-sm"
                    >
                        <Loader2
                            v-if="isGeneratingPdf"
                            class="h-4 w-4 animate-spin"
                        />
                        <Download v-else class="h-4 w-4" />
                        <span>Download PDF</span>
                    </Button>
                </div>
            </div>

            <!-- FILTER RENTANG TANGGAL & PENGATURAN CEPAT -->
            <div class="space-y-3">
                <PeriodDateFilterBar
                    v-model:startDate="filterStartDate"
                    v-model:endDate="filterEndDate"
                    v-model:mode="filterMode"
                    v-model:periodeId="filterPeriodeId"
                    v-model:isAllTime="filterIsAllTime"
                    :auto-init="false"
                    @change="onDateFilterChange"
                >
                    <template #extra>
                        <div
                            class="flex flex-wrap items-center gap-3 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100"
                        >
                            <div
                                class="flex items-center gap-2 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5"
                            >
                                <label
                                    for="mulai-hari-ke"
                                    class="text-xs font-semibold text-slate-600 whitespace-nowrap"
                                >
                                    Mulai Hari Ke-:
                                </label>
                                <input
                                    id="mulai-hari-ke"
                                    v-model.number="mulaiHariKe"
                                    type="number"
                                    min="1"
                                    class="w-16 h-7 px-2 text-xs font-bold text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/30"
                                />
                            </div>
                        </div>
                    </template>
                </PeriodDateFilterBar>

                <!-- KPI RINGKAS -->
                <div
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3"
                >
                    <div
                        class="rounded-xl bg-white border border-slate-200/80 p-3.5 shadow-2xs flex items-center gap-3"
                    >
                        <div
                            class="h-10 w-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0"
                        >
                            <CalendarDays class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <p class="text-[11px] font-semibold text-slate-500">
                                Rentang Laporan
                            </p>
                            <p
                                class="text-xs sm:text-sm font-extrabold text-slate-900 truncate"
                            >
                                {{ periodeText }}
                            </p>
                        </div>
                    </div>

                    <div
                        class="rounded-xl bg-white border border-slate-200/80 p-3.5 shadow-2xs flex items-center gap-3"
                    >
                        <div
                            class="h-10 w-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0"
                        >
                            <Utensils class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <p class="text-[11px] font-semibold text-slate-500">
                                Work Order Terpilih
                            </p>
                            <p class="text-sm font-extrabold text-slate-900">
                                {{ parsedWoEntries.length }} Hari Operasional
                            </p>
                        </div>
                    </div>

                    <div
                        class="rounded-xl bg-white border border-slate-200/80 p-3.5 shadow-2xs flex items-center gap-3"
                        :title="`Sasaran aktif: ${sasaranSummary.sekolahList.length} Sekolah & ${sasaranSummary.posyanduList.length} Posyandu`"
                    >
                        <div
                            class="h-10 w-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0"
                        >
                            <School class="h-5 w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-[11px] font-semibold text-slate-500">
                                Total Porsi Utama
                            </p>
                            <p
                                class="text-sm sm:text-base font-extrabold text-slate-900 leading-tight"
                            >
                                {{
                                    porsiRangeSummary.pmPokok.toLocaleString(
                                        "id-ID",
                                    )
                                }}
                                Porsi
                            </p>
                            <div
                                class="flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5 text-[11px] text-slate-500"
                            >
                                <span>
                                    Sekolah:
                                    <strong class="text-slate-700">{{
                                        porsiRangeSummary.sekolahPorsi.toLocaleString(
                                            "id-ID",
                                        )
                                    }}</strong>
                                </span>
                                <span class="text-slate-300">•</span>
                                <span>
                                    Posyandu:
                                    <strong class="text-slate-700">{{
                                        porsiRangeSummary.posyanduPorsi.toLocaleString(
                                            "id-ID",
                                        )
                                    }}</strong>
                                </span>
                            </div>
                            <p
                                class="text-[10.5px] text-slate-600 mt-0.5 truncate"
                            >
                                PK
                                {{
                                    porsiRangeSummary.pkUtama.toLocaleString(
                                        "id-ID",
                                    )
                                }}
                                • PB
                                {{
                                    porsiRangeSummary.pbUtama.toLocaleString(
                                        "id-ID",
                                    )
                                }}
                            </p>
                        </div>
                    </div>

                    <div
                        class="rounded-xl bg-white border border-blue-200 p-3.5 shadow-2xs flex items-center gap-3"
                        :title="`Organoleptik: ${porsiRangeSummary.organoleptik.toLocaleString('id-ID')} | Sampel: ${porsiRangeSummary.sampel.toLocaleString('id-ID')} | Buffer: ${porsiRangeSummary.buffer.toLocaleString('id-ID')}`"
                    >
                        <div
                            class="h-10 w-10 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-xs"
                        >
                            <Users class="h-5 w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-[11px] font-bold text-blue-700">
                                Total Porsi Akhir
                            </p>
                            <p
                                class="text-sm sm:text-base font-extrabold text-slate-900 leading-tight"
                            >
                                {{
                                    porsiRangeSummary.totalAkhir.toLocaleString(
                                        "id-ID",
                                    )
                                }}
                                Porsi
                            </p>
                            <div
                                class="flex flex-wrap items-center gap-1.5 mt-1"
                            >
                                <span
                                    class="inline-flex items-center px-1.5 py-0.5 rounded bg-white text-slate-700 border border-slate-200 text-[10px] font-bold"
                                >
                                    Porsi Utama:
                                    {{
                                        porsiRangeSummary.pmPokok.toLocaleString(
                                            "id-ID",
                                        )
                                    }}
                                </span>
                                <span
                                    class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold"
                                >
                                    Tambahan: +{{
                                        porsiRangeSummary.tambahan.toLocaleString(
                                            "id-ID",
                                        )
                                    }}
                                </span>
                            </div>
                            <p class="text-[10px] text-slate-500 mt-1 truncate">
                                Org:
                                {{
                                    porsiRangeSummary.organoleptik.toLocaleString(
                                        "id-ID",
                                    )
                                }}
                                • Sampel:
                                {{
                                    porsiRangeSummary.sampel.toLocaleString(
                                        "id-ID",
                                    )
                                }}
                                • Buffer:
                                {{
                                    porsiRangeSummary.buffer.toLocaleString(
                                        "id-ID",
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ALERTS -->
            <div
                v-if="isLoadingRange"
                class="rounded-xl bg-blue-50 border border-blue-200 px-3.5 py-2.5 text-xs font-bold text-blue-800 flex items-center gap-2"
            >
                <Loader2 class="h-4 w-4 animate-spin text-blue-600 shrink-0" />
                <span>Memuat data periode &amp; Work Order...</span>
            </div>

            <div
                v-if="oversizedStoredPhotos.length > 0"
                class="rounded-xl bg-sky-50 border border-sky-200/90 p-3.5 text-xs text-sky-950 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
            >
                <div class="flex items-start gap-2.5">
                    <Minimize2 class="h-4 w-4 text-sky-700 shrink-0 mt-0.5" />
                    <div class="space-y-0.5">
                        <p class="font-bold">
                            Terdapat {{ oversizedStoredPhotos.length }} foto
                            tersimpan yang masih berukuran di atas 100 KB
                        </p>
                        <p class="text-[11px] text-sky-800">
                            Anda dapat mengompresinya ke &le; 100 KB per foto agar
                            penyimpanan cloud/lokal lebih hemat tanpa perlu
                            mengunggah ulang secara manual.
                        </p>
                    </div>
                </div>
                <Button
                    type="button"
                    @click="storedCompressionModal = true"
                    :disabled="isCompressingAllStored"
                    class="h-8 px-3.5 rounded-xl text-xs font-bold gap-1.5 shrink-0 cursor-pointer bg-sky-700 hover:bg-sky-800 text-white"
                >
                    <Loader2
                        v-if="isCompressingAllStored"
                        class="h-3.5 w-3.5 animate-spin"
                    />
                    <Minimize2 v-else class="h-3.5 w-3.5" />
                    <span
                        >Tinjau &amp; Kompres ({{
                            oversizedStoredPhotos.length
                        }})</span
                    >
                </Button>
            </div>

            <div
                v-if="
                    parsedWoEntries.length > 0 && incompletePhotoWos.length > 0
                "
                class="rounded-xl bg-amber-50 border border-amber-200/90 p-3.5 text-xs text-amber-900 flex items-start gap-2.5"
            >
                <AlertTriangle class="h-4 w-4 text-amber-600 shrink-0 mt-0.5" />
                <div class="space-y-1">
                    <p class="font-bold">
                        Wajib memenuhi minimal 4 foto dokumentasi (maks. 8 foto)
                        untuk setiap Work Order sebelum mengunduh PDF final
                        (pratinjau tetap tersedia):
                    </p>
                    <p class="text-[11px] text-amber-800">
                        Masih kurang pada {{ incompletePhotoWos.length }} hari:
                        <span class="font-semibold">
                            {{
                                incompletePhotoWos
                                    .map(
                                        ({ wo }) =>
                                            `${formatTanggalIndo(wo.tanggal_distribusi)} (${(wo.dokumentasi_files || []).length}/4)`,
                                    )
                                    .join(", ")
                            }}
                        </span>
                    </p>
                </div>
            </div>

            <!-- NAVIGATION TABS -->
            <div
                class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-2"
            >
                <button
                    type="button"
                    @click="activeTab = 'ringkasan'"
                    :class="[
                        'px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer flex items-center gap-2',
                        activeTab === 'ringkasan'
                            ? 'bg-primary text-white shadow-xs'
                            : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200/80',
                    ]"
                >
                    <Utensils class="h-3.5 w-3.5" />
                    <span
                        >Data WO &amp; Dokumentasi ({{
                            parsedWoEntries.length
                        }})</span
                    >
                </button>

                <button
                    type="button"
                    @click="activeTab = 'kendala'"
                    :class="[
                        'px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer flex items-center gap-2',
                        activeTab === 'kendala'
                            ? 'bg-primary text-white shadow-xs'
                            : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200/80',
                    ]"
                >
                    <AlertTriangle class="h-3.5 w-3.5" />
                    <span
                        >BAB III: Kendala ({{ kendalaRows.length }} Hari)</span
                    >
                </button>

                <button
                    type="button"
                    @click="activeTab = 'naskah'"
                    :class="[
                        'px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer flex items-center gap-2',
                        activeTab === 'naskah'
                            ? 'bg-primary text-white shadow-xs'
                            : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200/80',
                    ]"
                >
                    <BookOpen class="h-3.5 w-3.5" />
                    <span>Naskah BAB I–IV</span>
                </button>

                <button
                    type="button"
                    @click="handlePreviewPdf"
                    :disabled="isGeneratingPdf || parsedWoEntries.length === 0"
                    :class="[
                        'px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2',
                        parsedWoEntries.length === 0
                            ? 'bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed'
                            : activeTab === 'preview'
                              ? 'bg-primary text-white shadow-xs cursor-pointer'
                              : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200/80 cursor-pointer',
                    ]"
                >
                    <Eye class="h-3.5 w-3.5" />
                    <span>Pratinjau PDF</span>
                </button>
            </div>

            <!-- TAB 1: DATA WO & DOKUMENTASI -->
            <div v-if="activeTab === 'ringkasan'" class="space-y-4">
                <div
                    v-if="parsedWoEntries.length === 0"
                    class="rounded-2xl bg-white border border-dashed border-slate-300 p-10 text-center space-y-3"
                >
                    <div
                        class="h-12 w-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto"
                    >
                        <FileText class="h-6 w-6" />
                    </div>
                    <h3 class="text-base font-bold text-slate-900">
                        Belum Ada Work Order pada Rentang Tanggal Ini
                    </h3>
                    <p class="text-xs text-slate-500 max-w-md mx-auto">
                        Silakan ubah periode atau rentang tanggal di atas, atau
                        buat Work Order terlebih dahulu agar rincian menu harian
                        dapat dimuat ke laporan PDF.
                    </p>
                    <Link
                        :href="route('work-order.buat')"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-primary text-white text-xs font-bold hover:bg-primary/90 transition-colors"
                    >
                        <PlusCircle class="h-4 w-4" />
                        <span>Buat Work Order</span>
                    </Link>
                </div>

                <div
                    v-for="({ wo, parsed, hariKe }, idx) in parsedWoEntries"
                    :key="wo.id"
                    class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden"
                >
                    <div
                        class="px-4 py-3 bg-slate-50/80 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex items-center gap-2.5">
                            <span
                                class="px-2 py-0.5 rounded-lg bg-blue-600 text-white text-xs font-extrabold"
                            >
                                #{{ idx + 1 }} • Hari ke-{{ hariKe }}
                            </span>
                            <span class="text-sm font-bold text-slate-900">
                                {{ formatTanggalIndo(wo.tanggal_distribusi) }}
                            </span>
                            <span
                                class="text-[11px] font-mono text-slate-500 bg-white border border-slate-200 px-2 py-0.5 rounded-md"
                            >
                                {{ wo.nomor_wo }}
                            </span>
                        </div>

                        <div class="flex items-center gap-2">
                            <label class="text-xs font-semibold text-slate-500"
                                >Ket:</label
                            >
                            <input
                                v-model="woNotesMap[wo.id].ket"
                                type="text"
                                class="w-32 h-8 px-2.5 text-xs font-semibold text-slate-800 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/30"
                                placeholder="Nihil"
                            />
                        </div>
                    </div>

                    <div
                        class="p-4 grid grid-cols-1 lg:grid-cols-12 gap-4 items-start"
                    >
                        <!-- Kolom Kiri: Menu & Kandungan Gizi (Normal & Alergi) -->
                        <div class="lg:col-span-7 space-y-2.5">
                            <div
                                class="text-xs font-bold uppercase tracking-wider text-slate-400"
                            >
                                Menu &amp; Kandungan Gizi
                            </div>

                            <!-- Menu Normal (Dipisah per menu bila > 1 menu) -->
                            <div
                                v-for="(nm, nmIdx) in parsed.normalMenusPerMenu && parsed.normalMenusPerMenu.length > 0
                                    ? parsed.normalMenusPerMenu
                                    : [
                                          {
                                              menuKey: 'menu_1',
                                              label: 'Menu 1',
                                              namaMenu: wo.nama_menu || parsed.subMenuNormalList.join(', '),
                                              subMenus: parsed.subMenuNormalList,
                                              akgPK: parsed.akgPK,
                                              akgPB: parsed.akgPB,
                                              hasPK: parsed.hasNormalPK,
                                              hasPB: parsed.hasNormalPB,
                                          },
                                      ]"
                                :key="nm.menuKey || nmIdx"
                                class="rounded-xl bg-slate-50 border border-slate-200/80 p-3 space-y-2"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <p
                                        class="text-xs font-extrabold text-slate-900"
                                    >
                                        <span
                                            v-if="(parsed.normalMenusPerMenu || []).length > 1"
                                            class="text-blue-700 mr-1"
                                            >{{ nm.label }}:</span
                                        >
                                        {{ nm.namaMenu }}
                                    </p>
                                    <span
                                        class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold shrink-0"
                                    >
                                        {{
                                            (parsed.normalMenusPerMenu || []).length > 1
                                                ? `Menu Normal • ${nm.label}`
                                                : "Menu Normal"
                                        }}
                                    </span>
                                </div>
                                <ul
                                    class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-0.5 text-xs text-slate-700 list-disc list-inside"
                                >
                                    <li
                                        v-for="(item, mIdx) in nm.subMenus"
                                        :key="mIdx"
                                    >
                                        {{ item }}
                                    </li>
                                </ul>

                                <div
                                    class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-2 border-t border-slate-200/80 text-[11px]"
                                >
                                    <div
                                        v-if="nm.hasPK || !nm.hasPB"
                                        class="rounded-lg bg-white border border-slate-200/70 p-2 space-y-0.5"
                                    >
                                        <span
                                            class="font-bold text-slate-800 block mb-0.5"
                                            >Gizi Porsi Kecil</span
                                        >
                                        <div
                                            v-for="gf in giziFields"
                                            :key="gf.key"
                                            class="flex justify-between text-slate-600"
                                        >
                                            <span>{{ gf.label }}</span>
                                            <span
                                                class="font-semibold text-slate-900"
                                                >{{ nm.akgPK[gf.key] }}
                                                {{ gf.unit }}</span
                                            >
                                        </div>
                                    </div>
                                    <div
                                        v-if="nm.hasPB"
                                        class="rounded-lg bg-white border border-slate-200/70 p-2 space-y-0.5"
                                    >
                                        <span
                                            class="font-bold text-slate-800 block mb-0.5"
                                            >Gizi Porsi Besar</span
                                        >
                                        <div
                                            v-for="gf in giziFields"
                                            :key="gf.key"
                                            class="flex justify-between text-slate-600"
                                        >
                                            <span>{{ gf.label }}</span>
                                            <span
                                                class="font-semibold text-slate-900"
                                                >{{ nm.akgPB[gf.key] }}
                                                {{ gf.unit }}</span
                                            >
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Menu Alergi Lengkap (Grid 2 Kolom agar ringkas & tidak boros ruang vertikal) -->
                            <div
                                v-if="parsed.varianAlergiList.length > 0"
                                :class="[
                                    'grid gap-2.5',
                                    parsed.varianAlergiList.length > 1
                                        ? 'grid-cols-1 md:grid-cols-2'
                                        : 'grid-cols-1',
                                ]"
                            >
                                <div
                                    v-for="(al, aKey) in parsed.varianAlergiList"
                                    :key="`${al.menuLabel || 'm'}_${al.jenis}_${aKey}`"
                                    class="rounded-xl bg-rose-50/50 border border-rose-200/80 p-3 space-y-2 flex flex-col justify-between"
                                >
                                    <div class="space-y-1.5">
                                        <div
                                            class="flex items-center justify-between gap-2 flex-wrap"
                                        >
                                            <span
                                                class="px-2 py-0.5 rounded-md bg-rose-100 text-rose-800 border border-rose-200 text-[10.5px] font-bold"
                                            >
                                                {{
                                                    al.menuLabel
                                                        ? `Menu Alergi ${al.jenis} (${al.menuLabel})`
                                                        : `Menu Alergi ${al.jenis}`
                                                }}
                                            </span>
                                        </div>
                                        <ul
                                            class="text-[11.5px] text-slate-700 space-y-0.5 list-disc list-inside"
                                        >
                                            <li
                                                v-for="(
                                                    item, aIdx
                                                ) in al.menuList"
                                                :key="aIdx"
                                            >
                                                {{ item }}
                                            </li>
                                        </ul>
                                    </div>

                                    <div
                                        :class="[
                                            'grid gap-2 pt-2 border-t border-rose-200/70 text-[11px]',
                                            al.hasPK && al.hasPB
                                                ? 'grid-cols-1 sm:grid-cols-2'
                                                : 'grid-cols-1',
                                        ]"
                                    >
                                        <div
                                            v-if="al.hasPK"
                                            class="rounded-lg bg-white border border-rose-200/70 p-2 space-y-0.5"
                                        >
                                            <span
                                                class="font-bold text-rose-900 block mb-0.5"
                                                >Gizi Porsi Kecil</span
                                            >
                                            <div
                                                v-for="gf in giziFields"
                                                :key="gf.key"
                                                class="flex justify-between text-slate-600"
                                            >
                                                <span>{{ gf.label }}</span>
                                                <span
                                                    class="font-semibold text-slate-900"
                                                    >{{ al.akgPK[gf.key] }}
                                                    {{ gf.unit }}</span
                                                >
                                            </div>
                                        </div>
                                        <div
                                            v-if="al.hasPB"
                                            class="rounded-lg bg-white border border-rose-200/70 p-2 space-y-0.5"
                                        >
                                            <span
                                                class="font-bold text-rose-900 block mb-0.5"
                                                >Gizi Porsi Besar</span
                                            >
                                            <div
                                                v-for="gf in giziFields"
                                                :key="gf.key"
                                                class="flex justify-between text-slate-600"
                                            >
                                                <span>{{ gf.label }}</span>
                                                <span
                                                    class="font-semibold text-slate-900"
                                                    >{{ al.akgPB[gf.key] }}
                                                    {{ gf.unit }}</span
                                                >
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Kolom Kanan: Distribusi Penerima Manfaat & Dokumentasi Foto -->
                        <div class="lg:col-span-5 space-y-3.5">
                            <!-- Distribusi Penerima Manfaat -->
                            <div class="space-y-2">
                                <div
                                    class="text-xs font-bold uppercase tracking-wider text-slate-400"
                                >
                                    Distribusi Penerima Manfaat
                                </div>
                                <div
                                    class="rounded-xl bg-slate-50 border border-slate-200/70 p-3 space-y-2.5 text-xs"
                                >
                                    <div
                                        class="grid grid-cols-1 sm:grid-cols-2 gap-3"
                                    >
                                        <!-- Detail Porsi Utama -->
                                        <div class="space-y-1">
                                            <div
                                                class="flex justify-between font-bold text-slate-900"
                                            >
                                                <span>Porsi Utama:</span>
                                                <span class="text-primary"
                                                    >{{
                                                        parsed.totalPorsi.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                    Porsi</span
                                                >
                                            </div>
                                            <div
                                                v-if="
                                                    parsed.totalPkUtama > 0 ||
                                                    parsed.totalPbUtama > 0
                                                "
                                                class="flex justify-between text-[10.5px] text-slate-500 pl-1.5"
                                            >
                                                <span>PK / PB:</span>
                                                <span
                                                    class="font-semibold text-slate-700"
                                                >
                                                    {{
                                                        parsed.totalPkUtama.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                    •
                                                    {{
                                                        parsed.totalPbUtama.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                </span>
                                            </div>
                                            <div
                                                class="pl-1.5 space-y-0.5 text-[11px]"
                                            >
                                                <div
                                                    class="flex justify-between text-slate-700"
                                                >
                                                    <span
                                                        >• Sekolah ({{
                                                            parsed.sekolahList
                                                                .length
                                                        }}):</span
                                                    >
                                                    <span
                                                        class="font-semibold"
                                                        >{{
                                                            parsed.totalSekolahPorsi.toLocaleString(
                                                                "id-ID",
                                                            )
                                                        }}</span
                                                    >
                                                </div>
                                                <p
                                                    class="text-[10px] text-slate-500 pl-2"
                                                >
                                                    S
                                                    {{
                                                        parsed.totalSiswa.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                    • G
                                                    {{
                                                        parsed.totalGuru.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                    • T
                                                    {{
                                                        parsed.totalTendik.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                </p>
                                                <div
                                                    class="flex justify-between text-slate-700 pt-0.5"
                                                >
                                                    <span
                                                        >• Posyandu 3B ({{
                                                            parsed.posyanduList
                                                                .length
                                                        }}):</span
                                                    >
                                                    <span
                                                        class="font-semibold"
                                                        >{{
                                                            parsed.totalPosyanduPorsi.toLocaleString(
                                                                "id-ID",
                                                            )
                                                        }}</span
                                                    >
                                                </div>
                                                <p
                                                    v-if="
                                                        parsed.posyanduList
                                                            .length > 0
                                                    "
                                                    class="text-[10px] text-slate-500 pl-2"
                                                >
                                                    Bumil
                                                    {{
                                                        parsed.totalBumil.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                    • Busui
                                                    {{
                                                        parsed.totalBusui.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                    • Balita
                                                    {{
                                                        parsed.totalBalita.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                </p>
                                                <div
                                                    v-if="
                                                        parsed.totalAlergi > 0
                                                    "
                                                    class="flex justify-between text-rose-700 pt-0.5"
                                                >
                                                    <span
                                                        >• Alergi Khusus:</span
                                                    >
                                                    <span
                                                        class="font-semibold"
                                                        >{{
                                                            parsed.totalAlergi.toLocaleString(
                                                                "id-ID",
                                                            )
                                                        }}</span
                                                    >
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Detail Porsi Tambahan -->
                                        <div
                                            class="space-y-1 sm:border-l sm:border-slate-200/80 sm:pl-3 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-200/80"
                                        >
                                            <div
                                                class="flex justify-between text-amber-800 font-bold"
                                            >
                                                <span>Porsi Tambahan:</span>
                                                <span
                                                    >+{{
                                                        parsed.porsiTambahan.total.toLocaleString(
                                                            "id-ID",
                                                        )
                                                    }}
                                                    Porsi</span
                                                >
                                            </div>
                                            <div
                                                class="pl-1.5 space-y-0.5 text-[11px] text-slate-600"
                                            >
                                                <div
                                                    class="flex justify-between"
                                                >
                                                    <span
                                                        >• Uji
                                                        Organoleptik:</span
                                                    >
                                                    <span
                                                        class="font-semibold text-slate-800"
                                                        >{{
                                                            parsed.porsiTambahan.organoleptik.toLocaleString(
                                                                "id-ID",
                                                            )
                                                        }}</span
                                                    >
                                                </div>
                                                <div
                                                    class="flex justify-between"
                                                >
                                                    <span
                                                        >• Sampel Makanan:</span
                                                    >
                                                    <span
                                                        class="font-semibold text-slate-800"
                                                        >{{
                                                            parsed.porsiTambahan.sampel.toLocaleString(
                                                                "id-ID",
                                                            )
                                                        }}</span
                                                    >
                                                </div>
                                                <div
                                                    class="flex justify-between"
                                                >
                                                    <span
                                                        >• Buffer /
                                                        Cadangan:</span
                                                    >
                                                    <span
                                                        class="font-semibold text-slate-800"
                                                        >{{
                                                            parsed.porsiTambahan.buffer.toLocaleString(
                                                                "id-ID",
                                                            )
                                                        }}</span
                                                    >
                                                </div>
                                                <div
                                                    v-if="
                                                        parsed.porsiTambahan
                                                            .totalPk > 0 ||
                                                        parsed.porsiTambahan
                                                            .totalPb > 0
                                                    "
                                                    class="flex justify-between text-[10.5px] text-slate-500 pt-0.5"
                                                >
                                                    <span>PK / PB:</span>
                                                    <span
                                                        class="font-semibold text-slate-700"
                                                    >
                                                        {{
                                                            parsed.porsiTambahan.totalPk.toLocaleString(
                                                                "id-ID",
                                                            )
                                                        }}
                                                        •
                                                        {{
                                                            parsed.porsiTambahan.totalPb.toLocaleString(
                                                                "id-ID",
                                                            )
                                                        }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Total Akhir -->
                                    <div
                                        class="flex justify-between items-center font-extrabold text-slate-900 pt-2 border-t border-slate-200/80"
                                    >
                                        <span>Total Porsi Akhir:</span>
                                        <span class="text-sm text-blue-700"
                                            >{{
                                                parsed.totalPorsiAkhir.toLocaleString(
                                                    "id-ID",
                                                )
                                            }}
                                            Porsi</span
                                        >
                                    </div>
                                </div>
                            </div>

                            <!-- Foto Dokumentasi Kegiatan (Wajib >= 4, Maks 8, Drag & Drop + Klik Preview) -->
                            <WoDokumentasiPanel
                                :work-order="wo"
                                :show-stored-offer-banner="false"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: KENDALA & PENANGANAN (BAB III) -->
            <div
                v-else-if="activeTab === 'kendala'"
                class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden"
            >
                <div
                    class="px-4 py-3 bg-slate-50/80 border-b border-slate-100 flex items-center justify-between"
                >
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">
                            BAB III - Permasalahan, Kendala, dan Penanganan
                        </h3>
                        <p class="text-xs text-slate-600">
                            Status Kegiatan otomatis mendeteksi hari operasional
                            dari Work Order dan dapat diubah menjadi Operasional
                            atau Tidak Operasional beserta alasannya.
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead
                            class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200"
                        >
                            <tr>
                                <th class="px-3 py-2.5 text-center w-12">No</th>
                                <th class="px-3 py-2.5 w-48">Hari / Tanggal</th>
                                <th class="px-3 py-2.5 w-72">Kegiatan</th>
                                <th class="px-3 py-2.5">Permasalahan</th>
                                <th class="px-3 py-2.5">Penanganan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="(row, idx) in kendalaRows"
                                :key="row.tanggal"
                                class="hover:bg-slate-50/60"
                            >
                                <td
                                    class="px-3 py-2 text-center font-semibold text-slate-500"
                                >
                                    {{ idx + 1 }}
                                </td>
                                <td
                                    class="px-3 py-2 font-semibold text-slate-900"
                                >
                                    <div>{{ formatTanggalIndo(row.tanggal) }}</div>
                                    <div
                                        v-if="row.hasWo"
                                        class="text-[10px] font-medium text-emerald-700 mt-0.5 truncate max-w-[180px]"
                                        :title="row.woList.map((w) => `${w.nomor_wo || ''} ${w.nama_menu || ''}`.trim()).join(', ')"
                                    >
                                        Ada WO ({{ row.woList.map((w) => w.nomor_wo).filter(Boolean).join(", ") || `${row.woList.length} WO` }})
                                    </div>
                                    <div
                                        v-else
                                        class="text-[10.5px] font-medium text-slate-600 mt-0.5"
                                    >
                                        Tidak ada WO
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="space-y-1.5">
                                        <select
                                            :value="row.status"
                                            aria-label="Status kegiatan hari ini"
                                            @change="handleKendalaStatusChange(row, $event)"
                                            :class="[
                                                'w-full h-8 px-2.5 text-xs font-bold rounded-lg border focus-visible:outline-none focus:ring-2 focus:ring-primary/30 cursor-pointer',
                                                row.isOperasional
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : row.hasWo
                                                      ? 'bg-amber-50 text-amber-800 border-amber-300'
                                                      : 'bg-slate-100 text-slate-700 border-slate-300',
                                            ]"
                                        >
                                            <option value="operasional">
                                                Operasional
                                            </option>
                                            <option value="tidak_operasional">
                                                Tidak Operasional
                                            </option>
                                        </select>
                                        <p
                                            v-if="!row.isOperasional && row.hasWo"
                                            class="text-[10.5px] font-semibold text-amber-700"
                                        >
                                            Diubah manual (terdapat WO aktif)
                                        </p>
                                        <div
                                            v-if="!row.isOperasional"
                                            class="space-y-1"
                                        >
                                            <input
                                                v-model="row.alasan"
                                                type="text"
                                                aria-label="Alasan tidak operasional"
                                                placeholder="Alasan tidak operasional (mis. Libur)"
                                                class="w-full h-7 px-2 text-[11px] bg-white border border-slate-200 rounded-md focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                                            />
                                            <p
                                                class="text-[10.5px] text-slate-600 truncate"
                                            >
                                                Tampil:
                                                <strong
                                                    class="text-slate-700"
                                                    >{{ row.kegiatan }}</strong
                                                >
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <input
                                        v-model="row.permasalahan"
                                        type="text"
                                        aria-label="Permasalahan"
                                        class="w-full h-8 px-2.5 text-xs bg-white border border-slate-200 rounded-lg focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                                    />
                                </td>
                                <td class="px-3 py-2">
                                    <input
                                        v-model="row.penanganan"
                                        type="text"
                                        aria-label="Penanganan"
                                        class="w-full h-8 px-2.5 text-xs bg-white border border-slate-200 rounded-lg focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 3: NASKAH BAB I - IV -->
            <div
                v-else-if="activeTab === 'naskah'"
                class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs p-5 space-y-5"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3"
                >
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">
                            Penyesuaian Naskah Laporan (BAB I, BAB II, BAB IV)
                        </h3>
                        <p class="text-xs text-slate-500">
                            Teks awal sudah disesuaikan dengan format standar
                            Laporan Mingguan BGN.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        @click="resetNaskahDefault"
                        class="h-8 px-3 text-xs font-semibold gap-1.5 cursor-pointer"
                    >
                        <RotateCcw class="h-3.5 w-3.5" />
                        <span>Reset Default</span>
                    </Button>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div class="space-y-1.5 lg:col-span-2">
                        <label for="mingguan-latar-belakang" class="text-xs font-bold text-slate-700">
                            BAB I a. Latar Belakang (pisahkan paragraf dengan
                            baris kosong)
                        </label>
                        <textarea
                            id="mingguan-latar-belakang"
                            v-model="latarBelakangInput"
                            rows="7"
                            class="w-full p-3 text-xs leading-relaxed bg-slate-50 border border-slate-200 rounded-xl focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                        ></textarea>
                    </div>

                    <div class="space-y-1.5">
                        <label for="mingguan-tujuan" class="text-xs font-bold text-slate-700">
                            BAB I b. Tujuan (1 poin per baris)
                        </label>
                        <textarea
                            id="mingguan-tujuan"
                            v-model="tujuanInput"
                            rows="4"
                            class="w-full p-3 text-xs leading-relaxed bg-slate-50 border border-slate-200 rounded-xl focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                        ></textarea>
                    </div>

                    <div class="space-y-1.5">
                        <label for="mingguan-sasaran-intro" class="text-xs font-bold text-slate-700">
                            BAB I c. Pengantar Sasaran
                        </label>
                        <textarea
                            id="mingguan-sasaran-intro"
                            v-model="sasaranIntroInput"
                            @input="sasaranIntroDirty = true"
                            rows="4"
                            class="w-full p-3 text-xs leading-relaxed bg-slate-50 border border-slate-200 rounded-xl focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                        ></textarea>
                    </div>

                    <div class="space-y-1.5">
                        <label for="mingguan-persiapan-intro" class="text-xs font-bold text-slate-700">
                            BAB II a. Pengantar Persiapan
                        </label>
                        <textarea
                            id="mingguan-persiapan-intro"
                            v-model="persiapanIntroInput"
                            @input="persiapanIntroDirty = true"
                            rows="3"
                            class="w-full p-3 text-xs leading-relaxed bg-slate-50 border border-slate-200 rounded-xl focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                        ></textarea>
                    </div>

                    <div class="space-y-1.5">
                        <label for="mingguan-persiapan-list" class="text-xs font-bold text-slate-700">
                            BAB II a. Rangkaian Persiapan (1 poin per baris)
                        </label>
                        <textarea
                            id="mingguan-persiapan-list"
                            v-model="persiapanListInput"
                            rows="5"
                            class="w-full p-3 text-xs leading-relaxed bg-slate-50 border border-slate-200 rounded-xl focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                        ></textarea>
                    </div>

                    <div class="space-y-1.5 lg:col-span-2">
                        <label for="mingguan-penutup" class="text-xs font-bold text-slate-700">
                            BAB IV. Penutup
                        </label>
                        <textarea
                            id="mingguan-penutup"
                            v-model="penutupInput"
                            rows="3"
                            class="w-full p-3 text-xs leading-relaxed bg-slate-50 border border-slate-200 rounded-xl focus-visible:outline-none focus:ring-2 focus:ring-primary/30"
                        ></textarea>
                    </div>
                </div>
            </div>

            <!-- TAB 4: PRATINJAU PDF -->
            <div
                v-else-if="activeTab === 'preview'"
                class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs p-4 space-y-3"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div
                        class="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-700"
                    >
                        <FileText class="h-4 w-4 text-primary" />
                        <span>{{
                            pdfFilename || "Pratinjau Dokumen PDF"
                        }}</span>
                        <span
                            v-if="!isAllPhotosFulfilled"
                            class="inline-flex items-center gap-1 rounded-md bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-[10px] font-bold text-amber-800"
                        >
                            Mode Pratinjau &bull; Dokumentasi foto belum lengkap
                        </span>
                    </div>
                    <Button
                        type="button"
                        @click="handleDownloadPdf"
                        :disabled="isGeneratingPdf || !isAllPhotosFulfilled"
                        :title="
                            !isAllPhotosFulfilled
                                ? 'Lengkapi minimal 4 foto per Work Order untuk mengunduh PDF final'
                                : 'Unduh PDF'
                        "
                        class="h-9 px-4 rounded-xl text-xs font-bold gap-1.5 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Download class="h-3.5 w-3.5" />
                        <span>Unduh PDF</span>
                    </Button>
                </div>

                <div
                    v-if="isGeneratingPdf"
                    class="h-[680px] rounded-2xl bg-slate-100 border border-slate-200 p-6 flex flex-col justify-between"
                >
                    <div class="space-y-3 max-w-2xl mx-auto w-full">
                        <div class="h-6 w-64 rounded bg-slate-200 mx-auto"></div>
                        <div class="h-4 w-48 rounded bg-slate-200/80 mx-auto"></div>
                        <div class="h-40 rounded-xl bg-white border border-slate-200 mt-4"></div>
                        <div class="h-40 rounded-xl bg-white border border-slate-200"></div>
                        <div class="h-32 rounded-xl bg-white border border-slate-200"></div>
                    </div>
                    <div class="flex items-center justify-center gap-2 text-slate-600">
                        <Loader2 class="h-5 w-5 animate-spin text-primary" />
                        <span class="text-xs font-semibold">Menyusun dokumen PDF Laporan Mingguan...</span>
                    </div>
                </div>

                <iframe
                    v-else-if="pdfPreviewUrl"
                    :src="pdfPreviewUrl"
                    class="w-full h-[760px] rounded-xl border border-slate-200 bg-slate-100"
                    title="Pratinjau Laporan Mingguan PDF"
                ></iframe>
            </div>
        </div>
        </Deferred>

        <!-- MODAL KOMPRESI MASSAL FOTO TERSIMPAN (> 100 KB) LINTAS WORK ORDER -->
        <Teleport to="body">
            <div
                v-if="
                    storedCompressionModal && oversizedStoredPhotos.length > 0
                "
                role="dialog"
                aria-modal="true"
                aria-labelledby="mingguan-compress-modal-title"
                @keydown.esc="!isCompressingAllStored && (storedCompressionModal = false)"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
                @click.self="
                    !isCompressingAllStored && (storedCompressionModal = false)
                "
            >
                <div
                    class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden"
                >
                    <div
                        class="px-5 py-4 bg-sky-50/90 border-b border-sky-200/80 flex items-start justify-between gap-3"
                    >
                        <div class="flex items-start gap-2.5">
                            <div
                                class="h-9 w-9 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center shrink-0"
                            >
                                <Minimize2 class="h-5 w-5" />
                            </div>
                            <div>
                                <h3
                                    id="mingguan-compress-modal-title"
                                    class="text-sm font-extrabold text-slate-900"
                                >
                                    Kompres Foto Tersimpan (&gt; 100 KB)
                                </h3>
                                <p class="text-[11px] text-slate-600 mt-0.5">
                                    Ditemukan
                                    <strong
                                        >{{
                                            oversizedStoredPhotos.length
                                        }}
                                        foto</strong
                                    >
                                    yang sudah tersimpan namun ukurannya masih
                                    melebihi 100 KB. Kompres dan ganti ke versi
                                    &le; 100 KB?
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="storedCompressionModal = false"
                            aria-label="Tutup modal kompresi foto mingguan"
                            :disabled="isCompressingAllStored"
                            class="text-slate-600 hover:text-slate-900 cursor-pointer disabled:opacity-50"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-5 space-y-3">
                        <div class="space-y-1.5 max-h-56 overflow-y-auto pr-1">
                            <div
                                v-for="{ wo, foto } in oversizedStoredPhotos"
                                :key="foto.uuid"
                                class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="font-semibold text-slate-800 truncate"
                                    >
                                        {{ foto.original_name }}
                                    </p>
                                    <p class="text-[10.5px] text-slate-600">
                                        {{
                                            formatTanggalIndo(
                                                wo.tanggal_distribusi,
                                            )
                                        }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 rounded-md bg-amber-100 text-amber-800 px-2 py-0.5 text-[10px] font-bold"
                                >
                                    {{ formatFileSize(foto.size_bytes) }}
                                </span>
                            </div>
                        </div>

                        <p class="text-[11px] text-slate-600 leading-relaxed">
                            Sistem akan mengompresi masing-masing foto ke &le; 100
                            KB dan otomatis mengganti berkas lama di penyimpanan
                            sehingga kuota ruang tetap hemat.
                        </p>

                        <div
                            v-if="
                                isCompressingAllStored && batchCompressProgress
                            "
                            class="rounded-xl bg-sky-50 border border-sky-200 px-3 py-2.5 space-y-1.5 text-sky-950"
                        >
                            <div
                                class="flex items-center justify-between gap-2 text-[11px] font-bold"
                            >
                                <span class="truncate">
                                    Mengompres &amp; menyimpan ({{
                                        batchCompressProgress.current
                                    }}/{{ batchCompressProgress.total }})
                                </span>
                                <span class="tabular-nums shrink-0"
                                    >{{ batchCompressProgress.percent }}%</span
                                >
                            </div>
                            <div
                                class="h-1.5 w-full rounded-full bg-white overflow-hidden"
                            >
                                <div
                                    class="h-full bg-sky-600 transition-all duration-200 rounded-full"
                                    :style="{
                                        width: `${batchCompressProgress.percent}%`,
                                    }"
                                ></div>
                            </div>
                            <div
                                class="flex items-center justify-between gap-2 text-[10px] text-sky-800"
                            >
                                <span class="truncate">{{
                                    batchCompressProgress.fileName
                                }}</span>
                                <span class="shrink-0 font-semibold">{{
                                    batchCompressProgress.etaText
                                }}</span>
                            </div>
                        </div>
                    </div>

                    <div
                        class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:flex-wrap sm:items-center sm:justify-end gap-2"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            @click="storedCompressionModal = false"
                            :disabled="isCompressingAllStored"
                            class="w-full sm:w-auto h-9 px-3.5 rounded-xl text-xs font-bold cursor-pointer"
                        >
                            Nanti Saja
                        </Button>
                        <Button
                            type="button"
                            @click="handleCompressAllStoredPhotos"
                            :disabled="isCompressingAllStored"
                            class="w-full sm:w-auto h-9 px-4 rounded-xl text-xs font-bold gap-1.5 cursor-pointer bg-sky-600 hover:bg-sky-700 text-white justify-center"
                        >
                            <Loader2
                                v-if="isCompressingAllStored"
                                class="h-3.5 w-3.5 animate-spin"
                            />
                            <Minimize2 v-else class="h-3.5 w-3.5" />
                            <span>{{
                                isCompressingAllStored
                                    ? "Mengompres & Menyimpan..."
                                    : `Kompres Semua (${oversizedStoredPhotos.length})`
                            }}</span>
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- MODAL PERINGATAN KONFIRMASI: UBAH TANGGAL BER-WO MENJADI TIDAK OPERASIONAL -->
        <Teleport to="body">
            <div
                v-if="confirmNonOpModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="mingguan-nonop-modal-title"
                @keydown.esc="cancelSwitchToNonOperasional"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
                @click.self="cancelSwitchToNonOperasional"
            >
                <div
                    class="w-full max-w-md rounded-2xl bg-white border border-amber-200 shadow-lg overflow-hidden"
                >
                    <div
                        class="px-5 py-4 bg-amber-50/90 border-b border-amber-200/80 flex items-start justify-between gap-3"
                    >
                        <div class="flex items-start gap-2.5">
                            <div
                                class="h-9 w-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0"
                            >
                                <AlertTriangle class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 id="mingguan-nonop-modal-title" class="text-sm font-extrabold text-slate-900">
                                    Konfirmasi Status Tidak Operasional
                                </h3>
                                <p class="text-[11px] font-semibold text-amber-800 mt-0.5">
                                    {{ formatTanggalIndo(confirmNonOpModal.tanggal) }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="cancelSwitchToNonOperasional"
                            aria-label="Tutup dialog konfirmasi status"
                            class="text-slate-600 hover:text-slate-900 cursor-pointer"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-5 space-y-3 text-xs text-slate-700 leading-relaxed">
                        <p>
                            Pada tanggal ini tercatat memiliki
                            <strong class="text-slate-900">
                                {{ confirmNonOpModal.woList.length }} Work Order
                            </strong>
                            aktif:
                        </p>
                        <ul class="space-y-1 rounded-xl bg-slate-50 border border-slate-200 p-3 text-[11px]">
                            <li
                                v-for="wo in confirmNonOpModal.woList"
                                :key="wo.id"
                                class="font-semibold text-slate-800"
                            >
                                &bull; {{ wo.nomor_wo || "WO" }} - {{ wo.nama_menu || "Menu Harian" }}
                            </li>
                        </ul>
                        <p class="text-slate-600">
                            Secara otomatis tanggal yang memiliki Work Order berstatus
                            <strong class="text-emerald-700">Operasional</strong>.
                            Apakah Anda yakin tetap ingin mengubah status tanggal ini menjadi
                            <strong class="text-amber-700">Tidak Operasional</strong> pada BAB III Laporan Mingguan?
                        </p>
                    </div>

                    <div
                        class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:flex-wrap sm:items-center sm:justify-end gap-2"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            @click="cancelSwitchToNonOperasional"
                            class="w-full sm:w-auto h-9 px-3.5 rounded-xl text-xs font-bold cursor-pointer"
                        >
                            Batal (Tetap Operasional)
                        </Button>
                        <Button
                            type="button"
                            @click="confirmSwitchToNonOperasional"
                            class="w-full sm:w-auto h-9 px-4 rounded-xl text-xs font-bold cursor-pointer bg-amber-600 hover:bg-amber-700 text-white justify-center"
                        >
                            Ya, Ubah ke Tidak Operasional
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
