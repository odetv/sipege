<script setup>
import "@fontsource/fredoka/600.css";
import "@fontsource/fredoka/700.css";
import "@fontsource/playfair-display/700.css";
import "@fontsource/playfair-display/800.css";
import "@fontsource/playfair-display/900.css";
import "@fontsource/roboto-condensed/500.css";
import "@fontsource/roboto-condensed/600.css";
import "@fontsource/roboto-condensed/700.css";
import { ref, computed, watch, nextTick, onMounted } from "vue";
import { router } from "@inertiajs/vue3";
import { useToast } from "@/Services/toast";
import { ALERGI_OPTIONS } from "@/Services/penerimaManfaatConfig";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import Badge from "@/Components/ui/Badge.vue";
import Button from "@/Components/ui/Button.vue";
import LabelCardItem from "./LabelCardItem.vue";
import LabelCardItemTemplate02 from "./LabelCardItemTemplate02.vue";
import {
    Tag,
    Printer,
    Calendar,
    Clock,
    Utensils,
    PackageCheck,
    Check,
    Layers,
    Edit3,
    Download,
    FileText,
    Loader2,
    CheckCircle2,
    AlertCircle,
    X,
    Plus,
    Trash2,
    Save,
    BookmarkCheck,
    ArrowLeft,
    Coins,
    Flame,
    Building2,
    RotateCcw,
    AlertTriangle,
    ShieldAlert,
    PlusCircle,
    Minus,
    PhoneCall,
    Database,
    Palette,
    Ban,
    ChevronDown,
    ChevronUp,
} from "lucide-vue-next";
import {
    downloadPdfSingleMode,
    downloadPdfA4GridMode,
    printPdfSingleMode,
    calculateA4TotalPages,
    downloadPdfTemplate02SingleMode,
    downloadPdfTemplate02A4GridMode,
    printPdfTemplate02SingleMode,
    getSocialMediaTpl02,
} from "../labelPdfHelper.js";
import { confirmLogoWarningIfNeeded } from "@/Services/unitLogoResolver";
import {
    getRincianBatasMakanList,
    getDefaultBatasMakan,
} from "@/Services/penerimaManfaatConfig";

const props = defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    kelompokList: {
        type: Array,
        default: () => [],
    },
    workOrders: {
        type: Array,
        default: () => [],
    },
    initialActiveWo: {
        type: Object,
        default: null,
    },
    editingLabel: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(["cancel-edit"]);

function getTodayDateString() {
    const d = new Date();
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, "0");
    const day = String(d.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
}

const todayStr = getTodayDateString();

// Mode cetak label: 'auto' (Sesuai Work Order) | 'manual' (Input Bebas)
const labelMode = ref("auto");

// Pilihan Template Desain Label: 'template-01' (Grafis Modern) | 'template-02' (Standar Excel / Teks Murni)
const selectedTemplateId = ref("template-02");

// Default Kustomisasi Warna Template 02: Langsung Tanpa Warna (#ffffff)
const defaultTemplate02Colors = {
    areaPerekat: "#ffffff",
    headerSppg: "#ffffff",
    menuLabel: "#ffffff",
    menuValue: "#ffffff",
    tglLabel: "#ffffff",
    tglValue: "#ffffff",
    batasKonsumsi: "#ffffff",
    batasKonsumsiVal: "#ffffff",
    kontak: "#ffffff",
    giziHeader: "#ffffff",
    giziBody: "#ffffff",
    footer: "#ffffff",
};

// Palet warna standar BGN yang saat ini sudah digunakan
const presetWarnaBgnTemplate02 = {
    areaPerekat: "#ffffff",
    headerSppg: "#ffffff",
    menuLabel: "#9DC3E6",
    menuValue: "#BDD7EE",
    tglLabel: "#9DC3E6",
    tglValue: "#BDD7EE",
    batasKonsumsi: "#9DC3E6",
    batasKonsumsiVal: "#BDD7EE",
    kontak: "#E2EFDA",
    giziHeader: "#FFE699",
    giziBody: "#FFF2CC",
    footer: "#FFC000",
};

const template02Colors = ref({ ...defaultTemplate02Colors });

const isTemplate02Colored = computed(() => {
    return Object.values(template02Colors.value).some(
        (val) => val && val.toLowerCase() !== "#ffffff" && val !== "transparent" && val !== "none",
    );
});

const template02Sections = [
    { key: "menuLabel", label: "Judul Menu (Header)", desc: "Kotak kiri MENU & jenis porsi", presetColor: "#9DC3E6" },
    { key: "menuValue", label: "Isi Menu Makanan", desc: "Kotak kanan rincian masakan", presetColor: "#BDD7EE" },
    { key: "tglLabel", label: "Header Tanggal Produksi", desc: "Kotak kiri TANGGAL/WAKTU PRODUKSI", presetColor: "#9DC3E6" },
    { key: "tglValue", label: "Isi Tanggal Produksi", desc: "Kotak tanggal produksi makanan", presetColor: "#BDD7EE" },
    { key: "batasKonsumsi", label: "Waktu Batas Konsumsi", desc: "Kotak batas aman konsumsi makanan", presetColor: "#9DC3E6" },
    { key: "kontak", label: "Kontak Pengaduan", desc: "Kotak info medsos & email BGN", presetColor: "#E2EFDA" },
    { key: "giziHeader", label: "Header Tabel Gizi", desc: "Baris judul Kandungan Gizi, PK, PB", presetColor: "#FFE699" },
    { key: "giziBody", label: "Isi Tabel Gizi", desc: "5 baris nutrisi (Energi, Karbo, dsb)", presetColor: "#FFF2CC" },
    { key: "footer", label: "Banner Peringatan (Bawah)", desc: "Larangan membawa pulang makanan", presetColor: "#FFC000" },
    { key: "headerSppg", label: "Header SPPG & Logo", desc: "Area instansi & logo BGN atas", presetColor: "#ffffff" },
    { key: "areaPerekat", label: "Area Perekat Label", desc: "Area garis putus-putus paling atas", presetColor: "#ffffff" },
];

const clearSectionColor = (key) => {
    template02Colors.value[key] = "#ffffff";
    if (key === "batasKonsumsi") {
        template02Colors.value.batasKonsumsiVal = "#ffffff";
    }
};

const applySectionPresetColor = (key) => {
    template02Colors.value[key] = presetWarnaBgnTemplate02[key] || "#ffffff";
    if (key === "batasKonsumsi") {
        template02Colors.value.batasKonsumsiVal = presetWarnaBgnTemplate02.batasKonsumsiVal || "#ffffff";
    }
};

const applyPresetWarnaTemplate02 = () => {
    template02Colors.value = { ...presetWarnaBgnTemplate02 };
};

const clearAllTemplate02Colors = () => {
    template02Colors.value = { ...defaultTemplate02Colors };
};

const resetAllTemplate02Colors = () => {
    template02Colors.value = { ...defaultTemplate02Colors };
};

/* Kustomisasi warna Template 01 (default polos #ffffff) */
const defaultTemplate01Colors = {
    menuBadge: "#ffffff",
    menuBody: "#ffffff",
    tglBox: "#ffffff",
    waktuBox: "#ffffff",
    laranganBox: "#ffffff",
    kontakBox: "#ffffff",
    giziBox: "#ffffff",
    footerPorsi: "#ffffff",
    garisEmas: "#ffffff",
    areaPerekat: "#ffffff",
};

// Palet warna standar BGN Template 01 (warna yang saat ini ada)
const presetWarnaBgnTemplate01 = {
    menuBadge: "#3b72c2",
    menuBody: "#eff6ff",
    tglBox: "#f1f6fd",
    waktuBox: "#fff2e8",
    laranganBox: "#fff2f2",
    kontakBox: "#f1f6fd",
    giziBox: "#f1f6fd",
    footerPorsi: "#5a94e2",
    garisEmas: "#ca8a04",
    areaPerekat: "#f8fafd",
};

const template01Colors = ref({ ...defaultTemplate01Colors });

const isTemplate01Colored = computed(() => {
    return Object.values(template01Colors.value).some(
        (val) => val && val.toLowerCase() !== "#ffffff" && val !== "transparent" && val !== "none",
    );
});

const template01Sections = [
    { key: "menuBadge", label: "Badge Menu / Alergi", desc: "Kotak kiri MENU / ALERGI / TAMBAHAN", presetColor: "#3b72c2" },
    { key: "menuBody", label: "Kotak Menu Makanan", desc: "Kotak kanan rincian masakan", presetColor: "#eff6ff" },
    { key: "tglBox", label: "Kotak Tanggal Produksi", desc: "Kotak tanggal & jam produksi", presetColor: "#f1f6fd" },
    { key: "waktuBox", label: "Kotak Batas Konsumsi", desc: "Kotak batas maksimal konsumsi", presetColor: "#fff2e8" },
    { key: "laranganBox", label: "Kotak Larangan Konsumsi", desc: "Peringatan dilarang membawa pulang", presetColor: "#fff2f2" },
    { key: "kontakBox", label: "Kotak Kontak Pengaduan", desc: "Kotak memanjang info kontak BGN", presetColor: "#f1f6fd" },
    { key: "giziBox", label: "Kotak Nilai Gizi (PK & PB)", desc: "5 baris kotak nilai nutrisi", presetColor: "#f1f6fd" },
    { key: "footerPorsi", label: "Badge Footer Porsi", desc: "Badge Porsi Kecil & Porsi Besar", presetColor: "#5a94e2" },
    { key: "garisEmas", label: "Garis Pembatas Emas", desc: "Garis horizontal pemisah header BGN", presetColor: "#ca8a04" },
    { key: "areaPerekat", label: "Area Perekat Label", desc: "Area garis putus-putus paling atas", presetColor: "#f8fafd" },
];

const clearSectionColorTpl01 = (key) => {
    template01Colors.value[key] = "#ffffff";
};

const applySectionPresetColorTpl01 = (key) => {
    template01Colors.value[key] = presetWarnaBgnTemplate01[key] || "#ffffff";
};

const applyPresetWarnaTemplate01 = () => {
    template01Colors.value = { ...presetWarnaBgnTemplate01 };
};

const clearAllTemplate01Colors = () => {
    template01Colors.value = { ...defaultTemplate01Colors };
};

const resetAllTemplate01Colors = () => {
    template01Colors.value = { ...defaultTemplate01Colors };
};

// Selected Work Order ID
const selectedWoId = ref(
    props.initialActiveWo?.id ||
        props.workOrders.find(
            (w) => (w.tanggal || "").substring(0, 10) === todayStr,
        )?.id ||
        props.workOrders[0]?.id ||
        null,
);

const todayWorkOrder = computed(() => {
    if (!props.workOrders || props.workOrders.length === 0) return null;
    return (
        props.workOrders.find(
            (w) => (w.tanggal || "").substring(0, 10) === todayStr,
        ) || null
    );
});

const activeWorkOrder = computed(() => {
    if (labelMode.value !== "auto") return null;
    if (!props.workOrders || props.workOrders.length === 0) return null;
    if (selectedWoId.value) {
        const target = String(selectedWoId.value);
        const found = props.workOrders.find(
            (w) =>
                String(w.id) === target ||
                String(w.nomor_wo) === target ||
                String(w.uuid) === target ||
                String(w.db_id) === target,
        );
        if (found) return found;
    }
    return todayWorkOrder.value || props.workOrders[0];
});

// Parameter Identitas & Header
const namaSppg = ref(props.unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)");
const zonaWaktu = ref("WITA");

// Parameter Area Isolasi / Perekat Kemasan (cm) - Default 1.5cm
const tinggiIsolasiCm = ref(1.5);

// Parameter Waktu
const tanggalProduksi = ref(todayStr);
const jamProduksi = ref("12:14");
const gunakanJamProduksi = ref(false);
const tanggalExpired = ref(todayStr);
const jamExpired = ref("12:14");
const gunakanJamExpired = ref(false);

// Opsi Batas Konsumsi pada Mode Otomatis ('jam' = mengacu waktu batas makan masing2 PM, 'teks' = by teks baku/kustom)
const tipeBatasKonsumsiAuto = ref("jam");

function getBatasMakanDistribution(kelompok) {
    if (!kelompok) {
        return [{ jam: "11:00", count: 1, ratio: 1 }];
    }
    const rincianList = getRincianBatasMakanList(kelompok).filter(
        (r) => r.is_menerima !== false,
    );
    if (!rincianList || rincianList.length === 0) {
        const defaultJam = getDefaultBatasMakan(kelompok?.nama_kelompok, "");
        return [
            {
                jam: defaultJam,
                count: Number(kelompok?.total_penerima) || 1,
                ratio: 1,
            },
        ];
    }

    const mapJam = {};
    let totalPorsiRincian = 0;
    for (const r of rincianList) {
        const jam = String(
            r.waktu_batas_makan ||
                getDefaultBatasMakan(kelompok?.nama_kelompok, r.sub_kategori),
        ).trim();
        const porsi = Number(r.total) || 0;
        if (!mapJam[jam]) {
            mapJam[jam] = 0;
        }
        mapJam[jam] += porsi;
        totalPorsiRincian += porsi;
    }

    const entries = Object.entries(mapJam);
    if (entries.length === 0) {
        const defaultJam = getDefaultBatasMakan(kelompok?.nama_kelompok, "");
        return [
            {
                jam: defaultJam,
                count: Number(kelompok?.total_penerima) || 1,
                ratio: 1,
            },
        ];
    }

    return entries.map(([jam, count]) => ({
        jam,
        count,
        ratio:
            totalPorsiRincian > 0
                ? count / totalPorsiRincian
                : 1 / entries.length,
    }));
}

// Parameter Waktu Maksimal & Larangan
const waktuMaksimal = ref("2 JAM SETELAH DITERIMA!");
const teksLaranganHeader = ref("MAKANAN INI HANYA UNTUK DIKONSUMSI DI TEMPAT.");
const teksLaranganSub = ref("DILARANG MEMBAWA PULANG!");

// Parameter Kontak Pengaduan (Template 01 & 02: Tampil di Sumber Data Otomatis WO maupun Input Manual)
const defaultSmInit = getSocialMediaTpl02(namaSppg.value);
const kontakPengaduanBaris1 = ref("Email: halo@bgn.go.id");
const kontakPengaduanBaris2 = ref(defaultSmInit.ig);
const kontakPengaduanBaris3 = ref(defaultSmInit.tiktok);
const kontakPengaduanBaris4 = ref(defaultSmInit.fb);
const isKontakEdited = ref(false);
const showAreaPerekatSection = ref(false);
const showKontakPengaduanSection = ref(false);
const showKustomisasiWarnaSection = ref(false);
const showSasaranAlergenSection = ref(false);
const showSasaranKelompokSection = ref(false);
const showCadanganLabelSection = ref(false);

const syncKontakOtomatis = (sppgName = namaSppg.value) => {
    const sm = getSocialMediaTpl02(sppgName);
    kontakPengaduanBaris1.value = "Email: halo@bgn.go.id";
    kontakPengaduanBaris2.value = sm.ig;
    kontakPengaduanBaris3.value = sm.tiktok;
    kontakPengaduanBaris4.value = sm.fb;
    isKontakEdited.value = false;
};

watch(namaSppg, (newVal) => {
    if (!isKontakEdited.value) {
        syncKontakOtomatis(newVal);
    }
});

// Mode Tab Editor/Preview Label Aktif: 'normal' | 'alergi'
const activeLabelTab = ref("normal");

// Parameter Komponen Menu Makanan Porsi Normal
const menuItems = ref([
    "Nasi Putih",
    "Ayam Crispy",
    "Tempe Manis Dadu",
    "Selada, Timun",
    "Melon",
]);

// Parameter Komponen Menu Makanan Porsi Alergi (Diet Khusus)
const menuItemsAlergi = ref([
    "Nasi Putih",
    "Ayam Crispy (Bebas Telur)",
    "Tempe Manis Dadu",
    "Selada, Timun",
    "Melon",
]);

// Pilihan Jenis Alergi & Custom Tag Banner
const selectedJenisAlergi = ref("Semua Alergi");
const customTagAlergi = ref("");

// ─── State Konfigurasi Manual Porsi Normal & Alergi ───────────────────────────
const manualPorsiNormal = ref(0);
const manualAllergyConfigs = ref({});
const selectedManualAllergies = ref([]);
const activeEditingAllergy = ref("");
const customAllergyInput = ref("");

// Parameter Kandungan Gizi Porsi Normal
const giziData = ref({
    energi_pb: "624",
    prot_pb: "29.8",
    lmk_pb: "18.8",
    karbo_pb: "82.4",
    serat_pb: "2.0",
    energi_pk: "469",
    prot_pk: "23.4",
    lmk_pk: "15.0",
    karbo_pk: "58.9",
    serat_pk: "1.5",
});

// Parameter Kandungan Gizi Porsi Alergi
const giziDataAlergi = ref({
    energi_pb: "624",
    prot_pb: "29.8",
    lmk_pb: "18.8",
    karbo_pb: "82.4",
    serat_pb: "2.0",
    energi_pk: "469",
    prot_pk: "23.4",
    lmk_pk: "15.0",
    karbo_pk: "58.9",
    serat_pk: "1.5",
});

// Filter Cetak / Download: 'semua' | 'normal' | 'alergi' (Default: semua porsi agar label normal & alergi ikut terunduh lengkap)
const filterCetakTipe = ref("semua");
const selectedMenuFilter = ref("all");
const woMenusList = computed(() => {
    const wo = activeWorkOrder.value;
    if (!wo) return [];
    if (Array.isArray(wo.menus) && wo.menus.length > 0) return wo.menus;
    if (wo.catatan && typeof wo.catatan === "object" && Array.isArray(wo.catatan.menus)) {
        return wo.catatan.menus;
    }
    return [];
});

watch(selectedWoId, () => {
    selectedMenuFilter.value = "all";
});

watch(selectedMenuFilter, (mk) => {
    if (mk === "all" || woMenusList.value.length <= 1) return;
    const mv = woMenusList.value.find((m) => (m.menu_key || "menu_1") === mk);
    if (!mv) return;
    if (Array.isArray(mv.sub_menus) && mv.sub_menus.filter(Boolean).length > 0) {
        menuItems.value = mv.sub_menus.filter(Boolean);
    }
    giziData.value = getGiziDataForKelompok({ menu_key: mk });
});

// Konfigurasi per-alergi untuk Mode Otomatis (Work Order)
const autoAllergyConfigs = ref({});
const activeEditingAllergyAuto = ref("");
const currentAutoEditingAllergy = computed(() => {
    if (
        selectedJenisAlergi.value &&
        selectedJenisAlergi.value !== "Semua Alergi"
    ) {
        return selectedJenisAlergi.value;
    }
    return activeEditingAllergyAuto.value || detectedAlergiList.value[0] || "";
});

// Parameter Rincian Harga Satuan per Item
const hargaItems = ref([
    { nama: "Nasi Putih", harga_pb: 1155, harga_pk: 770 },
    { nama: "Ayam Crispy", harga_pb: 5812, harga_pk: 4838 },
    { nama: "Tempe Manis Dadu", harga_pb: 1085, harga_pk: 844 },
    { nama: "Selada, Timun", harga_pb: 1046, harga_pk: 792 },
    { nama: "Melon", harga_pb: 1931, harga_pk: 1931 },
]);

// Kelompok Penerima Manfaat
const activeKelompokList = computed(() => {
    if (labelMode.value === "manual") {
        return (props.kelompokList || []).map((k) => ({
            ...k,
            is_menerima: true,
            rincian: k.rincian || [],
        }));
    }

    const wo = activeWorkOrder.value;
    if (!wo || !wo.kelompoks || wo.kelompoks.length === 0) {
        return (props.kelompokList || []).map((k) => ({
            ...k,
            is_menerima: true,
            rincian: k.rincian || [],
        }));
    }

    return wo.kelompoks.map((savedK) => {
        const masterK =
            (props.kelompokList || []).find(
                (mk) =>
                    (savedK.kelompok_id && mk.id === savedK.kelompok_id) ||
                    (savedK.id && mk.id === savedK.id) ||
                    mk.nama_kelompok === savedK.nama_kelompok,
            ) || {};
        const masterRincian = Array.isArray(masterK.rincian) ? masterK.rincian : [];
        const savedRincian = Array.isArray(savedK.rincian) ? savedK.rincian : [];
        const mergedRincian = (savedRincian.length > 0 ? savedRincian : masterRincian).map((sr) => {
            const mr = masterRincian.find((m) => m.sub_kategori === sr.sub_kategori);
            return {
                ...sr,
                waktu_batas_makan:
                    sr.waktu_batas_makan ||
                    mr?.waktu_batas_makan ||
                    getDefaultBatasMakan(savedK.nama_kelompok || masterK.nama_kelompok, sr.sub_kategori),
                is_menerima: sr.is_menerima !== undefined ? sr.is_menerima : mr?.is_menerima !== false,
                total: sr.total !== undefined ? sr.total : mr?.total || 0,
            };
        });

        return {
            ...masterK,
            id: savedK.kelompok_id || savedK.id || masterK.id,
            kelompok_id: savedK.kelompok_id || masterK.id,
            nama_kelompok: savedK.nama_kelompok || masterK.nama_kelompok,
            kategori: savedK.kategori || masterK.kategori,
            is_menerima: savedK.is_menerima !== false,
            total_porsi_kecil:
                savedK.total_porsi_kecil !== undefined
                    ? Number(savedK.total_porsi_kecil)
                    : (savedK.porsi_kecil !== undefined ? Number(savedK.porsi_kecil) : Number(masterK.total_porsi_kecil || 0)),
            total_porsi_besar:
                savedK.total_porsi_besar !== undefined
                    ? Number(savedK.total_porsi_besar)
                    : (savedK.porsi_besar !== undefined ? Number(savedK.porsi_besar) : Number(masterK.total_porsi_besar || 0)),
            total_penerima:
                savedK.total_penerima !== undefined
                    ? Number(savedK.total_penerima)
                    : Number(masterK.total_penerima || 0),
            detail_alergi:
                savedK.detail_alergi || savedK.keterangan_alergi || masterK.keterangan_alergi || [],
            rincian: mergedRincian,
        };
    });
});

// Helper normalisasi nama alergi untuk pencocokan toleran prefix "Alergi:" dan case
function normalizeAllergyName(name) {
    if (!name) return "";
    let s = String(
        typeof name === "object"
            ? name.value || name.label || name.jenis_alergi || ""
            : name,
    );
    return s
        .trim()
        .replace(/^alergi\s*[:\-]?\s*/i, "")
        .trim()
        .toLowerCase();
}

function matchAllergyKey(k1, k2) {
    if (!k1 || !k2) return false;
    const s1 = String(
        typeof k1 === "object"
            ? k1.value || k1.label || k1.jenis_alergi || ""
            : k1,
    )
        .trim()
        .toLowerCase();
    const s2 = String(
        typeof k2 === "object"
            ? k2.value || k2.label || k2.jenis_alergi || ""
            : k2,
    )
        .trim()
        .toLowerCase();
    if (s1 === s2) return true;
    const n1 = normalizeAllergyName(s1);
    const n2 = normalizeAllergyName(s2);
    return n1.length > 0 && n1 === n2;
}

// Daftar Jenis Alergi yang Terdeteksi (Hanya yang terdampak dan memang dikonfigurasi pada Work Order saat Mode Otomatis)
const detectedAlergiList = computed(() => {
    if (labelMode.value === "auto") {
        const wo = activeWorkOrder.value;
        if (!wo) return [];

        const configuredSet = new Set();

        // 1. Ambil HANYA jenis alergi yang memang dikonfigurasi/dipilih memiliki menu pengganti di sub_menu_alergi WO
        if (wo.sub_menu_alergi) {
            let subMenus = [];
            if (Array.isArray(wo.sub_menu_alergi)) {
                subMenus = wo.sub_menu_alergi;
            } else if (typeof wo.sub_menu_alergi === "object") {
                subMenus = Object.values(wo.sub_menu_alergi).flat();
            }
            for (const sm of subMenus) {
                if (sm) {
                    const val =
                        typeof sm === "object"
                            ? sm.jenis_alergi?.value ||
                              sm.jenis_alergi ||
                              sm.alergen ||
                              sm.nama_alergi
                            : sm;
                    if (
                        val &&
                        typeof val === "string" &&
                        val.trim() &&
                        !val.toLowerCase().startsWith("sub_menu_")
                    ) {
                        configuredSet.add(val.trim());
                    }
                }
            }
        }

        // 2. Ambil dari items / bahan WO yang memiliki tipe_porsi 'alergi'
        if (Array.isArray(wo.items)) {
            for (const it of wo.items) {
                if (
                    it.tipe_porsi === "alergi" &&
                    it.jenis_alergi &&
                    typeof it.jenis_alergi === "string" &&
                    it.jenis_alergi.trim()
                ) {
                    configuredSet.add(it.jenis_alergi.trim());
                }
            }
        }

        // 3. Fallback HANYA jika WO manual/khusus tanpa sub_menu_alergi, periksa akg_alergi yang memiliki nilai riil (> 0)
        if (configuredSet.size === 0 && wo.akg_alergi && typeof wo.akg_alergi === "object") {
            Object.entries(wo.akg_alergi).forEach(([k, data]) => {
                if (k && typeof k === "string" && k.trim() && data) {
                    const pkEnergi = Number(data.akg_pk?.energi ?? data.pk?.energi ?? 0);
                    const pbEnergi = Number(data.akg_pb?.energi ?? data.pb?.energi ?? 0);
                    const pkProtein = Number(data.akg_pk?.protein ?? data.pk?.protein ?? 0);
                    const pbProtein = Number(data.akg_pb?.protein ?? data.pb?.protein ?? 0);
                    if (pkEnergi > 0 || pbEnergi > 0 || pkProtein > 0 || pbProtein > 0) {
                        configuredSet.add(k.trim());
                    }

                }
            });
        }

        // Jika di WO tidak ada menu alergi yang dikonfigurasi / dipilih, maka tidak ada varian alergi untuk WO ini
        if (configuredSet.size === 0) {
            return [];
        }

        // 4. Filter: HANYA tampilkan jenis alergi yang porsi penerimanya (PK + PB) > 0 di kelompok sasaran aktif WO
        const groups = activeKelompokList.value || [];
        const validList = Array.from(configuredSet).filter((jenis) => {
            if (!jenis) return false;
            let count = 0;
            for (const g of groups) {
                if (g.is_menerima === false) continue;
                const details = g.detail_alergi || g.keterangan_alergi || [];
                if (Array.isArray(details)) {
                    for (const d of details) {
                        if (typeof d === "object") {
                            const j = (d.jenis_alergi || d.nama || "").trim();
                            if (matchAllergyKey(j, jenis)) {
                                count +=
                                    (Number(d.porsi_kecil) || 0) +
                                    (Number(d.porsi_besar) || 0) +
                                    (Number(d.jumlah) || 0);
                            }
                        } else if (
                            typeof d === "string" &&
                            matchAllergyKey(d.trim(), jenis)
                        ) {
                            count += 1;
                        }
                    }
                }
            }
            return count > 0;
        });

        return validList;
    }

    // Mode Manual: ambil dari master kelompok atau opsi umum
    const groups = activeKelompokList.value || [];
    for (const g of groups) {
        const details = g.detail_alergi || g.keterangan_alergi || [];
        if (Array.isArray(details)) {
            for (const d of details) {
                if (typeof d === "string" && d.trim()) {
                    list.add(d.trim());
                } else if (typeof d === "object" && d?.jenis_alergi) {
                    list.add(d.jenis_alergi.trim());
                }
            }
        }
    }
    const arr = Array.from(list).filter(Boolean);
    return arr.length > 0
        ? arr
        : [
              "Telur",
              "Seafood / Udang",
              "Kacang-kacangan",
              "Ikan",
              "Gluten / Gandum",
          ];
});

// ─── Daftar Seluruh Opsi Alergen yang Tersedia di Mode Manual ─────────────────
const availableAllergiesList = computed(() => {
    const set = new Set();
    // 1. Dari master kelompok
    detectedAlergiList.value.forEach((a) => {
        if (a && typeof a === "string" && a.trim()) set.add(a.trim());
    });
    // 2. Dari daftar opsi alergi terpusat (database/data/alergi_options.json)
    ALERGI_OPTIONS.forEach((opt) => {
        if (opt?.value) set.add(opt.value);
    });
    // 3. Tambahan custom yang pernah diinput
    Object.keys(manualAllergyConfigs.value).forEach((a) => {
        if (a && typeof a === "string" && a.trim()) set.add(a.trim());
    });
    return Array.from(set);
});

// Helper cari porsi alergi bawaan dari master kelompok
function getInitialGroupAllergyPorsi(jenis) {
    let count = 0;
    for (const k of activeKelompokList.value) {
        const details = k.detail_alergi || k.keterangan_alergi || [];
        if (Array.isArray(details)) {
            for (const d of details) {
                if (typeof d === "object") {
                    const j = (d.jenis_alergi || d.nama || "").trim();
                    if (j.toLowerCase() === jenis.toLowerCase()) {
                        count +=
                            (Number(d.porsi_kecil) || 0) +
                            (Number(d.porsi_besar) || 0) +
                            (Number(d.jumlah) || 0);
                    }
                } else if (
                    typeof d === "string" &&
                    d.trim().toLowerCase() === jenis.toLowerCase()
                ) {
                    count += 1;
                }
            }
        }
    }
    return count;
}

// Helper Multi-Menu per KPM untuk Label Kemasan
function getWoMenuVariantForKelompok(k) {
    const wo = activeWorkOrder.value;
    if (!wo || !Array.isArray(wo.menus) || wo.menus.length <= 1) return null;
    const key = k?.menu_key || "menu_1";
    return wo.menus.find((m) => (m.menu_key || "menu_1") === key) || wo.menus[0] || null;
}

function getMenuItemsForKelompok(k) {
    const variant = getWoMenuVariantForKelompok(k);
    if (variant && Array.isArray(variant.sub_menus) && variant.sub_menus.filter(Boolean).length > 0) {
        return variant.sub_menus.filter(Boolean);
    }
    return [...menuItems.value];
}

function getGiziDataForKelompok(k) {
    const variant = getWoMenuVariantForKelompok(k);
    if (!variant) return { ...giziData.value };
    const pb = variant.akg_pb || {};
    const pk = variant.akg_pk || {};
    return {
        energi_pb: String(pb.energi ?? pb.energy ?? giziData.value?.energi_pb ?? "624"),
        prot_pb: String(pb.protein ?? pb.prot ?? giziData.value?.prot_pb ?? "25.2"),
        lmk_pb: String(pb.lemak ?? pb.lmk ?? giziData.value?.lmk_pb ?? "17.7"),
        karbo_pb: String(pb.karbohidrat ?? pb.karbo ?? giziData.value?.karbo_pb ?? "69.6"),
        serat_pb: String(pb.serat ?? giziData.value?.serat_pb ?? "3.8"),
        energi_pk: String(pk.energi ?? pk.energy ?? giziData.value?.energi_pk ?? "384.2"),
        prot_pk: String(pk.protein ?? pk.prot ?? giziData.value?.prot_pk ?? "21.4"),
        lmk_pk: String(pk.lemak ?? pk.lmk ?? giziData.value?.lmk_pk ?? "14.2"),
        karbo_pk: String(pk.karbohidrat ?? pk.karbo ?? giziData.value?.karbo_pk ?? "45.7"),
        serat_pk: String(pk.serat ?? giziData.value?.serat_pk ?? "2.6"),
    };
}

// Pastikan konfigurasi manual ada untuk jenis alergi tertentu
function ensureManualAllergyConfig(jenis) {
    if (!manualAllergyConfigs.value[jenis]) {
        const initialPorsi = getInitialGroupAllergyPorsi(jenis);
        const defaultMenu = menuItems.value.map((m, idx) => {
            if (idx === 1) return `${m} (Bebas ${jenis})`;
            return m;
        });

        manualAllergyConfigs.value[jenis] = {
            porsi: initialPorsi > 0 ? initialPorsi : 1,
            menuItems:
                defaultMenu.length > 0
                    ? [...defaultMenu]
                    : [
                          "Nasi Putih",
                          `Lauk (Bebas ${jenis})`,
                          "Tempe",
                          "Sayur",
                          "Buah",
                      ],
            giziData: { ...giziData.value },
        };
    }
    return manualAllergyConfigs.value[jenis];
}

// Toggle status aktif apakah jenis alergi ini dipilih untuk dibuatkan label
function toggleAllergySelected(jenis) {
    ensureManualAllergyConfig(jenis);
    const idx = selectedManualAllergies.value.indexOf(jenis);
    if (idx >= 0) {
        selectedManualAllergies.value.splice(idx, 1);
        if (activeEditingAllergy.value === jenis) {
            activeEditingAllergy.value = selectedManualAllergies.value[0] || "";
        }
    } else {
        selectedManualAllergies.value.push(jenis);
        if (
            !manualAllergyConfigs.value[jenis].porsi ||
            manualAllergyConfigs.value[jenis].porsi <= 0
        ) {
            const initialPorsi = getInitialGroupAllergyPorsi(jenis);
            manualAllergyConfigs.value[jenis].porsi =
                initialPorsi > 0 ? initialPorsi : 1;
        }
        activeEditingAllergy.value = jenis;
    }
}

