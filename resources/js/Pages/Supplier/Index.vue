<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from "vue";
import { Deferred, Head, useForm, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import DataMasterSkeleton from "@/Components/Skeletons/DataMasterSkeleton.vue";
import MasterEffectiveDateBox from "@/Components/MasterEffectiveDateBox.vue";
import MasterHistoryTimelineModal from "@/Components/MasterHistoryTimelineModal.vue";
import MasterAsOfDateBar from "@/Components/MasterAsOfDateBar.vue";
import {
    Store,
    Plus,
    Pencil,
    Trash2,
    Search,
    Building2,
    Phone,
    User,
    MapPin,
    X,
    Check,
    AlertCircle,
    AlertTriangle,
    CheckCircle2,
    Boxes,
    RotateCcw,
    Briefcase,
    Loader2,
    History,
    Power,
    FileText,
    UploadCloud,
    ExternalLink,
    Download,
    Upload,
    FileSpreadsheet,
    Info,
} from "lucide-vue-next";
import {
    getProvinces,
    getRegencies,
    getDistricts,
    getVillages,
} from "@/Services/wilayah";
import {
    compressPdfToMaxBytes,
    SUPPLIER_MAX_PDF_BYTES,
    formatBytesReadable,
} from "@/Services/fileCompressionHelper";

// ─── Props ────────────────────────────────────────────────────────────────────
const props = defineProps({
    suppliers: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    historyDates: { type: Object, default: () => ({}) },
    unitSppg: { type: Object, default: null },
    asOfDate: { type: String, default: null },
});

function todayIso() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, "0");
    const d = String(now.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

function handleAsOfDateChange(tgl) {
    router.get(
        route("supplier.index"),
        tgl ? { tanggal: tgl } : {},
        { preserveState: true, preserveScroll: true }
    );
}

const historyModalTarget = ref(null);
const togglingSupplierId = ref(null);

function openHistoryModal(supplier) {
    historyModalTarget.value = supplier;
}
function toggleSupplierStatus(supplier) {
    if (togglingSupplierId.value) return;
    togglingSupplierId.value = supplier.id;
    router.patch(
        route("supplier.toggle-status", supplier.id),
        { berlaku_mulai: todayIso() },
        {
            preserveScroll: true,
            onFinish: () => {
                togglingSupplierId.value = null;
            },
        },
    );
}

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const flash = computed(() => page.props.flash ?? {});

// ─── Helper Pembersihan Nama Kabupaten / Kota ─────────────────────────────────
function cleanKabupatenName(name) {
    if (!name) return "";
    return name.replace(/^(Kabupaten|Kab\.|Kota)\s+/i, "").trim();
}

// ─── Filter & Search State ───────────────────────────────────────────────────
const searchQuery = ref("");
const selectedJenis = ref("all");
const selectedKomoditasFilter = ref("all");
const selectedStatusFilter = ref("all");

const jenisOptions = [
    { value: "KDMP", label: "KDMP" },
    { value: "Koperasi", label: "Koperasi" },
    { value: "Bumdes", label: "BUMDes" },
    { value: "Bumdesma", label: "BUMDesma" },
    { value: "UMKM", label: "UMKM" },
    { value: "UD", label: "UD" },
    { value: "CV", label: "CV" },
    { value: "PT", label: "PT" },
    { value: "Lainnya", label: "Lainnya" },
];

const jenisColors = {
    KDMP: {
        bg: "bg-emerald-50 text-emerald-700 border-emerald-200",
        dot: "bg-emerald-500",
    },
    Koperasi: {
        bg: "bg-blue-50 text-blue-700 border-blue-200",
        dot: "bg-blue-500",
    },
    Bumdes: {
        bg: "bg-indigo-50 text-indigo-700 border-indigo-200",
        dot: "bg-indigo-500",
    },
    Bumdesma: {
        bg: "bg-violet-50 text-violet-700 border-violet-200",
        dot: "bg-violet-500",
    },
    UMKM: {
        bg: "bg-amber-50 text-amber-700 border-amber-200",
        dot: "bg-amber-500",
    },
    UD: { bg: "bg-sky-50 text-sky-700 border-sky-200", dot: "bg-sky-500" },
    CV: {
        bg: "bg-purple-50 text-purple-700 border-purple-200",
        dot: "bg-purple-500",
    },
    PT: { bg: "bg-teal-50 text-teal-700 border-teal-200", dot: "bg-teal-500" },
    Lainnya: {
        bg: "bg-slate-50 text-slate-700 border-slate-200",
        dot: "bg-slate-500",
    },
};

// Rekap list seluruh komoditas unik untuk filter
const allKomoditasList = computed(() => {
    const set = new Set();
    props.suppliers.forEach((s) => {
        if (Array.isArray(s.komoditas)) {
            s.komoditas.forEach((k) => {
                if (k && String(k).trim()) {
                    set.add(String(k).trim());
                }
            });
        }
    });
    return Array.from(set).sort();
});

// ─── Kelengkapan Kolom Wajib Supplier ──────────────────────────────────────────
const REQUIRED_SUPPLIER_FIELDS = [
    { key: "jenis_supplier", label: "Jenis Supplier" },
    { key: "nama_usaha", label: "Nama Usaha" },
    { key: "nib", label: "NIB" },
    { key: "nib_file_uuid", label: "File PDF NIB" },
    { key: "nama_sesuai_nib", label: "Nama Sesuai NIB" },
    { key: "npwp", label: "NPWP" },
    { key: "npwp_file_uuid", label: "File PDF NPWP" },
    { key: "nama_bank", label: "Bank" },
    { key: "nomor_rekening", label: "No. Rekening" },
    { key: "nama_pemilik_rekening", label: "Pemilik Rekening" },
];

function getMissingSupplierFields(sup) {
    if (!sup) return [];
    return REQUIRED_SUPPLIER_FIELDS.filter(
        (item) => !String(sup[item.key] ?? "").trim(),
    ).map((item) => item.label);
}

const incompleteSuppliers = computed(() =>
    (props.suppliers || []).filter(
        (sup) => getMissingSupplierFields(sup).length > 0,
    ),
);

const isSupplierEmpty = computed(
    () => !props.suppliers || props.suppliers.length === 0,
);

// Filtered Suppliers
const filteredSuppliers = computed(() => {
    return props.suppliers.filter((s) => {
        const query = searchQuery.value.toLowerCase().trim();
        const matchesQuery =
            !query ||
            (s.nama_usaha && s.nama_usaha.toLowerCase().includes(query)) ||
            (s.nama_pemilik && s.nama_pemilik.toLowerCase().includes(query)) ||
            (s.no_telp && s.no_telp.toLowerCase().includes(query)) ||
            (s.nib && s.nib.toLowerCase().includes(query)) ||
            (s.nama_sesuai_nib &&
                s.nama_sesuai_nib.toLowerCase().includes(query)) ||
            (s.npwp && s.npwp.toLowerCase().includes(query)) ||
            (s.nama_bank && s.nama_bank.toLowerCase().includes(query)) ||
            (s.nomor_rekening &&
                s.nomor_rekening.toLowerCase().includes(query)) ||
            (s.nama_pemilik_rekening &&
                s.nama_pemilik_rekening.toLowerCase().includes(query)) ||
            (s.kabupaten && s.kabupaten.toLowerCase().includes(query)) ||
            (s.kecamatan && s.kecamatan.toLowerCase().includes(query)) ||
            (s.kelurahan && s.kelurahan.toLowerCase().includes(query)) ||
            (s.alamat_lengkap &&
                s.alamat_lengkap.toLowerCase().includes(query)) ||
            (Array.isArray(s.komoditas) &&
                s.komoditas.some((k) =>
                    String(k).toLowerCase().includes(query),
                ));

        const matchesJenis =
            selectedJenis.value === "all" ||
            s.jenis_supplier === selectedJenis.value;

        const matchesKomoditas =
            selectedKomoditasFilter.value === "all" ||
            (Array.isArray(s.komoditas) &&
                s.komoditas.includes(selectedKomoditasFilter.value));

        const isAktif = s.is_aktif !== false && s.is_aktif !== 0;
        const isIncomplete = getMissingSupplierFields(s).length > 0;
        const matchesStatus =
            selectedStatusFilter.value === "all" ||
            (selectedStatusFilter.value === "aktif" && isAktif) ||
            (selectedStatusFilter.value === "nonaktif" && !isAktif) ||
            (selectedStatusFilter.value === "incomplete" && isIncomplete);

        return matchesQuery && matchesJenis && matchesKomoditas && matchesStatus;
    });
});

// ─── Wilayah Cascade State for Modal Form ─────────────────────────────────────
const provinces = ref([]);
const regencies = ref([]);
const districts = ref([]);
const villages = ref([]);

const isLoadingProvinces = ref(false);
const isLoadingRegencies = ref(false);
const isLoadingDistricts = ref(false);
const isLoadingVillages = ref(false);

const selectedProvinceCode = ref("");
const selectedRegencyCode = ref("");
const selectedDistrictCode = ref("");
const selectedVillageCode = ref("");

// Quick suggestions for komoditas
const komoditasSuggestions = [
    "Beras Premium",
    "Daging Ayam Segar",
    "Daging Sapi",
    "Telur Ayam Ras",
    "Sayuran Hijau",
    "Wortel & Kentang",
    "Buah-buahan Segar",
    "Ikan Segar",
    "Tempe & Tahu",
    "Susu Murni / UHT",
    "Bumbu Dapur",
    "Minyak Goreng",
    "Gas LPG",
    "Packaging / Kotak Makan",
];

// ─── Preset Pilihan Bank ──────────────────────────────────────────────────────
const listOpsiBank = [
    "BNI",
    "BRI",
    "BCA",
    "Mandiri",
    "BSI",
    "BTN",
    "BPD Bali",
    "CIMB Niaga",
    "Danamon",
    "Permata",
    "Lainnya",
];
const knownBankNames = listOpsiBank.filter((b) => b !== "Lainnya");

// ─── Modal Form State (Tambah / Edit) ─────────────────────────────────────────
const isModalOpen = ref(false);
const isEditing = ref(false);
const editingId = ref(null);
const currentKomoditasInput = ref("");
const rawPhone = ref("");
const selectedBankOption = ref("");
const customBankName = ref("");
const clientErrors = ref({});
const modalBodyRef = ref(null);
const existingNibFile = ref(null);
const existingNpwpFile = ref(null);
const nibFileInputRef = ref(null);
const npwpFileInputRef = ref(null);
const MAX_LEGAL_PDF_BYTES = SUPPLIER_MAX_PDF_BYTES; // 1 MB
const oversizedPdfOffer = ref({ nib_file: null, npwp_file: null });
const compressingPdfState = ref({
    nib_file: { active: false, label: "" },
    npwp_file: { active: false, label: "" },
});

const form = useForm({
    is_aktif: true,
    jenis_supplier: "",
    nama_usaha: "",
    nama_pemilik: "",
    no_telp: "",
    nib: "",
    nib_file: null,
    nama_sesuai_nib: "",
    npwp: "",
    npwp_file: null,
    nama_bank: "",
    nomor_rekening: "",
    nama_pemilik_rekening: "",
    komoditas: [],
    provinsi: "",
    kabupaten: "",
    kecamatan: "",
    kelurahan: "",
    alamat_lengkap: "",
    kode_pos: "",
    history_mode: "versioned",
    berlaku_mulai: todayIso(),
    alasan_perubahan: "",
});

function clearFieldError(field) {
    if (clientErrors.value[field]) {
        const next = { ...clientErrors.value };
        delete next[field];
        clientErrors.value = next;
    }
    if (form.errors[field]) {
        form.clearErrors(field);
    }
}

function getFieldError(field) {
    return clientErrors.value[field] || form.errors[field] || "";
}

function onSelectBankOptionChange() {
    if (selectedBankOption.value === "Lainnya") {
        form.nama_bank = customBankName.value.trim();
    } else {
        form.nama_bank = selectedBankOption.value;
        customBankName.value = "";
    }
    clearFieldError("nama_bank");
}

function onCustomBankInput(e) {
    customBankName.value = e.target.value;
    form.nama_bank = customBankName.value.trim();
    clearFieldError("nama_bank");
}

function handleNumericFieldInput(field, e) {
    const cleaned = String(e.target.value || "").replace(/\D/g, "");
    form[field] = cleaned;
    e.target.value = cleaned;
    clearFieldError(field);
}

// Phone Handler
function handlePhoneInput(e) {
    let val = e.target.value.replace(/\D/g, "");
    if (val.startsWith("62")) {
        val = val.substring(2);
    }
    if (val.startsWith("0")) {
        val = val.substring(1);
    }
    rawPhone.value = val;
    e.target.value = val;
    form.no_telp = val ? `62${val}` : "";
    clearFieldError("no_telp");
}

// Inisialisasi Wilayah
onMounted(async () => {
    isLoadingProvinces.value = true;
    try {
        provinces.value = await getProvinces();
    } catch {
        provinces.value = [];
    } finally {
        isLoadingProvinces.value = false;
    }
});

// Wilayah Handlers
async function onProvinceChange(provName) {
    form.provinsi = provName;
    form.kabupaten = "";
    form.kecamatan = "";
    form.kelurahan = "";
    regencies.value = [];
    districts.value = [];
    villages.value = [];

    if (!provName) return;

    const found = provinces.value.find((p) => p.name === provName);
    if (found) {
        selectedProvinceCode.value = found.code;
        isLoadingRegencies.value = true;
        try {
            const rawReg = await getRegencies(found.code);
            // Bersihkan nama kabupaten / kota (hilangkan kata "Kabupaten" / "Kota")
            regencies.value = (rawReg || []).map((r) => ({
                ...r,
                displayName: cleanKabupatenName(r.name),
            }));
        } finally {
            isLoadingRegencies.value = false;
        }
    }
}

async function onRegencyChange(regCleanName) {
    form.kabupaten = regCleanName;
    form.kecamatan = "";
    form.kelurahan = "";
    districts.value = [];
    villages.value = [];

    if (!regCleanName) return;

    const found = regencies.value.find(
        (r) =>
            r.displayName === regCleanName ||
            cleanKabupatenName(r.name) === regCleanName ||
            r.name === regCleanName,
    );
    if (found) {
        selectedRegencyCode.value = found.code;
        isLoadingDistricts.value = true;
        try {
            districts.value = await getDistricts(found.code);
        } finally {
            isLoadingDistricts.value = false;
        }
    }
}

async function onDistrictChange(distName) {
    form.kecamatan = distName;
    form.kelurahan = "";
    villages.value = [];

    if (!distName) return;

    const found = districts.value.find((d) => d.name === distName);
    if (found) {
        selectedDistrictCode.value = found.code;
        isLoadingVillages.value = true;
        try {
            villages.value = await getVillages(found.code);
        } finally {
            isLoadingVillages.value = false;
        }
    }
}

function onVillageChange(vilName) {
    form.kelurahan = vilName;
}

// ─── Komoditas Tags Management ────────────────────────────────────────────────
function addKomoditas(item) {
    const val = (item || currentKomoditasInput.value).trim();
    if (val && !form.komoditas.includes(val)) {
        form.komoditas.push(val);
    }
    currentKomoditasInput.value = "";
}

function removeKomoditas(index) {
    form.komoditas.splice(index, 1);
}

// ─── Modal Openers ────────────────────────────────────────────────────────────
function openCreateModal() {
    isEditing.value = false;
    editingId.value = null;
    form.reset();
    form.clearErrors();
    clientErrors.value = {};
    rawPhone.value = "";
    currentKomoditasInput.value = "";
    selectedBankOption.value = "";
    customBankName.value = "";

    // Default semua field KOSONG 100%
    form.is_aktif = true;
    form.jenis_supplier = "";
    form.nama_usaha = "";
    form.nama_pemilik = "";
    form.no_telp = "";
    form.nib = "";
    form.nib_file = null;
    form.nama_sesuai_nib = "";
    form.npwp = "";
    form.npwp_file = null;
    existingNibFile.value = null;
    existingNpwpFile.value = null;
    oversizedPdfOffer.value = { nib_file: null, npwp_file: null };
    compressingPdfState.value = {
        nib_file: { active: false, label: "" },
        npwp_file: { active: false, label: "" },
    };
    if (nibFileInputRef.value) nibFileInputRef.value.value = "";
    if (npwpFileInputRef.value) npwpFileInputRef.value.value = "";
    form.nama_bank = "";
    form.nomor_rekening = "";
    form.nama_pemilik_rekening = "";
    form.komoditas = [];
    form.provinsi = "";
    form.kabupaten = "";
    form.kecamatan = "";
    form.kelurahan = "";
    form.alamat_lengkap = "";
    form.kode_pos = "";
    form.history_mode = "versioned";
    form.berlaku_mulai = todayIso();
    form.alasan_perubahan = "";

    selectedProvinceCode.value = "";
    selectedRegencyCode.value = "";
    selectedDistrictCode.value = "";
    selectedVillageCode.value = "";

    regencies.value = [];
    districts.value = [];
    villages.value = [];

    isModalOpen.value = true;
}

async function openEditModal(supplier) {
    isEditing.value = true;
    editingId.value = supplier.id;
    form.clearErrors();
    clientErrors.value = {};

    form.is_aktif = supplier.is_aktif !== false && supplier.is_aktif !== 0;
    form.jenis_supplier = supplier.jenis_supplier || "KDMP";
    form.nama_usaha = supplier.nama_usaha || "";
    form.nama_pemilik = supplier.nama_pemilik || "";
    form.nib = supplier.nib || "";
    form.nib_file = null;
    form.nama_sesuai_nib = supplier.nama_sesuai_nib || "";
    form.npwp = supplier.npwp || "";
    form.npwp_file = null;
    existingNibFile.value =
        supplier.nib_file ||
        (supplier.nib_file_uuid
            ? {
                  uuid: supplier.nib_file_uuid,
                  original_name: "Dokumen_NIB.pdf",
                  stream_url: route("files.stream", supplier.nib_file_uuid),
              }
            : null);
    existingNpwpFile.value =
        supplier.npwp_file ||
        (supplier.npwp_file_uuid
            ? {
                  uuid: supplier.npwp_file_uuid,
                  original_name: "Dokumen_NPWP.pdf",
                  stream_url: route("files.stream", supplier.npwp_file_uuid),
              }
            : null);
    oversizedPdfOffer.value = { nib_file: null, npwp_file: null };
    compressingPdfState.value = {
        nib_file: { active: false, label: "" },
        npwp_file: { active: false, label: "" },
    };
    if (nibFileInputRef.value) nibFileInputRef.value.value = "";
    if (npwpFileInputRef.value) npwpFileInputRef.value.value = "";
    form.nomor_rekening = supplier.nomor_rekening || "";
    form.nama_pemilik_rekening = supplier.nama_pemilik_rekening || "";

    const rawBank = String(supplier.nama_bank || "").trim();
    const cleanBank = rawBank.replace(/^Bank\s+/i, "").trim();
    if (!cleanBank) {
        selectedBankOption.value = "";
        customBankName.value = "";
        form.nama_bank = "";
    } else if (knownBankNames.includes(cleanBank)) {
        selectedBankOption.value = cleanBank;
        customBankName.value = "";
        form.nama_bank = cleanBank;
    } else {
        selectedBankOption.value = "Lainnya";
        customBankName.value = rawBank;
        form.nama_bank = rawBank;
    }

    form.komoditas = Array.isArray(supplier.komoditas)
        ? [...supplier.komoditas]
        : [];
    form.provinsi = supplier.provinsi || "";
    form.kabupaten = cleanKabupatenName(supplier.kabupaten || "");
    form.kecamatan = supplier.kecamatan || "";
    form.kelurahan = supplier.kelurahan || "";
    form.alamat_lengkap = supplier.alamat_lengkap || "";
    form.kode_pos = supplier.kode_pos || "";
    form.history_mode = "versioned";
    form.berlaku_mulai = todayIso();
    form.alasan_perubahan = "";

    // Format phone untuk display
    let p = String(supplier.no_telp || "").replace(/\D/g, "");
    if (p.startsWith("62")) p = p.substring(2);
    else if (p.startsWith("0")) p = p.substring(1);
    rawPhone.value = p;
    form.no_telp = p ? `62${p}` : "";

    // Load cascade wilayah jika ada data
    if (form.provinsi) {
        const prov = provinces.value.find((pr) => pr.name === form.provinsi);
        if (prov) {
            selectedProvinceCode.value = prov.code;
            isLoadingRegencies.value = true;
            try {
                const rawReg = await getRegencies(prov.code);
                regencies.value = (rawReg || []).map((r) => ({
                    ...r,
                    displayName: cleanKabupatenName(r.name),
                }));
            } finally {
                isLoadingRegencies.value = false;
            }

            if (form.kabupaten) {
                const reg = regencies.value.find(
                    (r) =>
                        r.displayName === form.kabupaten ||
                        cleanKabupatenName(r.name) === form.kabupaten,
                );
                if (reg) {
                    selectedRegencyCode.value = reg.code;
                    isLoadingDistricts.value = true;
                    try {
                        districts.value = await getDistricts(reg.code);
                    } finally {
                        isLoadingDistricts.value = false;
                    }

                    if (form.kecamatan) {
                        const dist = districts.value.find(
                            (d) => d.name === form.kecamatan,
                        );
                        if (dist) {
                            selectedDistrictCode.value = dist.code;
                            isLoadingVillages.value = true;
                            try {
                                villages.value = await getVillages(dist.code);
                            } finally {
                                isLoadingVillages.value = false;
                            }
                        }
                    }
                }
            }
        }
    }

    isModalOpen.value = true;
}

function closeModal() {
    isModalOpen.value = false;
    form.reset();
    form.clearErrors();
    clientErrors.value = {};
    rawPhone.value = "";
    selectedBankOption.value = "";
    customBankName.value = "";
}

function formatFileKb(bytes) {
    return formatBytesReadable(bytes);
}

function handleLegalPdfChange(field, event) {
    const file = event?.target?.files?.[0] || null;
    const label = field === "nib_file" ? "File PDF NIB" : "File PDF NPWP";

    if (!file) {
        form[field] = null;
        return;
    }

    const nameLower = String(file.name || "").toLowerCase();
    const isPdfMime = file.type === "application/pdf";
    const isPdfExt = nameLower.endsWith(".pdf");

    if (!isPdfMime && !isPdfExt) {
        form[field] = null;
        oversizedPdfOffer.value = { ...oversizedPdfOffer.value, [field]: null };
        if (event?.target) event.target.value = "";
        clientErrors.value = {
            ...clientErrors.value,
            [field]: `${label} harus berformat PDF (.pdf).`,
        };
        return;
    }

    if (file.size > MAX_LEGAL_PDF_BYTES) {
        form[field] = null;
        oversizedPdfOffer.value = {
            ...oversizedPdfOffer.value,
            [field]: {
                file,
                name: file.name,
                size: file.size,
                sizeText: formatBytesReadable(file.size),
            },
        };
        clearFieldError(field);
        return;
    }

    oversizedPdfOffer.value = { ...oversizedPdfOffer.value, [field]: null };
    form[field] = file;
    clearFieldError(field);
}

async function compressOfferedSupplierPdf(field) {
    const offer = oversizedPdfOffer.value?.[field];
    if (!offer?.file || compressingPdfState.value[field]?.active) return;

    compressingPdfState.value = {
        ...compressingPdfState.value,
        [field]: { active: true, label: "Memulai kompresi PDF..." },
    };
    clearFieldError(field);

    try {
        const res = await compressPdfToMaxBytes(
            offer.file,
            MAX_LEGAL_PDF_BYTES,
            (p) => {
                compressingPdfState.value = {
                    ...compressingPdfState.value,
                    [field]: {
                        active: true,
                        label: p.sampling
                            ? `Menghitung tingkat kompresi optimal (${p.presetIndex}/${p.totalPresets})...`
                            : `Mengompresi hal. ${p.page}/${p.totalPages} (tahap ${p.presetIndex}/${p.totalPresets})...`,
                    },
                };
            },
        );
        form[field] = res.file;
        oversizedPdfOffer.value = { ...oversizedPdfOffer.value, [field]: null };
    } catch (err) {
        clientErrors.value = {
            ...clientErrors.value,
            [field]: err?.message || "Gagal mengompresi PDF ke bawah 1 MB.",
        };
    } finally {
        compressingPdfState.value = {
            ...compressingPdfState.value,
            [field]: { active: false, label: "" },
        };
    }
}

function cancelSupplierPdfOffer(field) {
    oversizedPdfOffer.value = { ...oversizedPdfOffer.value, [field]: null };
    clearSelectedPdf(field);
}

function clearSelectedPdf(field) {
    form[field] = null;
    oversizedPdfOffer.value = { ...oversizedPdfOffer.value, [field]: null };
    if (field === "nib_file" && nibFileInputRef.value) {
        nibFileInputRef.value.value = "";
    }
    if (field === "npwp_file" && npwpFileInputRef.value) {
        npwpFileInputRef.value.value = "";
    }
}

function validateRequiredFields() {
    const errs = {};
    const digitsOnly = /^\d+$/;

    if (!String(form.jenis_supplier || "").trim()) {
        errs.jenis_supplier = "Jenis supplier wajib dipilih.";
    }
    if (!String(form.nama_usaha || "").trim()) {
        errs.nama_usaha = "Nama dagang toko / usaha wajib diisi.";
    }
    if (rawPhone.value && !digitsOnly.test(String(rawPhone.value).trim())) {
        errs.no_telp = "No. Telp / WhatsApp hanya boleh berisi angka.";
    }

    const nibVal = String(form.nib || "").trim();
    if (!nibVal) {
        errs.nib = "NIB wajib diisi.";
    } else if (!digitsOnly.test(nibVal)) {
        errs.nib = "NIB hanya boleh berisi angka.";
    }

    if (!form.nib_file && !(isEditing.value && existingNibFile.value?.uuid)) {
        errs.nib_file = oversizedPdfOffer.value?.nib_file
            ? "File PDF NIB masih melebihi 1 MB. Klik Kompres Otomatis terlebih dahulu."
            : "File PDF NIB (maks. 1 MB) wajib diunggah.";
    } else if (form.nib_file && form.nib_file.size > MAX_LEGAL_PDF_BYTES) {
        errs.nib_file = "Ukuran File PDF NIB maksimal 1 MB.";
    }

    if (!String(form.nama_sesuai_nib || "").trim()) {
        errs.nama_sesuai_nib = "Nama sesuai NIB wajib diisi.";
    }

    const npwpVal = String(form.npwp || "").trim();
    if (!npwpVal) {
        errs.npwp = "NPWP wajib diisi.";
    } else if (!digitsOnly.test(npwpVal)) {
        errs.npwp = "NPWP hanya boleh berisi angka.";
    }

    if (!form.npwp_file && !(isEditing.value && existingNpwpFile.value?.uuid)) {
        errs.npwp_file = oversizedPdfOffer.value?.npwp_file
            ? "File PDF NPWP masih melebihi 1 MB. Klik Kompres Otomatis terlebih dahulu."
            : "File PDF NPWP (maks. 1 MB) wajib diunggah.";
    } else if (form.npwp_file && form.npwp_file.size > MAX_LEGAL_PDF_BYTES) {
        errs.npwp_file = "Ukuran File PDF NPWP maksimal 1 MB.";
    }

    if (!String(form.nama_bank || "").trim()) {
        errs.nama_bank =
            selectedBankOption.value === "Lainnya"
                ? "Nama bank lainnya wajib diketik."
                : "Nama bank wajib dipilih.";
    }

    const rekVal = String(form.nomor_rekening || "").trim();
    if (!rekVal) {
        errs.nomor_rekening = "Nomor rekening wajib diisi.";
    } else if (!digitsOnly.test(rekVal)) {
        errs.nomor_rekening = "Nomor rekening hanya boleh berisi angka.";
    }

    if (!String(form.nama_pemilik_rekening || "").trim()) {
        errs.nama_pemilik_rekening = "Nama pemilik rekening wajib diisi.";
    }

    const kodePosVal = String(form.kode_pos || "").trim();
    if (kodePosVal && !digitsOnly.test(kodePosVal)) {
        errs.kode_pos = "Kode pos hanya boleh berisi angka.";
    }

    clientErrors.value = errs;
    return Object.keys(errs).length === 0;
}

function submitForm() {
    form.no_telp = rawPhone.value ? `62${rawPhone.value}` : "";
    if (selectedBankOption.value === "Lainnya") {
        form.nama_bank = customBankName.value.trim();
    }

    if (!validateRequiredFields()) {
        if (modalBodyRef.value) {
            modalBodyRef.value.scrollTo({ top: 0, behavior: "smooth" });
        }
        return;
    }

    if (isEditing.value) {
        form.transform((data) => ({
            ...data,
            _method: "put",
        })).post(route("supplier.update", editingId.value), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
            },
        });
    } else {
        form.transform((data) => data).post(route("supplier.store"), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
            },
        });
    }
}