function selectAllDetectedAllergies() {
    detectedAlergiList.value.forEach((jenis) => {
        ensureManualAllergyConfig(jenis);
        if (!selectedManualAllergies.value.includes(jenis)) {
            selectedManualAllergies.value.push(jenis);
        }
    });
    if (
        !activeEditingAllergy.value &&
        selectedManualAllergies.value.length > 0
    ) {
        activeEditingAllergy.value = selectedManualAllergies.value[0];
    }
}

function clearAllSelectedAllergies() {
    selectedManualAllergies.value = [];
    activeEditingAllergy.value = "";
}

function addNewCustomAllergy() {
    const val = (customAllergyInput.value || "").trim();
    if (!val) return;
    ensureManualAllergyConfig(val);
    if (!selectedManualAllergies.value.includes(val)) {
        selectedManualAllergies.value.push(val);
    }
    activeEditingAllergy.value = val;
    customAllergyInput.value = "";
}

function initManualConfigsFromGroups(force = false) {
    if (!props.kelompokList || props.kelompokList.length === 0) return;
    if (
        !force &&
        Object.keys(manualAllergyConfigs.value).length > 0 &&
        manualPorsiNormal.value > 0
    )
        return;

    let totalPmAll = 0;
    const allergyPorsiMap = {};

    props.kelompokList.forEach((k) => {
        const pk = Number(k.total_porsi_kecil) || 0;
        const pb = Number(k.total_porsi_besar) || 0;
        const pm = Number(k.total_penerima) || pk + pb;
        totalPmAll += pm;

        const details = k.detail_alergi || k.keterangan_alergi || [];
        if (Array.isArray(details)) {
            details.forEach((d) => {
                let jenis = "";
                let count = 0;
                if (typeof d === "object") {
                    jenis = (d.jenis_alergi || d.nama || "").trim();
                    count =
                        (Number(d.porsi_kecil) || 0) +
                        (Number(d.porsi_besar) || 0) +
                        (Number(d.jumlah) || 0);
                } else if (typeof d === "string" && d.trim()) {
                    jenis = d.trim();
                    count = 1;
                }
                if (jenis) {
                    allergyPorsiMap[jenis] =
                        (allergyPorsiMap[jenis] || 0) + count;
                }
            });
        }
    });

    let totalAlergiFound = 0;
    const initialSelected = [];
    const configs = { ...manualAllergyConfigs.value };

    Object.entries(allergyPorsiMap).forEach(([jenis, porsi]) => {
        totalAlergiFound += porsi;
        if (!initialSelected.includes(jenis)) initialSelected.push(jenis);
        if (!configs[jenis]) {
            configs[jenis] = {
                porsi: porsi,
                menuItems: menuItems.value.map((m, idx) =>
                    idx === 1 ? `${m} (Bebas ${jenis})` : m,
                ),
                giziData: { ...giziData.value },
            };
        } else if (force) {
            configs[jenis].porsi = porsi;
        }
    });

    // Daftarkan juga seluruh detectedAlergiList
    detectedAlergiList.value.forEach((jenis) => {
        if (!configs[jenis]) {
            configs[jenis] = {
                porsi: 0,
                menuItems: menuItems.value.map((m, idx) =>
                    idx === 1 ? `${m} (Bebas ${jenis})` : m,
                ),
                giziData: { ...giziData.value },
            };
        }
    });

    manualAllergyConfigs.value = configs;
    if (selectedManualAllergies.value.length === 0 || force) {
        selectedManualAllergies.value =
            initialSelected.length > 0
                ? initialSelected
                : detectedAlergiList.value.slice(0, 1);
    }
    if (!activeEditingAllergy.value) {
        activeEditingAllergy.value =
            selectedManualAllergies.value[0] ||
            detectedAlergiList.value[0] ||
            "";
    }

    if (manualPorsiNormal.value === 0 || force) {
        manualPorsiNormal.value = Math.max(0, totalPmAll - totalAlergiFound);
    }
}

function syncNormalPorsiFromKelompok() {
    let totalPm = 0;
    printableKelompokList.value.forEach((k) => {
        const pk = Number(k.total_porsi_kecil) || 0;
        const pb = Number(k.total_porsi_besar) || 0;
        totalPm += Number(k.total_penerima) || pk + pb;
    });
    manualPorsiNormal.value = Math.max(0, totalPm - totalPorsiAlergi.value);
}

function addCurrentAllergyMenuItem() {
    if (!activeEditingAllergy.value) return;
    const cfg = ensureManualAllergyConfig(activeEditingAllergy.value);
    cfg.menuItems.push("");
}

function removeCurrentAllergyMenuItem(idx) {
    if (!activeEditingAllergy.value) return;
    const cfg = ensureManualAllergyConfig(activeEditingAllergy.value);
    if (cfg.menuItems.length <= 1) return;
    cfg.menuItems.splice(idx, 1);
}

function copyMenuFromNormalToActiveAllergy() {
    if (!activeEditingAllergy.value) return;
    const cfg = ensureManualAllergyConfig(activeEditingAllergy.value);
    cfg.menuItems = menuItems.value.map((m, idx) =>
        idx === 1 ? `${m} (Bebas ${activeEditingAllergy.value})` : m,
    );
}

function copyGiziFromNormalToActiveAllergy() {
    if (!activeEditingAllergy.value) return;
    const cfg = ensureManualAllergyConfig(activeEditingAllergy.value);
    cfg.giziData = { ...giziData.value };
}

const selectedKelompokIds = ref([]);

const receivingKelompokList = computed(() => {
    return activeKelompokList.value.filter((k) => k.is_menerima !== false);
});

const isAllSelected = computed({
    get() {
        const targetList =
            activeLabelTab.value === "alergi" ||
            filterCetakTipe.value === "alergi"
                ? receivingKelompokList.value.filter((k) =>
                      hasKelompokImpactedAlergi(k),
                  )
                : receivingKelompokList.value;
        return (
            targetList.length > 0 &&
            targetList.every((k) => selectedKelompokIds.value.includes(k.id))
        );
    },
    set(val) {
        if (val) {
            const targetList =
                activeLabelTab.value === "alergi" ||
                filterCetakTipe.value === "alergi"
                    ? receivingKelompokList.value.filter((k) =>
                          hasKelompokImpactedAlergi(k),
                      )
                    : receivingKelompokList.value;
            selectedKelompokIds.value = targetList.map((k) => k.id);
        } else {
            selectedKelompokIds.value = [];
        }
    },
});

const printableKelompokList = computed(() => {
    return activeKelompokList.value.filter((k) =>
        selectedKelompokIds.value.includes(k.id),
    );
});

// ─── State Tambahan Buffer / Cadangan Label untuk Antisipasi Kerusakan ────────
const activeBufferTab = ref("normal");
const extraLabelBuffers = ref({
    normal: {}, // { [kelompokId]: count }
    normalManual: 0,
    alergi: {}, // { [`${kelompokId || 'manual'}_${jenis.toLowerCase()}`]: count }
    tambahan: {
        organoleptik: 0,
        sampel: 0,
        buffer: 0,
    },
});

function getExtraBufferForKelompok(kelompokId) {
    if (kelompokId === undefined || kelompokId === null) return 0;
    const val = extraLabelBuffers.value.normal?.[kelompokId];
    return Math.max(0, parseInt(val, 10) || 0);
}

function setExtraBufferForKelompok(kelompokId, val) {
    const num = Math.max(0, parseInt(val, 10) || 0);
    extraLabelBuffers.value.normal = {
        ...extraLabelBuffers.value.normal,
        [kelompokId]: num,
    };
}

function adjustKelompokBuffer(kelompokId, delta) {
    const current = getExtraBufferForKelompok(kelompokId);
    setExtraBufferForKelompok(kelompokId, Math.max(0, current + delta));
}

function getExtraBufferForManualNormal() {
    return Math.max(0, parseInt(extraLabelBuffers.value.normalManual, 10) || 0);
}

function setManualNormalBuffer(val) {
    extraLabelBuffers.value.normalManual = Math.max(0, parseInt(val, 10) || 0);
}

function adjustManualNormalBuffer(delta) {
    const current = getExtraBufferForManualNormal();
    setManualNormalBuffer(Math.max(0, current + delta));
}

function getExtraBufferForAlergiItem(kelompokId, jenis) {
    const key = `${kelompokId || "manual"}_${(jenis || "").trim().toLowerCase()}`;
    const val = extraLabelBuffers.value.alergi?.[key];
    return Math.max(0, parseInt(val, 10) || 0);
}

function setExtraBufferForAlergiItem(kelompokId, jenis, val) {
    const key = `${kelompokId || "manual"}_${(jenis || "").trim().toLowerCase()}`;
    const num = Math.max(0, parseInt(val, 10) || 0);
    extraLabelBuffers.value.alergi = {
        ...extraLabelBuffers.value.alergi,
        [key]: num,
    };
}

function adjustAlergiItemBuffer(kelompokId, jenis, delta) {
    const current = getExtraBufferForAlergiItem(kelompokId, jenis);
    setExtraBufferForAlergiItem(
        kelompokId,
        jenis,
        Math.max(0, current + delta),
    );
}

function getExtraBufferForTambahan(subTipe) {
    const val = extraLabelBuffers.value.tambahan?.[subTipe];
    return Math.max(0, parseInt(val, 10) || 0);
}

function setExtraBufferForTambahan(subTipe, val) {
    const num = Math.max(0, parseInt(val, 10) || 0);
    extraLabelBuffers.value.tambahan = {
        ...extraLabelBuffers.value.tambahan,
        [subTipe]: num,
    };
}

function adjustTambahanBuffer(subTipe, delta) {
    const current = getExtraBufferForTambahan(subTipe);
    setExtraBufferForTambahan(subTipe, Math.max(0, current + delta));
}

// Quick Presets
function quickAddBufferNormal(amount) {
    if (labelMode.value === "manual") {
        setManualNormalBuffer(getExtraBufferForManualNormal() + amount);
    } else {
        const updated = { ...extraLabelBuffers.value.normal };
        printableKelompokList.value.forEach((k) => {
            updated[k.id] = (updated[k.id] || 0) + amount;
        });
        extraLabelBuffers.value.normal = updated;
    }
}

function quickAddBufferAlergi(amount) {
    const updated = { ...extraLabelBuffers.value.alergi };
    if (labelMode.value === "manual") {
        selectedManualAllergies.value.forEach((al) => {
            const key = `manual_${al.trim().toLowerCase()}`;
            updated[key] = (updated[key] || 0) + amount;
        });
    } else {
        printableKelompokList.value.forEach((k) => {
            const breakdown = getKelompokAlergiBreakdown(k);
            breakdown.forEach((b) => {
                const key = `${k.id}_${b.jenis.trim().toLowerCase()}`;
                updated[key] = (updated[key] || 0) + amount;
            });
        });
    }
    extraLabelBuffers.value.alergi = updated;
}

function quickAddBufferTambahan(amount) {
    extraLabelBuffers.value.tambahan = {
        organoleptik:
            (extraLabelBuffers.value.tambahan.organoleptik || 0) + amount,
        sampel: (extraLabelBuffers.value.tambahan.sampel || 0) + amount,
        buffer: (extraLabelBuffers.value.tambahan.buffer || 0) + amount,
    };
}

function autoFillA4EmptySlots() {
    // 1. Normal: jika ada sisa slot pada lembar normal
    let totalNormal = 0;
    if (labelMode.value === "manual") {
        totalNormal = (Number(manualPorsiNormal.value) || 0) + getExtraBufferForManualNormal();
        const remNormal = totalNormal % 9;
        if (totalNormal > 0 && remNormal > 0) {
            setManualNormalBuffer(getExtraBufferForManualNormal() + (9 - remNormal));
        }
    } else {
        printableKelompokList.value.forEach((k) => {
            totalNormal += getKelompokNormalBaseCount(k) + getExtraBufferForKelompok(k.id);
        });
        const remNormal = totalNormal % 9;
        if (totalNormal > 0 && remNormal > 0) {
            const kList = printableKelompokList.value;
            if (kList.length > 0) {
                const lastK = kList[kList.length - 1];
                setExtraBufferForKelompok(
                    lastK.id,
                    getExtraBufferForKelompok(lastK.id) + (9 - remNormal),
                );
            }
        }
    }

    // 2. Alergi: jika ada sisa slot pada lembar alergi
    let totalAlergi = 0;
    if (labelMode.value === "manual") {
        selectedManualAllergies.value.forEach((al) => {
            totalAlergi += (Number(manualAllergyConfigs.value[al]?.porsi) || 0) + getExtraBufferForAlergiItem(null, al);
        });
        const remAlergi = totalAlergi % 9;
        if (totalAlergi > 0 && remAlergi > 0 && selectedManualAllergies.value.length > 0) {
            const lastAl = selectedManualAllergies.value[selectedManualAllergies.value.length - 1];
            setManualAllergyBuffer(lastAl, getExtraBufferForAlergiItem(null, lastAl) + (9 - remAlergi));
        }
    } else {
        printableKelompokList.value.forEach((k) => {
            const breakdown = getKelompokAlergiBreakdown(k);
            breakdown.forEach((b) => {
                totalAlergi += b.count + getExtraBufferForAlergiItem(k.id, b.jenis);
            });
        });
        const remAlergi = totalAlergi % 9;
        if (totalAlergi > 0 && remAlergi > 0) {
            const kList = printableKelompokList.value;
            let filled = false;
            for (let i = kList.length - 1; i >= 0 && !filled; i--) {
                const k = kList[i];
                const breakdown = getKelompokAlergiBreakdown(k);
                if (breakdown.length > 0) {
                    const lastB = breakdown[breakdown.length - 1];
                    setExtraBufferForAlergiItem(
                        k.id,
                        lastB.jenis,
                        getExtraBufferForAlergiItem(k.id, lastB.jenis) + (9 - remAlergi),
                    );
                    filled = true;
                }
            }
        }
    }

    // 3. Tambahan: jika ada sisa slot pada lembar tambahan
    if (labelMode.value === "auto") {
        const pt = porsiTambahanData.value;
        const totalTambahan =
            (pt.organoleptik + getExtraBufferForTambahan("organoleptik")) +
            (pt.sampel + getExtraBufferForTambahan("sampel")) +
            (pt.buffer + getExtraBufferForTambahan("buffer"));
        const remTambahan = totalTambahan % 9;
        if (totalTambahan > 0 && remTambahan > 0) {
            const curBuf = extraLabelBuffers.value.tambahan?.buffer || 0;
            extraLabelBuffers.value.tambahan = {
                ...extraLabelBuffers.value.tambahan,
                buffer: curBuf + (9 - remTambahan),
            };
        }
    }
}

const totalA4EmptySlots = computed(() => {
    let empty = 0;

    // 1. Normal
    let totalNormal = 0;
    if (labelMode.value === "manual") {
        totalNormal = (Number(manualPorsiNormal.value) || 0) + getExtraBufferForManualNormal();
    } else {
        printableKelompokList.value.forEach((k) => {
            totalNormal += getKelompokNormalBaseCount(k) + getExtraBufferForKelompok(k.id);
        });
    }
    if (filterCetakTipe.value === "semua" || filterCetakTipe.value === "normal" || filterCetakTipe.value === "pm") {
        const rem = totalNormal % 9;
        if (totalNormal > 0 && rem > 0) empty += 9 - rem;
    }

    // 2. Alergi (semua jenis alergi dari seluruh sekolah digabung)
    let totalAlergi = 0;
    if (labelMode.value === "manual") {
        selectedManualAllergies.value.forEach((al) => {
            totalAlergi += (Number(manualAllergyConfigs.value[al]?.porsi) || 0) + getExtraBufferForAlergiItem(null, al);
        });
    } else {
        printableKelompokList.value.forEach((k) => {
            const breakdown = getKelompokAlergiBreakdown(k);
            breakdown.forEach((b) => {
                totalAlergi += b.count + getExtraBufferForAlergiItem(k.id, b.jenis);
            });
        });
    }
    if (filterCetakTipe.value === "semua" || filterCetakTipe.value === "alergi" || filterCetakTipe.value === "pm") {
        const rem = totalAlergi % 9;
        if (totalAlergi > 0 && rem > 0) empty += 9 - rem;
    }

    // 3. Tambahan (organoleptik, sampel, dan buffer digabung)
    if (labelMode.value === "auto" && (filterCetakTipe.value === "semua" || filterCetakTipe.value.startsWith("tambahan"))) {
        const pt = porsiTambahanData.value;
        const totalTambahan =
            (pt.organoleptik + getExtraBufferForTambahan("organoleptik")) +
            (pt.sampel + getExtraBufferForTambahan("sampel")) +
            (pt.buffer + getExtraBufferForTambahan("buffer"));
        const rem = totalTambahan % 9;
        if (totalTambahan > 0 && rem > 0) empty += 9 - rem;
    }

    return empty;
});

function resetAllBuffers() {
    extraLabelBuffers.value = {
        normal: {},
        normalManual: 0,
        alergi: {},
        tambahan: {
            organoleptik: 0,
            sampel: 0,
            buffer: 0,
        },
    };
}

const totalExtraBufferNormal = computed(() => {
    if (labelMode.value === "manual") {
        return getExtraBufferForManualNormal();
    }
    return printableKelompokList.value.reduce((sum, k) => {
        return sum + getExtraBufferForKelompok(k.id);
    }, 0);
});

const totalExtraBufferAlergi = computed(() => {
    if (labelMode.value === "manual") {
        return selectedManualAllergies.value.reduce((sum, al) => {
            return sum + getExtraBufferForAlergiItem(null, al);
        }, 0);
    }
    let sum = 0;
    printableKelompokList.value.forEach((k) => {
        const breakdown = getKelompokAlergiBreakdown(k);
        breakdown.forEach((b) => {
            sum += getExtraBufferForAlergiItem(k.id, b.jenis);
        });
    });
    return sum;
});

const totalExtraBufferTambahan = computed(() => {
    return (
        getExtraBufferForTambahan("organoleptik") +
        getExtraBufferForTambahan("sampel") +
        getExtraBufferForTambahan("buffer")
    );
});

const totalExtraAllBuffers = computed(() => {
    return (
        totalExtraBufferNormal.value +
        totalExtraBufferAlergi.value +
        totalExtraBufferTambahan.value
    );
});

const activeAlergiBufferItems = computed(() => {
    if (labelMode.value === "manual") {
        return selectedManualAllergies.value.map((al) => {
            const cfg = manualAllergyConfigs.value[al];
            const baseCount = Number(cfg?.porsi) || 0;
            const extra = getExtraBufferForAlergiItem(null, al);
            return {
                kelompokId: null,
                namaKelompok: "Input Manual",
                jenis: al,
                baseCount,
                extra,
                total: baseCount + extra,
            };
        });
    }

    const items = [];
    printableKelompokList.value.forEach((k) => {
        const breakdown = getKelompokAlergiBreakdown(k);
        breakdown.forEach((b) => {
            const extra = getExtraBufferForAlergiItem(k.id, b.jenis);
            items.push({
                kelompokId: k.id,
                namaKelompok: k.nama_kelompok,
                jenis: b.jenis,
                baseCount: b.count,
                extra,
                total: b.count + extra,
            });
        });
    });
    return items;
});

function getKelompokNormalBaseCount(k) {
    if (!k) return 0;
    const pk = Number(k.total_porsi_kecil) || 0;
    const pb = Number(k.total_porsi_besar) || 0;
    const totalPm = Number(k.total_penerima) || pk + pb;
    const totalAlergi = getKelompokAlergiCount(k);
    return Math.max(0, totalPm - totalAlergi);
}

function getKelompokPmForMenuFilter(k) {
    const fullPm =
        Number(k.total_penerima) ||
        (Number(k.total_porsi_kecil) || 0) + (Number(k.total_porsi_besar) || 0);
    if (selectedMenuFilter.value === "all" || woMenusList.value.length <= 1) {
        return fullPm;
    }
    const targetMk = selectedMenuFilter.value;
    const rincian = Array.isArray(k.rincian) ? k.rincian.filter((r) => r.is_menerima !== false) : [];
    if (rincian.length > 0) {
        return rincian
            .filter((r) => (r.menu_key || k.menu_key || "menu_1") === targetMk)
            .reduce(
                (s, r) =>
                    s +
                    ((Number(r.jumlah_laki_laki) || 0) + (Number(r.jumlah_perempuan) || 0) ||
                        Number(r.total) ||
                        0),
                0,
            );
    }
    return (k.menu_key || "menu_1") === targetMk ? fullPm : 0;
}

// Hitung Breakdown Porsi Normal vs Alergi
const totalPorsiAlergiBase = computed(() => {
    if (labelMode.value === "manual") {
        return selectedManualAllergies.value.reduce((acc, jenis) => {
            const cfg = manualAllergyConfigs.value[jenis];
            return acc + (Number(cfg?.porsi) || 0);
        }, 0);
    }

    const affectedAlergiList = detectedAlergiList.value || [];
    const isAuto = labelMode.value === "auto";

    if (isAuto && affectedAlergiList.length === 0) {
        return 0;
    }

    let sum = 0;
    for (const k of printableKelompokList.value) {
        const fullPm =
            Number(k.total_penerima) ||
            (Number(k.total_porsi_kecil) || 0) + (Number(k.total_porsi_besar) || 0);
        const menuPm = getKelompokPmForMenuFilter(k);
        if (menuPm <= 0) continue;
        const ratio = fullPm > 0 ? menuPm / fullPm : 1;

        let kAlergi = 0;
        const details = k.detail_alergi || k.keterangan_alergi || [];
        if (Array.isArray(details)) {
            for (const d of details) {
                if (typeof d === "object") {
                    const jenis = (d.jenis_alergi || d.nama || "").trim();
                    if (
                        isAuto &&
                        !affectedAlergiList.some((al) => matchAllergyKey(al, jenis))
                    ) {
                        continue;
                    }
                    kAlergi +=
                        (Number(d.porsi_kecil) || 0) +
                        (Number(d.porsi_besar) || 0) +
                        (Number(d.jumlah) || 0);
                } else if (typeof d === "string" && d.trim()) {
                    const jenis = d.trim();
                    if (
                        isAuto &&
                        !affectedAlergiList.some((al) => matchAllergyKey(al, jenis))
                    ) {
                        continue;
                    }
                    kAlergi += 1;
                }
            }
        }
        sum += Math.round(kAlergi * ratio);
    }
    return sum;
});

const totalPorsiAlergi = computed(() => {
    return totalPorsiAlergiBase.value + totalExtraBufferAlergi.value;
});

const totalPorsiNormalBase = computed(() => {
    if (labelMode.value === "manual") {
        return Number(manualPorsiNormal.value) || 0;
    }

    let sum = 0;
    const affectedAlergiList = detectedAlergiList.value || [];
    const isAuto = labelMode.value === "auto";

    for (const k of printableKelompokList.value) {
        const pk = Number(k.total_porsi_kecil) || 0;
        const pb = Number(k.total_porsi_besar) || 0;
        const totalPm = Number(k.total_penerima) || pk + pb;
        const menuPm = getKelompokPmForMenuFilter(k);
        if (menuPm <= 0) continue;
        const ratio = totalPm > 0 ? menuPm / totalPm : 1;

        let alergiInGroup = 0;
        const details = k.detail_alergi || k.keterangan_alergi || [];
        if (Array.isArray(details) && (!isAuto || affectedAlergiList.length > 0)) {
            for (const d of details) {
                if (typeof d === "object") {
                    const jenis = (d.jenis_alergi || d.nama || "").trim();
                    if (
                        isAuto &&
                        !affectedAlergiList.some((al) => matchAllergyKey(al, jenis))
                    ) {
                        continue;
                    }
                    alergiInGroup +=
                        (Number(d.porsi_kecil) || 0) +
                        (Number(d.porsi_besar) || 0) +
                        (Number(d.jumlah) || 0);
                } else if (typeof d === "string" && d.trim()) {
                    const jenis = d.trim();
                    if (
                        isAuto &&
                        !affectedAlergiList.some((al) => matchAllergyKey(al, jenis))
                    ) {
                        continue;
                    }
                    alergiInGroup += 1;
                }
            }
        }
        sum += Math.max(0, menuPm - Math.round(alergiInGroup * ratio));
    }
    if (selectedMenuFilter.value !== "all" && woMenusList.value.length > 1) {
        return sum;
    }
    return sum > 0
        ? sum
        : Math.max(0, (totalWoPorsi.value || 0) - totalPorsiAlergiBase.value);
});

const totalPorsiNormal = computed(() => {
    return totalPorsiNormalBase.value + totalExtraBufferNormal.value;
});

// Tambahan Porsi Diluar Jumlah Penerima Manfaat (Uji Organoleptik, Sampel Makanan, Buffer Produksi)
const porsiTambahanData = computed(() => {
    if (labelMode.value !== "auto") {
        return {
            organoleptik: 0,
            sampel: 0,
            buffer: 0,
            total: 0,
        };
    }
    const wo = activeWorkOrder.value;
    if (!wo) {
        return { organoleptik: 0, sampel: 0, buffer: 0, total: 0 };
    }
    const raw = wo.porsi_tambahan;
    if (!raw) {
        const kpmCount =
            activeKelompokList.value.filter((k) => k.is_menerima !== false)
                .length || 0;
        const organoleptik = kpmCount * 1;
        const sampel = 4;
        return {
            organoleptik,
            sampel,
            buffer: 0,
            total: organoleptik + sampel,
        };
    }
    const pt = typeof raw === "string" ? JSON.parse(raw) : raw;
    let organoleptik =
        Number(
            pt.organoleptik?.total ??
                Number(pt.organoleptik?.pk || 0) +
                    Number(pt.organoleptik?.pb || 0),
        ) || 0;
    let sampel =
        Number(
            pt.sampel?.total ??
                Number(pt.sampel?.pk || 0) + Number(pt.sampel?.pb || 0),
        ) || 0;
    let buffer =
        Number(
            pt.buffer?.total ??
                Number(pt.buffer?.pk || 0) + Number(pt.buffer?.pb || 0),
        ) || 0;

    if (selectedMenuFilter.value !== "all" && woMenusList.value.length > 1) {
        const mv = woMenusList.value.find(
            (m) => (m.menu_key || "menu_1") === selectedMenuFilter.value,
        );
        const totalWoPm = Number(wo.total_pm) || 0;
        const mvPm = Number(mv?.total_pm) || 0;
        const ratio = totalWoPm > 0 ? mvPm / totalWoPm : 0;
        organoleptik = Math.round(organoleptik * ratio);
        sampel = Math.round(sampel * ratio);
        buffer = Math.round(buffer * ratio);
    }

    const total = organoleptik + sampel + buffer;

    return {
        organoleptik,
        sampel,
        buffer,
        total,
    };
});

const totalPorsiTambahanBase = computed(() => porsiTambahanData.value.total);

const totalPorsiTambahan = computed(() => {
    return totalPorsiTambahanBase.value + totalExtraBufferTambahan.value;
});

const totalSemuaPorsi = computed(() => {
    return (
        totalPorsiNormal.value +
        totalPorsiAlergi.value +
        totalPorsiTambahan.value
    );
});

// Helper hitung jumlah porsi per jenis alergi (Mode Otomatis & Manual)
function getAllergyPorsiBaseCount(jenis) {
    if (labelMode.value === "manual") {
        if (!jenis || jenis === "Semua Alergi") {
            return totalPorsiAlergiBase.value;
        }
        return Number(manualAllergyConfigs.value[jenis]?.porsi) || 0;
    }
    // Mode Otomatis
    if (!jenis || jenis === "Semua Alergi") {
        return totalPorsiAlergiBase.value;
    }
    let sum = 0;
    const targetGroups =
        printableKelompokList.value.length > 0
            ? printableKelompokList.value
            : activeKelompokList.value.filter((k) => k.is_menerima !== false);
    for (const k of targetGroups) {
        const details = k.detail_alergi || k.keterangan_alergi || [];
        if (Array.isArray(details)) {
            for (const d of details) {
                if (typeof d === "object") {
                    const j = (d.jenis_alergi || d.nama || "").trim();
                    if (j.toLowerCase() === jenis.toLowerCase()) {
                        sum +=
                            (Number(d.porsi_kecil) || 0) +
                            (Number(d.porsi_besar) || 0) +
                            (Number(d.jumlah) || 0);
                    }
                } else if (typeof d === "string") {
                    const j = d.trim();
                    if (j.toLowerCase() === jenis.toLowerCase()) {
                        sum += 1;
                    }
                }
            }
        }
    }
    return sum;
}

function getAllergyPorsiCount(jenis) {
    const base = getAllergyPorsiBaseCount(jenis);
    if (!jenis || jenis === "Semua Alergi") {
        return totalPorsiAlergi.value;
    }
    let extra = 0;
    if (labelMode.value === "manual") {
        extra = getExtraBufferForAlergiItem(null, jenis);
    } else {
        printableKelompokList.value.forEach((k) => {
            extra += getExtraBufferForAlergiItem(k.id, jenis);
        });
    }
    return base + extra;
}

// Helper hitung breakdown porsi PK & PB per jenis alergi
function getAllergyPorsiBreakdown(jenis) {
    if (labelMode.value === "manual") {
        const total = getAllergyPorsiCount(jenis);
        return { total, pk: 0, pb: total };
    }

    const targetGroups =
        printableKelompokList.value.length > 0
            ? printableKelompokList.value
            : activeKelompokList.value.filter((k) => k.is_menerima !== false);

    let pk = 0;
    let pb = 0;
    const affectedList = detectedAlergiList.value;

    for (const k of targetGroups) {
        const details = k.detail_alergi || k.keterangan_alergi || [];
        if (Array.isArray(details)) {
            for (const d of details) {
                if (typeof d === "object") {
                    const j = (d.jenis_alergi || d.nama || "").trim();
                    const isTarget =
                        !jenis || jenis === "Semua Alergi"
                            ? affectedList.length > 0
                                ? affectedList.some((al) =>
                                      matchAllergyKey(al, j),
                                  )
                                : false
                            : matchAllergyKey(j, jenis);

                    if (isTarget) {
                        pk += Number(d.porsi_kecil) || 0;
                        pb += Number(d.porsi_besar) || 0;
                        if (!("porsi_kecil" in d) && !("porsi_besar" in d)) {
                            pb += Number(d.jumlah) || 1;
                        }
                    }
                } else if (typeof d === "string") {
                    const j = d.trim();
                    const isTarget =
                        !jenis || jenis === "Semua Alergi"
                            ? affectedList.length > 0
                                ? affectedList.some((al) =>
                                      matchAllergyKey(al, j),
                                  )
                                : false
                            : matchAllergyKey(j, jenis);

                    if (isTarget) {
                        pb += 1;
                    }
                }
            }
        }
    }
    return { total: pk + pb, pk, pb };
}

// Helper format ringkas porsi alergi (Contoh: "5 Porsi (2 PK, 3 PB)")
function formatPorsiBreakdownText(jenis) {
    const b = getAllergyPorsiBreakdown(jenis);
    if (b.total === 0) return "0 Porsi";
    if (b.pk > 0 && b.pb > 0) {
        return `${b.total} Porsi (${b.pk} PK, ${b.pb} PB)`;
    }
    if (b.pk > 0) {
        return `${b.total} Porsi (${b.pk} PK)`;
    }
    return `${b.total} Porsi (${b.pb} PB)`;
}

// Helper mengambil rincian jenis alergi dan porsi pada kelompok tertentu
function getKelompokAlergiBreakdown(k) {
    if (!k) return [];
    const details = k.detail_alergi || k.keterangan_alergi || [];
    const breakdown = {};
    const affectedList = detectedAlergiList.value;
    const isAuto = labelMode.value === "auto";

    if (Array.isArray(details)) {
        for (const d of details) {
            if (typeof d === "object") {
                const j = (d.jenis_alergi || d.nama || "Alergi").trim();
                if (
                    isAuto &&
                    affectedList.length > 0 &&
                    !affectedList.some((al) => matchAllergyKey(al, j))
                ) {
                    continue;
                }
                const count =
                    (Number(d.porsi_kecil) || 0) +
                    (Number(d.porsi_besar) || 0) +
                    (Number(d.jumlah) || 0);
                if (count > 0) {
                    breakdown[j] = (breakdown[j] || 0) + count;
                }
            } else if (typeof d === "string" && d.trim()) {
                const j = d.trim();
                if (
                    isAuto &&
                    affectedList.length > 0 &&
                    !affectedList.some((al) => matchAllergyKey(al, j))
                ) {
                    continue;
                }
                breakdown[j] = (breakdown[j] || 0) + 1;
            }
        }
    }
    return Object.entries(breakdown).map(([jenis, count]) => ({
        jenis,
        count,
    }));
}

// Helper hitung jumlah porsi alergi yang terdampak pada kelompok tertentu
function getKelompokAlergiCount(k) {
    if (!k) return 0;
    const items = getKelompokAlergiBreakdown(k);
    if (
        selectedJenisAlergi.value === "Semua Alergi" ||
        activeLabelTab.value !== "alergi"
    ) {
        return items.reduce((acc, it) => acc + it.count, 0);
    }
    const found = items.find((it) =>
        matchAllergyKey(it.jenis, selectedJenisAlergi.value),
    );
    return found ? found.count : 0;
}

function hasKelompokImpactedAlergi(k) {
    if (!k) return false;
    const items = getKelompokAlergiBreakdown(k);
    if (items.length === 0) return false;
    if (
        selectedJenisAlergi.value === "Semua Alergi" ||
        activeLabelTab.value !== "alergi"
    ) {
        return true;
    }
    return items.some((it) =>
        matchAllergyKey(it.jenis, selectedJenisAlergi.value),
    );
}

function toggleKelompok(k) {
    const idx = selectedKelompokIds.value.indexOf(k.id);
    if (idx > -1) {
        selectedKelompokIds.value.splice(idx, 1);
    } else {
        selectedKelompokIds.value.push(k.id);
    }
}

function setLabelMode(mode) {
    labelMode.value = mode;
    if (mode === "auto" && activeWorkOrder.value) {
        syncDataFromWorkOrder(activeWorkOrder.value);
    }
}

function setActiveLabelTab(tab) {
    activeLabelTab.value = tab;
    // Jangan ubah filterCetakTipe jika user telah memilih "semua" atau "pm"
    if (filterCetakTipe.value !== "semua" && filterCetakTipe.value !== "pm") {
        filterCetakTipe.value = tab;
    }
}

const lastSyncedWoId = ref(null);

// Helper mengambil menu pengganti alergi berdasarkan sub_menu 1-5 (atau lebih) dan sub_menu_alergi di WO
function getAllergyMenuItemsForTarget(
    targetAlergi,
    wo = activeWorkOrder.value,
) {
    if (!wo) return [...menuItemsAlergi.value];

    // 1. Dapatkan base sub menu normal dari WO
    let baseList = [];
    if (Array.isArray(wo.sub_menus) && wo.sub_menus.length > 0) {
        baseList = wo.sub_menus
            .map((s) => (s != null ? String(s).trim() : ""))
            .filter(Boolean);
    }
    if (baseList.length === 0) {
        const slots = [
            wo.sub_menu_1,
            wo.sub_menu_2,
            wo.sub_menu_3,
            wo.sub_menu_4,
            wo.sub_menu_5,
        ]
            .map((s) => (s != null ? String(s).trim() : ""))
            .filter(Boolean);
        if (slots.length > 0) {
            baseList = slots;
        }
    }
    if (
        baseList.length === 0 &&
        Array.isArray(wo.komponen) &&
        wo.komponen.length > 0
    ) {
        baseList = wo.komponen
            .map((s) => (s != null ? String(s).trim() : ""))
            .filter(Boolean);
    }
    if (baseList.length === 0) {
        baseList = [...menuItems.value];
    }

    if (baseList.length === 0) {
        return [...menuItemsAlergi.value];
    }

    const result = [...baseList];

    // Helper ekstraksi string nama pengganti
    const extractReplName = (rep) => {
        if (!rep) return "";
        if (
            typeof rep.menu_pengganti === "object" &&
            rep.menu_pengganti !== null
        ) {
            return (
                rep.menu_pengganti.nama || rep.menu_pengganti.nama_menu || ""
            );
        }
        if (rep.menu_pengganti && typeof rep.menu_pengganti === "string") {
            return rep.menu_pengganti.trim();
        }
        if (typeof rep.nama === "string" && rep.nama.trim()) {
            return rep.nama.trim();
        }
        if (typeof rep.nama_menu === "string" && rep.nama_menu.trim()) {
            return rep.nama_menu.trim();
        }
        if (typeof rep.item === "string" && rep.item.trim()) {
            return rep.item.trim();
        }
        return "";
    };

    // Helper ekstraksi nama jenis alergi
    const extractJenis = (rep) => {
        if (!rep) return "";
        const raw =
            rep.jenis_alergi?.value ||
            rep.jenis_alergi ||
            rep.alergen ||
            rep.nama_alergi ||
            "";
        return normalizeAllergyName(raw);
    };

    const targetNorm = normalizeAllergyName(targetAlergi);

    // Kumpulkan semua pengganti alergi berdasarkan indeks (0-based)
    const replacementMap = {};

    const checkAndSetReplacement = (slotIdx, rep) => {
        if (slotIdx < 0 || slotIdx >= result.length) return;
        const replName = extractReplName(rep);
        if (!replName || replName === "-") return;

        const jNorm = extractJenis(rep);
        const match =
            !targetNorm ||
            targetNorm === "semua alergi" ||
            !jNorm ||
            jNorm === targetNorm ||
            matchAllergyKey(targetNorm, jNorm);

        if (match) {
            if (!replacementMap[slotIdx] || (jNorm && jNorm === targetNorm)) {
                replacementMap[slotIdx] = replName;
            }
        }
    };

    const rawAlergi = wo.sub_menu_alergi;

    if (rawAlergi) {
        if (Array.isArray(rawAlergi)) {
            rawAlergi.forEach((rep) => {
                if (!rep) return;
                let slotIdx = -1;
                const subKey = rep.sub_menu_key || "";
                const keyMatch = subKey.match(/sub_menu_(\d+)/i);
                if (keyMatch) {
                    slotIdx = parseInt(keyMatch[1], 10) - 1;
                } else if (rep.sub_menu_ke != null) {
                    slotIdx = parseInt(rep.sub_menu_ke, 10) - 1;
                } else if (rep.index != null) {
                    slotIdx = parseInt(rep.index, 10);
                } else {
                    slotIdx = 1; // Default sub_menu_2
                }
                checkAndSetReplacement(slotIdx, rep);
            });
        } else if (typeof rawAlergi === "object") {
            Object.entries(rawAlergi).forEach(([key, val]) => {
                const keyMatch = key.match(/sub_menu_(\d+)/i);
                if (keyMatch) {
                    const slotIdx = parseInt(keyMatch[1], 10) - 1;
                    if (Array.isArray(val)) {
                        val.forEach((rep) =>
                            checkAndSetReplacement(slotIdx, rep),
                        );
                    } else if (val && typeof val === "object") {
                        checkAndSetReplacement(slotIdx, val);
                    }
                } else {
                    const jKeyNorm = normalizeAllergyName(key);
                    const match =
                        !targetNorm ||
                        targetNorm === "semua alergi" ||
                        jKeyNorm === targetNorm ||
                        matchAllergyKey(targetNorm, jKeyNorm);

                    if (match) {
                        if (Array.isArray(val)) {
                            val.forEach((rep) => {
                                let slotIdx = 1;
                                const subKey = rep?.sub_menu_key || "";
                                const km = subKey.match(/sub_menu_(\d+)/i);
                                if (km) slotIdx = parseInt(km[1], 10) - 1;
                                checkAndSetReplacement(slotIdx, rep);
                            });
                        } else if (val && typeof val === "object") {
                            Object.entries(val).forEach(
                                ([innerKey, innerVal]) => {
                                    const km =
                                        innerKey.match(/sub_menu_(\d+)/i);
                                    if (km) {
                                        const slotIdx = parseInt(km[1], 10) - 1;
                                        const repObj =
                                            typeof innerVal === "object"
                                                ? innerVal
                                                : {
                                                      menu_pengganti: innerVal,
                                                      jenis_alergi: key,
                                                  };
                                        checkAndSetReplacement(slotIdx, repObj);
                                    }
                                },
                            );
                        }
                    }
                }
            });
        }
    }

    // Cek juga wo.items jika ada yang bertipe 'alergi'
    if (Array.isArray(wo.items)) {
        wo.items.forEach((it) => {
            if (it.tipe_porsi === "alergi") {
                let slotIdx = 1;
                const km = (it.sub_menu_key || "").match(/sub_menu_(\d+)/i);
                if (km) slotIdx = parseInt(km[1], 10) - 1;
                const repObj = {
                    jenis_alergi: it.jenis_alergi,
                    menu_pengganti: it.nama_sub_menu || it.nama,
                };
                checkAndSetReplacement(slotIdx, repObj);
            }
        });
    }

    // Terapkan semua penggantian ke result
    Object.entries(replacementMap).forEach(([idxStr, replName]) => {
        const idx = parseInt(idxStr, 10);
        if (result[idx] !== undefined && replName) {
            result[idx] = replName;
        }
    });

    return result;
}

// Inisialisasi konfigurasi komponen menu dan gizi terpisah untuk tiap jenis alergi (Mode Otomatis)
function initAutoAllergyConfigs(
    wo = activeWorkOrder.value,
    forceReset = false,
) {
    if (!wo) return;
    const woIdentifier = String(
        wo.id || wo.nomor_wo || wo.uuid || wo.tanggal || "",
    );
    const isDifferentWo = lastSyncedWoId.value !== woIdentifier;

    // Jika berganti Work Order atau forceReset, konfigurasi lama HARUS di-reset bersih agar tidak nyangkut
    const configs =
        isDifferentWo || forceReset ? {} : { ...autoAllergyConfigs.value };

    // HANYA ambil jenis alergi yang memang aktif dan dikonfigurasi di detectedAlergiList
    const affectedList = detectedAlergiList.value || [];

    // Prune konfigurasi yang tidak aktif di Work Order ini
    Object.keys(configs).forEach((key) => {
        if (!affectedList.includes(key)) {
            delete configs[key];
        }
    });

    const pb = wo.akg_pb || {};
    const pk = wo.akg_pk || {};

    const baseGizi = {
        energi_pb: String(
            pb.energi ?? pb.energy ?? giziData.value?.energi_pb ?? "624",
        ),
        prot_pb: String(
            pb.protein ?? pb.prot ?? giziData.value?.prot_pb ?? "25.2",
        ),
        lmk_pb: String(pb.lemak ?? pb.lmk ?? giziData.value?.lmk_pb ?? "17.7"),
        karbo_pb: String(
            pb.karbohidrat ?? pb.karbo ?? giziData.value?.karbo_pb ?? "69.6",
        ),
        serat_pb: String(pb.serat ?? giziData.value?.serat_pb ?? "3.8"),
        energi_pk: String(
            pk.energi ?? pk.energy ?? giziData.value?.energi_pk ?? "384.2",
        ),
        prot_pk: String(
            pk.protein ?? pk.prot ?? giziData.value?.prot_pk ?? "21.4",
        ),
        lmk_pk: String(pk.lemak ?? pk.lmk ?? giziData.value?.lmk_pk ?? "14.2"),
        karbo_pk: String(
            pk.karbohidrat ?? pk.karbo ?? giziData.value?.karbo_pk ?? "45.7",
        ),
        serat_pk: String(pk.serat ?? giziData.value?.serat_pk ?? "2.6"),
    };

    affectedList.forEach((jenis) => {
        const existing = isDifferentWo || forceReset ? null : configs[jenis];

        // Cari nilai AKG spesifik alergi dari Work Order
        let akgSpecific = null;
        if (wo.akg_alergi && typeof wo.akg_alergi === "object") {
            if (wo.akg_alergi[jenis]) {
                akgSpecific = wo.akg_alergi[jenis];
            } else {
                const foundEntry = Object.entries(wo.akg_alergi).find(([k]) =>
                    matchAllergyKey(k, jenis),
                );
                if (foundEntry) akgSpecific = foundEntry[1];
            }
        }

        let specificGizi = { ...baseGizi };
        if (
            akgSpecific &&
            (akgSpecific.akg_pb ||
                akgSpecific.akg_pk ||
                akgSpecific.pb ||
                akgSpecific.pk)
        ) {
            const specPb = akgSpecific.pb || akgSpecific.akg_pb || {};
            const specPk = akgSpecific.pk || akgSpecific.akg_pk || {};
            specificGizi = {
                energi_pb: String(
                    specPb.energi ?? specPb.energy ?? baseGizi.energi_pb,
                ),
                prot_pb: String(
                    specPb.protein ?? specPb.prot ?? baseGizi.prot_pb,
                ),
                lmk_pb: String(specPb.lemak ?? specPb.lemak ?? baseGizi.lmk_pb),
                karbo_pb: String(
                    specPb.karbohidrat ?? specPb.karbo ?? baseGizi.karbo_pb,
                ),
                serat_pb: String(specPb.serat ?? baseGizi.serat_pb),
                energi_pk: String(
                    specPk.energi ?? specPk.energy ?? baseGizi.energi_pk,
                ),
                prot_pk: String(
                    specPk.protein ?? specPk.prot ?? baseGizi.prot_pk,
                ),
                lmk_pk: String(specPk.lemak ?? specPk.lmk ?? baseGizi.lmk_pk),
                karbo_pk: String(
                    specPk.karbohidrat ?? specPk.karbo ?? baseGizi.karbo_pk,
                ),
                serat_pk: String(specPk.serat ?? baseGizi.serat_pk),
            };
        }

        configs[jenis] = {
            menuItems:
                existing?.menuItems && existing.menuItems.length > 0
                    ? [...existing.menuItems]
                    : getAllergyMenuItemsForTarget(jenis, wo),
            giziData: { ...specificGizi },
            tagAlergi: existing?.tagAlergi
                ? existing.tagAlergi.replace(/KHUSUS\s+ALERGI/gi, "ALERGI")
                : `ALERGI: ${jenis.toUpperCase()}`,
        };
    });

    autoAllergyConfigs.value = configs;

    // Sinkronkan giziDataAlergi aktif dengan alergi yang sedang dipilih/diedit
    const targetAllergy =
        selectedJenisAlergi.value &&
        selectedJenisAlergi.value !== "Semua Alergi"
            ? selectedJenisAlergi.value
            : currentAutoEditingAllergy.value || affectedList[0];

    let targetCfg = targetAllergy ? configs[targetAllergy] : null;
    if (!targetCfg && targetAllergy) {
        const found = Object.entries(configs).find(([k]) =>
            matchAllergyKey(k, targetAllergy),
        );
        if (found) targetCfg = found[1];
    }

    if (targetCfg?.giziData) {
        giziDataAlergi.value = { ...targetCfg.giziData };
    }
}

function syncDataFromWorkOrder(wo, forceReset = false) {
    if (!wo) return;
    const woIdentifier = String(
        wo.id || wo.nomor_wo || wo.uuid || wo.tanggal || "",
    );
    const isDifferentWo = lastSyncedWoId.value !== woIdentifier;

    if (isDifferentWo || forceReset) {
        // Reset pilihan alergi & custom tag jika berpindah ke WO/tanggal yang berbeda
        selectedJenisAlergi.value = "Semua Alergi";
        activeEditingAllergyAuto.value = "";
        customTagAlergi.value = "";
        autoAllergyConfigs.value = {};
    }

    tanggalProduksi.value = wo.tanggal || todayStr;
    tanggalExpired.value = wo.tanggal || todayStr;

    // 1. Sinkronisasi komponen menu normal (Sub Menu dari WO)
    const normalSubMenus =
        Array.isArray(wo.sub_menus) && wo.sub_menus.length > 0
            ? wo.sub_menus.filter(Boolean)
            : [
                  wo.sub_menu_1,
                  wo.sub_menu_2,
                  wo.sub_menu_3,
                  wo.sub_menu_4,
                  wo.sub_menu_5,
              ].filter(Boolean);

    if (normalSubMenus.length > 0) {
        menuItems.value = normalSubMenus;
    } else if (Array.isArray(wo.komponen) && wo.komponen.length > 0) {
        menuItems.value = wo.komponen.filter(Boolean);
    } else if (Array.isArray(wo.items) && wo.items.length > 0) {
        menuItems.value = wo.items.map((it) => it.nama);
    }

    // 2. Sinkronisasi rincian harga jika ada
    if (Array.isArray(wo.items) && wo.items.length > 0) {
        hargaItems.value = wo.items.map((it) => ({
            nama: it.nama,
            harga_pb: it.cost_pb || 0,
            harga_pk: it.cost_pk || 0,
        }));
    }

    // 3. Sinkronisasi AKG Normal
    const pb = wo.akg_pb || {};
    const pk = wo.akg_pk || {};
    if (wo.akg_pb || wo.akg_pk) {
        giziData.value = {
            energi_pb: String(
                pb.energi ?? pb.energy ?? giziData.value?.energi_pb ?? "624",
            ),
            prot_pb: String(
                pb.protein ?? pb.prot ?? giziData.value?.prot_pb ?? "25.2",
            ),
            lmk_pb: String(
                pb.lemak ?? pb.lmk ?? giziData.value?.lmk_pb ?? "17.7",
            ),
            karbo_pb: String(
                pb.karbohidrat ??
                    pb.karbo ??
                    giziData.value?.karbo_pb ??
                    "69.6",
            ),
            serat_pb: String(pb.serat ?? giziData.value?.serat_pb ?? "3.8"),
            energi_pk: String(
                pk.energi ?? pk.energy ?? giziData.value?.energi_pk ?? "384.2",
            ),
            prot_pk: String(
                pk.protein ?? pk.prot ?? giziData.value?.prot_pk ?? "21.4",
            ),
            lmk_pk: String(
                pk.lemak ?? pk.lmk ?? giziData.value?.lmk_pk ?? "14.2",
            ),
            karbo_pk: String(
                pk.karbohidrat ??
                    pk.karbo ??
                    giziData.value?.karbo_pk ??
                    "45.7",
            ),
            serat_pk: String(pk.serat ?? giziData.value?.serat_pk ?? "2.6"),
        };
    }

    // 4. Inisialisasi konfigurasi menu dan gizi terpisah untuk tiap jenis alergi terdampak dari WO
    initAutoAllergyConfigs(wo, isDifferentWo || forceReset);
    lastSyncedWoId.value = woIdentifier;

    // 5. Sinkronisasi komponen menu & gizi alergi aktif
    const targetAllergy =
        selectedJenisAlergi.value &&
        selectedJenisAlergi.value !== "Semua Alergi"
            ? selectedJenisAlergi.value
            : currentAutoEditingAllergy.value || detectedAlergiList.value[0];

    let targetCfg = targetAllergy
        ? autoAllergyConfigs.value[targetAllergy]
        : null;
    if (!targetCfg && targetAllergy) {
        const found = Object.entries(autoAllergyConfigs.value).find(([k]) =>
            matchAllergyKey(k, targetAllergy),
        );
        if (found) targetCfg = found[1];
    }

    if (targetCfg) {
        menuItemsAlergi.value = [...targetCfg.menuItems];
        if (targetCfg.giziData) {
            giziDataAlergi.value = { ...targetCfg.giziData };
        }
    } else {
        menuItemsAlergi.value = getAllergyMenuItemsForTarget(
            selectedJenisAlergi.value,
            wo,
        );
    }

    // 6. Centang sasaran kelompok PM sesuai mode
    if (
        filterCetakTipe.value === "alergi" ||
        (activeLabelTab.value === "alergi" && filterCetakTipe.value !== "semua")
    ) {
        selectedKelompokIds.value = activeKelompokList.value
            .filter(
                (k) => k.is_menerima !== false && hasKelompokImpactedAlergi(k),
            )
            .map((k) => k.id);
    } else {
        selectedKelompokIds.value = activeKelompokList.value
            .filter((k) => k.is_menerima !== false)
            .map((k) => k.id);
    }
}

watch([activeLabelTab, filterCetakTipe], ([tab, filter]) => {
    if (labelMode.value === "auto" && activeWorkOrder.value) {
        if (filter === "semua") {
            // Ketika filter 'semua' dipilih untuk download/cetak, semua kelompok penerima manfaat dipilih
            selectedKelompokIds.value = activeKelompokList.value
                .filter((k) => k.is_menerima !== false)
                .map((k) => k.id);
        } else if (filter === "alergi") {
            selectedKelompokIds.value = activeKelompokList.value
                .filter(
                    (k) =>
                        k.is_menerima !== false && hasKelompokImpactedAlergi(k),
                )
                .map((k) => k.id);
        } else if (filter === "normal") {
            selectedKelompokIds.value = activeKelompokList.value
                .filter((k) => k.is_menerima !== false)
                .map((k) => k.id);
        }
    }
});

watch(filterCetakTipe, (val) => {
    if (val === "normal" || val === "alergi") {
        activeLabelTab.value = val;
    } else if (val && val.startsWith("tambahan")) {
        activeLabelTab.value = "tambahan";
        if (val === "tambahan_sampel") selectedSubTambahan.value = "sampel";
        else if (val === "tambahan_buffer")
            selectedSubTambahan.value = "buffer";
        else if (val === "tambahan_organoleptik")
            selectedSubTambahan.value = "organoleptik";
    }
});

watch(
    [currentAutoEditingAllergy, selectedJenisAlergi],
    ([currAuto, selJenis]) => {
        if (labelMode.value === "auto" && activeWorkOrder.value) {
            const target =
                selJenis && selJenis !== "Semua Alergi"
                    ? selJenis
                    : currAuto || detectedAlergiList.value[0];
            let foundCfg = target ? autoAllergyConfigs.value[target] : null;
            if (!foundCfg && target) {
                const entry = Object.entries(autoAllergyConfigs.value).find(
                    ([k]) => matchAllergyKey(k, target),
                );
                if (entry) foundCfg = entry[1];
            }
            if (foundCfg) {
                menuItemsAlergi.value = [...foundCfg.menuItems];
                if (foundCfg.giziData) {
                    giziDataAlergi.value = { ...foundCfg.giziData };
                }
            } else {
                menuItemsAlergi.value = getAllergyMenuItemsForTarget(
                    target || "Semua Alergi",
                    activeWorkOrder.value,
                );
            }
            if (
                activeLabelTab.value === "alergi" &&
                filterCetakTipe.value !== "semua"
            ) {
                selectedKelompokIds.value = activeKelompokList.value
                    .filter(
                        (k) =>
                            k.is_menerima !== false &&
                            hasKelompokImpactedAlergi(k),
                    )
                    .map((k) => k.id);
            }
        }
    },
);

watch(
    [labelMode, activeWorkOrder, selectedWoId],
    () => {
        if (labelMode.value === "auto" && activeWorkOrder.value) {
            syncDataFromWorkOrder(activeWorkOrder.value);
        } else if (labelMode.value === "manual") {
            selectedKelompokIds.value = (props.kelompokList || []).map(
                (k) => k.id,
            );
        }
    },
    { immediate: true },
);

watch(
    autoAllergyConfigs,
    (newVal) => {
        if (labelMode.value === "auto" && currentAutoEditingAllergy.value) {
            const cfg = newVal[currentAutoEditingAllergy.value];
            if (cfg && Array.isArray(cfg.menuItems)) {
                menuItemsAlergi.value = [...cfg.menuItems];
            }
        }
    },
    { deep: true },
);

// Watch editingLabel
watch(
    () => props.editingLabel,
    (item) => {
        if (item) {
            labelMode.value = "manual";
            tanggalProduksi.value =
                (item.tanggal_produksi || "").substring(0, 10) || todayStr;
            tanggalExpired.value =
                (item.tanggal_produksi || "").substring(0, 10) || todayStr;
            jamProduksi.value = item.jam_produksi || "12:14";
            gunakanJamProduksi.value = item.tampilkan_jam_produksi ?? false;
            jamExpired.value = item.batas_konsumsi || "12:14";
            gunakanJamExpired.value = item.tampilkan_jam_expired ?? false;

            if (item.petunjuk_menu) {
                const parts = item.petunjuk_menu
                    .split("\n")
                    .map((p) => p.replace(/^[•\-\*]\s*/, "").trim())
                    .filter(Boolean);
                if (parts.length > 0) {
                    menuItems.value = parts;
                }
            }

            if (item.gizi_data) {
                giziData.value = { ...giziData.value, ...item.gizi_data };
                if (item.gizi_data.gizi_alergi) {
                    giziDataAlergi.value = {
                        ...giziDataAlergi.value,
                        ...item.gizi_data.gizi_alergi,
                    };
                }
            }

            if (item.keterangan) {
                try {
                    const parsed = JSON.parse(item.keterangan);
                    if (
                        Array.isArray(parsed.menu_items_alergi) &&
                        parsed.menu_items_alergi.length > 0
                    ) {
                        menuItemsAlergi.value = parsed.menu_items_alergi;
                    }
                    if (parsed.jenis_alergi) {
                        selectedJenisAlergi.value = parsed.jenis_alergi;
                    }
                    if (parsed.tag_alergi) {
                        customTagAlergi.value = parsed.tag_alergi;
                    }
                    if (parsed.manual_porsi_normal !== undefined) {
                        manualPorsiNormal.value =
                            Number(parsed.manual_porsi_normal) || 0;
                    }
                    if (parsed.manual_allergy_configs) {
                        manualAllergyConfigs.value =
                            parsed.manual_allergy_configs;
                    }
                    if (
                        Array.isArray(parsed.selected_manual_allergies) &&
                        parsed.selected_manual_allergies.length > 0
                    ) {
                        selectedManualAllergies.value =
                            parsed.selected_manual_allergies;
                        activeEditingAllergy.value =
                            parsed.selected_manual_allergies[0] || "";
                    }
                    if (parsed.extra_label_buffers) {
                        extraLabelBuffers.value = {
                            normal: parsed.extra_label_buffers.normal || {},
                            normalManual:
                                parsed.extra_label_buffers.normalManual || 0,
                            alergi: parsed.extra_label_buffers.alergi || {},
                            tambahan: {
                                organoleptik:
                                    parsed.extra_label_buffers.tambahan
                                        ?.organoleptik || 0,
                                sampel:
                                    parsed.extra_label_buffers.tambahan
                                        ?.sampel || 0,
                                buffer:
                                    parsed.extra_label_buffers.tambahan
                                        ?.buffer || 0,
                            },
                        };
                    }
                    if (parsed.template01Colors) {
                        template01Colors.value = {
                            ...defaultTemplate01Colors,
                            ...parsed.template01Colors,
                        };
                    }
                    if (parsed.template02Colors) {
                        template02Colors.value = {
                            ...defaultTemplate02Colors,
                            ...parsed.template02Colors,
                        };
                    }
                } catch {
                    // ignore
                }
            }

            if (Array.isArray(item.selected_kelompok_ids)) {
                selectedKelompokIds.value = [...item.selected_kelompok_ids];
            }
        }
    },
    { immediate: true },
);

// Responsive Preview Scaler: Menjaga proporsi & tata letak 1:1 identik di semua perangkat (Desktop, Tablet, HP)
const previewContainerRef = ref(null);
const previewScale = ref(1);

const updatePreviewScale = () => {
    if (!previewContainerRef.value) return;
    const containerW = previewContainerRef.value.clientWidth;
    const padding = containerW < 500 ? 16 : 24;
    const availW = Math.max(100, containerW - padding);
    const nativeW = selectedTemplateId.value === "template-02" ? 440 : 555;

    previewScale.value = Number((availW / nativeW).toFixed(4));
};

const previewScalerStyle = computed(() => {
    const isTpl02 = selectedTemplateId.value === "template-02";
    const nativeW = isTpl02 ? 440 : 555;
    const nativeH = isTpl02 ? 305 : 370;
    const s = previewScale.value;

    const scaledW = Math.round(nativeW * s);
    const scaledH = Math.round(nativeH * s);
    const marginY = Math.round((scaledH - nativeH) / 2);
    const marginX = Math.round((scaledW - nativeW) / 2);

    return {
        width: `${nativeW}px`,
        height: `${nativeH}px`,
        transform: `scale(${s})`,
        transformOrigin: "center center",
        flexShrink: 0,
        margin: `${marginY}px ${marginX}px`,
    };
});

onMounted(() => {
    if (!props.editingLabel) {
        initManualConfigsFromGroups();
    }
    nextTick(() => {
        updatePreviewScale();
        window.addEventListener("resize", updatePreviewScale);
        if (window.ResizeObserver && previewContainerRef.value) {
            const ro = new ResizeObserver(() => {
                updatePreviewScale();
            });
            ro.observe(previewContainerRef.value);
        }
    });
});

watch(selectedTemplateId, () => {
    nextTick(updatePreviewScale);
});

watch(
    () => props.kelompokList,
    (newList) => {
        if (
            newList &&
            newList.length > 0 &&
            !props.editingLabel &&
            manualPorsiNormal.value === 0
        ) {
            initManualConfigsFromGroups();
        }
    },
    { immediate: true },
);

// Menu item placeholder helpers (Sesuai kategori sub menu Rancang Menu)
function getMenuPlaceholder(idx) {
    const examples = [
        "Contoh: Nasi Putih (Makanan Pokok)",
        "Contoh: Ayam Crispy (Lauk Hewani)",
        "Contoh: Tempe Manis Dadu (Lauk Nabati)",
        "Contoh: Sayur Sop / Selada & Timun (Sayuran)",
        "Contoh: Buah Melon / Semangka (Buah)",
    ];
    return examples[idx] || `Contoh: Komponen Menu ${idx + 1}`;
}

function getMenuAlergiPlaceholder(idx) {
    const examples = [
        "Contoh: Nasi Putih (Makanan Pokok)",
        "Contoh: Ayam Crispy (Bebas Telur)",
        "Contoh: Tempe Manis Dadu (Lauk Nabati)",
        "Contoh: Sayur Sop / Selada & Timun (Sayuran)",
        "Contoh: Buah Melon / Semangka (Buah)",
    ];
    return examples[idx] || `Contoh: Menu Pengganti ${idx + 1}`;
}

// Menu item normal helpers
function addMenuItem() {
    menuItems.value.push("");
}

function removeMenuItem(idx) {
    if (menuItems.value.length <= 1) return;
    menuItems.value.splice(idx, 1);
}

function updateMenuItemName(idx, val) {
    menuItems.value[idx] = val;
}

// Menu item alergi helpers
function addMenuItemAlergi() {
    menuItemsAlergi.value.push("");
}

function removeMenuItemAlergi(idx) {
    if (menuItemsAlergi.value.length <= 1) return;
    menuItemsAlergi.value.splice(idx, 1);
}

function updateMenuItemNameAlergi(idx, val) {
    menuItemsAlergi.value[idx] = val;
}