// ─── Modal Delete Confirmation ───────────────────────────────────────────────
const isDeleteModalOpen = ref(false);
const supplierToDelete = ref(null);
const isDeleting = ref(false);

function confirmDelete(supplier) {
    supplierToDelete.value = supplier;
    isDeleteModalOpen.value = true;
}

function closeDeleteModal() {
    if (isDeleting.value) return;
    isDeleteModalOpen.value = false;
    supplierToDelete.value = null;
}

function submitDelete() {
    if (!supplierToDelete.value || isDeleting.value) return;
    isDeleting.value = true;
    router.delete(route("supplier.destroy", supplierToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            isDeleting.value = false;
            isDeleteModalOpen.value = false;
            supplierToDelete.value = null;
        },
        onError: () => {
            isDeleting.value = false;
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
}

// ─── Modal Import & Download Excel ───────────────────────────────────────────
const isImportModalOpen = ref(false);
const importFileInputRef = ref(null);
const importClientError = ref("");

const importForm = useForm({
    file: null,
    mode: "upsert",
    berlaku_mulai: todayIso(),
    alasan_perubahan: "",
});

const exportExcelUrl = computed(() =>
    route("supplier.export-excel", props.asOfDate ? { tanggal: props.asOfDate } : {}),
);

const templateExcelUrl = computed(() => route("supplier.template-excel"));

function openImportModal() {
    importClientError.value = "";
    importForm.reset();
    importForm.clearErrors();
    importForm.mode = "upsert";
    importForm.berlaku_mulai = todayIso();
    importForm.alasan_perubahan = "";
    if (importFileInputRef.value) {
        importFileInputRef.value.value = "";
    }
    isImportModalOpen.value = true;
}

function closeImportModal() {
    if (importForm.processing) return;
    isImportModalOpen.value = false;
    importClientError.value = "";
}

function handleImportFileChange(e) {
    importClientError.value = "";
    importForm.clearErrors("file");
    const file = e.target?.files?.[0] || null;
    if (!file) {
        importForm.file = null;
        return;
    }
    const lowerName = (file.name || "").toLowerCase();
    if (!lowerName.endsWith(".xlsx") && !lowerName.endsWith(".xls")) {
        importClientError.value = "Format file harus Excel (.xlsx atau .xls).";
        importForm.file = null;
        if (importFileInputRef.value) {
            importFileInputRef.value.value = "";
        }
        return;
    }
    if (file.size > 5 * 1024 * 1024) {
        importClientError.value = "Ukuran file Excel maksimal 5 MB.";
        importForm.file = null;
        if (importFileInputRef.value) {
            importFileInputRef.value.value = "";
        }
        return;
    }
    importForm.file = file;
}

function clearImportFile() {
    importForm.file = null;
    importClientError.value = "";
    importForm.clearErrors("file");
    if (importFileInputRef.value) {
        importFileInputRef.value.value = "";
    }
}

function submitImportExcel() {
    if (importForm.processing) return;
    importClientError.value = "";
    if (!importForm.file) {
        importClientError.value = "Silakan pilih file Excel (.xlsx / .xls) terlebih dahulu.";
        return;
    }
    importForm.post(route("supplier.import-excel"), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: (pageResp) => {
            const nextError = pageResp?.props?.flash?.error;
            if (nextError) {
                importClientError.value = nextError;
                return;
            }
            closeImportModal();
        },
    });
}

// ─── Global Key & Body Scroll Lock ────────────────────────────────────────────
function handleModalEscape(e) {
    if (e.key !== "Escape") return;
    if (isDeleteModalOpen.value) {
        closeDeleteModal();
    } else if (isImportModalOpen.value && !importForm.processing) {
        closeImportModal();
    } else if (isModalOpen.value && !form.processing) {
        closeModal();
    }
}

watch(
    () => isModalOpen.value || isDeleteModalOpen.value || isImportModalOpen.value,
    (open) => {
        if (typeof document !== "undefined") {
            document.body.style.overflow = open ? "hidden" : "";
        }
    },
);

onMounted(() => {
    window.addEventListener("keydown", handleModalEscape);
    if (typeof window !== "undefined") {
        const params = new URLSearchParams(window.location.search);
        if (params.get("status") === "incomplete" && incompleteSuppliers.value.length > 0) {
            selectedStatusFilter.value = "incomplete";
        }
    }
});

onUnmounted(() => {
    window.removeEventListener("keydown", handleModalEscape);
    if (typeof document !== "undefined") {
        document.body.style.overflow = "";
    }
});
</script>

<template>
    <AppLayout
        title="Supplier Rekanan SPPG"
        subtitle="Kelola Data Vendor, Penyedia Bahan Baku & Operasional SPPG"
        :user="user"
        :unit-sppg="unitSppg"
    >
        <Head title="Supplier - SIPEGE" />

        <Deferred :data="['suppliers', 'summary', 'historyDates']">
            <template #fallback>
                <DataMasterSkeleton variant="supplier" />
            </template>

            <div class="space-y-5 pb-16">
            <!-- ─── FLASH ALERTS ────────────────────────────────────────────── -->
            <div
                v-if="flash.success"
                class="flex items-center gap-3 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 shadow-2xs"
            >
                <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
                <p class="text-xs sm:text-sm font-semibold">{{ flash.success }}</p>
            </div>
            <div
                v-if="flash.error"
                class="flex items-center gap-3 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 shadow-2xs"
            >
                <AlertCircle class="w-4 h-4 text-rose-600 shrink-0" />
                <p class="text-xs sm:text-sm font-semibold">{{ flash.error }}</p>
            </div>

            <!-- ─── 1. HERO HEADER BANNER ────────────────────────────────────── -->
            <div
                class="p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4 relative overflow-hidden"
            >
                <div class="flex items-start gap-3.5 max-w-2xl">
                    <div
                        class="w-11 h-11 rounded-xl bg-primary/10 border border-primary/20 flex items-center justify-center text-primary shrink-0"
                    >
                        <Store class="w-5 h-5" />
                    </div>
                    <div class="space-y-1">
                        <h1
                            class="text-xl sm:text-2xl font-black tracking-tight text-slate-900"
                        >
                            Daftar Supplier
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Penyedia bahan baku pangan lokal (KDMP, Koperasi,
                            BUMDes, UMKM) serta vendor operasional untuk mendukung
                            kebutuhan SPPG.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0 flex-wrap w-full md:w-auto">
                    <a
                        :href="exportExcelUrl"
                        class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100/80 text-emerald-800 text-xs sm:text-sm font-bold shadow-2xs transition-all cursor-pointer active:scale-98"
                    >
                        <Download class="w-4 h-4 shrink-0" />
                        <span>Download Excel</span>
                    </a>
                    <button
                        v-if="!asOfDate"
                        type="button"
                        @click="openImportModal"
                        class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-bold shadow-2xs transition-all cursor-pointer active:scale-98"
                    >
                        <Upload class="w-4 h-4 shrink-0 text-primary" />
                        <span>Import Excel</span>
                    </button>
                    <button
                        v-if="!asOfDate"
                        type="button"
                        @click="openCreateModal"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs sm:text-sm font-bold shadow-xs transition-all cursor-pointer active:scale-98"
                    >
                        <Plus class="w-4 h-4" />
                        <span>Tambah Supplier Baru</span>
                    </button>
                </div>
            </div>

            <MasterAsOfDateBar
                :as-of-date="asOfDate"
                :history-dates="historyDates"
                entity-label="Supplier Rekanan"
                @change="handleAsOfDateChange"
                @reset="handleAsOfDateChange('')"
            />

            <!-- ─── PERINGATAN DATA SUPPLIER KOSONG / BELUM LENGKAP ──────────── -->
            <div
                v-if="!asOfDate && isSupplierEmpty"
                class="p-4 sm:p-5 rounded-2xl bg-rose-50 border border-rose-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-3.5 shadow-2xs"
            >
                <div class="flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-600 border border-rose-200 flex items-center justify-center shrink-0">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div class="space-y-0.5">
                        <h3 class="text-xs sm:text-sm font-extrabold text-rose-900">
                            Data Supplier Masih Kosong
                        </h3>
                        <p class="text-xs text-rose-700 leading-relaxed">
                            SPPG ini belum memiliki data supplier/rekanan terdaftar sama sekali. Tambahkan minimal satu supplier lengkap beserta NIB, NPWP, file PDF NIB &amp; NPWP (maks. 1 MB), dan data rekening agar proses pengadaan PO &amp; penerimaan berjalan lancar.
                        </p>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 shrink-0 w-full sm:w-auto">
                    <button
                        type="button"
                        @click="openImportModal"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-rose-100/70 text-rose-800 border border-rose-300 text-xs font-bold shadow-2xs transition-colors cursor-pointer"
                    >
                        <Upload class="w-4 h-4" />
                        <span>Import Excel</span>
                    </button>
                    <button
                        type="button"
                        @click="openCreateModal"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer"
                    >
                        <Plus class="w-4 h-4" />
                        <span>Tambah Supplier Sekarang</span>
                    </button>
                </div>
            </div>

            <div
                v-else-if="!asOfDate && incompleteSuppliers.length > 0"
                class="p-4 sm:p-5 rounded-2xl bg-amber-50/90 border border-amber-200/90 space-y-3 shadow-2xs"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 border border-amber-200 flex items-center justify-center shrink-0">
                            <AlertTriangle class="w-5 h-5" />
                        </div>
                        <div class="space-y-0.5">
                            <h3 class="text-xs sm:text-sm font-extrabold text-amber-950">
                                Perhatian: Terdapat {{ incompleteSuppliers.length }} Supplier Belum Lengkap
                            </h3>
                            <p class="text-xs text-amber-800 leading-relaxed">
                                Beberapa supplier masih belum mengisi kolom wajib (NIB, File PDF NIB, Nama Sesuai NIB, NPWP, File PDF NPWP, Bank, Nomor Rekening, atau Nama Pemilik Rekening). Klik nama supplier di bawah ini untuk langsung melengkapinya.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="selectedStatusFilter = selectedStatusFilter === 'incomplete' ? 'all' : 'incomplete'"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-amber-100/70 text-amber-900 border border-amber-300 text-xs font-bold shadow-2xs transition-colors cursor-pointer shrink-0"
                    >
                        <span>{{ selectedStatusFilter === 'incomplete' ? 'Tampilkan Semua Supplier' : `Filter Belum Lengkap (${incompleteSuppliers.length})` }}</span>
                    </button>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="inc in incompleteSuppliers"
                        :key="`inc-sup-${inc.id}`"
                        type="button"
                        @click="openEditModal(inc)"
                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white hover:bg-amber-100/70 border border-amber-300 text-xs font-bold text-slate-800 transition-colors cursor-pointer shadow-2xs"
                        :title="`Belum diisi: ${getMissingSupplierFields(inc).join(', ')}`"
                    >
                        <span class="truncate max-w-[200px]">{{ inc.nama_usaha }}</span>
                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-200 shrink-0">
                            Kurang {{ getMissingSupplierFields(inc).length }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- Metric Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <!-- Card 1: Total Supplier -->
                <div
                    class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col justify-between gap-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="text-[11px] font-bold text-slate-600 uppercase tracking-wider leading-tight"
                            >Total Supplier</span
                        >
                        <div
                            class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-200/70 shrink-0"
                        >
                            <Store class="w-4 h-4 sm:w-5 sm:h-5" />
                        </div>
                    </div>
                    <div>
                        <div class="text-2xl font-black text-slate-900">
                            {{ summary.total_supplier || 0 }}
                        </div>
                        <p class="text-[11px] text-slate-600 mt-0.5">
                            Rekanan terdaftar di SPPG
                        </p>
                    </div>
                </div>

                <!-- Card 2: KDMP, Koperasi & BUMDes -->
                <div
                    class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col justify-between gap-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="text-[11px] font-bold text-slate-600 uppercase tracking-wider leading-tight"
                            >KDMP, Koperasi &amp; BUMDes</span
                        >
                        <div
                            class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center border border-emerald-200/70 shrink-0"
                        >
                            <Building2 class="w-4 h-4 sm:w-5 sm:h-5" />
                        </div>
                    </div>
                    <div>
                        <div class="text-2xl font-black text-emerald-600">
                            {{ summary.total_kdmp_koperasi || 0 }}
                        </div>
                        <p class="text-[11px] text-slate-600 mt-0.5">
                            Lembaga ekonomi desa &amp; kolektif
                        </p>
                    </div>
                </div>

                <!-- Card 3: UMKM & Swasta -->
                <div
                    class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col justify-between gap-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="text-[11px] font-bold text-slate-600 uppercase tracking-wider leading-tight"
                            >Pelaku Usaha UMKM</span
                        >
                        <div
                            class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-200/70 shrink-0"
                        >
                            <Briefcase class="w-4 h-4 sm:w-5 sm:h-5" />
                        </div>
                    </div>
                    <div>
                        <div class="text-2xl font-black text-amber-600">
                            {{ summary.total_umkm || 0 }}
                        </div>
                        <p class="text-[11px] text-slate-600 mt-0.5">
                            Usaha mikro &amp; toko lokal
                        </p>
                    </div>
                </div>

                <!-- Card 4: Ragam Komoditas -->
                <div
                    class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col justify-between gap-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="text-[11px] font-bold text-slate-600 uppercase tracking-wider leading-tight"
                            >Ragam Komoditas</span
                        >
                        <div
                            class="w-9 h-9 rounded-xl bg-violet-50 text-violet-600 flex items-center justify-center border border-violet-200/70 shrink-0"
                        >
                            <Boxes class="w-4 h-4 sm:w-5 sm:h-5" />
                        </div>
                    </div>
                    <div>
                        <div class="text-2xl font-black text-violet-600">
                            {{ summary.total_komoditas || 0 }}
                        </div>
                        <p class="text-[11px] text-slate-600 mt-0.5">
                            Jenis bahan baku dipasok
                        </p>
                    </div>
                </div>
            </div>

            <!-- Toolbar & Filters -->
            <div
                class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3"
            >
                <div
                    class="flex flex-col lg:flex-row gap-3 lg:items-center justify-between"
                >
                    <!-- Search Box -->
                    <div class="relative w-full lg:w-96">
                        <Search
                            class="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"
                        />
                        <input
                            v-model="searchQuery"
                            type="text"
                            aria-label="Cari supplier"
                            placeholder="Cari nama toko, pemilik, no. telp, wilayah, komoditas..."
                            class="w-full pl-10 pr-9 py-2.5 text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all placeholder:text-slate-500"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            aria-label="Hapus pencarian"
                            @click="searchQuery = ''"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 w-6 h-6 rounded-lg text-slate-600 hover:text-slate-800 hover:bg-slate-200/60 flex items-center justify-center transition-colors cursor-pointer"
                            title="Hapus pencarian"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <!-- Filter Dropdowns -->
                    <div
                        class="flex flex-wrap items-center gap-2 w-full lg:w-auto"
                    >
                        <!-- Filter Jenis Supplier -->
                        <select
                            aria-label="Filter jenis supplier"
                            v-model="selectedJenis"
                            class="text-xs sm:text-sm font-semibold rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white py-2 px-3 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary text-slate-700 cursor-pointer transition-colors"
                        >
                            <option value="all">Semua Jenis</option>
                            <option
                                v-for="opt in jenisOptions"
                                :key="opt.value"
                                :value="opt.value"
                            >
                                {{ opt.label }}
                            </option>
                        </select>

                        <!-- Filter Komoditas -->
                        <select
                            aria-label="Filter komoditas supplier"
                            v-if="allKomoditasList.length > 0"
                            v-model="selectedKomoditasFilter"
                            class="text-xs sm:text-sm font-semibold rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white py-2 px-3 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary text-slate-700 max-w-[190px] truncate cursor-pointer transition-colors"
                        >
                            <option value="all">Semua Komoditas</option>
                            <option
                                v-for="k in allKomoditasList"
                                :key="k"
                                :value="k"
                            >
                                {{ k }}
                            </option>
                        </select>

                        <!-- Filter Status -->
                        <select
                            aria-label="Filter status supplier"
                            v-model="selectedStatusFilter"
                            class="text-xs sm:text-sm font-semibold rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white py-2 px-3 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary text-slate-700 cursor-pointer transition-colors"
                        >
                            <option value="all">Semua Status</option>
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                            <option
                                v-if="incompleteSuppliers.length > 0"
                                value="incomplete"
                            >
                                Belum Lengkap ({{ incompleteSuppliers.length }})
                            </option>
                        </select>

                        <!-- Reset Filter Button -->
                        <button
                            v-if="
                                searchQuery ||
                                selectedJenis !== 'all' ||
                                selectedKomoditasFilter !== 'all' ||
                                selectedStatusFilter !== 'all'
                            "
                            type="button"
                            @click="
                                searchQuery = '';
                                selectedJenis = 'all';
                                selectedKomoditasFilter = 'all';
                                selectedStatusFilter = 'all';
                            "
                            class="inline-flex items-center gap-1.5 text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 px-3 py-2 rounded-xl transition-colors cursor-pointer"
                        >
                            <RotateCcw class="w-3.5 h-3.5" />
                            <span>Reset</span>
                        </button>
                    </div>
                </div>

                <div
                    class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2 flex-wrap text-xs text-slate-500"
                >
                    <span>
                        Menampilkan
                        <strong class="text-slate-800">{{
                            filteredSuppliers.length
                        }}</strong>
                        dari
                        <strong class="text-slate-800">{{
                            suppliers.length
                        }}</strong>
                        supplier terdaftar
                    </span>
                    <span
                        v-if="asOfDate"
                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold"
                    >
                        Mode Arsip Per Tanggal: {{ asOfDate }}
                    </span>
                </div>
            </div>

            <!-- ─── 4. SUPPLIERS DATA (DESKTOP TABLE & MOBILE CARDS) ───────── -->
            <div
                class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden"
            >
                <!-- Desktop Table View -->
                <div
                    v-if="filteredSuppliers.length > 0"
                    class="hidden md:block overflow-x-auto"
                >
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr
                                class="border-b border-slate-200/80 bg-slate-50/90 text-slate-600 text-[11px] font-bold uppercase tracking-wider"
                            >
                                <th class="py-3.5 px-4 w-12 text-center">
                                    No
                                </th>
                                <th class="py-3.5 px-4 min-w-[220px]">
                                    Toko / Usaha &amp; Kontak
                                </th>
                                <th class="py-3.5 px-4 w-32">
                                    Jenis
                                </th>
                                <th class="py-3.5 px-4 min-w-[230px]">
                                    Legalitas &amp; Rekening
                                </th>
                                <th class="py-3.5 px-4 min-w-[190px]">
                                    Komoditas Bahan Baku
                                </th>
                                <th class="py-3.5 px-4 min-w-[200px]">
                                    Alamat &amp; Wilayah
                                </th>
                                <th class="py-3.5 px-4 w-40 text-right">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody
                            class="divide-y divide-slate-100 text-xs sm:text-sm"
                        >
                            <tr
                                v-for="(sup, idx) in filteredSuppliers"
                                :key="sup.id"
                                :class="[
                                    'transition-colors group',
                                    sup.is_aktif !== false && sup.is_aktif !== 0
                                        ? 'hover:bg-slate-50/80'
                                        : 'bg-slate-50/40 hover:bg-slate-100/60 opacity-85',
                                ]"
                            >
                                <!-- No -->
                                <td
                                    class="py-4 px-4 align-top text-center font-bold text-slate-600 text-xs"
                                >
                                    {{ idx + 1 }}
                                </td>

                                <!-- Nama Toko / Usaha & Pemilik -->
                                <td class="py-4 px-4 align-top">
                                    <div class="flex items-start gap-3">
                                        <div
                                            class="w-9 h-9 rounded-xl bg-primary/10 border border-primary/15 text-primary flex items-center justify-center shrink-0 mt-0.5"
                                        >
                                            <Store class="w-4 h-4" />
                                        </div>
                                        <div class="min-w-0 space-y-1.5">
                                            <div
                                                class="font-bold text-slate-900 text-sm flex items-center gap-2 flex-wrap"
                                            >
                                                <span class="break-words">{{
                                                    sup.nama_usaha
                                                }}</span>
                                                <span
                                                    :class="[
                                                        'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold border shrink-0',
                                                        sup.is_aktif !== false &&
                                                        sup.is_aktif !== 0
                                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                            : 'bg-slate-100 text-slate-600 border-slate-300',
                                                    ]"
                                                >
                                                    <span
                                                        :class="[
                                                            'w-1.5 h-1.5 rounded-sm',
                                                            sup.is_aktif !==
                                                                false &&
                                                            sup.is_aktif !== 0
                                                                ? 'bg-emerald-500'
                                                                : 'bg-slate-400',
                                                        ]"
                                                    ></span>
                                                    {{
                                                        sup.is_aktif !==
                                                            false &&
                                                        sup.is_aktif !== 0
                                                            ? "Aktif"
                                                            : "Nonaktif"
                                                    }}
                                                </span>
                                            </div>

                                            <div
                                                class="text-xs text-slate-600 flex flex-wrap items-center gap-x-2.5 gap-y-1"
                                            >
                                                <span
                                                    v-if="sup.nama_pemilik"
                                                    class="inline-flex items-center gap-1 font-medium text-slate-600"
                                                >
                                                    <User
                                                        class="w-3.5 h-3.5 text-slate-500 shrink-0"
                                                    />
                                                    {{ sup.nama_pemilik }}
                                                </span>
                                                <a
                                                    v-if="sup.no_telp"
                                                    :href="`https://wa.me/${sup.no_telp.replace(/[^0-9]/g, '')}`"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200/80 text-[11px] font-bold transition-colors"
                                                    title="Hubungi via WhatsApp"
                                                >
                                                    <Phone
                                                        class="w-3 h-3 text-emerald-600 shrink-0"
                                                    />
                                                    +{{ sup.no_telp }}
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Jenis Supplier Badge -->
                                <td class="py-4 px-4 align-top">
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold border whitespace-nowrap',
                                            jenisColors[sup.jenis_supplier]
                                                ?.bg ||
                                                'bg-slate-50 text-slate-700 border-slate-200',
                                        ]"
                                    >
                                        <span
                                            :class="[
                                                'w-1.5 h-1.5 rounded-sm',
                                                jenisColors[sup.jenis_supplier]
                                                    ?.dot || 'bg-slate-400',
                                            ]"
                                        ></span>
                                        {{ sup.jenis_supplier }}
                                    </span>
                                </td>

                                <!-- Legalitas & Rekening -->
                                <td class="py-4 px-4 align-top">
                                    <div
                                        v-if="
                                            sup.nib ||
                                            sup.npwp ||
                                            sup.nama_bank ||
                                            sup.nomor_rekening
                                        "
                                        class="space-y-2 text-[11px]"
                                    >
                                        <div
                                            v-if="
                                                sup.nib ||
                                                sup.nama_sesuai_nib ||
                                                sup.npwp
                                            "
                                            class="space-y-0.5"
                                        >
                                            <div
                                                v-if="sup.nib"
                                                class="text-slate-700"
                                            >
                                                <span
                                                    class="text-slate-600 font-semibold"
                                                    >NIB:</span
                                                >
                                                <span
                                                    class="font-mono font-bold text-slate-800 ml-1"
                                                    >{{ sup.nib }}</span
                                                >
                                            </div>
                                            <div
                                                v-if="sup.nama_sesuai_nib"
                                                class="text-slate-600 font-medium break-words"
                                            >
                                                a.n.
                                                {{ sup.nama_sesuai_nib }}
                                            </div>
                                            <div
                                                v-if="sup.npwp"
                                                class="text-slate-600"
                                            >
                                                <span
                                                    class="text-slate-600 font-semibold"
                                                    >NPWP:</span
                                                >
                                                <span
                                                    class="font-mono font-semibold text-slate-700 ml-1"
                                                    >{{ sup.npwp }}</span
                                                >
                                            </div>
                                            <div
                                                v-if="sup.nib_file_uuid || sup.npwp_file_uuid"
                                                class="flex flex-wrap items-center gap-1.5 pt-1"
                                            >
                                                <a
                                                    v-if="sup.nib_file_uuid"
                                                    :href="sup.nib_file?.stream_url || route('files.stream', sup.nib_file_uuid)"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200/80 text-[10px] font-bold transition-colors"
                                                    title="Lihat File PDF NIB"
                                                >
                                                    <FileText class="w-3 h-3 shrink-0" />
                                                    <span>PDF NIB</span>
                                                </a>
                                                <a
                                                    v-if="sup.npwp_file_uuid"
                                                    :href="sup.npwp_file?.stream_url || route('files.stream', sup.npwp_file_uuid)"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200/80 text-[10px] font-bold transition-colors"
                                                    title="Lihat File PDF NPWP"
                                                >
                                                    <FileText class="w-3 h-3 shrink-0" />
                                                    <span>PDF NPWP</span>
                                                </a>
                                            </div>
                                        </div>

                                        <div
                                            v-if="
                                                sup.nama_bank ||
                                                sup.nomor_rekening ||
                                                sup.nama_pemilik_rekening
                                            "
                                            class="p-2 rounded-lg bg-slate-50 border border-slate-200/70 space-y-0.5"
                                        >
                                            <div
                                                class="flex items-center gap-1.5 flex-wrap"
                                            >
                                                <span
                                                    v-if="sup.nama_bank"
                                                    class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/80 font-extrabold text-[10px]"
                                                >
                                                    {{ sup.nama_bank }}
                                                </span>
                                                <span
                                                    v-if="sup.nomor_rekening"
                                                    class="font-mono font-bold text-slate-800"
                                                >
                                                    {{ sup.nomor_rekening }}
                                                </span>
                                            </div>
                                            <div
                                                v-if="sup.nama_pemilik_rekening"
                                                class="text-[10.5px] text-slate-500 break-words"
                                            >
                                                Pemilik:
                                                <span
                                                    class="font-semibold text-slate-700"
                                                    >{{
                                                        sup.nama_pemilik_rekening
                                                    }}</span
                                                >
                                            </div>
                                        </div>
                                    </div>
                                    <div
                                        v-if="getMissingSupplierFields(sup).length > 0"
                                        class="mt-2 p-2 rounded-lg bg-amber-50 border border-amber-200/90 text-[10.5px] text-amber-900 space-y-0.5"
                                    >
                                        <div class="font-extrabold flex items-center gap-1 text-amber-800">
                                            <AlertTriangle class="w-3 h-3 text-amber-600 shrink-0" />
                                            <span>Belum Lengkap ({{ getMissingSupplierFields(sup).length }} kolom)</span>
                                        </div>
                                        <p class="leading-snug text-amber-800/90">
                                            Kosong: {{ getMissingSupplierFields(sup).join(", ") }}
                                        </p>
                                    </div>
                                </td>

                                <!-- Komoditas Bahan -->
                                <td class="py-4 px-4 align-top">
                                    <div
                                        v-if="
                                            Array.isArray(sup.komoditas) &&
                                            sup.komoditas.length > 0
                                        "
                                        class="flex flex-wrap gap-1.5 max-w-md"
                                    >
                                        <span
                                            v-for="(kom, kIdx) in sup.komoditas"
                                            :key="kIdx"
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200/80"
                                        >
                                            {{ kom }}
                                        </span>
                                    </div>
                                    <span
                                        v-else
                                        class="text-xs text-slate-600 italic"
                                        >Belum ada komoditas</span
                                    >
                                </td>

                                <!-- Alamat & Wilayah -->
                                <td class="py-4 px-4 align-top">
                                    <div
                                        v-if="
                                            sup.alamat_lengkap ||
                                            sup.kelurahan ||
                                            sup.kecamatan ||
                                            sup.kabupaten
                                        "
                                        class="text-xs text-slate-700 leading-relaxed font-medium"
                                    >
                                        <span v-if="sup.alamat_lengkap"
                                            >{{ sup.alamat_lengkap }},
                                        </span>
                                        <span v-if="sup.kelurahan"
                                            >{{ sup.kelurahan }},
                                        </span>
                                        <span v-if="sup.kecamatan"
                                            >Kec. {{ sup.kecamatan }},
                                        </span>
                                        <span v-if="sup.kabupaten">{{
                                            cleanKabupatenName(sup.kabupaten)
                                        }}</span>
                                    </div>
                                    <div
                                        v-else
                                        class="text-xs text-slate-600 italic"
                                    >
                                        Alamat belum dilengkapi
                                    </div>
                                    <div
                                        v-if="sup.provinsi || sup.kode_pos"
                                        class="text-[11px] text-slate-600 mt-1 flex items-center gap-1 flex-wrap"
                                    >
                                        <MapPin
                                            class="w-3 h-3 text-slate-500 shrink-0"
                                        />
                                        <span v-if="sup.provinsi">{{
                                            sup.provinsi
                                        }}</span>
                                        <span v-if="sup.kode_pos">
                                            / Kode Pos: {{ sup.kode_pos }}</span
                                        >
                                    </div>
                                </td>

                                <!-- Aksi -->
                                <td class="py-4 px-4 align-top text-right">
                                    <div
                                        v-if="!asOfDate"
                                        class="inline-flex items-center justify-end gap-1.5"
                                    >
                                        <button
                                            type="button"
                                            aria-label="Riwayat perubahan supplier"
                                            @click="openHistoryModal(sup)"
                                            class="w-8 h-8 rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-indigo-700 hover:bg-indigo-50 hover:border-indigo-200 flex items-center justify-center transition-all cursor-pointer shadow-2xs"
                                            title="Riwayat Perubahan"
                                        >
                                            <History class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleSupplierStatus(sup)"
                                            :disabled="
                                                togglingSupplierId === sup.id
                                            "
                                            :aria-label="sup.is_aktif !== false && sup.is_aktif !== 0 ? 'Nonaktifkan supplier' : 'Aktifkan supplier'"
                                            :class="[
                                                'w-8 h-8 rounded-xl border flex items-center justify-center transition-all cursor-pointer shadow-2xs disabled:opacity-60',
                                                sup.is_aktif !== false &&
                                                sup.is_aktif !== 0
                                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                                    : 'border-slate-200 bg-slate-100 text-slate-600 hover:bg-slate-200/70 hover:text-slate-700',
                                            ]"
                                            :title="
                                                sup.is_aktif !== false &&
                                                sup.is_aktif !== 0
                                                    ? 'Nonaktifkan Supplier'
                                                    : 'Aktifkan Kembali'
                                            "
                                        >
                                            <Loader2
                                                v-if="
                                                    togglingSupplierId ===
                                                    sup.id
                                                "
                                                class="w-4 h-4 animate-spin"
                                            />
                                            <Power v-else class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            aria-label="Edit supplier"
                                            @click="openEditModal(sup)"
                                            class="w-8 h-8 rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-primary hover:bg-primary/10 hover:border-primary/30 flex items-center justify-center transition-all cursor-pointer shadow-2xs"
                                            title="Edit Supplier"
                                        >
                                            <Pencil class="w-4 h-4" />
                                        </button>
                                        <button
                                            type="button"
                                            aria-label="Arsipkan supplier"
                                            @click="confirmDelete(sup)"
                                            class="w-8 h-8 rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-rose-600 hover:bg-rose-50 hover:border-rose-200 flex items-center justify-center transition-all cursor-pointer shadow-2xs"
                                            title="Arsipkan Supplier"
                                        >
                                            <Trash2 class="w-4 h-4" />
                                        </button>
                                    </div>
                                    <span
                                        v-else
                                        class="inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200"
                                    >
                                        Arsip {{ asOfDate }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card List View -->
                <div
                    v-if="filteredSuppliers.length > 0"
                    class="md:hidden divide-y divide-slate-100"
                >
                    <div
                        v-for="(sup, idx) in filteredSuppliers"
                        :key="sup.id"
                        class="p-4 space-y-3"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-start gap-2.5 min-w-0">
                                <div
                                    class="w-9 h-9 rounded-xl bg-primary/10 border border-primary/15 text-primary flex items-center justify-center shrink-0 mt-0.5"
                                >
                                    <Store class="w-4 h-4" />
                                </div>
                                <div class="min-w-0">
                                    <div
                                        class="flex items-center gap-1.5 flex-wrap"
                                    >
                                        <span
                                            class="text-[11px] font-bold text-slate-400"
                                            >#{{ idx + 1 }}</span
                                        >
                                        <h3
                                            class="text-sm font-bold text-slate-900 break-words"
                                        >
                                            {{ sup.nama_usaha }}
                                        </h3>
                                    </div>
                                    <div
                                        class="flex items-center gap-1.5 flex-wrap mt-1"
                                    >
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold border',
                                                jenisColors[sup.jenis_supplier]
                                                    ?.bg ||
                                                    'bg-slate-50 text-slate-700 border-slate-200',
                                            ]"
                                        >
                                            <span
                                                :class="[
                                                    'w-1.5 h-1.5 rounded-sm',
                                                    jenisColors[
                                                        sup.jenis_supplier
                                                    ]?.dot || 'bg-slate-400',
                                                ]"
                                            ></span>
                                            {{ sup.jenis_supplier }}
                                        </span>
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold border',
                                                sup.is_aktif !== false &&
                                                sup.is_aktif !== 0
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : 'bg-slate-100 text-slate-600 border-slate-300',
                                            ]"
                                        >
                                            {{
                                                sup.is_aktif !== false &&
                                                sup.is_aktif !== 0
                                                    ? "Aktif"
                                                    : "Nonaktif"
                                            }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemilik & WhatsApp -->
                        <div
                            v-if="sup.nama_pemilik || sup.no_telp"
                            class="flex flex-wrap items-center gap-2 text-xs text-slate-600"
                        >
                            <span
                                v-if="sup.nama_pemilik"
                                class="inline-flex items-center gap-1 font-medium"
                            >
                                <User class="w-3.5 h-3.5 text-slate-400" />
                                {{ sup.nama_pemilik }}
                            </span>
                            <a
                                v-if="sup.no_telp"
                                :href="`https://wa.me/${sup.no_telp.replace(/[^0-9]/g, '')}`"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200/80 text-[11px] font-bold"
                            >
                                <Phone class="w-3 h-3 text-emerald-600" />
                                +{{ sup.no_telp }}
                            </a>
                        </div>

                        <!-- Legalitas & Rekening (Mobile) -->
                        <div
                            v-if="
                                sup.nib ||
                                sup.npwp ||
                                sup.nama_bank ||
                                sup.nomor_rekening
                            "
                            class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 space-y-1.5 text-[11px]"
                        >
                            <div
                                v-if="sup.nib || sup.npwp"
                                class="flex flex-wrap gap-x-3 gap-y-0.5 text-slate-700"
                            >
                                <span v-if="sup.nib">
                                    <span class="text-slate-400 font-semibold"
                                        >NIB:</span
                                    >
                                    <span class="font-mono font-bold ml-1">{{
                                        sup.nib
                                    }}</span>
                                </span>
                                <span v-if="sup.npwp">
                                    <span class="text-slate-400 font-semibold"
                                        >NPWP:</span
                                    >
                                    <span class="font-mono font-bold ml-1">{{
                                        sup.npwp
                                    }}</span>
                                </span>
                            </div>
                            <div
                                v-if="sup.nama_sesuai_nib"
                                class="text-slate-600 font-medium break-words"
                            >
                                Nama NIB: {{ sup.nama_sesuai_nib }}
                            </div>
                            <div
                                v-if="sup.nib_file_uuid || sup.npwp_file_uuid"
                                class="flex flex-wrap items-center gap-1.5"
                            >
                                <a
                                    v-if="sup.nib_file_uuid"
                                    :href="sup.nib_file?.stream_url || route('files.stream', sup.nib_file_uuid)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold"
                                >
                                    <FileText class="w-3 h-3 shrink-0" />
                                    <span>PDF NIB</span>
                                </a>
                                <a
                                    v-if="sup.npwp_file_uuid"
                                    :href="sup.npwp_file?.stream_url || route('files.stream', sup.npwp_file_uuid)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold"
                                >
                                    <FileText class="w-3 h-3 shrink-0" />
                                    <span>PDF NPWP</span>
                                </a>
                            </div>
                            <div
                                v-if="sup.nama_bank || sup.nomor_rekening"
                                class="pt-1 border-t border-slate-200/60 flex items-center gap-1.5 flex-wrap"
                            >
                                <span
                                    v-if="sup.nama_bank"
                                    class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/80 font-extrabold text-[10px]"
                                >
                                    {{ sup.nama_bank }}
                                </span>
                                <span
                                    v-if="sup.nomor_rekening"
                                    class="font-mono font-bold text-slate-800"
                                >
                                    {{ sup.nomor_rekening }}
                                </span>
                                <span
                                    v-if="sup.nama_pemilik_rekening"
                                    class="text-slate-500"
                                >
                                    (a.n. {{ sup.nama_pemilik_rekening }})
                                </span>
                            </div>
                        </div>

                        <!-- Peringatan Kelengkapan Data Supplier (Mobile) -->
                        <div
                            v-if="getMissingSupplierFields(sup).length > 0"
                            class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900 space-y-1"
                        >
                            <div class="font-extrabold flex items-center gap-1.5 text-amber-800">
                                <AlertTriangle class="w-3.5 h-3.5 text-amber-600 shrink-0" />
                                <span>Data Belum Lengkap ({{ getMissingSupplierFields(sup).length }} kolom wajib)</span>
                            </div>
                            <p class="leading-snug text-amber-800/90">
                                Kosong: {{ getMissingSupplierFields(sup).join(", ") }}
                            </p>
                        </div>

                        <!-- Komoditas -->
                        <div
                            v-if="
                                Array.isArray(sup.komoditas) &&
                                sup.komoditas.length > 0
                            "
                            class="flex flex-wrap gap-1.5"
                        >
                            <span
                                v-for="(kom, kIdx) in sup.komoditas"
                                :key="kIdx"
                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200/80"
                            >
                                {{ kom }}
                            </span>
                        </div>

                        <!-- Alamat -->
                        <div
                            v-if="
                                sup.alamat_lengkap ||
                                sup.kelurahan ||
                                sup.kecamatan ||
                                sup.kabupaten ||
                                sup.provinsi
                            "
                            class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-[11px] text-slate-600 leading-relaxed"
                        >
                            <span v-if="sup.alamat_lengkap"
                                >{{ sup.alamat_lengkap }},
                            </span>
                            <span v-if="sup.kelurahan"
                                >{{ sup.kelurahan }},
                            </span>
                            <span v-if="sup.kecamatan"
                                >Kec. {{ sup.kecamatan }},
                            </span>
                            <span v-if="sup.kabupaten">{{
                                cleanKabupatenName(sup.kabupaten)
                            }}</span>
                            <span v-if="sup.provinsi">
                                • {{ sup.provinsi }}</span
                            >
                            <span v-if="sup.kode_pos">
                                • {{ sup.kode_pos }}</span
                            >
                        </div>

                        <!-- Mobile Actions -->
                        <div
                            v-if="!asOfDate"
                            class="flex items-center gap-2 pt-1 flex-wrap"
                        >
                            <button
                                type="button"
                                @click="openHistoryModal(sup)"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-indigo-50 hover:text-indigo-700 text-[11px] font-bold cursor-pointer"
                            >
                                <History class="w-3.5 h-3.5" />
                                <span>Riwayat</span>
                            </button>
                            <button
                                type="button"
                                @click="toggleSupplierStatus(sup)"
                                :disabled="togglingSupplierId === sup.id"
                                :class="[
                                    'inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border text-[11px] font-bold cursor-pointer disabled:opacity-60',
                                    sup.is_aktif !== false &&
                                    sup.is_aktif !== 0
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                        : 'border-slate-200 bg-slate-100 text-slate-600',
                                ]"
                            >
                                <Loader2
                                    v-if="togglingSupplierId === sup.id"
                                    class="w-3.5 h-3.5 animate-spin"
                                />
                                <Power v-else class="w-3.5 h-3.5" />
                                <span>{{
                                    sup.is_aktif !== false &&
                                    sup.is_aktif !== 0
                                        ? "Aktif"
                                        : "Nonaktif"
                                }}</span>
                            </button>
                            <button
                                type="button"
                                @click="openEditModal(sup)"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-primary/10 hover:text-primary text-[11px] font-bold cursor-pointer"
                            >
                                <Pencil class="w-3.5 h-3.5" />
                                <span>Edit</span>
                            </button>
                            <button
                                type="button"
                                @click="confirmDelete(sup)"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-rose-200 bg-rose-50/70 text-rose-700 hover:bg-rose-100 text-[11px] font-bold cursor-pointer ml-auto"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                                <span>Arsipkan</span>
                            </button>
                        </div>
                        <div v-else class="pt-1">
                            <span
                                class="inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200"
                            >
                                Arsip {{ asOfDate }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Empty State (Desktop & Mobile) -->
                <div
                    v-if="filteredSuppliers.length === 0"
                    class="py-14 px-4 text-center"
                >
                    <div class="max-w-sm mx-auto flex flex-col items-center">
                        <div
                            class="w-14 h-14 rounded-2xl bg-slate-100 border border-slate-200/80 text-slate-400 flex items-center justify-center mb-3"
                        >
                            <Store class="w-7 h-7" />
                        </div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-800">
                            Tidak ada supplier ditemukan
                        </h3>
                        <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                            {{
                                searchQuery ||
                                selectedJenis !== "all" ||
                                selectedKomoditasFilter !== "all" ||
                                selectedStatusFilter !== "all"
                                    ? "Tidak ada data yang cocok dengan kata kunci atau filter saat ini."
                                    : "Belum ada data supplier rekanan di SPPG ini. Tambahkan supplier baru untuk mulai mencatat."
                            }}
                        </p>
                        <button
                            v-if="
                                !asOfDate &&
                                !searchQuery &&
                                selectedJenis === 'all' &&
                                selectedKomoditasFilter === 'all' &&
                                selectedStatusFilter === 'all'
                            "
                            type="button"
                            @click="openCreateModal"
                            class="mt-4 inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-primary text-white text-xs font-bold shadow-xs hover:bg-primary/90 transition-all cursor-pointer"
                        >
                            <Plus class="w-4 h-4" />
                            <span>Tambah Supplier Pertama</span>
                        </button>
                    </div>
                </div>
            </div>
            </div>
        </Deferred>

        <!-- ─── MODAL FORM TAMBAH / EDIT SUPPLIER ───────────────────────────── -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="isModalOpen"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Form Data Supplier Rekanan"
                    tabindex="-1"
                    @keydown.esc="!form.processing && closeModal()"
                    @click.self="!form.processing && closeModal()"
                    class="fixed inset-0 z-[99999] overflow-y-auto bg-slate-950/60 flex items-center justify-center p-3 sm:p-5"
                >
                    <div
                        class="bg-white rounded-2xl shadow-lg border border-slate-200/90 w-full max-w-3xl overflow-hidden max-h-[90vh] flex flex-col my-auto"
                    >
                        <!-- Modal Header -->
                        <div
                            class="px-5 sm:px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-white shrink-0"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <div
                                    class="w-10 h-10 rounded-xl bg-primary/10 border border-primary/20 text-primary flex items-center justify-center shrink-0"
                                >
                                    <Store class="w-5 h-5" />
                                </div>
                                <div class="min-w-0">
                                    <h2
                                        class="text-base font-bold text-slate-900 truncate"
                                    >
                                        {{
                                            isEditing
                                                ? "Edit Data Supplier Rekanan"
                                                : "Tambah Supplier Rekanan Baru"
                                        }}
                                    </h2>
                                    <p class="text-xs text-slate-600 truncate">
                                        Lengkapi profil toko, komoditas bahan
                                        baku, atau vendor operasional SPPG.
                                    </p>
                                </div>
                            </div>
                            <button
                                @click="closeModal"
                                :disabled="form.processing"
                                type="button"
                                aria-label="Tutup modal form supplier"
                                class="w-8 h-8 rounded-xl border border-slate-200 text-slate-600 hover:text-slate-800 hover:bg-slate-100 flex items-center justify-center transition-colors cursor-pointer shrink-0 disabled:opacity-50"
                            >
                                <X class="w-4 h-4" />
                            </button>
                        </div>

                        <!-- Modal Body -->
                        <div
                            ref="modalBodyRef"
                            class="p-5 sm:p-6 overflow-y-auto space-y-5 bg-slate-50/40 text-xs sm:text-sm"
                        >
                            <!-- Summary Validation Banner -->
                            <div
                                v-if="
                                    Object.keys(clientErrors).length > 0 ||
                                    Object.keys(form.errors).length > 0
                                "
                                class="flex items-start gap-2.5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold"
                            >
                                <AlertCircle
                                    class="w-4 h-4 text-rose-600 shrink-0 mt-0.5"
                                />
                                <div>
                                    Lengkapi seluruh field wajib yang bertanda
                                    <span class="text-rose-600 font-bold"
                                        >(*)</span
                                    >
                                    termasuk data legalitas (NIB, Nama Sesuai
                                    NIB, NPWP) dan data rekening sebelum
                                    menyimpan.
                                </div>
                            </div>

                            <!-- SECTION 1: INFORMASI USAHA & KONTAK -->
                            <div
                                class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-4"
                            >
                                <div
                                    class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-700 pb-2.5 border-b border-slate-100"
                                >
                                    <span
                                        class="w-5 h-5 rounded-md bg-primary/10 text-primary flex items-center justify-center text-[11px] font-black"
                                        >1</span
                                    >
                                    <span>Profil Toko &amp; Usaha Supplier</span>
                                </div>

                                <div
                                    class="grid grid-cols-1 md:grid-cols-2 gap-4"
                                >
                                    <!-- Jenis Supplier -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            Jenis Supplier
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <select
                                            v-model="form.jenis_supplier"
                                            @change="
                                                clearFieldError(
                                                    'jenis_supplier',
                                                )
                                            "
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-semibold text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 transition-all cursor-pointer',
                                                getFieldError('jenis_supplier')
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        >
                                            <option value="" disabled>
                                                -- Pilih Jenis Supplier --
                                            </option>
                                            <option value="KDMP">
                                                KDMP (Kelompok Dapur Mandiri Pangan)
                                            </option>
                                            <option value="Koperasi">
                                                Koperasi
                                            </option>
                                            <option value="Bumdes">
                                                BUMDes (Badan Usaha Milik Desa)
                                            </option>
                                            <option value="Bumdesma">
                                                BUMDesma (BUMDes Bersama)
                                            </option>
                                            <option value="UMKM">
                                                UMKM (Usaha Mikro, Kecil, Menengah)
                                            </option>
                                            <option value="UD">
                                                UD (Usaha Dagang)
                                            </option>
                                            <option value="CV">
                                                CV (Commanditaire Vennootschap)
                                            </option>
                                            <option value="PT">
                                                PT (Perseroan Terbatas)
                                            </option>
                                            <option value="Lainnya">
                                                Lainnya / Vendor Swasta
                                            </option>
                                        </select>
                                        <p
                                            v-if="
                                                getFieldError('jenis_supplier')
                                            "
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{
                                                getFieldError("jenis_supplier")
                                            }}
                                        </p>
                                    </div>

                                    <!-- Nama Dagang Usaha / Toko -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            Nama Dagang Toko / Usaha
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            v-model="form.nama_usaha"
                                            @input="
                                                clearFieldError('nama_usaha')
                                            "
                                            type="text"
                                            placeholder="Contoh: Toko Tani Berkah / KDMP Sukamaju"
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 transition-all',
                                                getFieldError('nama_usaha')
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        />
                                        <p
                                            v-if="getFieldError('nama_usaha')"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ getFieldError("nama_usaha") }}
                                        </p>
                                    </div>

                                    <!-- Nama Pemilik Usaha -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            Nama Pemilik / Penanggung Jawab
                                        </label>
                                        <input
                                            v-model="form.nama_pemilik"
                                            type="text"
                                            placeholder="Contoh: H. Ahmad Subarjo"
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50/60 py-2.5 px-3 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                                        />
                                        <p
                                            v-if="form.errors.nama_pemilik"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ form.errors.nama_pemilik }}
                                        </p>
                                    </div>

                                    <!-- No. Telepon / WhatsApp dengan Panduan +62 -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            No. Telp / WhatsApp
                                        </label>
                                        <div
                                            class="flex items-stretch rounded-xl overflow-hidden border border-slate-200 bg-slate-50/60 focus-within:bg-white focus-within:ring-2 focus-within:ring-primary/20 focus-within:border-primary transition-all"
                                        >
                                            <div
                                                class="flex items-center justify-center px-3.5 bg-slate-100 border-r border-slate-200 text-slate-700 font-bold text-xs select-none tracking-wide shrink-0"
                                            >
                                                +62
                                            </div>
                                            <input
                                                :value="rawPhone"
                                                @input="handlePhoneInput"
                                                type="tel"
                                                inputmode="numeric"
                                                placeholder="85738291029 (hanya angka)"
                                                class="w-full min-w-0 border-0 bg-transparent py-2.5 px-3 text-xs sm:text-sm font-medium text-slate-800 focus-visible:outline-none focus:ring-0 focus:shadow-none placeholder:text-slate-500"
                                            />
                                        </div>
                                        <p class="text-[10.5px] text-slate-600">
                                            Mulai langsung dengan angka 8...
                                            Disimpan sebagai
                                            <span
                                                class="font-mono text-slate-600 font-semibold"
                                                >62{{ rawPhone || "8..." }}</span
                                            >
                                        </p>
                                        <p
                                            v-if="getFieldError('no_telp')"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ getFieldError("no_telp") }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- SECTION 2: LEGALITAS USAHA (WAJIB) -->
                            <div
                                class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-4"
                            >
                                <div
                                    class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-100 flex-wrap"
                                >
                                    <div
                                        class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-700"
                                    >
                                        <span
                                            class="w-5 h-5 rounded-md bg-primary/10 text-primary flex items-center justify-center text-[11px] font-black"
                                            >2</span
                                        >
                                        <span>Legalitas &amp; Pajak Usaha</span>
                                    </div>
                                    <span
                                        class="text-[11px] font-bold text-rose-600"
                                        >Wajib Diisi</span
                                    >
                                </div>

                                <div
                                    class="grid grid-cols-1 md:grid-cols-3 gap-4"
                                >
                                    <!-- NIB -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            NIB
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            :value="form.nib"
                                            @input="
                                                handleNumericFieldInput(
                                                    'nib',
                                                    $event,
                                                )
                                            "
                                            type="text"
                                            inputmode="numeric"
                                            maxlength="50"
                                            placeholder="Contoh: 1234567890123 (hanya angka)"
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-mono font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 transition-all',
                                                getFieldError('nib')
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        />
                                        <p
                                            v-if="getFieldError('nib')"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ getFieldError("nib") }}
                                        </p>
                                    </div>

                                    <!-- Nama Sesuai NIB -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            Nama Sesuai NIB
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            v-model="form.nama_sesuai_nib"
                                            @input="
                                                clearFieldError(
                                                    'nama_sesuai_nib',
                                                )
                                            "
                                            type="text"
                                            maxlength="255"
                                            placeholder="Nama badan usaha / pemilik di NIB"
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 transition-all',
                                                getFieldError('nama_sesuai_nib')
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        />
                                        <p
                                            v-if="
                                                getFieldError('nama_sesuai_nib')
                                            "
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{
                                                getFieldError("nama_sesuai_nib")
                                            }}
                                        </p>
                                    </div>

                                    <!-- NPWP -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            NPWP
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            :value="form.npwp"
                                            @input="
                                                handleNumericFieldInput(
                                                    'npwp',
                                                    $event,
                                                )
                                            "
                                            type="text"
                                            inputmode="numeric"
                                            maxlength="50"
                                            placeholder="Contoh: 0000000000000000 (hanya angka)"
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-mono font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 transition-all',
                                                getFieldError('npwp')
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        />
                                        <p
                                            v-if="getFieldError('npwp')"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ getFieldError("npwp") }}
                                        </p>
                                    </div>
                                </div>

                                <!-- Upload PDF NIB & NPWP (Wajib, Maks 1 MB) -->
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-slate-100">
                                    <!-- File PDF NIB -->
                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="block text-xs font-bold text-slate-700">
                                                File PDF NIB <span class="text-rose-500">*</span>
                                            </label>
                                            <span class="text-[10.5px] font-semibold text-slate-600">
                                                PDF - Maks. 1 MB
                                            </span>
                                        </div>

                                        <!-- File tersimpan sebelumnya saat Edit -->
                                        <div
                                            v-if="isEditing && existingNibFile && !form.nib_file"
                                            class="p-2.5 rounded-xl bg-blue-50/70 border border-blue-200 flex items-center justify-between gap-2"
                                        >
                                            <div class="flex items-center gap-2 min-w-0">
                                                <FileText class="w-4 h-4 text-blue-600 shrink-0" />
                                                <div class="min-w-0">
                                                    <p class="text-[11px] font-bold text-blue-900 truncate">
                                                        {{ existingNibFile.original_name || "Dokumen_NIB.pdf" }}
                                                    </p>
                                                    <p v-if="existingNibFile.size_kb" class="text-[10px] text-blue-700">
                                                        {{ existingNibFile.size_kb }} KB • Sudah terunggah
                                                    </p>
                                                </div>
                                            </div>
                                            <a
                                                :href="existingNibFile.stream_url || route('files.stream', existingNibFile.uuid)"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-blue-100 text-blue-700 border border-blue-200 text-[10.5px] font-bold shrink-0"
                                            >
                                                <ExternalLink class="w-3 h-3" />
                                                <span>Lihat</span>
                                            </a>
                                        </div>

                                        <!-- File baru dipilih -->
                                        <div
                                            v-if="form.nib_file"
                                            class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between gap-2"
                                        >
                                            <div class="flex items-center gap-2 min-w-0">
                                                <FileText class="w-4 h-4 text-emerald-600 shrink-0" />
                                                <div class="min-w-0">
                                                    <p class="text-[11px] font-bold text-emerald-900 truncate">
                                                        {{ form.nib_file.name }}
                                                    </p>
                                                    <p class="text-[10px] text-emerald-700">
                                                        {{ formatFileKb(form.nib_file.size) }} • Siap disimpan
                                                    </p>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                aria-label="Batalkan pilihan file NIB"
                                                @click="clearSelectedPdf('nib_file')"
                                                class="p-1 rounded-lg hover:bg-emerald-100 text-emerald-700 cursor-pointer shrink-0"
                                                title="Batalkan pilihan file"
                                            >
                                                <X class="w-3.5 h-3.5" />
                                            </button>
                                        </div>

                                        <!-- Tawaran Kompresi Otomatis bila PDF NIB > 1 MB -->
                                        <div
                                            v-if="oversizedPdfOffer.nib_file"
                                            class="p-3 rounded-xl bg-amber-50 border border-amber-300 space-y-2 text-[11px]"
                                        >
                                            <div class="flex items-start gap-2 text-amber-950">
                                                <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                                <div class="min-w-0">
                                                    <p class="font-extrabold">File melebihi batas 1 MB ({{ oversizedPdfOffer.nib_file.sizeText }})</p>
                                                    <p class="text-amber-800 truncate">{{ oversizedPdfOffer.nib_file.name }}</p>
                                                </div>
                                            </div>
                                            <p v-if="compressingPdfState.nib_file?.active" class="font-semibold text-amber-800 flex items-center gap-1.5">
                                                <Loader2 class="w-3.5 h-3.5 animate-spin shrink-0" />
                                                <span>{{ compressingPdfState.nib_file.label }}</span>
                                            </p>
                                            <div v-else class="flex items-center gap-2 flex-wrap">
                                                <button
                                                    type="button"
                                                    @click="compressOfferedSupplierPdf('nib_file')"
                                                    class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold cursor-pointer"
                                                >
                                                    Kompres Otomatis (≤ 1 MB)
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="cancelSupplierPdfOffer('nib_file')"
                                                    class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 font-semibold cursor-pointer"
                                                >
                                                    Batal
                                                </button>
                                            </div>
                                        </div>

                                        <label
                                            :class="[
                                                'flex items-center justify-center gap-2 w-full rounded-xl border border-dashed py-2.5 px-3 text-xs font-bold cursor-pointer transition-all',
                                                getFieldError('nib_file')
                                                    ? 'border-rose-400 bg-rose-50/40 text-rose-700'
                                                    : 'border-slate-300 bg-slate-50/60 hover:bg-blue-50/50 hover:border-primary/50 text-slate-700',
                                            ]"
                                        >
                                            <UploadCloud class="w-4 h-4 text-primary shrink-0" />
                                            <span>
                                                {{
                                                    form.nib_file || (isEditing && existingNibFile)
                                                        ? "Ganti File PDF NIB"
                                                        : "Pilih File PDF NIB (Maks. 1 MB)"
                                                }}
                                            </span>
                                            <input
                                                ref="nibFileInputRef"
                                                type="file"
                                                accept="application/pdf,.pdf"
                                                class="hidden"
                                                @change="handleLegalPdfChange('nib_file', $event)"
                                            />
                                        </label>

                                        <p
                                            v-if="getFieldError('nib_file')"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ getFieldError("nib_file") }}
                                        </p>
                                    </div>

                                    <!-- File PDF NPWP -->
                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="block text-xs font-bold text-slate-700">
                                                File PDF NPWP <span class="text-rose-500">*</span>
                                            </label>
                                            <span class="text-[10.5px] font-semibold text-slate-600">
                                                PDF - Maks. 1 MB
                                            </span>
                                        </div>

                                        <!-- File tersimpan sebelumnya saat Edit -->
                                        <div
                                            v-if="isEditing && existingNpwpFile && !form.npwp_file"
                                            class="p-2.5 rounded-xl bg-blue-50/70 border border-blue-200 flex items-center justify-between gap-2"
                                        >
                                            <div class="flex items-center gap-2 min-w-0">
                                                <FileText class="w-4 h-4 text-blue-600 shrink-0" />
                                                <div class="min-w-0">
                                                    <p class="text-[11px] font-bold text-blue-900 truncate">
                                                        {{ existingNpwpFile.original_name || "Dokumen_NPWP.pdf" }}
                                                    </p>
                                                    <p v-if="existingNpwpFile.size_kb" class="text-[10px] text-blue-700">
                                                        {{ existingNpwpFile.size_kb }} KB • Sudah terunggah
                                                    </p>
                                                </div>
                                            </div>
                                            <a
                                                :href="existingNpwpFile.stream_url || route('files.stream', existingNpwpFile.uuid)"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-blue-100 text-blue-700 border border-blue-200 text-[10.5px] font-bold shrink-0"
                                            >
                                                <ExternalLink class="w-3 h-3" />
                                                <span>Lihat</span>
                                            </a>
                                        </div>

                                        <!-- File baru dipilih -->
                                        <div
                                            v-if="form.npwp_file"
                                            class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between gap-2"
                                        >
                                            <div class="flex items-center gap-2 min-w-0">
                                                <FileText class="w-4 h-4 text-emerald-600 shrink-0" />
                                                <div class="min-w-0">
                                                    <p class="text-[11px] font-bold text-emerald-900 truncate">
                                                        {{ form.npwp_file.name }}
                                                    </p>
                                                    <p class="text-[10px] text-emerald-700">
                                                        {{ formatFileKb(form.npwp_file.size) }} • Siap disimpan
                                                    </p>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                aria-label="Batalkan pilihan file NPWP"
                                                @click="clearSelectedPdf('npwp_file')"
                                                class="p-1 rounded-lg hover:bg-emerald-100 text-emerald-700 cursor-pointer shrink-0"
                                                title="Batalkan pilihan file"
                                            >
                                                <X class="w-3.5 h-3.5" />
                                            </button>
                                        </div>

                                        <!-- Tawaran Kompresi Otomatis bila PDF NPWP > 1 MB -->
                                        <div
                                            v-if="oversizedPdfOffer.npwp_file"
                                            class="p-3 rounded-xl bg-amber-50 border border-amber-300 space-y-2 text-[11px]"
                                        >
                                            <div class="flex items-start gap-2 text-amber-950">
                                                <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                                <div class="min-w-0">
                                                    <p class="font-extrabold">File melebihi batas 1 MB ({{ oversizedPdfOffer.npwp_file.sizeText }})</p>
                                                    <p class="text-amber-800 truncate">{{ oversizedPdfOffer.npwp_file.name }}</p>
                                                </div>
                                            </div>
                                            <p v-if="compressingPdfState.npwp_file?.active" class="font-semibold text-amber-800 flex items-center gap-1.5">
                                                <Loader2 class="w-3.5 h-3.5 animate-spin shrink-0" />
                                                <span>{{ compressingPdfState.npwp_file.label }}</span>
                                            </p>
                                            <div v-else class="flex items-center gap-2 flex-wrap">
                                                <button
                                                    type="button"
                                                    @click="compressOfferedSupplierPdf('npwp_file')"
                                                    class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold cursor-pointer"
                                                >
                                                    Kompres Otomatis (≤ 1 MB)
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="cancelSupplierPdfOffer('npwp_file')"
                                                    class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 font-semibold cursor-pointer"
                                                >
                                                    Batal
                                                </button>
                                            </div>
                                        </div>

                                        <label
                                            :class="[
                                                'flex items-center justify-center gap-2 w-full rounded-xl border border-dashed py-2.5 px-3 text-xs font-bold cursor-pointer transition-all',
                                                getFieldError('npwp_file')
                                                    ? 'border-rose-400 bg-rose-50/40 text-rose-700'
                                                    : 'border-slate-300 bg-slate-50/60 hover:bg-blue-50/50 hover:border-primary/50 text-slate-700',
                                            ]"
                                        >
                                            <UploadCloud class="w-4 h-4 text-primary shrink-0" />
                                            <span>
                                                {{
                                                    form.npwp_file || (isEditing && existingNpwpFile)
                                                        ? "Ganti File PDF NPWP"
                                                        : "Pilih File PDF NPWP (Maks. 1 MB)"
                                                }}
                                            </span>
                                            <input
                                                ref="npwpFileInputRef"
                                                type="file"
                                                accept="application/pdf,.pdf"
                                                class="hidden"
                                                @change="handleLegalPdfChange('npwp_file', $event)"
                                            />
                                        </label>

                                        <p
                                            v-if="getFieldError('npwp_file')"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ getFieldError("npwp_file") }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- SECTION 3: DATA REKENING BANK (WAJIB) -->
                            <div
                                class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-4"
                            >
                                <div
                                    class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-100 flex-wrap"
                                >
                                    <div
                                        class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-700"
                                    >
                                        <span
                                            class="w-5 h-5 rounded-md bg-primary/10 text-primary flex items-center justify-center text-[11px] font-black"
                                            >3</span
                                        >
                                        <span>Data Rekening Supplier</span>
                                    </div>
                                    <span
                                        class="text-[11px] font-bold text-rose-600"
                                        >Wajib Diisi</span
                                    >
                                </div>

                                <div
                                    class="grid grid-cols-1 md:grid-cols-3 gap-4"
                                >
                                    <!-- Nama Bank -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            Bank
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <select
                                            v-model="selectedBankOption"
                                            @change="onSelectBankOptionChange"
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-semibold text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 transition-all cursor-pointer',
                                                getFieldError('nama_bank')
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        >
                                            <option value="" disabled>
                                                -- Pilih Bank --
                                            </option>
                                            <option
                                                v-for="bank in listOpsiBank"
                                                :key="bank"
                                                :value="bank"
                                            >
                                                {{ bank }}
                                            </option>
                                        </select>
                                        <div
                                            v-if="
                                                selectedBankOption === 'Lainnya'
                                            "
                                            class="pt-1"
                                        >
                                            <input
                                                v-model="customBankName"
                                                @input="onCustomBankInput"
                                                type="text"
                                                maxlength="100"
                                                placeholder="Ketik nama bank lainnya..."
                                                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 py-2 px-3 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                                            />
                                        </div>
                                        <p
                                            v-if="getFieldError('nama_bank')"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ getFieldError("nama_bank") }}
                                        </p>
                                    </div>

                                    <!-- Nomor Rekening -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            Nomor Rekening
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            :value="form.nomor_rekening"
                                            @input="
                                                handleNumericFieldInput(
                                                    'nomor_rekening',
                                                    $event,
                                                )
                                            "
                                            type="text"
                                            inputmode="numeric"
                                            maxlength="50"
                                            placeholder="Contoh: 1234567890"
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-mono font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 transition-all',
                                                getFieldError('nomor_rekening')
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        />
                                        <p
                                            v-if="
                                                getFieldError('nomor_rekening')
                                            "
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{
                                                getFieldError("nomor_rekening")
                                            }}
                                        </p>
                                    </div>

                                    <!-- Nama Pemilik Rekening -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                        >
                                            Nama Pemilik Rekening
                                            <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            v-model="form.nama_pemilik_rekening"
                                            @input="
                                                clearFieldError(
                                                    'nama_pemilik_rekening',
                                                )
                                            "
                                            type="text"
                                            maxlength="255"
                                            placeholder="Sesuai buku tabungan / rekening"
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 transition-all',
                                                getFieldError(
                                                    'nama_pemilik_rekening',
                                                )
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        />
                                        <p
                                            v-if="
                                                getFieldError(
                                                    'nama_pemilik_rekening',
                                                )
                                            "
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{
                                                getFieldError(
                                                    "nama_pemilik_rekening",
                                                )
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- SECTION 4: KOMODITAS BAHAN YANG DISEDIAKAN -->
                            <div
                                class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-4"
                            >
                                <div
                                    class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-100 flex-wrap"
                                >
                                    <div
                                        class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-700"
                                    >
                                        <span
                                            class="w-5 h-5 rounded-md bg-primary/10 text-primary flex items-center justify-center text-[11px] font-black"
                                            >4</span
                                        >
                                        <span>Komoditas Bahan Baku Supplier</span>
                                    </div>
                                    <span
                                        class="text-[11px] font-semibold text-slate-600"
                                        >Bisa lebih dari 1 item</span
                                    >
                                </div>

                                <!-- Input komoditas custom -->
                                <div class="space-y-3">
                                    <div class="flex flex-col sm:flex-row gap-2">
                                        <input
                                            v-model="currentKomoditasInput"
                                            @keydown.enter.prevent="
                                                addKomoditas()
                                            "
                                            type="text"
                                            placeholder="Ketik nama komoditas (misal: Beras Premium, Daging Ayam) lalu Enter"
                                            class="flex-1 rounded-xl border border-slate-200 bg-slate-50/60 py-2.5 px-3 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                                        />
                                        <button
                                            type="button"
                                            @click="addKomoditas()"
                                            class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold transition-colors cursor-pointer shrink-0"
                                        >
                                            <Plus class="w-3.5 h-3.5" />
                                            <span>Tambah</span>
                                        </button>
                                    </div>

                                    <!-- List Komoditas Terpilih -->
                                    <div
                                        v-if="form.komoditas.length > 0"
                                        class="p-3 bg-emerald-50/40 rounded-xl border border-emerald-200/70 flex flex-wrap gap-2"
                                    >
                                        <span
                                            v-for="(item, idx) in form.komoditas"
                                            :key="idx"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300/80"
                                        >
                                            {{ item }}
                                            <button
                                                type="button"
                                                aria-label="Hapus komoditas"
                                                @click="removeKomoditas(idx)"
                                                class="hover:text-rose-600 transition-colors p-0.5 rounded-md cursor-pointer"
                                                title="Hapus komoditas"
                                            >
                                                <X class="w-3.5 h-3.5" />
                                            </button>
                                        </span>
                                    </div>

                                    <!-- Quick Suggestions -->
                                    <div>
                                        <span
                                            class="text-[11px] font-bold text-slate-600 uppercase tracking-wide block mb-2"
                                            >Saran Cepat:</span
                                        >
                                        <div class="flex flex-wrap gap-1.5">
                                            <button
                                                v-for="sug in komoditasSuggestions"
                                                :key="sug"
                                                type="button"
                                                @click="addKomoditas(sug)"
                                                :disabled="
                                                    form.komoditas.includes(sug)
                                                "
                                                :class="[
                                                    'text-[11px] px-2.5 py-1 rounded-lg border font-semibold transition-colors',
                                                    form.komoditas.includes(sug)
                                                        ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed'
                                                        : 'bg-white hover:bg-primary/10 hover:text-primary hover:border-primary/30 text-slate-600 border-slate-200 cursor-pointer',
                                                ]"
                                            >
                                                + {{ sug }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- SECTION 3: WILAYAH ADMINISTRASI & ALAMAT -->
                            <div
                                class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-4"
                            >
                                <div
                                    class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-700 pb-2.5 border-b border-slate-100"
                                >
                                    <span
                                        class="w-5 h-5 rounded-md bg-primary/10 text-primary flex items-center justify-center text-[11px] font-black"
                                        >5</span
                                    >
                                    <span>Wilayah Administrasi &amp; Alamat Lengkap</span>
                                </div>

                                <div
                                    class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                                >
                                    <!-- Provinsi -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                            >Provinsi</label
                                        >
                                        <div class="relative">
                                            <select
                                                :value="form.provinsi"
                                                @change="
                                                    onProvinceChange(
                                                        $event.target.value,
                                                    )
                                                "
                                                :disabled="isLoadingProvinces"
                                                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 py-2.5 px-3 pr-8 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary disabled:bg-slate-100 cursor-pointer"
                                            >
                                                <option value="">
                                                    -- Pilih Provinsi --
                                                </option>
                                                <option
                                                    v-for="prov in provinces"
                                                    :key="prov.code"
                                                    :value="prov.name"
                                                >
                                                    {{ prov.name }}
                                                </option>
                                            </select>
                                            <Loader2
                                                v-if="isLoadingProvinces"
                                                class="w-4 h-4 text-slate-400 animate-spin absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                                            />
                                        </div>
                                    </div>

                                    <!-- Kabupaten / Kota -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                            >Kabupaten / Kota</label
                                        >
                                        <div class="relative">
                                            <select
                                                :value="form.kabupaten"
                                                @change="
                                                    onRegencyChange(
                                                        $event.target.value,
                                                    )
                                                "
                                                :disabled="
                                                    isLoadingRegencies ||
                                                    !form.provinsi
                                                "
                                                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 py-2.5 px-3 pr-8 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary disabled:bg-slate-100 cursor-pointer"
                                            >
                                                <option value="">
                                                    -- Pilih Kab/Kota --
                                                </option>
                                                <option
                                                    v-for="reg in regencies"
                                                    :key="reg.code"
                                                    :value="reg.displayName"
                                                >
                                                    {{ reg.displayName }}
                                                </option>
                                            </select>
                                            <Loader2
                                                v-if="isLoadingRegencies"
                                                class="w-4 h-4 text-slate-400 animate-spin absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                                            />
                                        </div>
                                    </div>

                                    <!-- Kecamatan -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                            >Kecamatan</label
                                        >
                                        <div class="relative">
                                            <select
                                                :value="form.kecamatan"
                                                @change="
                                                    onDistrictChange(
                                                        $event.target.value,
                                                    )
                                                "
                                                :disabled="
                                                    isLoadingDistricts ||
                                                    !form.kabupaten
                                                "
                                                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 py-2.5 px-3 pr-8 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary disabled:bg-slate-100 cursor-pointer"
                                            >
                                                <option value="">
                                                    -- Pilih Kecamatan --
                                                </option>
                                                <option
                                                    v-for="dist in districts"
                                                    :key="dist.code"
                                                    :value="dist.name"
                                                >
                                                    {{ dist.name }}
                                                </option>
                                            </select>
                                            <Loader2
                                                v-if="isLoadingDistricts"
                                                class="w-4 h-4 text-slate-400 animate-spin absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                                            />
                                        </div>
                                    </div>

                                    <!-- Kelurahan / Desa -->
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                            >Kelurahan / Desa</label
                                        >
                                        <div class="relative">
                                            <select
                                                :value="form.kelurahan"
                                                @change="
                                                    onVillageChange(
                                                        $event.target.value,
                                                    )
                                                "
                                                :disabled="
                                                    isLoadingVillages ||
                                                    !form.kecamatan
                                                "
                                                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 py-2.5 px-3 pr-8 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus-visible:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary disabled:bg-slate-100 cursor-pointer"
                                            >
                                                <option value="">
                                                    -- Pilih Kelurahan/Desa --
                                                </option>
                                                <option
                                                    v-for="vil in villages"
                                                    :key="vil.code"
                                                    :value="vil.name"
                                                >
                                                    {{ vil.name }}
                                                </option>
                                            </select>
                                            <Loader2
                                                v-if="isLoadingVillages"
                                                class="w-4 h-4 text-slate-400 animate-spin absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <!-- Alamat Lengkap -->
                                <div class="space-y-1.5">
                                    <label
                                        class="block text-xs font-bold text-slate-700"
                                        >Alamat Lengkap / Jalan / RT RW</label
                                    >
                                    <textarea
                                        v-model="form.alamat_lengkap"
                                        rows="2"
                                        placeholder="Contoh: Jl. Diponegoro No. 12, RT 02 / RW 04"
                                        class="w-full rounded-xl border border-slate-200 bg-slate-50/60 py-2.5 px-3 text-xs sm:text-sm font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary resize-none"
                                    ></textarea>
                                </div>

                                <!-- Kode Pos & Status -->
                                <div
                                    class="grid grid-cols-1 md:grid-cols-2 gap-4"
                                >
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                            >Kode Pos</label
                                        >
                                        <input
                                            :value="form.kode_pos"
                                            @input="
                                                handleNumericFieldInput(
                                                    'kode_pos',
                                                    $event,
                                                )
                                            "
                                            type="text"
                                            inputmode="numeric"
                                            maxlength="10"
                                            placeholder="Contoh: 81119"
                                            :class="[
                                                'w-full rounded-xl border py-2.5 px-3 text-xs sm:text-sm font-mono font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 transition-all',
                                                getFieldError('kode_pos')
                                                    ? 'border-rose-400 bg-rose-50/40 focus:ring-rose-500/20 focus:border-rose-500'
                                                    : 'border-slate-200 bg-slate-50/60 focus:ring-primary/20 focus:border-primary',
                                            ]"
                                        />
                                        <p
                                            v-if="getFieldError('kode_pos')"
                                            class="text-[11px] font-medium text-rose-600"
                                        >
                                            {{ getFieldError("kode_pos") }}
                                        </p>
                                    </div>
                                    <div class="space-y-1.5">
                                        <label
                                            class="block text-xs font-bold text-slate-700"
                                            >Status Mitra Supplier</label
                                        >
                                        <select
                                            v-model="form.is_aktif"
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50/60 py-2.5 px-3 text-xs sm:text-sm font-semibold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary cursor-pointer"
                                        >
                                            <option :value="true">
                                                Aktif (Memasok)
                                            </option>
                                            <option :value="false">
                                                Nonaktif
                                            </option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <MasterEffectiveDateBox
                                :is-editing="isEditing"
                                v-model:history-mode="form.history_mode"
                                v-model:berlaku-mulai="form.berlaku_mulai"
                                v-model:alasan-perubahan="form.alasan_perubahan"
                                entity-label="supplier"
                            />
                        </div>

                        <!-- Modal Footer -->
                        <div
                            class="px-5 sm:px-6 py-4 border-t border-slate-100 bg-white flex items-center justify-end gap-2.5 shrink-0"
                        >
                            <button
                                type="button"
                                @click="closeModal"
                                :disabled="form.processing"
                                class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-semibold transition-colors cursor-pointer disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="submitForm"
                                :disabled="form.processing"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs sm:text-sm font-bold shadow-xs transition-all cursor-pointer disabled:opacity-50"
                            >
                                <Loader2
                                    v-if="form.processing"
                                    class="w-4 h-4 animate-spin"
                                />
                                <Check v-else class="w-4 h-4" />
                                <span>{{
                                    form.processing
                                        ? "Menyimpan..."
                                        : isEditing
                                          ? "Simpan Perubahan"
                                          : "Tambah Supplier"
                                }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- ─── MODAL CONFIRM DELETE ────────────────────────────────────────── -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="isDeleteModalOpen"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Konfirmasi Arsipkan Supplier"
                    tabindex="-1"
                    @keydown.esc="closeDeleteModal"
                    @click.self="closeDeleteModal"
                    class="fixed inset-0 z-[99999] overflow-y-auto bg-slate-950/60 flex items-center justify-center p-3 sm:p-5"
                >
                    <div
                        class="bg-white rounded-2xl shadow-lg border border-slate-200/90 w-full max-w-md p-6 my-auto"
                    >
                        <div class="flex items-start gap-3.5">
                            <div
                                class="w-11 h-11 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center border border-rose-200/80 shrink-0"
                            >
                                <AlertTriangle class="w-5 h-5" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base font-bold text-slate-900">
                                    Arsipkan Data Supplier?
                                </h3>
                                <p
                                    class="text-xs sm:text-sm text-slate-600 mt-1.5 leading-relaxed"
                                >
                                    Supplier
                                    <span class="font-bold text-slate-900"
                                        >"{{
                                            supplierToDelete?.nama_usaha
                                        }}"</span
                                    >
                                    akan dinonaktifkan &amp; diarsipkan. Seluruh
                                    catatan PO, transaksi keuangan, dan
                                    penerimaan barang terdahulu tetap aman.
                                </p>
                            </div>
                        </div>

                        <div
                            class="mt-6 flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100"
                        >
                            <button
                                type="button"
                                @click="closeDeleteModal"
                                :disabled="isDeleting"
                                class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-semibold transition-colors cursor-pointer disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="submitDelete"
                                :disabled="isDeleting"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs sm:text-sm font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2
                                    v-if="isDeleting"
                                    class="w-4 h-4 animate-spin"
                                />
                                <Trash2 v-else class="w-4 h-4" />
                                <span>{{
                                    isDeleting
                                        ? "Mengarsipkan..."
                                        : "Ya, Arsipkan"
                                }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <MasterHistoryTimelineModal
            :show="Boolean(historyModalTarget)"
            entity-type="supplier"
            :title="`Riwayat Perubahan Supplier`"
            :subtitle="historyModalTarget?.nama_usaha || ''"
            :histories="historyModalTarget?.histories || []"
            @close="historyModalTarget = null"
        />

        <!-- ─── MODAL IMPORT EXCEL SUPPLIER ──────────────────────────────── -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="isImportModalOpen"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Import Data Supplier Excel"
                    tabindex="-1"
                    @keydown.esc="closeImportModal"
                    @click.self="closeImportModal"
                    class="fixed inset-0 z-[99999] overflow-y-auto bg-slate-950/60 flex items-center justify-center p-3 sm:p-5"
                >
                    <div
                        class="bg-white rounded-2xl shadow-lg border border-slate-200/90 w-full max-w-lg overflow-hidden my-auto"
                    >
                        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50/70">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 border border-emerald-200 flex items-center justify-center shrink-0">
                                    <FileSpreadsheet class="w-5 h-5" />
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-sm sm:text-base font-extrabold text-slate-900 truncate">
                                        Import Data Supplier (Excel)
                                    </h3>
                                    <p class="text-[11px] sm:text-xs text-slate-600 truncate">
                                        Gunakan template pakem Excel untuk tambah / perbarui supplier massal
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                aria-label="Tutup modal import supplier"
                                @click="closeImportModal"
                                :disabled="importForm.processing"
                                class="p-1.5 rounded-xl text-slate-600 hover:text-slate-800 hover:bg-slate-200/60 transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <X class="w-4 h-4" />
                            </button>
                        </div>

                        <div class="p-5 space-y-4 max-h-[78vh] overflow-y-auto">
                            <!-- Step 1: Download Template Pakem -->
                            <div class="p-3.5 rounded-xl bg-blue-50/80 border border-blue-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="space-y-0.5 min-w-0">
                                    <p class="text-xs font-extrabold text-blue-950">
                                        1. Download Template Excel Pakem (.xlsx)
                                    </p>
                                    <p class="text-[11px] text-blue-800 leading-relaxed">
                                        Berisi kolom pakem (baris judul terkunci), dropdown wajib pada Jenis Supplier, Jenis Usaha, Provinsi, dan Bank, serta validasi ketat pada seluruh sel.
                                    </p>
                                </div>
                                <a
                                    :href="templateExcelUrl"
                                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-2xs transition-colors shrink-0"
                                >
                                    <Download class="w-3.5 h-3.5" />
                                    <span>Template .xlsx</span>
                                </a>
                            </div>

                            <!-- Step 2: Pilih File Excel -->
                            <div class="space-y-2">
                                <label class="block text-xs font-bold text-slate-700">
                                    2. Unggah File Excel (.xlsx / .xls) <span class="text-rose-500">*</span>
                                </label>

                                <div
                                    v-if="importForm.file"
                                    class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between gap-2.5"
                                >
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <FileSpreadsheet class="w-5 h-5 text-emerald-600 shrink-0" />
                                        <div class="min-w-0">
                                            <p class="text-xs font-bold text-emerald-950 truncate">
                                                {{ importForm.file.name }}
                                            </p>
                                            <p class="text-[11px] text-emerald-700">
                                                {{ formatBytesReadable(importForm.file.size) }} • Siap diimpor
                                            </p>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        aria-label="Hapus file import terpilih"
                                        @click="clearImportFile"
                                        :disabled="importForm.processing"
                                        class="p-1.5 rounded-lg hover:bg-emerald-100 text-emerald-700 cursor-pointer shrink-0 disabled:opacity-50"
                                    >
                                        <X class="w-4 h-4" />
                                    </button>
                                </div>

                                <label
                                    :class="[
                                        'flex flex-col items-center justify-center gap-1.5 w-full rounded-xl border-2 border-dashed py-5 px-4 text-center cursor-pointer transition-all',
                                        importClientError || importForm.errors.file
                                            ? 'border-rose-400 bg-rose-50/40 text-rose-700'
                                            : 'border-slate-300 bg-slate-50/60 hover:bg-blue-50/40 hover:border-primary/50 text-slate-700',
                                    ]"
                                >
                                    <UploadCloud class="w-6 h-6 text-primary" />
                                    <span class="text-xs font-bold">
                                        {{ importForm.file ? "Ganti File Excel" : "Klik untuk Memilih File Excel (.xlsx / .xls)" }}
                                    </span>
                                    <span class="text-[11px] text-slate-400">
                                        Maksimal 5 MB • Mendukung format Template Pakem &amp; Download Data Supplier
                                    </span>
                                    <input
                                        ref="importFileInputRef"
                                        type="file"
                                        accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                                        class="hidden"
                                        @change="handleImportFileChange"
                                    />
                                </label>

                                <p
                                    v-if="importClientError || importForm.errors.file"
                                    class="text-[11px] font-semibold text-rose-600 flex items-center gap-1.5"
                                >
                                    <AlertCircle class="w-3.5 h-3.5 shrink-0" />
                                    <span>{{ importClientError || importForm.errors.file }}</span>
                                </p>
                            </div>

                            <!-- Opsi Mode & Tanggal Efektif -->
                            <div class="space-y-3 pt-1">
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-slate-700">
                                        Mode Import
                                    </label>
                                    <select
                                        v-model="importForm.mode"
                                        class="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-2 px-3 text-xs font-semibold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary"
                                    >
                                        <option value="upsert">Perbarui Data yang Sudah Ada dan Tambahkan Data Baru</option>
                                        <option value="create_only">Hanya Tambahkan Supplier Baru (Lewati yang Sudah Ada)</option>
                                    </select>
                                </div>
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-slate-700">
                                        Tanggal Berlaku
                                    </label>
                                    <input
                                        v-model="importForm.berlaku_mulai"
                                        type="date"
                                        class="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-2 px-3 text-xs font-semibold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary"
                                    />
                                </div>
                            </div>

                            <div class="p-3 rounded-xl bg-amber-50/80 border border-amber-200 text-[11px] text-amber-900 flex items-start gap-2">
                                <Info class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                <span>
                                    File PDF NIB &amp; NPWP yang sudah diunggah sebelumnya tetap terjaga saat pembaruan via Excel, dan dapat dilengkapi terpisah melalui tombol Edit per supplier.
                                </span>
                            </div>
                        </div>

                        <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/60 flex items-center justify-end gap-2.5">
                            <button
                                type="button"
                                @click="closeImportModal"
                                :disabled="importForm.processing"
                                class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-semibold transition-colors cursor-pointer disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="submitImportExcel"
                                :disabled="importForm.processing || !importForm.file"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary hover:bg-primary/90 text-white text-xs sm:text-sm font-bold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <Loader2 v-if="importForm.processing" class="w-4 h-4 animate-spin" />
                                <Upload v-else class="w-4 h-4" />
                                <span>{{ importForm.processing ? "Mengimpor..." : "Import Data Supplier" }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </AppLayout>
</template>