// Generate list of items to print (Supporting Normal & Allergy)
const printableItems = computed(() => {
    const list = [];
    const kelompokList = printableKelompokList.value;

    if (labelMode.value === "manual") {
        const baseKelompok = kelompokList[0] ||
            (props.kelompokList || [])[0] || {
                id: 1,
                nama_kelompok: namaSppg.value,
            };

        const normalList = [];
        const alergiList = [];

        // 1. Simpan Label Porsi Normal
        const count = Number(manualPorsiNormal.value) || 0;
        const extraNormal = getExtraBufferForManualNormal();
        const totalNormalCount = count + extraNormal;
        if (totalNormalCount > 0) {
            normalList.push({
                kelompok: baseKelompok,
                tipeLabel: "normal",
                jenisAlergi: "",
                tagAlergi: "",
                menuItems: [...menuItems.value],
                giziData: { ...giziData.value },
                count: totalNormalCount,
                baseCount: count,
                extraCount: extraNormal,
                jamExpired: jamExpired.value,
                tampilkanJamExpired: gunakanJamExpired.value,
                waktuMaksimal: waktuMaksimal.value,
            });
        }

        // 2. Simpan Label Porsi Alergi per Alergi yang Dipilih
        selectedManualAllergies.value.forEach((jenis) => {
            const cfg = manualAllergyConfigs.value[jenis];
            const aCount = Number(cfg?.porsi) || 0;
            const extraAlergi = getExtraBufferForAlergiItem(null, jenis);
            const totalAlergiCount = aCount + extraAlergi;
            if (totalAlergiCount > 0) {
                alergiList.push({
                    kelompok: baseKelompok,
                    tipeLabel: "alergi",
                    jenisAlergi: jenis,
                    tagAlergi: customTagAlergi.value
                        ? customTagAlergi.value.replace(
                              /KHUSUS\s+ALERGI/gi,
                              "ALERGI",
                          )
                        : `ALERGI: ${jenis.toUpperCase()}`,
                    menuItems: cfg?.menuItems
                        ? [...cfg.menuItems]
                        : [...menuItemsAlergi.value],
                    giziData: cfg?.giziData
                        ? { ...cfg.giziData }
                        : { ...giziDataAlergi.value },
                    count: totalAlergiCount,
                    baseCount: aCount,
                    extraCount: extraAlergi,
                    jamExpired: jamExpired.value,
                    tampilkanJamExpired: gunakanJamExpired.value,
                    waktuMaksimal: waktuMaksimal.value,
                });
            }
        });

        if (filterCetakTipe.value === "normal") return normalList;
        if (filterCetakTipe.value === "alergi") return alergiList;
        return [...normalList, ...alergiList];
    }

    // Mode Otomatis (Work Order)
    const isAuto = true;
    const affectedAlergiList = detectedAlergiList.value;
    const normalList = [];
    const alergiList = [];

    for (const k of kelompokList) {
        const pk = Number(k.total_porsi_kecil) || 0;
        const pb = Number(k.total_porsi_besar) || 0;
        const totalPm = Number(k.total_penerima) || pk + pb;

        let alergiDetails = [];
        if (Array.isArray(k.detail_alergi) && k.detail_alergi.length > 0) {
            alergiDetails = k.detail_alergi;
        } else if (
            Array.isArray(k.keterangan_alergi) &&
            k.keterangan_alergi.length > 0
        ) {
            alergiDetails = k.keterangan_alergi;
        }

        let totalAlergiInGroup = 0;
        const alergiBreakdown = [];

        for (const item of alergiDetails) {
            if (typeof item === "object") {
                const j = (item.jenis_alergi || item.nama || "Alergi").trim();
                if (
                    isAuto &&
                    affectedAlergiList.length > 0 &&
                    !affectedAlergiList.some((al) => matchAllergyKey(al, j))
                ) {
                    continue;
                }
                const count =
                    (Number(item.porsi_kecil) || 0) +
                    (Number(item.porsi_besar) || 0) +
                    (Number(item.jumlah) || 0);
                if (count > 0) {
                    totalAlergiInGroup += count;
                    alergiBreakdown.push({ jenis: j, count });
                }
            } else if (typeof item === "string" && item.trim()) {
                const j = item.trim();
                if (
                    isAuto &&
                    affectedAlergiList.length > 0 &&
                    !affectedAlergiList.some((al) => matchAllergyKey(al, j))
                ) {
                    continue;
                }
                totalAlergiInGroup += 1;
                alergiBreakdown.push({ jenis: j, count: 1 });
            }
        }

        const normalCount = Math.max(0, totalPm - totalAlergiInGroup);
        const extraNormal = getExtraBufferForKelompok(k.id);
        const totalNormalCount = normalCount + extraNormal;

        // 1. Simpan Label Porsi Normal kelompok ini (mendukung split & filter per menu)
        const rincianArr = Array.isArray(k.rincian) ? k.rincian.filter((r) => r.is_menerima !== false) : [];
        const menuBuckets = {};
        rincianArr.forEach((r) => {
            const mk = r.menu_key || k.menu_key || "menu_1";
            const jml = (Number(r.jumlah_laki_laki) || 0) + (Number(r.jumlah_perempuan) || 0) || Number(r.total) || 0;
            if (jml > 0) {
                menuBuckets[mk] = (menuBuckets[mk] || 0) + jml;
            }
        });
        const allMenuEntries = Object.entries(menuBuckets);
        const activeMenuFilter = selectedMenuFilter.value;
        const hasAnyMenuMatch =
            activeMenuFilter === "all" ||
            (allMenuEntries.length > 0
                ? allMenuEntries.some(([mk]) => mk === activeMenuFilter)
                : (k.menu_key || "menu_1") === activeMenuFilter);

        if (!hasAnyMenuMatch) {
            continue;
        }

        const effectiveKelompokForSingleMenu =
            activeMenuFilter !== "all"
                ? { ...k, menu_key: activeMenuFilter }
                : allMenuEntries.length === 1
                  ? { ...k, menu_key: allMenuEntries[0][0] }
                  : { ...k, menu_key: k.menu_key || "menu_1" };

        if (totalNormalCount > 0) {
            const filteredEntries =
                activeMenuFilter === "all"
                    ? allMenuEntries
                    : allMenuEntries.filter(([mk]) => mk === activeMenuFilter);
            const totalBucketPm = allMenuEntries.reduce((s, [, c]) => s + c, 0);
            const isFilteredOrSplit = allMenuEntries.length > 1 || (activeMenuFilter !== "all" && filteredEntries.length > 0);

            if (isFilteredOrSplit && filteredEntries.length > 0) {
                let allocatedMenu = 0;
                filteredEntries.forEach(([mk, bucketPm], mIdx) => {
                    const isLast = mIdx === filteredEntries.length - 1 && activeMenuFilter === "all";
                    const countForMenu = isLast
                        ? Math.max(0, totalNormalCount - allocatedMenu)
                        : Math.round(totalNormalCount * (totalBucketPm > 0 ? bucketPm / totalBucketPm : 1 / allMenuEntries.length));
                    allocatedMenu += countForMenu;
                    if (countForMenu <= 0) return;
                    const kForMenu = { ...k, menu_key: mk };
                    const dist = getBatasMakanDistribution(k);
                    const jam = dist[0]?.jam || getDefaultBatasMakan(k.nama_kelompok, "");
                    normalList.push({
                        kelompok: kForMenu,
                        tipeLabel: "normal",
                        jenisAlergi: "",
                        tagAlergi: "",
                        menuItems: getMenuItemsForKelompok(kForMenu),
                        giziData: getGiziDataForKelompok(kForMenu),
                        count: countForMenu,
                        baseCount: countForMenu,
                        extraCount: 0,
                        jamExpired: tipeBatasKonsumsiAuto.value === "jam" ? jam : jamExpired.value,
                        tampilkanJamExpired: tipeBatasKonsumsiAuto.value === "jam",
                        waktuMaksimal: waktuMaksimal.value,
                    });
                });
            } else if (tipeBatasKonsumsiAuto.value === "jam") {
                const dist = getBatasMakanDistribution(k);
                if (dist.length <= 1) {
                    const jam = dist[0]?.jam || getDefaultBatasMakan(k.nama_kelompok, "");
                    normalList.push({
                        kelompok: effectiveKelompokForSingleMenu,
                        tipeLabel: "normal",
                        jenisAlergi: "",
                        tagAlergi: "",
                        menuItems: getMenuItemsForKelompok(effectiveKelompokForSingleMenu),
                        giziData: getGiziDataForKelompok(effectiveKelompokForSingleMenu),
                        count: totalNormalCount,
                        baseCount: normalCount,
                        extraCount: extraNormal,
                        jamExpired: jam,
                        tampilkanJamExpired: true,
                        waktuMaksimal: waktuMaksimal.value,
                    });
                } else {
                    let allocatedNormal = 0;
                    dist.forEach((d, idx) => {
                        const isLast = idx === dist.length - 1;
                        const porsiThisJam = isLast
                            ? Math.max(0, totalNormalCount - allocatedNormal)
                            : Math.min(
                                  totalNormalCount - allocatedNormal,
                                  Math.round(totalNormalCount * d.ratio),
                              );
                        allocatedNormal += porsiThisJam;

                        if (porsiThisJam > 0) {
                            normalList.push({
                                kelompok: effectiveKelompokForSingleMenu,
                                tipeLabel: "normal",
                                jenisAlergi: "",
                                tagAlergi: "",
                                menuItems: getMenuItemsForKelompok(effectiveKelompokForSingleMenu),
                                giziData: getGiziDataForKelompok(effectiveKelompokForSingleMenu),
                                count: porsiThisJam,
                                baseCount: porsiThisJam,
                                extraCount: 0,
                                jamExpired: d.jam,
                                tampilkanJamExpired: true,
                                waktuMaksimal: waktuMaksimal.value,
                            });
                        }
                    });
                }
            } else {
                normalList.push({
                    kelompok: effectiveKelompokForSingleMenu,
                    tipeLabel: "normal",
                    jenisAlergi: "",
                    tagAlergi: "",
                    menuItems: getMenuItemsForKelompok(effectiveKelompokForSingleMenu),
                    giziData: getGiziDataForKelompok(effectiveKelompokForSingleMenu),
                    count: totalNormalCount,
                    baseCount: normalCount,
                    extraCount: extraNormal,
                    jamExpired: jamExpired.value,
                    tampilkanJamExpired: false,
                    waktuMaksimal: waktuMaksimal.value,
                });
            }
        }

        // 2. Simpan Label Porsi Alergi kelompok ini
        if (alergiBreakdown.length > 0) {
            const distGroup = getBatasMakanDistribution(k);
            const groupJam = distGroup[0]?.jam || getDefaultBatasMakan(k.nama_kelompok, "");
            const isPakaiJam = tipeBatasKonsumsiAuto.value === "jam";

            for (const ab of alergiBreakdown) {
                if (
                    filterCetakTipe.value === "semua" ||
                    selectedJenisAlergi.value === "Semua Alergi" ||
                    matchAllergyKey(selectedJenisAlergi.value, ab.jenis)
                ) {
                    let cfg = autoAllergyConfigs.value[ab.jenis];
                    if (!cfg) {
                        const entry = Object.entries(
                            autoAllergyConfigs.value,
                        ).find(([k]) => matchAllergyKey(k, ab.jenis));
                        if (entry) cfg = entry[1];
                    }
                    const menuList =
                        cfg &&
                        Array.isArray(cfg.menuItems) &&
                        cfg.menuItems.length > 0
                            ? [...cfg.menuItems]
                            : getAllergyMenuItemsForTarget(
                                  ab.jenis,
                                  activeWorkOrder.value,
                              );
                    const giziItem =
                        cfg && cfg.giziData
                            ? { ...cfg.giziData }
                            : { ...giziDataAlergi.value };
                    const tagItem = cfg?.tagAlergi
                        ? cfg.tagAlergi.replace(/KHUSUS\s+ALERGI/gi, "ALERGI")
                        : customTagAlergi.value &&
                            matchAllergyKey(selectedJenisAlergi.value, ab.jenis)
                          ? customTagAlergi.value.replace(
                                /KHUSUS\s+ALERGI/gi,
                                "ALERGI",
                            )
                          : `ALERGI: ${ab.jenis.toUpperCase()}`;

                    const extraAlergi = getExtraBufferForAlergiItem(
                        k.id,
                        ab.jenis,
                    );
                    const totalAlergiCount = ab.count + extraAlergi;

                    if (totalAlergiCount > 0) {
                        alergiList.push({
                            kelompok: effectiveKelompokForSingleMenu,
                            tipeLabel: "alergi",
                            jenisAlergi: ab.jenis,
                            tagAlergi: tagItem,
                            menuItems: menuList,
                            giziData: giziItem,
                            count: totalAlergiCount,
                            baseCount: ab.count,
                            extraCount: extraAlergi,
                            jamExpired: isPakaiJam ? groupJam : jamExpired.value,
                            tampilkanJamExpired: isPakaiJam,
                            waktuMaksimal: waktuMaksimal.value,
                        });
                    }
                }
            }
        }
    }

    // Porsi Tambahan (Uji Organoleptik, Sampel Makanan, Buffer Produksi)
    const tambahanList = [];
    const pt = porsiTambahanData.value;
    const baseUnitKelompok = {
        id: "unit-sppg-tambahan",
        nama_kelompok: namaSppg.value || "SPPG",
        kategori: "Internal SPPG",
        menu_key:
            selectedMenuFilter.value !== "all"
                ? selectedMenuFilter.value
                : woMenusList.value[0]?.menu_key || "menu_1",
    };

    const firstK = kelompokList[0];
    const distFirst = firstK ? getBatasMakanDistribution(firstK) : [];
    const jamTambahan = distFirst[0]?.jam || jamExpired.value;
    const isPakaiJamTambahan = tipeBatasKonsumsiAuto.value === "jam";

    const extraOrg = getExtraBufferForTambahan("organoleptik");
    const totalOrg = pt.organoleptik + extraOrg;
    if (totalOrg > 0) {
        tambahanList.push({
            kelompok: baseUnitKelompok,
            tipeLabel: "tambahan",
            subTipeTambahan: "organoleptik",
            jenisAlergi: "",
            tagAlergi: "UJI ORGANOLEPTIK",
            menuItems: [...menuItems.value],
            giziData: { ...giziData.value },
            count: totalOrg,
            baseCount: pt.organoleptik,
            extraCount: extraOrg,
            jamExpired: isPakaiJamTambahan ? jamTambahan : jamExpired.value,
            tampilkanJamExpired: isPakaiJamTambahan,
            waktuMaksimal: waktuMaksimal.value,
        });
    }

    const extraSampel = getExtraBufferForTambahan("sampel");
    const totalSampel = pt.sampel + extraSampel;
    if (totalSampel > 0) {
        tambahanList.push({
            kelompok: baseUnitKelompok,
            tipeLabel: "tambahan",
            subTipeTambahan: "sampel",
            jenisAlergi: "",
            tagAlergi: "SAMPEL MAKANAN",
            menuItems: [...menuItems.value],
            giziData: { ...giziData.value },
            count: totalSampel,
            baseCount: pt.sampel,
            extraCount: extraSampel,
            jamExpired: isPakaiJamTambahan ? jamTambahan : jamExpired.value,
            tampilkanJamExpired: isPakaiJamTambahan,
            waktuMaksimal: waktuMaksimal.value,
        });
    }

    const extraBuf = getExtraBufferForTambahan("buffer");
    const totalBuf = pt.buffer + extraBuf;
    if (totalBuf > 0) {
        tambahanList.push({
            kelompok: baseUnitKelompok,
            tipeLabel: "tambahan",
            subTipeTambahan: "buffer",
            jenisAlergi: "",
            tagAlergi: "BUFFER PRODUKSI",
            menuItems: [...menuItems.value],
            giziData: { ...giziData.value },
            count: totalBuf,
            baseCount: pt.buffer,
            extraCount: extraBuf,
            jamExpired: isPakaiJamTambahan ? jamTambahan : jamExpired.value,
            tampilkanJamExpired: isPakaiJamTambahan,
            waktuMaksimal: waktuMaksimal.value,
        });
    }

    if (tambahanList.length === 0 && pt.total > 0) {
        tambahanList.push({
            kelompok: baseUnitKelompok,
            tipeLabel: "tambahan",
            subTipeTambahan: "tambahan",
            jenisAlergi: "",
            tagAlergi: "PORSI TAMBAHAN",
            menuItems: [...menuItems.value],
            giziData: { ...giziData.value },
            count: pt.total,
            baseCount: pt.total,
            extraCount: 0,
            jamExpired: isPakaiJamTambahan ? jamTambahan : jamExpired.value,
            tampilkanJamExpired: isPakaiJamTambahan,
            waktuMaksimal: waktuMaksimal.value,
        });
    }

    if (filterCetakTipe.value === "normal") {
        return normalList;
    }
    if (filterCetakTipe.value === "alergi") {
        return alergiList;
    }
    if (filterCetakTipe.value === "pm") {
        return [...normalList, ...alergiList];
    }
    if (filterCetakTipe.value === "tambahan") {
        return tambahanList;
    }
    if (filterCetakTipe.value === "tambahan_organoleptik") {
        return tambahanList.filter((t) => t.subTipeTambahan === "organoleptik");
    }
    if (filterCetakTipe.value === "tambahan_sampel") {
        return tambahanList.filter((t) => t.subTipeTambahan === "sampel");
    }
    if (filterCetakTipe.value === "tambahan_buffer") {
        return tambahanList.filter((t) => t.subTipeTambahan === "buffer");
    }
    // "semua": Gabungkan semua Normal terlebih dahulu, lalu semua Alergi, dan Porsi Tambahan di akhir
    return [...normalList, ...alergiList, ...tambahanList];
});

// Daftar expanded per individu porsi untuk dicetak atau diunduh
const expandedPrintableItems = computed(() => {
    const expanded = [];
    for (const item of printableItems.value) {
        const count =
            item.count && Number(item.count) > 0 ? Number(item.count) : 1;
        for (let i = 0; i < count; i++) {
            expanded.push(item);
        }
    }
    return expanded;
});

// Daftar expanded khusus untuk mode Lembar A4 (9 label/halaman)
// Seluruh label digabungkan penuh menyatu menjadi satu (tidak dipisah per sekolah)
const expandedPrintableItemsA4 = computed(() => {
    return expandedPrintableItems.value;
});



// Total porsi Work Order di hari tersebut untuk auto-fill custom label
const totalWoPorsi = computed(() => {
    if (activeWorkOrder.value) {
        if (
            activeWorkOrder.value.total_porsi &&
            Number(activeWorkOrder.value.total_porsi) > 0
        ) {
            return Number(activeWorkOrder.value.total_porsi);
        }
        if (
            activeWorkOrder.value.total_penerima &&
            Number(activeWorkOrder.value.total_penerima) > 0
        ) {
            return Number(activeWorkOrder.value.total_penerima);
        }
        if (
            activeWorkOrder.value.total_sasaran &&
            Number(activeWorkOrder.value.total_sasaran) > 0
        ) {
            return Number(activeWorkOrder.value.total_sasaran);
        }
    }
    const list =
        printableKelompokList.value.length > 0
            ? printableKelompokList.value
            : activeKelompokList.value;
    const sum = list.reduce((acc, k) => {
        const porsiKecil = Number(k.total_porsi_kecil) || 0;
        const porsiBesar = Number(k.total_porsi_besar) || 0;
        const penerima = Number(k.total_penerima) || porsiKecil + porsiBesar;
        return acc + penerima;
    }, 0);
    return sum > 0 ? sum : 9;
});

// Target porsi aktif sesuai filter / tab cetak saat ini (Normal, Alergi, Tambahan, atau Semua)
const activeScopePorsiCount = computed(() => {
    if (filterCetakTipe.value === "normal") {
        return totalPorsiNormal.value;
    }
    if (filterCetakTipe.value === "alergi") {
        return totalPorsiAlergi.value;
    }
    if (filterCetakTipe.value === "pm") {
        return totalPorsiNormal.value + totalPorsiAlergi.value;
    }
    if (filterCetakTipe.value === "tambahan") {
        return totalPorsiTambahan.value;
    }
    if (filterCetakTipe.value === "tambahan_organoleptik") {
        return porsiTambahanData.value.organoleptik;
    }
    if (filterCetakTipe.value === "tambahan_sampel") {
        return porsiTambahanData.value.sampel;
    }
    if (filterCetakTipe.value === "tambahan_buffer") {
        return porsiTambahanData.value.buffer;
    }
    return totalSemuaPorsi.value;
});

// PDF Download State & Handlers
const isDownloading = ref(false);
const downloadType = ref("");
const downloadFormatOption = ref("a4");
const customLabelCount = ref(activeScopePorsiCount.value || 9);

// Auto-populate custom label count when active scope changes, but keep freely editable
watch(
    activeScopePorsiCount,
    (val) => {
        if (val !== undefined && val !== null) {
            customLabelCount.value = val;
        }
    },
    { immediate: true },
);

watch(downloadFormatOption, (newFormat) => {
    if (newFormat === "custom") {
        if (!customLabelCount.value || customLabelCount.value <= 0) {
            customLabelCount.value = activeScopePorsiCount.value || 9;
        }
    }
});

const downloadProgress = ref({
    phase: "template",
    current: 0,
    total: 0,
    totalPages: 0,
    currentPage: 0,
    percentage: 0,
    etaText: "",
    speedText: "",
    message: "",
});
const downloadError = ref("");
const downloadSuccess = ref(false);
const isDownloadCancelled = ref(false);

function cancelDownloadProcess() {
    isDownloadCancelled.value = true;
    downloadProgress.value = {
        ...downloadProgress.value,
        message: "Membatalkan proses...",
    };
    setTimeout(() => {
        isDownloading.value = false;
        isDownloadCancelled.value = false;
    }, 250);
}

function confirmResetLabelToDefault() {
    showResetConfirmModal.value = false;

    // Reset Mode & Selected WO
    labelMode.value = "auto";
    selectedWoId.value =
        props.initialActiveWo?.id ||
        props.workOrders.find(
            (w) => (w.tanggal || "").substring(0, 10) === todayStr,
        )?.id ||
        props.workOrders[0]?.id ||
        null;

    // Reset Dimensi & Header
    tinggiIsolasiCm.value = 1.5;
    namaSppg.value = props.unitSppg?.nama || "SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)";
    zonaWaktu.value = "WITA";

    // Reset Waktu
    tanggalProduksi.value = todayStr;
    jamProduksi.value = "12:14";
    gunakanJamProduksi.value = false;
    tanggalExpired.value = todayStr;
    jamExpired.value = "12:14";
    gunakanJamExpired.value = false;

    // Reset Waktu Maksimal & Larangan
    waktuMaksimal.value = "2 JAM SETELAH DITERIMA!";
    teksLaranganHeader.value = "MAKANAN INI HANYA UNTUK DIKONSUMSI DI TEMPAT.";
    teksLaranganSub.value = "DILARANG MEMBAWA PULANG!";

    // Reset Menu Makanan Normal
    menuItems.value = [
        "NASI PUTIH",
        "AYAM CRISPY",
        "TEMPE MANIS DADU",
        "SELADA, TIMUN",
        "MELON",
    ];

    // Reset Menu Makanan Alergi
    menuItemsAlergi.value = [
        "NASI PUTIH",
        "AYAM CRISPY (BEBAS TELUR)",
        "TEMPE MANIS DADU",
        "SELADA, TIMUN",
        "MELON",
    ];
    selectedJenisAlergi.value = "Semua Alergi";
    customTagAlergi.value = "";
    filterCetakTipe.value = "semua";

    // Reset Kandungan Gizi
    giziData.value = {
        energi_pb: "624",
        prot_pb: "29.8",
        lmk_pb: "18.8",
        karbo_pb: "82.4",
        serat_pb: "2.0",
        energi_pk: "469",
        prot_pk: "23.4",
        lmk_pk: "15.0",
        karbo_pk: "58.9",
        serat_pk: "1.5",
    };

    giziDataAlergi.value = {
        energi_pb: "624",
        prot_pb: "29.8",
        lmk_pb: "18.8",
        karbo_pb: "82.4",
        serat_pb: "2.0",
        energi_pk: "469",
        prot_pk: "23.4",
        lmk_pk: "15.0",
        karbo_pk: "58.9",
        serat_pk: "1.5",
    };

    // Reset Rincian Harga
    hargaItems.value = [
        { nama: "Nasi Putih", harga_pb: 1155, harga_pk: 770 },
        { nama: "Ayam Crispy", harga_pb: 5812, harga_pk: 4838 },
        { nama: "Tempe Manis Dadu", harga_pb: 1085, harga_pk: 844 },
        { nama: "Selada, Timun", harga_pb: 1046, harga_pk: 792 },
        { nama: "Melon", harga_pb: 1931, harga_pk: 1931 },
    ];

    // Reset Sasaran Kelompok
    selectedKelompokIds.value = receivingKelompokList.value.map((k) => k.id);

    // Reset Download Option
    downloadFormatOption.value = "single";
    customLabelCount.value = totalWoPorsi.value || 9;

    // Reset Cadangan Label
    resetAllBuffers();

    // Jika sedang dalam mode edit label dari daftar, batalkan edit mode
    if (props.editingLabel) {
        emit("cancel-edit");
    }
}

const sandboxParams = ref({
    kelompok: null,
    tipeLabel: "normal",
    jenisAlergi: "",
    tagAlergi: "",
    menuItems: [],
    giziData: {},
    jamExpired: "12:14",
    tampilkanJamExpired: false,
    waktuMaksimal: "2 JAM SETELAH DITERIMA!",
});

const sandboxCardRef = ref(null);

async function getSandboxCardElement(itemOrKelompok) {
    const isItem =
        itemOrKelompok &&
        typeof itemOrKelompok === "object" &&
        ("tipeLabel" in itemOrKelompok || "kelompok" in itemOrKelompok);

    const k = isItem ? itemOrKelompok.kelompok : itemOrKelompok;
    const tipe = isItem ? itemOrKelompok.tipeLabel || "normal" : "normal";
    const subTambahan = isItem ? itemOrKelompok.subTipeTambahan || "" : "";
    const alergi = isItem ? itemOrKelompok.jenisAlergi || "" : "";
    const tag = isItem ? itemOrKelompok.tagAlergi || "" : "";

    const mItems =
        isItem &&
        itemOrKelompok.menuItems &&
        itemOrKelompok.menuItems.length > 0
            ? itemOrKelompok.menuItems
            : tipe === "alergi"
              ? labelMode.value === "auto"
                  ? autoAllergyConfigs.value[alergi]?.menuItems ||
                    getAllergyMenuItemsForTarget(alergi, activeWorkOrder.value)
                  : menuItemsAlergi.value
              : menuItems.value;

    const gData =
        isItem &&
        itemOrKelompok.giziData &&
        Object.keys(itemOrKelompok.giziData).length > 0
            ? itemOrKelompok.giziData
            : tipe === "alergi"
              ? labelMode.value === "auto"
                  ? autoAllergyConfigs.value[alergi]?.giziData ||
                    giziDataAlergi.value
                  : giziDataAlergi.value
              : giziData.value;

    const itemJamExpired =
        itemOrKelompok?.jamExpired ||
        (labelMode.value === "auto" && tipeBatasKonsumsiAuto.value === "jam"
            ? getBatasMakanDistribution(k)[0]?.jam || jamExpired.value
            : jamExpired.value);

    const itemTampilkanJam =
        itemOrKelompok?.tampilkanJamExpired !== undefined
            ? itemOrKelompok.tampilkanJamExpired
            : labelMode.value === "auto"
              ? tipeBatasKonsumsiAuto.value === "jam"
              : gunakanJamExpired.value;

    const itemWaktuMaksimal =
        itemOrKelompok?.waktuMaksimal || waktuMaksimal.value;

    sandboxParams.value = {
        kelompok: k || null,
        tipeLabel: tipe,
        subTipeTambahan: subTambahan,
        jenisAlergi: alergi,
        tagAlergi: tag,
        menuItems: mItems,
        giziData: gData,
        jamExpired: itemJamExpired,
        tampilkanJamExpired: itemTampilkanJam,
        waktuMaksimal: itemWaktuMaksimal,
    };

    await nextTick();
    await new Promise((resolve) => setTimeout(resolve, 50));
    return (
        sandboxCardRef.value?.querySelector(".bgn-label-card") ||
        sandboxCardRef.value?.querySelector(".bgn-label-card-template02") ||
        sandboxCardRef.value
    );
}

// ─── Computed Preview Properties ──────────────────────────────────────────────
const currentPreviewJenisAlergi = computed(() => {
    if (labelMode.value === "manual") {
        if (activeLabelTab.value === "alergi") {
            if (
                selectedJenisAlergi.value &&
                selectedJenisAlergi.value !== "Semua Alergi"
            ) {
                return selectedJenisAlergi.value;
            }
            return (
                activeEditingAllergy.value ||
                selectedManualAllergies.value[0] ||
                "Alergi"
            );
        }
        return "";
    }
    return selectedJenisAlergi.value === "Semua Alergi"
        ? detectedAlergiList.value[0] || "Khusus"
        : selectedJenisAlergi.value;
});

const currentPreviewMenuItems = computed(() => {
    if (
        activeLabelTab.value === "normal" ||
        activeLabelTab.value === "tambahan"
    ) {
        return menuItems.value;
    }
    if (labelMode.value === "manual") {
        const jenis = currentPreviewJenisAlergi.value;
        const cfg = manualAllergyConfigs.value[jenis];
        if (cfg && Array.isArray(cfg.menuItems) && cfg.menuItems.length > 0) {
            return cfg.menuItems;
        }
        return menuItemsAlergi.value;
    }
    // Mode Otomatis
    const jenis = currentPreviewJenisAlergi.value;
    if (jenis) {
        if (autoAllergyConfigs.value[jenis]?.menuItems) {
            return autoAllergyConfigs.value[jenis].menuItems;
        }
        const entry = Object.entries(autoAllergyConfigs.value).find(([k]) =>
            matchAllergyKey(k, jenis),
        );
        if (entry && entry[1]?.menuItems) {
            return entry[1].menuItems;
        }
    }
    return getAllergyMenuItemsForTarget(
        jenis || "Semua Alergi",
        activeWorkOrder.value,
    );
});

const currentPreviewGiziData = computed(() => {
    if (
        activeLabelTab.value === "normal" ||
        activeLabelTab.value === "tambahan"
    ) {
        return giziData.value;
    }
    if (labelMode.value === "manual") {
        const jenis = currentPreviewJenisAlergi.value;
        const cfg = manualAllergyConfigs.value[jenis];
        if (cfg && cfg.giziData) {
            return cfg.giziData;
        }
        return giziDataAlergi.value;
    }
    // Mode Otomatis
    const jenis = currentPreviewJenisAlergi.value;
    if (jenis) {
        if (autoAllergyConfigs.value[jenis]?.giziData) {
            return autoAllergyConfigs.value[jenis].giziData;
        }
        const entry = Object.entries(autoAllergyConfigs.value).find(([k]) =>
            matchAllergyKey(k, jenis),
        );
        if (entry && entry[1]?.giziData) {
            return entry[1].giziData;
        }
    }
    return giziDataAlergi.value;
});

const selectedSubTambahan = ref("organoleptik");

const currentPreviewTag = computed(() => {
    if (activeLabelTab.value === "tambahan") {
        if (selectedSubTambahan.value === "sampel") return "SAMPEL MAKANAN";
        if (selectedSubTambahan.value === "buffer") return "BUFFER PRODUKSI";
        return "UJI ORGANOLEPTIK";
    }
    if (activeLabelTab.value === "alergi") {
        if (customTagAlergi.value) {
            return customTagAlergi.value.replace(/KHUSUS\s+ALERGI/gi, "ALERGI");
        }
        return currentPreviewJenisAlergi.value
            ? `ALERGI: ${currentPreviewJenisAlergi.value.toUpperCase()}`
            : "";
    }
    return "";
});

const previewKelompok = computed(() => {
    if (activeLabelTab.value === "tambahan") {
        return {
            id: "unit-sppg-tambahan",
            nama_kelompok: namaSppg.value || "SPPG",
            kategori: "Internal SPPG",
        };
    }
    return printableKelompokList.value[0] || activeKelompokList.value[0];
});

const currentPreviewJamExpired = computed(() => {
    if (labelMode.value === "auto") {
        if (tipeBatasKonsumsiAuto.value === "jam") {
            const k = previewKelompok.value;
            const dist = getBatasMakanDistribution(k);
            return dist[0]?.jam || getDefaultBatasMakan(k?.nama_kelompok, "");
        }
        return jamExpired.value;
    }
    return jamExpired.value;
});

const currentPreviewTampilkanJamExpired = computed(() => {
    if (labelMode.value === "auto") {
        return tipeBatasKonsumsiAuto.value === "jam";
    }
    return gunakanJamExpired.value;
});

const currentPreviewWaktuMaksimal = computed(() => {
    return waktuMaksimal.value;
});

// Daftar Waktu Batas Makan Unik dari Daftar PM yang Terpilih (Khusus Mode Otomatis Pakai Jam)
const distinctWaktuList = computed(() => {
    if (labelMode.value !== "auto" || tipeBatasKonsumsiAuto.value !== "jam") {
        return [];
    }
    const map = new Map();

    // 1. Ambil dari seluruh kelompok sasaran PM yang tercentang/terpilih
    for (const k of printableKelompokList.value) {
        const dist = getBatasMakanDistribution(k);
        for (const d of dist) {
            const jam = d.jam || "11:00";
            if (!map.has(jam)) {
                map.set(jam, {
                    jam,
                    jamClean: jam.replace(":", "-"),
                    totalLabel: 0,
                    kelompokSet: new Set(),
                });
            }
            const entry = map.get(jam);
            if (k.nama_kelompok) {
                entry.kelompokSet.add(k.nama_kelompok);
            }
        }
    }

    // 2. Akumulasikan total label dari printableItems
    for (const item of printableItems.value) {
        const jam = item.jamExpired || "11:00";
        if (!map.has(jam)) {
            map.set(jam, {
                jam,
                jamClean: jam.replace(":", "-"),
                totalLabel: 0,
                kelompokSet: new Set(),
            });
        }
        const entry = map.get(jam);
        const count = item.count && Number(item.count) > 0 ? Number(item.count) : 1;
        entry.totalLabel += count;
        if (item.kelompok?.nama_kelompok) {
            entry.kelompokSet.add(item.kelompok.nama_kelompok);
        }
    }

    return Array.from(map.values())
        .map((e) => {
            const itemsForJam = expandedPrintableItemsA4.value.filter(
                (it) => (it.jamExpired || "11:00") === e.jam,
            );
            const totalLembarA4 = itemsForJam.length > 0
                ? calculateA4TotalPages(itemsForJam, itemsForJam.length, 9)
                : 0;
            return {
                jam: e.jam,
                jamClean: e.jamClean,
                totalLabel: e.totalLabel,
                totalLembarA4,
                itemsForJam,
                kelompokList: Array.from(e.kelompokSet),
            };
        })
        .sort((a, b) => a.jam.localeCompare(b.jam));
});

const isMultiMenuMode = computed(
    () => labelMode.value === "auto" && woMenusList.value.length > 1,
);

const isJamAutoMode = computed(
    () => labelMode.value === "auto" && tipeBatasKonsumsiAuto.value === "jam",
);

function getMenuCodeFromKey(menuKey) {
    if (!isMultiMenuMode.value || !menuKey || menuKey === "all") return "";
    const idx = woMenusList.value.findIndex(
        (m, i) => (m.menu_key || `menu_${i + 1}`) === menuKey,
    );
    if (idx >= 0) return `M${idx + 1}`;
    const numMatch = String(menuKey).match(/(\d+)/);
    return numMatch ? `M${numMatch[1]}` : "M1";
}

function getMenuDisplayNameFromKey(menuKey) {
    if (!isMultiMenuMode.value || !menuKey || menuKey === "all") return "";
    const idx = woMenusList.value.findIndex(
        (m, i) => (m.menu_key || `menu_${i + 1}`) === menuKey,
    );
    const mv = idx >= 0 ? woMenusList.value[idx] : null;
    const labelIdx = idx >= 0 ? idx + 1 : 1;
    return mv?.nama_menu ? `Menu ${labelIdx}: ${mv.nama_menu}` : `Menu ${labelIdx}`;
}

// Daftar kategori download gabungan (Menu M1/M2/dst x Waktu Batas Makan)
const downloadCategoriesList = computed(() => {
    const map = new Map();
    const multiMenu = isMultiMenuMode.value;
    const jamMode = isJamAutoMode.value;

    for (const item of printableItems.value) {
        const mk = multiMenu ? (item.kelompok?.menu_key || "menu_1") : "all";
        const jam = jamMode ? (item.jamExpired || "11:00") : "pesan";
        const groupKey = `${mk}__${jam}`;

        if (!map.has(groupKey)) {
            map.set(groupKey, {
                key: groupKey,
                menuKey: mk,
                menuCode: multiMenu ? getMenuCodeFromKey(mk) : "",
                menuName: multiMenu ? getMenuDisplayNameFromKey(mk) : "",
                jam: jamMode ? jam : null,
                jamClean: jamMode ? jam.replace(":", "-") : "",
                totalLabel: 0,
                kelompokSet: new Set(),
            });
        }
        const entry = map.get(groupKey);
        const count = item.count && Number(item.count) > 0 ? Number(item.count) : 1;
        entry.totalLabel += count;
        if (item.kelompok?.nama_kelompok) {
            entry.kelompokSet.add(item.kelompok.nama_kelompok);
        }
    }

    return Array.from(map.values())
        .map((e) => {
            const itemsForGroup = expandedPrintableItemsA4.value.filter((it) => {
                const matchMenu =
                    !multiMenu || (it.kelompok?.menu_key || "menu_1") === e.menuKey;
                const matchJam =
                    !jamMode || (it.jamExpired || "11:00") === e.jam;
                return matchMenu && matchJam;
            });
            const totalLembarA4 =
                itemsForGroup.length > 0
                    ? calculateA4TotalPages(itemsForGroup, itemsForGroup.length, 9)
                    : 0;
            return {
                ...e,
                totalLembarA4,
                itemsForJam: itemsForGroup,
                kelompokList: Array.from(e.kelompokSet),
            };
        })
        .sort((a, b) => {
            const menuCmp = (a.menuCode || "").localeCompare(b.menuCode || "", undefined, { numeric: true });
            if (menuCmp !== 0) return menuCmp;
            return (a.jam || "").localeCompare(b.jam || "");
        });
});

const hasMultipleMenusInDownload = computed(() => {
    const keys = new Set(downloadCategoriesList.value.map((c) => c.menuKey));
    return isMultiMenuMode.value && keys.size > 1;
});

const hasMultipleWaktusInDownload = computed(() => {
    const jams = new Set(downloadCategoriesList.value.map((c) => c.jam).filter(Boolean));
    return isJamAutoMode.value && jams.size > 1;
});

const showWaktuDownloadModal = ref(false);
const pendingDownloadFormat = ref("single");

const currentScopeA4Pages = computed(() => {
    const list = expandedPrintableItemsA4.value;
    if (!list || list.length === 0) return 0;
    if (downloadFormatOption.value === "custom") {
        const customTotal = parseInt(customLabelCount.value, 10) || list.length;
        return calculateA4TotalPages(list, customTotal, 9);
    }
    return calculateA4TotalPages(list, list.length, 9);
});

const totalCombinedLembarA4 = computed(() => {
    const list = expandedPrintableItemsA4.value;
    if (!list || list.length === 0) return 0;
    if (pendingDownloadFormat.value === "custom") {
        const customTotal = parseInt(customLabelCount.value, 10) || list.length;
        return calculateA4TotalPages(list, customTotal, 9);
    }
    return calculateA4TotalPages(list, list.length, 9);
});

const isPendingA4GridFormat = computed(
    () =>
        pendingDownloadFormat.value === "a4" ||
        pendingDownloadFormat.value === "custom",
);

function getModalLabelCountForWaktu(w) {
    if (pendingDownloadFormat.value === "custom") {
        return parseInt(customLabelCount.value, 10) || w.totalLabel;
    }
    return w.totalLabel;
}

function getModalSheetCountForWaktu(w) {
    if (pendingDownloadFormat.value === "custom") {
        const list = w.itemsForJam || [];
        const customTotal = parseInt(customLabelCount.value, 10) || list.length;
        return list.length > 0 ? calculateA4TotalPages(list, customTotal, 9) : 0;
    }
    return w.totalLembarA4;
}

function getPreviewFilenameForJam(jam, menuCode = "") {
    const selectedType = pendingDownloadFormat.value || downloadFormatOption.value || "single";
    const jenisCetak =
        selectedType === "single"
            ? "Tunggal"
            : selectedType === "custom"
              ? "Kustom"
              : "Kolase";
    const templateCode = selectedTemplateId.value === "template-02" ? "T2" : "T1";
    const rawTgl = tanggalProduksi.value || todayStr;
    let yyyyMmDd = "";
    if (rawTgl && rawTgl.includes("-")) {
        const parts = rawTgl.split("-");
        if (parts.length === 3 && parts[0].length === 4) {
            yyyyMmDd = `${parts[0]}${parts[1].padStart(2, "0")}${parts[2].padStart(2, "0")}`;
        }
    }
    if (!yyyyMmDd || yyyyMmDd.length !== 8) {
        const now = new Date();
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, "0");
        const day = String(now.getDate()).padStart(2, "0");
        yyyyMmDd = `${y}${m}${day}`;
    }
    const idSppg = (props.unitSppg?.id_sppg || "IDSPPG").trim();
    const menuSegment = menuCode ? `_${menuCode}` : "";
    if (isJamAutoMode.value && jam) {
        const jamClean = jam.replace(":", "-");
        return `Label_${templateCode}${menuSegment}_Waktu_${jamClean}_${jenisCetak}_WO-${yyyyMmDd}_${idSppg}.pdf`;
    }
    return `Label_${templateCode}${menuSegment}_Pesan_${jenisCetak}_WO-${yyyyMmDd}_${idSppg}.pdf`;
}

const toast = useToast();

function handleDownloadClick(format = null) {
    const selectedFormat = format || downloadFormatOption.value || "single";
    // Buka modal pilihan jika terdapat lebih dari 1 kategori (multi-menu dan/atau multi-waktu)
    if (downloadCategoriesList.value.length > 1) {
        pendingDownloadFormat.value = selectedFormat;
        showWaktuDownloadModal.value = true;
        return;
    }

    const singleCat = downloadCategoriesList.value[0];
    const defaultJam = singleCat?.jam || distinctWaktuList.value[0]?.jam || "11:00";
    const defaultMenuKey =
        singleCat?.menuKey && singleCat.menuKey !== "all"
            ? singleCat.menuKey
            : null;
    startDownload(
        selectedFormat,
        isJamAutoMode.value ? defaultJam : null,
        defaultMenuKey,
    );
}

function downloadSpecificCategory(cat) {
    showWaktuDownloadModal.value = false;
    startDownload(
        pendingDownloadFormat.value,
        cat.jam || null,
        cat.menuKey && cat.menuKey !== "all" ? cat.menuKey : null,
    );
}

function downloadAllWaktuCombined() {
    showWaktuDownloadModal.value = false;
    startDownload(pendingDownloadFormat.value, null, null);
}

async function startDownload(type = null, targetJam = null, targetMenuKey = null) {
    const selectedType = type || downloadFormatOption.value || "single";
    let baseItems =
        selectedType === "a4" || selectedType === "custom"
            ? expandedPrintableItemsA4.value
            : expandedPrintableItems.value;

    // Filter berdasarkan target menu (M1/M2/M3) jika ditentukan
    if (targetMenuKey && targetMenuKey !== "all" && isMultiMenuMode.value) {
        baseItems = baseItems.filter(
            (item) => (item.kelompok?.menu_key || "menu_1") === targetMenuKey,
        );
    }

    // Filter berdasarkan target jam jika ditentukan
    if (targetJam && tipeBatasKonsumsiAuto.value === "jam") {
        baseItems = baseItems.filter(
            (item) => (item.jamExpired || "11:00") === targetJam,
        );
    }

    if (baseItems.length === 0) {
        if (
            filterCetakTipe.value === "alergi" ||
            activeLabelTab.value === "alergi"
        ) {
            toast.warning("Tidak ada porsi alergi yang terdaftar pada kelompok sasaran terpilih untuk Work Order ini.");
        } else {
            toast.warning("Tidak ada label yang dapat diunduh untuk waktu atau filter terpilih.");
        }
        return;
    }

    const itemsToPrint = baseItems;

    const logoSlotKey = selectedTemplateId.value === "template-02" ? "label_template_2" : "label_template_1";
    const logoDocTitle = selectedTemplateId.value === "template-02"
        ? "Label Kemasan Makanan (Template 1)"
        : "Label Kemasan Makanan (Template 2)";
    const logoConfirmed = await confirmLogoWarningIfNeeded([logoSlotKey], logoDocTitle);
    if (!logoConfirmed) return;

    isDownloading.value = true;
    isDownloadCancelled.value = false;
    downloadType.value = selectedType;
    downloadError.value = "";
    downloadSuccess.value = false;

    const totalCount =
        selectedType === "custom"
            ? parseInt(customLabelCount.value, 10) || itemsToPrint.length
            : itemsToPrint.length;

    const tipeDesc = targetJam
        ? `Waktu ${targetJam} WITA`
        : filterCetakTipe.value === "alergi"
          ? "Porsi Alergi"
          : filterCetakTipe.value === "normal"
            ? "Porsi Normal"
            : filterCetakTipe.value === "tambahan"
              ? "Porsi Tambahan"
              : filterCetakTipe.value === "tambahan_organoleptik"
                ? "Porsi Tambahan Organoleptik"
                : filterCetakTipe.value === "tambahan_sampel"
                  ? "Porsi Tambahan Sampel"
                  : filterCetakTipe.value === "tambahan_buffer"
                    ? "Porsi Tambahan Buffer"
                    : filterCetakTipe.value === "pm"
                      ? "Porsi PM Saja"
                      : "Semua Porsi";

    const computedTotalPages =
        selectedType === "a4" || selectedType === "custom"
            ? calculateA4TotalPages(itemsToPrint, totalCount, 9)
            : totalCount;

    downloadProgress.value = {
        current: 0,
        total: totalCount,
        totalPages: computedTotalPages,
        currentPage: 1,
        percentage: 0,
        etaText: "Menyiapkan render...",
        speedText: "",
        message:
            selectedType === "a4" || selectedType === "custom"
                ? `Menyiapkan ${computedTotalPages} Lembar A4 (${totalCount} label, 9 per lembar • ${tipeDesc})...`
                : `Menyiapkan ${totalCount} kartu label resmi BGN (${tipeDesc})...`,
    };

    try {
        // 1. Format Tanggal YYYYMMDD
        const rawTgl = tanggalProduksi.value || todayStr;
        let yyyyMmDd = "";
        if (rawTgl && rawTgl.includes("-")) {
            const parts = rawTgl.split("-");
            if (parts.length === 3 && parts[0].length === 4) {
                yyyyMmDd = `${parts[0]}${parts[1].padStart(2, "0")}${parts[2].padStart(2, "0")}`;
            }
        }
        if (!yyyyMmDd || yyyyMmDd.length !== 8) {
            const d = new Date(rawTgl);
            if (!isNaN(d.getTime())) {
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, "0");
                const day = String(d.getDate()).padStart(2, "0");
                yyyyMmDd = `${y}${m}${day}`;
            } else {
                const now = new Date();
                const y = now.getFullYear();
                const m = String(now.getMonth() + 1).padStart(2, "0");
                const day = String(now.getDate()).padStart(2, "0");
                yyyyMmDd = `${y}${m}${day}`;
            }
        }

        // 2. Tipe Cetak: Tunggal, Kolase, Kustom
        const jenisCetak =
            selectedType === "single"
                ? "Tunggal"
                : selectedType === "custom"
                  ? "Kustom"
                  : "Kolase";

        // 3. ID SPPG
        const idSppg = (props.unitSppg?.id_sppg || "IDSPPG").trim();

        // 4. Kode Template (T1 = Template 01, T2 = Template 02)
        const templateCode = selectedTemplateId.value === "template-02" ? "T2" : "T1";

        // 5. Nama File PDF Standar Baru:
        // Gunakan Waktu: Label_T1_[M1_]Waktu_10-00_Tunggal_WO-YYYYMMDD_IDSPPG.pdf
        // Gunakan Pesan: Label_T1_[M1_]Pesan_Kustom_WO-YYYYMMDD_IDSPPG.pdf
        const menuCodeForFile =
            targetMenuKey && isMultiMenuMode.value
                ? getMenuCodeFromKey(targetMenuKey)
                : "";
        const menuSegment = menuCodeForFile ? `_${menuCodeForFile}` : "";
        let filename = "";
        if (tipeBatasKonsumsiAuto.value === "jam") {
            const jamVal = targetJam || itemsToPrint[0]?.jamExpired || "11:00";
            const jamClean = jamVal.replace(":", "-");
            filename = `Label_${templateCode}${menuSegment}_Waktu_${jamClean}_${jenisCetak}_WO-${yyyyMmDd}_${idSppg}.pdf`;
        } else {
            filename = `Label_${templateCode}${menuSegment}_Pesan_${jenisCetak}_WO-${yyyyMmDd}_${idSppg}.pdf`;
        }

        const jamExpiredFinal =
            targetJam ||
            (labelMode.value === "auto" && tipeBatasKonsumsiAuto.value === "jam"
                ? itemsToPrint[0]?.jamExpired || "11:00"
                : jamExpired.value);

        const globalConfig = {
            namaSppg: namaSppg.value,
            tanggalProduksi: tanggalProduksi.value,
            jamProduksi: jamProduksi.value,
            tampilkanJamProduksi: gunakanJamProduksi.value,
            jamExpired: jamExpiredFinal,
            tampilkanJamExpired:
                labelMode.value === "auto"
                    ? tipeBatasKonsumsiAuto.value === "jam"
                    : gunakanJamExpired.value,
            zonaWaktu: zonaWaktu.value,
            waktuMaksimal: waktuMaksimal.value,
            teksLaranganHeader: teksLaranganHeader.value,
            teksLaranganSub: teksLaranganSub.value,
            kontakBaris1: kontakPengaduanBaris1.value,
            kontakBaris2: kontakPengaduanBaris2.value,
            kontakBaris3: kontakPengaduanBaris3.value,
            kontakBaris4: kontakPengaduanBaris4.value,
            menuItems: menuItems.value,
            giziData: giziData.value,
            template01Colors: { ...template01Colors.value },
            template02Colors: { ...template02Colors.value },
            skipLogoConfirm: true,
        };

        if (selectedTemplateId.value === "template-02") {
            // Template 02 (Standar Layout Excel BGN - Pure Vector/Text PDF)
            if (selectedType === "single") {
                await downloadPdfTemplate02SingleMode({
                    printableItems: itemsToPrint,
                    printableKelompokList: printableKelompokList.value,
                    customCount: totalCount,
                    globalConfig,
                    filename,
                    isCancelled: () => isDownloadCancelled.value,
                    onProgress: (p) => {
                        downloadProgress.value = {
                            ...downloadProgress.value,
                            ...p,
                        };
                    },
                });
            } else if (selectedType === "a4" || selectedType === "custom") {
                await downloadPdfTemplate02A4GridMode({
                    printableItems: itemsToPrint,
                    printableKelompokList: printableKelompokList.value,
                    customCount: totalCount,
                    globalConfig,
                    filename,
                    isCancelled: () => isDownloadCancelled.value,
                    onProgress: (p) => {
                        downloadProgress.value = {
                            ...downloadProgress.value,
                            ...p,
                        };
                    },
                });
            }
        } else {
            // Template 01 (Visual Kartu Grafis Modern)
            if (selectedType === "single") {
                await downloadPdfSingleMode({
                    printableItems: itemsToPrint,
                    printableKelompokList: printableKelompokList.value,
                    customCount: totalCount,
                    globalConfig,
                    getRenderElement: getSandboxCardElement,
                    filename,
                    isCancelled: () => isDownloadCancelled.value,
                    onProgress: (p) => {
                        downloadProgress.value = {
                            ...downloadProgress.value,
                            ...p,
                        };
                    },
                });
            } else if (selectedType === "a4" || selectedType === "custom") {
                await downloadPdfA4GridMode({
                    printableItems: itemsToPrint,
                    printableKelompokList: printableKelompokList.value,
                    customCount: totalCount,
                    globalConfig,
                    getRenderElement: getSandboxCardElement,
                    filename,
                    isCancelled: () => isDownloadCancelled.value,
                    onProgress: (p) => {
                        downloadProgress.value = {
                            ...downloadProgress.value,
                            ...p,
                        };
                    },
                });
            }
        }

        if (!isDownloadCancelled.value) {
            downloadSuccess.value = true;
            setTimeout(() => {
                if (downloadSuccess.value) {
                    isDownloading.value = false;
                }
            }, 1200);
        }
    } catch (err) {
        if (err.name === "AbortError" || isDownloadCancelled.value) {
            isDownloading.value = false;
            isDownloadCancelled.value = false;
            return;
        }
        downloadError.value =
            err.message || "Terjadi kesalahan saat memproses file PDF.";
    }
}

async function startPrintDirect() {
    const itemsToPrint = expandedPrintableItems.value;
    if (itemsToPrint.length === 0) {
        if (
            filterCetakTipe.value === "alergi" ||
            activeLabelTab.value === "alergi"
        ) {
            toast.warning("Tidak ada porsi alergi yang terdaftar pada kelompok sasaran terpilih.");
        } else {
            toast.warning("Silakan pilih minimal 1 kelompok sasaran.");
        }
        return;
    }
    const logoSlotKey = selectedTemplateId.value === "template-02" ? "label_template_2" : "label_template_1";
    const logoDocTitle = selectedTemplateId.value === "template-02"
        ? "Cetak Label Kemasan (Template 1)"
        : "Cetak Label Kemasan (Template 2)";
    const logoConfirmed = await confirmLogoWarningIfNeeded([logoSlotKey], logoDocTitle);
    if (!logoConfirmed) return;

    isDownloading.value = true;
    isDownloadCancelled.value = false;
    downloadType.value = "print";
    downloadError.value = "";
    downloadSuccess.value = false;

    const tipeDesc =
        filterCetakTipe.value === "alergi"
            ? "Porsi Alergi"
            : filterCetakTipe.value === "normal"
              ? "Porsi Normal"
              : filterCetakTipe.value === "tambahan"
                ? "Porsi Tambahan"
                : filterCetakTipe.value === "tambahan_organoleptik"
                  ? "Porsi Tambahan Organoleptik"
                  : filterCetakTipe.value === "tambahan_sampel"
                    ? "Porsi Tambahan Sampel"
                    : filterCetakTipe.value === "tambahan_buffer"
                      ? "Porsi Tambahan Buffer"
                      : filterCetakTipe.value === "pm"
                        ? "Porsi PM Saja"
                        : "Semua Porsi";

    downloadProgress.value = {
        current: 0,
        total: itemsToPrint.length,
        totalPages: itemsToPrint.length,
        currentPage: 1,
        percentage: 0,
        etaText: "Menyiapkan cetakan...",
        speedText: "",
        message: `Menyiapkan ${itemsToPrint.length} label (${tipeDesc}) ukuran 9x6cm untuk dicetak...`,
    };

    try {
        const globalConfig = {
            namaSppg: namaSppg.value,
            tanggalProduksi: tanggalProduksi.value,
            jamProduksi: jamProduksi.value,
            tampilkanJamProduksi: gunakanJamProduksi.value,
            jamExpired:
                labelMode.value === "auto" && tipeBatasKonsumsiAuto.value === "jam"
                    ? getBatasMakanDistribution(previewKelompok.value)[0]?.jam || jamExpired.value
                    : jamExpired.value,
            tampilkanJamExpired:
                labelMode.value === "auto"
                    ? tipeBatasKonsumsiAuto.value === "jam"
                    : gunakanJamExpired.value,
            zonaWaktu: zonaWaktu.value,
            waktuMaksimal: waktuMaksimal.value,
            teksLaranganHeader: teksLaranganHeader.value,
            teksLaranganSub: teksLaranganSub.value,
            kontakBaris1: kontakPengaduanBaris1.value,
            kontakBaris2: kontakPengaduanBaris2.value,
            kontakBaris3: kontakPengaduanBaris3.value,
            kontakBaris4: kontakPengaduanBaris4.value,
            menuItems: menuItems.value,
            giziData: giziData.value,
            template01Colors: { ...template01Colors.value },
            template02Colors: { ...template02Colors.value },
            skipLogoConfirm: true,
        };

        if (selectedTemplateId.value === "template-02") {
            await printPdfTemplate02SingleMode({
                printableItems: itemsToPrint,
                printableKelompokList: printableKelompokList.value,
                globalConfig,
                isCancelled: () => isDownloadCancelled.value,
                onProgress: (p) => {
                    downloadProgress.value = { ...downloadProgress.value, ...p };
                },
            });
        } else {
            await printPdfSingleMode({
                printableItems: itemsToPrint,
                printableKelompokList: printableKelompokList.value,
                globalConfig,
                getRenderElement: getSandboxCardElement,
                isCancelled: () => isDownloadCancelled.value,
                onProgress: (p) => {
                    downloadProgress.value = { ...downloadProgress.value, ...p };
                },
            });
        }

        if (!isDownloadCancelled.value) {
            downloadSuccess.value = true;
            setTimeout(() => {
                if (downloadSuccess.value) {
                    isDownloading.value = false;
                }
            }, 1200);
        }
    } catch (err) {
        if (err.name === "AbortError" || isDownloadCancelled.value) {
            isDownloading.value = false;
            isDownloadCancelled.value = false;
            return;
        }
        downloadError.value =
            err.message || "Terjadi kesalahan saat menyiapkan cetakan.";
    }
}
const showResetConfirmModal = ref(false);
</script>

<template>
    <div class="space-y-6">
        <!-- Header Control Panel -->
        <div class="print:hidden space-y-6">
            <!-- Edit Mode Banner -->
            <div
                v-if="editingLabel"
                class="p-4 bg-amber-50 border border-amber-200 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="h-10 w-10 rounded-xl bg-amber-700 text-white flex items-center justify-center shrink-0 shadow-2xs"
                    >
                        <Edit3 class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <span
                                class="text-xs font-black uppercase tracking-wider text-amber-800"
                            >
                                Mode Edit Label
                            </span>
                            <span
                                class="font-mono font-bold text-amber-900 bg-amber-200/60 px-2 py-0.5 rounded text-[11px]"
                            >
                                {{ editingLabel.nomor_label }}
                            </span>
                        </div>
                        <p class="text-xs text-amber-900 mt-0.5 font-medium">
                            Anda sedang mengedit data label:
                            <strong>{{ editingLabel.nama_menu }}</strong
                            >. Klik "Perbarui Simpanan Label" untuk menyimpan
                            perubahan.
                        </p>
                    </div>
                </div>
                <Button
                    type="button"
                    @click="emit('cancel-edit')"
                    className="h-9 px-3.5 bg-white hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-xs flex items-center gap-1.5 shadow-2xs cursor-pointer shrink-0"
                >
                    <ArrowLeft class="h-4 w-4" />
                    <span>Batal Edit / Buat Baru</span>
                </Button>
            </div>

            <!-- Top Action Header -->
            <Card className="bg-white border-slate-200/80 shadow-xs">
                <CardHeader
                    className="p-4 sm:p-5 border-b border-slate-100 bg-slate-50/50"
                >
                    <div
                        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
                    >
                        <div>
                            <div class="flex items-center gap-3 flex-wrap">
                                <CardTitle
                                    class="text-base sm:text-lg font-bold text-slate-900 flex items-center gap-2"
                                >
                                    <Tag class="h-5 w-5 text-primary" />
                                    <span>Konfigurasi Label</span>
                                </CardTitle>

                                <!-- Pilihan Template Desain: Template 01 vs Template 02 -->
                                <div
                                    class="flex items-center gap-1 p-1 bg-slate-200/90 rounded-xl border border-slate-300"
                                >
                                    <button
                                        type="button"
                                        @click="selectedTemplateId = 'template-02'"
                                        :class="[
                                            'px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer flex items-center justify-center',
                                            selectedTemplateId === 'template-02'
                                                ? 'bg-emerald-600 text-white shadow-2xs font-extrabold'
                                                : 'text-slate-600 hover:text-slate-900',
                                        ]"
                                    >
                                        <span>Template 01</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="selectedTemplateId = 'template-01'"
                                        :class="[
                                            'px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer flex items-center justify-center',
                                            selectedTemplateId === 'template-01'
                                                ? 'bg-white text-blue-900 shadow-2xs font-extrabold ring-1 ring-blue-300'
                                                : 'text-slate-600 hover:text-slate-900',
                                        ]"
                                    >
                                        <span>Template 02</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex items-center gap-2 shrink-0 flex-wrap">
                            <!-- Filter Menu (jika WO memiliki > 1 menu) -->
                            <select
                                v-if="labelMode === 'auto' && woMenusList.length > 1"
                                v-model="selectedMenuFilter"
                                aria-label="Filter menu untuk label kemasan"
                                class="w-full sm:w-auto max-w-full h-8 sm:h-9 bg-white border border-slate-300 text-slate-800 text-xs font-bold rounded-lg pl-2.5 sm:pl-3 pr-8 focus-visible:outline-none focus:ring-2 focus:ring-primary cursor-pointer"
                            >
                                <option value="all">
                                    Semua Menu ({{ woMenusList.length }} Menu)
                                </option>
                                <option
                                    v-for="(mv, mIdx) in woMenusList"
                                    :key="mv.menu_key || mIdx"
                                    :value="mv.menu_key || `menu_${mIdx + 1}`"
                                >
                                    {{ mv.label || `Menu ${mIdx + 1}` }}: {{ mv.nama_menu || '-' }}
                                </option>
                            </select>

                            <!-- Filter Cetak: Semua / PM / Normal / Alergi / Tambahan -->

                            <select
                                v-model="filterCetakTipe"
                                aria-label="Pilih jenis porsi untuk dicetak atau diunduh"
                                class="w-full sm:w-auto max-w-full h-8 sm:h-9 bg-white border border-slate-300 text-slate-800 text-xs font-bold rounded-lg pl-2.5 sm:pl-3 pr-8 sm:pr-8.5 focus-visible:outline-none focus:ring-2 focus:ring-primary cursor-pointer"
                                title="Pilih porsi yang akan dicetak atau diunduh"
                            >
                                <option value="semua">
                                    Semua Porsi
                                    {{
                                        totalPorsiTambahan > 0
                                            ? "(Normal, Alergi & Tambahan)"
                                            : "(Normal & Alergi)"
                                    }}
                                    [{{ totalSemuaPorsi }}]
                                </option>
                                <option
                                    v-if="totalPorsiTambahan > 0"
                                    value="pm"
                                >
                                    Semua Porsi PM Saja [{{
                                        totalPorsiNormal + totalPorsiAlergi
                                    }}]
                                </option>
                                <option value="normal">
                                    Hanya Porsi Normal ({{
                                        totalPorsiNormal
                                    }})
                                </option>
                                <option value="alergi">
                                    Hanya Porsi Alergi ({{
                                        totalPorsiAlergi
                                    }})
                                </option>
                                <option value="tambahan">
                                    Hanya Porsi Tambahan Saja ({{
                                        totalPorsiTambahan
                                    }})
                                </option>
                                <option
                                    v-if="porsiTambahanData.organoleptik > 0"
                                    value="tambahan_organoleptik"
                                >
                                    - Uji Organoleptik ({{
                                        porsiTambahanData.organoleptik
                                    }})
                                </option>
                                <option
                                    v-if="porsiTambahanData.sampel > 0"
                                    value="tambahan_sampel"
                                >
                                    - Sampel Makanan ({{
                                        porsiTambahanData.sampel
                                    }})
                                </option>
                                <option
                                    v-if="porsiTambahanData.buffer > 0"
                                    value="tambahan_buffer"
                                >
                                    - Buffer Produksi ({{
                                        porsiTambahanData.buffer
                                    }})
                                </option>
                            </select>

                            <!-- Tombol RESET KE AWAL -->
                            <Button
                                type="button"
                                @click="showResetConfirmModal = true"
                                :disabled="isSaving || isDownloading"
                                aria-label="Reset konfigurasi label ke default"
                                className="h-8 sm:h-9 px-2.5 sm:px-3.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 hover:border-slate-300 font-bold text-xs flex items-center gap-1.5 rounded-xl shadow-xs cursor-pointer"
                                title="Reset Konfigurasi Awal"
                            >
                                <RotateCcw
                                    class="h-4 w-4 text-slate-600 shrink-0"
                                />
                            </Button>

                            <!-- Select Format & Download PDF Button -->
                            <div
                                class="flex items-center gap-1.5 bg-slate-100 p-1 rounded-xl border border-slate-200 flex-wrap"
                            >
                                <select
                                    v-model="downloadFormatOption"
                                    aria-label="Pilih format ukuran PDF label"
                                    class="w-full sm:w-auto max-w-full h-8 sm:h-9 bg-white border border-slate-300 text-slate-800 text-xs font-bold rounded-lg pl-2.5 sm:pl-3 pr-8 sm:pr-8.5 focus-visible:outline-none focus:ring-2 focus:ring-primary cursor-pointer"
                                >
                                    <option value="a4">
                                        Label Multi (Selembar 9 Label)
                                    </option>
                                    <option value="single">
                                        Label Tunggal (Selembar 1 Label)
                                    </option>
                                    <option value="custom">
                                        Kustom (Jumlah Label/Lembar)
                                    </option>
                                </select>

                                <!-- Custom Count Input (Appears when Custom is selected) -->
                                <div
                                    v-if="downloadFormatOption === 'custom'"
                                    class="flex items-center gap-1 bg-white border border-slate-300 rounded-lg px-2 h-8 sm:h-9 shadow-2xs"
                                >
                                    <span
                                        class="text-[11px] font-bold text-slate-600"
                                        >Jml:</span
                                    >
                                    <input
                                        type="number"
                                        aria-label="Jumlah kustom label"
                                        v-model.number="customLabelCount"
                                        min="1"
                                        max="50000"
                                        class="w-14 sm:w-16 h-6 text-center text-xs font-black text-slate-800 border-none p-0 focus-visible:outline-none focus:ring-0"
                                        title="Jumlah label untuk dicetak"
                                    />
                                    <span
                                        class="text-[10.5px] font-semibold text-slate-600"
                                        >pcs</span
                                    >
                                </div>
                                <span
                                    v-if="
                                        (downloadFormatOption === 'a4' ||
                                            downloadFormatOption === 'custom') &&
                                        currentScopeA4Pages > 0
                                    "
                                    class="inline-flex items-center px-2 h-8 sm:h-9 rounded-lg bg-blue-50 border border-blue-200 text-blue-700 text-[11px] font-extrabold whitespace-nowrap"
                                    :title="`Total ${downloadFormatOption === 'custom' ? (customLabelCount || expandedPrintableItemsA4.length) : expandedPrintableItemsA4.length} stiker label disusun 9 label per lembar A4`"
                                >
                                    {{ currentScopeA4Pages }} Lembar A4
                                </span>
                                <Button
                                    type="button"
                                    @click="handleDownloadClick(downloadFormatOption)"
                                    :disabled="
                                        printableItems.length === 0 ||
                                        isDownloading
                                    "
                                    className="h-8 sm:h-9 px-3 sm:px-3.5 bg-primary hover:bg-primary/90 text-white font-bold text-xs flex items-center gap-1.5 rounded-lg shadow-xs cursor-pointer"
                                    title="Download file PDF sesuai format yang dipilih"
                                >
                                    <Loader2
                                        v-if="
                                            isDownloading &&
                                            (downloadType === 'single' ||
                                                downloadType === 'a4' ||
                                                downloadType === 'custom')
                                        "
                                        class="h-3.5 w-3.5 animate-spin shrink-0"
                                    />
                                    <Download
                                        v-else
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    <span class="hidden sm:inline"
                                        >Download PDF</span
                                    >
                                </Button>
                            </div>
                        </div>
                    </div>
                </CardHeader>
            </Card>

            <!-- Main Layout: Left Form Inputs + Right Live Preview -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Left Column: Form Inputs -->
                <div class="lg:col-span-6 space-y-5">
                    <!-- 1. Menu & Format Waktu Batas Makan (Otomatis WO) -->
                    <Card className="bg-white border-slate-200/80 shadow-2xs">
                        <CardHeader className="p-4 pb-2 border-b border-slate-100 flex flex-row items-center justify-between">
                            <CardTitle class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-2">
                                <Layers class="h-4 w-4 text-primary" />
                                <span>Pilih Menu &amp; Format Waktu Batas Makan</span>
                            </CardTitle>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black bg-blue-50 text-primary border border-blue-200">
                                Otomatis (WO)
                            </span>
                        </CardHeader>
                        <CardContent className="p-4 sm:p-5 space-y-4">
                            <!-- Selector Menu Work Order -->
                            <div class="space-y-3">
                                <div class="space-y-1.5">
                                    <label
                                        class="text-xs font-bold text-slate-700"
                                        >Pilih Menu:</label
                                    >
                                    <select
                                        v-model="selectedWoId"
                                        class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:ring-2 focus:ring-primary/20 outline-none"
                                    >
                                        <option
                                            v-for="wo in workOrders"
                                            :key="wo.id"
                                            :value="wo.id"
                                        >
                                            {{ wo.tanggal }} - {{ wo.nama }} ({{
                                                wo.id
                                            }})
                                        </option>
                                    </select>
                                </div>

                                <!-- Pilihan Menu Spesifik (muncul otomatis jika WO > 1 menu) -->
                                <div
                                    v-if="labelMode === 'auto' && woMenusList.length > 1"
                                    class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[11px] font-bold text-slate-700">
                                            Tampilkan &amp; Cetak Menu ({{ woMenusList.length }} Menu):
                                        </span>
                                        <span class="text-[10px] font-semibold text-slate-500">
                                            Pilih untuk memisahkan label per menu
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <button
                                            type="button"
                                            @click="selectedMenuFilter = 'all'"
                                            :class="[
                                                'px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition-all cursor-pointer',
                                                selectedMenuFilter === 'all'
                                                    ? 'bg-primary text-white border-primary shadow-2xs'
                                                    : 'bg-white text-slate-700 border-slate-200 hover:border-primary/40',
                                            ]"
                                        >
                                            Semua Menu
                                        </button>
                                        <button
                                            v-for="(mv, mIdx) in woMenusList"
                                            :key="mv.menu_key || mIdx"
                                            type="button"
                                            @click="selectedMenuFilter = mv.menu_key || `menu_${mIdx + 1}`"
                                            :class="[
                                                'px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition-all cursor-pointer',
                                                selectedMenuFilter === (mv.menu_key || `menu_${mIdx + 1}`)
                                                    ? 'bg-primary text-white border-primary shadow-2xs'
                                                    : 'bg-white text-slate-700 border-slate-200 hover:border-primary/40',
                                            ]"
                                        >
                                            {{ mv.label || `Menu ${mIdx + 1}` }}: {{ mv.nama_menu || '-' }}
                                        </button>
                                    </div>
                                </div>

                                <!-- Pilihan Format Waktu Batas Makan (Gunakan Waktu dan Gunakan Pesan) -->
                                <div class="space-y-1.5 pt-2 border-t border-slate-100">
                                    <div class="flex items-center justify-between">
                                        <label class="text-xs font-bold text-slate-700 flex items-center gap-1.5">
                                            <Clock class="h-3.5 w-3.5 text-amber-600" />
                                            <span>Format Waktu Batas Makan:</span>
                                        </label>
                                        <span
                                            :class="[
                                                'text-[10px] font-extrabold px-2 py-0.5 rounded-full border',
                                                tipeBatasKonsumsiAuto === 'jam'
                                                    ? 'bg-amber-50 text-amber-700 border-amber-200'
                                                    : 'bg-blue-50 text-blue-700 border-blue-200'
                                            ]"
                                        >
                                            {{ tipeBatasKonsumsiAuto === 'jam' ? 'Gunakan Waktu' : 'Gunakan Pesan' }}
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <!-- Opsi Pakai Jam -->
                                        <button
                                            type="button"
                                            @click="tipeBatasKonsumsiAuto = 'jam'"
                                            :class="[
                                                'p-2.5 rounded-xl border text-left transition-all cursor-pointer flex flex-col justify-between relative',
                                                tipeBatasKonsumsiAuto === 'jam'
                                                    ? 'bg-amber-50/80 border-amber-400 text-amber-950 shadow-2xs ring-2 ring-amber-400/20'
                                                    : 'bg-white hover:bg-slate-50 border-slate-200 text-slate-600'
                                            ]"
                                        >
                                            <div class="flex items-center gap-2">
                                                <input
                                                    type="radio"
                                                    :checked="tipeBatasKonsumsiAuto === 'jam'"
                                                    class="text-amber-600 focus:ring-amber-500 h-3.5 w-3.5 cursor-pointer"
                                                />
                                                <span class="font-extrabold text-xs">Gunakan Waktu</span>
                                                <span class="ml-auto text-[10px] font-bold px-1.5 py-0.2 bg-amber-200/80 text-amber-900 rounded">Daftar PM</span>
                                            </div>
                                            <p class="text-[10.5px] text-amber-800/85 mt-1.5 leading-snug">
                                                Mengacu pada jam waktu batas makan di masing-masing daftar PM (misal: SEBELUM JAM 10:00 WITA / 14:00 WITA).
                                            </p>
                                        </button>

                                        <!-- Opsi Gunakan Pesan -->
                                        <button
                                            type="button"
                                            @click="tipeBatasKonsumsiAuto = 'teks'"
                                            :class="[
                                                'p-2.5 rounded-xl border text-left transition-all cursor-pointer flex flex-col justify-between relative',
                                                tipeBatasKonsumsiAuto === 'teks'
                                                    ? 'bg-blue-50/80 border-blue-400 text-blue-950 shadow-2xs ring-2 ring-blue-400/20'
                                                    : 'bg-white hover:bg-slate-50 border-slate-200 text-slate-600'
                                            ]"
                                        >
                                            <div class="flex items-center gap-2">
                                                <input
                                                    type="radio"
                                                    :checked="tipeBatasKonsumsiAuto === 'teks'"
                                                    class="text-blue-600 focus:ring-blue-500 h-3.5 w-3.5 cursor-pointer"
                                                />
                                                <span class="font-extrabold text-xs">Gunakan Pesan</span>
                                                <span class="ml-auto text-[10px] font-bold px-1.5 py-0.2 bg-blue-100 text-blue-800 rounded">Standar</span>
                                            </div>
                                            <p class="text-[10.5px] text-blue-800/85 mt-1.5 leading-snug">
                                                Format teks pesan batas konsumsi baku (misal: 2 JAM SETELAH DITERIMA!).
                                            </p>
                                        </button>
                                    </div>

                                    <!-- Input Teks Jika Memilih Gunakan Pesan -->
                                    <div
                                        v-if="tipeBatasKonsumsiAuto === 'teks'"
                                        class="mt-2 p-2.5 bg-blue-50/60 border border-blue-200 rounded-xl space-y-1.5"
                                    >
                                        <label class="text-[11px] font-bold text-blue-900 block">
                                            Teks Pesan Batas Makan:
                                        </label>
                                        <input
                                            v-model="waktuMaksimal"
                                            type="text"
                                            placeholder="Contoh: 2 JAM SETELAH DITERIMA!"
                                            class="w-full px-3 py-1.5 bg-white border border-blue-200 rounded-lg text-xs font-bold text-blue-950 focus:ring-2 focus:ring-blue-400 outline-none"
                                        />
                                    </div>
                                </div>

                                <!-- Ringkasan Mode Otomatis -->
                                <div
                                    class="p-3 bg-blue-50/70 border border-blue-100 rounded-xl flex items-start gap-2.5 text-xs text-blue-900"
                                >
                                    <Layers
                                        class="h-4 w-4 text-blue-600 shrink-0 mt-0.5"
                                    />
                                    <div class="space-y-0.5">
                                        <p class="font-bold">
                                            Mode Otomatis Work Order Aktif
                                        </p>
                                        <p
                                            class="text-[11px] text-blue-700 leading-relaxed"
                                        >
                                            Data menu normal, menu porsi alergi,
                                            kandungan gizi, dan sasaran kelompok
                                            terhubung langsung dari Work Order.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Pengaturan Dimensi & Area Tempel Isolasi (Berlaku untuk Mode Otomatis & Manual) -->
                    <Card className="bg-white border-slate-200/80 shadow-2xs">
                        <CardHeader
                            @click="showAreaPerekatSection = !showAreaPerekatSection"
                            :className="[
                                'p-4 flex flex-row items-center justify-between gap-2 cursor-pointer select-none hover:bg-slate-50/70 transition-colors',
                                showAreaPerekatSection ? 'pb-2 border-b border-slate-100' : 'pb-4',
                            ]"
                        >
                            <CardTitle
                                class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-2 flex-wrap"
                            >
                                <Layers class="h-4 w-4 text-primary" />
                                <span>Area Perekat Label</span>
                                <span
                                    class="text-[10px] font-semibold text-primary bg-primary/10 border border-primary/20 px-2 py-0.5 rounded-full"
                                >
                                    {{ tinggiIsolasiCm }} cm
                                </span>
                            </CardTitle>
                            <button
                                type="button"
                                @click.stop="showAreaPerekatSection = !showAreaPerekatSection"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/70 border border-slate-200 transition-all cursor-pointer flex items-center gap-1 shrink-0"
                            >
                                <span>{{ showAreaPerekatSection ? 'Sembunyikan' : 'Tampilkan' }}</span>
                                <ChevronUp v-if="showAreaPerekatSection" class="h-3.5 w-3.5" />
                                <ChevronDown v-else class="h-3.5 w-3.5" />
                            </button>
                        </CardHeader>
                        <CardContent v-show="showAreaPerekatSection" className="p-4 space-y-2.5 text-xs">
                            <div>
                                <label class="font-bold text-slate-700 block">
                                    Area Perekat Stiker Kemasan:
                                </label>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Pilih ukuran area kosong perekat pada bagian
                                    atas label.
                                </p>
                            </div>

                            <!-- Preset Cepat -->
                            <div
                                class="flex items-center gap-1.5 flex-wrap pt-1"
                            >
                                <span
                                    class="text-[11px] font-bold text-slate-600 mr-1"
                                    >Preset:</span
                                >
                                <button
                                    type="button"
                                    v-for="preset in [1.0, 1.5, 2.0, 2.5]"
                                    :key="preset"
                                    @click="tinggiIsolasiCm = preset"
                                    :class="[
                                        'px-2.5 py-1 rounded-md text-[11px] font-bold transition-colors cursor-pointer border',
                                        Number(tinggiIsolasiCm) === preset
                                            ? 'bg-primary text-white border-primary shadow-2xs font-extrabold'
                                            : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200',
                                    ]"
                                >
                                    {{
                                        preset === 1.5
                                            ? "1.5 cm (Default)"
                                            : preset + " cm"
                                    }}
                                </button>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Pengaturan Kontak Pengaduan (Template 01 & 02: Tampil di Mode Otomatis WO maupun Input Manual) -->
                    <Card
                        v-if="
                            selectedTemplateId === 'template-01' ||
                            selectedTemplateId === 'template-02'
                        "
                        className="bg-white border-slate-200/80 shadow-2xs animate-in fade-in"
                    >
                        <CardHeader
                            @click="showKontakPengaduanSection = !showKontakPengaduanSection"
                            :className="[
                                'p-4 flex flex-row items-center justify-between gap-2 cursor-pointer select-none hover:bg-slate-50/70 transition-colors',
                                showKontakPengaduanSection ? 'pb-2 border-b border-slate-100' : 'pb-4',
                            ]"
                        >
                            <CardTitle
                                class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-2 flex-wrap"
                            >
                                <PhoneCall class="h-4 w-4 text-emerald-600" />
                                <span>Kontak Pengaduan</span>
                                <span
                                    class="text-[10px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md"
                                >
                                    Template 01 &amp; 02
                                </span>
                            </CardTitle>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    v-if="showKontakPengaduanSection"
                                    type="button"
                                    @click.stop="syncKontakOtomatis()"
                                    class="px-2.5 py-1 rounded-md text-[11px] font-bold text-slate-600 hover:text-emerald-700 bg-slate-100 hover:bg-emerald-50 border border-slate-200 transition-all cursor-pointer flex items-center gap-1.5 shadow-2xs"
                                    title="Kembalikan isi kontak pengaduan ke format standar SPPG"
                                >
                                    <RotateCcw class="h-3 w-3" />
                                    <span>Reset Default SPPG</span>
                                </button>
                                <button
                                    type="button"
                                    @click.stop="showKontakPengaduanSection = !showKontakPengaduanSection"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/70 border border-slate-200 transition-all cursor-pointer flex items-center gap-1"
                                >
                                    <span>{{ showKontakPengaduanSection ? 'Sembunyikan' : 'Tampilkan' }}</span>
                                    <ChevronUp v-if="showKontakPengaduanSection" class="h-3.5 w-3.5" />
                                    <ChevronDown v-else class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </CardHeader>
                        <CardContent v-show="showKontakPengaduanSection" className="p-4 space-y-3 text-xs">
                            <div
                                class="grid grid-cols-1 sm:grid-cols-2 gap-3"
                            >
                                <div>
                                    <label class="font-bold text-slate-600"
                                        >Baris 1 (Email):</label
                                    >
                                    <input
                                        v-model="kontakPengaduanBaris1"
                                        @input="isKontakEdited = true"
                                        type="text"
                                        placeholder="Email: halo@bgn.go.id"
                                        class="w-full mt-1 px-3 py-1.5 border border-slate-200 rounded-lg font-bold text-slate-800 focus:ring-2 focus:ring-primary/20 outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="font-bold text-slate-600"
                                        >Baris 2 (Instagram):</label
                                    >
                                    <input
                                        v-model="kontakPengaduanBaris2"
                                        @input="isKontakEdited = true"
                                        type="text"
                                        placeholder="Instagram: @sppg.unit"
                                        class="w-full mt-1 px-3 py-1.5 border border-slate-200 rounded-lg font-bold text-slate-800 focus:ring-2 focus:ring-primary/20 outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="font-bold text-slate-600"
                                        >Baris 3 (TikTok):</label
                                    >
                                    <input
                                        v-model="kontakPengaduanBaris3"
                                        @input="isKontakEdited = true"
                                        type="text"
                                        placeholder="Tiktok: @sppg.unit"
                                        class="w-full mt-1 px-3 py-1.5 border border-slate-200 rounded-lg font-bold text-slate-800 focus:ring-2 focus:ring-primary/20 outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="font-bold text-slate-600"
                                        >Baris 4 (Facebook / Lainnya):</label
                                    >
                                    <input
                                        v-model="kontakPengaduanBaris4"
                                        @input="isKontakEdited = true"
                                        type="text"
                                        placeholder="Facebook: Nama Unit SPPG"
                                        class="w-full mt-1 px-3 py-1.5 border border-slate-200 rounded-lg font-bold text-slate-800 focus:ring-2 focus:ring-primary/20 outline-none"
                                    />
                                </div>
                            </div>
                            <div class="flex items-center justify-between text-[11px] text-slate-600">
                                <span>
                                    * Kontak pengaduan ini aktif baik di Sumber Data Otomatis WO maupun Input Manual. Anda bebas mengubah teks secara langsung atau klik tombol reset untuk kembali ke data SPPG.
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Pengaturan Kustomisasi Warna Bagian Label (Khusus Template 01) -->
                    <Card
                        v-if="selectedTemplateId === 'template-01'"
                        className="bg-white border-slate-200/80 shadow-2xs animate-in fade-in"
                    >
                        <CardHeader
                            @click="showKustomisasiWarnaSection = !showKustomisasiWarnaSection"
                            :className="[
                                'p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 cursor-pointer select-none hover:bg-slate-50/70 transition-colors',
                                showKustomisasiWarnaSection ? 'pb-2 border-b border-slate-100' : 'pb-4',
                            ]"
                        >
                            <div>
                                <CardTitle
                                    class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-2"
                                >
                                    <Palette class="h-4 w-4 text-blue-600 shrink-0" />
                                    <span>Kustomisasi Warna Bagian (Template 02)</span>
                                </CardTitle>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Secara bawaan tanpa warna (latar putih polos). Klik tombol <strong>Berikan Warna</strong> untuk menerapkan warna standar grafis BGN.
                                </p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
                                <!-- Tombol BERIKAN WARNA -->
                                <button
                                    v-if="showKustomisasiWarnaSection"
                                    type="button"
                                    @click.stop="applyPresetWarnaTemplate01"
                                    :class="[
                                        'px-3 py-1.5 rounded-xl text-xs font-black transition-all cursor-pointer flex items-center gap-1.5 shadow-xs',
                                        isTemplate01Colored
                                            ? 'bg-blue-600 text-white hover:bg-blue-700 ring-2 ring-blue-400/30'
                                            : 'bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200'
                                    ]"
                                    title="Terapkan palet warna standar grafis BGN Template 01"
                                >
                                    <Palette class="h-3.5 w-3.5" />
                                    <span>Berikan Warna</span>
                                </button>

                                <!-- Tombol TANPA WARNA (DEFAULT) -->
                                <button
                                    v-if="showKustomisasiWarnaSection"
                                    type="button"
                                    @click.stop="clearAllTemplate01Colors"
                                    :class="[
                                        'px-3 py-1.5 rounded-xl text-xs font-black transition-all cursor-pointer flex items-center gap-1.5 shadow-2xs',
                                        !isTemplate01Colored
                                            ? 'bg-slate-800 text-white hover:bg-slate-900 ring-2 ring-slate-400/30'
                                            : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-200'
                                    ]"
                                    title="Jadikan tanpa warna / latar putih polos (default bawaan)"
                                >
                                    <Ban class="h-3.5 w-3.5" />
                                    <span>Tanpa Warna (Default)</span>
                                </button>

                                <button
                                    type="button"
                                    @click.stop="showKustomisasiWarnaSection = !showKustomisasiWarnaSection"
                                    class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/70 border border-slate-200 transition-all cursor-pointer flex items-center gap-1"
                                >
                                    <span>{{ showKustomisasiWarnaSection ? 'Sembunyikan' : 'Tampilkan' }}</span>
                                    <ChevronUp v-if="showKustomisasiWarnaSection" class="h-3.5 w-3.5" />
                                    <ChevronDown v-else class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </CardHeader>
                        <CardContent v-show="showKustomisasiWarnaSection" className="p-4 space-y-2 text-xs">
                            <div class="grid grid-cols-1 gap-2">
                                <div
                                    v-for="sec in template01Sections"
                                    :key="sec.key"
                                    class="flex items-center justify-between gap-3 p-2 rounded-xl border border-slate-200/80 bg-slate-50/50 hover:bg-white hover:border-blue-200 transition-all"
                                >
                                    <!-- Info Bagian -->
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <!-- Swatch Preview Box -->
                                        <div
                                            class="w-7 h-7 rounded-lg border border-slate-300 shadow-2xs shrink-0 flex items-center justify-center relative overflow-hidden transition-colors"
                                            :style="{ backgroundColor: template01Colors[sec.key] || '#ffffff' }"
                                        >
                                            <Ban
                                                v-if="template01Colors[sec.key] === '#ffffff' || template01Colors[sec.key] === 'transparent'"
                                                class="h-3.5 w-3.5 text-rose-400 opacity-60"
                                            />
                                        </div>
                                        <div class="min-w-0">
                                            <p class="font-bold text-slate-800 text-xs leading-none truncate">{{ sec.label }}</p>
                                            <p class="text-[10px] text-slate-400 mt-0.5 truncate">{{ sec.desc }}</p>
                                        </div>
                                    </div>

                                    <!-- Kontrol Warna -->
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <!-- Color Picker Input -->
                                        <div class="relative flex items-center" :title="`Pilih warna custom untuk ${sec.label}`">
                                            <input
                                                type="color"
                                                v-model="template01Colors[sec.key]"
                                                class="w-7 h-7 rounded-lg border border-slate-300 cursor-pointer p-0.5 bg-white shadow-2xs hover:scale-105 transition-transform"
                                            />
                                        </div>

                                        <!-- Tombol Beri Warna Preset per Bagian / Hapus Warna -->
                                        <button
                                            v-if="template01Colors[sec.key] === '#ffffff' || template01Colors[sec.key] === 'transparent'"
                                            type="button"
                                            @click="applySectionPresetColorTpl01(sec.key)"
                                            class="px-2 py-1 rounded-lg text-[10.5px] font-bold border border-blue-200 bg-blue-50/70 hover:bg-blue-100 text-blue-700 transition-all cursor-pointer flex items-center gap-1 shadow-2xs"
                                            :title="`Beri warna standar untuk ${sec.label}`"
                                        >
                                            <Palette class="h-3 w-3 shrink-0 text-blue-600" />
                                            <span>Beri Warna</span>
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            @click="clearSectionColorTpl01(sec.key)"
                                            class="px-2 py-1 rounded-lg text-[10.5px] font-bold border border-rose-200 bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-600 transition-all cursor-pointer flex items-center gap-1 shadow-2xs"
                                            :title="`Hapus warna latar ${sec.label} (jadikan putih polos)`"
                                        >
                                            <Ban class="h-3 w-3 shrink-0 text-rose-500" />
                                            <span>Hapus Warna</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Pengaturan Kustomisasi Warna Bagian Label (Khusus Template 02) -->
                    <Card
                        v-if="selectedTemplateId === 'template-02'"
                        className="bg-white border-slate-200/80 shadow-2xs animate-in fade-in"
                    >
                        <CardHeader
                            @click="showKustomisasiWarnaSection = !showKustomisasiWarnaSection"
                            :className="[
                                'p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 cursor-pointer select-none hover:bg-slate-50/70 transition-colors',
                                showKustomisasiWarnaSection ? 'pb-2 border-b border-slate-100' : 'pb-4',
                            ]"
                        >
                            <div>
                                <CardTitle
                                    class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-2"
                                >
                                    <Palette class="h-4 w-4 text-indigo-600 shrink-0" />
                                    <span>Kustomisasi Warna Bagian (Template 01)</span>
                                </CardTitle>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Secara bawaan tanpa warna (latar putih polos). Klik tombol <strong>Berikan Warna</strong> untuk menerapkan warna standar BGN.
                                </p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
                                <!-- Tombol BERIKAN WARNA -->
                                <button
                                    v-if="showKustomisasiWarnaSection"
                                    type="button"
                                    @click.stop="applyPresetWarnaTemplate02"
                                    :class="[
                                        'px-3 py-1.5 rounded-xl text-xs font-black transition-all cursor-pointer flex items-center gap-1.5 shadow-xs',
                                        isTemplate02Colored
                                            ? 'bg-indigo-600 text-white hover:bg-indigo-700 ring-2 ring-indigo-400/30'
                                            : 'bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200'
                                    ]"
                                    title="Terapkan palet warna standar BGN (warna yang saat ini sudah digunakan)"
                                >
                                    <Palette class="h-3.5 w-3.5" />
                                    <span>Berikan Warna</span>
                                </button>

                                <!-- Tombol TANPA WARNA (DEFAULT) -->
                                <button
                                    v-if="showKustomisasiWarnaSection"
                                    type="button"
                                    @click.stop="clearAllTemplate02Colors"
                                    :class="[
                                        'px-3 py-1.5 rounded-xl text-xs font-black transition-all cursor-pointer flex items-center gap-1.5 shadow-2xs',
                                        !isTemplate02Colored
                                            ? 'bg-slate-800 text-white hover:bg-slate-900 ring-2 ring-slate-400/30'
                                            : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-200'
                                    ]"
                                    title="Jadikan tanpa warna / latar putih polos (default bawaan)"
                                >
                                    <Ban class="h-3.5 w-3.5" />
                                    <span>Tanpa Warna (Default)</span>
                                </button>

                                <button
                                    type="button"
                                    @click.stop="showKustomisasiWarnaSection = !showKustomisasiWarnaSection"
                                    class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/70 border border-slate-200 transition-all cursor-pointer flex items-center gap-1"
                                >
                                    <span>{{ showKustomisasiWarnaSection ? 'Sembunyikan' : 'Tampilkan' }}</span>
                                    <ChevronUp v-if="showKustomisasiWarnaSection" class="h-3.5 w-3.5" />
                                    <ChevronDown v-else class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </CardHeader>
                        <CardContent v-show="showKustomisasiWarnaSection" className="p-4 space-y-2 text-xs">
                            <div class="grid grid-cols-1 gap-2">
                                <div
                                    v-for="sec in template02Sections"
                                    :key="sec.key"
                                    class="flex items-center justify-between gap-3 p-2 rounded-xl border border-slate-200/80 bg-slate-50/50 hover:bg-white hover:border-indigo-200 transition-all"
                                >
                                    <!-- Info Bagian -->
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <!-- Swatch Preview Box -->
                                        <div
                                            class="w-7 h-7 rounded-lg border border-slate-300 shadow-2xs shrink-0 flex items-center justify-center relative overflow-hidden transition-colors"
                                            :style="{ backgroundColor: template02Colors[sec.key] || '#ffffff' }"
                                        >
                                            <Ban
                                                v-if="template02Colors[sec.key] === '#ffffff' || template02Colors[sec.key] === 'transparent'"
                                                class="h-3.5 w-3.5 text-rose-400 opacity-60"
                                            />
                                        </div>
                                        <div class="min-w-0">
                                            <p class="font-bold text-slate-800 text-xs leading-none truncate">{{ sec.label }}</p>
                                            <p class="text-[10px] text-slate-400 mt-0.5 truncate">{{ sec.desc }}</p>
                                        </div>
                                    </div>

                                    <!-- Kontrol Warna -->
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <!-- Color Picker Input -->
                                        <div class="relative flex items-center" :title="`Pilih warna custom untuk ${sec.label}`">
                                            <input
                                                type="color"
                                                v-model="template02Colors[sec.key]"
                                                class="w-7 h-7 rounded-lg border border-slate-300 cursor-pointer p-0.5 bg-white shadow-2xs hover:scale-105 transition-transform"
                                            />
                                        </div>

                                        <!-- Tombol Beri Warna Preset per Bagian / Hapus Warna -->
                                        <button
                                            v-if="template02Colors[sec.key] === '#ffffff' || template02Colors[sec.key] === 'transparent'"
                                            type="button"
                                            @click="applySectionPresetColor(sec.key)"
                                            class="px-2 py-1 rounded-lg text-[10.5px] font-bold border border-indigo-200 bg-indigo-50/70 hover:bg-indigo-100 text-indigo-700 transition-all cursor-pointer flex items-center gap-1 shadow-2xs"
                                            :title="`Beri warna standar untuk ${sec.label}`"
                                        >
                                            <Palette class="h-3 w-3 shrink-0 text-indigo-600" />
                                            <span>Beri Warna</span>
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            @click="clearSectionColor(sec.key)"
                                            class="px-2 py-1 rounded-lg text-[10.5px] font-bold border border-rose-200 bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-600 transition-all cursor-pointer flex items-center gap-1 shadow-2xs"
                                            :title="`Hapus warna latar ${sec.label} (jadikan putih polos)`"
                                        >
                                            <Ban class="h-3 w-3 shrink-0 text-rose-500" />
                                            <span>Hapus Warna</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- SASARAN JENIS ALERGEN (MODE OTOMATIS: HANYA YANG TERDAMPAK PADA WORK ORDER) -->
                    <Card
                        v-if="
                            labelMode === 'auto' &&
                            detectedAlergiList.length > 0
                        "
                        className="bg-amber-50/40 border-amber-200/80 shadow-2xs"
                    >
                        <CardHeader
                            @click="showSasaranAlergenSection = !showSasaranAlergenSection"
                            :className="[
                                'p-4 cursor-pointer select-none hover:bg-amber-50/70 transition-colors',
                                showSasaranAlergenSection ? 'pb-2 border-b border-amber-200/60' : 'pb-4',
                            ]"
                        >
                            <CardTitle
                                class="text-xs sm:text-sm font-bold text-amber-950 flex items-center justify-between gap-2 flex-wrap"
                            >
                                <div class="flex items-center gap-2">
                                    <ShieldAlert
                                        class="h-4 w-4 text-amber-600"
                                    />
                                    <span>Sasaran Alergen</span>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <span
                                        class="text-[11px] font-bold bg-amber-200 text-amber-900 px-2.5 py-0.5 rounded-full border border-amber-300"
                                    >
                                        {{
                                            formatPorsiBreakdownText(
                                                selectedJenisAlergi,
                                            )
                                        }}
                                    </span>
                                    <button
                                        type="button"
                                        @click.stop="showSasaranAlergenSection = !showSasaranAlergenSection"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-amber-900 hover:bg-amber-100 bg-white/80 border border-amber-200 transition-all cursor-pointer flex items-center gap-1"
                                    >
                                        <span>{{ showSasaranAlergenSection ? 'Sembunyikan' : 'Tampilkan' }}</span>
                                        <ChevronUp v-if="showSasaranAlergenSection" class="h-3.5 w-3.5" />
                                        <ChevronDown v-else class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </CardTitle>
                        </CardHeader>
                        <CardContent v-show="showSasaranAlergenSection" className="p-4 space-y-3.5 text-xs">
                            <div>
                                <label
                                    class="font-bold text-amber-900 block mb-1.5"
                                >
                                    Target Jenis Alergi Terdampak Work Order:
                                </label>
                                <div
                                    class="flex items-center gap-1.5 flex-wrap"
                                >
                                    <button
                                        type="button"
                                        @click="
                                            selectedJenisAlergi = 'Semua Alergi'
                                        "
                                        :class="[
                                            'px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer border flex items-center gap-1.5',
                                            selectedJenisAlergi ===
                                            'Semua Alergi'
                                                ? 'bg-amber-600 text-white border-amber-600 shadow-2xs font-black'
                                                : 'bg-white text-slate-700 border-slate-200 hover:bg-amber-50 hover:border-amber-300',
                                        ]"
                                    >
                                        <span
                                            >Semua Jenis Alergi (Dinamis)</span
                                        >
                                        <span
                                            :class="[
                                                'px-1.5 py-0.2 rounded-md text-[10px] font-extrabold',
                                                selectedJenisAlergi ===
                                                'Semua Alergi'
                                                    ? 'bg-amber-700 text-white'
                                                    : 'bg-amber-100 text-amber-900',
                                            ]"
                                        >
                                            {{
                                                formatPorsiBreakdownText(
                                                    "Semua Alergi",
                                                )
                                            }}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        v-for="alergi in detectedAlergiList"
                                        :key="alergi"
                                        @click="selectedJenisAlergi = alergi"
                                        :class="[
                                            'px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer border flex items-center gap-1.5',
                                            selectedJenisAlergi === alergi
                                                ? 'bg-amber-700 text-white border-amber-700 shadow-2xs font-black'
                                                : 'bg-white text-slate-700 border-slate-200 hover:bg-amber-50 hover:border-amber-300',
                                        ]"
                                    >
                                        <span>Alergi: {{ alergi }}</span>
                                        <span
                                            :class="[
                                                'px-1.5 py-0.2 rounded-md text-[10px] font-extrabold',
                                                selectedJenisAlergi === alergi
                                                    ? 'bg-amber-800 text-white'
                                                    : 'bg-amber-100 text-amber-900',
                                            ]"
                                        >
                                            {{
                                                formatPorsiBreakdownText(alergi)
                                            }}
                                        </span>
                                    </button>
                                </div>
                                <p class="text-[11px] text-amber-800 mt-1.5">
                                    * Menampilkan jenis alergi yang memiliki
                                    menu pengganti/terdampak pada Work Order
                                    ini.
                                </p>
                            </div>



                            <!-- Panel Rincian & Penyesuaian Sub Menu & Gizi Khusus Alergi Terpilih (Mode Otomatis) -->
                            <div
                                v-if="
                                    currentAutoEditingAllergy &&
                                    autoAllergyConfigs[
                                        currentAutoEditingAllergy
                                    ]
                                "
                                class="pt-3 border-t border-amber-200/80 space-y-3 bg-amber-50/50 p-3 rounded-xl border border-amber-200"
                            >
                                <div class="flex items-center justify-between">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <Layers
                                            class="h-4 w-4 text-amber-700"
                                        />
                                        <span
                                            class="text-xs font-black text-amber-950"
                                        >
                                            Rincian Sub Menu &amp; Nilai Gizi:
                                            {{ currentAutoEditingAllergy }}
                                        </span>
                                    </div>
                                    <span
                                        class="text-[10px] bg-amber-200 text-amber-900 font-extrabold px-2 py-0.5 rounded-md border border-amber-300"
                                    >
                                        {{
                                            formatPorsiBreakdownText(
                                                currentAutoEditingAllergy,
                                            )
                                        }}
                                    </span>
                                </div>

                                <!-- Switcher Tab saat memilih Semua Alergi -->
                                <div
                                    v-if="
                                        selectedJenisAlergi ===
                                            'Semua Alergi' &&
                                        detectedAlergiList.length > 1
                                    "
                                    class="flex items-center gap-1.5 pb-2 border-b border-amber-200/70 flex-wrap"
                                >
                                    <span
                                        class="text-[10px] font-bold text-amber-900"
                                        >Edit Alergi:</span
                                    >
                                    <button
                                        type="button"
                                        v-for="a in detectedAlergiList"
                                        :key="a"
                                        @click="activeEditingAllergyAuto = a"
                                        :class="[
                                            'px-2 py-0.5 rounded-md text-[11px] font-bold transition-all cursor-pointer border',
                                            currentAutoEditingAllergy === a
                                                ? 'bg-amber-700 text-white border-amber-700 shadow-2xs font-black'
                                                : 'bg-white text-slate-700 border-amber-200 hover:bg-amber-100/60',
                                        ]"
                                    >
                                        {{ a }} ({{
                                            formatPorsiBreakdownText(a)
                                        }})
                                    </button>
                                </div>

                                <!-- 1. Sub Menu Pengganti -->
                                <div class="space-y-1.5">
                                    <label
                                        class="font-bold text-slate-700 block text-[11px]"
                                    >
                                        Komponen Sub Menu (Pengganti Alergi
                                        {{ currentAutoEditingAllergy }}):
                                    </label>
                                    <div
                                        v-for="(
                                            sub, sIdx
                                        ) in autoAllergyConfigs[
                                            currentAutoEditingAllergy
                                        ].menuItems"
                                        :key="sIdx"
                                        class="flex items-center gap-1.5"
                                    >
                                        <span
                                            class="font-mono font-bold text-amber-700 text-[11px] w-4"
                                            >{{ sIdx + 1 }}.</span
                                        >
                                        <input
                                            v-model="
                                                autoAllergyConfigs[
                                                    currentAutoEditingAllergy
                                                ].menuItems[sIdx]
                                            "
                                            type="text"
                                            class="flex-1 px-2.5 py-1 text-xs border border-amber-200 rounded-lg font-bold text-slate-800 focus:ring-1 focus:ring-amber-500 outline-none bg-white"
                                        />
                                    </div>
                                </div>

                                <!-- 2. Nilai Kandungan Gizi Khusus Alergi Ini -->
                                <div
                                    class="space-y-2 pt-2 border-t border-amber-200/60"
                                >
                                    <label
                                        class="font-bold text-slate-700 block text-[11px]"
                                    >
                                        Nilai Kandungan Gizi (AKG) Alergi
                                        {{ currentAutoEditingAllergy }}:
                                    </label>
                                    <!-- Porsi Besar -->
                                    <div
                                        class="bg-white p-2 rounded-lg border border-amber-200/80"
                                    >
                                        <p
                                            class="font-bold text-amber-900 text-[10px] mb-1"
                                        >
                                            Porsi Besar (PB):
                                        </p>
                                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-1">
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Energi</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.energi_pb
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Protein</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.prot_pb
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Lemak</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.lmk_pb
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Karbo</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.karbo_pb
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Serat</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.serat_pb
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Porsi Kecil -->
                                    <div
                                        class="bg-white p-2 rounded-lg border border-amber-200/80"
                                    >
                                        <p
                                            class="font-bold text-amber-900 text-[10px] mb-1"
                                        >
                                            Porsi Kecil (PK):
                                        </p>
                                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-1">
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Energi</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.energi_pk
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Protein</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.prot_pk
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Lemak</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.lmk_pk
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Karbo</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.karbo_pk
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[9px] text-slate-500 block text-center"
                                                    >Serat</label
                                                >
                                                <input
                                                    v-model.number="
                                                        autoAllergyConfigs[
                                                            currentAutoEditingAllergy
                                                        ].giziData.serat_pk
                                                    "
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    class="w-full mt-0.5 px-1 py-0.5 border border-slate-200 rounded text-center text-xs font-bold focus:ring-1 focus:ring-amber-500 outline-none"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- SASARAN KELOMPOK PENERIMA MANFAAT -->
                    <Card className="bg-white border-slate-200/80 shadow-2xs">
                        <CardHeader
                            @click="showSasaranKelompokSection = !showSasaranKelompokSection"
                            :className="[
                                'p-4 flex flex-row items-center justify-between gap-2 cursor-pointer select-none hover:bg-slate-50/70 transition-colors',
                                showSasaranKelompokSection ? 'pb-2 border-b border-slate-100' : 'pb-4',
                            ]"
                        >
                            <CardTitle
                                class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-2"
                            >
                                <PackageCheck class="h-4 w-4 text-primary" />
                                <span
                                    >Sasaran Kelompok PM ({{
                                        printableKelompokList.length
                                    }}
                                    Terpilih)</span
                                >
                            </CardTitle>
                            <div class="flex items-center gap-2 shrink-0">
                                <label
                                    v-if="showSasaranKelompokSection"
                                    @click.stop
                                    class="flex items-center gap-1.5 text-xs font-bold text-primary cursor-pointer"
                                >
                                    <input
                                        type="checkbox"
                                        v-model="isAllSelected"
                                        class="rounded text-primary focus:ring-primary"
                                    />
                                    <span>Pilih Semua</span>
                                </label>
                                <button
                                    type="button"
                                    @click.stop="showSasaranKelompokSection = !showSasaranKelompokSection"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/70 border border-slate-200 transition-all cursor-pointer flex items-center gap-1"
                                >
                                    <span>{{ showSasaranKelompokSection ? 'Sembunyikan' : 'Tampilkan' }}</span>
                                    <ChevronUp v-if="showSasaranKelompokSection" class="h-3.5 w-3.5" />
                                    <ChevronDown v-else class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </CardHeader>
                        <CardContent
                            v-show="showSasaranKelompokSection"
                            className="p-4 max-h-56 overflow-y-auto space-y-1.5 text-xs"
                        >
                            <div
                                v-for="k in activeKelompokList"
                                :key="k.id"
                                @click="toggleKelompok(k)"
                                :class="[
                                    'p-2.5 rounded-xl border flex items-center justify-between transition-colors cursor-pointer',
                                    selectedKelompokIds.includes(k.id)
                                        ? 'bg-primary/5 border-primary/30 text-slate-900 font-bold'
                                        : 'bg-slate-50 border-slate-200 text-slate-500',
                                ]"
                            >
                                <div class="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        :checked="
                                            selectedKelompokIds.includes(k.id)
                                        "
                                        class="rounded text-primary focus:ring-primary"
                                    />
                                    <div class="space-y-1">
                                        <div
                                            class="flex items-center gap-1.5 flex-wrap"
                                        >
                                            <span class="font-bold">{{
                                                k.nama_kelompok
                                            }}</span>
                                            <!-- Breakdown porsi per jenis alergi (Mode Otomatis & Manual) -->
                                            <template
                                                v-if="
                                                    getKelompokAlergiBreakdown(
                                                        k,
                                                    ).length > 0
                                                "
                                            >
                                                <span
                                                    v-for="item in getKelompokAlergiBreakdown(
                                                        k,
                                                    )"
                                                    :key="item.jenis"
                                                    :class="[
                                                        'px-1.5 py-0.5 border rounded text-[10px] font-extrabold flex items-center gap-1 transition-all',
                                                        selectedJenisAlergi ===
                                                        item.jenis
                                                            ? 'bg-amber-600 text-white border-amber-700 shadow-2xs'
                                                            : 'bg-amber-100 text-amber-900 border-amber-200',
                                                    ]"
                                                    :title="`Alergi ${item.jenis}: ${item.count} Porsi`"
                                                >
                                                    ⚠️ {{ item.jenis }}:
                                                    {{ item.count }} Porsi
                                                </span>
                                            </template>
                                            <span
                                                v-else-if="
                                                    labelMode === 'manual' &&
                                                    hasKelompokImpactedAlergi(k)
                                                "
                                                class="px-1.5 py-0.5 bg-amber-100 text-amber-900 border border-amber-200 rounded text-[10px] font-extrabold"
                                            >
                                                ⚠️
                                                {{ getKelompokAlergiCount(k) }}
                                                Alergi
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right shrink-0 ml-2">
                                    <span class="font-mono text-[11px] block">
                                        {{ k.total_porsi_kecil || 0 }} PK /
                                        {{ k.total_porsi_besar || 0 }} PB
                                    </span>
                                    <span
                                        v-if="
                                            getKelompokAlergiBreakdown(k)
                                                .length > 0
                                        "
                                        class="text-[10px] text-amber-800 font-bold block"
                                    >
                                        {{ getKelompokAlergiCount(k) }} Alergi
                                    </span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- CARD TAMBAHAN LABEL CADANGAN (ANTISIPASI KERUSAKAN / KEKURANGAN) -->
                    <Card className="bg-white border-slate-200/80 shadow-2xs">
                        <CardHeader
                            @click="showCadanganLabelSection = !showCadanganLabelSection"
                            :className="[
                                'p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-2 cursor-pointer select-none hover:bg-slate-50/70 transition-colors',
                                showCadanganLabelSection ? 'pb-2 border-b border-slate-100' : 'pb-4',
                            ]"
                        >
                            <CardTitle
                                class="text-xs sm:text-sm font-bold text-slate-900 flex items-center gap-2"
                            >
                                <PlusCircle class="h-4 w-4 text-emerald-600 shrink-0" />
                                <span
                                    >Cadangan Label (Antisipasi Kerusakan)</span
                                >
                            </CardTitle>
                            <div class="flex items-center gap-1.5 flex-wrap justify-start sm:justify-end">
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[11px] font-black',
                                        totalExtraAllBuffers > 0
                                            ? 'bg-emerald-100 text-emerald-800 border border-emerald-300'
                                            : 'bg-slate-100 text-slate-500 border border-slate-200',
                                    ]"
                                >
                                    +{{ totalExtraAllBuffers }} Cadangan
                                </span>
                                <button
                                    v-if="showCadanganLabelSection && totalExtraAllBuffers > 0"
                                    type="button"
                                    @click.stop="resetAllBuffers"
                                    class="text-[11px] font-bold text-rose-600 hover:text-rose-800 flex items-center gap-1 cursor-pointer px-1.5 py-0.5 rounded hover:bg-rose-50"
                                    title="Reset semua cadangan ke 0"
                                >
                                    <RotateCcw class="h-3 w-3" />
                                    <span>Reset</span>
                                </button>
                                <button
                                    type="button"
                                    @click.stop="showCadanganLabelSection = !showCadanganLabelSection"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/70 border border-slate-200 transition-all cursor-pointer flex items-center gap-1"
                                >
                                    <span>{{ showCadanganLabelSection ? 'Sembunyikan' : 'Tampilkan' }}</span>
                                    <ChevronUp v-if="showCadanganLabelSection" class="h-3.5 w-3.5" />
                                    <ChevronDown v-else class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </CardHeader>

                        <CardContent v-show="showCadanganLabelSection" className="p-4 space-y-3 text-xs">
                            <!-- Quick Action Preset Buttons -->
                            <div
                                class="p-2 bg-slate-50 border border-slate-200 rounded-xl space-y-1.5"
                            >
                                <span
                                    class="text-[11px] font-bold text-slate-600 block"
                                >
                                    Tambah Cepat Cadangan:
                                </span>
                                <div
                                    class="flex items-center gap-1.5 flex-wrap"
                                >
                                    <button
                                        type="button"
                                        @click="quickAddBufferNormal(1)"
                                        class="px-2.5 py-1 bg-white hover:bg-blue-50 text-blue-700 border border-blue-200 rounded-lg font-bold text-[11px] transition-all flex items-center gap-1 cursor-pointer shadow-2xs"
                                    >
                                        <Plus class="h-3 w-3" />
                                        <span>1 Tiap Normal</span>
                                    </button>
                                    <button
                                        v-if="
                                            activeAlergiBufferItems.length > 0
                                        "
                                        type="button"
                                        @click="quickAddBufferAlergi(1)"
                                        class="px-2.5 py-1 bg-white hover:bg-amber-50 text-amber-700 border border-amber-200 rounded-lg font-bold text-[11px] transition-all flex items-center gap-1 cursor-pointer shadow-2xs"
                                    >
                                        <Plus class="h-3 w-3" />
                                        <span>1 Tiap Alergi</span>
                                    </button>
                                    <button
                                        v-if="
                                            labelMode === 'auto' &&
                                            porsiTambahanData.total > 0
                                        "
                                        type="button"
                                        @click="quickAddBufferTambahan(1)"
                                        class="px-2.5 py-1 bg-white hover:bg-sky-50 text-sky-700 border border-sky-200 rounded-lg font-bold text-[11px] transition-all flex items-center gap-1 cursor-pointer shadow-2xs"
                                    >
                                        <Plus class="h-3 w-3" />
                                        <span>1 Tiap Tambahan</span>
                                    </button>
                                    <button
                                        v-if="totalA4EmptySlots > 0"
                                        type="button"
                                        @click="autoFillA4EmptySlots"
                                        class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-300 rounded-lg font-bold text-[11px] transition-all flex items-center gap-1 cursor-pointer shadow-2xs"
                                        title="Otomatis isi slot kosong lembar A4 (hingga pas 9 label per halaman) tanpa menambah lembar baru"
                                    >
                                        <Layers
                                            class="h-3 w-3 text-emerald-700"
                                        />
                                        <span
                                            >Penuhi Area Kosong A4 (+{{
                                                totalA4EmptySlots
                                            }})</span
                                        >
                                    </button>
                                </div>
                                <div
                                    class="pt-1.5 border-t border-slate-200/70 text-[10.5px] text-slate-600 flex items-start gap-1.5"
                                >
                                    <Layers
                                        class="h-3.5 w-3.5 text-blue-600 shrink-0 mt-0.5"
                                    />
                                    <span>
                                        <strong
                                            >Mode Lembar A4 (9
                                            Label/Halaman):</strong
                                        >
                                        Porsi normal menyatu penuh, porsi alergi dipisah di halaman baru (semua variasi alergi digabung), dan porsi tambahan di halaman baru (organoleptik, sampel, dan buffer digabung).
                                    </span>
                                </div>
                            </div>

                            <!-- Tabs Switcher for Types -->
                            <div
                                class="flex items-center gap-1 p-1 bg-slate-100 rounded-xl border border-slate-200"
                            >
                                <button
                                    type="button"
                                    @click="activeBufferTab = 'normal'"
                                    :class="[
                                        'flex-1 py-1.5 px-2 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center gap-1 cursor-pointer',
                                        activeBufferTab === 'normal'
                                            ? 'bg-white text-blue-700 shadow-2xs font-black'
                                            : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    <span>Normal</span>
                                    <span
                                        v-if="totalExtraBufferNormal > 0"
                                        class="px-1.5 py-0.2 rounded-md text-[10px] bg-blue-100 text-blue-800 font-extrabold"
                                    >
                                        +{{ totalExtraBufferNormal }}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    @click="activeBufferTab = 'alergi'"
                                    :class="[
                                        'flex-1 py-1.5 px-2 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center gap-1 cursor-pointer',
                                        activeBufferTab === 'alergi'
                                            ? 'bg-white text-amber-700 shadow-2xs font-black'
                                            : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    <span>Alergi</span>
                                    <span
                                        v-if="totalExtraBufferAlergi > 0"
                                        class="px-1.5 py-0.2 rounded-md text-[10px] bg-amber-100 text-amber-800 font-extrabold"
                                    >
                                        +{{ totalExtraBufferAlergi }}
                                    </span>
                                </button>
                                <button
                                    v-if="
                                        labelMode === 'auto' &&
                                        porsiTambahanData.total > 0
                                    "
                                    type="button"
                                    @click="activeBufferTab = 'tambahan'"
                                    :class="[
                                        'flex-1 py-1.5 px-2 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center gap-1 cursor-pointer',
                                        activeBufferTab === 'tambahan'
                                            ? 'bg-white text-sky-700 shadow-2xs font-black'
                                            : 'text-slate-600 hover:text-slate-900',
                                    ]"
                                >
                                    <span>Tambahan</span>
                                    <span
                                        v-if="totalExtraBufferTambahan > 0"
                                        class="px-1.5 py-0.2 rounded-md text-[10px] bg-sky-100 text-sky-800 font-extrabold"
                                    >
                                        +{{ totalExtraBufferTambahan }}
                                    </span>
                                </button>
                            </div>

                            <!-- Content Tab: NORMAL -->
                            <div
                                v-if="activeBufferTab === 'normal'"
                                class="space-y-2"
                            >
                                <!-- Mode Manual Normal -->
                                <div
                                    v-if="labelMode === 'manual'"
                                    class="p-2.5 rounded-xl border border-blue-200 bg-blue-50/40 flex items-center justify-between"
                                >
                                    <div>
                                        <span
                                            class="font-bold text-slate-800 block text-xs"
                                            >Porsi Normal (Manual)</span
                                        >
                                        <div
                                            class="flex items-center gap-1.5 text-[11px] text-slate-500"
                                        >
                                            <span
                                                >Dasar:
                                                {{ manualPorsiNormal || 0 }}
                                                Label</span
                                            >
                                            
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <button
                                            type="button"
                                            aria-label="Kurangi cadangan label porsi normal manual"
                                            @click="
                                                adjustManualNormalBuffer(-1)
                                            "
                                            class="w-7 h-7 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                        >
                                            <Minus class="h-3.5 w-3.5" />
                                        </button>
                                        <input
                                            type="number"
                                            aria-label="Jumlah cadangan porsi normal manual"
                                            min="0"
                                            max="500"
                                            :value="
                                                getExtraBufferForManualNormal()
                                            "
                                            @input="
                                                setManualNormalBuffer(
                                                    $event.target.value,
                                                )
                                            "
                                            class="w-14 text-center font-black font-mono py-1 px-1 border border-slate-300 rounded-lg text-xs bg-white focus:ring-2 focus:ring-blue-400 focus-visible:outline-none"
                                        />
                                        <button
                                            type="button"
                                            aria-label="Tambah cadangan label porsi normal manual"
                                            @click="adjustManualNormalBuffer(1)"
                                            class="w-7 h-7 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                        >
                                            <Plus class="h-3.5 w-3.5" />
                                        </button>
                                        <span
                                            class="text-[11px] font-bold text-blue-900 ml-1"
                                        >
                                            =
                                            {{
                                                (Number(manualPorsiNormal) ||
                                                    0) +
                                                getExtraBufferForManualNormal()
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Mode Otomatis Normal Per Kelompok -->
                                <div
                                    v-else
                                    class="max-h-60 overflow-y-auto space-y-1.5 pr-0.5"
                                >
                                    <div
                                        v-for="k in printableKelompokList"
                                        :key="k.id"
                                        class="p-2 rounded-xl border border-slate-200 bg-slate-50/60 flex items-center justify-between"
                                    >
                                        <div class="min-w-0 pr-2">
                                            <span
                                                class="font-bold text-slate-800 block truncate text-xs"
                                                >{{ k.nama_kelompok }}</span
                                            >
                                            <div
                                                class="flex items-center gap-1.5 text-[11px] text-slate-500"
                                            >
                                                <span
                                                    >Dasar:
                                                    {{
                                                        getKelompokNormalBaseCount(
                                                            k,
                                                        )
                                                    }}
                                                    pcs</span
                                                >
                                                
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center gap-1.5 shrink-0"
                                        >
                                            <button
                                                type="button"
                                                aria-label="Kurangi cadangan label kelompok normal"
                                                @click="
                                                    adjustKelompokBuffer(
                                                        k.id,
                                                        -1,
                                                    )
                                                "
                                                class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                            >
                                                <Minus class="h-3 w-3" />
                                            </button>
                                            <input
                                                type="number"
                                                aria-label="Jumlah cadangan kelompok normal"
                                                min="0"
                                                max="500"
                                                :value="
                                                    getExtraBufferForKelompok(
                                                        k.id,
                                                    )
                                                "
                                                @input="
                                                    setExtraBufferForKelompok(
                                                        k.id,
                                                        $event.target.value,
                                                    )
                                                "
                                                class="w-12 text-center font-black font-mono py-0.5 px-1 border border-slate-300 rounded-lg text-xs bg-white focus:ring-2 focus:ring-blue-400 focus-visible:outline-none"
                                            />
                                            <button
                                                type="button"
                                                aria-label="Tambah cadangan label kelompok normal"
                                                @click="
                                                    adjustKelompokBuffer(
                                                        k.id,
                                                        1,
                                                    )
                                                "
                                                class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                            >
                                                <Plus class="h-3 w-3" />
                                            </button>
                                            <span
                                                class="text-[11px] font-bold text-blue-900 ml-1 min-w-[2.5rem] text-right font-mono"
                                            >
                                                =
                                                {{
                                                    getKelompokNormalBaseCount(
                                                        k,
                                                    ) +
                                                    getExtraBufferForKelompok(
                                                        k.id,
                                                    )
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Content Tab: ALERGI -->
                            <div
                                v-if="activeBufferTab === 'alergi'"
                                class="space-y-2"
                            >
                                <div
                                    v-if="activeAlergiBufferItems.length === 0"
                                    class="p-4 rounded-xl border border-dashed border-amber-300 bg-amber-50/50 text-center"
                                >
                                    <p class="font-bold text-amber-900 text-xs">
                                        Tidak Ada Porsi Alergi Terpilih
                                    </p>
                                    <p
                                        class="text-[11px] text-amber-700 mt-0.5"
                                    >
                                        Porsi alergi akan muncul otomatis bila
                                        ada kelompok sasaran dengan data alergi
                                        atau jenis alergi manual yang dipilih.
                                    </p>
                                </div>
                                <div
                                    v-else
                                    class="max-h-60 overflow-y-auto space-y-1.5 pr-0.5"
                                >
                                    <div
                                        v-for="(
                                            item, idx
                                        ) in activeAlergiBufferItems"
                                        :key="`${item.kelompokId || 'manual'}_${item.jenis}_${idx}`"
                                        class="p-2 rounded-xl border border-amber-200 bg-amber-50/40 flex items-center justify-between"
                                    >
                                        <div class="min-w-0 pr-2 space-y-0.5">
                                            <div
                                                class="flex items-center gap-1.5 flex-wrap"
                                            >
                                                <span
                                                    class="font-bold text-slate-800 text-xs truncate max-w-[150px]"
                                                >
                                                    {{ item.namaKelompok }}
                                                </span>
                                                <span
                                                    class="px-1.5 py-0.2 bg-amber-200/90 text-amber-950 font-black rounded text-[10px]"
                                                >
                                                    Alergi: {{ item.jenis }}
                                                </span>
                                            </div>
                                            <div
                                                class="flex items-center gap-1.5 text-[11px] text-slate-600"
                                            >
                                                <span
                                                    >Dasar:
                                                    {{ item.baseCount }}
                                                    pcs</span
                                                >
                                                <span
                                                    v-if="
                                                        item.baseCount % 9 > 0
                                                    "
                                                    class="text-[10px] text-emerald-700 bg-emerald-50 px-1 rounded border border-emerald-200 font-semibold"
                                                    title="Sisa slot kosong di lembar A4 terakhir kelompok alergi ini"
                                                >
                                                    Area Kosong A4:
                                                    {{
                                                        9 - (item.baseCount % 9)
                                                    }}
                                                </span>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center gap-1.5 shrink-0"
                                        >
                                            <button
                                                type="button"
                                                aria-label="Kurangi cadangan label porsi alergi"
                                                @click="
                                                    adjustAlergiItemBuffer(
                                                        item.kelompokId,
                                                        item.jenis,
                                                        -1,
                                                    )
                                                "
                                                class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                            >
                                                <Minus class="h-3 w-3" />
                                            </button>
                                            <input
                                                type="number"
                                                aria-label="Jumlah cadangan porsi alergi"
                                                min="0"
                                                max="500"
                                                :value="item.extra"
                                                @input="
                                                    setExtraBufferForAlergiItem(
                                                        item.kelompokId,
                                                        item.jenis,
                                                        $event.target.value,
                                                    )
                                                "
                                                class="w-12 text-center font-black font-mono py-0.5 px-1 border border-slate-300 rounded-lg text-xs bg-white focus:ring-2 focus:ring-amber-400 focus-visible:outline-none"
                                            />
                                            <button
                                                type="button"
                                                aria-label="Tambah cadangan label porsi alergi"
                                                @click="
                                                    adjustAlergiItemBuffer(
                                                        item.kelompokId,
                                                        item.jenis,
                                                        1,
                                                    )
                                                "
                                                class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                            >
                                                <Plus class="h-3 w-3" />
                                            </button>
                                            <span
                                                class="text-[11px] font-bold text-amber-900 ml-1 min-w-[2.5rem] text-right font-mono"
                                            >
                                                = {{ item.total }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Content Tab: TAMBAHAN -->
                            <div
                                v-if="
                                    activeBufferTab === 'tambahan' &&
                                    labelMode === 'auto' &&
                                    porsiTambahanData.total > 0
                                "
                                class="space-y-1.5"
                            >
                                <!-- Organoleptik -->
                                <div
                                    v-if="porsiTambahanData.organoleptik > 0"
                                    class="p-2 rounded-xl border border-sky-200 bg-sky-50/40 flex items-center justify-between"
                                >
                                    <div>
                                        <span
                                            class="font-bold text-slate-800 block text-xs"
                                            >Uji Organoleptik</span
                                        >
                                        <div
                                            class="flex items-center gap-1.5 text-[11px] text-slate-600"
                                        >
                                            <span
                                                >Dasar:
                                                {{
                                                    porsiTambahanData.organoleptik
                                                }}
                                                pcs</span
                                            >
                                            <span
                                                v-if="
                                                    porsiTambahanData.organoleptik %
                                                        9 >
                                                    0
                                                "
                                                class="text-[10px] text-emerald-700 bg-emerald-50 px-1 rounded border border-emerald-200 font-semibold"
                                                title="Sisa slot kosong di lembar A4 terakhir uji organoleptik"
                                            >
                                                Area Kosong A4:
                                                {{
                                                    9 -
                                                    (porsiTambahanData.organoleptik %
                                                        9)
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <button
                                            type="button"
                                            aria-label="Kurangi cadangan label uji organoleptik"
                                            @click="
                                                adjustTambahanBuffer(
                                                    'organoleptik',
                                                    -1,
                                                )
                                            "
                                            class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                        >
                                            <Minus class="h-3 w-3" />
                                        </button>
                                        <input
                                            type="number"
                                            aria-label="Jumlah cadangan uji organoleptik"
                                            min="0"
                                            max="500"
                                            :value="
                                                getExtraBufferForTambahan(
                                                    'organoleptik',
                                                )
                                            "
                                            @input="
                                                setExtraBufferForTambahan(
                                                    'organoleptik',
                                                    $event.target.value,
                                                )
                                            "
                                            class="w-12 text-center font-black font-mono py-0.5 px-1 border border-slate-300 rounded-lg text-xs bg-white focus:ring-2 focus:ring-sky-400 focus-visible:outline-none"
                                        />
                                        <button
                                            type="button"
                                            aria-label="Tambah cadangan label uji organoleptik"
                                            @click="
                                                adjustTambahanBuffer(
                                                    'organoleptik',
                                                    1,
                                                )
                                            "
                                            class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                        >
                                            <Plus class="h-3 w-3" />
                                        </button>
                                        <span
                                            class="text-[11px] font-bold text-sky-900 ml-1 min-w-[2.5rem] text-right font-mono"
                                        >
                                            =
                                            {{
                                                porsiTambahanData.organoleptik +
                                                getExtraBufferForTambahan(
                                                    "organoleptik",
                                                )
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Sampel Makanan -->
                                <div
                                    v-if="porsiTambahanData.sampel > 0"
                                    class="p-2 rounded-xl border border-sky-200 bg-sky-50/40 flex items-center justify-between"
                                >
                                    <div>
                                        <span
                                            class="font-bold text-slate-800 block text-xs"
                                            >Sampel Makanan</span
                                        >
                                        <div
                                            class="flex items-center gap-1.5 text-[11px] text-slate-600"
                                        >
                                            <span
                                                >Dasar:
                                                {{ porsiTambahanData.sampel }}
                                                pcs</span
                                            >
                                            <span
                                                v-if="
                                                    porsiTambahanData.sampel %
                                                        9 >
                                                    0
                                                "
                                                class="text-[10px] text-emerald-700 bg-emerald-50 px-1 rounded border border-emerald-200 font-semibold"
                                                title="Sisa slot kosong di lembar A4 terakhir sampel makanan"
                                            >
                                                Area Kosong A4:
                                                {{
                                                    9 -
                                                    (porsiTambahanData.sampel %
                                                        9)
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <button
                                            type="button"
                                            aria-label="Kurangi cadangan label sampel makanan"
                                            @click="
                                                adjustTambahanBuffer(
                                                    'sampel',
                                                    -1,
                                                )
                                            "
                                            class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                        >
                                            <Minus class="h-3 w-3" />
                                        </button>
                                        <input
                                            type="number"
                                            aria-label="Jumlah cadangan sampel makanan"
                                            min="0"
                                            max="500"
                                            :value="
                                                getExtraBufferForTambahan(
                                                    'sampel',
                                                )
                                            "
                                            @input="
                                                setExtraBufferForTambahan(
                                                    'sampel',
                                                    $event.target.value,
                                                )
                                            "
                                            class="w-12 text-center font-black font-mono py-0.5 px-1 border border-slate-300 rounded-lg text-xs bg-white focus:ring-2 focus:ring-sky-400 focus-visible:outline-none"
                                        />
                                        <button
                                            type="button"
                                            aria-label="Tambah cadangan label sampel makanan"
                                            @click="
                                                adjustTambahanBuffer(
                                                    'sampel',
                                                    1,
                                                )
                                            "
                                            class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                        >
                                            <Plus class="h-3 w-3" />
                                        </button>
                                        <span
                                            class="text-[11px] font-bold text-sky-900 ml-1 min-w-[2.5rem] text-right font-mono"
                                        >
                                            =
                                            {{
                                                porsiTambahanData.sampel +
                                                getExtraBufferForTambahan(
                                                    "sampel",
                                                )
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Buffer Produksi -->
                                <div
                                    v-if="porsiTambahanData.buffer > 0"
                                    class="p-2 rounded-xl border border-sky-200 bg-sky-50/40 flex items-center justify-between"
                                >
                                    <div>
                                        <span
                                            class="font-bold text-slate-800 block text-xs"
                                            >Buffer Produksi</span
                                        >
                                        <div
                                            class="flex items-center gap-1.5 text-[11px] text-slate-600"
                                        >
                                            <span
                                                >Dasar:
                                                {{ porsiTambahanData.buffer }}
                                                pcs</span
                                            >
                                            <span
                                                v-if="
                                                    porsiTambahanData.buffer %
                                                        9 >
                                                    0
                                                "
                                                class="text-[10px] text-emerald-700 bg-emerald-50 px-1 rounded border border-emerald-200 font-semibold"
                                                title="Sisa slot kosong di lembar A4 terakhir buffer produksi"
                                            >
                                                Area Kosong A4:
                                                {{
                                                    9 -
                                                    (porsiTambahanData.buffer %
                                                        9)
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <button
                                            type="button"
                                            aria-label="Kurangi cadangan label buffer produksi"
                                            @click="
                                                adjustTambahanBuffer(
                                                    'buffer',
                                                    -1,
                                                )
                                            "
                                            class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                        >
                                            <Minus class="h-3 w-3" />
                                        </button>
                                        <input
                                            type="number"
                                            aria-label="Jumlah cadangan buffer produksi"
                                            min="0"
                                            max="500"
                                            :value="
                                                getExtraBufferForTambahan(
                                                    'buffer',
                                                )
                                            "
                                            @input="
                                                setExtraBufferForTambahan(
                                                    'buffer',
                                                    $event.target.value,
                                                )
                                            "
                                            class="w-12 text-center font-black font-mono py-0.5 px-1 border border-slate-300 rounded-lg text-xs bg-white focus:ring-2 focus:ring-sky-400 focus-visible:outline-none"
                                        />
                                        <button
                                            type="button"
                                            aria-label="Tambah cadangan label buffer produksi"
                                            @click="
                                                adjustTambahanBuffer(
                                                    'buffer',
                                                    1,
                                                )
                                            "
                                            class="w-6 h-6 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 flex items-center justify-center text-slate-700 transition cursor-pointer"
                                        >
                                            <Plus class="h-3 w-3" />
                                        </button>
                                        <span
                                            class="text-[11px] font-bold text-sky-900 ml-1 min-w-[2.5rem] text-right font-mono"
                                        >
                                            =
                                            {{
                                                porsiTambahanData.buffer +
                                                getExtraBufferForTambahan(
                                                    "buffer",
                                                )
                                            }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Footer Info Ringkasan -->
                            <div
                                class="pt-2 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500"
                            >
                                <span
                                    >Cadangan Aktif:
                                    <strong class="text-emerald-700"
                                        >+{{
                                            totalExtraAllBuffers
                                        }}
                                        Label</strong
                                    ></span
                                >
                                <span class="font-bold text-slate-700"
                                    >Total Semua Label:
                                    {{ totalSemuaPorsi }} pcs</span
                                >
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <!-- Right Column: Live Preview -->
                <div class="lg:col-span-6 space-y-4">
                    <div class="sticky top-6 space-y-3">
                        <div
                            class="flex items-center justify-between gap-2 flex-wrap"
                        >
                            <h3
                                class="text-sm font-black text-slate-900 flex items-center gap-2"
                            >
                                <Tag class="h-4 w-4 text-primary" />
                                <span>Live Preview Desain Label</span>
                            </h3>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <template v-if="selectedTemplateId === 'template-02'">
                                    <!-- Tombol Cepat Berikan / Hapus Warna di Header Preview -->
                                    <button
                                        type="button"
                                        @click="isTemplate02Colored ? clearAllTemplate02Colors() : applyPresetWarnaTemplate02()"
                                        :class="[
                                            'text-[10px] font-black px-2 py-0.5 rounded-md border transition-all cursor-pointer flex items-center gap-1 shadow-2xs',
                                            isTemplate02Colored
                                                ? 'bg-indigo-600 text-white border-indigo-700 hover:bg-indigo-700'
                                                : 'bg-indigo-50 text-indigo-700 border-indigo-300 hover:bg-indigo-100'
                                        ]"
                                        :title="isTemplate02Colored ? 'Klik untuk kembalikan ke tanpa warna (polos)' : 'Klik untuk berikan warna standar BGN'"
                                    >
                                        <Palette class="h-3 w-3" />
                                        <span>{{ isTemplate02Colored ? 'Warna Aktif (Klik utk Polos)' : 'Berikan Warna' }}</span>
                                    </button>
                                </template>
                                <template v-else>
                                    <!-- Tombol Cepat Berikan / Hapus Warna di Header Preview -->
                                    <button
                                        type="button"
                                        @click="isTemplate01Colored ? clearAllTemplate01Colors() : applyPresetWarnaTemplate01()"
                                        :class="[
                                            'text-[10px] font-black px-2 py-0.5 rounded-md border transition-all cursor-pointer flex items-center gap-1 shadow-2xs',
                                            isTemplate01Colored
                                                ? 'bg-blue-600 text-white border-blue-700 hover:bg-blue-700'
                                                : 'bg-blue-50 text-blue-700 border-blue-300 hover:bg-blue-100'
                                        ]"
                                        :title="isTemplate01Colored ? 'Klik untuk kembalikan ke tanpa warna (polos)' : 'Klik untuk berikan warna standar grafis BGN'"
                                    >
                                        <Palette class="h-3 w-3" />
                                        <span>{{ isTemplate01Colored ? 'Warna Aktif (Klik utk Polos)' : 'Berikan Warna' }}</span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Segmented Switch Preview: Normal vs Alergi vs Tambahan -->
                        <div
                            class="flex items-center justify-between gap-2 p-1.5 bg-slate-200/80 rounded-2xl border border-slate-300/80"
                        >
                            <div class="flex flex-wrap sm:flex-nowrap items-center gap-1 flex-1 min-w-0 overflow-x-auto">
                                <button
                                    type="button"
                                    @click="setActiveLabelTab('normal')"
                                    :class="[
                                        'flex-1 py-1.5 px-3 rounded-xl text-xs font-black transition-all flex items-center justify-center gap-1.5 cursor-pointer',
                                        activeLabelTab === 'normal'
                                            ? 'bg-white text-blue-900 shadow-xs ring-1 ring-blue-400/40'
                                            : 'text-slate-600 hover:text-slate-900 hover:bg-white/40',
                                    ]"
                                >
                                    <Tag class="h-3.5 w-3.5 text-blue-600" />
                                    <span>Normal</span>
                                    <span
                                        class="bg-blue-100 text-blue-800 text-[10px] px-1.5 py-0.2 rounded-full font-bold flex items-center gap-1"
                                    >
                                        <span>{{ totalPorsiNormal }}</span>
                                        <span
                                            v-if="totalExtraBufferNormal > 0"
                                            class="text-blue-600 font-extrabold text-[9px]"
                                            title="Termasuk Cadangan"
                                        >
                                            (+{{ totalExtraBufferNormal }})
                                        </span>
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    @click="setActiveLabelTab('alergi')"
                                    :class="[
                                        'flex-1 py-1.5 px-3 rounded-xl text-xs font-black transition-all flex items-center justify-center gap-1.5 cursor-pointer',
                                        activeLabelTab === 'alergi'
                                            ? 'bg-amber-600 text-white shadow-xs'
                                            : 'text-amber-800 hover:text-amber-950 hover:bg-amber-100/50',
                                    ]"
                                >
                                    <AlertTriangle class="h-3.5 w-3.5 shrink-0" />
                                    <span>Alergi</span>
                                    <span
                                        class="bg-amber-100 text-amber-900 text-[10px] px-1.5 py-0.2 rounded-full font-bold flex items-center gap-1"
                                    >
                                        <span>{{ totalPorsiAlergi }}</span>
                                        <span
                                            v-if="totalExtraBufferAlergi > 0"
                                            class="text-amber-700 font-extrabold text-[9px]"
                                            title="Termasuk Cadangan"
                                        >
                                            (+{{ totalExtraBufferAlergi }})
                                        </span>
                                    </span>
                                </button>
                                <button
                                    v-if="totalPorsiTambahan > 0"
                                    type="button"
                                    @click="setActiveLabelTab('tambahan')"
                                    :class="[
                                        'flex-1 py-1.5 px-3 rounded-xl text-xs font-black transition-all flex items-center justify-center gap-1.5 cursor-pointer',
                                        activeLabelTab === 'tambahan'
                                            ? 'bg-sky-600 text-white shadow-xs'
                                            : 'text-sky-800 hover:text-sky-950 hover:bg-sky-100/50',
                                    ]"
                                >
                                    <PlusCircle class="h-3.5 w-3.5 shrink-0" />
                                    <span>Tambahan</span>
                                    <span
                                        class="bg-sky-100 text-sky-900 text-[10px] px-1.5 py-0.2 rounded-full font-bold flex items-center gap-1"
                                    >
                                        <span>{{ totalPorsiTambahan }}</span>
                                        <span
                                            v-if="totalExtraBufferTambahan > 0"
                                            class="text-sky-700 font-extrabold text-[9px]"
                                            title="Termasuk Cadangan"
                                        >
                                            (+{{ totalExtraBufferTambahan }})
                                        </span>
                                    </span>
                                </button>
                            </div>
                        </div>

                        <!-- Sub-Pill Quick Allergen Selector for Preview when on Alergi tab -->
                        <div
                            v-if="activeLabelTab === 'alergi'"
                            class="flex items-center gap-1.5 px-3 py-2 bg-amber-50/80 border border-amber-200 rounded-xl text-xs"
                        >
                            <span
                                class="text-[11px] font-bold text-amber-900 shrink-0"
                                >Preview Jenis:</span
                            >
                            <div
                                class="flex items-center gap-1 overflow-x-auto py-0.5"
                            >
                                <template v-if="labelMode === 'manual'">
                                    <button
                                        type="button"
                                        v-for="al in selectedManualAllergies.length >
                                        0
                                            ? selectedManualAllergies
                                            : availableAllergiesList"
                                        :key="al"
                                        @click="
                                            selectedJenisAlergi = al;
                                            activeEditingAllergy = al;
                                        "
                                        :class="[
                                            'px-2.5 py-0.5 rounded-md text-[11px] font-bold transition-all shrink-0 cursor-pointer flex items-center gap-1',
                                            currentPreviewJenisAlergi === al
                                                ? 'bg-amber-600 text-white font-extrabold shadow-2xs'
                                                : 'bg-white text-slate-700 border border-slate-200 hover:bg-amber-100',
                                        ]"
                                    >
                                        <span>⚠️ {{ al }}</span>
                                        <span
                                            v-if="
                                                manualAllergyConfigs[al]?.porsi
                                            "
                                            class="text-[10px] opacity-80"
                                        >
                                            ({{
                                                manualAllergyConfigs[al].porsi
                                            }})
                                        </span>
                                    </button>
                                </template>
                                <template v-else>
                                    <button
                                        type="button"
                                        @click="
                                            selectedJenisAlergi = 'Semua Alergi'
                                        "
                                        :class="[
                                            'px-2 py-0.5 rounded-md text-[11px] font-bold transition-all shrink-0 cursor-pointer flex items-center gap-1',
                                            selectedJenisAlergi ===
                                            'Semua Alergi'
                                                ? 'bg-amber-600 text-white font-extrabold shadow-2xs'
                                                : 'bg-white text-slate-700 border border-slate-200 hover:bg-amber-100',
                                        ]"
                                    >
                                        <span>✨ Semua Alergi</span>
                                        <span
                                            :class="[
                                                'text-[10px] px-1 rounded-full font-bold',
                                                selectedJenisAlergi ===
                                                'Semua Alergi'
                                                    ? 'bg-amber-700 text-white'
                                                    : 'bg-amber-100 text-amber-900',
                                            ]"
                                        >
                                            {{
                                                getAllergyPorsiCount(
                                                    "Semua Alergi",
                                                )
                                            }}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        v-for="al in detectedAlergiList"
                                        :key="al"
                                        @click="selectedJenisAlergi = al"
                                        :class="[
                                            'px-2 py-0.5 rounded-md text-[11px] font-bold transition-all shrink-0 cursor-pointer flex items-center gap-1',
                                            selectedJenisAlergi === al
                                                ? 'bg-amber-600 text-white font-extrabold shadow-2xs'
                                                : 'bg-white text-slate-700 border border-slate-200 hover:bg-amber-100',
                                        ]"
                                    >
                                        <span>⚠️ {{ al }}</span>
                                        <span
                                            :class="[
                                                'text-[10px] px-1 rounded-full font-bold',
                                                selectedJenisAlergi === al
                                                    ? 'bg-amber-700 text-white'
                                                    : 'bg-amber-100 text-amber-900',
                                            ]"
                                        >
                                            {{ getAllergyPorsiCount(al) }}
                                        </span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Sub-Pill Quick Tambahan Selector for Preview when on Tambahan tab -->
                        <div
                            v-if="activeLabelTab === 'tambahan'"
                            class="flex items-center gap-1.5 px-3 py-2 bg-sky-50/80 border border-sky-200 rounded-xl text-xs"
                        >
                            <span
                                class="text-[11px] font-bold text-sky-900 shrink-0"
                                >Preview Jenis:</span
                            >
                            <div
                                class="flex items-center gap-1 overflow-x-auto py-0.5"
                            >
                                <button
                                    v-if="porsiTambahanData.organoleptik > 0"
                                    type="button"
                                    @click="
                                        selectedSubTambahan = 'organoleptik'
                                    "
                                    :class="[
                                        'px-2.5 py-0.5 rounded-md text-[11px] font-bold transition-all shrink-0 cursor-pointer flex items-center gap-1',
                                        selectedSubTambahan === 'organoleptik'
                                            ? 'bg-sky-600 text-white font-extrabold shadow-2xs'
                                            : 'bg-white text-slate-700 border border-slate-200 hover:bg-sky-100',
                                    ]"
                                >
                                    <span>🔬 Uji Organoleptik</span>
                                    <span
                                        class="text-[10px] px-1 rounded-full font-bold bg-sky-100 text-sky-900"
                                    >
                                        {{ porsiTambahanData.organoleptik }}
                                    </span>
                                </button>
                                <button
                                    v-if="porsiTambahanData.sampel > 0"
                                    type="button"
                                    @click="selectedSubTambahan = 'sampel'"
                                    :class="[
                                        'px-2.5 py-0.5 rounded-md text-[11px] font-bold transition-all shrink-0 cursor-pointer flex items-center gap-1',
                                        selectedSubTambahan === 'sampel'
                                            ? 'bg-sky-600 text-white font-extrabold shadow-2xs'
                                            : 'bg-white text-slate-700 border border-slate-200 hover:bg-sky-100',
                                    ]"
                                >
                                    <span>🧪 Sampel Makanan</span>
                                    <span
                                        class="text-[10px] px-1 rounded-full font-bold bg-sky-100 text-sky-900"
                                    >
                                        {{ porsiTambahanData.sampel }}
                                    </span>
                                </button>
                                <button
                                    v-if="porsiTambahanData.buffer > 0"
                                    type="button"
                                    @click="selectedSubTambahan = 'buffer'"
                                    :class="[
                                        'px-2.5 py-0.5 rounded-md text-[11px] font-bold transition-all shrink-0 cursor-pointer flex items-center gap-1',
                                        selectedSubTambahan === 'buffer'
                                            ? 'bg-sky-600 text-white font-extrabold shadow-2xs'
                                            : 'bg-white text-slate-700 border border-slate-200 hover:bg-sky-100',
                                    ]"
                                >
                                    <span>📦 Buffer Produksi</span>
                                    <span
                                        class="text-[10px] px-1 rounded-full font-bold bg-sky-100 text-sky-900"
                                    >
                                        {{ porsiTambahanData.buffer }}
                                    </span>
                                </button>
                            </div>
                        </div>

                        <!-- Card Preview Container (Auto Responsive Scaler to maintain exact 1:1 layout on all devices) -->
                        <div
                            ref="previewContainerRef"
                            class="p-2 sm:p-3 bg-slate-100/80 rounded-3xl border border-slate-200 flex items-center justify-center shadow-inner overflow-hidden"
                        >
                            <div
                                :style="previewScalerStyle"
                                class="flex items-center justify-center transition-transform duration-150"
                            >
                                <!-- Template 02: Layout Standar Excel BGN (Teks Murni) -->
                                <LabelCardItemTemplate02
                                    v-if="selectedTemplateId === 'template-02'"
                                    :unit-sppg="unitSppg"
                                    :nama-sppg="namaSppg"
                                    :zona-waktu="zonaWaktu"
                                    :tinggi-isolasi-cm="tinggiIsolasiCm"
                                    :tanggal-produksi="tanggalProduksi"
                                    :jam-produksi="jamProduksi"
                                    :tampilkan-jam-produksi="gunakanJamProduksi"
                                    :tanggal-expired="tanggalExpired"
                                    :jam-expired="currentPreviewJamExpired"
                                    :tampilkan-jam-expired="currentPreviewTampilkanJamExpired"
                                    :waktu-maksimal="currentPreviewWaktuMaksimal"
                                    :teks-larangan-header="teksLaranganHeader"
                                    :teks-larangan-sub="teksLaranganSub"
                                    :tipe-label="activeLabelTab"
                                    :sub-tipe-tambahan="activeLabelTab === 'tambahan' ? selectedSubTambahan : ''"
                                    :jenis-alergi="currentPreviewJenisAlergi"
                                    :tag-alergi="currentPreviewTag"
                                    :menu-items="currentPreviewMenuItems"
                                    :gizi-data="currentPreviewGiziData"
                                    :harga-items="hargaItems"
                                    :kelompok="previewKelompok"
                                    :kontak-baris1="kontakPengaduanBaris1"
                                    :kontak-baris2="kontakPengaduanBaris2"
                                    :kontak-baris3="kontakPengaduanBaris3"
                                    :kontak-baris4="kontakPengaduanBaris4"
                                    :custom-colors="template02Colors"
                                />
                                <!-- Template 01: Visual Kartu Grafis Modern (Eksisting) -->
                                <LabelCardItem
                                    v-else
                                    :unit-sppg="unitSppg"
                                    :nama-sppg="namaSppg"
                                    :zona-waktu="zonaWaktu"
                                    :tinggi-isolasi-cm="tinggiIsolasiCm"
                                    :tanggal-produksi="tanggalProduksi"
                                    :jam-produksi="jamProduksi"
                                    :tampilkan-jam-produksi="gunakanJamProduksi"
                                    :tanggal-expired="tanggalExpired"
                                    :jam-expired="currentPreviewJamExpired"
                                    :tampilkan-jam-expired="currentPreviewTampilkanJamExpired"
                                    :waktu-maksimal="currentPreviewWaktuMaksimal"
                                    :teks-larangan-header="teksLaranganHeader"
                                    :teks-larangan-sub="teksLaranganSub"
                                    :tipe-label="activeLabelTab"
                                    :sub-tipe-tambahan="activeLabelTab === 'tambahan' ? selectedSubTambahan : ''"
                                    :jenis-alergi="currentPreviewJenisAlergi"
                                    :tag-alergi="currentPreviewTag"
                                    :menu-items="currentPreviewMenuItems"
                                    :gizi-data="currentPreviewGiziData"
                                    :harga-items="hargaItems"
                                    :kelompok="previewKelompok"
                                    :kontak-baris1="kontakPengaduanBaris1"
                                    :kontak-baris2="kontakPengaduanBaris2"
                                    :kontak-baris3="kontakPengaduanBaris3"
                                    :kontak-baris4="kontakPengaduanBaris4"
                                    :custom-colors="template01Colors"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Pilihan Waktu Batas Makan untuk Download (Khusus saat Gunakan Waktu & Waktu > 1) -->
        <Teleport to="body">
            <div
                v-if="showWaktuDownloadModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="label-waktu-download-title"
                @keydown.esc="showWaktuDownloadModal = false"
                class="fixed inset-0 z-[99998] bg-slate-950/75 flex items-center justify-center p-2.5 sm:p-4 overflow-y-auto"
            >
                <div
                    class="bg-white rounded-3xl p-4 sm:p-6 max-w-lg w-full max-h-[92dvh] flex flex-col gap-3.5 shadow-lg border border-slate-200 overflow-hidden my-auto"
                >
                    <!-- Header Modal -->
                    <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100 shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="h-9 w-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shadow-2xs">
                                <Clock class="h-5 w-5" />
                            </div>
                            <div>
                                <h3 id="label-waktu-download-title" class="font-black text-sm text-slate-900 leading-tight">
                                    {{
                                        hasMultipleMenusInDownload && hasMultipleWaktusInDownload
                                            ? "Pilih Menu & Waktu Batas Makan"
                                            : hasMultipleMenusInDownload
                                              ? "Pilih Menu Label untuk Diunduh"
                                              : "Pilih Waktu Batas Makan"
                                    }}
                                </h3>
                                <p class="text-[11px] text-slate-600 mt-0.5">
                                    <template v-if="hasMultipleMenusInDownload && hasMultipleWaktusInDownload">
                                        Terdapat {{ downloadCategoriesList.length }} kategori ({{ woMenusList.length }} menu & beberapa waktu batas makan) pada kelompok terpilih
                                    </template>
                                    <template v-else-if="hasMultipleMenusInDownload">
                                        Terdapat {{ woMenusList.length }} menu berbeda pada Work Order ini (file dipisah M1, M2, dst.)
                                    </template>
                                    <template v-else>
                                        Terdapat {{ distinctWaktuList.length }} waktu berbeda pada kelompok sasaran terpilih
                                    </template>
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="showWaktuDownloadModal = false"
                            aria-label="Tutup modal pilih waktu batas makan"
                            class="p-1.5 text-slate-600 hover:text-slate-900 rounded-lg hover:bg-slate-100 transition-colors cursor-pointer"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <!-- Petunjuk / Keterangan -->
                    <div class="p-3 bg-amber-50/70 border border-amber-200/80 rounded-2xl text-xs text-amber-950 space-y-1 shrink-0">
                        <p class="font-bold flex items-center gap-1.5">
                            <Layers class="h-3.5 w-3.5 text-amber-700" />
                            <span>
                                {{
                                    hasMultipleMenusInDownload
                                        ? "Silakan pilih menu/kategori yang ingin diunduh terlebih dahulu:"
                                        : "Silakan tentukan waktu yang ingin diunduh terlebih dahulu:"
                                }}
                            </span>
                        </p>
                        <p class="text-[11px] text-amber-800 leading-relaxed">
                            <template v-if="isPendingA4GridFormat">
                                Format aktif: <strong>Lembar A4 (9 Label/Halaman)</strong>. Setiap 1 lembar A4 berisi maksimal 9 label, sehingga jumlah lembar PDF jauh lebih ringkas daripada total porsi.
                            </template>
                            <template v-else>
                                File PDF akan otomatis dipisahkan dan diberi nama spesifik sesuai kategori yang Anda pilih.
                            </template>
                        </p>
                    </div>

                    <!-- List Pilihan Kategori (Menu x Waktu) -->
                    <div class="space-y-2.5 flex-1 min-h-0 overflow-y-auto pr-0.5">
                        <div
                            v-for="cat in downloadCategoriesList"
                            :key="cat.key"
                            class="p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white hover:border-primary/50 transition-all space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span
                                        v-if="cat.menuCode"
                                        class="px-2.5 py-1 rounded-xl text-xs font-black bg-blue-600 text-white shadow-2xs flex items-center gap-1"
                                        :title="cat.menuName"
                                    >
                                        <span>{{ cat.menuCode }}</span>
                                        <span class="font-semibold opacity-90 max-w-[160px] truncate">{{ cat.menuName.replace(/^Menu \d+:\s*/, '') }}</span>
                                    </span>
                                    <span
                                        v-if="cat.jam"
                                        class="px-2.5 py-1 rounded-xl text-xs font-black bg-amber-700 text-white shadow-2xs flex items-center gap-1"
                                    >
                                        <Clock class="h-3.5 w-3.5" />
                                        <span>Waktu {{ cat.jam }} WITA</span>
                                    </span>
                                    <span v-if="isPendingA4GridFormat" class="text-xs font-extrabold text-slate-800">
                                        {{ getModalSheetCountForWaktu(cat) }} Lembar A4
                                        <span class="text-[11px] font-semibold text-slate-600">
                                            ({{ getModalLabelCountForWaktu(cat) }} label &bull; 9/lembar)
                                        </span>
                                    </span>
                                    <span v-else class="text-xs font-extrabold text-slate-700">
                                        {{ cat.totalLabel }} Label
                                    </span>
                                </div>
                                <span class="text-[10.5px] font-bold text-slate-600">
                                    {{ cat.kelompokList.length }} Kelompok PM
                                </span>
                            </div>

                            <!-- Daftar Kelompok PM untuk Kategori Ini -->
                            <div class="text-[11px] text-slate-600 leading-snug">
                                <span class="font-semibold text-slate-600">Kelompok:</span>
                                <span class="ml-1 text-slate-700 font-medium">
                                    {{ cat.kelompokList.slice(0, 3).join(', ') }}{{ cat.kelompokList.length > 3 ? ` +${cat.kelompokList.length - 3} lainnya` : '' }}
                                </span>
                            </div>

                            <!-- Preview Nama File Sesuai Penamaan Baru -->
                            <div class="p-2 bg-slate-100/80 rounded-xl font-mono text-[10.5px] text-slate-700 flex items-center gap-1.5 truncate border border-slate-200/60">
                                <FileText class="h-3 w-3 text-slate-600 shrink-0" />
                                <span class="truncate" :title="getPreviewFilenameForJam(cat.jam, cat.menuCode)">
                                    {{ getPreviewFilenameForJam(cat.jam, cat.menuCode) }}
                                </span>
                            </div>

                            <!-- Tombol Download Kategori Ini -->
                            <Button
                                type="button"
                                @click="downloadSpecificCategory(cat)"
                                className="w-full min-h-9 h-auto py-2 px-3 bg-primary hover:bg-primary/90 text-white font-bold text-xs rounded-xl shadow-2xs flex items-center justify-center gap-1.5 cursor-pointer whitespace-normal text-center"
                            >
                                <Download class="h-3.5 w-3.5" />
                                <span v-if="isPendingA4GridFormat">
                                    Download {{ [cat.menuCode, cat.jam ? `Waktu ${cat.jam}` : ''].filter(Boolean).join(' • ') }} ({{ getModalSheetCountForWaktu(cat) }} Lembar A4)
                                </span>
                                <span v-else>
                                    Download {{ [cat.menuCode, cat.jam ? `Waktu ${cat.jam}` : ''].filter(Boolean).join(' • ') }} ({{ cat.totalLabel }} Label)
                                </span>
                            </Button>
                        </div>
                    </div>

                    <!-- Pilihan Alternatif: Download Semua Sekaligus -->
                    <div class="pt-2.5 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2 shrink-0">
                        <Button
                            type="button"
                            variant="outline"
                            @click="downloadAllWaktuCombined()"
                            className="w-full sm:w-auto min-h-9 h-auto py-2 px-3 justify-center whitespace-normal text-center text-xs font-bold text-slate-700 border-slate-300 hover:bg-slate-100 rounded-xl cursor-pointer"
                            title="Download seluruh label dari semua kategori sekaligus ke dalam satu file PDF"
                        >
                            <span v-if="isPendingA4GridFormat">
                                Download Semua ({{ totalCombinedLembarA4 }} Lembar A4)
                            </span>
                            <span v-else>
                                Download Semua ({{ expandedPrintableItems.length }} Label)
                            </span>
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="showWaktuDownloadModal = false"
                            className="w-full sm:w-auto h-9 justify-center text-xs font-bold text-slate-500 hover:text-slate-800 cursor-pointer"
                        >
                            Tutup
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Download Progress Modal -->
        <Teleport to="body">
            <div
                v-if="isDownloading"
                role="dialog"
                aria-modal="true"
                aria-label="Proses pembuatan file PDF label"
                class="fixed inset-0 z-[99999] bg-slate-950/75 flex items-center justify-center p-3 sm:p-4 overflow-y-auto"
            >
                <div
                    class="bg-white rounded-3xl p-5 sm:p-7 max-w-md w-full max-h-[90dvh] overflow-y-auto shadow-lg border border-slate-200 text-center space-y-4 my-auto"
                >
                    <div
                        class="h-14 w-14 rounded-2xl mx-auto flex items-center justify-center transition-all shadow-xs"
                        :class="
                            downloadSuccess
                                ? 'bg-emerald-100 text-emerald-600'
                                : downloadError
                                  ? 'bg-rose-100 text-rose-600'
                                  : 'bg-primary/10 text-primary'
                        "
                    >
                        <CheckCircle2 v-if="downloadSuccess" class="h-8 w-8" />
                        <AlertCircle
                            v-else-if="downloadError"
                            class="h-8 w-8"
                        />
                        <Loader2 v-else class="h-8 w-8 animate-spin" />
                    </div>

                    <div>
                        <h4
                            class="text-base font-bold text-slate-900 tracking-tight"
                        >
                            {{
                                downloadSuccess
                                    ? downloadType === "print"
                                        ? "File PDF Siap!"
                                        : "File PDF Berhasil Dibuat!"
                                    : downloadError
                                      ? "Gagal Memproses"
                                      : downloadType === "print"
                                        ? "Menyiapkan Dialog Cetak..."
                                        : downloadType === "single"
                                          ? "Membuat PDF Label Tunggal..."
                                          : downloadType === "custom"
                                            ? `Membuat PDF Lembar A4 (${customLabelCount} Label)...`
                                            : "Membuat PDF Lembar A4 (9 Label / Halaman)..."
                            }}
                        </h4>
                        <p
                            :class="[
                                'text-xs text-slate-500 mt-1 break-words leading-relaxed',
                                downloadError ? 'whitespace-normal' : 'line-clamp-2',
                            ]"
                        >
                            {{
                                downloadError
                                    ? downloadError
                                    : downloadProgress.message ||
                                      "Sedang memproses dokumen label..."
                            }}
                        </p>
                    </div>

                    <!-- Progress Bar & Metrics -->
                    <div v-if="!downloadError" class="space-y-2 pt-1">
                        <div
                            class="w-full h-3 bg-slate-100 rounded-full overflow-hidden border border-slate-200 p-0.5"
                        >
                            <div
                                class="h-full transition-all duration-200 rounded-full"
                                :class="
                                    downloadSuccess
                                        ? 'bg-emerald-500'
                                        : 'bg-primary'
                                "
                                :style="{
                                    width: `${downloadProgress.percentage}%`,
                                }"
                            ></div>
                        </div>

                        <div
                            class="flex items-center justify-between text-[11px] font-mono font-bold text-slate-600 px-1"
                        >
                            <span v-if="downloadProgress.phase === 'template'">
                                {{ downloadProgress.current }} dari
                                {{ downloadProgress.total }} Desain Label
                                <span
                                    class="text-slate-400 font-sans font-normal"
                                >
                                    (Render Desain)</span
                                >
                            </span>
                            <span
                                v-else-if="
                                    downloadType === 'a4' ||
                                    downloadType === 'custom'
                                "
                            >
                                Hal. {{ downloadProgress.currentPage || 1 }} dari
                                {{ downloadProgress.totalPages || 1 }} Lembar A4
                                <span
                                    class="text-slate-400 font-sans font-normal"
                                >
                                    ({{ downloadProgress.current }}/{{
                                        downloadProgress.total
                                    }}
                                    label)</span
                                >
                            </span>
                            <span v-else>
                                {{ downloadProgress.current }} dari
                                {{ downloadProgress.total }} Label
                                <span
                                    v-if="
                                        (downloadType === 'single' ||
                                            downloadType === 'print') &&
                                        downloadProgress.totalPages > 1
                                    "
                                    class="text-slate-400 font-sans font-normal"
                                >
                                    ({{ downloadProgress.totalPages }} Lembar)
                                </span>
                            </span>
                            <span class="text-primary font-black"
                                >{{ downloadProgress.percentage }}%</span
                            >
                        </div>

                        <!-- ETA & Speed Badges -->
                        <div
                            v-if="
                                !downloadSuccess &&
                                (downloadProgress.etaText ||
                                    downloadProgress.speedText)
                            "
                            class="flex items-center justify-center gap-2 pt-1 flex-wrap"
                        >
                            <div
                                v-if="downloadProgress.etaText"
                                class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-50 border border-amber-200 rounded-lg text-[11px] font-bold text-amber-800"
                            >
                                <Clock
                                    class="h-3.5 w-3.5 text-amber-600"
                                />
                                <span>{{ downloadProgress.etaText }}</span>
                            </div>

                            <div
                                v-if="downloadProgress.speedText"
                                class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 border border-blue-200 rounded-lg text-[11px] font-bold text-blue-800"
                            >
                                <Clock
                                    class="h-3.5 w-3.5 text-blue-600"
                                />
                                <span>{{ downloadProgress.speedText }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Aksi Modal (Batal saat proses / Tutup jika error) -->
                    <div
                        v-if="!downloadSuccess && !downloadError"
                        class="pt-2 flex justify-center"
                    >
                        <button
                            type="button"
                            @click="cancelDownloadProcess"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-100 hover:bg-rose-50 text-slate-600 hover:text-rose-700 border border-slate-200 hover:border-rose-200 font-bold text-xs transition-all cursor-pointer shadow-2xs active:scale-95"
                            title="Hentikan dan batalkan proses render / download"
                        >
                            <X class="h-3.5 w-3.5" />
                            <span>Batalkan Proses</span>
                        </button>
                    </div>

                    <div v-if="downloadError" class="pt-2">
                        <button
                            type="button"
                            @click="isDownloading = false"
                            class="px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-extrabold text-xs transition-colors cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Reset Konfigurasi Label -->
        <Teleport to="body">
            <div
                v-if="showResetConfirmModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="reset-label-confirm-title"
                @keydown.esc="showResetConfirmModal = false"
                @click.self="showResetConfirmModal = false"
                class="fixed inset-0 z-[99998] bg-slate-950/75 flex items-center justify-center p-4"
            >
                <div class="bg-white rounded-2xl p-5 max-w-md w-full shadow-lg border border-slate-200 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="p-2 rounded-xl bg-amber-100 text-amber-700 shrink-0">
                            <RotateCcw class="h-5 w-5" />
                        </div>
                        <div>
                            <h3 id="reset-label-confirm-title" class="text-sm font-extrabold text-slate-900">
                                Reset Konfigurasi Label?
                            </h3>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                Apakah Anda yakin ingin mengembalikan semua konfigurasi dan isian label ke kondisi awal / default?
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showResetConfirmModal = false"
                            class="w-full sm:w-auto px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-bold hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="confirmResetLabelToDefault"
                            class="w-full sm:w-auto px-4 py-2 rounded-xl bg-amber-700 hover:bg-amber-800 text-white text-xs font-bold cursor-pointer"
                        >
                            Ya, Reset Awal
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Sandbox Render Container for High-Speed PDF Generation -->
        <div
            style="
                position: fixed;
                left: -9999px;
                top: 0;
                width: 555px;
                min-width: 555px;
                max-width: 555px;
                height: 370px;
                min-height: 370px;
                max-height: 370px;
                pointer-events: none;
                overflow: hidden;
                z-index: -99999;
                background: #ffffff;
            "
        >
            <div
                ref="sandboxCardRef"
                style="
                    width: 555px;
                    min-width: 555px;
                    max-width: 555px;
                    height: 370px;
                    min-height: 370px;
                    max-height: 370px;
                    background: white;
                "
            >
                <LabelCardItemTemplate02
                    v-if="selectedTemplateId === 'template-02'"
                    :unit-sppg="unitSppg"
                    :nama-sppg="namaSppg"
                    :zona-waktu="zonaWaktu"
                    :tinggi-isolasi-cm="tinggiIsolasiCm"
                    :tanggal-produksi="tanggalProduksi"
                    :jam-produksi="jamProduksi"
                    :tampilkan-jam-produksi="gunakanJamProduksi"
                    :tanggal-expired="tanggalExpired"
                    :jam-expired="sandboxParams.jamExpired || jamExpired"
                    :tampilkan-jam-expired="sandboxParams.tampilkanJamExpired !== undefined ? sandboxParams.tampilkanJamExpired : gunakanJamExpired"
                    :waktu-maksimal="sandboxParams.waktuMaksimal || waktuMaksimal"
                    :teks-larangan-header="teksLaranganHeader"
                    :teks-larangan-sub="teksLaranganSub"
                    :tipe-label="sandboxParams.tipeLabel"
                    :sub-tipe-tambahan="sandboxParams.subTipeTambahan || (sandboxParams.tipeLabel === 'tambahan' ? selectedSubTambahan : '')"
                    :jenis-alergi="sandboxParams.jenisAlergi"
                    :tag-alergi="sandboxParams.tagAlergi"
                    :menu-items="sandboxParams.menuItems"
                    :gizi-data="sandboxParams.giziData"
                    :harga-items="hargaItems"
                    :kelompok="sandboxParams.kelompok"
                    :kontak-baris1="kontakPengaduanBaris1"
                    :kontak-baris2="kontakPengaduanBaris2"
                    :kontak-baris3="kontakPengaduanBaris3"
                    :kontak-baris4="kontakPengaduanBaris4"
                    :custom-colors="template02Colors"
                />
                <LabelCardItem
                    v-else
                    :key="`${sandboxParams.kelompok?.id || '0'}_${sandboxParams.tipeLabel}_${sandboxParams.subTipeTambahan || ''}_${sandboxParams.jenisAlergi}_${sandboxParams.tagAlergi}_${(sandboxParams.menuItems || []).join('|')}_${sandboxParams.giziData?.energi_pb || ''}_${sandboxParams.giziData?.energi_pk || ''}`"
                    :unit-sppg="unitSppg"
                    :nama-sppg="namaSppg"
                    :zona-waktu="zonaWaktu"
                    :tinggi-isolasi-cm="tinggiIsolasiCm"
                    :tanggal-produksi="tanggalProduksi"
                    :jam-produksi="jamProduksi"
                    :tampilkan-jam-produksi="gunakanJamProduksi"
                    :tanggal-expired="tanggalExpired"
                    :jam-expired="sandboxParams.jamExpired || jamExpired"
                    :tampilkan-jam-expired="sandboxParams.tampilkanJamExpired !== undefined ? sandboxParams.tampilkanJamExpired : gunakanJamExpired"
                    :waktu-maksimal="sandboxParams.waktuMaksimal || waktuMaksimal"
                    :teks-larangan-header="teksLaranganHeader"
                    :teks-larangan-sub="teksLaranganSub"
                    :tipe-label="sandboxParams.tipeLabel"
                    :sub-tipe-tambahan="sandboxParams.subTipeTambahan || (sandboxParams.tipeLabel === 'tambahan' ? selectedSubTambahan : '')"
                    :jenis-alergi="sandboxParams.jenisAlergi"
                    :tag-alergi="sandboxParams.tagAlergi"
                    :menu-items="sandboxParams.menuItems"
                    :gizi-data="sandboxParams.giziData"
                    :harga-items="hargaItems"
                    :kelompok="sandboxParams.kelompok"
                    :kontak-baris1="kontakPengaduanBaris1"
                    :kontak-baris2="kontakPengaduanBaris2"
                    :kontak-baris3="kontakPengaduanBaris3"
                    :kontak-baris4="kontakPengaduanBaris4"
                    :custom-colors="template01Colors"
                />
            </div>
        </div>
    </div>
</template>
